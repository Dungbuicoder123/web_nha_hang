<?php
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success'=>false, 'message'=>'Phương thức không hợp lệ.'], JSON_UNESCAPED_UNICODE);
    exit;
}

require_once __DIR__ . '/../config/database.php';

function respond($status, $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) respond(400, ['success'=>false, 'message'=>'Dữ liệu gửi lên không hợp lệ.']);

    $name = trim($input['customerName'] ?? '');
    $phone = trim($input['customerPhone'] ?? '');
    $location = trim($input['serviceLocation'] ?? '');
    $method = $input['paymentMethod'] ?? 'cod';
    $items = $input['items'] ?? [];

    if ($name === '' || mb_strlen($name) > 100) respond(422, ['success'=>false, 'message'=>'Vui lòng nhập họ tên hợp lệ.']);
    if ($phone === '' || !preg_match('/^[0-9+\s().-]{8,20}$/', $phone)) respond(422, ['success'=>false, 'message'=>'Vui lòng nhập số điện thoại hợp lệ.']);
    if ($location === '' || mb_strlen($location) > 255) respond(422, ['success'=>false, 'message'=>'Vui lòng nhập địa chỉ hoặc bàn phục vụ.']);
    if (!in_array($method, ['cod','banking','ewallet'], true)) respond(422, ['success'=>false, 'message'=>'Phương thức thanh toán không hợp lệ.']);
    if (!is_array($items) || count($items) < 1 || count($items) > 50) respond(422, ['success'=>false, 'message'=>'Giỏ hàng trống hoặc có quá nhiều món.']);

    $userId = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
    $promotionCode = strtoupper(trim((string)($input['promotionCode'] ?? '')));
    if ($promotionCode !== '' && $userId === null) {
        respond(401, ['success'=>false, 'loginRequired'=>true, 'message'=>'Vui lòng đăng nhập để sử dụng mã ưu đãi.']);
    }

    // Lấy giá và tên món trực tiếp từ database, không tin giá do trình duyệt gửi lên.
    $findFood = $pdo->prepare("SELECT id, name, price FROM foods WHERE id = ? AND status = 'available' LIMIT 1");
    $normalized = [];
    $subtotal = 0;

    foreach ($items as $item) {
        $foodId = (int)($item['id'] ?? $item['food_id'] ?? 0);
        $quantity = (int)($item['quantity'] ?? 0);
        if ($foodId < 1 || $quantity < 1 || $quantity > 99) {
            respond(422, ['success'=>false, 'message'=>'Thông tin món ăn hoặc số lượng không hợp lệ.']);
        }

        $findFood->execute([$foodId]);
        $food = $findFood->fetch();
        if (!$food) respond(422, ['success'=>false, 'message'=>'Một món trong giỏ hàng hiện không còn kinh doanh. Vui lòng tải lại giỏ hàng.']);

        $unitPrice = (float)$food['price'];
        $lineTotal = $unitPrice * $quantity;
        $subtotal += $lineTotal;
        $normalized[] = [
            'food_id'=>(int)$food['id'],
            'food_name'=>$food['name'],
            'unit_price'=>$unitPrice,
            'quantity'=>$quantity,
            'line_total'=>$lineTotal
        ];
    }

    $pdo->beginTransaction();

    // Máy chủ kiểm tra và tính lại ưu đãi trong transaction; không dùng số tiền do trình duyệt gửi lên.
    $promotion = null;
    $discountAmount = 0.0;
    if ($promotionCode !== '') {
        if ($promotionCode === 'HAPPYHOUR15') {
            $bookingId = (int)($input['bookingId'] ?? 0);
            $bq = $pdo->prepare("SELECT id, user_id, booking_time, guest_count, deposit_status, status FROM bookings WHERE id=? LIMIT 1 FOR UPDATE");
            $bq->execute([$bookingId]); $bookingForOffer = $bq->fetch();
            if (!$bookingForOffer || ($bookingForOffer['user_id'] !== null && (int)$bookingForOffer['user_id'] !== $userId)) respond(422, ['success'=>false,'message'=>'Không tìm thấy lượt đặt bàn hợp lệ cho ưu đãi này.']);
            $offerTime = substr((string)$bookingForOffer['booking_time'], 0, 5);
            if ((int)$bookingForOffer['guest_count'] < 4 || $offerTime < '17:00' || $offerTime >= '19:00') respond(422, ['success'=>false,'message'=>'Ưu đãi 15% chỉ áp dụng cho nhóm từ 4 người đặt bàn từ 17:00 đến trước 19:00.']);
            if ($bookingForOffer['deposit_status'] !== 'paid' || !in_array($bookingForOffer['status'], ['confirmed','seated','completed'], true)) respond(422, ['success'=>false,'message'=>'Vui lòng hoàn tất đặt cọc bàn trước khi sử dụng ưu đãi.']);
        }
        $promoQuery = $pdo->prepare('SELECT *, (start_date <= NOW() AND end_date >= NOW()) AS is_current FROM promotions WHERE code=? LIMIT 1 FOR UPDATE');
        $promoQuery->execute([$promotionCode]);
        $promotion = $promoQuery->fetch();
        if (!$promotion) respond(422, ['success'=>false, 'message'=>'Mã ưu đãi không tồn tại.']);
        if ($promotion['status'] !== 'active') respond(422, ['success'=>false, 'message'=>'Mã ưu đãi hiện không hoạt động.']);
        // Dùng thời gian của MySQL, đồng bộ với promotions_list.php.
        if ((int)$promotion['is_current'] !== 1) respond(422, ['success'=>false, 'message'=>'Mã ưu đãi chưa có hiệu lực hoặc đã hết hạn.']);
        if ($promotion['usage_limit'] !== null && (int)$promotion['used_count'] >= (int)$promotion['usage_limit']) respond(422, ['success'=>false, 'message'=>'Mã ưu đãi đã hết lượt sử dụng.']);
        if ($subtotal < (float)$promotion['min_order_amount']) respond(422, ['success'=>false, 'message'=>'Đơn hàng chưa đạt giá trị tối thiểu để sử dụng mã.']);
        if ($userId !== null) {
            $usedQuery = $pdo->prepare('SELECT COUNT(*) FROM promotion_usages WHERE promotion_id=? AND user_id=?');
            $usedQuery->execute([(int)$promotion['id'], $userId]);
            if ((int)$usedQuery->fetchColumn() >= (int)$promotion['per_user_limit']) respond(422, ['success'=>false, 'message'=>'Tài khoản đã sử dụng hết số lần cho phép của mã này.']);
        }
        $eligibleSubtotal = $subtotal;
        $foodQuery = $pdo->prepare('SELECT food_id FROM promotion_foods WHERE promotion_id=?');
        $foodQuery->execute([(int)$promotion['id']]);
        $eligibleFoodIds = array_map('intval', $foodQuery->fetchAll(PDO::FETCH_COLUMN));
        if ($eligibleFoodIds) {
            $eligibleSubtotal = 0.0;
            foreach ($normalized as $line) if (in_array((int)$line['food_id'], $eligibleFoodIds, true)) $eligibleSubtotal += (float)$line['line_total'];
            if ($eligibleSubtotal <= 0) respond(422, ['success'=>false, 'message'=>'Giỏ hàng không có món ăn áp dụng mã ưu đãi này.']);
        }
        if ($promotion['discount_type'] === 'percent') {
            $discountAmount = $eligibleSubtotal * (float)$promotion['discount_value'] / 100;
            if ($promotion['max_discount'] !== null) $discountAmount = min($discountAmount, (float)$promotion['max_discount']);
        } elseif ($promotion['discount_type'] === 'fixed') {
            $discountAmount = (float)$promotion['discount_value'];
        } else {
            respond(422, ['success'=>false, 'message'=>'Mã tặng món chưa được hỗ trợ tại bước thanh toán này.']);
        }
        $discountAmount = min(max(0, $discountAmount), $eligibleSubtotal, $subtotal);
    }
    $totalAmount = max(0, round($subtotal - $discountAmount, 2));

    $orderCode = 'DH' . date('ymd') . strtoupper(bin2hex(random_bytes(3)));
    $insertOrder = $pdo->prepare("
        INSERT INTO orders
        (order_code, user_id, customer_name, customer_phone, service_location,
         subtotal, discount_amount, total_amount, payment_method, payment_status, order_status,
         promotion_id, promotion_code)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?)
    ");
    $paymentStatus = $method === 'cod' ? 'unpaid' : 'pending';
    $insertOrder->execute([
        $orderCode, $userId, $name, $phone, $location,
        $subtotal, $discountAmount, $totalAmount, $method, $paymentStatus,
        $promotion ? (int)$promotion['id'] : null, $promotion ? $promotion['code'] : null
    ]);
    $orderId = (int)$pdo->lastInsertId();

    $insertItem = $pdo->prepare("
        INSERT INTO order_items
        (order_id, food_id, food_name, unit_price, quantity, line_total)
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    foreach ($normalized as $item) {
        $insertItem->execute([
            $orderId, $item['food_id'], $item['food_name'],
            $item['unit_price'], $item['quantity'], $item['line_total']
        ]);
    }

    $insertPayment = $pdo->prepare("
        INSERT INTO payments (order_id, amount, method, status)
        VALUES (?, ?, ?, ?)
    ");
    $insertPayment->execute([
        $orderId, $totalAmount, $method, 'pending'
    ]);

    if ($promotion && $discountAmount > 0) {
        $usage = $pdo->prepare('INSERT INTO promotion_usages (promotion_id, user_id, order_id, discount_amount) VALUES (?, ?, ?, ?)');
        $usage->execute([(int)$promotion['id'], $userId, $orderId, $discountAmount]);
        $increment = $pdo->prepare('UPDATE promotions SET used_count=used_count+1 WHERE id=? AND (usage_limit IS NULL OR used_count < usage_limit)');
        $increment->execute([(int)$promotion['id']]);
        if ($increment->rowCount() !== 1) throw new RuntimeException('Mã ưu đãi vừa hết lượt sử dụng. Vui lòng thử mã khác.');
    }

    $pdo->commit();

    respond(201, [
        'success'=>true,
        'message'=>'Đặt hàng thành công.',
        'order'=>[
            'id'=>$orderId,
            'code'=>$orderCode,
            'location'=>$location,
            'subtotal'=>$subtotal,
            'discount'=>$discountAmount,
            'total'=>$totalAmount,
            'promotionCode'=>$promotion ? $promotion['code'] : null,
            'paymentMethod'=>$method,
            'items'=>$normalized,
            'createdAt'=>date('c')
        ]
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Create order error: ' . $e->getMessage());
    respond(500, ['success'=>false, 'message'=>'Không thể lưu đơn hàng. Vui lòng thử lại hoặc kiểm tra kết nối cơ sở dữ liệu.']);
}
