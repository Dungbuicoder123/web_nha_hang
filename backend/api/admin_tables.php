<?php
// API quản lý sơ đồ bàn — CHỈ tài khoản có role = 'admin' mới dùng được.
// GET  : trả về toàn bộ bàn (kể cả bàn đang ẩn / bảo trì).
// POST : nhận JSON {tables:[...], deleted:[id,...]} và lưu trong 1 transaction.
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

function out(int $code, array $body): void {
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (empty($_SESSION['user'])) {
    out(401, ['success' => false, 'message' => 'Bạn chưa đăng nhập.']);
}
if (($_SESSION['user']['role'] ?? '') !== 'admin') {
    out(403, ['success' => false, 'message' => 'Chỉ quản lý (admin) mới được chỉnh sơ đồ bàn.']);
}

// Bổ sung tùy chọn ẩn ghế theo từng bàn (tự tạo cột nếu DB cũ chưa có).
try {
    $cols = $pdo->query("SHOW COLUMNS FROM restaurant_tables LIKE 'hide_chairs'")->fetchAll();
    if (!$cols) {
        $pdo->exec("ALTER TABLE restaurant_tables ADD COLUMN hide_chairs TINYINT(1) NOT NULL DEFAULT 0");
    }
} catch (PDOException $e) {
    out(500, ['success' => false, 'message' => 'Không thể cập nhật cấu trúc lưu tùy chọn ẩn ghế.']);
}

const AREAS    = ['Trong nhà', 'Ngoài trời'];
const SHAPES   = ['square', 'round', 'bar'];
const STATUSES = ['available', 'maintenance', 'hidden'];
const PLAN_W   = 640;
const PLAN_H   = 470;

function fetchAll(PDO $pdo): array {
    $rows = $pdo->query(
        "SELECT id, table_code, area, capacity, shape, pos_x, pos_y, status, hide_chairs
         FROM restaurant_tables ORDER BY id ASC"
    )->fetchAll();
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['capacity'] = (int)$r['capacity'];
        $r['hide_chairs'] = (int)$r['hide_chairs'];
        $r['pos_x'] = $r['pos_x'] === null ? null : (int)$r['pos_x'];
        $r['pos_y'] = $r['pos_y'] === null ? null : (int)$r['pos_y'];
    }
    return $rows;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    out(200, ['success' => true, 'data' => fetchAll($pdo)]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    out(405, ['success' => false, 'message' => 'Phương thức không được hỗ trợ.']);
}

// Chống CSRF: header tùy biến này trình duyệt không cho trang web khác tự gửi.
if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') {
    out(400, ['success' => false, 'message' => 'Yêu cầu không hợp lệ.']);
}

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input) || !isset($input['tables']) || !is_array($input['tables'])) {
    out(400, ['success' => false, 'message' => 'Dữ liệu gửi lên không hợp lệ.']);
}
$deleted = array_values(array_unique(array_map('intval', $input['deleted'] ?? [])));

// ---- Kiểm tra từng bàn ----
$clean = [];
$codes = [];
foreach ($input['tables'] as $i => $t) {
    $n = $i + 1;
    $code = trim((string)($t['table_code'] ?? ''));
    $area = (string)($t['area'] ?? '');
    $cap  = (int)($t['capacity'] ?? 0);
    $shape = (string)($t['shape'] ?? '');
    $x = (int)round((float)($t['pos_x'] ?? -1));
    $y = (int)round((float)($t['pos_y'] ?? -1));
    $status = (string)($t['status'] ?? '');
    $hideChairs = !empty($t['hide_chairs']) ? 1 : 0;
    $id = isset($t['id']) && $t['id'] !== null ? (int)$t['id'] : null;

    if ($code === '' || mb_strlen($code) > 30)  out(422, ['success' => false, 'message' => "Bàn thứ $n: tên bàn phải từ 1 đến 30 ký tự."]);
    if (!in_array($area, AREAS, true))          out(422, ['success' => false, 'message' => "Bàn \"$code\": khu vực không hợp lệ."]);
    if ($cap < 1 || $cap > 20)                  out(422, ['success' => false, 'message' => "Bàn \"$code\": sức chứa phải từ 1 đến 20."]);
    if (!in_array($shape, SHAPES, true))        out(422, ['success' => false, 'message' => "Bàn \"$code\": hình dạng không hợp lệ."]);
    if (!in_array($status, STATUSES, true))     out(422, ['success' => false, 'message' => "Bàn \"$code\": trạng thái không hợp lệ."]);
    if ($x < 0 || $x > PLAN_W || $y < 0 || $y > PLAN_H) out(422, ['success' => false, 'message' => "Bàn \"$code\": vị trí nằm ngoài mặt bằng."]);

    $key = mb_strtolower($code);
    if (isset($codes[$key])) out(422, ['success' => false, 'message' => "Tên bàn \"$code\" bị trùng."]);
    $codes[$key] = true;

    $clean[] = compact('id', 'code', 'area', 'cap', 'shape', 'x', 'y', 'status', 'hideChairs');
}

try {
    $pdo->beginTransaction();

    $hiddenInstead = [];
    // Xóa bàn: nếu đã có đặt bàn gắn với nó thì chỉ ẩn đi để không mất lịch sử.
    $cnt = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE table_id = ?');
    $del = $pdo->prepare('DELETE FROM restaurant_tables WHERE id = ?');
    $hide = $pdo->prepare("UPDATE restaurant_tables SET status = 'hidden' WHERE id = ?");
    foreach ($deleted as $id) {
        $cnt->execute([$id]);
        if ((int)$cnt->fetchColumn() > 0) {
            $hide->execute([$id]);
            $hiddenInstead[] = $id;
        } else {
            $del->execute([$id]);
        }
    }
    // Bàn vừa bị ẩn thay vì xóa thì không cập nhật đè lại từ payload.
    $skip = array_flip($hiddenInstead);

    $upd = $pdo->prepare(
        'UPDATE restaurant_tables
         SET table_code = ?, area = ?, capacity = ?, shape = ?, pos_x = ?, pos_y = ?, status = ?, hide_chairs = ?
         WHERE id = ?'
    );
    $ins = $pdo->prepare(
        'INSERT INTO restaurant_tables (table_code, area, capacity, shape, pos_x, pos_y, status, hide_chairs)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($clean as $t) {
        if ($t['id'] !== null) {
            if (isset($skip[$t['id']])) continue;
            $upd->execute([$t['code'], $t['area'], $t['cap'], $t['shape'], $t['x'], $t['y'], $t['status'], $t['hideChairs'], $t['id']]);
        } else {
            $ins->execute([$t['code'], $t['area'], $t['cap'], $t['shape'], $t['x'], $t['y'], $t['status'], $t['hideChairs']]);
        }
    }

    $pdo->commit();
    $msg = 'Đã lưu sơ đồ bàn.';
    if ($hiddenInstead) {
        $msg .= ' ' . count($hiddenInstead) . ' bàn đã có lịch đặt nên được ẩn đi thay vì xóa.';
    }
    out(200, ['success' => true, 'message' => $msg, 'data' => fetchAll($pdo)]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    if ($e->getCode() === '23000') {
        out(409, ['success' => false, 'message' => 'Tên bàn bị trùng với một bàn khác trong cơ sở dữ liệu (kể cả bàn đang ẩn).']);
    }
    out(500, ['success' => false, 'message' => 'Không lưu được sơ đồ bàn.']);
}
