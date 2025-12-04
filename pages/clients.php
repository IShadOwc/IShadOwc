<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}

require_once '../includes/db.php';
$user_id = $_SESSION['user_id'];

// Dane użytkownika
$query = "SELECT u.username, u.role_id, r.name AS role_name 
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
header("Pragma: no-cache");

// Pobierz dodatkowe role
$user_roles = [];
$res = $mysqli->query("
    SELECT r.name 
    FROM user_roles ur 
    LEFT JOIN roles r ON ur.role_id = r.id 
    WHERE ur.user_id = $user_id
");
while ($row = $res->fetch_assoc()) {
    $user_roles[] = $row['name'];
}
$res->close();

$role_descriptions = [
    'user' => 'Podstawowy dostęp do systemu',
    'dashboard' => 'Dostęp do panelu podsumowań',
    'components' => 'Zarządzanie komponentami',
    'orders' => 'Obsługa zamówień',
    'api' => 'Dostęp do API',
    'magazyn' => 'Zarządzanie magazynem',
    'ceo' => 'Pełne uprawnienia administracyjne'
];

// AJAX: pobierz klienta
if (isset($_GET['get_client'])) {
    $cid = intval($_GET['get_client']);
    $res = $mysqli->query("SELECT * FROM clients WHERE id = $cid");
    $row = $res ? $res->fetch_assoc() : [];
    // Log pobrania klienta przez AJAX
    $details = json_encode($row ?: []);
    $mysqli->query("INSERT INTO logs (user_id, action_type, table_name, record_id, details) VALUES ($user_id, 'ajax_get_client', 'clients', $cid, '$details')");
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($row ?: []);
    exit;
}

$notifications = [];

// ======================
// FUNKCJA POWIADOMIEŃ
// ======================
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

// ======================
// POBIERANIE POWIADOMIEŃ
// ======================
function add_notifications_from_query($mysqli, &$notifications, $user_id, $type, $sql) {
    $res = $mysqli->query($sql);
    while ($row = $res->fetch_assoc()) {
        ensure_notification_read($mysqli, $user_id, $type, $row['id']);
        $nr = $mysqli->query("
            SELECT dismissed, read_at 
            FROM notifications_read 
            WHERE user_id=$user_id 
            AND notification_type='$type' 
            AND notification_ref_id=" . intval($row['id'])
        );
        $nr_row = $nr->fetch_assoc();
        if ($nr_row && (is_null($nr_row['dismissed']) || $nr_row['dismissed'] == 0)) {
            $row['dismissed'] = $nr_row['dismissed'];
            $row['read_at'] = $nr_row['read_at'];
            $notifications[] = $row;
        }
        $nr->close();
    }
    $res->close();
}

// --- Komponenty ---
add_notifications_from_query($mysqli, $notifications, $user_id, 'Komponent', "
    SELECT c.id, 'Komponent' AS type, c.name AS title,
           CONCAT('Stan magazynowy krytyczny lub do uzupełnienia: ', c.name) AS message,
           c.last_update AS date
    FROM components c
    WHERE c.last_update >= DATE_SUB(NOW(), INTERVAL 7 DAY)
      AND (c.stock <= 0 OR c.stock < c.suggested_stock)
");

// --- Zamówienia ---
add_notifications_from_query($mysqli, $notifications, $user_id, 'Zamówienie', "
    SELECT o.id, 'Zamówienie' AS type, CONCAT('Zamówienie #', o.id) AS title,
           CONCAT('Nowe zamówienie od klienta ', c.company_name) AS message,
           o.order_date AS date
    FROM orders o
    JOIN clients c ON o.client_id = c.id
    WHERE o.order_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)
");

// --- Ogłoszenia ---
add_notifications_from_query($mysqli, $notifications, $user_id, 'Ogłoszenie', "
    SELECT a.id, 'Ogłoszenie' AS type, a.title,
           a.message AS message, a.created_at AS date
    FROM announcements a
    WHERE (a.visible_until IS NULL OR a.visible_until >= NOW())
");

// Sortowanie po dacie
usort($notifications, fn($a, $b) => strtotime($b['date']) - strtotime($a['date']));

// ======================
// POWIADOMIENIA - DODAJ / ODCZYTAJ / UKRYJ
// ======================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Dodanie ogłoszenia (tylko CEO/Admin)
    if (isset($_POST['add_announcement']) && in_array($role_id, [1, 8])) {
        $title = trim($_POST['title']);
        $message = trim($_POST['message']);
        $priority = in_array($_POST['priority'], ['info', 'warning', 'critical']) ? $_POST['priority'] : 'info';
        $visible_until = !empty($_POST['visible_until']) ? $_POST['visible_until'] : null;

        $stmt = $mysqli->prepare("INSERT INTO announcements (title, message, created_by, priority, visible_until) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("ssiss", $title, $message, $user_id, $priority, $visible_until);
        $stmt->execute();
        $stmt->close();

        // Log dodania ogłoszenia
        $details = json_encode([
            'title' => $title,
            'message' => $message,
            'priority' => $priority,
            'visible_until' => $visible_until
        ]);
        $mysqli->query("INSERT INTO logs (user_id, action_type, table_name, record_id, details) VALUES ($user_id, 'add_announcement', 'announcements', NULL, '$details')");

        header("Location: clients.php");
        exit;
    }

    // Oznacz jako przeczytane
    if (isset($_POST['mark_read'])) {
        $mysqli->query("UPDATE notifications_read SET read_at=NOW() WHERE user_id=$user_id AND (read_at IS NULL OR read_at='0000-00-00 00:00:00')");
        // Log przeczytania powiadomień
        $mysqli->query("INSERT INTO logs (user_id, action_type, table_name, record_id, details) VALUES ($user_id, 'mark_notifications_read', 'notifications_read', NULL, NULL)");
        echo json_encode(['success' => true]);
        exit;
    }

    // Ukryj powiadomienie
    if (isset($_POST['dismiss_notification'])) {
        $notif_id = intval($_POST['notif_id']);
        $notif_type = $_POST['notif_type'];
        $stmt = $mysqli->prepare("UPDATE notifications_read SET dismissed=1 WHERE user_id=? AND notification_type=? AND notification_ref_id=?");
        $stmt->bind_param("isi", $user_id, $notif_type, $notif_id);
        $stmt->execute();
        $stmt->close();
        // Log ukrycia powiadomienia
        $details = json_encode(['notif_id' => $notif_id, 'notif_type' => $notif_type]);
        $mysqli->query("INSERT INTO logs (user_id, action_type, table_name, record_id, details) VALUES ($user_id, 'dismiss_notification', 'notifications_read', $notif_id, '$details')");
        echo json_encode(['success' => true]);
        exit;
    }
}

// ======================
// OBSŁUGA KLIENTÓW
// ======================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'add_client') {
        // Ustaw domyślne wartości
        $name = trim($_POST['client_name'] ?? '');
        $company_name = trim($_POST['company_name'] ?? '');
        $address = trim($_POST['client_address'] ?? '');
        $city = trim($_POST['client_city'] ?? '');
        $nip = trim($_POST['client_nip'] ?? '');
        $phone = trim($_POST['client_phone'] ?? '');
        $email = trim($_POST['client_email'] ?? '');
        $type = in_array($_POST['client_type'] ?? '', ['klient','odbiorca']) ? $_POST['client_type'] : 'klient';
        $active = 1;

        if ($name === '') {
            echo "<script>alert('Imię i nazwisko jest wymagane!');</script>";
        } else {
            $stmt = $mysqli->prepare("
                INSERT INTO clients (name, company_name, address, city, nip, phone, email, type, active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param(
                "ssssssssi",
                $name,
                $company_name,
                $address,
                $city,
                $nip,
                $phone,
                $email,
                $type,
                $active
            );
            $stmt->execute();
            $stmt->close();
            header("Location: clients.php");
            exit;
        }
    }

    if ($action === 'edit_client') {
        $name = trim($_POST['client_name'] ?? '');
        $company_name = trim($_POST['company_name'] ?? '');
        $address = trim($_POST['client_address'] ?? '');
        $city = trim($_POST['client_city'] ?? '');
        $nip = trim($_POST['client_nip'] ?? '');
        $phone = trim($_POST['client_phone'] ?? '');
        $email = trim($_POST['client_email'] ?? '');
        $type = in_array($_POST['client_type'] ?? '', ['klient','odbiorca']) ? $_POST['client_type'] : 'klient';
        $id = intval($_POST['client_id']);

        if ($name === '') {
            echo "<script>alert('Imię i nazwisko jest wymagane!');</script>";
        } else {
            $stmt = $mysqli->prepare("
                UPDATE clients 
                SET name=?, company_name=?, address=?, city=?, nip=?, phone=?, email=?, type=? 
                WHERE id=?
            ");
            $stmt->bind_param(
                "ssssssssi",
                $name,
                $company_name,
                $address,
                $city,
                $nip,
                $phone,
                $email,
                $type,
                $id
            );
            $stmt->execute();
            $stmt->close();
            header("Location: clients.php");
            exit;
        }
    }

    if ($action === 'delete_client') {
        $id = intval($_POST['client_id']);
        $mysqli->query("DELETE FROM clients WHERE id=$id");
        header("Location: clients.php");
        exit;
    }
}

// Pobierz klientów
$result = $mysqli->query("
    SELECT id, name, company_name, address, city, nip, phone, email, type 
    FROM clients 
    ORDER BY id DESC
");



if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'add_client') {
        $name = trim($_POST['client_name'] ?? '');
        $company_name = trim($_POST['company_name'] ?? '');
        $address = trim($_POST['client_address'] ?? '');
        $city = trim($_POST['client_city'] ?? '');
        $nip = trim($_POST['client_nip'] ?? '');
        $phone = trim($_POST['client_phone'] ?? '');
        $email = trim($_POST['client_email'] ?? '');
        $type = in_array($_POST['client_type'] ?? '', ['klient','odbiorca']) ? $_POST['client_type'] : 'klient';
        $active = 1;

        if ($name === '') {
            echo "<script>alert('Imię i nazwisko jest wymagane!');</script>";
        } else {
            $stmt = $mysqli->prepare("
                INSERT INTO clients (name, company_name, address, city, nip, phone, email, type, active)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("ssssssssi", $name, $company_name, $address, $city, $nip, $phone, $email, $type, $active);
            $stmt->execute();
            $client_id = $stmt->insert_id;
            $stmt->close();

            // Logowanie dodania klienta
            $details = json_encode([
                'name' => $name,
                'company_name' => $company_name,
                'address' => $address,
                'city' => $city,
                'nip' => $nip,
                'phone' => $phone,
                'email' => $email,
                'type' => $type,
                'active' => $active
            ]);
            $mysqli->query("INSERT INTO logs (user_id, action_type, table_name, record_id, details) 
                            VALUES ({$_SESSION['user_id']}, 'add_client', 'clients', $client_id, '$details')");

            header("Location: clients.php");
            exit;
        }
    }

    if ($action === 'edit_client') {
        $name = trim($_POST['client_name'] ?? '');
        $company_name = trim($_POST['company_name'] ?? '');
        $address = trim($_POST['client_address'] ?? '');
        $city = trim($_POST['client_city'] ?? '');
        $nip = trim($_POST['client_nip'] ?? '');
        $phone = trim($_POST['client_phone'] ?? '');
        $email = trim($_POST['client_email'] ?? '');
        $type = in_array($_POST['client_type'] ?? '', ['klient','odbiorca']) ? $_POST['client_type'] : 'klient';
        $id = intval($_POST['client_id']);

        if ($name === '') {
            echo "<script>alert('Imię i nazwisko jest wymagane!');</script>";
        } else {
            // Pobierz stare dane klienta
            $old = $mysqli->query("SELECT * FROM clients WHERE id=$id")->fetch_assoc();

            $stmt = $mysqli->prepare("
                UPDATE clients 
                SET name=?, company_name=?, address=?, city=?, nip=?, phone=?, email=?, type=? 
                WHERE id=?
            ");
            $stmt->bind_param("ssssssssi", $name, $company_name, $address, $city, $nip, $phone, $email, $type, $id);
            $stmt->execute();
            $stmt->close();

            // Logowanie edycji klienta
            $details = json_encode([
                'old' => $old,
                'new' => [
                    'name' => $name,
                    'company_name' => $company_name,
                    'address' => $address,
                    'city' => $city,
                    'nip' => $nip,
                    'phone' => $phone,
                    'email' => $email,
                    'type' => $type
                ]
            ]);
            $mysqli->query("INSERT INTO logs (user_id, action_type, table_name, record_id, details) 
                            VALUES ({$_SESSION['user_id']}, 'edit_client', 'clients', $id, '$details')");

            header("Location: clients.php");
            exit;
        }
    }

    if ($action === 'delete_client') {
        $id = intval($_POST['client_id']);

        // Pobierz dane przed usunięciem
        $old = $mysqli->query("SELECT * FROM clients WHERE id=$id")->fetch_assoc();

        $mysqli->query("DELETE FROM clients WHERE id=$id");

        // Logowanie usunięcia klienta
        $details = json_encode($old);
        $mysqli->query("INSERT INTO logs (user_id, action_type, table_name, record_id, details) 
                        VALUES ({$_SESSION['user_id']}, 'delete_client', 'clients', $id, '$details')");

        header("Location: clients.php");
        exit;
    }
}

// Usuwanie klienta po kliknięciu "Usuń"
if (isset($_GET['delete_client'])) {
    $delete_id = intval($_GET['delete_client']);
    // Pobierz dane przed usunięciem
    $old = $mysqli->query("SELECT * FROM clients WHERE id = $delete_id")->fetch_assoc();
    $mysqli->query("DELETE FROM clients WHERE id = $delete_id");
    // Log usunięcia klienta przez GET
    $details = json_encode($old);
    $mysqli->query("INSERT INTO logs (user_id, action_type, table_name, record_id, details) VALUES ($user_id, 'delete_client_get', 'clients', $delete_id, '$details')");
    echo "<script>alert('Klient został usunięty.'); window.location.href = window.location.pathname;</script>";
}

// Pobieranie danych klienta do edycji (AJAX)
if (isset($_GET['get_client'])) {
    $cid = intval($_GET['get_client']);
    $res = $mysqli->query("SELECT * FROM clients WHERE id = $cid");
    $row = $res ? $res->fetch_assoc() : [];
    echo json_encode($row ?: []);
    exit;
}

?>


<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Panel CEO</title>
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
<div class="main-content">
    <div style="text-align:center; margin-bottom:10px;">
        <button type="button" class="admin-add-btn" onclick="openModal('modalClientAdd')">
            <span class="admin-add-icon">+</span> Dodaj klienta
        </button>
    </div>

    <table class="admin-table">
        <thead style="background:#f3f3f3;">
            <tr>
                <th>ID</th>
                <th>Imię i nazwisko</th>
                <th>Nazwa firmy</th>
                <th>Adres</th>
                <th>Miasto</th>
                <th>NIP</th>
                <th>Telefon</th>
                <th>Email</th>
                <th>Typ</th>
                <th>Akcje</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $result = $mysqli->query("SELECT * FROM clients ORDER BY id DESC");
            if ($result && $result->num_rows > 0) {
                while ($row = $result->fetch_assoc()) {
                    echo "<tr>";
                    echo "<td>{$row['id']}</td>";
                    echo "<td>{$row['name']}</td>";
                    echo "<td>{$row['company_name']}</td>";
                    echo "<td>{$row['address']}</td>";
                    echo "<td>{$row['city']}</td>";
                    echo "<td>{$row['nip']}</td>";
                    echo "<td>{$row['phone']}</td>";
                    echo "<td>{$row['email']}</td>";
                    echo "<td>{$row['type']}</td>";
                    echo "<td>
                            <button onclick=\"openEditModal({$row['id']})\">Edytuj</button>
                            <button onclick=\"deleteClient({$row['id']})\">Usuń</button>
                          </td>";
                    echo "</tr>";
                }
            } else {
                echo "<tr><td colspan='10'>Brak klientów w bazie.</td></tr>";
            }
            ?>
        </tbody>
    </table>
</div>

<!-- MODAL DODAWANIA KLIENTA -->
<div class="modal" id="modalClientAdd" style="z-index:1100;">
  <div class="modal-content" style="max-width:450px;">
    <span class="modal-close" onclick="closeModal('modalClientAdd')">&times;</span>
    <form class="admin-form" id="clientForm" method="post">
      <h3>Dodaj klienta</h3>
      <input type="hidden" name="action" value="add_client">

      <label>Imię i nazwisko:</label>
      <input type="text" name="client_name" required>

      <label>Nazwa firmy:</label>
      <input type="text" name="company_name">

      <label>Email:</label>
      <input type="email" name="client_email">

      <label>Telefon:</label>
      <input type="text" name="client_phone">

      <label>Adres:</label>
      <input type="text" name="client_address">

      <label>Miasto:</label>
      <input type="text" name="client_city">

      <label>NIP:</label>
      <input type="text" name="client_nip">

      <label>Typ:</label>
      <select name="client_type" id="client_type" required>
        <option value="klient">Klient</option>
        <option value="odbiorca">Odbiorca</option>
      </select>

      <button type="submit">💾 Dodaj klienta</button>
    </form>
  </div>
</div>
<!-- MODAL EDYCJI KLIENTA -->
<div class="modal" id="modalClientEdit" style="z-index:1100; display:none;">
  <div class="modal-content" style="max-width:450px;">
    <span class="modal-close" onclick="closeModal('modalClientEdit')">&times;</span>
    <form class="admin-form" id="editClientForm" method="post">
      <h3>Edytuj klienta</h3>
      <input type="hidden" name="action" value="edit_client">
      <input type="hidden" name="client_id" id="editClientId">

      <label>Imię i nazwisko:</label>
      <input type="text" name="client_name" id="editClientName" required>

      <label>Nazwa firmy:</label>
      <input type="text" name="company_name" id="editClientCompany">

      <label>Email:</label>
      <input type="email" name="client_email" id="editClientEmail">

      <label>Telefon:</label>
      <input type="text" name="client_phone" id="editClientPhone">

      <label>Adres:</label>
      <input type="text" name="client_address" id="editClientAddress">

      <label>Miasto:</label>
      <input type="text" name="client_city" id="editClientCity">

      <label>NIP:</label>
      <input type="text" name="client_nip" id="editClientNip">

      <label>Typ:</label>
      <select name="client_type" id="editClientType" required>
        <option value="klient">Klient</option>
        <option value="odbiorca">Odbiorca</option>
      </select>

      <button type="submit">💾 Zapisz zmiany</button>
    </form>
  </div>
</div>


<script>
function openEditModal(id) {
    // Pobierz dane klienta przez AJAX i wypełnij formularz
    fetch('?get_client=' + id)
      .then(res => res.json())
      .then(data => {
          if (data && data.id) {
              document.getElementById('editClientId').value = data.id;
              document.getElementById('editClientName').value = data.name || '';
              document.getElementById('editClientCompany').value = data.company_name || '';
              document.getElementById('editClientEmail').value = data.email || '';
              document.getElementById('editClientPhone').value = data.phone || '';
              document.getElementById('editClientAddress').value = data.address || '';
              document.getElementById('editClientCity').value = data.city || '';
              document.getElementById('editClientNip').value = data.nip || '';
              document.getElementById('editClientType').value = data.type || '';
              openModal('modalClientEdit');
          }
      })
      .catch(err => console.error('Błąd fetch:', err));
}

// Usuwanie klienta bez zmian
function deleteClient(id) {
    if (confirm("Na pewno chcesz usunąć tego klienta?")) {
        window.location.href = "?delete_client=" + id;
    }
}

function openModal(id) {
  const modal = document.getElementById(id);
  if (modal) modal.style.display = 'block';
}

function closeModal(id) {
  const modal = document.getElementById(id);
  if (modal) modal.style.display = 'none';
}

// Zamknij modal po kliknięciu poza modalem
document.addEventListener('click', function(e) {
  document.querySelectorAll('.modal').forEach(function(modal) {
    if (modal.style.display === 'block' && !modal.contains(e.target) && !e.target.closest('.admin-add-btn') && !e.target.closest('button[onclick^="openEditModal"]')) {
      modal.style.display = 'none';
    }
  });
});
</script>

<?php
// Usuwanie klienta po kliknięciu "Usuń"
if (isset($_GET['delete_client'])) {
    $delete_id = intval($_GET['delete_client']);
    // Pobierz dane przed usunięciem
    $old = $mysqli->query("SELECT * FROM clients WHERE id = $delete_id")->fetch_assoc();
    $mysqli->query("DELETE FROM clients WHERE id = $delete_id");
    // Log usunięcia klienta przez GET
    $details = json_encode($old);
    $mysqli->query("INSERT INTO logs (user_id, action_type, table_name, record_id, details) VALUES ($user_id, 'delete_client_get', 'clients', $delete_id, '$details')");
    echo "<script>alert('Klient został usunięty.'); window.location.href = window.location.pathname;</script>";
}

// Pobieranie danych klienta do edycji (AJAX)
if (isset($_GET['get_client'])) {
    $cid = intval($_GET['get_client']);
    $res = $mysqli->query("SELECT * FROM clients WHERE id = $cid");
    $row = $res ? $res->fetch_assoc() : [];
    echo json_encode($row ?: []);
    exit;
}

?>


</html>