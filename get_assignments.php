<?php
session_start();
header('Content-Type: application/json');
ob_start();

try {
    if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'lecturer') {
        echo json_encode(['success' => false, 'message' => 'Unauthorized']);
        exit();
    }

    require_once 'db.php';

    error_reporting(E_ALL);
    ini_set('display_errors', 0);
    ini_set('display_startup_errors', 0);
    ini_set('log_errors', 1);

    $lecturerId = $_SESSION['user']['id'] ?? null;
    if (!$lecturerId) {
        echo json_encode(['success' => false, 'message' => 'Lecturer ID not found in session']);
        exit();
    }

    $stmt = $conn->prepare("SELECT id, title, description, filename, due_date, level, program, uploaded_at FROM assignments WHERE lecturer_id = ? ORDER BY level, program, uploaded_at DESC");
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
        exit();
    }

    $stmt->bind_param("i", $lecturerId);

    if (!$stmt->execute()) {
        echo json_encode(['success' => false, 'message' => 'Failed to execute query: ' . $stmt->error]);
        exit();
    }

    $result = $stmt->get_result();
    if (!$result) {
        echo json_encode(['success' => false, 'message' => 'Failed to get result set: ' . $stmt->error]);
        exit();
    }

    $assignmentsByLevel = [
        '100' => [
            'Computer Engineering' => [],
            'Electrical Student' => []
        ],
        '200' => [
            'Computer Engineering' => [],
            'Electrical Student' => []
        ],
        '300' => [
            'Computer Engineering' => [],
            'Electrical Student' => []
        ],
        '400' => [
            'Computer Engineering' => [],
            'Electrical Student' => []
        ]
    ];

    while ($row = $result->fetch_assoc()) {
        $level = $row['level'];
        $program = $row['program'];
        if (isset($assignmentsByLevel[$level][$program])) {
            $assignmentsByLevel[$level][$program][] = $row;
        } else {
            $assignmentsByLevel['100']['Computer Engineering'][] = $row;
        }
    }

    $stmt->close();
    $conn->close();

    echo json_encode(['success' => true, 'assignments' => $assignmentsByLevel]);
} catch (Exception $e) {
    ob_end_clean();
    echo json_encode(['success' => false, 'message' => 'Exception: ' . $e->getMessage()]);
}

ob_end_flush();
?>
