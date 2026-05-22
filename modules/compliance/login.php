<?php
session_start();
// Redirect if already logged in
if (isset($_SESSION['user']) && $_SESSION['user']['logged_in'] === true) {
    header('Location: laborlawcompliance.php');
    exit();
}

// Handle login form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'login') {
    $username = $_POST['username'] ?? '';
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? 'user';
    
    // Simple authentication (in production, use proper password hashing)
    $valid_admin_password = 'admin123';
    $valid_users = [
        'admin' => 'admin123',
        'user' => 'user123',
        'hr' => 'hr123'
    ];
    
    if ($role === 'admin' && $password === $valid_admin_password) {
        $_SESSION['user'] = [
            'username' => $username,
            'role' => 'admin',
            'logged_in' => true,
            'login_time' => date('Y-m-d H:i:s')
        ];
        header('Location: laborlawcompliance.php');
    exit();
        exit();
    } 
    elseif (isset($valid_users[$role]) && $password === $valid_users[$role]) {
        $_SESSION['user'] = [
            'username' => $username,
            'role' => $role,
            'logged_in' => true,
            'login_time' => date('Y-m-d H:i:s')
        ];
       header('Location: laborlawcompliance.php');
    exit();
        exit();
    } else {
        $error = "Invalid credentials. Please try again.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Labor Law Compliance</title>
    <style>
        :root {
            --bg: #0b0f14;
            --panel: #121821;
            --panel-2: #0f141c;
            --muted: #8aa0b4;
            --text: #e6eef6;
            --accent: #6dd6ff;
            --accent-2: #7df7c3;
            --border: #223246;
            --radius: 16px;
            --shadow: 0 10px 30px rgba(70, 64, 64, 0.35);
        }
        
        * { box-sizing: border-box; margin: 0; padding: 0; }
        
        body {
            font-family: 'Inter', system-ui, sans-serif;
            background: linear-gradient(180deg, var(--bg), #0a0d12 60%);
            color: var(--text);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .login-container {
            width: 100%;
            max-width: 400px;
        }
        
        .login-card {
            background: linear-gradient(180deg, var(--panel), #0f1722);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            padding: 30px;
            width: 100%;
        }
        
        .logo {
            display: flex;
            align-items: center;
            gap: 10px;
            justify-content: center;
            margin-bottom: 20px;
        }
        
        .logo .dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            background: var(--accent);
            box-shadow: 0 0 12px var(--accent);
        }
        
        h2 {
            text-align: center;
            margin-bottom: 10px;
            color: var(--text);
        }
        
        .subtitle {
            text-align: center;
            color: var(--muted);
            margin-bottom: 30px;
            font-size: 14px;
        }
        
        .form-group {
            margin-bottom: 20px;
        }
        
        label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: var(--text);
        }
        
        input, select {
            width: 100%;
            padding: 12px;
            background: #0a1220;
            color: var(--text);
            border: 1px solid var(--border);
            border-radius: 10px;
            outline: none;
            font-size: 14px;
        }
        
        input:focus, select:focus {
            border-color: var(--accent);
        }
        
        .btn {
            width: 100%;
            padding: 12px;
            background: linear-gradient(180deg, #0f2a44, #0c2034);
            border: 1px solid #2d4666;
            color: var(--text);
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }
        
        .btn:hover {
            border-color: #3c6797;
        }
        
        .error {
            background: rgba(255, 122, 122, 0.1);
            border: 1px solid rgba(255, 122, 122, 0.3);
            color: var(--danger);
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 15px;
            font-size: 14px;
            text-align: center;
        }
        
        .demo-credentials {
            background: rgba(109, 214, 255, 0.1);
            border: 1px solid rgba(109, 214, 255, 0.3);
            color: var(--accent);
            padding: 15px;
            border-radius: 8px;
            margin-top: 20px;
            font-size: 12px;
        }
        
        .demo-credentials h4 {
            margin: 0 0 8px 0;
            color: var(--accent);
        }
        
        .demo-credentials ul {
            margin: 0;
            padding-left: 20px;
        }
        
        .demo-credentials li {
            margin-bottom: 4px;
        }
    </style>
</head>
<body>
    <div class="login-container">
        <div class="login-card">
            <div class="logo">
                <span class="dot"></span>
                <span>Labor Law Compliance</span>
            </div>
            
            <h2> </h2>
            <p class="subtitle">Sign in to your account</p>
            
            <?php if (isset($error)): ?>
                <div class="error"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <input type="hidden" name="action" value="login">
                
                <div class="form-group">
                    <label for="username">Username</label>
                    <input type="text" id="username" name="username" required placeholder="Enter your username">
                </div>
                
                <div class="form-group">
                    <label for="role">Role</label>
                    <select id="role" name="role" required>
                        <option value="user">User </option>
                        <option value="admin">Administrator</option>
                        <option value="hr"></option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <input type="password" id="password" name="password" required placeholder="Enter your password">
                </div>
                
                <button type="submit" class="btn">Sign In</button>
            </form>
            
            <div class="demo-credentials">
                <h4>:</h4>
                <ul>
                    <li><strong>Admin:</strong> <code>admin123</code></li>
                    <li><strong>User:</strong>  <code>user123</code></li>
                    <li><strong></strong>  <code></code></li>
                </ul>
            </div>
        </div>
    </div>
</body>
</html>