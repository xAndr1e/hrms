<?php
$host = 'localhost';
$dbname = "demo";
$username = "root";
$password = "";

// PDO connection (used for newer parts)
try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// ✅ Add this MySQLi connection for legacy scripts
$conn = new mysqli($host, $username, $password, $dbname);
if ($conn->connect_error) {
    die("MySQLi Connection failed: " . $conn->connect_error);
}

// ✅ Backward compatibility
$mysqli = $conn;
?>
