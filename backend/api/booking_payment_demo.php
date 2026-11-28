<?php
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405); echo json_encode(['success'=>false,'message'=>'Phương thức không hợp lệ.'],JSON_UNESCAPED_UNICODE); exit;
}
if (empty($_SESSION['user']['id'])) {
    http_response_code(401); echo json_encode(['success'=>false,'message'=>'Vui lòng đăng nhập để xác nhận đặt cọc.'],JSON_UNESCAPED_UNICODE); exit;
}
try {
    $d=json_decode(file_get_contents('php://input'),true);
    $code=trim($d['bookingCode'] ?? '');
    if ($code==='') { http_response_code(422); echo json_encode(['success'=>false,'message'=>'Thiếu mã đặt bàn.'],JSON_UNESCAPED_UNICODE); exit; }
    $pdo->beginTransaction();
    $q=$pdo->prepare("SELECT id,status,deposit_status FROM bookings WHERE booking_code=? AND user_id=? FOR UPDATE");
    $q->execute([$code,(int)$_SESSION['user']['id']]);
    $booking=$q->fetch();
    if (!$booking) { $pdo->rollBack(); http_response_code(404); echo json_encode(['success'=>false,'message'=>'Không tìm thấy lượt đặt bàn.'],JSON_UNESCAPED_UNICODE); exit; }
    if ($booking['status']==='cancelled') { $pdo->rollBack(); http_response_code(409); echo json_encode(['success'=>false,'message'=>'Lượt đặt bàn đã bị hủy.'],JSON_UNESCAPED_UNICODE); exit; }
    $pdo->prepare("UPDATE bookings SET deposit_status='paid', status='confirmed' WHERE id=?")->execute([(int)$booking['id']]);
    $pdo->prepare("UPDATE booking_payments SET status='success', paid_at=NOW() WHERE booking_id=? ORDER BY id DESC LIMIT 1")->execute([(int)$booking['id']]);
    $pdo->commit();
    echo json_encode(['success'=>true,'message'=>'Đã ghi nhận đặt cọc mô phỏng.','status'=>'confirmed'],JSON_UNESCAPED_UNICODE);
} catch(Throwable $e) {
    if($pdo->inTransaction()) $pdo->rollBack();
    error_log('Booking demo payment error: '.$e->getMessage());
    http_response_code(500); echo json_encode(['success'=>false,'message'=>'Không thể cập nhật trạng thái đặt cọc.'],JSON_UNESCAPED_UNICODE);
}
