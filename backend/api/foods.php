<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';
try {
    $sql = "SELECT f.id, f.category_id, f.name, f.slug, f.description, f.price, f.image_path,
                   f.is_featured, f.status, c.name AS category,
                   COALESCE(rv.average_rating, 0) AS average_rating,
                   COALESCE(rv.rating_count, 0) AS rating_count
            FROM foods f LEFT JOIN categories c ON c.id = f.category_id
            LEFT JOIN (
                SELECT food_id, AVG(rating) AS average_rating, COUNT(*) AS rating_count
                FROM food_ratings GROUP BY food_id
            ) rv ON rv.food_id = f.id
            WHERE f.status IN ('available','sold_out')
            ORDER BY f.is_featured DESC, f.id ASC";
    echo json_encode(['success' => true, 'data' => $pdo->query($sql)->fetchAll()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Không tải được danh sách món ăn.'], JSON_UNESCAPED_UNICODE);
}
