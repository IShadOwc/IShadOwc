<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Parametry po³¹czenia
$servername = "localhost";
$username   = "root";
$password   = "";

// wybór bazy (rcp albo eta_dashboard)
$database   = "eta_dashboard"; // <- zmieñ tutaj na "rcp" jeœli chcesz tê bazê

// utworzenie po³¹czenia
$mysqli = new mysqli($servername, $username, $password, $database);

// sprawdŸ po³¹czenie
if ($mysqli->connect_errno) {
    die("B³¹d po³¹czenia z baz¹ danych: (" . $mysqli->connect_errno . ") " . $mysqli->connect_error);
}

// ustaw kodowanie znaków
$mysqli->set_charset("utf8mb4");
?>
