<?php
ob_start();
// 1. Config & Includes
require_once '../config/db.php';
require_once '../includes/functions.php'; 
require_once '../includes/auth.php'; // <--- ADDED: Required for checkAdmin()

// 2. Admin Protection (RBAC)
checkAdmin(); 

if (!isset($_GET['id'])) { header("Location: dashboard.php"); exit; }
$id = filter_input(INPUT_GET, 'id', FILTER_SANITIZE_NUMBER_INT); // Sanitization

// 3. SQL Injection Prevention (Read)
$stmt = $pdo->prepare("SELECT * FROM movies WHERE id = ?");
$stmt->execute([$id]);
$movie = $stmt->fetch();
if (!$movie) die("Movie not found");

$active_genres = $pdo->prepare("SELECT genre_id FROM movie_genre WHERE movie_id = ?");
$active_genres->execute([$id]);
$current_genres = $active_genres->fetchAll(PDO::FETCH_COLUMN);
$all_genres = $pdo->query("SELECT * FROM genres ORDER BY name")->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 4. CSRF Protection (Mandatory)
    $token = filter_input(INPUT_POST, 'csrf_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    if (!$token || $token !== $_SESSION['csrf_token']) {
        die("CSRF token validation failed.");
    }

    // 5. Input Sanitization
    $title = filter_input(INPUT_POST, 'title', FILTER_SANITIZE_SPECIAL_CHARS);
    $year  = filter_input(INPUT_POST, 'year', FILTER_SANITIZE_NUMBER_INT);
    $desc  = filter_input(INPUT_POST, 'description', FILTER_SANITIZE_SPECIAL_CHARS);
    $cast  = filter_input(INPUT_POST, 'cast', FILTER_SANITIZE_SPECIAL_CHARS);
    $genres = isset($_POST['genres']) ? $_POST['genres'] : [];

    // 6. File Upload Handling
    if (isset($_FILES['poster']) && $_FILES['poster']['error'] === 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($_FILES['poster']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, $allowed)) {
            $new_name = uniqid() . '.' . $ext;
            if (move_uploaded_file($_FILES['poster']['tmp_name'], "../public/uploads/$new_name")) {
                // Secure Update with new poster
                $sql = "UPDATE movies SET title=?, release_year=?, description=?, cast=?, poster_path=? WHERE id=?";
                $pdo->prepare($sql)->execute([$title, $year, $desc, $cast, $new_name, $id]);
            }
        }
    } else {
        // Secure Update without poster
        $sql = "UPDATE movies SET title=?, release_year=?, description=?, cast=? WHERE id=?";
        $pdo->prepare($sql)->execute([$title, $year, $desc, $cast, $id]);
    }

    // 7. Update Genres
    $pdo->prepare("DELETE FROM movie_genre WHERE movie_id=?")->execute([$id]);
    if (!empty($genres)) {
        $g_stmt = $pdo->prepare("INSERT INTO movie_genre (movie_id, genre_id) VALUES (?, ?)");
        foreach ($genres as $gid) {
            $g_stmt->execute([$id, filter_var($gid, FILTER_SANITIZE_NUMBER_INT)]);
        }
    }
    header("Location: dashboard.php?msg=updated"); exit;
}
ob_end_flush();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <title>Edit Movie</title>
    <style>
        body { background: #08090b; color: #e2e8f0; font-family: 'Segoe UI', sans-serif; padding: 40px; display: flex; justify-content: center; }
        .container { width: 100%; max-width: 500px; background: #111827; padding: 30px; border-radius: 16px; border: 1px solid rgba(255,255,255,0.1); }
        h2 { color: #60a5fa; margin-top: 0; text-align: center; margin-bottom: 25px; }
        label { display: block; margin-bottom: 8px; font-weight: 600; color: #94a3b8; font-size: 14px; }
        input[type="text"], input[type="number"], textarea, input[type="file"] { width: 100%; background: #1f2937; border: 1px solid rgba(255,255,255,0.1); color: white; padding: 12px; margin-bottom: 20px; border-radius: 8px; outline: none; }
        .genre-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 20px; background: #1f2937; padding: 15px; border-radius: 8px; }
        button { background: #60a5fa; color: white; padding: 12px; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; width: 100%; }
        .cancel { display: block; text-align: center; margin-top: 15px; color: #94a3b8; text-decoration: none; font-size: 13px; }
    </style>
</head>
<body>
    <div class="container">
        <h2>Edit Movie</h2>
        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">

            <label>Title</label>
            <input type="text" name="title" value="<?= h($movie['title']) ?>" required>
            
            <label>Year</label>
            <input type="number" name="year" value="<?= h($movie['release_year']) ?>">
            
            <label>Description</label>
            <textarea name="description" rows="3"><?= h($movie['description'] ?? '') ?></textarea>
            
            <label>Cast (Actors)</label>
            <textarea name="cast" rows="2"><?= h($movie['cast'] ?? '') ?></textarea>

            <label>Genres</label>
            <div class="genre-grid">
                <?php foreach ($all_genres as $g): ?>
                    <label>
                        <input type="checkbox" name="genres[]" value="<?= $g['id'] ?>" <?= in_array($g['id'], $current_genres) ? 'checked' : '' ?>> 
                        <?= h($g['name']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            
            <label>Change Poster</label>
            <input type="file" name="poster">
            
            <button type="submit">Update Movie</button>
            <a href="dashboard.php" class="cancel">Cancel</a>
        </form>
    </div>
</body>
</html>