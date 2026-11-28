<?php
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';
try {
    $userId = isset($_SESSION['user']['id']) ? (int)$_SESSION['user']['id'] : null;
    $sql = "SELECT p.id, p.name, p.code, p.discount_type, p.discount_value,
                   p.min_order_amount, p.max_discount, p.end_date
            FROM promotions p
            WHERE p.status='active' AND p.code <> 'HAPPYHOUR15' AND p.start_date<=NOW() AND p.end_date>=NOW()
              AND (p.usage_limit IS NULL OR p.used_count < p.usage_limit)
              AND (? IS NULL OR (
                    SELECT COUNT(*) FROM promotion_usages pu
                    WHERE pu.promotion_id=p.id AND pu.user_id=?
                  ) < p.per_user_limit)
            ORDER BY p.created_at DESC, p.id DESC";
    $q = $pdo->prepare($sql);
    $q->execute([$userId, $userId]);
    echo json_encode([
        'success'=>true,
        'loggedIn'=>$userId !== null,
        'promotions'=>$q->fetchAll()
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Promotion list error: '.$e->getMessage());
    http_response_code(500);
    echo json_encode(['success'=>false, 'message'=>'Không tải được danh sách ưu đãi.'], JSON_UNESCAPED_UNICODE);
}
