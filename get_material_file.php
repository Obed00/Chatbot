<?php
session_start();

// Enable error logging
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/logs/material_file_errors.log');

// Create logs directory if it doesn't exist
if (!is_dir(__DIR__ . '/logs')) {
    mkdir(__DIR__ . '/logs', 0755, true);
}

// Check if user is logged in (allow any authenticated user to access materials)
if (!isset($_SESSION['user'])) {
    error_log("Unauthorized access attempt to get_material_file.php - no session");
    http_response_code(403);
    echo 'Unauthorized';
    exit();
}

require_once 'db.php';

$materialId = $_GET['material_id'] ?? '';

if (empty($materialId) || !is_numeric($materialId)) {
    error_log("Invalid material ID provided: " . $materialId);
    http_response_code(400);
    echo 'Invalid Material ID';
    exit();
}

// Get filename from database
$sql = "SELECT filename FROM course_materials WHERE id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    error_log("Database prepare error: " . $conn->error);
    http_response_code(500);
    echo 'Database error: ' . $conn->error;
    exit();
}
$stmt->bind_param("i", $materialId);

if (!$stmt->execute()) {
    error_log("Query execution failed: " . $stmt->error);
    http_response_code(500);
    echo 'Failed to execute query: ' . $stmt->error;
    exit();
}

$result = $stmt->get_result();
if ($result->num_rows === 0) {
    error_log("Material not found in database: ID " . $materialId);
    http_response_code(404);
    echo 'File not found';
    exit();
}

$row = $result->fetch_assoc();
$filename = $row['filename'];

// Validate filename to prevent directory traversal
$filename = basename($filename);
if (empty($filename)) {
    error_log("Invalid filename for material ID " . $materialId);
    http_response_code(404);
    echo 'Invalid file';
    exit();
}

// Construct file path
$filePath = __DIR__ . '/uploads/' . $filename;

if (!file_exists($filePath)) {
    error_log("File not found on disk: " . $filePath);
    http_response_code(404);
    echo 'File not found on disk';
    exit();
}

// Check if file is readable
if (!is_readable($filePath)) {
    error_log("File not readable: " . $filePath);
    http_response_code(403);
    echo 'File not accessible';
    exit();
}

// Determine MIME type based on file extension
$fileExt = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
$mimeTypes = [
    'pdf' => 'application/pdf',
    'doc' => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'txt' => 'text/plain',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'png' => 'image/png',
    'gif' => 'image/gif',
    'ppt' => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'xls' => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
];

$mimeType = $mimeTypes[$fileExt] ?? 'application/octet-stream';

// Set headers
header('Content-Type: ' . $mimeType);
header('Content-Disposition: inline; filename="' . $filename . '"');
header('Content-Length: ' . filesize($filePath));
header('Cache-Control: private, max-age=0');

// Output file content
if (!readfile($filePath)) {
    error_log("Failed to read file: " . $filePath);
    http_response_code(500);
    echo 'Error reading file';
    exit();
}

$stmt->close();
$conn->close();
?>
