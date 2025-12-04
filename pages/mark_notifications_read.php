<?php
session_start();
require_once '../includes/db.php';

$user_id = $_SESSION['user_id'] ?? 0;

if (!$user_id) {
    http_response_code(403);
    exit;
}

$now = date('Y-m-d H:i:s');
$types = ['Komponent', 'Magazyn', 'Zamówienie', 'Ogłoszenie'];

foreach ($types as $type) {
    switch ($type) {
        case 'Komponent':
            $query = "SELECT id FROM components WHERE last_update >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            break;
        case 'Magazyn':
            $query = "SELECT id FROM eta_products WHERE last_update >= DATE_SUB(NOW(), INTERVAL 7 DAY) AND stock <= 0";
            break;
        case 'Zamówienie':
            $query = "SELECT id FROM orders WHERE last_update >= DATE_SUB(NOW(), INTERVAL 7 DAY)";
            break;
        case 'Ogłoszenie':
            $query = "SELECT id FROM announcements WHERE visible_until IS NULL OR visible_until >= NOW()";
            break;
    }

    $res = $mysqli->query($query);
    while ($row = $res->fetch_assoc()) {
        $ref_id = (int)$row['id'];

        $check = $mysqli->query("
    SELECT 1 FROM notifications_read
    WHERE user_id = $user_id AND notification_type = '$type' AND notification_ref_id = $ref_id
");

if ($check && $check->num_rows > 0) {
    $mysqli->query("
        UPDATE notifications_read
        SET read_at = '$now'
        WHERE user_id = $user_id AND notification_type = '$type' AND notification_ref_id = $ref_id
    ");
} else {
    $mysqli->query("
        INSERT INTO notifications_read (user_id, notification_type, notification_ref_id, read_at)
        VALUES ($user_id, '$type', $ref_id, '$now')
    ");
}

    }
}
echo "Typ: $type, Ref ID: $ref_id<br>";

http_response_code(200);
