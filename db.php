<?php
// Database connection only
$host = "localhost";
$user = "root";          // Default XAMPP user
$password = "lil";          // Leave empty unless you set a password
$database = "account"; // Make sure this database exists

$conn = new mysqli($host, $user, $password, $database);
if ($conn->connect_error) {
    // Don't use die() as it outputs HTML. Instead, throw an exception
    throw new Exception("Database connection failed: " . $conn->connect_error);
}
