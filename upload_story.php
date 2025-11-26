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
    $imageBase64 = $input['image'] ?? '';

    if (empty($sessionToken)) {
        throw new Exception('Session token is required');
    }

    if (empty($imageBase64)) {
        throw new Exception('Image is required');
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

    // Get user details
    $stmt = $conn->prepare("SELECT username, profile_image_url FROM users WHERE uid = ?");
    $stmt->bind_param('s', $userId);
    $stmt->execute();
    $userResult = $stmt->get_result();
    
    if ($userResult->num_rows === 0) {
        throw new Exception('User not found');
    }

    $userData = $userResult->fetch_assoc();
    $username = $userData['username'];
    $profilePic = $userData['profile_image_url'];
    $stmt->close();

    // Generate story ID (Firebase-safe)
    $storyId = 'story_' . bin2hex(random_bytes(16));
    $timestamp = round(microtime(true) * 1000);
    $expiresAt = $timestamp + (24 * 60 * 60 * 1000); // 24 hours

    // Insert story
    $stmt = $conn->prepare("
        INSERT INTO stories (story_id, user_id, username, profile_pic, image, timestamp, expires_at)
        VALUES (?, ?, ?, ?, ?, ?, ?)
    ");

    $stmt->bind_param('sssssii', $storyId, $userId, $username, $profilePic, $imageBase64, $timestamp, $expiresAt);

    if (!$stmt->execute()) {
        throw new Exception('Failed to upload story: ' . $stmt->error);
    }

    $stmt->close();
    $conn->close();

    $response = [
        'success' => true,
        'message' => 'Story uploaded successfully',
        'data' => [
            'storyId' => $storyId,
            'timestamp' => $timestamp,
            'expiresAt' => $expiresAt
        ]
    ];

} catch (Exception $e) {
    error_log("Upload story error: " . $e->getMessage());
    $response = [
        'success' => false,
        'message' => $e->getMessage()
    ];
}

echo json_encode($response);
?>