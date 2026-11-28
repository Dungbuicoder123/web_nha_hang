<?php
$rememberMe = ($_SERVER['REQUEST_METHOD'] !== 'POST') || isset($_POST['remember_me']);
ini_set('session.gc_maxlifetime', '2592000'); // 30 ngày
$cookieParams = session_get_cookie_params();
session_set_cookie_params([
    'lifetime' => $rememberMe ? 2592000 : 0,
    'path' => $cookieParams['path'],
    'domain' => $cookieParams['domain'],
    'secure' => $cookieParams['secure'],
    'httponly' => true,
    'samesite' => 'Lax'
]);
session_start();
require_once __DIR__ . '/backend/config/database.php';
$error = '';
$returnParam = (string)($_GET['return'] ?? $_POST['return'] ?? 'index.html');
$bookingCode = trim((string)($_GET['booking'] ?? $_POST['booking'] ?? ''));
$isFoodDetailReturn = preg_match('/^food-detail\.html\?id=[1-9][0-9]*$/', $returnParam);
$returnTo = in_array($returnParam, ['checkout.html', 'deposit.html'], true) ? $returnParam : ($isFoodDetailReturn ? $returnParam : 'index.html');
if ($returnTo === 'deposit.html' && !preg_match('/^BK[0-9]{6}[A-F0-9]{4}$/', $bookingCode)) {
    $returnTo = 'index.html';
    $bookingCode = '';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identity = trim($_POST['identity'] ?? '');
    $password = $_POST['password'] ?? '';
    $stmt = $pdo->prepare("SELECT id, full_name, email, password_hash, role, status FROM users WHERE email = ? LIMIT 1");
    $stmt->execute([$identity]);
    $user = $stmt->fetch();
    if ($user && $user['status'] === 'active' && password_verify($password, $user['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['user'] = ['id'=>(int)$user['id'], 'full_name'=>$user['full_name'], 'email'=>$user['email'], 'role'=>$user['role']];
        if ($returnTo === 'deposit.html' && $bookingCode !== '') {
            // Gắn lượt đặt bàn khách vừa tạo khi chưa đăng nhập vào tài khoản vừa xác thực.
            // Chỉ nhận đặt bàn chưa có chủ sở hữu và còn chờ thanh toán cọc.
            $claim = $pdo->prepare("UPDATE bookings SET user_id=? WHERE booking_code=? AND user_id IS NULL AND status='pending_deposit' AND deposit_status='unpaid'");
            $claim->execute([(int)$user['id'], $bookingCode]);
            if ($claim->rowCount() === 0) {
                $check = $pdo->prepare("SELECT id FROM bookings WHERE booking_code=? AND user_id=? LIMIT 1");
                $check->execute([$bookingCode, (int)$user['id']]);
                if (!$check->fetchColumn()) {
                    $error = 'Không thể liên kết lượt đặt bàn. Vui lòng kiểm tra lại mã đặt bàn.';
                    unset($_SESSION['user']);
                }
            }
        }
        if ($error === '') {
            $destination = $returnTo === 'deposit.html' ? 'deposit.html' : $returnTo;
            header('Location: ' . $destination); exit;
        }
    }
    $error = 'Email hoặc mật khẩu không đúng, hoặc tài khoản đã bị khóa.';
}
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng nhập - The Riverside</title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        /* Giao diện đăng nhập theo ảnh mẫu */
        body.login-screen { background: var(--cream); }
        .login-header { background:#fffdf9; border-bottom:1px solid #e8dfd3; }
        .login-header .nav {
            width:min(1430px,92%); height:94px; gap:24px;
        }
        .login-header .logo { font-size:32px; line-height:1.05; white-space:nowrap; }
        .login-header .logo small { font-size:12px; letter-spacing:3.5px; margin-top:7px; }
        .login-header .nav-links { gap:24px; font-size:19px; }
        .login-header .nav-btn { gap:14px; }
        .login-header .nav-btn .btn {
            min-width:130px; min-height:62px; display:inline-flex;
            align-items:center; justify-content:center; font-size:18px;
            border-radius:9px; padding:12px 24px;
        }
        .login-main {
            min-height:calc(100vh - 94px); display:flex; justify-content:center;
            align-items:flex-start; padding:62px 20px 70px;
        }
        .login-card {
            width:min(606px,100%); background:#fff; padding:38px 43px 44px;
            border-radius:16px; box-shadow:0 10px 35px rgba(60,42,25,.08);
        }
        .login-card h1 {
            text-align:center; color:var(--brown); font:40px Georgia,serif;
            margin:0 0 28px;
        }
        .login-card .form-group { margin-bottom:19px; }
        .login-card .form-group label {
            display:block; font-size:19px; font-weight:700; margin-bottom:9px;
        }
        .login-card .input {
            width:100%; height:53px; padding:12px 16px; font-size:16px;
            border:1px solid #e8dfd3; border-radius:9px; background:#fff;
        }
        .login-card .input:focus {
            outline:2px solid rgba(184,137,60,.22); border-color:var(--gold);
        }
        .login-options {
            display:flex; align-items:center; justify-content:space-between;
            gap:12px; margin:2px 0 22px; font-size:18px;
        }
        .login-remember { display:flex; align-items:center; gap:10px; }
        .login-remember input {
            width:21px; height:21px; accent-color:var(--gold); cursor:pointer;
        }
        .login-remember label { margin:0; cursor:pointer; }
        .login-forgot { color:#b9822d; white-space:nowrap; }
        .login-forgot:hover, .login-card .text-link:hover { text-decoration:underline; }
        .login-submit {
            width:100%; min-height:49px; font-size:16px; border-radius:9px;
        }
        .login-register {
            text-align:center; margin:20px 0 0; font-size:19px;
        }
        .login-register .text-link { color:#b9822d; }
        @media(max-width:850px) {
            .login-header .nav { height:auto; min-height:82px; flex-wrap:wrap; padding:12px 0; }
            .login-header .nav-links { order:3; width:100%; justify-content:center; flex-wrap:wrap; }
            .login-header .logo { font-size:26px; }
            .login-header .nav-btn .btn { min-width:0; min-height:46px; font-size:15px; }
            .login-main { min-height:calc(100vh - 82px); padding-top:38px; }
        }
        @media(max-width:520px) {
            .login-card { padding:30px 22px 34px; }
            .login-card h1 { font-size:34px; }
            .login-options { align-items:flex-start; font-size:15px; }
            .login-header .nav-links { gap:14px; font-size:15px; }
            .login-header .nav-btn { gap:8px; }
        }
    </style>
</head>
<body class="login-screen">
<header class="header login-header">
    <div class="container nav">
        <a href="index.html" class="logo">The Riverside<small>RESTAURANT</small></a>
        <nav class="nav-links" aria-label="Điều hướng chính">
            <a href="index.html">Trang chủ</a>
            <a href="menu.html">Thực đơn</a>
            <a href="search.html">Tìm kiếm</a>
            <a href="booking.html">Đặt bàn</a>
        </nav>
        <nav class="nav-btn" aria-label="Tài khoản">
            <a class="btn btn-gold" href="register.php">Đăng ký</a>
            <a class="btn btn-outline" href="login.php" aria-current="page">Đăng nhập</a>
        </nav>
    </div>
</header>

<main class="login-main">
    <section class="login-card" aria-labelledby="login-title">
        <h1 id="login-title">Đăng nhập</h1>

        <?php if($error): ?>
            <p role="alert" style="padding:12px;background:#fee2e2;color:#991b1b;border-radius:8px;margin-bottom:18px">
                <?=e($error)?>
            </p>
        <?php endif; ?>

        <form method="POST" action="login.php">
            <input type="hidden" name="return" value="<?=e($returnTo)?>">
            <input type="hidden" name="booking" value="<?=e($bookingCode)?>">

            <div class="form-group">
                <label for="identity">Email</label>
                <input class="input" id="identity" name="identity" type="email"
                       required autocomplete="username">
            </div>

            <div class="form-group">
                <label for="password">Mật khẩu</label>
                <input class="input" id="password" name="password" type="password"
                       required autocomplete="current-password">
            </div>

            <div class="login-options">
                <div class="login-remember">
                    <input id="remember_me" name="remember_me" type="checkbox" value="1" checked>
                    <label for="remember_me">Nhớ tôi (30 ngày)</label>
                </div>
                <a class="login-forgot" href="forgot-password.php">Quên mật khẩu?</a>
            </div>

            <button class="btn btn-gold login-submit" type="submit">Đăng nhập</button>
        </form>

        <p class="login-register">
            Chưa có tài khoản? <a class="text-link" href="register.php">Đăng ký</a>
        </p>
    </section>
</main>

<script src="js/auth.js"></script>
</body>
</html>
