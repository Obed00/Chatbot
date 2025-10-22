<?php
require_once 'db.php';

// Insert sample assignments for different levels
$assignments = [
    [
        'lecturer_id' => 1,
        'title' => 'Introduction to Programming Assignment 1',
        'description' => 'Complete the basic programming exercises in Chapter 1.',
        'filename' => 'assignment1.pdf',
        'due_date' => '2024-12-15',
        'level' => '100'
    ],
    [
        'lecturer_id' => 1,
        'title' => 'Data Structures Project',
        'description' => 'Implement a binary search tree with insertion, deletion, and traversal operations.',
        'filename' => 'data_structures_project.pdf',
        'due_date' => '2024-12-20',
        'level' => '200'
    ],
    [
        'lecturer_id' => 1,
        'title' => 'Database Design Assignment',
        'description' => 'Design and implement a database schema for a library management system.',
        'filename' => 'db_design_assignment.pdf',
        'due_date' => '2024-12-25',
        'level' => '300'
    ],
    [
        'lecturer_id' => 1,
        'title' => 'Final Year Project Proposal',
        'description' => 'Submit your final year project proposal with objectives and methodology.',
        'filename' => 'fyp_proposal.pdf',
        'due_date' => '2024-12-30',
        'level' => '400'
    ]
];

foreach ($assignments as $assignment) {
    $stmt = $conn->prepare("INSERT INTO assignments (lecturer_id, title, description, filename, due_date, level, uploaded_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("isssss", $assignment['lecturer_id'], $assignment['title'], $assignment['description'], $assignment['filename'], $assignment['due_date'], $assignment['level']);
    if ($stmt->execute()) {
        echo "Inserted assignment: " . $assignment['title'] . "\n";
    } else {
        echo "Error inserting assignment: " . $stmt->error . "\n";
    }
    $stmt->close();
}

echo "Sample assignments inserted successfully!\n";
$conn->close();
?>
