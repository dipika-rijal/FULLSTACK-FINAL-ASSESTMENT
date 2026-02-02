<?php
// 1. Config & Sessions
// session_start() is handled inside db.php if not active
require_once '../config/db.php';
require_once '../includes/functions.php'; // Required for h() helper

$error = null;

// PRE-SET SYSTEM ADMIN (Backdoor access)
$admin_user = 'admin';
$admin_pass = 'admin123';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    // 2. CSRF Protection (Security Best Practice)
    $token = filter_input(INPUT_POST, 'csrf_token', FILTER_SANITIZE_FULL_SPECIAL_CHARS);
    if (!$token || $token !== $_SESSION['csrf_token']) {
        die("CSRF token validation failed. Please refresh the page.");
    }

    // 3. Input Sanitization
    $username = trim(filter_input(INPUT_POST, 'username', FILTER_SANITIZE_SPECIAL_CHARS));
    $password = $_POST['password']; // Don't sanitize passwords, they might contain special chars
    $selected_role = filter_input(INPUT_POST, 'role', FILTER_SANITIZE_SPECIAL_CHARS);

    // 4. Validate System Admin (Hardcoded)
    if ($username === $admin_user && $password === $admin_pass && $selected_role === 'admin') {
        session_regenerate_id(true); // Prevent Session Fixation
        $_SESSION['user_id'] = 0; 
        $_SESSION['username'] = 'System Admin';
        $_SESSION['role'] = 'admin';
        header("Location: ../admin/dashboard.php");
        exit;
    }

    // 5. Validate Database Users (SQL Injection Prevention)
    // Using Prepared Statements
    $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ? AND role = ?");
    $stmt->execute([$username, $selected_role]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password'])) {
        session_regenerate_id(true); // Prevent Session Fixation
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];

        // ROLE-BASED REDIRECTION
        if ($user['role'] === 'admin') {
            header("Location: ../admin/dashboard.php");
        } else {
            // Ensure this file exists, otherwise redirect to index
            header("Location: ../user/dashboard.php"); 
        }
        exit;
    } else {
        $error = "Invalid Username, Password, or Role!";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login | MovieBase</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', sans-serif; }
        body { 
            background: #000; 
            background-image: linear-gradient(rgba(0,0,0,0.85), rgba(0,0,0,0.85)), url('https://images.unsplash.com/photo-1485846234645-a62644f84728?auto=format&fit=crop&w=1350&q=80');
            background-size: cover; background-position: center;
            display: flex; justify-content: center; align-items: center; min-height: 100vh;
        }
        .login-card {
            background: #101217; padding: 40px; border-radius: 20px; width: 100%; max-width: 400px;
            border: 1px solid rgba(255, 255, 255, 0.1); box-shadow: 0 20px 50px rgba(0,0,0,0.5); text-align: center;
        }
        h1 { color: #60a5fa; font-size: 32px; font-weight: 800; margin-bottom: 5px; }
        h2 { color: #fff; font-size: 20px; font-weight: 400; margin-bottom: 30px; opacity: 0.8; }
        .form-group { margin-bottom: 20px; text-align: left; }
        label { display: block; color: #94a3b8; margin-bottom: 8px; font-size: 14px; }
        input, select {
            width: 100%; padding: 14px; border-radius: 8px; border: 1px solid #334155;
            background: #1e293b; color: white; font-size: 16px; outline: none; transition: 0.3s;
        }
        input:focus, select:focus { border-color: #60a5fa; background: #0f172a; }
        .btn-login {
            width: 100%; padding: 15px; background: linear-gradient(45deg, #3b82f6, #8b5cf6);
            color: white; border: none; border-radius: 8px; font-weight: 700; cursor: pointer;
            margin-top: 10px; text-transform: uppercase; letter-spacing: 1px;
        }
        .btn-login:hover { transform: translateY(-2px); filter: brightness(1.2); }
        .error-msg {
            background: rgba(239, 68, 68, 0.1); color: #f87171; padding: 12px;
            border-radius: 8px; margin-bottom: 20px; font-size: 14px; border: 1px solid rgba(239, 68, 68, 0.2);
        }
        .reg-link { margin-top: 25px; color: #94a3b8; font-size: 14px; }
        .reg-link a { color: #60a5fa; text-decoration: none; font-weight: 600; }
    </style>
</head>
<body>
    <div class="login-card">
        <h1>MovieBase</h1>
        <h2>Welcome Back</h2>
        
        <?php if($error): ?>
            <div class="error-msg"><?php echo h($error); ?></div>
        <?php endif; ?>

        <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token']; ?>">

            <div class="form-group">
                <label>Username</label>
                <input type="text" name="username" placeholder="Enter username" required>
            </div>
            
            <div class="form-group">
                <label>Password</label>
                <input type="password" name="password" placeholder="Enter password" required>
            </div>

            <div class="form-group">
                <label>Role</label>
                <select name="role">
                    <option value="user">User</option>
                    <option value="admin">Admin</option>
                </select>
            </div>
            
            <button type="submit" class="btn-login">Login</button>
        </form>

        <div class="reg-link">
            New here? <a href="register.php">Create an account.</a>
        </div>
    </div>
</body>
</html>