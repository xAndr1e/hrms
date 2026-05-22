<?php
session_start();

include 'modules/engagement/db.php'; // $pdo connection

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
    <link rel="stylesheet" href="styles/index.css">
</head>
<body>
    <!-- Top Navigation Header -->
    <div class="top-header">
        <div class="top-header-left">
            <div class="logo">🎓 Bestlink College</div>
        </div>
        <div class="top-header-right">
            <div class="user-info">
                <span>👤 <?php echo htmlspecialchars($username); ?></span>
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
        <a href="modules/employee/dashboard1.php" class="module-btn">
            <span class="module-icon">👥</span>Employee
        </a>
        
        <a href="modules/recruitment/dashboard.php" class="module-btn <?php echo (!$is_admin) ? 'disabled' : ''; ?>">
            <span class="module-icon">📋</span>Recruitment
            <?php if (!$is_admin): ?><span class="restricted-badge">Admin Only</span><?php endif; ?>
        </a>
        
        <a href="modules/payroll/dashboard_payroll.php" class="module-btn <?php echo (!$is_admin) ? 'disabled' : ''; ?>">
            <span class="module-icon">💰</span>Payroll
            <?php if (!$is_admin): ?><span class="restricted-badge">Admin Only</span><?php endif; ?>
        </a>
        
        <a href="modules/attendance/shiftschedule.php" class="module-btn <?php echo (!$is_admin) ? 'disabled' : ''; ?>">
            <span class="module-icon">⏰</span>Attendance 
             <?php if (!$is_admin): ?><span class="restricted-badge">Admin Only</span><?php endif; ?>
        </a>
        
        <a href="<?php echo $is_admin ? 'modules/performance/a_dashboard.php' : 'modules/performance/e_dashboard.php'; ?>" class="module-btn">
            <span class="module-icon">📊</span>Performance
        </a>
        
        <a href="modules/learning/employee_dashboard.php" class="module-btn">
            <span class="module-icon">📚</span>Development 
        </a>
        
        <a href="<?php echo $is_admin ? 'modules/engagement/a.dashboard.php' : 'modules/engagement/e.dashboard.php'; ?>" class="module-btn">
            <span class="module-icon">💬</span>Engagement
        </a>
        
        <a href="modules/compliance/laborlawcompliance.php" class="module-btn">
            <span class="module-icon">⚖️</span>Compliance
        </a>
        
        <a href="analytics.php" class="module-btn">
            <span class="module-icon">📈</span>Workforce
        </a>
    </div>

    <!-- Employee Registration Button -->
    <div class="registration-container">
        <a href="modules/engagement/employee_registration.php" class="module-btn registration-btn <?php echo (!$is_admin) ? 'disabled' : ''; ?>">
            <span class="module-icon">➕</span>Employee Registration
            <?php if (!$is_admin): ?><span class="restricted-badge">Admin Only</span><?php endif; ?>
        </a>
    </div>
</body>
</html>