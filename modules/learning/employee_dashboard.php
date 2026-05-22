<?php
session_start();

// Include your main HRMS database connection
include "db.php";

// Get employee information from HRMS login session
$employeeId = $_SESSION['employee_id'] ?? null;
$employeeName = $_SESSION['full_name'] ?? ($_SESSION['username'] ?? 'Employee');
$position = $_SESSION['position'] ?? ($_SESSION['role'] ?? 'Staff Member');
$department = $_SESSION['department'] ?? 'General';
$employeeStatus = $_SESSION['status'] ?? 'Regular';
$email = $_SESSION['email'] ?? '';

// If no HRMS session, check learning module session or set as guest
if (!$employeeId) {
    if (isset($_SESSION['user_id'])) {
        $employeeId = $_SESSION['user_id'];
        $employeeName = $_SESSION['username'] ?? 'Employee';
        $position = $_SESSION['role'] ?? 'Staff Member';
        $department = $_SESSION['department'] ?? 'General';
        $employeeStatus = 'Regular';
    } else {
        $employeeId = 'guest';
        $employeeName = 'Guest User';
        $position = 'Visitor';
        $department = 'General';
        $employeeStatus = 'Guest';
    }
}

// Determine user permissions - STRICT ADMIN CHECK
$isNewEmployee = (strtolower($employeeStatus) === 'new');
$isRegularEmployee = (strtolower($employeeStatus) === 'regular');

// Initialize admin status - MARIA SANTOS (ID: 1001) TEMPORARY ADMIN
// ⚠️ TEMPORARY SETUP: Maria Santos is the only admin while dashboard is being fixed
$isAdmin = false;

if ($employeeId && $employeeId !== 'guest' && is_numeric($employeeId)) {
    // Maria Santos Employee ID: 1001
    $mariaEmployeeId = 1001;
    
    // Check if current user is Maria Santos
    $isAdmin = ((int)$employeeId === $mariaEmployeeId);
    
    // Alternative: Also check by name as backup
    if (!$isAdmin && strtolower(trim($employeeName)) === 'maria santos') {
        $isAdmin = true;
    }
}

// Fetch additional employee details from database
try {
    if ($employeeId && $employeeId !== 'guest' && is_numeric($employeeId)) {
        // Try em_employee table first
        $stmt = $pdo->prepare("SELECT first_name, last_name, position, department, status FROM em_employee WHERE employee_id = ?");
        $stmt->execute([$employeeId]);
        $employee = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($employee) {
            $employeeName = trim($employee['first_name'] . ' ' . $employee['last_name']);
            if (empty($_SESSION['position'])) $position = $employee['position'];
            if (empty($_SESSION['department'])) $department = $employee['department'];
            $employeeStatus = $employee['status'];
        } else {
            // Fallback to em_admin table
            $stmt = $pdo->prepare("SELECT first_name, last_name, position, department, status FROM em_admin WHERE id = ?");
            $stmt->execute([$employeeId]);
            $employee = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($employee) {
                $employeeName = trim($employee['first_name'] . ' ' . $employee['last_name']);
                if (empty($_SESSION['position'])) $position = $employee['position'];
                $employeeStatus = $employee['status'];
            }
        }
        
        // Update status flags
        $isNewEmployee = (strtolower($employeeStatus) === 'new');
        $isRegularEmployee = (strtolower($employeeStatus) === 'regular');
        
        // DO NOT recheck admin status from database
        // Keep the session-based admin status only
    }
} catch(PDOException $e) {
    $db_error = "Database connection failed: " . $e->getMessage();
}

// Debug logging - For development only
error_log("=== DASHBOARD ACCESS LOG ===");
error_log("Employee ID: $employeeId");
error_log("Employee Name: $employeeName");
error_log("Is Admin: " . ($isAdmin ? 'TRUE (Maria Santos - ID: 1001)' : 'FALSE (Regular Employee)'));
error_log("Expected Admin ID: 1001");
error_log("Match: " . ((int)$employeeId === 1001 ? 'YES ✓' : 'NO ✗'));
error_log("===========================");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Learning and Development Dashboard</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: #0f0f23;
            color: #b8b8d4;
            min-height: 100vh;
            overflow-x: hidden;
            line-height: 1.5;
        }

        .dashboard-container {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar Styles - FIXED ALIGNMENT */
        .sidebar {
            width: 280px;
            background: #1a1a2e;
            border-right: 1px solid #3a3a5c;
            display: flex;
            flex-direction: column;
            position: fixed;
            height: 100vh;
            z-index: 100;
            transition: all 0.3s ease;
        }

        .sidebar.collapsed {
            width: 80px;
        }

        .sidebar-header {
            padding: 1.5rem;
            border-bottom: 1px solid #3a3a5c;
            display: flex;
            align-items: center;
            gap: 0.875rem;
            min-height: 80px;
        }

        .logo-icon {
            width: 40px;
            height: 40px;
            background: rgba(0, 217, 255, 0.1);
            border: 1px solid rgba(0, 217, 255, 0.3);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: #00d9ff;
            flex-shrink: 0;
        }

        .logo-text {
            font-size: 1.1rem;
            font-weight: 700;
            color: #b8b8d4;
            transition: opacity 0.3s ease;
        }

        .sidebar-toggle {
            position: absolute;
            top: 1.5rem;
            right: -15px;
            width: 30px;
            height: 30px;
            background: #1a1a2e;
            border: 1px solid #3a3a5c;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            transition: all 0.3s ease;
            color: #8b8ba7;
            font-size: 0.8rem;
        }

        .sidebar-toggle:hover {
            background: rgba(0, 217, 255, 0.15);
            border-color: #00d9ff;
            color: #00d9ff;
        }

        /* FIXED USER SECTION ALIGNMENT */
        .user-section {
            padding: 1.5rem;
            border-bottom: 1px solid #3a3a5c;
            display: flex;
            flex-direction: column;
            align-items: flex-start;
            gap: 0.75rem;
        }

        .user-avatar {
            width: 50px;
            height: 50px;
            background: rgba(0, 217, 255, 0.1);
            border: 1px solid rgba(0, 217, 255, 0.3);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            color: #00d9ff;
            margin-bottom: 0;
        }

        .user-info {
            width: 100%;
            display: flex;
            flex-direction: column;
            gap: 0.25rem;
        }

        .user-name {
            font-weight: 600;
            color: #ffffff;
            font-size: 1rem;
            line-height: 1.2;
        }

        .user-role {
            color: #b8b8d4;
            font-size: 0.85rem;
            line-height: 1.2;
        }

        .user-department {
            color: #8b8ba7;
            font-size: 0.75rem;
            line-height: 1.2;
        }

        .user-status {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.25rem 0.6rem;
            background: rgba(0, 217, 255, 0.1);
            border: 1px solid rgba(0, 217, 255, 0.3);
            border-radius: 10px;
            font-size: 0.7rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            color: #00d9ff;
            margin-top: 0.25rem;
            width: fit-content;
        }

        .admin-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            padding: 0.25rem 0.6rem;
            background: rgba(255, 215, 0, 0.1);
            border: 1px solid rgba(255, 215, 0, 0.3);
            border-radius: 10px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            color: #ffd700;
            width: fit-content;
        }

        .sidebar-nav {
            flex: 1;
            padding: 1rem 0;
            overflow-y: auto;
            overflow-x: hidden;
        }

        .nav-section {
            margin-bottom: 1.5rem;
        }

        .nav-title {
            padding: 0 1.5rem 0.6rem;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.8px;
            color: #8b8ba7;
        }

        .nav-item {
            display: flex;
            align-items: center;
            padding: 0.75rem 1.5rem;
            color: #b8b8d4;
            text-decoration: none;
            transition: all 0.3s ease;
            position: relative;
            cursor: pointer;
        }

        .nav-item:hover {
            background: rgba(255, 255, 255, 0.03);
            color: #ffffff;
        }

        .nav-item.active {
            background: rgba(0, 217, 255, 0.1);
            color: #00d9ff;
            border-left: 3px solid #00d9ff;
        }

        .nav-icon {
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin-right: 0.75rem;
            flex-shrink: 0;
            font-size: 1rem;
        }

        .nav-text {
            font-weight: 500;
            font-size: 0.9rem;
            white-space: nowrap;
        }

        .sidebar-footer {
            padding: 1rem 1.5rem;
            border-top: 1px solid #3a3a5c;
            display: flex;
            align-items: center;
        }

        .logout-btn {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1rem;
            background: rgba(255, 71, 87, 0.1);
            border: 1px solid rgba(255, 71, 87, 0.3);
            border-radius: 10px;
            color: #ff4757;
            text-decoration: none;
            font-weight: 500;
            font-size: 0.9rem;
            transition: all 0.3s ease;
            justify-content: center;
            width: 100%;
        }

        .logout-btn:hover {
            background: rgba(255, 71, 87, 0.2);
            transform: translateY(-2px);
        }

        /* Main Content - FIXED HEADER ALIGNMENT */
        .main-content {
            flex: 1;
            margin-left: 280px;
            transition: margin-left 0.3s ease;
            min-height: 100vh;
            background: #0f0f23;
        }

        .main-header {
            background: #1a1a2e;
            border-bottom: 1px solid #3a3a5c;
            padding: 1.25rem 2rem;
            position: sticky;
            top: 0;
            z-index: 90;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .header-content {
            display: flex;
            justify-content: space-between;
            align-items: center;
            width: 100%;
        }

        .page-title {
            font-size: 1.8rem;
            font-weight: 700;
            color: #ffffff;
            line-height: 1.2;
        }

        .header-actions {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .login-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.6rem 1.2rem;
            background: rgba(0, 217, 255, 0.1);
            border: 1px solid rgba(0, 217, 255, 0.3);
            border-radius: 8px;
            color: #00d9ff;
            text-decoration: none;
            font-weight: 500;
            font-size: 0.9rem;
            transition: all 0.3s ease;
        }

        .login-btn:hover {
            background: rgba(0, 217, 255, 0.2);
            transform: translateY(-2px);
        }

        .dashboard-content {
            padding: 2rem;
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Welcome Section - FIXED ALIGNMENT */
        .welcome-section {
            text-align: center;
            margin-bottom: 3rem;
            padding: 1.5rem 0;
        }

        .welcome-title {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 0.75rem;
            background: linear-gradient(135deg, #00d9ff 0%, #00bfef 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            line-height: 1.2;
        }

        .welcome-subtitle {
            color: #b8b8d4;
            font-size: 1.1rem;
            font-weight: 400;
            margin-bottom: 1rem;
            line-height: 1.4;
        }

        /* Rest of your existing styles... */
        .admin-dashboard-section {
            background: rgba(255, 215, 0, 0.05);
            border: 2px solid rgba(255, 215, 0, 0.3);
            border-radius: 20px;
            padding: 2.5rem;
            margin-bottom: 3rem;
        }

        .admin-header {
            display: flex;
            align-items: center;
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .admin-icon {
            width: 70px;
            height: 70px;
            background: rgba(255, 215, 0, 0.1);
            border: 1px solid rgba(255, 215, 0, 0.3);
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            color: #ffd700;
            flex-shrink: 0;
        }

        .admin-title-wrapper h2 {
            font-size: 1.8rem;
            font-weight: 700;
            color: #ffd700;
            margin-bottom: 0.5rem;
            line-height: 1.2;
        }

        .admin-subtitle {
            color: #b8b8d4;
            font-size: 1rem;
            line-height: 1.4;
        }

        .quick-actions-section {
            margin-bottom: 3rem;
        }

        .section-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 2rem;
        }

        .section-icon {
            width: 50px;
            height: 50px;
            background: rgba(0, 217, 255, 0.1);
            border: 1px solid rgba(0, 217, 255, 0.3);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: #00d9ff;
        }

        .section-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: #ffffff;
            line-height: 1.2;
        }

        .action-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 1.5rem;
        }

        .action-card {
            background: #1a1a2e;
            border: 1px solid #3a3a5c;
            border-radius: 16px;
            padding: 2rem;
            text-decoration: none;
            color: #b8b8d4;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            cursor: pointer;
            min-height: 180px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        .action-card.admin-card {
            border: 1px solid rgba(255, 215, 0, 0.3);
            background: rgba(255, 215, 0, 0.03);
        }

        .action-card:hover {
            background: #252545;
            transform: translateY(-5px);
            border-color: #00d9ff;
        }

        .action-card.admin-card:hover {
            border-color: #ffd700;
        }

        .action-card.locked {
            opacity: 0.6;
            cursor: not-allowed;
        }

        .action-card.locked:hover {
            transform: none;
            border-color: #3a3a5c;
        }

        .lock-overlay {
            position: absolute;
            top: 1rem;
            right: 1rem;
            width: 50px;
            height: 50px;
            background: rgba(255, 71, 87, 0.15);
            border: 2px solid rgba(255, 71, 87, 0.3);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            color: #ff4757;
            z-index: 2;
        }

        .action-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .action-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
            background: rgba(0, 217, 255, 0.1);
            border: 1px solid rgba(0, 217, 255, 0.3);
            color: #00d9ff;
        }

        .action-card.admin-card .action-icon {
            background: rgba(255, 215, 0, 0.1);
            border: 1px solid rgba(255, 215, 0, 0.3);
            color: #ffd700;
        }

        .action-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: #ffffff;
            line-height: 1.2;
        }

        .action-description {
            color: #b8b8d4;
            font-size: 0.9rem;
            line-height: 1.5;
        }

        .alert {
            padding: 1rem 1.25rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            font-size: 0.9rem;
        }

        .alert-error {
            background: rgba(255, 71, 87, 0.1);
            border: 1px solid rgba(255, 71, 87, 0.3);
            color: #ff4757;
        }

        .alert-info {
            background: rgba(0, 217, 255, 0.1);
            border: 1px solid rgba(0, 217, 255, 0.3);
            color: #00d9ff;
        }

        .onboarding-banner {
            background: rgba(0, 217, 255, 0.1);
            border: 1px solid rgba(0, 217, 255, 0.3);
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 2rem;
        }

        .banner-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: #00d9ff;
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 0.75rem;
            line-height: 1.2;
        }

        .banner-text {
            color: #ffffff;
            font-size: 1rem;
            line-height: 1.6;
        }

        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.8);
            z-index: 1000;
            align-items: center;
            justify-content: center;
        }

        .modal.active {
            display: flex;
        }

        .modal-content {
            background: #1a1a2e;
            border: 1px solid rgba(255, 71, 87, 0.3);
            border-radius: 20px;
            padding: 2.5rem;
            max-width: 500px;
            width: 90%;
        }

        .modal-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .modal-icon {
            width: 60px;
            height: 60px;
            background: rgba(255, 71, 87, 0.15);
            border: 2px solid rgba(255, 71, 87, 0.3);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            color: #ff4757;
        }

        .modal-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: #ff4757;
            line-height: 1.2;
        }

        .modal-body {
            color: #ffffff;
            line-height: 1.6;
            margin-bottom: 2rem;
        }

        .modal-footer {
            display: flex;
            gap: 1rem;
        }

        .modal-btn {
            flex: 1;
            padding: 0.85rem;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .modal-btn-primary {
            background: rgba(0, 217, 255, 0.1);
            border: 1px solid rgba(0, 217, 255, 0.3);
            color: #00d9ff;
        }

        .modal-btn-primary:hover {
            background: rgba(0, 217, 255, 0.2);
        }

        .modal-btn-secondary {
            background: rgba(255, 255, 255, 0.05);
            color: #ffffff;
            border: 1px solid #3a3a5c;
        }

        .debug-info {
            position: fixed;
            bottom: 1rem;
            right: 1rem;
            background: rgba(255, 215, 0, 0.1);
            border: 1px solid rgba(255, 215, 0, 0.3);
            padding: 0.75rem 1rem;
            border-radius: 8px;
            font-size: 0.75rem;
            color: #ffd700;
            z-index: 9999;
            line-height: 1.4;
        }

        .mobile-menu-toggle {
            display: none;
            background: none;
            border: none;
            color: #ffffff;
            font-size: 1.2rem;
            cursor: pointer;
            padding: 0.5rem;
        }

        /* Mobile Responsive */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
                width: 280px;
            }

            .sidebar.mobile-open {
                transform: translateX(0);
            }

            .main-content {
                margin-left: 0;
            }

            .dashboard-content {
                padding: 1rem;
            }

            .action-grid {
                grid-template-columns: 1fr;
            }

            .welcome-title {
                font-size: 2rem;
            }

            .mobile-menu-toggle {
                display: block;
            }

            .main-header {
                padding: 1rem 1.5rem;
            }

            .page-title {
                font-size: 1.5rem;
            }
        }

        /* Collapsed sidebar styles */
        .sidebar.collapsed .logo-text,
        .sidebar.collapsed .user-info,
        .sidebar.collapsed .nav-text,
        .sidebar.collapsed .nav-title {
            opacity: 0;
            display: none;
        }

        .sidebar.collapsed .sidebar-header {
            justify-content: center;
            padding: 1.5rem 0;
        }

        .sidebar.collapsed .logo-icon {
            width: 50px;
            height: 50px;
            font-size: 1.8rem;
        }

        .sidebar.collapsed .user-section {
            padding: 1.5rem 0;
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 120px;
        }

        .sidebar.collapsed .user-avatar {
            margin-bottom: 0;
        }

        .sidebar.collapsed .nav-item {
            padding: 0.75rem;
            justify-content: center;
        }

        .sidebar.collapsed .nav-icon {
            margin-right: 0;
            font-size: 1.5rem;
        }

        .sidebar.collapsed .sidebar-footer {
            padding: 1rem;
            display: flex;
            justify-content: center;
            align-items: center;
        }

        .sidebar.collapsed .logout-btn {
            padding: 1rem;
            width: 50px;
            height: 50px;
        }

        .sidebar.collapsed .logout-btn i {
            font-size: 1.5rem;
        }

        .sidebar.collapsed + .main-content {
            margin-left: 80px;
        }

        /* Animation */
        .fade-in {
            animation: fadeInUp 0.6s ease forwards;
            opacity: 0;
            transform: translateY(20px);
        }
        
        @keyframes fadeInUp {
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body>
    <!-- Debug Info - TEMPORARY for development -->
    <div class="debug-info">
        <?php if ($isAdmin): ?>
            <strong style="color: #ffd700;">👑 ADMIN MODE</strong><br>
            <span style="color: #ffd700;">Maria Santos (1001)</span>
        <?php else: ?>
            <strong style="color: #00d9ff;">👤 EMPLOYEE MODE</strong><br>
            <span style="color: #b8b8d4;"><?php echo htmlspecialchars($employeeName); ?></span>
        <?php endif; ?>
        <br>
        <small style="opacity: 0.7;">
            ID: <?php echo htmlspecialchars($employeeId); ?>
            <?php if ((int)$employeeId === 1001): ?>
                <span style="color: #00ff00;"> ✓ Match</span>
            <?php else: ?>
                <span style="color: #ff4757;"> ✗ No Match</span>
            <?php endif; ?>
        </small>
    </div>

    <div class="dashboard-container">
        <!-- Sidebar -->
        <aside class="sidebar" id="sidebar">
            <div class="sidebar-header">
                <div class="logo-icon">
                    <i class="fas fa-graduation-cap"></i>
                </div>
                <div class="logo-text">Learning & Dev</div>
            </div>

            <div class="sidebar-toggle" onclick="toggleSidebar()">
                <i class="fas fa-chevron-left" id="toggleIcon"></i>
            </div>

            <div class="user-section">
                <div class="user-avatar">
                    <i class="fas fa-user<?php echo $isAdmin ? '-shield' : ''; ?>"></i>
                </div>
                <div class="user-info">
                    <div class="user-name"><?php echo htmlspecialchars($employeeName); ?></div>
                    <div class="user-role"><?php echo htmlspecialchars($position); ?></div>
                    <?php if ($department && $department !== 'General'): ?>
                    <div class="user-department"><?php echo htmlspecialchars($department); ?></div>
                    <?php endif; ?>
                    <div class="user-status">
                        <i class="fas fa-circle"></i>
                        <?php echo htmlspecialchars($employeeStatus); ?>
                    </div>
                    <?php if ($isAdmin): ?>
                    <div class="admin-badge">
                        <i class="fas fa-crown"></i>
                        Administrator
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <nav class="sidebar-nav">
                <div class="nav-section">
                    <div class="nav-title">Main</div>
                    <a href="#" class="nav-item active">
                        <div class="nav-icon"><i class="fas fa-tachometer-alt"></i></div>
                        <div class="nav-text">Dashboard</div>
                    </a>
                </div>

                <div class="nav-section">
                    <div class="nav-title">Learning</div>
                    <a href="<?php echo $isNewEmployee ? '#' : 'courseenrollment.php'; ?>" class="nav-item" <?php if($isNewEmployee) echo 'onclick="showAccessDenied()"'; ?>>
                        <div class="nav-icon"><i class="fas fa-book-open"></i></div>
                        <div class="nav-text">Course Enrollment</div>
                    </a>
                    <a href="<?php echo $isNewEmployee ? '#' : 'coursetracking.php'; ?>" class="nav-item" <?php if($isNewEmployee) echo 'onclick="showAccessDenied()"'; ?>>
                        <div class="nav-icon"><i class="fas fa-chart-line"></i></div>
                        <div class="nav-text">Course Tracking</div>
                    </a>
                    <a href="elearning.php" class="nav-item">
                        <div class="nav-icon"><i class="fas fa-play-circle"></i></div>
                        <div class="nav-text">E-Learning</div>
                    </a>
                </div>

                <div class="nav-section">
                    <div class="nav-title">Training</div>
                    <a href="<?php echo $isNewEmployee ? '#' : 'training.php'; ?>" class="nav-item" <?php if($isNewEmployee) echo 'onclick="showAccessDenied()"'; ?>>
                        <div class="nav-icon"><i class="fas fa-chalkboard-teacher"></i></div>
                        <div class="nav-text">Training Management</div>
                    </a>
                    <a href="<?php echo $isNewEmployee ? '#' : 'Virtual.php'; ?>" class="nav-item" <?php if($isNewEmployee) echo 'onclick="showAccessDenied()"'; ?>>
                        <div class="nav-icon"><i class="fas fa-laptop"></i></div>
                        <div class="nav-text">Virtual Training</div>
                    </a>
                </div>

                <div class="nav-section">
                    <div class="nav-title">Development</div>
                    <a href="<?php echo $isNewEmployee ? '#' : 'certification.php'; ?>" class="nav-item" <?php if($isNewEmployee) echo 'onclick="showAccessDenied()"'; ?>>
                        <div class="nav-icon"><i class="fas fa-certificate"></i></div>
                        <div class="nav-text">Certifications</div>
                    </a>
                    <a href="<?php echo $isNewEmployee ? '#' : 'skillsgap.php'; ?>" class="nav-item" <?php if($isNewEmployee) echo 'onclick="showAccessDenied()"'; ?>>
                        <div class="nav-icon"><i class="fas fa-brain"></i></div>
                        <div class="nav-text">Skills Analysis</div>
                    </a>
                </div>

                <?php if ($isAdmin): ?>
                <div class="nav-section">
                    <div class="nav-title">Admin Panel</div>
                    <!-- User Approval removed from sidebar -->
                </div>
                <?php endif; ?>
            </nav>

            <div class="sidebar-footer">
                <?php if ($employeeId && $employeeId !== 'guest'): ?>
                <a href="/hrms/login.php" class="logout-btn">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Logout from HRMS</span>
                </a>
                <?php else: ?>
                <a href="/hrms/login.php" class="logout-btn" style="background: rgba(0, 217, 255, 0.1); border-color: rgba(0, 217, 255, 0.3); color: #00d9ff;">
                    <i class="fas fa-sign-in-alt"></i>
                    <span>Login to HRMS</span>
                </a>
                <?php endif; ?>
            </div>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <header class="main-header">
                <div class="header-content">
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <button class="mobile-menu-toggle" onclick="toggleMobileMenu()">
                            <i class="fas fa-bars"></i>
                        </button>
                        <h1 class="page-title">
                            <?php echo $isAdmin ? 'Admin Dashboard' : ($employeeId === 'guest' ? 'Learning & Development' : 'My Learning Dashboard'); ?>
                        </h1>
                    </div>
                    <div class="header-actions">
                        <?php if (!$employeeId || $employeeId === 'guest'): ?>
                        <a href="http://localhost/HRMS/modules/learning/login.php" class="login-btn">
                            <i class="fas fa-sign-in-alt"></i>
                            Login to HRMS
                        </a>
                        <?php else: ?>
                        <div style="color: #b8b8d4; font-size: 0.9rem; display: flex; align-items: center; gap: 0.5rem;">
                            <i class="fas fa-user-check"></i>
                            Connected to HRMS
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </header>

            <div class="dashboard-content">
                <?php if (isset($db_error)): ?>
                    <div class="alert alert-error">
                        <i class="fas fa-exclamation-triangle"></i>
                        <?php echo htmlspecialchars($db_error); ?>
                    </div>
                <?php endif; ?>

                <?php if ($isNewEmployee): ?>
                    <div class="onboarding-banner">
                        <div class="banner-title">
                            <i class="fas fa-rocket"></i>
                            Welcome New Employee!
                        </div>
                        <div class="banner-text">
                            You're currently in probationary status. Some features are limited until an administrator approves your account.
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (!$employeeId || $employeeId === 'guest'): ?>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle"></i>
                        You're browsing as a guest. <a href="http://localhost/HRMS/modules/learning/login.php" style="color: #00d9ff;">Login</a> to access personalized features.
                    </div>
                <?php endif; ?>

                <div class="welcome-section">
                    <h1 class="welcome-title">
                        <?php echo $employeeId === 'guest' ? 'Welcome to Learning & Development' : 'Welcome, ' . htmlspecialchars($employeeName) . '!'; ?>
                    </h1>
                    <p class="welcome-subtitle">
                        <?php 
                        if ($isAdmin) {
                            echo 'Administrative Control Center - Manage all L&D operations';
                        } elseif ($isNewEmployee) {
                            echo 'Start your onboarding journey today';
                        } elseif ($employeeId === 'guest') {
                            echo 'Your gateway to professional growth and skill development';
                        } else {
                            echo 'Your personalized learning dashboard for professional growth';
                        }
                        ?>
                    </p>
                    <?php if ($employeeId && $employeeId !== 'guest'): ?>
                    <div style="margin-top: 1rem; color: #8b8ba7; font-size: 0.9rem; display: flex; align-items: center; gap: 1rem; justify-content: center; flex-wrap: wrap;">
                        <span><i class="fas fa-id-card"></i> Employee ID: <?php echo htmlspecialchars($employeeId); ?></span>
                        <span>|</span>
                        <span>Department: <?php echo htmlspecialchars($department); ?></span>
                        <?php if ($email): ?>
                        <span>|</span>
                        <span>Email: <?php echo htmlspecialchars($email); ?></span>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>

                <?php if ($isAdmin): ?>
                <!-- Admin Dashboard - ONLY SHOWS FOR ADMINS -->
                <div class="admin-dashboard-section">
                    <div class="admin-header">
                        <div class="admin-icon">
                            <i class="fas fa-shield-alt"></i>
                        </div>
                        <div class="admin-title-wrapper">
                            <h2>Administrator Control Panel</h2>
                            <p class="admin-subtitle">Centralized access to all administrative features</p>
                        </div>
                    </div>

                    <div class="action-grid">
                        <a href="courseenrollment.php" class="action-card admin-card">
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-graduation-cap"></i>
                                </div>
                            </div>
                            <div class="action-title">Course Enrollment Admin</div>
                            <div class="action-description">Manage student enrollments and course capacity</div>
                        </a>

                        <a href="coursetracking.php" class="action-card admin-card">
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-chart-line"></i>
                                </div>
                            </div>
                            <div class="action-title">Course Tracking Admin</div>
                            <div class="action-description">Monitor student progress and generate reports</div>
                        </a>

                        <a href="elearning.php" class="action-card admin-card">
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-play-circle"></i>
                                </div>
                            </div>
                            <div class="action-title">E-Learning Admin</div>
                            <div class="action-description">Create and manage online courses</div>
                        </a>

                        <a href="training.php" class="action-card admin-card">
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-chalkboard-teacher"></i>
                                </div>
                            </div>
                            <div class="action-title">Training Management Admin</div>
                            <div class="action-description">Manage training programs and schedules</div>
                        </a>

                        <a href="Virtual.php" class="action-card admin-card">
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-laptop"></i>
                                </div>
                            </div>
                            <div class="action-title">Virtual Training Admin</div>
                            <div class="action-description">Manage virtual training sessions and webinars</div>
                        </a>

                        <a href="certification.php" class="action-card admin-card">
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-certificate"></i>
                                </div>
                            </div>
                            <div class="action-title">Certifications Admin</div>
                            <div class="action-description">Manage and issue professional certifications</div>
                        </a>

                        <a href="skillsgap.php" class="action-card admin-card">
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-brain"></i>
                                </div>
                            </div>
                            <div class="action-title">Skills Analysis Admin</div>
                            <div class="action-description">Analyze skills gaps and development needs</div>
                        </a>
                    </div>
                </div>
                <?php else: ?>
                <!-- Quick Actions - FOR EMPLOYEES ONLY (Not for Admins) -->
                <div class="quick-actions-section">
                    <div class="section-header">
                        <div class="section-icon">
                            <i class="fas fa-rocket"></i>
                        </div>
                        <h2 class="section-title"><?php echo $isNewEmployee ? 'Available for You' : 'Quick Actions'; ?></h2>
                    </div>

                    <div class="action-grid">
                        <div class="action-card <?php echo $isNewEmployee ? 'locked' : ''; ?>" 
                             onclick="<?php echo $isNewEmployee ? 'showAccessDenied()' : 'window.location.href=\'courseenrollment.php\''; ?>">
                            <?php if ($isNewEmployee): ?>
                            <div class="lock-overlay">
                                <i class="fas fa-lock"></i>
                            </div>
                            <?php endif; ?>
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-graduation-cap"></i>
                                </div>
                            </div>
                            <div class="action-title">Enroll in Courses</div>
                            <div class="action-description"><?php echo $isNewEmployee ? 'Complete onboarding to unlock' : 'Browse available courses and start learning'; ?></div>
                        </div>

                        <div class="action-card <?php echo $isNewEmployee ? 'locked' : ''; ?>" 
                             onclick="<?php echo $isNewEmployee ? 'showAccessDenied()' : 'window.location.href=\'coursetracking.php\''; ?>">
                            <?php if ($isNewEmployee): ?>
                            <div class="lock-overlay">
                                <i class="fas fa-lock"></i>
                            </div>
                            <?php endif; ?>
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-chart-bar"></i>
                                </div>
                            </div>
                            <div class="action-title">Track Progress</div>
                            <div class="action-description"><?php echo $isNewEmployee ? 'Complete onboarding to unlock' : 'Monitor your learning progress'; ?></div>
                        </div>

                        <a href="elearning.php" class="action-card">
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-play-circle"></i>
                                </div>
                            </div>
                            <div class="action-title">E-Learning</div>
                            <div class="action-description">Access online learning materials and resources</div>
                        </a>

                        <div class="action-card <?php echo $isNewEmployee ? 'locked' : ''; ?>" 
                             onclick="<?php echo $isNewEmployee ? 'showAccessDenied()' : 'window.location.href=\'training.php\''; ?>">
                            <?php if ($isNewEmployee): ?>
                            <div class="lock-overlay">
                                <i class="fas fa-lock"></i>
                            </div>
                            <?php endif; ?>
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-chalkboard-teacher"></i>
                                </div>
                            </div>
                            <div class="action-title">Training Programs</div>
                            <div class="action-description"><?php echo $isNewEmployee ? 'Complete onboarding to unlock' : 'Access structured training programs'; ?></div>
                        </div>

                        <div class="action-card <?php echo $isNewEmployee ? 'locked' : ''; ?>" 
                             onclick="<?php echo $isNewEmployee ? 'showAccessDenied()' : 'window.location.href=\'Virtual.php\''; ?>">
                            <?php if ($isNewEmployee): ?>
                            <div class="lock-overlay">
                                <i class="fas fa-lock"></i>
                            </div>
                            <?php endif; ?>
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-laptop"></i>
                                </div>
                            </div>
                            <div class="action-title">Virtual Training</div>
                            <div class="action-description"><?php echo $isNewEmployee ? 'Complete onboarding to unlock' : 'Join live virtual training sessions'; ?></div>
                        </div>

                        <div class="action-card <?php echo $isNewEmployee ? 'locked' : ''; ?>" 
                             onclick="<?php echo $isNewEmployee ? 'showAccessDenied()' : 'window.location.href=\'certification.php\''; ?>">
                            <?php if ($isNewEmployee): ?>
                            <div class="lock-overlay">
                                <i class="fas fa-lock"></i>
                            </div>
                            <?php endif; ?>
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-certificate"></i>
                                </div>
                            </div>
                            <div class="action-title">Certifications</div>
                            <div class="action-description"><?php echo $isNewEmployee ? 'Complete onboarding to unlock' : 'Earn professional certifications'; ?></div>
                        </div>

                        <div class="action-card <?php echo $isNewEmployee ? 'locked' : ''; ?>" 
                             onclick="<?php echo $isNewEmployee ? 'showAccessDenied()' : 'window.location.href=\'skillsgap.php\''; ?>">
                            <?php if ($isNewEmployee): ?>
                            <div class="lock-overlay">
                                <i class="fas fa-lock"></i>
                            </div>
                            <?php endif; ?>
                            <div class="action-header">
                                <div class="action-icon">
                                    <i class="fas fa-brain"></i>
                                </div>
                            </div>
                            <div class="action-title">Skills Analysis</div>
                            <div class="action-description"><?php echo $isNewEmployee ? 'Complete onboarding to unlock' : 'Identify and develop key skills'; ?></div>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <!-- Access Denied Modal -->
    <div class="modal" id="accessModal">
        <div class="modal-content">
            <div class="modal-header">
                <div class="modal-icon">
                    <i class="fas fa-lock"></i>
                </div>
                <div class="modal-title">Access Restricted</div>
            </div>
            <div class="modal-body">
                <p>This feature is currently locked for new employees in probationary status.</p>
                <p><strong>What you can do:</strong></p>
                <ul>
                    <li>View e-learning materials</li>
                    <li>Wait for administrator approval</li>
                </ul>
            </div>
            <div class="modal-footer">
                <button class="modal-btn modal-btn-primary" onclick="window.location.href='elearning.php'">
                    <i class="fas fa-play-circle"></i> Go to E-Learning
                </button>
                <button class="modal-btn modal-btn-secondary" onclick="closeModal()">
                    Close
                </button>
            </div>
        </div>
    </div>

    <script>
        // Modal Functions
        function showAccessDenied() {
            document.getElementById('accessModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('accessModal').classList.remove('active');
        }

        // Sidebar Functions
        function toggleSidebar() {
            const sidebar = document.getElementById('sidebar');
            const toggleIcon = document.getElementById('toggleIcon');
            
            sidebar.classList.toggle('collapsed');
            toggleIcon.classList.toggle('fa-chevron-left');
            toggleIcon.classList.toggle('fa-chevron-right');
        }

        function toggleMobileMenu() {
            document.getElementById('sidebar').classList.toggle('mobile-open');
        }

        // Event Listeners
        document.addEventListener('DOMContentLoaded', function() {
            // Close modal on outside click
            document.getElementById('accessModal').addEventListener('click', function(e) {
                if (e.target === this) closeModal();
            });

            // Close modal with Escape key
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape') closeModal();
            });

            // Animate cards on load
            const cards = document.querySelectorAll('.action-card');
            cards.forEach((card, index) => {
                card.style.animationDelay = `${index * 0.1}s`;
                card.classList.add('fade-in');
            });

            // Close mobile menu when clicking outside
            document.addEventListener('click', function(e) {
                const sidebar = document.getElementById('sidebar');
                const mobileToggle = document.querySelector('.mobile-menu-toggle');
                
                if (window.innerWidth <= 768 && 
                    !sidebar.contains(e.target) && 
                    !mobileToggle.contains(e.target) &&
                    sidebar.classList.contains('mobile-open')) {
                    sidebar.classList.remove('mobile-open');
                }
            });
        });
    </script>
</body>
</html>