<?php
require 'db.php';

echo "Testing database connection...\n";

if ($conn->connect_error) {
    echo "Connection failed: " . $conn->connect_error . "\n";
    exit;
}

echo "Connection successful!\n";

// Test basic query
$result = $conn->query("SELECT 1 as test");
if ($result) {
    $row = $result->fetch_assoc();
    echo "Basic query works: " . $row['test'] . "\n";
} else {
    echo "Basic query failed: " . $conn->error . "\n";
}

// Test knowledge_base table
$result = $conn->query("SHOW TABLES LIKE 'knowledge_base'");
if ($result && $result->num_rows > 0) {
    echo "knowledge_base table exists\n";

    // Test the exact query
    $stmt = $conn->prepare("SELECT id, question, answer, filename, created_at FROM knowledge_base WHERE lecturer_id = ? ORDER BY created_at DESC");
    if ($stmt) {
        echo "Query preparation successful\n";
        $lecturerId = 1;
        if ($stmt->bind_param("i", $lecturerId)) {
            echo "Parameter binding successful\n";
            if ($stmt->execute()) {
                echo "Query execution successful\n";
                $result = $stmt->get_result();
                echo "Found " . $result->num_rows . " entries\n";
            } else {
                echo "Query execution failed: " . $stmt->error . "\n";
            }
        } else {
            echo "Parameter binding failed\n";
        }
        $stmt->close();
    } else {
        echo "Query preparation failed: " . $conn->error . "\n";
    }
} else {
    echo "knowledge_base table does not exist\n";
}

$conn->close();
echo "Test completed.\n";
?>
