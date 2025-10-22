<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'student') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

require_once 'db.php';

// Get student's level and program from session
$studentLevel = $_SESSION['user']['level'] ?? '100';
$studentProgram = $_SESSION['user']['program'] ?? 'Computer Engineering';

// Fetch course materials filtered by student's level and program
$stmt = $conn->prepare("SELECT id, title, description, filename, uploaded_at FROM course_materials WHERE level = ? AND program = ? ORDER BY uploaded_at DESC");
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit();
}
$stmt->bind_param("ss", $studentLevel, $studentProgram);

if (!$stmt->execute()) {
    echo json_encode(['success' => false, 'message' => 'Failed to execute query: ' . $stmt->error]);
    exit();
}

$result = $stmt->get_result();
if (!$result) {
    echo json_encode(['success' => false, 'message' => 'Failed to get result set: ' . $stmt->error]);
    exit();
}

$materials = [];
while ($row = $result->fetch_assoc()) {
    $materials[] = $row;
}

echo json_encode(['success' => true, 'materials' => $materials]);

$stmt->close();
$conn->close();
?>
