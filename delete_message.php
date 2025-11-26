<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'conn.php';

$data = json_decode(file_get_contents('php://input'), true);

$sessionToken = $data['sessionToken'] ?? '';
$messageId = $data['messageId'] ?? '';

if (empty($sessionToken) || empty($messageId)) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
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
    $userId = $session['user_id'];
    
    // Get message details
    $stmt = $conn->prepare("SELECT sender_id, timestamp FROM messages WHERE message_id = ? AND is_deleted = FALSE");
    $stmt->bind_param("s", $messageId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Message not found']);
        exit;
    }
    
    $message = $result->fetch_assoc();
    
    // Check if user is sender
    if ($message['sender_id'] !== $userId) {
        echo json_encode(['success' => false, 'message' => 'You can only delete your own messages']);
        exit;
    }
    
    // Check if within 5 minutes
    $fiveMinutes = 5 * 60 * 1000;
    if ((time() * 1000) - $message['timestamp'] > $fiveMinutes) {
        echo json_encode(['success' => false, 'message' => 'Cannot delete message after 5 minutes']);
        exit;
    }
    
    // Soft delete message
    $deletedAt = time() * 1000;
    $stmt = $conn->prepare("UPDATE messages SET is_deleted = TRUE, deleted_at = ? WHERE message_id = ?");
    $stmt->bind_param("is", $deletedAt, $messageId);
    
    if ($stmt->execute()) {
        echo json_encode([
            'success' => true,
            'message' => 'Message deleted successfully',
            'data' => [
                'messageId' => $messageId,
                'deletedAt' => $deletedAt
            ]
        ]);
    } else {
        throw new Exception('Failed to delete message');
    }
    
} catch (Exception $e) {
    error_log("Delete message error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>