<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'conn.php';

$sessionToken = $_GET['sessionToken'] ?? '';

if (empty($sessionToken)) {
    echo json_encode(['success' => false, 'message' => 'Missing session token']);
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
    
    // Get all conversations for this user
    $stmt = $conn->prepare("
        SELECT 
            c.chat_room_id,
            c.user1_id,
            c.user2_id,
            c.last_message,
            c.last_message_time,
            c.updated_at,
            CASE 
                WHEN c.user1_id = ? THEN c.user2_id
                ELSE c.user1_id
            END as other_user_id
        FROM chat_rooms c
        WHERE c.user1_id = ? OR c.user2_id = ?
        ORDER BY c.last_message_time DESC
    ");
    $stmt->bind_param("sss", $currentUserId, $currentUserId, $currentUserId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $conversations = [];
    
    while ($row = $result->fetch_assoc()) {
        $otherUserId = $row['other_user_id'];
        
        // Get other user's details
        $userStmt = $conn->prepare("
            SELECT username, profile_image_url, is_online, last_seen 
            FROM users 
            WHERE uid = ?
        ");
        $userStmt->bind_param("s", $otherUserId);
        $userStmt->execute();
        $userResult = $userStmt->get_result();
        
        if ($userResult->num_rows > 0) {
            $user = $userResult->fetch_assoc();
            
            // ✅ FIXED: Count unread messages using correct column name
            $unreadStmt = $conn->prepare("
                SELECT COUNT(*) as unread_count 
                FROM messages 
                WHERE chat_room_id = ? 
                AND receiver_id = ? 
                AND is_read = FALSE
                AND is_deleted = FALSE
            ");
            $unreadStmt->bind_param("ss", $row['chat_room_id'], $currentUserId);
            $unreadStmt->execute();
            $unreadResult = $unreadStmt->get_result();
            $unreadData = $unreadResult->fetch_assoc();
            
            // ✅ Check if user is actually online (last seen within 60 seconds)
            $currentTime = time() * 1000;
            $isOnline = $user['is_online'] && ($currentTime - intval($user['last_seen'])) < 60000;
            
            $conversations[] = [
                'userId' => $otherUserId,
                'username' => $user['username'],
                'profileImageUrl' => $user['profile_image_url'] ?? '',
                'lastMessage' => $row['last_message'] ?? '',
                'timestamp' => intval($row['last_message_time']),
                'unreadCount' => intval($unreadData['unread_count']),
                'isOnline' => $isOnline,
                'lastSeen' => intval($user['last_seen'])
            ];
        }
    }
    
    echo json_encode([
        'success' => true,
        'data' => $conversations
    ]);
    
} catch (Exception $e) {
    error_log("Get conversations error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>