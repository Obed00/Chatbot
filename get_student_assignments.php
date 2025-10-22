<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'lecturer') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

require_once 'db.php';

$lecturerId = $_SESSION['user']['id'] ?? null;
if (!$lecturerId) {
    echo json_encode(['success' => false, 'message' => 'Lecturer ID not found in session']);
    exit();
}

// Query to get student assignments for this lecturer's assignments, including level and student index
$stmt = $conn->prepare("
    SELECT sa.id, sa.student_id, u.name AS student_name, u.studentId AS student_index, sa.assignment_id,
           a.title AS assignment_title, a.level AS assignment_level,
           sa.filename, sa.uploaded_at, sa.is_late
    FROM student_assignments sa
    JOIN users u ON sa.student_id = u.id
    JOIN assignments a ON sa.assignment_id = a.id
    WHERE a.lecturer_id = ?
    ORDER BY a.level, sa.uploaded_at DESC
");
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit();
}

$stmt->bind_param("i", $lecturerId);
$stmt->execute();
$result = $stmt->get_result();

// Group submissions by level
$submissionsByLevel = [
    '100' => [],
    '200' => [],
    '300' => [],
    '400' => []
];

while ($row = $result->fetch_assoc()) {
    $level = $row['assignment_level'];
    $submissionsByLevel[$level][] = $row;
}

echo json_encode(['success' => true, 'submissions' => $submissionsByLevel]);

$stmt->close();
$conn->close();
?>
