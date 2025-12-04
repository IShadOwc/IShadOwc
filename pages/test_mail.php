<?php
require __DIR__ . '/vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_test_mail'])) {
    $to = trim($_POST['recipient_email'] ?? '');
    $subject = "Testowy e-mail z serwera";
    $message = "To jest testowa wiadomość wysłana z serwera Linux.";

    if (filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = 'smtp.mailtrap.io';
            $mail->SMTPAuth = true;
            $mail->Username = 'MAILTRAP_USERNAME'; // Twój username
            $mail->Password = 'MAILTRAP_PASSWORD'; // Twoje hasło
            $mail->Port = 2525;

            $mail->setFrom('dashboard@etagliwice.pl', 'Dashboard ETA');
            $mail->addAddress($to);

            $mail->Subject = $subject;
            $mail->Body = $message;

            $mail->send();
            echo "<p style='color:green;'>✅ E-mail został wysłany do: $to</p>";
        } catch (Exception $e) {
            // Obsługa wyjątków PHPMailer
            echo "<p style='color:red;'>❌ Wysyłka nie powiodła się: {$e->getMessage()}</p>";
        }
    } else {
        echo "<p style='color:red;'>❌ Nieprawidłowy adres e-mail.</p>";
    }
}
?>

<button method_exists="post" style=margin-bottom:3055px;"></button>
<form method="post" style="margin-top:20px;">
  <label for="recipient_email">Wprowadź e-mail odbiorcy:</label><br>
  <input type="email" name="recipient_email" id="recipient_email" required style="width:300px;"><br><br>
  <button type="submit" name="send_test_mail" style="padding:8px 16px;">📧 Wyślij testowy e-mail</button>
</form>
