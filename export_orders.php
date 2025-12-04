<?php
require_once 'includes/db.php';
// Eksport CSV
if (isset($_POST['export_csv'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment;filename=orders.csv');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['ID','Klient','Produkt','Kategoria','Numer seryjny','Ilość','Status','Notatki','Data utworzenia']);
    $res = $mysqli->query("SELECT o.id, c.name, ep.name, ep.category, ep.serial_number, o.total_items, o.status, o.notes, o.order_date FROM orders o LEFT JOIN clients c ON o.client_id = c.id LEFT JOIN eta_products ep ON o.product_id = ep.id");
    while ($row = $res->fetch_row()) fputcsv($out, $row);
    fclose($out);
    exit;
}
// Eksport Excel/PDF analogicznie (np. za pomocą biblioteki PHPSpreadsheet lub TCPDF)
?>
