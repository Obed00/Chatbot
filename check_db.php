<?php
require 'db.php';

echo "Database connection: ";
if ($conn->connect_error) {
    echo "FAILED - " . $conn->connect_error . "\n";
    exit;
} else {
    echo "SUCCESS\n";
}

echo "\nTables in database:\n";
$result = $conn->query("SHOW TABLES");
if ($result) {
    while ($row = $result->fetch_array()) {
        echo "- " . $row[0] . "\n";
    }
} else {
    echo "Failed to get tables: " . $conn->error . "\n";
}

echo "\nChecking student_assignments table:\n";
$result = $conn->query("DESCRIBE student_assignments");
if ($result) {
    echo "student_assignments table exists with columns:\n";
    while ($row = $result->fetch_assoc()) {
        echo "- " . $row['Field'] . " (" . $row['Type'] . ")\n";
    }
} else {
    echo "student_assignments table does NOT exist or error: " . $conn->error . "\n";
}

$conn->close();
?>
