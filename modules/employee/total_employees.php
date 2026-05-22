<?php
include 'db.php';
include 'employee_notification.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Handle Archive Action - Redirect to confirmation page
if (isset($_GET['archive_id'])) {
    $employee_id = filter_input(INPUT_GET, 'archive_id', FILTER_VALIDATE_INT);
    
    if ($employee_id && $employee_id > 0) {
        // Redirect to archive confirmation page
        header("Location: archive_confirm.php?employee_id=" . $employee_id);
        exit();
    }
}

// Get new employee statistics
$newEmployeeStats = getNewEmployeeStats($connection, 7); // Last 7 days
$todayCount = getTodayNewEmployeesCount($connection);
$recentNewEmployees = getRecentNewEmployees($connection, 5); // Last 5 new employees

// Get recent archived employees (last 30 days)
$recentArchivedEmployees = [];
$archived_query = "SELECT * FROM em_employee 
                   WHERE status = 'Archived' 
                   AND date_hired >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                   ORDER BY date_hired DESC 
                   LIMIT 5";
$archived_result = $connection->query($archived_query);
if ($archived_result && $archived_result->num_rows > 0) {
    while ($row = $archived_result->fetch_assoc()) {
        $recentArchivedEmployees[] = $row;
    }
}

// Get all employees from the single em_employee table
$sql = "SELECT * FROM em_employee WHERE status != 'Archived' ORDER BY department, last_name, first_name";
$result = $connection->query($sql);

$active = 'index.php';
$base = "/hrms/modules/employee";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Total Employees - Kupal University</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/hrms/public/styles/header.css">
    <link rel="stylesheet" href="/hrms/public/styles/sidebar.css">
    <link rel="icon" href="<?php echo $base; ?>/img/k.png" type="image/png">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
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

        body {
            background: var(--bg-primary);
            color: var(--text-primary);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            margin: 0;
        }

        .main-content {
            margin-left: 250px;
            padding: 30px;
            min-height: 100vh;
            background: var(--bg-primary);
        }

        .dashboard-header {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 32px var(--shadow);
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
        }

        .page-subtitle {
            color: var(--text-secondary);
            font-size: 1.1rem;
            margin-bottom: 0;
        }

        /* Navigation Buttons */
        .nav-buttons {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
        }

        .btn-nav {
            padding: 12px 25px;
            border: none;
            border-radius: 10px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--accent), #6c5ce7);
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, var(--accent-hover), #5b4cd6);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 217, 255, 0.3);
        }

        .btn-secondary {
            background: var(--bg-card);
            color: var(--text-primary);
            border: 1px solid var(--border);
        }

        .btn-secondary:hover {
            background: var(--bg-tertiary);
            border-color: var(--accent);
        }

        /* Search Box Styling */
        .search-box {
            margin-bottom: 25px;
            display: flex;
            justify-content: flex-end;
        }

        .search-box input {
            width: 300px;
            padding: 12px 20px;
            border-radius: 25px;
            border: 1px solid var(--border);
            background: var(--bg-card);
            color: var(--text-primary);
            outline: none;
            transition: all 0.3s ease;
            font-size: 0.95rem;
        }

        .search-box input::placeholder {
            color: var(--text-muted);
        }

        .search-box input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 15px rgba(0, 217, 255, 0.3);
            background: var(--bg-tertiary);
        }

        /* Table Styling */
        .table-container {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 25px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 32px var(--shadow);
            overflow: hidden;
        }

        .table {
            background: transparent;
            color: var(--text-primary);
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }

        .table thead th {
            background: var(--bg-tertiary);
            color: var(--text-primary);
            border-bottom: 2px solid var(--accent);
            padding: 15px 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.85rem;
        }

        .table tbody tr {
            background: var(--bg-card);
            transition: all 0.3s ease;
            border-bottom: 1px solid var(--border);
        }

        .table tbody tr:hover {
            background: var(--bg-tertiary);
            transform: translateX(5px);
            box-shadow: 0 4px 15px var(--shadow);
        }

        .table tbody td {
            padding: 15px 12px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
            color: var(--text-secondary);
        }

        .table tbody tr:last-child td {
            border-bottom: none;
        }

        /* Status Badges */
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
            display: inline-block;
            min-width: 80px;
            text-align: center;
            line-height: 1.2;
        }

        .status-full-time {
            background: rgba(0, 255, 136, 0.2);
            color: #00ff88;
            border: 1px solid #00ff88;
        }

        .status-part-time {
            background: rgba(255, 165, 2, 0.2);
            color: #ffa502;
            border: 1px solid #ffa502;
        }

        .status-contractual {
            background: rgba(0, 217, 255, 0.2);
            color: #00d9ff;
            border: 1px solid #00d9ff;
        }

        .status-probationary {
            background: rgba(108, 92, 231, 0.2);
            color: #6c5ce7;
            border: 1px solid #6c5ce7;
        }

        .status-archived {
            background: rgba(255, 71, 87, 0.2);
            color: #ff4757;
            border: 1px solid #ff4757;
        }

        .status-inactive {
            background: rgba(139, 139, 167, 0.2);
            color: #8b8ba7;
            border: 1px solid #8b8ba7;
        }

        .status-active {
            background: rgba(0, 255, 136, 0.2);
            color: #00ff88;
            border: 1px solid #00ff88;
        }

        /* Department Badges */
        .department-badge {
            padding: 6px 12px;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .dept-hr {
            background: rgba(0, 217, 255, 0.2);
            color: var(--accent);
            border: 1px solid var(--accent);
        }

        .dept-faculty {
            background: rgba(255, 165, 2, 0.2);
            color: var(--warning);
            border: 1px solid var(--warning);
        }

        .dept-liabilities {
            background: rgba(255, 71, 87, 0.2);
            color: var(--danger);
            border: 1px solid var(--danger);
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 8px;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn-action {
            padding: 6px 12px;
            border: none;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }

        .btn-edit {
            background: rgba(0, 217, 255, 0.2);
            color: var(--accent);
            border: 1px solid var(--accent);
        }

        .btn-edit:hover {
            background: var(--accent);
            color: var(--bg-primary);
        }

        .btn-archive {
            background: rgba(255, 71, 87, 0.2);
            color: var(--danger);
            border: 1px solid var(--danger);
        }

        .btn-archive:hover {
            background: var(--danger);
            color: white;
        }

        .btn-notify {
            background: rgba(255, 193, 7, 0.2);
            color: #ffc107;
            border: 1px solid #ffc107;
        }

        .btn-notify:hover {
            background: #ffc107;
            color: var(--bg-primary);
        }

        .btn-reply {
            background: rgba(147, 51, 234, 0.2);
            color: #9333ea;
            border: 1px solid #9333ea;
        }

        .btn-reply:hover {
            background: #9333ea;
            color: white;
        }

        .btn-renew {
            background: rgba(0, 255, 136, 0.2);
            color: var(--success);
            border: 1px solid var(--success);
        }

        .btn-renew:hover {
            background: var(--success);
            color: var(--bg-primary);
        }

        /* Alert Messages */
        .alert-message {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: 1px solid;
            animation: fadeInUp 0.5s ease-out;
        }

        .alert-success {
            background: rgba(0, 255, 136, 0.1);
            color: var(--success);
            border-color: var(--success);
        }

        .alert-error {
            background: rgba(255, 71, 87, 0.1);
            color: var(--danger);
            border-color: var(--danger);
        }

        .alert-info {
            background: rgba(0, 217, 255, 0.1);
            color: var(--accent);
            border-color: var(--accent);
        }

        .alert-warning {
            background: rgba(255, 165, 2, 0.1);
            color: var(--warning);
            border-color: var(--warning);
        }

        /* New Employee Alert */
        .new-employee-alert {
            background: linear-gradient(135deg, rgba(0, 255, 136, 0.1), rgba(0, 217, 255, 0.1));
            border: 1px solid var(--success);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 25px;
            animation: pulse 2s infinite;
        }

        /* Archive Alert */
        .archive-alert {
            background: linear-gradient(135deg, rgba(255, 71, 87, 0.1), rgba(255, 165, 2, 0.1));
            border: 1px solid var(--danger);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 25px;
            animation: pulse-red 2s infinite;
        }

        /* Reply Modal */
        .modal-overlay {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.8);
            z-index: 1000;
            backdrop-filter: blur(5px);
        }

        .modal-content {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 30px;
            width: 90%;
            max-width: 600px;
            border: 1px solid var(--border);
            box-shadow: 0 20px 60px var(--shadow);
        }

        .modal-header {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }

        .modal-title {
            font-size: 1.5rem;
            font-weight: 600;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .close-modal {
            background: none;
            border: none;
            color: var(--text-secondary);
            font-size: 1.5rem;
            cursor: pointer;
            transition: color 0.3s ease;
        }

        .close-modal:hover {
            color: var(--danger);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            color: var(--text-primary);
            font-weight: 600;
        }

        .form-input, .form-textarea, .form-select {
            width: 100%;
            padding: 12px 15px;
            border-radius: 10px;
            border: 1px solid var(--border);
            background: var(--bg-card);
            color: var(--text-primary);
            font-size: 0.95rem;
            transition: all 0.3s ease;
        }

        .form-input:focus, .form-textarea:focus, .form-select:focus {
            outline: none;
            border-color: var(--accent);
            box-shadow: 0 0 15px rgba(0, 217, 255, 0.3);
            background: var(--bg-tertiary);
        }

        .form-textarea {
            resize: vertical;
            min-height: 120px;
            font-family: inherit;
        }

        .modal-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 25px;
        }

        .btn-modal {
            padding: 10px 20px;
            border: none;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
        }

        .btn-modal-primary {
            background: var(--accent);
            color: var(--bg-primary);
        }

        .btn-modal-primary:hover {
            background: var(--accent-hover);
            transform: translateY(-2px);
        }

        .btn-modal-secondary {
            background: var(--bg-card);
            color: var(--text-primary);
            border: 1px solid var(--border);
        }

        .btn-modal-secondary:hover {
            background: var(--bg-tertiary);
        }

        /* Animation */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes pulse {
            0% { box-shadow: 0 0 0 0 rgba(0, 255, 136, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(0, 255, 136, 0); }
            100% { box-shadow: 0 0 0 0 rgba(0, 255, 136, 0); }
        }

        @keyframes pulse-red {
            0% { box-shadow: 0 0 0 0 rgba(255, 71, 87, 0.4); }
            70% { box-shadow: 0 0 0 10px rgba(255, 71, 87, 0); }
            100% { box-shadow: 0 0 0 0 rgba(255, 71, 87, 0); }
        }

        .table-container {
            animation: fadeInUp 0.6s ease-out;
        }

        /* Stats Summary */
        .stats-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            border: 1px solid var(--border);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: var(--accent);
            box-shadow: 0 8px 25px rgba(0, 217, 255, 0.2);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .stat-total { color: var(--accent); }
        .stat-hr { color: var(--success); }
        .stat-faculty { color: var(--warning); }
        .stat-liabilities { color: var(--danger); }

        .stat-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 500;
        }

        /* Section Card */
        .section-card {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 25px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 32px var(--shadow);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 20px;
            }
            
            .dashboard-header {
                padding: 20px;
                margin-bottom: 20px;
            }
            
            .page-title {
                font-size: 2rem;
            }
            
            .nav-buttons {
                flex-direction: column;
            }
            
            .search-box {
                justify-content: center;
            }
            
            .search-box input {
                width: 100%;
            }
            
            .table-container {
                padding: 15px;
                overflow-x: auto;
            }
            
            .stats-summary {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .action-buttons {
                flex-direction: column;
                gap: 5px;
            }

            .modal-content {
                width: 95%;
                padding: 20px;
            }

            .modal-actions {
                flex-direction: column;
            }
        }

        /* Scrollbar Styling */
        .table-container::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        .table-container::-webkit-scrollbar-track {
            background: var(--bg-tertiary);
            border-radius: 10px;
        }

        .table-container::-webkit-scrollbar-thumb {
            background: var(--accent);
            border-radius: 10px;
        }

        .table-container::-webkit-scrollbar-thumb:hover {
            background: var(--accent-hover);
        }
    </style>
</head>
<body>
<?php
    include_once('../../public/partials/header.php');
    include_once('../../public/partials/sidebar.php');
?>

<div class="main-content">
    <!-- Dashboard Header -->
    <div class="dashboard-header">
        <h1 class="page-title">Total Employees</h1>
        <p class="page-subtitle">Comprehensive overview of all university employees across departments</p>
        
        <!-- Stats Summary -->
        <div class="stats-summary">
            <?php
            // Get counts for each department from the single table (excluding archived)
            $hr_count = $connection->query("SELECT COUNT(*) as total FROM em_employee WHERE department = 'HR/STAFF' AND status != 'Archived'")->fetch_assoc()['total'] ?? 0;
            $faculty_count = $connection->query("SELECT COUNT(*) as total FROM em_employee WHERE department = 'FACULTY' AND status != 'Archived'")->fetch_assoc()['total'] ?? 0;
            $liabilities_count = $connection->query("SELECT COUNT(*) as total FROM em_employee WHERE department = 'LIABILITIES' AND status != 'Archived'")->fetch_assoc()['total'] ?? 0;
            $total_count = $hr_count + $faculty_count + $liabilities_count;
            
            // Get archived count
            $archived_count = $connection->query("SELECT COUNT(*) as total FROM em_employee WHERE status = 'Archived'")->fetch_assoc()['total'] ?? 0;
            ?>
            <div class="stat-card">
                <div class="stat-number stat-total"><?= $total_count ?></div>
                <div class="stat-label">Active Employees</div>
            </div>
            <div class="stat-card">
                <div class="stat-number stat-hr"><?= $hr_count ?></div>
                <div class="stat-label">HR/Staff</div>
            </div>
            <div class="stat-card">
                <div class="stat-number stat-faculty"><?= $faculty_count ?></div>
                <div class="stat-label">Faculty</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color: var(--danger);"><?= $archived_count ?></div>
                <div class="stat-label">Archived</div>
            </div>
        </div>
    </div>

    <!-- New Employees Alert Section -->
    <?php if ($todayCount > 0): ?>
    <div class="new-employee-alert">
        <div style="display: flex; align-items: center; justify-content: space-between;">
            <div style="display: flex; align-items: center; gap: 15px;">
                <div style="
                    background: var(--success);
                    color: var(--bg-primary);
                    width: 40px;
                    height: 40px;
                    border-radius: 50%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-weight: bold;
                    font-size: 1.2rem;
                ">
                    <?= $todayCount ?>
                </div>
                <div>
                    <h3 style="color: var(--success); margin: 0 0 5px 0; font-size: 1.3rem;">
                        <i class="fas fa-user-plus"></i> New Employee<?= $todayCount > 1 ? 's' : '' ?> Added Today!
                    </h3>
                    <p style="color: var(--text-secondary); margin: 0;">
                        <?= $todayCount ?> new employee<?= $todayCount > 1 ? 's have' : ' has' ?> been added to the system today.
                    </p>
                </div>
            </div>
            <button onclick="viewNewEmployees()" class="btn-nav btn-primary" style="margin: 0;">
                <i class="fas fa-eye"></i> View Details
            </button>
        </div>
    </div>
    <?php endif; ?>

    <!-- Recent Archives Alert Section -->
    <?php if (!empty($recentArchivedEmployees)): ?>
    <div class="archive-alert">
        <div style="display: flex; align-items: center; justify-content: space-between;">
            <div style="display: flex; align-items: center; gap: 15px;">
                <div style="
                    background: var(--danger);
                    color: var(--bg-primary);
                    width: 40px;
                    height: 40px;
                    border-radius: 50%;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    font-weight: bold;
                    font-size: 1.2rem;
                ">
                    <?= count($recentArchivedEmployees) ?>
                </div>
                <div>
                    <h3 style="color: var(--danger); margin: 0 0 5px 0; font-size: 1.3rem;">
                        <i class="fas fa-archive"></i> Recent Employee Archives
                    </h3>
                    <p style="color: var(--text-secondary); margin: 0;">
                        <?= count($recentArchivedEmployees) ?> employee<?= count($recentArchivedEmployees) > 1 ? 's have' : ' has' ?> been archived recently.
                    </p>
                </div>
            </div>
            <button onclick="viewArchivedEmployees()" class="btn-nav" style="margin: 0; background: var(--danger); color: white;">
                <i class="fas fa-eye"></i> View Archives
            </button>
        </div>
    </div>
    <?php endif; ?>

    <!-- Recent New Employees Section -->
    <div class="section-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="
                background: var(--gradient);
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                background-clip: text;
                margin: 0;
                font-size: 1.4rem;
            ">
                <i class="fas fa-history"></i> Recently Added Employees (Last 7 Days)
            </h3>
            <button onclick="checkForNewEmployees()" class="btn-nav btn-secondary" style="margin: 0;">
                <i class="fas fa-sync-alt"></i> Check Now
            </button>
        </div>

        <?php if (!empty($newEmployeeStats)): ?>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 15px;">
                <?php foreach ($newEmployeeStats as $stat): ?>
                    <div class="stat-card" style="text-align: center;">
                        <div class="stat-number" style="color: var(--accent); font-size: 1.8rem;">
                            <?= $stat['total_new'] ?>
                        </div>
                        <div class="stat-label" style="font-size: 0.9rem;">
                            <?= date('M j', strtotime($stat['join_date'])) ?><br>
                            <small style="color: var(--text-muted);"><?= $stat['department'] ?></small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p style="color: var(--text-secondary); text-align: center; margin: 20px 0;">
                <i class="fas fa-info-circle"></i> No new employees added in the last 7 days.
            </p>
        <?php endif; ?>
    </div>

    <!-- Recent New Employees List -->
    <?php if (!empty($recentNewEmployees)): ?>
    <div class="section-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="
                background: var(--gradient);
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                background-clip: text;
                margin: 0;
                font-size: 1.4rem;
            ">
                <i class="fas fa-users"></i> Recently Hired Employees
            </h3>
            <span class="btn-nav btn-secondary" style="margin: 0; cursor: default;">
                Last 30 Days
            </span>
        </div>

        <div style="display: grid; gap: 12px;">
            <?php foreach ($recentNewEmployees as $employee): ?>
                <div style="
                    background: var(--bg-card);
                    border: 1px solid var(--border);
                    border-radius: 10px;
                    padding: 15px;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    transition: all 0.3s ease;
                ">
                    <div style="display: flex; align-items: center; gap: 15px;">
                        <div style="
                            background: var(--accent);
                            color: var(--bg-primary);
                            width: 40px;
                            height: 40px;
                            border-radius: 50%;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            font-weight: bold;
                            font-size: 1rem;
                        ">
                            <?= substr($employee['first_name'], 0, 1) . substr($employee['last_name'], 0, 1) ?>
                        </div>
                        <div>
                            <strong style="color: var(--text-primary); display: block;">
                                <?= htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']) ?>
                            </strong>
                            <small style="color: var(--text-secondary);">
                                <?= htmlspecialchars($employee['position']) ?> • 
                                <?= htmlspecialchars($employee['department']) ?>
                            </small>
                        </div>
                    </div>
                    <div style="text-align: right;">
                        <div style="color: var(--accent); font-size: 0.9rem; font-weight: 600;">
                            <?= htmlspecialchars($employee['employee_id']) ?>
                        </div>
                        <small style="color: var(--text-muted);">
                            Hired: <?= date('M j, Y', strtotime($employee['date_hired'])) ?>
                        </small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Recent Archived Employees Section -->
    <?php if (!empty($recentArchivedEmployees)): ?>
    <div class="section-card">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px;">
            <h3 style="
                background: linear-gradient(135deg, var(--danger), var(--warning));
                -webkit-background-clip: text;
                -webkit-text-fill-color: transparent;
                background-clip: text;
                margin: 0;
                font-size: 1.4rem;
            ">
                <i class="fas fa-archive"></i> Recently Archived Employees
            </h3>
            <span class="btn-nav" style="margin: 0; cursor: default; background: var(--danger); color: white;">
                Last 30 Days
            </span>
        </div>

        <div style="display: grid; gap: 12px;">
            <?php foreach ($recentArchivedEmployees as $employee): ?>
                <div style="
                    background: rgba(255, 71, 87, 0.1);
                    border: 1px solid var(--danger);
                    border-radius: 10px;
                    padding: 15px;
                    display: flex;
                    justify-content: space-between;
                    align-items: center;
                    transition: all 0.3s ease;
                ">
                    <div style="display: flex; align-items: center; gap: 15px;">
                        <div style="
                            background: var(--danger);
                            color: var(--bg-primary);
                            width: 40px;
                            height: 40px;
                            border-radius: 50%;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            font-weight: bold;
                            font-size: 1rem;
                        ">
                            <?= substr($employee['first_name'], 0, 1) . substr($employee['last_name'], 0, 1) ?>
                        </div>
                        <div>
                            <strong style="color: var(--text-primary); display: block;">
                                <?= htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']) ?>
                            </strong>
                            <small style="color: var(--text-secondary);">
                                <?= htmlspecialchars($employee['position']) ?> • 
                                <?= htmlspecialchars($employee['department']) ?>
                            </small>
                            <div style="margin-top: 5px;">
                                <span class="status-badge status-archived">Archived</span>
                            </div>
                        </div>
                    </div>
                    <div style="text-align: right;">
                        <div style="color: var(--danger); font-size: 0.9rem; font-weight: 600;">
                            <?= htmlspecialchars($employee['employee_id']) ?>
                        </div>
                        <small style="color: var(--text-muted);">
                            Hired: <?= date('M j, Y', strtotime($employee['date_hired'])) ?>
                        </small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div style="text-align: center; margin-top: 20px;">
            <a href="archive_list.php" class="btn-nav" style="background: var(--danger); color: white;">
                <i class="fas fa-list"></i> View All Archived Employees
            </a>
        </div>
    </div>
    <?php endif; ?>

    <!-- Navigation Buttons -->
    <div class="nav-buttons">
        <a href="archive_list.php" class="btn-nav btn-secondary">
            <i class="fas fa-archive"></i> View Archived Employees
        </a>
        <a href="notification_form.php" class="btn-nav btn-primary">
            <i class="fas fa-bell"></i> Send Bulk Notification
        </a>
    </div>

    <!-- Search Box -->
    <div class="search-box">
        <input type="text" id="searchInput" placeholder="Search by name, employee ID, position, or department...">
    </div>

    <!-- Employee Table -->
    <div class="table-container">
        <table class="table table-hover align-middle" id="employeeTable">
            <thead>
                <tr>
                    <th>Employee ID</th>
                    <th>Last Name</th>
                    <th>First Name</th>
                    <th>Middle</th>
                    <th>Position</th>
                    <th>Department</th>
                    <th>Status</th>
                    <th>Date Hired</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php 
                if ($result && $result->num_rows > 0) {
                    while ($row = $result->fetch_assoc()):
                        // Map status to badge class
                        $status = strtolower($row['status']);
                        $badgeClass = 'status-' . str_replace(' ', '-', $status);
                        
                        // Handle common status variations
                        if (strpos($status, 'full') !== false || strpos($status, 'full-time') !== false) {
                            $badgeClass = 'status-full-time';
                        } elseif (strpos($status, 'part') !== false || strpos($status, 'part-time') !== false) {
                            $badgeClass = 'status-part-time';
                        } elseif (strpos($status, 'contract') !== false) {
                            $badgeClass = 'status-contractual';
                        } elseif (strpos($status, 'probation') !== false) {
                            $badgeClass = 'status-probationary';
                        } elseif (strpos($status, 'active') !== false) {
                            $badgeClass = 'status-active';
                        } elseif (strpos($status, 'inactive') !== false) {
                            $badgeClass = 'status-inactive';
                        }
                        
                        // Determine department badge class
                        $deptClass = '';
                        if ($row['department'] === 'HR/STAFF') {
                            $deptClass = 'dept-hr';
                        } elseif ($row['department'] === 'FACULTY') {
                            $deptClass = 'dept-faculty';
                        } elseif ($row['department'] === 'LIABILITIES') {
                            $deptClass = 'dept-liabilities';
                        }
                ?>
                <tr>
                    <td><strong><?= htmlspecialchars($row['employee_id']) ?></strong></td>
                    <td><?= htmlspecialchars($row['last_name']) ?></td>
                    <td><?= htmlspecialchars($row['first_name']) ?></td>
                    <td><?= htmlspecialchars($row['middle']) ?></td>
                    <td><?= htmlspecialchars($row['position']) ?></td>
                    <td><span class="department-badge <?= $deptClass ?>"><?= htmlspecialchars($row['department']) ?></span></td>
                    <td><span class="status-badge <?= $badgeClass ?>"><?= htmlspecialchars($row['status']) ?></span></td>
                    <td><?= htmlspecialchars($row['date_hired']) ?></td>
                    <td>
                        <div class="action-buttons">
                            <a href="update_employee.php?employee_id=<?= $row['employee_id'] ?>" class="btn-action btn-edit">
                                <i class="fas fa-edit"></i> Edit
                            </a>
                            <a href="notification_form.php?employee_id=<?= $row['employee_id'] ?>" class="btn-action btn-notify">
                                <i class="fas fa-bell"></i> Notify
                            </a>
                            <a href="?archive_id=<?= $row['employee_id'] ?>" class="btn-action btn-archive" 
                               onclick="return confirm('Are you sure you want to archive this employee? This will archive ALL their data including personal info, documents, and history.')">
                                <i class="fas fa-archive"></i> Archive
                            </a>
                        </div>
                    </td>
                </tr>
                <?php 
                    endwhile;
                } else {
                    echo '<tr><td colspan="9" class="text-center" style="color: var(--text-secondary);">No active employees found.</td></tr>';
                }
                ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Reply Modal -->
<div class="modal-overlay" id="replyModal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">Send Reply to Employee</h3>
            <button class="close-modal" onclick="closeReplyModal()">&times;</button>
        </div>
        <form id="replyForm">
            <input type="hidden" id="replyEmployeeId" name="employee_id">
            
            <div class="form-group">
                <label class="form-label" for="replyEmployeeName">Employee</label>
                <input type="text" class="form-input" id="replyEmployeeName" readonly>
            </div>
            
            <div class="form-group">
                <label class="form-label" for="replySubject">Subject</label>
                <input type="text" class="form-input" id="replySubject" name="subject" placeholder="Enter message subject..." required>
            </div>
            
            <div class="form-group">
                <label class="form-label" for="replyMessage">Message</label>
                <textarea class="form-textarea" id="replyMessage" name="message" placeholder="Type your message here..." required></textarea>
            </div>
            
            <div class="form-group">
                <label class="form-label" for="replyType">Message Type</label>
                <select class="form-select" id="replyType" name="type">
                    <option value="compliance_issue">Compliance Issue</option>
                    <option value="legal_update">Legal Update</option>
                    <option value="policy_violation">Policy Violation</option>
                    <option value="urgent_compliance">Urgent Compliance</option>
                </select>
            </div>
            
            <div class="form-group">
                <label class="form-label" for="replyPriority">Priority</label>
                <select class="form-select" id="replyPriority" name="priority">
                    <option value="low">Low</option>
                    <option value="medium" selected>Medium</option>
                    <option value="high">High</option>
                    <option value="urgent">Urgent</option>
                </select>
            </div>
            
            <div class="modal-actions">
                <button type="button" class="btn-modal btn-modal-secondary" onclick="closeReplyModal()">Cancel</button>
                <button type="submit" class="btn-modal btn-modal-primary">
                    <i class="fas fa-paper-plane"></i> Send Reply
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Bootstrap & Font Awesome -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/js/all.min.js"></script>

<script>
// Search Functionality
document.getElementById("searchInput").addEventListener("keyup", function() {
    var filter = this.value.toUpperCase();
    var rows = document.querySelector("#employeeTable tbody").rows;

    for (let i = 0; i < rows.length; i++) {
        let employeeId = rows[i].cells[0].textContent.toUpperCase();
        let lastName = rows[i].cells[1].textContent.toUpperCase();
        let firstName = rows[i].cells[2].textContent.toUpperCase();
        let position = rows[i].cells[4].textContent.toUpperCase();
        let department = rows[i].cells[5].textContent.toUpperCase();

        rows[i].style.display = (employeeId.indexOf(filter) > -1 || 
                               lastName.indexOf(filter) > -1 || 
                               firstName.indexOf(filter) > -1 ||
                               position.indexOf(filter) > -1 ||
                               department.indexOf(filter) > -1) ? "" : "none";
    }
});

// Reply Modal Functions
function openReplyModal(employeeId, employeeName) {
    document.getElementById('replyEmployeeId').value = employeeId;
    document.getElementById('replyEmployeeName').value = employeeName;
    document.getElementById('replySubject').value = `Message for ${employeeName}`;
    document.getElementById('replyMessage').value = '';
    document.getElementById('replyModal').style.display = 'block';
}

function closeReplyModal() {
    document.getElementById('replyModal').style.display = 'none';
    document.getElementById('replyForm').reset();
}

// Handle form submission
document.getElementById('replyForm').addEventListener('submit', function(e) {
    e.preventDefault();
    
    const formData = {
        recipient_id: document.getElementById('replyEmployeeId').value, // <-- changed: send as recipient_id expected by send_reply.php
        subject: document.getElementById('replySubject').value,
        message: document.getElementById('replyMessage').value,
        type: document.getElementById('replyType').value,
        priority: document.getElementById('replyPriority').value,
        original_notification_id: 'DIRECT_' + Date.now() // For direct messages
    };
    
    // Send the reply using AJAX
    fetch('../compliance/send_reply.php', { // <-- changed: correct relative path to compliance/send_reply.php
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
        },
        body: JSON.stringify(formData)
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification('success', 'Reply sent successfully!');
            closeReplyModal();
        } else {
            showNotification('error', 'Error sending reply: ' + data.message);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('error', 'Error sending reply. Please try again.');
    });
});

// Close modal when clicking outside
document.getElementById('replyModal').addEventListener('click', function(e) {
    if (e.target === this) {
        closeReplyModal();
    }
});

// Function to check for new employees
function checkForNewEmployees() {
    const button = event.target;
    const originalText = button.innerHTML;
    
    button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Checking...';
    button.disabled = true;
    
    fetch('employee_notification.php')
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                if (data.employees && data.employees.length > 0) {
                    showNotification('success', `Found ${data.employees.length} new employee(s)!`);
                    // Reload the page to show updated data
                    setTimeout(() => location.reload(), 2000);
                } else {
                    showNotification('info', 'No new employees found.');
                }
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showNotification('error', 'Error checking for new employees.');
        })
        .finally(() => {
            button.innerHTML = originalText;
            button.disabled = false;
        });
}

// Function to view new employees
function viewNewEmployees() {
    // You can implement a modal or redirect to a filtered view
    const searchInput = document.getElementById('searchInput');
    searchInput.value = 'new today';
    searchInput.dispatchEvent(new Event('keyup'));
    
    showNotification('info', 'Showing employees added today.');
}

// Function to view archived employees
function viewArchivedEmployees() {
    window.location.href = 'archive_list.php';
}

// Notification function
function showNotification(type, message) {
    // Remove existing notifications
    const existingNotifications = document.querySelectorAll('.alert-message');
    existingNotifications.forEach(notification => notification.remove());
    
    const notification = document.createElement('div');
    notification.className = `alert-message alert-${type}`;
    notification.innerHTML = `
        <div style="display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-circle' : 'info-circle'}"></i>
            <span>${message}</span>
        </div>
    `;
    
    document.querySelector('.main-content').insertBefore(notification, document.querySelector('.dashboard-header').nextSibling);
    
    setTimeout(() => {
        notification.remove();
    }, 5000);
}

// Auto-check for new employees every 5 minutes (optional)
// setInterval(() => {
//     fetch('employee_notification.php')
//         .then(response => response.json())
//         .then(data => {
//             if (data.success && data.employees && data.employees.length > 0) {
//                 showNotification('success', `${data.employees.length} new employee(s) added!`);
//                 // Optionally auto-reload or update specific sections
//                 setTimeout(() => location.reload(), 3000);
//             }
//         })
//         .catch(error => console.error('Auto-check error:', error));
// }, 300000); // 5 minutes

// Add hover effects
document.addEventListener('DOMContentLoaded', function() {
    const rows = document.querySelectorAll('#employeeTable tbody tr');
    
    rows.forEach(row => {
        row.addEventListener('mouseenter', function() {
            this.style.transform = 'translateX(5px)';
        });
        
        row.addEventListener('mouseleave', function() {
            this.style.transform = 'translateX(0)';
        });
    });

    // Add animation to stat cards
    const statCards = document.querySelectorAll('.stat-card');
    statCards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
    });

    // Check for new employees on page load (optional)
    // setTimeout(checkForNewEmployees, 1000);
});
</script>
</body>
</html>
<?php $connection->close(); ?>