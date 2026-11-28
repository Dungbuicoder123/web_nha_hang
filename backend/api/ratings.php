<?php
ini_set('session.gc_maxlifetime', '2592000');
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

function respond($data, $status = 200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $foodId = filter_input(INPUT_GET, 'food_id', FILTER_VALIDATE_INT);
    if (!$foodId || $foodId < 1) respond(['success'=>false, 'message'=>'Mã món ăn không hợp lệ.'], 400);
    $stmt = $pdo->prepare("SELECT r.rating, r.comment, u.full_name, r.created_at
        FROM food_ratings r JOIN users u ON u.id=r.user_id
        WHERE r.food_id=? ORDER BY r.created_at DESC LIMIT 30");
    $stmt->execute([$foodId]);
    $reviews = $stmt->fetchAll();
    $summaryStmt = $pdo->prepare("SELECT COALESCE(AVG(rating),0) AS average_rating, COUNT(*) AS rating_count FROM food_ratings WHERE food_id=?");
    $summaryStmt->execute([$foodId]);
    $summary = $summaryStmt->fetch();
    $mine = null;
    if (!empty($_SESSION['user']['id'])) {
        $stmt = $pdo->prepare("SELECT rating, comment FROM food_ratings WHERE food_id=? AND user_id=? LIMIT 1");
        $stmt->execute([$foodId, (int)$_SESSION['user']['id']]);
        $mine = $stmt->fetch() ?: null;
    }
    respond(['success'=>true, 'reviews'=>$reviews, 'summary'=>$summary, 'my_rating'=>$mine]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond(['success'=>false, 'message'=>'Phương thức không được hỗ trợ.'], 405);
if (empty($_SESSION['user']['id'])) respond(['success'=>false, 'message'=>'Vui lòng đăng nhập để đánh giá món ăn.','login_required'=>true], 401);

$input = json_decode(file_get_contents('php://input'), true) ?: [];
$foodId = filter_var($input['food_id'] ?? null, FILTER_VALIDATE_INT);
$rating = filter_var($input['rating'] ?? null, FILTER_VALIDATE_INT);
$comment = trim((string)($input['comment'] ?? ''));
if (!$foodId || $foodId < 1 || !$rating || $rating < 1 || $rating > 5) {
    respond(['success'=>false, 'message'=>'Vui lòng chọn mức đánh giá từ 1 đến 5 sao.'], 400);
}
if (mb_strlen($comment) > 1000) respond(['success'=>false, 'message'=>'Nhận xét không được vượt quá 1000 ký tự.'], 400);
$check = $pdo->prepare("SELECT id FROM foods WHERE id=? AND status IN ('available','sold_out') LIMIT 1");
$check->execute([$foodId]);
if (!$check->fetchColumn()) respond(['success'=>false, 'message'=>'Không tìm thấy món ăn.'], 404);

$stmt = $pdo->prepare("INSERT INTO food_ratings (food_id,user_id,rating,comment)
    VALUES (?,?,?,?)
    ON DUPLICATE KEY UPDATE rating=VALUES(rating), comment=VALUES(comment), updated_at=CURRENT_TIMESTAMP");
$stmt->execute([$foodId, (int)$_SESSION['user']['id'], $rating, $comment !== '' ? $comment : null]);
respond(['success'=>true, 'message'=>'Cảm ơn anh đã đánh giá món ăn!']);
