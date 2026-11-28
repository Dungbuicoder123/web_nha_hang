<?php
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

function out($status, $data) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['success'=>false,'message'=>'Phương thức không hợp lệ.']);

try {
    $d = json_decode(file_get_contents('php://input'), true);
    if (!is_array($d)) out(400, ['success'=>false,'message'=>'Dữ liệu đặt bàn không hợp lệ.']);
    if (!empty($d['website'])) out(400, ['success'=>false,'message'=>'Yêu cầu không hợp lệ.']);

    $name = trim($d['name'] ?? '');
    $phone = trim($d['phone'] ?? '');
    $date = $d['date'] ?? '';
    $time = $d['time'] ?? '';
    $guests = (int)($d['guests'] ?? 0);
    $area = trim($d['area'] ?? '');
    $tableCode = trim($d['table'] ?? '');
    $note = trim($d['note'] ?? '');

    if ($name === '' || mb_strlen($name)>100) out(422,['success'=>false,'message'=>'Vui lòng nhập họ tên hợp lệ.']);
    if (!preg_match('/^[0-9+ .()-]{9,15}$/',$phone)) out(422,['success'=>false,'message'=>'Số điện thoại chưa hợp lệ.']);
    $dt = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date || $date < date('Y-m-d')) out(422,['success'=>false,'message'=>'Ngày đặt bàn không hợp lệ.']);
    if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/',$time)) out(422,['success'=>false,'message'=>'Giờ đặt bàn không hợp lệ.']);
    if ($guests < 1 || $guests > 20 || $area === '' || $tableCode === '') out(422,['success'=>false,'message'=>'Vui lòng chọn số khách, khu vực và bàn.']);
    if (mb_strlen($note)>500) out(422,['success'=>false,'message'=>'Ghi chú quá dài.']);

    $userId = !empty($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
    $pdo->beginTransaction();

    $tableStmt = $pdo->prepare("SELECT id, table_code, area, capacity, status FROM restaurant_tables WHERE table_code=? FOR UPDATE");
    $tableStmt->execute([$tableCode]);
    $table = $tableStmt->fetch();
    if (!$table || $table['status'] !== 'available' || $table['area'] !== $area || (int)$table['capacity'] < $guests) {
        $pdo->rollBack();
        out(409,['success'=>false,'message'=>'Bàn vừa chọn không còn phù hợp hoặc không khả dụng. Vui lòng tải lại sơ đồ bàn.']);
    }

    // Một bàn chỉ được đặt một lượt trong khoảng cách dưới 2 giờ.
    // So sánh DATETIME đầy đủ để xử lý chính xác cả trường hợp qua ngày.
    // Khóa bản ghi restaurant_tables ở trên giúp tuần tự hóa các yêu cầu
    // đặt cùng một bàn, tránh hai khách đặt đồng thời.
    $conflict = $pdo->prepare("
      SELECT COUNT(*) FROM bookings
      WHERE table_id = ?
        AND status IN ('pending_deposit','confirmed','seated')
        AND ABS(TIMESTAMPDIFF(
          SECOND,
          TIMESTAMP(booking_date, booking_time),
          TIMESTAMP(?, ?)
        )) < 7200
    ");
    $conflict->execute([(int)$table['id'], $date, $time . ':00']);
    if ((int)$conflict->fetchColumn() > 0) {
        $pdo->rollBack();
        out(409,['success'=>false,'message'=>'Bàn này đã có lượt đặt gần thời gian đã chọn. Vui lòng chọn bàn hoặc giờ khác.']);
    }

    $code = 'BK'.date('ymd').strtoupper(bin2hex(random_bytes(2)));
    $ins = $pdo->prepare("
      INSERT INTO bookings
      (booking_code,user_id,table_id,customer_name,customer_phone,booking_date,booking_time,guest_count,area,table_label,note,deposit_amount,deposit_status,status)
      VALUES (?,?,?,?,?,?,?,?,?,?,?,100000,'unpaid','pending_deposit')
    ");
    $ins->execute([$code,$userId,(int)$table['id'],$name,$phone,$date,$time.':00',$guests,$area,$tableCode,$note ?: null]);
    $bookingId = (int)$pdo->lastInsertId();
    // Ưu đãi banner chỉ được đánh dấu đủ điều kiện khi khách thực sự đặt từ CTA chiến dịch,
    // nhóm tối thiểu 4 người và giờ đặt nằm trong [17:00, 19:00).
    $happyHourEligible = (($d['specialOffer'] ?? '') === 'HAPPYHOUR15') && $guests >= 4 && $time >= '17:00' && $time < '19:00';

    $pay = $pdo->prepare("INSERT INTO booking_payments (booking_id,amount,method,status) VALUES (?,100000,'demo','pending')");
    $pay->execute([$bookingId]);
    $pdo->commit();

    out(201,['success'=>true,'message'=>'Đã lưu yêu cầu đặt bàn.','booking'=>[
      'id'=>$bookingId,'code'=>$code,'name'=>$name,'phone'=>$phone,'date'=>$date,'time'=>$time,
      'guests'=>$guests,'area'=>$area,'table'=>$tableCode,'note'=>$note,'deposit'=>100000,'status'=>'pending_deposit','specialOfferEligible'=>$happyHourEligible,'specialOfferCode'=>$happyHourEligible?'HAPPYHOUR15':null
    ]]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('Create booking error: '.$e->getMessage());
    out(500,['success'=>false,'message'=>'Không thể lưu đặt bàn vào cơ sở dữ liệu. Vui lòng thử lại.']);
}
