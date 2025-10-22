
<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

header('Content-Type: application/json');

$conn = new mysqli('localhost', 'root', 'lil', 'account');
if ($conn->connect_error) {
    echo json_encode([
        'success' => false,
        'message' => 'Database connection failed: ' . $conn->connect_error
    ]);
    exit();
}

$firstName = trim($_POST['firstname'] ?? '');
$lastName = trim($_POST['lastname'] ?? '');
$email = trim($_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$confirmPassword = $_POST['confirmPassword'] ?? '';
$role = $_POST['role'] ?? '';

if (empty($firstName) || empty($lastName) || empty($email) || empty($password) || empty($confirmPassword) || empty($role)) {
    echo json_encode(['success' => false, 'message' => 'All required fields must be filled.']);
    exit();
}

if ($password !== $confirmPassword) {
    echo json_encode(['success' => false, 'message' => 'Passwords do not match.']);
    exit();
}

$stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
$stmt->bind_param('s', $email);
$stmt->execute();
$stmt->store_result();
if ($stmt->num_rows > 0) {
    echo json_encode(['success' => false, 'message' => 'Email already registered.']);
    exit();
}
$stmt->close();

$hashed_password = password_hash($password, PASSWORD_DEFAULT);
$fullName = $firstName . ' ' . $lastName;

// Student and lecturer fields
$studentId = $_POST['studentId'] ?? null;
$program = $_POST['program'] ?? null;
$level = $_POST['level'] ?? null;
$lecturerId = $_POST['lecturerId'] ?? null;

// Only fill relevant fields
if ($role === 'student') {
    $lecturerId = null;
    if (empty($studentId) || empty($program) || empty($level)) {
        echo json_encode(['success' => false, 'message' => 'Please complete all student-specific fields.']);
        exit();
    }
} elseif ($role === 'lecturer') {
    $studentId = $program = $level = null;
    if (empty($lecturerId)) {
        echo json_encode(['success' => false, 'message' => 'Lecturer ID is required.']);
        exit();
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Invalid role selected.']);
    exit();
}

$stmt = $conn->prepare("INSERT INTO users (name, email, password, role, studentId, program, level, lecturerId) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
$stmt->bind_param(
    'ssssssss',
    $fullName,
    $email,
    $hashed_password,
    $role,
    $studentId,
    $program,
    $level,
    $lecturerId
);

if ($stmt->execute()) {
    $_SESSION['user'] = [
        'id' => $conn->insert_id,
        'name' => $fullName,
        'role' => $role,
        'level' => $level
    ];
    echo json_encode(['success' => true, 'message' => 'Account created successfully!']);
} else {
    echo json_encode(['success' => false, 'message' => 'Signup failed. Please try again later.']);
}

$stmt->close();
$conn->close();
?>