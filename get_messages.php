<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'conn.php';

$sessionToken = $_GET['sessionToken'] ?? '';
$otherUserId = $_GET['otherUserId'] ?? '';
$limit = isset($_GET['limit']) ? intval($_GET['limit']) : 100;
$offset = isset($_GET['offset']) ? intval($_GET['offset']) : 0;

if (empty($sessionToken) || empty($otherUserId)) {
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
    
    // Generate chat room ID
    $chatRoomId = ($currentUserId < $otherUserId) ? "{$currentUserId}_{$otherUserId}" : "{$otherUserId}_{$currentUserId}";
    
    // Get messages
    $stmt = $conn->prepare("
        SELECT 
            m.*,
            u.username as sender_username,
            u.profile_image_url as sender_profile_pic
        FROM messages m
        JOIN users u ON m.sender_id = u.uid
        WHERE m.chat_room_id = ? AND m.is_deleted = FALSE
        ORDER BY m.timestamp DESC
        LIMIT ? OFFSET ?
    ");
    $stmt->bind_param("sii", $chatRoomId, $limit, $offset);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $messages = [];
    while ($row = $result->fetch_assoc()) {
        // Mark message as seen if receiver is viewing
        if ($row['receiver_id'] === $currentUserId && !$row['is_seen']) {
            $updateStmt = $conn->prepare("UPDATE messages SET is_seen = TRUE, seen_at = ? WHERE message_id = ?");
            $seenTime = time() * 1000;
            $updateStmt->bind_param("is", $seenTime, $row['message_id']);
            $updateStmt->execute();
            $row['is_seen'] = true;
            $row['seen_at'] = $seenTime;
        }
        
        $messages[] = [
            'messageId' => $row['message_id'],
            'senderId' => $row['sender_id'],
            'receiverId' => $row['receiver_id'],
            'content' => $row['content'],
            'mediaUrl' => $row['media_url'],
            'mediaType' => $row['media_type'],
            'messageType' => $row['message_type'],
            'timestamp' => intval($row['timestamp']),
            'isEdited' => boolval($row['is_edited']),
            'editedAt' => $row['edited_at'] ? intval($row['edited_at']) : null,
            'isSeen' => boolval($row['is_seen']),
            'seenAt' => $row['seen_at'] ? intval($row['seen_at']) : null,
            'vanishMode' => boolval($row['vanish_mode']),
            'senderUsername' => $row['sender_username'],
            'senderProfilePic' => $row['sender_profile_pic']
        ];
    }
    
    // Check vanish mode status
    $stmt = $conn->prepare("SELECT vanish_mode FROM chat_rooms WHERE chat_room_id = ?");
    $stmt->bind_param("s", $chatRoomId);
    $stmt->execute();
    $chatRoomResult = $stmt->get_result();
    $vanishMode = false;
    if ($chatRoomResult->num_rows > 0) {
        $chatRoom = $chatRoomResult->fetch_assoc();
        $vanishMode = boolval($chatRoom['vanish_mode']);
    }
    
    echo json_encode([
        'success' => true,
        'data' => array_reverse($messages), // Reverse to get oldest first
        'vanishMode' => $vanishMode,
        'chatRoomId' => $chatRoomId
    ]);
    
} catch (Exception $e) {
    error_log("Get messages error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>