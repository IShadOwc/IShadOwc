<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
// Połączenie z bazą danych
$mysqli = new mysqli("localhost", "root", "", "eta_dashboard");
if ($mysqli->connect_errno) {
    die("Błąd połączenia z bazą danych: " . $mysqli->connect_error);
}
header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

// Pobierz dane użytkownika i roli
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

// sprawdzenie roli użytkownika
if (!isset($_SESSION['user_id']) || $role_id != 1) {
    header('Location: dashboard.php');
    exit;
}


// Funkcja logowania zmian
function log_change($user_id, $table, $record_id, $action, $details = null) {
    global $mysqli;
    $stmt = $mysqli->prepare("INSERT INTO change_logs (user_id, table_name, record_id, action, change_time, details) VALUES (?, ?, ?, ?, NOW(), ?)");
    $stmt->bind_param("isiss", $user_id, $table, $record_id, $action, $details);
    $stmt->execute();
    $stmt->close();
}

// Obsługa dodawania/edycji/usuwania użytkownika
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['save_user'])) {
        $user_id = (int)$_POST['user_id'];
        $username = trim($_POST['username']);
        $email = trim($_POST['email']);
        $password = $_POST['password'];
        $role_id = (int)$_POST['role_id'];
        $extra_roles = isset($_POST['extra_roles']) ? $_POST['extra_roles'] : [];

        // Sprawdzenie czy username już istnieje (przy dodawaniu lub zmianie na inny)
        $query = "SELECT id FROM users WHERE username = ? AND id != ?";
        $stmt = $mysqli->prepare($query);
        $stmt->bind_param("si", $username, $user_id);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $stmt->close();
            $message = "❌ Użytkownik o nazwie <b>" . htmlspecialchars($username, ENT_QUOTES) . "</b> już istnieje!";
        } else {
            $stmt->close();

            if ($user_id == 0) {
                // Dodawanie nowego użytkownika
                $query = "INSERT INTO users (username, email, password_hash, role_id) VALUES (?, ?, ?, ?)";
                $stmt = $mysqli->prepare($query);
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $stmt->bind_param("sssi", $username, $email, $hashedPassword, $role_id);
                $stmt->execute();
                $new_user_id = $stmt->insert_id;
                $stmt->close();

                // Dodaj role do user_roles
                foreach ($extra_roles as $rid) {
                    $rid = intval($rid);
                    if ($rid > 0 && $rid != $role_id) {
                        $stmt = $mysqli->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
                        $stmt->bind_param("ii", $new_user_id, $rid);
                        $stmt->execute();
                        $stmt->close();
                    }
                }
                log_change($user_id, 'users', $new_user_id, 'insert', json_encode(['username'=>$username,'email'=>$email]));
            } else {
                // Edycja istniejącego użytkownika
                $query = "UPDATE users SET username = ?, email = ?, password_hash = ?, role_id = ? WHERE id = ?";
                $stmt = $mysqli->prepare($query);
                $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
                $stmt->bind_param("sssii", $username, $email, $hashedPassword, $role_id, $user_id);
                $stmt->execute();
                $stmt->close();

                // Usuń stare role i dodaj nowe do user_roles
                $mysqli->query("DELETE FROM user_roles WHERE user_id = $user_id");
                foreach ($extra_roles as $rid) {
                    $rid = intval($rid);
                    if ($rid > 0 && $rid != $role_id) {
                        $stmt = $mysqli->prepare("INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)");
                        $stmt->bind_param("ii", $user_id, $rid);
                        $stmt->execute();
                        $stmt->close();
                    }
                }
                log_change($user_id, 'users', $user_id, 'update', json_encode(['username'=>$username,'email'=>$email]));
            }

            header("Location: admin.php");
            exit;
        }
    }
}

// Usuwanie użytkownika
if (isset($_GET['delete_user'])) {
    $delete_user_id = (int)$_GET['delete_user'];
    $query = "DELETE FROM users WHERE id = ?";
    $stmt = $mysqli->prepare($query);
    $stmt->bind_param("i", $delete_user_id);
    $stmt->execute();
    $stmt->close();
    log_change($user_id, 'users', $delete_user_id, 'delete');
    header("Location: admin.php");
    exit;
}

// Obsługa dodawania/edycji/usuwania ról
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_role'])) {
    $role_id = intval($_POST['role_id'] ?? 0);
    $role_name = trim($_POST['role_name'] ?? '');
    if ($role_id > 0) {
        $stmt = $mysqli->prepare("UPDATE roles SET name=? WHERE id=?");
        $stmt->bind_param("si", $role_name, $role_id);
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $mysqli->prepare("INSERT INTO roles (name) VALUES (?)");
        $stmt->bind_param("s", $role_name);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: admin.php");
    exit;
}
if (isset($_GET['delete_role']) && is_numeric($_GET['delete_role'])) {
    $del_role_id = intval($_GET['delete_role']);
    $stmt = $mysqli->prepare("DELETE FROM roles WHERE id=?");
    $stmt->bind_param("i", $del_role_id);
    $stmt->execute();
    $stmt->close();
    header("Location: admin.php");
    exit;
}

// Obsługa dodawania/edycji/usuwania markerów
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_marker'])) {
    $marker_id = intval($_POST['marker_id'] ?? 0);
    $marker_name = trim($_POST['marker_name'] ?? '');
    $marker_x = floatval($_POST['marker_x'] ?? 0);
    $marker_y = floatval($_POST['marker_y'] ?? 0);
    if ($marker_id > 0) {
        $stmt = $mysqli->prepare("UPDATE map_markers SET name=?, coordinate_x=?, coordinate_y=? WHERE id=?");
        $stmt->bind_param("sddi", $marker_name, $marker_x, $marker_y, $marker_id);
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $mysqli->prepare("INSERT INTO map_markers (marker_type, name, coordinate_x, coordinate_y) VALUES ('other', ?, ?, ?)");
        $stmt->bind_param("sdd", $marker_name, $marker_x, $marker_y);
        $stmt->execute();
        $stmt->close();
    }
    header("Location: admin.php");
    exit;
}
if (isset($_GET['delete_marker']) && is_numeric($_GET['delete_marker'])) {
    $del_marker_id = intval($_GET['delete_marker']);
    $stmt = $mysqli->prepare("DELETE FROM map_markers WHERE id=?");
    $stmt->bind_param("i", $del_marker_id);
    $stmt->execute();
    $stmt->close();
    header("Location: admin.php");
    exit;
}

// Obsługa dodawania/edycji/usuwania produktów
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_product'])) {
    $pid = intval($_POST['product_id'] ?? 0);
    $name = $_POST['product_name'] ?? '';
    $category = $_POST['product_category'] ?? '';
    $serial_number = $_POST['serial_number'] ?? '';
    $order_number = $_POST['order_number'] ?? '';
    $order_item_number = $_POST['order_item_number'] ?? '';
    $production_date = $_POST['production_date'] ?? null;
    $receipt_date = $_POST['receipt_date'] ?? null;
    $warranty_date = $_POST['warranty_date'] ?? null;
    $status = $_POST['status'] ?? '';
    $address = $_POST['address'] ?? '';
    $city = $_POST['city'] ?? '';
    $coordinate_x = $_POST['coordinate_x'] ?? null;
    $coordinate_y = $_POST['coordinate_y'] ?? null;
    $description = $_POST['description'] ?? '';
    $pdf_path = $_POST['pdf_path'] ?? '';
    $active = intval($_POST['active'] ?? 1);
    $stock = intval($_POST['stock'] ?? 0);
    $to_order = intval($_POST['to_order'] ?? 0);
    $invoice_number = $_POST['invoice_number'] ?? '';
    $client_id = intval($_POST['client_id'] ?? 0);

    if ($pid > 0) {
        $stmt = $mysqli->prepare("UPDATE eta_products SET name=?, category=?, serial_number=?, order_number=?, order_item_number=?, production_date=?, receipt_date=?, warranty_date=?, status=?, address=?, city=?, coordinate_x=?, coordinate_y=?, description=?, pdf_path=?, active=?, stock=?, to_order=?, invoice_number=?, client_id=? WHERE id=?");
        $stmt->bind_param(
            "sssssssssssssssiiisii",
            $name ?? '',
            $category ?? '',
            $serial_number ?? '',
            $order_number ?? '',
            $order_item_number ?? '',
            $production_date ?? '',
            $receipt_date ?? '',
            $warranty_date ?? '',
            $status ?? '',
            $address ?? '',
            $city ?? '',
            $coordinate_x ?? '',
            $coordinate_y ?? '',
            $description ?? '',
            $pdf_path ?? '',
            $active,
            $stock,
            $to_order,
            $invoice_number ?? '',
            $client_id,
            $pid
        );
        $stmt->execute();
        $stmt->close();
    } else {
        $stmt = $mysqli->prepare("INSERT INTO eta_products (name, category, serial_number, order_number, order_item_number, production_date, receipt_date, warranty_date, status, address, city, coordinate_x, coordinate_y, description, pdf_path, active, stock, to_order, invoice_number, client_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param(
            "sssssssssssssssiiisi",
            $name ?? '',
            $category ?? '',
            $serial_number ?? '',
            $order_number ?? '',
            $order_item_number ?? '',
            $production_date ?? '',
            $receipt_date ?? '',
            $warranty_date ?? '',
            $status ?? '',
            $address ?? '',
            $city ?? '',
            $coordinate_x ?? '',
            $coordinate_y ?? '',
            $description ?? '',
            $pdf_path ?? '',
            $active,
            $stock,
            $to_order,
            $invoice_number ?? '',
            $client_id
        );
        $stmt->execute();
        $stmt->close();
    }
    header("Location: admin.php");
    exit;
}
if (isset($_GET['delete_product']) && is_numeric($_GET['delete_product'])) {
    $del_product_id = intval($_GET['delete_product']);
    $stmt = $mysqli->prepare("DELETE FROM eta_products WHERE id=?");
    $stmt->bind_param("i", $del_product_id);
    $stmt->execute();
    $stmt->close();
    header("Location: admin.php");
    exit;
}

// Obsługa dodawania/edycji/usuwania komponentów
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Dodawanie lub edycja
    if (isset($_POST['save_component']) || isset($_POST['add_component'])) {
        $cid = intval($_POST['component_id'] ?? 0); // 0 = nowy
        $name = trim($_POST['component_name'] ?? '');
        $category = trim($_POST['component_category'] ?? '');
        $serial_number = trim($_POST['component_serial'] ?? $_POST['component_serial_number'] ?? '');
        $manufacturer_code = trim($_POST['component_manufacturer_code'] ?? '');
        $description = trim($_POST['component_description'] ?? '');
        $stock = max(0, intval($_POST['component_stock'] ?? 0));
        $to_order = max(0, intval($_POST['component_to_order'] ?? 0));
        $suggested_stock = max(0, intval($_POST['component_suggested_stock'] ?? 0));
        $active = isset($_POST['component_active']) ? intval($_POST['component_active']) : 1;
        $last_update = date('Y-m-d H:i:s');

        if ($cid > 0) {
            // Edycja istniejącego komponentu
            $stmt = $mysqli->prepare("
                UPDATE components SET 
                    name=?, category=?, serial_number=?, manufacturer_code=?, 
                    description=?, stock=?, to_order=?, active=?, last_update=?
                WHERE id=?
            ");
            $stmt->bind_param("sssssiiiii", $name, $category, $serial_number, $manufacturer_code, $description, $stock, $to_order, $active, $last_update, $suggested_stock);
            $stmt->close();
        } elseif ($name) {
            // Dodawanie nowego komponentu
            $stmt = $mysqli->prepare("
            INSERT INTO components 
                (name, category, serial_number, manufacturer_code, description, stock, to_order, active, last_update, suggested_stock)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->bind_param("sssssiiiii", $name, $category, $serial_number, $manufacturer_code, $description, $stock, $to_order, $active, $last_update, $suggested_stock);
            $stmt->execute();
            $stmt->close();
        }

        header("Location: admin.php");
        exit;
    }
}

// Usuwanie komponentu
if (isset($_GET['delete_component']) && is_numeric($_GET['delete_component'])) {
    $del_component_id = intval($_GET['delete_component']);
    $stmt = $mysqli->prepare("DELETE FROM components WHERE id=?");
    $stmt->bind_param("i", $del_component_id);
    $stmt->execute();
    $stmt->close();
    header("Location: admin.php");
    exit;
}


// Obsługa dodawania/edycji/usuwania BOM (powiązanie produktu z komponentem)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_bom'])) {
    $product_id = intval($_POST['bom_product_id'] ?? 0);
    $component_id = intval($_POST['bom_component_id'] ?? 0);
    $parent_component_id = !empty($_POST['parent_component_id']) ? intval($_POST['parent_component_id']) : null;
    $quantity = intval($_POST['bom_quantity'] ?? 1);

    $stmt = $mysqli->prepare("INSERT INTO product_components (product_id, component_id, parent_component_id, quantity) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("iiii", $product_id, $component_id, $parent_component_id, $quantity);
    $stmt->execute();
    $stmt->close();
    header("Location: admin.php");
    exit;
}


if (isset($_GET['delete_bom']) && is_numeric($_GET['delete_bom'])) {
    $del_bom_id = intval($_GET['delete_bom']);
    $stmt = $mysqli->prepare("DELETE FROM product_components WHERE id=?");
    $stmt->bind_param("i", $del_bom_id);
    $stmt->execute();
    $stmt->close();
    header("Location: admin.php");
    exit;
}

// Pobierz dane do list
$users = [];
$query = "SELECT u.id, u.username, u.email, u.role_id, r.name as role_name 
          FROM users u 
          LEFT JOIN roles r ON u.role_id = r.id
          ORDER BY u.id";
$stmt = $mysqli->prepare($query);
$stmt->execute();
$stmt->bind_result($user_row_id, $user_row_username, $user_row_email, $user_row_role_id, $user_row_role_name);
while ($stmt->fetch()) {
    $users[] = [
        'id' => $user_row_id,
        'username' => $user_row_username,
        'email' => $user_row_email,
        'role_id' => $user_row_role_id,
        'role_name' => $user_row_role_name
    ];
}
$stmt->close();

$roles = [];
$query = "SELECT id, name FROM roles ORDER BY id";
$stmt = $mysqli->prepare($query);
$stmt->execute();
$stmt->bind_result($role_row_id, $role_row_name);
while ($stmt->fetch()) {
    $roles[] = [
        'id' => $role_row_id,
        'name' => $role_row_name
    ];
}
$stmt->close();

$serial_number = $_POST['component_serial_number'] ?? '';


$markers = [];
$query = "SELECT id, name, coordinate_x, coordinate_y FROM map_markers ORDER BY id";
$stmt = $mysqli->prepare($query);
$stmt->execute();
$stmt->bind_result($marker_row_id, $marker_row_name, $marker_row_x, $marker_row_y);
while ($stmt->fetch()) {
    $markers[] = [
        'id' => $marker_row_id,
        'name' => $marker_row_name,
        'coordinate_x' => $marker_row_x,
        'coordinate_y' => $marker_row_y
    ];
}
$stmt->close();



$products = [];
$res = $mysqli->query("SELECT id, name, marker, serial_number, order_number, order_item_number, production_date, receipt_date, warranty_date, status, address, city, coordinate_x, coordinate_y, description, pdf_path, active, stock, to_order, invoice_number, client_id FROM eta_products ORDER BY id");
while ($row = $res->fetch_assoc()) $products[] = $row;

$components = [];
$res = $mysqli->query("SELECT id, name, category, serial_number FROM components ORDER BY id");
while ($row = $res->fetch_assoc()) $components[] = $row;

$bom = [];
$res = $mysqli->query("
    SELECT 
        pc.id, 
        p.name AS product_name, 
        c.name AS component_name, 
        pc.quantity,
        c.serial_number AS component_serial,
        cp.component_id AS parent_component_id,
        c2.name AS parent_name
    FROM product_components pc
    LEFT JOIN eta_products p ON pc.product_id = p.id
    LEFT JOIN components c ON pc.component_id = c.id
    LEFT JOIN product_components cp ON pc.parent_component_id = cp.id
    LEFT JOIN components c2 ON cp.component_id = c2.id
    ORDER BY pc.id
");
while ($row = $res->fetch_assoc()) $bom[] = $row;

// Pobierz komponenty do listy (nie nadpisuj $components z parent_name)
$components = [];
$res = $mysqli->query("SELECT id, name, category, serial_number FROM components ORDER BY id");
while ($row = $res->fetch_assoc()) $components[] = $row;

// Dodanie obsługi project_products
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_project_product'])) {
    $project_id = intval($_POST['project_id'] ?? 0);
    $product_id = intval($_POST['product_id'] ?? 0);
    $client_id = intval($_POST['client_id'] ?? 0);

    // Sprawdzenie, czy klient istnieje
    if ($client_id > 0) {
        $check = $mysqli->prepare("SELECT COUNT(*) FROM clients WHERE id=?");
        $check->bind_param("i", $client_id);
        $check->execute();
        $check->bind_result($count);
        $check->fetch();
        $check->close();

        if ($count == 0) {
            die("Niepoprawny client_id! Taki klient nie istnieje.");
        }
    } else {
        die("Nie wybrano klienta!");
    }

    // Wstawienie rekordu
    $stmt = $mysqli->prepare("INSERT INTO project_products (project_id, product_id, client_id) VALUES (?, ?, ?)");
    $stmt->bind_param("iii", $project_id, $product_id, $client_id);
    $stmt->execute();
    $stmt->close();

    header("Location: admin.php");
    exit;
}

// Usuwanie project_products
if (isset($_GET['delete_project_product']) && is_numeric($_GET['delete_project_product'])) {
    $del_id = intval($_GET['delete_project_product']);
    $stmt = $mysqli->prepare("DELETE FROM project_products WHERE id=?");
    $stmt->bind_param("i", $del_id);
    $stmt->execute();
    $stmt->close();

    header("Location: admin.php");
    exit;
}

// Obsługa edycji zamówienia
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_order'])) {
    $order_id = intval($_POST['order_id']);
    $name = $_POST['product_name'];
    $category = $_POST['product_category'];
    $serial_number = $_POST['serial_number'];
    $client_id = $_POST['client_id'];
    $status_id = $_POST['status'];
    $total_items = $_POST['total_items'] ?? 1;
    $notes = $_POST['notes'];
    $marker_x = $_POST['marker_x'] ?? null;
    $marker_y = $_POST['marker_y'] ?? null;
    $order_number = $_POST['order_number'] ?? '';
    $order_item_number = $_POST['order_item_number'] ?? '';
    $production_date = $_POST['production_date'] ?? '';
    $receipt_date = $_POST['receipt_date'] ?? '';
    $warranty_date = $_POST['warranty_date'] ?? '';
    $invoice_number = $_POST['invoice_number'] ?? '';

    // aktualizacja produktu
    $stmt = $mysqli->prepare("UPDATE eta_products 
        SET name=?, category=?, serial_number=?, client_id=?, coordinate_x=?, coordinate_y=?, 
            order_number=?, order_item_number=?, production_date=?, receipt_date=?, warranty_date=?, 
            invoice_number=?, last_update=NOW()
        WHERE id=(SELECT product_id FROM orders WHERE id=?)");
    $stmt->bind_param(
        "sssiddssssssi",
        $name ?? '',
        $category ?? '',
        $serial_number ?? '',
        $client_id,
        $marker_x ?? '',
        $marker_y ?? '',
        $order_number ?? '',
        $order_item_number ?? '',
        $production_date ?? '',
        $receipt_date ?? '',
        $warranty_date ?? '',
        $invoice_number ?? '',
        $order_id
    );
    $stmt->execute();
    $stmt->close();

    // aktualizacja zamówienia
    $stmt = $mysqli->prepare("UPDATE orders SET client_id=?, status=?, total_items=?, notes=? WHERE id=?");
    $stmt->bind_param("iiisi", $client_id, $status_id, $total_items, $notes, $order_id);
    $stmt->execute();
    $stmt->close();

    header("Location: admin.php?edited=1");
    exit;
}

// Obsługa usuwania zamówienia
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_order'])) {
    $order_id = intval($_POST['order_id']);

    // najpierw pobierz produkt
    $stmt = $mysqli->prepare("SELECT product_id FROM orders WHERE id=?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $stmt->bind_result($product_id);
    $stmt->fetch();
    $stmt->close();

    // usuń zamówienie
    $stmt = $mysqli->prepare("DELETE FROM orders WHERE id=?");
    $stmt->bind_param("i", $order_id);
    $stmt->execute();
    $stmt->close();

    // usuń powiązany produkt (opcjonalnie – jeśli chcesz go trzymać, to zakomentuj)
    if ($product_id) {
        $stmt = $mysqli->prepare("DELETE FROM eta_products WHERE id=?");
        $stmt->bind_param("i", $product_id);
        $stmt->execute();
        $stmt->close();
    }

    header("Location: admin.php?deleted=1");
    exit;
}

// Paginacja zamówień
$orders_per_page = 10; // lub inna wartość

// Pobierz liczbę wszystkich zamówień
$result = $mysqli->query("SELECT COUNT(*) AS total_orders FROM orders");
$row = $result->fetch_assoc();
$total_orders = $row['total_orders'];

// Oblicz liczbę stron
$order_pages = ceil($total_orders / $orders_per_page);

// Ustal bieżącą stronę
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $orders_per_page;

// Pobierz zamówienia tylko dla bieżącej strony
$stmt = $mysqli->prepare("
    SELECT o.*, 
           c.name AS client_name, 
           c.company_name 
    FROM orders o
    LEFT JOIN clients c ON o.client_id = c.id
    ORDER BY o.id DESC
    LIMIT ?, ?
");
$stmt->bind_param("ii", $offset, $orders_per_page);
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();





$clients = $mysqli->query("SELECT id, name, company_name FROM clients WHERE active=1 ORDER BY name")->fetch_all(MYSQLI_ASSOC);

// Pobierz dodatkowe role użytkowników
$user_roles_map = [];
$res = $mysqli->query("SELECT ur.user_id, r.name FROM user_roles ur LEFT JOIN roles r ON ur.role_id = r.id");
while ($row = $res->fetch_assoc()) {
    $user_roles_map[$row['user_id']][] = $row['name'];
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


// powiadomienia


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
    <title>Administracja</title>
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

    // Sortowanie tabeli
    function sortTable(tableId, colIdx, type) {
        const table = document.getElementById(tableId);
        const tbody = table.tBodies[0];
        const rows = Array.from(tbody.rows);
        let asc = table.getAttribute('data-sort-asc-' + colIdx) !== 'true';
        rows.sort(function(a, b) {
            let vA = a.cells[colIdx].textContent.trim();
            let vB = b.cells[colIdx].textContent.trim();
            if (type === 'num') {
                vA = parseFloat(vA.replace(',', '.')) || 0;
                vB = parseFloat(vB.replace(',', '.')) || 0;
            }
            if (asc) {
                return vA > vB ? 1 : vA < vB ? -1 : 0;
            } else {
                return vA < vB ? 1 : vA > vB ? -1 : 0;
            }
        });
        // Usuwanie i dodawanie posortowanych wierszy
        while (tbody.firstChild) tbody.removeChild(tbody.firstChild);
        rows.forEach(r => tbody.appendChild(r));
        // Zapisz kierunek sortowania
        table.setAttribute('data-sort-asc-' + colIdx, asc ? 'true' : 'false');
        // Aktualizuj strzałki
        updateSortArrows(tableId, colIdx, asc);
    }
    function updateSortArrows(tableId, colIdx, asc) {
        const table = document.getElementById(tableId);
        const ths = table.querySelectorAll('th');
        ths.forEach((th, idx) => {
            let arrow = th.querySelector('.sort-arrow');
            if (arrow) arrow.remove();
            if (idx === colIdx) {
                let svg = document.createElement('span');
                svg.className = 'sort-arrow';
                svg.innerHTML = asc
                  ? '<svg xmlns="http://www.w3.org/2000/svg" height="18px" viewBox="http://www.w3.org/2000/svg" width="18px" fill="#000000"><path d="m280-400 200-200 200 200H280Z"/></svg>'
                  : '<svg xmlns="http://www.w3.org/2000/svg" height="18px" viewBox="http://www.w3.org/2000/svg" width="18px" fill="#000000"><path d="M480-360 280-560h400L480-360Z"/></svg>';
                th.appendChild(svg);
            }
        });
    }
    </script>
    <script src="../assets/scripts/scripts.js"></script>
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
    <a href="admin.php">Administracja</a>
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
  <div id="customModal" class="modal-alert" style="display:none;">
  <div class="modal-alert-content">
    <span class="close">&times;</span>
    <p id="modalMessage"></p>
  </div>
</div>
  <div class="block">
    <h2>Panel administracyjny</h2>
    <!-- 1. Użytkownicy -->
    <div class="admin-section">
      <h3>Użytkownicy</h3>
      <div class="admin-add-btn-wrap">
        <button type="button" class="admin-add-btn" onclick="openModal('modalUserAdd')">
          <span class="admin-add-icon">+</span> Dodaj użytkownika
        </button>
      </div>
      <table class="admin-table" id="usersTable">
        <thead>
        <tr>
          <th onclick="sortTable('usersTable',0,'num')">ID</th>
          <th onclick="sortTable('usersTable',1,'str')">Nazwa</th>
          <th onclick="sortTable('usersTable',2,'str')">Email</th>
          <th onclick="sortTable('usersTable',3,'str')">Główna rola</th>
          <th onclick="sortTable('usersTable',4,'str')">Dodatkowe role</th>
          <th class="col-akcja">Akcja</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($users as $u): ?>
        <tr>
          <td><?= $u['id'] ?></td>
          <td><?= htmlspecialchars($u['username'] ?? '') ?></td>
          <td><?= htmlspecialchars($u['email'] ?? '') ?></td>
          <td><?= htmlspecialchars($u['role_name'] ?? '') ?></td>
<td>
<?php
  if (!empty($user_roles_map[$u['id']])) {
    echo implode(', ', array_map(function($role) { return htmlspecialchars($role ?? ''); }, $user_roles_map[$u['id']]));
  } else {
    echo '-';
  }
?>
</td>

          <td>
            <button class="edit-btn" type="button" onclick="openModal('modalUserEdit<?= $u['id'] ?>')" title="Edytuj"><svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#2854C5"><path d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Zm640-584-56-56 56 56Zm-141 85-28-29 57 57-29-28Z"/></svg></button>
            <?php if ($u['id'] != $user_id): ?>
              <a class="delete-btn" href="admin.php?delete_user=<?= $u['id'] ?>" onclick="return confirm('Na pewno usunąć użytkownika?');" title="Usuń"><svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#BB271A"><path d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360ZM280-720v520-520Z"/></svg></a>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <!-- Modal dodawania użytkownika -->
      <div class="modal" id="modalUserAdd">
        <div class="modal-content" style="max-width: 450px;">
          <span class="modal-close" onclick="closeModal('modalUserAdd')">&times;</span>
          <form class="admin-form" method="post">
            <input type="hidden" name="user_id" value="0">
            <label>Nazwa użytkownika:</label>
            <input type="text" name="username" required>
            <label>Email:</label>
            <input type="email" name="email">
            <label>Hasło:</label>
            <input type="password" name="password" required>
            <label>Główna rola:</label>
            <select name="role_id">
<?php foreach ($roles as $role): ?>
    <?php if ($role['id'] == 1 || $role['id'] == 2): ?>
        <option value="<?= $role['id'] ?>"><?= htmlspecialchars($role['name'] ?? '') ?></option>
    <?php endif; ?>
<?php endforeach; ?>
            </select>
<label>Dodatkowe role:</label>
<div class="roles-container">
  <?php foreach ($roles as $role): ?>
    <input type="checkbox" name="extra_roles[]" value="<?= $role['id'] ?>" id="role-<?= $role['id'] ?>" hidden>
    <label for="role-<?= $role['id'] ?>" class="role-btn"><?= htmlspecialchars($role['name'] ?? '') ?></label>
  <?php endforeach; ?>
</div>

            <button type="submit" name="save_user">Dodaj / Zapisz użytkownika</button>
          </form>
        </div>
      </div>
      <!-- Modale edycji użytkowników -->
      <?php foreach ($users as $u): ?>
      <div class="modal" id="modalUserEdit<?= $u['id'] ?>">
        <div class="modal-content" style="max-width: 450px;">
          <span class="modal-close" onclick="closeModal('modalUserEdit<?= $u['id'] ?>')">&times;</span>
          <form class="admin-form" method="post">
            <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
            <label>Nazwa użytkownika:</label>
            <input type="text" name="username" value="<?= htmlspecialchars($u['username'] ?? '') ?>" required>
            <label>Email:</label>
            <input type="email" name="email" value="<?= htmlspecialchars($u['email'] ?? '') ?>">
            <label>Hasło:</label>
            <input type="password" name="password" required>
            <label>Główna rola:</label>
            <select name="role_id">
            <?php foreach ($roles as $role): ?>
              <option value="<?= $role['id'] ?>" <?= ($role['id'] == $u['role_id']) ? 'selected' : '' ?>>
                <?= htmlspecialchars($role['name'] ?? '') ?>
              </option>
            <?php endforeach; ?>
          </select>
            <label>Dodatkowe role:</label>
            <?php
              $user_extra_roles = array_column($mysqli->query("SELECT role_id FROM user_roles WHERE user_id = {$u['id']}")->fetch_all(MYSQLI_ASSOC), 'role_id');
              foreach ($roles as $role):
                if ($role['id'] == $u['role_id']) continue;
            ?>
              <label>
                <input type="checkbox" name="extra_roles[]" value="<?= $role['id'] ?>" <?= in_array($role['id'], $user_extra_roles) ? 'checked' : '' ?>>
                <?= htmlspecialchars($role['name'] ?? '') ?>
              </label>
            <?php endforeach; ?>
            <button type="submit" name="save_user">Dodaj / Zapisz użytkownika</button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <hr class="admin-divider">
    <!-- 2. Role -->
    <div class="admin-section">
      <h3>Role</h3>
      <div class="admin-add-btn-wrap">
        <button type="button" class="admin-add-btn" onclick="openModal('modalRoleAdd')">
          <span class="admin-add-icon">+</span> Dodaj rolę
        </button>
      </div>
      <table class="admin-table" id="rolesTable">
        <thead>
        <tr>
          <th onclick="sortTable('rolesTable',0,'num')">ID</th>
          <th onclick="sortTable('rolesTable',1,'str')">Nazwa</th>
          <th class="col-akcja">Akcja</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($roles as $r): ?>
        <tr>
          <td><?= $r['id'] ?></td>
          <td><?= htmlspecialchars($r['name'] ?? '') ?></td>
          <td>
            <button class="edit-btn" type="button" onclick="openModal('modalRoleEdit<?= $r['id'] ?>')" title="Edytuj"><svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#2854C5"><path d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Zm640-584-56-56 56 56Zm-141 85-28-29 57 57-29-28Z"/></svg></button>
            <a class="delete-btn" href="admin.php?delete_role=<?= $r['id'] ?>" onclick="return confirm('Na pewno usunąć rolę?');" title="Usuń"><svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#BB271A"><path d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360ZM280-720v520-520Z"/></svg></a>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <!-- Modal dodawania roli -->
      <div class="modal" id="modalRoleAdd">
        <div class="modal-content" style="max-width: 450px;">
          <span class="modal-close" onclick="closeModal('modalRoleAdd')">&times;</span>
          <form class="admin-form" method="post">
            <input type="hidden" name="role_id" value="0">
            <label>Nazwa roli:</label>
            <input type="text" name="role_name" required>
            <button type="submit" name="save_role">Zapisz</button>
          </form>
        </div>
      </div>
      <!-- Modale edycji ról -->
      <?php foreach ($roles as $r): ?>
      <div class="modal" id="modalRoleEdit<?= $r['id'] ?>">
        <div class="modal-content" style="max-width: 450px;">
          <span class="modal-close" onclick="closeModal('modalRoleEdit<?= $r['id'] ?>')">&times;</span>
          <form class="admin-form" method="post">
            <input type="hidden" name="role_id" value="<?= $r['id'] ?>">
            <label>Nazwa roli:</label>
              <input type="text" name="role_name" value="<?= htmlspecialchars($r['name'] ?? '') ?>" required>
            <button type="submit" name="save_role">Zapisz</button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <hr class="admin-divider">
    <!-- 3. Markery -->
    <div class="admin-section">
      <h3>Markery na mapie</h3>
      <div class="admin-add-btn-wrap">
        <button type="button" class="admin-add-btn" onclick="openModal('modalMarkerAdd')">
          <span class="admin-add-icon">+</span> Dodaj marker
        </button>
      </div>
      <table class="admin-table" id="markersTable">
        <thead>
        <tr>
          <th onclick="sortTable('markersTable',0,'num')">ID</th>
          <th onclick="sortTable('markersTable',1,'str')">Nazwa</th>
          <th onclick="sortTable('markersTable',2,'num')">Lat</th>
          <th onclick="sortTable('markersTable',3,'num')">Lng</th>
          <th class="col-akcja">Akcja</th>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($markers as $m): ?>
        <tr>
          <td><?= $m['id'] ?></td>
          <td><?= htmlspecialchars($m['name'] ?? '') ?></td>
          <td><?= htmlspecialchars($m['coordinate_x'] ?? '') ?></td>
          <td><?= htmlspecialchars($m['coordinate_y'] ?? '') ?></td>
          <td>
            <button class="edit-btn" type="button" onclick="openModal('modalMarkerEdit<?= $m['id'] ?>')" title="Edytuj"><svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#2854C5"><path d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Zm640-584-56-56 56 56Zm-141 85-28-29 57 57-29-28Z"/></svg></button>
            <a class="delete-btn" href="admin.php?delete_marker=<?= $m['id'] ?>" onclick="return confirm('Na pewno usunąć marker?');" title="Usuń"><svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#BB271A"><path d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360ZM280-720v520-520Z"/></svg></a>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <!-- Modal dodawania markera -->
      <div class="modal" id="modalMarkerAdd">
        <div class="modal-content" style="max-width: 450px;">
          <span class="modal-close" onclick="closeModal('modalMarkerAdd')">&times;</span>
          <form class="admin-form" method="post">
            <input type="hidden" name="marker_id" value="0">
            <label>Nazwa markera:</label>
            <input type="text" name="marker_name" required>
            <label>Lat:</label>
            <input type="number" step="any" name="marker_x" required>
            <label>Lng:</label>
            <input type="number" step="any" name="marker_y" required>
            <button type="submit" name="save_marker">Zapisz</button>
          </form>
        </div>
      </div>
      <!-- Modale edycji markerów -->
      <?php foreach ($markers as $m): ?>
      <div class="modal" id="modalMarkerEdit<?= $m['id'] ?>">
        <div class="modal-content" style="max-width: 450px;">
          <span class="modal-close" onclick="closeModal('modalMarkerEdit<?= $m['id'] ?>')">&times;</span>
          <form class="admin-form" method="post">
            <input type="hidden" name="marker_id" value="<?= $m['id'] ?>">
            <label>Nazwa markera:</label>
            <input type="text" name="marker_name" value="<?= htmlspecialchars($m['name'] ?? '') ?>" required>
            <label>Lat:</label>
            <input type="number" step="any" name="marker_x" value="<?= htmlspecialchars($m['coordinate_x'] ?? '') ?>" required>
            <label>Lng:</label>
            <input type="number" step="any" name="marker_y" value="<?= htmlspecialchars($m['coordinate_y'] ?? '') ?>" required>
            <button type="submit" name="save_marker">Zapisz</button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <hr class="admin-divider">
    <!-- 6. Komponenty -->
    <div class="admin-section">
      <h3>Komponenty</h3>
      <div class="admin-form-wrap">
        <form class="admin-form" method="post">
          <label>Nazwa komponentu:</label>
          <input type="text" name="component_name" required>
          <label>Kategoria:</label>
          <input type="text" name="component_category">
          <label>Numer seryjny:</label>
          <input type="text" name="component_serial">
          <label>Kod producenta:</label>
          <input type="text" name="component_manufacturer_code">
          <label>Stan magazynowy:</label>
          <input type="number" name="component_stock" value="0" min="0">
          <label>Preferowany stan min.:</label>
          <input type="number" name="component_suggested_stock" value="0" min="0">
          <button type="submit" name="save_component">Dodaj / Zapisz komponent</button>
        </form>
      </div>
      <table class="admin-table" id="componentsTable">
        <thead>
          <tr>
            <th onclick="sortTable('componentsTable',0,'num')">ID</th>
            <th onclick="sortTable('componentsTable',1,'str')">Nazwa</th>
            <th onclick="sortTable('componentsTable',2,'str')">Kategoria</th>
            <th onclick="sortTable('componentsTable',3,'str')">Parent</th>
            <th onclick="sortTable('componentsTable',4,'str')">Numer seryjny</th>
            <th class="col-akcja">Akcja</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($components as $comp): ?>
          <tr>
            <td><?= $comp['id'] ?></td>
            <td><?= htmlspecialchars($comp['name']) ?></td>
            <td><?= htmlspecialchars($comp['category']) ?></td>
            <td><?= htmlspecialchars($comp['parent_name'] ?? '-') ?></td>
            <td><?= htmlspecialchars($comp['serial_number'] ?? '-') ?></td>
            <td>
              <button class="edit-btn" type="button" onclick="fillComponentForm('<?= $comp['id'] ?>','<?= htmlspecialchars($comp['name']) ?>','<?= htmlspecialchars($comp['category']) ?>','<?= htmlspecialchars($comp['serial_number']) ?>')" title="Edytuj"><svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#2854C5"><path d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Zm640-584-56-56 56 56Zm-141 85-28-29 57 57-29-28Z"/></svg></button>
              <a class="delete-btn" href="admin.php?delete_component=<?= $comp['id'] ?>" onclick="return confirm('Na pewno usunąć komponent?');"><svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#BB271A"><path d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360ZM280-720v520-520Z"/></svg></a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <hr class="admin-divider">
    <!-- 7. Struktura BOM -->
    <div class="admin-section">
      <h3>Struktura BOM (Produkt-Komponent)</h3>
      <div class="admin-form-wrap">
        <form class="admin-form" id="bomForm" method="post">
          <label>Produkt:</label>
          <select name="bom_product_id" id="bom_product_id">
            <?php foreach ($products as $prod): ?>
              <option value="<?= $prod['id'] ?>"><?= htmlspecialchars($prod['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <label>Komponent:</label>
          <select name="bom_component_id" id="bom_component_id">
            <?php foreach ($components as $comp): ?>
              <option value="<?= $comp['id'] ?>"><?= htmlspecialchars($comp['name']) ?></option>
            <?php endforeach; ?>
          </select>
          <label>Ilość:</label>
          <input type="number" name="bom_quantity" id="bom_quantity" value="1" min="1">
          <button type="submit" name="save_bom">Dodaj powiązanie BOM</button>
        </form>
      </div>
      <table class="admin-table" id="bomTable">
        <thead>
          <tr>
            <th onclick="sortTable('bomTable',0,'num')">ID</th>
            <th onclick="sortTable('bomTable',1,'str')">Produkt</th>
            <th onclick="sortTable('bomTable',2,'str')">Komponent</th>
            <th onclick="sortTable('bomTable',3,'str')">Parent</th>
            <th onclick="sortTable('bomTable',4,'str')">Numer seryjny</th>
            <th onclick="sortTable('bomTable',5,'num')">Ilość</th>
            <th class="col-akcja">Akcja</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($bom as $b): ?>
          <tr>
            <td><?= $b['id'] ?></td>
            <td><?= htmlspecialchars($b['product_name']) ?></td>
            <td><?= htmlspecialchars($b['component_name']) ?></td>
            <td><?= htmlspecialchars($b['parent_name'] ?? '-') ?></td>
            <td><?= htmlspecialchars($b['component_serial'] ?? '-') ?></td>
            <td><?= $b['quantity'] ?></td>
            <td>
              <a class="delete-btn" href="admin.php?delete_bom=<?= $b['id'] ?>" onclick="return confirm('Na pewno usunąć powiązanie BOM?');" title="Usuń"><svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#BB271A"><path d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360ZM280-720v520-520Z"/></svg></a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <hr class="admin-divider">
    <!-- 8. Zamówienia -->
    <div class="admin-section">
      <h3>Zamówienia</h3>
      <!-- Eksport -->
      <form method="post" action="export_orders.php" style="display:inline;">
        <button type="submit" name="export_csv">Eksportuj CSV</button>
        <button type="submit" name="export_excel">Eksportuj Excel</button>
        <button type="submit" name="export_pdf">Eksportuj PDF</button>
      </form>
      <!-- Paginacja -->
<div style="margin:12px 0;" class="pagination">
<?php for ($i = 1; $i <= $order_pages; $i++): ?>
  <a href="admin.php?page=<?= $i ?>" 
     class="page-link"
     style="margin-right:6px;<?= $i == $page ? 'font-weight:bold;' : '' ?>">
     <?= $i ?>
  </a>
<?php endfor; ?>
</div>

      </div>
      <table class="admin-table" id="ordersTable">
        <thead>
          <tr>
            <th onclick="sortTable('ordersTable',0,'num')">ID</th>
            <th onclick="sortTable('ordersTable',1,'str')">Klient</th>
            <th onclick="sortTable('ordersTable',2,'str')">Produkt</th>
            <th onclick="sortTable('ordersTable',3,'str')">Kategoria</th>
            <th onclick="sortTable('ordersTable',4,'str')">Numer seryjny</th>
            <th onclick="sortTable('ordersTable',5,'num')">Ilość</th>
            <th onclick="sortTable('ordersTable',6,'str')">Status</th>
            <th onclick="sortTable('ordersTable',7,'str')">Notatki</th>
            <th onclick="sortTable('ordersTable',8,'str')">Data utworzenia</th>
            <th class="col-akcja">Akcja</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($orders as $o): ?>
<tr>
  <td><?= $o['id'] ?></td>
  <td><?= htmlspecialchars($o['client_name'] . ' - ' . $o['company_name']) ?></td>
  <td><?= htmlspecialchars($o['order_name']) ?></td>
  <td><?= htmlspecialchars($o['marker']) ?></td>
  <td><?= htmlspecialchars($o['serial_number']) ?></td>
  <td><?= $o['total_items'] ?></td>
  <td><?= $o['status'] ?></td>
  <td><?= htmlspecialchars($o['notes']) ?></td>
  <td><?= htmlspecialchars($o['order_date']) ?></td>
  <td>
    <button class="edit-btn" type="button" 
            onclick="fillOrderForm(
              '<?= $o['id'] ?>',
              '<?= htmlspecialchars($o['product_name']) ?>',
              '<?= htmlspecialchars($o['product_category']) ?>',
              '<?= htmlspecialchars($o['serial_number']) ?>',
              '<?= htmlspecialchars($o['client_name']) ?>',
              '<?= $o['status'] ?>',
              '<?= $o['total_items'] ?>',
              '<?= htmlspecialchars($o['notes']) ?>'
            )" 
            title="Edytuj">
      <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#2854C5">
        <path d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Zm640-584-56-56 56 56Zm-141 85-28-29 57 57-29-28Z"/>
      </svg>
    </button>

    <a class="delete-btn" href="orders.php?delete_order=<?= $o['id'] ?>" 
       onclick="return confirm('Na pewno usunąć zamówienie?');">
      <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#BB271A">
        <path d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360ZM280-720v520-520Z"/>
      </svg>
    </a>
  </td>
</tr>

          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <!-- Modale edycji zamówień -->
      <?php foreach ($orders as $o): ?>
      <div class="modal" id="modalOrderEdit<?= $o['id'] ?>">
        <div class="modal-content" style="max-width: 450px;">
          <span class="modal-close" onclick="closeModal('modalOrderEdit<?= $o['id'] ?>')">&times;</span>
          <form class="admin-form" method="post">
            <input type="hidden" name="order_id" value="<?= $o['id'] ?>">
            <label>Produkt:</label>
            <input type="text" name="product_name" value="<?= htmlspecialchars($o['product_name']) ?>" required>
            <label>Kategoria:</label>
            <input type="text" name="product_category" value="<?= htmlspecialchars($o['product_category']) ?>">
            <label>Numer seryjny:</label>
            <input type="text" name="serial_number" value="<?= htmlspecialchars($o['serial_number']) ?>">
            <label>Klient:</label>
            <select name="client_id">
              <?php foreach ($clients as $client): ?>
                <option value="<?= $client['id'] ?>" <?= ($client['id'] == $o['client_id']) ? 'selected' : '' ?>>
                  <?= htmlspecialchars($client['name'] . ' - ' . $client['company_name']) ?>
                </option>
              <?php endforeach; ?>
            </select>
            <label>Status:</label>
            <input type="text" name="status" value="<?= htmlspecialchars($o['status']) ?>">
            <label>Ilość:</label>
            <input type="number" name="total_items" value="<?= $o['total_items'] ?>" min="1">
            <label>Notatki:</label>
            <textarea name="notes"><?= htmlspecialchars($o['notes']) ?></textarea>
            <button type="submit" name="edit_order">Zapisz zmiany</button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>

  </div>
</main>
<script>
function fillUserForm(id, username, email, role_id) {
    document.getElementById('user_id').value = id;
    document.getElementById('username').value = username;
    document.getElementById('email').value = email;
    document.getElementById('role_id').value = role_id;
    document.getElementById('password').value = '';
    window.scrollTo({top: document.getElementById('userForm').offsetTop - 40, behavior: 'smooth'});
}
function fillProductForm(id, name, category) {
    document.getElementById('product_id').value = id;
    document.getElementById('product_name').value = name;
    document.getElementById('product_category').value = category;
    window.scrollTo({top: document.getElementById('productForm').offsetTop - 40, behavior: 'smooth'});
}
function fillComponentForm(id, name, category, serial) {
    document.getElementById('component_id').value = id;
    document.getElementById('component_name').value = name;
    document.getElementById('component_category').value = category;
    document.getElementById('component_serial_number').value = serial;
    window.scrollTo({top: document.getElementById('componentForm').offsetTop - 40, behavior: 'smooth'});
}
function fillOrderForm(id, productName, category, serialNumber, clientName, status, totalItems, notes) {
    const modalId = 'modalOrderEdit' + id;
    document.querySelector(`#${modalId} input[name="product_name"]`).value = productName;
    document.querySelector(`#${modalId} input[name="product_category"]`).value = category;
    document.querySelector(`#${modalId} input[name="serial_number"]`).value = serialNumber;
    document.querySelector(`#${modalId} select[name="client_id"]`).value = clientName;
    document.querySelector(`#${modalId} input[name="status"]`).value = status;
    document.querySelector(`#${modalId} input[name="total_items"]`).value = totalItems;
    document.querySelector(`#${modalId} textarea[name="notes"]`).value = notes;

    openModal(modalId);
}
function openModal(id) {
    document.getElementById(id).style.display = 'block';
    document.body.style.overflow = 'hidden';
}
function closeModal(id) {
    document.getElementById(id).style.display = 'none';
    document.body.style.overflow = '';
}
function showModal(message) {
  document.getElementById("modalMessage").innerHTML = message;
  document.getElementById("customModal").style.display = "block";
}
document.querySelector(".close").onclick = function() {
  document.getElementById("customModal").style.display = "none";
}
window.onclick = function(event) {
  if (event.target == document.getElementById("customModal")) {
    document.getElementById("customModal").style.display = "none";
  }
}
// Dodaj wywołanie modala po załadowaniu DOM jeśli $message istnieje
<?php if (!empty($message)): ?>
document.addEventListener('DOMContentLoaded', function() {
    showModal(<?= json_encode($message) ?>);
});
<?php endif; ?>
</script>
<script>
document.querySelectorAll('.page-link').forEach(link => {
    link.addEventListener('click', function(e) {
        e.preventDefault(); // blokujemy domyślny jump
        const url = this.href;

        fetch(url)
            .then(res => res.text())
            .then(html => {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const newTable = doc.getElementById('ordersTable');
                const ordersDiv = document.getElementById('ordersTable');
                ordersDiv.innerHTML = newTable.innerHTML;

                // opcjonalnie, scroll do tabeli
                ordersDiv.scrollIntoView({ behavior: 'smooth' });
            });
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

</body>
</html>