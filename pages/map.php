<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}
require_once '../includes/db.php';
$user_id = $_SESSION['user_id'];
$query = "SELECT u.username, u.role_id, r.name as role_name 
          FROM users u 
          LEFT JOIN roles r ON u.role_id = r.id 
          WHERE u.id = ?";
$stmt = $mysqli->prepare($query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($username, $role_id, $role_name);
$stmt->fetch();
$stmt->close();

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// Pobierz dodatkowe role użytkownika
$user_roles = [];
$res = $mysqli->query("SELECT r.name FROM user_roles ur LEFT JOIN roles r ON ur.role_id = r.id WHERE ur.user_id = $user_id");
while ($row = $res->fetch_assoc()) $user_roles[] = $row['name'];

// ⚠️ Usunięto całą funkcjonalność dodawania markera (button+modal+obsługa POST)

// Pobierz markery z bazy (rozszerzone o parent_id)
$sql = "SELECT 
  m.id, m.coordinate_x, m.coordinate_y, m.name, m.description, m.image,
  m.linked_product_id, m.linked_order_id,
  o.receipt_date, o.warranty_date,
  o.order_item_number, o.order_name AS order_number, o.notes AS description,
  o.line_number, o.kilometer,
  o.status AS order_status_id, os.name AS order_status_name,
  o.client_id, o.recipient_id
FROM map_markers m
LEFT JOIN orders o ON m.linked_order_id = o.id
LEFT JOIN order_statuses os ON o.status = os.id
";


$result = $mysqli->query($sql);
$markers = [];

while ($row = $result->fetch_assoc()) {
    // ❌ Usunięto warunek pomijający status 3

    // Pomijaj markery bez współrzędnych
    if (empty($row['coordinate_x']) || empty($row['coordinate_y'])) continue;

    $marker = [];
    $marker['id'] = $row['id'];
    $marker['coordinate_x'] = $row['coordinate_x'];
    $marker['coordinate_y'] = $row['coordinate_y'];
    $marker['name'] = !empty($row['name']) ? $row['name'] : ($row['order_number'] ?? '-');
    $marker['description'] = $row['description'] ?? '-';
    $marker['image'] = $row['image'] ?? '';

    $marker['receipt_date'] = !empty($row['receipt_date']) ? $row['receipt_date'] : '-';
    $marker['warranty_date'] = !empty($row['warranty_date']) ? $row['warranty_date'] : '-';
    $marker['order_number'] = $row['order_number'] ?? '-';

    $marker['order_status_id'] = $row['order_status_id'] ?? null;
    $marker['order_status_name'] = $row['order_status_name'] ?? null;
    $marker['line_number'] = $row['line_number'] ?? '-';
    $marker['kilometer'] = $row['kilometer'] ?? '-';
    $marker['order_item_number'] = $row['order_item_number'] ?? '-';
    $marker['product_id'] = $row['linked_product_id'] ?? null;


    // Dane klienta
    if (!empty($row['client_id'])) {
        $client_result = $mysqli->query("SELECT name, company_name, phone, email FROM clients WHERE id = " . (int)$row['client_id']);
        $client = $client_result->fetch_assoc();
        $marker['client_name'] = $client['name'] ?? '-';
        $marker['company_name'] = $client['company_name'] ?? '-';
        $marker['phone'] = $client['phone'] ?? '-';
        $marker['email'] = $client['email'] ?? '-';
    } else {
        $marker['client_name'] = '-';
        $marker['company_name'] = '-';
        $marker['phone'] = '-';
        $marker['email'] = '-';
    }

    // Dane odbiorcy
    if (!empty($row['recipient_id'])) {
        $recipient_result = $mysqli->query("SELECT name, company_name, phone, email FROM clients WHERE id = " . (int)$row['recipient_id']);
        $recipient = $recipient_result->fetch_assoc();
        $marker['recipient_name'] = $recipient['name'] ?? '-';
        $marker['recipient_company'] = $recipient['company_name'] ?? '-';
        $marker['recipient_phone'] = $recipient['phone'] ?? '-';
        $marker['recipient_email'] = $recipient['email'] ?? '-';
    } else {
        $marker['recipient_name'] = '-';
        $marker['recipient_company'] = '-';
        $marker['recipient_phone'] = '-';
        $marker['recipient_email'] = '-';
    }

    // Produkty powiązane z zamówieniem
    $marker['products'] = [];
    if (!empty($row['linked_order_id'])) {
        $order_id = (int)$row['linked_order_id'];
        $product_result = $mysqli->query("
            SELECT p.name, p.serial_number, p.marker AS category, p.production_date, p.description, p.software_version, opl.quantity
            FROM order_product_links opl
            JOIN eta_products p ON p.id = opl.product_id
            WHERE opl.order_id = $order_id
        ");

        while ($prod = $product_result->fetch_assoc()) {
            $marker['products'][] = [
                'name' => $prod['name'] ?? '-',
                'serial_number' => $prod['serial_number'] ?? '-',
                'category' => $prod['category'] ?? '-',
                'production_date' => $prod['production_date'] ?? '-',
                'description' => $prod['description'] ?? '-',
                'quantity' => $prod['quantity'] ?? '-',
                'software_version' => $prod['software_version'] ?? '-'
            ];
        }
    }

    $markers[] = $marker;
}



$marker['products'] = [];

if (!empty($row['linked_order_id'])) {
    $order_id = (int)$row['linked_order_id'];
    $product_result = $mysqli->query("
        SELECT p.name, p.serial_number, p.marker AS category, p.production_date, p.description, p.software_version, opl.quantity
        FROM order_product_links opl
        JOIN eta_products p ON p.id = opl.product_id
        WHERE opl.order_id = $order_id
    ");

    while ($prod = $product_result->fetch_assoc()) {
        $marker['products'][] = [
            'name' => $prod['name'] ?? '-',
            'serial_number' => $prod['serial_number'] ?? '-',
            'category' => $prod['category'] ?? '-',
            'production_date' => $prod['production_date'] ?? '-',
            'description' => $prod['description'] ?? '-',
            'quantity' => $prod['quantity'] ?? '-',
            'software_version' => $prod['software_version'] ?? '-'
        ];
    }
}


// Dodane: mapa produktów po id (do szybkiego lookupu parenta w JS)
$product_map = [];
$children_map = [];
foreach ($markers as $m) {
    if (!empty($m['product_id'])) {
        $product_map[$m['product_id']] = $m;
        if (!empty($m['parent_id'])) {
            $children_map[$m['parent_id']][] = $m['product_id'];
        }
    }
}

$role_descriptions = [
    'user' => 'Podstawowy dostęp do systemu',
    'dashboard' => 'Dostęp do panelu podsumowań',
    'components' => 'Zarządzanie komponentami',
    'orders' => 'Obsługa zamówień',
    'api' => 'Dostęp do API',
    'magazyn' => 'Zarządzanie magazynem',
    'ceo' => 'Pełne uprawnienia administracyjne'
];

// --- POWIADOMIENIA ---


$notifications = [];

function ensure_notification_read($mysqli, $user_id, $type, $ref_id) {
    $check = $mysqli->prepare("SELECT id FROM notifications_read WHERE user_id=? AND notification_type=? AND notification_ref_id=?");
    $check->bind_param("isi", $user_id, $type, $ref_id);
    $check->execute();
    $check->store_result();
    if ($check->num_rows === 0) {
        $insert = $mysqli->prepare("INSERT INTO notifications_read (user_id, notification_type, notification_ref_id, dismissed) VALUES (?, ?, ?, 0)");
        $insert->bind_param("isi", $user_id, $type, $ref_id);
        $insert->execute();
        $insert->close();
    }
    $check->close();
}

// Magazyn - Komponenty
$resCritical = $mysqli->query("
    SELECT c.id, 'Komponent' AS type, c.name AS title,
           CONCAT('Stan magazynowy krytyczny lub do uzupełnienia: ', c.name) AS message,
           c.last_update AS date,
           nr.read_at, nr.dismissed
    FROM components c
    LEFT JOIN notifications_read nr 
           ON nr.notification_ref_id = c.id 
           AND nr.notification_type = 'Komponent' 
           AND nr.user_id = $user_id
    WHERE c.last_update >= DATE_SUB(NOW(), INTERVAL 7 DAY)
      AND (c.stock <= 0 OR c.stock < c.suggested_stock)
");
while ($row = $resCritical->fetch_assoc()) {
    ensure_notification_read($mysqli, $user_id, 'Komponent', $row['id']);
    // pobierz dismissed
    $nr = $mysqli->query("SELECT dismissed, read_at FROM notifications_read WHERE user_id=$user_id AND notification_type='Komponent' AND notification_ref_id=" . intval($row['id']));
    $nr_row = $nr->fetch_assoc();
    if ($nr_row && (is_null($nr_row['dismissed']) || $nr_row['dismissed'] == 0)) {
        $row['dismissed'] = $nr_row['dismissed'];
        $row['read_at'] = $nr_row['read_at'];
        $notifications[] = $row;
    }
}

// Zmiana komponentu lub struktury BOM
$resChange = $mysqli->query("
    SELECT DISTINCT c.id, 'Komponent' AS type, c.name AS title,
           CONCAT('Nowy komponent lub zmiana BOM: ', c.name) AS message,
           c.last_update AS date
    FROM components c
    LEFT JOIN product_components pc ON pc.component_id = c.id OR pc.parent_component_id = c.id
    WHERE c.last_update >= DATE_SUB(NOW(), INTERVAL 7 DAY)
      AND (pc.id IS NOT NULL OR (c.name IS NOT NULL AND c.name <> ''))
");
while ($row = $resChange->fetch_assoc()) {
    ensure_notification_read($mysqli, $user_id, 'Komponent', $row['id']);
    $nr = $mysqli->query("SELECT dismissed, read_at FROM notifications_read WHERE user_id=$user_id AND notification_type='Komponent' AND notification_ref_id=" . intval($row['id']));
    $nr_row = $nr->fetch_assoc();
    if ($nr_row && (is_null($nr_row['dismissed']) || $nr_row['dismissed'] == 0)) {
        $row['dismissed'] = $nr_row['dismissed'];
        $row['read_at'] = $nr_row['read_at'];
        $notifications[] = $row;
    }
}

// Zamówienia - nowe
$res3 = $mysqli->query("
    SELECT o.id, 'Zamówienie' AS type, CONCAT('Zamówienie #', o.id) AS title,
           CONCAT('Nowe zamówienie od klienta ', c.company_name) AS message,
           o.order_date AS date
    FROM orders o
    JOIN clients c ON o.client_id = c.id
    WHERE o.order_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
");
while ($row = $res3->fetch_assoc()) {
    ensure_notification_read($mysqli, $user_id, 'Zamówienie', $row['id']);
    $nr = $mysqli->query("SELECT dismissed, read_at FROM notifications_read WHERE user_id=$user_id AND notification_type='Zamówienie' AND notification_ref_id=" . intval($row['id']));
    $nr_row = $nr->fetch_assoc();
    if ($nr_row && (is_null($nr_row['dismissed']) || $nr_row['dismissed'] == 0)) {
        $row['dismissed'] = $nr_row['dismissed'];
        $row['read_at'] = $nr_row['read_at'];
        $notifications[] = $row;
    }
}

// Zamówienia - status
$resStatus = $mysqli->query("
    SELECT o.id, 'Zamówienie' AS type,
           CONCAT('Zamówienie #', o.id) AS title,
           CONCAT('Zmieniono status zamówienia na: ', s.name) AS message,
           o.last_update AS date
    FROM orders o
    JOIN order_statuses s ON o.status = s.id
    WHERE o.last_update >= DATE_SUB(NOW(), INTERVAL 7 DAY)
      AND o.order_date < DATE_SUB(NOW(), INTERVAL 1 DAY)
");
while ($row = $resStatus->fetch_assoc()) {
    ensure_notification_read($mysqli, $user_id, 'Zamówienie', $row['id']);
    $nr = $mysqli->query("SELECT dismissed, read_at FROM notifications_read WHERE user_id=$user_id AND notification_type='Zamówienie' AND notification_ref_id=" . intval($row['id']));
    $nr_row = $nr->fetch_assoc();
    if ($nr_row && (is_null($nr_row['dismissed']) || $nr_row['dismissed'] == 0)) {
        $row['dismissed'] = $nr_row['dismissed'];
        $row['read_at'] = $nr_row['read_at'];
        $notifications[] = $row;
    }
}

// Ogłoszenia
$resAnn = $mysqli->query("
    SELECT a.id, 'Ogłoszenie' AS type, a.title,
           a.message AS message,
           a.created_at AS date
    FROM announcements a
    WHERE (a.visible_until IS NULL OR a.visible_until >= NOW())
");
while ($row = $resAnn->fetch_assoc()) {
    ensure_notification_read($mysqli, $user_id, 'Ogłoszenie', $row['id']);
    $nr = $mysqli->query("SELECT dismissed, read_at FROM notifications_read WHERE user_id=$user_id AND notification_type='Ogłoszenie' AND notification_ref_id=" . intval($row['id']));
    $nr_row = $nr->fetch_assoc();
    if ($nr_row && (is_null($nr_row['dismissed']) || $nr_row['dismissed'] == 0)) {
        $row['dismissed'] = $nr_row['dismissed'];
        $row['read_at'] = $nr_row['read_at'];
        $notifications[] = $row;
    }
}

// Sortowanie
usort($notifications, fn($a,$b)=> strtotime($b['date']) - strtotime($a['date']));

// Sprawdzenie nieprzeczytanych
$has_new = 0;
foreach ($notifications as $note){
    if (!isset($note['read_at']) || $note['read_at'] === null || $note['read_at'] === '0000-00-00 00:00:00') {
        $has_new = 1;
        break;
    }
}

// Obsługa zamykania powiadomienia (dismiss)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['dismiss_notification'])) {
    $notif_id = intval($_POST['notif_id'] ?? 0);
    $notif_type = $_POST['notif_type'] ?? '';
    $user_id = $_SESSION['user_id'] ?? 0;
    if ($notif_id && $notif_type && $user_id) {
        $stmt = $mysqli->prepare("UPDATE notifications_read SET dismissed=1 WHERE user_id=? AND notification_type=? AND notification_ref_id=?");
        $stmt->bind_param("isi", $user_id, $notif_type, $notif_id);
        $stmt->execute();
        $stmt->close();
        echo json_encode(['success'=>true]);
    } else {
        http_response_code(400);
        echo json_encode(['success'=>false, 'msg'=>'Brak danych']);
    }
    exit;
}

// Obsługa oznaczania powiadomień jako przeczytane
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mark_read'])) {
    $user_id = $_SESSION['user_id'] ?? 0;
    if ($user_id) {
        $now = date('Y-m-d H:i:s');
        $mysqli->query("UPDATE notifications_read SET read_at='$now' WHERE user_id=$user_id AND (read_at IS NULL OR read_at='0000-00-00 00:00:00')");
        echo json_encode(['success'=>true]);
    } else {
        http_response_code(403);
        echo json_encode(['success'=>false]);
    }
    exit;
}

?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Mapa</title>
    <link rel="stylesheet" href="../assets/styles/style.css">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
    <script src="https://cdn.jsdelivr.net/npm/@turf/turf@6/turf.min.js"></script>
    <style>

    </style>
    <script>
    // Motyw light/dark
    function toggleTheme() {
        const body = document.body;
        const current = body.getAttribute('data-theme') || 'light';
        const next = current === 'dark' ? 'light' : 'dark';
        body.setAttribute('data-theme', next);
        localStorage.setItem('theme', next);
        updateThemeIcon(next);
    }
    function updateThemeIcon(theme) {
        document.querySelector('.icon-light').style.display = theme === 'light' ? 'inline' : 'none';
        document.querySelector('.icon-dark').style.display = theme === 'dark' ? 'inline' : 'none';
    }
    document.addEventListener('DOMContentLoaded', function() {
        const theme = localStorage.getItem('theme') || 'light';
        document.body.setAttribute('data-theme', theme);
        updateThemeIcon(theme);

        const fontSize = localStorage.getItem('fontSize') || 'medium';
        document.body.setAttribute('data-font-size', fontSize);
    });
    function toggleFontSize() {
        const body = document.body;
        const current = body.getAttribute('data-font-size') || 'medium';
        const next = current === 'medium' ? 'large' : current === 'large' ? 'small' : 'medium';
        body.setAttribute('data-font-size', next);
        localStorage.setItem('fontSize', next);
    }
    </script>
    <script src="../scripts/scripts.js"></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster/dist/MarkerCluster.css" />
<link rel="stylesheet" href="https://unpkg.com/leaflet.markercluster/dist/MarkerCluster.Default.css" />
<script src="https://unpkg.com/leaflet.markercluster/dist/leaflet.markercluster.js"></script>

</head>
<body>
<div class="navbar">
  <div class="left">
    <img src="../assets/images/ETA-logo.png" alt="ETA" class="img">
  </div>
  <div class="center">
    <?php echo htmlspecialchars($role_name ?? 'Brak roli'); ?> - <?php echo htmlspecialchars($username ?? ''); ?><br>
    <?php if (!empty($user_roles)): ?>
      <span style="font-size:0.9em;color:#888;">
        (Dodatkowe role: 
        <?php foreach ($user_roles as $i => $role): ?>
          <span class="tooltip">
            <?= htmlspecialchars($role) ?>
            <span class="tooltiptext">
              <?= htmlspecialchars($role_descriptions[$role] ?? 'Brak opisu') ?>
            </span>
          </span><?= $i < count($user_roles) - 1 ? ', ' : '' ?>
        <?php endforeach; ?>)
      </span>
    <?php endif; ?>
  </div>
  <div class="right">
<div class="navbar-notifications" style="position:relative;">
  <div id="notification-icon" 
       class="<?= $has_new ? 'has-new' : '' ?>" 
       data-has-new="<?= $has_new ? '1' : '0' ?>" 
       title="Powiadomienia">
      <svg class="icon-normal" xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px">
          <path d="M160-200v-80h80v-280q0-83 50-147.5T420-792v-28q0-25 17.5-42.5T480-880q25 0 42.5 17.5T540-820v28q80 20 130 84.5T720-560v280h80v80H160Zm320-300Zm0 420q-33 0-56.5-23.5T400-160h160q0 33-23.5 56.5T480-80ZM320-280h320v-280q0-66-47-113t-113-47q-66 0-113 47t-47 113v280Z"/>
      </svg>
      <svg class="icon-new" xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px">
          <path d="M80-560q0-100 44.5-183.5T244-882l47 64q-60 44-95.5 111T160-560H80Zm720 0q0-80-35.5-147T669-818l47-64q75 55 119.5 138.5T880-560h-80ZM160-200v-80h80v-280q0-83 50-147.5T420-792v-28q0-25 17.5-42.5T480-880q25 0 42.5 17.5T540-820v28q80 20 130 84.5T720-560v280h80v80H160Zm320-300Zm0 420q-33 0-56.5-23.5T400-160h160q0 33-23.5 56.5T480-80ZM320-280h320v-280q0-66-47-113t-113-47q-66 0-113 47t-47 113v280Z"/>
      </svg>
  </div>

<div id="notification-dropdown" class="notification-dropdown">
    <?php if(empty($notifications)): ?>
        <div class="notification-item empty">Brak powiadomień</div>
    <?php else: ?>
        <?php foreach($notifications as $note): 
            $color_class = match($note['type']) {
                'Komponent' => 'notif-component',
                'Magazyn'   => 'notif-stock',
                'Zamówienie'=> 'notif-order',
                default     => 'notif-default'
            };
        ?>
            <div class="notification-item <?= $color_class ?>" 
                 data-id="<?= $note['id'] ?>" 
                 data-type="<?= htmlspecialchars($note['type']) ?>">
                <strong><?= htmlspecialchars($note['type']) ?>:</strong> <?= htmlspecialchars($note['message']) ?>
                <div class="notif-date"><?= date('Y-m-d H:i', strtotime($note['date'])) ?></div>
                <span class="notif-close" title="Ukryj powiadomienie">&times;</span>
                <span class="notif-loader" style="display:none;font-size:13px;">⏳</span>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

</div>


    <button class="font-size-btn" onclick="toggleFontSize()" aria-label="Zmień rozmiar czcionki">
      <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px"><path d="m40-200 210-560h100l210 560h-96l-51-143H187l-51 143H40Zm176-224h168l-82-232h-4l-82 232Zm504 104v-120H600v-80h120v-120h80v120h120v80H800v120h-80Z"/></svg>
    </button>
    <button class="theme-toggle" onclick="toggleTheme()" aria-label="Zmień motyw">
      <span class="icon-light">
        <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px"><path d="M480-360q50 0 85-35t35-85q0-50-35-85t-85-35q-50 0-85 35t-35 85q0 50 35 85t85 35Zm0 80q-83 0-141.5-58.5T280-480q0-83 58.5-141.5T480-680q83 0 141.5 58.5T680-480q0 83-58.5 141.5T480-280ZM200-440H40v-80h160v80Zm720 0H760v-80h160v80ZM440-760v-160h80v160h-80Zm0 720v-160h80v160h-80ZM256-650l-101-97 57-59 96 100-52 56Zm492 496-97-101 53-55 101 97-57 59Zm-98-550 97-101 59 57-100 96-56-52ZM154-212l101-97 55 53-97 101-59-57Zm326-268Z"/></svg>
      </span>
      <span class="icon-dark" style="display:none;">
        <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px"><path d="M480-120q-150 0-255-105T120-480q0-150 105-255t255-105q14 0 27.5 1t26.5 3q-41 29-65.5 75.5T444-660q0 90 63 153t153 63q55 0 101-24.5t75-65.5q2 13 3 26.5t1 27.5q0 150-105 255T480-120Zm0-80q88 0 158-48.5T740-375q-20 5-40 8t-40 3q-123 0-209.5-86.5T364-660q0-20 3-40t8-40q-78 32-126.5 102T200-480q0 116 82 198t198 82Zm-10-270Z"/></svg>
      </span>
    </button>
  </div>
</div>

<div class="sidebar">
  <div class="links">
    <a href="dashboard.php">Dashboard</a>
    <a href="map.php">Mapa</a>
    <a href="products.php">Produkty</a>
    <a href="components.php">Komponenty</a>
    <a href="storage.php">Magazyn</a>
    <a href="orders.php">Zamówienia</a>
    <a href="clients.php">Klienci</a>
<?php if (isset($role_id) && $role_id == 1): ?>
    <a href="admin.php">Administracja</a>
<?php endif; ?>
<?php if (isset($role_id) && ($role_id == 8 || $role_id == 1)): ?>
    <a href="ceo.php">Panel CEO</a>
<?php endif; ?>
    <?php if (isset($role_id) && $role_id == 1): ?>
      <a href="dbadmin.php">DB Admin</a>
    <?php endif; ?>
  </div>
  <div class="logout">
    <a href="logout.php">Wyloguj</a>
  </div>
</div>
<main class="main-content">
  <div class="block" style="position:relative;">
    <h2>Mapa OpenRailwayMap</h2>

    <!-- 🔎 WYSZUKIWARKA (niezależna) -->
    <div id="searchContainer" style="margin: 0 0 12px 0; position:relative; max-width:520px;">
      <input type="text" id="markerSearch" placeholder="Szukaj po numerze zamówienia..." 
             style="width:100%; padding:6px; border-radius:6px; border:1px solid #ccc;">
      <div id="searchResults" 
           style="background:white; border:1px solid #ccc; border-radius:6px; max-height:240px; overflow-y:auto; display:none; position:absolute; top:38px; left:0; right:0; z-index:1000;"></div>
    </div>

    <!-- 🧭 FILTR (OSOBNA FUNKCJA) -->
    <div id="filterContainer" style="margin: 0 0 18px 0; display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
      <select id="filterField" style="padding:6px; border-radius:6px; border:1px solid #ccc;">
        <option value="">— Wybierz kryterium —</option>
        <option value="company_name">Firma (clients.company_name)</option>
        <option value="client_name">Imię klienta (clients.name)</option>
        <option value="product_name">Nazwa produktu (eta_products.name)</option>
        <option value="category">Kategoria (eta_products.category)</option>
      </select>
      <select id="filterValue" style="padding:6px; border-radius:6px; border:1px solid #ccc; min-width:220px;" disabled>
        <option value="">— Wybierz wartość —</option>
      </select>
      <button id="filterClear" type="button" style="padding:6px 10px; border-radius:6px; border:1px solid #ccc; background:#f6f6f6;">Wyczyść filtr</button>
    </div>

    <div id="map" style="width:100%;height:calc(89vh - 140px);min-height:600px;max-height:100vh;border-radius:12px;box-shadow:0 4px 24px #0002;overflow:hidden;">
      <div class="layers-overlay" id="layersOverlay">
        <button class="layers-toggle-btn" id="layersToggleBtn" type="button" aria-label="Warstwy">
          <svg xmlns="http://www.w3.org/2000/svg" height="28px" viewBox="0 0 24 24" width="28px" fill="#000000">
            <path d="M0 0h24v24H0V0z" fill="none"/>
            <path d="M11.99 18.54l-7.37-5.73L3 14.07l9 7 9-7-1.63-1.27zM12 16l7.36-5.73L21 9l-9-7-9 7 1.63 1.27L12 16zm0-11.47L17.74 9 12 13.47 6.26 9 12 4.53z"/>
          </svg>
        </button>
        <div class="layers-list" id="layersList">
  <button class="layer-item" data-orm="standard">
    <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px"><path d="M160-340v-380q0-53 27.5-84.5t72.5-48q45-16.5 102.5-22T480-880q66 0 124.5 5.5t102 22q43.5 16.5 68.5 48t25 84.5v380q0 59-40.5 99.5T660-200l60 60v20h-80l-80-80H400l-80 80h-80v-20l60-60q-59 0-99.5-40.5T160-340Zm320-460q-106 0-155 12.5T258-760h448q-15-17-64.5-28.5T480-800ZM240-560h200v-120H240v120Zm420 80H240h480-60Zm-140-80h200v-120H520v120ZM340-320q26 0 43-17t17-43q0-26-17-43t-43-17q-26 0-43 17t-17 43q0 26 17 43t43 17Zm280 0q26 0 43-17t17-43q0-26-17-43t-43-17q-26 0-43 17t-17 43q0 26 17 43t43 17Zm-320 40h360q26 0 43-17t17-43v-140H240v140q0 26 17 43t43 17Zm180-480h226-448 222Z"/></svg>
    Infrastruktura
  </button>

  <button class="layer-item" data-orm="maxspeed">
    <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px"><path d="M418-340q24 24 62 23.5t56-27.5l224-336-336 224q-27 18-28.5 55t22.5 61Zm62-460q59 0 113.5 16.5T696-734l-76 48q-33-17-68.5-25.5T480-720q-133 0-226.5 93.5T160-400q0 42 11.5 83t32.5 77h552q23-38 33.5-79t10.5-85q0-36-8.5-70T766-540l48-76q30 47 47.5 100T880-406q1 57-13 109t-41 99q-11 18-30 28t-40 10H204q-21 0-40-10t-30-28q-26-45-40-95.5T80-400q0-83 31.5-155.5t86-127Q252-737 325-768.5T480-800Zm7 313Z"/></svg>
    Maks. prędkości
  </button>

  <button class="layer-item" data-orm="signals">
    <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px"><path d="M480-240q26 0 43-17t17-43q0-26-17-43t-43-17q-26 0-43 17t-17 43q0 26 17 43t43 17Zm0-180q26 0 43-17t17-43q0-26-17-43t-43-17q-26 0-43 17t-17 43q0 26 17 43t43 17Zm0-180q26 0 43-17t17-43q0-26-17-43t-43-17q-26 0-43 17t-17 43q0 26 17 43t43 17ZM280-360v-46q-51-14-85.5-56T160-560h120v-46q-51-14-85.5-56T160-760h120q0-33 23.5-56.5T360-840h240q33 0 56.5 23.5T680-760h120q0 56-34.5 98T680-606v46h120q0 56-34.5 98T680-406v46h120q0 56-34.5 98T680-206v6q0 33-23.5 56.5T600-120H360q-33 0-56.5-23.5T280-200v-6q-51-14-85.5-56T160-360h120Zm80 160h240v-560H360v560Zm0 0v-560 560Z"/></svg>
    Sygnalizacja
  </button>

  <button class="layer-item" data-orm="electrified">
    <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px"><path d="m422-232 207-248H469l29-227-185 267h139l-30 208ZM320-80l40-280H160l360-520h80l-40 320h240L400-80h-80Zm151-390Z"/></svg>
    Elektryfikacja
  </button>

  <button class="layer-item" data-orm="gauge">
    <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px"><path d="M160-240q-33 0-56.5-23.5T80-320v-320q0-33 23.5-56.5T160-720h640q33 0 56.5 23.5T880-640v320q0 33-23.5 56.5T800-240H160Zm0-80h640v-320H680v160h-80v-160h-80v160h-80v-160h-80v160h-80v-160H160v320Zm120-160h80-80Zm160 0h80-80Zm160 0h80-80Zm-120 0Z"/></svg>
    Szerokość toru
  </button>
</div>
      </div>
      <!-- ...legend... -->
    </div>
  </div>
</main>
<script>
document.addEventListener("DOMContentLoaded", function() {
  // Panel warstw - otwieranie/zamykanie
  var layersOverlay = document.getElementById('layersOverlay');
  var layersToggleBtn = document.getElementById('layersToggleBtn');
  layersToggleBtn.addEventListener('click', function(e) {
    layersOverlay.classList.toggle('open');
    e.stopPropagation();
  });
  document.addEventListener('click', function(e) {
    if (!layersOverlay.contains(e.target)) {
      layersOverlay.classList.remove('open');
    }
  });

  // Warstwy mapy
  var mapLayers = {
    'standard': L.tileLayer('https://tiles.openrailwaymap.org/standard/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© OpenRailwayMap'}),
    'maxspeed': L.tileLayer('https://tiles.openrailwaymap.org/maxspeed/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© OpenRailwayMap'}),
    'signals': L.tileLayer('https://tiles.openrailwaymap.org/signals/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© OpenRailwayMap'}),
    'electrified': L.tileLayer('https://tiles.openrailwaymap.org/electrified/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© OpenRailwayMap'}),
    'gauge': L.tileLayer('https://tiles.openrailwaymap.org/gauge/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© OpenRailwayMap'}),
    'osm': L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {maxZoom: 19, attribution: '© OpenStreetMap'})
  };

  var map = L.map('map', {
    center: [50.324515929613604, 18.63885494221951],
    zoom: 12,
    layers: [mapLayers.osm, mapLayers.standard]
  });

  // Ustaw aktywne klasy dla domyślnych warstw
  document.querySelectorAll('.layer-item').forEach(function(btn) {
    if (btn.getAttribute('data-orm') === 'standard') btn.classList.add('active');
    btn.addEventListener('click', function() {
      var key = btn.getAttribute('data-orm');
      Object.keys(mapLayers).forEach(layerKey => { if (layerKey !== 'osm') map.removeLayer(mapLayers[layerKey]); });
      document.querySelectorAll('.layer-item').forEach(b => b.classList.remove('active'));
      map.addLayer(mapLayers[key]);
      btn.classList.add('active');
      if (typeof updateLegend === 'function') updateLegend(key);
    });
  });

// Markery z bazy
var markers = <?php echo json_encode($markers); ?>;
var productMap = <?php echo json_encode($product_map); ?>;
var childrenMap = <?php echo json_encode($children_map); ?>;
var leafletMarkers = {}; // id -> L.marker

function getStatusClass(statusId) {
  switch (String(statusId)) {
    case '1': return 'status-aktywny-bg';
    case '2': return 'status-wtrakcie-bg';
    case '3': return 'status-wyprodukowany-bg';
    case '4': return 'status-dostarczone-bg';
    case '5': return 'status-anulowany-bg';
    case '6': return 'status-zakonczony-bg';
    default: return '';
  }
}

// Funkcja do przełączania na marker podrzędny
window.switchToChildMarkerJS = function(parentId, childId) {
  if (leafletMarkers[parentId]) map.removeLayer(leafletMarkers[parentId]);
  if (leafletMarkers[childId]) {
    if (!map.hasLayer(leafletMarkers[childId])) map.addLayer(leafletMarkers[childId]);
    map.setView(leafletMarkers[childId].getLatLng(), 15);
    leafletMarkers[childId].openPopup();
  }
};

// Funkcja do powrotu do głównego produktu
window.switchToParentMarkerJS = function(childId) {
  var child = productMap[childId];
  if (!child || !child.parent_id) return;
  var parentId = child.parent_id;
  if (leafletMarkers[childId]) map.removeLayer(leafletMarkers[childId]);
  if (leafletMarkers[parentId]) {
    if (!map.hasLayer(leafletMarkers[parentId])) map.addLayer(leafletMarkers[parentId]);
    map.setView(leafletMarkers[parentId].getLatLng(), 15);
    leafletMarkers[parentId].openPopup();
  }
};

function createPopupHTML(marker) {
  let statusHtml = '';
  if (marker.order_status_id && marker.order_status_name) {
    statusHtml = `<span class="${getStatusClass(marker.order_status_id)}">${marker.order_status_name}</span><br>`;
  }

  let childSwitch = '';
  if (childrenMap[marker.product_id] && childrenMap[marker.product_id].length > 0) {
    childSwitch = `<div style="margin:8px 0 8px 0;">
      <b>Podrzędne produkty:</b><br>
      ${childrenMap[marker.product_id].map(cid => {
        let c = productMap[cid];
        if (!c) return '';
        return `<button onclick="window.switchToChildMarkerJS(${marker.id},${cid})" style="background:#eee;border:1px solid #bbb;padding:4px 10px;border-radius:6px;cursor:pointer;margin:2px 0;">
              ↓ ${c.product_name || ''} (${c.serial_number || ''})
            </button>`;
      }).join('<br>')}
    </div>`;
  }

  let parentSwitch = '';
  if (marker.parent_id && productMap[marker.parent_id]) {
    parentSwitch = `<div style="margin:8px 0;">
          <button onclick="window.switchToParentMarkerJS(${marker.id})" style="background:#eee;border:1px solid #bbb;padding:4px 10px;border-radius:6px;cursor:pointer;">
            ↑ Powrót do produktu nadrzędnego
          </button>
          <br>
          <span style="font-size:0.93em;color:#888;">${productMap[marker.parent_id].product_name || ''} (${productMap[marker.parent_id].serial_number || ''})</span>
        </div>`;
  }

  let productsHtml = '';
  if (marker.products && marker.products.length > 0) {
    productsHtml += '<br><strong>Produkty w zamówieniu:</strong><br>';
    productsHtml += marker.products.map((p, i) => {
      return `<div style="margin-bottom:10px;border-bottom:1px solid #ccc;padding-bottom:5px;">
        Produkt #${i + 1}: ${p.name || '-'}<br>
        Numer seryjny: ${p.serial_number || '-'}<br>
        <button onclick="window.showProductDetails(${marker.id}, ${i})" style="margin-top:5px;padding:4px 10px;">Zobacz szczegóły</button>
      </div>`;
    }).join('');
  }

  return statusHtml +
    '<strong>' + (marker.name || '-') + '</strong><br>' +
    childSwitch +
    parentSwitch +
    (marker.description ? marker.description + '<br><br>' : '') +
    'Data odbioru: ' + (marker.receipt_date || '-') + '<br>' +
    'Data gwarancji: ' + (marker.warranty_date || '-') + '<br><br>' +
    '<strong>Dane klienta:</strong><br>' +
    'Numer kontaktowy: ' + (marker.phone || '-') + '<br>' +
    'E-mail: ' + (marker.email || '-') + '<br>' +
    'Nazwa firmy: ' + (marker.company_name || '-') + '<br>' +
    'Imię: ' + (marker.client_name || '-') + '<br><br>' +
    '<strong>Dane odbiorcy:</strong><br>' +
    'Numer kontaktowy: ' + (marker.recipient_phone || '-') + '<br>' +
    'E-mail: ' + (marker.recipient_email || '-') + '<br>' +
    'Nazwa firmy: ' + (marker.recipient_company || '-') + '<br>' +
    'Imię: ' + (marker.recipient_name || '-') + '<br><br>' +
    'Numer linii: ' + (marker.line_number || '-') + '<br>' +
    'Kilometr: ' + (marker.kilometer || '-') + '<br><br>' +
    'Numer zamówienia: ' + (marker.order_item_number || '-') + '<br>' +
    productsHtml +
    (marker.image ? '<br><img src="../assets/images/' + marker.image + '" alt="marker" style="max-width:120px;max-height:120px;">' : '');
}

// ✅ Funkcja globalna: szczegóły produktu
window.showProductDetails = function(markerId, productIndex) {
  const marker = markers.find(m => m.id === markerId);
  if (!marker || !marker.products || !marker.products[productIndex]) return;

  const product = marker.products[productIndex];
  const html = `
    <strong>${product.name || '-'}</strong><br>
    Numer seryjny: ${product.serial_number || '-'}<br>
    Kategoria: ${product.category || '-'}<br>
    Data produkcji: ${product.production_date || '-'}<br>
    Opis: ${product.description || '-'}<br>
    Ilość w zamówieniu: ${product.quantity || '-'}<br>
    Wersja oprogramowania: ${product.software_version || '-'}<br><br>
    <button onclick="window.showProductList(${markerId})" style="padding:4px 10px;">← Powrót do listy produktów</button>
  `;

  const leafletMarker = leafletMarkers[markerId];
  if (leafletMarker) {
    if (!map.hasLayer(leafletMarker)) {
      map.addLayer(leafletMarker);
    }
    leafletMarker.setPopupContent(html).openPopup();
  } else {
    console.warn("Brak leafletMarker dla markerId:", markerId);
  }
};


// ✅ Funkcja globalna: powrót do listy produktów
window.showProductList = function(markerId) {
  const marker = markers.find(m => m.id === markerId);
  if (!marker) return;

  const leafletMarker = leafletMarkers[markerId];
  if (leafletMarker) {
    leafletMarker.setPopupContent(createPopupHTML(marker)).openPopup();
  }
};


  

// Tworzymy grupę klastrów
var markerClusterGroup = L.markerClusterGroup();

// Utworzenie markerów: tylko główne produkty na start
markers.forEach(function(marker) {
    if (marker.parent_id) return;

    var icon = null;
    if (marker.image) {
        icon = L.icon({
            iconUrl: '../assets/images/' + marker.image,
            iconSize: [32, 32],
            iconAnchor: [16, 32],
            popupAnchor: [0, -32]
        });
    }

    var m = L.marker([marker.coordinate_x, marker.coordinate_y], icon ? {icon: icon} : {});
    m.bindPopup(createPopupHTML(marker));

    // Dodajemy marker do grupy klastrów
    markerClusterGroup.addLayer(m);

    // Zachowujemy referencję
    leafletMarkers[marker.product_id] = m;
});

// Dodajemy grupę klastrów do mapy (raz, po pętli)
map.addLayer(markerClusterGroup);

markerClusterGroup.on('clustermouseover', function (a) {
    var markers = a.layer.getAllChildMarkers(); // pobiera wszystkie markery w clusterze
    var latlngs = markers.map(function(m) { return m.getLatLng(); });

    if (latlngs.length > 2) { // potrzebne min 3 punkty dla polygonu
        if (a.layer._polygon) map.removeLayer(a.layer._polygon);

        // Tworzenie obszaru (convex hull)
        a.layer._polygon = L.polygon(latlngs, {
            color: '#3388ff',
            weight: 2,
            fillColor: '#3388ff',
            fillOpacity: 0.15,
            dashArray: '5,5'
        }).addTo(map);
    }
});

markerClusterGroup.on('clustermouseout', function (a) {
    if (a.layer._polygon) {
        map.removeLayer(a.layer._polygon);
        a.layer._polygon = null;
    }
});
var points = markers.map(m => [m.getLatLng().lng, m.getLatLng().lat]);
var hull = turf.convex(turf.featureCollection(points.map(p => turf.point(p))));
if(hull) L.geoJSON(hull, {color:'#3388ff', fillOpacity:0.15}).addTo(map);
var markerClusterGroup = L.markerClusterGroup({
    maxClusterRadius: 80,
    spiderfyOnMaxZoom: true,
    showCoverageOnHover: false,
});


  // Utwórz markery podrzędne, ale nie dodawaj ich do mapy
  markers.forEach(function(marker) {
    if (!marker.parent_id) return;
    var icon = null;
    if (marker.image) {
      icon = L.icon({
        iconUrl: '../assets/images/' + marker.image,
        iconSize: [32, 32],
        iconAnchor: [16, 32],
        popupAnchor: [0, -32]
      });
    }
    var m = L.marker([marker.coordinate_x, marker.coordinate_y], icon ? {icon: icon} : {});
    m.bindPopup(createPopupHTML(marker));
    leafletMarkers[marker.product_id] = m;
    // NIE dodawaj do mapy!
  });

  // Przykładowe markery stałe
  var homeIcon = L.icon({ iconUrl: '../assets/images/home.png', iconSize: [32, 32], iconAnchor: [16, 32], popupAnchor: [0, -32] });
  L.marker([50.3243614184661, 18.638735536585532], {icon: homeIcon}).addTo(map).bindPopup("<b>ETA Gliwice R&D</b><br>Siedziba R&D.<br>ul. Portowa 28M, 44-100 Gliwice");

  var officeIcon = L.icon({ iconUrl: '../assets/images/office.png', iconSize: [32, 32], iconAnchor: [16, 32], popupAnchor: [0, -32] });
  L.marker([50.28479335126367, 18.669685283116415], {icon: officeIcon}).addTo(map).bindPopup("<b>ETA Gliwice biuro</b><br>Główne biuro.<br>ul. Jasna 14, 44-100 Gliwice");

  var baseIcon = L.icon({ iconUrl: '../assets/images/flag.png', iconSize: [32, 32], iconAnchor: [16, 32], popupAnchor: [0, -32] });
  L.marker([50.251804411646276, 18.738602910745996], {icon: baseIcon}).addTo(map).bindPopup("<b>ETA Gliwice baza</b><br>Baza firmy.<br>ul. Gliwicka 19, 44-177 Przyszowice");

  // 🔎 WYSZUKIWARKA (po order_number) — PRIORYTET, unikalne wyniki
  var searchInput = document.getElementById('markerSearch');
  var resultsDiv  = document.getElementById('searchResults');

  function setVisibilityByPredicate(predicate) {
    markers.forEach(function(m) {
      var lm = leafletMarkers[m.id];
      if (!lm) return;
      if (predicate(m)) {
        if (!map.hasLayer(lm)) lm.addTo(map);
      } else {
        if (map.hasLayer(lm)) map.removeLayer(lm);
      }
    });
  }

  function showAllMarkers() { setVisibilityByPredicate(() => true); }

  function applyFilterIfNoSearch() {
    if (searchInput.value.trim()) return; // priorytet wyszukiwarki
    const field = filterField.value;
    const value = filterValue.value;
    if (!field || !value) { showAllMarkers(); return; }
    setVisibilityByPredicate(m => (m[field] || '-') === value);
  }

  searchInput.addEventListener('input', function() {
    var q = (this.value || '').toLowerCase();
    resultsDiv.innerHTML = '';

    if (!q) {
      resultsDiv.style.display = 'none';
      applyFilterIfNoSearch();
      return;
    }

    // Dopasowania po fragmencie numeru zamówienia
    var matches = markers.filter(m => ((m.order_number || '').toString().toLowerCase().includes(q)) );

    // usuń duplikaty po numerze zamówienia
    var uniqueMatches = [...new Map(matches.map(r => [r.order_number, r])).values()];

    // pokaż tylko dopasowane markery
    setVisibilityByPredicate(m => ((m.order_number || '').toString().toLowerCase().includes(q)) );

    if (uniqueMatches.length === 0) { resultsDiv.style.display = 'none'; return; }

    resultsDiv.style.display = 'block';
    uniqueMatches.forEach(function(m) {
      var item = document.createElement('div');
      item.style.padding = '6px';
      item.style.cursor = 'pointer';
      item.style.borderBottom = '1px solid #eee';
        item.style.color = 'black';
      item.innerHTML = `<strong>${m.order_number || '-'}</strong> | ${m.product_name || '-'} (${m.category || '-'})`;
      item.onclick = function() {
        map.setView([m.coordinate_x, m.coordinate_y], 15);
        leafletMarkers[m.id].openPopup();
        resultsDiv.style.display = 'none';
        searchInput.value = m.order_number || '';
      };
      resultsDiv.appendChild(item);
    });
  });

  // ESC czyści wyszukiwarkę i przywraca filtr/pełny widok
  searchInput.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') { this.value = ''; resultsDiv.style.display = 'none'; applyFilterIfNoSearch(); }
  });

  // 🧭 FILTR (osobna funkcja)
  var filterField = document.getElementById('filterField');
  var filterValue = document.getElementById('filterValue');
  var filterClear = document.getElementById('filterClear');

  function populateFilterValues(field) {
    filterValue.innerHTML = '<option value="">— Wybierz wartość —</option>';
    if (!field) { filterValue.disabled = true; return; }
    var set = new Set();
    markers.forEach(m => { if (m[field] && m[field] !== '-') set.add(m[field]); });
    Array.from(set).sort((a,b)=> String(a).localeCompare(String(b),'pl')).forEach(val => {
      var opt = document.createElement('option'); opt.value = val; opt.textContent = val; filterValue.appendChild(opt);
    });
    filterValue.disabled = false;
  }

  filterField.addEventListener('change', function() {
    populateFilterValues(this.value);
    applyFilterIfNoSearch();
  });

  filterValue.addEventListener('change', function() {
    applyFilterIfNoSearch();
  });

  filterClear.addEventListener('click', function() {
    filterField.value = '';
    populateFilterValues('');
    if (!searchInput.value.trim()) showAllMarkers();
  });

  // Start: pokaż wszystko
  showAllMarkers();

  // Dynamiczna legenda OpenRailwayMap
  const legendSelect = document.getElementById('legendStyle');
  const legendIframe = document.getElementById('legendIframe');
  if (legendSelect && legendIframe) {
    legendSelect.addEventListener('change', function() {
      let style = legendSelect.value;
      let url = '';
      switch(style) {
        case 'standard': url = 'https://openrailwaymap.org/legend-generator.php?zoom=11&style=standard&lang=pl'; break;
        case 'electrified': url = 'https://openrailwaymap.org/legend-generator.php?zoom=10&style=electrified&lang=pl'; break;
        case 'gauge': url = 'https://openrailwaymap.org/legend-generator.php?zoom=2&style=gauge&lang=pl'; break;
        case 'signals': url = 'https://openrailwaymap.org/legend-generator.php?zoom=4&style=signals&lang=pl'; break;
        case 'maxspeed': url = 'https://openrailwaymap.org/legend-generator.php?zoom=2&style=maxspeed&lang=pl'; break;
        default: url = 'https://openrailwaymap.org/legend-generator.php?zoom=11&style=standard&lang=pl';
      }
      legendIframe.src = url;
    });
  }
});
</script>

<script>
const notifIcon = document.getElementById('notification-icon');
const notifDropdown = document.getElementById('notification-dropdown');

notifIcon.addEventListener('click', function(e){
    e.stopPropagation();
    const isOpen = notifDropdown.style.display === 'block';

    if(isOpen){
        notifDropdown.style.display = 'none';
        notifIcon.classList.remove('open');
    } else {
        notifDropdown.style.display = 'block';
        notifIcon.classList.add('open');

        // jeśli były nowe powiadomienia – oznacz jako przeczytane
        if(notifIcon.dataset.hasNew === '1'){
            notifIcon.dataset.hasNew = '0';
            notifIcon.classList.remove('has-new');

            // AJAX do backendu (ceo.php)
            fetch('ceo.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'mark_read=1'
            });
        }
    }
});

document.addEventListener('click', function(e){
    if(!notifIcon.contains(e.target) && !notifDropdown.contains(e.target)){
        notifDropdown.style.display = 'none';
        notifIcon.classList.remove('open');
    }
});

// Poprawiona obsługa zamykania powiadomienia (X)
document.querySelectorAll('.notif-close').forEach(btn => {
    btn.addEventListener('click', function(e){
        e.stopPropagation();
        const item = this.closest('.notification-item');
        const id = item.dataset.id;
        const type = item.dataset.type;
        const loader = item.querySelector('.notif-loader');
        this.style.display = 'none';
        loader.style.display = 'inline';

        fetch('ceo.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: `dismiss_notification=1&notif_id=${encodeURIComponent(id)}&notif_type=${encodeURIComponent(type)}`
        })
        .then(res => res.json())
        .then(data => {
            if(data.success){
                item.remove();
            } else {
                loader.style.display = 'none';
                this.style.display = 'inline';
                alert('Błąd przy ukrywaniu powiadomienia');
            }
        })
        .catch(()=>{
            loader.style.display = 'none';
            this.style.display = 'inline';
            alert('Błąd sieci');
        });
    });
});
</script>
</body>
</html>
