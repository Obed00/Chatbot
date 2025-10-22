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

$stmt = $conn->prepare("SELECT id, title, description, filename, level, uploaded_at FROM course_materials WHERE lecturer_id = ? ORDER BY uploaded_at DESC");
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit();
}

$stmt->bind_param("i", $lecturerId);
$stmt->execute();
$result = $stmt->get_result();

$materials = [];
while ($row = $result->fetch_assoc()) {
    $materials[] = $row;
}

echo json_encode(['success' => true, 'materials' => $materials]);

$stmt->close();
$conn->close();
?>
