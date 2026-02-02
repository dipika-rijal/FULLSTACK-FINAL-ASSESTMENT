<?php
// Fix: Only start session if one isn't already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Helper: Ensure user is logged in
function require_login() {
    if (!isset($_SESSION['user_id'])) {
        header("Location: ../public/login.php");
        exit;
    }
}

// Helper: Ensure user is Admin (Renamed to match your other files)
function checkAdmin() {
    require_login();
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        die("ACCESS DENIED: Admins only.");
    }
}
?>