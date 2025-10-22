<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'student') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

try {
    require_once 'db.php';
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Database connection error: ' . $e->getMessage()]);
    exit();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

// Get student's level and program from session
$studentLevel = $_SESSION['user']['level'] ?? '100';
$studentProgram = $_SESSION['user']['program'] ?? 'Computer Engineering';

// Fetch assignments filtered by student's level and program
$stmt = $conn->prepare("SELECT id, title, description, filename, due_date, uploaded_at FROM assignments WHERE level = ? AND program = ? ORDER BY uploaded_at DESC");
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

$assignments = [];
while ($row = $result->fetch_assoc()) {
    $assignments[] = $row;
}

echo json_encode(['success' => true, 'assignments' => $assignments]);

$stmt->close();
$conn->close();
?>
