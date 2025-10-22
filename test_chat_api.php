<?php
// Simple test script for chat_api.php
echo "Testing Chat API...\n\n";

// Test 1: Help command (should work for both roles)
echo "Test 1: Help command\n";
testAPI('{"message":"help"}', 'student');
testAPI('{"message":"help"}', 'lecturer');

echo "\nTest 2: Lecturer quick commands\n";
testAPI('{"message":"/stats"}', 'lecturer');
testAPI('{"message":"/help"}', 'lecturer');
testAPI('{"message":"/materials"}', 'lecturer');

echo "\nTest 3: Student queries\n";
testAPI('{"message":"study materials"}', 'student');
testAPI('{"message":"my assignments"}', 'student');

echo "\nTest 4: Analytics request\n";
testAPI('{"message":"show me analytics"}', 'lecturer');

function testAPI($jsonData, $role) {
    // Simulate session
    $_SESSION['user'] = [
        'id' => 1,
        'role' => $role,
        'level' => '100'
    ];

    // Include the API file
    ob_start();
    $_POST = json_decode($jsonData, true);
    include 'chat_api.php';
    $output = ob_get_clean();

    $response = json_decode($output, true);
    if ($response && isset($response['reply'])) {
        echo "✓ $role - " . substr($response['reply'], 0, 100) . "...\n";
    } else {
        echo "✗ $role - No valid response\n";
    }
}

echo "\nTesting completed.\n";
?>
