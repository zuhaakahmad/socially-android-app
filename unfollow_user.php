<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'conn.php';

$data = json_decode(file_get_contents('php://input'), true);

$sessionToken = $data['sessionToken'] ?? '';
$targetUserId = $data['targetUserId'] ?? '';

if (empty($sessionToken) || empty($targetUserId)) {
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
    $currentUserId = $session['user_id'];
    
    $conn->begin_transaction();
    
    // ✅ Delete follow relationship
    $stmt = $conn->prepare("DELETE FROM follows WHERE follower_id = ? AND following_id = ?");
    $stmt->bind_param("ss", $currentUserId, $targetUserId);
    $stmt->execute();
    
    if ($stmt->affected_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Not following this user']);
        $conn->rollback();
        exit;
    }
    
    // ✅ Update counts
    $stmt = $conn->prepare("UPDATE users SET following_count = GREATEST(following_count - 1, 0) WHERE uid = ?");
    $stmt->bind_param("s", $currentUserId);
    $stmt->execute();
    
    $stmt = $conn->prepare("UPDATE users SET followers_count = GREATEST(followers_count - 1, 0) WHERE uid = ?");
    $stmt->bind_param("s", $targetUserId);
    $stmt->execute();
    
    $conn->commit();
    
    echo json_encode([
        'success' => true,
        'message' => 'Unfollowed successfully'
    ]);
    
} catch (Exception $e) {
    $conn->rollback();
    error_log("Unfollow user error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>