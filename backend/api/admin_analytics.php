<?php
// Dashboard và báo cáo thống kê — dữ liệu tổng hợp trực tiếp từ CSDL.
ini_set('session.gc_maxlifetime', '2592000');
session_start();
header('Content-Type: application/json; charset=utf-8');
function respond($data, $status=200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
if (empty($_SESSION['user']['id'])) respond(['success'=>false,'message'=>'Vui lòng đăng nhập.'],401);
if (($_SESSION['user']['role'] ?? '') !== 'admin') respond(['success'=>false,'message'=>'Bạn không có quyền truy cập.'],403);
require_once __DIR__ . '/../config/database.php';

function validDate($v) {
    if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) return false;
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    return $d && $d->format('Y-m-d') === $v;
}
function invoiceCondition() {
    // Báo cáo doanh thu chỉ ghi nhận các đơn đã hoàn thành.
    // Áp dụng như nhau cho COD, ngân hàng và MoMo.
    return "o.order_status = 'completed'";
}
try {
    $type = $_GET['type'] ?? 'dashboard';
    $today = date('Y-m-d');
    if ($type === 'dashboard') {
        $from = date('Y-m-d', strtotime('-6 days', strtotime($today)));
        $to = $today;
    } elseif ($type === 'report') {
        $from = $_GET['from'] ?? date('Y-m-01');
        $to = $_GET['to'] ?? $today;
        if (!validDate($from) || !validDate($to) || $from > $to) {
            respond(['success'=>false,'message'=>'Khoảng ngày không hợp lệ.'],422);
        }
        if ((strtotime($to)-strtotime($from))/86400 > 366) {
            respond(['success'=>false,'message'=>'Vui lòng chọn khoảng thời gian không quá 1 năm.'],422);
        }
    } else {
        respond(['success'=>false,'message'=>'Loại báo cáo không hợp lệ.'],400);
    }

    $rev = invoiceCondition();
    $params = [$from, $to];
    $stmt = $pdo->prepare("SELECT
        COALESCE(SUM(CASE WHEN $rev THEN o.total_amount ELSE 0 END),0) revenue,
        COALESCE(SUM(CASE WHEN $rev AND o.payment_status='paid' THEN o.total_amount ELSE 0 END),0) paid_amount,
        COALESCE(SUM(CASE WHEN $rev AND o.payment_status IN ('unpaid','pending') THEN o.total_amount ELSE 0 END),0) outstanding_amount,
        SUM(o.order_status='completed') order_count,
        SUM(o.order_status='pending') pending_orders,
        SUM(o.order_status='confirmed') confirmed_orders,
        SUM(o.order_status='preparing') preparing_orders,
        SUM(o.order_status='ready') ready_orders,
        SUM(o.order_status='delivering') delivering_orders,
        SUM(o.order_status='completed') completed_orders,
        SUM(o.order_status='cancelled') cancelled_orders
        FROM orders o WHERE DATE(o.created_at) BETWEEN ? AND ?");
    $stmt->execute($params); $orderStats = $stmt->fetch();

    $stmt = $pdo->prepare("SELECT COUNT(*) booking_count,
        SUM(status='pending_deposit') pending_bookings,
        SUM(status='confirmed') confirmed_bookings,
        SUM(status='seated') seated_bookings,
        SUM(status='completed') completed_bookings,
        SUM(status='cancelled') cancelled_bookings,
        SUM(status='no_show') no_show_bookings,
        COALESCE(SUM(CASE WHEN deposit_status='paid' THEN deposit_amount ELSE 0 END),0) deposits_received
        FROM bookings WHERE booking_date BETWEEN ? AND ?");
    $stmt->execute($params); $bookingStats = $stmt->fetch();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role='customer' AND DATE(created_at) BETWEEN ? AND ?");
    $stmt->execute($params); $newCustomers = (int)$stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT DATE(o.created_at) day,
        COALESCE(SUM(CASE WHEN $rev THEN o.total_amount ELSE 0 END),0) revenue,
        COUNT(*) orders
        FROM orders o WHERE DATE(o.created_at) BETWEEN ? AND ?
          AND o.order_status = 'completed'
        GROUP BY DATE(o.created_at) ORDER BY day");
    $stmt->execute($params); $daily = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT oi.food_name,
        SUM(oi.quantity) quantity,
        SUM(oi.line_total) gross_sales
        FROM order_items oi JOIN orders o ON o.id=oi.order_id
        WHERE DATE(o.created_at) BETWEEN ? AND ?
          AND $rev
        GROUP BY oi.food_id,oi.food_name
        ORDER BY quantity DESC,gross_sales DESC LIMIT 10");
    $stmt->execute($params); $topFoods = $stmt->fetchAll();

    $orderLimit = $type === 'dashboard' ? 'LIMIT 8' : '';
    $stmt = $pdo->prepare("SELECT o.order_code,o.customer_name,o.total_amount,o.payment_method,o.payment_status,o.order_status,o.created_at
        FROM orders o WHERE DATE(o.created_at) BETWEEN ? AND ?
          AND o.order_status = 'completed'
        ORDER BY o.created_at DESC $orderLimit");
    $stmt->execute($params); $recentOrders = $stmt->fetchAll();

    // Phân loại hóa đơn đã hoàn thành theo phương thức thanh toán.
    $stmt = $pdo->prepare("SELECT
        o.payment_method,
        COUNT(*) invoice_count,
        COALESCE(SUM(o.total_amount),0) invoice_total,
        SUM(o.payment_status='paid') paid_count,
        COALESCE(SUM(CASE WHEN o.payment_status='paid' THEN o.total_amount ELSE 0 END),0) paid_total,
        SUM(o.payment_status IN ('unpaid','pending')) unpaid_count,
        COALESCE(SUM(CASE WHEN o.payment_status IN ('unpaid','pending') THEN o.total_amount ELSE 0 END),0) unpaid_total
        FROM orders o
        WHERE DATE(o.created_at) BETWEEN ? AND ?
          AND o.order_status = 'completed'
        GROUP BY o.payment_method
        ORDER BY invoice_total DESC");
    $stmt->execute($params); $paymentMethodStats = $stmt->fetchAll();

    $stmt = $pdo->prepare("SELECT b.booking_code,b.customer_name,b.booking_date,b.booking_time,b.guest_count,b.table_label,b.status
        FROM bookings b WHERE b.booking_date BETWEEN ? AND ?
        ORDER BY b.booking_date DESC,b.booking_time DESC LIMIT 8");
    $stmt->execute($params); $recentBookings = $stmt->fetchAll();

    // Demo mode: chỉ hiển thị số liệu minh họa khi khoảng thời gian được chọn hoàn toàn chưa có đơn và lượt đặt bàn thật.
    $isDemo = ((int)$orderStats['order_count'] === 0 && (int)$bookingStats['booking_count'] === 0);
    if ($isDemo) {
        $demoDay1 = $from;
        $demoDay2 = $to;
        $sampleOrders = [
            ['order_code'=>'DEMO-001','customer_name'=>'Nguyễn Minh Anh','total_amount'=>520000,'payment_method'=>'banking','payment_status'=>'paid','order_status'=>'completed','created_at'=>$demoDay1.' 11:20:00'],
            ['order_code'=>'DEMO-002','customer_name'=>'Trần Hoàng Nam','total_amount'=>760000,'payment_method'=>'ewallet','payment_status'=>'paid','order_status'=>'completed','created_at'=>$demoDay2.' 18:35:00'],
            ['order_code'=>'DEMO-003','customer_name'=>'Lê Thu Hà','total_amount'=>420000,'payment_method'=>'cod','payment_status'=>'unpaid','order_status'=>'confirmed','created_at'=>$demoDay2.' 19:10:00']
        ];
        $sampleBookings = [
            ['booking_code'=>'DEMO-B01','customer_name'=>'Phạm Gia Bảo','booking_date'=>$demoDay2,'booking_time'=>'18:30:00','guest_count'=>4,'table_label'=>'Bàn 01','status'=>'confirmed'],
            ['booking_code'=>'DEMO-B02','customer_name'=>'Đỗ Ngọc Mai','booking_date'=>$demoDay2,'booking_time'=>'19:00:00','guest_count'=>2,'table_label'=>'Sân 02','status'=>'pending_deposit']
        ];
        $orderStats['revenue']=1280000; $orderStats['paid_amount']=1280000; $orderStats['outstanding_amount']=0; $orderStats['order_count']=2;
        $orderStats['pending_orders']=0; $orderStats['confirmed_orders']=0;
        $orderStats['preparing_orders']=0; $orderStats['ready_orders']=0;
        $orderStats['delivering_orders']=0; $orderStats['completed_orders']=2; $orderStats['cancelled_orders']=0;
        $bookingStats['booking_count']=2; $bookingStats['pending_bookings']=1;
        $bookingStats['confirmed_bookings']=1; $bookingStats['seated_bookings']=0;
        $bookingStats['completed_bookings']=0; $bookingStats['cancelled_bookings']=0;
        $bookingStats['no_show_bookings']=0; $bookingStats['deposits_received']=100000;
        $newCustomers=2;
        $daily=[
            ['day'=>$demoDay1,'revenue'=>520000,'orders'=>1],
            ['day'=>$demoDay2,'revenue'=>760000,'orders'=>1]
        ];
        $topFoods=[
            ['food_name'=>'Bò Wagyu nướng','quantity'=>2,'gross_sales'=>900000],
            ['food_name'=>'Cá hồi áp chảo','quantity'=>1,'gross_sales'=>420000],
            ['food_name'=>'Mì Ý hải sản','quantity'=>1,'gross_sales'=>380000]
        ];
        $recentOrders=array_values(array_filter($sampleOrders, fn($x) => $x['order_status'] === 'completed'));
        $paymentMethodStats=[['payment_method'=>'banking','invoice_count'=>1,'invoice_total'=>520000,'paid_count'=>1,'paid_total'=>520000,'unpaid_count'=>0,'unpaid_total'=>0],['payment_method'=>'ewallet','invoice_count'=>1,'invoice_total'=>760000,'paid_count'=>1,'paid_total'=>760000,'unpaid_count'=>0,'unpaid_total'=>0]];
        $recentBookings=$sampleBookings;
    }

    $result = [
        'success'=>true,'is_demo'=>$isDemo,
        'demo_notice'=>$isDemo?'ĐANG HIỂN THỊ DỮ LIỆU DEMO — chưa phải số liệu phát sinh thực tế.':'',
        'period'=>['from'=>$from,'to'=>$to],
        'summary'=>[
            'revenue'=>(float)$orderStats['revenue'],
            'paid_amount'=>(float)$orderStats['paid_amount'],
            'outstanding_amount'=>(float)$orderStats['outstanding_amount'],
            'order_count'=>(int)$orderStats['order_count'],
            'pending_orders'=>(int)$orderStats['pending_orders'],
            'completed_orders'=>(int)$orderStats['completed_orders'],
            'booking_count'=>(int)$bookingStats['booking_count'],
            'pending_bookings'=>(int)$bookingStats['pending_bookings'],
            'confirmed_bookings'=>(int)$bookingStats['confirmed_bookings'],
            'seated_bookings'=>(int)$bookingStats['seated_bookings'],
            'completed_bookings'=>(int)$bookingStats['completed_bookings'],
            'deposits_received'=>(float)$bookingStats['deposits_received'],
            'new_customers'=>$newCustomers
        ],
        'order_status'=>[
            'pending'=>(int)$orderStats['pending_orders'],'confirmed'=>(int)$orderStats['confirmed_orders'],
            'preparing'=>(int)$orderStats['preparing_orders'],'ready'=>(int)$orderStats['ready_orders'],
            'delivering'=>(int)$orderStats['delivering_orders'],'completed'=>(int)$orderStats['completed_orders'],
            'cancelled'=>(int)$orderStats['cancelled_orders']
        ],
        'booking_status'=>[
            'pending_deposit'=>(int)$bookingStats['pending_bookings'],'confirmed'=>(int)$bookingStats['confirmed_bookings'],
            'seated'=>(int)$bookingStats['seated_bookings'],'completed'=>(int)$bookingStats['completed_bookings'],
            'cancelled'=>(int)$bookingStats['cancelled_bookings'],'no_show'=>(int)$bookingStats['no_show_bookings']
        ],
        'daily'=>$daily,'top_foods'=>$topFoods,
        'payment_method_stats'=>$paymentMethodStats,
        'recent_orders'=>$recentOrders,'recent_bookings'=>$recentBookings
    ];
    respond($result);
} catch (Throwable $e) {
    error_log('Admin analytics error: '.$e->getMessage());
    respond(['success'=>false,'message'=>'Không thể tổng hợp báo cáo. Kiểm tra cấu trúc database và error_log của XAMPP.'],500);
}
