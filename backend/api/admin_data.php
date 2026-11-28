
<?php
ini_set('session.gc_maxlifetime', '2592000');
session_start();
header('Content-Type: application/json; charset=utf-8');
function out($data, $status=200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
if (empty($_SESSION['user']['id'])) out(['success'=>false,'message'=>'Vui lòng đăng nhập.'],401);
if (($_SESSION['user']['role'] ?? '') !== 'admin') out(['success'=>false,'message'=>'Bạn không có quyền truy cập.'],403);
require_once __DIR__ . '/../config/database.php';
$type = $_GET['type'] ?? '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input) || !in_array(($input['action'] ?? ''), ['confirm_order','complete_order','add_staff','terminate_staff','restore_staff'], true)) {
        out(['success'=>false,'message'=>'Yêu cầu không hợp lệ.'],400);
    }
    $action = $input['action'];
    if ($action === 'restore_staff') {
        $staffId = (int)($input['staff_id'] ?? 0);
        if ($staffId < 1) out(['success'=>false,'message'=>'Mã nhân viên không hợp lệ.'],422);
        try {
            $pdo->beginTransaction();
            $find = $pdo->prepare("SELECT s.id,s.user_id,s.status
                                   FROM staff s LEFT JOIN users u ON u.id=s.user_id
                                   WHERE s.id=? FOR UPDATE");
            $find->execute([$staffId]);
            $staffMember = $find->fetch();
            if (!$staffMember) {
                $pdo->rollBack();
                out(['success'=>false,'message'=>'Không tìm thấy nhân viên.'],404);
            }
            if ($staffMember['status'] !== 'inactive') {
                $pdo->rollBack();
                out(['success'=>false,'message'=>'Nhân viên không ở trạng thái nghỉ việc.'],409);
            }
            $updateStaff = $pdo->prepare("UPDATE staff SET status='active' WHERE id=?");
            $updateStaff->execute([$staffId]);
            if (!empty($staffMember['user_id'])) {
                $updateUser = $pdo->prepare("UPDATE users SET status='active' WHERE id=? AND role='staff' AND status='locked'");
                $updateUser->execute([(int)$staffMember['user_id']]);
            }
            $pdo->commit();
            out(['success'=>true,'message'=>'Đã hoàn tác: nhân viên được chuyển lại trạng thái đang làm việc và tài khoản được mở khóa.']);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Restore staff error: '.$e->getMessage());
            out(['success'=>false,'message'=>'Không thể hoàn tác thao tác nghỉ việc.'],500);
        }
    }
    if ($action === 'terminate_staff') {
        $staffId = (int)($input['staff_id'] ?? 0);
        if ($staffId < 1) out(['success'=>false,'message'=>'Mã nhân viên không hợp lệ.'],422);
        try {
            $pdo->beginTransaction();
            $find = $pdo->prepare("SELECT s.id,s.user_id,s.status,u.role
                                   FROM staff s LEFT JOIN users u ON u.id=s.user_id
                                   WHERE s.id=? FOR UPDATE");
            $find->execute([$staffId]);
            $staffMember = $find->fetch();
            if (!$staffMember) {
                $pdo->rollBack();
                out(['success'=>false,'message'=>'Không tìm thấy nhân viên.'],404);
            }
            if ($staffMember['status'] === 'inactive') {
                $pdo->rollBack();
                out(['success'=>true,'message'=>'Nhân viên này đã được ghi nhận nghỉ việc trước đó.']);
            }
            $updateStaff = $pdo->prepare("UPDATE staff SET status='inactive' WHERE id=?");
            $updateStaff->execute([$staffId]);
            if (!empty($staffMember['user_id'])) {
                $updateUser = $pdo->prepare("UPDATE users SET status='locked' WHERE id=? AND role='staff'");
                $updateUser->execute([(int)$staffMember['user_id']]);
            }
            $pdo->commit();
            out(['success'=>true,'message'=>'Đã ghi nhận nhân viên nghỉ việc và khóa quyền đăng nhập tài khoản nhân viên.']);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Terminate staff error: '.$e->getMessage());
            out(['success'=>false,'message'=>'Không thể cập nhật trạng thái nghỉ việc.'],500);
        }
    }
    if ($action === 'add_staff') {
        $name = trim((string)($input['full_name'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $phone = trim((string)($input['phone'] ?? ''));
        $position = trim((string)($input['position'] ?? ''));
        $hireDate = trim((string)($input['hire_date'] ?? ''));
        $salaryRaw = $input['salary'] ?? '';
        $password = (string)($input['password'] ?? '');
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $phone === '' || $position === '' || strlen($password) < 8) {
            out(['success'=>false,'message'=>'Vui lòng nhập đủ họ tên, email hợp lệ, số điện thoại, chức vụ và mật khẩu tối thiểu 8 ký tự.'],422);
        }
        if ($hireDate !== '' && !preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $hireDate)) {
            out(['success'=>false,'message'=>'Ngày vào làm không hợp lệ.'],422);
        }
        $salary = ($salaryRaw === '' || $salaryRaw === null) ? null : filter_var($salaryRaw, FILTER_VALIDATE_FLOAT);
        if ($salaryRaw !== '' && ($salary === false || $salary < 0)) out(['success'=>false,'message'=>'Mức lương không hợp lệ.'],422);
        try {
            $pdo->beginTransaction();
            $userStmt = $pdo->prepare("INSERT INTO users (full_name,email,phone,password_hash,role,status) VALUES (?,?,?,?, 'staff','active')");
            $userStmt->execute([$name,$email,$phone,password_hash($password, PASSWORD_DEFAULT)]);
            $userId = (int)$pdo->lastInsertId();
            $staffCode = 'NV' . date('ymd') . strtoupper(bin2hex(random_bytes(2)));
            $staffStmt = $pdo->prepare("INSERT INTO staff (user_id,staff_code,position,hire_date,salary,status) VALUES (?,?,?,?,?,'active')");
            $staffStmt->execute([$userId,$staffCode,$position,($hireDate !== '' ? $hireDate : null),$salary]);
            $pdo->commit();
            out(['success'=>true,'message'=>'Đã thêm nhân viên và tạo tài khoản đăng nhập thành công.','staff_code'=>$staffCode]);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($e->getCode() === '23000') out(['success'=>false,'message'=>'Email đã tồn tại hoặc mã nhân viên bị trùng. Vui lòng kiểm tra lại.'],409);
            error_log('Add staff error: '.$e->getMessage());
            out(['success'=>false,'message'=>'Không thể thêm nhân viên. Kiểm tra cấu trúc database.'],500);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            error_log('Add staff error: '.$e->getMessage());
            out(['success'=>false,'message'=>'Không thể thêm nhân viên.'],500);
        }
    }
    $orderId = (int)($input['order_id'] ?? 0);
    if ($orderId < 1) out(['success'=>false,'message'=>'Mã đơn hàng không hợp lệ.'],422);
    try {
        $check = $pdo->prepare('SELECT order_status,payment_method,payment_status FROM orders WHERE id=? LIMIT 1');
        $check->execute([$orderId]);
        $order = $check->fetch();
        if (!$order) out(['success'=>false,'message'=>'Không tìm thấy đơn hàng.'],404);
        $current = $order['order_status'];
        if ($action === 'confirm_order') {
            if ($current === 'confirmed') out(['success'=>true,'message'=>'Đơn hàng đã được xác nhận trước đó.']);
            if ($current !== 'pending') out(['success'=>false,'message'=>'Chỉ có thể xác nhận đơn đang chờ xác nhận.'],409);
            $update = $pdo->prepare("UPDATE orders SET order_status='confirmed' WHERE id=? AND order_status='pending'");
            $update->execute([$orderId]);
            if ($update->rowCount() !== 1) out(['success'=>false,'message'=>'Đơn hàng vừa được cập nhật ở phiên khác. Hãy tải lại trang.'],409);
            out(['success'=>true,'message'=>'Đã xác nhận đơn hàng thành công.']);
        }
        if ($current === 'completed') out(['success'=>true,'message'=>'Đơn hàng đã hoàn thành trước đó.']);
        if ($current === 'cancelled') out(['success'=>false,'message'=>'Không thể hoàn thành đơn đã hủy.'],409);
        // COD được ghi nhận đã thanh toán khi admin xác nhận đã hoàn tất phục vụ/giao hàng.
        if ($order['payment_method'] === 'cod') {
            $update = $pdo->prepare("UPDATE orders SET order_status='completed',payment_status='paid' WHERE id=? AND order_status NOT IN ('completed','cancelled')");
        } else {
            $update = $pdo->prepare("UPDATE orders SET order_status='completed' WHERE id=? AND order_status NOT IN ('completed','cancelled')");
        }
        $update->execute([$orderId]);
        if ($update->rowCount() !== 1) out(['success'=>false,'message'=>'Đơn hàng vừa được cập nhật ở phiên khác. Hãy tải lại trang.'],409);
        out(['success'=>true,'message'=>'Đã chuyển đơn hàng sang Hoàn thành.']);
    } catch (Throwable $e) {
        error_log('Confirm order error: '.$e->getMessage());
        out(['success'=>false,'message'=>'Không thể cập nhật trạng thái đơn hàng.'],500);
    }
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') out(['success'=>false,'message'=>'Phương thức không được hỗ trợ.'],405);

try {
    if ($type === 'bookings') {
        $sql = "SELECT b.id,b.booking_code,b.customer_name,b.customer_phone,
                       b.booking_date,b.booking_time,b.guest_count,b.area,b.table_label,
                       b.note,b.deposit_amount,b.deposit_status,b.status,b.created_at,
                       rt.table_code,rt.capacity,
                       COALESCE(bp.method,'—') AS payment_method,
                       COALESCE(bp.status,'—') AS payment_record_status,
                       bp.transaction_ref,bp.paid_at
                FROM bookings b
                LEFT JOIN restaurant_tables rt ON rt.id=b.table_id
                LEFT JOIN booking_payments bp ON bp.id=(
                    SELECT MAX(bp2.id) FROM booking_payments bp2 WHERE bp2.booking_id=b.id
                )
                ORDER BY b.booking_date DESC,b.booking_time DESC,b.created_at DESC";
        $rows = $pdo->query($sql)->fetchAll();
        $stats = $pdo->query("SELECT COUNT(*) total,
            SUM(status IN ('pending_deposit')) pending,
            SUM(status IN ('confirmed','seated')) confirmed,
            SUM(status='completed') completed
            FROM bookings")->fetch();
        out(['success'=>true,'rows'=>$rows,'stats'=>$stats]);
    }
    // Keep other admin data endpoints available in this shared API.
    if ($type === 'orders') {
        $sql = "SELECT o.id,o.order_code,o.customer_name,o.customer_phone,o.service_location,
                       o.subtotal,o.discount_amount,o.total_amount,o.payment_method,o.payment_status,
                       o.order_status,o.created_at,
                       COALESCE(GROUP_CONCAT(CONCAT(oi.food_name,' x',oi.quantity) ORDER BY oi.id SEPARATOR ', '),'Chưa có món') AS items
                FROM orders o LEFT JOIN order_items oi ON oi.order_id=o.id
                GROUP BY o.id ORDER BY o.created_at DESC";
        $rows = $pdo->query($sql)->fetchAll();
        $stats = $pdo->query("SELECT COUNT(*) total,SUM(order_status='pending') pending,
            SUM(order_status='completed') completed FROM orders")->fetch();
        out(['success'=>true,'rows'=>$rows,'stats'=>$stats]);
    }
    if ($type === 'customers') {
        $sql = "SELECT u.id,u.full_name,u.email,u.phone,u.status,u.created_at,
                       COUNT(DISTINCT o.id) order_count,COALESCE(SUM(o.total_amount),0) total_spent
                FROM users u LEFT JOIN orders o ON o.user_id=u.id
                WHERE u.role='customer' GROUP BY u.id ORDER BY u.created_at DESC";
        out(['success'=>true,'rows'=>$pdo->query($sql)->fetchAll()]);
    }
    if ($type === 'staff') {
        $sql = "SELECT s.id,s.staff_code,s.position,s.hire_date,s.salary,s.status,
                       u.full_name,u.email,u.phone,u.id user_id
                FROM staff s LEFT JOIN users u ON u.id=s.user_id
                ORDER BY s.created_at DESC,s.id DESC";
        out(['success'=>true,'rows'=>$pdo->query($sql)->fetchAll()]);
    }
    out(['success'=>false,'message'=>'Loại dữ liệu không hợp lệ.'],400);
} catch (Throwable $e) {
    error_log('Admin data API: '.$e->getMessage());
    out(['success'=>false,'message'=>'Không thể tải dữ liệu. Kiểm tra cấu trúc database và error_log của XAMPP.'],500);
}
