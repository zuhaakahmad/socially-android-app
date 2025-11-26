<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'conn.php';

// Get query parameters
$sessionToken = $_GET['sessionToken'] ?? '';
$searchQuery = $_GET['query'] ?? '';
$filterType = $_GET['filter'] ?? 'all'; // 'all', 'followers', 'following'
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 50;
$offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;

// Validate input
if (empty($sessionToken)) {
    echo json_encode(['success' => false, 'message' => 'Session token is required']);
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
    
    // Build search query based on filter type
    $users = [];
    
    switch ($filterType) {
        case 'followers':
            // Search only among users who follow the current user
            $sql = "
                SELECT DISTINCT u.uid, u.username, u.first_name, u.last_name, u.full_name, 
                       u.bio, u.profile_image_url, u.posts_count, u.followers_count, u.following_count,
                       u.is_online, u.last_seen,
                       (SELECT COUNT(*) FROM follows WHERE follower_id = ? AND following_id = u.uid) as is_following,
                       (SELECT COUNT(*) FROM follows WHERE follower_id = u.uid AND following_id = ?) as is_follower
                FROM users u
                INNER JOIN follows f ON f.follower_id = u.uid
                WHERE f.following_id = ? 
                AND u.uid != ?
                AND (u.username LIKE ? OR u.full_name LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)
                ORDER BY u.username ASC
                LIMIT ? OFFSET ?
            ";
            
            $searchPattern = "%{$searchQuery}%";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "ssssssssii", 
                $currentUserId, 
                $currentUserId, 
                $currentUserId, 
                $currentUserId, 
                $searchPattern, 
                $searchPattern, 
                $searchPattern, 
                $searchPattern, 
                $limit, 
                $offset
            );
            break;
            
        case 'following':
            // Search only among users the current user is following
            $sql = "
                SELECT DISTINCT u.uid, u.username, u.first_name, u.last_name, u.full_name, 
                       u.bio, u.profile_image_url, u.posts_count, u.followers_count, u.following_count,
                       u.is_online, u.last_seen,
                       (SELECT COUNT(*) FROM follows WHERE follower_id = ? AND following_id = u.uid) as is_following,
                       (SELECT COUNT(*) FROM follows WHERE follower_id = u.uid AND following_id = ?) as is_follower
                FROM users u
                INNER JOIN follows f ON f.following_id = u.uid
                WHERE f.follower_id = ? 
                AND u.uid != ?
                AND (u.username LIKE ? OR u.full_name LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)
                ORDER BY u.username ASC
                LIMIT ? OFFSET ?
            ";
            
            $searchPattern = "%{$searchQuery}%";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "ssssssssii", 
                $currentUserId, 
                $currentUserId, 
                $currentUserId, 
                $currentUserId, 
                $searchPattern, 
                $searchPattern, 
                $searchPattern, 
                $searchPattern, 
                $limit, 
                $offset
            );
            break;
            
        default: // 'all'
            // Search all users
            $sql = "
                SELECT u.uid, u.username, u.first_name, u.last_name, u.full_name, 
                       u.bio, u.profile_image_url, u.posts_count, u.followers_count, u.following_count,
                       u.is_online, u.last_seen,
                       (SELECT COUNT(*) FROM follows WHERE follower_id = ? AND following_id = u.uid) as is_following,
                       (SELECT COUNT(*) FROM follows WHERE follower_id = u.uid AND following_id = ?) as is_follower
                FROM users u
                WHERE u.uid != ?
                AND (u.username LIKE ? OR u.full_name LIKE ? OR u.first_name LIKE ? OR u.last_name LIKE ?)
                ORDER BY u.username ASC
                LIMIT ? OFFSET ?
            ";
            
            $searchPattern = "%{$searchQuery}%";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param(
                "sssssssii", 
                $currentUserId, 
                $currentUserId, 
                $currentUserId, 
                $searchPattern, 
                $searchPattern, 
                $searchPattern, 
                $searchPattern, 
                $limit, 
                $offset
            );
            break;
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    while ($row = $result->fetch_assoc()) {
        $users[] = [
            'uid' => $row['uid'],
            'username' => $row['username'],
            'firstName' => $row['first_name'] ?? '',
            'lastName' => $row['last_name'] ?? '',
            'fullName' => $row['full_name'] ?? '',
            'bio' => $row['bio'] ?? '',
            'profileImageUrl' => $row['profile_image_url'] ?? '',
            'postsCount' => intval($row['posts_count']),
            'followersCount' => intval($row['followers_count']),
            'followingCount' => intval($row['following_count']),
            'isOnline' => boolval($row['is_online']),
            'lastSeen' => $row['last_seen'] ? intval($row['last_seen']) : null,
            'isFollowing' => intval($row['is_following']) > 0,
            'isFollower' => intval($row['is_follower']) > 0
        ];
    }
    
    echo json_encode([
        'success' => true,
        'data' => $users,
        'count' => count($users),
        'filter' => $filterType,
        'query' => $searchQuery
    ]);
    
} catch (Exception $e) {
    error_log("Search users error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>