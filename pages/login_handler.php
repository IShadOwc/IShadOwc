<?php
session_start();
require_once "../includes/db.php"; // zakładam że w tym pliku masz $mysqli


if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $username = trim($_POST["username"] ?? '');
    $password = trim($_POST["password"] ?? '');
    $remember = isset($_POST["remember"]);

    if (empty($username) || empty($password)) {
        $_SESSION["login_error"] = "Podaj login i hasło.";
        header("Location: login.php");
        exit;
    }

    $stmt = $mysqli->prepare("SELECT id, password_hash FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $stmt->bind_result($user_id, $password_hash);
    $found = $stmt->fetch();
    $stmt->close();

    if ($found && password_verify($password, $password_hash)) {
        $_SESSION["user_id"] = $user_id;
        $mysqli->query("UPDATE users SET last_login = NOW() WHERE id = $user_id");

        // 🔹 Obsługa "zapamiętaj mnie"
        if ($remember) {
            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', time() + 30 * 24 * 60 * 60);
            $stmt = $mysqli->prepare("INSERT INTO sessions (user_id, token, expires) VALUES (?, ?, ?)");
            $stmt->bind_param("iss", $user_id, $token, $expires);
            $stmt->execute();
            $stmt->close();
            setcookie("rememberme", $token, time() + 30 * 24 * 60 * 60, "/");
        }

        header("Location: dashboard.php");
        exit;
    } else {
        $_SESSION["login_error"] = "Nieprawidłowy login lub hasło.";
        header("Location: login.php");
        exit;
    }
} else {
    header("Location: login.php");
    exit;
}
