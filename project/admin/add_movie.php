<?php
// 1. Config & Functions
require_once '../config/db.php';
require_once '../includes/functions.php'; // Required for h()
require_once '../includes/auth.php';      // Required for checkAdmin()

// 2. Admin Protection (RBAC)
checkAdmin(); 

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 3. CSRF Protection
    $token = filter_input(INPUT_POST, 'csrf_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    if (!$token || $token !== $_SESSION['csrf_token']) {
        die("CSRF token validation failed.");
    }

    // 4. Input Sanitization
    $title = filter_input(INPUT_POST, 'title', FILTER_SANITIZE_SPECIAL_CHARS);
    $year  = filter_input(INPUT_POST, 'year', FILTER_SANITIZE_NUMBER_INT);
    $desc  = filter_input(INPUT_POST, 'description', FILTER_SANITIZE_SPECIAL_CHARS);
    $cast  = filter_input(INPUT_POST, 'cast', FILTER_SANITIZE_SPECIAL_CHARS);
    
    // Sanitize Selected Genres (Checkboxes)
    $genres = isset($_POST['genres']) ? $_POST['genres'] : [];
    
    // === NEW LOGIC: HANDLE CUSTOM GENRE ===
    $new_genre_name = trim(filter_input(INPUT_POST, 'new_genre', FILTER_SANITIZE_SPECIAL_CHARS));
    
    if (!empty($new_genre_name)) {
        // Check if this genre already exists to avoid duplicates
        $check = $pdo->prepare("SELECT id FROM genres WHERE name = ?");
        $check->execute([$new_genre_name]);
        $existing = $check->fetch();

        if ($existing) {
            $genres[] = $existing['id']; // Use existing ID
        } else {
            // Securely Insert New Genre
            $ins = $pdo->prepare("INSERT INTO genres (name) VALUES (?)");
            $ins->execute([$new_genre_name]);
            $genres[] = $pdo->lastInsertId(); // Use new ID
        }
    }

    // 5. File Upload Validation
    $poster = 'default.jpg';
    if (isset($_FILES['poster']) && $_FILES['poster']['error'] === 0) {
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];
        $ext = strtolower(pathinfo($_FILES['poster']['name'], PATHINFO_EXTENSION));
        
        if (in_array($ext, $allowed)) {
            $new_name = uniqid() . '.' . $ext; 
            if (move_uploaded_file($_FILES['poster']['tmp_name'], "../public/uploads/$new_name")) {
                $poster = $new_name;
            } else {
                $errors[] = "Failed to move uploaded file.";
            }
        } else {
            $errors[] = "Invalid image format. Allowed: JPG, PNG, WEBP.";
        }
    }

    if (empty($title)) $errors[] = "Title is required.";

    if (empty($errors)) {
        try {
            // 6. Insert Movie
            $sql = "INSERT INTO movies (title, release_year, poster_path, description, cast) VALUES (?, ?, ?, ?, ?)";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([$title, $year, $poster, $desc, $cast]);
            $movie_id = $pdo->lastInsertId();

            // 7. Link Genres (Both selected and custom)
            if (!empty($genres)) {
                $g_stmt = $pdo->prepare("INSERT INTO movie_genre (movie_id, genre_id) VALUES (?, ?)");
                // array_unique ensures we don't link the same genre twice
                foreach (array_unique($genres) as $gid) {
                    $g_stmt->execute([$movie_id, filter_var($gid, FILTER_SANITIZE_NUMBER_INT)]);
                }
            }

            header("Location: dashboard.php?msg=added");
            exit;
        } catch (Exception $e) {
            $errors[] = "Database error: " . $e->getMessage();
        }
    }
}

// Fetch existing genres
$all_genres = $pdo->query("SELECT * FROM genres ORDER BY name")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <title>Add Movie</title>
    <style>
        body { background: #08090b; color: #e2e8f0; font-family: 'Segoe UI', sans-serif; padding: 40px; display: flex; justify-content: center; }
        .container { width: 100%; max-width: 500px; background: #111827; padding: 30px; border-radius: 16px; border: 1px solid rgba(255,255,255,0.1); }
        h2 { color: #60a5fa; margin-top: 0; text-align: center; margin-bottom: 25px; }
        label { display: block; margin-bottom: 8px; font-weight: 600; color: #94a3b8; font-size: 14px; }
        input[type="text"], input[type="number"], textarea, input[type="file"] { width: 100%; background: #1f2937; border: 1px solid rgba(255,255,255,0.1); color: white; padding: 12px; margin-bottom: 20px; border-radius: 8px; outline: none; box-sizing: border-box; }
        .genre-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 10px; background: #1f2937; padding: 15px; border-radius: 8px; }
        button { background: #60a5fa; color: white; padding: 12px; border: none; border-radius: 8px; cursor: pointer; font-weight: bold; width: 100%; }
        .cancel { display: block; text-align: center; margin-top: 15px; color: #94a3b8; text-decoration: none; font-size: 13px; }
        .error-msg { background: rgba(248,113,113,0.1); color: #f87171; padding: 10px; border-radius: 8px; margin-bottom: 20px; font-size: 13px; }
    </style>
</head>
<body>
    <div class="container">
        <h2>+ Add New Movie</h2>
        
        <?php if ($errors): ?>
            <div class="error-msg">
                <?php foreach ($errors as $e) echo "<div>• " . h($e) . "</div>"; ?>
            </div>
        <?php endif; ?>

        <form method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">

            <label>Title</label>
            <input type="text" name="title" required>
            
            <label>Year</label>
            <input type="number" name="year" value="2024" required>
            
            <label>Description</label>
            <textarea name="description" rows="3" placeholder="Plot summary..."></textarea>
            
            <label>Cast (Actors)</label>
            <textarea name="cast" rows="2" placeholder="e.g. Leonardo DiCaprio, Brad Pitt..."></textarea>

            <label>Genres</label>
            <div class="genre-grid">
                <?php foreach ($all_genres as $g): ?>
                    <label>
                        <input type="checkbox" name="genres[]" value="<?= $g['id'] ?>"> 
                        <?= h($g['name']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <input type="text" name="new_genre" placeholder="+ Add custom genre (e.g. Cyberpunk)" style="margin-top:-10px; border-color:#60a5fa;">
            
            <label>Poster</label>
            <input type="file" name="poster">
            
            <button type="submit">Save Movie</button>
            <a href="dashboard.php" class="cancel">Cancel</a>
        </form>
    </div>
</body>
</html>