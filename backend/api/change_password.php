<?php
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

function passwordResponse(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (int)($_SESSION['user']['id'] ?? 0);
if ($userId < 1) passwordResponse(401, ['success'=>false, 'message'=>'Vui lòng đăng nhập lại.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    passwordResponse(405, ['success'=>false, 'message'=>'Phương thức không được hỗ trợ.']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) passwordResponse(400, ['success'=>false, 'message'=>'Dữ liệu không hợp lệ.']);

$currentPassword = (string)($input['current_password'] ?? '');
$newPassword = (string)($input['new_password'] ?? '');

if ($currentPassword === '' || $newPassword === '') {
    passwordResponse(422, ['success'=>false, 'message'=>'Vui lòng nhập đầy đủ mật khẩu.']);
}
if (strlen($newPassword) < 8) {
    passwordResponse(422, ['success'=>false, 'message'=>'Mật khẩu mới phải có ít nhất 8 ký tự.']);
}
if ($currentPassword === $newPassword) {
    passwordResponse(422, ['success'=>false, 'message'=>'Mật khẩu mới phải khác mật khẩu hiện tại.']);
}

try {
    $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user || !password_verify($currentPassword, $user['password_hash'])) {
        passwordResponse(422, ['success'=>false, 'message'=>'Mật khẩu hiện tại không chính xác.']);
    }

    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    $update = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ? AND status = 'active'");
    $update->execute([$newHash, $userId]);

    passwordResponse(200, ['success'=>true, 'message'=>'Đổi mật khẩu thành công.']);
} catch (Throwable $e) {
    error_log('Change password API error: '.$e->getMessage());
    passwordResponse(500, ['success'=>false, 'message'=>'Không thể cập nhật mật khẩu. Vui lòng thử lại.']);
}
