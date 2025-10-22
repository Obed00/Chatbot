<?php
require_once 'db.php';

$sql = "
CREATE TABLE IF NOT EXISTS chat_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    user_role ENUM('student', 'lecturer') NOT NULL,
    message TEXT NOT NULL,
    response TEXT,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
";

if ($conn->query($sql) === TRUE) {
    echo "Chat history table created successfully.";
} else {
    echo "Error creating table: " . $conn->error;
}

$conn->close();
?>
