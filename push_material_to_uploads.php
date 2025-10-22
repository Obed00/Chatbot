<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'student') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

require_once 'db.php';

$input = json_decode(file_get_contents('php://input'), true);
$filename = $input['filename'] ?? '';

if (empty($filename)) {
    echo json_encode(['success' => false, 'message' => 'Filename is required']);
    exit();
}

// Sanitize filename to prevent directory traversal
$filename = basename($filename);
$filePath = __DIR__ . '/uploads/' . $filename;

if (!file_exists($filePath)) {
    echo json_encode(['success' => false, 'message' => 'File not found']);
    exit();
}

// Since the file is already in uploads, just return success
// In a real scenario, you might copy to another location or perform some action
echo json_encode(['success' => true, 'message' => 'File is already in uploads directory']);
?>
