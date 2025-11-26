<?php
require_once 'config.php';

$response = ['success' => false, 'message' => ''];

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception('Invalid request method');
    }

    $input = json_decode(file_get_contents('php://input'), true);
    
    if (empty($input['sessionToken'])) {
        throw new Exception('Session token is required');
    }

    $sessionToken = $input['sessionToken'];

    $conn = getDBConnection();
    if (!$conn) {
        throw new Exception('Database connection failed');
    }

    // Get user ID from session
    $stmt = $conn->prepare("SELECT user_id FROM sessions WHERE session_token = ?");
    $stmt->bind_param('s', $sessionToken);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        throw new Exception('Invalid session');
    }

    $userId = $result->fetch_assoc()['user_id'];
    $stmt->close();

    // Update user to offline
    $timestamp = round(microtime(true) * 1000);
    $stmt = $conn->prepare("
        UPDATE users 
        SET is_online = FALSE, last_seen = ?
        WHERE uid = ?
    ");
    $stmt->bind_param('is', $timestamp, $userId);
    $stmt->execute();
    $stmt->close();

    // Delete session
    $stmt = $conn->prepare("DELETE FROM sessions WHERE session_token = ?");
    $stmt->bind_param('s', $sessionToken);
    $stmt->execute();
    $stmt->close();

    $conn->close();

    $response = [
        'success' => true,
        'message' => 'Logged out successfully'
    ];

} catch (Exception $e) {
    error_log("Logout error: " . $e->getMessage());
    $response = [
        'success' => false,
        'message' => $e->getMessage()
    ];
}

echo json_encode($response);
?>