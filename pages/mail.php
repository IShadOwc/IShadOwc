<?php
require __DIR__ . '/../vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

function sendOrderStatusEmail($orderId, $statusName, $mysqli) {

    // Pobranie danych zamówienia
    $orderRes = $mysqli->query("SELECT o.*, 
        c.name AS client_name, c.company_name AS client_company,
        r.name AS recipient_name, r.company_name AS recipient_company
        FROM orders o
        LEFT JOIN clients c ON o.client_id = c.id
        LEFT JOIN clients r ON o.recipient_id = r.id
        WHERE o.id = " . intval($orderId));

    if (!$orderRes || $orderRes->num_rows === 0) {
        error_log("Nie znaleziono zamówienia o ID: $orderId");
        return false;
    }

    $orderData = $orderRes->fetch_assoc();

    // Pobranie powiązanych produktów
    $orderData['products'] = [];
    $productLinks = $mysqli->query("
        SELECT p.* 
        FROM order_product_links l
        JOIN eta_products p ON l.product_id = p.id
        WHERE l.order_id = " . intval($orderId)
    );

    while ($p = $productLinks->fetch_assoc()) {
        $orderData['products'][] = $p;
    }

    error_log("===== Rozpoczęcie wysyłki maila dla zamówienia ID $orderId, status: $statusName =====");

    // odbiorcy
    if ($statusName === 'Potwierdzony') {
        $recipients = [
            'jakub.kuchorz@etagliwice.pl',
            'agnieszka.pociask@etagliwice.pl',
            'lukasz.mazur@etagliwice.pl',
            'michal.owieczko@etagliwice.pl'
        ];
    } elseif ($statusName === 'Wyprodukowany') {
        $recipients = [
            'jakub.kuchorz@etagliwice.pl',
            'jacek.stelmach@etagliwice.pl'
        ];
    } elseif ($statusName === 'Dostarczone') {
        $recipients = [
            'jakub.kuchorz@etagliwice.pl',
            'agnieszka.pociask@etagliwice.pl'
        ];
    } else {
        $recipients = [$orderData['customer_email'] ?? $orderData['email'] ?? ''];
    }


    error_log("Odbiorcy maila: " . implode(', ', $recipients));

    $handover_protocol = $orderData['handover_protocol'] ?? '';
    $declaration_type = $orderData['declaration_type'] ?? '';

    // HTML maila
    $body = '<html><body>';
    $body .= '<h2>Informacja o zmianie statusu zamówienia</h2>';

    // Tabela podstawowa
    $body .= '<table border="1" cellpadding="5" cellspacing="0" style="border-collapse: collapse;">';
    $body .= '<tr><th>Numer zamówienia</th><td>' . htmlspecialchars($orderData['order_code']) . '</td></tr>';
    $body .= '<tr><th>Nazwa zamówienia</th><td>' . htmlspecialchars($orderData['order_name']) . '</td></tr>';
    $body .= '<tr><th>Data zamówienia</th><td>' . htmlspecialchars($orderData['order_date']) . '</td></tr>';
    $body .= '<tr><th>Klient</th><td>' . htmlspecialchars($orderData['client_name']) . '</td></tr>';
    $body .= '<tr><th>Firma klienta</th><td>' . htmlspecialchars($orderData['client_company']) . '</td></tr>';
    $body .= '<tr><th>Odbiorca</th><td>' . htmlspecialchars($orderData['recipient_name']) . '</td></tr>';
    $body .= '<tr><th>Firma odbiorcy</th><td>' . htmlspecialchars($orderData['recipient_company']) . '</td></tr>';
    $body .= '<tr><th>Status</th><td>' . htmlspecialchars($statusName) . '</td></tr>';
    if (!empty($orderData['notes'])) $body .= '<tr><th>Notatka</th><td>' . htmlspecialchars($orderData['notes']) . '</td></tr>';
    if (!empty($orderData['invoice_number'])) $body .= '<tr><th>Faktura</th><td>' . htmlspecialchars($orderData['invoice_number']) . '</td></tr>';
    if (!empty($orderData['warranty_date'])) $body .= '<tr><th>Gwarancja do</th><td>' . htmlspecialchars($orderData['warranty_date']) . '</td></tr>';
    $body .= '</table>';

    // Tabela produktów z datą produkcji
    if (!empty($orderData['products'])) {
        $body .= '<h3>Produkty</h3>';
        $body .= '<table border="1" cellpadding="5" cellspacing="0">
                    <tr>
                        <th>Nazwa</th>
                        <th>Numer seryjny</th>
                        <th>Data produkcji</th>
                    </tr>';
        foreach ($orderData['products'] as $p) {
            $body .= '<tr>
                        <td>' . htmlspecialchars($p['name'] ?? '') . '</td>
                        <td>' . htmlspecialchars($p['serial_number'] ?? '') . '</td>
                        <td>' . htmlspecialchars($p['production_date'] ?? '') . '</td>
                      </tr>';
        }
        $body .= '</table>';
    }

    $body .= '</body></html>';
    $subject = "Zmiana statusu zamówienia: " . ($orderData['order_code'] ?? '');

    $mail = new PHPMailer(true);

    try {
        $mail->CharSet   = 'UTF-8';
        $mail->Encoding  = 'base64';
        $mail->setLanguage('pl');

        $mail->isSMTP();
        $mail->SMTPDebug = 2;
        $mail->Debugoutput = 'error_log';
        $mail->Host       = 'smtp.iq.pl';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'dashboard@etagliwice.pl';
        $mail->Password   = 'QQhOPM2M1Fc1LuSHBwKc';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        $mail->Port       = 465;

        $mail->setFrom('dashboard@etagliwice.pl', 'Dashboard ETA');

        foreach ($recipients as $to) {
            if (!empty($to)) $mail->addAddress($to);
        }

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $body;

        // ZAŁĄCZNIKI tylko dla "Dostarczone"
        if ($statusName === 'Dostarczone') {
            $attachments = [];
            if (!empty($handover_protocol)) $attachments[] = $handover_protocol;
            if (!empty($declaration_type)) {
                foreach (explode('|', $declaration_type) as $f) {
                    if (!empty($f)) $attachments[] = $f;
                }
            }

            foreach ($attachments as $file) {
                $fullPath = $_SERVER['DOCUMENT_ROOT'] . $file;
                if (file_exists($fullPath)) {
                    $mail->addAttachment($fullPath);
                    error_log("Dodano załącznik: $fullPath");
                } else {
                    error_log("Brak załącznika: $fullPath");
                }
            }
        }

        $mail->send();
        error_log("Mail wysłany poprawnie dla zamówienia ID $orderId.");
        return true;

    } catch (Exception $e) {
        error_log("Błąd wysyłki maila dla zamówienia ID $orderId: {$mail->ErrorInfo} | Exception: {$e->getMessage()}");
        return false;
    }
}
