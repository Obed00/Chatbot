<?php
session_start();
header('Content-Type: application/json');

if (isset($_SESSION['user'])) {
    $response = [
        'success' => true,
        'name' => $_SESSION['user']['name'],
        'role' => $_SESSION['user']['role'],
        'level' => $_SESSION['user']['level'] ?? null
    ];

    // If student, fetch studentId
    if ($_SESSION['user']['role'] === 'student') {
        require_once 'db.php';
        $userId = $_SESSION['user']['id'];
        $stmt = $conn->prepare("SELECT studentId FROM users WHERE id = ?");
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        if ($row) {
            $response['studentId'] = $row['studentId'];
        }
        $stmt->close();
        $conn->close();
    }

    echo json_encode($response);
} else {
    echo json_encode(['success' => false]);
}
?>
