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

// Pobierz produkty i komponenty z magazynu
$products = [];
$res = $mysqli->query("SELECT id, name, marker, stock, to_order FROM eta_products ORDER BY name");
while ($row = $res->fetch_assoc()) $products[] = $row;

$components = [];
$res = $mysqli->query("SELECT id, name, category, stock, suggested_stock FROM components ORDER BY name");
while ($row = $res->fetch_assoc()) $components[] = $row;

// Statystyki
$total_products = count($products);
$total_components = count($components);
// Produkty nie mają suggested_stock, więc nie licz low_products
$low_products = count(array_filter($products, fn($p) => $p['stock'] < $p['to_order']));
$low_components = count(array_filter($components, fn($c) => $c['stock'] < $c['suggested_stock']));

// Obsługa edycji sugerowanego stanu (tylko rola id=1 lub 7) - tylko dla komponentów!
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_suggested_stock']) && ($role_id == 1 || $role_id == 7)) {
    $type = $_POST['type'];
    $id = intval($_POST['id']);
    $value = intval($_POST['suggested_stock']);
    if ($type === 'component') {
        $stmt = $mysqli->prepare("UPDATE components SET suggested_stock=? WHERE id=?");
        $stmt->bind_param("ii", $value, $id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: storage.php");
    exit;
}

// Obsługa edycji ilości magazynowej (stock) komponentu
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_stock']) && ($role_id == 1 || $role_id == 7)) {
    $type = $_POST['type'];
    $id = intval($_POST['id']);
    $value = intval($_POST['stock']);
    if ($type === 'component') {
        $stmt = $mysqli->prepare("UPDATE components SET stock=?, last_update=NOW() WHERE id=?");
        $stmt->bind_param("ii", $value, $id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: storage.php");
    exit;
}

// Obsługa edycji ilości na stanie dla produktów (rola 1 lub 7)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_stock']) && ($role_id == 1 || $role_id == 7)) {
    $type = $_POST['type'] ?? '';
    $id = intval($_POST['id'] ?? 0);
    $value = intval($_POST['stock'] ?? -1);
    echo "<pre>";
var_dump($_POST);
echo "</pre>";
exit;


    if ($type === 'product' && $id > 0 && $value >= 0) {
        $stmt = $mysqli->prepare("UPDATE eta_products SET stock = ? WHERE id = ?");
        $stmt->bind_param("ii", $value, $id);
        $stmt->execute();
        $stmt->close();
    }

    // Możesz dodać komunikat lub przekierowanie
    header("Location: storage.php");
    exit;
}





if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_csv'])) {
    // ...generuj CSV i wyślij...
    exit;
}


// --- Pobierz brakujące komponenty wg BOM ---
$missing_bom_components = [];
// Pobierz sumaryczną ilość potrzebnych komponentów wg BOM dla wszystkich produktów
$bom_query = "
    SELECT 
        c.id as component_id,
        c.name as component_name,
        c.category as component_category,
        c.stock as component_stock,
        c.suggested_stock as component_suggested_stock,
        SUM(pc.quantity) as total_needed
    FROM product_components pc
    JOIN components c ON pc.component_id = c.id
    GROUP BY c.id
";
$bom_res = $mysqli->query($bom_query);
while ($row = $bom_res->fetch_assoc()) {
    // Jeśli ilość w magazynie < sugerowana OR ilość w magazynie < total_needed
    $missing = max($row['total_needed'], $row['component_suggested_stock']) - $row['component_stock'];
    if ($row['component_stock'] < $row['component_suggested_stock'] || $row['component_stock'] < $row['total_needed']) {
        $row['missing'] = $missing > 0 ? $missing : 0;
        $missing_bom_components[] = $row;
    }
}

// --- Eksport CSV dla brakujących komponentów wg BOM ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_bom_csv'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=brakujace_komponenty_bom.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ['Nazwa', 'Kategoria', 'Stan magazynowy', 'Sugerowany stan', 'Potrzebne wg BOM', 'Brakuje']);
    foreach ($missing_bom_components as $row) {
        fputcsv($output, [
            $row['component_name'],
            $row['component_category'],
            $row['component_stock'],
            $row['component_suggested_stock'],
            $row['total_needed'],
            $row['missing']
        ]);
    }
    fclose($output);
    exit;
}

$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 20;

$product_count = (int)$mysqli->query("SELECT COUNT(*) AS cnt FROM components")->fetch_assoc()['cnt'];
$product_pages = max(1, (int)ceil($product_count / $per_page));
$product_offset = ($page - 1) * $per_page;


// Obsługa edycji ilości (stock) dla produktów i komponentów
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_stock'])) {
    $type = $_POST['type'];
    $id = intval($_POST['id']);
    $value = intval($_POST['stock']);
    if ($type === 'product') {
        $stmt = $mysqli->prepare("UPDATE eta_products SET stock=? WHERE id=?");
        $stmt->bind_param("ii", $value, $id);
        $stmt->execute();
        $stmt->close();
    } else if ($type === 'component') {
        $stmt = $mysqli->prepare("UPDATE components SET stock=? WHERE id=?");
        $stmt->bind_param("ii", $value, $id);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: storage.php");
    exit;
}

// Filtry
$search = $_GET['search'] ?? '';
$filter_type = $_GET['filter_type'] ?? 'all';
$filter_status = $_GET['filter_status'] ?? 'all';

// Funkcja statusu
function get_status_product($stock, $to_order) {
    if ($stock < 1) return 'Krytyczny';
    if ($stock < $to_order) return 'Uzupełnij';
    return 'OK';
}
function get_status_component($stock, $suggested) {
    if ($stock < 1) return 'Krytyczny';
    if ($stock < $suggested) return 'Uzupełnij';
    return 'OK';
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

$missing_components_by_product = [];
$bom_filter = isset($_GET['bom_id']) && $_GET['bom_id'] !== '' ? intval($_GET['bom_id']) : null;

$product_component_query = "
    SELECT 
        p.id AS product_id,
        p.name AS product_name,
        c.id AS component_id,
        c.name AS component_name,
        c.category AS component_category,
        c.stock AS component_stock,
        SUM(pc.quantity) AS needed_quantity
    FROM product_components pc
    JOIN components c ON pc.component_id = c.id
    JOIN eta_products p ON pc.product_id = p.id
";

if ($bom_filter) {
    $product_component_query .= " WHERE p.id = $bom_filter";
}

$product_component_query .= " GROUP BY p.id, c.id ORDER BY p.name, c.name";
$products_res = $mysqli->query("SELECT id, name FROM eta_products ORDER BY name ASC");

$res = $mysqli->query($product_component_query);
while ($row = $res->fetch_assoc()) {
    $missing = $row['needed_quantity'] - $row['component_stock'];
    if ($missing > 0) {
        $row['missing'] = $missing;
        $missing_components_by_product[$row['product_name']][] = $row;
    }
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
    <title>Magazyn</title>
    <link rel="stylesheet" href="../assets/styles/style.css">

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
    function filterStorage() {
        const search = document.getElementById('searchInput').value.toLowerCase();
        const type = document.getElementById('filterType').value;
        const status = document.getElementById('filterStatus').value;
        document.querySelectorAll('.storage-row').forEach(function(row) {
            let name = row.getAttribute('data-name').toLowerCase();
            let rowType = row.getAttribute('data-type');
            let rowStatus = row.getAttribute('data-status');
            let show = true;
            if (search && !name.includes(search)) show = false;
            if (type !== 'all' && rowType !== type) show = false;
            if (status !== 'all' && rowStatus !== status) show = false;
            row.style.display = show ? '' : 'none';
        });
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
  <div class="block">
    <h2>Magazyn</h2>
    <!-- Szybkie info/statystyki -->
    <div style="margin-bottom:24px;">
      <div>Produkty: <?= $total_products ?> | Komponenty: <?= $total_components ?></div>
      <div>Produkty do uzupełnienia: <?= $low_products ?> | Komponenty do uzupełnienia: <?= $low_components ?></div>
    </div>
    <!-- Wyszukiwarka i filtry -->
<div class="filter-bar">
  <input type="text" id="searchInput" placeholder="Szukaj po nazwie..." oninput="filterStorage()">
  <select id="filterType" onchange="filterStorage()">
    <option value="all">Wszystko</option>
    <option value="product">Produkty</option>
    <option value="component">Komponenty</option>
  </select>
  <select id="filterStatus" onchange="filterStorage()">
    <option value="all">Wszystkie statusy</option>
    <option value="OK">OK</option>
    <option value="Uzupełnij">Uzupełnij</option>
    <option value="Krytyczny">Krytyczny</option>
  </select>
  <button onclick="resetFilters()">Reset</button>
</div>

    <!-- Lista magazynowa -->
    <table class="admin-table" id="storageTable">
      <thead>
        <tr>
          <th>Nazwa</th>
          <th>Kategoria</th>
          <th>Ilość</th>
          <th>
            Sugerowany stan
          </th>
          <th>Status</th>
          <?php if ($role_id == 7): ?><th>Edycja</th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($products as $p): 
          $status = get_status_product($p['stock'], $p['to_order']);
          $indicatorClass = ($status == 'OK') ? 'status-ok-indicator' : (($status == 'Uzupełnij') ? 'status-uzupelnij-indicator' : 'status-krytyczny-indicator');
        ?>
        <tr class="storage-row" data-type="product" data-name="<?= htmlspecialchars($p['name']) ?>" data-status="<?= $status ?>">
          <td><?= htmlspecialchars($p['name']) ?></td>
          <td><?= htmlspecialchars($p['marker']) ?></td>
          <td>
            <form method="post" style="display:inline;">
              <input type="hidden" name="type" value="product">
              <input type="hidden" name="id" value="<?= $p['id'] ?>">
              <input type="number" name="stock" value="<?= $p['stock'] ?>" min="0" style="width:60px;">
              <button type="submit" name="edit_stock">Zapisz</button>
            </form>
          </td>
          <td>
            <?php if ($role_id == 1 || $role_id == 7): ?>
              <?= $p['to_order'] ?>
            <?php else: ?>
              <?= $p['to_order'] ?>
            <?php endif; ?>
          </td>
          <td class="status-<?= strtolower($status) ?>">
            <span class="status-indicator <?= $indicatorClass ?>"></span><?= $status ?>
          </td>
          <?php if ($role_id == 7): ?>
          <td><!-- Brak edycji dla produktów --></td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
        <?php foreach ($components as $c): 
          $status = get_status_component($c['stock'], $c['suggested_stock']);
          $indicatorClass = ($status == 'OK') ? 'status-ok-indicator' : (($status == 'Uzupełnij') ? 'status-uzupelnij-indicator' : 'status-krytyczny-indicator');
        ?>
        <tr class="storage-row" data-type="component" data-name="<?= htmlspecialchars($c['name']) ?>" data-status="<?= $status ?>">
          <td><?= htmlspecialchars($c['name']) ?></td>
          <td><?= htmlspecialchars($c['category']) ?></td>
          <td>
            <form method="post" style="display:inline;">
              <input type="hidden" name="type" value="component">
              <input type="hidden" name="id" value="<?= $c['id'] ?>">
              <input type="number" name="stock" value="<?= $c['stock'] ?>" min="0" style="width:60px;">
              <button type="submit" name="edit_stock">Zapisz</button>
            </form>
          </td>
          <td>
            <?php if ($role_id == 1 || $role_id == 7): ?>
              <form method="post" style="display:inline;">
                <input type="hidden" name="type" value="component">
                <input type="hidden" name="id" value="<?= $c['id'] ?>">
                <input type="number" name="suggested_stock" value="<?= $c['suggested_stock'] ?>" min="0" style="width:60px;">
                <button type="submit" name="edit_suggested_stock">Zapisz</button>
              </form>
            <?php else: ?>
              <?= $c['suggested_stock'] ?>
            <?php endif; ?>
          </td>
          <td class="status-<?= strtolower($status) ?>">
            <span class="status-indicator <?= $indicatorClass ?>"></span><?= $status ?>
          </td>
          <?php if ($role_id == 7): ?>
          <td></td>
          <?php endif; ?>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
        </table>

    <!-- Sekcja zamówień -->
    <div class="order-summary" style="margin-top:32px; padding:16px; border:1px solid var(--admin-border); border-radius:8px; background:var(--admin-block-bg);">
      <h3 style="margin-bottom:12px;">Co trzeba zamówić</h3>
      <?php
      $to_order_list = [];

      // Produkty (uwzględniamy tylko te które nie pochodzą z eta_products? tu masz już rozdzielone, więc tylko sprawdzamy)
      foreach ($products as $p) {
          if ($p['stock'] < $p['to_order']) {
              $missing = $p['to_order'] - $p['stock'];
              $to_order_list[] = [
                  'type' => 'Produkt',
                  'name' => $p['name'],
                  'missing' => $missing
              ];
          }
      }

      // Komponenty
      foreach ($components as $c) {
          if ($c['stock'] < $c['suggested_stock']) {
              $missing = $c['suggested_stock'] - $c['stock'];
              $to_order_list[] = [
                  'type' => 'Komponent',
                  'name' => $c['name'],
                  'missing' => $missing
              ];
          }
      }

      if (empty($to_order_list)): ?>
        <p style="color:var(--list-text);">Wszystko jest na stanie – nie trzeba zamawiać 🎉</p>
      <?php else: ?>
        <ul style="list-style:none; padding:0; margin:0;">
          <?php foreach ($to_order_list as $item): ?>
            <li style="padding:6px 0; border-bottom:1px solid var(--list-border);">
              <strong><?= htmlspecialchars($item['type']) ?>:</strong>
              <?= htmlspecialchars($item['name']) ?> —
              brakuje <span style="color:var(--accent); font-weight:bold;"><?= $item['missing'] ?></span> szt.
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

    <!-- Eksport i paginacja -->
    <div style="margin-top:32px;">
      <!-- Eksport -->
      <form method="post" style="display:inline;">
        <button type="submit" name="export_csv">Eksportuj CSV</button>
      </form>
      <!-- Paginacja -->
      <div style="margin:12px 0;">
        <?php for ($i=1; $i<=$product_pages; $i++): ?>
          <a href="storage.php?page=<?= $i ?>" style="margin-right:6px;<?= $i==$page?'font-weight:bold;':'' ?>"><?= $i ?></a>
        <?php endfor; ?>
      </div>
    </div>

<!-- Tabela brakujących komponentów wg produktu -->
<div style="margin-top:40px;">
  <h3>Brakujące komponenty wg produktu</h3>
  <form method="post" style="margin-bottom:12px;">
    <button type="submit" name="export_bom_csv">Eksportuj CSV (BOM)</button>
  </form>

  <form method="get" style="margin-bottom:20px;">
  <label for="bom_select">Wybierz produkt (BOM):</label>
  <select name="bom_id" id="bom_select" onchange="this.form.submit()">
    <option value="">-- Wszystkie produkty --</option>
    <?php while ($p = $products_res->fetch_assoc()): ?>
      <option value="<?= $p['id'] ?>" <?= isset($_GET['bom_id']) && $_GET['bom_id'] == $p['id'] ? 'selected' : '' ?>>
        <?= htmlspecialchars($p['name']) ?>
      </option>
    <?php endwhile; ?>
  </select>
</form>


  <?php if (empty($missing_components_by_product)): ?>
    <p style="color:var(--list-text);">Brak brakujących komponentów 🎉</p>
  <?php else: ?>
    <?php foreach ($missing_components_by_product as $product_name => $components): ?>
      <h4 style="margin-top:24px;"><?= htmlspecialchars($product_name) ?></h4>
      <table class="admin-table">
        <thead>
          <tr>
            <th>Nazwa komponentu</th>
            <th>Kategoria</th>
            <th>Stan magazynowy</th>
            <th>Potrzebne</th>
            <th>Brakuje</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($components as $row): ?>
          <tr>
            <td><?= htmlspecialchars($row['component_name']) ?></td>
            <td><?= htmlspecialchars($row['component_category']) ?></td>
            <td><?= $row['component_stock'] ?></td>
            <td><?= $row['needed_quantity'] ?></td>
            <td style="color:var(--accent); font-weight:bold;"><?= $row['missing'] ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endforeach; ?>
  <?php endif; ?>
</div>


  </div>
</main>
</body>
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

</html>

