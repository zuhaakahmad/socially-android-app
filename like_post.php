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
    $postId = $input['postId'] ?? '';
    $shouldLike = $input['shouldLike'] ?? true; // true = like, false = unlike

    if (empty($sessionToken) || empty($postId)) {
        throw new Exception('Session token and post ID are required');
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

    $userId = $result->fetch_assoc()['user_id'];
    $stmt->close();

    if ($shouldLike) {
        // Like the post
        $stmt = $conn->prepare("INSERT IGNORE INTO post_likes (post_id, user_id) VALUES (?, ?)");
        $stmt->bind_param('ss', $postId, $userId);
        $stmt->execute();
        
        if ($stmt->affected_rows > 0) {
            // Increment likes count
            $updateStmt = $conn->prepare("UPDATE posts SET likes_count = likes_count + 1 WHERE post_id = ?");
            $updateStmt->bind_param('s', $postId);
            $updateStmt->execute();
            $updateStmt->close();
        }
        $stmt->close();
    } else {
        // Unlike the post
        $stmt = $conn->prepare("DELETE FROM post_likes WHERE post_id = ? AND user_id = ?");
        $stmt->bind_param('ss', $postId, $userId);
        $stmt->execute();
        
        if ($stmt->affected_rows > 0) {
            // Decrement likes count
            $updateStmt = $conn->prepare("UPDATE posts SET likes_count = GREATEST(0, likes_count - 1) WHERE post_id = ?");
            $updateStmt->bind_param('s', $postId);
            $updateStmt->execute();
            $updateStmt->close();
        }
        $stmt->close();
    }

    $conn->close();

    $response = [
        'success' => true,
        'message' => $shouldLike ? 'Post liked' : 'Post unliked'
    ];

} catch (Exception $e) {
    error_log("Like post error: " . $e->getMessage());
    $response = [
        'success' => false,
        'message' => $e->getMessage()
    ];
}

echo json_encode($response);
?>