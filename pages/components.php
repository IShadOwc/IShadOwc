<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}
require_once '../includes/db.php'; // musi ustawiać $mysqli (mysqli)

$user_id = $_SESSION['user_id'] ?? 0;

/* ########################
   #   USER + ROLES
   ######################## */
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
$res = $mysqli->query("SELECT r.name 
                       FROM user_roles ur 
                       LEFT JOIN roles r ON ur.role_id = r.id 
                       WHERE ur.user_id = ".intval($user_id));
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

function calculateWarrantyEnd($buyDate, $months) {
    if (!$buyDate || !is_numeric($months) || $months <= 0) return null;

    try {
        $date = new DateTime($buyDate);
        $date->modify("+{$months} months");
        return $date->format("Y-m-d"); // zawsze YYYY-MM-DD
    } catch (Exception $e) {
        return null;
    }
}

/* ==========================================================
   GŁÓWNY CRUD KOMPONENTÓW (INSERT / UPDATE / DELETE)
   ========================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $id = intval($_POST['component_id'] ?? 0);
    $name = $_POST['component_name'] ?? '';
    $category = $_POST['component_category'] ?? '';
    $serial = $_POST['component_serial'] ?? '';
    $manufacturer = $_POST['component_manufacturer_code'] ?? '';
    $buy_date = $_POST['component_buy_date'] ?? null;
    $status = $_POST['component_status'] ?? 'OK';
    $stock = intval($_POST['component_stock'] ?? 0);
    $suggested = intval($_POST['component_suggested_stock'] ?? 0);
    $description = $_POST['component_description'] ?? '';
    $warranty_months = intval($_POST['component_warranty_months'] ?? 0);
    $warranty_end = $_POST['component_warranty_end'] ?? calculateWarrantyEnd($buy_date, $warranty_months);

    /* --- DELETE COMPONENT --- */
    if (isset($_POST['delete_component']) && $id > 0) {
        $stmt = $mysqli->prepare("DELETE FROM product_components WHERE component_id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();

        $stmt = $mysqli->prepare("DELETE FROM components WHERE id=?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();

        header("Location: components.php");
        exit;
    }

    /* --- UPDATE COMPONENT --- */
    elseif (isset($_POST['update_component']) && $id > 0) {
        $stmt = $mysqli->prepare("
            UPDATE components SET
                name=?, category=?, serial_number=?, manufacturer_code=?,
                stock=?, suggested_stock=?, buy_date=?, status=?,
                warranty_months=?, warranty_end_date=?, description=?, last_update=NOW()
            WHERE id=?
        ");
        $stmt->bind_param(
            "ssssissssssi",
            $name, $category, $serial, $manufacturer,
            $stock, $suggested, $buy_date, $status,
            $warranty_months, $warranty_end, $description, $id
        );
        $stmt->execute();
        $stmt->close();

        header("Location: components.php");
        exit;
    }

    /* --- INSERT NEW COMPONENT --- */
    elseif (isset($_POST['add_component'])) {
        $stmt = $mysqli->prepare("
            INSERT INTO components 
                (name, category, serial_number, manufacturer_code, stock, suggested_stock, buy_date, status, warranty_months, warranty_end_date, description, active, last_update)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
        ");
        $stmt->bind_param(
            "ssssissssss",
            $name, $category, $serial, $manufacturer,
            $stock, $suggested, $buy_date, $status,
            $warranty_months, $warranty_end, $description
        );
        $stmt->execute();
        $stmt->close();

        header("Location: components.php");
        exit;
    }
}

// Przy pobieraniu komponentów:
$components = $mysqli->query("SELECT * FROM components ORDER BY id DESC");
while ($component = $components->fetch_assoc()) {
    $component_id = $component['id'];

    // Pobranie powiązanych produktów dla danego komponentu
    $result = $mysqli->query("SELECT * FROM product_components WHERE component_id = $component_id");
    $product_components = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];

    // Teraz foreach nie wywali błędu
    foreach ($product_components as $pc) {
        // tutaj odczytujesz np. $pc['product_id'], $pc['quantity'], itd.
    }

    // Wyświetlanie komponentu w tabeli, np. echo $component['name'];
}


/* ==========================================================
   HANDLERY UZUPEŁNIAJĄCE (STOCK / CSV / SUGGESTED)
   ========================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    /* Zmiana stanu magazynowego */
    if (isset($_POST['edit_stock'])) {
        $id = intval($_POST['id']);
        $value = max(0, intval($_POST['stock']));

        $stmt = $mysqli->prepare("UPDATE components SET stock=?, last_update=NOW() WHERE id=?");
        $stmt->bind_param("ii", $value, $id);
        $stmt->execute();
        $stmt->close();

        header("Location: components.php");
        exit;
    }

    /* Zmiana sugerowanego stanu */
    if (isset($_POST['edit_suggested_stock']) && ($role_id == 1 || $role_id == 7)) {
        $id = intval($_POST['id']);
        $value = max(0, intval($_POST['suggested_stock']));

        $stmt = $mysqli->prepare("UPDATE components SET suggested_stock=?, last_update=NOW() WHERE id=?");
        $stmt->bind_param("ii", $value, $id);
        $stmt->execute();
        $stmt->close();

        header("Location: components.php");
        exit;
    }

    /* Eksport CSV */
    if (isset($_POST['export_csv'])) {
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment;filename=components.csv');

        $out = fopen('php://output', 'w');
        fputcsv($out, [
            'ID','Nazwa','Kategoria','Serial','Kod producenta',
            'Stan','Sug. Stan','Status','Gwarancja (m)','Gwarancja do',
            'Ostatnia aktualizacja'
        ]);

        $result = $mysqli->query("SELECT * FROM components ORDER BY id DESC");
        while ($row = $result->fetch_assoc()) {
            fputcsv($out, [
                $row['id'], $row['name'], $row['category'], $row['serial_number'],
                $row['manufacturer_code'], $row['stock'], $row['suggested_stock'],
                $row['status'], $row['warranty_months'], $row['warranty_end_date'],
                $row['last_update']
            ]);
        }
        fclose($out);
        exit;
    }
}
if (isset($_POST['link_component'])) {

    // Wymuszenie czystego outputu
    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');

    $component_id = intval($_POST['component_id'] ?? 0);
    $product_id   = intval($_POST['product_id'] ?? 0);

    if ($component_id < 1 || $product_id < 1) {
        echo json_encode(['success' => false, 'error' => 'Brak ID']);
        exit;
    }

    // sprawdzamy czy istnieje już powiązanie
    $check = $mysqli->prepare("SELECT id FROM product_components WHERE component_id = ? AND product_id = ?");
    $check->bind_param("ii", $component_id, $product_id);
    $check->execute();
    $check->store_result();

    if ($check->num_rows > 0) {
        echo json_encode(['success' => false, 'error' => 'To powiązanie już istnieje.']);
        $check->close();
        exit;
    }
    $check->close();

    // tworzymy powiązanie
    $stmt = $mysqli->prepare("INSERT INTO product_components (component_id, product_id, quantity) VALUES (?, ?, 1)");
    $stmt->bind_param("ii", $component_id, $product_id);

    if ($stmt->execute()) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'error' => 'SQL: '.$mysqli->error]);
    }
    $stmt->close();

    exit;
}

// // Obsługa dodawania/edycji/usuwania BOM (powiązanie produktu z komponentem)
// if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_bom'])) {
//     $product_id = intval($_POST['bom_product_id'] ?? 0);
//     $component_id = intval($_POST['bom_component_id'] ?? 0);
//     $parent_component_id = !empty($_POST['parent_component_id']) ? intval($_POST['parent_component_id']) : null;
//     $quantity = intval($_POST['bom_quantity'] ?? 1);

//     $stmt = $mysqli->prepare("INSERT INTO product_components (product_id, component_id, parent_component_id, quantity) VALUES (?, ?, ?, ?)");
//     $stmt->bind_param("iiii", $product_id, $component_id, $parent_component_id, $quantity);
//     $stmt->execute();
//     $stmt->close();
//     header("Location: components.php");
//     exit;
// }


// if (isset($_GET['delete_bom']) && is_numeric($_GET['delete_bom'])) {
//     $del_bom_id = intval($_GET['delete_bom']);
//     $stmt = $mysqli->prepare("DELETE FROM product_components WHERE id=?");
//     $stmt->bind_param("i", $del_bom_id);
//     $stmt->execute();
//     $stmt->close();
//     header("Location: components.php");
//     exit;
// }

//     // BOM: dodawanie/edycja/usuwanie
//     if (in_array($user_id, [1,4])) {
//         if (isset($_POST['bom_action']) && $_POST['bom_action'] === 'add') {
//             $product_id = intval($_POST['bom_product_id']);
//             $component_id = intval($_POST['bom_component_id']);
//             $parent_component_id = $_POST['bom_parent_id'] !== '' ? intval($_POST['bom_parent_id']) : null;
//             // Jeśli parent_bom_id jest pusty, ustaw na NULL
//             $parent_bom_id = ($_POST['bom_parent_bomid'] === '' || !isset($_POST['bom_parent_bomid'])) ? null : intval($_POST['bom_parent_bomid']);
//             $quantity = max(1, intval($_POST['bom_quantity']));
//             $stmt = $mysqli->prepare("INSERT INTO product_components (product_id, component_id, parent_component_id, parent_bom_id, quantity) VALUES (?, ?, ?, ?, ?)");
//             $stmt->bind_param("iiiii", $product_id, $component_id, $parent_component_id, $parent_bom_id, $quantity);
//             $stmt->execute();
//             $stmt->close();
//             header("Location: components.php");
//             exit;
//         }
//         if (isset($_POST['bom_action']) && $_POST['bom_action'] === 'edit') {
//             $id = intval($_POST['bom_id']);
//             $quantity = max(1, intval($_POST['bom_quantity']));
//             $stmt = $mysqli->prepare("UPDATE product_components SET quantity=? WHERE id=?");
//             $stmt->bind_param("ii", $quantity, $id);
//             $stmt->execute();
//             $stmt->close();
//             header("Location: components.php");
//             exit;
//         }
//         if (isset($_POST['bom_action']) && $_POST['bom_action'] === 'delete') {
//             $id = intval($_POST['bom_id']);
//             $stmt = $mysqli->prepare("DELETE FROM product_components WHERE id=?");
//             $stmt->bind_param("i", $id);
//             $stmt->execute();
//             $stmt->close();
//             header("Location: components.php");
//             exit;
//         }
//         // Dodanie produktu jako root BOM
//         if (isset($_POST['bom_action']) && $_POST['bom_action'] === 'add_root') {
//             $product_id = intval($_POST['bom_root_product_id']);
//             // Sprawdź czy istnieje już BOM dla produktu
//             $exists = $mysqli->query("SELECT COUNT(*) AS cnt FROM product_components WHERE product_id=$product_id")->fetch_assoc()['cnt'];
//             if ($exists == 0) {
//                 // Nie dodawaj wpisu z NULL component_id!
//                 // Root BOM jest implicit przez brak powiązań, nie dodawaj pustego wiersza
//                 // Możesz dodać pierwszy komponent przez kontekstowe menu lub modal
//             }
//             header("Location: components.php");
//             exit;
//         }
//     }
// }

/* ########################
   #   HELPERS
   ######################## */
function get_status_component($stock, $suggested) {
    $stock = intval($stock);
    $suggested = intval($suggested);
    if ($stock < 1) return 'Krytyczny';
    if ($suggested > 0 && $stock < $suggested) return 'Uzupełnij';
    return 'OK';
}

/* ########################
   #   PAGINATION
   ######################## */
$page = max(1, intval($_GET['page'] ?? 1));
$per_page = 20;

$component_count = (int)$mysqli->query("SELECT COUNT(*) AS cnt FROM components")->fetch_assoc()['cnt'];
$component_pages = max(1, (int)ceil($component_count / $per_page));
$component_offset = ($page - 1) * $per_page;

/* ########################
   #   DATA FETCH
   ######################## */

// Główna lista komponentów (dla tabeli) - tylko niepowiązane z produktami
$components = [];
$res = $mysqli->query("SELECT c.*
                       FROM components c
                       LEFT JOIN product_components pc ON pc.component_id = c.id
                       WHERE pc.id IS NULL
                       ORDER BY c.id DESC
                       LIMIT $component_offset, $per_page");
while ($row = $res->fetch_assoc()) $components[] = $row;

// Full map (np. last_update itp.) - tylko niepowiązane
$components_full = [];
$res = $mysqli->query("SELECT c.*
                       FROM components c
                       LEFT JOIN product_components pc ON pc.component_id = c.id
                       WHERE pc.id IS NULL");
while ($row = $res->fetch_assoc()) $components_full[$row['id']] = $row;

// // *** BOM ***
// $product_components = [];
// // Jeśli nie masz tabeli product_components — zakomentuj poniższą sekcję
// if ($mysqli->query("SHOW TABLES LIKE 'product_components'")->num_rows > 0) {
//     $res = $mysqli->query("SELECT * FROM product_components ORDER BY product_id, parent_component_id, component_id");
//     while ($row = $res->fetch_assoc()) $product_components[] = $row;
// }
// $components_map = [];
// $res = $mysqli->query("SELECT id, name, serial_number FROM components");
// while ($row = $res->fetch_assoc()) $components_map[$row['id']] = $row;

// $products_map = [];
// $res = $mysqli->query("SELECT id, name FROM eta_products");
// while ($row = $res->fetch_assoc()) $products_map[$row['id']] = $row['name'];

// // --- BOM TREE BUILD (parent_bom_id) ---
// $bom_tree = [];
// foreach ($product_components as $pc) {
//     $prod_id = $pc['product_id'];
//     $parent_bom_id = array_key_exists('parent_bom_id', $pc) ? $pc['parent_bom_id'] : null;
//     $bom_tree[$prod_id][$parent_bom_id][] = $pc;
// }

// // --- BOM RENDER ---
// function render_bom_branch($prod_id, $parent_bom_id, $bom_tree, $components_map, $visited = []) {
//     if (empty($bom_tree[$prod_id][$parent_bom_id])) return;
//     echo '<ul>';
//     foreach ($bom_tree[$prod_id][$parent_bom_id] as $pc) {
//         $comp_id = $pc['component_id'];
//         $bom_id = $pc['id'];
//         $quantity = $pc['quantity'];
//         if (in_array($bom_id, $visited)) continue;
//         $visited2 = $visited;
//         $visited2[] = $bom_id;
//         $has_children = !empty($bom_tree[$prod_id][$bom_id]);
//         echo '<li class="bom-item" data-type="component" data-id="'.$comp_id.'" data-bomid="'.$bom_id.'" data-parent="'.($pc['parent_component_id']??'').'">';
//         echo htmlspecialchars($components_map[$comp_id]['name'] ?? 'Komponent ID:'.$comp_id);
//         echo ' <span style="color:#888;font-size:0.95em;">x'.$quantity.'</span>';
//         if ($has_children) {
//             echo '<ul class="hidden">';
//             render_bom_branch($prod_id, $bom_id, $bom_tree, $components_map, $visited2);
//             echo '</ul>';
//         }
//         echo '</li>';
//     }
//     echo '</ul>';
// }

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
    <title>Komponenty</title>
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
        document.addEventListener('DOMContentLoaded', function() {
            const theme = localStorage.getItem('theme') || 'light';
            document.body.setAttribute('data-theme', theme);
            updateThemeIcon(theme);
            const fontSize = localStorage.getItem('fontSize') || 'medium';
            document.body.setAttribute('data-font-size', fontSize);

            // Klik na BOM -> przewinięcie do wiersza tabeli po serial_number
            document.querySelectorAll('.bom-link').forEach(function(el) {
                el.addEventListener('click', function() {
                    var serial = el.getAttribute('data-serial');
                    if (!serial) return;
                    var found = document.querySelector('tr[data-serial="' + CSS.escape(serial) + '"]');
                    if (found) {
                        found.classList.add('component-highlight');
                        found.scrollIntoView({behavior:'smooth', block:'center'});
                        setTimeout(function(){ found.classList.remove('component-highlight'); }, 1200);
                    }
                });
            });
        });
        function toggleFontSize() {
            const body = document.body;
            const current = body.getAttribute('data-font-size') || 'medium';
            const next = current === 'medium' ? 'large' : (current === 'large' ? 'small' : 'medium');
            body.setAttribute('data-font-size', next);
            localStorage.setItem('fontSize', next);
        }
        function toggleTree(el) {
            let ul = el.parentElement.querySelector('ul');
            if (ul) {
                if (ul.style.display === 'none') {
                    ul.style.display = '';
                    el.innerHTML = '&#9660;';
                } else {
                    ul.style.display = 'none';
                    el.innerHTML = '&#9654;';
                }
            }
        }
    </script>
</head>
<body>
<!-- NAVBAR (z drugiego kodu) -->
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

<!-- SIDEBAR (z drugiego kodu) -->
<div class="sidebar">
  <div class="links">
    <a href="dashboard.php">Dashboard</a>
    <a href="map.php">Mapa</a>
    <a href="products.php">Produkty</a>
    <a href="components.php" class="active">Komponenty</a>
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
  <div class="page-content">
    <h2>Komponenty</h2>
    <style>
      ul { list-style: none; padding-left: 20px; }
      li { cursor: pointer; position: relative; }
      .hidden { display: none; }
      #contextMenu {
        position: absolute;
        display: none;
        background: var(--admin-block-bg, #f5f7fb);
        border: 1px solid var(--admin-border, #e5e7eb);
        z-index: 1000;
        width: 170px;
        box-shadow: 0 2px 8px var(--admin-modal-shadow, #0002);
        border-radius: 8px;
      }
      #contextMenu ul { list-style: none; margin: 0; padding: 5px 0; }
      #contextMenu li {
        padding: 10px 16px;
        cursor: pointer;
        color: var(--list-text, #222);
        font-size: 1em;
        border-radius: 6px;
        transition: background 0.15s;
      }
      #contextMenu li:hover { background: var(--list-row-hover, #e9ecef); }
        .form-container {
    display: flex;
    justify-content: center;
    margin-top: 40px;
  }

  .styled-form {
    background: #f9f9f9;
    padding: 24px 32px;
    border-radius: 12px;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    max-width: 400px;
    width: 100%;
    font-family: sans-serif;
  }

  .styled-form label {
    display: block;
    margin-bottom: 6px;
    font-weight: bold;
    color: #333;
  }

  .styled-form select,
  .styled-form input[type="number"] {
    width: 100%;
    padding: 8px 10px;
    margin-bottom: 16px;
    border: 1px solid #ccc;
    border-radius: 6px;
    font-size: 14px;
  }

  .styled-form button {
    background-color: var(--accent);
    color: white;
    border: none;
    padding: 10px 16px;
    font-size: 15px;
    border-radius: 6px;
    cursor: pointer;
    transition: background-color 0.3s ease;
  }

  .styled-form button:hover {
    background-color: #005fa3; /* fallback hover color */
  }
    </style>
    <!-- <ul id="bomTree">
      <?php
      // foreach ($bom_tree as $prod_id => $tree) {
        // Dodaj .bom-item do root produktu!
        // echo '<li class="bom-item" data-type="product" data-id="'.$prod_id.'" data-bomid="" data-parent="">'.htmlspecialchars($products_map[$prod_id] ?? 'Produkt ID:'.$prod_id);
        // echo '<ul class="hidden">';
        // if (!empty($bom_tree[$prod_id][null])) {
        //   render_bom_branch($prod_id, null, $bom_tree, $components_map, []);
        // }
        // echo '</ul></li>';
      // }
      ?>
    </ul> -->
    <!-- Menu kontekstowe -->
    <?php if (in_array($user_id, [1,4])): ?>
    <div id="contextMenu">
      <ul>
        <li onclick="bomAdd()">➕ Dodaj</li>
        <li onclick="bomEdit()">✏️ Edytuj ilość</li>
        <li onclick="bomDelete()">🗑️ Usuń</li>
      </ul>
    </div>
    <?php endif; ?>
    <!-- Modal BOM -->
    <div id="bomModal" style="display:none;position:fixed;top:0;left:0;width:100vw;height:100vh;z-index:2000;background:rgba(0,0,0,0.18);">
      <div style="background:var(--admin-block-bg,#fff);padding:28px 32px;border-radius:12px;max-width:340px;margin:8% auto;box-shadow:0 2px 16px #0002;position:relative;">
        <span style="position:absolute;top:12px;right:18px;font-size:24px;cursor:pointer;" onclick="closeBomModal()">&times;</span>
        <form id="bomForm" method="post">
          <input type="hidden" name="bom_action" id="bom_action">
          <input type="hidden" name="bom_id" id="bom_id">
          <input type="hidden" name="bom_product_id" id="bom_product_id">
          <input type="hidden" name="bom_parent_id" id="bom_parent_id">
          <input type="hidden" name="bom_parent_bomid" id="bom_parent_bomid">
          <label>Komponent:</label>
          <select name="bom_component_id" id="bom_component_id">
            <?php foreach ($components_map as $cid => $c): ?>
              <option value="<?= $cid ?>"><?= htmlspecialchars($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <label>Ilość:</label>
          <input type="number" name="bom_quantity" id="bom_quantity" value="1" min="1" required>
          <div style="margin-top:18px;">
            <button type="submit" id="bomSubmitBtn">Zapisz</button>
          </div>
        </form>
      </div>
    </div>
    <script>
      const tree = document.getElementById('bomTree');
      const contextMenu = document.getElementById('contextMenu');
      let currentNode = null, currentType = null, currentBomId = null, currentProductId = null, currentParentId = null;

      // Kliknięcie w element rozwija/zamyka
      tree.addEventListener('click', function(e) {
        if (e.target.tagName === 'LI') {
          const children = e.target.querySelector('ul');
          if (children) {
            children.classList.toggle('hidden');
          }
        }
      });

      // Menu kontekstowe (prawy klik)
      <?php if (in_array($user_id, [1,4])): ?>
      tree.addEventListener('contextmenu', function(e) {
        if (e.target.classList.contains('bom-item')) {
          e.preventDefault();
          currentNode = e.target;
          currentType = e.target.getAttribute('data-type');
          currentBomId = e.target.getAttribute('data-bomid');
          currentProductId = findProductId(e.target);
          currentParentId = e.target.getAttribute('data-parent');
          contextMenu.style.top = e.pageY + 'px';
          contextMenu.style.left = e.pageX + 'px';
          contextMenu.style.display = 'block';
        } else {
          contextMenu.style.display = 'none';
        }
      });
      document.addEventListener('click', function(e) {
        if (!contextMenu.contains(e.target)) {
          contextMenu.style.display = 'none';
        }
      });
      function bomAdd() {
        document.getElementById('bom_action').value = 'add';
        document.getElementById('bom_id').value = '';
        document.getElementById('bom_product_id').value = currentProductId;
        document.getElementById('bom_parent_id').value = currentType === 'component' ? currentNode.getAttribute('data-id') : '';
        // Jeśli kliknięto produkt (root), parent_bom_id = ''
        document.getElementById('bom_parent_bomid').value = currentType === 'product' ? '' : (currentBomId || '');
        document.getElementById('bom_component_id').value = '';
        document.getElementById('bom_quantity').value = 1;
        document.getElementById('bom_component_id').disabled = false;
        document.getElementById('bomSubmitBtn').textContent = 'Dodaj';
        showBomModal();
        contextMenu.style.display = 'none';
      }
      function bomEdit() {
        if (!currentBomId) return;
        document.getElementById('bom_action').value = 'edit';
        document.getElementById('bom_id').value = currentBomId;
        document.getElementById('bom_product_id').value = currentProductId;
        document.getElementById('bom_parent_id').value = currentParentId;
        document.getElementById('bom_component_id').value = currentNode.getAttribute('data-id');
        document.getElementById('bom_component_id').disabled = true;
        document.getElementById('bom_quantity').value = 1;
        document.getElementById('bomSubmitBtn').textContent = 'Edytuj';
        showBomModal();
      }
      function bomDelete() {
        if (!currentBomId) return;
        if (confirm('Usunąć ten element BOM?')) {
          document.getElementById('bom_action').value = 'delete';
          document.getElementById('bom_id').value = currentBomId;
          document.getElementById('bom_product_id').value = currentProductId;
          document.getElementById('bom_parent_id').value = currentParentId;
          document.getElementById('bom_component_id').value = currentNode.getAttribute('data-id');
          document.getElementById('bom_quantity').value = 1;
          document.getElementById('bom_component_id').disabled = true;
          document.getElementById('bomSubmitBtn').textContent = 'Usuń';
          document.getElementById('bomForm').submit();
        }
      }
      function showBomModal() {
        document.getElementById('bomModal').style.display = 'block';
      }
      function closeBomModal() {
        document.getElementById('bomModal').style.display = 'none';
      }
      function findProductId(node) {
        // Szukaj najbliższego li z data-type="product"
        while (node && node.tagName === 'LI') {
          if (node.getAttribute('data-type') === 'product') return node.getAttribute('data-id');
          node = node.parentNode.closest('li');
        }
        return '';
      }
      <?php endif; ?>
    </script>

    <!-- Dodaj komponent -->
     
    <div class="components-add-btn-group">
      <?php if (in_array($role_id, [1,4])): ?>
      <button class="components-add-btn" id="btnAddComponent">
        <span class="components-add-icon">+</span> Dodaj komponent
      </button>
      <?php endif; ?>
      <?php if (in_array($role_id, [1,4])): ?>
      <button class="components-add-btn" id="btnAddBomProduct">
        <span class="components-add-icon">+</span> Dodaj produkt
      </button>
      <?php endif; ?>
    </div>
    <?php if (in_array($role_id, [1,4])): ?>
    <!-- MODAL: Dodaj powiązanie BOM pod nazwą "+ Dodaj produkt" -->
    <div class="modal" id="modalAddBomProduct" style="display:none;">
      <div class="modal-content" style="background:var(--admin-block-bg);padding:28px 32px;border-radius:12px;max-width:400px;margin:8% auto;box-shadow:0 2px 16px #0002;position:relative;">
        <span class="modal-close" id="closeModalAddBomProduct">&times;</span>
        <form class="admin-form" id="bomForm" method="post">
          <label>Produkt:</label>
          <select name="bom_product_id" id="bom_product_id">
            <?php foreach ($products_map as $pid => $pname): ?>
              <option value="<?= $pid ?>"><?= htmlspecialchars($pname) ?></option>
            <?php endforeach; ?>
          </select>
          <label>Komponent:</label>
          <select name="bom_component_id" id="bom_component_id">
            <?php foreach ($components_map as $cid => $c): ?>
              <option value="<?= $cid ?>"><?= htmlspecialchars($c['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <label>Data zakupu/produkcji:</label>
          <input type="text" name="component_buy_date" placeholder="YYYY-MM-DD">
          <label>Ilość:</label>
          <input type="number" name="bom_quantity" id="bom_quantity" value="1" min="1">
          <button type="submit" name="save_bom" style="background:var(--accent);color:#fff;border:none;padding:10px 18px;border-radius:6px;font-size:16px;cursor:pointer;margin-top:8px;">Dodaj powiązanie BOM</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
    <div class="modal" id="modalAddComponent" style="display:none;">
      <div class="modal-content" style="background:var(--admin-block-bg);padding:28px 32px;border-radius:12px;max-width:400px;margin:8% auto;box-shadow:0 2px 16px #0002;position:relative;">
        <span class="modal-close" id="closeModalAddComponent">&times;</span>
        <form class="admin-form" method="post">
          <label>Nazwa komponentu:</label>
          <input type="text" name="component_name" required>
          <label>Kategoria:</label>
          <input type="text" name="component_category">
          <label>Numer seryjny:</label>
          <input type="text" name="component_serial">
          <label>Kod producenta:</label>
          <input type="text" name="component_manufacturer_code">
          <label>Data zakupu:</label>
<input type="date" name="component_buy_date" id="component_buy_date">

<label>Okres gwarancji (miesiące):</label>
<input type="number" name="component_warranty_months" id="warranty_months" min="0" value="0">

<label>Koniec gwarancji:</label>
<input type="date" id="warranty_end_display" readonly style="background:#eee;">
<input type="hidden" name="component_warranty_end" id="warranty_end">


          <label>Stan techniczny:</label>
          <select name="component_status">
            <option value="OK">OK</option>
            <option value="Na gwarancji">Na gwarancji</option>
            <option value="Po gwarancji">Po gwarancji</option>
            <option value="Uszkodzony">Uszkodzony</option>
          </select>
          <label>Stan magazynowy:</label>
          <input type="number" name="component_stock" value="0" min="0">
          <label>Preferowany stan min.:</label>
          <input type="number" name="component_suggested_stock" value="0" min="0">
          <button type="submit" name="add_component" style="background:var(--accent);color:#fff;border:none;padding:10px 18px;border-radius:6px;font-size:16px;cursor:pointer;margin-top:8px;">Dodaj komponent</button>
        </form>
      </div>
    </div>

<script>
document.addEventListener("DOMContentLoaded", function() {
  const buyDate = document.getElementById('component_buy_date');
  const months = document.getElementById('warranty_months');
  const endInput = document.getElementById('warranty_end');
  const display = document.getElementById('warranty_end_display');

  function updateWarranty() {
    if (buyDate.value && months.value) {
      const d = new Date(buyDate.value);
      d.setMonth(d.getMonth() + parseInt(months.value));
      const dateStr = d.toISOString().split('T')[0];
      endInput.value = dateStr;
      display.value = dateStr;
    } else {
      endInput.value = '';
      display.value = '';
    }
  }

  buyDate.addEventListener('change', updateWarranty);
  months.addEventListener('input', updateWarranty);
});
</script>





    <script>
      document.getElementById('btnAddComponent').onclick = function() {
        document.getElementById('modalAddComponent').style.display = 'block';
        document.body.style.overflow = 'hidden';
      };
      <?php if (in_array($user_id, [1,4])): ?>
      document.getElementById('btnAddBomProduct').onclick = function() {
        document.getElementById('modalAddBomProduct').style.display = 'block';
        document.body.style.overflow = 'hidden';
      };
      document.getElementById('closeModalAddBomProduct').onclick = function() {
        document.getElementById('modalAddBomProduct').style.display = 'none';
        document.body.style.overflow = '';
      };
      window.onclick = function(event) {
        if (event.target === document.getElementById('modalAddComponent')) {
          document.getElementById('modalAddComponent').style.display = 'none';
          document.body.style.overflow = '';
        }
        if (event.target === document.getElementById('modalAddBomProduct')) {
          document.getElementById('modalAddBomProduct').style.display = 'none';
          document.body.style.overflow = '';
        }
      };
      <?php endif; ?>
      document.getElementById('closeModalAddComponent').onclick = function() {
        document.getElementById('modalAddComponent').style.display = 'none';
        document.body.style.overflow = '';
      };
    </script>
<?php
// Pobierz produkty do powiązania (eta_products)
$products_for_link = [];
$res = $mysqli->query("SELECT id, name, serial_number FROM eta_products ORDER BY name ASC");
while ($row = $res->fetch_assoc()) $products_for_link[] = $row;
?>




<!-- Modal szczegółów komponentu -->
<div class="modal" id="modalComponentInfo" style="display:none;">
  <div class="modal-content" style="max-width:700px;">
    <span class="modal-close" id="closeModalComponentInfo">&times;</span>

    <h3 style="margin-top:0;">Szczegóły komponentu</h3>

    <form id="componentEditForm" method="post">
      <input type="hidden" name="component_id" id="modal_component_id">

      <!-- TABELA DANYCH (dynamicznie generowana) -->
      <table style="width:100%;border-collapse:collapse;margin-bottom:16px;" id="componentInfoTable"></table>


      <!-- ======== SEARCH/FILTER Produktu ======== -->
      <div style="margin-top:32px;">
        <label><strong>Połącz z produktem:</strong></label>

        <div style="position:relative; width:60%;">
          <input type="text"
                 id="productSearchInput"
                 placeholder="Wyszukaj po numerze seryjnym..."
                 style="width:100%;padding:7px;"
                 autocomplete="off">

          <!-- Dropdown wyników -->
          <div id="productDropdown"
               style="position:absolute; top:38px; left:0; right:0;
                      background:#fff; border:1px solid #ccc;
                      border-radius:6px;
                      max-height:180px; overflow-y:auto;
                      display:none; z-index:999;">
          </div>
        </div>

        <!-- Ukryte ID wybranego produktu -->
        <input type="hidden" name="link_product_id" id="link_product_id">

        <button type="button" id="btnLinkProduct"
                style="margin-left:12px;background:var(--admin-accent);color:#fff;
                       border:none;border-radius:8px;padding:7px 18px;cursor:pointer;">
          Połącz
        </button>

        <div id="linkProductMsg" style="margin-top:8px;color:#008800;font-weight:bold;"></div>
      </div>


      <!-- ====== AKCJE ====== -->
      <div id="componentDetailsActions" style="margin-top:32px; text-align:center;">

        <button type="submit" name="update_component"
                style="margin-left:24px; background:var(--admin-accent);
                       color:#fff; border:none; border-radius:8px;
                       padding:10px 28px; font-size:16px; cursor:pointer;">
          Zapisz zmiany
        </button>

        <button type="submit" name="delete_component"
                style="background:#ff4d4d;color:#fff;border:none;
                       padding:10px 18px;border-radius:6px;margin-left:10px;">
          Usuń komponent
        </button>

      </div>

    </form>
  </div>
</div>


<script>
// Produkty z PHP
const productsForSearch = <?= json_encode($products_for_link, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;

const searchInput = document.getElementById('productSearchInput');
const dropdown = document.getElementById('productDropdown');
const hiddenProductId = document.getElementById('link_product_id');

// ======== FILTROWANIE PRODUKTÓW ========
searchInput.addEventListener('input', () => {
  const query = searchInput.value.toLowerCase().trim();

  if (!query) {
    dropdown.style.display = 'none';
    return;
  }

  const results = productsForSearch.filter(p =>
    p.serial_number.toLowerCase().includes(query)
  );

  if (results.length === 0) {
    dropdown.innerHTML = `<div style="padding:8px;color:#666;">Brak wyników</div>`;
    dropdown.style.display = 'block';
    return;
  }

  dropdown.innerHTML = results.map(p => `
    <div class="dropdown-item"
         data-id="${p.id}"
         data-serial="${p.serial_number}"
         style="padding:8px;cursor:pointer;border-bottom:1px solid #eee;">
      ${p.name} (${p.serial_number})
    </div>
  `).join('');

  dropdown.style.display = 'block';
});

// ======== WYBÓR PRODUKTU Z DROPDOWNA ========
dropdown.addEventListener('click', (e) => {
  const item = e.target.closest('.dropdown-item');
  if (!item) return;

  hiddenProductId.value = item.dataset.id;
  searchInput.value = item.dataset.serial;

  dropdown.style.display = 'none';
});

// ======== ZAMYKANIE DROPDOWNA POZA INPUTEM ========
document.addEventListener('click', (e) => {
  if (!e.target.closest('#productSearchInput') &&
      !e.target.closest('#productDropdown')) {
    dropdown.style.display = 'none';
  }
});

// ======== Połączenie komponentu z produktem ========
// --- Łączenie komponentu z produktem ---
document.getElementById('btnLinkProduct').addEventListener('click', () => {
    const componentId = document.getElementById('modal_component_id').value;
    const productId = document.getElementById('link_product_id').value;
    const msgBox = document.getElementById('linkProductMsg');

    if (!productId) {
        msgBox.style.color = '#cc0000';
        msgBox.textContent = 'Wybierz produkt.';
        return;
    }

    fetch('components.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: `link_component=1&component_id=${encodeURIComponent(componentId)}&product_id=${encodeURIComponent(productId)}`
    })
    .then(res => res.json())
    .then(data => {
        if (data.success) {
            msgBox.style.color = '#008800';
            msgBox.textContent = 'Komponent został powiązany z produktem.';
        } else {
            msgBox.style.color = '#cc0000';
            msgBox.textContent = 'Błąd: ' + (data.error || 'nie udało się zapisać.');
        }
    })
    .catch(() => {
        msgBox.style.color = '#cc0000';
        msgBox.textContent = 'Błąd sieci.';
    });
});
</script>


<!-- LISTA KOMPONENTÓW -->
<div class="components-table-wrap">
  <div class="card-title">Lista komponentów</div>

  <form method="post" style="display:inline;">
    <button type="submit" name="export_csv">Eksportuj CSV</button>
  </form>

  <!-- Paginacja -->
  <div class="pagination-links">
    <?php for ($i=1; $i<=$component_pages; $i++): ?>
      <a href="components.php?page=<?= $i ?>"<?= $i==$page?' class="active"':'' ?>><?= $i ?></a>
    <?php endfor; ?>
  </div>

  <table id="components-table">
    <thead>
      <tr>
        <th>Nazwa</th>
        <th>Numer seryjny</th>
        <th>Kod producenta</th>
        <th>Stan magazynowy</th>
        <th>Preferowany stan min.</th>
        <th>Status magazynowy</th>
        <th>Status techniczny <!-- NEW --></th>
        <th>Koniec gwarancji <!-- NEW --></th>
        <th>Ostatnia aktualizacja</th>
        <th>Dodatkowe informacje</th>
      </tr>
    </thead>

    <tbody>
    <?php foreach ($components as $c):
        $cid = (int)$c['id'];

        // status magazynowy
        $status = get_status_component($c['stock'], $c['suggested_stock']);
        $dotClass = $status === 'OK' ? 'ok' : ($status === 'Uzupełnij' ? 'warn' : 'crit');
        $statusClass = $status === 'OK' ? 'status-ok' : ($status === 'Uzupełnij' ? 'status-uzupelnij' : 'status-krytyczny');

        // Powiązane produkty
        $related_products = [];
        foreach ($product_components as $pc) {
            if ($pc['component_id'] == $cid) {
                $related_products[] = [
                    'name' => $products_map[$pc['product_id']] ?? ('Produkt ID:'.$pc['product_id']),
                    'quantity' => $pc['quantity']
                ];
            }
        }
        $products_json = htmlspecialchars(json_encode($related_products, JSON_HEX_APOS|JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8');
    ?>
    <tr id="component-row-<?= $cid ?>" data-cid="<?= $cid ?>">

      <td><?= htmlspecialchars($c['name']) ?></td>
      <td><?= htmlspecialchars($c['serial_number']) ?></td>
      <td><?= htmlspecialchars($c['manufacturer_code']) ?></td>

      <td>
        <form method="post" class="actions-inline">
          <input type="hidden" name="id" value="<?= $cid ?>">
          <input type="number" name="stock" value="<?= (int)$c['stock'] ?>" min="0" style="width:60px;">
          <button type="submit" name="edit_stock">Zapisz</button>
        </form>
      </td>

      <td>
        <?php if ($role_id == 1 || $role_id == 7): ?>
          <form method="post" class="actions-inline">
            <input type="hidden" name="id" value="<?= $cid ?>">
            <input type="number" name="suggested_stock" value="<?= (int)$c['suggested_stock'] ?>" min="0" style="width:60px;">
            <button type="submit" name="edit_suggested_stock">Zapisz</button>
          </form>
        <?php else: ?>
          <?= (int)$c['suggested_stock'] ?>
        <?php endif; ?>
      </td>

      <td>
        <span class="status-chip <?= $statusClass ?>">
          <span class="dot <?= $dotClass ?>"></span><?= $status ?>
        </span>
      </td>

      <!-- NEW: status techniczny -->
      <td><?= htmlspecialchars($c['component_status'] ?? '—') ?></td>

      <!-- NEW: koniec gwarancji -->
      <td><?= htmlspecialchars($c['warranty_end'] ?? '') ?></td>

      <td><?= htmlspecialchars($components_full[$cid]['last_update'] ?? '') ?></td>

      <td>
        <button type="button" class="admin-add-btn1">
            Dodatkowe informacje
        </button>
      </td>

    </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>


<!-- Modal szczegółów komponentu -->
<div class="modal" id="modalComponentInfo" style="display:none;">
  <div class="modal-content" style="max-width:700px;">
    <span class="modal-close" id="closeModalComponentInfo">&times;</span>
    <h3 style="margin-top:0;">Szczegóły komponentu</h3>
    <form id="componentEditForm" method="post">
      <input type="hidden" name="component_id" id="modal_component_id">
      <table style="width:100%;border-collapse:collapse;margin-bottom:16px;" id="componentInfoTable"></table>
      <div id="componentDetailsActions" style="margin-top:32px; text-align:center;">
        <button type="submit" name="update_component" style="margin-left:24px; background:var(--admin-accent); color:#fff; border:none; border-radius:8px; padding:10px 28px; font-size:16px; cursor:pointer;">
          Zapisz zmiany
        </button>
        <button type="submit" name="delete_component" style="background:#ff4d4d;color:#fff;border:none;padding:10px 18px;border-radius:6px;margin-left:10px;">
          Usuń komponent
        </button>
      </div>
    </form>
  </div>
</div>

<script>
// --- Zamykanie modalu ---
const modalComponent = document.getElementById('modalComponentInfo');
const closeComponent = document.getElementById('closeModalComponentInfo');
closeComponent.addEventListener('click', () => {
  modalComponent.style.display = 'none';
  document.body.style.overflow = '';
});
window.addEventListener('click', (e) => {
  if (e.target === modalComponent) {
    modalComponent.style.display = 'none';
    document.body.style.overflow = '';
  }
});

// --- Wyświetlenie modalu i wypełnienie danych + edycja ---
function showComponentModal(componentId) {
  const component = window.componentsFull[componentId];
  if (!component) return;

  document.getElementById('modal_component_id').value = component.id || '';

  // Pola do edycji
  const fields = [
    {name: 'component_name', label: 'Nazwa', value: component.name || ''},
    {name: 'component_category', label: 'Kategoria', value: component.category || ''},
    {name: 'component_serial', label: 'Numer seryjny', value: component.serial_number || ''},
    {name: 'component_manufacturer_code', label: 'Kod producenta', value: component.manufacturer_code || ''},
    {name: 'component_stock', label: 'Stan magazynowy', value: component.stock || 0, type: 'number'},
    {name: 'component_suggested_stock', label: 'Preferowany stan min.', value: component.suggested_stock || 0, type: 'number'},
    {name: 'component_buy_date', label: 'Data zakupu', value: component.buy_date || '', type: 'date'},
    {name: 'component_warranty_months', label: 'Okres gwarancji (miesiące)', value: component.warranty_months || '', type: 'number'},
    {name: 'component_warranty_end', label: 'Koniec gwarancji', value: component.warranty_end_date || '', type: 'date'},
    {name: 'component_status', label: 'Status techniczny', value: component.status || 'OK', type: 'select'},
    {name: 'component_description', label: 'Opis', value: component.description || '', type: 'textarea'},
    {name: 'last_update', label: 'Ostatnia aktualizacja', value: component.last_update || '', type: 'readonly'}
  ];

  let tableHtml = '';
  fields.forEach(f => {
    if (f.type === 'select') {
      tableHtml += `<tr>
        <th style="text-align:left;padding:6px 8px;background:var(--list-header-bg);width:160px;">${f.label}</th>
        <td style="padding:6px 8px;">
          <select name="${f.name}" id="${f.name}">
            <option value="OK"${f.value==='OK'?' selected':''}>OK</option>
            <option value="Na gwarancji"${f.value==='Na gwarancji'?' selected':''}>Na gwarancji</option>
            <option value="Po gwarancji"${f.value==='Po gwarancji'?' selected':''}>Po gwarancji</option>
            <option value="Uszkodzony"${f.value==='Uszkodzony'?' selected':''}>Uszkodzony</option>
          </select>
        </td>
      </tr>`;
    } else if (f.type === 'textarea') {
      tableHtml += `<tr>
        <th style="text-align:left;padding:6px 8px;background:var(--list-header-bg);width:160px;">${f.label}</th>
        <td style="padding:6px 8px;">
          <textarea name="${f.name}" id="${f.name}" rows="2" style="width:98%;">${f.value}</textarea>
        </td>
      </tr>`;
    } else if (f.type === 'readonly') {
      tableHtml += `<tr>
        <th style="text-align:left;padding:6px 8px;background:var(--list-header-bg);width:160px;">${f.label}</th>
        <td style="padding:6px 8px;">${f.value}</td>
      </tr>`;
    } else {
      tableHtml += `<tr>
        <th style="text-align:left;padding:6px 8px;background:var(--list-header-bg);width:160px;">${f.label}</th>
        <td style="padding:6px 8px;">
          <input type="${f.type||'text'}" name="${f.name}" id="${f.name}" value="${f.value}" ${f.type==='date'?'':'autocomplete="off"'}
          style="width:100%;padding:8px;border:1px solid #ccc;border-radius:4px;">
        </td>
      </tr>`;
    }
  });

  document.getElementById('componentInfoTable').innerHTML = tableHtml;

  modalComponent.style.display = 'block';
  document.body.style.overflow = 'hidden';
}

// --- Przekazanie danych z PHP do JS ---
window.componentsFull = <?= json_encode($components_full, JSON_HEX_APOS|JSON_HEX_QUOT) ?>;

// --- Obsługa przycisku "Dodatkowe informacje" ---
document.querySelectorAll('.admin-add-btn1').forEach(btn => {
  btn.addEventListener('click', function() {
    const row = this.closest('tr');
    const cid = row.getAttribute('data-cid');
    showComponentModal(cid);
  });
});
</script>

      <!-- Paginacja (dół) -->
      <div class="pagination-links">
        <?php for ($i=1; $i<=$component_pages; $i++): ?>
          <a href="components.php?page=<?= $i ?>"<?= $i==$page?' class="active"':'' ?>><?= $i ?></a>
        <?php endfor; ?>
      </div>
    </div>
  </div>
</main>

<script src="../scripts/scripts.js"></script>
<script>
document.querySelectorAll('.admin-add-btn1').forEach(btn => {
  btn.addEventListener('click', function() {
    const products = JSON.parse(this.dataset.products || '[]');

    document.getElementById('component_id').value = this.dataset.id;
    document.getElementById('component_name').value = this.dataset.name;
    document.getElementById('component_category').value = this.dataset.category;
    document.getElementById('component_serial').value = this.dataset.serial;
    document.getElementById('component_manufacturer_code').value = this.dataset.manufacturer;
    document.getElementById('component_stock').value = this.dataset.stock;
    document.getElementById('component_suggested_stock').value = this.dataset.suggested;
    document.getElementById('component_buy_date').value = this.dataset.buy;
    document.getElementById('component_description').value = this.dataset.description;

    const ul = document.getElementById('component_products_list');
    ul.innerHTML = '';
    products.forEach(p => {
      const li = document.createElement('li');
      li.textContent = `${p.name} (ilość: ${p.quantity})`;
      ul.appendChild(li);
    });

    document.getElementById('modalComponentInfo').style.display = 'block';
  });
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
document.getElementById('productSearchInput').addEventListener('input', function() {
    const val = this.value.toLowerCase();
    const select = document.getElementById('productSelect');

    for (const opt of select.options) {
        const serial = (opt.dataset.serial || '').toLowerCase();
        if (!val || serial.includes(val)) {
            opt.style.display = '';
        } else {
            opt.style.display = 'none';
        }
    }
});

</script>

</body>
</html>