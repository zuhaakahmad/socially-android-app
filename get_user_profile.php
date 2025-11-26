<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'conn.php';

$sessionToken = $_GET['sessionToken'] ?? '';
$userId = $_GET['userId'] ?? '';

if (empty($sessionToken) || empty($userId)) {
    echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
    exit;
}

try {
    // Verify session
    $stmt = $conn->prepare("SELECT user_id FROM sessions WHERE session_token = ? AND is_active = TRUE AND expires_at > ?");
    $currentTime = time() * 1000;
    $stmt->bind_param("si", $sessionToken, $currentTime);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired session']);
        exit;
    }
    
    $session = $result->fetch_assoc();
    $currentUserId = $session['user_id'];
    
    // Get user profile
    $stmt = $conn->prepare("
        SELECT 
            u.uid, u.username, u.first_name, u.last_name, u.full_name, u.bio, u.website, 
            u.user_type, u.profile_image_url, u.posts_count, u.followers_count, u.following_count,
            u.is_online, u.last_seen,
            (SELECT COUNT(*) FROM follows WHERE follower_id = ? AND following_id = u.uid) as is_following
        FROM users u
        WHERE u.uid = ?
    ");
    $stmt->bind_param("ss", $currentUserId, $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }
    
    $user = $result->fetch_assoc();
    
    echo json_encode([
        'success' => true,
        'data' => [
            'uid' => $user['uid'],
            'username' => $user['username'],
            'firstName' => $user['first_name'] ?? '',
            'lastName' => $user['last_name'] ?? '',
            'fullName' => $user['full_name'] ?? '',
            'bio' => $user['bio'] ?? '',
            'website' => $user['website'] ?? '',
            'userType' => $user['user_type'] ?? 'User',
            'profileImageUrl' => $user['profile_image_url'] ?? '',
            'postsCount' => intval($user['posts_count']),
            'followersCount' => intval($user['followers_count']),
            'followingCount' => intval($user['following_count']),
            'isOnline' => boolval($user['is_online']),
            'lastSeen' => $user['last_seen'] ? intval($user['last_seen']) : null,
            'isFollowing' => intval($user['is_following']) > 0
        ]
    ]);
    
} catch (Exception $e) {
    error_log("Get user profile error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>