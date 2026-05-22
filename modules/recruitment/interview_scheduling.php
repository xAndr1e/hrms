<?php
session_start(); // <- ensure session is started for notifications

$servername = "localhost";
$username = "root";
$password = "";
$dbname = "demo";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['add_interview'])) {
        // Sanitize & validate inputs
        $application_id = isset($_POST['application_id']) ? intval($_POST['application_id']) : null;
        $candidate_name = trim($_POST['candidate_name'] ?? '');
        $candidate_position = trim($_POST['candidate_position'] ?? '');
        $interview_type = trim($_POST['interview_type'] ?? '');
        $interviewers = '';
        if (!empty($_POST['interviewers'])) {
            $interviewers = is_array($_POST['interviewers']) ? implode(', ', array_map('trim', $_POST['interviewers'])) : trim($_POST['interviewers']);
        }
        $interview_date_raw = trim($_POST['interview_date'] ?? '');
        $interview_time_raw = trim($_POST['interview_time'] ?? '');
        $duration = isset($_POST['duration']) ? intval($_POST['duration']) : 60;
        $location = trim($_POST['location'] ?? '');
        $notes = trim($_POST['notes'] ?? '');
        $status = trim($_POST['status'] ?? 'scheduled');

        // If hidden candidate fields were not populated (JS didn't run), fetch from applications table
        if (($candidate_name === '' || $candidate_position === '') && !empty($application_id)) {
            $aStmt = $conn->prepare("SELECT full_name, position FROM rao_applications WHERE id = ? LIMIT 1");
            if ($aStmt) {
                $aStmt->bind_param("i", $application_id);
                $aStmt->execute();
                $aRes = $aStmt->get_result();
                if ($aRes && $aRes->num_rows > 0) {
                    $aRow = $aRes->fetch_assoc();
                    if ($candidate_name === '') $candidate_name = $aRow['full_name'];
                    if ($candidate_position === '') $candidate_position = $aRow['position'];
                }
                $aStmt->close();
            }
        }

        // Normalize date/time formats
        $interview_date = '';
        $interview_time = '';
        if ($interview_date_raw !== '') {
            $d = date_create($interview_date_raw);
            if ($d) $interview_date = $d->format('Y-m-d');
        }
        if ($interview_time_raw !== '') {
            $t = date_create($interview_time_raw);
            if ($t) $interview_time = $t->format('H:i:s');
        }

        // Basic server-side validation
        $errors = [];
        if (empty($application_id)) $errors[] = "Applicant must be selected.";
        if ($candidate_name === '') $errors[] = "Candidate name is required.";
        if ($candidate_position === '') $errors[] = "Candidate position is required.";
        if ($interview_type === '') $errors[] = "Interview type is required.";
        if ($interviewers === '') $errors[] = "At least one interviewer must be selected.";
        if ($interview_date === '') $errors[] = "Interview date is required.";
        if ($interview_time === '') $errors[] = "Interview time is required.";
        if ($duration <= 0) $duration = 60;

        if (!empty($errors)) {
            $_SESSION['message'] = "Failed to schedule interview: " . implode(' ', $errors);
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        }

        // Insert into rao_interviews (table schema provided)
        $insertSql = "INSERT INTO rao_interviews (
            application_id,
            candidate_name,
            candidate_position,
            interview_type,
            interviewers,
            interview_date,
            interview_time,
            duration,
            location,
            notes,
            status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";

        $stmt = $conn->prepare($insertSql);
        if (!$stmt) {
            error_log("prepare failed (INSERT rao_interviews): " . $conn->error);
            $_SESSION['message'] = "Database error (prepare). Please contact admin. (" . htmlspecialchars($conn->error) . ")";
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        }

        // bind types: i (application_id), s (candidate_name), s (candidate_position), s (interview_type),
        // s (interviewers), s (interview_date), s (interview_time), i (duration),
        // s (location), s (notes), s (status)
        $stmt->bind_param(
            "issssssisss",
            $application_id,
            $candidate_name,
            $candidate_position,
            $interview_type,
            $interviewers,
            $interview_date,
            $interview_time,
            $duration,
            $location,
            $notes,
            $status
        );

        if ($stmt->execute()) {
            $interview_id = $stmt->insert_id;

            // Optional: store a simple notification record in a temp JSON file
            $notificationFile = __DIR__ . "/../temp/notifications.json";
            $notifications = [];
            if (file_exists($notificationFile)) {
                $notifications = json_decode(file_get_contents($notificationFile), true) ?? [];
            }
            $notifications[] = [
                'interview_id' => $interview_id,
                'application_id' => $application_id,
                'message' => "Interview scheduled for {$interview_date} at {$interview_time}",
                'created_at' => date('Y-m-d H:i:s'),
                'is_read' => 0
            ];
            @file_put_contents($notificationFile, json_encode($notifications, JSON_PRETTY_PRINT));

            $_SESSION['message'] = "Interview scheduled successfully!";
            $stmt->close();
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        } else {
            error_log("execute failed (INSERT rao_interviews): " . $stmt->error);
            $_SESSION['message'] = "Failed to schedule interview. DB error: " . htmlspecialchars($stmt->error);
            $stmt->close();
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        }
    } elseif (isset($_POST['update_status'])) {
        $id = intval($_POST['id'] ?? 0);
        $newStatus = trim($_POST['status'] ?? '');
        if ($id > 0 && $newStatus !== '') {
            $stmt = $conn->prepare("UPDATE rao_interviews SET status = ?, updated_at = CURRENT_TIMESTAMP() WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("si", $newStatus, $id);
                $stmt->execute();
                $stmt->close();
            } else {
                error_log("prepare failed (UPDATE rao_interviews status): " . $conn->error);
            }
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    } elseif (isset($_POST['delete_interview'])) {
        $id = intval($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $conn->prepare("DELETE FROM rao_interviews WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $id);
                $stmt->execute();
                $stmt->close();
            } else {
                error_log("prepare failed (DELETE rao_interviews): " . $conn->error);
            }
        }
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }
}

// Fetch all interviews
$result = $conn->query("SELECT ri.*, ra.full_name, ra.position, ra.email 
                        FROM rao_interviews ri 
                        LEFT JOIN rao_applications ra ON ri.application_id = ra.id 
                        ORDER BY ri.interview_date, ri.interview_time");
$interviews = $result->fetch_all(MYSQLI_ASSOC);

// Fetch applicants
$result = $conn->query("SELECT id, full_name, position, email FROM rao_applications WHERE application_status = 'Accepted' ORDER BY full_name");
$applicants = $result->fetch_all(MYSQLI_ASSOC);

// Prepare data for status chart
$statusCounts = [
    'scheduled' => 0,
    'completed' => 0,
    'cancelled' => 0,
    'rescheduled' => 0
];
foreach ($interviews as $interview) {
    $status = $interview['status'];
    if (isset($statusCounts[$status])) {
        $statusCounts[$status]++;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Interview Scheduling System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.11.3/main.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: var(--bg-primary);
            color: var(--text-primary);
            min-height: 100vh;
        }

        /* Navbar */
        .navbar {
            background-color: var(--bg-secondary);
            padding: 15px 20px;
            box-shadow: 0 4px 12px var(--shadow);
            border-bottom: 1px solid var(--border);
        }

        .navbar-brand {
            color: var(--text-primary);
            font-weight: 700;
            font-size: 1.3rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .navbar-brand:hover {
            color: var(--accent);
        }

        .back-button {
            background: var(--bg-tertiary);
            color: var(--text-primary);
            border: 1px solid var(--border);
            padding: 8px 16px;
            border-radius: 8px;
            text-decoration: none;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            margin-right: 20px;
        }

        .back-button:hover {
            background: var(--bg-card);
            border-color: var(--accent);
            color: var(--text-primary);
            transform: translateX(-3px);
        }

        .nav-link {
            color: var(--text-secondary);
            transition: color 0.3s;
        }

        .nav-link:hover {
            color: var(--accent);
        }

        /* Main Content */
        .main-content {
            padding: 25px;
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Page Header */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            flex-wrap: wrap;
            gap: 15px;
        }

        .page-header h2 {
            color: var(--text-primary);
            font-weight: 600;
            font-size: 1.8rem;
            margin: 0;
        }

        /* Buttons */
        .btn-primary {
            background: var(--accent);
            border: none;
            color: var(--text-primary);
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary:hover {
            background: var(--accent-hover);
            transform: translateY(-2px);
        }

        .btn-outline-primary {
            border-color: var(--accent);
            color: var(--accent);
            background: transparent;
        }

        .btn-outline-primary:hover {
            background: var(--accent);
            color: var(--text-primary);
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stats-card {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 12px var(--shadow);
            transition: all 0.3s;
        }

        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px var(--shadow);
        }

        .stats-card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .stats-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.5rem;
        }

        .icon-primary {
            background: rgba(0, 217, 255, 0.15);
            color: var(--accent);
        }

        .icon-success {
            background: rgba(0, 255, 136, 0.15);
            color: var(--success);
        }

        .icon-warning {
            background: rgba(255, 165, 2, 0.15);
            color: var(--warning);
        }

        .icon-danger {
            background: rgba(255, 71, 87, 0.15);
            color: var(--danger);
        }

        .stats-value {
            font-size: 2.2rem;
            font-weight: bold;
            color: var(--text-primary);
            margin-bottom: 5px;
        }

        .stats-label {
            font-size: 0.9rem;
            color: var(--text-secondary);
        }

        /* Card */
        .card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
            box-shadow: 0 4px 12px var(--shadow);
            margin-bottom: 25px;
        }

        .card-header {
            background: var(--bg-secondary);
            border-bottom: 1px solid var(--border);
            padding: 20px 25px;
            border-radius: 12px 12px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
        }

        .card-header h4 {
            color: var(--text-primary);
            font-weight: 600;
            margin: 0;
        }

        .card-body {
            padding: 25px;
        }

        /* Table */
        .table-responsive {
            overflow-x: auto;
            border-radius: 10px;
            background: var(--bg-secondary);
        }

        .table {
            width: 100%;
            margin-bottom: 0;
            color: var(--text-primary);
            border-collapse: separate;
            border-spacing: 0;
        }

        .table thead th {
            background: var(--bg-secondary);
            color: var(--text-secondary);
            border-bottom: 2px solid var(--border);
            padding: 15px;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.85rem;
            letter-spacing: 0.5px;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .table thead th:first-child {
            border-radius: 10px 0 0 0;
        }

        .table thead th:last-child {
            border-radius: 0 10px 0 0;
        }

        .table tbody td {
            padding: 15px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
            background: var(--bg-card);
            color: var(--text-primary);
        }

        .table tbody tr {
            transition: all 0.2s;
        }

        .table tbody tr:hover {
            background: var(--bg-tertiary);
        }

        .table tbody tr:hover td {
            background: var(--bg-tertiary);
        }

        .table tbody tr:last-child td:first-child {
            border-radius: 0 0 0 10px;
        }

        .table tbody tr:last-child td:last-child {
            border-radius: 0 0 10px 0;
        }

        .table tbody tr:last-child td {
            border-bottom: none;
        }

        /* Badges */
        .badge {
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .bg-success {
            background: rgba(0, 255, 136, 0.2) !important;
            color: var(--success) !important;
        }

        .bg-warning {
            background: rgba(255, 165, 2, 0.2) !important;
            color: var(--warning) !important;
        }

        .bg-danger {
            background: rgba(255, 71, 87, 0.2) !important;
            color: var,(--danger) !important;
        }

        .bg-secondary {
            background: rgba(184, 184, 212, 0.2) !important;
            color: var(--text-secondary) !important;
        }

        .bg-primary {
            background: rgba(0, 217, 255, 0.2) !important;
            color: var(--accent) !important;
        }

        /* Button Group */
        .btn-group {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn-group .btn {
            border-color: var(--border);
            color: var(--text-secondary);
            background: transparent;
            padding: 6px 12px;
            font-size: 0.8rem;
            white-space: nowrap;
        }

        .btn-group .btn.active {
            background: var(--accent);
            color: var(--text-primary);
            border-color: var(--accent);
        }

        .btn-group .btn:hover {
            background: var(--bg-tertiary);
            border-color: var(--accent);
            color: var(--text-primary);
        }

        /* Action Buttons */
        .btn-sm {
            padding: 6px 12px;
            font-size: 0.85rem;
        }

        .btn-outline-success {
            border-color: var(--success);
            color: var(--success);
        }

        .btn-outline-success:hover {
            background: var(--success);
            color: var(--bg-primary);
        }

        .btn-outline-danger {
            border-color: var(--danger);
            color: (var,--danger);
        }

        .btn-outline-danger:hover {
            background: var(--danger);
            color: var(--text-primary);
        }

        .btn-outline-secondary {
            border-color: var(--border);
            color: var(--text-secondary);
        }

        .btn-outline-secondary:hover {
            background: var(--bg-tertiary);
            color: var(--text-primary);
        }

        /* Calendar and Chart Containers */
        .calendar-container {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px var(--shadow);
            margin-bottom: 25px;
        }

        .chart-container {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px var(--shadow);
            margin-bottom: 25px;
            height: 400px;
        }

        /* Modal */
        .modal-content {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
        }

        .modal-header {
            background: var(--bg-secondary);
            border-bottom: 1px solid var(--border);
            padding: 20px 25px;
            border-radius: 12px 12px 0 0;
        }

        .modal-title {
            color: var(--text-primary);
            font-weight: 600;
        }

        .modal-body {
            padding: 25px;
        }

        .modal-footer {
            background: var(--bg-secondary);
            border-top: 1px solid var(--border);
            padding: 20px 25px;
            border-radius: 0 0 12px 12px;
        }

        .btn-close {
            filter: invert(1);
        }

        /* Form */
        .form-label {
            color: var(--text-secondary);
            font-weight: 500;
            margin-bottom: 8px;
        }

        .form-control, .form-select {
            background: var(--bg-tertiary);
            border: 1px solid var(--border);
            color: var(--text-primary);
            padding: 10px 14px;
            border-radius: 8px;
        }

        .form-control:focus, .form-select:focus {
            background: var(--bg-tertiary);
            border-color: var(--accent);
            color: var(--text-primary);
            box-shadow: 0 0 0 3px rgba(0, 217, 255, 0.1);
        }

        .form-select {
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2300d9ff' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
        }

        /* Dropdown */
        .dropdown-menu {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 8px;
            box-shadow: 0 10px 25px var(--shadow);
        }

        .dropdown-item {
            color: var(--text-primary);
            padding: 8px 12px;
            border-radius: 6px;
            transition: all 0.2s;
        }

        .dropdown-item:hover {
            background: var(--bg-tertiary);
            color: var(--accent);
        }

        .dropdown-divider {
            border-color: var(--border);
        }

        /* Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--bg-secondary);
        }

        ::-webkit-scrollbar-thumb {
            background: var(--border);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--accent);
        }

        /* Text Colors */
        .text-muted {
            color: var(--text-muted) !important;
        }

        /* Calendar Styling */
        .fc-theme-standard td, .fc-theme-standard th {
            border-color: var(--border);
        }

        .fc .fc-daygrid-day-number {
            color: var(--text-primary);
        }

        .fc .fc-col-header-cell-cushion {
            color: var(--text-primary);
            font-weight: 600;
        }

        .fc .fc-daygrid-day.fc-day-today {
            background-color: var(--bg-tertiary);
        }

        .fc-toolbar-title {
            color: var(--text-primary);
            font-weight: 700;
        }

        .fc-button {
            background-color: var(--bg-secondary) !important;
            border-color: var(--border) !important;
            color: var(--text-primary) !important;
            transition: all 0.3s;
        }

        .fc-button:hover {
            background-color: var(--bg-tertiary) !important;
        }

        .fc-button-active {
            background: var(--accent) !important;
            border-color: var(--accent) !important;
        }

        .fc-event {
            border: none;
            padding: 4px 6px;
            border-radius: 6px;
            font-size: 0.85rem;
            cursor: pointer;
        }

        .fc-event, 
        .fc-event .fc-event-main, 
        .fc-event .fc-event-title-container,
        .fc-event .fc-event-title {
            color: #fff !important;
        }

        /* Section Title */
        .section-title {
            font-size: 1.5rem;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--border);
            position: relative;
            color: var(--text-primary);
            font-weight: 700;
        }

        .section-title::after {
            content: '';
            position: absolute;
            bottom: -2px;
            left: 0;
            width: 60px;
            height: 2px;
            background: var(--accent);
        }

        /* Applicant Info */
        .applicant-info {
            background: var(--bg-tertiary);
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            border-left: 4px solid var(--accent);
        }

        /* Form Toggle */
        .form-toggle-section {
            margin-bottom: 25px;
        }

        /* Action Column */
        .action-column {
            min-width: 200px;
        }

        /* Status Column */
        .status-column {
            min-width: 120px;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .main-content {
                padding: 15px;
            }

            .page-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
            }

            .card-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .btn-group {
                flex-direction: column;
                align-items: stretch;
            }

            .btn-group .btn {
                width: 100%;
                margin-bottom: 5px;
            }

            .action-column {
                min-width: 150px;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation Bar -->
    <nav class="navbar">
        <div class="container-fluid">
            <div class="d-flex align-items-center">
                <a href="dashboard.php" class="back-button">
                    <i class="fas fa-arrow-left"></i> Back to Home
                </a>
                <a class="navbar-brand" href="#">
                    <i class="fas fa-calendar-alt"></i>
                    Interview Scheduling
                </a>
            </div>
            <div class="d-flex align-items-center gap-3">
                <a class="nav-link" href="#"><i class="fas fa-bell"></i></a>
                <a class="nav-link" href="#"><i class="fas fa-cog"></i></a>
                <a class="nav-link" href="#"><i class="fas fa-user-circle"></i> Admin</a>
            </div>
        </div>
    </nav>

    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <h2>Interview Scheduling System</h2>
            <button class="btn btn-primary" id="toggleFormBtn">
                <i class="fas fa-plus me-2"></i>Schedule New Interview
            </button>
        </div>

        <!-- Stats Overview -->
        <div class="stats-grid">
            <div class="stats-card">
                <div class="stats-card-header">
                    <div>
                        <div class="stats-value"><?= count($interviews) ?></div>
                        <div class="stats-label">Total Interviews</div>
                    </div>
                    <div class="stats-icon icon-primary">
                        <i class="fas fa-calendar-check"></i>
                    </div>
                </div>
            </div>
            
            <div class="stats-card">
                <div class="stats-card-header">
                    <div>
                        <div class="stats-value"><?= $statusCounts['scheduled'] ?></div>
                        <div class="stats-label">Scheduled</div>
                    </div>
                    <div class="stats-icon icon-primary">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
            </div>
            
            <div class="stats-card">
                <div class="stats-card-header">
                    <div>
                        <div class="stats-value"><?= $statusCounts['completed'] ?></div>
                        <div class="stats-label">Completed</div>
                    </div>
                    <div class="stats-icon icon-success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>
            
            <div class="stats-card">
                <div class="stats-card-header">
                    <div>
                        <div class="stats-value"><?= $statusCounts['cancelled'] + $statusCounts['rescheduled'] ?></div>
                        <div class="stats-label">Pending Actions</div>
                    </div>
                    <div class="stats-icon icon-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Interview Form Section (Initially Hidden) -->
        <div class="form-toggle-section" id="interviewFormSection" style="display: none;">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0">Schedule New Interview</h5>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="closeFormBtn">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
                <div class="card-body">
                    <form method="POST" id="interviewForm">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Select Applicant</label>
                                    <select class="form-select" name="application_id" id="applicantSelect" required onchange="updateApplicantInfo()">
                                        <option value="">Select Applicant</option>
                                        <?php foreach ($applicants as $applicant): ?>
                                            <option value="<?= $applicant['id'] ?>" data-name="<?= htmlspecialchars($applicant['full_name']) ?>" data-position="<?= htmlspecialchars($applicant['position']) ?>">
                                                <?= htmlspecialchars($applicant['full_name']) ?> - <?= htmlspecialchars($applicant['position']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div id="applicantInfo" class="applicant-info" style="display: none;">
                                    <h6>Applicant Information</h6>
                                    <p class="mb-1"><strong>Name:</strong> <span id="selectedName"></span></p>
                                    <p class="mb-0"><strong>Position:</strong> <span id="selectedPosition"></span></p>
                                </div>
                            </div>
                        </div>
                        
                        <input type="hidden" name="candidate_name" id="candidateName">
                        <input type="hidden" name="candidate_position" id="candidatePosition">
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Interview Type</label>
                                    <select class="form-select" name="interview_type" required>
                                        <option value="">Select Type</option>
                                        <option value="Technical">Technical</option>
                                        <option value="HR">HR</option>
                                        <option value="Managerial">Managerial</option>
                                        <option value="Phone Screening">Phone Screening</option>
                                        <option value="On-site">On-site</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
    <label class="form-label">Interviewers</label>
    <select class="form-select" name="interviewers[]" multiple required>
        <option value="John Doe">John Doe</option>
        <option value="Jane Smith">Jane Smith</option>
        <option value="Mark Dela Cruz">Mark Dela Cruz</option>
        <option value="Sarah Lopez">Sarah Lopez</option>
    </select>
    <small class="form-text text-muted">Hold CTRL (Windows) or CMD (Mac) to select multiple interviewers.</small>
</div>

                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">Date</label>
                                    <input type="date" class="form-control" name="interview_date" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">Time</label>
                                    <input type="time" class="form-control" name="interview_time" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="mb-3">
                                    <label class="form-label">Duration (minutes)</label>
                                    <input type="number" class="form-control" name="duration" value="60" min="15" step="15">
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Location</label>
<select class="form-select" name="location" required>
    <option value="" disabled selected>Select Location</option>
    <option value="Bulacan Campus">Bulacan Campuses</option>
    <option value="Quezon City Campus">Quezon City Campus</option>
</select>

                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Status</label>
                                    <select class="form-select" name="status">
                                        <option value="scheduled" selected>Scheduled</option>
                                        <option value="completed">Completed</option>
                                        <option value="cancelled">Cancelled</option>
                                        <option value="rescheduled">Rescheduled</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Notes</label>
                            <textarea class="form-control" name="notes" rows="3" placeholder="Additional notes or instructions"></textarea>
                        </div>

                        <div class="d-grid">
                            <button type="submit" name="add_interview" class="btn btn-primary">
                                <i class="fas fa-calendar-plus me-2"></i>Schedule Interview
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="row mb-4">
            <div class="col-md-8">
                <div class="calendar-container">
                    <h3 class="section-title">Interview Calendar</h3>
                    <div id="calendar"></div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="chart-container">
                    <h3 class="section-title">Interview Status</h3>
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-12">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Scheduled Interviews</h5>
                        <div class="text-muted">
                            <?= count($interviews) ?> interview(s) scheduled
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-striped table-hover">
                                <thead>
                                    <tr>
                                        <th>Candidate</th>
                                        <th>Position</th>
                                        <th>Date/Time</th>
                                        <th>Type</th>
                                        <th class="status-column">Status</th>
                                        <th class="action-column">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (count($interviews) > 0): ?>
                                        <?php foreach ($interviews as $interview): ?>
                                        <tr>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <div class="fw-bold"><?= htmlspecialchars($interview['candidate_name']) ?></div>
                                                </div>
                                            </td>
                                            <td><?= htmlspecialchars($interview['candidate_position']) ?></td>
                                            <td>
                                                <div class="text-nowrap">
                                                    <?= date('M j, Y', strtotime($interview['interview_date'])) ?><br>
                                                    <small class="text-muted"><?= date('g:i A', strtotime($interview['interview_time'])) ?></small>
                                                </div>
                                            </td>
                                            <td><?= htmlspecialchars($interview['interview_type']) ?></td>
                                            <td class="status-column">
                                                <span class="badge 
                                                    <?= $interview['status'] == 'scheduled' ? 'bg-primary' : '' ?>
                                                    <?= $interview['status'] == 'completed' ? 'bg-success' : '' ?>
                                                    <?= $interview['status'] == 'cancelled' ? 'bg-danger' : '' ?>
                                                    <?= $interview['status'] == 'rescheduled' ? 'bg-warning' : '' ?>">
                                                    <?= ucfirst($interview['status']) ?>
                                                </span>
                                            </td>
                                            <td class="action-column">
                                                <div class="btn-group">
                                                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#detailsModal<?= $interview['id'] ?>" title="View Details">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="id" value="<?= $interview['id'] ?>">
                                                        <select name="status" class="form-select form-select-sm" onchange="this.form.submit()" title="Change Status">
                                                            <option value="scheduled" <?= $interview['status'] == 'scheduled' ? 'selected' : '' ?>>Scheduled</option>
                                                            <option value="completed" <?= $interview['status'] == 'completed' ? 'selected' : '' ?>>Completed</option>
                                                            <option value="cancelled" <?= $interview['status'] == 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
                                                            <option value="rescheduled" <?= $interview['status'] == 'rescheduled' ? 'selected' : '' ?>>Rescheduled</option>
                                                        </select>
                                                        <input type="hidden" name="update_status" value="1">
                                                    </form>
                                                    <form method="POST" class="d-inline">
                                                        <input type="hidden" name="id" value="<?= $interview['id'] ?>">
                                                        <button type="submit" name="delete_interview" class="btn btn-sm btn-outline-danger" onclick="return confirm('Are you sure you want to delete this interview?')" title="Delete Interview">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>

                                        <!-- Details Modal -->
                                        <div class="modal fade" id="detailsModal<?= $interview['id'] ?>" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog modal-lg">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title">Interview Details</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="row">
                                                            <div class="col-md-6">
                                                                <p><strong>Candidate:</strong><br><?= htmlspecialchars($interview['candidate_name']) ?></p>
                                                                <p><strong>Position:</strong><br><?= htmlspecialchars($interview['candidate_position']) ?></p>
                                                                <p><strong>Interview Type:</strong><br><?= htmlspecialchars($interview['interview_type']) ?></p>
                                                                <p><strong>Interviewers:</strong><br><?= htmlspecialchars($interview['interviewers']) ?></p>
                                                            </div>
                                                            <div class="col-md-6">
                                                                <p><strong>Date:</strong><br><?= date('F j, Y', strtotime($interview['interview_date'])) ?></p>
                                                                <p><strong>Time:</strong><br><?= date('g:i A', strtotime($interview['interview_time'])) ?></p>
                                                                <p><strong>Duration:</strong><br><?= $interview['duration'] ?> minutes</p>
                                                                <p><strong>Location:</strong><br><?= htmlspecialchars($interview['location']) ?></p>
                                                            </div>
                                                        </div>
                                                        <div class="row">
                                                            <div class="col-12">
                                                                <p><strong>Notes:</strong><br><?= htmlspecialchars($interview['notes']) ?: 'No notes provided' ?></p>
                                                                <p><strong>Status:</strong> 
                                                                    <span class="badge 
                                                                        <?= $interview['status'] == 'scheduled' ? 'bg-primary' : '' ?>
                                                                        <?= $interview['status'] == 'completed' ? 'bg-success' : '' ?>
                                                                        <?= $interview['status'] == 'cancelled' ? 'bg-danger' : '' ?>
                                                                        <?= $interview['status'] == 'rescheduled' ? 'bg-warning' : '' ?>">
                                                                        <?= ucfirst($interview['status']) ?>
                                                                    </span>
                                                                </p>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-4">
                                                <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
                                                <h5 class="text-muted">No interviews scheduled</h5>
                                                <p class="text-muted">Click "Schedule New Interview" to add your first interview</p>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function updateApplicantInfo() {
            const select = document.getElementById('applicantSelect');
            const selectedOption = select.options[select.selectedIndex];
            const applicantInfo = document.getElementById('applicantInfo');
            const selectedName = document.getElementById('selectedName');
            const selectedPosition = document.getElementById('selectedPosition');
            const candidateName = document.getElementById('candidateName');
            const candidatePosition = document.getElementById('candidatePosition');
            
            if (selectedOption.value) {
                const name = selectedOption.getAttribute('data-name');
                const position = selectedOption.getAttribute('data-position');
                
                selectedName.textContent = name;
                selectedPosition.textContent = position;
                candidateName.value = name;
                candidatePosition.value = position;
                applicantInfo.style.display = 'block';
            } else {
                applicantInfo.style.display = 'none';
                candidateName.value = '';
                candidatePosition.value = '';
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            // Form toggle functionality
            const toggleFormBtn = document.getElementById('toggleFormBtn');
            const closeFormBtn = document.getElementById('closeFormBtn');
            const interviewFormSection = document.getElementById('interviewFormSection');
            const interviewForm = document.getElementById('interviewForm');

            toggleFormBtn.addEventListener('click', function() {
                interviewFormSection.style.display = interviewFormSection.style.display === 'none' ? 'block' : 'none';
                toggleFormBtn.innerHTML = interviewFormSection.style.display === 'none' 
                    ? '<i class="fas fa-plus me-2"></i>Schedule New Interview' 
                    : '<i class="fas fa-minus me-2"></i>Hide Form';
            });

            closeFormBtn.addEventListener('click', function() {
                interviewFormSection.style.display = 'none';
                toggleFormBtn.innerHTML = '<i class="fas fa-plus me-2"></i>Schedule New Interview';
            });

            // Reset form when hidden
            interviewForm.addEventListener('submit', function() {
                setTimeout(() => {
                    interviewFormSection.style.display = 'none';
                    toggleFormBtn.innerHTML = '<i class="fas fa-plus me-2"></i>Schedule New Interview';
                    interviewForm.reset();
                    document.getElementById('applicantInfo').style.display = 'none';
                }, 1000);
            });

            // Initialize Calendar
            var calendarEl = document.getElementById('calendar');
            var calendar = new FullCalendar.Calendar(calendarEl, {
                initialView: 'dayGridMonth',
                themeSystem: 'bootstrap5',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,timeGridDay'
                },
                events: [
                    <?php
                    $eventObjects = [];
                    foreach ($interviews as $interview) {
                        $eventObjects[] = "{
                            title: '" . addslashes($interview['candidate_name']) . " - " . addslashes($interview['interview_type']) . "',
                            start: '" . $interview['interview_date'] . "T" . $interview['interview_time'] . "',
                            extendedProps: {
                                candidate: '" . addslashes($interview['candidate_name']) . "',
                                position: '" . addslashes($interview['candidate_position']) . "',
                                type: '" . addslashes($interview['interview_type']) . "',
                                interviewers: '" . addslashes($interview['interviewers']) . "',
                                duration: " . (int)$interview['duration'] . ",
                                location: '" . addslashes($interview['location']) . "',
                                status: '" . addslashes($interview['status']) . "'
                            },
                            className: '" .
                                ($interview['status'] == 'scheduled' ? 'bg-primary ' : '') .
                                ($interview['status'] == 'completed' ? 'bg-success ' : '') .
                                ($interview['status'] == 'cancelled' ? 'bg-danger ' : '') .
                                ($interview['status'] == 'rescheduled' ? 'bg-warning ' : '') .
                            "'
                        }";
                    }
                    echo implode(",", $eventObjects);
                    ?>
                ],
                eventClick: function(info) {
                    const event = info.event;
                    const extendedProps = event.extendedProps;
                    
                    alert(
                        'Interview Details:\n\n' +
                        'Candidate: ' + extendedProps.candidate + '\n' +
                        'Position: ' + extendedProps.position + '\n' +
                        'Type: ' + extendedProps.type + '\n' +
                        'Interviewers: ' + extendedProps.interviewers + '\n' +
                        'Date: ' + event.start.toLocaleDateString() + '\n' +
                        'Time: ' + event.start.toLocaleTimeString() + '\n' +
                        'Duration: ' + extendedProps.duration + ' minutes\n' +
                        'Location: ' + extendedProps.location + '\n' +
                        'Status: ' + extendedProps.status
                    );
                }
            });
            calendar.render();

            // Initialize Status Chart
            var ctx = document.getElementById('statusChart').getContext('2d');
            var statusChart = new Chart(ctx, {
                type: 'pie',
                data: {
                    labels: [<?php foreach ($statusCounts as $status => $count) { echo "'" . ucfirst($status) . "',"; } ?>],
                    datasets: [{
                        data: [<?php echo implode(',', $statusCounts); ?>],
                        backgroundColor: [
                            'rgba(0, 217, 255, 0.8)',   // scheduled - accent
                            'rgba(0, 255, 136, 0.8)',   // completed - success
                            'rgba(255, 71, 87, 0.8)',   // cancelled - danger
                            'rgba(255, 165, 2, 0.8)'    // rescheduled - warning
                        ],
                        borderWidth: 0,
                        hoverOffset: 15
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                color: '#e2e8f0',
                                font: {
                                    size: 13,
                                    weight: '500'
                                },
                                padding: 20
                            }
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.label + ': ' + context.raw;
                                }
                            }
                        }
                    }
                }
            });
        });
    </script>
</body>
</html>