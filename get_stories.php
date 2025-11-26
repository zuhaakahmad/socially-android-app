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

    $currentTime = round(microtime(true) * 1000);

    // Delete expired stories first
    $deleteStmt = $conn->prepare("DELETE FROM stories WHERE expires_at < ?");
    $deleteStmt->bind_param('i', $currentTime);
    $deleteStmt->execute();
    $deleteStmt->close();

    // Get all active stories (not expired)
    $stmt = $conn->prepare("
        SELECT story_id, user_id, username, profile_pic, image, timestamp, expires_at, views_count
        FROM stories
        WHERE expires_at > ?
        ORDER BY timestamp DESC
    ");

    $stmt->bind_param('i', $currentTime);
    $stmt->execute();
    $result = $stmt->get_result();

    $storiesByUser = [];

    while ($row = $result->fetch_assoc()) {
        $userId = $row['user_id'];
        
        if (!isset($storiesByUser[$userId])) {
            $storiesByUser[$userId] = [
                'userId' => $userId,
                'username' => $row['username'],
                'profilePic' => $row['profile_pic'],
                'stories' => []
            ];
        }

        $storiesByUser[$userId]['stories'][] = [
            'storyId' => $row['story_id'],
            'image' => $row['image'],
            'timestamp' => (int)$row['timestamp'],
            'expiresAt' => (int)$row['expires_at'],
            'viewsCount' => (int)$row['views_count']
        ];
    }

    $stmt->close();
    $conn->close();

    $response = [
        'success' => true,
        'message' => 'Stories retrieved successfully',
        'data' => array_values($storiesByUser)
    ];

} catch (Exception $e) {
    error_log("Get stories error: " . $e->getMessage());
    $response = [
        'success' => false,
        'message' => $e->getMessage(),
        'data' => []
    ];
}

echo json_encode($response);
?>