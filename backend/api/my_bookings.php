<?php
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';
if (empty($_SESSION['user']['id'])) {
    http_response_code(401);
    echo json_encode(['success'=>false,'message'=>'Vui lòng đăng nhập để xem lịch sử đặt bàn.'],JSON_UNESCAPED_UNICODE);
    exit;
}
try {
    $stmt=$pdo->prepare("
      SELECT b.id,b.booking_code,b.customer_name,b.customer_phone,b.booking_date,b.booking_time,
             b.guest_count,b.area,b.table_label,b.note,b.deposit_amount,b.deposit_status,b.status,b.created_at,
             COALESCE(bp.method,'demo') AS payment_method
      FROM bookings b
      LEFT JOIN booking_payments bp ON bp.booking_id=b.id
      WHERE b.user_id=?
      GROUP BY b.id
      ORDER BY b.created_at DESC, b.id DESC
    ");
    $stmt->execute([(int)$_SESSION['user']['id']]);
    echo json_encode(['success'=>true,'bookings'=>$stmt->fetchAll()],JSON_UNESCAPED_UNICODE);
} catch(Throwable $e) {
    error_log('My bookings error: '.$e->getMessage());
    http_response_code(500);
    echo json_encode(['success'=>false,'message'=>'Không thể tải lịch sử đặt bàn.'],JSON_UNESCAPED_UNICODE);
}
