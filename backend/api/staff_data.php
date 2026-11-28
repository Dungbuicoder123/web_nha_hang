<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
function respond($data, $code=200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
if (empty($_SESSION['user']['id'])) respond(['success'=>false,'message'=>'Vui lòng đăng nhập.'],401);
$role = strtolower((string)($_SESSION['user']['role'] ?? ''));
if (!in_array($role, ['staff','admin'], true)) respond(['success'=>false,'message'=>'Bạn không có quyền truy cập khu vực nhân viên.'],403);
require_once __DIR__ . '/../config/database.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) respond(['success'=>false,'message'=>'Dữ liệu gửi lên không hợp lệ.'],400);
    $action = $input['action'] ?? '';
    $id = (int)($input['id'] ?? 0);
    if ($id < 1) respond(['success'=>false,'message'=>'Mã dữ liệu không hợp lệ.'],422);
    try {
        if ($action === 'update_order') {
            $status = (string)($input['status'] ?? '');
            $allowed = [
                'pending' => ['confirmed','cancelled'],
                'confirmed' => ['preparing','cancelled'],
                'preparing' => ['ready'],
                'ready' => ['delivering','completed'],
                'delivering' => ['completed']
            ];
            $q = $pdo->prepare("SELECT order_status,payment_method FROM orders WHERE id=? FOR UPDATE");
            $pdo->beginTransaction();
            $q->execute([$id]); $order = $q->fetch(PDO::FETCH_ASSOC);
            if (!$order) { $pdo->rollBack(); respond(['success'=>false,'message'=>'Không tìm thấy đơn hàng.'],404); }
            $current = $order['order_status'];
            if (!isset($allowed[$current]) || !in_array($status,$allowed[$current],true)) {
                $pdo->rollBack(); respond(['success'=>false,'message'=>'Không thể chuyển đơn từ trạng thái hiện tại sang trạng thái đã chọn.'],409);
            }
            if ($status === 'completed' && $order['payment_method'] === 'cod') {
                $u = $pdo->prepare("UPDATE orders SET order_status=?,payment_status='paid' WHERE id=?");
            } else {
                $u = $pdo->prepare("UPDATE orders SET order_status=? WHERE id=?");
            }
            $u->execute([$status,$id]); $pdo->commit();
            respond(['success'=>true,'message'=>'Đã cập nhật trạng thái đơn hàng.']);
        }
        if ($action === 'update_booking') {
            $status = (string)($input['status'] ?? '');
            $allowed = [
                'pending_deposit' => ['confirmed','cancelled'],
                'confirmed' => ['seated','cancelled','no_show'],
                'seated' => ['completed']
            ];
            $pdo->beginTransaction();
            $q = $pdo->prepare("SELECT status FROM bookings WHERE id=? FOR UPDATE");
            $q->execute([$id]); $booking = $q->fetch(PDO::FETCH_ASSOC);
            if (!$booking) { $pdo->rollBack(); respond(['success'=>false,'message'=>'Không tìm thấy đặt bàn.'],404); }
            $current = $booking['status'];
            if (!isset($allowed[$current]) || !in_array($status,$allowed[$current],true)) {
                $pdo->rollBack(); respond(['success'=>false,'message'=>'Không thể chuyển trạng thái đặt bàn này.'],409);
            }
            $u = $pdo->prepare("UPDATE bookings SET status=? WHERE id=?");
            $u->execute([$status,$id]); $pdo->commit();
            respond(['success'=>true,'message'=>'Đã cập nhật trạng thái đặt bàn.']);
        }
        respond(['success'=>false,'message'=>'Thao tác không được hỗ trợ.'],400);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('Staff API update: '.$e->getMessage());
        respond(['success'=>false,'message'=>'Có lỗi xảy ra khi cập nhật dữ liệu.'],500);
    }
}

$type = $_GET['type'] ?? '';
try {
    if ($type === 'dashboard') {
        $orders = $pdo->query("SELECT COUNT(*) total, SUM(order_status='pending') pending,
            SUM(order_status IN ('confirmed','preparing','ready','delivering')) processing,
            SUM(order_status='completed') completed FROM orders")->fetch(PDO::FETCH_ASSOC);
        $bookings = $pdo->query("SELECT COUNT(*) total,
            SUM(status='pending_deposit') pending,
            SUM(status='confirmed') confirmed,
            SUM(status='seated') seated
            FROM bookings")->fetch(PDO::FETCH_ASSOC);
        $today = $pdo->query("SELECT COUNT(*) total FROM bookings WHERE booking_date=CURDATE() AND status IN ('confirmed','seated')")->fetchColumn();
        $recent = $pdo->query("SELECT id,order_code,customer_name,total_amount,order_status,created_at
            FROM orders ORDER BY created_at DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
        respond(['success'=>true,'orders'=>$orders,'bookings'=>$bookings,'today_bookings'=>(int)$today,'recent_orders'=>$recent]);
    }
    if ($type === 'orders') {
        $sql = "SELECT o.id,o.order_code,o.customer_name,o.customer_phone,o.service_location,
                       o.subtotal,o.discount_amount,o.total_amount,o.payment_method,o.payment_status,
                       o.order_status,o.customer_note,o.created_at,
                       COALESCE(GROUP_CONCAT(CONCAT(oi.food_name,' x',oi.quantity) ORDER BY oi.id SEPARATOR ', '),'Chưa có món') items
                FROM orders o LEFT JOIN order_items oi ON oi.order_id=o.id
                GROUP BY o.id ORDER BY o.created_at DESC";
        respond(['success'=>true,'rows'=>$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)]);
    }
    if ($type === 'bookings') {
        $sql = "SELECT b.id,b.booking_code,b.customer_name,b.customer_phone,b.booking_date,b.booking_time,
                       b.guest_count,b.area,b.table_label,b.note,b.deposit_amount,b.deposit_status,b.status,b.created_at
                FROM bookings b ORDER BY b.booking_date DESC,b.booking_time DESC,b.created_at DESC";
        respond(['success'=>true,'rows'=>$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC)]);
    }
    respond(['success'=>false,'message'=>'Loại dữ liệu không hợp lệ.'],400);
} catch (Throwable $e) {
    error_log('Staff API read: '.$e->getMessage());
    respond(['success'=>false,'message'=>'Không thể tải dữ liệu. Vui lòng kiểm tra database.'],500);
}
?>
