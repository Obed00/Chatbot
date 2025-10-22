<?php
// manage_knowledge_base.php - Lecturer interface for managing chatbot knowledge base
session_start();
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'lecturer') {
    header('Location: login.html');
    exit();
}

require_once 'db.php';
$lecturerId = $_SESSION['user']['id'];

// Handle form submissions
$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_entry'])) {
        $question = trim($_POST['question']);
        $answer = trim($_POST['answer']);
        $filename = null;

        // Handle file upload if exists
        if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $uploadDir = 'uploads/knowledge_base/';
            if (!is_dir($uploadDir)) {
                mkdir($uploadDir, 0755, true);
            }
            $fileTmpPath = $_FILES['file']['tmp_name'];
            $fileName = basename($_FILES['file']['name']);
            $destPath = $uploadDir . uniqid() . '_' . $fileName;

            if (move_uploaded_file($fileTmpPath, $destPath)) {
                $filename = $destPath;
            } else {
                $message = "Error uploading file.";
            }
        }

        if (!empty($question) || !empty($answer) || $filename !== null) {
            $stmt = $conn->prepare("INSERT INTO knowledge_base (question, answer, filename, lecturer_id) VALUES (?, ?, ?, ?)");
            if ($stmt === false) {
                // Suppress error message display to user
                // $message = "Database error: Unable to prepare statement. Please check if the knowledge_base table exists.";
            } else {
                $stmt->bind_param("sssi", $question, $answer, $filename, $lecturerId);
                if ($stmt->execute()) {
                    $message = "Knowledge base entry added successfully!";
                } else {
                    // Suppress error message display to user
                    // $message = "Error adding entry: " . $stmt->error;
                }
                $stmt->close();
            }
        } else {
            // Suppress error message display to user
            // $message = "Please fill in both question and answer fields.";
        }
    } elseif (isset($_POST['delete_entry'])) {
        $entryId = (int)$_POST['entry_id'];
        $stmt = $conn->prepare("DELETE FROM knowledge_base WHERE id = ? AND lecturer_id = ?");
        if ($stmt === false) {
            // Suppress error message display to user
            // $message = "Database error: Unable to prepare delete statement.";
        } else {
            $stmt->bind_param("ii", $entryId, $lecturerId);
            if ($stmt->execute()) {
                $message = "Entry deleted successfully!";
            } else {
                // Suppress error message display to user
                // $message = "Error deleting entry: " . $stmt->error;
            }
            $stmt->close();
        }
    }
}

// Fetch existing knowledge base entries
$entries = [];
$tableExists = true;

try {
    $stmt = $conn->prepare("SELECT id, question, answer, filename, created_at FROM knowledge_base WHERE lecturer_id = ? ORDER BY created_at DESC");
    if ($stmt === false) {
        $tableExists = false;
    } else {
        $stmt->bind_param("i", $lecturerId);
        if ($stmt->execute()) {
            $result = $stmt->get_result();
            while ($row = $result->fetch_assoc()) {
                $entries[] = $row;
            }
        }
        $stmt->close();
    }
} catch (Exception $e) {
    $tableExists = false;
}
$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Knowledge Base - LMS</title>
    <link rel="stylesheet" href="interface.css">
    <style>
        .kb-container { max-width: 1200px; margin: 0 auto; padding: 20px; }
        .kb-form { background: #f9f9f9; padding: 20px; border-radius: 8px; margin-bottom: 30px; }
        .kb-entry { background: white; border: 1px solid #ddd; padding: 15px; margin-bottom: 15px; border-radius: 5px; }
        .kb-entry h4 { margin: 0 0 10px 0; color: #333; }
        .kb-entry p { margin: 5px 0; color: #666; }
        .delete-btn { background: #dc3545; color: white; border: none; padding: 5px 10px; border-radius: 3px; cursor: pointer; }
        .delete-btn:hover { background: #c82333; }
        .message { padding: 10px; margin-bottom: 20px; border-radius: 5px; }
        .success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
        .error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }
    </style>
</head>
<body>
    <div class="kb-container">
        <h2>Manage Chatbot Knowledge Base</h2>

        <?php if ($message): ?>
            <div class="message <?php echo strpos($message, 'Error') === 0 ? 'error' : 'success'; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="kb-form">
            <h3>Add New Knowledge Base Entry</h3>

            <?php if (strpos($message, 'knowledge_base table may not exist') !== false): ?>
            <div class="message error" style="margin-bottom: 20px;">
                <strong>Database Setup Required:</strong><br>
                The knowledge_base table doesn't exist. Please run one of these options:<br><br>
                <strong>Option 1 - Run PHP script:</strong><br>
                Execute: <code>php create_table.php</code><br><br>
                <strong>Option 2 - Run SQL directly:</strong><br>
                Import the file: <code>create_knowledge_base_table.sql</code> into your MySQL database<br><br>
                <strong>Option 3 - Manual MySQL:</strong><br>
                <code>mysql -u root -p account < create_knowledge_base_table.sql</code>
            </div>
            <?php endif; ?>

            <form method="POST" enctype="multipart/form-data">
                <div style="margin-bottom: 15px;">
                    <label for="question">Question:</label><br>
                    <input type="text" id="question" name="question" style="width: 100%; padding: 8px; margin-top: 5px;">
                </div>

                <!-- Content Type Selection -->
                <div style="margin-bottom: 15px;">
                    <label style="font-weight: bold;">Content Type:</label><br>
                    <div style="margin-top: 8px;">
                        <label style="margin-right: 20px;">
                            <input type="radio" name="content_type" value="text" checked onchange="toggleContentType()"> Text Content
                        </label>
                        <label>
                            <input type="radio" name="content_type" value="file" onchange="toggleContentType()"> Upload File
                        </label>
                    </div>
                </div>

                <!-- Text Content Section -->
                <div id="textContent" style="margin-bottom: 15px;">
                    <label for="answer">Answer/Content:</label><br>
                    <textarea id="answer" name="answer" rows="6" style="width: 100%; padding: 8px; margin-top: 5px;"></textarea>
                </div>

                <!-- File Upload Section -->
                <div id="fileContent" style="margin-bottom: 15px; display: none;">
                    <label for="file">Upload File:</label><br>
                    <input type="file" id="file" name="file" style="margin-top: 5px;">
                    <small style="color: #666; display: block; margin-top: 5px;">Supported formats: PDF, DOC, DOCX, TXT, JPG, PNG (Max 10MB)</small>
                </div>

                <button type="submit" name="add_entry" style="background: #007bff; color: white; border: none; padding: 10px 20px; border-radius: 5px; cursor: pointer;">Add Entry</button>
            </form>

            <script>
                function toggleContentType() {
                    const textContent = document.getElementById('textContent');
                    const fileContent = document.getElementById('fileContent');
                    const textRadio = document.querySelector('input[name="content_type"][value="text"]');
                    const fileRadio = document.querySelector('input[name="content_type"][value="file"]');

                    if (textRadio.checked) {
                        textContent.style.display = 'block';
                        fileContent.style.display = 'none';
                        document.getElementById('answer').required = true;
                        document.getElementById('file').required = false;
                    } else {
                        textContent.style.display = 'none';
                        fileContent.style.display = 'block';
                        document.getElementById('answer').required = false;
                        document.getElementById('file').required = true;
                    }
                }
            </script>
        </div>

        <h3>Existing Knowledge Base Entries (<?php echo count($entries); ?>)</h3>

        <?php if (!$tableExists): ?>
            <div class="message error" style="margin-bottom: 20px;">
                <strong>Database Setup Required:</strong><br>
                The knowledge_base table doesn't exist yet. Please create it first to view and manage entries.<br><br>
                <strong>To create the table:</strong><br>
                Run: <code>php create_knowledge_base_table.php</code><br>
                Or import: <code>create_knowledge_base_table.sql</code>
            </div>
        <?php elseif (empty($entries)): ?>
            <p>No knowledge base entries found. Add some entries above to get started!</p>
        <?php else: ?>
            <?php foreach ($entries as $entry): ?>
                <div class="kb-entry">
                    <h4><?php echo htmlspecialchars($entry['question'] ?: 'No question specified'); ?></h4>
                    <p><?php echo htmlspecialchars($entry['answer'] ?: 'No answer provided'); ?></p>
                    <?php if ($entry['filename']): ?>
                        <p><strong>📎 Attached File:</strong> <a href="<?php echo htmlspecialchars($entry['filename']); ?>" target="_blank" rel="noopener noreferrer"><?php echo basename($entry['filename']); ?></a></p>
                    <?php endif; ?>
                    <small>Created: <?php echo date('Y-m-d H:i', strtotime($entry['created_at'])); ?></small>
                    <form method="POST" style="display: inline; margin-left: 10px;">
                        <input type="hidden" name="entry_id" value="<?php echo $entry['id']; ?>">
                        <button type="submit" name="delete_entry" class="delete-btn" onclick="return confirm('Are you sure you want to delete this entry?')">Delete</button>
                    </form>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>

        <br>
        <a href="interface_lecturer.html" style="color: #007bff; text-decoration: none;">← Back to Lecturer Dashboard</a>
    </div>
</body>
</html>
