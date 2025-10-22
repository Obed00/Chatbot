<?php
require 'db.php';

echo "Updating course_materials table to add content column...\n";

// Check if table exists
$tableResult = $conn->query("SHOW TABLES LIKE 'course_materials'");
if ($tableResult->num_rows == 0) {
    echo "❌ course_materials table does not exist. Please run create_materials_table.php first.\n";
} else {
    // Check if content column exists
    $result = $conn->query("SHOW COLUMNS FROM course_materials LIKE 'content'");
    if ($result->num_rows == 0) {
        // Column does not exist, add it
        $sql = "ALTER TABLE course_materials ADD COLUMN content LONGTEXT;";
        if ($conn->query($sql) === TRUE) {
            echo "✅ course_materials table updated successfully! Content column added.\n";
        } else {
            echo "❌ Error updating table: " . $conn->error . "\n";
        }
    } else {
        echo "✅ Content column already exists in course_materials table.\n";
    }
}

$conn->close();
echo "\nTable update process completed.\n";
?>
