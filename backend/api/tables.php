<?php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/database.php';

try {
    // Đảm bảo tương thích CSDL cũ chưa có cột ẩn ghế.
    $cols = $pdo->query("SHOW COLUMNS FROM restaurant_tables LIKE 'hide_chairs'")->fetchAll();
    if (!$cols) {
        $pdo->exec("ALTER TABLE restaurant_tables ADD COLUMN hide_chairs TINYINT(1) NOT NULL DEFAULT 0");
    }
    $date = $_GET['date'] ?? '';
    $time = $_GET['time'] ?? '';
    $hasSlot = false;

    if ($date !== '' || $time !== '') {
        $d = DateTime::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date ||
            !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time)) {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Ngày hoặc giờ kiểm tra bàn không hợp lệ.'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $hasSlot = true;
    }

    $sql = "SELECT rt.id, rt.table_code, rt.area, rt.capacity, rt.shape,
                   rt.pos_x, rt.pos_y, rt.status, rt.hide_chairs";
    if ($hasSlot) {
        $sql .= ", EXISTS (
            SELECT 1 FROM bookings b
            WHERE b.table_id = rt.id
              AND b.status IN ('pending_deposit','confirmed','seated')
              AND ABS(TIMESTAMPDIFF(
                    SECOND,
                    TIMESTAMP(b.booking_date, b.booking_time),
                    TIMESTAMP(:booking_date, :booking_time)
                  )) < 7200
        ) AS is_booked";
    } else {
        $sql .= ", 0 AS is_booked";
    }
    $sql .= " FROM restaurant_tables rt
              WHERE rt.status IN ('available','maintenance')
              ORDER BY rt.id ASC";

    $stmt = $pdo->prepare($sql);
    if ($hasSlot) {
        $stmt->execute([
            ':booking_date' => $date,
            ':booking_time' => $time . ':00'
        ]);
    } else {
        $stmt->execute();
    }

    echo json_encode(['success' => true, 'data' => $stmt->fetchAll()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('Tables availability error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Không tải được sơ đồ bàn. Hãy kiểm tra kết nối cơ sở dữ liệu.'], JSON_UNESCAPED_UNICODE);
}
