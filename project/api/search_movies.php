<?php
// 1. Load Config
require_once '../config/db.php';

// 2. Sanitize Input
$q = filter_input(INPUT_GET, 'q', FILTER_SANITIZE_FULL_SPECIAL_CHARS) ?? '';

// Return empty if no search term
if (empty($q)) {
    header('Content-Type: application/json');
    echo json_encode([]);
    exit;
}

// 3. Robust Search Query
// We use a SUBQUERY (the inner SELECT) to calculate Ratings, Favorites, and Genres first.
// Then the outer SELECT searches through those results.
$sql = "SELECT * FROM (
            SELECT 
                m.id, 
                m.title, 
                m.description, 
                m.cast, 
                m.release_year, 
                m.poster_path,
                COALESCE(AVG(r.rating), 0) as rating, 
                COUNT(DISTINCT f.user_id) as fav_count,
                GROUP_CONCAT(DISTINCT g.name SEPARATOR ', ') as genre_list
            FROM movies m
            LEFT JOIN ratings r ON m.id = r.movie_id
            LEFT JOIN favorites f ON m.id = f.movie_id
            LEFT JOIN movie_genre mg ON m.id = mg.movie_id
            LEFT JOIN genres g ON mg.genre_id = g.id
            GROUP BY m.id
        ) as search_table
        WHERE 
            title LIKE ? 
            OR description LIKE ? 
            OR cast LIKE ? 
            OR release_year LIKE ? 
            OR genre_list LIKE ?
            OR rating LIKE ?      -- Searches for Rating (e.g. '4.0')
            OR fav_count LIKE ?   -- Searches for Fav Count (e.g. '2')
        LIMIT 20";

// 4. Execute Securely
$stmt = $pdo->prepare($sql);
$term = "%$q%";
// Bind the same term to all 7 search conditions
$stmt->execute([$term, $term, $term, $term, $term, $term, $term]);

// 5. Return JSON
header('Content-Type: application/json');
echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
?>