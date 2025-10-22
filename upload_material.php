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

if (!isset($_POST['title']) || !isset($_POST['description']) || !isset($_POST['program']) || !isset($_FILES['file'])) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

$title = trim($_POST['title']);
$description = trim($_POST['description']);
$program = $_POST['program'];
$file = $_FILES['file'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    echo json_encode(['success' => false, 'message' => 'File upload error']);
    exit();
}

// Validate file type and size as needed
$allowedTypes = ['application/pdf', 'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.openxmlformats-officedocument.presentationml.presentation', 'image/jpeg', 'image/png'];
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

// Extract text content from the file
$content = null;
if (file_exists('vendor/autoload.php')) {
    require_once 'vendor/autoload.php'; // Include Composer autoloader

    try {
        if ($file['type'] === 'application/pdf') {
            // Extract text from PDF
            $parser = new \Smalot\PdfParser\Parser();
            $pdf = $parser->parseFile($targetPath);
            $content = $pdf->getText();
        } elseif ($file['type'] === 'application/vnd.openxmlformats-officedocument.wordprocessingml.document') {
            // Extract text from DOCX
            $phpWord = \PhpOffice\PhpWord\IOFactory::load($targetPath);
            $content = '';
            foreach ($phpWord->getSections() as $section) {
                foreach ($section->getElements() as $element) {
                    if ($element instanceof \PhpOffice\PhpWord\Element\TextRun) {
                        foreach ($element->getElements() as $textElement) {
                            if ($textElement instanceof \PhpOffice\PhpWord\Element\Text) {
                                $content .= $textElement->getText() . ' ';
                            }
                        }
                    } elseif ($element instanceof \PhpOffice\PhpWord\Element\Text) {
                        $content .= $element->getText() . ' ';
                    }
                }
            }
        } elseif ($file['type'] === 'application/msword') {
            // For DOC files, we might need additional handling or skip
            $content = null; // DOC support might require different library
        }
        // For images or other types, content remains null
    } catch (Exception $e) {
        // If extraction fails, continue without content
        $content = null;
    }
}

// Insert into database
require_once 'db.php';

$lecturerId = $_SESSION['user']['id'] ?? null;
if (!$lecturerId) {
    echo json_encode(['success' => false, 'message' => 'Lecturer ID not found in session']);
    exit();
}

$level = $_POST['level'] ?? '100';
// Check if content column exists
$contentColumnExists = false;
$result = $conn->query("SHOW COLUMNS FROM course_materials LIKE 'content'");
if ($result->num_rows > 0) {
    $contentColumnExists = true;
}

if ($contentColumnExists) {
    $stmt = $conn->prepare("INSERT INTO course_materials (lecturer_id, title, description, filename, level, program, content, uploaded_at) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("issssss", $lecturerId, $title, $description, $filename, $level, $program, $content);
} else {
    $stmt = $conn->prepare("INSERT INTO course_materials (lecturer_id, title, description, filename, level, program, uploaded_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
    $stmt->bind_param("isssss", $lecturerId, $title, $description, $filename, $level, $program);
}

if (!$stmt) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $conn->error]);
    exit();
}

if ($stmt->execute()) {
    echo json_encode(['success' => true, 'message' => 'Material uploaded successfully']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to save material']);
}

$stmt->close();
$conn->close();
?>
