<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_error.log');

require_once 'conn.php';

$data = json_decode(file_get_contents('php://input'), true);

error_log("=== UPDATE PROFILE ===");

if (!$data) {
    echo json_encode(['success' => false, 'message' => 'Invalid JSON']);
    exit;
}

$sessionToken = $data['sessionToken'] ?? '';
$fullName = $data['fullName'] ?? null;
$username = $data['username'] ?? null;
$bio = $data['bio'] ?? null;
$website = $data['website'] ?? null;
$phone = $data['phone'] ?? null;
$gender = $data['gender'] ?? null;
$profileImageBase64 = $data['profileImageBase64'] ?? null;
$fcmToken = $data['fcmToken'] ?? null; // ✅ NEW: Get FCM token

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
    
    $userId = $result->fetch_assoc()['user_id'];
    error_log("✅ Session verified for user: $userId");
    
    // Check if username is already taken (if updating username)
    if ($username !== null) {
        $stmt = $conn->prepare("SELECT uid FROM users WHERE username = ? AND uid != ?");
        $stmt->bind_param("ss", $username, $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Username already taken']);
            exit;
        }
    }
    
    // Build dynamic UPDATE query
    $updates = [];
    $types = '';
    $params = [];
    
    if ($fullName !== null) {
        $updates[] = "full_name = ?";
        $types .= 's';
        $params[] = $fullName;
        error_log("Updating full_name: $fullName");
    }
    
    if ($username !== null) {
        $updates[] = "username = ?";
        $types .= 's';
        $params[] = $username;
        error_log("Updating username: $username");
    }
    
    if ($bio !== null) {
        $updates[] = "bio = ?";
        $types .= 's';
        $params[] = $bio;
        error_log("Updating bio: " . substr($bio, 0, 50));
    }
    
    if ($website !== null) {
        $updates[] = "website = ?";
        $types .= 's';
        $params[] = $website;
        error_log("Updating website: $website");
    }
    
    if ($phone !== null) {
        $updates[] = "phone = ?";
        $types .= 's';
        $params[] = $phone;
        error_log("Updating phone: $phone");
    }
    
    if ($gender !== null) {
        $updates[] = "gender = ?";
        $types .= 's';
        $params[] = $gender;
        error_log("Updating gender: $gender");
    }
    
    if ($profileImageBase64 !== null) {
        $updates[] = "profile_image_url = ?";
        $types .= 's';
        $params[] = $profileImageBase64;
        error_log("Updating profile image (length: " . strlen($profileImageBase64) . ")");
    }
    
    // ✅ NEW: Add FCM token update
    if ($fcmToken !== null) {
        $updates[] = "fcm_token = ?";
        $types .= 's';
        $params[] = $fcmToken;
        error_log("Updating FCM token (first 20 chars): " . substr($fcmToken, 0, 20));
    }
    
    // Always update timestamp
    $updates[] = "updated_at = ?";
    $types .= 'i';
    $updatedAt = time() * 1000;
    $params[] = $updatedAt;
    
    if (empty($updates)) {
        echo json_encode(['success' => false, 'message' => 'No fields to update']);
        exit;
    }
    
    // Add user ID for WHERE clause
    $types .= 's';
    $params[] = $userId;
    
    // Execute update
    $updateQuery = "UPDATE users SET " . implode(", ", $updates) . " WHERE uid = ?";
    $stmt = $conn->prepare($updateQuery);
    
    if (!$stmt) {
        throw new Exception("Failed to prepare update statement: " . $conn->error);
    }
    
    $stmt->bind_param($types, ...$params);
    
    if (!$stmt->execute()) {
        throw new Exception("Failed to update profile: " . $stmt->error);
    }
    
    error_log("✅ Profile updated for user: $userId");
    
    // Fetch updated user data
    $stmt = $conn->prepare("
        SELECT uid, username, email, full_name, bio, website, phone, gender, 
               profile_image_url, fcm_token, posts_count, followers_count, following_count, 
               created_at, updated_at
        FROM users 
        WHERE uid = ?
    ");
    $stmt->bind_param("s", $userId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows === 0) {
        throw new Exception("Failed to fetch updated profile");
    }
    
    $userData = $result->fetch_assoc();
    
    // Return updated user data
    echo json_encode([
        'success' => true,
        'message' => 'Profile updated successfully',
        'data' => [
            'user' => [
                'uid' => $userData['uid'],
                'username' => $userData['username'],
                'email' => $userData['email'],
                'fullName' => $userData['full_name'],
                'bio' => $userData['bio'],
                'website' => $userData['website'],
                'phone' => $userData['phone'],
                'gender' => $userData['gender'],
                'profileImageUrl' => $userData['profile_image_url'],
                'fcmToken' => $userData['fcm_token'],
                'postsCount' => (int)$userData['posts_count'],
                'followersCount' => (int)$userData['followers_count'],
                'followingCount' => (int)$userData['following_count'],
                'createdAt' => (int)$userData['created_at'],
                'updatedAt' => (int)$userData['updated_at']
            ]
        ]
    ]);
    
} catch (Exception $e) {
    error_log("❌ Update profile error: " . $e->getMessage());
    error_log("❌ Stack trace: " . $e->getTraceAsString());
    
    echo json_encode([
        'success' => false,
        'message' => $e->getMessage()
    ]);
}

$conn->close();
?>