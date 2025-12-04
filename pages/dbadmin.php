<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: ../login.php");
    exit;
}
require_once '../includes/db.php';

// Lista tabel
$tables = [];
$res = $mysqli->query("SHOW TABLES");
while ($row = $res->fetch_array()) $tables[] = $row[0];

// Wybrana tabela
$table = $_GET['table'] ?? $tables[0] ?? null;

// Obsługa usuwania wiersza
if (isset($_POST['delete_row']) && $table) {
    $pk = $_POST['pk'];
    $pkval = $_POST['pkval'];
    $stmt = $mysqli->prepare("DELETE FROM `$table` WHERE `$pk`=? LIMIT 1");
    $stmt->bind_param("s", $pkval);
    $stmt->execute();
    $stmt->close();
    header("Location: dbadmin.php?table=$table");
    exit;
}

// Obsługa dodawania wiersza
if (isset($_POST['add_row']) && $table) {
    $cols = $_POST['col'];
    $vals = $_POST['val'];
    $fields = [];
    $placeholders = [];
    $types = '';
    $params = [];
    foreach ($cols as $i => $col) {
        $fields[] = "`$col`";
        $placeholders[] = '?';
        $types .= 's';
        $params[] = $vals[$i];
    }
    $sql = "INSERT INTO `$table` (" . implode(',', $fields) . ") VALUES (" . implode(',', $placeholders) . ")";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $stmt->close();
    header("Location: dbadmin.php?table=$table");
    exit;
}

// Obsługa edycji wiersza
if (isset($_POST['edit_row']) && $table) {
    $pk = $_POST['pk'];
    $pkval = $_POST['pkval'];
    $cols = $_POST['col'];
    $vals = $_POST['val'];
    $sets = [];
    $types = '';
    $params = [];
    foreach ($cols as $i => $col) {
        $sets[] = "`$col`=?";
        $types .= 's';
        $params[] = $vals[$i];
    }
    $types .= 's';
    $params[] = $pkval;
    $sql = "UPDATE `$table` SET " . implode(',', $sets) . " WHERE `$pk`=? LIMIT 1";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $stmt->close();
    header("Location: dbadmin.php?table=$table");
    exit;
}

// Obsługa zapytania SQL
$sql_result = null;
$sql_error = null;
if (isset($_POST['sql_query'])) {
    $query = $_POST['sql_query'];
    $sql_result = @$mysqli->query($query);
    if ($mysqli->error) $sql_error = $mysqli->error;
}

// Pobierz dane z wybranej tabeli
$rows = [];
$columns = [];
$pk = null;
if ($table) {
    $res = $mysqli->query("SHOW COLUMNS FROM `$table`");
    while ($row = $res->fetch_assoc()) {
        $columns[] = $row['Field'];
        if ($row['Key'] === 'PRI') $pk = $row['Field'];
    }
    $res = $mysqli->query("SELECT * FROM `$table` LIMIT 100");
    while ($row = $res->fetch_assoc()) $rows[] = $row;
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
    <meta charset="UTF-8">
    <title>DB Admin</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f7f7fa; color: #222; margin:0; }
        .db-navbar { background: #2d3e50; color: #fff; padding: 12px 24px; font-size: 1.2em; }
        .db-sidebar { background: #eaeaea; padding: 18px; width: 220px; float:left; min-height: 100vh; }
        .db-main { margin-left: 240px; padding: 24px; }
        .db-table-list a { display:block; padding:6px 0; color:#2d3e50; text-decoration:none; }
        .db-table-list a.selected { font-weight:bold; color:#ff7f1f; }
        table { border-collapse:collapse; width:100%; background:#fff; margin-bottom:24px; }
        th, td { border:1px solid #ccc; padding:6px 10px; }
        th { background:#f0f0f0; }
        .db-actions { display:flex; gap:8px; }
        .db-form-row input { width:100%; }
        .db-form-row { display:flex; gap:8px; margin-bottom:8px; }
        .db-form-row label { min-width:80px; }
        .db-sql-box { margin:24px 0; }
        .db-sql-box textarea { width:100%; height:60px; }
        .db-btn { background:#ff7f1f; color:#fff; border:none; border-radius:4px; padding:6px 18px; cursor:pointer; }
        .db-btn:hover { background:#e56e19; }
        .db-error { color:#e53935; font-weight:bold; }
        .db-success { color:#388e3c; font-weight:bold; }
    </style>
</head>
<body>
<div class="db-navbar">
    <strong>DB Admin</strong> &mdash; Zarządzanie bazą danych
</div>
<div class="db-sidebar">
    <h3>Tabele</h3>
    <div class="db-table-list">
        <?php foreach ($tables as $t): ?>
            <a href="?table=<?= urlencode($t) ?>" class="<?= $t == $table ? 'selected' : '' ?>"><?= htmlspecialchars($t) ?></a>
        <?php endforeach; ?>
    </div>
    <hr>
    <a href="dashboard.php">← Powrót do dashboardu</a>
</div>
<div class="db-main">
    <h2>Tabela: <?= htmlspecialchars($table) ?></h2>
    <?php if ($table): ?>
        <table>
            <thead>
                <tr>
                    <?php foreach ($columns as $col): ?>
                        <th><?= htmlspecialchars($col) ?></th>
                    <?php endforeach; ?>
                    <th>Akcje</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <?php foreach ($columns as $col): ?>
                            <td><?= htmlspecialchars((string)($row[$col] ?? ''), ENT_QUOTES) ?></td>
                        <?php endforeach; ?>
                        <td class="db-actions">
                            <?php if ($pk): ?>
                                <form method="post" style="display:inline;">
                                    <input type="hidden" name="pk" value="<?= htmlspecialchars($pk) ?>">
                                    <input type="hidden" name="pkval" value="<?= htmlspecialchars($row[$pk]) ?>">
                                    <button type="submit" name="delete_row" class="db-btn" onclick="return confirm('Usunąć ten wiersz?')">Usuń</button>
                                </form>
                                <button type="button" class="db-btn" onclick="showEditRow(this)">Edytuj</button>
                                <div class="db-edit-row" style="display:none;">
                                    <form method="post" class="db-form-row">
                                        <?php foreach ($columns as $col): ?>
                                            <label><?= htmlspecialchars($col) ?>:</label>
                                            <input type="text" name="val[]" value="<?= htmlspecialchars($row[$col]) ?>">
                                            <input type="hidden" name="col[]" value="<?= htmlspecialchars($col) ?>">
                                        <?php endforeach; ?>
                                        <input type="hidden" name="pk" value="<?= htmlspecialchars($pk) ?>">
                                        <input type="hidden" name="pkval" value="<?= htmlspecialchars($row[$pk]) ?>">
                                        <button type="submit" name="edit_row" class="db-btn">Zapisz</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <!-- Dodawanie nowego wiersza -->
                <tr>
                    <form method="post" class="db-form-row">
                        <?php foreach ($columns as $col): ?>
                            <td>
                                <input type="text" name="val[]" placeholder="<?= htmlspecialchars($col) ?>">
                                <input type="hidden" name="col[]" value="<?= htmlspecialchars($col) ?>">
                            </td>
                        <?php endforeach; ?>
                        <td><button type="submit" name="add_row" class="db-btn">Dodaj</button></td>
                    </form>
                </tr>
            </tbody>
        </table>
    <?php endif; ?>

    <div class="db-sql-box">
        <h3>Wykonaj zapytanie SQL</h3>
        <form method="post">
            <textarea name="sql_query" placeholder="SELECT * FROM ..."></textarea>
            <button type="submit" class="db-btn">Wykonaj</button>
        </form>
        <?php if ($sql_result !== null): ?>
            <?php if ($sql_error): ?>
                <div class="db-error">Błąd: <?= htmlspecialchars($sql_error) ?></div>
            <?php elseif ($sql_result instanceof mysqli_result): ?>
                <table>
                    <thead>
                        <tr>
                            <?php foreach (array_keys($sql_result->fetch_assoc()) as $col): ?>
                                <th><?= htmlspecialchars($col) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $sql_result->data_seek(0); while ($row = $sql_result->fetch_assoc()): ?>
                            <tr>
                                <?php foreach ($row as $val): ?>
                                    <td><?= htmlspecialchars($val) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <div class="db-success">Zapytanie wykonane.</div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<script>
function showEditRow(btn) {
    var div = btn.nextElementSibling;
    div.style.display = div.style.display === 'none' ? 'block' : 'none';
}
</script>
</body>
</html>
