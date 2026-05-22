<?php
session_start();

include 'db.php'; // $pdo connection

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

// Get user information
$username = $_SESSION['username'] ?? 'User';
$user_role = $_SESSION['role'] ?? 'employee';
$is_admin = ($user_role === 'admin');

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bestlink College HR Management System</title>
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
            flex-direction: column;
            align-items: center;
            padding: 20px;
        }

        .header {
            text-align: center;
            margin-bottom: 50px;
        }

        .header h1 {
            font-size: 2.5rem;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
        }

        .header p {
            color: var(--text-secondary);
            font-size: 1.1rem;
        }

        .modules-container {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
            max-width: 1200px;
            width: 100%;
        }

        .module-btn {
            background: var(--bg-card);
            border: 2px solid var(--border);
            color: var(--text-primary);
            padding: 25px 30px;
            font-size: 1.1rem;
            font-weight: 600;
            border-radius: 12px;
            cursor: pointer;
            transition: all 0.3s ease;
            text-align: left;
            position: relative;
            overflow: hidden;
            display: block;
            text-decoration: none;
        }

        .module-btn::before {
            content: '';
            position: absolute;
            top: 0;
            left: -100%;
            width: 100%;
            height: 100%;
            background: var(--gradient);
            opacity: 0;
            transition: all 0.3s ease;
        }

        .module-btn:hover {
            border-color: var(--accent);
            transform: translateY(-5px);
            box-shadow: 0 10px 30px var(--shadow);
        }

        .module-btn:hover::before {
            left: 0;
            opacity: 0.1;
        }

        .module-btn:active {
            transform: translateY(-2px);
        }

        .module-icon {
            font-size: 1.3rem;
            margin-right: 10px;
        }

        .top-header {
            background: var(--bg-card);
            color: white;
            padding: 1.5rem 3rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.5);
            border-bottom: 2px solid var(--accent);
            border-radius: 12px;
            width: 80%;
            margin-bottom: 2rem;
        }
        
        .top-header-left {
            display: flex;
            align-items: center;
            gap: 2rem;
        }
        
        .logo {
            font-size: 1.5rem;
            font-weight: bold;
            white-space: nowrap;
        }
        
        .top-header-right {
            display: flex;
            align-items: center;
            gap: 2.5rem;
        }
        
        .user-info {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding-right: 1rem;
            border-right: 1px solid var(--border);
        }
        
        .user-name {
            font-weight: 500;
            font-size: 1rem;
            white-space: nowrap;
        }
        
        .user-role {
            background: rgba(255,255,255,0.2);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.85rem;
            text-transform: uppercase;
            font-weight: 600;
            white-space: nowrap;
        }
        
        .logout-btn {
            background: rgba(255,255,255,0.2);
            border: 1px solid rgba(255,255,255,0.3);
            color: white;
            padding: 0.6rem 1.5rem;
            border-radius: 5px;
            text-decoration: none;
            transition: all 0.3s;
            font-weight: 500;
            white-space: nowrap;
        }
        
        .logout-btn:hover {
            background: rgba(255,255,255,0.3);
            transform: translateY(-1px);
        }
        
        .module-btn.disabled {
            opacity: 0.5;
            cursor: not-allowed;
            pointer-events: none;
        }
        
        .restricted-badge {
            background: #ff6b6b;
            color: white;
            font-size: 0.7rem;
            padding: 0.2rem 0.5rem;
            border-radius: 10px;
            position: absolute;
            top: 10px;
            right: 10px;
        }
        
        .module-btn {
            position: relative;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .top-header {
                padding: 1rem 1.5rem;
                flex-direction: column;
                gap: 1rem;
                width: 95%;
            }
            
            .top-header-left,
            .top-header-right {
                width: 100%;
                justify-content: center;
            }
            
            .user-info {
                border-right: none;
                padding-right: 0;
            }
            
            .header h1 {
                font-size: 2rem;
            }
            
            .modules-container {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .module-btn {
                padding: 20px 25px;
                font-size: 1rem;
            }
        }

        @media (max-width: 480px) {
            .top-header {
                padding: 0.8rem 1rem;
            }
            
            .logo {
                font-size: 1.2rem;
            }
            
            .user-info {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .header h1 {
                font-size: 1.8rem;
            }
            
            .header p {
                font-size: 1rem;
            }
        }
    </style>
</head>
<body>
    <!-- Top Navigation Header -->
    <div class="top-header">
        <div class="top-header-left">
            <div class="logo">🎓 Bestlink College</div>
        </div>
        <div class="top-header-right">
            <div class="user-info">
                <span class="user-name">👤 <?php echo htmlspecialchars($username); ?></span>
                <span class="user-role"><?php echo htmlspecialchars($user_role); ?></span>
            </div>
            <a href="logout.php" class="logout-btn">Logout</a>
        </div>
    </div>

    <!-- Main Header -->
    <div class="header">
        <h1>HR Management System</h1>
        <p>Select a module to access its dashboard</p>
    </div>
    
    <div class="modules-container">
        <a href="employee-management.php" class="module-btn">
            <span class="module-icon">👥</span>Employee Management
        </a>
        
        <a href="recruitment.php" class="module-btn <?php echo (!$is_admin) ? 'disabled' : ''; ?>">
            <span class="module-icon">📋</span>Recruitment
            <?php if (!$is_admin): ?><span class="restricted-badge">Admin Only</span><?php endif; ?>
        </a>
        
        <a href="payroll.php" class="module-btn">
            <span class="module-icon">💰</span>Payroll
        </a>
        
        <a href="attendance.php" class="module-btn">
            <span class="module-icon">⏰</span>Attendance 
        </a>
        
        <a href="performance.php" class="module-btn">
            <span class="module-icon">📊</span>Performance
        </a>
        
        <a href="<?php echo $is_admin ? 'employee_dashboard.php' : 'employee_dashboard.php'; ?>" class="module-btn">
            <span class="module-icon">📚</span>Learning & Development 
        </a>
        
        <a href="<?php echo $is_admin ? 'a.dashboard.php' : 'e.dashboard.php'; ?>" class="module-btn">
            <span class="module-icon">💬</span>Employee Engagement
        </a>
        
        <a href="compliance.php" class="module-btn">
            <span class="module-icon">⚖️</span>Compliance
        </a>
        
        <a href="analytics.php" class="module-btn">
            <span class="module-icon">📈</span>Workforce Analytics
        </a>
    </div>
</body>
</html>