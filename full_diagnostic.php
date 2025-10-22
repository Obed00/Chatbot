<?php
require 'db.php';

echo "=== COMPREHENSIVE DATABASE DIAGNOSTIC ===\n\n";

echo "1. DATABASE CONNECTION:\n";
echo "Host: localhost\n";
echo "User: root\n";
echo "Database: account\n";
echo "Connection Status: ";
if ($conn->connect_error) {
    echo "FAILED - " . $conn->connect_error . "\n";
    exit;
} else {
    echo "SUCCESS\n";
}

echo "\n2. USER PRIVILEGES:\n";
$result = $conn->query("SHOW GRANTS FOR CURRENT_USER");
if ($result) {
    while ($row = $result->fetch_row()) {
        echo "- " . $row[0] . "\n";
    }
} else {
    echo "Could not retrieve user privileges: " . $conn->error . "\n";
}

echo "\n3. DATABASE TABLES:\n";
$result = $conn->query("SHOW TABLES");
$tables = [];
while ($row = $result->fetch_array()) {
    $tables[] = $row[0];
    echo "- " . $row[0] . "\n";
}

echo "\n4. KNOWLEDGE_BASE TABLE ANALYSIS:\n";
if (in_array('knowledge_base', $tables)) {
    echo "✅ knowledge_base table exists\n";

    // Check table structure
    echo "\n   Table Structure:\n";
    $result = $conn->query("DESCRIBE knowledge_base");
    $columns = [];
    while ($row = $result->fetch_assoc()) {
        $columns[] = $row['Field'];
        echo "   - " . $row['Field'] . " (" . $row['Type'] . ") " . ($row['Null'] == 'NO' ? 'NOT NULL' : 'NULL') . "\n";
    }

    // Check for required columns
    $required_columns = ['id', 'question', 'answer', 'filename', 'lecturer_id', 'created_at'];
    $missing_columns = array_diff($required_columns, $columns);
    if (!empty($missing_columns)) {
        echo "\n   ❌ MISSING COLUMNS: " . implode(', ', $missing_columns) . "\n";
    } else {
        echo "\n   ✅ All required columns present\n";
    }

    // Check foreign key constraints
    echo "\n   Foreign Key Constraints:\n";
    $result = $conn->query("SELECT CONSTRAINT_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
                           FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE
                           WHERE TABLE_NAME = 'knowledge_base' AND TABLE_SCHEMA = 'account'
                           AND REFERENCED_TABLE_NAME IS NOT NULL");
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            echo "   - " . $row['CONSTRAINT_NAME'] . ": " . $row['COLUMN_NAME'] . " -> " . $row['REFERENCED_TABLE_NAME'] . "." . $row['REFERENCED_COLUMN_NAME'] . "\n";
        }
    } else {
        echo "   - No foreign key constraints found\n";
    }

    // Check if users table exists for foreign key
    echo "\n   Referenced Tables Check:\n";
    if (in_array('users', $tables)) {
        echo "   ✅ users table exists (required for lecturer_id foreign key)\n";

        // Check if lecturer user exists
        $result = $conn->query("SELECT id, name, role FROM users WHERE role = 'lecturer' LIMIT 5");
        if ($result && $result->num_rows > 0) {
            echo "   ✅ Lecturer users found:\n";
            while ($row = $result->fetch_assoc()) {
                echo "      - ID: " . $row['id'] . ", Name: " . $row['name'] . "\n";
            }
        } else {
            echo "   ⚠️  No lecturer users found in database\n";
        }
    } else {
        echo "   ❌ users table does NOT exist - foreign key constraint will fail\n";
    }

    // Test the exact queries from manage_knowledge_base.php
    echo "\n5. QUERY TESTS:\n";

    // Test SELECT query
    echo "   Testing SELECT query: ";
    $lecturerId = 1; // Test with ID 1
    $stmt = $conn->prepare("SELECT id, question, answer, filename, created_at FROM knowledge_base WHERE lecturer_id = ? ORDER BY created_at DESC");

    if ($stmt === false) {
        echo "FAILED\n";
        echo "   Error: " . $conn->error . "\n";
        echo "   Possible causes:\n";
        echo "   - SQL syntax error\n";
        echo "   - Missing columns\n";
        echo "   - Foreign key constraint issues\n";
        echo "   - Insufficient permissions\n";
    } else {
        echo "SUCCESS\n";

        if ($stmt->bind_param("i", $lecturerId)) {
            echo "   Parameter binding: SUCCESS\n";

            if ($stmt->execute()) {
                echo "   Query execution: SUCCESS\n";
                $result = $stmt->get_result();
                $count = $result->num_rows;
                echo "   Found $count knowledge base entries\n";
            } else {
                echo "   Query execution: FAILED - " . $stmt->error . "\n";
            }
        } else {
            echo "   Parameter binding: FAILED\n";
        }
        $stmt->close();
    }

    // Test INSERT query
    echo "\n   Testing INSERT query: ";
    $stmt = $conn->prepare("INSERT INTO knowledge_base (question, answer, filename, lecturer_id) VALUES (?, ?, ?, ?)");

    if ($stmt === false) {
        echo "FAILED\n";
        echo "   Error: " . $conn->error . "\n";
    } else {
        echo "SUCCESS\n";
        $stmt->close();
    }

    // Test DELETE query
    echo "\n   Testing DELETE query: ";
    $stmt = $conn->prepare("DELETE FROM knowledge_base WHERE id = ? AND lecturer_id = ?");

    if ($stmt === false) {
        echo "FAILED\n";
        echo "   Error: " . $conn->error . "\n";
    } else {
        echo "SUCCESS\n";
        $stmt->close();
    }

} else {
    echo "❌ knowledge_base table does NOT exist\n";
    echo "   Run: php create_table.php\n";
}

echo "\n6. SAMPLE DATA:\n";
if (in_array('knowledge_base', $tables)) {
    $result = $conn->query("SELECT COUNT(*) as count FROM knowledge_base");
    $row = $result->fetch_assoc();
    echo "Total entries: " . $row['count'] . "\n";

    if ($row['count'] > 0) {
        $result = $conn->query("SELECT id, question, lecturer_id FROM knowledge_base LIMIT 3");
        echo "Sample entries:\n";
        while ($row = $result->fetch_assoc()) {
            echo "- ID: " . $row['id'] . ", Question: " . substr($row['question'], 0, 50) . "...\n";
        }
    }
}

$conn->close();
echo "\n=== DIAGNOSTIC COMPLETE ===\n";
?>
