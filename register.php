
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
$success = '';
$fullName = '';
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // 1. Kiểm tra dữ liệu
    if ($fullName === '' || $email === '' || $phone === ''
        || $password === '' || $confirmPassword === '') {
        $error = 'Vui lòng nhập đầy đủ thông tin.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Địa chỉ email không hợp lệ.';
    } elseif (strlen($fullName) > 100 || strlen($email) > 190
        || strlen($phone) > 20) {
        $error = 'Thông tin nhập vào quá dài.';
    } elseif (!preg_match('/^[0-9+\s().-]{8,20}$/', $phone)) {
        $error = 'Số điện thoại không hợp lệ.';
    } elseif (strlen($password) < 8) {
        $error = 'Mật khẩu phải có ít nhất 8 ký tự.';
    } elseif ($password !== $confirmPassword) {
        $error = 'Mật khẩu xác nhận không khớp.';
    } else {
        try {
            // 2. Kiểm tra email đã được đăng ký chưa
            $check = $pdo->prepare(
                'SELECT id FROM users WHERE email = ? LIMIT 1'
            );
            $check->execute([$email]);

            if ($check->fetch()) {
                $error = 'Email này đã được đăng ký.';
            } else {
                // 3. Tạo tài khoản và hồ sơ khách hàng
                $pdo->beginTransaction();

                $passwordHash = password_hash(
                    $password,
                    PASSWORD_DEFAULT
                );

                $stmt = $pdo->prepare(
                    "INSERT INTO users
                    (full_name, email, phone, password_hash, role, status)
                    VALUES (?, ?, ?, ?, 'customer', 'active')"
                );

                $stmt->execute([
                    $fullName,
                    $email,
                    $phone,
                    $passwordHash
                ]);

                $userId = (int) $pdo->lastInsertId();

                $customer = $pdo->prepare(
                    'INSERT INTO customers (user_id)
                     VALUES (?)'
                );
                $customer->execute([$userId]);

                $pdo->commit();

                $_SESSION['user'] = [
                    'id' => $userId,
                    'full_name' => $fullName,
                    'email' => $email,
                    'role' => 'customer'
                ];
                session_regenerate_id(true);
                $success = 'Đăng ký tài khoản thành công!';
                $fullName = '';
                $email = '';
                $phone = '';
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            // Xử lý trường hợp hai yêu cầu đăng ký cùng email
            if ($e->getCode() === '23000') {
                $error = 'Email đã tồn tại hoặc dữ liệu bị trùng.';
            } else {
                error_log($e->getMessage());
                $error = 'Không thể đăng ký lúc này. Vui lòng thử lại.';
            }
        }
    }
}

function e($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Đăng ký - The Riverside</title>
    <link rel="stylesheet" href="css/style.css">
</head>
<body>

<header class="header">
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
            <a class="btn btn-gold" href="login.php">Đăng nhập</a>
        </nav>
    </div>
</header>

<main class="form-page">
    <div class="form-card">
        <h1>Đăng ký tài khoản</h1>

        <?php if ($error !== ''): ?>
            <div role="alert"
                 style="padding:12px;margin-bottom:16px;
                        background:#fee2e2;color:#991b1b;border-radius:8px">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ''): ?>
            <div role="status"
                 style="padding:12px;margin-bottom:16px;
                        background:#dcfce7;color:#166534;border-radius:8px">
                <?= e($success) ?>
                <p style="margin-top:10px">
                    <a class="text-link" href="login.php">
                        Vào trang chủ
                    </a>
                </p>
            </div>
        <?php endif; ?>

        <form action="register.php" method="POST">
            <div class="form-group">
                <label for="full_name">Họ tên</label>
                <input class="input" id="full_name"
                       type="text" name="full_name"
                       maxlength="100" autocomplete="name"
                       value="<?= e($fullName) ?>" required>
            </div>

            <div class="form-group">
                <label for="email">Email</label>
                <input class="input" id="email"
                       type="email" name="email"
                       maxlength="190" autocomplete="email"
                       value="<?= e($email) ?>" required>
            </div>

            <div class="form-group">
                <label for="phone">Số điện thoại</label>
                <input class="input" id="phone"
                       type="tel" name="phone"
                       maxlength="20" autocomplete="tel"
                       value="<?= e($phone) ?>" required>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="password">Mật khẩu</label>
                    <input class="input" id="password"
                           type="password" name="password"
                           minlength="8" autocomplete="new-password"
                           required>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Xác nhận</label>
                    <input class="input" id="confirm_password"
                           type="password" name="confirm_password"
                           minlength="8" autocomplete="new-password"
                           required>
                </div>
            </div>

            <div class="form-group" style="display:flex;align-items:center;gap:9px;margin:4px 0 18px">
                <input id="remember_me" name="remember_me" type="checkbox" value="1" checked style="width:18px;height:18px;accent-color:#b98937">
                <label for="remember_me" style="margin:0;cursor:pointer">Nhớ tôi (duy trì đăng nhập trong 30 ngày)</label>
            </div>

            <button class="btn btn-gold" type="submit" style="width:100%">
                Tạo tài khoản
            </button>
        </form>

        <p style="text-align:center;margin-top:18px">
            Đã có tài khoản?
            <a class="text-link" href="login.php">Đăng nhập</a>
        </p>
    </div>
</main>

<footer class="footer">
    <div class="container footer-grid">
        <div>
            <div class="logo" style="color:white">
                The Riverside<small>RESTAURANT</small>
            </div>
            <p>Không gian ẩm thực hiện đại, phục vụ
               những món ăn được chọn lọc từ nguyên liệu tươi ngon.</p>
        </div>
        <div>
            <h3>Khám phá</h3>
            <p><a href="menu.html">Thực đơn</a></p>
            <p><a href="booking.html">Đặt bàn</a></p>
            <p><a href="search.html">Tìm kiếm</a></p>
        </div>
        <div>
            <h3>Liên hệ</h3>
            <p>123 Nguyễn Văn Linh, TP.HCM</p>
            <p>028 1234 5678</p>
        </div>
        <div>
            <h3>Giờ mở cửa</h3>
            <p>10:00 - 22:00</p>
            <p>Tất cả các ngày trong tuần</p>
        </div>
    </div>
</footer>

<script src="js/auth.js"></script></body>
</html>
