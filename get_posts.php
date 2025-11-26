<?php
require_once 'conn.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

$response = ['success' => false, 'message' => '', 'data' => []];

try {
    if (!isset($conn) || !$conn) {
        throw new Exception('Database connection not available');
    }

    // Get optional parameters
    $userId = $_GET['userId'] ?? null; // Get posts for specific user
    $limit = isset($_GET['limit']) ? (int)$_GET['limit'] : 100;
    $offset = isset($_GET['offset']) ? (int)$_GET['offset'] : 0;

    // Build query
    if ($userId) {
        $query = "
            SELECT p.post_id, p.user_id, p.username, p.profile_pic, 
                   p.image_url, p.caption, p.timestamp, p.likes_count, p.comments_count
            FROM posts p
            WHERE p.user_id = ?
            ORDER BY p.timestamp DESC
            LIMIT ? OFFSET ?
        ";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('sii', $userId, $limit, $offset);
    } else {
        $query = "
            SELECT p.post_id, p.user_id, p.username, p.profile_pic, 
                   p.image_url, p.caption, p.timestamp, p.likes_count, p.comments_count
            FROM posts p
            ORDER BY p.timestamp DESC
            LIMIT ? OFFSET ?
        ";
        $stmt = $conn->prepare($query);
        $stmt->bind_param('ii', $limit, $offset);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    $posts = [];

    while ($row = $result->fetch_assoc()) {
        $posts[] = [
            'postId' => $row['post_id'],
            'userId' => $row['user_id'],
            'username' => $row['username'],
            'profilePic' => $row['profile_pic'],
            'imageUrl' => $row['image_url'],
            'caption' => $row['caption'] ?? '',
            'timestamp' => (int)$row['timestamp'],
            'likesCount' => (int)$row['likes_count'],
            'commentsCount' => (int)$row['comments_count']
        ];
    }

    $stmt->close();
    $conn->close();

    $response = [
        'success' => true,
        'message' => 'Posts retrieved successfully',
        'data' => $posts
    ];

} catch (Exception $e) {
    error_log("Get posts error: " . $e->getMessage());
    $response = [
        'success' => false,
        'message' => $e->getMessage(),
        'data' => []
    ];
}

echo json_encode($response);
?>