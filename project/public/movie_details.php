<?php
// 1. Config & Auth
session_start();
require_once '../config/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id'])) { 
    header("Location: login.php"); 
    exit; 
}

$user_id = $_SESSION['user_id'];
$movie_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

// 2. Validate ID
if (!$movie_id) {
    die("<h1>Invalid Movie ID</h1><a href='../user/dashboard.php'>Return to Dashboard</a>");
}

// 3. Fetch Data (Secure)
// Note: We use 'poster_path' to match your DB schema
$stmt = $pdo->prepare("SELECT * FROM movies WHERE id = ?");
$stmt->execute([$movie_id]);
$movie = $stmt->fetch();

if (!$movie) {
    die("<h1>Movie Not Found</h1><a href='../user/dashboard.php'>Return to Dashboard</a>");
}

// 4. Fetch User Status (Favorite & Rating)
$fav_check = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND movie_id = ?");
$fav_check->execute([$user_id, $movie_id]);
$is_fav = $fav_check->rowCount() > 0;

$rate_check = $pdo->prepare("SELECT rating FROM ratings WHERE user_id = ? AND movie_id = ?");
$rate_check->execute([$user_id, $movie_id]);
$user_rating = $rate_check->fetchColumn() ?: 0;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= h($movie['title']) ?> - Details</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body { margin: 0; font-family: 'Helvetica Neue', Arial, sans-serif; background: #08090b; color: #e2e8f0; overflow-x: hidden; }
        
        .full-bg {
            position: fixed; top: 0; left: 0; width: 100%; height: 100%;
            background: linear-gradient(to right, rgba(0,0,0,0.95) 20%, rgba(0,0,0,0.7) 100%), 
                        url('../public/uploads/<?= h($movie['poster_path']) ?>') no-repeat center center/cover;
            z-index: -1;
            filter: blur(10px);
            transform: scale(1.1);
        }

        nav { background: rgba(0,0,0,0.6); padding: 15px 40px; display: flex; align-items: center; justify-content: space-between; position: sticky; top: 0; z-index: 100; backdrop-filter: blur(5px); border-bottom: 1px solid rgba(255,255,255,0.1); }
        .container { display: flex; padding: 60px; gap: 60px; max-width: 1200px; margin: 0 auto; align-items: flex-start; }
        .poster-card { width: 300px; border-radius: 12px; box-shadow: 0 20px 50px rgba(0,0,0,0.5); object-fit: cover; border: 1px solid rgba(255,255,255,0.1); }

        .info { flex: 1; }
        h1 { font-size: 50px; margin: 0 0 10px 0; font-weight: 800; color: #fff; text-shadow: 0 2px 10px rgba(0,0,0,0.5); }
        
        .movie-meta { font-size: 16px; color: #94a3b8; font-weight: 600; margin-bottom: 20px; display: flex; align-items: center; gap: 15px; }
        .badge { background: rgba(255,255,255,0.1); padding: 5px 10px; border-radius: 6px; font-size: 12px; border: 1px solid rgba(255,255,255,0.1); }

        /* STAR RATING */
        .star-rating { display: flex; gap: 5px; margin: 20px 0; }
        .star-rating span { cursor: pointer; font-size: 28px; color: #444; transition: 0.2s; }
        .star-rating span:hover, .star-rating span.active { color: #fbbf24; transform: scale(1.1); }

        /* BUTTONS */
        .btn-group { display: flex; gap: 15px; margin-top: 30px; }
        .btn { padding: 12px 24px; border-radius: 8px; font-weight: 700; cursor: pointer; border: none; display: flex; align-items: center; gap: 8px; transition: 0.3s; font-size: 16px; }
        
        .btn-fav { background: rgba(255,255,255,0.1); color: white; border: 1px solid rgba(255,255,255,0.2); }
        .btn-fav:hover { background: rgba(255,255,255,0.2); }
        .btn-fav.active { background: rgba(220, 38, 38, 0.2); color: #f87171; border-color: #f87171; }
        
        .btn-back { background: #60a5fa; color: white; text-decoration: none; display: inline-block; }
        .btn-back:hover { filter: brightness(1.1); }

        p { line-height: 1.8; font-size: 18px; color: #cbd5e1; max-width: 800px; }
    </style>
</head>
<body>

<div class="full-bg"></div>

<nav>
    <div style="font-size:24px; font-weight:900; color:#60a5fa;">MOVIEBASE</div>
    <a href="../user/dashboard.php" class="btn btn-back">Back to Dashboard</a>
</nav>

<div class="container">
    <img src="../public/uploads/<?= h($movie['poster_path']) ?>" class="poster-card" onerror="this.src='../public/uploads/default.jpg'">
    
    <div class="info">
        <h1><?= h($movie['title']) ?></h1>
        
        <div class="movie-meta">
            <span class="badge"><?= h($movie['release_year']) ?></span>
            <span><?= h($movie['cast'] ?? 'Cast not added') ?></span>
        </div>

        <div class="star-rating" id="star-box">
            <?php for($i=1; $i<=5; $i++): ?>
                <span onclick="rate(<?= $i ?>)" class="<?= $i <= $user_rating ? 'active' : '' ?>">★</span>
            <?php endfor; ?>
            <span style="font-size: 16px; color: #94a3b8; margin-left: 10px; display:flex; align-items:center;">(Your Rating)</span>
        </div>

        <p><?= nl2br(h($movie['description'])) ?></p>

        <div class="btn-group">
            <button id="favBtn" onclick="toggleFav()" class="btn btn-fav <?= $is_fav ? 'active' : '' ?>">
                <i class="fas fa-heart"></i> <span id="favText"><?= $is_fav ? 'In Collection' : 'Add to Favorites' ?></span>
            </button>
        </div>
    </div>
</div>

<script>
    const MOVIE_ID = <?= $movie_id ?>;
    const CSRF_TOKEN = "<?= $_SESSION['csrf_token'] ?>";

    // Re-using the secure logic from your dashboard
    async function postData(data) {
        data.append('csrf_token', CSRF_TOKEN);
        // We point this back to the dashboard because that's where the AJAX logic lives!
        try {
            let res = await fetch('../user/dashboard.php', { method:'POST', body:data });
            return await res.json();
        } catch(e) { console.error(e); return null; }
    }

    async function toggleFav() {
        let fd = new FormData(); fd.append('fav_movie_id', MOVIE_ID);
        let d = await postData(fd);
        
        if(d && d.success) {
            const btn = document.getElementById('favBtn');
            const txt = document.getElementById('favText');
            
            if(d.status === 'added') {
                btn.classList.add('active');
                txt.innerText = 'In Collection';
            } else {
                btn.classList.remove('active');
                txt.innerText = 'Add to Favorites';
            }
        }
    }

    async function rate(val) {
        let fd = new FormData(); fd.append('rate_movie_id', MOVIE_ID); fd.append('rating_val', val);
        let d = await postData(fd);
        
        if(d && d.success) {
            // Update stars visually
            const stars = document.querySelectorAll('#star-box span');
            stars.forEach((s, i) => {
                if (i < 5) { // Only affect the stars, not the text label
                    s.classList.toggle('active', (i + 1) <= val);
                }
            });
        }
    }
</script>

</body>
</html>