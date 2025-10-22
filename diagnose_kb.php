<?php
require 'db.php';

echo "=== KNOWLEDGE BASE DIAGNOSTIC ===\n\n";

echo "1. Database Connection: ";
if ($conn->connect_error) {
    echo "FAILED - " . $conn->connect_error . "\n";
    exit;
} else {
    echo "SUCCESS\n";
}

echo "\n2. Checking tables:\n";
$result = $conn->query("SHOW TABLES");
$tables = [];
while ($row = $result->fetch_array()) {
    $tables[] = $row[0];
    echo "- " . $row[0] . "\n";
}

echo "\n3. Checking knowledge_base table:\n";
if (in_array('knowledge_base', $tables)) {
    echo "✅ knowledge_base table exists\n";

    // Check table structure
    $result = $conn->query("DESCRIBE knowledge_base");
    echo "Columns:\n";
    while ($row = $result->fetch_assoc()) {
        echo "- " . $row['Field'] . " (" . $row['Type'] . ")\n";
    }

    // Check if users table exists (for foreign key)
    echo "\n4. Checking users table (for foreign key):\n";
    if (in_array('users', $tables)) {
        echo "✅ users table exists\n";
    } else {
        echo "❌ users table does NOT exist - this will cause foreign key errors\n";
    }

    // Test the exact query from manage_knowledge_base.php
    echo "\n5. Testing the problematic query:\n";
    $lecturerId = 1; // Test with ID 1
    $stmt = $conn->prepare("SELECT id, question, answer, filename, created_at FROM knowledge_base WHERE lecturer_id = ? ORDER BY created_at DESC");

    if ($stmt === false) {
        echo "❌ Query preparation FAILED: " . $conn->error . "\n";
        echo "This could be due to:\n";
        echo "- SQL syntax error\n";
        echo "- Missing columns\n";
        echo "- Foreign key constraint issues\n";
    } else {
        echo "✅ Query preparation SUCCESS\n";

        if ($stmt->bind_param("i", $lecturerId)) {
            echo "✅ Parameter binding SUCCESS\n";

            if ($stmt->execute()) {
                echo "✅ Query execution SUCCESS\n";
                $result = $stmt->get_result();
                $count = $result->num_rows;
                echo "Found $count knowledge base entries\n";
            } else {
                echo "❌ Query execution FAILED: " . $stmt->error . "\n";
            }
        } else {
            echo "❌ Parameter binding FAILED\n";
        }
        $stmt->close();
    }

} else {
    echo "❌ knowledge_base table does NOT exist\n";
    echo "Run: php create_table.php\n";
}

echo "\n6. Sample data check:\n";
if (in_array('knowledge_base', $tables)) {
    $result = $conn->query("SELECT COUNT(*) as count FROM knowledge_base");
    $row = $result->fetch_assoc();
    echo "Total entries: " . $row['count'] . "\n";
}

$conn->close();
echo "\n=== DIAGNOSTIC COMPLETE ===\n";
?>
