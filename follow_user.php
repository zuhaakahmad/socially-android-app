<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

require_once 'conn.php';
require_once 'fcm_helper.php'; // ✅ NEW: Include FCM helper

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
    
    if ($currentUserId === $targetUserId) {
        echo json_encode(['success' => false, 'message' => 'Cannot follow yourself']);
        exit;
    }
    
    // ✅ Check if target user exists and get their account type
    $stmt = $conn->prepare("SELECT account_type, username, fcm_token FROM users WHERE uid = ?");
    $stmt->bind_param("s", $targetUserId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'User not found']);
        exit;
    }
    
    $targetUser = $result->fetch_assoc();
    $accountType = $targetUser['account_type'] ?? 'public'; // ✅ Default to public if not set
    $targetUsername = $targetUser['username'];
    $targetFcmToken = $targetUser['fcm_token']; // ✅ NEW: Get FCM token
    
    // Check if already following
    $stmt = $conn->prepare("SELECT id FROM follows WHERE follower_id = ? AND following_id = ?");
    $stmt->bind_param("ss", $currentUserId, $targetUserId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Already following this user']);
        exit;
    }
    
    $conn->begin_transaction();
    
    // ✅ Handle private vs public accounts
    if ($accountType === 'private') {
        // ===================================
        // PRIVATE ACCOUNT - SEND FOLLOW REQUEST
        // ===================================
        $requestId = uniqid('freq_', true);
        $timestamp = time() * 1000;
        
        // Check if request already exists
        $stmt = $conn->prepare("SELECT id, status FROM follow_requests WHERE requester_id = ? AND requested_id = ?");
        $stmt->bind_param("ss", $currentUserId, $targetUserId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $existingRequest = $result->fetch_assoc();
            if ($existingRequest['status'] === 'pending') {
                echo json_encode(['success' => false, 'message' => 'Follow request already sent']);
                $conn->rollback();
                exit;
            }
            
            // Update existing rejected request to pending
            $stmt = $conn->prepare("UPDATE follow_requests SET status = 'pending', updated_at = ? WHERE requester_id = ? AND requested_id = ?");
            $stmt->bind_param("iss", $timestamp, $currentUserId, $targetUserId);
            $stmt->execute();
        } else {
            // Create new follow request
            $stmt = $conn->prepare("INSERT INTO follow_requests (request_id, requester_id, requested_id, status, created_at) VALUES (?, ?, ?, 'pending', ?)");
            $stmt->bind_param("sssi", $requestId, $currentUserId, $targetUserId, $timestamp);
            $stmt->execute();
        }
        
        // Get requester info
        $stmt = $conn->prepare("SELECT username, profile_image_url FROM users WHERE uid = ?");
        $stmt->bind_param("s", $currentUserId);
        $stmt->execute();
        $requesterInfo = $stmt->get_result()->fetch_assoc();
        $requesterUsername = $requesterInfo['username'];
        
        // ✅ Save notification to database
        $notificationId = uniqid('notif_', true);
        $stmt = $conn->prepare("
            INSERT INTO notifications (notification_id, user_id, sender_id, type, title, message, timestamp, is_read) 
            VALUES (?, ?, ?, 'follow_request', ?, ?, ?, FALSE)
        ");
        $title = "New Follow Request";
        $message = "$requesterUsername wants to follow you";
        $stmt->bind_param("sssssi", $notificationId, $targetUserId, $currentUserId, $title, $message, $timestamp);
        $stmt->execute();
        
        // ✅ NEW: Send FCM push notification
        if (!empty($targetFcmToken)) {
            $fcmData = [
                'type' => 'follow_request',
                'senderId' => $currentUserId,
                'senderName' => $requesterUsername,
                'notificationId' => $notificationId
            ];
            
            sendFCMNotification($targetFcmToken, $title, $message, $fcmData);
            error_log("✅ FCM notification sent for follow request to $targetUserId");
        } else {
            error_log("⚠️ No FCM token for user $targetUserId");
        }
        
        $conn->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'Follow request sent',
            'data' => [
                'requestId' => $requestId,
                'status' => 'pending'
            ]
        ]);
        
    } else {
        // ===================================
        // PUBLIC ACCOUNT - FOLLOW IMMEDIATELY
        // ===================================
        
        // Create follow relationship
        $stmt = $conn->prepare("INSERT INTO follows (follower_id, following_id) VALUES (?, ?)");
        $stmt->bind_param("ss", $currentUserId, $targetUserId);
        $stmt->execute();
        
        // ✅ Update follower/following counts
        $stmt = $conn->prepare("UPDATE users SET following_count = following_count + 1 WHERE uid = ?");
        $stmt->bind_param("s", $currentUserId);
        $stmt->execute();
        
        $stmt = $conn->prepare("UPDATE users SET followers_count = followers_count + 1 WHERE uid = ?");
        $stmt->bind_param("s", $targetUserId);
        $stmt->execute();
        
        // Get follower info
        $stmt = $conn->prepare("SELECT username, profile_image_url FROM users WHERE uid = ?");
        $stmt->bind_param("s", $currentUserId);
        $stmt->execute();
        $followerInfo = $stmt->get_result()->fetch_assoc();
        $followerUsername = $followerInfo['username'];
        
        // ✅ Save notification to database
        $notificationId = uniqid('notif_', true);
        $timestamp = time() * 1000;
        $stmt = $conn->prepare("
            INSERT INTO notifications (notification_id, user_id, sender_id, type, title, message, timestamp, is_read) 
            VALUES (?, ?, ?, 'follow', ?, ?, ?, FALSE)
        ");
        $title = "New Follower";
        $message = "$followerUsername started following you";
        $stmt->bind_param("sssssi", $notificationId, $targetUserId, $currentUserId, $title, $message, $timestamp);
        $stmt->execute();
        
        // ✅ NEW: Send FCM push notification
        if (!empty($targetFcmToken)) {
            $fcmData = [
                'type' => 'follow',
                'senderId' => $currentUserId,
                'senderName' => $followerUsername,
                'notificationId' => $notificationId
            ];
            
            sendFCMNotification($targetFcmToken, $title, $message, $fcmData);
            error_log("✅ FCM notification sent for follow to $targetUserId");
        } else {
            error_log("⚠️ No FCM token for user $targetUserId");
        }
        
        $conn->commit();
        
        echo json_encode([
            'success' => true,
            'message' => 'Now following ' . $targetUsername,
            'data' => [
                'status' => 'following'
            ]
        ]);
    }
    
} catch (Exception $e) {
    $conn->rollback();
    error_log("Follow user error: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

$conn->close();
?>