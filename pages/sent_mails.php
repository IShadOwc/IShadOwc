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

// --- Pobierz wszystkie wysłane maile ---
$result = $mysqli->query("SELECT * FROM eta_sent_emails ORDER BY sent_at DESC");
$emails = [];
while ($row = $result->fetch_assoc()) {
    $emails[$row['id']] = $row;
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
<meta charset="UTF-8">
<title>Wysłane maile</title>
<style>
body { font-family: Arial, sans-serif; background: #f4f4f4; padding: 20px; }
h2 { margin-bottom: 20px; }
table { width: 100%; border-collapse: collapse; background: white; border-radius: 6px; overflow: hidden; }
th, td { padding: 10px 12px; border-bottom: 1px solid #ddd; }
th { background: #eaeaea; text-align: left; }
tr:hover { background: #f9f9f9; }
.btn-details { padding: 6px 10px; background: #0066cc; color: white; border: none; border-radius: 4px; cursor: pointer; }
.btn-details:hover { background: #004f9e; }
.modal { display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); justify-content: center; align-items: center; }
.modal-content { background: white; padding: 20px; width: 700px; max-width: 95%; border-radius: 8px; box-shadow: 0 0 20px rgba(0,0,0,0.3); }
.modal-close { float: right; cursor: pointer; font-size: 18px; font-weight: bold; }
pre { white-space: pre-wrap; background: #f0f0f0; padding: 10px; border-radius: 5px; max-height: 400px; overflow-y: auto; }
</style>
</head>
<body>

<h2>Lista wysłanych maili</h2>

<table>
<thead>
<tr>
    <th>ID</th>
    <th>ID zamówienia</th>
    <th>Status</th>
    <th>Odbiorcy</th>
    <th>Tytuł</th>
    <th>Data wysłania</th>
    <th>Akcja</th>
</tr>
</thead>
<tbody>
<?php foreach ($emails as $row): ?>
<tr>
    <td><?php echo $row['id']; ?></td>
    <td><?php echo $row['order_id']; ?></td>
    <td><?php echo htmlspecialchars($row['status']); ?></td>
    <td><?php echo htmlspecialchars($row['recipients']); ?></td>
    <td><?php echo htmlspecialchars($row['subject']); ?></td>
    <td><?php echo $row['sent_at']; ?></td>
    <td><button class="btn-details" onclick="openModal(<?php echo $row['id']; ?>)">Szczegóły</button></td>
</tr>
<?php endforeach; ?>
</tbody>
</table>

<!-- Modal -->
<div class="modal" id="emailModal">
    <div class="modal-content" id="modalContent">
        <span class="modal-close" onclick="closeModal()">×</span>
        <h3>Szczegóły wiadomości</h3>
        <div id="modalBody"></div>
    </div>
</div>

<script>
const emails = <?php echo json_encode($emails); ?>;

function openModal(id) {
    const modal = document.getElementById('emailModal');
    const body = document.getElementById('modalBody');
    const email = emails[id];
    if (!email) { body.innerHTML = "Nie znaleziono maila."; return; }

    let html = `<p><strong>Odbiorcy:</strong> ${email.recipients}</p>
                <p><strong>Status:</strong> ${email.status}</p>
                <p><strong>Tytuł:</strong> ${email.subject}</p>
                <p><strong>Treść:</strong></p><pre>${email.body}</pre>
                <p><strong>Załączniki:</strong></p><pre>${email.attachments || ''}</pre>
                <p><strong>Wysłano:</strong> ${email.sent_at}</p>`;

    body.innerHTML = html;
    modal.style.display = 'flex';
}

function closeModal() {
    document.getElementById('emailModal').style.display = 'none';
}
</script>

</body>
</html>
