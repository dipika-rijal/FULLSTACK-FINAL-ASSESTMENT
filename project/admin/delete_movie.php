<?php
// 1. Config & Includes
require_once '../config/db.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php'; // Required for checkAdmin()

// 2. Admin Protection (RBAC)
checkAdmin(); 

// 3. Handle Deletion via POST (Secure)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    
    // A. CSRF Verification (Mandatory)
    $token = filter_input(INPUT_POST, 'csrf_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    if (!$token || $token !== $_SESSION['csrf_token']) {
        die("CSRF validation failed. Unauthorized request.");
    }

    // B. Get ID Securely
    $id = filter_input(INPUT_POST, 'id', FILTER_SANITIZE_NUMBER_INT);

    if ($id) {
        // Optional: Delete the image file from server before deleting record
        $stmt = $pdo->prepare("SELECT poster_path FROM movies WHERE id = ?");
        $stmt->execute([$id]);
        $movie = $stmt->fetch();
        
        if ($movie && $movie['poster_path'] && $movie['poster_path'] !== 'default.jpg') {
            $file_path = "../public/uploads/" . $movie['poster_path'];
            if (file_exists($file_path)) {
                unlink($file_path); // Delete file to save space
            }
        }

        // C. Delete Database Record (SQL Injection Prevention)
        // Note: ON DELETE CASCADE in DB usually handles genres/reviews, 
        // but explicit delete is safer if cascades aren't set.
        $pdo->prepare("DELETE FROM movie_genre WHERE movie_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM reviews WHERE movie_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM favorites WHERE movie_id = ?")->execute([$id]);
        $pdo->prepare("DELETE FROM ratings WHERE movie_id = ?")->execute([$id]);
        
        // Finally, delete the movie
        $del = $pdo->prepare("DELETE FROM movies WHERE id = ?");
        $del->execute([$id]);
    }
    
    // D. Redirect with success message
    header("Location: dashboard.php?msg=deleted");
    exit;
}

// If someone tries to access this file directly via URL (GET), send them back
header("Location: dashboard.php");
exit;
?>