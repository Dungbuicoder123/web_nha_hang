<?php
ini_set('session.gc_maxlifetime', '2592000');
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

function avatarResponse(int $status, array $data): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = (int)($_SESSION['user']['id'] ?? 0);
if ($userId < 1) avatarResponse(401, ['success' => false, 'message' => 'Vui lòng đăng nhập.']);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') avatarResponse(405, ['success' => false, 'message' => 'Phương thức không được hỗ trợ.']);
if (!isset($_FILES['avatar']) || $_FILES['avatar']['error'] !== UPLOAD_ERR_OK) {
    avatarResponse(400, ['success' => false, 'message' => 'Vui lòng chọn ảnh hợp lệ để tải lên.']);
}

$file = $_FILES['avatar'];
if ($file['size'] > 3 * 1024 * 1024) avatarResponse(422, ['success' => false, 'message' => 'Ảnh không được vượt quá 3 MB.']);
if (!is_uploaded_file($file['tmp_name'])) avatarResponse(400, ['success' => false, 'message' => 'Tệp tải lên không hợp lệ.']);

$mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
$extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
if (!isset($extensions[$mime])) avatarResponse(422, ['success' => false, 'message' => 'Chỉ chấp nhận ảnh JPG, PNG hoặc WEBP.']);

$webRoot = dirname(__DIR__, 2);
$uploadDir = $webRoot . '/uploads/avatars';
clearstatcache(true, $uploadDir);

// Chỉ tạo thư mục khi thực sự chưa tồn tại.
if (!is_dir($uploadDir)) {
    if (!@mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        error_log('Avatar API: mkdir failed for ' . $uploadDir . '; parent=' . dirname($uploadDir));
        avatarResponse(500, ['success' => false, 'message' => 'Không thể tạo thư mục lưu ảnh. Kiểm tra error_log của XAMPP.']);
    }
}
clearstatcache(true, $uploadDir);
if (!is_dir($uploadDir)) {
    error_log('Avatar API: upload directory is still missing: ' . $uploadDir);
    avatarResponse(500, ['success' => false, 'message' => 'Không tìm thấy thư mục uploads/avatars tại đường dẫn máy chủ.']);
}
if (!is_writable($uploadDir)) {
    error_log('Avatar API: upload directory is not writable: ' . $uploadDir);
    avatarResponse(500, ['success' => false, 'message' => 'PHP không có quyền ghi vào thư mục uploads/avatars.']);
}

$filename = 'user_' . $userId . '_' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
$destination = $uploadDir . '/' . $filename;
if (!move_uploaded_file($file['tmp_name'], $destination)) {
    error_log('Avatar API: move_uploaded_file failed; destination=' . $destination);
    avatarResponse(500, ['success' => false, 'message' => 'Không thể lưu ảnh. Kiểm tra quyền ghi và cấu hình upload_tmp_dir của PHP.']);
}

$relativePath = 'uploads/avatars/' . $filename;
try {
    $stmt = $pdo->prepare("SELECT avatar_path FROM users WHERE id = ? AND status = 'active' LIMIT 1");
    $stmt->execute([$userId]);
    $old = $stmt->fetchColumn();

    if ($old === false) {
        @unlink($destination);
        avatarResponse(404, ['success' => false, 'message' => 'Không tìm thấy tài khoản.']);
    }

    $stmt = $pdo->prepare("UPDATE users SET avatar_path = ? WHERE id = ? AND status = 'active'");
    $stmt->execute([$relativePath, $userId]);

    if ($old && strpos($old, 'uploads/avatars/') === 0) {
        $oldFile = $webRoot . '/' . $old;
        if (is_file($oldFile)) @unlink($oldFile);
    }

    avatarResponse(200, [
        'success' => true,
        'message' => 'Đã cập nhật ảnh đại diện.',
        'avatar_path' => $relativePath
    ]);
} catch (Throwable $e) {
    @unlink($destination);
    error_log('Avatar upload/database error: ' . $e->getMessage());
    avatarResponse(500, ['success' => false, 'message' => 'Không thể cập nhật ảnh đại diện. Kiểm tra error_log của XAMPP.']);
}
