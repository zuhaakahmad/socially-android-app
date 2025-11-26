<?php
require_once 'config.php';

$response = ['success' => false, 'message' => '', 'data' => null];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    $input = json_decode(file_get_contents('php://input'), true);
    
    if (empty($input['sessionToken'])) {
        throw new Exception('Session token is required');
    }

    $sessionToken = $input['sessionToken'];
    $currentTime = round(microtime(true) * 1000);

    $conn = getDBConnection();
    if (!$conn) {
        throw new Exception('Database connection failed');
    }

    // Get session and user data
    $stmt = $conn->prepare("
        SELECT 
            s.user_id, s.expires_at, s.is_active,
            u.username, u.email, u.first_name, u.last_name, 
            u.full_name, u.bio, u.website, u.user_type, 
            u.profile_image_url, u.posts_count, u.followers_count, 
            u.following_count, u.created_at
        FROM sessions s
        JOIN users u ON s.user_id = u.uid
        WHERE s.session_token = ?
    ");
    $stmt->bind_param('s', $sessionToken);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception('Invalid session');
    }

    $data = $result->fetch_assoc();
    $stmt->close();

    // Check if session is expired
    if ($data['expires_at'] < $currentTime) {
        // Delete expired session
        $stmt = $conn->prepare("DELETE FROM sessions WHERE session_token = ?");
        $stmt->bind_param('s', $sessionToken);
        $stmt->execute();
        $stmt->close();
        throw new Exception('Session expired');
    }

    // Check if session is active
    if (!$data['is_active']) {
        throw new Exception('Session is not active');
    }

    // Update last active
    $stmt = $conn->prepare("UPDATE users SET last_active = ? WHERE uid = ?");
    $stmt->bind_param('is', $currentTime, $data['user_id']);
    $stmt->execute();
    $stmt->close();

    $conn->close();

    $userData = [
        'uid' => $data['user_id'],
        'username' => $data['username'],
        'email' => $data['email'],
        'firstName' => $data['first_name'],
        'lastName' => $data['last_name'],
        'fullName' => $data['full_name'],
        'bio' => $data['bio'],
        'website' => $data['website'],
        'userType' => $data['user_type'],
        'profileImageUrl' => $data['profile_image_url'],
        'postsCount' => (int)$data['posts_count'],
        'followersCount' => (int)$data['followers_count'],
        'followingCount' => (int)$data['following_count'],
        'createdAt' => (int)$data['created_at']
    ];

    $response = [
        'success' => true,
        'message' => 'Session valid',
        'data' => [
            'user' => $userData,
            'expiresAt' => (int)$data['expires_at']
        ]
    ];

} catch (Exception $e) {
    error_log("Session verification error: " . $e->getMessage());
    $response = [
        'success' => false,
        'message' => $e->getMessage(),
        'data' => null
    ];
}

echo json_encode($response);
?>