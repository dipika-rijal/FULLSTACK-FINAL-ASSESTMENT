<?php
// === XSS PREVENTION HELPER ===
// Wrapped in check to prevent "Fatal error: Cannot redeclare h()" 
if (!function_exists('h')) {
    /**
     * Fulfills Mandatory Requirement: XSS Prevention [cite: 23, 69, 116]
     * Escapes all output using htmlspecialchars()
     */
    function h($text) {
        return htmlspecialchars($text ?? '', ENT_QUOTES, 'UTF-8');
    }
}

// === CSRF PROTECTION HELPER ===
/**
 * Fulfills Mandatory Requirement: CSRF Protection 
 * Verifies if the submitted token matches the session token.
 */
function validateCSRF($token) {
    if (!isset($_SESSION['csrf_token']) || $token !== $_SESSION['csrf_token']) {
        header('HTTP/1.1 403 Forbidden');
        die("Security Validation Failed: CSRF token is invalid or missing.");
    }
    return true;
}



?>