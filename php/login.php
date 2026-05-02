<?php
// ============================================
// Login API
// Time Management and Pomodoro Tracker
// POST: email, password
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

$email    = trim($input['email']    ?? '');
$password = $input['password'] ?? '';

if (empty($email) || empty($password)) {
    sendResponse(false, 'Email and password are required.');
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    sendResponse(false, 'Please enter a valid email address.');
}

$conn = getConnection();

//$stmt = $conn->prepare('SELECT userID, name, email, passwordHash, emailVerified FROM `user` WHERE email = ?');
//(part above is deactivated to email linking issue)
$stmt = $conn->prepare('SELECT userID, name, email, passwordHash FROM `user` WHERE email = ?');
$stmt->bind_param('s', $email);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $stmt->close();
    $conn->close();
    sendResponse(false, 'Invalid email or password.');
}

$user = $result->fetch_assoc();
$stmt->close();
$conn->close();

if (!password_verify($password, $user['passwordHash'])) {
    sendResponse(false, 'Invalid email or password.');
}

// Block login if email not verified
//if (!$user['emailVerified']) {
//    sendResponse(false, 'Please verify your email address before logging in. Check your inbox for the verification code.', [
//        'requiresVerification' => true,
//        'email' => $email
//    ]);
//} (email related, deactivated)

startSession();

$_SESSION['user_id']    = $user['userID'];
$_SESSION['user_name']  = $user['name'];
$_SESSION['user_email'] = $user['email'];
$_SESSION['logged_in']  = true;

session_regenerate_id(true);

sendResponse(true, 'Login successful!', [
    'userId'    => $user['userID'],
    'userName'  => $user['name'],
    'userEmail' => $user['email']
]);
