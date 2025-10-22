<?php
require_once 'db.php';

$sql = "ALTER TABLE student_assignments ADD COLUMN is_late BOOLEAN DEFAULT FALSE";

if ($conn->query($sql) === TRUE) {
    echo "Column 'is_late' added successfully to student_assignments table.";
} else {
    echo "Error adding column: " . $conn->error;
}

$conn->close();
?>
