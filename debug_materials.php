<?php
require_once 'db.php';

echo "Checking course_materials table...\n";

$result = $conn->query("SELECT COUNT(*) as count FROM course_materials");
$row = $result->fetch_assoc();
echo "Total materials: " . $row['count'] . "\n";

if ($row['count'] > 0) {
    $result = $conn->query("SELECT id, title, level, program, filename FROM course_materials LIMIT 5");
    while ($row = $result->fetch_assoc()) {
        echo "ID: {$row['id']}, Title: {$row['title']}, Level: {$row['level']}, Program: {$row['program']}, Filename: {$row['filename']}\n";
    }
}

echo "\nChecking users table for students...\n";

$result = $conn->query("SELECT id, name, level, program FROM users WHERE role = 'student' LIMIT 5");
while ($row = $result->fetch_assoc()) {
    echo "ID: {$row['id']}, Name: {$row['name']}, Level: {$row['level']}, Program: {$row['program']}\n";
}

$conn->close();
?>
