<?php
require_once 'config.php';

ini_set('display_errors', 1);
error_reporting(E_ALL);

$response = ['success' => false, 'message' => '', 'data' => null];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('Invalid JSON input');
    }

    // Validate required fields
    if (empty($input['email']) || empty($input['password'])) {
        throw new Exception('Email and password are required');
    }

    $email = trim($input['email']);
    $password = $input['password'];
    $fcmToken = $input['fcmToken'] ?? '';

    // Validate email format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Invalid email format');
    }

    $conn = getDBConnection();
    if (!$conn) {
        throw new Exception('Database connection failed');
    }

    // Get user by email
    $stmt = $conn->prepare("
        SELECT 
            uid, username, email, password_hash, first_name, last_name, 
            full_name, bio, website, user_type, profile_image_url, 
            posts_count, followers_count, following_count, created_at
        FROM users 
        WHERE email = ?
    ");
    $stmt->bind_param('s', $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception('Invalid email or password');
    }

    $user = $result->fetch_assoc();
    $stmt->close();

    // Verify password
    if (!password_verify($password, $user['password_hash'])) {
        throw new Exception('Invalid email or password');
    }

    // Update user status
    $timestamp = round(microtime(true) * 1000);
    $stmt = $conn->prepare("
        UPDATE users 
        SET is_online = TRUE, last_active = ?, fcm_token = ?
        WHERE uid = ?
    ");
    $stmt->bind_param('iss', $timestamp, $fcmToken, $user['uid']);
    $stmt->execute();
    $stmt->close();

    // Generate new session token
    $sessionToken = bin2hex(random_bytes(32));
    $expiresAt = $timestamp + (30 * 24 * 60 * 60 * 1000); // 30 days

    // Create session
    $stmt = $conn->prepare("
        INSERT INTO sessions (user_id, session_token, created_at, expires_at)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->bind_param('ssii', $user['uid'], $sessionToken, $timestamp, $expiresAt);
    $stmt->execute();
    $stmt->close();

    $conn->close();

    // Remove password hash from response
    unset($user['password_hash']);

    $response = [
        'success' => true,
        'message' => 'Login successful',
        'data' => [
            'user' => $user,
            'sessionToken' => $sessionToken,
            'expiresAt' => $expiresAt
        ]
    ];

} catch (Exception $e) {
    error_log("Login error: " . $e->getMessage());
    $response = [
        'success' => false,
        'message' => $e->getMessage(),
        'data' => null
    ];
}

echo json_encode($response);
?>