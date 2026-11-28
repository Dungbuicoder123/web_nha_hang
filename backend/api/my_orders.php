<?php
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

if (empty($_SESSION['user']['id'])) {
    http_response_code(401);
    echo json_encode(['success'=>false, 'message'=>'Vui lòng đăng nhập để xem lịch sử đơn hàng.'], JSON_UNESCAPED_UNICODE);
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT o.id, o.order_code, o.customer_name, o.customer_phone,
               o.service_location, o.total_amount, o.payment_method,
               o.payment_status, o.order_status, o.created_at,
               GROUP_CONCAT(CONCAT(oi.food_name, ' × ', oi.quantity) ORDER BY oi.id SEPARATOR ', ') AS item_summary
        FROM orders o
        LEFT JOIN order_items oi ON oi.order_id = o.id
        WHERE o.user_id = ?
        GROUP BY o.id
        ORDER BY o.created_at DESC, o.id DESC
    ");
    $stmt->execute([(int)$_SESSION['user']['id']]);
    echo json_encode(['success'=>true, 'orders'=>$stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('My orders error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success'=>false, 'message'=>'Không thể tải lịch sử đơn hàng.'], JSON_UNESCAPED_UNICODE);
}
