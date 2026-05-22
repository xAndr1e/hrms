<?php
session_start();
include 'db.php'; // $pdo connection

// Check for remember me token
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
    <style>
        :root {
            --bg-primary: #0f0f23;
            --bg-secondary: #1a1a2e;
            --bg-tertiary: #16213e;
            --bg-card: #252545;
            --text-primary: #ffffff;
            --text-secondary: #b8b8d4;
            --text-muted: #8b8ba7;
            --accent: #00d9ff;
            --accent-hover: #00bfef;
            --success: #00ff88;
            --danger: #ff4757;
            --warning: #ffa502;
            --border: #3a3a5c;
            --shadow: rgba(0, 0, 0, 0.5);
            --gradient: linear-gradient(135deg, var(--accent), #6c5ce7);
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .login-container {
            width: 100%;
            max-width: 450px;
        }

        .login-card {
            background: var(--bg-card);
            border-radius: 16px;
            padding: 40px;
            box-shadow: 0 8px 32px var(--shadow);
            border: 1px solid var(--border);
        }

        .login-card h1 {
            font-size: 28px;
            margin-bottom: 12px;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            text-align: center;
        }

        .login-card > p {
            color: var(--text-secondary);
            text-align: center;
            margin-bottom: 30px;
            font-size: 14px;
        }

        .error-message {
            background: rgba(255, 71, 87, 0.1);
            border: 1px solid var(--danger);
            border-radius: 8px;
            padding: 12px;
            color: var(--danger) !important;
            margin-bottom: 20px;
            font-size: 14px;
            text-align: center;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-group label {
            display: block;
            color: var(--text-secondary);
            font-size: 14px;
            font-weight: 500;
            margin-bottom: 8px;
        }

        .form-group input[type="text"],
        .form-group input[type="password"] {
            width: 100%;
            padding: 12px 16px;
            background: var(--bg-tertiary);
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--text-primary);
            font-size: 15px;
            transition: all 0.3s ease;
        }

        .form-group input[type="text"]:focus,
        .form-group input[type="password"]:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(0, 217, 255, 0.1);
        }

        .form-group input::placeholder {
            color: var(--text-muted);
        }

        /* Checkbox Group Styles */
        .checkbox-group {
            display: flex;
            align-items: center;
            margin-bottom: 20px;
        }

        .checkbox-group label {
            display: flex;
            align-items: center;
            cursor: pointer;
            font-size: 14px;
            color: var(--text-secondary);
            font-weight: 400;
            margin-bottom: 0;
            user-select: none;
        }

        .checkbox-group input[type="checkbox"] {
            width: 18px;
            height: 18px;
            margin-right: 10px;
            cursor: pointer;
            accent-color: var(--accent);
            border-radius: 4px;
        }

        .checkbox-group input[type="checkbox"]:focus {
            outline: 2px solid var(--accent);
            outline-offset: 2px;
        }

        .checkbox-group label:hover {
            color: var(--text-primary);
        }

        /* Custom Checkbox (Optional - for more control) */
        .checkbox-group input[type="checkbox"] {
            appearance: none;
            -webkit-appearance: none;
            width: 18px;
            height: 18px;
            border: 2px solid var(--border);
            border-radius: 4px;
            background: var(--bg-tertiary);
            cursor: pointer;
            position: relative;
            transition: all 0.3s ease;
        }

        .checkbox-group input[type="checkbox"]:checked {
            background: var(--accent);
            border-color: var(--accent);
        }

        .checkbox-group input[type="checkbox"]:checked::after {
            content: '✓';
            position: absolute;
            color: var(--bg-primary);
            font-size: 14px;
            font-weight: bold;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }

        .checkbox-group input[type="checkbox"]:hover {
            border-color: var(--accent);
        }

        .btn {
            width: 100%;
            padding: 14px;
            border: none;
            border-radius: 8px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-primary {
            background: var(--gradient);
            color: var(--text-primary);
            box-shadow: 0 4px 16px rgba(0, 217, 255, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 217, 255, 0.4);
        }

        .btn-primary:active {
            transform: translateY(0);
        }

        .login-footer {
            text-align: center;
            margin-top: 24px;
            color: var(--text-muted);
            font-size: 14px;
        }

        .login-footer a {
            color: var(--accent);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.3s ease;
        }

        .login-footer a:hover {
            color: var(--accent-hover);
            text-decoration: underline;
        }

        /* Responsive */
        @media (max-width: 480px) {
            .login-card {
                padding: 30px 24px;
            }
            
            .login-card h1 {
                font-size: 24px;
            }
        }
    </style>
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