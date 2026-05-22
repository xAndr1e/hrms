<?php
// ===== DATABASE CONNECTION =====
include 'db.php';

session_start();
$username = $_SESSION['username'] ?? 'Admin';
$employee_id = $_SESSION['employee_id'] ?? '0000';

// Reuse the connection from db.php directly
if (!$conn || $conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// ===== CONFIGURATION =====
$leave_table = "em_leave_requests";
$employee_table = "em_employee";

// ===== PROCESS LEAVE APPROVAL/REJECTION =====
$success_message = "";
$error_message = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['approve_leave']) || isset($_POST['reject_leave'])) {
        $leave_id = filter_var($_POST['leave_id'], FILTER_VALIDATE_INT);
        $notes = isset($_POST['notes']) ? trim($conn->real_escape_string($_POST['notes'])) : '';
        $status = isset($_POST['approve_leave']) ? 'Approved' : 'Rejected';
        $approved_by = "Admin";

        if (!$leave_id || $leave_id <= 0) {
            $error_message = "Invalid leave request ID.";
        } else {
            $verify_stmt = $conn->prepare("SELECT status, reason FROM $leave_table WHERE id = ?");
            $verify_stmt->bind_param("i", $leave_id);
            $verify_stmt->execute();
            $verify_result = $verify_stmt->get_result();

            if ($verify_result->num_rows === 0) {
            
            } else {
                $current_data = $verify_result->fetch_assoc();
                $current_status = $current_data['status'];
                $employee_reason = $current_data['reason'];
                
                if ($current_status !== 'Pending') {
                    $error_message = "This leave request has already been processed.";
                } else {
                    // If no admin notes provided, use employee reason as notes
                    if (empty($notes)) {
                        $notes = $employee_reason;
                    }
                    
                    $stmt = $conn->prepare("UPDATE $leave_table SET status = ?, approved_at = NOW(), notes = ?, approved_by = ? WHERE id = ?");
                    $stmt->bind_param("sssi", $status, $notes, $approved_by, $leave_id);

                    if ($stmt->execute()) {
                        $success_message = "Leave request $status successfully!";
                        // Refresh the page to show updated data
                        echo "<script>setTimeout(function(){ window.location.reload(); }, 1000);</script>";
                    } else {
                        $error_message = "Error processing leave request: " . $stmt->error;
                    }
                    $stmt->close();
                }
            }
            $verify_stmt->close();
        }
    }
}

// ===== FETCH PENDING LEAVE REQUESTS =====
$pending_query = "
    SELECT lr.*, e.first_name, e.last_name, e.position, e.department
    FROM $leave_table lr
    LEFT JOIN $employee_table e ON lr.employee_id = e.employee_id
    WHERE lr.status = 'Pending'
    ORDER BY lr.submitted_at DESC
";
$pending_requests = $conn->query($pending_query);

// ===== FETCH ALL LEAVE REQUESTS =====
$all_query = "
    SELECT lr.*, e.first_name, e.last_name, e.position, e.department
    FROM $leave_table lr
    LEFT JOIN $employee_table e ON lr.employee_id = e.employee_id
    ORDER BY lr.submitted_at DESC
";
$all_requests_result = $conn->query($all_query);

// Store all requests in array for reuse
$all_requests = [];
if ($all_requests_result->num_rows > 0) {
    while ($row = $all_requests_result->fetch_assoc()) {
        $all_requests[] = $row;
    }
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Leave Approval - HRMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
            background-color: var(--bg-primary);
            color: var(--text-primary);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 0.9rem;
        }
        
        .navbar {
            background: var(--bg-secondary) !important;
            border-bottom: 1px solid var(--border);
            padding: 0.5rem 1rem;
        }
        
        .navbar-brand {
            font-weight: 700;
            color: var(--accent) !important;
            font-size: 1.1rem;
        }
        
        .nav-link {
            color: var(--text-secondary) !important;
            font-size: 0.9rem;
        }
        
        .nav-link.active {
            color: var(--accent) !important;
        }
        
        .main-content {
            padding: 15px;
            margin-left: 280px; /* Width of sidebar */
        }
        
        .card {
            background-color: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 8px;
            box-shadow: 0 2px 4px var(--shadow);
            margin-bottom: 15px;
            transition: transform 0.2s, box-shadow 0.2s;
            color: var(--text-primary);
        }
        
        .card:hover {
            transform: translateY(-3px);
            box-shadow: 0 4px 8px var(--shadow);
        }
        
        .card-header {
            background-color: var(--bg-secondary) !important;
            border-bottom: 1px solid var(--border);
            border-radius: 8px 8px 0 0 !important;
            font-weight: 600;
            color: var(--text-primary);
            padding: 0.75rem 1rem;
            font-size: 0.9rem;
        }
        
        .card-body {
            padding: 1rem;
        }
        
        .status-badge {
            padding: 4px 8px;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 600;
        }
        
        .status-pending {
            background-color: rgba(255, 165, 2, 0.2);
            color: var(--warning);
            border: 1px solid var(--warning);
        }
        
        .status-approved {
            background-color: rgba(0, 255, 136, 0.2);
            color: var(--success);
            border: 1px solid var(--success);
        }
        
        .status-rejected {
            background-color: rgba(255, 71, 87, 0.2);
            color: var(--danger);
            border: 1px solid var(--danger);
        }
        
        .stats-card {
            text-align: center;
            padding: 15px;
            background: var(--bg-secondary) !important;
        }
        
        .stats-card i {
            font-size: 1.8rem;
            margin-bottom: 10px;
        }
        
        .stats-card .count {
            font-size: 1.5rem;
            font-weight: 700;
            margin: 8px 0;
            color: var(--accent);
        }
        
        .stats-card .label {
            font-size: 0.8rem;
            color: var(--text-muted);
        }
        
        .nav-tabs {
            border-bottom: 1px solid var(--border);
        }
        
        .nav-tabs .nav-link {
            border: none;
            color: var(--text-secondary);
            font-weight: 500;
            padding: 8px 15px;
            background: transparent;
            font-size: 0.85rem;
        }
        
        .nav-tabs .nav-link.active {
            border-bottom: 2px solid var(--accent);
            color: var(--accent);
            background: transparent;
        }
        
        .action-buttons {
            display: flex;
            gap: 8px;
        }
        
        .employee-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: var(--gradient);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
            margin-right: 8px;
            font-size: 0.8rem;
        }
        
        .employee-info {
            display: flex;
            align-items: center;
        }
        
        .leave-dates {
            background-color: var(--bg-secondary);
            padding: 8px;
            border-radius: 4px;
            margin: 8px 0;
            border-left: 2px solid var(--accent);
            font-size: 0.85rem;
        }
        
        .notes-section {
            background-color: var(--bg-secondary);
            padding: 10px;
            border-radius: 4px;
            margin: 8px 0;
            border-left: 3px solid var(--accent);
            font-size: 0.85rem;
        }
        
        .admin-notes-section {
            background-color: rgba(0, 217, 255, 0.1);
            padding: 10px;
            border-radius: 4px;
            margin: 8px 0;
            border-left: 3px solid var(--success);
            font-size: 0.85rem;
        }
        
        .form-notes {
            min-height: 80px;
            background-color: var(--bg-secondary);
            border: 1px solid var(--border);
            color: var(--text-primary);
            font-size: 0.85rem;
        }
        
        .form-notes:focus {
            background-color: var(--bg-secondary);
            border-color: var(--accent);
            color: var(--text-primary);
            box-shadow: 0 0 0 0.2rem rgba(0, 217, 255, 0.25);
        }
        
        .form-control, .form-select {
            background-color: var(--bg-secondary);
            border: 1px solid var(--border);
            color: var(--text-primary);
            font-size: 0.85rem;
        }
        
        .form-control:focus, .form-select:focus {
            background-color: var(--bg-secondary);
            border-color: var(--accent);
            color: var(--text-primary);
            box-shadow: 0 0 0 0.2rem rgba(0, 217, 255, 0.25);
        }
        
        .form-label {
            color: var(--text-secondary);
            font-size: 0.85rem;
        }
        
        .form-text {
            color: var(--text-muted) !important;
            font-size: 0.75rem;
        }
        
        .notes-preview {
            max-width: 150px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 0.85rem;
        }
        
        .no-notes {
            color: var(--text-muted);
            font-style: italic;
            font-size: 0.85rem;
        }
        
        .table {
            color: var(--text-primary);
            border-color: var(--border);
            font-size: 0.85rem;
        }
        
        .table-light {
            background-color: var(--bg-secondary) !important;
            color: var(--text-primary);
        }
        
        .table-hover tbody tr:hover {
            background-color: rgba(0, 217, 255, 0.1);
            color: var(--text-primary);
        }
        
        .btn {
            font-size: 0.85rem;
            padding: 6px 12px;
        }
        
        .btn-sm {
            font-size: 0.8rem;
            padding: 4px 8px;
        }
        
        .btn-success {
            background: linear-gradient(135deg, var(--success), #00cc77);
            border: none;
        }
        
        .btn-success:hover {
            background: linear-gradient(135deg, #00cc77, var(--success));
            transform: translateY(-1px);
        }
        
        .btn-danger {
            background: linear-gradient(135deg, var(--danger), #ff3742);
            border: none;
        }
        
        .btn-danger:hover {
            background: linear-gradient(135deg, #ff3742, var(--danger));
            transform: translateY(-1px);
        }
        
        .btn-outline-primary {
            color: var(--accent);
            border-color: var(--accent);
        }
        
        .btn-outline-primary:hover {
            background-color: var(--accent);
            border-color: var(--accent);
            color: var(--bg-primary);
        }
        
        .btn-outline-secondary {
            color: var(--text-secondary);
            border-color: var(--border);
        }
        
        .btn-outline-secondary:hover {
            background-color: var(--border);
            border-color: var(--border);
            color: var(--text-primary);
        }
        
        .alert {
            padding: 8px 12px;
            font-size: 0.85rem;
        }
        
        .alert-success {
            background-color: rgba(0, 255, 136, 0.1);
            border: 1px solid var(--success);
            color: var(--success);
        }
        
        .alert-danger {
            background-color: rgba(255, 71, 87, 0.1);
            border: 1px solid var(--danger);
            color: var(--danger);
        }
        
        .border-bottom {
            border-bottom: 1px solid var(--border) !important;
        }
        
        .text-muted {
            color: var(--text-muted) !important;
        }
        
        .modal-content {
            background-color: var(--bg-card);
            border: 1px solid var(--border);
            color: var(--text-primary);
        }
        
        .modal-header {
            border-bottom: 1px solid var(--border);
            background-color: var(--bg-secondary);
            padding: 0.75rem 1rem;
        }
        
        .modal-body {
            padding: 1rem;
            font-size: 0.85rem;
        }
        
        .modal-footer {
            border-top: 1px solid var(--border);
            background-color: var(--bg-secondary);
            padding: 0.75rem 1rem;
        }
        
        .btn-close {
            filter: invert(1);
        }
        
        .h2, h1, h2, h3, h4, h5, h6 {
            color: var(--text-primary);
        }
        
        h1 {
            font-size: 1.5rem;
        }
        
        h2 {
            font-size: 1.3rem;
        }
        
        h5 {
            font-size: 1rem;
        }
        
        small {
            color: var(--text-muted);
            font-size: 0.8rem;
        }
        
        /* Container Design Styles */
        .container-design {
            background: var(--bg-secondary);
            border-radius: 10px;
            border: 1px solid var(--border);
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 4px 6px var(--shadow);
        }
        
        .container-header {
            display: flex;
            justify-content: between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }
        
        .container-title {
            color: var(--accent);
            font-size: 1.3rem;
            font-weight: 600;
            margin: 0;
        }
        
        .container-actions {
            display: flex;
            gap: 10px;
        }
        
        .container-body {
            padding: 10px 0;
        }
        
        .container-footer {
            margin-top: 20px;
            padding-top: 15px;
            border-top: 1px solid var(--border);
            display: flex;
            justify-content: flex-end;
            gap: 10px;
        }
        
        .container-section {
            background: var(--bg-card);
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            border: 1px solid var(--border);
        }
        
        .section-title {
            color: var(--text-primary);
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 12px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .section-title i {
            color: var(--accent);
        }
        
        @media (max-width: 768px) {
            .action-buttons {
                flex-direction: column;
            }
            
            .main-content {
                padding: 10px;
            }
            
            .container-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .container-actions {
                width: 100%;
                justify-content: flex-end;
            }
        }
        .sidebar {
            width: 280px;
            background: var(--bg-secondary);
            padding: 2rem 1.5rem;
            border-right: 1px solid var(--border);
            position: fixed;
            height: 100vh;
            overflow-y: auto;
        }

        .sidebar-header {
            text-align: center;
            margin-bottom: 2rem;
            padding-bottom: 1.5rem;
            border-bottom: 1px solid var(--border);
        }

        .user-avatar {
            width: 80px;
            height: 80px;
            background: var(--gradient);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            font-size: 2rem;
        }

        .sidebar-header h1 {
            font-size: 1.3rem;
            margin-bottom: 0.5rem;
            color: var(--text-primary);
        }

        .welcome-text {
            color: var(--text-muted);
            font-size: 0.9rem;
        }

        .sidebar h2 {
            color: var(--text-secondary);
            font-size: 1rem;
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 1rem;
            padding-left: 0.5rem;
        }

        .sidebar ul {
            list-style: none;
        }

        .sidebar .menu-link {
            display: flex;
            align-items: center;
            padding: 0.8rem 1rem;
            color: var(--text-secondary);
            text-decoration: none;
            border-radius: 8px;
            margin-bottom: 0.5rem;
            transition: all 0.3s ease;
        }

        .sidebar .menu-link:hover {
            background: var(--bg-tertiary);
            color: var(--text-primary);
            transform: translateX(5px);
        }

        .sidebar .menu-link.active {
            background: var(--gradient);
            color: var(--text-primary);
            box-shadow: 0 4px 15px var(--shadow);
        }

        .sidebar .menu-link i {
            margin-right: 0.8rem;
            width: 20px;
            text-align: center;
            color: var(--accent);
        }
    </style>
</head>
<body>

        <aside class="sidebar">
            <div class="sidebar-header">
                <div class="user-avatar">
                    <i class="fas fa-user-tie"></i>
                </div>
                <h1><?= htmlspecialchars($username) ?></h1>
                <div class="welcome-text">Administrator</div>
                <p class="welcome-text"><?= htmlspecialchars($employee_id) ?></p>
            </div>
            
            <h2>Admin Panel</h2>
            <ul>
                <li><a href="faculty.php" class="menu-link"><i class="fas fa-calendar-alt"></i> Shift Schedule</a></li>
                <li><a href="attendancetracking.php" class="menu-link"><i class="fas fa-clipboard-check"></i> Attendance Tracking</a></li>
                <li><a href="leave_approval.php" class="menu-link"><i class="fas fa-file-signature"></i> Leave Approval</a></li>
                <li><a href="overtimerequest.php" class="menu-link"><i class="fas fa-clock"></i> Overtime Request</a></li>
                <li><a href="calendar2.php" class="menu-link"><i class="fas fa-calendar-day"></i> Holiday Management</a></li>
                <li><a href="/hrms/index.php" class="menu-link"><i class="fas fa-home"></i> Back to Home</a></li>
            </ul>
        </aside> 

    <div class="main-content">
        <!-- Navigation Bar -->
        <nav class="navbar navbar-expand-lg navbar-light shadow-sm">
            <div class="container-fluid">
                <a class="navbar-brand" href="#">
                    <i class="fas fa-users me-2"></i>Leave Approval
                </a>
                <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                    <span class="navbar-toggler-icon"></span>
                </button>
                <div class="collapse navbar-collapse" id="navbarNav">
                    <ul class="navbar-nav ms-auto">
                        <li class="nav-item">
                            <!-- Navigation items can be added here -->
                        </li>
                    </ul>
                </div>
            </div>
        </nav>

        <!-- Main Content Container -->
        <div class="container-design">
            <div class="container-header">
                <h1 class="container-title">
                    <i class="fas fa-calendar-check me-2"></i>Leave Request Management
                </h1>

                    </button>
                </div>
            </div>

            <div class="container-body">
                <!-- Stats Cards Section -->
                <div class="container-section">
                    <h5 class="section-title"><i class="fas fa-chart-bar"></i> Overview</h5>
                    <div class="row">
                        <div class="col-md-3">
                            <div class="card stats-card">
                                <i class="fas fa-clock text-warning"></i>
                                <div class="count"><?= $pending_requests->num_rows ?></div>
                                <div class="label">Pending Requests</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card">
                                <i class="fas fa-check-circle text-success"></i>
                                <div class="count">
                                    <?php 
                                    $approved_count = 0;
                                    foreach ($all_requests as $request) {
                                        if ($request['status'] == 'Approved') $approved_count++;
                                    }
                                    echo $approved_count;
                                    ?>
                                </div>
                                <div class="label">Approved Requests</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card">
                                <i class="fas fa-times-circle text-danger"></i>
                                <div class="count">
                                    <?php 
                                    $rejected_count = 0;
                                    foreach ($all_requests as $request) {
                                        if ($request['status'] == 'Rejected') $rejected_count++;
                                    }
                                    echo $rejected_count;
                                    ?>
                                </div>
                                <div class="label">Rejected Requests</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stats-card">
                                <i class="fas fa-calendar-check text-primary"></i>
                                <div class="count"><?= count($all_requests) ?></div>
                                <div class="label">Total Requests</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Messages Section -->
                <?php if ($success_message): ?>
                    <div class="alert alert-success d-flex align-items-center" role="alert">
                        <i class="fas fa-check-circle me-2"></i>
                        <div><?= htmlspecialchars($success_message) ?></div>
                    </div>
                <?php elseif ($error_message): ?>
                    <div class="alert alert-danger d-flex align-items-center" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <div><?= htmlspecialchars($error_message) ?></div>
                    </div>
                <?php endif; ?>

                <!-- Tabs Section -->
                <div class="container-section">
                    <h5 class="section-title"><i class="fas fa-tasks"></i> Leave Requests</h5>
                    
                    <ul class="nav nav-tabs mb-3" id="leaveTabs" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active" id="pending-tab" data-bs-toggle="tab" data-bs-target="#pending" type="button">
                                <i class="fas fa-clock me-1"></i> Pending
                                <?php if ($pending_requests->num_rows > 0): ?>
                                    <span class="badge bg-warning ms-1"><?= $pending_requests->num_rows ?></span>
                                <?php endif; ?>
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link" id="all-tab" data-bs-toggle="tab" data-bs-target="#all" type="button">
                                <i class="fas fa-list me-1"></i> All
                                <span class="badge bg-primary ms-1"><?= count($all_requests) ?></span>
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content" id="leaveTabsContent">
                        <!-- Pending Requests Tab -->
                        <div class="tab-pane fade show active" id="pending">
                            <?php if ($pending_requests->num_rows > 0): ?>
                                <?php while ($r = $pending_requests->fetch_assoc()): ?>
                                    <div class="card mb-3">
                                        <div class="card-header d-flex justify-content-between align-items-center">
                                            <div class="employee-info">
                                                <div class="employee-avatar">
                                                    <?= substr($r['first_name'], 0, 1) . substr($r['last_name'], 0, 1) ?>
                                                </div>
                                                <div>
                                                    <h5 class="mb-0"><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></h5>
                                                    <small class="text-muted"><?= htmlspecialchars($r['position']) ?> • <?= htmlspecialchars($r['department']) ?></small>
                                                </div>
                                            </div>
                                            <span class="status-badge status-pending">Pending</span>
                                        </div>
                                        <div class="card-body">
                                            <div class="row">
                                                <div class="col-md-6">
                                                    <p><strong><i class="fas fa-calendar-alt me-2"></i>Leave Type:</strong> <?= htmlspecialchars($r['leave_type']) ?></p>
                                                    <div class="leave-dates">
                                                        <strong><i class="fas fa-calendar-day me-2"></i>Dates:</strong><br>
                                                        <?= htmlspecialchars($r['start_date']) ?> to <?= htmlspecialchars($r['end_date']) ?>
                                                    </div>
                                                    <p class="mt-2"><strong><i class="fas fa-calendar-check me-2"></i>Duration:</strong> 
                                                        <?php
                                                        $start = new DateTime($r['start_date']);
                                                        $end = new DateTime($r['end_date']);
                                                        $interval = $start->diff($end);
                                                        echo ($interval->days + 1) . ' days';
                                                        ?>
                                                    </p>
                                                </div>
                                                <div class="col-md-6">
                                                    <p><strong><i class="fas fa-sticky-note me-2"></i>Employee Reason:</strong></p>
                                                    <div class="notes-section">
                                                        <?= nl2br(htmlspecialchars($r['reason'])) ?>
                                                    </div>
                                                </div>
                                            </div>
                                            
                                            <form method="POST" class="mt-2">
                                                <input type="hidden" name="leave_id" value="<?= $r['id'] ?>">
                                                <div class="mb-2">
                                                    <label for="notes-<?= $r['id'] ?>" class="form-label">
                                                        <i class="fas fa-comment me-1"></i> Admin Notes (Optional):
                                                    </label>
                                                    <textarea name="notes" id="notes-<?= $r['id'] ?>" class="form-control form-notes" placeholder="Add additional notes (optional)..."></textarea>
                                                    <div class="form-text">If no admin notes are provided, the employee's reason will be saved as notes.</div>
                                                </div>
                                                <div class="action-buttons">
                                                    <button name="approve_leave" class="btn btn-success">
                                                        <i class="fas fa-check me-1"></i> Approve
                                                    </button>
                                                    <button name="reject_leave" class="btn btn-danger">
                                                        <i class="fas fa-times me-1"></i> Reject
                                                    </button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <div class="card">
                                    <div class="card-body text-center py-4">
                                        <i class="fas fa-inbox fa-2x text-muted mb-2"></i>
                                        <h4 class="text-muted">No Pending Leave Requests</h4>
                                        <p class="text-muted">All leave requests have been processed.</p>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- All Requests Tab -->
                        <div class="tab-pane fade" id="all">
                            <?php if (count($all_requests) > 0): ?>
                                <div class="card">
                                    <div class="card-body">
                                        <div class="table-responsive">
                                            <table class="table table-hover">
                                                <thead class="table-light">
                                                    <tr>
                                                        <th>Employee</th>
                                                        <th>Leave Type</th>
                                                        <th>Dates</th>
                                                        <th>Duration</th>
                                                        <th>Status</th>
                                                        <th>Notes</th>
                                                        <th>Approved By</th>
                                                        <th>Actions</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($all_requests as $r): 
                                                        $status_class = '';
                                                        if ($r['status'] == 'Approved') $status_class = 'status-approved';
                                                        if ($r['status'] == 'Rejected') $status_class = 'status-rejected';
                                                        if ($r['status'] == 'Pending') $status_class = 'status-pending';
                                                        
                                                        // Calculate duration
                                                        $start = new DateTime($r['start_date']);
                                                        $end = new DateTime($r['end_date']);
                                                        $interval = $start->diff($end);
                                                        $duration = $interval->days + 1;
                                                    ?>
                                                        <tr>
                                                            <td>
                                                                <div class="employee-info">
                                                                    <div class="employee-avatar">
                                                                        <?= substr($r['first_name'], 0, 1) . substr($r['last_name'], 0, 1) ?>
                                                                    </div>
                                                                    <div>
                                                                        <div class="fw-bold"><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></div>
                                                                        <small class="text-muted"><?= htmlspecialchars($r['department']) ?></small>
                                                                    </div>
                                                                </div>
                                                            </td>
                                                            <td><?= htmlspecialchars($r['leave_type']) ?></td>
                                                            <td>
                                                                <div><?= htmlspecialchars($r['start_date']) ?></div>
                                                                <div class="text-muted small">to <?= htmlspecialchars($r['end_date']) ?></div>
                                                            </td>
                                                            <td><?= $duration ?> days</td>
                                                            <td>
                                                                <span class="status-badge <?= $status_class ?>"><?= htmlspecialchars($r['status']) ?></span>
                                                            </td>
                                                            <td>
                                                                <?php if (!empty($r['notes'])): ?>
                                                                    <div class="notes-preview" title="<?= htmlspecialchars($r['notes']) ?>">
                                                                        <?= htmlspecialchars($r['notes']) ?>
                                                                    </div>
                                                                <?php else: ?>
                                                                    <span class="no-notes">No notes</span>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td>
                                                                <?= !empty($r['approved_by']) ? htmlspecialchars($r['approved_by']) : 'N/A' ?>
                                                            </td>
                                                            <td>
                                                                <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#detailsModal<?= $r['id'] ?>">
                                                                    <i class="fas fa-eye"></i> Details
                                                                </button>
                                                            </td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="card">
                                    <div class="card-body text-center py-4">
                                        <i class="fas fa-inbox fa-2x text-muted mb-2"></i>
                                        <h4 class="text-muted">No Leave Requests Found</h4>
                                        <p class="text-muted">There are no leave requests in the system.</p>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Container Footer -->
            <div class="container-footer">
                <small class="text-muted">
                    <i class="fas fa-info-circle me-1"></i>
                    Last updated: <?= date('Y-m-d H:i:s') ?>
                </small>
            </div>
        </div>
    </div>

    <!-- Details Modals -->
    <?php foreach ($all_requests as $r): 
        $status_class = '';
        if ($r['status'] == 'Approved') $status_class = 'status-approved';
        if ($r['status'] == 'Rejected') $status_class = 'status-rejected';
        if ($r['status'] == 'Pending') $status_class = 'status-pending';
        
        // Calculate duration
        $start = new DateTime($r['start_date']);
        $end = new DateTime($r['end_date']);
        $interval = $start->diff($end);
        $duration = $interval->days + 1;
    ?>
    <div class="modal fade" id="detailsModal<?= $r['id'] ?>" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Leave Request Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="employee-info mb-3">
                        <div class="employee-avatar">
                            <?= substr($r['first_name'], 0, 1) . substr($r['last_name'], 0, 1) ?>
                        </div>
                        <div>
                            <h5 class="mb-0"><?= htmlspecialchars($r['first_name'] . ' ' . $r['last_name']) ?></h5>
                            <small class="text-muted"><?= htmlspecialchars($r['position']) ?> • <?= htmlspecialchars($r['department']) ?></small>
                        </div>
                    </div>
                    
                    <div class="row mb-3">
                        <div class="col-sm-6">
                            <strong><i class="fas fa-calendar-alt me-2"></i>Leave Type:</strong><br>
                            <?= htmlspecialchars($r['leave_type']) ?>
                        </div>
                        <div class="col-sm-6">
                            <strong><i class="fas fa-info-circle me-2"></i>Status:</strong><br>
                            <span class="status-badge <?= $status_class ?>"><?= htmlspecialchars($r['status']) ?></span>
                        </div>
                    </div>
                    
                    <div class="row mb-3">
                        <div class="col-sm-6">
                            <strong><i class="fas fa-calendar-day me-2"></i>Dates:</strong><br>
                            <?= htmlspecialchars($r['start_date']) ?> to <?= htmlspecialchars($r['end_date']) ?>
                        </div>
                        <div class="col-sm-6">
                            <strong><i class="fas fa-calendar-check me-2"></i>Duration:</strong><br>
                            <?= $duration ?> days
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <strong><i class="fas fa-sticky-note me-2"></i>Employee Reason:</strong><br>
                        <div class="notes-section">
                            <?= nl2br(htmlspecialchars($r['reason'])) ?>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <strong><i class="fas fa-comment me-2"></i>Notes:</strong><br>
                        <?php if (!empty($r['notes'])): ?>
                            <div class="admin-notes-section">
                                <?= nl2br(htmlspecialchars($r['notes'])) ?>
                            </div>
                        <?php else: ?>
                            <div class="no-notes">No notes provided</div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="row mt-3">
                        <?php if (!empty($r['approved_by'])): ?>
                            <div class="col-sm-6">
                                <strong><i class="fas fa-user-check me-2"></i>Approved By:</strong><br>
                                <?= htmlspecialchars($r['approved_by']) ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($r['approved_at'])): ?>
                            <div class="col-sm-6">
                                <strong><i class="fas fa-calendar-check me-2"></i>Approved At:</strong><br>
                                <?= htmlspecialchars($r['approved_at']) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if (!empty($r['submitted_at'])): ?>
                        <div class="mt-3">
                            <strong><i class="fas fa-paper-plane me-2"></i>Submitted At:</strong><br>
                            <?= htmlspecialchars($r['submitted_at']) ?>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Simple script to handle tab persistence
        document.addEventListener('DOMContentLoaded', function() {
            // Activate the appropriate tab based on URL hash
            const triggerTab = () => {
                const hash = window.location.hash;
                if (hash) {
                    const triggerEl = document.querySelector(`[data-bs-target="${hash}"]`);
                    if (triggerEl) {
                        bootstrap.Tab.getOrCreateInstance(triggerEl).show();
                    }
                }
            };
            
            // Update URL hash when tab changes
            document.querySelectorAll('#leaveTabs button').forEach(tabEl => {
                tabEl.addEventListener('shown.bs.tab', event => {
                    window.location.hash = event.target.getAttribute('data-bs-target');
                });
            });
            
            // Trigger on page load
            triggerTab();
        });
    </script>
</body>
</html>