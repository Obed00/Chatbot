
<?php
session_start();

$host = "localhost";
$user = "root";
$pass = "lil";
$db = "account";

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    echo json_encode(['success' => false, 'message' => 'Connection failed: ' . $conn->connect_error]);
    exit();
}

header('Content-Type: application/json');

// Get and sanitize input
$studentId = trim($_POST['studentId'] ?? '');
$lecturerId = trim($_POST['lecturerId'] ?? '');
$password = $_POST['password'] ?? '';

// Auto-login for lecturer if no credentials provided (bypass login)
if (empty($studentId) && empty($lecturerId)) {
    $_SESSION['user'] = [
        'id' => 0,
        'name' => 'Auto Lecturer',
        'role' => 'lecturer'
    ];
    echo json_encode(['success' => true, 'message' => 'Auto-logged in as lecturer', 'redirect' => 'interface_lecturer.html']);
    exit();
}

if (!empty($lecturerId)) {
    $sql = "SELECT * FROM users WHERE lecturerId = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $lecturerId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        if (password_verify($password, $user['password'])) {
            $_SESSION['user'] = [
                'id' => $user['id'],
                'name' => $user['name'],
                'role' => 'lecturer'
            ];
            echo json_encode(['success' => true, 'redirect' => 'interface_lecturer.html']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Incorrect password.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Lecturer ID not found.']);
    }
    $stmt->close();
    $conn->close();
    exit();
}

if (!empty($studentId)) {
    $sql = "SELECT * FROM users WHERE studentId = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $studentId);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $user = $result->fetch_assoc();
        if (password_verify($password, $user['password'])) {
            $_SESSION['user'] = [
                'id' => $user['id'],
                'name' => $user['name'],
                'role' => $user['role'],
                'level' => $user['level'],
                'program' => $user['program']  // Added program field here
            ];
            echo json_encode(['success' => true, 'redirect' => 'interface_student.html']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Incorrect password.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Student ID not found.']);
    }
    $stmt->close();
    $conn->close();
    exit();
}

echo json_encode(['success' => false, 'message' => 'Please enter valid credentials.']);
$conn->close();
?>
