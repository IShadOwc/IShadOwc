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

$role_descriptions = [
    'user' => 'Podstawowy dostęp do systemu',
    'dashboard' => 'Dostęp do panelu podsumowań',
    'components' => 'Zarządzanie komponentami',
    'orders' => 'Obsługa zamówień',
    'api' => 'Dostęp do API',
    'magazyn' => 'Zarządzanie magazynem',
    'ceo' => 'Pełne uprawnienia administracyjne'
];


if (isset($_POST['check_serial'])) {
    header('Content-Type: application/json');
    $marker = $mysqli->real_escape_string($_POST['marker']);
    $serial = $mysqli->real_escape_string($_POST['serial']);
    $exists = isSerialNumberTaken($mysqli, $serial, $marker);
    echo json_encode(['serial_taken' => $exists]);
    exit;
}



function handleMultiUpload($field, $upload_dir) {
    $paths = [];
    if (!isset($_FILES[$field]['name']) || !is_array($_FILES[$field]['name'])) {
        return '';
    }
    foreach ($_FILES[$field]['name'] as $i => $name) {
        if ($_FILES[$field]['error'][$i] === UPLOAD_ERR_OK) {
            $filename = basename($name);
            $target_path = $upload_dir . '/' . $filename;
            if (move_uploaded_file($_FILES[$field]['tmp_name'][$i], $target_path)) {
                $paths[] = $target_path;
            }
        }
    }
    return implode('|', $paths); // Używaj | jak przy edycji
}


$highlightProducts = [];
if (isset($_GET['order_id'])) {
    $orderId = intval($_GET['order_id']);
    $res = $mysqli->query("
        SELECT product_id 
        FROM order_product_links 
        WHERE order_id = $orderId
    ");
    while ($row = $res->fetch_assoc()) {
        $highlightProducts[] = $row['product_id'];
    }
}


// Pobierz produkty wraz z company_name, parent_id, odbiorcą i pracownikiem
$products = [];
$children_map = [];
$res = $mysqli->query("
  SELECT 
    p.id,
    p.order_id,
    p.client_id,
    p.name,
    p.line_number,
    p.kilometer,
    p.marker,
    p.serial_number,
    p.order_number,
    p.order_item_number,
    p.production_date,
    p.delivery_sent_date,
    p.receipt_date,
    p.warranty_date,
    p.status,
    p.address,
    p.city,
    p.coordinate_x,
    p.coordinate_y,
    p.description,
    p.pdf_path,
    p.soft_path,
    p.conformity_declaration_path,
    p.software_version,
    p.handover_protocol,
    p.active,
    p.stock,
    p.to_order,
    p.last_update,
    p.invoice_number,
    p.project_id,
    p.parent_id,
    p.total_items,
    c.company_name,                         -- klient
    parent.name AS parent_name,            -- produkt nadrzędny
    r.company_name AS recipient_company,   -- odbiorca
    u.username AS assigned_user_name           -- pracownik
  FROM eta_products p
  LEFT JOIN clients c ON p.client_id = c.id
  LEFT JOIN eta_products parent ON p.parent_id = parent.id
  LEFT JOIN orders o ON p.order_id = o.id
  LEFT JOIN clients r ON o.recipient_id = r.id
  LEFT JOIN order_assignments oa ON o.id = oa.order_id
  LEFT JOIN users u ON oa.user_id = u.id
  ORDER BY p.id DESC
");

while ($row = $res->fetch_assoc()) {
    $product_id = $row['id'];

    // Pobierz powiązane zamówienia
    $order_links = $mysqli->query("
        SELECT o.order_name, o.order_code
        FROM order_product_links l
        JOIN orders o ON l.order_id = o.id
        WHERE l.product_id = $product_id
    ");

    $linked_orders = [];
    while ($ol = $order_links->fetch_assoc()) {
        $linked_orders[] = "Zamówienie: <strong>{$ol['order_name']}</strong> (Numer zamówienia: {$ol['order_code']})";
    }

    $row['linked_orders_info'] = implode('<br>', $linked_orders);
    $products[] = $row;

    // Mapowanie dzieci do rodzica
    if (!empty($row['parent_id'])) {
        $children_map[$row['parent_id']][] = $row;
    }
}


// -- numer seryjny ---
function getNextFreeSerialNumber($mysqli, $marker) {
    $year = date('Y');
    $existing = [];

    $stmt = $mysqli->prepare("
        SELECT serial_number 
        FROM product_serials 
        WHERE marker = ? AND serial_number LIKE CONCAT('%/', ?)
    ");
    $stmt->bind_param("ss", $marker, $year);
    $stmt->execute();
    $res = $stmt->get_result();

    while ($row = $res->fetch_assoc()) {
        [$num] = explode('/', $row['serial_number']);
        if (is_numeric($num)) $existing[] = (int)$num;
    }
    $stmt->close();

    sort($existing);
    for ($i = 1; $i <= 999; $i++) {
        if (!in_array($i, $existing)) {
            return str_pad($i, 3, '0', STR_PAD_LEFT) . "/$year";
        }
    }
    return null;
}


function isSerialNumberTaken($mysqli, $serial, $marker) {
    if (empty($serial) || empty($marker)) return false;

    $serialEsc = $mysqli->real_escape_string($serial);
    $markerEsc = $mysqli->real_escape_string($marker);

    $query = "
        SELECT COUNT(*) AS cnt
        FROM product_serials
        WHERE serial_number = '$serialEsc'
          AND marker = '$markerEsc'
    ";

    $res = $mysqli->query($query);
    $row = $res->fetch_assoc();
    return $row['cnt'] > 0;
}


if (isset($_GET['get_next_serial'])) {
    $marker = $_GET['marker'] ?? '';
    echo getNextFreeSerialNumber($mysqli, $marker);
    exit;
}


if (isset($_POST['check_serial'])) {
    echo json_encode([
        'serial_taken' => isSerialNumberTaken($mysqli, $_POST['serial'] ?? '', $_POST['marker'] ?? '')
    ]);
    exit;
}

// ====== USUWANIE PRODUKTU ======
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_product'])) {
    error_log("Usuwanie produktu wywołane: " . print_r($_POST, true));

    $product_id = intval($_POST['id'] ?? 0);

    if ($product_id > 0) {
        $stmt = $mysqli->prepare("DELETE FROM eta_products WHERE id = ?");
        if (!$stmt) {
            error_log("Błąd prepare: " . $mysqli->error);
            http_response_code(500);
            echo "Błąd SQL: " . $mysqli->error;
            exit;
        }

        $stmt->bind_param("i", $product_id);
        $ok = $stmt->execute();

        if ($ok) {
            error_log("Produkt $product_id usunięty.");
            echo "OK";
        } else {
            error_log("Błąd wykonania: " . $stmt->error);
            http_response_code(500);
            echo "Błąd podczas usuwania produktu: " . $stmt->error;
        }

        $stmt->close();
        exit;
    } else {
        http_response_code(400);
        echo "Nieprawidłowe ID produktu.";
        exit;
    }
}





// --- Dodawanie nowego produktu --- 
$error_message = ''; 
if (isset($_POST['create_product'])) {

  // 1. Pobierz dane tekstowe 
  $name = $mysqli->real_escape_string($_POST['name'] ?? ''); 
  // wybierz marker: albo nowy wyróżnik ręcznie, albo wybrany z listy
if (!empty($_POST['marker'])) {
    $marker = $mysqli->real_escape_string($_POST['marker']); // nowy wyróżnik
} elseif (!empty($_POST['marker_select'])) {
    $marker = $mysqli->real_escape_string($_POST['marker_select']); // wybrany z listy
} else {
    $marker = ''; // brak wyróżnika
}

  $serial_number = $mysqli->real_escape_string($_POST['serial_number'] ?? ''); 
  $order_number = $mysqli->real_escape_string($_POST['order_number'] ?? ''); 
  $order_item_number = $mysqli->real_escape_string($_POST['order_item_number'] ?? ''); 
  $invoice_number = $mysqli->real_escape_string($_POST['invoice_number'] ?? ''); 
  $description = $mysqli->real_escape_string($_POST['description'] ?? ''); 
  $software_version = $mysqli->real_escape_string($_POST['software_version'] ?? ''); 

  // 2. Obsługa dat 
  $production_date = !empty($_POST['production_date']) ? "'".date('Y-m-d', strtotime($_POST['production_date']))."'" : "NULL"; 
  $receipt_date = !empty($_POST['receipt_date']) ? "'".date('Y-m-d', strtotime($_POST['receipt_date']))."'" : "NULL"; 
  $warranty_date = "NULL"; if (!empty($_POST['warranty_period']) && !empty($_POST['receipt_date'])) { $base = new DateTime($_POST['receipt_date']); 
  $base->modify("+".intval($_POST['warranty_period'])." years"); 
  $warranty_date = "'".$base->format('Y-m-d')."'"; } 

  // 3. WALIDACJA: czy numer seryjny już istnieje? 
  if (isSerialNumberTaken($mysqli, $serial_number, $marker)) {
    $error_message = "Numer seryjny '$serial_number' już istnieje dla wyróżnika '$marker'.";
}


    // 4. Dodaj produkt tylko jeśli nie ma błędów 
    if (empty($error_message)) {
        $sql = "INSERT INTO eta_products 
            (name, marker, serial_number, order_number, order_item_number, production_date, 
            receipt_date, warranty_date, invoice_number, description, software_version) 
            VALUES (
                '$name', '$marker', '$serial_number', '$order_number', '$order_item_number',
                $production_date, $receipt_date, $warranty_date, '$invoice_number', '$description',
                '$software_version'
            )";
        $mysqli->query($sql);
        $product_id = $mysqli->insert_id;
        $mysqli->query("INSERT INTO product_serials (product_id, marker, serial_number) VALUES ($product_id, '$marker', '$serial_number')");
        $safe_name = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $name);
        $safe_order = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $order_number);
        $folder_name = $product_id . '_' . $safe_name . '_' . $safe_order;
        $upload_dir = "../uploads/" . $folder_name;
        if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);
        $pdf_path = handleMultiUpload('pdf_path', $upload_dir);
        $soft_path = handleMultiUpload('soft_path', $upload_dir);
        $handover_protocol = handleMultiUpload('handover_protocol', $upload_dir);
        $conformity_declaration_path = handleMultiUpload('conformity_declaration_path', $upload_dir);
        $mysqli->query("UPDATE eta_products SET 
            pdf_path='$pdf_path', 
            soft_path='$soft_path', 
            handover_protocol='$handover_protocol', 
            conformity_declaration_path='$conformity_declaration_path' 
            WHERE id=$product_id
        ");
        if (!empty($_POST['linked_orders'])) {
            foreach ($_POST['linked_orders'] as $order_id) {
                $order_id = intval($order_id);
                $mysqli->query("INSERT IGNORE INTO order_product_links (order_id, product_id) VALUES ($order_id, $product_id)");
            }
        }
        header("Location: products.php?added=1");
        exit;
    }
    // Jeśli wystąpił błąd, wyświetl popup z komunikatem
    if (!empty($error_message)) {
        echo '<div id="popupError" style="position:fixed;top:70px;left:50%;transform:translateX(-50%);background:#ffe0e0;color:#900;padding:12px 20px;border:1px solid #c00;border-radius:6px;z-index:9999;font-weight:bold;">' . $error_message . '</div>';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_product_ajax'])) {
  header('Content-Type: application/json');
  $id = intval($_POST['id'] ?? 0);

  if ($id > 0) {
    $mysqli->query("DELETE FROM eta_products WHERE id = $id");
    echo json_encode(['success' => true]);
  } else {
    echo json_encode(['success' => false, 'message' => 'Nieprawidłowe ID.']);
  }
  exit;
}

// =============================
// Usuwanie i aktualizacja plików
// =============================

// Funkcja usuwania plików z pełnym debugiem
function deleteSelectedFilesFromJson($json) {
    $deleted = [];
    error_log("🟡 [deleteSelectedFilesFromJson] Otrzymano JSON: " . $json);

    if (!empty($json)) {
        $arr = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            error_log("❌ Błąd JSON: " . json_last_error_msg());
        }
        if (is_array($arr)) {
            foreach ($arr as $item) {
                $path = $item['file'] ?? '';
                error_log("➡️ Próba usunięcia: " . $path);
                if ($path) {
                    if (file_exists($path)) {
                        if (@unlink($path)) {
                            error_log("✅ Usunięto: " . $path);
                            $deleted[] = $path;
                        } else {
                            error_log("❌ Nie udało się usunąć: " . $path . " — brak uprawnień?");
                        }
                    } else {
                        error_log("⚠️ Plik nie istnieje: " . $path);
                    }
                }
            }
        } else {
            error_log("❌ JSON nie jest tablicą: " . print_r($arr, true));
        }
    } else {
        error_log("⚠️ Pusty JSON w deleteSelectedFilesFromJson()");
    }

    error_log("🟢 Usunięto łącznie: " . json_encode($deleted));
    return $deleted;
}


// Funkcja aktualizacji ścieżek po usunięciu — odporna na NULL / puste wartości
function updateFilePathsByDeleted($original, $deleted) {
    // jeśli oryginał pusty -> zwracaj pusty string
    if (empty($original)) return '';

    // zamień oryginalne ścieżki na tablicę, usuń puste elementy
    $paths = array_filter(explode('|', $original), function($p) {
        return trim($p) !== '';
    });

    // upewnij się, że $deleted jest tablicą
    if (!is_array($deleted)) $deleted = [];

    // porównanie i pozostawienie tylko tych, których nie usunięto
    $remaining = array_values(array_diff($paths, $deleted));

    return implode('|', $remaining);
}



if (isset($_POST['update_product'])) {
    $product_id = intval($_POST['edit_product_id']);
    $deleted_files = [];
    // 🟢 Pobranie danych tekstowych z formularza
    $name = $_POST['name'] ?? '';
    $marker = $_POST['marker'] ?? '';
    $serial_number = $_POST['serial_number'] ?? '';
    $order_number = $_POST['order_number'] ?? '';
    $order_item_number = $_POST['order_item_number'] ?? '';
    $production_date = !empty($_POST['production_date']) ? "'".$_POST['production_date']."'" : "NULL";
    $receipt_date = !empty($_POST['receipt_date']) ? "'".$_POST['receipt_date']."'" : "NULL";
    $warranty_date = !empty($_POST['warranty_date']) ? "'".$_POST['warranty_date']."'" : "NULL";
    $invoice_number = $_POST['invoice_number'] ?? '';
    $description = $_POST['description'] ?? '';
    $software_version = $_POST['software_version'] ?? '';

    // 🟢 Pobranie aktualnych ścieżek plików
    $current = $mysqli->query("
        SELECT pdf_path, soft_path, handover_protocol, conformity_declaration_path 
        FROM eta_products WHERE id=$product_id
    ")->fetch_assoc();

    // 🟢 Usuwanie plików
if (!empty($_POST['files_to_delete'])) {
    error_log("🟠 Rozpoczynam usuwanie plików dla produktu ID $product_id");
    $deleted_files = deleteSelectedFilesFromJson($_POST['files_to_delete']);
    error_log("🔵 Wynik usunięcia: " . json_encode($deleted_files));
} else {
    error_log("⚪ Nie przekazano files_to_delete w POST");
}


    // 🟢 Aktualizacja ścieżek po usunięciu
    $pdf_path = updateFilePathsByDeleted($current['pdf_path'], $deleted_files);
    $soft_path = updateFilePathsByDeleted($current['soft_path'], $deleted_files);
    $handover_protocol = updateFilePathsByDeleted($current['handover_protocol'], $deleted_files);
    $conformity_declaration_path = updateFilePathsByDeleted($current['conformity_declaration_path'], $deleted_files);

    // 🟢 Folder uploadu
    $safe_name = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $name);
    $safe_order = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $order_number);
    $folder_name = $product_id . '_' . $safe_name . '_' . $safe_order;
    $upload_dir = "../uploads/" . $folder_name;
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

    // 🟢 Dodaj nowe pliki
    $new_pdf = handleMultiUpload('pdf_path', $upload_dir);
    $new_soft = handleMultiUpload('soft_path', $upload_dir);
    $new_protocol = handleMultiUpload('handover_protocol', $upload_dir);
    $new_conformity = handleMultiUpload('conformity_declaration_path', $upload_dir);

    if ($new_pdf) $pdf_path = $pdf_path ? $pdf_path . '|' . $new_pdf : $new_pdf;
    if ($new_soft) $soft_path = $soft_path ? $soft_path . '|' . $new_soft : $new_soft;
    if ($new_protocol) $handover_protocol = $handover_protocol ? $handover_protocol . '|' . $new_protocol : $new_protocol;
    if ($new_conformity) $conformity_declaration_path = $conformity_declaration_path ? $conformity_declaration_path . '|' . $new_conformity : $new_conformity;

    // 🟢 Aktualizacja plików w bazie
    $stmt = $mysqli->prepare("
        UPDATE eta_products SET 
            pdf_path=?, 
            soft_path=?, 
            handover_protocol=?, 
            conformity_declaration_path=?
        WHERE id=?
    ");
    $stmt->bind_param("ssssi", 
        $pdf_path, 
        $soft_path, 
        $handover_protocol, 
        $conformity_declaration_path,
        $product_id
    );
    if (!$stmt->execute()) {
        error_log("Błąd aktualizacji plików w bazie: " . $stmt->error);
        die("Błąd aktualizacji plików w bazie");
    }

    // 🟢 Aktualizacja danych tekstowych produktu
    $sql = "
        UPDATE eta_products SET
            name='$name',
            marker='$marker',
            serial_number='$serial_number',
            order_number='$order_number',
            order_item_number='$order_item_number',
            production_date=$production_date,
            receipt_date=$receipt_date,
            warranty_date=$warranty_date,
            invoice_number='$invoice_number',
            description='$description',
            software_version='$software_version'
        WHERE id=$product_id
    ";
    if (!$mysqli->query($sql)) {
        die('❌ Błąd MySQL przy aktualizacji danych produktu: ' . $mysqli->error);
    }

    // 🟢 Aktualizacja / wstawienie numeru seryjnego
    $sql_serial = "
        INSERT INTO product_serials (product_id, marker, serial_number)
        VALUES ($product_id, '$marker', '$serial_number')
        ON DUPLICATE KEY UPDATE
            marker=VALUES(marker),
            serial_number=VALUES(serial_number)
    ";
    if (!$mysqli->query($sql_serial)) {
        die('❌ Błąd MySQL przy aktualizacji/insert product_serials: ' . $mysqli->error);
    }

    // 🟢 Aktualizacja powiązań z zamówieniami
    $mysqli->query("DELETE FROM order_product_links WHERE product_id = $product_id");
    if (!empty($_POST['linked_orders'])) {
        foreach ($_POST['linked_orders'] as $order_id) {
            $order_id = intval($order_id);
            $mysqli->query("INSERT IGNORE INTO order_product_links (order_id, product_id) VALUES ($order_id, $product_id)");
        }
    }

    header("Location: products.php?updated=1");
    exit;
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
<?php
$productOrderLinks = [];
$res = $mysqli->query("SELECT order_id, product_id FROM order_product_links");
while ($row = $res->fetch_assoc()) {
    $productOrderLinks[$row['product_id']][] = (int)$row['order_id'];
}
?>
<script>
const productOrderLinks = <?= json_encode($productOrderLinks, JSON_UNESCAPED_UNICODE | JSON_NUMERIC_CHECK) ?>;
</script>

<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Produkty</title>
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

        // Dodane: filtracja po kategorii i powiązaniu
        document.getElementById('filterMarker').addEventListener('change', filterProducts);
        document.getElementById('filterLinked').addEventListener('change', filterProducts);

        function filterProducts() {
            const cat = document.getElementById('filterMarker').value;
            const linked = document.getElementById('filterLinked').value;
            document.querySelectorAll('.product-row').forEach(function(row) {
                let show = true;
                if (cat !== 'all' && row.dataset.marker !== cat) show = false;
                if (linked === 'has' && row.dataset.haschildren !== '1') show = false;
                if (linked === 'is' && row.dataset.ischild !== '1') show = false;
                row.style.display = show ? '' : 'none';
            });
        }
    });
    function toggleFontSize() {
        const body = document.body;
        const current = body.getAttribute('data-font-size') || 'medium';
        const next = current === 'medium' ? 'large' : current === 'large' ? 'small' : 'medium';
        body.setAttribute('data-font-size', next);
        localStorage.setItem('fontSize', next);
    }
    </script>
    <style>
    /* ...existing code... */
    .expand-btn {
        cursor: pointer;
        font-size: 1.1em;
        margin-right: 6px;
        color: #0074d9;
        background: none;
        border: none;
        vertical-align: middle;
    }
    .child-row {
        background: #f7fafd;
        font-size: 0.97em;
    }

    #popupError {
  position: fixed;
  top: 70px;
  left: 50%;
  transform: translateX(-50%);
  background: #ffe0e0;
  color: #900;
  padding: 12px 20px;
  border: 1px solid #c00;
  border-radius: 6px;
  box-shadow: 0 2px 8px rgba(0,0,0,0.2);
  z-index: 9999;
  font-weight: bold;
  animation: fadeIn 0.3s ease-in-out;
}

@keyframes fadeIn {
  from { opacity: 0; transform: translateX(-50%) translateY(-10px); }
  to { opacity: 1; transform: translateX(-50%) translateY(0); }
}
      .admin-add-btn-wrap { display: flex; justify-content: center; margin-bottom: 18px; }
      .admin-add-btn { display: flex; align-items: center; gap: 8px; background: var(--admin-accent); color: #fff; border: none; border-radius: 8px; font-size: 18px; font-weight: 500; padding: 10px 28px; cursor: pointer; box-shadow: 0 2px 8px rgba(0,0,0,0.08); transition: background 0.2s, box-shadow 0.2s; }
      .admin-add-btn:hover { background: #ff9a4d; box-shadow: 0 4px 16px rgba(0,0,0,0.12);}
      .admin-add-icon { font-size: 24px; font-weight: bold; margin-right: 4px;}

      .admin-delete-btn {
  position: relative;
  transition: background 0.3s !important;
}

.admin-delete-btn .hold-progress {
  position: absolute !important;
  bottom: 0 !important;
  left: 0 !important;
  height: 3px !important;
  width: 0%!important;
  background: rgba(255,255,255,0.9) !important;
  transition: width 3s linear !important;
}

.admin-delete-btn.holding .hold-progress {
  width: 100% !important;
}

.admin-delete-btn.holding {
  background-color: #c9302c !important;
}

.hold-delete-btn {
  position: relative!important;
  background: #dc3545!important;
  color: white !important;
  border: none !important;
  padding: 6px 12px !important;
  border-radius: 6px !important;
  cursor: pointer !important;
  overflow: hidden !important;
}

.hold-delete-btn::after {
  content: ""!important;
  position: absolute !important;
  top: 0; left: 0 !important;
  height: 100% !important;
  width: 0% !important;
  background: rgba(255, 255, 255, 0.3) !important;
  transition: width 3s linear !important;
}

.hold-delete-btn.holding::after {
  width: 100% !important;
}

.file-item {
  display: flex;
  align-items: center;
  justify-content: space-between;
  background: #f8f8f8;
  border: 1px solid #ccc;
  padding: 4px 8px;
  margin-bottom: 4px;
  border-radius: 6px;
  transition: 0.2s ease-in-out;
}

.file-item.removed {
  text-decoration: line-through;
  color: #a00;
  opacity: 0.6;
  background: #fceaea;
}

.file-remove {
  cursor: pointer;
  color: #d00;
  font-weight: bold;
  font-size: 1.1em;
  margin-left: 8px;
  transition: color 0.2s;
}

.file-remove:hover {
  color: #900;
}

    </style>
</head>
<body>
  <?php if (!empty($error_message)): ?>
  <div id="popupError"><?= htmlspecialchars($error_message) ?></div>
<?php endif; ?>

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
    <h2>Produkty</h2>
    <!-- 🔎 WYSZUKIWARKA (niezależna) -->
<div class="admin-add-btn-wrap">
  <button type="button" class="admin-add-btn" onclick="openAddProductModal()"><span class="admin-add-icon">+</span> Dodaj produkt</button>
</div>

<!-- Modal dodawania produktu -->
<div id="modalAddProduct" class="modal" style="display:none;">
  <div class="modal-content" style="max-width:475px;">
    <span class="modal-close" onclick="closeAddProductModal()">&times;</span>
    <form id="productForm" method="post" enctype="multipart/form-data" class="admin-form" autocomplete="on">
      <h3>Dodaj nowy produkt</h3>


      <label for="add_name">Nazwa produktu:</label>
      <input type="text" name="name" id="add_name" required class="form-control" autocomplete="name">

      <label for="marker_select">Wyróżnik:</label>
      <div style="display:flex;gap:8px;align-items:center;">
        <select name="marker_select" id="marker_select" class="form-control" autocomplete="off">
          <option value="">-- wybierz wyróżnik --</option>
          <?php 
          $res = $mysqli->query("SELECT DISTINCT marker FROM product_serials WHERE marker != '' ORDER BY marker");
          while ($row = $res->fetch_assoc()) { 
            $m = htmlspecialchars($row['marker']); 
            echo "<option value=\"$m\">$m</option>"; 
          } ?> 
        </select>
        <button type="button" id="addMarkerBtn" title="Dodaj nowy wyróżnik" style="padding:4px 8px;">➕</button>
      </div>

      <div id="markerInputRow" style="display:none;">
        <label for="marker_input">Nowy wyróżnik:</label>
        <input type="text" name="marker" id="marker_input" placeholder="Wpisz nowy wyróżnik" class="form-control" autocomplete="off">
      </div>

      <label for="serial_number">Numer seryjny:</label>
      <input type="text" name="serial_number" id="serial_number" class="form-control" required autocomplete="off">

      <label for="order_number">Numer zamówienia:</label>
      <input type="text" name="order_number" id="order_number" class="form-control" autocomplete="off">

      <label for="order_item_number">Numer zlecenia:</label>
      <input type="text" name="order_item_number" id="order_item_number" class="form-control" autocomplete="off">

      <label for="production_date">Data produkcji:</label>
      <input type="date" name="production_date" id="production_date" class="form-control" autocomplete="off">

      <label for="receipt_date">Data odbioru:</label>
      <input type="date" name="receipt_date" id="receipt_date" class="form-control" autocomplete="off">

      <label for="warranty_period">Okres gwarancji:</label>
      <select name="warranty_period" id="warranty_period" class="form-control" autocomplete="off">
        <option value="">-- wybierz --</option>
        <option value="2">2 lata</option>
        <option value="5">5 lat</option>
      </select>

      <label for="warranty_date">Data gwarancji:</label>
      <input type="date" name="warranty_date" id="warranty_date" readonly class="form-control" style="pointer-events:none;" autocomplete="off">

      <label for="invoice_number">Numer faktury:</label>
      <input type="text" name="invoice_number" id="invoice_number" class="form-control" autocomplete="off">

      <label for="description">Opis:</label>
      <textarea name="description" id="description" rows="3" class="form-control" autocomplete="off"></textarea>

      <label for="pdf_path">Dokumentacja techniczna (PDF/JPG/PNG):</label>
      <input type="file" name="pdf_path[]" id="pdf_path" multiple accept=".pdf,.jpg,.jpeg,.png" class="form-control" autocomplete="off">

      <label for="soft_path">Pliki konfiguracyjne:</label>
      <input type="file" name="soft_path[]" id="soft_path" multiple class="form-control" autocomplete="off">

      <label for="conformity_declaration_path">Deklaracje zgodności typu:</label>
      <input type="file" name="conformity_declaration_path[]" id="conformity_declaration_path" multiple class="form-control" autocomplete="off">

      <label for="handover_protocol">Protokół zdawczo‑odbiorczy:</label>
      <input type="file" name="handover_protocol[]" id="handover_protocol" multiple accept=".pdf" class="form-control" autocomplete="off">

      <label for="software_version">Wersja oprogramowania:</label>
      <input type="text" name="software_version" id="software_version" class="form-control" autocomplete="off">

      <label for="linked_orders">Powiązane zamówienia:</label>
      <select name="linked_orders[]" id="linked_orders" multiple class="form-control" style="height:120px;" autocomplete="off">
        <?php
        $orders = $mysqli->query("SELECT id, order_name, order_item_number FROM orders ORDER BY order_name");
        while ($o = $orders->fetch_assoc()) {
            echo "<option value='{$o['id']}'>" . htmlspecialchars($o['order_name']) . " ({$o['order_item_number']})</option>";
        }
        ?>
      </select>
      <small>Przytrzymaj Ctrl, aby zaznaczyć wiele</small>

      <div style="margin-top:16px; text-align:right;">
        <button type="button" onclick="closeAddProductModal()">Anuluj</button>
        <button type="submit" name="create_product">➕ Dodaj produkt</button>
      </div>
    </form>
  </div>
</div>


<script>
document.addEventListener("DOMContentLoaded", function() {
  const receipt = document.getElementById('receipt_date');
  const period = document.getElementById('warranty_period');
  const warrantyField = document.getElementById('warranty_date');

  function updateWarrantyDate() {
    if (receipt.value && period.value) {
      const d = new Date(receipt.value);
      d.setFullYear(d.getFullYear() + parseInt(period.value));
      warrantyField.value = d.toISOString().split('T')[0];
    } else {
      warrantyField.value = '';
    }
  }

  if (receipt && period && warrantyField) {
    receipt.addEventListener('change', updateWarrantyDate);
    period.addEventListener('change', updateWarrantyDate);
  }
});
</script>



    <div id="searchContainer" style="margin: 0 0 12px 0; position:relative; max-width:520px;">
      <input type="text" id="productSearch" placeholder="Szukaj po numerze seryjnym..." 
             style="width:100%; padding:6px; border-radius:6px; border:1px solid #ccc;">
      <div id="searchResults" 
           style="background:white; border:1px solid #ccc; border-radius:6px; max-height:240px; overflow-y:auto; display:none; position:absolute; top:38px; left:0; right:0; z-index:1000;"></div>
    </div>
    <!-- 🧭 FILTR (OSOBNA FUNKCJA) -->
    <div id="filterContainer" style="margin: 0 0 18px 0; display:flex; gap:8px; align-items:center; flex-wrap:wrap;">
      <select id="filterField" style="padding:6px; border-radius:6px; border:1px solid #ccc;">
        <option value="">— Wybierz kryterium —</option>
        <option value="name">Nazwa produktu</option>
        <option value="marker">Wyróżnik</option>
      </select>
      <select id="filterValue" style="padding:6px; border-radius:6px; border:1px solid #ccc; min-width:220px;" disabled>
        <option value="">— Wybierz wartość —</option>
      </select>
      <button id="filterClear" type="button" style="padding:6px 10px; border-radius:6px; border:1px solid #ccc; background:#f6f6f6;">Wyczyść filtr</button>
    </div>
    <!-- ...istniejące filtry kategorii i powiązania można zostawić lub usunąć, jeśli niepotrzebne... -->
<table class="admin-table" id="productsTable">
<thead>
  <tr>
    <th>ID</th>
    <th>Nazwa</th>
    <th>Wyróżnik</th>
    <th>Numer seryjny</th>
    <th>Numer zamówienia</th>
    <th>Odbiorca</th>
    <th>Pracownik</th>
    <th>Dodatkowe informacje</th>
  </tr>
</thead>
<tbody>
  <?php foreach ($products as $p): 
      $hasChildren = !empty($children_map[$p['id']]);
      $isChild = !empty($p['parent_id']);
  ?>
<tr id="product-<?= $p['id'] ?>" 
    class="product-row"
    data-id="<?= $p['id'] ?>"
    data-order_id="<?= htmlspecialchars($p['order_id'] ?? '') ?>"
    data-name="<?= htmlspecialchars($p['name'] ?? '') ?>"
    data-marker="<?= htmlspecialchars($p['marker'] ?? '') ?>"
    data-serial_number="<?= htmlspecialchars($p['serial_number'] ?? '') ?>"
    data-order_number="<?= htmlspecialchars($p['order_number'] ?? '') ?>"
    data-order_item_number="<?= htmlspecialchars($p['order_item_number'] ?? '') ?>"
    data-production_date="<?= htmlspecialchars($p['production_date'] ?? '') ?>"
    data-delivery_sent_date="<?= htmlspecialchars($p['delivery_sent_date'] ?? '') ?>"
    data-receipt_date="<?= htmlspecialchars($p['receipt_date'] ?? '') ?>"
    data-warranty_date="<?= htmlspecialchars($p['warranty_date'] ?? '') ?>"
    data-status="<?= htmlspecialchars($p['status'] ?? '') ?>"
    data-description="<?= htmlspecialchars($p['description'] ?? '') ?>"
    data-pdf_path="<?= htmlspecialchars($p['pdf_path'] ?? '') ?>"
    data-soft_path="<?= htmlspecialchars($p['soft_path'] ?? '') ?>"
    data-conformity_declaration_path="<?= htmlspecialchars($p['conformity_declaration_path'] ?? '') ?>"
    data-software_version="<?= htmlspecialchars($p['software_version'] ?? '') ?>"
    data-handover_protocol="<?= htmlspecialchars($p['handover_protocol'] ?? '') ?>"
    data-invoice_number="<?= htmlspecialchars($p['invoice_number'] ?? '') ?>"
    data-parent_id="<?= htmlspecialchars($p['parent_id'] ?? '') ?>"
    data-linked_orders_info="<?= strip_tags($p['linked_orders_info'], '<br><strong>') ?>"
>

  <td><?= $p['id'] ?></td>
  <td><?= htmlspecialchars($p['name'] ?? '') ?></td>
  <td><?= htmlspecialchars($p['marker'] ?? '') ?></td>
  <td><?= htmlspecialchars($p['serial_number'] ?? '') ?></td>
  <td><?= htmlspecialchars($p['order_number'] ?? '') ?></td>
  <td><?= htmlspecialchars($p['recipient_company'] ?? '') ?></td>
  <td><?= htmlspecialchars($p['assigned_user_name'] ?? '') ?></td>
  <td>
    <button type="button" onclick="showProductDetails(this)">Dodatkowe informacje</button>
  </td>
</tr>

<?php if ($hasChildren): foreach ($children_map[$p['id']] as $child): ?>
<tr class="child-row" data-parent="<?= $p['id'] ?>" style="display:none;">
  <td><?= $child['id'] ?></td>
  <td><?= htmlspecialchars($child['name'] ?? '') ?></td>
  <td><?= htmlspecialchars($child['marker'] ?? '') ?></td>
  <td><?= htmlspecialchars($child['serial_number'] ?? '') ?></td>
  <td><?= htmlspecialchars($child['order_number'] ?? '') ?></td>
  <td><?= htmlspecialchars($child['recipient_company'] ?? '') ?></td>
  <td><?= htmlspecialchars($child['assigned_user_name'] ?? '') ?></td>
  <td>
    <button type="button" onclick="showProductDetails(this, <?= $child['id'] ?>)">Dodatkowe informacje</button>
  </td>
</tr>
<?php endforeach; endif; ?>
<?php endforeach; ?>
</tbody>
</table>

<div class="modal" id="modalProductDetails" style="display:none;">
  <div class="modal-content" style="max-width:700px;">
    <span class="modal-close" onclick="closeModalDetails()">&times;</span>
    <h3 style="margin-top:0;">Szczegóły produktu</h3>
    <table style="width:100%;border-collapse:collapse;" id="productDetailsTable"></table>
    <div id="productDetailsActions" style="margin-top:32px; text-align:center;">
      <form id="productUploadForm" method="post" enctype="multipart/form-data" style="display:inline;">
        <input type="hidden" name="product_id" id="modalProductDetailsId">
      </form>
      <br><br>
      <button type="button"
  onclick="openEditProductModal(document.getElementById('modalProductDetailsId').value)"
  style="margin-left:24px; background:var(--admin-accent); color:#fff; border:none; border-radius:8px; padding:10px 28px; font-size:16px; cursor:pointer;">
  Edytuj
</button>


    </div>
  </div>
</div>


</div>
<?php
// tymczasowy debug
// var_dump($edit_product);
?>

<!-- Modal edycji produktu -->
<div id="modalEditProduct" class="modal" style="display:none;">
  <div class="modal-content" style="max-width:800px;">
    <span class="modal-close" onclick="closeEditProductModal()">&times;</span>
    <form method="post" enctype="multipart/form-data" class="admin-form" autocomplete="on">
      <h3>Edytuj produkt</h3>

      <input type="hidden" name="id" value="<?= htmlspecialchars($edit_product['id'] ?? '') ?>">
      <input type="hidden" name="edit_product_id" id="edit_product_id">
      <input type="hidden" name="files_to_delete" id="files_to_delete">

      <table class="form-table">
        <tr><th>Nazwa produktu</th><td><input type="text" name="name" id="edit_name" required></td></tr>
        <tr><th>Wyróżnik</th><td><input type="text" name="marker" id="edit_marker"></td></tr>
        <tr><th>Numer seryjny</th><td><input type="text" name="serial_number" id="edit_serial_number"></td></tr>
        <tr><th>Numer zamówienia</th><td><input type="text" name="order_number" id="edit_order_number"></td></tr>
        <tr><th>Numer zlecenia</th><td><input type="text" name="order_item_number" id="edit_order_item_number"></td></tr>
        <tr><th>Data produkcji</th><td><input type="date" name="production_date" id="edit_production_date"></td></tr>
        <tr><th>Data odbioru</th><td><input type="date" name="receipt_date" id="edit_receipt_date"></td></tr>
        <tr>
          <th>Okres gwarancji</th>
          <td>
            <select name="warranty_period" id="edit_warranty_period">
              <option value="">-- wybierz --</option>
              <option value="2">2 lata</option>
              <option value="5">5 lat</option>
            </select>
          </td>
        </tr>
        <tr><th>Data gwarancji</th><td><input type="date" name="warranty_date" id="edit_warranty_date" readonly></td></tr>
        <tr><th>Numer faktury</th><td><input type="text" name="invoice_number" id="edit_invoice_number"></td></tr>
        <tr><th>Opis</th><td><textarea name="description" id="edit_description" rows="3" style="width:100%;"></textarea></td></tr>

        <!-- Dokumentacja techniczna -->
        <tr>
          <th>Dokumentacja techniczna</th>
          <td>
            <div id="edit_pdf_list"></div>
            <input type="file" name="pdf_path[]" multiple accept=".pdf,.jpg,.jpeg,.png">
          </td>
        </tr>

        <!-- Pliki konfiguracyjne -->
        <tr>
          <th>Pliki konfiguracyjne</th>
          <td>
            <div id="edit_soft_list"></div>
            <input type="file" name="soft_path[]" multiple>
          </td>
        </tr>

        <!-- Deklaracja zgodności -->
        <tr>
          <th>Deklaracja zgodności</th>
          <td>
            <div id="edit_conformity_list"></div>
            <input type="file" name="conformity_declaration_path[]" multiple>
          </td>
        </tr>

        <!-- Protokół zdawczo-odbiorczy -->
        <tr>
          <th>Protokół zdawczo-odbiorczy</th>
          <td>
            <div id="edit_protocol_list"></div>
            <input type="file" name="handover_protocol[]" multiple accept=".pdf">
          </td>
        </tr>

        <tr><th>Wersja oprogramowania</th><td><input type="text" name="software_version" id="edit_software_version"></td></tr>

        <input type="hidden" name="files_to_delete" id="files_to_delete">

<table>
  <tr>
    <th>Powiązane zamówienia</th>
    <td>
      <select name="linked_orders[]" id="edit_linked_orders" multiple style="width:100%;height:120px;">
        <?php
        $orders = $mysqli->query("SELECT id, order_name, order_item_number FROM orders ORDER BY order_name");
        while ($o = $orders->fetch_assoc()) {
          echo "<option value='{$o['id']}'>" . htmlspecialchars($o['order_name']) . " ({$o['order_item_number']})</option>";
        }
        ?>
      </select>
      <small>Przytrzymaj Ctrl, aby zaznaczyć wiele</small>
    </td>
  </tr>
</table>


      <div style="margin-top:16px; text-align:right;">
        <button type="button" onclick="closeEditProductModal()">Anuluj</button>
        <button type="button" id="deleteProductBtn" class="hold-delete-btn">
          🗑 Usuń produkt
          <div class="hold-progress"></div>
        </button>
        <button type="submit" name="update_product">💾 Zapisz zmiany</button>
      </div>
    </form>
  </div>
</div>

</main>
<!-- Menu kontekstowe dla produktu -->
<div id="productContextMenu" style="position:absolute; display:none; z-index:9999; background:white; border:1px solid #ccc; border-radius:6px; box-shadow:0 2px 6px rgba(0,0,0,0.2);">
  <button onclick="editSelectedProduct()" style="display:block; width:100%; padding:6px 12px; border:none; background:none; text-align:left;">✏️ Edytuj</button>
  <button onclick="deleteSelectedProduct()" style="display:block; width:100%; padding:6px 12px; border:none; background:none; text-align:left;">🗑️ Usuń</button>
</div>
<script>
let selectedProductId = null;

document.addEventListener("contextmenu", function(e) {
  const row = e.target.closest(".product-row");
  if (!row) return;

  e.preventDefault();
  selectedProductId = row.dataset.id;

  const menu = document.getElementById("productContextMenu");
  menu.style.top = e.pageY + "px";
  menu.style.left = e.pageX + "px";
  menu.style.display = "block";
});

document.addEventListener("click", function(e) {
  const menu = document.getElementById("productContextMenu");
  if (!e.target.closest("#productContextMenu")) {
    menu.style.display = "none";
  }
});

function editSelectedProduct() {
  const row = document.getElementById("product-" + selectedProductId);
  if (!row) return;

  // Wypełnij pola formularza edycji
  document.getElementById("edit_product_id").value = row.dataset.id;
  document.getElementById("edit_name").value = row.dataset.name || '';
  document.getElementById("edit_marker").value = row.dataset.marker || '';
  document.getElementById("edit_serial_number").value = row.dataset.serial_number || '';
  document.getElementById("edit_order_number").value = row.dataset.order_number || '';
  document.getElementById("edit_order_item_number").value = row.dataset.order_item_number || '';
  document.getElementById("edit_production_date").value = row.dataset.production_date || '';
  document.getElementById("edit_receipt_date").value = row.dataset.receipt_date || '';
  document.getElementById("edit_warranty_date").value = row.dataset.warranty_date || '';
  document.getElementById("edit_invoice_number").value = row.dataset.invoice_number || '';
  document.getElementById("edit_description").value = row.dataset.description || '';
  document.getElementById("edit_software_version").value = row.dataset.software_version || '';

  // Wybierz okres gwarancji na podstawie różnicy lat
  const receipt = row.dataset.receipt_date;
  const warranty = row.dataset.warranty_date;
  let period = '';
  if (receipt && warranty) {
    try {
      const r = new Date(receipt);
      const w = new Date(warranty);
      const diff = w.getFullYear() - r.getFullYear();
      period = diff.toString();
    } catch (e) {}
  }
  document.getElementById("edit_warranty_period").value = period;

  // Wyczyść listy plików (można rozbudować o podgląd istniejących)
  document.getElementById("edit_pdf_list").innerHTML = '';
  document.getElementById("edit_soft_list").innerHTML = '';
  document.getElementById("edit_protocol_list").innerHTML = '';

  // Zaznacz powiązane zamówienia
  const linked = (row.dataset.linked_orders_info || '').split(',').map(x => x.trim()).filter(x => x);
  const select = document.getElementById("edit_linked_orders");
  for (let i = 0; i < select.options.length; i++) {
    select.options[i].selected = linked.includes(select.options[i].textContent);
  }

  // Pokaż modal
  document.getElementById("modalEditProduct").style.display = "block";
  document.body.style.overflow = "hidden";
}

function closeEditProductModal() {
  document.getElementById("modalEditProduct").style.display = "none";
  document.body.style.overflow = "";
}

// ======================= USUWANIE PRODUKTU =======================
function deleteSelectedProduct() {
  if (!confirm("Czy na pewno chcesz usunąć produkt ID: " + selectedProductId + "?")) return;

  fetch("products.php", {
    method: "POST",
    headers: { "Content-Type": "application/x-www-form-urlencoded" },
    body: new URLSearchParams({
      delete_product_ajax: "1",
      id: selectedProductId
    })
  })
  .then(res => res.json())
  .then(data => {
    if (data.success) {
      const productRow = document.getElementById("product-" + selectedProductId);
      if (productRow) productRow.remove();
      alert("🗑️ Produkt został usunięty.");
    } else {
      alert("❌ Błąd: " + (data.message || "Nieznany błąd."));
    }
  })
  .catch(err => {
    console.error("❌ Błąd AJAX:", err);
    alert("❌ Wystąpił błąd podczas usuwania produktu.");
  });
}



// ======================= ZAPIS EDYCJI PRODUKTU (Z USUWANIEM PLIKÓW) =======================
document.addEventListener("DOMContentLoaded", () => {
  const editForm = document.querySelector("#modalEditProduct form");
  if (!editForm) return;

  editForm.addEventListener("submit", function (e) {
    e.preventDefault();

    const form = e.target;
    const formData = new FormData(form);

    fetch("products.php", {
      method: "POST",
      body: formData
    })
    .then(res => res.text())
    .then(text => {
      console.log("Odpowiedź serwera:", text);

      try {
        const data = JSON.parse(text);
        if (data.success) {
          alert("✅ Zmiany zapisane pomyślnie.");
          closeEditProductModal();
          location.reload();
        } else {
          alert("❌ Błąd zapisu: " + (data.message || "Nieznany błąd."));
        }
      } catch (e) {
        console.error("Niepoprawny JSON z serwera:", text);
        alert("⚠️ Błąd odpowiedzi z serwera (sprawdź konsolę).");
      }
    })
    .catch(err => {
      console.error("❌ Błąd sieci lub fetch:", err);
      alert("⚠️ Nie udało się zapisać zmian.");
    });
  });
});

</script>

<script>
function toggleChildren(btn, pid) {
    const open = btn.textContent === '▼';
    btn.textContent = open ? '▶' : '▼';
    document.querySelectorAll('.child-row[data-parent="'+pid+'"]').forEach(function(row){
        row.style.display = open ? 'none' : '';
    });
}

// --- FILTRY I WYSZUKIWARKA JAK W MAP.PHP ---
document.addEventListener('DOMContentLoaded', function() {
  // Pobierz dane z tabeli do JS
  var rows = Array.from(document.querySelectorAll('.product-row')).map(function(tr) {
    return {
      tr: tr,
      id: tr.dataset.id,
      name: tr.dataset.name || '',
      marker: tr.dataset.marker || '',
      company_name: tr.dataset.company_name || '',
      serial_number: tr.dataset.serial_number || ''
    };
  });


  var searchInput = document.getElementById('productSearch');
  var resultsDiv  = document.getElementById('searchResults');
  var filterField = document.getElementById('filterField');
  var filterValue = document.getElementById('filterValue');
  var filterClear = document.getElementById('filterClear');

  function setVisibilityByPredicate(predicate) {
    rows.forEach(function(r) {
      r.tr.style.display = predicate(r) ? '' : 'none';
      // Ukryj dzieci jeśli rodzic ukryty
      if (r.tr.style.display === 'none') {
        var pid = r.id;
        document.querySelectorAll('.child-row[data-parent="'+pid+'"]').forEach(function(row){
          row.style.display = 'none';
        });
      }
    });
  }

  function showAllRows() { setVisibilityByPredicate(() => true); }

  function applyFilterIfNoSearch() {
    if (searchInput.value.trim()) return;
    const field = filterField.value;
    const value = filterValue.value;
    if (!field || !value) { showAllRows(); return; }
    setVisibilityByPredicate(r => (r[field] || '-') === value);
  }

  searchInput.addEventListener('input', function() {
    var q = (this.value || '').toLowerCase();
    resultsDiv.innerHTML = '';

    if (!q) {
      resultsDiv.style.display = 'none';
      applyFilterIfNoSearch();
      return;
    }

    // Dopasowania po fragmencie numeru seryjnego
    var matches = rows.filter(r => ((r.serial_number || '').toString().toLowerCase().includes(q)) );

    // usuń duplikaty po numerze seryjnym
    var uniqueMatches = [...new Map(matches.map(r => [r.serial_number, r])).values()];

    // pokaż tylko dopasowane wiersze
    setVisibilityByPredicate(r => ((r.serial_number || '').toString().toLowerCase().includes(q)) );


    if (uniqueMatches.length === 0) { resultsDiv.style.display = 'none'; return; }

    resultsDiv.style.display = 'block';
    uniqueMatches.forEach(function(r) {
      var item = document.createElement('div');
      item.style.padding = '6px';
      item.style.cursor = 'pointer';
      item.style.borderBottom = '1px solid #eee';
      item.style.color = 'black';
      item.innerHTML = `<strong>${r.serial_number || '-'}</strong> | ${r.name || '-'} (${r.marker || '-'})`;
      item.onclick = function() {
        // Scroll do wiersza i podświetl
        r.tr.scrollIntoView({behavior:'smooth', block:'center'});
        r.tr.style.background = '#ffe';
        setTimeout(()=>{ r.tr.style.background = ''; }, 1200);
        resultsDiv.style.display = 'none';
        searchInput.value = r.serial_number || '';
      };
      resultsDiv.appendChild(item);
    });
  });

  // ESC czyści wyszukiwarkę i przywraca filtr/pełny widok
  searchInput.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') { this.value = ''; resultsDiv.style.display = 'none'; applyFilterIfNoSearch(); }
  });

  function populateFilterValues(field) {
    filterValue.innerHTML = '<option value="">— Wybierz wartość —</option>';
    if (!field) { filterValue.disabled = true; return; }
    var set = new Set();
    rows.forEach(r => { if (r[field] && r[field] !== '-') set.add(r[field]); });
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
    if (!searchInput.value.trim()) showAllRows();
  });

  // Start: pokaż wszystko
  showAllRows();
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
<script>
// ====== MODAL SZCZEGÓŁÓW PRODUKTU ======
function showProductDetails(el) {
  const row = el.closest("tr");
  const data = row.dataset;

  const fields = [
    { label: "ID produktu", value: data.id },
    { label: "ID zamówienia", value: data.order_id },
    { label: "Nazwa produktu", value: data.name },
    { label: "Wyróżnik", value: data.marker },
    { label: "Numer seryjny", value: data.serial_number },
    { label: "Numer zamówienia", value: data.order_number },
    { label: "Numer zlecenia", value: data.order_item_number },
    { label: "Data produkcji", value: data.production_date },
    { label: "Data wysyłki / dostawy", value: data.delivery_sent_date },
    { label: "Data odbioru", value: data.receipt_date },
    { label: "Data gwarancji", value: data.warranty_date },
    { label: "Status produktu", value: data.status },
    { label: "Opis", value: data.description },
    { label: "Dokumentacja techniczna", value: (data.pdf_path || '').split('|').filter(f => f).map(f => `<a href="${f}" target="_blank">${f.split('/').pop()}</a>`).join('<br>') },
    { label: "Pliki konfiguracyjne", value: (data.soft_path || '').split('|').filter(f => f).map(f => `<a href="${f}" target="_blank">${f.split('/').pop()}</a>`).join('<br>') },
    { label: "Wersja oprogramowania", value: data.software_version },
    { label: "Deklaracja zgodności", value: (data.conformity_declaration_path || '').split('|').filter(f => f).map(f => `<a href="${f}" target="_blank">${f.split('/').pop()}</a>`).join('<br>') },
    { label: "Protokół zdawczo-odbiorczy", value: (data.handover_protocol || '').split('|').filter(f => f).map(f => `<a href="${f}" target="_blank">${f.split('/').pop()}</a>`).join('<br>') },
    { label: "Numer faktury", value: data.invoice_number },
    { label: "Produkt nadrzędny (ID)", value: data.parent_id },
    { label: "Powiązane zamówienia", value: data.linked_orders_info }
  ];

  let html = "";
  fields.forEach(f => {
    html += `<tr><th style="text-align:left;padding:6px 8px;width:200px;">${f.label}</th><td style="padding:6px 8px;">${f.value || ''}</td></tr>`;
  });

  document.getElementById("productDetailsTable").innerHTML = html;
  document.getElementById("modalProductDetailsId").value = data.id;
  document.getElementById("modalProductDetails").style.display = "block";
}

function closeModalDetails() {
  document.getElementById('modalProductDetails').style.display = 'none';
}

// ====== MODAL DODAWANIA PRODUKTU ======
function updateSerial(marker) {
  if (!marker) return;
  fetch("?get_next_serial=1&marker=" + encodeURIComponent(marker))
    .then(res => res.text())
    .then(serial => {
      document.getElementById("serial_number").value = serial;
    });
}

function openAddProductModal() {
  document.getElementById("modalAddProduct").style.display = "block";
  const marker = document.getElementById("marker_select").value || document.getElementById("marker_input").value;
  if (marker) updateSerial(marker);
}

function closeAddProductModal() {
  document.getElementById("modalAddProduct").style.display = "none";
  document.body.style.overflow = "";
}

// ====== SYSTEM PODGLĄDU I USUWANIA PLIKÓW ======
let filesToDelete = [];

function renderFileList(containerId, files, fieldName) {
  const container = document.getElementById(containerId);
  container.innerHTML = '';
  if (!files) return;

  files.split('|').filter(f => f).forEach(path => {
    const filename = path.split('/').pop();
    const html = `
      <div class="file-item" data-file="${path}">
        <a href="${path}" target="_blank">${filename}</a>
        <span class="file-remove" onclick="markFileForRemoval(this, '${fieldName}')">✖</span>
      </div>
    `;
    container.insertAdjacentHTML('beforeend', html);
  });
}

function markFileForRemoval(el, category) {
    const fileItem = el.closest('.file-item');
    const fileName = fileItem.dataset.file;
    
    if (!confirm(`Czy na pewno chcesz usunąć plik "${fileName.split('/').pop()}"?`)) {
        return;
    }

    if (fileItem.classList.contains('removed')) {
        fileItem.classList.remove('removed');
        filesToDelete = filesToDelete.filter(f => f.file !== fileName);
    } else {
        fileItem.classList.add('removed');
        filesToDelete.push({
            file: fileName,
            category: category
        });
    }

    document.getElementById('files_to_delete').value = JSON.stringify(filesToDelete);
    console.log("Zaktualizowana lista plików do usunięcia:", filesToDelete);
}

// ====== MODAL EDYCJI PRODUKTU ======
function openEditProductModal(id) {
  const row = document.querySelector(`.product-row[data-id="${id}"]`);
  if (!row) return console.warn("Nie znaleziono wiersza produktu dla ID:", id);

  document.getElementById('edit_product_id').value = id;
  document.getElementById('edit_name').value = row.dataset.name || '';
  document.getElementById('edit_marker').value = row.dataset.marker || '';
  document.getElementById('edit_serial_number').value = row.dataset.serial_number || '';
  document.getElementById('edit_order_number').value = row.dataset.order_number || '';
  document.getElementById('edit_order_item_number').value = row.dataset.order_item_number || '';
  document.getElementById('edit_production_date').value = row.dataset.production_date || '';
  document.getElementById('edit_receipt_date').value = row.dataset.receipt_date || '';
  document.getElementById('edit_invoice_number').value = row.dataset.invoice_number || '';
  document.getElementById('edit_description').value = row.dataset.description || '';
  document.getElementById('edit_software_version').value = row.dataset.software_version || '';
  document.getElementById('edit_warranty_date').value = row.dataset.warranty_date || '';

  const receiptDate = row.dataset.receipt_date;
  const warrantyDate = row.dataset.warranty_date;
  if (receiptDate && warrantyDate) {
    const r = new Date(receiptDate);
    const w = new Date(warrantyDate);
    const years = w.getFullYear() - r.getFullYear();
    document.getElementById('edit_warranty_period').value = years;
  } else {
    document.getElementById('edit_warranty_period').value = '';
  }

  renderFileList('edit_pdf_list', row.dataset.pdf_path, 'pdf_path');
  renderFileList('edit_soft_list', row.dataset.soft_path, 'soft_path');
  renderFileList('edit_conformity_list', row.dataset.conformity_declaration_path, 'conformity_declaration_path');
  renderFileList('edit_protocol_list', row.dataset.handover_protocol, 'handover_protocol');

  // Powiązane zamówienia: automatycznie zaznacz na podstawie bazy
  const select = document.getElementById("edit_linked_orders");
  const linkedOrders = productOrderLinks[id] || [];
  for (let i = 0; i < select.options.length; i++) {
    select.options[i].selected = linkedOrders.includes(parseInt(select.options[i].value));
  }

  const deleteBtn = document.getElementById('deleteProductBtn');
  if (deleteBtn) deleteBtn.dataset.productId = id || '';

  document.getElementById('modalEditProduct').style.display = 'block';

  const receipt = document.getElementById('edit_receipt_date');
  const period = document.getElementById('edit_warranty_period');
  const warrantyField = document.getElementById('edit_warranty_date');

  function updateWarrantyDate() {
    if (receipt.value && period.value) {
      const d = new Date(receipt.value);
      d.setFullYear(d.getFullYear() + parseInt(period.value));
      warrantyField.value = d.toISOString().split('T')[0];
    } else warrantyField.value = '';
  }

  if (receipt && period && warrantyField) {
    receipt.removeEventListener('change', updateWarrantyDate);
    period.removeEventListener('change', updateWarrantyDate);
    receipt.addEventListener('change', updateWarrantyDate);
    period.addEventListener('change', updateWarrantyDate);
  }
}

function closeEditProductModal() {
  document.getElementById('modalEditProduct').style.display = 'none';
}
</script>


<script>
document.addEventListener("DOMContentLoaded", function() {
  const form = document.getElementById("productForm");
  const markerSelect = document.getElementById("marker_select");
  const markerInput = document.getElementById("marker_input");
  const serialField = document.getElementById("serial_number");

  if (!form) {
    console.warn("❗ Nie znaleziono formularza #productForm — sprawdź ID w HTML");
    return;
  }

  function updateSerial(marker) {
    if (!marker) return;
    fetch("?get_next_serial=1&marker=" + encodeURIComponent(marker))
      .then(res => res.text())
      .then(serial => serialField.value = serial)
      .catch(err => console.error("❌ Błąd podczas pobierania numeru:", err));
  }

  if (markerSelect) {
    markerSelect.addEventListener("change", function() {
      if (this.value) updateSerial(this.value);
    });
  }

  if (markerInput) {
    markerInput.addEventListener("blur", function() {
      const val = this.value.trim();
      if (val) updateSerial(val);
    });
  }

  form.addEventListener("submit", async function(e) {
    e.preventDefault();

    const serial = serialField.value.trim();
    const marker = markerSelect?.value || markerInput?.value.trim();

    if (!marker) {
      alert("⚠️ Wybierz lub wpisz wyróżnik przed dodaniem produktu.");
      return;
    }

    if (!serial) {
      alert("⚠️ Brak numeru seryjnego – wybierz lub wpisz wyróżnik, by go wygenerować.");
      return;
    }

    const fd = new FormData();
    fd.append("check_serial", "1");
    fd.append("serial", serial);
    fd.append("marker", marker);

    try {
      const res = await fetch(window.location.href, {
        method: "POST",
        body: fd
      });

      const data = await res.json();

      if (data.serial_taken) {
        alert("❌ Numer seryjny już istnieje w bazie!");
      } else {
        // Dodaj ukryte pole, żeby PHP odczytał create_product
        if (!form.querySelector('input[name="create_product"]')) {
          const hidden = document.createElement('input');
          hidden.type = 'hidden';
          hidden.name = 'create_product';
          hidden.value = '1';
          form.appendChild(hidden);
        }

        console.log("🚀 Wysyłam formularz do PHP");
        form.submit();
      }
    } catch (err) {
      console.error("❌ Błąd fetch:", err);
    }
  });
});
</script>


<script>
document.addEventListener("DOMContentLoaded", function() {
  const popup = document.getElementById("popupError");
  if (popup) {
    setTimeout(() => {
      popup.style.opacity = "0";
      setTimeout(() => popup.remove(), 500); // usuń po zniknięciu
    }, 5000); // znika po 5 sek
  }
});
</script>

<?php if (!empty($highlightProducts)): ?>
<script>
document.addEventListener("DOMContentLoaded", function() {
  const ids = <?= json_encode($highlightProducts) ?>;
  ids.forEach(function(pid) {
    const row = document.getElementById("product-" + pid);
    if (row) {
      row.classList.add("highlight-product");
      // przewiń do pierwszego podświetlonego
      row.scrollIntoView({behavior: "smooth", block: "center"});
    }
  });
});
</script>
<?php endif; ?>

<script>
document.addEventListener("DOMContentLoaded", function() {
  const addMarkerBtn = document.getElementById("addMarkerBtn");
  const markerInputRow = document.getElementById("markerInputRow");
  const markerInput = document.getElementById("marker_input");
  const markerSelect = document.getElementById("marker_select");

  addMarkerBtn.addEventListener("click", function() {
    // pokaż/ukryj wiersz z inputem
    if (markerInputRow.style.display === "none") {
      markerInputRow.style.display = "table-row";
      markerInput.focus();
      markerSelect.value = ""; // wyczyść select
    } else {
      markerInputRow.style.display = "none";
      markerInput.value = ""; // wyczyść input
    }
  });

  // jeśli użytkownik wybierze coś z listy, chowamy input
  markerSelect.addEventListener("change", function() {
    if (this.value) {
      markerInputRow.style.display = "none";
      markerInput.value = "";
    }
  });
});
</script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  const deleteBtn = document.getElementById('deleteProductBtn');
  if (!deleteBtn) return;

  let holdTimeout, progressInterval;

  deleteBtn.addEventListener('mousedown', () => {
    const progress = deleteBtn.querySelector('.hold-progress');
    let width = 0;
    progress.style.width = '0%';
    progressInterval = setInterval(() => {
      width += 2;
      progress.style.width = width + '%';
      if (width >= 100) clearInterval(progressInterval);
    }, 60);

    holdTimeout = setTimeout(() => {
      clearInterval(progressInterval);
      const productId = deleteBtn.dataset.productId;
      if (!productId) {
        alert('Brak ID produktu.');
        return;
      }

      if (!confirm('Czy na pewno chcesz usunąć ten produkt?')) return;

      const formData = new FormData();
      formData.append('delete_product', true);
      formData.append('id', productId);

      fetch('', { method: 'POST', body: formData })
        .then(res => res.text())
        .then(txt => {
          if (txt.trim() === 'OK') {
            alert('Produkt został usunięty.');
            location.reload();
          } else {
            alert('Błąd: ' + txt);
          }
        })
        .catch(err => alert('Błąd: ' + err));
    }, 3000);
  });

  deleteBtn.addEventListener('mouseup', () => {
    clearTimeout(holdTimeout);
    clearInterval(progressInterval);
    deleteBtn.querySelector('.hold-progress').style.width = '0%';
  });
});
</script>


</html>