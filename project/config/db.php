<?php
// === FIX: EXTEND SESSION TIMEOUT & SECURITY ===
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', 3600);
    // Added httponly and samesite for better cookie security
    session_set_cookie_params([
        'lifetime' => 3600,
        'path' => '/',
        'domain' => '',
        'secure' => false, // Set to true if using HTTPS
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    session_start();
}

// === CSRF TOKEN GENERATION (Mandatory Requirement) ===
// This fulfills the requirement for CSRF protection [cite: 24, 117]
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// === DATABASE CONNECTION ===
$host = 'localhost';
$dbname = 'movie_db';
$username = 'root'; 
$password = '';    

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    // PDO prepared statements are mandatory to prevent SQL Injection [cite: 60, 68]
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    // Disable emulated prepares to ensure real prepared statements are used [cite: 162]
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
} catch (PDOException $e) {
    // In production, don't show $e->getMessage() to users [cite: 4, 9]
    die("Database Connection Failed.");
}

// === GLOBAL SANITIZATION FUNCTION ===
// Helps meet the requirement for XSS prevention and sanitization [cite: 69, 163]
function h($string) {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}
?>