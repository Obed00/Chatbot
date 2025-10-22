<?php
require_once 'db.php';

// Check if knowledge_base table exists
$result = $conn->query("SHOW TABLES LIKE 'knowledge_base'");
if ($result->num_rows == 0) {
    // Table doesn't exist, create it
    $sql = "CREATE TABLE IF NOT EXISTS knowledge_base (
        id INT AUTO_INCREMENT PRIMARY KEY,
        question TEXT NULL,
        answer TEXT NULL,
        filename VARCHAR(255) NULL,
        lecturer_id INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_question (question(255)),
        INDEX idx_lecturer (lecturer_id),
        FOREIGN KEY (lecturer_id) REFERENCES users(id) ON DELETE CASCADE
    )";

    if ($conn->query($sql) === TRUE) {
        echo "Knowledge base table created successfully!\n";

        // Insert sample data
        $sampleData = [
            ["What is the deadline for assignments?", "Please check the assignments section for specific deadlines. Generally, assignments are due by the end of the week they are assigned.", 1],
            ["How do I submit an assignment?", "You can submit assignments through the student interface by uploading your file in the assignments section.", 1],
            ["What materials are available for my level?", "Course materials are filtered by your academic level. You can view available materials in the materials section of your dashboard.", 1],
            ["How do I contact my lecturer?", "You can contact your lecturer through the messaging system or check the course information for contact details.", 1],
            ["Do I have any assignments?", "Ask me about your assignments and I'll check your current status, including overdue and upcoming tasks.", 1],
            ["What assignments are due?", "I can show you all your assignments with their due dates and submission status. Just ask about your assignments!", 1],
            ["Have I submitted my assignment?", "I can check your assignment submission status. Ask me about your assignments to see what's pending, overdue, or completed.", 1],
            ["When is the assignment due?", "Check your assignments section or ask me about your assignments to see all due dates and deadlines.", 1]
        ];

        foreach ($sampleData as $data) {
            $stmt = $conn->prepare("INSERT INTO knowledge_base (question, answer, lecturer_id) VALUES (?, ?, ?)");
            $stmt->bind_param("ssi", $data[0], $data[1], $data[2]);
            $stmt->execute();
            $stmt->close();
        }

        echo "Sample knowledge base entries added successfully!\n";
    } else {
        echo "Error creating table: " . $conn->error . "\n";
    }
} else {
    // Table exists, check if filename column exists
    $result = $conn->query("SHOW COLUMNS FROM knowledge_base LIKE 'filename'");
    if ($result->num_rows == 0) {
        // Add filename column
        $sql = "ALTER TABLE knowledge_base ADD COLUMN filename VARCHAR(255) NULL AFTER answer";
        if ($conn->query($sql) === TRUE) {
            echo "Filename column added successfully!\n";
        } else {
            echo "Error adding filename column: " . $conn->error . "\n";
        }
    } else {
        echo "Knowledge base table already exists with filename column!\n";
    }
}

$conn->close();
echo "Setup complete!\n";
?>
