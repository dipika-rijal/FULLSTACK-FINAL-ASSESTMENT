<?php
require_once '../config/db.php';
require_once '../includes/functions.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>🎬 MovieBase - Unlimited Movies</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', sans-serif; }
        body { background: #0f172a; color: #e2e8f0; min-height: 100vh; overflow-x: hidden; }

        /* Navigation */
        .navbar {
            position: absolute; top: 0; width: 100%; display: flex; justify-content: space-between;
            align-items: center; padding: 30px 60px; z-index: 100;
        }
        .nav-logo { font-size: 32px; font-weight: 800; color: #60a5fa; text-decoration: none; letter-spacing: -1px; }
        .btn-join-top {
            background: linear-gradient(45deg, #420c52, #2563eb); color: white; padding: 12px 30px;
            border-radius: 50px; font-weight: 700; text-decoration: none; transition: 0.3s;
            box-shadow: 0 4px 15px rgba(59, 130, 246, 0.3);
        }
        .btn-join-top:hover { transform: scale(1.05); box-shadow: 0 6px 20px rgba(59, 130, 246, 0.5); }

        /* Hero Section */
        .hero { 
            position: relative; height: 80vh; 
            background-image: linear-gradient(rgba(12, 14, 17, 0.6), #08090b), url('backgroundImage.jpg'); 
            background-size: cover; background-position: center;
            display: flex; flex-direction: column; justify-content: center; align-items: center;
            text-align: center; padding: 0 20px;
        }
        h1 {
            font-size: clamp(2.5rem, 7vw, 4.5rem); color: white; max-width: 1000px;
            margin-bottom: 20px; font-weight: 900; line-height: 1.1;
        }
        .tagline { font-size: 24px; margin-bottom: 40px; color: #cbd5e1; }

        /* Search Bar Styles */
        .search-wrapper { width: 100%; max-width: 600px; position: relative; }
        .search-input {
            width: 100%; padding: 20px 30px; border-radius: 50px; border: none;
            font-size: 18px; background: rgba(255, 255, 255, 0.1); backdrop-filter: blur(10px);
            color: white; border: 1px solid rgba(255, 255, 255, 0.2); outline: none; transition: 0.3s;
        }
        .search-input:focus { background: rgba(255, 255, 255, 0.2); border-color: #60a5fa; box-shadow: 0 0 20px rgba(96, 165, 250, 0.3); }
        .search-input::placeholder { color: #94a3b8; }

        /* Features */
        .features { 
            display: grid; grid-template-columns: repeat(4, 1fr); gap: 25px; 
            max-width: 1300px; margin: -80px auto 80px; padding: 0 20px; 
            position: relative; z-index: 10;
        }
        .feature-card { 
            background: rgba(0, 0, 0, 0.8); padding: 40px 20px; border-radius: 24px; 
            text-align: center; backdrop-filter: blur(15px); 
            border: 1px solid rgba(255, 255, 255, 0.08); transition: 0.4s;
        }
        .feature-card:hover { transform: translateY(-10px); border-color: #60a5fa; background: rgba(30, 41, 59, 0.95); }
        .feature-icon { font-size: 44px; margin-bottom: 20px; display: block; }
        .feature-card h3 { font-size: 22px; margin-bottom: 10px; color: #fff; }
        .feature-card p { color: #94a3b8; font-size: 15px; line-height: 1.5; }

        /* Search Results Grid */
        #search-results {
            display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 25px; max-width: 1300px; margin: 40px auto; padding: 0 20px; display: none;
        }
        .movie-card { background: #1e293b; border-radius: 12px; overflow: hidden; transition: 0.3s; }
        .movie-card:hover { transform: scale(1.03); box-shadow: 0 10px 30px rgba(0,0,0,0.5); }
        .poster { width: 100%; height: 300px; object-fit: cover; }
        .info { padding: 15px; }
        .m-title { font-weight: bold; margin-bottom: 5px; color: white; }
        .m-meta { font-size: 12px; color: #94a3b8; display: flex; justify-content: space-between; }

        @media (max-width: 1100px) { .features { grid-template-columns: repeat(2, 1fr); } }
        @media (max-width: 650px) { 
            .features { grid-template-columns: 1fr; } 
            .navbar { padding: 20px; }
            h1 { font-size: 2.5rem; }
        }
    </style>
</head>
<body>

<nav class="navbar">
    <a href="index.php" class="nav-logo">🎬 MovieBase</a>
    <a href="login.php" class="btn-join-top">Login / Join</a>
</nav>

<div class="hero">
    <h1>Unlimited movies, TV shows, and more.</h1>
    <p class="tagline">Your ultimate movie discovery platform</p>
    
    <div class="search-wrapper">
        <input type="text" id="publicSearch" class="search-input" placeholder="Search for movies, actors, genres...">
    </div>
</div>

<div id="search-results"></div>

<div class="features" id="features-section">
    <div class="feature-card">
        <span class="feature-icon">🔍</span>
        <h3>Smart Search</h3>
        <p>Find any movie instantly with our live Ajax search</p>
    </div>
    <div class="feature-card">
        <span class="feature-icon">⭐</span>
        <h3>Top Rated</h3>
        <p>Explore the highest rated films from our database</p>
    </div>
    <div class="feature-card">
        <span class="feature-icon">🎭</span>
        <h3>Genres</h3>
        <p>Action, Drama, Sci-Fi—browse what you love</p>
    </div>
    <div class="feature-card">
        <span class="feature-icon">👥</span>
        <h3>Cast Info</h3>
        <p>Full cast and crew details for every production</p>
    </div>
</div>

<script>
    // AJAX SEARCH LOGIC
    const searchInput = document.getElementById('publicSearch');
    const resultsGrid = document.getElementById('search-results');
    const featuresSection = document.getElementById('features-section');

    searchInput.addEventListener('input', function(e) {
        const term = e.target.value.trim();

        if (term.length === 0) {
            resultsGrid.style.display = 'none';
            featuresSection.style.display = 'grid'; // Show features again
            return;
        }

        // Call Secure API
        fetch(`../api/search_movies.php?q=${encodeURIComponent(term)}`)
            .then(response => response.json())
            .then(data => {
                // Toggle UI
                featuresSection.style.display = 'none'; // Hide features to show results
                resultsGrid.style.display = 'grid';
                resultsGrid.innerHTML = '';

                if (data.length === 0) {
                    resultsGrid.innerHTML = '<p style="text-align:center; color:#94a3b8; grid-column:1/-1; padding:40px;">No movies found matching your search.</p>';
                    return;
                }

                data.forEach(movie => {
                    const poster = movie.poster_path ? `../public/uploads/${movie.poster_path}` : '../public/uploads/default.jpg';
                    const rating = parseFloat(movie.rating).toFixed(1);
                    
                    // Secure HTML generation
                    const html = `
                        <div class="movie-card">
                            <img src="${poster}" class="poster" onerror="this.src='../public/uploads/default.jpg'">
                            <div class="info">
                                <div class="m-title">${escapeHtml(movie.title)}</div>
                                <div class="m-meta">
                                    <span>${movie.release_year}</span>
                                    <span style="color:#fbbf24">★ ${rating}</span>
                                </div>
                            </div>
                        </div>
                    `;
                    resultsGrid.innerHTML += html;
                });
            });
    });

    function escapeHtml(text) {
        if (!text) return '';
        return text.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;").replace(/"/g, "&quot;").replace(/'/g, "&#039;");
    }
</script>

</body>
</html>