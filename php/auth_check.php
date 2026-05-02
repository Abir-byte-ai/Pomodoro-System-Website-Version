<?php
// ============================================
// Authentication Check
// Time Management and Pomodoro Tracker
// ============================================

require_once __DIR__ . '/config.php';
startSession();

// If user is not logged in, redirect to login page
if (!isset($_SESSION['user_id'])) {
    header('Location: /login.html');
    exit();
}

// Make session user data available
$sessionUserId    = $_SESSION['user_id'];
$sessionUserName  = $_SESSION['user_name']  ?? 'User';
$sessionUserEmail = $_SESSION['user_email'] ?? '';