<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Netflix DB</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<nav>
    <a href="dashboard.php" class="logo">NETFLIX DB</a>
    <div class="nav-links">
        <?php if(isset($_SESSION['user_id'])): ?>
            <span style="color:var(--text-gray); margin-right:15px;">
                <?= htmlspecialchars($_SESSION['username']) ?>
            </span>
            <a href="dashboard.php">Home</a>
            <a href="view_movies.php">List View</a>
            <a href="../logout.php" class="btn-red" style="padding:5px 10px;">Logout</a>
        <?php endif; ?>
    </div>
</nav>