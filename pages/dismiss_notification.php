<?php
session_start();
require_once '../includes/db.php';

$user_id = $_SESSION['user_id'] ?? 0;
if (!$user_id || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    exit;
}

$type = $_POST['type'] ?? '';
$ref_id = intval($_POST['id'] ?? 0);
$now = date('Y-m-d H:i:s');

if ($type && $ref_id) {
    $check = $mysqli->query("
        SELECT 1 FROM notifications_read
        WHERE user_id = $user_id AND notification_type = '$type' AND notification_ref_id = $ref_id
    ");

if ($check && $check->num_rows > 0) {
    $mysqli->query("
        UPDATE notifications_read
        SET read_at = '$now', dismissed = 1
        WHERE user_id = $user_id AND notification_type = '$type' AND notification_ref_id = $ref_id
    ");
} else {
    $mysqli->query("
        INSERT INTO notifications_read (user_id, notification_type, notification_ref_id, read_at, dismissed)
        VALUES ($user_id, '$type', $ref_id, '$now', 1)
    ");
}
echo "User ID: " . ($_SESSION['user_id'] ?? 'brak');



    http_response_code(200);
} else {
    http_response_code(400);
}
