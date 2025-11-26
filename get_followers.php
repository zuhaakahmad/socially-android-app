<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'conn.php';

$sessionToken = $_GET['sessionToken'] ?? '';
$userId = $_GET['userId'] ?? '';
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
$offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;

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
    
    // Get followers
    $sql = "
        SELECT u.uid, u.username, u.first_name, u.last_name, u.full_name, 
               u.profile_image_url, u.bio, u.followers_count, u.following_count,
               (SELECT COUNT(*) FROM follows WHERE follower_id = ? AND following_id = u.uid) as is_following
        FROM users u
        INNER JOIN follows f ON f.follower_id = u.uid
        WHERE f.following_id = ?
        ORDER BY f.created_at DESC
        LIMIT ? OFFSET ?
    ";
    
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("ssii", $currentUserId, $userId, $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $followers = [];
    while ($row = $result->fetch_assoc()) {
        $followers[] = [
            'uid' => $row['uid'],
            'username' => $row['username'],
            'fullName' => $row['full_name'] ?? "{$row['first_name']} {$row['last_name']}",
            'profileImageUrl' => $row['profile_image_url'] ?? '',
            'bio' => $row['bio'] ?? '',
            'followersCount' => intval($row['followers_count']),
            'followingCount' => intval($row['following_count']),
            'isFollowing' => intval($row['is_following']) > 0
        ];
    }
    
    echo json_encode([
        'success' => true,
        'data' => $followers,
        'count' => count($followers)
    ]);
    
} catch (Exception $e) {
    error_log("Get followers error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>