<?php
// ============================================
// Get Session User Info API
// Time Management and Pomodoro Tracker
// ============================================

require_once __DIR__ . '/config.php';

setJsonHeaders();

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    sendResponse(false, 'Method not allowed.');
}

$userId = requireAuth();

sendResponse(true, 'Session data retrieved.', [
    'userId'    => $_SESSION['user_id'],
    'userName'  => $_SESSION['user_name'],
    'userEmail' => $_SESSION['user_email']
]);