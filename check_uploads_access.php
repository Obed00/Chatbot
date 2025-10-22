<?php
// Simple script to check existence and readability of PDF files in uploads directory

$uploadsDir = __DIR__ . '/uploads';

if (!is_dir($uploadsDir)) {
    echo "Uploads directory does not exist.\n";
    exit(1);
}

$files = scandir($uploadsDir);
$pdfFiles = array_filter($files, function($file) {
    return preg_match('/\.pdf$/i', $file);
});

if (empty($pdfFiles)) {
    echo "No PDF files found in uploads directory.\n";
    exit(1);
}

echo "Checking PDF files in uploads directory:\n";

foreach ($pdfFiles as $file) {
    $filePath = $uploadsDir . '/' . $file;
    echo "File: $file - ";
    if (file_exists($filePath)) {
        echo "Exists, ";
        if (is_readable($filePath)) {
            echo "Readable\n";
        } else {
            echo "Not readable\n";
        }
    } else {
        echo "Does not exist\n";
    }
}
?>
