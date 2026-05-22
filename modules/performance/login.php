<?php
session_start();
include 'connection.php'; // must define $conn = new mysqli(...)

// --- Check Remember Me Token ---
if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_token'])) {
    $token = $_COOKIE['remember_token'];

    $stmt = $conn->prepare("
        SELECT u.*, e.department, e.first_name, e.last_name 
        FROM user_accounts u 
        LEFT JOIN em_employee e ON u.employee_id = e.employee_id 
        WHERE u.remember_token = ? AND u.remember_token IS NOT NULL
    ");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $result = $stmt->get_result();
    $user = $result->fetch_assoc();

    if ($user) {
        $role = ($user['department'] === 'HR/STAFF') ? 'admin' : 'employee';

        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['username'] = trim($user['first_name'] . ' ' . $user['last_name']);
        $_SESSION['employee_id'] = $user['employee_id'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['role'] = $role;
        $_SESSION['department'] = $user['department'];
        $_SESSION['full_name'] = trim($user['first_name'] . ' ' . $user['last_name']);

        header("Location: index.php");
        exit();
    } else {
        // Invalid token → clear cookie
        setcookie('remember_token', '', time() - 3600, '/', '', true, true);
    }
}

// --- Login Attempt Limits ---
if (!isset($_SESSION['attempts'])) $_SESSION['attempts'] = 0;
if (!isset($_SESSION['last_attempt_time'])) $_SESSION['last_attempt_time'] = 0;

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $lockout_time = 30;

    if ($_SESSION['attempts'] >= 3 && (time() - $_SESSION['last_attempt_time']) < $lockout_time) {
        $remaining = $lockout_time - (time() - $_SESSION['last_attempt_time']);
        $message = "⏳ Too many attempts. Please wait $remaining seconds.";
    } else {
        $identifier = trim($_POST['identifier']); // Can be email or employee_id
        $password = trim($_POST['password']);
        $remember = isset($_POST['remember']);

        // Check whether it's email or employee_id
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            $stmt = $conn->prepare("
                SELECT u.*, e.department, e.first_name, e.last_name 
                FROM user_accounts u 
                LEFT JOIN em_employee e ON u.employee_id = e.employee_id 
                WHERE u.email = ?
            ");
        } else {
            $stmt = $conn->prepare("
                SELECT u.*, e.department, e.first_name, e.last_name 
                FROM user_accounts u 
                LEFT JOIN em_employee e ON u.employee_id = e.employee_id 
                WHERE u.employee_id = ?
            ");
        }

        $stmt->bind_param("s", $identifier);
        $stmt->execute();
        $result = $stmt->get_result();
        $user = $result->fetch_assoc();

        if ($user && $password === $user['password']) {
            // Reset attempts
            $_SESSION['attempts'] = 0;
            $_SESSION['last_attempt_time'] = 0;

            $role = ($user['department'] === 'HR/STAFF') ? 'admin' : 'employee';

            // Store session data
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = trim($user['first_name'] . ' ' . $user['last_name']);
            $_SESSION['employee_id'] = $user['employee_id'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $role;
            $_SESSION['department'] = $user['department'];
            $_SESSION['full_name'] = trim($user['first_name'] . ' ' . $user['last_name']);

            // Handle "Remember Me"
            if ($remember) {
                $token = bin2hex(random_bytes(32));
                $stmt = $conn->prepare("UPDATE user_accounts SET remember_token = ? WHERE user_id = ?");
                $stmt->bind_param("si", $token, $user['user_id']);
                $stmt->execute();

                setcookie('remember_token', $token, time() + (30 * 24 * 60 * 60), '/', '', true, true);
            } else {
                $stmt = $conn->prepare("UPDATE user_accounts SET remember_token = NULL WHERE user_id = ?");
                $stmt->bind_param("i", $user['user_id']);
                $stmt->execute();

                if (isset($_COOKIE['remember_token'])) {
                    setcookie('remember_token', '', time() - 3600, '/', '', true, true);
                }
            }

            header("Location: index.php");
            exit();
        } else {
            $_SESSION['attempts']++;
            $_SESSION['last_attempt_time'] = time();
            $message = "❌ Invalid login credentials. Attempt {$_SESSION['attempts']} of 3.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bestlink College HR - Login</title>
    <link rel="stylesheet" href="login.css">
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <h1>Bestlink College HR</h1>
            <p>Welcome back! Please log in to continue.</p>

            <?php if (!empty($message)) : ?>
                <p class="error-message"><?= htmlspecialchars($message) ?></p>
            <?php endif; ?>

            <form method="POST" action="login.php">
                <div class="form-group">
                    <label for="identifier">Email or Employee ID</label>
                    <input type="text" id="identifier" name="identifier"
                           value="<?= isset($_POST['identifier']) ? htmlspecialchars($_POST['identifier']) : '' ?>"
                           placeholder="Enter your Email or Employee ID" required>
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password"
                           placeholder="Enter your password" required>
                </div>
                <div class="form-group checkbox-group">
                    <label>
                        <input type="checkbox" name="remember" id="remember"
                               <?= isset($_COOKIE['remember_token']) ? 'checked' : '' ?>>
                        Remember me for 30 days
                    </label>
                </div>
                <button type="submit" class="btn btn-primary">Login</button>
            </form>

            <p class="login-footer">Forgot your password? <a href="#">Reset it</a></p>
        </div>
    </div>
</body>
</html>
