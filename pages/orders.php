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
// Dodanie klienta/odbiorcy
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_client'])) {
  $client_name = trim($_POST['client_name']);
  $company_name = trim($_POST['company_name']);
  $email = trim($_POST['client_email']);
  $phone = trim($_POST['client_phone']);
  $address = trim($_POST['client_address']);
  $nip = trim($_POST['client_nip']);
  $type = $_POST['client_type'];

  if ($client_name && $company_name) {
    $stmt = $mysqli->prepare("INSERT INTO clients (name, company_name, email, phone, address, nip, type, active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
    $stmt->bind_param("sssssss", $client_name, $company_name, $email, $phone, $address, $nip, $type);
    $stmt->execute();
    $stmt->close();
    header("Location: orders.php?client_added=1");
    exit;
  }
}

function validateDate($date, $format = 'Y-m-d') {
  $d = DateTime::createFromFormat($format, $date);
  return $d && $d->format($format) === $date;
}

// ====== USUWANIE ZAMÓWIENIA ======
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_order'])) {
    error_log("Usuwanie zamówienia wywołane: " . print_r($_POST, true)); // debug log

    $order_id = intval($_POST['id'] ?? 0);

    if ($order_id > 0) {
        // Usuń powiązane produkty (jeśli istnieją)
        $delProducts = $mysqli->query("DELETE FROM eta_products WHERE order_id = $order_id");
        error_log("Usunięto produkty: " . ($delProducts ? 'OK' : $mysqli->error));

// Usuń marker(y) połączone z tym zamówieniem lub jego produktami
$delMarker = $mysqli->query("
    DELETE FROM map_markers
    WHERE linked_order_id = $order_id
       OR linked_product_id IN (SELECT id FROM eta_products WHERE order_id = $order_id)
");
error_log("Usunięto marker(y) powiązane z zamówieniem $order_id: " . ($delMarker ? 'OK' : $mysqli->error));

        // Usuń samo zamówienie
        $stmt = $mysqli->prepare("DELETE FROM orders WHERE id = ?");
        if (!$stmt) {
            error_log("Błąd prepare: " . $mysqli->error);
            http_response_code(500);
            echo "Błąd SQL: " . $mysqli->error;
            exit;
        }

        $stmt->bind_param("i", $order_id);
        $ok = $stmt->execute();

        if ($ok) {
            error_log("Zamówienie $order_id usunięte wraz z powiązanymi produktami i markerami.");
            echo "OK";
        } else {
            error_log("Błąd wykonania: " . $stmt->error);
            http_response_code(500);
            echo "Błąd podczas usuwania zamówienia: " . $stmt->error;
        }

        $stmt->close();
        exit;
    } else {
        http_response_code(400);
        echo "Nieprawidłowe ID zamówienia.";
        exit;
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['handover_protocol_file'])) {
    $order_id = intval($_POST['order_id'] ?? 0);

    if ($order_id > 0) {
        $file = $_FILES['handover_protocol_file'];

        if ($file['error'] === 0 && is_uploaded_file($file['tmp_name'])) {
            $res = $mysqli->query("SELECT order_name FROM orders WHERE id = $order_id LIMIT 1");
            $row = $res->fetch_assoc();
            $order_name = $row['order_name'] ?? 'zamowienie';

            $safeOrderName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $order_name);
            $base_dir = '../uploads/' . $safeOrderName;
            $product_dir = $base_dir . '/';
            if (!is_dir($product_dir)) mkdir($product_dir, 0777, true);

            $origName = pathinfo($file['name'], PATHINFO_FILENAME);
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if ($ext === 'pdf') {
                $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $origName);
                $filePath = $product_dir . $safeName . '.' . $ext;

                // Ścieżka względna względem root domeny
                $relativePath = '/dashboardeta/uploads/' . $safeOrderName . '/' . $safeName . '.' . $ext;

                if (move_uploaded_file($file['tmp_name'], $filePath)) {
                    $stmt = $mysqli->prepare("UPDATE orders SET handover_protocol = ?, last_update = NOW() WHERE id = ?");
                    $stmt->bind_param("si", $relativePath, $order_id);
                    $stmt->execute();
                    $stmt->close();

                    header("Location: orders.php?handover_uploaded=1");
                    exit;
                } else {
                    error_log("Błąd przesyłania pliku: $filePath");
                }
            }
        }
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['edit_handover_protocol_file'])) {
    $order_id = intval($_POST['edit_order_id'] ?? 0);

    if ($order_id > 0) {
        $file = $_FILES['edit_handover_protocol_file'];

        if ($file['error'] === 0 && is_uploaded_file($file['tmp_name'])) {
            $res = $mysqli->query("SELECT order_name FROM orders WHERE id = $order_id LIMIT 1");
            $row = $res->fetch_assoc();
            $order_name = $row['order_name'] ?? 'zamowienie';

            $safeOrderName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $order_name);
            $base_dir = '../uploads/' . $safeOrderName;
            $product_dir = $base_dir . '/';
            if (!is_dir($product_dir)) mkdir($product_dir, 0777, true);

            $origName = pathinfo($file['name'], PATHINFO_FILENAME);
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if ($ext === 'pdf') {
                $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $origName);
                $filePath = $product_dir . $safeName . '.' . $ext;
                $relativePath = '/dashboardeta/uploads/' . $safeOrderName . '/' . $safeName . '.' . $ext;

                if (move_uploaded_file($file['tmp_name'], $filePath)) {
                    $stmt = $mysqli->prepare("UPDATE orders SET handover_protocol = ?, last_update = NOW() WHERE id = ?");
                    $stmt->bind_param("si", $relativePath, $order_id);
                    $stmt->execute();
                    $stmt->close();

                    echo "<script>document.addEventListener('DOMContentLoaded', function(){ showAlert('✅ Protokół przekazania został przesłany pomyślnie!'); });</script>";
                } else {
                    error_log("Błąd przesyłania pliku (edycja): $filePath");
                }
            }
        }
    }
}


// Przesyłanie deklaracji typu (z modalu głównego)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['declaration_type'])) {
    $order_id = intval($_POST['order_id'] ?? 0);

    if ($order_id > 0) {
        foreach ($_FILES['declaration_type']['tmp_name'] as $index => $tmpName) {
            if (is_uploaded_file($tmpName) && $_FILES['declaration_type']['error'][$index] === 0) {
                $res = $mysqli->query("SELECT order_name, declaration_type FROM orders WHERE id = $order_id LIMIT 1");
                $row = $res->fetch_assoc();
                $order_name = $row['order_name'] ?? 'zamowienie';
                $existingFiles = $row['declaration_type'] ? explode('|', $row['declaration_type']) : [];

                $safeFolderName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $order_name);
                $base_dir = __DIR__ . '/../uploads/' . $safeFolderName; // rzeczywista ścieżka do zapisu
                if (!is_dir($base_dir)) mkdir($base_dir, 0777, true);

                $origName = pathinfo($_FILES['declaration_type']['name'][$index], PATHINFO_FILENAME);
                $ext = strtolower(pathinfo($_FILES['declaration_type']['name'][$index], PATHINFO_EXTENSION));

                if ($ext === 'pdf') {
                    $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $origName);
                    $filePath = $base_dir . '/' . $safeName . '.' . $ext;
                    $webPath = '/dashboardeta/uploads/' . $safeFolderName . '/' . $safeName . '.' . $ext; // ścieżka do linku w HTML

                    if (move_uploaded_file($tmpName, $filePath)) {
                        $existingFiles[] = $webPath;
                        $allFiles = implode('|', $existingFiles);

                        $stmt = $mysqli->prepare("UPDATE orders SET declaration_type = ?, last_update = NOW() WHERE id = ?");
                        $stmt->bind_param("si", $allFiles, $order_id);
                        $stmt->execute();
                        $stmt->close();
                    } else {
                        error_log("Nie udało się przesłać deklaracji typu dla zamówienia $order_id: move_uploaded_file error");
                    }
                }
            }
        }

        echo "<script>document.addEventListener('DOMContentLoaded', function(){ showAlert('📄 Deklaracje typu przesłane pomyślnie.'); });</script>";
    }
}

// Deklaracje typu (edycja)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['edit_declaration_type'])) {
    $order_id = intval($_POST['edit_order_id'] ?? 0);

    if ($order_id > 0) {
        foreach ($_FILES['edit_declaration_type']['tmp_name'] as $index => $tmpName) {
            if (is_uploaded_file($tmpName) && $_FILES['edit_declaration_type']['error'][$index] === 0) {
                $res = $mysqli->query("SELECT order_name, declaration_type FROM orders WHERE id = $order_id LIMIT 1");
                $row = $res->fetch_assoc();
                $order_name = $row['order_name'] ?? 'zamowienie';
                $existingFiles = $row['declaration_type'] ? explode('|', $row['declaration_type']) : [];

                $safeFolderName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $order_name);
                $base_dir = __DIR__ . '/../uploads/' . $safeFolderName;
                if (!is_dir($base_dir)) mkdir($base_dir, 0777, true);

                $origName = pathinfo($_FILES['edit_declaration_type']['name'][$index], PATHINFO_FILENAME);
                $ext = strtolower(pathinfo($_FILES['edit_declaration_type']['name'][$index], PATHINFO_EXTENSION));

                if ($ext === 'pdf') {
                    $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $origName);
                    $filePath = $base_dir . '/' . $safeName . '.' . $ext;
                    $webPath = '/dashboardeta/uploads/' . $safeFolderName . '/' . $safeName . '.' . $ext;

                    if (move_uploaded_file($tmpName, $filePath)) {
                        $existingFiles[] = $webPath;
                        $allFiles = implode('|', $existingFiles);

                        $stmt = $mysqli->prepare("UPDATE orders SET declaration_type = ?, last_update = NOW() WHERE id = ?");
                        $stmt->bind_param("si", $allFiles, $order_id);
                        $stmt->execute();
                        $stmt->close();
                    } else {
                        error_log("Nie udało się przesłać deklaracji typu (edycja) dla zamówienia $order_id");
                    }
                }
            }
        }

        echo "<script>document.addEventListener('DOMContentLoaded', function(){ showAlert('✅ Deklaracje typu zostały przesłane pomyślnie!'); });</script>";
    }
}


// Dodanie zamówienia i produktu
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_order'])) {
  $order_name = $_POST['order_name'] ?? '';
  $client_id = intval($_POST['client_id'] ?? 0);
  $recipient_id = !empty($_POST['recipient_id']) ? intval($_POST['recipient_id']) : null;
  $status_id = 1;
  $total_items = intval($_POST['total_items'] ?? 1);
  $notes = $_POST['notes'] ?? '';
  $marker_x = is_numeric($_POST['marker_x'] ?? null) ? floatval($_POST['marker_x']) : null;
  $marker_y = is_numeric($_POST['marker_y'] ?? null) ? floatval($_POST['marker_y']) : null;
  $order_number = $_POST['order_number'] ?? '';
  $order_code = $_POST['order_code'] ?? '';
  $order_item_number = $_POST['order_item_number'] ?? '';

  // Daty
  $production_date = validateDate($_POST['production_date'] ?? '') ? $_POST['production_date'] : null;
  $receipt_date = validateDate($_POST['receipt_date'] ?? '') ? $_POST['receipt_date'] : null;

  $warranty_date = $_POST['warranty_date'] ?? null;
  if ($warranty_date) {
    // Jeśli wpisano sam rok (np. 2025), dodaj "-01-01"
    if (preg_match('/^\d{4}$/', $warranty_date)) {
      $warranty_date .= '-01-01';
    } 
    // Jeśli nie jest poprawną datą, ustaw na null
    elseif (!validateDate($warranty_date)) {
      $warranty_date = null;
    }
  }

  // Wymuś null zamiast pustego stringa (ważne dla MySQL)
  if ($warranty_date === '' || !$warranty_date) $warranty_date = null;
  if ($receipt_date === '' || !$receipt_date) $receipt_date = null;
  if ($production_date === '' || !$production_date) $production_date = null;




  $invoice_number = $_POST['invoice_number'] ?? '';
  $order_date = validateDate($_POST['order_date'] ?? '') ? $_POST['order_date'] : date('Y-m-d');
  $extended_warranty = intval($_POST['extended_warranty'] ?? 0);
  $software_version = $_POST['software_version'] ?? '';
  $line_number = $_POST['line_number'] ?? '';
  $kilometer = is_numeric($_POST['kilometer'] ?? null) ? floatval($_POST['kilometer']) : null;
  $user_id = intval($_SESSION['user_id'] ?? 0);



  $parent_id = null;
if (!empty($_POST['parent_product_id'])) {
    $parent_order_number = $_POST['parent_product_id'];
    $stmt = $mysqli->prepare("SELECT id FROM eta_products WHERE order_number = ? LIMIT 1");
    $stmt->bind_param("s", $parent_order_number);
    $stmt->execute();
    $stmt->bind_result($pid);
    if ($stmt->fetch()) {
        $parent_id = $pid;
    }
    $stmt->close();
}


// Obsługa uploadu dokumentacji technicznej (pdf_path)
$pdf_paths_array = [];
$soft_paths_array = [];
$handover_protocol_array = [];

// Tworzenie unikalnego folderu dla zamówienia (na podstawie nazwy zamówienia)
$folder_base = !empty($order_name) ? $order_name : 'zamowienie';
$base_dir = '../uploads/' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $folder_base);
$product_dir = $base_dir . '/';
$suffix = 0;
while (is_dir($product_dir)) {
    $product_dir = $base_dir . '_' . $suffix . '/';
    $suffix++;
}
mkdir($product_dir, 0777, true);


    // Dokumentacja techniczna
    $pdf_paths_array = [];
    if (!empty($_FILES['pdf_files']['name'][0])) {
        foreach ($_FILES['pdf_files']['tmp_name'] as $key => $tmp_name) {
            if (is_uploaded_file($tmp_name) && $_FILES['pdf_files']['error'][$key] === 0) {
                $file_name = basename($_FILES['pdf_files']['name'][$key]);
                $file_path = $product_dir . $file_name;
                if (move_uploaded_file($tmp_name, $file_path)) {
                    $pdf_paths_array[] = $file_path;
                }
            }
        }
    }
    $pdf_path = count($pdf_paths_array) ? implode('|', $pdf_paths_array) : '';

    // Software
    $soft_paths_array = [];
    if (!empty($_FILES['soft_files']['name'][0])) {
        foreach ($_FILES['soft_files']['tmp_name'] as $key => $tmp_name) {
            if (is_uploaded_file($tmp_name) && $_FILES['soft_files']['error'][$key] === 0) {
                $file_name = basename($_FILES['soft_files']['name'][$key]);
                $file_path = $product_dir . $file_name;
                if (move_uploaded_file($tmp_name, $file_path)) {
                    $soft_paths_array[] = $file_path;
                }
            }
        }
    }
    $soft_path = count($soft_paths_array) ? implode('|', $soft_paths_array) : '';

$order_document_path = null;
if (!empty($_FILES['order_document_file']['name'])) {
    $file = $_FILES['order_document_file'];
    if ($file['error'] === 0) {
        $uploadDir = '../uploads/orders/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

        $origName = pathinfo($file['name'], PATHINFO_FILENAME);
        $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $origName);
        $filePath = $uploadDir . $safeName . '_' . uniqid() . '.' . $ext;

        if (move_uploaded_file($file['tmp_name'], $filePath)) {
            $order_document_path = $filePath;
        }
    }
}

// Deklaracje typu (tylko PDF)
$declaration_type_array = [];
if (!empty($_FILES['declaration_type']['name'][0])) {
    foreach ($_FILES['declaration_type']['tmp_name'] as $key => $tmp_name) {
        $file_name = $_FILES['declaration_type']['name'][$key];
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        if ($ext === 'pdf' && is_uploaded_file($tmp_name) && $_FILES['declaration_type']['error'][$key] === 0) {
            $file_name = basename($file_name);
            $file_path = $product_dir . $file_name;
            if (move_uploaded_file($tmp_name, $file_path)) {
                $declaration_type_array[] = $file_path;
            }
        }
    }
}
$declaration_type = count($declaration_type_array) ? implode('|', $declaration_type_array) : '';


// Dodajemy do SQL tylko jeśli plik istnieje
if ($order_document_path !== null) {
    $sql .= ", order_document=?";
    $types .= "s";
    $params[] = $order_document_path;
}

    // Protokół przekazania (tylko PDF)
    $handover_protocol_array = [];
    if (!empty($_FILES['handover_protocol']['name'][0])) {
        foreach ($_FILES['handover_protocol']['tmp_name'] as $key => $tmp_name) {
            $file_name = $_FILES['handover_protocol']['name'][$key];
            $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
            if ($ext === 'pdf' && is_uploaded_file($tmp_name) && $_FILES['handover_protocol']['error'][$key] === 0) {
                $file_name = basename($file_name);
                $file_path = $product_dir . $file_name;
                if (move_uploaded_file($tmp_name, $file_path)) {
                    $handover_protocol_array[] = $file_path;
                }
            }
        }
    }
    $handover_protocol = count($handover_protocol_array) ? implode('|', $handover_protocol_array) : '';



// 🔥 Tu dodaj to:
if ($order_date == '' || $order_date == NULL) $order_date = date('Y-m-d H:i:s');

$recipient_id = !empty($_POST['recipient_id']) ? intval($_POST['recipient_id']) : null;

// Walidacja odbiorcy (opcjonalna, ale bezpieczna)
if ($recipient_id !== null) {
  $check = $mysqli->prepare("SELECT id FROM clients WHERE id = ? LIMIT 1");
  $check->bind_param("i", $recipient_id);
  $check->execute();
  $check->store_result();
  if ($check->num_rows === 0) {
    $recipient_id = null; // lub: die("❌ Błąd: odbiorca nie istnieje.");
  }
  $check->close();
}

$order_document = $order_document_path;


/// Dodaj zamówienie do orders
$stmt = $mysqli->prepare("
  INSERT INTO orders (
    order_name, order_code, order_item_number, receipt_date, warranty_date,
    extended_warranty, order_date, invoice_number, notes,
    client_id, recipient_id, status, total_items, user_id,
    line_number, kilometer, order_document, declaration_type
  ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");

$stmt->bind_param(
  "sssssisssiiiiisdss", // dodano "s" na końcu dla declaration_type
  $order_name,
  $order_code,
  $order_item_number,
  $receipt_date,
  $warranty_date,
  $extended_warranty,
  $order_date,
  $invoice_number,
  $notes,
  $client_id,
  $recipient_id,
  $status_id,
  $total_items,
  $user_id,
  $line_number,
  $kilometer,
  $order_document,
  $declaration_type
);






error_log("Wysyłana data gwarancji: " . var_export($warranty_date, true));

echo "<pre>";
var_dump($warranty_date);
echo "</pre>";

$stmt->execute();
$order_id = $mysqli->insert_id;
$stmt->close();


// 🔄 Dodaj marker do map_markers jeśli podano współrzędne
$coord_x = $_POST['coordinate_x'] ?? null;
$coord_y = $_POST['coordinate_y'] ?? null;

if (!empty($coord_x) && !empty($coord_y)) {
  $stmt = $mysqli->prepare("
    INSERT INTO map_markers (
      marker_type, coordinate_x, coordinate_y, linked_order_id, name, created_at
    ) VALUES ('other', ?, ?, ?, ?, NOW())
  ");
  $stmt->bind_param("ddis", $coord_x, $coord_y, $order_id, $order_name);
  $stmt->execute();
  $stmt->close();
}





// 🔗 Przypisz produkty do zamówienia
$linked_products = json_decode($_POST['linked_products_json'] ?? '[]', true);
if (is_array($linked_products)) {
  foreach ($linked_products as $prod) {
    $product_id = intval($prod['id'] ?? 0);
    $quantity = intval($prod['quantity'] ?? 1);

    // Sprawdź, czy produkt istnieje
    $check = $mysqli->prepare("SELECT id FROM eta_products WHERE id = ? LIMIT 1");
    $check->bind_param("i", $product_id);
    $check->execute();
    $check->store_result();
    if ($check->num_rows > 0) {
      $stmt = $mysqli->prepare("INSERT INTO order_product_links (order_id, product_id, quantity) VALUES (?, ?, ?)");
      $stmt->bind_param("iii", $order_id, $product_id, $quantity);
      $stmt->execute();
      $stmt->close();
    }
    $check->close();
  }
}

// ✅ Teraz przekieruj
header("Location: orders.php?added=1");
exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_product'])) {
    $name = $mysqli->real_escape_string($_POST['name'] ?? '');

    // wybierz marker: albo nowy wyróżnik ręcznie, albo wybrany z listy
    if (!empty($_POST['marker'])) {
        $marker = $mysqli->real_escape_string($_POST['marker']); // nowy wyróżnik
    } elseif (!empty($_POST['marker_select'])) {
        $marker = $mysqli->real_escape_string($_POST['marker_select']); // wybrany z listy
    } else {
        $marker = '';
    }

    $serial_number = $mysqli->real_escape_string($_POST['serial_number'] ?? '');
    $order_number = $mysqli->real_escape_string($_POST['order_number'] ?? '');
    $order_item_number = $mysqli->real_escape_string($_POST['order_item_number'] ?? '');
    $invoice_number = $mysqli->real_escape_string($_POST['invoice_number'] ?? '');
    $description = $mysqli->real_escape_string($_POST['description'] ?? '');
    $software_version = $mysqli->real_escape_string($_POST['software_version'] ?? '');

    $production_date = !empty($_POST['production_date']) ? "'".date('Y-m-d', strtotime($_POST['production_date']))."'" : "NULL";
    $receipt_date = !empty($_POST['receipt_date']) ? "'".date('Y-m-d', strtotime($_POST['receipt_date']))."'" : "NULL";
    $warranty_date = "NULL";
    if (!empty($_POST['warranty_period']) && !empty($_POST['receipt_date'])) {
        $base = new DateTime($_POST['receipt_date']);
        $base->modify("+".intval($_POST['warranty_period'])." years");
        $warranty_date = "'".$base->format('Y-m-d')."'";
    }

    // WALIDACJA numeru seryjnego
    if (isSerialNumberTaken($mysqli, $serial_number, $marker)) {
        echo "<script>alert('❌ Numer seryjny już istnieje dla wyróżnika.');</script>";
        exit;
    }
// 🔹 Automatyczne pobranie danych z zamówienia, jeśli produkt jest tworzony w jego kontekście
$order_id = intval($_POST['order_id'] ?? 0);

if ($order_id > 0) {
    $missingFields = empty($order_number) || empty($order_item_number) || $production_date === "NULL" || $receipt_date === "NULL";

    if ($missingFields) {
        $res = $mysqli->query("SELECT 
            order_number, 
            order_item_number, 
            production_date, 
            receipt_date, 
            warranty_date 
          FROM orders 
          WHERE id = $order_id 
          LIMIT 1");

        if ($res && $res->num_rows > 0) {
            $orderData = $res->fetch_assoc();

            if (empty($order_number)) $order_number = $mysqli->real_escape_string($orderData['order_number']);
            if (empty($order_item_number)) $order_item_number = $mysqli->real_escape_string($orderData['order_item_number']);
            if ($production_date === "NULL" && !empty($orderData['production_date'])) {
                $production_date = "'".$orderData['production_date']."'";
            }
            if ($receipt_date === "NULL" && !empty($orderData['receipt_date'])) {
                $receipt_date = "'".$orderData['receipt_date']."'";
            }
            if ($warranty_date === "NULL" && !empty($orderData['warranty_date'])) {
                $warranty_date = "'".$orderData['warranty_date']."'";
            }
        }
    }
}

    // Dodaj produkt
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

    // Folder uploadu
    $safe_name = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $name);
    $safe_order = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $order_number);
    $folder_name = $product_id . '_' . $safe_name . '_' . $safe_order;
    $upload_dir = "../uploads/" . $folder_name;
    if (!is_dir($upload_dir)) mkdir($upload_dir, 0777, true);

    // Uploady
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

    // Powiązane zamówienia
    if (!empty($_POST['linked_orders'])) {
        foreach ($_POST['linked_orders'] as $order_id) {
            $order_id = intval($order_id);
            $mysqli->query("INSERT IGNORE INTO order_product_links (order_id, product_id) VALUES ($order_id, $product_id)");
        }
    }

    header("Location: orders.php?product_added=1");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_client_ajax'])) {
  header('Content-Type: application/json');
  error_reporting(E_ALL);
  ini_set('display_errors', 1);
  ini_set('log_errors', 1);
  ini_set('error_log', __DIR__ . '/php-error.log');

  try {
    $client_name = trim($_POST['client_name'] ?? '');
    $company_name = trim($_POST['company_name'] ?? '');
    $email = trim($_POST['client_email'] ?? '');
    $phone = trim($_POST['client_phone'] ?? '');
    $address = trim($_POST['client_address'] ?? '');
    $nip = trim($_POST['client_nip'] ?? '');
    $type = $_POST['client_type'] ?? '';

    // Wymagane tylko imię i nazwisko
    if (!empty($client_name)) {
      $stmt = $mysqli->prepare("INSERT INTO clients (name, company_name, email, phone, address, nip, type, active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
      $stmt->bind_param("sssssss", $client_name, $company_name, $email, $phone, $address, $nip, $type);
      $stmt->execute();
      $new_id = $stmt->insert_id;
      $stmt->close();

      echo json_encode([
        'success' => true,
        'client' => [
          'id' => $new_id,
          'name' => $client_name,
          'company' => $company_name
        ]
      ]);
    } else {
      echo json_encode(['success' => false, 'message' => 'Imię i nazwisko są wymagane.']);
    }
  } catch (Throwable $e) {
    error_log("❌ Błąd AJAX klienta: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Błąd serwera: ' . $e->getMessage()]);
  }
  exit;
}



if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_product_ajax'])) {
  header('Content-Type: application/json');
  error_reporting(E_ALL);
  ini_set('display_errors', 1);
  ini_set('log_errors', 1);
  ini_set('error_log', __DIR__ . '/php-error.log');

  try {
    $name = $mysqli->real_escape_string($_POST['name'] ?? '');
    $marker = !empty($_POST['marker']) ? $mysqli->real_escape_string($_POST['marker']) : $mysqli->real_escape_string($_POST['marker_select'] ?? '');
    $serial_number = $mysqli->real_escape_string($_POST['serial_number'] ?? '');
    $order_number = $mysqli->real_escape_string($_POST['order_number'] ?? '');
    $order_item_number = $mysqli->real_escape_string($_POST['order_item_number'] ?? '');
    $invoice_number = $mysqli->real_escape_string($_POST['invoice_number'] ?? '');
    $description = $mysqli->real_escape_string($_POST['description'] ?? '');
    $software_version = $mysqli->real_escape_string($_POST['software_version'] ?? '');

    $production_date = !empty($_POST['production_date']) ? "'".date('Y-m-d', strtotime($_POST['production_date']))."'" : "NULL";
    $receipt_date = !empty($_POST['receipt_date']) ? "'".date('Y-m-d', strtotime($_POST['receipt_date']))."'" : "NULL";
    $warranty_date = "NULL";
    if (!empty($_POST['warranty_period']) && !empty($_POST['receipt_date'])) {
      $base = new DateTime($_POST['receipt_date']);
      $base->modify("+".intval($_POST['warranty_period'])." years");
      $warranty_date = "'".$base->format('Y-m-d')."'";
    }

    if (isSerialNumberTaken($mysqli, $serial_number, $marker)) {
      echo json_encode(['success' => false, 'message' => 'Numer seryjny już istnieje.']);
      exit;
    }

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

    // 🔹 Utwórz folder uploadu
    $safe_name = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $name);
    $safe_order = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $order_number);
    $folder_name = $product_id . '_' . $safe_name . '_' . $safe_order;
    $upload_dir = "../uploads/" . $folder_name;
    if (!is_dir($upload_dir)) {
      if (!mkdir($upload_dir, 0777, true)) {
        throw new Exception("Nie udało się utworzyć folderu: $upload_dir");
      }
    }

    // 🔹 Obsłuż uploady
    $pdf_path = handleMultiUpload('pdf_path', $upload_dir);
    $soft_path = handleMultiUpload('soft_path', $upload_dir);
    $handover_protocol = handleMultiUpload('handover_protocol', $upload_dir);
    $conformity_declaration_path = handleMultiUpload('conformity_declaration_path', $upload_dir);

    // 🔹 Zaktualizuj produkt
    $mysqli->query("UPDATE eta_products SET 
      pdf_path='$pdf_path', 
      soft_path='$soft_path', 
      handover_protocol='$handover_protocol', 
      conformity_declaration_path='$conformity_declaration_path' 
      WHERE id=$product_id
    ");

    // Powiązane zamówienia
    if (!empty($_POST['linked_orders'])) {
      foreach ($_POST['linked_orders'] as $order_id) {
        $order_id = intval($order_id);
        $mysqli->query("INSERT IGNORE INTO order_product_links (order_id, product_id) VALUES ($order_id, $product_id)");
      }
    }

    echo json_encode([
      'success' => true,
      'product_id' => $product_id,
      'name' => $name,
      'order_number' => $order_number
    ]);
    exit;

  } catch (Throwable $e) {
    error_log("❌ Błąd AJAX: " . $e->getMessage());
    echo json_encode([
      'success' => false,
      'message' => 'Wystąpił błąd serwera: ' . $e->getMessage()
    ]);
    exit;
  }
}


function handleMultiUpload($field, $upload_dir) {
  $paths = [];
  if (!empty($_FILES[$field]['name'][0])) {
    foreach ($_FILES[$field]['tmp_name'] as $key => $tmp_name) {
      $error = $_FILES[$field]['error'][$key];
      $file_name = basename($_FILES[$field]['name'][$key]);
      $file_path = $upload_dir . '/' . $file_name;

      if (is_uploaded_file($tmp_name) && $error === 0) {
        if (!move_uploaded_file($tmp_name, $file_path)) {
          error_log("❌ Nie udało się przenieść pliku: $file_name do $file_path");
        } else {
          $paths[] = $file_path;
        }
      } else {
        error_log("⚠️ Problem z plikiem [$field][$key]: kod błędu $error");
      }
    }
  }
  return implode('|', $paths);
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


// // Obsługa zmiany statusu zamówienia (przez modal)
// if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_order_status'])) {
//     $order_id = intval($_POST['order_id']);
//     $new_status = intval($_POST['new_status']);

//     if ($order_id > 0) {

//         // Pobierz dane zamówienia
//         $stmt = $mysqli->prepare("SELECT * FROM orders WHERE id=?");
//         $stmt->bind_param("i", $order_id);
//         $stmt->execute();
//         $orderData = $stmt->get_result()->fetch_assoc();
//         $stmt->close();

//         // Zamapuj ID statusu na nazwę
//         $statusName = isset($status_map[$new_status]) ? $status_map[$new_status] : $new_status;

//         // Statusy wysyłające mail
//         $mailStatuses = ['Potwierdzony', 'Wyprodukowany', 'Dostarczone'];

//         if (in_array($statusName, $mailStatuses)) {

//             // --- SPRAWDZENIE: czy mail już wysłano? ---
//             $check = $mysqli->prepare("
//                 SELECT id FROM eta_status_emails
//                 WHERE order_id = ? AND status = ?
//                 LIMIT 1
//             ");
//             $check->bind_param("is", $order_id, $statusName);
//             $check->execute();
//             $check->store_result();
//             $alreadySent = $check->num_rows > 0;
//             $check->close();

//             if (!$alreadySent) {

//                 require_once 'mail.php';

//                 // Pobranie produktów powiązanych z zamówieniem
//                 $orderData['products'] = [];
//                 $resProd = $mysqli->query("
//                     SELECT p.*, l.quantity
//                     FROM order_product_links l
//                     JOIN eta_products p ON l.product_id = p.id
//                     WHERE l.order_id = {$order_id}
//                 ");
//                 while ($p = $resProd->fetch_assoc()) {
//                     $orderData['products'][] = $p;
//                 }

//                 // Wysyłka maila
//                 $mailResult = sendOrderStatusEmail($orderData, $statusName);

//                 if ($mailResult) {

//                     // --- LOG 1: zapamiętanie, że status wysłał mail (blokada ponownej wysyłki) ---
//                     $ins = $mysqli->prepare("
//                         INSERT INTO eta_status_emails (order_id, status)
//                         VALUES (?, ?)
//                     ");
//                     $ins->bind_param("is", $order_id, $statusName);
//                     $ins->execute();
//                     $ins->close();

//                     // --- LOG 2: zapis szczegółów e-maila do eta_sent_emails ---
//                     $log = $mysqli->prepare("
//                         INSERT INTO eta_sent_emails (order_id, status, recipients, subject, body, attachments)
//                         VALUES (?, ?, ?, ?, ?, ?)
//                     ");
//                     $log->bind_param(
//                         "isssss",
//                         $order_id,
//                         $statusName,
//                         $mailResult['recipients'],
//                         $mailResult['subject'],
//                         $mailResult['body'],
//                         $mailResult['attachments']
//                     );
//                     $log->execute();
//                     $log->close();
//                 }
//             }
//         }

//         // Aktualizacja statusu zamówienia
//         $stmt = $mysqli->prepare("UPDATE orders SET status=? WHERE id=?");
//         $stmt->bind_param("ii", $new_status, $order_id);
//         $stmt->execute();
//         $stmt->close();
//     }

//     header("Location: orders.php?done=1");
//     exit;
// }




// Obsługa dodania klienta
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_client'])) {
    $client_name = trim($_POST['client_name']);
    $company_name = trim($_POST['company_name']);
    $email = trim($_POST['client_email']);
    $phone = trim($_POST['client_phone']);
    $type = $_POST['client_type'];
    $nip = $_POST['client_nip'];
$address = trim($_POST['client_address'] ?? '');
    if ($client_name && $company_name) {
        $stmt = $mysqli->prepare("INSERT INTO clients (name, company_name, email, phone, address, nip, type, active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
        $stmt->bind_param("ssssssss", $client_name, $company_name, $email, $phone, $address, $nip, $type);
        $stmt->execute();
        $stmt->close();
        header("Location: orders.php?client_added=1");
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_order_document'])) {
    $order_id = intval($_POST['order_id'] ?? 0);
    if (!$order_id) { echo json_encode(['success'=>false]); exit; }

    $stmt = $mysqli->prepare("SELECT order_document FROM orders WHERE id=? LIMIT 1");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $stmt->bind_result($doc_path);
    $stmt->fetch();
    $stmt->close();

    if ($doc_path && file_exists($doc_path)) unlink($doc_path);

    $stmt = $mysqli->prepare("UPDATE orders SET order_document=NULL WHERE id=?");
    $stmt->bind_param("i", $order_id);
    $success = $stmt->execute();
    $stmt->close();

    echo json_encode(['success'=>$success]);
    exit;
}


// Obsługa edycji zamówienia
// ====================== EDYCJA ZAMÓWIENIA ======================

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_order_edit'])) {

    // ----- PODSTAWOWE DANE ZAMÓWIENIA -----
    $order_id = intval($_POST['edit_order_id']);
    $order_name = $_POST['edit_order_name'];
    $order_code = $_POST['edit_order_code'];
    $order_item_number = $_POST['edit_order_item_number'];

    $order_date = !empty($_POST['edit_order_date']) ? $_POST['edit_order_date'] : null;
    $receipt_date = !empty($_POST['edit_receipt_date']) ? $_POST['edit_receipt_date'] : null;
    $warranty_date = !empty($_POST['edit_warranty_date']) ? $_POST['edit_warranty_date'] : null;

    $invoice_number = $_POST['edit_invoice_number'];
    $client_id = intval($_POST['edit_client_id']);
    $recipient_id = !empty($_POST['edit_recipient_id']) ? intval($_POST['edit_recipient_id']) : null;
    $status_id = intval($_POST['edit_status']);
    $total_items = intval($_POST['edit_total_items']);
    $notes = $_POST['edit_notes'];
    $line_number = $_POST['edit_line_number'];

    $kilometer = ($_POST['edit_kilometer'] !== '') ? floatval($_POST['edit_kilometer']) : null;

    // ----- UPLOAD PLIKU -----
    $order_document_update = "";
    $order_document_param = null;

    if (!empty($_FILES['edit_order_document']['name'])) {
        $file = $_FILES['edit_order_document'];

        if (isset($file['error']) && $file['error'] === UPLOAD_ERR_OK) {
            $uploadDir = '../uploads/orders/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

            $origName = pathinfo($file['name'], PATHINFO_FILENAME);
            $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
            $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $origName);
            $filePath = $uploadDir . $safeName . '_' . uniqid() . '.' . $ext;

            if (move_uploaded_file($file['tmp_name'], $filePath)) {
                $order_document_update = ", order_document=?";
                $order_document_param = $filePath;
            }
        }
    }

    // ----- AKTUALIZACJA ZAMÓWIENIA -----
$sql = "UPDATE orders SET 
    order_name=?, 
    order_code=?, 
    order_item_number=?, 
    order_date=?, 
    receipt_date=?, 
    warranty_date=?, 
    invoice_number=?, 
    client_id=?, 
    `status`=?, 
    total_items=?, 
    notes=?, 
    line_number=?";
    
$types = "sssssssiiiss";
$params = [
    $order_name, $order_code, $order_item_number,
    $order_date, $receipt_date, $warranty_date,
    $invoice_number, $client_id, $status_id,
    $total_items, $notes, $line_number
];


    // recipient_id
    if ($recipient_id !== null) {
        $sql .= ", recipient_id=?";
        $types .= "i";
        $params[] = $recipient_id;
    } else {
        $sql .= ", recipient_id=NULL";
    }

    // kilometer
    if ($kilometer !== null) {
        $sql .= ", kilometer=?";
        $types .= "d";
        $params[] = $kilometer;
    } else {
        $sql .= ", kilometer=NULL";
    }

    // upload pliku
    if ($order_document_update) {
        $sql .= $order_document_update;
        $types .= "s";
        $params[] = $order_document_param;
    }

    // WHERE
    $sql .= " WHERE id=?";
    $types .= "i";
    $params[] = $order_id;

    // // DEBUG
    // echo "<pre style='background:#111;color:#0f0;padding:15px;'>";
    // echo "--- DEBUG UPDATE ORDER ---\n";
    // echo "SQL:\n$sql\n\n";
    // echo "TYPES: $types\n\n";
    // echo "PARAMS:\n";
    // var_dump($params);
    // echo "POST:\n";
    // var_dump($_POST);
    // echo "FILES:\n";
    // var_dump($_FILES);
    // echo "</pre>";
    // exit;

    // wykonanie
    $stmt = $mysqli->prepare($sql);

    foreach ($params as &$p) {
        if ($p === '') $p = null;
    }

    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $stmt->close();
// ----- ZMIANA STATUSU I MAIL -----
$status_map = [
    1 => 'Otwarty',
    2 => 'Potwierdzony',
    3 => 'W trakcie realizacji',
    4 => 'Wyprodukowany',
    5 => 'Wysłano',
    6 => 'Dostarczone',
    7 => 'Anulowany',
    8 => 'Zakończony'
];
$statusName = $status_map[$status_id] ?? '';
error_log("== ZMIANA STATUSU order_id={$order_id} → {$statusName} ==");

$sendMail = in_array($statusName, ['Potwierdzony', 'Wyprodukowany', 'Dostarczone']);

if ($sendMail) {
    $check = $mysqli->prepare("SELECT id FROM eta_status_emails WHERE order_id=? AND status=? LIMIT 1");
    $alreadySent = true;

    if ($check) {
        $check->bind_param("is", $order_id, $statusName);
        $check->execute();
        $check->store_result();
        $alreadySent = $check->num_rows > 0;
        $check->close();
    }

    if (!$alreadySent) {
        require_once 'mail.php';
        $mailResult = sendOrderStatusEmail($order_id, $statusName, $mysqli); // <-- 3 argumenty

        if ($mailResult) {
            $ins = $mysqli->prepare("INSERT INTO eta_status_emails (order_id, status) VALUES (?, ?)");
            $ins->bind_param("is", $order_id, $statusName);
            $ins->execute();
            $ins->close();
        }
    }
}

    // ----- AKTUALIZACJA WSPÓŁRZĘDNYCH -----
    $coord_x = $_POST['edit_coordinate_x'] ?? null;
    $coord_y = $_POST['edit_coordinate_y'] ?? null;

    if (!empty($_POST['edit_marker_id']) && $coord_x !== null && $coord_y !== null) {
        $marker_id = intval($_POST['edit_marker_id']);

        $coord_x = floatval($coord_x);
        $coord_y = floatval($coord_y);

        $stmt2 = $mysqli->prepare("UPDATE map_markers SET coordinate_x=?, coordinate_y=?, name=?, last_update=NOW() WHERE id=?");
        $stmt2->bind_param("ddsi", $coord_x, $coord_y, $order_name, $marker_id);
        $stmt2->execute();
        $stmt2->close();
    }

    header("Location: orders.php?done=1&info=Zamówienie zaktualizowane");
    exit;
}




// Pobierz dane zamówienia do edycji (jeśli przekazano przez GET lub POST)
$edit_order = null;
if (isset($_GET['edit_order_id']) || isset($_POST['edit_order_id'])) {
    $edit_order_id = intval($_GET['edit_order_id'] ?? $_POST['edit_order_id']);
    $res = $mysqli->query("
    SELECT o.*, m.id AS marker_id, m.coordinate_x, m.coordinate_y
    FROM orders o
    LEFT JOIN map_markers m ON m.linked_order_id = o.id
    WHERE o.id = $edit_order_id
    LIMIT 1
");

    $edit_order = $res->fetch_assoc();
}

// Pobierz statusy zamówień
$status_map = [];
$res = $mysqli->query("SELECT id, name FROM order_statuses");
while ($row = $res->fetch_assoc()) $status_map[$row['id']] = $row['name'];
// Pobierz zamówienia z informacjami o produkcie i kliencie (tylko NIE zakończone i NIE anulowane)
$res = $mysqli->query("
    SELECT 
        o.id,
        o.order_name,
        o.order_code,
        o.order_item_number,
        o.receipt_date,
        o.warranty_date,
        o.extended_warranty,
        o.invoice_number,
        o.user_id,
        o.client_id,
        o.recipient_id,
        o.order_date,
        o.status,
        o.total_items,
        o.notes,
        o.order_document,
        o.handover_protocol,
        o.declaration_type,  -- dodane
        o.last_update,
        c.name AS client_name,
        c.company_name,
        c.email,
        c.phone,
        r.name AS recipient_name,
        r.company_name AS recipient_company,
        r.email AS recipient_email,
        r.phone AS recipient_phone,
        GROUP_CONCAT(p.id SEPARATOR ',') AS product_ids,
        GROUP_CONCAT(p.name SEPARATOR ', ') AS product_names,
        GROUP_CONCAT(p.marker SEPARATOR ', ') AS product_markers,
        GROUP_CONCAT(p.serial_number SEPARATOR ', ') AS serial_numbers,
        GROUP_CONCAT(p.order_number SEPARATOR ', ') AS product_order_numbers,
        GROUP_CONCAT(p.order_item_number SEPARATOR ', ') AS product_order_items,
        GROUP_CONCAT(p.production_date SEPARATOR ', ') AS product_production_dates,
        GROUP_CONCAT(p.receipt_date SEPARATOR ', ') AS product_receipt_dates,
        GROUP_CONCAT(p.warranty_date SEPARATOR ', ') AS product_warranty_dates,
        GROUP_CONCAT(p.invoice_number SEPARATOR ', ') AS product_invoice_numbers,
        GROUP_CONCAT(p.pdf_path SEPARATOR '|') AS product_pdf_paths,
        GROUP_CONCAT(p.soft_path SEPARATOR '|') AS product_soft_paths,
        GROUP_CONCAT(p.photos SEPARATOR '|') AS product_photos,
        GROUP_CONCAT(p.handover_protocol SEPARATOR '|') AS product_handover_protocols,
        GROUP_CONCAT(p.software_version SEPARATOR ', ') AS product_software_versions,
        GROUP_CONCAT(p.description SEPARATOR ' || ') AS product_descriptions,
        GROUP_CONCAT(opl.quantity SEPARATOR ',') AS product_quantities
    FROM orders o
    LEFT JOIN order_product_links opl ON opl.order_id = o.id
    LEFT JOIN eta_products p ON p.id = opl.product_id
    LEFT JOIN clients c ON o.client_id = c.id
    LEFT JOIN clients r ON o.recipient_id = r.id
    WHERE o.status NOT IN (7,8)
    GROUP BY o.id
    ORDER BY o.id DESC
");
$orders = [];
while ($row = $res->fetch_assoc()) $orders[] = $row;



// Zamówienia zakończone i anulowane
$res = $mysqli->query("
SELECT 
    o.id,
    o.order_name,
    o.order_code,
    o.order_item_number,
    o.receipt_date,
    o.warranty_date,
    o.extended_warranty,
    o.invoice_number,
    o.user_id,
    o.client_id,
    o.order_date,
    o.status,
    o.total_items,
    o.notes,
    o.last_update,
    o.order_document,
    o.declaration_type,
    o.handover_protocol AS order_handover_protocol,  -- pobieramy z tabeli orders
    c.name AS client_name,
    c.company_name,
    c.email,
    c.phone,
    GROUP_CONCAT(p.id SEPARATOR ',') AS product_ids,
    GROUP_CONCAT(p.name SEPARATOR ', ') AS product_names,
    GROUP_CONCAT(p.marker SEPARATOR ', ') AS product_markers,
    GROUP_CONCAT(p.serial_number SEPARATOR ', ') AS serial_numbers,
    GROUP_CONCAT(p.order_number SEPARATOR ', ') AS product_order_numbers,
    GROUP_CONCAT(p.order_item_number SEPARATOR ', ') AS product_order_items,
    GROUP_CONCAT(p.production_date SEPARATOR ', ') AS product_production_dates,
    GROUP_CONCAT(p.receipt_date SEPARATOR ', ') AS product_receipt_dates,
    GROUP_CONCAT(p.warranty_date SEPARATOR ', ') AS product_warranty_dates,
    GROUP_CONCAT(p.invoice_number SEPARATOR ', ') AS product_invoice_numbers,
    GROUP_CONCAT(p.pdf_path SEPARATOR '|') AS product_pdf_paths,
    GROUP_CONCAT(p.soft_path SEPARATOR '|') AS product_soft_paths,
    GROUP_CONCAT(p.photos SEPARATOR '|') AS product_photos,
    GROUP_CONCAT(p.handover_protocol SEPARATOR '|') AS product_handover_protocols,
    GROUP_CONCAT(p.software_version SEPARATOR ', ') AS product_software_versions,
    GROUP_CONCAT(p.description SEPARATOR ' || ') AS product_descriptions
FROM orders o
LEFT JOIN eta_products p ON p.order_id = o.id
LEFT JOIN clients c ON o.client_id = c.id
WHERE o.status IN (7,8)
GROUP BY o.id
ORDER BY o.id DESC;
");
$orders_done = [];
while ($row = $res->fetch_assoc()) {
    $orders_done[] = $row;
}




// Filtry
$search = $_GET['search'] ?? '';
$filter_status = $_GET['filter_status'] ?? 'all';
$filter_client = $_GET['filter_client'] ?? 'all';
$filter_product = $_GET['filter_product'] ?? 'all';
$filter_marker = $_GET['filter_marker'] ?? 'all';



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


// Pobierz unikalne numery zamówień istniejących produktów do selecta parent_product_id
$order_numbers = [];
$res = $mysqli->query("SELECT DISTINCT order_number FROM eta_products WHERE order_number IS NOT NULL AND order_number != '' ORDER BY order_number ASC");
while ($row = $res->fetch_assoc()) $order_numbers[] = $row['order_number'];

// Obsługa uploadu protokołu zdawczo-odbiorczego i automatyczna zmiana statusu na zakończony + wysyłka maila
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['order_id']) && isset($_FILES['handover_protocol_file'])) {
    $order_id = intval($_POST['order_id']);
    // Pobierz produkt powiązany z zamówieniem
    $res = $mysqli->query("SELECT id AS product_id FROM eta_products WHERE order_id=$order_id LIMIT 1");
    $row = $res->fetch_assoc();
    $product_id = $row['product_id'] ?? null;
    if ($product_id && !empty($_FILES['handover_protocol_file']['name'])) {
        // Pobierz nazwę produktu
        $prod = $mysqli->query("SELECT name FROM eta_products WHERE id=$product_id")->fetch_assoc();
        $name = $prod['name'] ?? 'product';
        $base_dir = '../uploads/' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $name);
        $product_dir = $base_dir . '/';
        if (!is_dir($product_dir)) mkdir($product_dir, 0777, true);

        $file_name = $_FILES['handover_protocol_file']['name'];
        $ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));
        if ($ext === 'pdf' && is_uploaded_file($_FILES['handover_protocol_file']['tmp_name'])) {
            $file_name = basename($file_name);
            $file_path = $product_dir . $file_name;
            if (move_uploaded_file($_FILES['handover_protocol_file']['tmp_name'], $file_path)) {
                // Zapisz ścieżkę do produktu
                $stmt = $mysqli->prepare("UPDATE eta_products SET handover_protocol=? WHERE id=?");
                $stmt->bind_param("si", $file_path, $product_id);
                $stmt->execute();
                $stmt->close();
                // Zmień status zamówienia na zakończony (id=8)
                $stmt = $mysqli->prepare("UPDATE orders SET status=8 WHERE id=?");
                $stmt->bind_param("i", $order_id);
                $stmt->execute();
                $stmt->close();

                header("Location: orders.php?handover_uploaded=1");
                exit;
            }
        }
    }
}


// Pobierz komponenty brakujące do wytworzenia finalnego produktu
$components = [];
$res = $mysqli->query("
    SELECT c.id, c.name, c.stock, c.suggested_stock, 
           SUM(CASE WHEN pc.component_id IS NOT NULL THEN 1 ELSE 0 END) as used_in_products,
           SUM(CASE WHEN pc.component_id IS NULL THEN 1 ELSE 0 END) as missing
    FROM components c
    LEFT JOIN product_components pc ON c.id = pc.component_id
    WHERE c.active = 1
    GROUP BY c.id
    HAVING missing > 0
    ORDER BY c.name
");
while ($row = $res->fetch_assoc()) $components[] = $row;


// Historia zamówień (opcjonalnie filtrowana po kliencie i produkcie)
$hist = [];

$client_id = !empty($_GET['history_client_id']) ? intval($_GET['history_client_id']) : null;
$product_id = !empty($_GET['history_product_id']) ? intval($_GET['history_product_id']) : null;

$where = [];
if ($client_id) $where[] = "o.client_id = $client_id";
if ($product_id) $where[] = "p.id = $product_id";
$where_sql = $where ? "WHERE " . implode(" AND ", $where) : "";

$sql = "
SELECT 
    o.id, 
    p.name AS product_name, 
    p.serial_number, 
    p.marker, 
    o.order_date, 
    o.total_items, 
    o.status, 
    c.name AS client_name, 
    c.company_name, 
    o.notes
FROM orders o
LEFT JOIN eta_products p ON p.order_id = o.id
LEFT JOIN clients c ON c.id = o.client_id
$where_sql
ORDER BY o.order_date DESC
";

$res = $mysqli->query($sql);
if ($res) {
    while ($row = $res->fetch_assoc()) $hist[] = $row;
} else {
    error_log("Błąd zapytania historii: " . $mysqli->error);
}

?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>Zamówienia</title>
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
function openModal(id) {
  document.getElementById(id).style.display = 'block';

  // Jeśli otwieramy modal z mapą, odśwież rozmiar mapy
  if (id === 'modalOrderAdd' && window.orderMap) {
    setTimeout(() => {
      window.orderMap.invalidateSize();
    }, 300); // opóźnienie pozwala DOM się wyrenderować
  }
}

function closeModal(id) {
  document.getElementById(id).style.display = 'none';
  document.body.style.overflow = '';
}
function showAlert(msg) {
  var alertDiv = document.createElement('div');
  alertDiv.className = 'custom-alert';
  alertDiv.innerHTML = msg;
  document.body.appendChild(alertDiv);
  setTimeout(function(){ alertDiv.remove(); }, 10000);
}

function filterOrders() {
  const search = document.getElementById('searchInput').value.toLowerCase();
  const status = document.getElementById('filterStatus').value;
  const client = document.getElementById('filterClient').value.toLowerCase();
  const recipient = document.getElementById('filterRecipient')?.value.toLowerCase() || 'all';
  const product = document.getElementById('filterProduct').value.toLowerCase();

  document.querySelectorAll('.orders-row').forEach(row => {
    const orderName = (row.dataset.order_name || '').toLowerCase();
    const rowStatus = row.dataset.status || '';
    const rowClient = (row.dataset.client + ' - ' + row.dataset.company).toLowerCase();
    const rowRecipient = (row.dataset.recipient + ' - ' + row.dataset.recipient_company).toLowerCase();
    const rowProducts = (row.dataset.product_names || '').toLowerCase();

    let show = true;
    if (search && !orderName.includes(search)) show = false;
    if (status !== 'all' && rowStatus !== status) show = false;
    if (client !== 'all' && rowClient !== client) show = false;
    if (recipient !== 'all' && rowRecipient !== recipient) show = false;
    if (product !== 'all' && !rowProducts.includes(product)) show = false;

    row.style.display = show ? '' : 'none';
  });
}




function resetFilters() {
  document.getElementById('searchInput').value = '';
  document.getElementById('filterStatus').value = 'all';
  document.getElementById('filterClient').value = 'all';
  document.getElementById('filterRecipient').value = 'all';
  document.getElementById('filterProduct').value = 'all';
  filterOrders();
}


document.addEventListener('DOMContentLoaded', function() {
  filterOrders();
  <?php if (isset($_GET['added'])): ?>
    showAlert('Zamówienie zostało dodane!');
  <?php endif; ?>
  <?php if (isset($_GET['done'])): ?>
    showAlert('Zamówienie zostało zakończone!');
  <?php endif; ?>
});
</script>

    <style>
      .admin-section { margin-bottom: 36px; background: var(--admin-block-bg); border-radius: 10px; box-shadow: 0 2px 8px var(--admin-modal-shadow); padding: 24px; }
      .admin-add-btn-wrap { display: flex; justify-content: center; margin-bottom: 18px; }
      .admin-add-btn { display: flex; align-items: center; gap: 8px; background: var(--admin-accent); color: #fff; border: none; border-radius: 8px; font-size: 18px; font-weight: 500; padding: 10px 28px; cursor: pointer; box-shadow: 0 2px 8px rgba(0,0,0,0.08); transition: background 0.2s, box-shadow 0.2s; }
      .admin-add-btn:hover { background: #ff9a4d; box-shadow: 0 4px 16px rgba(0,0,0,0.12);}
      .admin-add-icon { font-size: 24px; font-weight: bold; margin-right: 4px;}
      .modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; overflow: auto; background: var(--admin-modal-bg);}
      .modal-content { background: var(--admin-modal-content-bg); margin: 5% auto; padding: 24px; border-radius: 10px; box-shadow: var(--admin-modal-shadow); max-width: 450px; position: relative;}
      .modal-close { position: absolute; top: 12px; right: 18px; font-size: 28px; color: var(--admin-accent); cursor: pointer;}
      .admin-form { margin-bottom: 18px; background: var(--admin-block-bg); padding: 14px 18px; border-radius: 8px; box-shadow: 0 2px 8px var(--admin-modal-shadow); max-width: 420px;}
      .admin-form label { display: block; margin-bottom: 6px; font-weight: 500;}
      .admin-form input, .admin-form select, .admin-form textarea { width: 100%; margin-bottom: 12px; padding: 7px; border-radius: 5px; border: 1px solid var(--admin-border); font-size: 15px; background: var(--admin-block-bg); color: var(--list-text);}
      .admin-form button { background: var(--admin-accent); color: #fff; border: none; padding: 8px 18px; border-radius: 6px; font-size: 16px; cursor: pointer; margin-top: 6px; transition: background 0.2s;}
      .admin-form button:hover { background: #ff9a4d;}
      .orders-table { width:100%; border-collapse:collapse; margin-top:24px;}
      .orders-table th, .orders-table td { border: 1px solid var(--admin-border); padding: 7px 8px; background: var(--list-bg);}
      .orders-table th { background: var(--list-header-bg); font-weight:600;}
      .orders-table tr:hover td { background: var(--list-row-hover);}
      .missing-list { margin-top:32px; background:var(--admin-block-bg); border-radius:8px; box-shadow:0 2px 8px var(--admin-modal-shadow); padding:18px;}
      .custom-alert {
        position: fixed;
        top: 18px;
        right: 18px;
        min-width: 220px;
        max-width: 340px;
        background: #e53935;
        color: #fff;
        font-size: 0.98em;
        text-align: left;
        padding: 12px 18px;
        z-index: 2000;
        box-shadow: 0 2px 8px #0002;
        border-radius: 8px;
        animation: fadeInAlert 0.3s;
        letter-spacing: 0.1px;
        opacity: 0.95;
      }
      @keyframes fadeInAlert {
        from { opacity: 0; top: 0;}
        to { opacity: 0.95; top: 18px;}
      }
.status-label {
    padding: 2px 10px;
    border-radius: 14px;
    color: #fff;
    font-weight: 600;
    cursor: pointer;
    display: inline-block;
    min-width: 80px;       /* minimalna szerokość dla krótszych statusów */
    max-width: none;       /* brak ograniczenia dla dłuższych */
    text-align: center;
    white-space: nowrap;   /* status nie będzie łamany */
    box-sizing: border-box;
    transition: background 0.2s;
}



/* Kontener z select i etykietą */
#linkedProductsWrapper {
    display: flex;
    flex-direction: column;
    gap: 5px;
    margin-bottom: 10px;
}

/* Select produktów */
#linkedProductsSelect {
    width: 100%;
    height: 150px;
    padding: 4px;
    border: 1px solid var(--admin-border);
    border-radius: 4px;
    background-color: var(--form-bg);
    color: var(--text-color);
}

/* Small pod selectem */
#linkedProductsWrapper small {
    color: var(--list-text);
    font-size: 0.85em;
}

/* Lista wybranych produktów (chipy) */
#selectedProductsEdit {
    margin-top: 8px;
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    max-height: 150px;
    overflow-y: auto;
    padding: 5px;
    border: 1px solid var(--admin-border);
    border-radius: 4px;
    background-color: var(--form-bg);
}

/* Pojedynczy chip */
.selected-product-chip {
    background-color: var(--admin-accent);
    color: #fff;
    padding: 4px 8px;
    border-radius: 4px;
    font-size: 0.9em;
    display: inline-flex;
    align-items: center;
}

/* Przycisk usuwania w chipie */
.selected-product-chip .remove-product {
    margin-left: 6px;
    cursor: pointer;
    font-weight: bold;
    color: #fff;
    background-color: rgba(0,0,0,0.2);
    border-radius: 50%;
    width: 16px;
    height: 16px;
    display: inline-flex;
    justify-content: center;
    align-items: center;
    font-size: 0.8em;
    line-height: 1;
}

/* Przy dark theme */
body[data-theme="dark"] #linkedProductsSelect,
body[data-theme="dark"] #selectedProductsEdit {
    background-color: var(--form-bg);
    color: var(--text-color);
    border: 1px solid var(--admin-border);
}

body[data-theme="dark"] #linkedProductsWrapper small {
    color: var(--list-text);
}





/* 1. Otwarty — jasny turkus */
.status-otwarty-bg {
  background: #A8E6CF;
  color: #222;
}

/* 2. Potwierdzony — pastelowa zieleń */
.status-potwierdzony-bg {
  background: #81C784;
  color: #222;
}

/* 3. W trakcie realizacji — ciepły, produkcyjny pomarańcz */
.status-wtrakcie-bg {
  background: #FFCC80;
  color: #222;
}

/* 4. Wyprodukowany — nieco mocniejszy pomarańcz/ceglasty */
.status-wyprodukowany-bg {
  background: #FFB74D;
  color: #222;
}

/* 5. Wysłano — spokojny niebieski (kojarzy się z logistyką) */
.status-wyslano-bg {
  background: #64B5F6;
  color: #222;
}

/* 6. Dostarczone — ciemniejsza zieleń, sugeruje zakończenie procesu dostawy */
.status-dostarczone-bg {
  background: #66BB6A;
  color: #fff;
}

/* 7. Anulowany — szary z lekkim czerwonym tonem */
.status-anulowany-bg {
  background: #9E9E9E;
  color: #fff;
}

/* 8. Zakończony — elegancki fiolet / granat */
.status-zakonczony-bg {
  background: #6C5CE7;
  color: #fff;
}

/* Fallback */
.status-other-bg {
  background: #BDBDBD;
  color: #222;
}



      /* Poprawa widoczności mapy w modalu */
        #map {
          width: 100%;
          height: 100%;
          border-radius: 10px;
          background: #e0e0e0;
          box-shadow: 0 2px 8px #0001;
          display: block;
        }

        

      .modal-content {
        max-width: 450px;
        width: 98vw;
      }
      .modal-status {
        display: none;
        position: fixed;
        z-index: 1100;
        left: 0; top: 0;
        width: 100%; height: 100%;
        background: rgba(0,0,0,0.35);
        animation: fadeInModal 0.18s;
      }
      @keyframes fadeInModal {
        from { opacity: 0; }
        to { opacity: 1; }
      }
      .modal-status-content {
        background: #fff;
        margin: 8% auto;
        padding: 32px 28px 24px 28px;
        border-radius: 16px;
        max-width: 340px;
        min-width: 260px;
        text-align: center;
        box-shadow: 0 4px 24px #0003;
        position: relative;
        border: 2px solid #ff7f1f;
      }
      .modal-status-close {
        position: absolute;
        top: 10px; right: 16px;
        font-size: 22px;
        color: #ff7f1f;
        cursor: pointer;
        font-weight: bold;
        background: none;
        border: none;
      }
      .modal-status-content label {
        font-weight: 600;
        font-size: 1.1em;
        margin-bottom: 10px;
        display: block;
      }
      .modal-status-content select {
        width: 90%;
        padding: 8px 12px;
        border-radius: 8px;
        border: 1px solid #ff7f1f;
        font-size: 1em;
        margin-bottom: 16px;
        background: #f7f7fa;
        color: #222;
      }
      .modal-status-content button[type="submit"] {
        background: #ff7f1f;
        color: #fff;
        border: none;
        border-radius: 8px;
        padding: 10px 28px;
        font-size: 1em;
        font-weight: 600;
        cursor: pointer;
        box-shadow: 0 2px 8px #0001;
        margin-top: 8px;
        transition: background 0.2s;
      }
      .modal-status-content button[type="submit"]:hover {
        background: #e56e19;
      }
      .modal-status-content .modal-status-title {
        font-size: 1.15em;
        font-weight: 600;
        color: #ff7f1f;
        margin-bottom: 18px;
      }
th {
  white-space: normal;
  word-wrap: break-word;
  overflow-wrap: break-word;
}
.status-column {
  width: 150px;
}

.filesPreviewList {
  width: 80%;
  height: 80%;
}

#miniMapOrder {
  z-index: 0;
}

#modalProductAdd .modal-content {
  position: relative;
  z-index: 1;
}

.delete-hold-btn {
  position: relative;
  margin-left: 10px;
  background: #ff4d4d;
  color: white;
  border: none;
  padding: 8px 16px;
  border-radius: 8px;
  cursor: pointer;
  overflow: hidden;
  font-weight: 500;
  transition: background 0.3s;
}

.delete-hold-btn:hover {
  background: #ff2a2a;
}

.delete-hold-btn .hold-progress {
  position: absolute;
  bottom: 0;
  left: 0;
  height: 4px;
  width: 0%;
  background: rgba(255, 255, 255, 0.9);
  transition: width 3s linear;
}

.delete-hold-btn.holding .hold-progress {
  width: 100%;
}

.existing-file-name.deleted {
    text-decoration: line-through;
    color: #999;
}
.delete-file-x {
    cursor: pointer;
    margin-left: 8px;
    color: red;
    font-weight: bold;
}
.delete-file-loader {
    margin-left: 5px;
}
/* Kontener listy produktów powiązanych */
#linkedProductsContainer {
    border: 1px solid var(--admin-border);
    border-radius: 6px;
    padding: 10px;
    max-height: 200px;
    overflow-y: auto;
    background-color: var(--list-bg);
}

/* Pojedynczy produkt */
.linked-product-item {
    margin-bottom: 6px;
    padding: 5px 8px;
    border-radius: 4px;
    transition: background-color 0.2s;
}

/* Hover na produkcie */
.linked-product-item:hover {
    background-color: var(--list-row-hover);
}

/* Checkbox i tekst */
.linked-product-item label {
    cursor: pointer;
    font-size: 14px;
    display: flex;
    align-items: center;
    color: var(--list-text);
}

/* Odstęp między checkboxem a tekstem */
.linked-product-item input[type="checkbox"] {
    margin-right: 8px;
    width: 16px;
    height: 16px;
}

/* Zaznaczony checkbox – lekki akcent */
.linked-product-item input[type="checkbox"]:checked + span {
    font-weight: 600;
    color: var(--accent-color);
}

/* Scrollbar (opcjonalnie) */
#linkedProductsContainer::-webkit-scrollbar {
    width: 8px;
}

#linkedProductsContainer::-webkit-scrollbar-thumb {
    background-color: var(--admin-border);
    border-radius: 4px;
}

#linkedProductsContainer::-webkit-scrollbar-track {
    background-color: var(--list-bg);
}



    </style>
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" />
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>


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
        <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px"><path d="m480-360q50 0 85-35t35-85q0-50-35-85t-85-35q-50 0-85 35t-35 85q0 50 35 85t85 35Zm0 80q-83 0-141.5-58.5T280-480q0-83 58.5-141.5T480-680q83 0 141.5 58.5T680-480q0 83-58.5 141.5T480-280ZM200-440H40v-80h160v80Zm720 0H760v-80h160v80ZM440-760v-160h80v160h-80Zm0 720v-160h80v160h-80ZM256-650l-101-97 57-59 96 100-52 56Zm492 496-97-101 53-55 101 97-57 59Zm-98-550 97-101 59 57-100 96-56-52ZM154-212l101-97 55 53-97 101-59-57Zm326-268Z"/></svg>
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
    <h2>Zamówienia</h2>
    <!-- Przyciski powyżej tabeli, jeden pod drugim -->
    <?php 
    // Sprawdź czy użytkownik ma rolę admin (1) lub orders (5)
    if (in_array('admin', $user_roles) || in_array('orders', $user_roles)): 
    ?>
      <div class="admin-add-btn-wrap">
        <button type="button" class="admin-add-btn" onclick="openModal('modalOrderAdd')" style="margin-bottom:8px;">
          <span class="admin-add-icon">+</span> Dodaj zamówienie
        </button>
        <br>
        <button type="button" class="admin-add-btn" onclick="openModal('modalClientAdd')">
          <span class="admin-add-icon">+</span> Dodaj klienta
        </button>
      </div>
    <?php endif; ?>
<!-- Modal dodawania klienta/odbiorcy -->
<div class="modal" id="modalClientAdd" style="z-index:1100;">
  <div class="modal-content">
    <span class="modal-close" onclick="closeModal('modalClientAdd')">&times;</span>
    <form class="admin-form" id="clientForm">
      <h3>Dodaj klienta / odbiorcę</h3>

      <label>Imię i nazwisko:</label>
      <input type="text" name="client_name" required>

      <label>Nazwa firmy:</label>
      <input type="text" name="company_name" required>

      <label>Email:</label>
      <input type="email" name="client_email">

      <label>Telefon:</label>
      <input type="text" name="client_phone">

      <label>Adres:</label>
      <input type="text" name="client_address">

      <label>NIP:</label>
      <input type="text" name="client_nip">

      <label>Typ:</label>
      <select name="client_type" id="client_type" required>
        <option value="klient">Klient</option>
        <option value="odbiorca">Odbiorca</option>
      </select>

      <!-- Ukryte pole do określenia celu (klient/odbiorca) -->
      <input type="hidden" name="client_target" id="client_target" value="">

      <button type="button" id="submitClientBtn">💾 Dodaj</button>
    </form>
  </div>
</div>


<!-- Modal dodawania zamówienia -->
<div class="modal" id="modalOrderAdd">
  <div class="modal-content">
    <span class="modal-close" onclick="closeModal('modalOrderAdd')">&times;</span>
    <form class="admin-form" method="post" enctype="multipart/form-data">
      <h3>Tworzenie zamówienia</h3>

      <label>Nazwa zamówienia:</label>
      <input type="text" name="order_name" required>

      <label>Numer zamówienia:</label>
      <input type="text" name="order_code" id="order_code">

      <label>Numer zlecenia:</label>
      <input type="text" name="order_item_number">

      <label>Data odbioru:</label>
      <input type="date" name="receipt_date" id="receipt_date">

      <label>Okres gwarancji:</label>
      <select name="warranty_period" id="warranty_period">
        <option value="">-- wybierz --</option>
        <option value="2">2 lata</option>
        <option value="5">5 lat</option>
      </select>

      <label>Data gwarancji:</label>
      <input type="date" name="warranty_date" id="warranty_date" readonly style="pointer-events:none;">

      <label>Data zamówienia:</label>
      <input type="date" name="order_date">

      <label>Numer faktury:</label>
      <input type="text" name="invoice_number">

      <label>Notatki:</label>
      <textarea name="notes"></textarea>

      <label for="line_number">Numer linii kolejowej</label>
      <input type="text" class="form-control" name="line_number" id="line_number">

      <label for="kilometer">Kilometr</label>
      <input type="number" step="0.01" class="form-control" name="kilometer" id="kilometer" placeholder="np. 45.20">

      <label>Dokument zamówienia (PDF, DOC, DOCX):</label>
      <input type="file" name="order_document_file" accept=".pdf,.doc,.docx">
      
<!-- 🔄 Produkty powiązane z zamówieniem -->
<label>Produkty powiązane z zamówieniem:</label>
<div style="display: flex; align-items: center; gap: 10px;">
  <select id="productSelectAdd" onchange="addProductToList()" style="flex: 1;">
    <option value="">Wybierz produkt</option>
    <?php
    $products = $mysqli->query("
  SELECT id, name, order_number, marker, serial_number
  FROM eta_products
  ORDER BY name
");


    while ($p = $products->fetch_assoc()) {
      echo "<option value='{$p['id']}' 
  data-name='" . htmlspecialchars($p['name']) . "' 
  data-order='" . htmlspecialchars($p['order_number']) . "' 
  data-marker='" . htmlspecialchars($p['marker']) . "' 
  data-serial='" . htmlspecialchars($p['serial_number']) . "'>
  " . htmlspecialchars($p['name']) . " – " . htmlspecialchars($p['marker']) . " (" . htmlspecialchars($p['serial_number']) . ")
</option>";

    }
    ?>
  </select>
  <button 
  type="button" 
  onclick="openProductModalFromOrderForm()" 
  style="padding: 6px 12px;">➕
</button>

</div>

<!-- Lista wybranych produktów -->
<div id="selectedProducts" style="margin-top: 15px; display: flex; flex-wrap: wrap; gap: 10px;"></div>

<!-- Ukryte pole do przesłania ID produktów -->
<input type="hidden" name="linked_products_json" id="linkedProductsJson">

<!-- Klient -->
<label>Klient:</label>
<div style="display: flex; align-items: center; gap: 10px;">
  <select name="client_id" id="clientSelect" required>
    <option value="">Wybierz klienta</option>
    <?php
    $result = $mysqli->query("SELECT id, name, company_name FROM clients WHERE type = 'klient' ORDER BY name");
    while ($row = $result->fetch_assoc()) {
      echo "<option value='{$row['id']}'>" . htmlspecialchars($row['name'] . " - " . $row['company_name']) . "</option>";
    }
    ?>
  </select>
  <button type="button" onclick="openClientModal('klient')" style="padding: 6px 12px;">➕</button>
</div>

<!-- Odbiorca -->
<label>Odbiorca:</label>
<div style="display: flex; align-items: center; gap: 10px;">
  <select name="recipient_id" id="recipientSelect" style="flex: 1;">
    <option value="">Wybierz odbiorcę</option>
    <?php
    $result = $mysqli->query("SELECT id, name, company_name FROM clients WHERE type = 'odbiorca' ORDER BY name");
    while ($row = $result->fetch_assoc()) {
      echo "<option value='{$row['id']}'>" . htmlspecialchars($row['name'] . " - " . $row['company_name']) . "</option>";
    }
    ?>
  </select>
  <button type="button" onclick="openClientModal('odbiorca')" style="padding: 6px 12px;">➕</button>
</div>


<label>Wskaż lokalizację na mapie:</label>
<div id="mapContainer" style="height: 300px; margin-bottom: 10px;"></div>

<input type="hidden" name="coordinate_x" id="coordinate_x">
<input type="hidden" name="coordinate_y" id="coordinate_y">


        <?php
        $status_id = 1;
        ?>
      <button type="submit" name="save_order" style="margin-top:18px;">💾 Zapisz zamówienie</button>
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


<!-- Modal dodawania produktu -->
<div class="modal" id="modalProductAdd">
  <div class="modal-content">
    <span class="modal-close" onclick="closeModal('modalProductAdd')">&times;</span>
    <form id="productForm" class="admin-form" method="post" enctype="multipart/form-data">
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

<label for="product_receipt_date">Data odbioru:</label>
<input type="date" name="receipt_date" id="product_receipt_date" class="form-control" autocomplete="off">

<label for="product_warranty_period">Okres gwarancji:</label>
<select name="warranty_period" id="product_warranty_period" class="form-control" autocomplete="off">
  <option value="">-- wybierz --</option>
  <option value="2">2 lata</option>
  <option value="5">5 lat</option>
</select>

<label for="product_warranty_date">Data gwarancji:</label>
<input type="date" name="warranty_date" id="product_warranty_date" readonly class="form-control" style="pointer-events:none;" autocomplete="off">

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

      <label for="handover_protocol">Protokół przekazania:</label>
      <input type="file" name="handover_protocol[]" id="handover_protocol" multiple accept=".pdf" class="form-control" autocomplete="off">

      <label for="declaration_type_files">Deklaracja typu:</label>
      <input type="file" name="declaration_type[]" id="declaration_type_files" multiple accept=".pdf" class="form-control" autocomplete="off">


      <label for="software_version">Wersja oprogramowania:</label>
      <input type="text" name="software_version" id="software_version" class="form-control" autocomplete="off">
      
      <input type="hidden" name="order_id" id="order_id">


      <button type="button" id="submitProductBtn" style="margin-top:18px;">💾 Dodaj produkt</button>

  </div>
</div>




<!-- Modal zmiany statusu
<div class="modal-status" id="modalStatusChange">
  <div class="modal-status-content">
    <button class="modal-status-close" onclick="closeModalStatus()">&times;</button>
    <div class="modal-status-title">Zmień status zamówienia</div>
    <form method="post" id="statusForm" novalidate>
      <input type="hidden" name="order_id" id="modalOrderId">
      <label for="new_status">Nowy status:</label>
      <select name="new_status" id="modalNewStatus" required>
        <?php foreach ($status_map as $sid => $sname): ?>
          <option value="<?= $sid ?>"><?= htmlspecialchars($sname) ?></option>
        <?php endforeach; ?>
      </select>
      <button type="submit" name="change_order_status">Zmień status</button>
    </form>
  </div>
</div> -->

    <!-- Modal podglądu plików -->
    <div class="modal" id="modalFilesPreview" style="display:none;">
      <div class="modal-content" style="max-width:1100px;">
        <span class="modal-close" onclick="closeModal('modalFilesPreview')">&times;</span>
        <div id="filesPreviewList" style="width:100%;padding:48px;font-size:1.1em;"></div>
        <iframe id="filePreviewFrame" src="" style="width:100%;height:700px;border:none;display:none;"></iframe>
      </div>
    </div>

    <!-- Eksport -->
<form method="post" action="export_orders.php" style="display:inline;">
  <button type="submit" name="export_csv">Eksportuj CSV</button>
  <button type="submit" name="export_excel">Eksportuj Excel</button>
  <button type="submit" name="export_pdf">Eksportuj PDF</button>
</form>

<!-- Filtry -->
<div class="filter-bar orders-filter-bar">
  <!-- Szukaj po nazwie zamówienia -->
  <input type="text" id="searchInput" placeholder="Szukaj po nazwie zamówienia..." oninput="filterOrders()">

  <!-- Status -->
  <select id="filterStatus" onchange="filterOrders()">
    <option value="all">Wszystkie statusy</option>
    <?php foreach ($status_map as $sid => $sname): ?>
      <option value="<?= $sid ?>"><?= htmlspecialchars($sname) ?></option>
    <?php endforeach; ?>
  </select>

  <!-- Klient -->
  <select id="filterClient" onchange="filterOrders()">
    <option value="all">Wszyscy klienci</option>
    <?php
    $clientList = [];
    foreach ($orders as $o) {
      if (!empty($o['client_name']) || !empty($o['company_name'])) {
        $label = trim($o['client_name'] . ' - ' . $o['company_name']);
        $clientList[$label] = $label;
      }
    }
    foreach ($clientList as $label): ?>
      <option value="<?= htmlspecialchars($label) ?>"><?= htmlspecialchars($label) ?></option>
    <?php endforeach; ?>
  </select>

  <!-- Odbiorca -->
  <select id="filterRecipient" onchange="filterOrders()">
    <option value="all">Wszyscy odbiorcy</option>
    <?php
    $recipientList = [];
    foreach ($orders as $o) {
      if (!empty($o['recipient_name']) || !empty($o['recipient_company'])) {
        $label = trim($o['recipient_name'] . ' - ' . $o['recipient_company']);
        $recipientList[$label] = $label;
      }
    }
    foreach ($recipientList as $label): ?>
      <option value="<?= htmlspecialchars($label) ?>"><?= htmlspecialchars($label) ?></option>
    <?php endforeach; ?>
  </select>

  <!-- Podłączone produkty -->
  <select id="filterProduct" onchange="filterOrders()">
    <option value="all">Wszystkie produkty</option>
    <?php
    $productList = [];
    foreach ($orders as $o) {
      if (!empty($o['product_names'])) {
        $names = explode(', ', $o['product_names']);
        foreach ($names as $name) {
          $productList[$name] = $name;
        }
      }
    }
    foreach ($productList as $pname): ?>
      <option value="<?= htmlspecialchars($pname) ?>"><?= htmlspecialchars($pname) ?></option>
    <?php endforeach; ?>
  </select>

  <button onclick="resetFilters()">Reset</button>
</div>




<!-- Tabela zamówień -->
<div style="overflow-x:auto; width:100%;">
<table class="orders-table">
  <thead>
    <tr>
      <th class="resizable">Nazwa zamówienia<div class="col-resize-handle"></div></th>
      <th class="resizable">Numer zamówienia<div class="col-resize-handle"></div></th>
      <th class="resizable">Klient<div class="col-resize-handle"></div></th>
      <th class="resizable">Firma<div class="col-resize-handle"></div></th>
      <th class="resizable">Data zamówienia<div class="col-resize-handle"></div></th>
      <th class="resizable status-column">Status<div class="col-resize-handle"></div></th>
      <th class="resizable">Dodatkowe informacje<div class="col-resize-handle"></div></th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($orders as $o):
      // Pobierz wszystkie produkty powiązane z zamówieniem
      $products = [];
      $resProd = $mysqli->query("
        SELECT id, name, marker, serial_number, order_number, order_item_number,
               production_date, receipt_date, warranty_date, invoice_number,
               pdf_path, soft_path, handover_protocol, photos, description, software_version
        FROM eta_products 
        WHERE order_id=" . intval($o['id'])
      );
      while ($p = $resProd->fetch_assoc()) {
          $products[] = $p;
      }
      
      $products = [];
$res = $mysqli->query("
  SELECT p.*, l.quantity
  FROM order_product_links l
  JOIN eta_products p ON l.product_id = p.id
  WHERE l.order_id = {$o['id']}
");
while ($p = $res->fetch_assoc()) {
  $products[] = $p;
}

// --- Przypisanie nazwy statusu z zabezpieczeniem ---
$statusName = isset($status_map[$o['status']]) ? $status_map[$o['status']] : $o['status'];

// --- Ustawienie klasy CSS ---
$statusClass = 'status-other-bg';
if (stripos($statusName, 'otwarty') !== false) {
    $statusClass = 'status-otwarty-bg';
} elseif (stripos($statusName, 'potwierdzony') !== false) {
    $statusClass = 'status-potwierdzony-bg';
} elseif (stripos($statusName, 'w trakcie') !== false) {
    $statusClass = 'status-wtrakcie-bg';
} elseif (stripos($statusName, 'wyprodukowany') !== false) {
    $statusClass = 'status-wyprodukowany-bg';
} elseif (stripos($statusName, 'wysłano') !== false) {
    $statusClass = 'status-wyslano-bg';
} elseif (stripos($statusName, 'dostarczone') !== false) {
    $statusClass = 'status-dostarczone-bg';
} elseif (stripos($statusName, 'anulowany') !== false) {
    $statusClass = 'status-anulowany-bg';
} elseif (stripos($statusName, 'zakończony') !== false) {
    $statusClass = 'status-zakonczony-bg';
}





    ?>

<tr class="orders-row"
  data-id="<?= $o['id'] ?>"
  data-order_name="<?= htmlspecialchars($o['order_name'] ?? '') ?>"
  data-order_code="<?= htmlspecialchars($o['order_code'] ?? '') ?>"
  data-order_item_number="<?= htmlspecialchars($o['order_item_number'] ?? '') ?>"
  data-order_date="<?= htmlspecialchars(substr($o['order_date'],0,10)) ?>"
  data-status="<?= $o['status'] ?>"
  data-statusname="<?= htmlspecialchars($statusName) ?>"
  data-total_items="<?= htmlspecialchars($o['total_items'] ?? '') ?>"
  data-notes="<?= htmlspecialchars($o['notes'] ?? '') ?>"
  data-client="<?= htmlspecialchars($o['client_name'] ?? '') ?>"
  data-company="<?= htmlspecialchars($o['company_name'] ?? '') ?>"
  data-email="<?= htmlspecialchars($o['email'] ?? '') ?>"
  data-phone="<?= htmlspecialchars($o['phone'] ?? '') ?>"
  data-recipient="<?= htmlspecialchars($o['recipient_name'] ?? '') ?>"
  data-recipient_company="<?= htmlspecialchars($o['recipient_company'] ?? '') ?>"
  data-recipient_email="<?= htmlspecialchars($o['recipient_email'] ?? '') ?>"
  data-recipient_phone="<?= htmlspecialchars($o['recipient_phone'] ?? '') ?>"
  data-order_document="<?= htmlspecialchars($o['order_document'] ?? '') ?>"
  data-handover="<?= htmlspecialchars($o['handover_protocol'] ?? '') ?>"
  data-declaration="<?= htmlspecialchars($o['declaration_type'] ?? '') ?>"
  data-products='<?= !empty($products) ? json_encode($products, JSON_HEX_APOS | JSON_HEX_QUOT) : "[]" ?>'
  data-product_names="<?= htmlspecialchars($o['product_names'] ?? '') ?>"
  onclick="window.location.href='products.php?order_id=<?= $o['id'] ?>'"
  style="cursor:pointer;"
>


    <td><?= htmlspecialchars($o['order_name'] ?? '') ?></td>
    <td><?= htmlspecialchars($o['order_code'] ?? '') ?></td>
    <td><?= htmlspecialchars($o['client_name'] ?? '') ?></td>
    <td><?= htmlspecialchars($o['company_name'] ?? '') ?></td>
    <td><?= htmlspecialchars(substr($o['order_date'],0,10)) ?></td>
    <td>
        <span class="status-label <?= $statusClass ?>"
          <?php if ($user_id == 1 || $user_id == 5): ?>
            onclick="openStatusModal(<?= $o['id'] ?>, <?= $o['status'] ?>); event.stopPropagation();"
            style="cursor:pointer;"
          <?php endif; ?>
        ><?= htmlspecialchars($statusName) ?></span>
    </td>
    <td>
        <button type="button" class="admin-add-btn1" onclick="showOrderDetails(this); event.stopPropagation();">Dodatkowe informacje</button>
        <div style="margin-top:8px;">
          <form method="post" enctype="multipart/form-data" style="display:inline;" onclick="event.stopPropagation();">
            <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
            <input type="file" name="handover_protocol_file" accept=".pdf" style="display:none;" onchange="this.form.submit()">
          </form>
        </div>
    </td>
</tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>

<!-- Zamówienia zakończone/anulowane -->
<h3 style="margin-top:36px;">Zamówienia zakończone / anulowane</h3>
<div style="overflow-x:auto; width:100%;">
<table class="orders-table">
  <thead>
    <tr>
      <th class="resizable">Nazwa zamówienia<div class="col-resize-handle"></div></th>
      <th class="resizable">Numer zamówienia<div class="col-resize-handle"></div></th>
      <th class="resizable">Klient<div class="col-resize-handle"></div></th>
      <th class="resizable">Firma<div class="col-resize-handle"></div></th>
      <th class="resizable">Data zamówienia<div class="col-resize-handle"></div></th>
      <th class="resizable status-column">Status<div class="col-resize-handle"></div></th>
      <th class="resizable">Dodatkowe informacje<div class="col-resize-handle"></div></th>
    </tr>
  </thead>
  <tbody>
    <?php foreach ($orders_done as $o): ?>
      <?php
        // Pobierz produkty (nie nadpisuj $products drugi raz)
        $products = [];
        $res = $mysqli->query("
          SELECT p.*, l.quantity
          FROM order_product_links l
          JOIN eta_products p ON l.product_id = p.id
          WHERE l.order_id = " . intval($o['id'])
        );
        while ($p = $res->fetch_assoc()) {
            $products[] = $p;
        }

        // Nazwa statusu
        $statusName = isset($status_map[$o['status']]) ? $status_map[$o['status']] : $o['status'];

        // Klasa CSS statusu
        $statusClass = 'status-other-bg';
        if (stripos($statusName, 'otwarty') !== false) {
            $statusClass = 'status-otwarty-bg';
        } elseif (stripos($statusName, 'potwierdzony') !== false) {
            $statusClass = 'status-potwierdzony-bg';
        } elseif (stripos($statusName, 'w trakcie') !== false) {
            $statusClass = 'status-wtrakcie-bg';
        } elseif (stripos($statusName, 'wyprodukowany') !== false) {
            $statusClass = 'status-wyprodukowany-bg';
        } elseif (stripos($statusName, 'wysłano') !== false) {
            $statusClass = 'status-wyslano-bg';
        } elseif (stripos($statusName, 'dostarczone') !== false) {
            $statusClass = 'status-dostarczone-bg';
        } elseif (stripos($statusName, 'anulowany') !== false) {
            $statusClass = 'status-anulowany-bg';
        } elseif (stripos($statusName, 'zakończony') !== false) {
            $statusClass = 'status-zakonczony-bg';
        }

        // Zbierz handover_protocol: najpierw z zamówienia, potem z produktów
        $handoverList = [];
        if (!empty($o['handover_protocol'])) {
            $handoverList[] = $o['handover_protocol'];
        }
        foreach ($products as $p) {
            if (!empty($p['handover_protocol'])) {
                $handoverList[] = $p['handover_protocol'];
            }
        }
        // Usuń duplikaty i zbuduj ciąg
        $handoverList = array_values(array_unique($handoverList));
        $handoverCombined = implode(', ', $handoverList);

        // JSON produktów (bez znaków psujących atrybuty)
        $productsJson = !empty($products)
          ? json_encode($products, JSON_HEX_APOS | JSON_HEX_QUOT)
          : "[]";
      ?>

      <tr class="orders-row"
        data-id="<?= (int)$o['id'] ?>"
        data-order_name="<?= htmlspecialchars($o['order_name'] ?? '', ENT_QUOTES) ?>"
        data-order_code="<?= htmlspecialchars($o['order_code'] ?? '', ENT_QUOTES) ?>"
        data-order_item_number="<?= htmlspecialchars($o['order_item_number'] ?? '', ENT_QUOTES) ?>"
        data-order_date="<?= htmlspecialchars(substr($o['order_date'], 0, 10) ?? '', ENT_QUOTES) ?>"
        data-status="<?= (int)$o['status'] ?>"
        data-statusname="<?= htmlspecialchars($statusName ?? '', ENT_QUOTES) ?>"
        data-total_items="<?= htmlspecialchars($o['total_items'] ?? '', ENT_QUOTES) ?>"
        data-notes="<?= htmlspecialchars($o['notes'] ?? '', ENT_QUOTES) ?>"
        data-client="<?= htmlspecialchars($o['client_name'] ?? '', ENT_QUOTES) ?>"
        data-company="<?= htmlspecialchars($o['company_name'] ?? '', ENT_QUOTES) ?>"
        data-email="<?= htmlspecialchars($o['email'] ?? '', ENT_QUOTES) ?>"
        data-phone="<?= htmlspecialchars($o['phone'] ?? '', ENT_QUOTES) ?>"
        data-recipient="<?= htmlspecialchars($o['recipient_name'] ?? '', ENT_QUOTES) ?>"
        data-recipient_company="<?= htmlspecialchars($o['recipient_company'] ?? '', ENT_QUOTES) ?>"
        data-recipient_email="<?= htmlspecialchars($o['recipient_email'] ?? '', ENT_QUOTES) ?>"
        data-recipient_phone="<?= htmlspecialchars($o['recipient_phone'] ?? '', ENT_QUOTES) ?>"
        data-order_document="<?= htmlspecialchars($o['order_document'] ?? '', ENT_QUOTES) ?>"
        data-handover="<?= htmlspecialchars($handoverCombined, ENT_QUOTES) ?>"
        data-declaration="<?= htmlspecialchars($o['declaration_type'] ?? '', ENT_QUOTES) ?>"
        data-products='<?= $productsJson ?>'
        data-product_names="<?= htmlspecialchars($o['product_names'] ?? '', ENT_QUOTES) ?>"
        onclick="window.location.href='products.php?order_id=<?= (int)$o['id'] ?>'"
        style="cursor:pointer;"
      >
        <td><?= htmlspecialchars($o['order_name'] ?? '') ?></td>
        <td><?= htmlspecialchars($o['order_code'] ?? '') ?></td>
        <td><?= htmlspecialchars($o['client_name'] ?? '') ?></td>
        <td><?= htmlspecialchars($o['company_name'] ?? '') ?></td>
        <td><?= htmlspecialchars(substr($o['order_date'], 0, 10) ?? '') ?></td>
        <td>
          <span class="status-label <?= $statusClass ?>"
            <?php if ($user_id == 1 || $user_id == 5): ?>
              onclick="openStatusModal(<?= (int)$o['id'] ?>, <?= (int)$o['status'] ?>); event.stopPropagation();"
              style="cursor:pointer;"
            <?php endif; ?>
          ><?= htmlspecialchars($statusName) ?></span>
        </td>
        <td>
          <button type="button" class="admin-add-btn1" onclick="showOrderDetails(this); event.stopPropagation();">Dodatkowe informacje</button>
          <div style="margin-top:8px;">
            <form method="post" enctype="multipart/form-data" style="display:inline;" onclick="event.stopPropagation();">
              <input type="hidden" name="order_id" value="<?= (int)$o['id'] ?>">
              <input type="file" name="handover_protocol_file" accept=".pdf" style="display:none;" onchange="this.form.submit()">
            </form>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
  </tbody>
</table>
</div>




    <!-- Sugerowane braki magazynowe -->
    <div class="missing-list">
      <h3>Sugerowane braki magazynowe potrzebne do wytworzenia finalnego produktu</h3>
      <?php if (empty($components)): ?>
        <p>Brak braków magazynowych.</p>
      <?php else: ?>
        <ul style="list-style:none; padding:0; margin:0;">
          <?php foreach ($components as $c): ?>
            <li>
              <strong><?= htmlspecialchars($c['name']) ?></strong> — brakuje <span style="color:var(--accent); font-weight:bold;"><?= $c['missing'] ?></span> szt. (stan: <?= $c['stock'] ?> / sugerowany: <?= $c['suggested_stock'] ?>)
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>

<!-- Historia zamówień klienta/produktu -->
<!-- Historia zamówień klienta/produktu -->
<div style="margin-top:32px;">
  <h3>Historia zamówień wybranego klienta/produktu</h3>
  <form method="get">
    <select name="history_client_id">
      <option value="">-- Wybierz klienta --</option>
      <?php
      $res = $mysqli->query("SELECT id, name, company_name FROM clients ORDER BY name");
      while ($row = $res->fetch_assoc()) {
          $client_name = htmlspecialchars($row['name'] ?? '');
          $company_name = htmlspecialchars($row['company_name'] ?? '');
          echo '<option value="'.$row['id'].'">'.$client_name.' - '.$company_name.'</option>';
      }
      ?>
    </select>
    <select name="history_product_id">
      <option value="">-- Wybierz produkt --</option>
      <?php
      $res = $mysqli->query("SELECT id, name, serial_number FROM eta_products ORDER BY name");
      while ($row = $res->fetch_assoc()) {
          $product_name = htmlspecialchars($row['name'] ?? '');
          $serial_number = htmlspecialchars($row['serial_number'] ?? '');
          echo '<option value="'.$row['id'].'">'.$product_name.' ('.$serial_number.')</option>';
      }
      ?>
    </select>
    <button type="submit">Pokaż historię</button>
  </form>
<!-- 
  <?php if ($hist): ?>
    <h2>Historia zamówień</h2>
    <table class="orders-table">
      <thead>
        <tr>
          <th>Nazwa zamówienia</th>
          <th>Produkty</th>
          <th>Numery seryjne</th>
          <th>Wyróżnik</th>
          <th>Data zamówienia</th>
          <th>Klient</th>
          <th>Firma</th>
          <th>Notatki</th>
        </tr>
      </thead>
      <tbody>
        <?php
        foreach ($hist as $h):
            // Jeśli masz wiele produktów na zamówienie, możesz grupować po order_id
            $product_names = [];
            $serials = [];
            $markers = [];
            if (!empty($h['products']) && is_array($h['products'])) {
                foreach ($h['products'] as $p) {
                    $product_names[] = htmlspecialchars($p['name'] ?? '');
                    $serials[] = htmlspecialchars($p['serial_number'] ?? '');
                    $markers[] = htmlspecialchars($p['marker'] ?? '');
                }
            } else {
                $product_names[] = htmlspecialchars($h['product_name'] ?? '');
                $serials[] = htmlspecialchars($h['serial_number'] ?? '');
                $markers[] = htmlspecialchars($h['marker'] ?? '');
            }
        ?>
        <tr>
          <td><?= htmlspecialchars($h['order_name'] ?? '') ?></td>
          <td><?= implode(', ', $product_names) ?></td>
          <td><?= implode(', ', $serials) ?></td>
          <td><?= implode(', ', $markers) ?></td>
          <td><?= htmlspecialchars(substr($h['order_date'] ?? '',0,10)) ?></td>
          <td><?= htmlspecialchars($h['client_name'] ?? '') ?></td>
          <td><?= htmlspecialchars($h['company_name'] ?? '') ?></td>
          <td><?= htmlspecialchars($h['notes'] ?? '') ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  <?php else: ?>
    <p>Brak historii do wyświetlenia.</p>
  <?php endif; ?>
</div> -->



<!-- Modal szczegółów zamówienia -->
<div class="modal" id="modalOrderDetails" style="display:none;">
  <div class="modal-content" style="max-width:700px;">
    <span class="modal-close" onclick="closeModalDetails()">&times;</span>
    <h3 style="margin-top:0;">Szczegóły zamówienia</h3>

    <!-- Dane zamówienia -->
    <table style="width:100%;border-collapse:collapse;margin-bottom:16px;" id="orderInfoTable"></table>

    <!-- Select produktu -->
    <div style="margin:12px 0;">
      <label for="productSelect"><strong>Wybierz produkt:</strong></label>
      <select id="productSelect" onchange="updateProductDetails()" style="margin-left:8px;">
      <!-- Opcje zostaną dodane dynamicznie w JS na podstawie data-products -->
      </select>
    </div>

    <!-- Szczegóły produktu -->
    <table style="width:100%;border-collapse:collapse;" id="productDetailsTable"></table>

    <!-- Akcje -->
    <div id="orderDetailsActions" style="margin-top:32px; text-align:center;">
      <form id="handoverUploadForm" method="post" enctype="multipart/form-data" style="display:inline;">
        <input type="hidden" name="order_id" id="modalOrderDetailsOrderId">
        <input type="file" name="handover_protocol_file" accept=".pdf" style="display:none;" onchange="this.form.submit()">
        <button type="button" id="handoverUploadBtn" onclick="document.querySelector('#handoverUploadForm input[type=file]').click()" style="background:none;border:none;cursor:pointer;">
          📄 Prześlij protokół przekazania
        </button>
  </form>
<form id="declarationUploadForm" method="post" enctype="multipart/form-data" style="display:inline;">
  <input type="hidden" name="order_id" id="modalOrderDetailsOrderIdDeclaration">
  <input type="file" name="declaration_type[]" multiple accept=".pdf" style="display:none;" onchange="this.form.submit()">
  <button type="button" id="declarationUploadBtn" onclick="document.querySelector('#declarationUploadForm input[type=file]').click()" style="background:none;border:none;cursor:pointer;">
    📄 Prześlij deklarację typu
  </button>
      </form>
      <br><br>
      <button type="button" onclick="openEditOrderModal(document.getElementById('modalOrderDetailsOrderId').value)" style="margin-left:24px; background:var(--admin-accent); color:#fff; border:none; border-radius:8px; padding:10px 28px; font-size:16px; cursor:pointer;">
        Edytuj
      </button>
    </div>
  </div>
</div>


<!-- Modal edycji zamówienia -->
<div class="modal" id="modalOrderEdit" style="display:none;">
  <div class="modal-content" style="max-width:450px;">
    <span class="modal-close" onclick="closeModalEditOrder()">&times;</span>
    <h3 style="margin-top:0; border-bottom:2px solid var(--accent); padding-bottom:5px;">Edycja zamówienia</h3>

    <?php if ($edit_order): ?>
      <form id="orderEditForm" method="post" class="admin-form" enctype="multipart/form-data">
        <input type="hidden" name="edit_order_id" value="<?= htmlspecialchars($edit_order['id'] ?? '') ?>">
        <!-- Hidden field to trigger status change logic -->
        <input type="hidden" name="change_order_status" value="1">

        <label>Nazwa zamówienia:</label>
        <input type="text" name="edit_order_name" value="<?= htmlspecialchars($edit_order['order_name'] ?? '') ?>" required>

        <label>Numer zamówienia:</label>
        <input type="text" name="edit_order_code" value="<?= htmlspecialchars($edit_order['order_code'] ?? '') ?>">

        <label>Numer zlecenia:</label>
        <input type="text" name="edit_order_item_number" value="<?= htmlspecialchars($edit_order['order_item_number'] ?? '') ?>">

        <label>Data zamówienia:</label>
        <input type="date" name="edit_order_date" value="<?= htmlspecialchars(substr($edit_order['order_date'],0,10)) ?>">

        <label>Data odbioru:</label>
        <input type="date" name="edit_receipt_date" value="<?= htmlspecialchars($edit_order['receipt_date'] ?? '') ?>">

        <label>Okres gwarancji:</label>
        <select name="edit_warranty_period" id="warranty_period">
          <option value="">-- wybierz --</option>
          <option value="2" <?= ($edit_order['warranty_period'] ?? '') == 2 ? 'selected' : '' ?>>2 lata</option>
          <option value="5" <?= ($edit_order['warranty_period'] ?? '') == 5 ? 'selected' : '' ?>>5 lat</option>
        </select>

        <label>Data gwarancji:</label>
        <input type="date" name="edit_warranty_date" value="<?= htmlspecialchars($edit_order['warranty_date'] ?? '') ?>">

        <label>Numer faktury:</label>
        <input type="text" name="edit_invoice_number" value="<?= htmlspecialchars($edit_order['invoice_number'] ?? '') ?>">

        <label>Numer linii kolejowej:</label>
        <input type="text" name="edit_line_number" value="<?= htmlspecialchars($edit_order['line_number'] ?? '') ?>">

        <label>Kilometr:</label>
        <input type="number" step="0.01" name="edit_kilometer" value="<?= htmlspecialchars($edit_order['kilometer'] ?? '') ?>">

        <label>Klient:</label>
        <select name="edit_client_id" required>
          <?php
          $result = $mysqli->query("SELECT id, name, company_name FROM clients WHERE type = 'klient' ORDER BY name");
          while ($row = $result->fetch_assoc()) {
            $selected = ($row['id'] == ($edit_order['client_id'] ?? null)) ? 'selected' : '';
            echo "<option value='{$row['id']}' $selected>" . htmlspecialchars($row['name'] . " - " . $row['company_name']) . "</option>";
          }
          ?>
        </select>

        <label>Odbiorca:</label>
        <select name="edit_recipient_id">
          <option value="">Brak</option>
          <?php
          $result = $mysqli->query("SELECT id, name, company_name FROM clients WHERE type = 'odbiorca' ORDER BY name");
          while ($row = $result->fetch_assoc()) {
            $selected = ($row['id'] == ($edit_order['recipient_id'] ?? null)) ? 'selected' : '';
            echo "<option value='{$row['id']}' $selected>" . htmlspecialchars($row['name'] . " - " . $row['company_name']) . "</option>";
          }
          ?>
        </select>

        <label>Status zamówienia:</label>
        <select name="edit_status" required>
          <?php
          $status_result = $mysqli->query("SELECT id, name FROM order_statuses ORDER BY id");
          while ($status = $status_result->fetch_assoc()) {
            $selected = ($status['id'] == ($edit_order['status'] ?? null)) ? 'selected' : '';
            echo "<option value='{$status['id']}' $selected>" . htmlspecialchars($status['name']) . "</option>";
          }
          ?>
        </select>

        <!-- reszta formularza bez zmian -->
        <label>Ilość sztuk:</label>
        <input type="number" name="edit_total_items" value="<?= htmlspecialchars($edit_order['total_items'] ?? '1') ?>" min="1">

        <!-- Produkty powiązane z zamówieniem (edycja) -->
<label>Produkty powiązane z zamówieniem:</label>

<div class="product-autocomplete-wrapper" style="position:relative;">
    <input 
        type="text" 
        id="productSearchEdit" 
        placeholder="Wyszukaj produkt po nazwie / markerze / numerze seryjnym..."
        oninput="searchProductForEdit(this.value)"
        autocomplete="off"
        style="width:100%; padding:6px;"
    >

    <div id="productSearchResultsEdit"
         class="autocomplete-results"
         style="position:absolute; top:38px; left:0; right:0; background:white; border:1px solid #ccc; z-index:50; display:none; max-height:200px; overflow-y:auto;">
    </div>
</div>

<!-- Lista produktów wybranych -->
<div id="editLinkedProductsList" style="margin-top:10px;"></div>

<input type="hidden" name="linked_products_json" id="linkedProductsJson">


        <label>Notatki:</label>
        <textarea name="edit_notes" style="min-height:60px;"><?= htmlspecialchars($edit_order['notes'] ?? '') ?></textarea>

        <!-- przyciski zapisu i usuwania -->
        <button type="submit" name="save_order_edit" class="admin-add-btn" style="margin-top:18px;">
         Zapisz
        </button>

        <button type="button" class="delete-hold-btn" onmousedown="startHoldDelete(event)" onmouseup="cancelHoldDelete()" onmouseleave="cancelHoldDelete()">
          Usuń zamówienie
          <span class="hold-progress"></span>
        </button>

      </form>
    <?php else: ?>
      <p>Nie wybrano zamówienia do edycji.</p>
    <?php endif; ?>
  </div>
</div>



<!-- Modal szczegółów zamówienia -->
<div class="modal" id="modalOrderDetails" style="display:none;">
  <div class="modal-content" style="max-width:700px;">
    <span class="modal-close" onclick="closeModalDetails()">&times;</span>
    <h3 style="margin-top:0;">Szczegóły zamówienia</h3>

    <!-- Dane zamówienia -->
    <table style="width:100%;border-collapse:collapse;margin-bottom:16px;" id="orderInfoTable"></table>

    <!-- Select produktu -->
    <div style="margin:12px 0;">
      <label for="productSelect"><strong>Wybierz produkt:</strong></label>
      <select id="productSelect" onchange="updateProductDetails()" style="margin-left:8px;">
      <!-- Opcje zostaną dodane dynamicznie w JS na podstawie data-products -->
      </select>
    </div>

    <!-- Szczegóły produktu -->
    <table style="width:100%;border-collapse:collapse;" id="productDetailsTable"></table>

    <!-- Akcje -->
    <div id="orderDetailsActions" style="margin-top:32px; text-align:center;">
      <form id="handoverUploadForm" method="post" enctype="multipart/form-data" style="display:inline;">
        <input type="hidden" name="order_id" id="modalOrderDetailsOrderId">
        <input type="file" name="handover_protocol_file" accept=".pdf" style="display:none;" onchange="this.form.submit()">
        <button type="button" id="handoverUploadBtn" onclick="document.querySelector('#handoverUploadForm input[type=file]').click()" style="background:none;border:none;cursor:pointer;">
          📄 Prześlij protokół przekazania
        </button>
<form id="declarationUploadForm" method="post" enctype="multipart/form-data" style="display:inline;">
  <input type="hidden" name="order_id" id="modalOrderDetailsOrderIdDeclaration">
  <input type="file" name="declaration_type[]" multiple accept=".pdf" style="display:none;" onchange="this.form.submit()">
  <button type="button" id="declarationUploadBtn" onclick="document.querySelector('#declarationUploadForm input[type=file]').click()" style="background:none;border:none;cursor:pointer;">
    📄 Prześlij deklarację typu
  </button>
      </form>
      <br><br>
      <button type="button" onclick="openEditOrderModal(document.getElementById('modalOrderDetailsOrderId').value)" style="margin-left:24px; background:var(--admin-accent); color:#fff; border:none; border-radius:8px; padding:10px 28px; font-size:16px; cursor:pointer;">
        Edytuj
      </button>
    </div>
  </div>
</div>

<script>
const ALL_PRODUCTS = <?= json_encode($mysqli->query("SELECT id, name, marker, serial_number FROM eta_products ORDER BY name")->fetch_all(MYSQLI_ASSOC)); ?>;

const LINKED_PRODUCTS_EDIT = <?= json_encode($linked_ids ?? []); ?>;

document.addEventListener("DOMContentLoaded", () => {
    renderLinkedProductsOnLoad();
    document.getElementById('orderEditForm').addEventListener('submit', prepareLinkedProductsJson);
});


function searchProductForEdit(query) {
    const box = document.getElementById("productSearchResultsEdit");

    if (query.length < 2) {
        box.style.display = "none";
        return;
    }

    query = query.toLowerCase();

    const filtered = ALL_PRODUCTS.filter(p =>
        p.name.toLowerCase().includes(query) ||
        p.marker.toLowerCase().includes(query) ||
        p.serial_number.toLowerCase().includes(query)
    );

    if (filtered.length === 0) {
        box.innerHTML = "<div style='padding:8px;'>Brak wyników</div>";
        box.style.display = "block";
        return;
    }

    box.innerHTML = filtered.map(p => `
        <div onclick="addProductToEdit(${p.id})"
             style="padding:6px; cursor:pointer; border-bottom:1px solid #eee;">
            <strong>${p.name}</strong> – ${p.marker} (${p.serial_number})
        </div>
    `).join("");

    box.style.display = "block";
}


function addProductToEdit(id) {
    const existing = document.querySelector(`#editLinkedProductsList .linked-product-item[data-id="${id}"]`);
    if (existing) {
        document.getElementById("productSearchEdit").value = "";
        document.getElementById("productSearchResultsEdit").style.display = "none";
        return;
    }

    const p = ALL_PRODUCTS.find(x => x.id == id);
    if (!p) return;

    const container = document.getElementById("editLinkedProductsList");

    const div = document.createElement("div");
    div.className = "linked-product-item";
    div.dataset.id = id;
    div.dataset.quantity = 1;

    div.style = `
        padding:6px 8px; 
        background:#eee; 
        margin-bottom:5px; 
        border-radius:5px; 
        display:flex; 
        justify-content:space-between; 
        align-items:center;
        gap:10px;
    `;

    div.innerHTML = `
        <span>${p.name} – ${p.marker} (${p.serial_number})</span>
        <input type="number" min="1" value="1" style="width:50px;"
               onchange="updateQuantity(${id}, this.value)">
        <button type="button" onclick="removeProductFromEdit(${id})" style="color:red;">✖</button>
    `;

    container.appendChild(div);

    document.getElementById("productSearchEdit").value = "";
    document.getElementById("productSearchResultsEdit").style.display = "none";
}


function removeProductFromEdit(id) {
    const item = document.querySelector(`#editLinkedProductsList .linked-product-item[data-id="${id}"]`);
    if (item) item.remove();
}


function updateQuantity(id, qty) {
    const item = document.querySelector(`#editLinkedProductsList .linked-product-item[data-id="${id}"]`);
    if (item) item.dataset.quantity = qty;
}


function prepareLinkedProductsJson() {
    const items = Array.from(document.querySelectorAll("#editLinkedProductsList .linked-product-item"))
        .map(el => ({
            id: parseInt(el.dataset.id),
            quantity: parseInt(el.dataset.quantity || 1)
        }));

    document.getElementById("linkedProductsJson").value = JSON.stringify(items);
}


function renderLinkedProductsOnLoad() {
    LINKED_PRODUCTS_EDIT.forEach(id => addProductToEdit(id));
}

</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('orderEditForm').addEventListener('submit', prepareLinkedProductsJson);
});

function addProductToEditList() {
    const select = document.getElementById('productSelectEdit');
    const id = select.value;
    if (!id) return;

    // sprawdź, czy już jest na liście
    if (document.querySelector(`#editLinkedProductsList div[data-id="${id}"]`)) {
        select.value = "";
        return;
    }

    const option = select.options[select.selectedIndex];
    const name = option.dataset.name;
    const marker = option.dataset.marker;
    const serial = option.dataset.serial;

    const container = document.getElementById("editLinkedProductsList");

    const item = document.createElement("div");
    item.className = "linked-product-item";
    item.dataset.id = id;
    item.dataset.quantity = 1; // domyślna ilość
    item.style = "padding:4px 8px; background:#eee; margin-bottom:4px; border-radius:4px; display:flex; justify-content:space-between; align-items:center; gap:5px;";

    item.innerHTML = `
        <span>${name} - ${marker} (${serial})</span>
        <input type="number" class="product-quantity" value="1" min="1" style="width:50px;" onchange="updateQuantity(${id}, this.value)">
        <button type="button" onclick="removeProductFromEditList(${id})" style="color:red;">✖</button>
        <input type="hidden" name="linked_products[]" value="${id}">
    `;

    container.appendChild(item);
    select.value = "";
}

function updateQuantity(id, value) {
    const item = document.querySelector(`#editLinkedProductsList div[data-id="${id}"]`);
    if (item) item.dataset.quantity = parseInt(value) || 1;
}

function removeProductFromEditList(id) {
    const item = document.querySelector(`#editLinkedProductsList div[data-id="${id}"]`);
    if (item) item.remove();
}

function prepareLinkedProductsJson() {
    const items = document.querySelectorAll('#editLinkedProductsList .linked-product-item');
    const data = Array.from(items).map(el => ({
        id: el.dataset.id,
        quantity: parseInt(el.dataset.quantity || 1)
    }));
    document.getElementById('linkedProductsJson').value = JSON.stringify(data);
}
function updateLinkedProductsJson() {
    const list = document.querySelectorAll('#editLinkedProductsList .linked-product-item');
    const arr = Array.from(list).map(el => ({
        id: parseInt(el.dataset.id),
        quantity: parseInt(el.querySelector('input[name="quantity"]')?.value || 1)
    }));
    document.getElementById('linkedProductsJson').value = JSON.stringify(arr);
}

// Wywołaj przy submit formularza:
document.getElementById('orderEditForm').addEventListener('submit', function() {
    updateLinkedProductsJson();
});

</script>

<script>
  document.addEventListener('DOMContentLoaded', function() {
  <?php if (isset($_GET['handover_uploaded'])): ?>
    showAlert('Protokół przekazania został przesłany!');
  <?php endif; ?>
});
</script>
<?php if (isset($_GET['edit_order_id']) && $edit_order): ?>
<script>
  // Otwórz modal edycji automatycznie po załadowaniu strony, jeśli jest edit_order_id
  document.addEventListener('DOMContentLoaded', function() {
    document.getElementById('modalOrderEdit').style.display = 'block';
    document.body.style.overflow = 'hidden';
    initEditMap(); // <-- dodaj to wywołanie!
  });
</script>
<?php endif; ?>

</main>
<!-- Wyszukiwarka do modalu edycji produktów powiązanych z zamówieniem -->
<script>
  document.getElementById('productSearch').addEventListener('input', function() {
    const filter = this.value.toLowerCase();
    document.querySelectorAll('#linkedProductsContainer .linked-product-item').forEach(function(item) {
        const name = item.dataset.name;
        const marker = item.dataset.marker;
        const serial = item.dataset.serial;

        if (name.includes(filter) || marker.includes(filter) || serial.includes(filter)) {
            item.style.display = '';
        } else {
            item.style.display = 'none';
        }
    });
});

</script>
<script>
document.addEventListener("DOMContentLoaded", function () {
  const receiptDateField = document.getElementById("receipt_date");
  const warrantyPeriodField = document.getElementById("warranty_period");
  const warrantyDateField = document.getElementById("warranty_date");

  function updateWarrantyDate() {
    const receipt = receiptDateField.value;
    const period = warrantyPeriodField.value;

    if (receipt && period) {
      const d = new Date(receipt);
      d.setFullYear(d.getFullYear() + parseInt(period));
      const iso = d.toISOString().split("T")[0];
      warrantyDateField.value = iso;
      console.log("✅ Data gwarancji obliczona:", iso);
    } else {
      warrantyDateField.value = "";
      console.log("⚠️ Brak danych do obliczenia gwarancji");
    }
  }

  receiptDateField.addEventListener("change", updateWarrantyDate);
  warrantyPeriodField.addEventListener("change", updateWarrantyDate);
});
</script>
<script>
document.addEventListener("DOMContentLoaded", function () {
  const receipt = document.getElementById('product_receipt_date');
  const period = document.getElementById('product_warranty_period');
  const warrantyField = document.getElementById('product_warranty_date');

  function updateWarrantyDate() {
    if (receipt && period && warrantyField && receipt.value && period.value) {
      const d = new Date(receipt.value);
      d.setFullYear(d.getFullYear() + parseInt(period.value));
      warrantyField.value = d.toISOString().split('T')[0];
    } else if (warrantyField) {
      warrantyField.value = '';
    }
  }

  if (receipt && period && warrantyField) {
    receipt.addEventListener('change', updateWarrantyDate);
    period.addEventListener('change', updateWarrantyDate);
  }
});
</script>

<script>
document.addEventListener("DOMContentLoaded", function () {
    const receiptDateField = document.querySelector("input[name='edit_receipt_date']");
    const warrantyPeriodField = document.querySelector("select[name='edit_warranty_period']");
    const warrantyDateField = document.querySelector("input[name='edit_warranty_date']");

    function updateWarrantyDate() {
        if (receiptDateField.value && warrantyPeriodField.value) {
            const d = new Date(receiptDateField.value);
            d.setFullYear(d.getFullYear() + parseInt(warrantyPeriodField.value));
            warrantyDateField.value = d.toISOString().split("T")[0];
        } else {
            warrantyDateField.value = "";
        }
    }

    if (receiptDateField && warrantyPeriodField && warrantyDateField) {
        receiptDateField.addEventListener("change", updateWarrantyDate);
        warrantyPeriodField.addEventListener("change", updateWarrantyDate);
    }
});
</script>


<script>
document.addEventListener("DOMContentLoaded", function () {
  const clientForm = document.getElementById("clientForm");
  const submitBtn = document.getElementById("submitClientBtn");

  submitBtn.addEventListener("click", function () {
    const fd = new FormData(clientForm);
    fd.append("add_client_ajax", "1");

    fetch("orders.php", {
      method: "POST",
      body: fd
    })
    .then(res => res.json())
    .then(data => {
      if (data.success && data.client) {
        const target = document.getElementById("client_target").value;
        const option = document.createElement("option");
        option.value = data.client.id;
        option.textContent = `${data.client.name} - ${data.client.company}`;
        option.selected = true;

        if (target === "klient") {
          document.getElementById("clientSelect").appendChild(option);
        } else if (target === "odbiorca") {
          document.getElementById("recipientSelect").appendChild(option);
        }

        closeModal("modalClientAdd");
        clientForm.reset();
      } else {
        alert("❌ Błąd: " + data.message);
      }
    })
    .catch(err => {
      console.error("❌ Błąd AJAX:", err);
      alert("❌ Wystąpił błąd podczas dodawania klienta.");
    });
  });
});
</script>


<script>
function openClientModal(type) {
  document.getElementById("client_target").value = type;
  document.getElementById("client_type").value = type;
  document.getElementById("modalClientAdd").style.display = "block";
}
</script>


</body>
<script>
var miniMapOrder;

function initMiniMapOrder() {
  if (miniMapOrder) return;
  const mapDiv = document.getElementById('miniMapOrder');
  if (!mapDiv) return;

  miniMapOrder = L.map('miniMapOrder').setView([52.2297, 21.0122], 13);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(miniMapOrder);

  let marker = null;
  miniMapOrder.on('click', function(e) {
    const lat = e.latlng.lat.toFixed(6);
    const lng = e.latlng.lng.toFixed(6);

    if (marker) marker.setLatLng(e.latlng);
    else marker = L.marker(e.latlng).addTo(miniMapOrder);

    const markerX = document.getElementById('marker_x');
    const markerY = document.getElementById('marker_y');
    if(markerX) markerX.value = lat;
    if(markerY) markerY.value = lng;
  });
}

// Otwarcie i zamknięcie modali
function openModal(id) {
  const modal = document.getElementById(id);
  if (!modal) return;
  modal.style.display = 'block';

  // Jeśli otwieramy modal z mapą, odśwież rozmiar mapy
  if ((id === 'modalOrderAdd' || id === 'editMapContainer') && window.orderMap) {
    setTimeout(() => window.orderMap.invalidateSize(), 300);
  }
  document.body.style.overflow = 'hidden';
}

function closeModal(id) {
  const modal = document.getElementById(id);
  if (!modal) return;
  modal.style.display = 'none';
  document.body.style.overflow = '';
}

// // Modal statusu
// function openStatusModal(orderId, currentStatus) {
//   const modal = document.getElementById('modalStatusChange');
//   if (!modal) return;

//   modal.style.display = 'block';
//   document.body.style.overflow = 'hidden';

//   const orderInput = document.getElementById('modalOrderId');
//   const statusSelect = document.getElementById('modalNewStatus');

//   if(orderInput) orderInput.value = orderId;
//   if(statusSelect) {
//     statusSelect.value = currentStatus;
//     // jeśli wartość nie istnieje w select, ustaw pierwszą opcję
//     if(statusSelect.value !== currentStatus.toString()) statusSelect.selectedIndex = 0;
//   }
// }

// function closeModalStatus() {
//   const modal = document.getElementById('modalStatusChange');
//   if(!modal) return;
//   modal.style.display = 'none';
//   document.body.style.overflow = '';
// }

window.openProductModalFromOrder = function() {
  const orderCode = document.getElementById('order_code')?.value || '';
  const orderItemNumber = document.querySelector('input[name="order_item_number"]')?.value || '';
  const receiptDate = document.getElementById('receipt_date')?.value || '';
  const warrantyPeriod = document.getElementById('warranty_period')?.value || '';
  const warrantyDate = document.getElementById('warranty_date')?.value || '';

  const modal = document.getElementById('modalProductAdd');
  if (!modal) return;
  modal.style.display = 'block';

  document.getElementById('order_number').value = orderCode;
  document.getElementById('order_item_number').value = orderItemNumber;
  document.getElementById('product_receipt_date').value = receiptDate;
  document.getElementById('product_warranty_period').value = warrantyPeriod;
  document.getElementById('product_warranty_date').value = warrantyDate;

['order_number','order_item_number','production_date','product_receipt_date','product_warranty_date']
  .forEach(id => {
    const el = document.getElementById(id);
    if(el) {
      el.setAttribute('readonly', true);
      el.style.pointerEvents = 'none';
      el.style.background = '#4c464667';
    }
  });


}

// // Zamknięcie modalu po kliknięciu w tło
// window.addEventListener('click', (e) => {
//   const modalStatus = document.getElementById('modalStatusChange');
//   if(e.target === modalStatus) closeModalStatus();
// });

// Modal zamknięcia przy kliknięciu w tło lub przycisk
document.addEventListener('DOMContentLoaded', () => {
  const modalStatus = document.getElementById('modalStatusChange');
  if(modalStatus) {
    const closeBtn = modalStatus.querySelector('.modal-status-close');
    if(closeBtn) closeBtn.addEventListener('click', closeModalStatus);

    window.addEventListener('click', (e) => {
      if(e.target === modalStatus) closeModalStatus();
    });
  }

  const modalClient = document.getElementById('modalClientAdd');
  if(modalClient) {
    window.addEventListener('click', (e) => {
      if(e.target === modalClient) closeModal('modalClientAdd');
    });
  }

  // ALERTY po utworzeniu zamówienia i zmianie statusu
  <?php if (isset($_GET['added'])): ?>
    showAlert('Zamówienie zostało utworzone!');
  <?php endif; ?>
  <?php if (isset($_GET['done'])): ?>
    showAlert('Status zamówienia został zmieniony!<?php if (isset($_GET['info'])) echo "<br>" . htmlspecialchars(urldecode($_GET['info'])); ?>');
  <?php endif; ?>
  <?php if (isset($_GET['client_added'])): ?>
    showAlert('Klient został dodany!');
  <?php endif; ?>
});

// Mapa edycji zamówienia
function initEditMap() {
  const mapContainer = document.getElementById('editMapContainer');
  if(!mapContainer || mapContainer.dataset.initialized) return;

  let lng = parseFloat(document.getElementById('edit_coordinate_x')?.value);
  let lat = parseFloat(document.getElementById('edit_coordinate_y')?.value);

  if(!isFinite(lat) || !isFinite(lng)) { lat = 50.3; lng = 18.7; }

  const map = L.map('editMapContainer').setView([lat, lng], 13);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);

  let marker = null;

  if(isFinite(lat) && isFinite(lng) && lat !== 0 && lng !== 0) {
    marker = L.marker([lat, lng], { draggable: true }).addTo(map);
    marker.on('dragend', () => {
      const pos = marker.getLatLng();
      document.getElementById('edit_coordinate_x').value = pos.lng.toFixed(6);
      document.getElementById('edit_coordinate_y').value = pos.lat.toFixed(6);
    });
  }

  map.on('click', function(e) {
    const latClick = e.latlng.lat.toFixed(6);
    const lngClick = e.latlng.lng.toFixed(6);

    document.getElementById('edit_coordinate_x').value = lngClick;
    document.getElementById('edit_coordinate_y').value = latClick;

    if(marker) marker.setLatLng([latClick, lngClick]);
    else {
      marker = L.marker([latClick, lngClick], { draggable: true }).addTo(map);
      marker.on('dragend', () => {
        const pos = marker.getLatLng();
        document.getElementById('edit_coordinate_x').value = pos.lng.toFixed(6);
        document.getElementById('edit_coordinate_y').value = pos.lat.toFixed(6);
      });
    }
  });

  mapContainer.dataset.initialized = 'true';
}
</script>


<script src="../scripts/scripts.js"></script>
<script>
// Kolumny resizable
document.addEventListener('DOMContentLoaded', function() {
  const table = document.querySelector('.orders-table');
  let ths = table.querySelectorAll('th.resizable');
  let startX, startWidth, resizingTh;

  ths.forEach(function(th) {
    let handle = th.querySelector('.col-resize-handle');
    handle.addEventListener('mousedown', function(e) {
      resizingTh = th;
      startX = e.pageX;
      startWidth = th.offsetWidth;
      th.classList.add('resizing');
      document.body.style.cursor = 'col-resize';
      document.addEventListener('mousemove', onMouseMove);
      document.addEventListener('mouseup', onMouseUp);
      e.preventDefault();
      e.stopPropagation();
    });
  });

  function onMouseMove(e) {
    if (!resizingTh) return;
    let diff = e.pageX - startX;
    let newWidth = Math.max(40, startWidth + diff);
    resizingTh.style.width = newWidth + 'px';
    // Dopasuj td w tej kolumnie
    let idx = Array.from(resizingTh.parentNode.children).indexOf(resizingTh);
    document.querySelectorAll('.orders-table tr').forEach(function(row) {
      let td = row.children[idx];
      if (td) td.style.width = newWidth + 'px';
    });
  }
  function onMouseUp(e) {
    if (resizingTh) {
      resizingTh.classList.remove('resizing');
      resizingTh = null;
      document.body.style.cursor = '';
      document.removeEventListener('mousemove', onMouseMove);
      document.removeEventListener('mouseup', onMouseUp);
    }
  }
});
function showFilesPreview(el) {
  const row = el.closest("tr");
  const pdfStr = row.dataset.pdf || "";
  const softStr = row.dataset.soft || "";
  const handoverStr = row.dataset.handover || "";
  const declarationStr = row.dataset.declaration || ""; // nowa linia
  const pdfFiles = pdfStr.split("|").filter(f => f.trim() !== "");
  const softFiles = softStr.split("|").filter(f => f.trim() !== "");
  const handoverFiles = handoverStr.split("|").filter(f => f.trim() !== "");
  const declarationFiles = declarationStr.split("|").filter(f => f.trim() !== ""); // nowa linia
  const listDiv = document.getElementById("filesPreviewList");
  const frame = document.getElementById("filePreviewFrame");

  listDiv.innerHTML = "";
  frame.style.display = "none";
  frame.src = "";

  if (pdfFiles.length === 0 && softFiles.length === 0 && handoverFiles.length === 0 && declarationFiles.length === 0) {
    listDiv.innerHTML = "<p>Brak plików do podglądu</p>";
  } else {
    if (pdfFiles.length > 0) {
      const docsTitle = document.createElement("strong");
      docsTitle.textContent = "Dokumentacja techniczna:";
      listDiv.appendChild(docsTitle);
      pdfFiles.forEach((file) => {
        const ext = file.split(".").pop().toLowerCase();
        const btn = document.createElement("button");
        btn.type = "button";
        btn.style.margin = "4px";
        btn.textContent = file.split('/').pop();
        btn.onclick = () => {
          if (['pdf','jpg','jpeg','png','gif'].includes(ext)) {
            frame.src = file;
            frame.style.display = "block";
          } else if (['doc','docx','xls','xlsx'].includes(ext)) {
            frame.src = "https://view.officeapps.live.com/op/embed.aspx?src=" + encodeURIComponent(window.location.origin + '/' + file);
            frame.style.display = "block";
          } else {
            frame.style.display = "none";
          }
        };
        listDiv.appendChild(btn);
      });
    }

    if (softFiles.length > 0) {
      const softTitle = document.createElement("strong");
      softTitle.textContent = "Software:";
      listDiv.appendChild(document.createElement("br"));
      listDiv.appendChild(softTitle);
      softFiles.forEach((file) => {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.style.margin = "4px";
        btn.textContent = file.split('/').pop();
        btn.onclick = () => window.open(file, '_blank');
        listDiv.appendChild(btn);
      });
    }

    if (handoverFiles.length > 0) {
      const handoverTitle = document.createElement("strong");
      handoverTitle.textContent = "Protokół przekazania:";
      listDiv.appendChild(document.createElement("br"));
      listDiv.appendChild(handoverTitle);
      handoverFiles.forEach((file) => {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.style.margin = "4px";
        btn.textContent = file.split('/').pop();
        btn.onclick = () => window.open(file, '_blank');
        listDiv.appendChild(btn);
      });
    }

    if (declarationFiles.length > 0) { // nowa sekcja
      const declarationTitle = document.createElement("strong");
      declarationTitle.textContent = "Deklaracje typu:";
      listDiv.appendChild(document.createElement("br"));
      listDiv.appendChild(declarationTitle);
      declarationFiles.forEach((file) => {
        const btn = document.createElement("button");
        btn.type = "button";
        btn.style.margin = "4px";
        btn.textContent = file.split('/').pop();
        btn.onclick = () => window.open(file, '_blank');
        listDiv.appendChild(btn);
      });
    }
  }

  document.getElementById("modalFilesPreview").style.display = "block";
}


function showOrderDetails(el) {
  const row = el.closest("tr");
  const fields = [
    { label: "ID", value: row.dataset.id },
    { label: "Produkt", value: row.dataset.product },
    { label: "Numer seryjny", value: row.dataset.serial },
    { label: "Marker", value: row.dataset.marker },
    { label: "Numer zamówienia", value: row.dataset.order_code },
    { label: "Numer zlecenia", value: row.dataset.order_item_number },
    { label: "Data zamówienia", value: row.dataset.order_date },
    { label: "Data produkcji", value: row.dataset.production_date },
    { label: "Data odbioru", value: row.dataset.receipt_date },
    { label: "Data gwarancji", value: row.dataset.warranty_date },
    { label: "Numer faktury", value: row.dataset.invoice_number },
    { label: "Dokumentacja techniczna", value: (row.dataset.pdf||'').split('|').filter(f=>f).map(f=>'<a href="'+f+'" target="_blank">'+f.split('/').pop()+'</a>').join('<br>') },
    { label: "Software", value: (row.dataset.soft||'').split('|').filter(f=>f).map(f=>'<a href="'+f+'" target="_blank">'+f.split('/').pop()+'</a>').join('<br>') },
    { label: "Protokół przekazania", value: (row.dataset.handover||'').split('|').filter(f=>f).map(f=>'<a href="'+f+'" target="_blank">'+f.split('/').pop()+'</a>').join('<br>') },
    // { label: "Deklaracja typu", value: (row.dataset.declaration || '').split('|').filter(f => f).map(f => '<a href="'+f+'" target="_blank">'+f.split('/').pop()+'</a>').join('<br>')},
    { label: "Ilość", value: row.dataset.total_items },
    { label: "Status", value: row.dataset.statusname },
    { label: "Notatki", value: row.dataset.notes },
    { label: "Klient", value: row.dataset.client },
    { label: "Firma", value: row.dataset.company },
    { label: "Email", value: row.dataset.email },
    { label: "Telefon", value: row.dataset.phone },
    { label: "Produkt nadrzędny", value: row.dataset.parent }
  ];
  let html = "";
  fields.forEach(f => {
    html += `<tr><th class="order-details-label">${f.label}</th><td class="order-details-value">${f.value || ''}</td></tr>`;
  });
document.getElementById("orderDetailsTable").innerHTML = html;
document.getElementById("modalOrderDetailsOrderId").value = row.dataset.id;
document.getElementById("modalOrderDetailsOrderIdDeclaration").value = row.dataset.id; // <-- dopisane
const handoverFiles = (row.dataset.handover||'').split('|').filter(f=>f);
document.getElementById("handoverUploadBtn").style.display = handoverFiles.length === 0 ? "inline-block" : "none";
document.getElementById("handoverUploadForm").style.display = handoverFiles.length === 0 ? "inline" : "none";
document.getElementById("modalOrderDetails").style.display = "block";
document.body.style.overflow = 'hidden';

}

function closeModalDetails() {
  document.getElementById("modalOrderDetails").style.display = "none";
  document.body.style.overflow = '';
}

// Funkcja przekierowująca po kliknięciu "Edytuj"
function openEditOrderModal(orderId) {
  window.location.href = "orders.php?edit_order_id=" + encodeURIComponent(orderId);
}

function closeModalEditOrder() {
  const modal = document.getElementById("modalOrderEdit");
  if (modal) {
    modal.style.display = "none";
    document.body.style.overflow = "";
  }
}

function initEditProducts(productsJson) {
  try {
    selectedProductsEdit = JSON.parse(productsJson || '[]');
    if (!Array.isArray(selectedProductsEdit)) selectedProductsEdit = [];
  } catch(e) {
    selectedProductsEdit = [];
  }
  updateProductEditCards();
}

// Funkcja otwierająca modal edycji z wiersza tabeli
function openEditOrderModalByRow(row) {
  const modal = document.getElementById('modalOrderEdit');
  if (!modal) return;

  const data = row.dataset;

  document.querySelector('input[name="edit_order_id"]').value = data.id || '';
  document.querySelector('input[name="edit_order_code"]').value = data.order_code || '';
  document.querySelector('input[name="edit_order_item_number"]').value = data.order_item_number || '';
  document.querySelector('input[name="edit_receipt_date"]').value = data.receipt_date || '';
  document.querySelector('input[name="edit_warranty_date"]').value = data.warranty_date || '';

  // Wczytaj produkty już przypisane bez ponownego podłączania
  initEditProducts(data.products);

  modal.style.display = 'block';
  document.body.style.overflow = 'hidden';
}

// Funkcja do wyświetlenia podpowiedzi o przypisanych produktach
function showLinkedProductsHint() {
  const hintDiv = document.getElementById('linkedProductsHint');
  if (!selectedProductsEdit || selectedProductsEdit.length === 0) {
    hintDiv.textContent = "Nie podłączono jeszcze żadnych produktów.";
    return;
  }
  const names = selectedProductsEdit.map(p => p.name).join(', ');
  hintDiv.textContent = `Te produkty są już powiązane z zamówieniem: ${names}`;
}

// Funkcja otwierająca modal edycji z wiersza tabeli
function openEditOrderModalByRow(row) {
  const modal = document.getElementById('modalOrderEdit');
  if (!modal) return;

  const data = row.dataset;

  document.querySelector('input[name="edit_order_id"]').value = data.id || '';
  document.querySelector('input[name="edit_order_code"]').value = data.order_code || '';
  document.querySelector('input[name="edit_order_item_number"]').value = data.order_item_number || '';
  document.querySelector('input[name="edit_receipt_date"]').value = data.receipt_date || '';
  document.querySelector('input[name="edit_warranty_date"]').value = data.warranty_date || '';

  // Wczytaj produkty już przypisane
  initEditProducts(data.products);

  // Wyświetl podpowiedź o istniejących produktach
  showLinkedProductsHint();

  modal.style.display = 'block';
  document.body.style.overflow = 'hidden';
}

// Jeśli dodajesz/usuwać produkty w select, odśwież hint
function updateProductEditCards() {
  // ...istniejący kod do aktualizacji wyświetlanych produktów...
  
  // po aktualizacji wyświetl hint
  showLinkedProductsHint();
}

  
</script>


<script>
  // Wyłącz wymagane pola, gdy modal produktu jest zamknięty
document.querySelectorAll('#modalProductAdd input[required]').forEach(el => {
  el.disabled = true;
});

// Włącz je po otwarciu
function openProductModal() {
  document.getElementById('modalProductAdd').style.display = 'block';
  document.querySelectorAll('#modalProductAdd input[required]').forEach(el => {
    el.disabled = false;
  });
}

// Wyłącz z powrotem przy zamknięciu
function closeModalProductAdd() {
  document.getElementById('modalProductAdd').style.display = 'none';
  document.querySelectorAll('#modalProductAdd input[required]').forEach(el => {
    el.disabled = true;
  });
}

// ====== OTWIERANIE MODALU PRODUKTU Z FORMULARZA ZAMÓWIENIA ======
function openProductModalFromOrderForm() {
  const modal = document.getElementById("modalProductAdd");
  if (!modal) {
    console.error("Nie znaleziono modalu 'modalProductAdd'");
    return;
  }

  const form = modal.querySelector("form");
  if (!form) {
    console.error("Brak formularza w modalu produktu");
    return;
  }

  form.reset();
  modal.querySelectorAll("input[required]").forEach(el => el.disabled = false);

  // Pobranie danych z formularza zamówienia
  const orderCode = document.querySelector("input[name='order_code']")?.value || "";
  const orderItemNumber = document.querySelector("input[name='order_item_number']")?.value || "";
  const orderDate = document.querySelector("input[name='order_date']")?.value || "";
  const receiptDate = document.querySelector("input[name='receipt_date']")?.value || "";
  const warrantyDate = document.querySelector("input[name='warranty_date']")?.value || "";
  const warrantyPeriod = document.querySelector("select[name='warranty_period']")?.value || "";

  // Uzupełnienie formularza produktu
  const setValue = (selector, value) => {
    const el = form.querySelector(selector);
    if (el) el.value = value;
  };

  setValue("input[name='order_number']", orderCode);
  setValue("input[name='order_item_number']", orderItemNumber);
  setValue("input[name='production_date']", orderDate);
  setValue("input[name='product_receipt_date']", receiptDate);
  setValue("input[name='product_warranty_date']", warrantyDate);

  // okres gwarancji – tylko sugerowany, bez blokowania
  const warrantySelect = form.querySelector("select[name='warranty_period']");
  if (warrantySelect && warrantyPeriod) {
    warrantySelect.value = warrantyPeriod;
  }

  // Zablokowanie tylko pól pochodzących z zamówienia
  [
    "order_number",
    "order_item_number",
    "production_date",
    "product_receipt_date",
    "product_warranty_date"
  ].forEach(name => {
    const el = form.querySelector(`input[name='${name}']`);
    if (el) {
      el.readOnly = true;
      el.style.pointerEvents = "none";
      el.style.background = "#4c464667";
    }
  });

  modal.style.display = "block";
}


</script>


<script>
let selectedProducts = [];
let currentProducts = [];

// --- Dodawanie nowych produktów ---
function addProductToList() {
  const select = document.getElementById('productSelectAdd');
  const productId = select.value;
  if (!productId || selectedProducts.some(p => p.id === productId)) return;

  selectedProducts.push({ id: productId, quantity: 1 });
  updateProductCards();
}

function removeProduct(id) {
  selectedProducts = selectedProducts.filter(p => p.id !== id);
  updateProductCards();
}

function updateProductCards() {
  const container = document.getElementById('selectedProducts');
  container.innerHTML = '';

  selectedProducts.forEach(prod => {
    const option = document.querySelector(`#productSelectAdd option[value="${prod.id}"]`);
    const name = option.getAttribute('data-name');
    const order = option.getAttribute('data-order');

    const card = document.createElement('div');
    card.className = 'product-card';
    card.setAttribute('data-product-id', prod.id);
    card.innerHTML = `
      <span>${name}</span> (${order})<br>
      Ilość: <input type="number" value="${prod.quantity}" min="1" style="width:60px;" class="product-qty" data-id="${prod.id}">
      <button onclick="removeProduct('${prod.id}')">✕</button>
    `;
    container.appendChild(card);
  });

  document.getElementById('linkedProductsJson').value = JSON.stringify(selectedProducts);
}

document.addEventListener('input', function(e) {
  if (e.target.classList.contains('product-qty')) {
    const id = e.target.getAttribute('data-id');
    const qty = parseInt(e.target.value) || 1;
    const prod = selectedProducts.find(p => p.id === id);
    if (prod) {
      prod.quantity = qty;
      document.getElementById('linkedProductsJson').value = JSON.stringify(selectedProducts);
    }
  }
});

// --- Edycja zamówienia: obsługa produktów ---
let selectedProductsEdit = [];

function addProductToEditList() {
  const select = document.getElementById('productSelectEdit');
  const productId = select.value;
  if (!productId || selectedProductsEdit.some(p => p.id === productId)) return;

  const option = select.options[select.selectedIndex];
  const product = {
    id: productId,
    name: option.dataset.name,
    order_number: option.dataset.order,
    marker: option.dataset.marker,
    serial_number: option.dataset.serial
  };

  selectedProductsEdit.push(product);
  updateProductEditCards();
}

function removeProductFromEditList(id) {
  selectedProductsEdit = selectedProductsEdit.filter(p => p.id !== id);
  updateProductEditCards();
}

function updateProductEditCards() {
  const container = document.getElementById('selectedProductsEdit');
  const linkedInput = document.getElementById('linkedProductsJsonEdit');
  if (!container || !linkedInput) return; // 🔹 jeśli któregoś brakuje – nie rób nic


  selectedProductsEdit.forEach(prod => {
    const card = document.createElement('div');
    card.className = 'product-card';
    card.setAttribute('data-product-id', prod.id);
    card.innerHTML = `
      <span>${prod.name}</span><br>
      <button type="button" onclick="removeProductFromEditList('${prod.id}')">✕</button>
    `;
    container.appendChild(card);
  });

  linkedInput.value = JSON.stringify(selectedProductsEdit);

  // 🔹 aktualizacja hint
  const hintDiv = document.getElementById('linkedProductsHint');
  if (selectedProductsEdit.length === 0) {
    hintDiv.textContent = "Nie podłączono jeszcze żadnych produktów.";
  } else {
    hintDiv.textContent = `Te produkty są już powiązane z zamówieniem: ${selectedProductsEdit.map(p => p.name).join(', ')}`;
  }
}

// Inicjalizacja przy otwarciu modalu edycji
document.addEventListener('DOMContentLoaded', () => {
  try {
    selectedProductsEdit = JSON.parse(document.getElementById('linkedProductsJsonEdit')?.value || '[]');
  } catch(e) {
    selectedProductsEdit = [];
  }
  updateProductEditCards();
});

// --- Wyświetlanie szczegółów zamówienia ---
function showOrderDetails(el) {
  const row = el.closest("tr");
  const data = row.dataset;

const orderFields = [
    { label: "ID", value: data.id },
    { label: "Nazwa zamówienia", value: data.order_name },
    { label: "Numer zamówienia", value: data.order_code },
    { label: "Numer zlecenia", value: data.order_item_number },
    { label: "Data zamówienia", value: data.order_date },
    { label: "Ilość", value: data.total_items },
    { label: "Status", value: data.statusname },
    { label: "Notatki", value: data.notes },
    { label: "Klient", value: data.client },
    { label: "Firma klienta", value: data.company },
    { label: "Email klienta", value: data.email },
    { label: "Telefon klienta", value: data.phone },
    { label: "Odbiorca", value: data.recipient },
    { label: "Firma odbiorcy", value: data.recipient_company },
    { label: "Email odbiorcy", value: data.recipient_email },
    { label: "Telefon odbiorcy", value: data.recipient_phone },
    {
        label: "Dokument zamówienia",
        value: (data.order_document || '')
            .split('|')
            .filter(f => f)
            .map(f => '<a href="' + f + '" target="_blank">' + f.split('/').pop() + '</a>')
            .join('<br>')
    },
    {
        label: "Protokół przekazania",
        value: (data.handover || '')
            .split('|')
            .filter(f => f)
            .map(f => '<a href="' + f + '" target="_blank">' + f.split('/').pop() + '</a>')
            .join('<br>')
    },
{
    label: "Deklaracja typu",
    value: (data.declaration || '')
        .split('|')
        .filter(f => f)
        .map(f => '<a href="' + f + '" target="_blank">' + f.split('/').pop() + '</a>')
        .join('<br>')
}
];
document.getElementById("modalOrderDetailsOrderId").value = row.dataset.id;
document.getElementById("modalOrderDetailsOrderIdDeclaration").value = row.dataset.id; // <-- dopisane

  const orderTable = document.getElementById("orderInfoTable");
  orderTable.innerHTML = "";
  orderFields.forEach(f => {
    orderTable.innerHTML += `<tr><th style="text-align:left;padding:6px 8px;background:var(--list-header-bg);width:160px;">${f.label}</th><td style="padding:6px 8px;">${f.value||''}</td></tr>`;
  });

  try {
    currentProducts = JSON.parse(row.dataset.products || "[]");
    if (!Array.isArray(currentProducts)) currentProducts = [];
  } catch(e) {
    currentProducts = [];
  }

  const select = document.getElementById("productSelect");
  select.innerHTML = "";
  currentProducts.forEach((p, idx) => {
    const opt = document.createElement("option");
    opt.value = idx;
    opt.textContent = p.name + (p.serial_number ? " ("+p.serial_number+")" : "");
    select.appendChild(opt);
  });

  if (currentProducts.length > 0) {
    select.value = 0;
    updateProductDetails();
  } else {
    document.getElementById("productDetailsTable").innerHTML = "<tr><td colspan='2'>Brak produktów</td></tr>";
  }

  document.getElementById("modalOrderDetailsOrderId").value = data.id;
  document.getElementById("modalOrderDetails").style.display = "block";
  document.body.style.overflow = 'hidden';
}

function updateProductDetails() {
  const idx = document.getElementById("productSelect").value;
  const product = currentProducts[idx];
  const table = document.getElementById("productDetailsTable");
  table.innerHTML = "";

  if (!product) return;

  const fields = [
    { label: "Produkt", value: product.name },
    { label: "Numer seryjny", value: product.serial_number },
    { label: "Kategoria", value: product.marker },
    { label: "Numer zamówienia", value: product.order_number },
    { label: "Numer zlecenia", value: product.order_item_number },
    { label: "Data produkcji", value: product.production_date },
    { label: "Data odbioru", value: product.receipt_date },
    { label: "Data gwarancji", value: product.warranty_date },
    { label: "Numer faktury", value: product.invoice_number },
    { label: "Opis", value: product.description },
    { label: "Ilość w zamówieniu", value: product.quantity },
    { label: "Wersja oprogramowania", value: product.software_version },
    { label: "Dokumentacja techniczna", value: (product.pdf_path||'').split('|').filter(f=>f).map(f=>'<a href="'+f+'" target="_blank">'+f.split('/').pop()+'</a>').join('<br>') },
    { label: "Pliki konfiguracyjne", value: (product.soft_path||'').split('|').filter(f=>f).map(f=>'<a href="'+f+'" target="_blank">'+f.split('/').pop()+'</a>').join('<br>') },
    { label: "Deklaracja zgodności", value: (product.conformity_declaration_path||'').split('|').filter(f=>f).map(f=>'<a href="'+f+'" target="_blank">'+f.split('/').pop()+'</a>').join('<br>') },
    { label: "Zdjęcia", value: (product.photos_path||'').split('|').filter(f=>f).map(f=>'<a href="'+f+'" target="_blank">'+f.split('/').pop()+'</a>').join('<br>')},
    { label: "Protokół przekazania", value: (product.handover_protocol||'').split('|').filter(f=>f).map(f=>'<a href="'+f+'" target="_blank">'+f.split('/').pop()+'</a>').join('<br>') }
  ];

  fields.forEach(f => {
    table.innerHTML += `<tr><th style="text-align:left;padding:6px 8px;background:var(--list-header-bg);width:160px;">${f.label}</th><td style="padding:6px 8px;">${f.value||''}</td></tr>`;
  });
}

// --- Zastosowanie zmian do produktów ---
document.getElementById('applyChangesToProducts').addEventListener('click', function() {
  if (!selectedProductsEdit || selectedProductsEdit.length === 0) {
    alert("Brak produktów do aktualizacji.");
    return;
  }

  const orderCode = document.querySelector('input[name="edit_order_code"]').value;
  const receiptDate = document.querySelector('input[name="edit_receipt_date"]').value;
  const warrantyDate = document.querySelector('input[name="edit_warranty_date"]').value;
  const statusId = document.querySelector('select[name="edit_status"]').value;

  selectedProductsEdit.forEach(p => {
    p.order_number = orderCode;
    p.receipt_date = receiptDate;
    p.warranty_date = warrantyDate;
    p.status_id = statusId;
  });

  updateProductEditCards();
  alert("Zmiany zastosowane do wszystkich przypisanych produktów.");
});

document.addEventListener('DOMContentLoaded', () => {
  try {
    const existing = JSON.parse(document.getElementById('linkedProductsJsonEdit')?.value || '[]');
    selectedProductsEdit = existing.map(p => {
      // szukamy pełnych danych w select
      const option = document.querySelector(`#productSelectEdit option[value="${p.id}"]`);
      if (option) {
        return {
          id: p.id,
          name: option.dataset.name,
          order_number: option.dataset.order,
          marker: option.dataset.marker,
          serial_number: option.dataset.serial
        };
      } else {
        return p; // jeśli nie ma w select, zachowaj jak jest
      }
    });
  } catch(e) {
    selectedProductsEdit = [];
  }
  updateProductEditCards();
});

document.addEventListener('DOMContentLoaded', () => {
  const btn = document.getElementById('applyChangesToProducts');
  if (btn) {
    btn.addEventListener('click', () => {
      // kod zmian produktów
    });
  }
});


</script>
<!-- sortowanie tabeli -->
<script>
document.addEventListener('DOMContentLoaded', () => {
  const table = document.querySelector('.orders-table');
  const headers = table.querySelectorAll('th');
  let sortDirection = {};

  headers.forEach((header, index) => {
    sortDirection[index] = 1; // 1 = rosnąco, -1 = malejąco
    header.style.cursor = 'pointer';
    header.addEventListener('click', () => {
      const tbody = table.tBodies[0];
      const rows = Array.from(tbody.querySelectorAll('tr'));

      rows.sort((a, b) => {
        let aText = a.cells[index].textContent.trim();
        let bText = b.cells[index].textContent.trim();

        // Jeśli liczby, porównujemy jako liczby
        if (!isNaN(aText) && !isNaN(bText)) {
          return (parseFloat(aText) - parseFloat(bText)) * sortDirection[index];
        }

        // Porównanie tekstowe (case insensitive)
        return aText.localeCompare(bText, undefined, {numeric: true}) * sortDirection[index];
      });

      // Dodajemy posortowane wiersze z powrotem
      rows.forEach(row => tbody.appendChild(row));

      // Odwracamy kierunek sortowania przy kolejnym kliknięciu
      sortDirection[index] *= -1;
    });
  });
});
</script>


<script>
document.addEventListener('DOMContentLoaded', function () {
  window.orderMap = L.map('mapContainer').setView([50.3, 18.7], 13);

  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap'
  }).addTo(window.orderMap);

  let marker;

  window.orderMap.on('click', function (e) {
    const { lat, lng } = e.latlng;
    document.getElementById('coordinate_x').value = lat;
    document.getElementById('coordinate_y').value = lng;

    if (marker) window.orderMap.removeLayer(marker);
    marker = L.marker(e.latlng).addTo(window.orderMap);
  });
});

document.addEventListener('DOMContentLoaded', function () {
  const miniMapDiv = document.getElementById('miniMapProduct');
  if (!miniMapDiv) return;
  let miniMap = L.map('miniMapProduct').setView([50.3, 18.7], 13);

  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© OpenStreetMap'
  }).addTo(miniMap);

  let marker;

  miniMap.on('click', function (e) {
    const { lat, lng } = e.latlng;
    document.getElementById('marker_x_product').value = lng; // długość geograficzna
    document.getElementById('marker_y_product').value = lat; // szerokość geograficzna

    if (marker) miniMap.removeLayer(marker);
    marker = L.marker([lat, lng]).addTo(miniMap);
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
</script>


<script>
document.addEventListener("DOMContentLoaded", function () {
  const productModal = document.getElementById("modalProductAdd");
  const form = productModal?.querySelector("#productForm");
  const submitBtn = productModal?.querySelector("#submitProductBtn");
  const markerSelect = productModal?.querySelector("#marker_select");
  const markerInput = productModal?.querySelector("#marker_input");
  const serialField = productModal?.querySelector("#serial_number");

  if (!productModal || !form || !submitBtn) return;

  // ====== FUNKCJA GENERUJĄCA NUMER SERYJNY ======
  function updateSerial(marker) {
    if (!marker) return;
    fetch("?get_next_serial=1&marker=" + encodeURIComponent(marker))
      .then(res => res.text())
      .then(serial => serialField.value = serial)
      .catch(err => console.error("❌ Błąd podczas pobierania numeru:", err));
  }

  if (markerSelect) {
    markerSelect.addEventListener("change", function () {
      if (this.value) updateSerial(this.value);
    });
  }

  if (markerInput) {
    markerInput.addEventListener("blur", function () {
      const val = this.value.trim();
      if (val) updateSerial(val);
    });
  }

  // ====== OTWIERANIE MODALU Z ZAMÓWIENIA ======
  window.openProductModalFromOrder = function (order) {
    ["order_number","order_item_number","production_date","product_receipt_date","product_warranty_date"].forEach(id => {
      const el = document.getElementById(id);
      if(el) {
        el.value = order[id] || "";
        el.setAttribute("readonly", true);
        el.style.pointerEvents = "none";
        el.style.background = "#4c464667";
      }
    });

    // odblokowanie nazwy produktu
    const nameInput = document.getElementById("add_name");
    if(nameInput) {
      nameInput.removeAttribute("readonly");
      nameInput.style.pointerEvents = "auto";
      nameInput.style.background = "";
    }

    document.getElementById("order_id").value = order.id || "";
    form.dataset.orderLinked = JSON.stringify(order);
    productModal.style.display = "block";
  };


  // ====== OTWIERANIE MODALU SAMODZIELNE ======
  window.openProductModalStandalone = function () {
    document.getElementById("order_id").value = "";
    ["order_number","order_item_number","production_date","product_receipt_date","product_warranty_date"].forEach(id => {
      const el = document.getElementById(id);
      if(el) {
        el.value = "";
        el.removeAttribute("readonly");
        el.style.pointerEvents = "auto";
        el.style.background = "";
      }
    });
    delete form.dataset.orderLinked;
    productModal.style.display = "block";
  };

  // ====== DODAWANIE PRODUKTU ======
  submitBtn.addEventListener("click", async function () {
    const marker = markerSelect?.value.trim() || markerInput?.value.trim();
    const serial = serialField?.value.trim();

    if (!marker || !serial) {
      alert("⚠️ Wyróżnik i numer seryjny są wymagane.");
      return;
    }

    const fd = new FormData(form);

    if (form.dataset.orderLinked) {
      const order = JSON.parse(form.dataset.orderLinked);
      fd.append("order_id", order.id || "");
      fd.append("order_number", order.order_number || "");
      fd.append("order_item_number", order.order_item_number || "");
      fd.append("production_date", order.production_date || "");
      fd.append("receipt_date", order.receipt_date || "");
      fd.append("warranty_date", order.warranty_date || "");
    }

    fd.append("create_product_ajax", "1");

    try {
      const res = await fetch("orders.php", { method: "POST", body: fd });
      const data = await res.json();

      if (data.success) {
        addProductToSelectedList(
          data.product_id, data.name, data.order_number,
          data.order_item_number, data.production_date,
          data.receipt_date, data.warranty_date
        );
        closeModal("modalProductAdd");
        form.reset();
        if(document.getElementById("markerInputRow")) 
          document.getElementById("markerInputRow").style.display = "none";
      } else {
        alert("❌ Błąd: " + (data.message || "nie udało się dodać produktu."));
      }
    } catch (err) {
      console.error("❌ Błąd AJAX:", err);
      alert("❌ Wystąpił błąd podczas dodawania produktu.");
    }
  });

  // ====== AKTUALIZACJA LISTY WYBRANYCH PRODUKTÓW ======
  window.addProductToSelectedList = function (id, name, orderNumber, orderItemNumber, productionDate, receiptDate, warrantyDate) {
    const container = document.getElementById("selectedProducts");
    const hidden = document.getElementById("linkedProductsJson");
    if(!container || !hidden) return;

    const div = document.createElement("div");
    div.className = "product-tag";
    div.textContent = `${name} (${orderNumber})`;
    div.dataset.id = id;
    div.style.padding = "6px 10px";
    div.style.background = "#eee";
    div.style.borderRadius = "4px";
    container.appendChild(div);

    const current = JSON.parse(hidden.value || "[]");
    current.push({
      id: parseInt(id),
      order_number: orderNumber,
      order_item_number: orderItemNumber,
      production_date: productionDate,
      receipt_date: receiptDate,
      warranty_date: warrantyDate
    });
    hidden.value = JSON.stringify(current);
  };

  // ====== OBSŁUGA PRZYCISKÓW "DODAJ PRODUKT" Z LISTY ZAMÓWIEŃ ======
  document.querySelectorAll(".addProductBtn").forEach(btn => {
    btn.addEventListener("click", () => {
      const order = {
        id: btn.dataset.orderId || "",
        order_number: btn.dataset.orderNumber || "",
        order_item_number: btn.dataset.orderItemNumber || "",
        production_date: btn.dataset.orderDate || "",
      };
      openProductModalFromOrder(order);
    });
  });

});
</script>


<!-- zamykanie modala klikając poza niego -->
<script>
const modals = document.querySelectorAll('.modal');

modals.forEach(modal => {
  modal.addEventListener('click', function(event) {
    if (event.target === modal) {
      modal.style.display = 'none';
      // przywracamy możliwość scrollowania strony
      document.body.style.overflow = '';
    }
  });
});

// Jeśli otwierasz modala przyciskiem
function openModal(modalId) {
  const modal = document.getElementById(modalId);
  modal.style.display = 'block';
  // blokujemy scroll strony
  document.body.style.overflow = 'hidden';
}

</script>


<script>

  const receiptDateField = document.getElementById("receipt_date");
const warrantyPeriodField = document.getElementById("warranty_period");
const warrantyDateField = document.getElementById("warranty_date");

function updateWarrantyDate() {
  if (receiptDateField.value && warrantyPeriodField.value) {
    const d = new Date(receiptDateField.value);
    d.setFullYear(d.getFullYear() + parseInt(warrantyPeriodField.value));
    warrantyDateField.value = d.toISOString().split("T")[0];
  } else {
    warrantyDateField.value = "";
  }
}

if (receiptDateField && warrantyPeriodField && warrantyDateField) {
  receiptDateField.addEventListener("change", updateWarrantyDate);
  warrantyPeriodField.addEventListener("change", updateWarrantyDate);
}


document.addEventListener("DOMContentLoaded", function() {
  const addMarkerBtn = document.getElementById("addMarkerBtn");
  const markerInputRow = document.getElementById("markerInputRow");
  const markerInput = document.getElementById("marker_input");
  const markerSelect = document.getElementById("marker_select");

  addMarkerBtn.addEventListener("click", function() {
    // pokaż/ukryj wiersz z inputem
    if (markerInputRow.style.display === "none") {
      markerInputRow.style.display = "flex";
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
document.addEventListener("DOMContentLoaded", () => {
  // znajdź wszystkie formularze w modalach
  document.querySelectorAll(".modal form").forEach(form => {
    form.addEventListener("submit", e => {
      // tymczasowo wyłącz 'required' w zamkniętych modalach
      document.querySelectorAll(".modal").forEach(modal => {
        if (modal.style.display === "none" || modal.classList.contains("hidden")) {
          modal.querySelectorAll("[required]").forEach(inp => inp.removeAttribute("required"));
        }
      });
    });
  });
});
</script>
<script>
var miniMapOrder;

function initMiniMapOrder() {
  if (miniMapOrder) return;
  const mapDiv = document.getElementById('miniMapOrder');
  if (!mapDiv) return;

  miniMapOrder = L.map('miniMapOrder').setView([52.2297, 21.0122], 13);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(miniMapOrder);

  let marker = null;
  miniMapOrder.on('click', function(e) {
    const lat = e.latlng.lat.toFixed(6);
    const lng = e.latlng.lng.toFixed(6);

    if (marker) marker.setLatLng(e.latlng);
    else marker = L.marker(e.latlng).addTo(miniMapOrder);

    const markerX = document.getElementById('marker_x');
    const markerY = document.getElementById('marker_y');
    if(markerX) markerX.value = lat;
    if(markerY) markerY.value = lng;
  });
}

// Otwarcie i zamknięcie modali
function openModal(id) {
  const modal = document.getElementById(id);
  if (!modal) return;
  modal.style.display = 'block';

  // Jeśli otwieramy modal z mapą, odśwież rozmiar mapy
  if ((id === 'modalOrderAdd' || id === 'editMapContainer') && window.orderMap) {
    setTimeout(() => window.orderMap.invalidateSize(), 300);
  }
  document.body.style.overflow = 'hidden';
}

function closeModal(id) {
  const modal = document.getElementById(id);
  if (!modal) return;
  modal.style.display = 'none';
  document.body.style.overflow = '';
}

// // Modal statusu
// function openStatusModal(orderId, currentStatus) {
//   const modal = document.getElementById('modalStatusChange');
//   if (!modal) return;

//   modal.style.display = 'block';
//   document.body.style.overflow = 'hidden';

//   const orderInput = document.getElementById('modalOrderId');
//   const statusSelect = document.getElementById('modalNewStatus');

//   if(orderInput) orderInput.value = orderId;
//   if(statusSelect) {
//     statusSelect.value = currentStatus;
//     // jeśli wartość nie istnieje w select, ustaw pierwszą opcję
//     if(statusSelect.value !== currentStatus.toString()) statusSelect.selectedIndex = 0;
//   }
// }

// function closeModalStatus() {
//   const modal = document.getElementById('modalStatusChange');
//   if(!modal) return;
//   modal.style.display = 'none';
//   document.body.style.overflow = '';
// }

window.openProductModalFromOrder = function() {
  // Pobierz dane z formularza zamówienia
  const orderCode = document.getElementById('order_code')?.value || '';
  const orderItemNumber = document.querySelector('input[name="order_item_number"]')?.value || '';
  const receiptDate = document.getElementById('receipt_date')?.value || '';
  const warrantyPeriod = document.getElementById('warranty_period')?.value || '';
  const warrantyDate = document.getElementById('warranty_date')?.value || '';

  // Otwórz modal produktu
  const modal = document.getElementById('modalProductAdd');
  if (!modal) return;
  modal.style.display = 'block';

  // Uzupełnij pola w modalu produktu
  document.getElementById('order_number').value = orderCode;
  document.getElementById('order_item_number').value = orderItemNumber;
  document.getElementById('product_receipt_date').value = receiptDate;
  document.getElementById('product_warranty_period').value = warrantyPeriod;
  document.getElementById('product_warranty_date').value = warrantyDate;

  // Zablokuj edycję tych pól
  ['order_number','order_item_number','production_date','product_receipt_date','product_warranty_date']
    .forEach(id => {
      const el = document.getElementById(id);
      if(el) {
        el.setAttribute('readonly', true);
        el.style.pointerEvents = 'none';
        el.style.background = '#4c464667';
      }
    });

  // Odblokuj nazwę produktu
  const nameInput = document.getElementById('add_name');
  if(nameInput) {
    nameInput.removeAttribute('readonly');
    nameInput.style.pointerEvents = 'auto';
    nameInput.style.background = '';
  }
}
</script>

<!-- script do usuwania zamówienia -->
 <script>
let holdTimer = null;
let deleteHoldActive = false;

function startHoldDelete(e) {
  const btn = e.currentTarget;
  btn.classList.add('holding');
  deleteHoldActive = true;

  // Start animacji
  const progress = btn.querySelector('.hold-progress');
  progress.style.transition = 'width 3s linear';
  progress.style.width = '100%';

  holdTimer = setTimeout(() => {
    if (deleteHoldActive) {
      btn.classList.remove('holding');
      progress.style.width = '0';
      deleteOrder();
    }
  }, 3000);
}

function cancelHoldDelete() {
  deleteHoldActive = false;
  clearTimeout(holdTimer);
  document.querySelectorAll('.delete-hold-btn .hold-progress').forEach(p => {
    p.style.transition = 'none';
    p.style.width = '0';
  });
  document.querySelectorAll('.delete-hold-btn').forEach(b => b.classList.remove('holding'));
}

function deleteOrder() {
  const orderId = <?= json_encode($edit_order['id'] ?? null) ?>;
  if (!orderId) return alert('Nie można usunąć – brak ID zamówienia.');

  if (confirm('Na pewno chcesz usunąć to zamówienie?')) {
    // Tutaj możesz dodać zapytanie AJAX do usunięcia zamówienia
    fetch('orders.php', { 
      method: 'POST', 
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: 'delete_order=1&id=' + encodeURIComponent(orderId)
    })
    .then(res => res.text())
    .then(resp => {
      alert('Zamówienie zostało usunięte.');
      location.reload();
    })
    .catch(err => alert('Błąd przy usuwaniu zamówienia.'));
  }
}
</script>
<script>
document.querySelectorAll('.delete-file-x').forEach(btn => {
    btn.addEventListener('click', function(e) {
        e.stopPropagation();
        const wrapper = this.closest('.existing-file-wrapper');
        const orderId = wrapper.dataset.orderId;
        const fileNameSpan = wrapper.querySelector('.existing-file-name');
        const loader = wrapper.querySelector('.delete-file-loader');

        if (!confirm(`Czy na pewno chcesz usunąć dokument: ${fileNameSpan.textContent}?`)) return;

        // UI: pokaż loader i przekreśl nazwę, ale NIE usuwaj wrappera od razu
        this.style.display = 'none';
        fileNameSpan.classList.add('deleted'); // <-- przekreślenie i szary kolor
        loader.style.display = 'inline';

        const formData = new FormData();
        formData.append('delete_order_document', 1);
        formData.append('order_id', orderId);

        fetch('', {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                // Możesz tu zostawić przekreślony plik i ewentualnie loader zniknie
                loader.style.display = 'none';
                // wrapper.remove(); // <- **usuń lub skomentuj tę linię**, żeby tekst pozostał
            } else {
                loader.style.display = 'none';
                this.style.display = 'inline';
                fileNameSpan.classList.remove('deleted');
                alert('Nie udało się usunąć dokumentu.');
            }
        })
        .catch(() => {
            loader.style.display = 'none';
            this.style.display = 'inline';
            fileNameSpan.classList.remove('deleted');
            alert('Błąd sieci');
        });
    });
});

</script>