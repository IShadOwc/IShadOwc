<?php
require_once '../config/db.php'; // połączenie z bazą

session_start();
$user_id = $_SESSION['user_id'] ?? null;
$notification_id = $_POST['notification_id'] ?? null;

if (!$user_id || !$notification_id) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Brak danych']);
    exit;
}

$stmt = $db->prepare("UPDATE notifications_read SET dismissed=1 WHERE user_id=? AND notification_id=?");
$stmt->execute([$user_id, $notification_id]);

echo json_encode(['success' => true]);
