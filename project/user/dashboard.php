<?php
// 1. Start Buffering & Session
ob_start();
require_once '../config/db.php';
require_once '../includes/functions.php'; 

// === SESSION GUARD ===
if (isset($_SESSION['user_id'])) {
    $check_user = $pdo->prepare("SELECT id FROM users WHERE id = ?");
    $check_user->execute([$_SESSION['user_id']]);
    if ($check_user->rowCount() === 0) {
        session_destroy(); ob_clean(); header("Location: ../public/login.php?error=session_invalid"); exit;
    }
} else {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { header("Location: ../public/login.php"); exit; }
}

// =========================================================
// === AJAX HANDLERS ===
// =========================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = filter_input(INPUT_POST, 'csrf_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    if (!$token || $token !== $_SESSION['csrf_token']) {
        header('HTTP/1.1 403 Forbidden'); echo json_encode(['success'=>false, 'error'=>'CSRF failed']); exit;
    }

    ob_clean(); 
    header('Content-Type: application/json');
    $u_id = $_SESSION['user_id'];

    try {
        // 1. FETCH DETAILS
        if (isset($_POST['fetch_movie_id'])) {
            $mid = filter_input(INPUT_POST, 'fetch_movie_id', FILTER_SANITIZE_NUMBER_INT);
            $stmt = $pdo->prepare("SELECT m.*, GROUP_CONCAT(DISTINCT g.name SEPARATOR ', ') as genre_list, COALESCE(AVG(r.rating), 0) as avg_rating, COUNT(DISTINCT r.id) as rating_count FROM movies m LEFT JOIN movie_genre mg ON m.id = mg.movie_id LEFT JOIN genres g ON mg.genre_id = g.id LEFT JOIN ratings r ON m.id = r.movie_id WHERE m.id = ? GROUP BY m.id");
            $stmt->execute([$mid]);
            $movie = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($movie) {
                $fav_check = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND movie_id = ?");
                $fav_check->execute([$u_id, $mid]);
                
                echo json_encode(['success' => true, 'data' => [
                    'id' => $movie['id'],
                    'title' => h($movie['title']),
                    'year' => h($movie['release_year']),
                    'genre' => h($movie['genre_list']),
                    'poster' => h($movie['poster_path'] ?: 'default.jpg'),
                    'desc' => h($movie['description'] ?? 'No description.'),
                    'cast' => h($movie['cast'] ?? 'No cast info.'),
                    'avg' => round($movie['avg_rating'], 1),
                    'count' => $movie['rating_count'],
                    'is_fav' => $fav_check->rowCount() > 0
                ]]);
            } else { echo json_encode(['success' => false, 'error' => 'Not found']); }
            exit;
        }

        // 2. FETCH REVIEWS
        if (isset($_POST['fetch_reviews_id'])) {
            $rid = filter_input(INPUT_POST, 'fetch_reviews_id', FILTER_SANITIZE_NUMBER_INT);
            $stmt = $pdo->prepare("SELECT r.review_text, u.username FROM reviews r JOIN users u ON r.user_id = u.id WHERE r.movie_id = ? ORDER BY r.created_at DESC");
            $stmt->execute([$rid]);
            $reviews = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            $html = '';
            if($reviews) {
                foreach($reviews as $rv) {
                    $html .= '<div class="review-item"><div class="review-user">'.h($rv['username']).'</div><div class="review-text">'.h($rv['review_text']).'</div></div>';
                }
            } else { $html = '<div style="color:gray; padding:10px;">No reviews yet. Be the first!</div>'; }
            echo json_encode(['success' => true, 'html' => $html]);
            exit;
        }

        // 3. TOGGLE FAVORITE
        if (isset($_POST['fav_movie_id'])) {
            $m_id = filter_input(INPUT_POST, 'fav_movie_id', FILTER_SANITIZE_NUMBER_INT);
            $check = $pdo->prepare("SELECT id FROM favorites WHERE user_id = ? AND movie_id = ?");
            $check->execute([$u_id, $m_id]);
            
            if ($check->rowCount() > 0) {
                $pdo->prepare("DELETE FROM favorites WHERE user_id = ? AND movie_id = ?")->execute([$u_id, $m_id]);
                $status = 'removed';
            } else {
                $pdo->prepare("INSERT INTO favorites (user_id, movie_id) VALUES (?, ?)")->execute([$u_id, $m_id]);
                $status = 'added';
            }
            $cnt = $pdo->prepare("SELECT COUNT(*) FROM favorites WHERE user_id = ?");
            $cnt->execute([$u_id]);
            echo json_encode(['success' => true, 'status' => $status, 'total' => $cnt->fetchColumn()]);
            exit;
        }

        // 4. RATE MOVIE
        if (isset($_POST['rate_movie_id'], $_POST['rating_val'])) {
            $m_id = filter_input(INPUT_POST, 'rate_movie_id', FILTER_SANITIZE_NUMBER_INT);
            $val  = filter_input(INPUT_POST, 'rating_val', FILTER_SANITIZE_NUMBER_INT);
            if ($val >= 1 && $val <= 5) {
                $stmt = $pdo->prepare("INSERT INTO ratings (user_id, movie_id, rating) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE rating = ?");
                $stmt->execute([$u_id, $m_id, $val, $val]);
                $stats = $pdo->prepare("SELECT AVG(rating) as avg_r, COUNT(id) as cnt FROM ratings WHERE movie_id = ?");
                $stats->execute([$m_id]);
                $res = $stats->fetch(PDO::FETCH_ASSOC);
                echo json_encode(['success' => true, 'avg' => round($res['avg_r'], 1), 'count' => $res['cnt']]);
            }
            exit;
        }

        // 5. POST REVIEW
        if (isset($_POST['review_movie_id'], $_POST['review_text'])) {
            $m_id = filter_input(INPUT_POST, 'review_movie_id', FILTER_SANITIZE_NUMBER_INT);
            $text = trim(filter_input(INPUT_POST, 'review_text', FILTER_SANITIZE_SPECIAL_CHARS));
            if (!empty($text)) {
                $stmt = $pdo->prepare("INSERT INTO reviews (user_id, movie_id, review_text) VALUES (?, ?, ?)");
                $stmt->execute([$u_id, $m_id, $text]);
                $u = $pdo->prepare("SELECT username FROM users WHERE id = ?");
                $u->execute([$u_id]);
                echo json_encode(['success' => true, 'user' => h($u->fetchColumn()?:'You'), 'text' => h($text)]);
            }
            exit;
        }
    } catch (Exception $e) { echo json_encode(['success' => false, 'error' => $e->getMessage()]); exit; }
}

// === PAGE LOAD ===
$user_id = $_SESSION['user_id'];
$fav_ids = $pdo->prepare("SELECT movie_id FROM favorites WHERE user_id = ?");
$fav_ids->execute([$user_id]);
$fav_ids_arr = $fav_ids->fetchAll(PDO::FETCH_COLUMN); // Array of IDs for JS

$favorites = $pdo->prepare("SELECT m.* FROM movies m JOIN favorites f ON m.id = f.movie_id WHERE f.user_id = ? ORDER BY f.created_at DESC");
$favorites->execute([$user_id]);
$favorites_list = $favorites->fetchAll();

$movies = $pdo->query("SELECT m.*, GROUP_CONCAT(DISTINCT g.name SEPARATOR ', ') as genre_list, COALESCE(AVG(r.rating), 0) as avg_rating, COUNT(DISTINCT r.id) as rating_count FROM movies m LEFT JOIN movie_genre mg ON m.id = mg.movie_id LEFT JOIN genres g ON mg.genre_id = g.id LEFT JOIN ratings r ON m.id = r.movie_id GROUP BY m.id ORDER BY m.id DESC LIMIT 20")->fetchAll();
$genres = $pdo->query("SELECT * FROM genres ORDER BY name ASC")->fetchAll();
$all_reviews = $pdo->query("SELECT rv.movie_id, rv.review_text, u.username FROM reviews rv JOIN users u ON rv.user_id = u.id ORDER BY rv.created_at DESC")->fetchAll(PDO::FETCH_GROUP);

ob_end_flush();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
    <meta charset="UTF-8">
    <title>Dashboard | MovieBase</title>
    <link rel="icon" href="data:,">
    <style>
        :root { --bg-body:#08090b; --bg-card:#111827; --text-main:#e2e8f0; --text-muted:#94a3b8; --accent:#60a5fa; --border:rgba(255,255,255,0.08); --input-bg:#1e293b; --modal-bg:rgba(0,0,0,0.9); --danger:#f87171; --success:#4ade80; --star:#fbbf24; }
        [data-theme="light"] { --bg-body:#f1f5f9; --bg-card:#ffffff; --text-main:#1e293b; --text-muted:#64748b; --accent:#2563eb; --border:rgba(0,0,0,0.1); --input-bg:#e2e8f0; --modal-bg:rgba(255,255,255,0.9); --danger:#ef4444; --success:#22c55e; --star:#f59e0b; }
        * { margin:0; padding:0; box-sizing:border-box; font-family:'Segoe UI',sans-serif; transition:background 0.3s; }
        body { background:var(--bg-body); color:var(--text-main); padding:20px; }
        nav { display:flex; justify-content:space-between; align-items:center; margin-bottom:30px; padding:15px 30px; background:var(--bg-card); border-radius:16px; border:1px solid var(--border); }
        .btn { padding:10px 18px; border-radius:12px; font-weight:700; cursor:pointer; border:none; }
        .btn-ghost { background:transparent; color:var(--text-muted); border:1px solid var(--border); }
        .btn-primary { background:var(--accent); color:white; }
        .filter-section { display:flex; gap:15px; margin-bottom:30px; flex-wrap:wrap; }
        .filter-input { padding:12px; background:var(--input-bg); border:1px solid var(--border); border-radius:10px; color:var(--text-main); flex:1; }
        .movie-grid { display:grid; grid-template-columns:repeat(auto-fill, minmax(240px, 1fr)); gap:25px; }
        .card { background:var(--bg-card); border-radius:16px; overflow:hidden; border:1px solid var(--border); display:flex; flex-direction:column; }
        .card:hover { transform:translateY(-7px); border-color:var(--accent); }
        .poster { width:100%; height:320px; object-fit:cover; background:#222; cursor:pointer; }
        .card-content { padding:18px; flex:1; display:flex; flex-direction:column; }
        .title { font-weight:800; font-size:16px; margin-bottom:6px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; cursor:pointer; }
        .meta { color:var(--text-muted); font-size:13px; margin-bottom:12px; }
        .rating-box { display:flex; justify-content:space-between; background:var(--input-bg); padding:8px; border-radius:8px; margin-bottom:15px; }
        .stars span { cursor:pointer; color:var(--text-muted); font-size:18px; }
        .stars span.active { color:var(--star); }
        .btn-fav { width:100%; padding:10px; background:rgba(96,165,250,0.1); color:var(--accent); border-radius:8px; font-weight:700; cursor:pointer; border:none; margin-top:auto; }
        .btn-saved { background:transparent; color:var(--text-muted); border:1px solid var(--border); }
        .btn-review { margin-top:10px; width:100%; padding:10px; background:var(--input-bg); color:var(--text-muted); border:1px solid var(--border); border-radius:8px; cursor:pointer; }
        
        /* COLLECTION GRID */
        .fav-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(120px, 1fr)); gap: 15px; padding: 10px; }
        .fav-card { background: var(--input-bg); border-radius: 8px; overflow: hidden; position: relative; border: 1px solid var(--border); transition: 0.2s; }
        .fav-card:hover { transform: translateY(-3px); border-color: var(--accent); }
        .fav-poster { width: 100%; height: 160px; object-fit: cover; cursor: pointer; }
        .fav-info { padding: 8px; }
        .fav-title { font-size: 13px; font-weight: bold; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-bottom: 3px; }
        .fav-year { font-size: 11px; color: var(--text-muted); }
        .fav-remove { position: absolute; top: 5px; right: 5px; background: rgba(0,0,0,0.7); color: #ef4444; width: 24px; height: 24px; border-radius: 50%; display: flex; align-items: center; justify-content: center; cursor: pointer; font-size: 14px; font-weight: bold; border: 1px solid rgba(255,255,255,0.2); transition: 0.2s; }
        .fav-remove:hover { background: #ef4444; color: white; }

        .modal-overlay { position:fixed; top:0; left:0; width:100%; height:100%; background:var(--modal-bg); z-index:2000; display:none; justify-content:center; align-items:center; backdrop-filter:blur(5px); }
        .modal-overlay.active { display:flex; }
        .modal-container { background:var(--bg-card); width:90%; max-width:800px; max-height:85vh; border-radius:24px; display:flex; flex-direction:column; overflow:hidden; border:1px solid var(--border); }
        .modal-header { padding:20px; border-bottom:1px solid var(--border); display:flex; justify-content:space-between; background:var(--input-bg); }
        .modal-body { padding:30px; overflow-y:auto; }
        
        .detail-layout { display:flex; gap:30px; flex-wrap:wrap; }
        .detail-poster { width:200px; border-radius:12px; border:1px solid var(--border); }
        .detail-info { flex:1; min-width:250px; }
        .review-item { padding:15px; border-bottom:1px solid var(--border); margin-bottom:10px; }
        .review-user { font-weight:bold; color:var(--accent); font-size:14px; }
        .review-form textarea { width:100%; height:80px; background:var(--input-bg); border:1px solid var(--border); border-radius:8px; padding:10px; color:var(--text-main); margin-bottom:10px; }
        .loading { text-align:center; font-style:italic; color:var(--text-muted); padding:50px; }
    </style>
</head>
<body>

<nav>
    <div style="font-size:24px; font-weight:900; color:var(--accent);">🎬 MOVIEBASE</div>
    <div style="display:flex; gap:15px;">
        <button onclick="openModal('favModal')" class="btn btn-primary">❤️ Collection <span id="fav-cnt" style="background:rgba(255,255,255,0.2); padding:2px 8px; border-radius:10px; font-size:11px;"><?= count($favorites_list) ?></span></button>
        <button onclick="toggleTheme()" class="btn btn-ghost">🌓</button>
        <a href="../public/logout.php" class="btn btn-ghost" style="color:var(--danger); text-decoration:none;">Logout</a>
    </div>
</nav>

<div class="filter-section">
    <input type="text" id="sInput" class="filter-input" placeholder="Search movies, cast, genres..." autocomplete="off">
</div>

<div class="movie-grid" id="movie-grid">
    <?php foreach ($movies as $m): $mid = $m['id']; $isFav = in_array($mid, $fav_ids_arr); ?>
        <div class="card">
            <img src="../public/uploads/<?= h($m['poster_path']?:'default.jpg') ?>" class="poster" onclick="openDetails(<?= $mid ?>)" onerror="this.onerror=null;this.src='../public/uploads/default.jpg'">
            <div class="card-content">
                <div class="title" onclick="openDetails(<?= $mid ?>)"><?= h($m['title']) ?></div>
                <div class="meta"><?= h($m['release_year']) ?> • <?= h($m['genre_list']) ?></div>
                <div class="rating-box" id="rb-<?= $mid ?>">
                    <div class="stars"><?php $r=round($m['avg_rating']); for($i=1;$i<=5;$i++): ?><span class="<?= $i<=$r?'active':'' ?>" onclick="rate(<?= $mid ?>, <?= $i ?>)">★</span><?php endfor; ?></div>
                    <span class="user-count">★ <?= round($m['avg_rating'], 1) ?></span>
                </div>
                <button id="fav-btn-<?= $mid ?>" onclick="fav(<?= $mid ?>)" class="btn-fav <?= $isFav?'btn-saved':'' ?>"><?= $isFav?'In Collection':'♥ Add to Collection' ?></button>
                <button class="btn-review" onclick="openRev(<?= $mid ?>, '<?= h($m['title']) ?>')">💬 Reviews</button>
            </div>
            <div id="rd-<?= $mid ?>" style="display:none;"><?php if(isset($all_reviews[$mid])): foreach($all_reviews[$mid] as $rv): ?><div class="review-item"><div class="review-user"><?=h($rv['username'])?></div><div class="review-text"><?=h($rv['review_text'])?></div></div><?php endforeach; endif; ?></div>
        </div>
    <?php endforeach; ?>
</div>

<div id="favModal" class="modal-overlay" onclick="if(event.target==this)closeModal('favModal')">
    <div class="modal-container">
        <div class="modal-header">
            <h3>My Collection</h3>
            <button onclick="closeModal('favModal')" class="btn-ghost">X</button>
        </div>
        <div class="modal-body">
            <?php if(empty($favorites_list)): ?>
                <div style="text-align:center; padding:40px; color:var(--text-muted);">Your collection is empty.</div>
            <?php else: ?>
                <div class="fav-grid">
                    <?php foreach($favorites_list as $f): ?>
                        <div class="fav-card" id="fav-card-<?= $f['id'] ?>">
                            <div class="fav-remove" onclick="removeFromCollection(<?= $f['id'] ?>)" title="Remove">✕</div>
                            <img src="../public/uploads/<?= h($f['poster_path']?:'default.jpg') ?>" class="fav-poster" onclick="closeModal('favModal'); openDetails(<?= $f['id'] ?>)" onerror="this.src='../public/uploads/default.jpg'">
                            <div class="fav-info">
                                <div class="fav-title"><?= h($f['title']) ?></div>
                                <div class="fav-year"><?= h($f['release_year']) ?></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div id="revModal" class="modal-overlay" onclick="if(event.target==this)closeModal('revModal')"><div class="modal-container"><div class="modal-header"><h3 id="rmTitle">Reviews</h3><button onclick="closeModal('revModal')" class="btn-ghost">X</button></div><div class="modal-body"><div class="review-form"><textarea id="rvText" placeholder="Write review..."></textarea><button onclick="postRev()" class="btn btn-primary" style="width:100%">Post</button></div><div id="rvList" style="margin-top:20px;"></div></div></div></div>

<div id="detailsModal" class="modal-overlay" onclick="if(event.target==this)closeModal('detailsModal')"><div class="modal-container"><div class="modal-header"><h3>Movie Details</h3><button onclick="closeModal('detailsModal')" class="btn-ghost">X</button></div><div class="modal-body" id="dmBody"><div class="loading">Loading details...</div></div></div></div>

<script>
    const CSRF_TOKEN = "<?= $_SESSION['csrf_token']; ?>";
    const USER_FAVS = <?= json_encode($fav_ids_arr ?? []) ?>;

    // === SEARCH LOGIC ===
    document.getElementById('sInput').addEventListener('input', function(e) {
        const term = e.target.value.trim();
        const grid = document.getElementById('movie-grid');

        if (term.length === 0) { location.reload(); return; }

        fetch(`../api/search_movies.php?q=${encodeURIComponent(term)}`)
            .then(async response => {
                if (!response.ok) throw new Error("API Error: " + response.statusText);
                return response.json(); 
            })
            .then(data => {
                grid.innerHTML = '';
                if (data.length === 0) {
                    grid.innerHTML = '<p style="text-align:center;width:100%;color:gray;grid-column:1/-1;padding:20px;">No movies found.</p>';
                    return;
                }

                data.forEach(m => {
                    const isFav = USER_FAVS.includes(m.id);
                    const poster = m.poster_path ? `../public/uploads/${m.poster_path}` : '../public/uploads/default.jpg';
                    const rating = parseFloat(m.rating || 0);
                    const ratingRound = Math.round(rating);

                    let starsHtml = '';
                    for(let i=1; i<=5; i++) {
                        starsHtml += `<span class="${i<=ratingRound?'active':''}" style="cursor:pointer;" onclick="rate(${m.id}, ${i})">★</span>`;
                    }

                    const html = `
                    <div class="card">
                        <img src="${poster}" class="poster" onclick="openDetails(${m.id})" onerror="this.src='../public/uploads/default.jpg'">
                        <div class="card-content">
                            <div class="title" onclick="openDetails(${m.id})">${escapeHtml(m.title)}</div>
                            <div class="meta">${escapeHtml(m.release_year)} • ${escapeHtml(m.genre_list)}</div>
                            <div class="rating-box" id="rb-${m.id}">
                                <div class="stars">${starsHtml}</div>
                                <span class="user-count">★ ${rating.toFixed(1)}</span>
                            </div>
                            <button id="fav-btn-${m.id}" onclick="fav(${m.id})" class="btn-fav ${isFav?'btn-saved':''}">${isFav?'In Collection':'♥ Add to Collection'}</button>
                            <button class="btn-review" onclick="openRev(${m.id}, '${escapeHtml(m.title)}')">💬 Reviews</button>
                        </div>
                        <div id="rd-${m.id}" style="display:none;"></div> 
                    </div>`;
                    grid.innerHTML += html;
                });
            })
            .catch(error => { console.error(error); });
    });

    function escapeHtml(text) { 
        if (text === null || text === undefined) return '';
        return String(text).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;"); 
    }

    async function postData(data) {
        data.append('csrf_token', CSRF_TOKEN);
        try {
            let res = await fetch('dashboard.php', { method:'POST', body:data });
            return await res.json();
        } catch(e) { console.error(e); return null; }
    }

    async function openDetails(id) {
        openModal('detailsModal');
        document.getElementById('dmBody').innerHTML = '<div class="loading">Loading details...</div>';
        let fd = new FormData(); fd.append('fetch_movie_id', id);
        let res = await postData(fd);
        if(res && res.success) {
            let m = res.data;
            let html = `
                <div class="detail-layout">
                    <img src="../public/uploads/${m.poster}" class="detail-poster" onerror="this.src='../public/uploads/default.jpg'">
                    <div class="detail-info">
                        <h2 style="color:var(--accent); margin-bottom:5px;">${m.title}</h2>
                        <div style="color:var(--text-muted); font-size:14px; font-weight:bold;">${m.year} • ${m.genre}</div>
                        <div style="margin:10px 0; color:#fbbf24; font-size:18px;">★ ${m.avg} (${m.count} ratings)</div>
                        <div class="detail-cast">Cast: ${m.cast}</div>
                        <div class="detail-desc">${m.desc}</div>
                        <a href="../public/movie_details.php?id=${m.id}" style="color:var(--accent); font-size:12px; margin-top:10px; display:inline-block;">Open in new tab ↗</a>
                        <div style="display:flex; gap:10px; margin-top:20px;">
                            <button id="dmFavBtn" class="btn btn-primary" style="flex:1">${m.is_fav ? 'In Collection' : 'Add to Collection'}</button>
                            <button onclick="closeModal('detailsModal'); openRev(${m.id}, '${m.title}')" class="btn btn-ghost" style="flex:1">Write Review</button>
                        </div>
                    </div>
                </div>`;
            document.getElementById('dmBody').innerHTML = html;
            let btn = document.getElementById('dmFavBtn');
            btn.style.opacity = m.is_fav ? "0.6" : "1";
            btn.onclick = () => { fav(id); setTimeout(() => openDetails(id), 100); };
        }
    }

    async function removeFromCollection(id) {
        const card = document.getElementById('fav-card-' + id);
        if(card) {
            card.style.opacity = '0';
            setTimeout(() => card.remove(), 200);
        }
        await fav(id);
    }

    async function fav(id) {
        let fd = new FormData(); fd.append('fav_movie_id', id);
        let d = await postData(fd);
        if(d && d.success) {
            document.getElementById('fav-cnt').innerText = d.total;
            let btn = document.getElementById('fav-btn-'+id);
            if(btn) {
                if(d.status==='added') { btn.classList.add('btn-saved'); btn.innerText='In Collection'; } 
                else { btn.classList.remove('btn-saved'); btn.innerText='♥ Add to Collection'; }
            }
        }
    }

    async function rate(id, val) {
        let fd = new FormData(); fd.append('rate_movie_id', id); fd.append('rating_val', val);
        let d = await postData(fd);
        
        if(d && d.success) {
            const box = document.getElementById('rb-' + id);
            const stars = box.querySelectorAll('.stars span');
            stars.forEach((s, i) => {
                s.classList.toggle('active', i < Math.round(d.avg));
            });
            const countSpan = box.querySelector('.user-count');
            if(countSpan) {
                countSpan.innerText = '★ ' + d.avg;
            }
        }
    }

    async function openRev(id, title) { 
        curId = id; 
        document.getElementById('rmTitle').innerText = title; 
        openModal('revModal');
        const hiddenDiv = document.getElementById('rd-'+id);
        const list = document.getElementById('rvList');
        if (!hiddenDiv || hiddenDiv.innerHTML.trim() === '') {
             list.innerHTML = '<div class="loading" style="padding:20px">Loading reviews...</div>';
             let fd = new FormData(); fd.append('fetch_reviews_id', id);
             let res = await postData(fd);
             if(res && res.success) {
                 list.innerHTML = res.html;
                 if(hiddenDiv) hiddenDiv.innerHTML = res.html;
             } else { list.innerHTML = 'Error loading reviews.'; }
        } else { list.innerHTML = hiddenDiv.innerHTML; }
    }

    async function postRev() {
        let txt = document.getElementById('rvText').value; if(!txt.trim()) return;
        let fd = new FormData(); fd.append('review_movie_id', curId); fd.append('review_text', txt);
        let d = await postData(fd);
        if(d && d.success) {
            document.getElementById('rvText').value = '';
            let html = `<div class="review-item"><div class="review-user">${d.user}</div><div class="review-text">${d.text}</div></div>`;
            document.getElementById('rvList').insertAdjacentHTML('afterbegin', html);
        }
    }

    function openModal(id){ document.getElementById(id).classList.add('active'); }
    function closeModal(id){ document.getElementById(id).classList.remove('active'); }
    function resetFilters(){ document.getElementById('sInput').value=''; location.reload(); }
    
    function toggleTheme(){ 
        let next = document.documentElement.getAttribute('data-theme')==='dark'?'light':'dark'; 
        document.documentElement.setAttribute('data-theme', next); 
        localStorage.setItem('theme', next); 
    }
    if(localStorage.getItem('theme')) document.documentElement.setAttribute('data-theme', localStorage.getItem('theme'));
</script>
</body>
</html>