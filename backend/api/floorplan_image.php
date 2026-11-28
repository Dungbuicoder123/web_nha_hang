<?php
ini_set('session.gc_maxlifetime', '2592000');
session_start();
header('Content-Type: application/json; charset=utf-8');
function reply(int $code, array $data): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}
// Cho phép khách xem ảnh sơ đồ; các thao tác thay đổi vẫn chỉ dành cho admin.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    if (empty($_SESSION['user']['id'])) reply(401, ['success'=>false,'message'=>'Vui lòng đăng nhập.']);
    if (($_SESSION['user']['role'] ?? '') !== 'admin') reply(403, ['success'=>false,'message'=>'Chỉ admin mới được thay đổi ảnh sơ đồ.']);
}
require_once __DIR__.'/../config/database.php';
try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS restaurant_settings (
        setting_key VARCHAR(100) PRIMARY KEY,
        setting_value TEXT NULL,
        updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $get = $pdo->prepare("SELECT setting_value FROM restaurant_settings WHERE setting_key='floorplan_image' LIMIT 1");
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $get->execute();
        $value = $get->fetchColumn();
        reply(200, ['success'=>true,'image_url'=>$value ?: null]);
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(405, ['success'=>false,'message'=>'Phương thức không được hỗ trợ.']);
    if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') reply(400, ['success'=>false,'message'=>'Yêu cầu không hợp lệ.']);
    $get->execute(); $old = $get->fetchColumn() ?: null;
    $upsert = $pdo->prepare("INSERT INTO restaurant_settings (setting_key,setting_value) VALUES ('floorplan_image',?)
                             ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)");
    if (($_POST['action'] ?? '') === 'remove') {
        $upsert->execute([null]);
        if ($old) {
            $oldPath = realpath(dirname(__DIR__,2).'/'.$old);
            $uploadRoot = realpath(dirname(__DIR__,2).'/uploads/floorplans');
            if ($oldPath && $uploadRoot && str_starts_with($oldPath, $uploadRoot.DIRECTORY_SEPARATOR) && is_file($oldPath)) @unlink($oldPath);
        }
        reply(200, ['success'=>true,'image_url'=>null,'message'=>'Đã khôi phục nền sơ đồ mặc định.']);
    }
    if (!isset($_FILES['floorplan']) || $_FILES['floorplan']['error'] !== UPLOAD_ERR_OK) reply(422, ['success'=>false,'message'=>'Anh hãy chọn một ảnh hợp lệ để tải lên.']);
    $file = $_FILES['floorplan'];
    if ($file['size'] > 8*1024*1024) reply(422, ['success'=>false,'message'=>'Ảnh không được vượt quá 8 MB.']);
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $exts = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    if (!isset($exts[$mime])) reply(422, ['success'=>false,'message'=>'Chỉ hỗ trợ ảnh JPG, PNG hoặc WEBP.']);
    $dir = dirname(__DIR__,2).'/uploads/floorplans';
    if (!is_dir($dir)) {
        if (!@mkdir($dir,0775,true) && !is_dir($dir)) {
            error_log('Floorplan upload: cannot create directory '.$dir);
            reply(500, ['success'=>false,'message'=>'Không tạo được thư mục uploads/floorplans. Anh tạo thư mục này trong thư mục website và cấp quyền ghi cho Apache (chmod -R 777 uploads/floorplans) rồi thử lại.']);
        }
    }
    if (!is_writable($dir)) {
        error_log('Floorplan upload: directory is not writable '.$dir);
        reply(500, ['success'=>false,'message'=>'Thư mục uploads/floorplans chưa có quyền ghi. Mở Terminal tại thư mục website và chạy: chmod -R 777 uploads/floorplans']);
    }
    $name = 'floorplan_'.date('Ymd_His').'_'.bin2hex(random_bytes(4)).'.'.$exts[$mime];
    if (!move_uploaded_file($file['tmp_name'],$dir.'/'.$name)) reply(500, ['success'=>false,'message'=>'Không lưu được ảnh tải lên.']);
    $url = 'uploads/floorplans/'.$name;
    $upsert->execute([$url]);
    if ($old) {
        $oldPath = realpath(dirname(__DIR__,2).'/'.$old);
        $uploadRoot = realpath($dir);
        if ($oldPath && $uploadRoot && str_starts_with($oldPath,$uploadRoot.DIRECTORY_SEPARATOR) && is_file($oldPath)) @unlink($oldPath);
    }
    reply(200, ['success'=>true,'image_url'=>$url,'message'=>'Đã tải ảnh sơ đồ lên thành công.']);
} catch (Throwable $e) {
    error_log('Floorplan image error: '.$e->getMessage());
    reply(500, ['success'=>false,'message'=>'Không thể cập nhật ảnh sơ đồ. Kiểm tra quyền ghi thư mục uploads.']);
}
?>