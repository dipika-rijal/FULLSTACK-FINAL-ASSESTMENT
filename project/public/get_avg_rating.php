<?php
// Function to get avg rating for a specific movie from a 'ratings' table if you have one
// Or simply return the stored rating from the movies table
function get_movie_rating($pdo, $movie_id) {
    // Calculate the live average from the 'ratings' table
    $stmt = $pdo->prepare("SELECT AVG(rating) FROM ratings WHERE movie_id = ?");
    $stmt->execute([$movie_id]);
    
    // fetchColumn() gets the single calculated number
    $average = $stmt->fetchColumn();

    // If there are ratings, format to 1 decimal (e.g., 4.5). If not, return 0.0
    return $average ? number_format($average, 1) : '0.0';
}