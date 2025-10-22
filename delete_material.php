<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'lecturer') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

if (!isset($_POST['material_id'])) {
    echo json_encode(['success' => false, 'message' => 'Material ID is required']);
    exit();
}

$materialId = intval($_POST['material_id']);
$lecturerId = $_SESSION['user']['id'] ?? null;

if (!$lecturerId) {
    echo json_encode(['success' => false, 'message' => 'Lecturer ID not found in session']);
    exit();
}

require_once 'db.php';

// Verify material belongs to lecturer
$stmt = $conn->prepare("SELECT filename FROM course_materials WHERE id = ? AND lecturer_id = ?");
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit();
}

$stmt->bind_param("ii", $materialId, $lecturerId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    echo json_encode(['success' => false, 'message' => 'Material not found or access denied']);
    exit();
}

$row = $result->fetch_assoc();
$filename = $row['filename'];
$stmt->close();

// Delete file from uploads directory
$uploadDir = __DIR__ . '/uploads/';
$filePath = $uploadDir . $filename;

if (file_exists($filePath)) {
    unlink($filePath);
}

// Delete record from database
$stmt = $conn->prepare("DELETE FROM course_materials WHERE id = ? AND lecturer_id = ?");
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit();
}

$stmt->bind_param("ii", $materialId, $lecturerId);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Material deleted successfully']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to delete material']);
}

$stmt->close();
$conn->close();
?>
