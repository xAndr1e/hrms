<?php
session_start();

// Check if user is logged in
$employeeId = isset($_SESSION['employee_id']) ? $_SESSION['employee_id'] : null;

if (!$employeeId) {
    header('Location: http://localhost/HRMS/modules/learning/login.php');
    exit();
}

// Admin password protection
$adminPassword = 'admin'; // Change this to your desired password
$isAdminAuthenticated = isset($_SESSION['admin_authenticated']) && $_SESSION['admin_authenticated'] === true;

// Handle admin login
if (isset($_POST['admin_login'])) {
    if ($_POST['admin_password'] === $adminPassword) {
        $_SESSION['admin_authenticated'] = true;
        $isAdminAuthenticated = true;
    } else {
        $loginError = 'Incorrect password. Please try again.';
    }
}

// Handle admin logout
if (isset($_GET['admin_logout'])) {
    unset($_SESSION['admin_authenticated']);
    header('Location: admin_approval.php');
    exit();
}

// If not authenticated, show login form
if (!$isAdminAuthenticated) {
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Admin Login - Employee Approval</title>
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
                background: #000000;
                color: #ffffff;
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 2rem;
            }

            .background-pattern {
                position: fixed;
                top: 0;
                left: 0;
                width: 100%;
                height: 100%;
                background: 
                    radial-gradient(circle at 20% 20%, rgba(120, 119, 198, 0.1) 0%, transparent 50%),
                    radial-gradient(circle at 80% 80%, rgba(255, 107, 107, 0.1) 0%, transparent 50%);
                z-index: -1;
            }

            .login-container {
                width: 100%;
                max-width: 450px;
            }

            .login-card {
                background: rgba(15, 15, 15, 0.95);
                backdrop-filter: blur(10px);
                border: 1px solid rgba(255, 255, 255, 0.1);
                border-radius: 20px;
                padding: 3rem;
                box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
            }

            .login-header {
                text-align: center;
                margin-bottom: 2rem;
            }

            .login-icon {
                width: 80px;
                height: 80px;
                background: linear-gradient(135deg, #667eea, #764ba2);
                border-radius: 20px;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 2rem;
                margin: 0 auto 1.5rem;
            }

            .login-title {
                font-size: 1.8rem;
                font-weight: 700;
                margin-bottom: 0.5rem;
            }

            .login-subtitle {
                color: #a0a0a0;
                font-size: 0.95rem;
            }

            .form-group {
                margin-bottom: 1.5rem;
            }

            .form-label {
                display: block;
                margin-bottom: 0.5rem;
                font-weight: 500;
                color: #ffffff;
            }

            .form-input {
                width: 100%;
                padding: 0.85rem 1rem;
                background: rgba(255, 255, 255, 0.05);
                border: 1px solid rgba(255, 255, 255, 0.1);
                border-radius: 10px;
                color: #ffffff;
                font-size: 1rem;
                font-family: 'Inter', sans-serif;
                transition: all 0.3s ease;
            }

            .form-input:focus {
                outline: none;
                border-color: #667eea;
                background: rgba(255, 255, 255, 0.08);
            }

            .submit-btn {
                width: 100%;
                padding: 0.95rem;
                background: linear-gradient(135deg, #667eea, #764ba2);
                border: none;
                border-radius: 10px;
                color: #ffffff;
                font-weight: 600;
                font-size: 1rem;
                cursor: pointer;
                transition: all 0.3s ease;
                display: flex;
                align-items: center;
                justify-content: center;
                gap: 0.5rem;
            }

            .submit-btn:hover {
                transform: translateY(-2px);
                box-shadow: 0 10px 25px rgba(102, 126, 234, 0.3);
            }

            .back-link {
                display: block;
                text-align: center;
                margin-top: 1.5rem;
                color: #a0a0a0;
                text-decoration: none;
                font-size: 0.9rem;
                transition: color 0.3s ease;
            }

            .back-link:hover {
                color: #667eea;
            }

            .alert-error {
                background: rgba(255, 107, 107, 0.1);
                border: 1px solid rgba(255, 107, 107, 0.3);
                color: #ff6b6b;
                padding: 0.85rem;
                border-radius: 10px;
                margin-bottom: 1.5rem;
                display: flex;
                align-items: center;
                gap: 0.5rem;
            }
        </style>
    </head>
    <body>
        <div class="background-pattern"></div>
        
        <div class="login-container">
            <div class="login-card">
                <div class="login-header">
                    <div class="login-icon">
                        <i class="fas fa-shield-alt"></i>
                    </div>
                    <h1 class="login-title">Admin Access</h1>
                    <p class="login-subtitle">Enter admin password to access employee approvals</p>
                </div>

                <?php if (isset($loginError)): ?>
                    <div class="alert-error">
                        <i class="fas fa-exclamation-circle"></i>
                        <?php echo htmlspecialchars($loginError); ?>
                    </div>
                <?php endif; ?>

                <form method="POST">
                    <div class="form-group">
                        <label class="form-label">Admin Password</label>
                        <input type="password" name="admin_password" class="form-input" placeholder="Enter password" required autofocus>
                    </div>
                    <button type="submit" name="admin_login" class="submit-btn">
                        <i class="fas fa-sign-in-alt"></i>
                        Access Admin Panel
                    </button>
                </form>

                <a href="http://localhost/HRMS/modules/learning/employee_dashboard.php" class="back-link">
                    <i class="fas fa-arrow-left"></i> Back to Dashboard
                </a>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit();
}

// Database connection
try {
    $pdo = new PDO("mysql:host=localhost;dbname=mock", "root", "");
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Handle approval action
$successMessage = '';
$errorMessage = '';

if (isset($_POST['approve_employee'])) {
    $employeeToApprove = $_POST['employee_id'];
    
    try {
        $stmt = $pdo->prepare("UPDATE em_admin SET status = 'Regular' WHERE id = ? AND status = 'New'");
        $stmt->execute([$employeeToApprove]);
        
        if ($stmt->rowCount() > 0) {
            $successMessage = "Employee has been successfully approved and promoted to Regular status!";
        } else {
            $errorMessage = "Failed to approve employee. Employee may not exist or is already Regular.";
        }
    } catch(PDOException $e) {
        $errorMessage = "Error: " . $e->getMessage();
    }
}

// Fetch all new employees
try {
    $stmt = $pdo->query("SELECT id, first_name, middle, last_name, position, department, status FROM em_admin WHERE status = 'New' ORDER BY id DESC");
    $newEmployees = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $errorMessage = "Error fetching employees: " . $e->getMessage();
    $newEmployees = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Approval - Admin Panel</title>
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
            background: #000000;
            color: #ffffff;
            min-height: 100vh;
            padding: 2rem;
        }

        .background-pattern {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: 
                radial-gradient(circle at 20% 20%, rgba(120, 119, 198, 0.1) 0%, transparent 50%),
                radial-gradient(circle at 80% 80%, rgba(255, 107, 107, 0.1) 0%, transparent 50%);
            z-index: -1;
        }

        .container {
            max-width: 1200px;
            margin: 0 auto;
        }

        .header {
            background: rgba(15, 15, 15, 0.8);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 16px;
            padding: 2rem;
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header-title {
            display: flex;
            align-items: center;
            gap: 1rem;
        }

        .header-icon {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #667eea, #764ba2);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        h1 {
            font-size: 1.8rem;
            font-weight: 700;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            background: rgba(255, 255, 255, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            border-radius: 8px;
            color: #ffffff;
            text-decoration: none;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .back-btn:hover {
            background: rgba(255, 255, 255, 0.15);
            transform: translateY(-2px);
        }

        .alert {
            padding: 1rem;
            border-radius: 10px;
            margin-bottom: 1.5rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .alert-success {
            background: rgba(67, 233, 123, 0.1);
            border: 1px solid rgba(67, 233, 123, 0.3);
            color: #43e97b;
        }

        .alert-error {
            background: rgba(255, 107, 107, 0.1);
            border: 1px solid rgba(255, 107, 107, 0.3);
            color: #ff6b6b;
        }

        .employees-card {
            background: rgba(15, 15, 15, 0.8);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 16px;
            padding: 2rem;
        }

        .card-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            margin-bottom: 2rem;
            padding-bottom: 1rem;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .card-icon {
            width: 40px;
            height: 40px;
            background: linear-gradient(135deg, #fa709a, #fee140);
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
        }

        .card-title {
            font-size: 1.3rem;
            font-weight: 600;
        }

        .employees-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0 0.5rem;
        }

        .employees-table thead th {
            text-align: left;
            padding: 1rem;
            font-weight: 600;
            color: #a0a0a0;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .employees-table tbody tr {
            background: rgba(255, 255, 255, 0.03);
            border-radius: 8px;
            transition: all 0.3s ease;
        }

        .employees-table tbody tr:hover {
            background: rgba(255, 255, 255, 0.08);
            transform: translateX(5px);
        }

        .employees-table tbody td {
            padding: 1.25rem 1rem;
            border-top: 1px solid rgba(255, 255, 255, 0.05);
            border-bottom: 1px solid rgba(255, 255, 255, 0.05);
        }

        .employees-table tbody td:first-child {
            border-left: 1px solid rgba(255, 255, 255, 0.05);
            border-radius: 8px 0 0 8px;
        }

        .employees-table tbody td:last-child {
            border-right: 1px solid rgba(255, 255, 255, 0.05);
            border-radius: 0 8px 8px 0;
        }

        .employee-name {
            font-weight: 600;
            color: #ffffff;
            font-size: 1rem;
        }

        .employee-info {
            color: #a0a0a0;
            font-size: 0.85rem;
            margin-top: 0.25rem;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.25rem;
            padding: 0.35rem 0.75rem;
            background: rgba(250, 112, 154, 0.2);
            border: 1px solid rgba(250, 112, 154, 0.4);
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #fa709a;
        }

        .approve-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.6rem 1.25rem;
            background: linear-gradient(135deg, #43e97b, #38f9d7);
            border: none;
            border-radius: 8px;
            color: #000000;
            font-weight: 600;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .approve-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(67, 233, 123, 0.3);
        }

        .approve-btn:active {
            transform: translateY(0);
        }

        .empty-state {
            text-align: center;
            padding: 4rem 2rem;
        }

        .empty-icon {
            font-size: 4rem;
            color: #666;
            margin-bottom: 1rem;
        }

        .empty-text {
            color: #a0a0a0;
            font-size: 1.1rem;
        }

        @media (max-width: 768px) {
            body {
                padding: 1rem;
            }

            .header {
                flex-direction: column;
                gap: 1rem;
            }

            .employees-table {
                display: block;
                overflow-x: auto;
            }

            .employees-table thead {
                display: none;
            }

            .employees-table tbody tr {
                display: block;
                margin-bottom: 1rem;
                padding: 1rem;
            }

            .employees-table tbody td {
                display: block;
                padding: 0.5rem 0;
                border: none !important;
                border-radius: 0 !important;
            }

            .employees-table tbody td:before {
                content: attr(data-label);
                font-weight: 600;
                color: #a0a0a0;
                display: block;
                margin-bottom: 0.25rem;
                font-size: 0.75rem;
                text-transform: uppercase;
            }
        }
    </style>
</head>
<body>
    <div class="background-pattern"></div>

    <div class="container">
        <div class="header">
            <div class="header-title">
                <div class="header-icon">
                    <i class="fas fa-user-check"></i>
                </div>
                <h1>Employee Approval Panel</h1>
            </div>
            <div style="display: flex; gap: 1rem;">
                <a href="?admin_logout=1" class="back-btn" style="background: rgba(255, 107, 107, 0.1); border-color: rgba(255, 107, 107, 0.3); color: #ff6b6b;">
                    <i class="fas fa-sign-out-alt"></i>
                    Logout
                </a>
                <a href="http://localhost/HRMS/modules/learning/employee_dashboard.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i>
                    Back to Dashboard
                </a>
            </div>
        </div>

        <?php if ($successMessage): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i>
                <?php echo htmlspecialchars($successMessage); ?>
            </div>
        <?php endif; ?>

        <?php if ($errorMessage): ?>
            <div class="alert alert-error">
                <i class="fas fa-exclamation-triangle"></i>
                <?php echo htmlspecialchars($errorMessage); ?>
            </div>
        <?php endif; ?>

        <div class="employees-card">
            <div class="card-header">
                <div class="card-icon">
                    <i class="fas fa-users"></i>
                </div>
                <h2 class="card-title">Pending Approvals (<?php echo count($newEmployees); ?>)</h2>
            </div>

            <?php if (empty($newEmployees)): ?>
                <div class="empty-state">
                    <div class="empty-icon">
                        <i class="fas fa-check-double"></i>
                    </div>
                    <p class="empty-text">All caught up! No pending employee approvals at this time.</p>
                </div>
            <?php else: ?>
                <table class="employees-table">
                    <thead>
                        <tr>
                            <th>Employee ID</th>
                            <th>Name</th>
                            <th>Position</th>
                            <th>Department</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($newEmployees as $emp): ?>
                        <tr>
                            <td data-label="Employee ID">#<?php echo htmlspecialchars($emp['id']); ?></td>
                            <td data-label="Name">
                                <div class="employee-name">
                                    <?php 
                                    $fullName = $emp['first_name'];
                                    if (!empty($emp['middle'])) {
                                        $fullName .= ' ' . $emp['middle'];
                                    }
                                    $fullName .= ' ' . $emp['last_name'];
                                    echo htmlspecialchars($fullName);
                                    ?>
                                </div>
                                <div class="employee-info"><?php echo htmlspecialchars($emp['position']); ?></div>
                            </td>
                            <td data-label="Position"><?php echo htmlspecialchars($emp['position']); ?></td>
                            <td data-label="Department"><?php echo htmlspecialchars($emp['department']); ?></td>
                            <td data-label="Status">
                                <span class="status-badge">
                                    <i class="fas fa-clock"></i>
                                    <?php echo htmlspecialchars($emp['status']); ?>
                                </span>
                            </td>
                            <td data-label="Action">
                                <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to approve this employee? This will grant them full access to all modules.');">
                                    <input type="hidden" name="employee_id" value="<?php echo $emp['id']; ?>">
                                    <button type="submit" name="approve_employee" class="approve-btn">
                                        <i class="fas fa-check"></i>
                                        Approve
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <script>
        // Add animation on page load
        document.addEventListener('DOMContentLoaded', function() {
            const rows = document.querySelectorAll('.employees-table tbody tr');
            rows.forEach((row, index) => {
                row.style.opacity = '0';
                row.style.transform = 'translateY(20px)';
                setTimeout(() => {
                    row.style.transition = 'all 0.5s ease';
                    row.style.opacity = '1';
                    row.style.transform = 'translateY(0)';
                }, index * 100);
            });
        });

        // Auto-hide alerts after 5 seconds
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                alert.style.transition = 'all 0.5s ease';
                alert.style.opacity = '0';
                alert.style.transform = 'translateY(-20px)';
                setTimeout(() => alert.remove(), 500);
            });
        }, 5000);
    </script>
</body>
</html>