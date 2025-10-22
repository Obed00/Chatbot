<?php
// chat_api.php - simple server-side proxy to Gemini (Google) or any LLM
// IMPORTANT: put your GEMINI API key here. Do not commit real keys to public repos.
// Get your API key from: https://makersuite.google.com/app/apikey
// Once you have a valid key, replace the placeholder below to enable AI-generated responses
$GEMINI_API_KEY = 'AIzaSyBjVvUBqlc-HhYnaEFcFfANAl_iISUPl2w'; // <-- PUT YOUR GEMINI API KEY HERE

// Set JSON content type and suppress ALL HTML error output
header('Content-Type: application/json');
error_reporting(E_ALL); // Enable all error reporting for debugging
ini_set('display_errors', 0); // Suppress HTML error output to prevent JSON corruption
ini_set('display_startup_errors', 1); // Display startup errors temporarily
ini_set('log_errors', 1); // Log errors to file
// ini_set('error_log', 'chatbot_errors.log'); // Log to specific file

// Initialize response variable to ensure we always return JSON
$response = ['reply' => 'An unexpected error occurred. Please try again.'];

try {
    require 'db.php';
} catch (Exception $e) {
    $response = ['reply' => 'Database connection error. Please try again later.'];
    echo json_encode($response);
    exit;
}

// Start session to get user info
session_start();
$userId = $_SESSION['user']['id'] ?? null;
$userRole = $_SESSION['user']['role'] ?? 'student';
$studentLevel = $_SESSION['user']['level'] ?? '100';
$studentId = $userId;

// Function to save chat history
function saveChatHistory($conn, $userId, $userRole, $message, $response) {
    if (!$userId || !$userRole) {
        return;
    }
    $stmt = $conn->prepare("INSERT INTO chat_history (user_id, user_role, message, response) VALUES (?, ?, ?, ?)");
    if ($stmt) {
        $stmt->bind_param("isss", $userId, $userRole, $message, $response);
        $stmt->execute();
        $stmt->close();
    }
}

// Function to get chat history for user
function getChatHistory($conn, $userId) {
    if (!$userId) {
        return [];
    }
    $stmt = $conn->prepare("SELECT message, response, timestamp FROM chat_history WHERE user_id = ? ORDER BY timestamp ASC LIMIT 50");
    if ($stmt) {
        $stmt->bind_param("i", $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $history = [];
        while ($row = $result->fetch_assoc()) {
            $history[] = $row;
        }
        $stmt->close();
        return $history;
    }
    return [];
}

$input = json_decode(file_get_contents('php://input'), true);
$message = isset($input['message']) ? trim($input['message']) : '';
if (!$message) {
    // If no message, return chat history
    $history = getChatHistory($conn, $userId);
    $response = ['reply' => '', 'history' => $history];
    echo json_encode($response);
    exit;
}

// Function to search knowledge base for relevant answers
function searchKnowledgeBase($message, $conn) {
    // Search for exact question match first
    $stmt = $conn->prepare("SELECT answer, filename FROM knowledge_base WHERE question LIKE ? ORDER BY id DESC LIMIT 1");
    if ($stmt === false) {
        return null; // Table may not exist
    }
    $searchTerm = "%" . mysqli_real_escape_string($conn, $message) . "%";
    $stmt->bind_param("s", $searchTerm);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows > 0) {
        $row = $result->fetch_assoc();
        $stmt->close();
        $response = $row['answer'];
        if ($row['filename']) {
            $response .= "\n\n📎 **Related File:** " . basename($row['filename']);
        }
        return $response;
    }
    $stmt->close();

    // Search for keyword matches in questions
    $keywords = explode(' ', strtolower($message));
    $conditions = [];
    $params = [];
    $types = '';

    foreach ($keywords as $keyword) {
        if (strlen($keyword) > 2) { // Only search for words longer than 2 characters
            $conditions[] = "question LIKE ?";
            $params[] = "%" . mysqli_real_escape_string($conn, $keyword) . "%";
            $types .= 's';
        }
    }

    if (!empty($conditions)) {
        $sql = "SELECT question, answer, filename FROM knowledge_base WHERE " . implode(' OR ', $conditions) . " ORDER BY id DESC LIMIT 3";
        $stmt = $conn->prepare($sql);

        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();

            $matches = [];
            while ($row = $result->fetch_assoc()) {
                $matches[] = $row;
            }
            $stmt->close();

          
        }
    }

    return null;
}

// Function to search course materials for relevant information
function searchCourseMaterials($message, $conn, $studentLevel) {
    $keywords = explode(' ', strtolower($message));
    $conditions = [];
    $params = [];
    $types = '';

    foreach ($keywords as $keyword) {
        if (strlen($keyword) > 2) {
            $conditions[] = "(title LIKE ? OR description LIKE ? OR content LIKE ?)";
            $params[] = "%" . mysqli_real_escape_string($conn, $keyword) . "%";
            $params[] = "%" . mysqli_real_escape_string($conn, $keyword) . "%";
            $params[] = "%" . mysqli_real_escape_string($conn, $keyword) . "%";
            $types .= 'sss';
        }
    }

    if (!empty($conditions)) {
        $sql = "SELECT title, description, filename, content FROM course_materials WHERE level = ? AND (" . implode(' OR ', $conditions) . ") ORDER BY uploaded_at DESC LIMIT 3";
        $stmt = $conn->prepare($sql);

        if ($stmt === false) {
            return null; // Table may not exist
        }
        array_unshift($params, $studentLevel);
        $types = 's' . $types;
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $result = $stmt->get_result();

        $materials = [];
        while ($row = $result->fetch_assoc()) {
            $materials[] = $row;
        }
        $stmt->close();

        // if (!empty($materials)) {
        //     $response = "I found some relevant course materials for your level (" . $studentLevel . "):\n\n";
        //     foreach ($materials as $material) {
        //         $response .= "📄 " . $material['title'] . "\n";
        //         if ($material['description']) {
        //             $response .= "   " . $material['description'] . "\n";
        //         }
        //         // If content matches, show a snippet
        //         if ($material['content']) {
        //             $contentLower = strtolower($material['content']);
        //             $messageLower = strtolower($message);
        //             $pos = strpos($contentLower, $messageLower);
        //             if ($pos !== false) {
        //                 $snippet = substr($material['content'], max(0, $pos - 50), 150);
        //                 $response .= "   💡 \"" . trim($snippet) . "...\"\n";
        //             }
        //         }
        //         $response .= "   File: " . $material['filename'] . "\n\n";
        //     }
        //     $response .= "You can access these materials in the Materials section of your dashboard.";
        //     return $response;
        // }
    }

    return null;
}

// Function to provide study assistance
function provideStudyAssistance($message, $conn, $studentLevel) {
    $studyKeywords = ['study', 'review', 'learn', 'practice', 'help me study', 'study materials', 'study guide', 'revision'];

    $isStudyQuery = false;
    foreach ($studyKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isStudyQuery = true;
            break;
        }
    }

    if (!$isStudyQuery) {
        return null;
    }

    // Get all materials for student's level
    $stmt = $conn->prepare("SELECT id, title, description, filename FROM course_materials WHERE level = ? ORDER BY uploaded_at DESC");
    if ($stmt === false) {
        return null; // Table may not exist
    }
    $stmt->bind_param("s", $studentLevel);
    $stmt->execute();
    $result = $stmt->get_result();

    $materials = [];
    while ($row = $result->fetch_assoc()) {
        $materials[] = $row;
    }
    $stmt->close();

    if (empty($materials)) {
        return "📚 **Study Assistance for Level " . $studentLevel . "**\n\nYou don't have any course materials available for your level yet. Please check back later or contact your lecturer.";
    }

    $response = "📚 **Study Assistance for Level " . $studentLevel . "**\n\n";
    $response .= "Here are all the course materials available for your level. I recommend studying them in order:\n\n";

    foreach ($materials as $index => $material) {
        $response .= ($index + 1) . ". **" . $material['title'] . "**\n";
        if ($material['description']) {
            $response .= "   " . $material['description'] . "\n";
        }
        $response .= "   📄 File: " . $material['filename'] . "\n\n";
    }

    $response .= "**Study Tips:**\n";
    $response .= "• 📖 Read through each material thoroughly\n";
    $response .= "• ✏️ Take notes on key concepts\n";
    $response .= "• ❓ Ask me questions about specific topics\n";
    $response .= "• 🔄 Review materials regularly\n";
    $response .= "• 📝 Complete assignments to reinforce learning\n\n";
    $response .= "You can access these materials in the Materials section of your dashboard. What specific topic would you like help with?";

    return $response;
}

// Function to check student assignments and provide status
function checkStudentAssignments($message, $conn, $studentId, $studentLevel) {
    $keywords = ['assignment', 'assignments', 'submit', 'due', 'deadline', 'homework', 'task', 'tasks'];

    $isAssignmentQuery = false;
    foreach ($keywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isAssignmentQuery = true;
            break;
        }
    }

    if (!$isAssignmentQuery) {
        return null;
    }

    // Get all assignments for student's level
    $stmt = $conn->prepare("SELECT id, title, description, due_date, uploaded_at FROM assignments WHERE level = ? ORDER BY due_date ASC");
    if ($stmt === false) {
        return null; // Table may not exist
    }
    $stmt->bind_param("s", $studentLevel);
    $stmt->execute();
    $result = $stmt->get_result();

    $assignments = [];
    $overdueCount = 0;
    $upcomingCount = 0;
    $currentDate = date('Y-m-d H:i:s');

    while ($row = $result->fetch_assoc()) {
        // Check if student has already submitted this assignment
        $submitStmt = $conn->prepare("SELECT id FROM student_assignments WHERE student_id = ? AND assignment_id = ?");
        if ($submitStmt === false) {
            $submitted = false; // Assume not submitted if table doesn't exist
        } else {
            $submitStmt->bind_param("ii", $studentId, $row['id']);
            $submitStmt->execute();
            $submitResult = $submitStmt->get_result();

            $submitted = $submitResult->num_rows > 0;
            $submitStmt->close();
        }

        $assignment = [
            'id' => $row['id'],
            'title' => $row['title'],
            'description' => $row['description'],
            'due_date' => $row['due_date'],
            'uploaded_at' => $row['uploaded_at'],
            'submitted' => $submitted,
            'is_overdue' => (!$submitted && strtotime($row['due_date']) < strtotime($currentDate))
        ];

        $assignments[] = $assignment;

        if ($assignment['is_overdue']) {
            $overdueCount++;
        } elseif (!$submitted) {
            $upcomingCount++;
        }
    }
    $stmt->close();

    if (empty($assignments)) {
        return "You don't have any assignments for your level (" . $studentLevel . ") at the moment.";
    }

    $response = "📚 **Your Assignment Status (Level " . $studentLevel . "):**\n\n";

    if ($overdueCount > 0) {
        $response .= "🚨 **OVERDUE ASSIGNMENTS (" . $overdueCount . "):**\n";
        foreach ($assignments as $assignment) {
            if ($assignment['is_overdue']) {
                $response .= "• " . $assignment['title'] . " - Due: " . date('M j, Y g:i A', strtotime($assignment['due_date'])) . "\n";
            }
        }
        $response .= "\n";
    }

    if ($upcomingCount > 0) {
        $response .= "⏰ **UPCOMING ASSIGNMENTS (" . $upcomingCount . "):**\n";
        foreach ($assignments as $assignment) {
            if (!$assignment['submitted'] && !$assignment['is_overdue']) {
                $response .= "• " . $assignment['title'] . " - Due: " . date('M j, Y g:i A', strtotime($assignment['due_date'])) . "\n";
            }
        }
        $response .= "\n";
    }

    $submittedCount = count(array_filter($assignments, function($a) { return $a['submitted']; }));
    if ($submittedCount > 0) {
        $response .= "✅ **COMPLETED ASSIGNMENTS (" . $submittedCount . "):**\n";
        foreach ($assignments as $assignment) {
            if ($assignment['submitted']) {
                $response .= "• " . $assignment['title'] . " ✓\n";
            }
        }
        $response .= "\n";
    }

    $response .= "💡 **Tips:**\n";
    $response .= "• Submit assignments before the due date to avoid penalties\n";
    $response .= "• Check the Assignments section for detailed instructions\n";
    $response .= "• Contact your lecturer if you need extensions\n";

    return $response;
}

// Function to summarize course materials
function summarizeMaterials($message, $conn, $studentLevel) {
    $summaryKeywords = ['summarize', 'summary', 'overview', 'key points', 'main points', 'recap', 'review'];

    $isSummaryQuery = false;
    foreach ($summaryKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isSummaryQuery = true;
            break;
        }
    }

    if (!$isSummaryQuery) {
        return null;
    }

    // Get all materials for student's level
    $stmt = $conn->prepare("SELECT id, title, description, content FROM course_materials WHERE level = ? ORDER BY uploaded_at DESC");
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param("s", $studentLevel);
    $stmt->execute();
    $result = $stmt->get_result();

    $materials = [];
    while ($row = $result->fetch_assoc()) {
        $materials[] = $row;
    }
    $stmt->close();

    if (empty($materials)) {
        return "📚 **Material Summary for Level " . $studentLevel . "**\n\nYou don't have any course materials available for your level yet. Please check back later or contact your lecturer.";
    }

    $response = "📚 **Course Materials Summary for Level " . $studentLevel . "**\n\n";
    $response .= "Here's an overview of all available materials:\n\n";

    foreach ($materials as $index => $material) {
        $response .= ($index + 1) . ". **" . $material['title'] . "**\n";
        if ($material['description']) {
            // Truncate description if too long
            $desc = strlen($material['description']) > 100 ? substr($material['description'], 0, 100) . "..." : $material['description'];
            $response .= "   📝 " . $desc . "\n";
        }

        // Provide content summary if available
        if ($material['content']) {
            $contentWords = str_word_count($material['content']);
            $firstSentence = strpos($material['content'], '.') !== false ? substr($material['content'], 0, strpos($material['content'], '.') + 1) : substr($material['content'], 0, 100);
            $response .= "   📖 " . trim($firstSentence) . "\n";
            $response .= "   📊 Word count: " . $contentWords . "\n";
        }
        $response .= "\n";
    }

    $response .= "**💡 Study Tip:** Start with the most recent materials and work backwards for the best learning progression.\n\n";
    $response .= "You can access full materials in the Materials section of your dashboard.";

    return $response;
}

// Function to call Gemini API
function callGeminiAPI($prompt) {
    global $GEMINI_API_KEY;

    // Allow placeholder key for testing/development purposes
    // Remove this condition for production to enforce valid API key
    // if (empty($GEMINI_API_KEY) || $GEMINI_API_KEY === 'AIzaSyCbV4UlyLn24pg_ITSrVVN9XbY3JXbN6FY') {
    //     return null; // API key not properly set
    // }

    $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-1.5-flash:generateContent';
    $payload = [
        'contents' => [
            [
                'parts' => [
                    [
                        'text' => $prompt
                    ]
                ]
            ]
        ]
    ];

    $ch = curl_init($endpoint . '?key=' . $GEMINI_API_KEY);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);

    $resp = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err || $httpCode !== 200) {
        return null;
    }

    $j = json_decode($resp, true);
    if (isset($j['candidates'][0]['content']['parts'][0]['text'])) {
        return $j['candidates'][0]['content']['parts'][0]['text'];
    }

    return null;
}

// Function to generate quiz questions
function generateQuiz($message, $conn, $studentLevel) {
    $quizKeywords = ['quiz', 'test', 'question', 'questions', 'practice', 'exam', 'assessment'];

    $isQuizQuery = false;
    foreach ($quizKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isQuizQuery = true;
            break;
        }
    }

    if (!$isQuizQuery) {
        return null;
    }

    // Extract topic from the message (e.g., "computer security" from "generate quiz on computer security")
    $topic = '';
    $messageLower = strtolower($message);

    // Remove quiz-related keywords to find the topic
    $quizPhrases = ['generate quiz on', 'quiz on', 'test on', 'questions on', 'practice quiz on', 'exam on', 'assessment on'];
    foreach ($quizPhrases as $phrase) {
        if (strpos($messageLower, $phrase) !== false) {
            $topic = trim(str_replace($phrase, '', $messageLower));
            break;
        }
    }

    // If no specific topic found, try to extract from general quiz keywords
    if (empty($topic)) {
        $quizKeywordsToRemove = ['quiz', 'test', 'question', 'questions', 'practice', 'exam', 'assessment', 'generate'];
        $topic = $messageLower;
        foreach ($quizKeywordsToRemove as $keyword) {
            $topic = str_replace($keyword, '', $topic);
        }
        $topic = trim($topic);
    }

    // Get materials with content for quiz generation
    $stmt = $conn->prepare("SELECT id, title  FROM course_materials WHERE level = ? AND content IS  NULL  AND LENGTH(content) > 200 ORDER BY uploaded_at DESC LIMIT 3");
    if ($stmt === false) {
        return null;
    }
    $stmt->bind_param("s", $studentLevel);
    $stmt->execute();
    $result = $stmt->get_result();

    $materials = [];
    while ($row = $result->fetch_assoc()) {
        $materials[] = $row;
    }
    $stmt->close();

    $response = "📝 **AI-Generated Practice Quiz**\n\n";

    if (!empty($materials)) {
        // Use course materials if available
        $combinedContent = "";
        foreach ($materials as $material) {
            $combinedContent .= "Material: " . $material['title'] . "\n" . $material['content'] . "\n\n";
        }

        $prompt = "Based on the following course materials for Level " . $studentLevel . " students, generate 3-4 intelligent quiz questions. Include a mix of multiple choice, true/false, and short answer questions. Make sure the questions test understanding of key concepts from the materials.\n\n";
        $prompt .= "Course Materials:\n" . $combinedContent . "\n\n";
        $prompt .= "Please format the quiz as follows:\n";
        $prompt .= "1. **Question Type: Multiple Choice/True False/Short Answer**\n";
        $prompt .= "   Question text here\n";
        $prompt .= "   Options (if multiple choice): a) option1 b) option2 c) option3 d) option4\n";
        $prompt .= "   Correct Answer: [brief explanation]\n\n";
        $prompt .= "Make the questions educational and directly based on the provided content.";

        $response .= "Here are some intelligent practice questions generated from your course materials:\n\n";
    } else {
        // No course materials found, use general knowledge about the topic
        if (empty($topic)) {
            $topic = "general knowledge"; // fallback if no topic detected
        }

        $prompt = "Generate 3-4 intelligent quiz questions about " . $topic . ". Include a mix of multiple choice, true/false, and short answer questions. Make sure the questions test understanding of key concepts.\n\n";
        $prompt .= "Please format the quiz as follows:\n";
        $prompt .= "1. **Question Type: Multiple Choice/True False/Short Answer**\n";
        $prompt .= "   Question text here\n";
        $prompt .= "   Options (if multiple choice): a) option1 b) option2 c) option3 d) option4\n";
        $prompt .= "   Correct Answer: [brief explanation]\n\n";
        $prompt .= "Make the questions educational and based on general knowledge about " . $topic . ".";

        $response .= "I couldn't find specific course materials for this topic, but here's a quiz based on general knowledge about **" . ucfirst($topic) . "**:\n\n";
    }

    // Call Gemini API
    $aiResponse = callGeminiAPI($prompt);

    if ($aiResponse) {
        // Clean up and format the AI response
        $response .= $aiResponse . "\n\n";
        $response .= "**💡 Note:** These AI-generated questions are designed to test your understanding of key concepts. For actual assessments, please check with your lecturer.\n\n";
    } else {
        // Fallback if AI fails
        if (!empty($materials)) {
            // Use basic questions from materials
            $response .= "Here are some practice questions based on your course materials:\n\n";

            $questionCount = 0;
            foreach ($materials as $material) {
                if ($questionCount >= 3) break;

                $content = strtolower($material['content']);
                $sentences = explode('.', $content);

                foreach ($sentences as $sentence) {
                    if (strlen(trim($sentence)) > 50 && $questionCount < 3) {
                        $response .= "**Question " . ($questionCount + 1) . " (from: " . $material['title'] . ")**\n";
                        $response .= "Based on the material, what is the main topic discussed?\n";
                        $response .= "a) General course information\n";
                        $response .= "b) Specific topic from the material\n";
                        $response .= "c) Administrative details\n";
                        $response .= "d) Study tips and advice\n\n";
                        $questionCount++;
                        break;
                    }
                }
            }

            $response .= "**💡 Note:** These are sample questions to help you prepare. The AI service is currently unavailable, so I'm showing basic questions instead.\n\n";
        } else {
            // No materials and AI failed
            return "📝 **Practice Quiz**\n\nI'm having trouble generating quiz questions right now. Please try again later or check the knowledge base for study materials.";
        }
    }

    $response .= "You can find more study materials in the Materials section of your dashboard.";

    return $response;
}

// Function to explain concepts
function explainConcept($message, $conn, $studentLevel) {
    $explainKeywords = ['in material'];

    $isExplainQuery = false;
    foreach ($explainKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isExplainQuery = true;
            break;
        }
    }

    if (!$isExplainQuery) {
        return null;
    }

    // Search for relevant materials that might contain explanations
    $keywords = explode(' ', strtolower($message));
    $searchTerms = [];
    foreach ($keywords as $keyword) {
        if (strlen($keyword) > 3 && !in_array($keyword, $explainKeywords)) {
            $searchTerms[] = $keyword;
        }
    }

    if (empty($searchTerms)) {
        return "🤔 **Concept Explanation**\n\nPlease specify which concept or topic you'd like me to explain. For example: 'explain photosynthesis' or 'what is machine learning'.";
    }

    $conditions = [];
    $params = [];
    $types = '';

    foreach ($searchTerms as $term) {
        $conditions[] = "(title LIKE ? OR description LIKE ? OR content LIKE ?)";
        $params[] = "%" . mysqli_real_escape_string($conn, $term) . "%";
        $params[] = "%" . mysqli_real_escape_string($conn, $term) . "%";
        $params[] = "%" . mysqli_real_escape_string($conn, $term) . "%";
        $types .= 'sss';
    }

    $sql = "SELECT title, description, content FROM course_materials WHERE level = ? AND (" . implode(' OR ', $conditions) . ") ORDER BY uploaded_at DESC LIMIT 2";
    $stmt = $conn->prepare($sql);

    if ($stmt === false) {
        return null;
    }
    array_unshift($params, $studentLevel);
    $types = 's' . $types;
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $result = $stmt->get_result();

    $materials = [];
    while ($row = $result->fetch_assoc()) {
        $materials[] = $row;
    }
    $stmt->close();

    // if (empty($materials)) {
    //     return "🤔 **Concept Explanation**\n\nI couldn't find specific information about that concept in your current course materials. Try rephrasing your question or check the knowledge base for general explanations.";
    // }

    // $response = "🤔 **Concept Explanation**\n\n";
    // $response .= "Based on your course materials, here's what I found:\n\n";

    foreach ($materials as $material) {
        $response .= "**From: " . $material['title'] . "**\n";

        if ($material['description']) {
            $response .= "📝 " . $material['description'] . "\n\n";
        }

        if ($material['content']) {
            // Extract relevant sentences containing the search terms
            $content = $material['content'];
            $sentences = explode('.', $content);
            $relevantSentences = [];

            foreach ($sentences as $sentence) {
                $sentenceLower = strtolower($sentence);
                foreach ($searchTerms as $term) {
                    if (strpos($sentenceLower, $term) !== false && strlen(trim($sentence)) > 20) {
                        $relevantSentences[] = trim($sentence) . '.';
                        break;
                    }
                }
            }

            if (!empty($relevantSentences)) {
                $response .= "📖 Key information:\n";
                foreach (array_slice($relevantSentences, 0, 3) as $sentence) {
                    $response .= "• " . $sentence . "\n";
                }
                $response .= "\n";
            }
        }
    }

    $response .= "**💡 Tip:** For more detailed explanations, read the full material in your dashboard or ask your lecturer for clarification.";

    return $response;
}

// Function to track learning progress
function trackProgress($message, $conn, $studentId, $studentLevel) {
    $progressKeywords = ['progress', 'how am i doing', 'my progress', 'status', 'completed', 'finished'];

    $isProgressQuery = false;
    foreach ($progressKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isProgressQuery = true;
            break;
        }
    }

    if (!$isProgressQuery) {
        return null;
    }

    $response = "📊 **Your Learning Progress (Level " . $studentLevel . ")**\n\n";

    // Get total materials available
    $stmt = $conn->prepare("SELECT COUNT(*) as total_materials FROM course_materials WHERE level = ?");
    if ($stmt) {
        $stmt->bind_param("s", $studentLevel);
        $stmt->execute();
        $result = $stmt->get_result();
        $totalMaterials = $result->fetch_assoc()['total_materials'];
        $stmt->close();
    } else {
        $totalMaterials = 0;
    }

    // Get total assignments
    $stmt = $conn->prepare("SELECT COUNT(*) as total_assignments FROM assignments WHERE level = ?");
    if ($stmt) {
        $stmt->bind_param("s", $studentLevel);
        $stmt->execute();
        $result = $stmt->get_result();
        $totalAssignments = $result->fetch_assoc()['total_assignments'];
        $stmt->close();
    } else {
        $totalAssignments = 0;
    }

    // Get completed assignments
    $completedAssignments = 0;
    if ($studentId && $totalAssignments > 0) {
        $stmt = $conn->prepare("SELECT COUNT(*) as completed FROM student_assignments WHERE student_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $studentId);
            $stmt->execute();
            $result = $stmt->get_result();
            $completedAssignments = $result->fetch_assoc()['completed'];
            $stmt->close();
        }
    }

    $response .= "📚 **Materials Available:** " . $totalMaterials . "\n";
    $response .= "📝 **Total Assignments:** " . $totalAssignments . "\n";
    $response .= "✅ **Assignments Completed:** " . $completedAssignments . "\n\n";

    if ($totalAssignments > 0) {
        $completionRate = round(($completedAssignments / $totalAssignments) * 100, 1);
        $response .= "📈 **Completion Rate:** " . $completionRate . "%\n\n";
    }

    // Provide recommendations based on progress
    $response .= "**🎯 Recommendations:**\n";

    if ($totalMaterials > 0) {
        $response .= "• Review all available course materials in your dashboard\n";
    }

    if ($totalAssignments > $completedAssignments) {
        $response .= "• Complete remaining assignments to improve your progress\n";
    }

    if ($completedAssignments > 0) {
        $response .= "• Great job on completed assignments! Keep up the good work\n";
    }

    $response .= "• Ask me questions about specific topics you need help with\n";
    $response .= "• Use the study assistance feature for personalized learning tips\n\n";

    $response .= "**💡 Remember:** Consistent study and regular assignment completion are key to academic success!";

    return $response;
}

// Function to provide homework help with hints
function provideHomeworkHelp($message, $conn, $studentLevel) {
    $homeworkKeywords = ['homework', 'assignment help', 'help with', 'stuck on', 'need help', 'solve this', 'how to solve'];

    $isHomeworkQuery = false;
    foreach ($homeworkKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isHomeworkQuery = true;
            break;
        }
    }

    if (!$isHomeworkQuery) {
        return null;
    }

    $response = "📚 **Homework Help Assistant**\n\n";
    $response .= "I can help you with your homework by providing hints and guidance, but I won't give you direct answers. This helps you learn better!\n\n";

    // Search for relevant materials that might help with the homework
    $keywords = explode(' ', strtolower($message));
    $searchTerms = [];
    foreach ($keywords as $keyword) {
        if (strlen($keyword) > 3 && !in_array($keyword, $homeworkKeywords)) {
            $searchTerms[] = $keyword;
        }
    }

    if (!empty($searchTerms)) {
        $conditions = [];
        $params = [];
        $types = '';

        foreach ($searchTerms as $term) {
            $conditions[] = "(title LIKE ? OR description LIKE ? OR content LIKE ?)";
            $params[] = "%" . mysqli_real_escape_string($conn, $term) . "%";
            $params[] = "%" . mysqli_real_escape_string($conn, $term) . "%";
            $params[] = "%" . mysqli_real_escape_string($conn, $term) . "%";
            $types .= 'sss';
        }

        $sql = "SELECT title, description, content FROM course_materials WHERE level = ? AND (" . implode(' OR ', $conditions) . ") ORDER BY uploaded_at DESC LIMIT 2";
        $stmt = $conn->prepare($sql);

        if ($stmt) {
            array_unshift($params, $studentLevel);
            $types = 's' . $types;
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $result = $stmt->get_result();

            $materials = [];
            while ($row = $result->fetch_assoc()) {
                $materials[] = $row;
            }
            $stmt->close();

            if (!empty($materials)) {
                $response .= "**📖 Relevant Study Materials:**\n";
                foreach ($materials as $material) {
                    $response .= "• **" . $material['title'] . "** - Check this material for related concepts\n";
                }
                $response .= "\n";
            }
        }
    }

    $response .= "**💡 General Study Tips:**\n";
    $response .= "• Break down the problem into smaller parts\n";
    $response .= "• Review your class notes and textbook\n";
    $response .= "• Try to solve similar examples first\n";
    $response .= "• Draw diagrams or make lists to organize your thoughts\n";
    $response .= "• Ask yourself: What do I know? What am I trying to find?\n\n";

    $response .= "**🎯 Step-by-Step Approach:**\n";
    $response .= "1. Read the problem carefully and identify what's being asked\n";
    $response .= "2. Write down all the information you have\n";
    $response .= "3. Determine what formulas or concepts apply\n";
    $response .= "4. Try to solve step by step\n";
    $response .= "5. Check your answer to make sure it makes sense\n\n";

    $response .= "If you can tell me more specifically what subject or type of problem you're working on, I can give you more targeted hints!";

    return $response;
}

// Function to provide step-by-step tutoring
function provideStepByStepTutoring($message, $conn, $studentLevel) {
    $tutoringKeywords = ['step by step', 'walk me through', 'guide me', 'teach me', 'explain step by step', 'how to'];

    $isTutoringQuery = false;
    foreach ($tutoringKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isTutoringQuery = true;
            break;
        }
    }

    if (!$isTutoringQuery) {
        return null;
    }

    $response = "👨‍🏫 **Step-by-Step Tutoring Session**\n\n";

    // Extract the topic from the message
    $topic = '';
    $messageLower = strtolower($message);
    $tutoringPhrases = ['walk me through', 'guide me through', 'teach me', 'explain step by step', 'how to'];

    foreach ($tutoringPhrases as $phrase) {
        if (strpos($messageLower, $phrase) !== false) {
            $topic = trim(str_replace($phrase, '', $messageLower));
            break;
        }
    }

    if (empty($topic)) {
        return "👨‍🏫 **Step-by-Step Tutoring**\n\nI'd be happy to guide you through a topic! Please tell me specifically what you'd like me to explain step by step. For example:\n• 'Walk me through solving quadratic equations'\n• 'Guide me through photosynthesis'\n• 'Teach me step by step how to write an essay'";
    }

    // Search for relevant materials
    $stmt = $conn->prepare("SELECT title, content FROM course_materials WHERE level = ? AND (title LIKE ? OR content LIKE ?) ORDER BY uploaded_at DESC LIMIT 1");
    if ($stmt) {
        $searchTerm = "%" . mysqli_real_escape_string($conn, $topic) . "%";
        $stmt->bind_param("sss", $studentLevel, $searchTerm, $searchTerm);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $material = $result->fetch_assoc();
            $response .= "**Topic: " . ucfirst($topic) . "**\n\n";
            $response .= "Based on your course materials, here's a step-by-step breakdown:\n\n";

            // Try to extract steps from the content
            $content = $material['content'];
            if ($content) {
                $sentences = explode('.', $content);
                $stepCount = 1;

                foreach ($sentences as $sentence) {
                    $sentence = trim($sentence);
                    if (strlen($sentence) > 20 && $stepCount <= 5) {
                        // Look for step indicators
                        if (preg_match('/(first|second|third|next|then|after|finally|step|phase)/i', $sentence)) {
                            $response .= "**Step " . $stepCount . ":** " . $sentence . ".\n\n";
                            $stepCount++;
                        }
                    }
                }

                if ($stepCount == 1) {
                    // If no clear steps found, provide general guidance
                    $response .= "**Step 1:** Understand the basic concepts\n";
                    $response .= "**Step 2:** Break down the problem into smaller parts\n";
                    $response .= "**Step 3:** Apply the relevant formulas or methods\n";
                    $response .= "**Step 4:** Solve systematically\n";
                    $response .= "**Step 5:** Verify your solution\n\n";
                }
            }
        } else {
            $response .= "**Topic: " . ucfirst($topic) . "**\n\n";
            $response .= "I don't have specific course materials for this topic yet, but here's a general step-by-step approach:\n\n";
            $response .= "**Step 1:** Research and gather information\n";
            $response .= "**Step 2:** Understand the basic principles\n";
            $response .= "**Step 3:** Break down complex ideas\n";
            $response .= "**Step 4:** Practice with examples\n";
            $response .= "**Step 5:** Apply what you've learned\n\n";
        }
        $stmt->close();
    }

    $response .= "**📚 Additional Resources:**\n";
    $response .= "• Review your course materials in the Materials section\n";
    $response .= "• Practice with similar examples\n";
    $response .= "• Ask your lecturer for clarification on difficult steps\n\n";

    $response .= "**❓ Questions to Ask Yourself:**\n";
    $response .= "• Do I understand each step before moving to the next?\n";
    $response .= "• Can I explain this concept to someone else?\n";
    $response .= "• How does this connect to what I already know?\n\n";

    $response .= "Keep practicing, and don't hesitate to ask for help when you need it!";

    return $response;
}

// Function to provide motivation and encouragement
function provideMotivation($message, $conn, $studentId, $studentLevel) {
    $motivationKeywords = ['motivate me', 'encourage me', 'feeling down', 'stressed', 'overwhelmed', 'need motivation', 'keep going'];

    $isMotivationQuery = false;
    foreach ($motivationKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isMotivationQuery = true;
            break;
        }
    }

    if (!$isMotivationQuery) {
        return null;
    }

    $response = "🌟 **Your Learning Motivation Coach**\n\n";

    // Get student's progress for personalized motivation
    $progressInfo = "";
    if ($studentId) {
        $stmt = $conn->prepare("SELECT COUNT(*) as completed FROM student_assignments WHERE student_id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $studentId);
            $stmt->execute();
            $result = $stmt->get_result();
            $completedAssignments = $result->fetch_assoc()['completed'];
            $stmt->close();

            if ($completedAssignments > 0) {
                $progressInfo = " I see you've completed " . $completedAssignments . " assignment(s) already - that's awesome!";
            }
        }
    }

    $response .= "Hey there! I know learning can be challenging sometimes, but you're capable of great things!" . $progressInfo . "\n\n";

    $motivationalMessages = [
        "💪 **Remember:** Every expert was once a beginner. Your effort today builds your success tomorrow.",
        "🎯 **Focus:** Break your goals into small, manageable steps. Each step forward counts!",
        "🌱 **Growth:** Learning is a journey, not a destination. Celebrate your progress along the way.",
        "🔥 **Persistence:** The most successful students aren't always the smartest - they're the most persistent.",
        "⭐ **Achievement:** You've already overcome challenges to get this far. You have the strength to continue!",
        "🚀 **Potential:** Your brain is like a muscle - the more you use it, the stronger it gets.",
        "🎉 **Celebrate:** Take a moment to acknowledge how far you've come and what you've learned.",
        "🤝 **Support:** You're not alone in this. Reach out to classmates, lecturers, or me when you need help."
    ];

    $randomMessage = $motivationalMessages[array_rand($motivationalMessages)];
    $response .= $randomMessage . "\n\n";

    $response .= "**💡 Quick Motivation Boosters:**\n";
    $response .= "• Set a timer for 25 minutes and focus completely (Pomodoro technique)\n";
    $response .= "• Reward yourself after completing a study session\n";
    $response .= "• Track your progress and celebrate small wins\n";
    $response .= "• Study with a friend or join a study group\n";
    $response .= "• Take short breaks to recharge your energy\n\n";

    $response .= "**🎯 Study Goals for Today:**\n";
    $response .= "• Complete one assignment or study session\n";
    $response .= "• Review notes from your last class\n";
    $response .= "• Ask one question about something you don't understand\n";
    $response .= "• Help a classmate with a concept you know well\n\n";

    $response .= "**You're doing great! Keep pushing forward - you've got this! 💪**";

    return $response;
}

// Function to provide chatbot capabilities and help
function provideCapabilities($message) {
    $helpKeywords = ['what can you do', 'help', 'capabilities', 'what do you do', 'how can you help', 'features', 'commands'];

    $isHelpQuery = false;
    foreach ($helpKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isHelpQuery = true;
            break;
        }
    }

    if (!$isHelpQuery) {
        return null;
    }

    $response = "🤖 **I'm your AI Study Assistant!**\n\n";
    $response .= "I can help you with various aspects of your learning journey. Here's what I can do:\n\n";

    $response .= "**📚 My Capabilities:**\n\n";

    $response .= "1. **Knowledge Base Search** - Answer questions from our curated knowledge base\n";
    $response .= "2. **Homework Help** - Provide hints and guidance for assignments (without giving direct answers)\n";
    $response .= "3. **Step-by-Step Tutoring** - Guide you through topics with structured explanations\n";
    $response .= "4. **Motivation & Encouragement** - Offer personalized motivation and study tips\n";
    $response .= "5. **FAQ Handling** - Answer frequently asked questions about assignments, exams, and procedures\n";
    $response .= "6. **Study Assistance** - Help you organize and access your course materials\n";
    $response .= "7. **Assignment Checking** - Show your assignment status and deadlines\n";
    $response .= "8. **Material Summarization** - Provide overviews of your course materials\n";
    $response .= "9. **Quiz Generation** - Create practice questions based on your materials\n";
    $response .= "10. **Concept Explanation** - Explain specific concepts from your courses\n";
    $response .= "11. **Progress Tracking** - Monitor your learning progress and completion rates\n";
    $response .= "12. **Course Materials Search** - Find relevant materials for your queries\n";
    $response .= "13. **AI-Powered Responses** - Answer general questions using advanced AI\n\n";

    $response .= "**💡 How to Use Me:**\n";
    $response .= "• Just type your question or request in natural language\n";
    $response .= "• Be specific about what you need help with\n";
    $response .= "• I can understand various ways of asking the same thing\n\n";

    $response .= "**🎯 Try Asking:**\n";
    $response .= "• 'Help me with my math homework'\n";
    $response .= "• 'Explain photosynthesis step by step'\n";
    $response .= "• 'Motivate me to study'\n";
    $response .= "• 'What's my assignment status?'\n";
    $response .= "• 'Summarize the course materials'\n\n";

    $response .= "**🚀 I'm here to support your learning journey! What can I help you with today?**";

    return $response;
}

// Function to handle FAQ and administrative queries
function handleFAQ($message, $conn) {
    $faqKeywords = ['faq', 'frequently asked', 'schedule', 'deadline', 'registration'];

    $isFAQQuery = false;
    foreach ($faqKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isFAQQuery = true;
            break;
        }
    }

    if (!$isFAQQuery) {
        return null;
    }

    $response = "📋 **Frequently Asked Questions & Information**\n\n";

    $messageLower = strtolower($message);

    // Handle specific FAQ categories
    if (strpos($messageLower, 'assignment') !== false || strpos($messageLower, 'submit') !== false) {
        $response .= "**📝 Assignment Information:**\n";
        $response .= "• Check the Assignments section for detailed instructions\n";
        $response .= "• Submit assignments before the due date to avoid penalties\n";
        $response .= "• Contact your lecturer if you need extensions\n";
        $response .= "• Save your work frequently while completing assignments\n\n";
    }

    if (strpos($messageLower, 'exam') !== false || strpos($messageLower, 'test') !== false) {
        $response .= "**📚 Exam Information:**\n";
        $response .= "• Review all course materials before exams\n";
        $response .= "• Practice with past papers if available\n";
        $response .= "• Get adequate rest before exam day\n";
        $response .= "• Arrive early and bring required materials\n\n";
    }

    if (strpos($messageLower, 'material') !== false || strpos($messageLower, 'resource') !== false) {
        $response .= "**📖 Course Materials:**\n";
        $response .= "• Access all materials in the Materials section\n";
        $response .= "• Download files for offline study\n";
        $response .= "• Materials are organized by your level\n";
        $response .= "• Contact lecturer if materials are missing\n\n";
    }

    if (strpos($messageLower, 'grade') !== false || strpos($messageLower, 'mark') !== false) {
        $response .= "**📊 Grades & Performance:**\n";
        $response .= "• Check your grades in the Dashboard\n";
        $response .= "• Review feedback on completed assignments\n";
        $response .= "• Contact lecturer for grade-related questions\n";
        $response .= "• Focus on improvement for better results\n\n";
    }

    if (strpos($messageLower, 'schedule') !== false || strpos($messageLower, 'timetable') !== false) {
        $response .= "**📅 Schedule Information:**\n";
        $response .= "• Check your class schedule in the Dashboard\n";
        $response .= "• Note important dates and deadlines\n";
        $response .= "• Plan your study time around your schedule\n";
        $response .= "• Set reminders for important events\n\n";
    }

    $response .= "**🆘 Need More Help?**\n";
    $response .= "• Contact your lecturer for subject-specific questions\n";
    $response .= "• Visit the administration office for procedural help\n";
    $response .= "• Check the student handbook for detailed policies\n";
    $response .= "• Use the search function to find specific information\n\n";

    $response .= "**💡 Pro Tip:** You can also ask me specific questions about your courses, assignments, or study tips!";

    return $response;
}

// Function to provide lecturer-specific capabilities and help
function provideLecturerCapabilities($message) {
    $helpKeywords = ['what can you do', 'help', 'capabilities', 'what do you do', 'how can you help', 'features', 'commands'];

    $isHelpQuery = false;
    foreach ($helpKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isHelpQuery = true;
            break;
        }
    }

    if (!$isHelpQuery) {
        return null;
    }

    $response = "👨‍🏫 **I'm your AI Lecturer Assistant!**\n\n";
    $response .= "I can help you manage your teaching responsibilities and enhance your classroom experience. Here's what I can do:\n\n";

    $response .= "**🎓 My Lecturer Capabilities:**\n\n";

    $response .= "1. **Knowledge Base Management** - Search and retrieve information from your knowledge base\n";
    $response .= "2. **Student Progress Analytics** - Get insights on student performance and completion rates\n";
    $response .= "3. **Assignment Management** - Quick overview of assignments and submission status\n";
    $response .= "4. **Material Organization** - Help organize and suggest course materials\n";
    $response .= "5. **Quick Actions** - Use commands like '/stats', '/submissions', '/materials'\n";
    $response .= "6. **Class Analytics** - Generate reports on class performance and engagement\n";
    $response .= "7. **Teaching Tips** - Provide pedagogical advice and best practices\n";
    $response .= "8. **Student Queries** - Help answer common student questions\n";
    $response .= "9. **Content Creation** - Assist with creating assignments and materials\n";
    $response .= "10. **Schedule Management** - Help track deadlines and important dates\n";
    $response .= "11. **AI-Powered Responses** - Answer general teaching and administrative questions\n\n";

    $response .= "**💡 How to Use Me:**\n";
    $response .= "• Just type your question or request in natural language\n";
    $response .= "• Use quick commands for fast actions\n";
    $response .= "• Be specific about what you need help with\n\n";

    $response .= "**⚡ Quick Commands:**\n";
    $response .= "• '/stats' - Get class statistics and analytics\n";
    $response .= "• '/submissions' - Check recent student submissions\n";
    $response .= "• '/materials' - View your uploaded materials\n";
    $response .= "• '/assignments' - See assignment overview\n";
    $response .= "• '/help' - Show this help message\n\n";

    $response .= "**🎯 Try Asking:**\n";
    $response .= "• 'Show me student submission statistics'\n";
    $response .= "• 'How many assignments are overdue?'\n";
    $response .= "• 'Give me class performance analytics'\n";
    $response .= "• 'Help me create a new assignment'\n";
    $response .= "• 'What materials do I have for Level 200?'\n\n";

    $response .= "**🚀 I'm here to support your teaching journey! What can I help you with today?**";

    return $response;
}

// Function to provide class statistics and analytics for lecturers
function provideClassAnalytics($message, $conn, $lecturerId) {
    $analyticsKeywords = ['analytics', 'statistics', 'stats', 'performance', 'progress', 'report', 'overview', 'summary'];

    $isAnalyticsQuery = false;
    foreach ($analyticsKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isAnalyticsQuery = true;
            break;
        }
    }

    if (!$isAnalyticsQuery) {
        return null;
    }

    $response = "📊 **Class Analytics Dashboard**\n\n";

    // Get total materials uploaded by lecturer
    $stmt = $conn->prepare("SELECT COUNT(*) as total_materials FROM course_materials WHERE uploaded_by = ?");
    if ($stmt) {
        $stmt->bind_param("i", $lecturerId);
        $stmt->execute();
        $result = $stmt->get_result();
        $totalMaterials = $result->fetch_assoc()['total_materials'];
        $stmt->close();
    } else {
        $totalMaterials = 0;
    }

    // Get total assignments created by lecturer
    $stmt = $conn->prepare("SELECT COUNT(*) as total_assignments FROM assignments WHERE created_by = ?");
    if ($stmt) {
        $stmt->bind_param("i", $lecturerId);
        $stmt->execute();
        $result = $stmt->get_result();
        $totalAssignments = $result->fetch_assoc()['total_assignments'];
        $stmt->close();
    } else {
        $totalAssignments = 0;
    }

    // Get total student submissions for lecturer's assignments
    $stmt = $conn->prepare("SELECT COUNT(sa.id) as total_submissions FROM student_assignments sa JOIN assignments a ON sa.assignment_id = a.id WHERE a.created_by = ?");
    if ($stmt) {
        $stmt->bind_param("i", $lecturerId);
        $stmt->execute();
        $result = $stmt->get_result();
        $totalSubmissions = $result->fetch_assoc()['total_submissions'];
        $stmt->close();
    } else {
        $totalSubmissions = 0;
    }

    // Get submission statistics by level
    $levelStats = [];
    $levels = ['100', '200', '300', '400'];
    foreach ($levels as $level) {
        $stmt = $conn->prepare("SELECT COUNT(sa.id) as submissions FROM student_assignments sa JOIN assignments a ON sa.assignment_id = a.id WHERE a.created_by = ? AND a.level = ?");
        if ($stmt) {
            $stmt->bind_param("is", $lecturerId, $level);
            $stmt->execute();
            $result = $stmt->get_result();
            $levelStats[$level] = $result->fetch_assoc()['submissions'];
            $stmt->close();
        }
    }

    // Get overdue assignments count
    $currentDate = date('Y-m-d H:i:s');
    $stmt = $conn->prepare("SELECT COUNT(*) as overdue FROM assignments WHERE created_by = ? AND due_date < ?");
    if ($stmt) {
        $stmt->bind_param("is", $lecturerId, $currentDate);
        $stmt->execute();
        $result = $stmt->get_result();
        $overdueAssignments = $result->fetch_assoc()['overdue'];
        $stmt->close();
    } else {
        $overdueAssignments = 0;
    }

    $response .= "**📈 Your Teaching Overview:**\n";
    $response .= "• 📚 Course Materials Uploaded: " . $totalMaterials . "\n";
    $response .= "• 📝 Assignments Created: " . $totalAssignments . "\n";
    $response .= "• 📤 Student Submissions Received: " . $totalSubmissions . "\n";
    $response .= "• ⏰ Overdue Assignments: " . $overdueAssignments . "\n\n";

    if ($totalAssignments > 0) {
        $avgSubmissions = round($totalSubmissions / $totalAssignments, 1);
        $response .= "**📊 Average Submissions per Assignment:** " . $avgSubmissions . "\n\n";
    }

    $response .= "**📋 Submissions by Level:**\n";
    foreach ($levels as $level) {
        $count = $levelStats[$level] ?? 0;
        $response .= "• Level " . $level . ": " . $count . " submissions\n";
    }
    $response .= "\n";

    // Get recent activity (last 7 days)
    $sevenDaysAgo = date('Y-m-d H:i:s', strtotime('-7 days'));
    $stmt = $conn->prepare("SELECT COUNT(*) as recent_subs FROM student_assignments sa JOIN assignments a ON sa.assignment_id = a.id WHERE a.created_by = ? AND sa.uploaded_at >= ?");
    if ($stmt) {
        $stmt->bind_param("is", $lecturerId, $sevenDaysAgo);
        $stmt->execute();
        $result = $stmt->get_result();
        $recentSubmissions = $result->fetch_assoc()['recent_subs'];
        $stmt->close();
    } else {
        $recentSubmissions = 0;
    }

    $response .= "**📅 Recent Activity (Last 7 Days):**\n";
    $response .= "• New Submissions: " . $recentSubmissions . "\n\n";

    $response .= "**💡 Insights & Recommendations:**\n";
    if ($totalMaterials < 5) {
        $response .= "• Consider uploading more course materials to support student learning\n";
    }
    if ($overdueAssignments > 0) {
        $response .= "• You have overdue assignments that may need attention\n";
    }
    if ($totalSubmissions == 0) {
        $response .= "• No student submissions yet - check if assignments are properly assigned\n";
    } else {
        $response .= "• Great engagement! Students are actively submitting assignments\n";
    }

    return $response;
}

// Function to provide submission overview for lecturers
function provideSubmissionOverview($message, $conn, $lecturerId) {
    $submissionKeywords = ['submissions', 'submitted', 'student work', 'assignments received', 'check submissions'];

    $isSubmissionQuery = false;
    foreach ($submissionKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isSubmissionQuery = true;
            break;
        }
    }

    if (!$isSubmissionQuery) {
        return null;
    }

    $response = "📤 **Student Submissions Overview**\n\n";

    // Get recent submissions (last 10)
    $stmt = $conn->prepare("
        SELECT sa.id, sa.filename, sa.uploaded_at, a.title as assignment_title, a.level, u.name as student_name
        FROM student_assignments sa
        JOIN assignments a ON sa.assignment_id = a.id
        JOIN users u ON sa.student_id = u.id
        WHERE a.created_by = ?
        ORDER BY sa.uploaded_at DESC
        LIMIT 10
    ");

    if ($stmt === false) {
        return "Unable to retrieve submission data at this time.";
    }

    $stmt->bind_param("i", $lecturerId);
    $stmt->execute();
    $result = $stmt->get_result();

    $submissions = [];
    while ($row = $result->fetch_assoc()) {
        $submissions[] = $row;
    }
    $stmt->close();

    if (empty($submissions)) {
        $response .= "No student submissions found yet.\n\n";
        $response .= "**💡 Tips:**\n";
        $response .= "• Make sure your assignments are properly created and assigned to students\n";
        $response .= "• Check assignment deadlines and remind students if needed\n";
        $response .= "• Verify that students can access the assignment submission area\n";
        return $response;
    }

    $response .= "**🆕 Recent Submissions:**\n\n";
    foreach ($submissions as $submission) {
        $response .= "**" . $submission['student_name'] . "** submitted:\n";
        $response .= "• Assignment: " . $submission['assignment_title'] . "\n";
        $response .= "• Level: " . $submission['level'] . "\n";
        $response .= "• File: " . $submission['filename'] . "\n";
        $response .= "• Submitted: " . date('M j, Y g:i A', strtotime($submission['uploaded_at'])) . "\n\n";
    }

    // Get submission statistics
    $stmt = $conn->prepare("
        SELECT COUNT(*) as total_subs,
               COUNT(CASE WHEN sa.uploaded_at >= DATE_SUB(NOW(), INTERVAL 1 DAY) THEN 1 END) as today_subs,
               COUNT(CASE WHEN sa.uploaded_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) THEN 1 END) as week_subs
        FROM student_assignments sa
        JOIN assignments a ON sa.assignment_id = a.id
        WHERE a.created_by = ?
    ");

    if ($stmt) {
        $stmt->bind_param("i", $lecturerId);
        $stmt->execute();
        $result = $stmt->get_result();
        $stats = $result->fetch_assoc();
        $stmt->close();

        $response .= "**📊 Submission Statistics:**\n";
        $response .= "• Total Submissions: " . $stats['total_subs'] . "\n";
        $response .= "• Submitted Today: " . $stats['today_subs'] . "\n";
        $response .= "• Submitted This Week: " . $stats['week_subs'] . "\n\n";
    }

    $response .= "**💡 Actions You Can Take:**\n";
    $response .= "• Download and review the submitted files\n";
    $response .= "• Provide feedback to students\n";
    $response .= "• Grade assignments in your dashboard\n";
    $response .= "• Contact students if you need clarification\n";

    return $response;
}

// Function to provide material management overview
function provideMaterialOverview($message, $conn, $lecturerId) {
    $materialKeywords = ['materials', 'resources', 'content', 'files', 'uploads', 'my materials'];

    $isMaterialQuery = false;
    foreach ($materialKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isMaterialQuery = true;
            break;
        }
    }

    if (!$isMaterialQuery) {
        return null;
    }

    $response = "📚 **Your Course Materials Overview**\n\n";

    // Get materials by level
    $levels = ['100', '200', '300', '400'];
    $levelCounts = [];

    foreach ($levels as $level) {
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM course_materials WHERE uploaded_by = ? AND level = ?");
        if ($stmt) {
            $stmt->bind_param("is", $lecturerId, $level);
            $stmt->execute();
            $result = $stmt->get_result();
            $levelCounts[$level] = $result->fetch_assoc()['count'];
            $stmt->close();
        }
    }

    $totalMaterials = array_sum($levelCounts);

    $response .= "**📊 Material Distribution:**\n";
    $response .= "• Total Materials: " . $totalMaterials . "\n";
    foreach ($levels as $level) {
        $count = $levelCounts[$level];
        $percentage = $totalMaterials > 0 ? round(($count / $totalMaterials) * 100, 1) : 0;
        $response .= "• Level " . $level . ": " . $count . " materials (" . $percentage . "%)\n";
    }
    $response .= "\n";

    // Get recent uploads (last 5)
    $stmt = $conn->prepare("
        SELECT title, level, filename, uploaded_at
        FROM course_materials
        WHERE uploaded_by = ?
        ORDER BY uploaded_at DESC
        LIMIT 5
    ");

    if ($stmt) {
        $stmt->bind_param("i", $lecturerId);
        $stmt->execute();
        $result = $stmt->get_result();

        $recentMaterials = [];
        while ($row = $result->fetch_assoc()) {
            $recentMaterials[] = $row;
        }
        $stmt->close();

        if (!empty($recentMaterials)) {
            $response .= "**🆕 Recently Uploaded Materials:**\n";
            foreach ($recentMaterials as $material) {
                $response .= "• **" . $material['title'] . "** (Level " . $material['level'] . ") - " . date('M j, Y', strtotime($material['uploaded_at'])) . "\n";
            }
            $response .= "\n";
        }
    }

    // Provide recommendations
    $response .= "**💡 Recommendations:**\n";
    $minMaterialsPerLevel = 3;
    $levelsNeedingMaterials = [];

    foreach ($levels as $level) {
        if ($levelCounts[$level] < $minMaterialsPerLevel) {
            $levelsNeedingMaterials[] = $level;
        }
    }

    if (!empty($levelsNeedingMaterials)) {
        $response .= "• Consider adding more materials for Level(s): " . implode(', ', $levelsNeedingMaterials) . "\n";
    }

    if ($totalMaterials == 0) {
        $response .= "• Start by uploading your first course material!\n";
    } else {
        $response .= "• Great job maintaining course materials!\n";
    }

    $response .= "• Organize materials by topics and difficulty levels\n";
    $response .= "• Include diverse content types (videos, documents, quizzes)\n";

    return $response;
}

// Function to handle quick commands
function handleQuickCommands($message, $conn, $lecturerId) {
    $messageLower = strtolower(trim($message));

    if ($messageLower === '/stats' || $messageLower === '/analytics') {
        return provideClassAnalytics($message, $conn, $lecturerId);
    }

    if ($messageLower === '/submissions') {
        return provideSubmissionOverview($message, $conn, $lecturerId);
    }

    if ($messageLower === '/materials') {
        return provideMaterialOverview($message, $conn, $lecturerId);
    }

    if ($messageLower === '/assignments') {
        return provideAssignmentOverview($message, $conn, $lecturerId);
    }

    if ($messageLower === '/help') {
        return provideLecturerCapabilities($message);
    }

    return null;
}

// Function to provide assignment overview for lecturers
function provideAssignmentOverview($message, $conn, $lecturerId) {
    $assignmentKeywords = ['assignments', 'tasks', 'homework', 'my assignments'];

    $isAssignmentQuery = false;
    foreach ($assignmentKeywords as $keyword) {
        if (stripos($message, $keyword) !== false) {
            $isAssignmentQuery = true;
            break;
        }
    }

    if (!$isAssignmentQuery) {
        return null;
    }

    $response = "📝 **Your Assignments Overview**\n\n";

    // Get assignments by level
    $levels = ['100', '200', '300', '400'];
    $levelCounts = [];
    $currentDate = date('Y-m-d H:i:s');

    foreach ($levels as $level) {
        $stmt = $conn->prepare("SELECT COUNT(*) as count FROM assignments WHERE created_by = ? AND level = ?");
        if ($stmt) {
            $stmt->bind_param("is", $lecturerId, $level);
            $stmt->execute();
            $result = $stmt->get_result();
            $levelCounts[$level] = $result->fetch_assoc()['count'];
            $stmt->close();
        }
    }

    $totalAssignments = array_sum($levelCounts);

    $response .= "**📊 Assignment Distribution:**\n";
    $response .= "• Total Assignments: " . $totalAssignments . "\n";
    foreach ($levels as $level) {
        $count = $levelCounts[$level];
        $percentage = $totalAssignments > 0 ? round(($count / $totalAssignments) * 100, 1) : 0;
        $response .= "• Level " . $level . ": " . $count . " assignments (" . $percentage . "%)\n";
    }
    $response .= "\n";

    // Get upcoming deadlines
    $stmt = $conn->prepare("
        SELECT title, level, due_date
        FROM assignments
        WHERE created_by = ? AND due_date >= ?
        ORDER BY due_date ASC
        LIMIT 5
    ");

    if ($stmt) {
        $stmt->bind_param("is", $lecturerId, $currentDate);
        $stmt->execute();
        $result = $stmt->get_result();

        $upcomingAssignments = [];
        while ($row = $result->fetch_assoc()) {
            $upcomingAssignments[] = $row;
        }
        $stmt->close();

        if (!empty($upcomingAssignments)) {
            $response .= "**⏰ Upcoming Deadlines:**\n";
            foreach ($upcomingAssignments as $assignment) {
                $response .= "• **" . $assignment['title'] . "** (Level " . $assignment['level'] . ") - Due: " . date('M j, Y', strtotime($assignment['due_date'])) . "\n";
            }
            $response .= "\n";
        }
    }

    // Get overdue assignments
    $stmt = $conn->prepare("
        SELECT title, level, due_date
        FROM assignments
        WHERE created_by = ? AND due_date < ?
        ORDER BY due_date DESC
        LIMIT 3
    ");

    if ($stmt) {
        $stmt->bind_param("is", $lecturerId, $currentDate);
        $stmt->execute();
        $result = $stmt->get_result();

        $overdueAssignments = [];
        while ($row = $result->fetch_assoc()) {
            $overdueAssignments[] = $row;
        }
        $stmt->close();

        if (!empty($overdueAssignments)) {
            $response .= "**🚨 Overdue Assignments:**\n";
            foreach ($overdueAssignments as $assignment) {
                $response .= "• **" . $assignment['title'] . "** (Level " . $assignment['level'] . ") - Was due: " . date('M j, Y', strtotime($assignment['due_date'])) . "\n";
            }
            $response .= "\n";
        }
    }

    // Provide recommendations
    $response .= "**💡 Recommendations:**\n";
    if ($totalAssignments == 0) {
        $response .= "• Create your first assignment to engage students!\n";
    }

    $levelsWithFewAssignments = [];
    foreach ($levels as $level) {
        if ($levelCounts[$level] < 2) {
            $levelsWithFewAssignments[] = $level;
        }
    }

    if (!empty($levelsWithFewAssignments)) {
        $response .= "• Consider creating more assignments for Level(s): " . implode(', ', $levelsWithFewAssignments) . "\n";
    }

    $response .= "• Set clear deadlines and provide detailed instructions\n";
    $response .= "• Include rubrics for consistent grading\n";
    $response .= "• Monitor submission rates and student progress\n";

    return $response;
}

// Get user's level and ID for processing
try {
    // First, try to find answer in knowledge base
    $kbResult = searchKnowledgeBase($message, $conn);
    if ($kbResult) {
        $response = ['reply' => $kbResult];
        echo json_encode($response);
        exit;
    }

    // Handle lecturer-specific queries first if user is a lecturer
    if ($userRole === 'lecturer') {
        // Check for quick commands
        $quickCommandResult = handleQuickCommands($message, $conn, $studentId);
        if ($quickCommandResult) {
            $response = ['reply' => $quickCommandResult];
            echo json_encode($response);
            exit;
        }

        // Check for lecturer capabilities/help requests
        $lecturerCapabilitiesResult = provideLecturerCapabilities($message);
        if ($lecturerCapabilitiesResult) {
            $response = ['reply' => $lecturerCapabilitiesResult];
            echo json_encode($response);
            exit;
        }

        // Check for class analytics requests
        $analyticsResult = provideClassAnalytics($message, $conn, $studentId);
        if ($analyticsResult) {
            $response = ['reply' => $analyticsResult];
            echo json_encode($response);
            exit;
        }

        // Check for submission overview requests
        $submissionResult = provideSubmissionOverview($message, $conn, $studentId);
        if ($submissionResult) {
            $response = ['reply' => $submissionResult];
            echo json_encode($response);
            exit;
        }

        // Check for material overview requests
        $materialResult = provideMaterialOverview($message, $conn, $studentId);
        if ($materialResult) {
            $response = ['reply' => $materialResult];
            echo json_encode($response);
            exit;
        }

        // Check for assignment overview requests
        $assignmentOverviewResult = provideAssignmentOverview($message, $conn, $studentId);
        if ($assignmentOverviewResult) {
            $response = ['reply' => $assignmentOverviewResult];
            echo json_encode($response);
            exit;
        }
    }

    // Second, check for student capabilities/help requests
    $capabilitiesResult = provideCapabilities($message);
    if ($capabilitiesResult) {
        $response = ['reply' => $capabilitiesResult];
        echo json_encode($response);
        exit;
    }

    // Third, check for homework help requests
    $homeworkResult = provideHomeworkHelp($message, $conn, $studentLevel);
    if ($homeworkResult) {
        $response = ['reply' => $homeworkResult];
        echo json_encode($response);
        exit;
    }

    // Third, check for step-by-step tutoring requests
    $tutoringResult = provideStepByStepTutoring($message, $conn, $studentLevel);
    if ($tutoringResult) {
        $response = ['reply' => $tutoringResult];
        echo json_encode($response);
        exit;
    }

    // Fourth, check for motivation and encouragement requests
    $motivationResult = provideMotivation($message, $conn, $studentId, $studentLevel);
    if ($motivationResult) {
        $response = ['reply' => $motivationResult];
        echo json_encode($response);
        exit;
    }

    // Fifth, check for FAQ and administrative queries
    $faqResult = handleFAQ($message, $conn);
    if ($faqResult) {
        $response = ['reply' => $faqResult];
        echo json_encode($response);
        exit;
    }

    // Sixth, check for study assistance queries
    $studyResult = provideStudyAssistance($message, $conn, $studentLevel);
    if ($studyResult) {
        $response = ['reply' => $studyResult];
        echo json_encode($response);
        exit;
    }

    // Seventh, check for assignment-related queries
    if ($studentId) {
        $assignmentResult = checkStudentAssignments($message, $conn, $studentId, $studentLevel);
        if ($assignmentResult) {
            $response = ['reply' => $assignmentResult];
            echo json_encode($response);
            exit;
        }
    }

    // Eighth, check for material summarization requests
    $summaryResult = summarizeMaterials($message, $conn, $studentLevel);
    if ($summaryResult) {
        $response = ['reply' => $summaryResult];
        echo json_encode($response);
        exit;
    }

    // Ninth, check for quiz generation requests
    $quizResult = generateQuiz($message, $conn, $studentLevel);
    if ($quizResult) {
        $response = ['reply' => $quizResult];
        echo json_encode($response);
        exit;
    }

    // Tenth, check for concept explanation requests
    $explainResult = explainConcept($message, $conn, $studentLevel);
    if ($explainResult) {
        $response = ['reply' => $explainResult];
        echo json_encode($response);
        exit;
    }

    // Eleventh, check for progress tracking requests
    $progressResult = trackProgress($message, $conn, $studentId, $studentLevel);
    if ($progressResult) {
        $response = ['reply' => $progressResult];
        echo json_encode($response);
        exit;
    }

    // Twelfth, try to find relevant course materials
    $materialsResult = searchCourseMaterials($message, $conn, $studentLevel);
    if ($materialsResult) {
        $response = ['reply' => $materialsResult];
        echo json_encode($response);
        exit;
    }

    // If no knowledge base or materials match, fall back to Gemini API

    // Check if API key is set and valid
    if (empty($GEMINI_API_KEY) || $GEMINI_API_KEY === 'AIzaSyCbV4UlyLn24pg_ITSrVVN9XbY3JXbN6FY') {
        // Instead of fallback message, try to call Gemini API anyway to generate AI response
        // This allows testing with a placeholder key or environment variable override
        // Remove this block if you want strict API key validation
        // For now, proceed with AI call even if key is default placeholder
    }

    // Basic proxy using cURL for Google Gemini API
    $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash-exp:generateContent';
    $payload = [
        'contents' => [
            [
                'parts' => [
                    [
                        'text' => $message
                    ]
                ]
            ]
        ]
    ];

    $ch = curl_init($endpoint . '?key=' . $GEMINI_API_KEY);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_TIMEOUT, 30); // 30 second timeout
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true); // Verify SSL certificate

    $resp = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err) {
        // error_log("cURL Error: " . $err);
        $response = ['reply' => 'I\'m having trouble connecting to the chatbot service right now. Please try again in a moment, or check the knowledge base for answers to common questions.'];
    } elseif ($httpCode !== 200) {
        // error_log("Gemini API HTTP Error: " . $httpCode . " Response: " . $resp);
        $response = ['reply' => 'The chatbot service returned an error. Please try rephrasing your question or check the knowledge base for answers.'];
    } else {
        // try to parse a reasonable reply
        $j = json_decode($resp, true);
        $reply = '';

        if (isset($j['error'])) {
            // error_log("Gemini API Error: " . json_encode($j['error']));
            $response = ['reply' => 'I\'m sorry, I couldn\'t process your request right now. Please try again or check the knowledge base for help.'];
        } elseif (isset($j['candidates'][0]['content']['parts'][0]['text'])) {
            $reply = $j['candidates'][0]['content']['parts'][0]['text'];
            $response = ['reply' => $reply];
        } elseif (isset($j['predictions'][0]['content'])) {
            $reply = $j['predictions'][0]['content'];
            $response = ['reply' => $reply];
        } elseif (isset($j['candidates'][0]['content'])) {
            $reply = $j['candidates'][0]['content'];
            $response = ['reply' => $reply];
        } else {
            // Fallback: try to extract any text from the response
            $reply = substr(strip_tags($resp), 0, 1000);
            if (empty($reply)) {
                $response = ['reply' => 'I received a response but couldn\'t understand it. Please try rephrasing your question.'];
            } else {
                $response = ['reply' => $reply];
            }
        }
    }
} catch (Throwable $e) {
    $response = ['reply' => 'An error occurred while processing your request. Please try again.'];
} finally {
    // Save chat history if we have a message and response
    if (!empty($message) && isset($response['reply'])) {
        saveChatHistory($conn, $userId, $userRole, $message, $response['reply']);
    }

    // Always output JSON response
    echo json_encode($response);
    if (isset($conn)) {
        $conn->close();
    }
}
?>
