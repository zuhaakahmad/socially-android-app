<?php
// ✅ Prevent any output before JSON
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_error.log');

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once 'conn.php';
require_once 'fcm_helper.php';

// Get raw POST data
$json = file_get_contents('php://input');
error_log("=== SEND MESSAGE ===");
error_log("Raw input: " . substr($json, 0, 200));

$data = json_decode($json, true);

if ($data === null) {
    error_log("JSON decode failed: " . json_last_error_msg());
    echo json_encode(['success' => false, 'message' => 'Invalid JSON']);
    exit;
}

// Extract parameters
$sessionToken = $data['sessionToken'] ?? '';
$receiverId = $data['receiverId'] ?? '';
$content = $data['content'] ?? '';
$mediaBase64 = $data['mediaBase64'] ?? '';
$vanishMode = $data['vanishMode'] ?? false;

error_log("sessionToken: " . (!empty($sessionToken) ? "EXISTS" : "EMPTY"));
error_log("receiverId: $receiverId");
error_log("content: " . (!empty($content) ? "EXISTS" : "EMPTY"));
error_log("media: " . (!empty($mediaBase64) ? "EXISTS" : "EMPTY"));
error_log("vanishMode: " . ($vanishMode ? 'true' : 'false'));

// Validate
if (empty($sessionToken)) {
    echo json_encode(['success' => false, 'message' => 'Session token required']);
    exit;
}

if (empty($receiverId)) {
    echo json_encode(['success' => false, 'message' => 'Receiver ID required']);
    exit;
}

if (empty($content) && empty($mediaBase64)) {
    echo json_encode(['success' => false, 'message' => 'Message content or media required']);
    exit;
}

try {
    // Verify session
    $stmt = $conn->prepare("SELECT user_id FROM sessions WHERE session_token = ? AND is_active = TRUE AND expires_at > ?");
    if (!$stmt) {
        throw new Exception("Prepare failed: " . $conn->error);
    }
    
    $currentTime = time() * 1000;
    $stmt->bind_param("si", $sessionToken, $currentTime);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        error_log("Session verification failed");
        echo json_encode(['success' => false, 'message' => 'Invalid or expired session']);
        exit;
    }
    
    $session = $result->fetch_assoc();
    $currentUserId = $session['user_id'];
    
    error_log("✅ Session verified for user: $currentUserId");
    
    // Generate chat room ID
    $chatRoomId = ($currentUserId < $receiverId) 
        ? "${currentUserId}_${receiverId}" 
        : "${receiverId}_${currentUserId}";
    
    error_log("Chat room ID: $chatRoomId");
    
    // ✅ FIXED: Create/update chat room with proper timestamps
    $timestamp = time() * 1000;
    $user1 = ($currentUserId < $receiverId) ? $currentUserId : $receiverId;
    $user2 = ($currentUserId < $receiverId) ? $receiverId : $currentUserId;
    $vanishModeInt = $vanishMode ? 1 : 0;
    
    // Prepare last message preview
    $lastMessagePreview = !empty($content) ? substr($content, 0, 100) : "📷 Photo";
    
    // Check if chat_rooms table exists
    $tableCheck = $conn->query("SHOW TABLES LIKE 'chat_rooms'");
    if ($tableCheck && $tableCheck->num_rows > 0) {
        $stmt = $conn->prepare("
            INSERT INTO chat_rooms (
                chat_room_id, 
                user1_id, 
                user2_id, 
                vanish_mode, 
                last_message, 
                last_message_time, 
                created_at, 
                updated_at
            )
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE 
                vanish_mode = VALUES(vanish_mode),
                last_message = VALUES(last_message),
                last_message_time = VALUES(last_message_time),
                updated_at = VALUES(updated_at)
        ");
        
        if (!$stmt) {
            throw new Exception("Prepare chat_rooms failed: " . $conn->error);
        }
        
        $stmt->bind_param(
            "sssisiii", 
            $chatRoomId, 
            $user1, 
            $user2, 
            $vanishModeInt, 
            $lastMessagePreview, 
            $timestamp, 
            $timestamp, 
            $timestamp
        );
        
        if (!$stmt->execute()) {
            error_log("⚠️ Warning: Failed to update chat_rooms: " . $stmt->error);
        } else {
            error_log("✅ Chat room updated: $chatRoomId");
        }
    }
    
    // Insert message
    $messageId = uniqid('msg_', true);
    $isEdited = 0;
    $isRead = 0;
    
    $stmt = $conn->prepare("
        INSERT INTO messages 
        (message_id, chat_room_id, sender_id, receiver_id, content, media_url, timestamp, is_edited, is_read, vanish_mode)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    
    if (!$stmt) {
        throw new Exception("Prepare message insert failed: " . $conn->error);
    }
    
    $stmt->bind_param(
        "ssssssiiii", 
        $messageId, 
        $chatRoomId, 
        $currentUserId, 
        $receiverId, 
        $content, 
        $mediaBase64, 
        $timestamp, 
        $isEdited, 
        $isRead, 
        $vanishModeInt
    );
    
    if (!$stmt->execute()) {
        throw new Exception("Message insert failed: " . $stmt->error);
    }
    
    error_log("✅ Message saved: $messageId");
    
    // Get sender info
    $stmt = $conn->prepare("SELECT username FROM users WHERE uid = ?");
    $stmt->bind_param("s", $currentUserId);
    $stmt->execute();
    $senderInfo = $stmt->get_result()->fetch_assoc();
    $senderName = $senderInfo['username'] ?? 'Someone';
    
    // Prepare notification
    $notificationTitle = $senderName;
    $notificationBody = !empty($content) ? substr($content, 0, 100) : "📷 Photo";
    
    error_log("Sending notification to $receiverId");
    
    // ✅ Send FCM notification
    $notificationSent = false;
    if (function_exists('sendNotificationToUser')) {
        $additionalData = [
            'chatRoomId' => $chatRoomId,
            'messageId' => $messageId
        ];
        
        $notificationSent = sendNotificationToUser(
            $conn,
            $receiverId,
            $currentUserId,
            'message',
            $notificationTitle,
            $notificationBody,
            $additionalData
        );
    }
    
    // Return success
    echo json_encode([
        'success' => true,
        'message' => 'Message sent successfully',
        'data' => [
            'messageId' => $messageId,
            'chatRoomId' => $chatRoomId,
            'timestamp' => $timestamp,
            'notificationSent' => $notificationSent
        ]
    ]);
    
} catch (Exception $e) {
    error_log("❌ Send message error: " . $e->getMessage());
    echo json_encode([
        'success' => false, 
        'message' => 'Server error: ' . $e->getMessage()
    ]);
}

$conn->close();
?>