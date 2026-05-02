<?php
// ============================================
// Database Configuration
// Time Management and Pomodoro Tracker
// AwardSpace Compatible
// ============================================

define('DB_HOST', 'mysql.awardspace.net');  // AwardSpace MySQL host
define('DB_USER', 'YOUR_DB_USERNAME');       // e.g. 1234567_pomodoro
define('DB_PASS', 'YOUR_DB_PASSWORD');
define('DB_NAME', 'YOUR_DB_NAME');           // e.g. 1234567_pomodoro

// Create database connection
function getConnection() {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);

    if ($conn->connect_error) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => 'Database connection failed.'
        ]);
        exit();
    }

    $conn->set_charset('utf8mb4');
    return $conn;
}

// Set JSON response headers
function setJsonHeaders() {
    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
}

// Send JSON response
function sendResponse($success, $message, $data = null) {
    $response = [
        'success' => $success,
        'message' => $message
    ];
    if ($data !== null) {
        $response['data'] = $data;
    }
    echo json_encode($response);
    exit();
}

// Start session safely — AwardSpace compatible settings
function startSession() {
    if (session_status() === PHP_SESSION_NONE) {
        // AwardSpace uses shared hosting; these settings improve session reliability
        ini_set('session.cookie_httponly', 1);
        ini_set('session.use_strict_mode', 1);
        ini_set('session.cookie_samesite', 'Lax');
        session_start();
    }
}

// Get logged in user ID
function getLoggedInUserId() {
    startSession();
    return $_SESSION['user_id'] ?? null;
}

// Check if user is logged in (for API calls)
function requireAuth() {
    startSession();
    if (!isset($_SESSION['user_id'])) {
        http_response_code(401);
        sendResponse(false, 'Unauthorized. Please log in.');
    }
    return $_SESSION['user_id'];
}
