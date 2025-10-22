<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'student') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

if (!isset($_POST['assignment_id']) || !isset($_FILES['file'])) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

$assignmentId = intval($_POST['assignment_id']);
$file = $_FILES['file'];
$studentId = $_SESSION['user']['id'] ?? null;

if (!$studentId) {
    echo json_encode(['success' => false, 'message' => 'Student ID not found in session']);
    exit();
}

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

$uploadDir = __DIR__ . '/uploads/student_assignments/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$filename = uniqid() . '_' . basename($file['name']);
$targetPath = $uploadDir . $filename;

if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
    echo json_encode(['success' => false, 'message' => 'Failed to move uploaded file']);
    exit();
}

require_once 'db.php';

// Check if the assignment is late
$dueDateStmt = $conn->prepare("SELECT due_date FROM assignments WHERE id = ?");
if (!$dueDateStmt) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit();
}
$dueDateStmt->bind_param("i", $assignmentId);
$dueDateStmt->execute();
$dueDateResult = $dueDateStmt->get_result();
$dueDateRow = $dueDateResult->fetch_assoc();
$dueDateStmt->close();

$isLate = false;
if ($dueDateRow) {
    $dueDate = $dueDateRow['due_date'];
    $currentDate = date('Y-m-d');
    if ($currentDate > $dueDate) {
        $isLate = true;
    }
}

// Insert into database: assuming a table student_assignments with columns: id, student_id, assignment_id, filename, uploaded_at, is_late
$stmt = $conn->prepare("INSERT INTO student_assignments (student_id, assignment_id, filename, uploaded_at, is_late) VALUES (?, ?, ?, NOW(), ?)");
if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit();
}

$stmt->bind_param("iisi", $studentId, $assignmentId, $filename, $isLate);

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Assignment uploaded successfully', 'is_late' => $isLate]);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to save assignment']);
}

$stmt->close();
$conn->close();
?>
