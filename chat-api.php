<?php
header('Content-Type: application/json; charset=utf-8');
// Simple POST JSON input
$input = json_decode(file_get_contents('php://input'), true);
if(!$input || !isset($input['message'])){
	http_response_code(400);
	echo json_encode(['error'=>'missing message']);
	exit;
}
$message = trim($input['message']);

// CONFIG: Gemini API settings
$GEMINI_API_KEY = getenv('CHAT_API_KEY') ?: 'AIzaSyBjVvUBqlc-HhYnaEFcFfANAl_iISUPl2w'; // Replace with your actual key
$GEMINI_API_URL = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent';
// Always try to use Gemini API to answer questions
$payload = json_encode([
    'contents' => [
        [
            'parts' => [
                [
                    'text' => $message
                ]
            ]
        ]
    ]
]);

$ch = curl_init($GEMINI_API_URL . '?key=' . $GEMINI_API_KEY);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    'Content-Type: application/json'
]);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

$response = curl_exec($ch);
$httpcode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$err = curl_error($ch);
curl_close($ch);

if ($err || $httpcode !== 200) {
    // Fallback: simple echo bot if API fails
    $reply = "I'm having trouble connecting to the AI service right now. You said: " . $message;
    echo json_encode(['reply' => $reply]);
    exit;
}

// Parse Gemini API response
$resp = json_decode($response, true);
if (isset($resp['candidates'][0]['content']['parts'][0]['text'])) {
    $reply = $resp['candidates'][0]['content']['parts'][0]['text'];
    echo json_encode(['reply' => $reply]);
} else {
    // Fallback if response format is unexpected
    $reply = "I received a response but couldn't understand it. You said: " . $message;
    echo json_encode(['reply' => $reply]);
}
exit;
?>
