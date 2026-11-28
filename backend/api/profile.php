<?php
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

function profileResponse(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (int)($_SESSION['user']['id'] ?? 0);
if ($userId < 1) profileResponse(401, ['success' => false, 'message' => 'Vui lòng đăng nhập để xem tài khoản.']);

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $stmt = $pdo->prepare("SELECT id, full_name, email, phone, avatar_path, created_at FROM users WHERE id = ? AND status = 'active' LIMIT 1");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();
        if (!$user) profileResponse(404, ['success' => false, 'message' => 'Không tìm thấy tài khoản.']);
        profileResponse(200, ['success' => true, 'user' => $user]);
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        profileResponse(405, ['success' => false, 'message' => 'Phương thức không được hỗ trợ.']);
    }

    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) profileResponse(400, ['success' => false, 'message' => 'Dữ liệu không hợp lệ.']);
    $fullName = trim($input['full_name'] ?? '');
    $phone = trim($input['phone'] ?? '');
    if ($fullName === '' || mb_strlen($fullName) > 100) profileResponse(422, ['success' => false, 'message' => 'Họ tên phải có từ 1 đến 100 ký tự.']);
    if ($phone === '' || !preg_match('/^[0-9+().\s-]{8,20}$/', $phone)) profileResponse(422, ['success' => false, 'message' => 'Số điện thoại không hợp lệ.']);

    $stmt = $pdo->prepare("UPDATE users SET full_name = ?, phone = ? WHERE id = ? AND status = 'active'");
    $stmt->execute([$fullName, $phone, $userId]);
    $_SESSION['user']['full_name'] = $fullName;
    profileResponse(200, ['success' => true, 'message' => 'Đã cập nhật thông tin cá nhân.', 'user' => ['full_name' => $fullName, 'phone' => $phone]]);
} catch (Throwable $e) {
    error_log('Profile API error: ' . $e->getMessage());
    profileResponse(500, ['success' => false, 'message' => 'Không thể xử lý thông tin tài khoản.']);
}
