<?php
// Sửa thông tin này nếu MySQL trên máy anh dùng mật khẩu khác.
$host = '127.0.0.1';
$db   = 'the_riverside_restaurant';
$user = 'root';
$pass = ''; // XAMPP mặc định thường để trống
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
];
try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    http_response_code(500);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'message' => 'Không kết nối được cơ sở dữ liệu. Kiểm tra XAMPP và cấu hình backend/config/database.php.'], JSON_UNESCAPED_UNICODE);
    exit;
}
