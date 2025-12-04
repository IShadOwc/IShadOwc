<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

session_start();
if (!isset($_SESSION['user_id'])) {
  header("Location: login.php");
  exit;
}
require_once '../includes/db.php';
$user_id = $_SESSION['user_id'];

// --- Obsługa przypisania siebie do zamówienia (przed jakimkolwiek outputem) ---
if (isset($_GET['assign_order_id'])) {
  $assign_order_id = intval($_GET['assign_order_id']);
  // Sprawdź czy już przypisany
  $check = $mysqli->query("SELECT 1 FROM order_assignments WHERE order_id=$assign_order_id AND user_id=$user_id");
  if ($check && $check->num_rows == 0) {
    $mysqli->query("INSERT INTO order_assignments (order_id, user_id) VALUES ($assign_order_id, $user_id)");
  }
  header("Location: dashboard.php");
  exit;
}

// --- Obsługa usuwania przypisania użytkownika do realizacji (przed jakimkolwiek outputem) ---
if (isset($_GET['unassign_order_id']) && isset($_GET['remove_user_id'])) {
    $unassign_order_id = intval($_GET['unassign_order_id']);
    $remove_user_id = intval($_GET['remove_user_id']);
    // Admin może usuwać każdego, zwykły user tylko siebie
    if ($remove_user_id == $user_id || (isset($_SESSION['role_id']) && $_SESSION['role_id'] == 1) || (isset($role_id) && $role_id == 1)) {
        $mysqli->query("DELETE FROM order_assignments WHERE order_id=$unassign_order_id AND user_id=$remove_user_id");
    }
    header("Location: dashboard.php");
    exit;
}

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

$user_roles = [];
$res = $mysqli->query("SELECT r.name FROM user_roles ur LEFT JOIN roles r ON ur.role_id = r.id WHERE ur.user_id = $user_id");
while ($row = $res->fetch_assoc()) $user_roles[] = $row['name'];

$role_descriptions = [
    'user' => 'Podstawowy dostęp do systemu',
    'dashboard' => 'Dostęp do panelu podsumowań',
    'components' => 'Zarządzanie komponentami',
    'orders' => 'Obsługa zamówień',
    'api' => 'Dostęp do API',
    'magazyn' => 'Zarządzanie magazynem',
    'ceo' => 'Pełne uprawnienia administracyjne'
];

// Pobierz ustawienia widżetów użytkownika
$widget_settings = [];
$res = $mysqli->query("SELECT widget_name, enabled FROM user_dashboard_settings WHERE user_id = $user_id");
while ($row = $res->fetch_assoc()) {
    $widget_settings[$row['widget_name']] = (bool)$row['enabled'];
}
function isWidgetEnabled($name, $settings) {
    return isset($settings[$name]) ? $settings[$name] : true;
}

// Przykładowe dane do wykresów
$order_stats = [];
$res = $mysqli->query("SELECT DATE(order_date) as d, COUNT(*) as cnt FROM orders GROUP BY d ORDER BY d DESC LIMIT 30");
while ($row = $res->fetch_assoc()) $order_stats[] = $row;

// Statystyki produktów (jak było)
$product_stats = [];
$res = $mysqli->query("SELECT marker, COUNT(*) as cnt FROM eta_products GROUP BY marker");
while ($row = $res->fetch_assoc()) $product_stats[] = $row;

// Statystyki zamówień wg miesięcy (np. ostatnie 2 lata)
// Statystyki wg miesięcy i kategorii
// Statystyki zamówień wg miesięcy (wg produktów)
$order_stats_by_month = [];
$res = $mysqli->query("
  SELECT DATE_FORMAT(o.order_date, '%Y-%m') AS d, p.marker, COUNT(*) AS cnt
  FROM orders o
  JOIN order_product_links opl ON opl.order_id = o.id
  JOIN eta_products p ON opl.product_id = p.id
  GROUP BY d, p.marker
  ORDER BY d, p.marker
");
while ($row = $res->fetch_assoc()) {
    $order_stats_by_month[$row['marker']][$row['d']] = $row['cnt'];
}

// Ustal wszystkie miesiące (od najstarszego do najnowszego)
$months = [];
foreach ($order_stats_by_month as $marker => $vals) {
    $months = array_merge($months, array_keys($vals));
}
$months = array_values(array_unique($months));
sort($months);

// Przygotuj datasety do Chart.js
$datasets_month = [];
$colors = ['#4B77D1','#75FB4C','#FF9933','#CC3366','#00CCCC','#FFCC00','#9966CC'];
$i = 0;
foreach ($order_stats_by_month as $marker => $vals) {
    $data = [];
    foreach ($months as $m) {
        $data[] = $vals[$m] ?? 0;
    }
    $datasets_month[] = [
        'label' => $marker,
        'data' => $data,
        'backgroundColor' => $colors[$i % count($colors)]
    ];
    $i++;
}

// Statystyki zamówień wg lat (wg produktów)
$order_stats_by_year = [];
$res = $mysqli->query("
  SELECT YEAR(o.order_date) AS y, p.marker, COUNT(*) AS cnt
  FROM orders o
  JOIN order_product_links opl ON opl.order_id = o.id
  JOIN eta_products p ON opl.product_id = p.id
  GROUP BY y, p.marker
  ORDER BY y, p.marker
");
while ($row = $res->fetch_assoc()) {
    $order_stats_by_year[$row['marker']][$row['y']] = $row['cnt'];
}

// Ustal wszystkie lata (od najstarszego do najnowszego)
$years = [];
foreach ($order_stats_by_year as $marker => $vals) {
    $years = array_merge($years, array_keys($vals));
}
$years = array_values(array_unique($years));
sort($years);

// Przygotuj datasety do Chart.js
$datasets_year = [];
$i = 0;
foreach ($order_stats_by_year as $marker => $vals) {
    $data = [];
    foreach ($years as $y) {
        $data[] = $vals[$y] ?? 0;
    }
    $datasets_year[] = [
        'label' => $marker,
        'data' => $data,
        'backgroundColor' => $colors[$i % count($colors)]
    ];
    $i++;
}

$chart_data_month = [
    'labels' => $months,
    'datasets' => $datasets_month
];

$chart_data_year = [
    'labels' => $years,
    'datasets' => $datasets_year
];



// Statystyki zamówień wg lat (cały okres)
$order_stats_by_year = [];
$res = $mysqli->query("
    SELECT YEAR(order_date) AS y, COUNT(*) AS cnt
    FROM orders
    GROUP BY y
    ORDER BY y
");
while ($row = $res->fetch_assoc()) $order_stats_by_year[] = $row;

$widget_settings = [];
$res = $mysqli->query("SELECT widget_name, enabled FROM user_dashboard_settings WHERE user_id = $user_id");
while ($row = $res->fetch_assoc()) {
    $widget_settings[$row['widget_name']] = (bool)$row['enabled'];
}
function showWidget($name) {
    global $widget_settings;
    return isset($widget_settings[$name]) ? $widget_settings[$name] : true;
}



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

// Statystyki zamówień wg lat (cały okres) – z podziałem na kategorię
$order_stats_by_year = [];
$res = $mysqli->query("
    SELECT YEAR(o.order_date) AS y, p.marker, COUNT(*) AS cnt
    FROM order_product_links opl
    JOIN orders o ON opl.order_id = o.id
    JOIN eta_products p ON opl.product_id = p.id
    GROUP BY y, p.marker
    ORDER BY y, p.marker
");
while ($row = $res->fetch_assoc()) {
    $order_stats_by_year[$row['marker']][$row['y']] = $row['cnt'];
}

// Ustal wszystkie lata (od najstarszego do najnowszego)
$years = [];
foreach ($order_stats_by_year as $cat => $vals) {
    $years = array_merge($years, array_keys($vals));
}
$years = array_values(array_unique($years));
sort($years);

// Przygotuj datasety
$datasets_year = [];
$colors = ['#4B77D1','#75FB4C','#FF9933','#CC3366','#00CCCC']; // przykładowe kolory
$i = 0;
foreach ($order_stats_by_year as $cat => $vals) {
    $data = [];
    foreach ($years as $y) {
        $data[] = $vals[$y] ?? 0;
    }
    $datasets_year[] = [
        'label' => $cat,
        'data' => $data,
        'backgroundColor' => $colors[$i % count($colors)]
    ];
    $i++;
}

$chart_data_year = [
    'labels' => $years,
    'datasets' => $datasets_year
];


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
    <title>Dashboard</title>
    <link rel="stylesheet" href="../assets/styles/style.css">
    <script>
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
  <div class="dashboard-tiles">

    <?php if (isWidgetEnabled('orders_count', $widget_settings)): ?>
    <div class="tile">
      <div class="tile-header">
        <span>Liczba zamówień</span>
      </div>
      <div class="tile-value"><?= $mysqli->query("SELECT COUNT(*) FROM orders")->fetch_row()[0] ?></div>
    </div>
    <?php endif; ?>

    <?php if (isWidgetEnabled('products_count', $widget_settings)): ?>
    <div class="tile">
      <div class="tile-header">
        <span>Liczba produktów</span>
      </div>
      <div class="tile-value"><?= $mysqli->query("SELECT COUNT(*) FROM eta_products")->fetch_row()[0] ?></div>
    </div>
    <?php endif; ?>


<?php if (isWidgetEnabled('orders_count', $widget_settings)): ?>
  <?php
  // Pobierz dostępne statusy zamówień
  $statuses = $mysqli->query("SELECT id, name FROM order_statuses ORDER BY name");
  $selected_status = intval($_GET['status_filter'] ?? 0);

  // Zlicz zamówienia wg statusu
  if ($selected_status > 0) {
    $stmt = $mysqli->prepare("SELECT COUNT(*) FROM orders WHERE status = ?");
    $stmt->bind_param("i", $selected_status);
    $stmt->execute();
    $stmt->bind_result($count);
    $stmt->fetch();
    $stmt->close();
  } else {
    // Bez filtra — zlicz wszystkie zamówienia
    $count = $mysqli->query("SELECT COUNT(*) FROM orders")->fetch_row()[0];
  }
  ?>
  <div class="tile">
    <div class="tile-header">
      <span>Liczba zamówień</span>
      <form method="get" style="margin-top:8px;">
        <select name="status_filter" onchange="this.form.submit()" style="width:100%;padding:4px;">
          <option value="0">Wszystkie statusy</option>
          <?php while ($row = $statuses->fetch_assoc()): ?>
            <option value="<?= $row['id'] ?>" <?= ($row['id'] == $selected_status) ? 'selected' : '' ?>>
              <?= htmlspecialchars($row['name']) ?>
            </option>
          <?php endwhile; ?>
        </select>
      </form>
    </div>
    <div class="tile-value"><?= $count ?></div>
  </div>
<?php endif; ?>



  <?php if (showWidget('kpi_orders')): ?>
<div class="tile">
  <div class="tile-header"><span>Zamówienia (30 dni)</span></div>
  <div class="tile-value">
    <?= $mysqli->query("SELECT COUNT(*) FROM orders WHERE order_date >= CURDATE() - INTERVAL 30 DAY")->fetch_row()[0] ?>
  </div>
</div>
<?php endif; ?>
  </div>

 <?php if (isWidgetEnabled('orders_chart', $widget_settings)): ?>
<div class="block">
  <h2>Statystyki zamówień</h2>
  <select id="ordersView">
    <option value="month">Miesiące</option>
    <option value="year">Lata</option>
  </select>
  <canvas id="ordersChart" width="600" height="220"></canvas>
</div>
<?php endif; ?>

  <?php if (isWidgetEnabled('products_chart', $widget_settings)): ?>
  <div class="block">
    <h2>Produkty wg wyróżnika</h2>
    <canvas id="productsChart" width="600" height="220"></canvas>
  </div>
  <?php endif; ?>

<?php if (showWidget('timeline_orders')): ?>
<div class="block">
  <h2>Ostatnie 5 produktów</h2>

  <table class="orders-table">
    <thead>
      <tr>
        <th>Kategoria - Produkt</th>
        <th>Klient - Firma</th>
        <th>Numer seryjny</th>
        <th>Data zamówienia</th>
      </tr>
    </thead>
    <tbody>
      <?php
      $query = "
      SELECT 
        p.marker,
        p.name AS product_name,
        c.name AS client_name,
        c.company_name,
        p.serial_number AS product_serial_number,
        o.order_date
      FROM order_product_links opl
      JOIN orders o ON opl.order_id = o.id
      JOIN eta_products p ON opl.product_id = p.id
      JOIN clients c ON o.client_id = c.id
      ORDER BY o.order_date DESC
      LIMIT 5
    ";


      $res = $mysqli->query($query);
      while ($row = $res->fetch_assoc()) {
          echo "<tr>
          <td>{$row['marker']} - {$row['product_name']}</td>
          <td>{$row['client_name']} - {$row['company_name']}</td>
          <td>{$row['product_serial_number']}</td>
          <td>{$row['order_date']}</td>
          </tr>";
      }
      ?>
    </tbody>
  </table>
</div>
<?php endif; ?>

<div class="block">
  <h2>Nadchodzące realizacje</h2>
  <?php
  // Paleta kolorów (bez pomarańczowego)
  $user_colors = [
    '#4B77D1', '#75FB4C', '#CC3366', '#00CCCC', '#9B59B6',
    '#F1C40F', '#16A085', '#E74C3C', '#2ECC71', '#34495E'
  ];

  // Pobierz nadchodzące zamówienia (status 1 lub 2 = nowe/w trakcie)
  $orders = [];
  $sql = "
  SELECT 
    o.id, 
    o.order_date, 
    o.status, 
    s.name AS status_name, 
    o.client_id, 
    c.company_name, 
    p.name AS product_name
  FROM order_product_links opl
  JOIN orders o ON opl.order_id = o.id
  JOIN eta_products p ON opl.product_id = p.id
  JOIN order_statuses s ON o.status = s.id
  JOIN clients c ON o.client_id = c.id
  WHERE o.status IN (1,2,3,4)
  ORDER BY o.order_date ASC
";

  $res = $mysqli->query($sql);
  while ($row = $res->fetch_assoc()) {
    $orders[$row['id']] = $row;
    $orders[$row['id']]['assigned_users'] = [];
  }

  // Pobierz przypisanych użytkowników do tych zamówień
  if (!empty($orders)) {
    $order_ids = implode(',', array_map('intval', array_keys($orders)));
    $sql = "
      SELECT oa.order_id, u.id as user_id, u.username, u.full_name
      FROM order_assignments oa
      JOIN users u ON oa.user_id = u.id
      WHERE oa.order_id IN ($order_ids)
    ";
    $res = $mysqli->query($sql);
    // Kolory z :root: (przygotuj tablicę z CSS)
    $user_colors = [
      'var(--user-color1, #4B77D1)',
      'var(--user-color2, #75FB4C)',
      'var(--user-color3, #CC3366)',
      'var(--user-color4, #00CCCC)',
      'var(--user-color5, #9B59B6)',
      'var(--user-color6, #F1C40F)',
      'var(--user-color7, #16A085)',
      'var(--user-color8, #E74C3C)',
      'var(--user-color9, #2ECC71)',
      'var(--user-color10, #34495E)'
    ];
    $user_color_map = [];
    $color_idx = 0;
    while ($row = $res->fetch_assoc()) {
      if (!isset($user_color_map[$row['user_id']])) {
        $user_color_map[$row['user_id']] = $user_colors[$color_idx % count($user_colors)];
        $color_idx++;
      }
      $row['color'] = $user_color_map[$row['user_id']];
      $orders[$row['order_id']]['assigned_users'][] = $row;
    }
  }

  // Sprawdź czy użytkownik ma rolę 3 (może się przypisać)
  $can_assign = false;
  $res = $mysqli->query("SELECT 1 FROM user_roles WHERE user_id = $user_id AND role_id = 3");
  if ($res && $res->num_rows > 0) $can_assign = true;
  ?>
  <ul class="upcoming-orders-list">
    <?php foreach ($orders as $order): ?>
      <li class="upcoming-order-item">
        <div class="order-main">
          <span class="order-date"><?= date('Y-m-d', strtotime($order['order_date'])) ?></span>
          <span class="order-product"><?= htmlspecialchars($order['product_name']) ?></span>
          <span class="order-client"><?= htmlspecialchars($order['company_name']) ?></span>
<?php
// Mapowanie statusów -> klasy CSS
$status_classes = [
  1 => 'status-aktywny-bg',     // aktywny
  2 => 'status-wtrakcie-bg',    // w trakcie
  3 => 'status-wyprodukowany-bg', // wyprodukowany
  4 => 'status-dostarczony-bg',   // dostarczony
  5 => 'status-anulowany-bg',   // anulowany
  6 => 'status-zakonczony-bg',  // zakończony
];

$status_class = $status_classes[$order['status']] ?? 'status-other-bg';
?>
<span class="order-status <?= $status_class ?>">
  <?= htmlspecialchars($order['status_name']) ?>
</span>
        </div>
        <div class="order-assigned-users">
          <?php
            $already_assigned = false;
            foreach ($order['assigned_users'] as $user) {
              if ($user['user_id'] == $user_id) $already_assigned = true;
            }
          ?>
          <?php if (!empty($order['assigned_users'])): ?>
            <?php foreach ($order['assigned_users'] as $user): ?>
              <span class="user-avatar"
                title="<?= htmlspecialchars($user['full_name'] ?? $user['username']) ?>"
                data-user-id="<?= $user['user_id'] ?>"
                data-order-id="<?= $order['id'] ?>"
                <?php if ($user['user_id'] == $user_id || (isset($role_id) && $role_id == 1)): ?>
                  style="cursor:pointer;position:relative;"
                <?php endif; ?>
              >
                <!-- Ikona usera SVG, fill jako kolor osoby -->
                <svg xmlns="http://www.w3.org/2000/svg" height="18px" viewBox="0 -960 960 960" width="18px" style="vertical-align:middle;">
                  <path d="M480-480q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 66-47 113t-113 47ZM160-160v-112q0-34 17.5-62.5T224-378q62-31 126-46.5T480-440q66 0 130 15.5T736-378q29 15 46.5 43.5T800-272v112H160Z" fill="<?= $user['color'] ?>"/>
                </svg>
                <span class="remove-tooltip" style="display:none;position:absolute;top:-30px;left:50%;transform:translateX(-50%);background:#222;color:#fff;padding:3px 10px;border-radius:6px;font-size:0.95em;white-space:nowrap;z-index:10;"></span>
              </span>
            <?php endforeach; ?>
          <?php else: ?>
            <span style="color:#aaa;font-size:0.9em;">Brak przypisanych</span>
          <?php endif; ?>

          <?php if ($can_assign && !$already_assigned): ?>
            <a href="?assign_order_id=<?= $order['id'] ?>" class="assign-me-link" title="Przypisz mnie do realizacji">
              <!-- Ikona dodania siebie, zielony -->
              <svg xmlns="http://www.w3.org/2000/svg" height="18px" viewBox="0 -960 960 960" width="18px" style="vertical-align:middle;">
                <path d="M720-400v-120H600v-80h120v-120h80v120h120v80H800v120h-80Zm-360-80q-66 0-113-47t-47-113q0-66 47-113t113-47q66 0 113 47t47 113q0 66-47 113t-113 47ZM40-160v-112q0-34 17.5-62.5T104-378q62-31 126-46.5T360-440q66 0 130 15.5T616-378q29 15 46.5 43.5T680-272v112H40Z" fill="var(--user-color2, #75FB4C)"/>
              </svg>
            </a>
          <?php endif; ?>
        </div>
      </li>
    <?php endforeach; ?>
    <?php if (empty($orders)): ?>
      <li style="color:#888;">Brak nadchodzących realizacji</li>
    <?php endif; ?>
  </ul>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {
  // Obsługa tooltipa i usuwania przypisania
  let confirmMap = {};
  document.querySelectorAll('.user-avatar').forEach(function(avatar) {
    const userId = avatar.getAttribute('data-user-id');
    const orderId = avatar.getAttribute('data-order-id');
    const tooltip = avatar.querySelector('.remove-tooltip');
    const currentUserId = <?= (int)$user_id ?>;
    const isAdmin = <?= (isset($role_id) && $role_id == 1) ? 'true' : 'false' ?>;
    if (parseInt(userId) === currentUserId || isAdmin) {
      avatar.addEventListener('mouseenter', function() {
        if (!confirmMap[userId + '-' + orderId]) {
          tooltip.textContent = 'Kliknij, aby usunąć przydział';
          tooltip.style.display = 'block';
        }
      });
      avatar.addEventListener('mouseleave', function() {
        tooltip.style.display = 'none';
        confirmMap[userId + '-' + orderId] = false;
      });
      avatar.addEventListener('click', function(e) {
        if (!confirmMap[userId + '-' + orderId]) {
          tooltip.textContent = 'Na pewno usunąć?';
          tooltip.style.display = 'block';
          confirmMap[userId + '-' + orderId] = true;
          setTimeout(() => {
            tooltip.style.display = 'none';
            confirmMap[userId + '-' + orderId] = false;
          }, 2000);
        } else {
          window.location.href = '?unassign_order_id=' + orderId + '&remove_user_id=' + userId;
        }
      });
    }
  });
});
</script>
<?php
// Obsługa przypisania siebie do zamówienia
if (isset($_GET['unassign_order_id']) && isset($_GET['remove_user_id'])) {
    $unassign_order_id = intval($_GET['unassign_order_id']);
    $remove_user_id = intval($_GET['remove_user_id']);
    // Admin może usuwać każdego, zwykły user tylko siebie
    if ($remove_user_id == $user_id || (isset($role_id) && $role_id == 1)) {
        $mysqli->query("DELETE FROM order_assignments WHERE order_id=$unassign_order_id AND user_id=$remove_user_id");
    }
    header("Location: dashboard.php");
    exit;
}
?>


<?php if (showWidget('timeline_orders')): ?>
<div class="block">
  <h2>Ostatnie 5 zamówień</h2>

<table class="orders-table">
  <thead>
    <tr>
      <th>Numer zamówienia</th>
      <th>Klient - Firma</th>
      <th>Odbiorca</th>
      <th>Status</th>
      <th>Data zamówienia</th>
    </tr>
  </thead>
  <tbody>
    <?php
    $query = "
      SELECT 
        o.order_name,
        c.name AS client_name,
        c.company_name,
        r.company_name AS recipient_company,
        os.name AS status_name,
        o.order_date
      FROM orders o
      LEFT JOIN clients c ON o.client_id = c.id
      LEFT JOIN clients r ON o.recipient_id = r.id
      LEFT JOIN order_statuses os ON o.status = os.id
      ORDER BY o.order_date DESC
      LIMIT 5
    ";

    $res = $mysqli->query($query);
    while ($row = $res->fetch_assoc()) {
        echo "<tr>
          <td>{$row['order_name']}</td>
          <td>{$row['client_name']} - {$row['company_name']}</td>
          <td>{$row['recipient_company']}</td>
          <td>{$row['status_name']}</td>
          <td>{$row['order_date']}</td>
        </tr>";
    }
    ?>
  </tbody>
</table>


</div>
<?php endif; ?>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
  <?php if (isWidgetEnabled('orders_chart', $widget_settings)): ?>
  var ctx = document.getElementById('ordersChart').getContext('2d');

  var dataByMonth = {
    labels: <?= json_encode($months) ?>,
    datasets: <?= json_encode($datasets_month) ?>
  };

  var dataByYear = {
    labels: <?= json_encode($years) ?>,
    datasets: <?= json_encode($datasets_year) ?>
  };

  // Inicjalizacja tylko raz (np. startowo miesiące)
var ordersChart = new Chart(ctx, {
  type: 'bar',
  data: dataByMonth,
  options: {
    responsive: true,
    plugins: {
      tooltip: { mode: 'index', intersect: false }
    },
    scales: {
      x: { stacked: true },
      y: { 
        stacked: true,
        ticks: { precision: 0 } // <- DODAJ TO
      }
    }
  }
});


  // Przełączanie danych
  document.getElementById('ordersView').addEventListener('change', function(e) {
    if (e.target.value === 'year') {
      ordersChart.data = dataByYear;
    } else {
      ordersChart.data = dataByMonth;
    }
    ordersChart.update();
  });
  <?php endif; ?>

  <?php if (isWidgetEnabled('products_chart', $widget_settings)): ?>
  var ctx2 = document.getElementById('productsChart').getContext('2d');
  var productsChart = new Chart(ctx2, {
    type: 'bar',
    data: {
      labels: <?= json_encode(array_column($product_stats, 'marker')) ?>,
      datasets: [{
        label: 'Liczba produktów',
        data: <?= json_encode(array_column($product_stats, 'cnt')) ?>,
        backgroundColor: [
  '#75FB4C', // 1. kolumna
  '#4CC3FB', // 2. kolumna
  '#FB4C75', // 3. kolumna
  '#FBC34C', // 4. kolumna
  '#9B4CFB', // 5. kolumna
  '#4CFBA3'  // 6. kolumna
]

      }]
    }
  });
  <?php endif; ?>
});
</script>


<script src="../scripts/scripts.js"></script>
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