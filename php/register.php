<?php
// ============================================
// Register API
// Time Management and Pomodoro Tracker
// POST: name, email, password
// ============================================

require_once __DIR__ . '/config.php';

setJsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    sendResponse(false, 'Method not allowed. Use POST.');
}

$input = json_decode(file_get_contents('php://input'), true);
if (!$input) {
    $input = $_POST;
}

$name     = trim($input['name']     ?? '');
$email    = trim($input['email']    ?? '');
$password = $input['password'] ?? '';

if (empty($name) || empty($email) || empty($password)) {
    sendResponse(false, 'All fields are required.');
}

if (strlen($name) < 2) {
    sendResponse(false, 'Name must be at least 2 characters.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendResponse(false, 'Please enter a valid email address.');
}

if (strlen($password) < 6) {
    sendResponse(false, 'Password must be at least 6 characters.');
}

$conn = getConnection();

$checkStmt = $conn->prepare('SELECT userID FROM `user` WHERE email = ?');
$checkStmt->bind_param('s', $email);
$checkStmt->execute();
$checkStmt->store_result();

if ($checkStmt->num_rows > 0) {
    $checkStmt->close();
    $conn->close();
    sendResponse(false, 'This email is already registered. Please use a different email or login.');
}

$checkStmt->close();

$passwordHash = password_hash($password, PASSWORD_BCRYPT);

$insertStmt = $conn->prepare('INSERT INTO `user` (name, email, passwordHash) VALUES (?, ?, ?)');
$insertStmt->bind_param('sss', $name, $email, $passwordHash);

if ($insertStmt->execute()) {
    $insertStmt->close();
    $conn->close();

    // Store name in session so send_otp.php can address the email correctly
    // startSession();
    // $_SESSION['pending_name']  = $name;
    //$_SESSION['pending_email'] = $email;

    //sendResponse(true, 'Account created! Please check your email for a verification code.', [
    //    'requiresVerification' => true,
    //    'email' => $email
    //]); (below is the alternate version)

    $newUserId = $conn->insert_id;
    sendResponse(true, 'Account created successfully! Redirecting to login...', [
        'userId' => $newUserId
    ]);

} else {
    $insertStmt->close();
    $conn->close();
    sendResponse(false, 'Registration failed. Please try again.');
}