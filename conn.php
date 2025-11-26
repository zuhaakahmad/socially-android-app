<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization');

// Database connection settings
$host = "localhost";
$username = "root";
$password = "";
$database = "smd7b";
$port = 3307;

// Create connection
$conn = mysqli_connect($host, $username, $password, $database, $port);

// Check connection
if (!$conn) {
    die("Connection failed: " . mysqli_connect_error());
}

// Set charset to UTF-8
mysqli_set_charset($conn, "utf8mb4");

// Optional: Display success message (remove in production)
// echo "Connected successfully to database: " . mysqli_get_host_info($conn) . "<br>";

// Don't close connection here - it will be used by other files

?>