<?php
require_once 'db.php';

$result = $conn->query("SHOW TABLES LIKE 'course_materials'");
if ($result->num_rows > 0) {
    echo "✅ course_materials table exists!\n";

    // Insert sample data
    $materials = [
        [
            'title' => 'Introduction to Programming - Chapter 1',
            'description' => 'Basic concepts of programming including variables, data types, and control structures.',
            'filename' => 'programming_chapter1.pdf',
            'level' => '100'
        ],
        [
            'title' => 'Data Structures - Binary Trees',
            'description' => 'Comprehensive guide to binary tree implementations and algorithms.',
            'filename' => 'data_structures_trees.pdf',
            'level' => '200'
        ],
        [
            'title' => 'Database Design Principles',
            'description' => 'Learn about normalization, ER diagrams, and SQL fundamentals.',
            'filename' => 'database_design.pdf',
            'level' => '300'
        ],
        [
            'title' => 'Software Engineering Best Practices',
            'description' => 'Advanced topics in software development, testing, and project management.',
            'filename' => 'software_engineering.pdf',
            'level' => '400'
        ]
    ];

    foreach ($materials as $material) {
        $stmt = $conn->prepare("INSERT INTO course_materials (lecturer_id, title, description, filename, level, uploaded_at) VALUES (1, ?, ?, ?, ?, NOW())");
        $stmt->bind_param("ssss", $material['title'], $material['description'], $material['filename'], $material['level']);
        if ($stmt->execute()) {
            echo "Inserted material: " . $material['title'] . "\n";
        } else {
            echo "Error inserting material: " . $stmt->error . "\n";
        }
        $stmt->close();
    }

    echo "Sample course materials inserted successfully!\n";
} else {
    echo "❌ course_materials table does not exist!\n";
}

$conn->close();
?>
