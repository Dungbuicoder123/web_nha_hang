<?php
ini_set('session.gc_maxlifetime', '2592000'); // Giữ phiên đăng nhập tối đa 30 ngày
session_start();
header('Content-Type: application/json; charset=utf-8');
if (empty($_SESSION['user']['id'])) {
    echo json_encode(['loggedIn' => false], JSON_UNESCAPED_UNICODE);
    exit;
}
require_once __DIR__ . '/../config/database.php';
$stmt = $pdo->prepare("SELECT full_name, email, phone, avatar_path, role FROM users WHERE id = ? AND status = 'active' LIMIT 1");
$stmt->execute([(int)$_SESSION['user']['id']]);
$user = $stmt->fetch();
$avatarUrl = $user && !empty($user['avatar_path']) ? $user['avatar_path'] : 'uploads/foods/default-avatar.svg';
if ($user && !empty($user['avatar_path'])) {
    $avatarFile = dirname(__DIR__, 2) . '/' . $user['avatar_path'];
    if (is_file($avatarFile)) $avatarUrl .= '?v=' . filemtime($avatarFile);
}
if (!$user) {
    unset($_SESSION['user']);
    echo json_encode(['loggedIn' => false], JSON_UNESCAPED_UNICODE);
    exit;
}
$_SESSION['user']['full_name'] = $user['full_name'];
$_SESSION['user']['email'] = $user['email'];
echo json_encode([
    'loggedIn' => true,
    'id' => (int)$_SESSION['user']['id'],
    'name' => $user['full_name'],
    'email' => $user['email'],
    'phone' => $user['phone'],
    'role' => $user['role'],
    'avatar' => $avatarUrl
], JSON_UNESCAPED_UNICODE);
