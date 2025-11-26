<?php
// Include connection file
require_once 'conn.php';

// Set headers AFTER including conn.php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization');

// Handle OPTIONS request
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

ini_set('display_errors', 1);
error_reporting(E_ALL);

$response = ['success' => false, 'message' => '', 'data' => null];

try {
    // Only allow POST requests
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    // Get input data
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('Invalid JSON input');
    }

    // Validate required fields
    $required = ['username', 'email', 'password', 'firstName', 'lastName'];
    foreach ($required as $field) {
        if (empty($input[$field])) {
            throw new Exception("Field '$field' is required");
        }
    }

    // Sanitize inputs
    $username = trim($input['username']);
    $email = trim($input['email']);
    $password = $input['password'];
    $firstName = trim($input['firstName']);
    $lastName = trim($input['lastName']);
    $profileImageBase64 = $input['profileImageBase64'] ?? '';
    $fcmToken = $input['fcmToken'] ?? '';

    // Validate email format
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        throw new Exception('Invalid email format');
    }

    // Validate password strength
    if (strlen($password) < 6) {
        throw new Exception('Password must be at least 6 characters');
    }

    // Validate username (alphanumeric and underscore only)
    if (!preg_match('/^[a-zA-Z0-9_]{3,30}$/', $username)) {
        throw new Exception('Username must be 3-30 characters (letters, numbers, underscore only)');
    }

    // Check if $conn exists
    if (!isset($conn) || !$conn) {
        throw new Exception('Database connection not available');
    }

    // Check if email already exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE email = ?");
    if (!$stmt) {
        throw new Exception('Database prepare error: ' . $conn->error);
    }
    $stmt->bind_param('s', $email);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        throw new Exception('Email already registered');
    }
    $stmt->close();

    // Check if username already exists
    $stmt = $conn->prepare("SELECT id FROM users WHERE username = ?");
    if (!$stmt) {
        throw new Exception('Database prepare error: ' . $conn->error);
    }
    $stmt->bind_param('s', $username);
    $stmt->execute();
    if ($stmt->get_result()->num_rows > 0) {
        throw new Exception('Username already taken');
    }
    $stmt->close();

    // Generate unique user ID
    $uid = uniqid('user_', true);
    
    // Hash password
    $passwordHash = password_hash($password, PASSWORD_BCRYPT);
    
    // Full name
    $fullName = "$firstName $lastName";
    
    // Current timestamp
    $timestamp = round(microtime(true) * 1000);

    // Insert user
    $stmt = $conn->prepare("
        INSERT INTO users (
            uid, username, email, password_hash, first_name, last_name, 
            full_name, profile_image_url, fcm_token, created_at, last_active, is_online
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, TRUE)
    ");
    
    if (!$stmt) {
        throw new Exception('Database prepare error: ' . $conn->error);
    }

    $stmt->bind_param(
        'sssssssssii',
        $uid,
        $username,
        $email,
        $passwordHash,
        $firstName,
        $lastName,
        $fullName,
        $profileImageBase64,
        $fcmToken,
        $timestamp,
        $timestamp
    );

    if (!$stmt->execute()) {
        throw new Exception('Failed to create account: ' . $stmt->error);
    }
    $stmt->close();

    // Generate session token
    $sessionToken = bin2hex(random_bytes(32));
    $expiresAt = $timestamp + (30 * 24 * 60 * 60 * 1000); // 30 days

    // Create session
    $stmt = $conn->prepare("
        INSERT INTO sessions (user_id, session_token, created_at, expires_at)
        VALUES (?, ?, ?, ?)
    ");
    
    if (!$stmt) {
        throw new Exception('Database prepare error: ' . $conn->error);
    }

    $stmt->bind_param('ssii', $uid, $sessionToken, $timestamp, $expiresAt);
    $stmt->execute();
    $stmt->close();

    // Prepare user data to return
    $userData = [
        'uid' => $uid,
        'username' => $username,
        'email' => $email,
        'firstName' => $firstName,
        'lastName' => $lastName,
        'fullName' => $fullName,
        'profileImageUrl' => $profileImageBase64,
        'fcmToken' => $fcmToken,
        'createdAt' => $timestamp
    ];

    $response = [
        'success' => true,
        'message' => 'Account created successfully',
        'data' => [
            'user' => $userData,
            'sessionToken' => $sessionToken,
            'expiresAt' => $expiresAt
        ]
    ];

} catch (Exception $e) {
    error_log("Signup error: " . $e->getMessage());
    $response = [
        'success' => false,
        'message' => $e->getMessage(),
        'data' => null
    ];
}

echo json_encode($response);
?>