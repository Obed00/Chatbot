<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'student') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

require_once 'db.php';

$input = json_decode(file_get_contents('php://input'), true);
$materialId = $input['material_id'] ?? null;
$status = $input['status'] ?? null; // 'reading' or 'completed'

if (!$materialId || !in_array($status, ['reading', 'completed'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid input']);
    exit();
}

$studentId = $_SESSION['user']['id'];
$currentTime = date('Y-m-d H:i:s');

// Check if progress record exists
$stmt = $conn->prepare("SELECT id, status FROM student_material_progress WHERE student_id = ? AND material_id = ?");
$stmt->bind_param("ii", $studentId, $materialId);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    // Update existing record
    $row = $result->fetch_assoc();
    $currentStatus = $row['status'];

    if ($status === 'completed' && $currentStatus !== 'completed') {
        // Mark as completed
        $updateStmt = $conn->prepare("UPDATE student_material_progress SET status = 'completed', completed_at = ?, updated_at = NOW() WHERE student_id = ? AND material_id = ?");
        $updateStmt->bind_param("sii", $currentTime, $studentId, $materialId);
    } elseif ($status === 'reading' && $currentStatus === 'not_started') {
        // Start reading
        $updateStmt = $conn->prepare("UPDATE student_material_progress SET status = 'reading', started_at = ?, updated_at = NOW() WHERE student_id = ? AND material_id = ?");
        $updateStmt->bind_param("sii", $currentTime, $studentId, $materialId);
    } else {
        echo json_encode(['success' => true, 'message' => 'No update needed']);
        exit();
    }
} else {
    // Insert new record
    if ($status === 'completed') {
        $insertStmt = $conn->prepare("INSERT INTO student_material_progress (student_id, material_id, status, started_at, completed_at) VALUES (?, ?, 'completed', ?, ?)");
        $insertStmt->bind_param("iiss", $studentId, $materialId, $currentTime, $currentTime);
    } else {
        $insertStmt = $conn->prepare("INSERT INTO student_material_progress (student_id, material_id, status, started_at) VALUES (?, ?, 'reading', ?)");
        $insertStmt->bind_param("iis", $studentId, $materialId, $currentTime);
    }
    $insertStmt = $insertStmt ?? null;
}

if (isset($updateStmt) && $updateStmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Progress updated']);
} elseif (isset($insertStmt) && $insertStmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Progress recorded']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to update progress']);
}

$stmt->close();
if (isset($updateStmt)) $updateStmt->close();
if (isset($insertStmt)) $insertStmt->close();
$conn->close();
?>
