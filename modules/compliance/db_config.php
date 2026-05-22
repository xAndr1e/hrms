<?php
//db_config.php-shared database connection
$servername="localhost";
$username="root";
$password="";
$dbname="demo";
// create connection+
$conn = new mysqli($servername, $username, $password, $dbname);
// check connection
if ($conn->connect_error) {
    // return a JSON-style error if accessed via API
     die(json_encode([
      "status" => "error",
      "message" => "Database connection failed: " . $conn->connect_error
     ]));

    }
    // Set character encoding
    $conn->set_charset("utf8mb4");
    // Optional: report mysqli errors during development
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
?>