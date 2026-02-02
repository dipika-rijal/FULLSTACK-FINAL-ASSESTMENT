<?php
// 1. Start Buffering & Session
ob_start();
// session_start() and CSRF token generation are handled in your updated db.php
require_once '../config/db.php';
require_once '../includes/functions.php'; 

// 2. Admin Protection (Authentication & RBAC)
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../public/login.php");
    exit;
}

// =========================================================
// === AJAX HANDLERS (Handle actions without reload) ===
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // MANDATORY CSRF VERIFICATION 
    $token = filter_input(INPUT_POST, 'csrf_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    if (!$token || $token !== $_SESSION['csrf_token']) {
        header('HTTP/1.1 403 Forbidden');
        exit("CSRF validation failed");
    }

    ob_clean(); // Clear any previous output (crucial for AJAX)

    // A. FETCH RECENT ACTIVITY (Live Polling)
    if (isset($_POST['fetch_recent'])) {
        // SQL Injection prevention via PDO prepared statements
        $revs = $pdo->query("SELECT r.*, u.username, m.title FROM reviews r JOIN users u ON r.user_id = u.id JOIN movies m ON r.movie_id = m.id ORDER BY r.created_at DESC LIMIT 5")->fetchAll();
        
        if ($revs) {
            foreach ($revs as $r) {
                // XSS Prevention using h() 
                echo '<div class="review-card" id="rc-'.$r['id'].'">
                        <div class="rev-header">
                            <span><strong>'.h($r['username']).'</strong> on '.h($r['title']).'</span>
                            <span>'.date('M d H:i', strtotime($r['created_at'])).'</span>
                        </div>
                        <div class="rev-body">"'.h($r['review_text']).'"</div>
                        <button class="btn-del" onclick="delRev('.$r['id'].')">Delete</button>
                      </div>';
            }
        } else {
            echo '<p style="color:var(--text-muted); text-align:center;">No recent reviews found.</p>';
        }
        exit;
    }

    // B. FETCH LIVE GRID STATS
    if (isset($_POST['fetch_grid_stats'])) {
        $stats = $pdo->query("SELECT m.id, COUNT(DISTINCT f.user_id) as fav_count, COUNT(DISTINCT r.id) as rating_count, COALESCE(AVG(r.rating), 0) as avg_rating FROM movies m LEFT JOIN favorites f ON m.id = f.movie_id LEFT JOIN ratings r ON m.id = r.movie_id GROUP BY m.id")->fetchAll(PDO::FETCH_ASSOC);
        header('Content-Type: application/json');
        echo json_encode($stats);
        exit;
    }

    // C. DELETE REVIEW
    if (isset($_POST['del_id'])) {
        $del_id = filter_input(INPUT_POST, 'del_id', FILTER_SANITIZE_NUMBER_INT);
        $pdo->prepare("DELETE FROM reviews WHERE id = ?")->execute([$del_id]);
        echo 'ok'; 
        exit;
    }

    // D. FETCH SPECIFIC MOVIE STATS (For Modal)
    if (isset($_POST['stats_id'])) {
        $mid = filter_input(INPUT_POST, 'stats_id', FILTER_SANITIZE_NUMBER_INT);
        $ratings = $pdo->prepare("SELECT r.rating, u.username FROM ratings r JOIN users u ON r.user_id = u.id WHERE r.movie_id = ?"); 
        $ratings->execute([$mid]);
        echo '<div class="list-group"><div class="list-title">User Ratings</div>'; 
        foreach($ratings->fetchAll() as $r) echo '<div class="list-item"><span>👤 '.h($r['username']).'</span><span style="color:#fbbf24">★ '.$r['rating'].'</span></div>';
        echo '</div>';
        exit;
    }
}

// Normal Page Load: Fetch Movies (CRUD: Read)
$sql = "SELECT m.*, GROUP_CONCAT(DISTINCT g.name SEPARATOR ', ') as genre_list, COUNT(DISTINCT f.user_id) as fav_count, COUNT(DISTINCT r.id) as rating_count, COALESCE(AVG(r.rating), 0) as avg_rating FROM movies m LEFT JOIN movie_genre mg ON m.id = mg.movie_id LEFT JOIN genres g ON mg.genre_id = g.id LEFT JOIN favorites f ON m.id = f.movie_id LEFT JOIN ratings r ON m.id = r.movie_id GROUP BY m.id ORDER BY m.id DESC";
$movies = $pdo->query($sql)->fetchAll();

ob_end_flush();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <title>Admin Panel | MovieBase</title>
    <style>
        :root {
            --bg-body: #08090b; --bg-card: #111827; --bg-nav: rgba(8, 9, 11, 0.95);
            --text-main: #e2e8f0; --text-muted: #94a3b8; --accent: #60a5fa;
            --border: rgba(255, 255, 255, 0.08); --input-bg: #1e293b;
            --danger: #f87171; --success: #4ade80; --modal-bg: rgba(0,0,0,0.85);
        }
        [data-theme="light"] {
            --bg-body: #f1f5f9; --bg-card: #ffffff; --bg-nav: rgba(241, 245, 249, 0.95);
            --text-main: #1e293b; --text-muted: #64748b; --accent: #2563eb;
            --border: rgba(0, 0, 0, 0.1); --input-bg: #e2e8f0; --modal-bg: rgba(255,255,255,0.9);
            --danger: #ef4444; --success: #22c55e;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', sans-serif; transition: 0.3s; }
        body { background: var(--bg-body); color: var(--text-main); min-height: 100vh; }
        nav { background: var(--bg-nav); padding: 15px 5%; display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid var(--border); position: sticky; top: 0; z-index: 100; backdrop-filter: blur(10px); }
        .nav-logo { font-size: 24px; font-weight: 800; color: var(--accent); text-decoration: none; }
        .theme-toggle { cursor: pointer; padding: 8px 15px; border-radius: 20px; border: 1px solid var(--accent); background: transparent; color: var(--accent); font-weight: 700; font-size: 12px; }
        .content { padding: 40px 5%; }
        .search-container { padding: 30px 5% 0; display: flex; }
        .search-container input { flex: 1; padding: 12px 20px; background: var(--input-bg); border: 1px solid var(--border); border-radius: 12px; color: var(--text-main); outline: none; }
        .section-header { font-size: 20px; font-weight: 800; margin-bottom: 20px; color: var(--accent); border-left: 4px solid var(--accent); padding-left: 15px; display: flex; justify-content: space-between; align-items: center; }
        .review-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 20px; margin-bottom: 50px; }
        .review-card { background: var(--bg-card); border: 1px solid var(--border); padding: 20px; border-radius: 12px; }
        .rev-header { display: flex; justify-content: space-between; font-size: 13px; color: var(--text-muted); margin-bottom: 10px; }
        .rev-body { font-style: italic; font-size: 14px; margin-bottom: 15px; line-height: 1.4; }
        .btn-del { padding: 5px 10px; font-size: 11px; background: rgba(248,113,113,0.1); color: var(--danger); border-radius: 5px; cursor: pointer; float: right; border: none; font-weight: bold; }
        .grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 25px; }
        .card { background: var(--bg-card); border-radius: 16px; overflow: hidden; border: 1px solid var(--border); position: relative; display: flex; flex-direction: column; }
        .poster-box { height: 280px; background: #000; overflow: hidden; display: flex; align-items: center; justify-content: center; }
        .poster-box img { width: 100%; height: 100%; object-fit: cover; }
        .card-body { padding: 15px; flex: 1; display: flex; flex-direction: column; }
        .title { font-size: 16px; font-weight: 700; margin-bottom: 5px; }
        .stats-row { display: flex; gap: 10px; margin-bottom: 15px; font-size: 12px; font-weight: 600; }
        .stat-badge { background: var(--input-bg); padding: 4px 8px; border-radius: 4px; border: 1px solid var(--border); }
        .actions { display: flex; gap: 5px; margin-top: auto; }
        .btn-act { flex: 1; text-align: center; padding: 8px; border-radius: 6px; text-decoration: none; font-size: 12px; font-weight: 600; cursor: pointer; border: none; }
        .edit { background: rgba(96, 165, 250, 0.15); color: #60a5fa; }
        .stats { background: rgba(255, 255, 255, 0.1); color: var(--text-main); }
        .del { background: rgba(248, 113, 113, 0.15); color: #f87171; }
        .modal-overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: var(--modal-bg); backdrop-filter: blur(5px); z-index: 2000; display: none; justify-content: center; align-items: center; }
        .modal-overlay.active { display: flex; }
        .modal-container { background: var(--bg-card); width: 90%; max-width: 600px; max-height: 80vh; border-radius: 16px; border: 1px solid var(--border); display: flex; flex-direction: column; }
        .modal-header { padding: 20px; border-bottom: 1px solid var(--border); display: flex; justify-content: space-between; align-items: center; background: var(--input-bg); }
        .modal-body { padding: 20px; overflow-y: auto; }
        .list-item { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid var(--border); font-size: 13px; }
        .alert { padding: 15px; border-radius: 12px; margin-bottom: 30px; font-weight: 700; text-align: center; background: rgba(74, 222, 128, 0.1); color: #4ade80; border: 1px solid rgba(74, 222, 128, 0.2); }
    </style>
</head>
<body>

<nav>
    <a href="dashboard.php" class="nav-logo">🛡️ AdminBase</a>
    <div style="display: flex; gap: 15px; align-items: center;">
        <button class="theme-toggle" onclick="toggleTheme()">🌓 Switch Theme</button>
        <a href="add_movie.php" style="background:var(--accent); color:white; padding:8px 15px; border-radius:8px; text-decoration:none; font-weight:bold;">+ Add Movie</a>
        <a href="../public/logout.php" style="color:var(--text-muted); text-decoration:none;">Logout</a>
    </div>
</nav>

<div class="search-container">
    <input type="text" id="adminSearch" placeholder="Search by title, year, genre, or cast..." autocomplete="off">
</div>

<main class="content">
    <?php if (isset($_GET['msg']) && $_GET['msg'] === 'deleted'): ?>
        <div class="alert">✅ Movie successfully deleted!</div>
    <?php endif; ?>

    <div class="section-header">📢 Recent Activity (Live Polling)</div>
    <div class="review-grid" id="live-reviews"><div style="text-align:center;width:100%;color:gray">Loading activity...</div></div>

    <div class="section-header" style="margin-top:40px;">🎬 Movie Analytics & Management</div>
    <div class="grid" id="movie-grid">
        <?php foreach ($movies as $m): ?>
            <div class="card">
                <div class="poster-box">
                    <img src="../public/uploads/<?= h($m['poster_path'] ?: 'default.jpg') ?>" onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                    <span style="display:none; color:var(--text-muted);">No Image</span>
                </div>
                <div class="card-body">
                    <div class="title"><?= h($m['title']) ?></div>
                    <div class="stats-row" id="stats-row-<?= $m['id'] ?>">
                        <span class="stat-badge">⭐ <?= round($m['avg_rating'], 1) ?> (<?= $m['rating_count'] ?>)</span>
                        <span class="stat-badge">❤️ <?= $m['fav_count'] ?> Favs</span>
                    </div>
                    <div class="actions">
                        <button class="btn-act stats" onclick="openStats(<?= $m['id'] ?>, '<?= h($m['title']) ?>')">📊 Stats</button>
                        <a href="edit_movie.php?id=<?= $m['id'] ?>" class="btn-act edit">Edit</a>
                        <button class="btn-act del" onclick="confirmDelete(<?= $m['id'] ?>)">Del</button>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</main>

<form id="delete-form" action="delete_movie.php" method="POST" style="display:none;">
    <input type="hidden" name="id" id="delete-id">
    <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
</form>

<div id="statsModal" class="modal-overlay" onclick="if(event.target==this)closeStats()">
    <div class="modal-container">
        <div class="modal-header">
            <h3 id="modalTitle">Analytics</h3>
            <button onclick="closeStats()" style="background:none;border:none;color:gray;font-size:20px;cursor:pointer;">&times;</button>
        </div>
        <div class="modal-body" id="modalContent">Fetching data...</div>
    </div>
</div>

<script>
    const CSRF_TOKEN = "<?= $_SESSION['csrf_token']; ?>";

    function confirmDelete(id) {
        if(confirm('Delete movie permanently?')) {
            document.getElementById('delete-id').value = id;
            document.getElementById('delete-form').submit();
        }
    }

    // === RECENT ACTIVITY (Anti-Flicker) ===
    function loadRecentActivity() {
        let fd = new FormData();
        fd.append('fetch_recent', '1');
        fd.append('csrf_token', CSRF_TOKEN); // Required CSRF
        
        fetch('dashboard.php', { method: 'POST', body: fd })
        .then(r => r.text())
        .then(html => {
            const container = document.getElementById('live-reviews');
            if (container.innerHTML !== html) container.innerHTML = html; // Anti-flicker
        });

        // Also update grid stats
        let fd2 = new FormData(); fd2.append('fetch_grid_stats', '1'); fd2.append('csrf_token', CSRF_TOKEN);
        fetch('dashboard.php', { method:'POST', body:fd2 })
        .then(r => r.json()).then(data => {
            data.forEach(m => {
                let el = document.getElementById('stats-row-' + m.id);
                // Note: If using search, elements might be replaced, but this keeps the background ones updated
                if(el) el.innerHTML = `<span class="stat-badge">⭐ ${parseFloat(m.avg_rating).toFixed(1)} (${m.rating_count})</span> <span class="stat-badge">❤️ ${m.fav_count} Favs</span>`;
            });
        });
    }

    function delRev(id) {
        if(!confirm('Delete review?')) return;
        let fd = new FormData(); fd.append('del_id', id); fd.append('csrf_token', CSRF_TOKEN);
        fetch('dashboard.php', { method: 'POST', body: fd })
        .then(r => r.text()).then(res => { if(res.trim() === 'ok') document.getElementById('rc-' + id).remove(); });
    }

    function openStats(id, title) {
        document.getElementById('modalTitle').innerText = 'Analytics: ' + title;
        document.getElementById('statsModal').classList.add('active');
        let fd = new FormData(); fd.append('stats_id', id); fd.append('csrf_token', CSRF_TOKEN);
        fetch('dashboard.php', { method: 'POST', body: fd }).then(r => r.text()).then(html => { document.getElementById('modalContent').innerHTML = html; });
    }

    function closeStats() { document.getElementById('statsModal').classList.remove('active'); document.body.style.overflow = 'auto'; }

    // === AJAX SEARCH (Calls api/search_movies.php) ===
// === AJAX SERVER-SIDE SEARCH ===
    const searchInput = document.getElementById('adminSearch');
    const movieGrid = document.getElementById('movie-grid');

    searchInput.addEventListener('input', function(e) {
        const term = e.target.value.trim();

        // 1. If empty, reload page to restore original list
        if (term.length === 0) {
            location.reload(); 
            return;
        }

        // 2. Fetch results from your new API
        fetch(`../api/search_movies.php?q=${encodeURIComponent(term)}`)
            .then(response => response.json())
            .then(data => {
                movieGrid.innerHTML = ''; // Clear current grid

                if (data.length === 0) {
                    movieGrid.innerHTML = '<p style="text-align:center; width:100%; color:gray; grid-column:1/-1;">No movies found.</p>';
                    return;
                }

                // 3. Build HTML for each result
                data.forEach(movie => {
                    // Handle Poster Fallback
                    let posterHtml = '';
                    if (movie.poster_path) {
                        posterHtml = `<img src="../public/uploads/${movie.poster_path}" onerror="this.style.display='none'; this.nextElementSibling.style.display='block';">
                                      <span style="display:none; color:var(--text-muted);">No Image</span>`;
                    } else {
                        posterHtml = `<img src="../public/uploads/default.jpg" style="display:block;">`;
                    }

                    const rating = parseFloat(movie.rating).toFixed(1);
                    
                    // Generate Card HTML
                    const html = `
                        <div class="card">
                            <div class="poster-box">${posterHtml}</div>
                            <div class="card-body">
                                <div class="title">${escapeHtml(movie.title)}</div>
                                <div class="stats-row" style="font-size:12px; margin-bottom:15px;">
                                    <span class="stat-badge">⭐ ${rating}</span> 
                                    <span class="stat-badge">❤️ ${movie.fav_count} Favs</span>
                                </div>
                                <div class="actions">
                                    <button class="btn-act stats" onclick="openStats(${movie.id}, '${escapeHtml(movie.title)}')">📊 Stats</button>
                                    <a href="edit_movie.php?id=${movie.id}" class="btn-act edit">Edit</a>
                                    <button class="btn-act del" onclick="confirmDelete(${movie.id})">Del</button>
                                </div>
                            </div>
                        </div>
                    `;
                    movieGrid.innerHTML += html;
                });
            });
    });

    // Helper to prevent XSS in JS
    function escapeHtml(text) {
        if (!text) return '';
        return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }

function toggleTheme() {
    // 1. Get current theme
    const current = document.documentElement.getAttribute('data-theme');
    const next = current === 'dark' ? 'light' : 'dark';
    
    // 2. Switch it immediately
    document.documentElement.setAttribute('data-theme', next);
    
    // 3. Save to Browser Memory (LocalStorage)
    localStorage.setItem('theme', next);
}

// Apply theme on load
if(localStorage.getItem('theme')) {
    document.documentElement.setAttribute('data-theme', localStorage.getItem('theme'));
}

    loadRecentActivity();
    setInterval(loadRecentActivity, 5000);
    setTimeout(() => {
        const alert = document.querySelector('.alert');
        if(alert) {
            // 1. Fade out
            alert.style.transition = 'opacity 0.5s ease';
            alert.style.opacity = '0';
            
            // 2. Remove from page after fade completes
            setTimeout(() => alert.remove(), 500);
            
            // 3. Clean the URL (removes ?msg=deleted so it doesn't reappear on refresh)
            window.history.replaceState(null, '', window.location.pathname);
        }
    }, 2000); // 2000ms = 2 seconds
</script>
</body>
</html>