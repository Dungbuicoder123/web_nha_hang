<?php
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

function promoReply($status, $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function checkoutCartTotals(PDO $pdo, array $items): array {
    if (!$items || count($items) > 50) throw new InvalidArgumentException('Giỏ hàng trống hoặc không hợp lệ.');
    $find = $pdo->prepare("SELECT id, price FROM foods WHERE id=? AND status='available' LIMIT 1");
    $normalized = [];
    $subtotal = 0.0;
    foreach ($items as $item) {
        $id = (int)($item['id'] ?? $item['food_id'] ?? 0);
        $qty = (int)($item['quantity'] ?? 0);
        if ($id < 1 || $qty < 1 || $qty > 99) throw new InvalidArgumentException('Thông tin món ăn hoặc số lượng không hợp lệ.');
        $find->execute([$id]);
        $food = $find->fetch();
        if (!$food) throw new InvalidArgumentException('Một món trong giỏ hàng hiện không còn kinh doanh.');
        $line = (float)$food['price'] * $qty;
        $subtotal += $line;
        $normalized[] = ['food_id'=>$id, 'quantity'=>$qty, 'line_total'=>$line];
    }
    return ['subtotal'=>$subtotal, 'items'=>$normalized];
}

function calculatePromotion(PDO $pdo, string $code, float $subtotal, array $items, ?int $userId, bool $lock = false): array {
    $sql = "SELECT *, (start_date <= NOW() AND end_date >= NOW()) AS is_current FROM promotions WHERE code=? LIMIT 1" . ($lock ? ' FOR UPDATE' : '');
    $q = $pdo->prepare($sql);
    $q->execute([strtoupper(trim($code))]);
    $p = $q->fetch();
    if (!$p) throw new DomainException('Mã ưu đãi không tồn tại.');
    if ($p['status'] !== 'active') throw new DomainException('Mã ưu đãi hiện không hoạt động.');
    // So sánh thời gian ngay trong MySQL để tránh lệch múi giờ giữa PHP và MySQL.
    if ((int)$p['is_current'] !== 1) throw new DomainException('Mã ưu đãi chưa có hiệu lực hoặc đã hết hạn.');
    if ($p['usage_limit'] !== null && (int)$p['used_count'] >= (int)$p['usage_limit']) throw new DomainException('Mã ưu đãi đã hết lượt sử dụng.');
    if ($subtotal < (float)$p['min_order_amount']) throw new DomainException('Đơn hàng chưa đạt giá trị tối thiểu ' . number_format((float)$p['min_order_amount'], 0, ',', '.') . 'đ.');

    if ($userId !== null) {
        $used = $pdo->prepare('SELECT COUNT(*) FROM promotion_usages WHERE promotion_id=? AND user_id=?');
        $used->execute([(int)$p['id'], $userId]);
        if ((int)$used->fetchColumn() >= (int)$p['per_user_limit']) throw new DomainException('Tài khoản đã sử dụng hết số lần cho phép của mã này.');
    }

    $eligibleSubtotal = $subtotal;
    $foodQ = $pdo->prepare('SELECT food_id FROM promotion_foods WHERE promotion_id=?');
    $foodQ->execute([(int)$p['id']]);
    $foodIds = array_map('intval', $foodQ->fetchAll(PDO::FETCH_COLUMN));
    if ($foodIds) {
        $eligibleSubtotal = 0.0;
        foreach ($items as $item) if (in_array((int)$item['food_id'], $foodIds, true)) $eligibleSubtotal += (float)$item['line_total'];
        if ($eligibleSubtotal <= 0) throw new DomainException('Giỏ hàng không có món ăn áp dụng mã ưu đãi này.');
    }

    if ($p['discount_type'] === 'percent') {
        $discount = $eligibleSubtotal * (float)$p['discount_value'] / 100;
        if ($p['max_discount'] !== null) $discount = min($discount, (float)$p['max_discount']);
    } elseif ($p['discount_type'] === 'fixed') {
        $discount = (float)$p['discount_value'];
    } else {
        throw new DomainException('Mã tặng món chưa được hỗ trợ tại bước thanh toán này.');
    }
    $discount = min(max(0, $discount), $eligibleSubtotal, $subtotal);
    return ['promotion'=>$p, 'discount'=>round($discount, 2), 'total'=>max(0, round($subtotal - $discount, 2))];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') promoReply(405, ['success'=>false, 'message'=>'Phương thức không hợp lệ.']);
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) promoReply(400, ['success'=>false, 'message'=>'Dữ liệu gửi lên không hợp lệ.']);
try {
    $cart = checkoutCartTotals($pdo, $input['items'] ?? []);
    $code = trim((string)($input['code'] ?? ''));
    if ($code === '') promoReply(422, ['success'=>false, 'message'=>'Vui lòng nhập mã ưu đãi.']);
    $userId = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
    if ($userId === null) promoReply(401, ['success'=>false, 'loginRequired'=>true, 'message'=>'Vui lòng đăng nhập để sử dụng mã ưu đãi.']);
    if ($code === 'HAPPYHOUR15') {
        $bookingId = (int)($input['bookingId'] ?? 0);
        $bq = $pdo->prepare("SELECT id, user_id, booking_time, guest_count, deposit_status, status FROM bookings WHERE id=? LIMIT 1");
        $bq->execute([$bookingId]); $b = $bq->fetch();
        if (!$b || ($b['user_id'] !== null && (int)$b['user_id'] !== $userId)) promoReply(422, ['success'=>false,'message'=>'Không tìm thấy lượt đặt bàn hợp lệ cho ưu đãi này.']);
        $time = substr((string)$b['booking_time'], 0, 5);
        if ((int)$b['guest_count'] < 4 || $time < '17:00' || $time >= '19:00') promoReply(422, ['success'=>false,'message'=>'Ưu đãi 15% chỉ áp dụng cho nhóm từ 4 người đặt bàn từ 17:00 đến trước 19:00.']);
        if ($b['deposit_status'] !== 'paid' || !in_array($b['status'], ['confirmed','seated','completed'], true)) promoReply(422, ['success'=>false,'message'=>'Vui lòng hoàn tất đặt cọc bàn trước khi sử dụng ưu đãi.']);
    }
    $result = calculatePromotion($pdo, $code, $cart['subtotal'], $cart['items'], $userId);
    $p = $result['promotion'];
    promoReply(200, ['success'=>true, 'message'=>'Áp dụng mã ưu đãi thành công.', 'promotion'=>[
        'id'=>(int)$p['id'], 'code'=>$p['code'], 'name'=>$p['name'], 'discount_type'=>$p['discount_type'],
        'discount_value'=>(float)$p['discount_value'], 'discount_amount'=>$result['discount'],
        'subtotal'=>$cart['subtotal'], 'total_amount'=>$result['total']
    ]]);
} catch (DomainException | InvalidArgumentException $e) {
    promoReply(422, ['success'=>false, 'message'=>$e->getMessage()]);
} catch (Throwable $e) {
    error_log('Checkout promotion error: '.$e->getMessage());
    promoReply(500, ['success'=>false, 'message'=>'Không thể kiểm tra mã ưu đãi. Vui lòng thử lại.']);
}
