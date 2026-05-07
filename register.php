<?php
include 'config/db.php';
include 'includes/game_helpers.php';
cm_ensure_game_schema($conn);
$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = $_POST['username'];
    // 使用 password_hash 進行加密
    $password = password_hash($_POST['password'], PASSWORD_DEFAULT);

    $count = $conn->query("SELECT COUNT(*) AS total FROM users")->fetch_assoc()['total'] ?? 0;
    $role = ((int)$count === 0) ? 'admin' : 'student';

    $stmt = $conn->prepare("INSERT INTO users (username, password, role) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $username, $password, $role);

    if ($stmt->execute()) {
        $message = "<p style='color: #10b981;'>Registration successful! <a href='login.php'>Login here</a></p>";
    } else {
        $message = "<p style='color: #ef4444;'>Error: Username might already exist.</p>";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Register | CasaMeltDown</title>
    <link rel="stylesheet" href="assets/theme.css">
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #0f172a; color: white; display: flex; justify-content: center; align-items: center; height: 100vh; }
        .auth-card { background: #1e293b; padding: 30px; border-radius: 12px; width: 350px; border: 1px solid #334155; }
        input { width: 100%; padding: 10px; margin: 10px 0; border-radius: 6px; border: 1px solid #334155; background: #0f172a; color: white; box-sizing: border-box; }
        button { width: 100%; padding: 10px; background: #3b82f6; color: white; border: none; border-radius: 6px; cursor: pointer; }
    </style>
</head>
<body>
    <div class="auth-card">
        <h2>Create Account</h2>
        <?php echo $message; ?>
        <form method="POST">
            <input type="text" name="username" placeholder="Username" required>
            <input type="password" name="password" placeholder="Password" required>
            <button type="submit">Register</button>
        </form>
        <p style="font-size: 0.8em; text-align: center;">Already have an account? <a href="login.php" style="color: #3b82f6;">Login</a></p>
    </div>
</body>
</html>
