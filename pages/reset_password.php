<?php
// Obsługa resetowania hasła
require_once '../includes/db.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['email'])) {
    $email = trim($_POST['email']);
    $stmt = $mysqli->prepare("SELECT id FROM users WHERE email=?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $stmt->bind_result($uid);
    if ($stmt->fetch()) {
        $token = bin2hex(random_bytes(32));
        $expiry = date('Y-m-d H:i:s', time()+3600);
        $stmt->close();
        $stmt = $mysqli->prepare("UPDATE users SET reset_token=?, reset_expiry=? WHERE id=?");
        $stmt->bind_param("ssi", $token, $expiry, $uid);
        $stmt->execute();
        $stmt->close();
        // Wyślij e-mail z linkiem do resetu (implementacja zależna od serwera)
        // mail($email, "Reset hasła", "Link: https://twojastrona/reset_password.php?token=$token");
        echo "Wysłano link do resetu hasła na podany e-mail.";
    } else {
        echo "Nie znaleziono użytkownika z tym e-mailem.";
    }
}
?>
<!DOCTYPE html>
<html lang="pl">
<head>
  <meta charset="UTF-8">
  <title>Resetowanie hasła</title>
</head>
<body>
  <h2>Resetowanie hasła</h2>
  <form method="post">
    <label>E-mail:</label>
    <input type="email" name="email" required>
    <button type="submit">Wyślij link resetujący</button>
  </form>
</body>
</html>
