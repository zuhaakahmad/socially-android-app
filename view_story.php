<?php
require_once 'conn.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$response = ['success' => false, 'message' => ''];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('Invalid JSON input');
    }

    $sessionToken = $input['sessionToken'] ?? '';
    $storyId = $input['storyId'] ?? '';

    if (empty($sessionToken) || empty($storyId)) {
        throw new Exception('Session token and story ID are required');
    }

    if (!isset($conn) || !$conn) {
        throw new Exception('Database connection not available');
    }

    // Verify session
    $stmt = $conn->prepare("SELECT user_id FROM sessions WHERE session_token = ? AND expires_at > ?");
    $currentTime = round(microtime(true) * 1000);
    $stmt->bind_param('si', $sessionToken, $currentTime);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception('Invalid or expired session');
    }

    $viewerId = $result->fetch_assoc()['user_id'];
    $stmt->close();

    // Check if already viewed
    $checkStmt = $conn->prepare("SELECT id FROM story_views WHERE story_id = ? AND viewer_id = ?");
    $checkStmt->bind_param('ss', $storyId, $viewerId);
    $checkStmt->execute();
    $checkResult = $checkStmt->get_result();

    if ($checkResult->num_rows === 0) {
        // Record view
        $insertStmt = $conn->prepare("
            INSERT INTO story_views (story_id, viewer_id, viewed_at)
            VALUES (?, ?, ?)
        ");
        $insertStmt->bind_param('ssi', $storyId, $viewerId, $currentTime);
        $insertStmt->execute();
        $insertStmt->close();

        // Increment view count
        $updateStmt = $conn->prepare("UPDATE stories SET views_count = views_count + 1 WHERE story_id = ?");
        $updateStmt->bind_param('s', $storyId);
        $updateStmt->execute();
        $updateStmt->close();
    }
    $checkStmt->close();

    $conn->close();

    $response = [
        'success' => true,
        'message' => 'Story view recorded'
    ];

} catch (Exception $e) {
    error_log("View story error: " . $e->getMessage());
    $response = [
        'success' => false,
        'message' => $e->getMessage()
    ];
}

echo json_encode($response);
?>