<?php
require 'db.php';

$sql = "ALTER TABLE student_assignments ADD COLUMN is_late BOOLEAN DEFAULT FALSE";

if ($conn->query($sql) === TRUE) {
    echo "Table updated successfully";
} else {
    echo "Error updating table: " . $conn->error;
}

$conn->close();
?>
