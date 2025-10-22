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

if (!isset($_POST['title']) || !isset($_POST['description']) || !isset($_POST['due_date']) || !isset($_POST['level']) || !isset($_POST['program']) || !isset($_FILES['file'])) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

$title = trim($_POST['title']);
$description = trim($_POST['description']);
$due_date = $_POST['due_date'];
$level = $_POST['level'];
$program = $_POST['program'];
$file = $_FILES['file'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'File upload error']);
    exit();
}

// Validate file type and size as needed
$allowedTypes = [
    'application/pdf',
    'application/msword',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'application/vnd.ms-powerpoint',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'image/jpeg',
    'image/png',
    'text/plain',
    'application/zip'
];
if (!in_array($file['type'], $allowedTypes)) {
    echo json_encode(['success' => false, 'message' => 'Invalid file type']);
    exit();
}

$maxFileSize = 10 * 1024 * 1024; // 10MB
if ($file['size'] > $maxFileSize) {
    echo json_encode(['success' => false, 'message' => 'File too large']);
    exit();
}

$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$filename = uniqid() . '_' . basename($file['name']);
$targetPath = $uploadDir . $filename;

if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
    echo json_encode(['success' => false, 'message' => 'Failed to move uploaded file']);
    exit();
}

// Insert into database
require_once 'db.php';

$lecturerId = $_SESSION['user']['id'] ?? null;
if (!$lecturerId) {
    echo json_encode(['success' => false, 'message' => 'Lecturer ID not found in session']);
    exit();
}

// Insert into assignments table with level and program
$stmt = $conn->prepare("INSERT INTO assignments (lecturer_id, title, description, filename, due_date, level, program, uploaded_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit();
}

$stmt->bind_param("issssss", $lecturerId, $title, $description, $filename, $due_date, $level, $program);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Assignment uploaded successfully']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to save assignment']);
}

$stmt->close();
$conn->close();
?>
