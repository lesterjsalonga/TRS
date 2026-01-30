<?php
// Session management utility file
session_start();

// Function to check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['username']);
}

// Function to require login
function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: index.php');
        exit();
    }
}

// Function to check access level
function hasAccessLevel($requiredLevel) {
    if (!isLoggedIn()) {
        return false;
    }
    return $_SESSION['access_level'] >= $requiredLevel;
}

// Function to require specific access level
function requireAccessLevel($requiredLevel) {
    requireLogin();
    if (!hasAccessLevel($requiredLevel)) {
        header('Location: unauthorized.php');
        exit();
    }
}

// Function to get user role name
function getUserRoleName() {
    if (!isLoggedIn()) {
        return 'Guest';
    }
    return $_SESSION['role'];
}

// Function to logout user
function logout() {
    session_destroy();
    header('Location: index.php');
    exit();
}

// Handle logout request
if (isset($_GET['logout'])) {
    logout();
}

// Function to get session info
function getSessionInfo() {
    if (!isLoggedIn()) {
        return null;
    }
    
    return [
        'user_id' => $_SESSION['user_id'],
        'username' => $_SESSION['username'],
        'access_level' => $_SESSION['access_level'],
        'role' => $_SESSION['role'],
        'department' => $_SESSION['department'],
        'login_time' => $_SESSION['login_time']
    ];
}
?>