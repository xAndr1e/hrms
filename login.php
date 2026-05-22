<?php
session_start();
include 'db.php'; 

if (!isset($_SESSION['user_id']) && isset($_COOKIE['remember_token'])) {
    $token = $_COOKIE['remember_token'];
    
    $stmt = $pdo->prepare("SELECT u.*, e.department, e.first_name, e.last_name 
                          FROM user_accounts u 
                          LEFT JOIN em_employee e ON u.employee_id = e.employee_id 
                          WHERE u.remember_token = ? AND u.remember_token IS NOT NULL");
    $stmt->execute([$token]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($user) {
        // Determine role based on department
        $role = 'employee';
        if ($user['department'] === 'HR/STAFF') {
            $role = 'admin';
        } elseif ($user['department'] === 'FACULTY' || $user['department'] === 'LIABILITIES') {
            $role = 'employee';
        }

        $_SESSION['user_id'] = $user['user_id'];
        $_SESSION['username'] = trim($user['first_name'] . ' ' . $user['last_name']); // Display full name
        $_SESSION['employee_id'] = $user['employee_id'];
        $_SESSION['email'] = $user['email'];
        $_SESSION['role'] = $role;
        $_SESSION['department'] = $user['department'];
        $_SESSION['full_name'] = trim($user['first_name'] . ' ' . $user['last_name']);
        
        header("Location: index.php");
        exit();
    } else {
        // Invalid token, clear cookie
        setcookie('remember_token', '', time() - 3600, '/', '', true, true);
    }
}

if (!isset($_SESSION['attempts'])) {
    $_SESSION['attempts'] = 0;
}
if (!isset($_SESSION['last_attempt_time'])) {
    $_SESSION['last_attempt_time'] = 0;
}

$message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $lockout_time = 30;

    if ($_SESSION['attempts'] >= 3 && (time() - $_SESSION['last_attempt_time']) < $lockout_time) {
        $remaining = $lockout_time - (time() - $_SESSION['last_attempt_time']);
        $message = "⏳ Too many attempts. Please wait $remaining seconds.";
    } else {
        $identifier = trim($_POST['identifier']); // Can be email or employee_id
        $password = trim($_POST['password']);
        $remember = isset($_POST['remember']) ? true : false;

        // Check if identifier is email or employee_id
        if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
            // It's an email
            $stmt = $pdo->prepare("SELECT u.*, e.department, e.first_name, e.last_name 
                                  FROM user_accounts u 
                                  LEFT JOIN em_employee e ON u.employee_id = e.employee_id 
                                  WHERE u.email = ?");
        } else {
            // It's an employee_id
            $stmt = $pdo->prepare("SELECT u.*, e.department, e.first_name, e.last_name 
                                  FROM user_accounts u 
                                  LEFT JOIN em_employee e ON u.employee_id = e.employee_id 
                                  WHERE u.employee_id = ?");
        }
        
        $stmt->execute([$identifier]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && $password === $user['password']) {
            // Success - reset attempts
            $_SESSION['attempts'] = 0;
            $_SESSION['last_attempt_time'] = 0;

            // Determine role based on department
            $role = 'employee'; // Default role
            if ($user['department'] === 'HR/STAFF') {
                $role = 'admin';
            } elseif ($user['department'] === 'FACULTY' || $user['department'] === 'LIABILITIES') {
                $role = 'employee';
            }

            // Set session variables
            $_SESSION['user_id'] = $user['user_id'];
            $_SESSION['username'] = trim($user['first_name'] . ' ' . $user['last_name']); // Display full name
            $_SESSION['employee_id'] = $user['employee_id'];
            $_SESSION['email'] = $user['email'];
            $_SESSION['role'] = $role;
            $_SESSION['department'] = $user['department'];
            $_SESSION['full_name'] = trim($user['first_name'] . ' ' . $user['last_name']);
            
            // Handle remember me
            if ($remember) {
                // Generate secure random token
                $token = bin2hex(random_bytes(32));
                
                // Store token in database
                $stmt = $pdo->prepare("UPDATE user_accounts SET remember_token = ? WHERE user_id = ?");
                $stmt->execute([$token, $user['user_id']]);
                
                // Set cookie for 30 days
                setcookie('remember_token', $token, time() + (30 * 24 * 60 * 60), '/', '', true, true);
            } else {
                // Clear remember token if not checked
                $stmt = $pdo->prepare("UPDATE user_accounts SET remember_token = NULL WHERE user_id = ?");
                $stmt->execute([$user['user_id']]);
                
                // Clear cookie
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
    <link rel="stylesheet" href="/demo/styles/login.css">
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
        </div>
    </div>
</body>
</html>