<?php
ini_set('session.gc_maxlifetime', '2592000');
$cookieParams = session_get_cookie_params();
session_set_cookie_params([
    'lifetime' => 0,
    'path' => $cookieParams['path'],
    'domain' => $cookieParams['domain'],
    'secure' => $cookieParams['secure'],
    'httponly' => true,
    'samesite' => 'Lax'
]);
session_start();

require_once __DIR__ . '/backend/config/database.php';

if (empty($_SESSION['csrf_forgot'])) {
    $_SESSION['csrf_forgot'] = bin2hex(random_bytes(32));
}

$error = '';
$success = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string)($_POST['csrf'] ?? '');
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $phone = trim((string)($_POST['phone'] ?? ''));
    $newPassword = (string)($_POST['new_password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if (!hash_equals($_SESSION['csrf_forgot'], $csrf)) {
        $error = 'Phiên làm việc đã hết hạn. Vui lòng tải lại trang và thử lại.';
    } elseif ($email === '' || $phone === '' || $newPassword === '' || $confirmPassword === '') {
        $error = 'Vui lòng nhập đầy đủ thông tin.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Địa chỉ email không hợp lệ.';
    } elseif (!preg_match('/^[0-9+\s().-]{8,20}$/', $phone)) {
        $error = 'Số điện thoại không hợp lệ.';
    } elseif (strlen($newPassword) < 8) {
        $error = 'Mật khẩu mới phải có ít nhất 8 ký tự.';
    } elseif ($newPassword !== $confirmPassword) {
        $error = 'Mật khẩu xác nhận không khớp.';
    } else {
        try {
            $stmt = $pdo->prepare(
                "SELECT id, phone, role, status
                 FROM users
                 WHERE email = ? AND status = 'active'
                 LIMIT 1"
            );
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            $inputPhoneDigits = preg_replace('/\D+/', '', $phone);
            $storedPhoneDigits = $user ? preg_replace('/\D+/', '', (string)($user['phone'] ?? '')) : '';

            if (!$user || $user['role'] !== 'customer' || $storedPhoneDigits === '' || !hash_equals($storedPhoneDigits, $inputPhoneDigits)) {
                $error = 'Email hoặc số điện thoại không khớp với tài khoản khách hàng đang hoạt động.';
            } else {
                $hash = password_hash($newPassword, PASSWORD_DEFAULT);
                $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
                $update->execute([$hash, (int)$user['id']]);

                $_SESSION['csrf_forgot'] = bin2hex(random_bytes(32));
                $success = 'Đặt lại mật khẩu thành công! Anh/chị có thể đăng nhập bằng mật khẩu mới.';
                $email = '';
                $phone = '';
            }
        } catch (Throwable $e) {
            error_log('Forgot password error: ' . $e->getMessage());
            $error = 'Không thể xử lý yêu cầu lúc này. Vui lòng thử lại sau.';
        }
    }
}

function e($v) {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Quên mật khẩu - The Riverside</title>
    <link rel="stylesheet" href="css/style.css?v=2">
</head>
<body>

<header class="header">
    <button class="menu-toggle" aria-label="Mở menu">☰</button>
    <div class="container nav">
        <a href="index.html" class="logo">
            The Riverside<small>RESTAURANT</small>
        </a>

        <nav class="nav-links">
            <a href="index.html">Trang chủ</a>
            <a href="menu.html">Thực đơn</a>
            <a href="search.html">Tìm kiếm</a>
            <a href="booking.html">Đặt bàn</a>
            <a href="profile.html">Tài khoản</a>
        </nav>

        <nav class="nav-btn">
            <a class="btn btn-gold" href="register.php">Đăng ký</a>
            <a class="btn btn-outline" href="login.php">Đăng nhập</a>
        </nav>
    </div>
</header>

<main class="form-page">
    <div class="form-card">
        <h1>Quên mật khẩu</h1>

        <?php if ($error !== ''): ?>
            <p role="alert"
               style="padding:12px;margin-bottom:16px;
                      background:#fee2e2;color:#991b1b;border-radius:8px">
                <?= e($error) ?>
            </p>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <div role="status"
                 style="padding:12px;margin-bottom:16px;
                        background:#dcfce7;color:#166534;border-radius:8px">
                <?= e($success) ?>
                <p style="margin-top:10px">
                    <a class="text-link" href="login.php">Quay lại trang đăng nhập</a>
                </p>
            </div>
        <?php endif; ?>

        <form method="POST" action="forgot-password.php">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_forgot']) ?>">

            <div class="form-group">
                <label for="email">Email đã đăng ký</label>
                <input class="input" id="email" name="email" type="email"
                       maxlength="190" autocomplete="email"
                       value="<?= e($email) ?>" required>
            </div>

            <div class="form-group">
                <label for="phone">Số điện thoại xác minh</label>
                <input class="input" id="phone" name="phone" type="tel"
                       maxlength="20" autocomplete="tel"
                       value="<?= e($phone) ?>" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="new_password">Mật khẩu mới</label>
                    <input class="input" id="new_password" name="new_password"
                           type="password" minlength="8" autocomplete="new-password" required>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Xác nhận mật khẩu</label>
                    <input class="input" id="confirm_password" name="confirm_password"
                           type="password" minlength="8" autocomplete="new-password" required>
                </div>
            </div>

            <button class="btn btn-gold" type="submit" style="width:100%">
                Đặt lại mật khẩu
            </button>
        </form>

        <p style="text-align:center;margin-top:18px">
            Nhớ lại mật khẩu? <a class="text-link" href="login.php">Đăng nhập</a>
        </p>
    </div>
</main>

<script src="js/auth.js"></script>
</body>
</html>
