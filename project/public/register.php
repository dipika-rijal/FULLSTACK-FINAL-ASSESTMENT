<?php
// 1. Config & Sessions
require_once '../config/db.php';
require_once '../includes/functions.php'; // Required for h() helper

$error = "";
$success = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 2. CSRF Protection (Mandatory Security)
    $token = filter_input(INPUT_POST, 'csrf_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    if (!$token || $token !== $_SESSION['csrf_token']) {
        die("CSRF validation failed. Please refresh the page.");
    }

    // 3. Input Sanitization
    // We sanitize the username to remove any HTML tags or script injection attempts
    $username = trim(filter_input(INPUT_POST, 'username', FILTER_SANITIZE_SPECIAL_CHARS));
    $password = $_POST['password'];

    // 4. Input Validation
    if (empty($username) || empty($password)) {
        $error = "Please fill in all fields.";
    } elseif (strlen($password) < 6) {
        // Basic password strength check
        $error = "Password must be at least 6 characters long.";
    } else {
        try {
            // Check if user exists
            $check = $pdo->prepare("SELECT id FROM users WHERE username = ?");
            $check->execute([$username]);

            if ($check->rowCount() > 0) {
                $error = "Username already exists.";
            } else {
                $pdo->beginTransaction();

                // 5. Secure Password Hashing
                $hashed = password_hash($password, PASSWORD_DEFAULT);

                // Insert User
                $stmt = $pdo->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, 'user')");
                $stmt->execute([$username, $hashed]);
                
                $new_id = $pdo->lastInsertId();

                
              

                $pdo->commit();
                $success = "Account created! <a href='login.php' style='color:#60a5fa;'>Login here</a>";
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            // Log the error internally, show generic message to user
            error_log("Registration Error: " . $e->getMessage());
            $error = "A system error occurred. Please try again later.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Join MovieBase</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', sans-serif; }
        body { 
            background: #000; 
            background-image: linear-gradient(rgba(0,0,0,0.8), rgba(0,0,0,0.8)), url('../public/BackgroundImage.jpg');
            background-size: cover;
            display: flex; justify-content: center; align-items: center; min-height: 100vh;
        }
        .card { 
            background: #101217; padding: 50px; border-radius: 20px; width: 100%; max-width: 450px;
            border: 1px solid rgba(255,255,255,0.1); text-align: center; box-shadow: 0 20px 50px rgba(0,0,0,0.5);
        }
        h2 { color: #fff; font-size: 32px; margin-bottom: 20px; }
        input { 
            width: 100%; padding: 15px; margin-bottom: 20px; border-radius: 10px; 
            border: 1px solid #334155; background: #1e293b; color: #fff; font-size: 16px; outline: none; transition: 0.3s;
        }
        input:focus { border-color: #60a5fa; background: #0f172a; }
        .btn { 
            width: 100%; padding: 15px; border: none; border-radius: 10px; 
            background: linear-gradient(45deg, #2563eb, #ab5f82); color: white; 
            font-weight: 700; cursor: pointer; font-size: 18px; transition: 0.3s;
        }
        .btn:hover { transform: translateY(-2px); filter: brightness(1.2); }
        .error { color: #f87171; background: rgba(248,113,113,0.1); padding: 10px; border-radius: 5px; margin-bottom: 20px; }
        .success { color: #4ade80; background: rgba(74,222,128,0.1); padding: 10px; border-radius: 5px; margin-bottom: 20px; }
    </style>
</head>
<body>
    <div class="card">
        <h2>Join MovieBase</h2>
        
        <?php if($error): ?> 
            <div class="error"><?= h($error) ?></div> 
        <?php endif; ?>
        
        <?php if($success): ?> 
            <div class="success"><?= $success ?></div> 
        <?php endif; ?>
        
        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">

            <input type="text" name="username" placeholder="Username" required>
            <input type="password" name="password" placeholder="Password (Min 6 chars)" required>
            <button type="submit" class="btn">CREATE ACCOUNT</button>
        </form>
        
        <p style="margin-top:20px; color:#94a3b8;">Already a member? <a href="login.php" style="color:#60a5fa; text-decoration:none;">Log In</a></p>
    </div>
</body>
</html>