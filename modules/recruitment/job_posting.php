<?php
// Start session for flash messages
session_start();

// Database configuration
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "demo";
$port = 3306;

// Enhanced connection with error handling
function connectToDatabase($servername, $username, $password, $dbname, $port = 3306) {
    // Test basic connection first
    $test_conn = @new mysqli($servername, $username, $password, '', $port);
    
    if ($test_conn->connect_error) {
        throw new Exception("Cannot connect to MySQL server: " . $test_conn->connect_error . 
                          ". Please ensure MySQL is running in XAMPP control panel.");
    }
    
    // Check if database exists, create if not
    if (!$test_conn->select_db($dbname)) {
        // Database doesn't exist, try to create it
        $create_db_sql = "CREATE DATABASE IF NOT EXISTS $dbname";
        if (!$test_conn->query($create_db_sql)) {
            throw new Exception("Cannot create database '$dbname': " . $test_conn->error);
        }
    }
    
    $test_conn->close();
    
    // Now connect with database
    $conn = new mysqli($servername, $username, $password, $dbname, $port);
    
    if ($conn->connect_error) {
        throw new Exception("Connection failed: " . $conn->connect_error);
    }
    
    return $conn;
}

// Initialize variables
$conn = null;
$jobPostings = [];
$recent_applications = [];
$active_jobs = 0;
$total_applications = 0;
$total_applicants = 0;
$job_demand = [];
$success_message = '';
$error_message = '';

try {
    $conn = connectToDatabase($servername, $username, $password, $dbname, $port);
} catch (Exception $e) {
    // Store error in session for display
    $_SESSION['error_message'] = $e->getMessage();
    $error_message = $e->getMessage();
}

// Handle applicant details request
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['get_applicant_details'])) {
    if (!$conn) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Database connection not available']);
        exit;
    }
    
    $application_id = $conn->real_escape_string($_POST['application_id']);

    $sql = "SELECT * FROM rao_applications WHERE id = '$application_id'";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $applicant = $result->fetch_assoc();
        echo json_encode($applicant);
    } else {
        echo json_encode(['error' => 'Applicant not found']);
    }
    exit;
}

// Handle applicant status update
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['update_applicant_status'])) {
    if (!$conn) {
        echo "error: Database connection not available";
        exit;
    }
    
    $application_id = $conn->real_escape_string($_POST['application_id']);
    $status = $conn->real_escape_string($_POST['status']);

    $sql = "UPDATE rao_applications SET application_status = '$status' WHERE id = '$application_id'";

    if ($conn->query($sql)) {
        echo "success";
    } else {
        echo "error: " . $conn->error;
    }
    exit;
}

// Handle delete applicant request
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['delete_applicant'])) {
    if (!$conn) {
        echo "error: Database connection not available";
        exit;
    }
    
    $application_id = $conn->real_escape_string($_POST['application_id']);

    $sql = "DELETE FROM rao_applications WHERE id = '$application_id'";

    if ($conn->query($sql)) {
        echo "success";
    } else {
        echo "error: " . $conn->error;
    }
    exit;
}

// Handle form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (!$conn) {
        $_SESSION['error_message'] = "Cannot process request: Database connection not available";
        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }
    
    if (isset($_POST['publish_job'])) {
        // Publish job
        $title = $conn->real_escape_string($_POST['jobTitle']);
        $department = $conn->real_escape_string($_POST['department']);
        $type = $conn->real_escape_string($_POST['jobType']);
        $location = $conn->real_escape_string($_POST['location']);
        $description = $conn->real_escape_string($_POST['jobDescription']);

        // Handle requirements array
        if (isset($_POST['jobRequirements']) && is_array($_POST['jobRequirements'])) {
            $requirements = $conn->real_escape_string(implode(', ', $_POST['jobRequirements']));
        } else {
            $requirements = '';
        }

        // Handle benefits array
        if (isset($_POST['jobBenefits']) && is_array($_POST['jobBenefits'])) {
            $benefits = $conn->real_escape_string(implode(', ', $_POST['jobBenefits']));
        } else {
            $benefits = '';
        }

        $experience_level = $conn->real_escape_string($_POST['experienceLevel']);
        $salary_range = $conn->real_escape_string($_POST['salaryRange']);
        $application_deadline = $conn->real_escape_string($_POST['applicationDeadline']);

        $sql = "INSERT INTO rao_job_postings (title, department, type, location, status, description, requirements, benefits, experience_level, salary_range, application_deadline)
                VALUES ('$title', '$department', '$type', '$location', 'active', '$description', '$requirements', '$benefits', '$experience_level', '$salary_range', '$application_deadline')";

        if ($conn->query($sql)) {
            $_SESSION['success_message'] = "Job published successfully!";
        } else {
            $_SESSION['error_message'] = "Error: " . $conn->error;
        }

        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    } elseif (isset($_POST['save_draft'])) {
        // Save as draft
        $title = $conn->real_escape_string($_POST['jobTitle']);
        $department = $conn->real_escape_string($_POST['department']);
        $type = $conn->real_escape_string($_POST['jobType']);
        $location = $conn->real_escape_string($_POST['location']);
        $description = $conn->real_escape_string($_POST['jobDescription']);

        // Handle requirements array
        if (isset($_POST['jobRequirements']) && is_array($_POST['jobRequirements'])) {
            $requirements = $conn->real_escape_string(implode(', ', $_POST['jobRequirements']));
        } else {
            $requirements = '';
        }

        // Handle benefits array
        if (isset($_POST['jobBenefits']) && is_array($_POST['jobBenefits'])) {
            $benefits = $conn->real_escape_string(implode(', ', $_POST['jobBenefits']));
        } else {
            $benefits = '';
        }

        $experience_level = $conn->real_escape_string($_POST['experienceLevel']);
        $salary_range = $conn->real_escape_string($_POST['salaryRange']);
        $application_deadline = $conn->real_escape_string($_POST['applicationDeadline']);

        $sql = "INSERT INTO rao_job_postings (title, department, type, location, status, description, requirements, benefits, experience_level, salary_range, application_deadline)
                VALUES ('$title', '$department', '$type', '$location', 'draft', '$description', '$requirements', '$benefits', '$experience_level', '$salary_range', '$application_deadline')";

        if ($conn->query($sql)) {
            $_SESSION['success_message'] = "Job saved as draft successfully!";
        } else {
            $_SESSION['error_message'] = "Error: " . $conn->error;
        }

        header("Location: " . $_SERVER['PHP_SELF']);
        exit();
    }
}

// Fetch data from database only if connection is available
if ($conn) {
    // Fetch job postings from database
    $sql = "SELECT * FROM rao_job_postings ORDER BY posted_date DESC";
    $result = $conn->query($sql);
    $jobPostings = [];

    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $jobPostings[] = $row;
        }
    }

    // Fetch recent applications
    $recent_applications = [];
    $applications_sql = "SELECT * FROM rao_applications ORDER BY submitted_at DESC LIMIT 5";
    $applications_result = $conn->query($applications_sql);

    if ($applications_result && $applications_result->num_rows > 0) {
        while ($row = $applications_result->fetch_assoc()) {
            $recent_applications[] = $row;
        }
    }

    // Count job statistics
    $active_jobs_result = $conn->query("SELECT COUNT(*) as count FROM rao_job_postings WHERE status = 'active'");
    $active_jobs = $active_jobs_result ? $active_jobs_result->fetch_assoc()['count'] : 0;
    
    $total_applications_result = $conn->query("SELECT SUM(applicants) as total FROM rao_job_postings");
    $total_applications = $total_applications_result ? $total_applications_result->fetch_assoc()['total'] : 0;
    if (!$total_applications) $total_applications = 0;
    
    $total_applicants_result = $conn->query("SELECT COUNT(*) as count FROM rao_applications");
    $total_applicants = $total_applicants_result ? $total_applicants_result->fetch_assoc()['count'] : 0;

    // Fetch job demand positions for the Job Title select
    $job_demand = [];
    $demand_sql = "SELECT id, position_title FROM rao_job_demand ORDER BY position_title ASC";
    $demand_result = $conn->query($demand_sql);
    if ($demand_result && $demand_result->num_rows > 0) {
        while ($row = $demand_result->fetch_assoc()) {
            $job_demand[] = $row;
        }
    }

    // Close connection
    $conn->close();
} else {
    // Set default values when no database connection
    $jobPostings = [];
    $recent_applications = [];
    $active_jobs = 0;
    $total_applications = 0;
    $total_applicants = 0;
    $job_demand = [];
}

// Predefined job descriptions
$job_descriptions = [
    // key => label
    'faculty'   => 'Faculty',
    'hr_staff'  => 'HR/Staff',
    'liabilities'=> 'Liabilities',
];

// Predefined benefits options
$benefits_options = [
    "Health Insurance",
    "Dental Insurance",
    "Vision Insurance",
    "Life Insurance",
    "Retirement Plan (401k)",
    "Paid Time Off (PTO)",
    "Sick Leave",
    "Parental Leave",
    "Flexible Work Hours",
    "Remote Work Options",
    "Professional Development",
    "Tuition Reimbursement",
    "Employee Assistance Program",
    "Wellness Program",
    "Gym Membership",
    "Stock Options",
    "Performance Bonuses",
    "Commuter Benefits",
    "Free Lunch/Snacks",
    "Company Events"
];

// Get flash messages from session
$success_message = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : '';
$error_message = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : $error_message;

// Clear flash messages
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>College Recruitment - Talent Acquisition System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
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
        }

        .page-header h2 {
            color: var(--text-primary);
            font-weight: 600;
            font-size: 1.8rem;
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

        /* Alerts */
        .alert {
            border: none;
            border-radius: 10px;
            padding: 15px 20px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .alert-success {
            background: rgba(0, 255, 136, 0.15);
            color: var(--success);
            border-left: 3px solid var(--success);
        }

        .alert-danger {
            background: rgba(255, 71, 87, 0.15);
            color: var(--danger);
            border-left: 3px solid var(--danger);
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

        /* Fix text visibility in table */
        .table .fw-bold {
            color: var(--text-primary);
        }

        .table .text-muted {
            color: var(--text-muted) !important;
        }

        /* Applicant Avatar */
        .applicant-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: 600;
            font-size: 1.1rem;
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
            color: var(--danger) !important;
        }

        .bg-secondary {
            background: rgba(184, 184, 212, 0.2) !important;
            color: var(--text-secondary) !important;
        }

        /* Button Group */
        .btn-group .btn {
            border-color: var(--border);
            color: var(--text-secondary);
            background: transparent;
            padding: 8px 16px;
            font-size: 0.85rem;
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
            color: var,--danger;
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

        /* Job Cards */
        .job-cards-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 20px;
        }

        .job-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
            transition: all 0.3s;
        }

        .job-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px var(--shadow);
        }

        .job-card-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 15px;
        }

        .job-card h5 {
            color: var(--text-primary);
            font-weight: 600;
            margin-bottom: 10px;
        }

        .job-card p {
            color: var(--text-secondary);
            font-size: 0.9rem;
            line-height: 1.6;
        }

        .job-meta {
            display: flex;
            gap: 15px;
            margin: 15px 0;
            flex-wrap: wrap;
        }

        .job-meta-item {
            display: flex;
            align-items: center;
            gap: 6px;
            color: var(--text-muted);
            font-size: 0.85rem;
        }

        .job-meta-item i {
            color: var(--accent);
        }

        .job-card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid var(--border);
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
        .form-section {
            margin-bottom: 25px;
            padding: 20px;
            background: var(--bg-secondary);
            border-radius: 10px;
            border: 1px solid var(--border);
        }

        .form-section h6 {
            color: var(--text-primary);
            margin-bottom: 20px;
            font-weight: 600;
        }

        .form-label {
            color: var(--text-secondary);
            font-weight: 500;
            margin-bottom: 8px;
        }

        .form-control,
        .form-select {
            background: var(--bg-tertiary);
            border: 1px solid var(--border);
            color: var(--text-primary);
            padding: 10px 14px;
            border-radius: 8px;
        }

        .form-control:focus,
        .form-select:focus {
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

        /* Checkbox styling */
        .form-check-input {
            background-color: var(--bg-tertiary);
            border: 1px solid var(--border);
        }

        .form-check-input:checked {
            background-color: var(--accent);
            border-color: var(--accent);
        }

        .form-check-input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 0.2rem rgba(0, 217, 255, 0.25);
        }

        .form-check-label {
            color: var(--text-primary);
            margin-left: 5px;
        }

        .requirements-checkbox-group .form-check {
            margin-bottom: 10px;
            padding: 5px;
            border-radius: 5px;
            transition: background-color 0.2s;
        }

        .requirements-checkbox-group .form-check:hover {
            background-color: rgba(0, 217, 255, 0.1);
        }

        /* Requirements checkbox group */
        .requirements-checkbox-group,
        .benefits-checkbox-group {
            max-height: 200px;
            overflow-y: auto;
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 15px;
            background: var(--bg-tertiary);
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

        /* Toast */
        .toast {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 10px;
            box-shadow: 0 8px 20px var(--shadow);
        }

        .toast-header {
            background: var(--bg-secondary);
            color: var(--text-primary);
            border-bottom: 1px solid var(--border);
        }

        .toast-body {
            color: var(--text-primary);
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

            .job-cards-grid {
                grid-template-columns: 1fr;
            }

            .card-header {
                flex-direction: column;
                align-items: flex-start;
            }
        }

        /* Database Error Styling */
        .database-error {
            background: rgba(255, 71, 87, 0.1);
            border: 1px solid var(--danger);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
            text-align: center;
        }

        .database-error i {
            font-size: 3rem;
            color: var(--danger);
            margin-bottom: 15px;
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
                    <i class="fas fa-users"></i>
                    College Recruitment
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
        <!-- Database Connection Error -->
        <?php if (!empty($error_message) && strpos($error_message, 'Database') !== false): ?>
            <div class="database-error">
                <i class="fas fa-database"></i>
                <h4>Database Connection Issue</h4>
                <p><?php echo $error_message; ?></p>
                <div class="mt-3">
                    <p class="text-muted">Please ensure:</p>
                    <ul class="list-unstyled">
                        <li><i class="fas fa-check-circle text-success me-2"></i>MySQL service is running in XAMPP</li>
                        <li><i class="fas fa-check-circle text-success me-2"></i>Database 'demo' exists</li>
                        <li><i class="fas fa-check-circle text-success me-2"></i>Correct username and password</li>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <!-- Page Header -->
        <div class="page-header">
            <h2>College Recruitment & Applicant Tracking</h2>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createJobModal" <?php echo !empty($error_message) ? 'disabled' : ''; ?>>
                <i class="fas fa-plus"></i>Create New Recruitment
            </button>
        </div>

        <!-- Toast Notification -->
        <div class="position-fixed top-0 end-0 p-3" style="z-index: 11000;">
            <div id="liveToast" class="toast" role="alert">
                <div class="toast-header">
                    <i class="fas fa-check-circle text-success me-2"></i>
                    <strong class="me-auto">System Notification</strong>
                    <button type="button" class="btn-close" data-bs-dismiss="toast"></button>
                </div>
                <div class="toast-body"></div>
            </div>
        </div>

        <!-- Alerts -->
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle"></i><?php echo $success_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($error_message) && strpos($error_message, 'Database') === false): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle"></i><?php echo $error_message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Stats Overview -->
        <div class="stats-grid">
            <div class="stats-card">
                <div class="stats-card-header">
                    <div>
                        <div class="stats-value"><?php echo $active_jobs; ?></div>
                        <div class="stats-label">Active Job Postings</div>
                    </div>
                    <div class="stats-icon icon-primary">
                        <i class="fas fa-briefcase"></i>
                    </div>
                </div>
            </div>

            <div class="stats-card">
                <div class="stats-card-header">
                    <div>
                        <div class="stats-value"><?php echo $total_applications; ?></div>
                        <div class="stats-label">Total Applications</div>
                    </div>
                    <div class="stats-icon icon-success">
                        <i class="fas fa-file-alt"></i>
                    </div>
                </div>
            </div>

            <div class="stats-card">
                <div class="stats-card-header">
                    <div>
                        <div class="stats-value"><?php echo $total_applicants; ?></div>
                        <div class="stats-label">Total Applicants</div>
                    </div>
                    <div class="stats-icon icon-warning">
                        <i class="fas fa-user-check"></i>
                    </div>
                </div>
            </div>

            <div class="stats-card">
                <div class="stats-card-header">
                    <div>
                        <div class="stats-value">15</div>
                        <div class="stats-label">Interviews Scheduled</div>
                    </div>
                    <div class="stats-icon icon-danger">
                        <i class="fas fa-calendar-day"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Applicants Section -->
        <div class="card">
            <div class="card-header">
                <h4>Recent Applicants</h4>
                <a href="#" class="btn btn-sm btn-outline-primary">View All Applicants</a>
            </div>
            <div class="card-body">
                <?php if (count($recent_applications) > 0): ?>
                    <div class="table-responsive">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Applicant</th>
                                    <th>Position</th>
                                    <th>Experience</th>
                                    <th>Applied On</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_applications as $application):
                                    $statusClass = '';
                                    if ($application['application_status'] == 'Accepted') {
                                        $statusClass = 'bg-success';
                                    } elseif ($application['application_status'] == 'Declined') {
                                        $statusClass = 'bg-danger';
                                    } else {
                                        $statusClass = 'bg-warning';
                                    }

                                    $initial = substr($application['full_name'], 0, 1);
                                    $appliedDate = date('M j, Y', strtotime($application['submitted_at']));
                                ?>
                                    <tr class="applicant-row" data-application-id="<?php echo $application['id']; ?>">
                                        <td>
                                            <div class="d-flex align-items-center gap-3">
                                                <div class="applicant-avatar"><?php echo $initial; ?></div>
                                                <div>
                                                    <div class="fw-bold"><?php echo $application['full_name']; ?></div>
                                                    <small class="text-muted"><?php echo $application['email']; ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?php echo $application['position']; ?></td>
                                        <td><?php echo $application['experience']; ?> years</td>
                                        <td><?php echo $appliedDate; ?></td>
                                        <td>
                                            <span class="badge applicant-status-badge <?php echo $statusClass; ?>">
                                                <?php echo $application['application_status']; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="btn-group">
                                                <button type="button" class="btn btn-sm btn-outline-primary view-applicant-btn" data-bs-toggle="tooltip" title="View Details">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-success accept-applicant-btn" data-bs-toggle="tooltip" title="Accept">
                                                    <i class="fas fa-check"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-danger decline-applicant-btn" data-bs-toggle="tooltip" title="Decline">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                                <button type="button" class="btn btn-sm btn-outline-secondary delete-applicant-btn" data-bs-toggle="tooltip" title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5">
                        <i class="fas fa-user-tie fa-3x mb-3" style="color: var(--text-muted);"></i>
                        <h5 class="text-muted">No applicants found</h5>
                        <p class="text-muted"><?php echo !empty($error_message) ? 'Database connection issue' : 'No applications have been submitted yet'; ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Job Postings -->
        <div class="card">
            <div class="card-header">
                <h4>Active Recruitment Postings</h4>
                <div class="btn-group" role="group">
                    <button type="button" class="btn btn-sm active" data-status="all">All</button>
                    <button type="button" class="btn btn-sm" data-status="active">Active</button>
                    <button type="button" class="btn btn-sm" data-status="draft">Draft</button>
                    <button type="button" class="btn btn-sm" data-status="closed">Closed</button>
                </div>
            </div>
            <div class="card-body">
                <?php if (count($jobPostings) > 0): ?>
                    <div class="job-cards-grid">
                        <?php foreach ($jobPostings as $job):
                            $statusText = ucfirst($job['status']);
                            $badgeClass = $job['status'] == 'active' ? 'bg-success' : ($job['status'] == 'draft' ? 'bg-warning' : 'bg-secondary');
                            $isDraft = $job['status'] == 'draft';
                            $postedDate = date('M j, Y', strtotime($job['posted_date']));
                        ?>
                            <div class="job-card">
                                <div class="job-card-header">
                                    <span class="badge <?php echo $badgeClass; ?>"><?php echo $statusText; ?></span>
                                    <div class="dropdown">
                                        <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button"
                                            data-bs-toggle="dropdown" aria-expanded="false">
                                            <i class="fas fa-ellipsis-v"></i>
                                        </button>
                                        <ul class="dropdown-menu">
                                            <li><a class="dropdown-item" href="#" data-action="edit" data-id="<?php echo $job['id']; ?>">Edit</a></li>
                                            <li><a class="dropdown-item" href="#" data-action="view-applicants" data-id="<?php echo $job['id']; ?>">View Applicants</a></li>
                                            <li><a class="dropdown-item" href="#" data-action="toggle-status" data-id="<?php echo $job['id']; ?>">
                                                    <?php echo $isDraft ? 'Publish' : 'Close Posting'; ?>
                                                </a></li>
                                            <li>
                                                <hr class="dropdown-divider">
                                            </li>
                                            <li><a class="dropdown-item text-danger" href="#" data-action="delete" data-id="<?php echo $job['id']; ?>">Delete</a></li>
                                        </ul>
                                    </div>
                                </div>
                                <h5><?php echo $job['title']; ?></h5>
                                <p><?php echo substr($job['description'], 0, 120) . '...'; ?></p>
                                <div class="job-meta">
                                    <div class="job-meta-item">
                                        <i class="fas fa-map-marker-alt"></i>
                                        <span><?php echo $job['location']; ?></span>
                                    </div>
                                    <div class="job-meta-item">
                                        <i class="fas fa-clock"></i>
                                        <span><?php echo ucfirst($job['type']); ?></span>
                                    </div>
                                    <div class="job-meta-item">
                                        <i class="fas fa-building"></i>
                                        <span><?php echo $job['department']; ?></span>
                                    </div>
                                </div>
                                <div class="job-card-footer">
                                    <small class="text-muted"><?php echo $isDraft ? 'Created' : 'Posted'; ?>: <?php echo $postedDate; ?></small>
                                    <span class="badge bg-secondary"><?php echo $job['applicants']; ?> Applicants</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="text-center py-5">
                        <i class="fas fa-briefcase fa-3x mb-3" style="color: var(--text-muted);"></i>
                        <h5 class="text-muted">No job postings found</h5>
                        <p class="text-muted"><?php echo !empty($error_message) ? 'Database connection issue' : 'Click the "Create New Job" button to add your first job posting'; ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Create Job Modal -->
    <div class="modal fade" id="createJobModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Create New Recruitment Posting</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="">
                    <div class="modal-body">
                        <?php if (!empty($error_message)): ?>
                            <div class="alert alert-danger">
                                <i class="fas fa-exclamation-triangle"></i>
                                Cannot create job posting: Database connection unavailable
                            </div>
                        <?php endif; ?>
                        
                        <div class="form-section">
                            <h6><i class="fas fa-info-circle me-2"></i>Basic Information</h6>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="jobTitle" class="form-label">Job Title *</label>
                                    <select class="form-select" id="jobTitle" name="jobTitle" required <?php echo !empty($error_message) ? 'disabled' : ''; ?>>
                                        <option value="">Select Position</option>
                                        <?php if (!empty($job_demand)): ?>
                                            <?php foreach ($job_demand as $d): ?>
                                                <option value="<?php echo htmlspecialchars($d['position_title']); ?>">
                                                    <?php echo htmlspecialchars($d['position_title']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <option value="">No positions available</option>
                                        <?php endif; ?>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="department" class="form-label">Department *</label>
                                    <select class="form-select" id="department" name="department" required <?php echo !empty($error_message) ? 'disabled' : ''; ?>>
                                        <option value="">Select Department</option>
                                        <option value="BSCpE">Faculty</option>
                                        <option value="BSIS">HR/Staff</option>
                                        <option value="BSBA">Liabilities</option>
                                    </select>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="jobType" class="form-label">Job Type *</label>
                                    <select class="form-select" id="jobType" name="jobType" required <?php echo !empty($error_message) ? 'disabled' : ''; ?>>
                                        <option value="">Select Job Type</option>
                                        <option value="fulltime">Full-time</option>
                                        <option value="parttime">Part-time</option>
                                        <option value="contract">Contract</option>
                                        <option value="internship">Internship</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="location" class="form-label">Location *</label>
                                    <select class="form-select" id="location" name="location" required <?php echo !empty($error_message) ? 'disabled' : ''; ?>>
                                        <option value="">Select Location</option>
                                        <option value="Quezon City Campuses">Quezon City Campuses</option>
                                        <option value="Bulcacan Campus">Bulcacan Campus</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="form-section">
                            <h6><i class="fas fa-file-alt me-2"></i>School-based Recruitment Description</h6>
                            <div class="mb-3">
                                <label for="jobDescription" class="form-label">Recruitment Description *</label>
                                <select class="form-select" id="jobDescription" name="jobDescription" required <?php echo !empty($error_message) ? 'disabled' : ''; ?>>
                                    <option value="">Select a Recruitment Template</option>
                                    <?php foreach ($job_descriptions as $key => $label): ?>
                                        <option value="<?php echo htmlspecialchars($key); ?>"
                                            <?php if (isset($_POST['jobDescription']) && $_POST['jobDescription'] === $key) echo 'selected'; ?>>
                                            <?php echo htmlspecialchars($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                    <option value="custom">Custom Description</option>
                                </select>
                            </div>
                            <div class="mb-3" id="customDescriptionContainer" style="display: none;">
                                <label for="customDescription" class="form-label">Custom Description</label>
                                <textarea class="form-control" id="customDescription" name="customDescription" rows="4" <?php echo !empty($error_message) ? 'disabled' : ''; ?>></textarea>
                            </div>
                            <div class="mb-3">
                                <label for="jobRequirements" class="form-label">Requirements *</label>
                                <div class="requirements-checkbox-group">
                                    <?php
                                    $requirements = [
                                        "Medical record", "Resume Soft Copy", "Resume Hard Copy", "Educational Certificates",
                                        "Professional Certifications", "Letters of Recommendation", "Portfolio", "Transcript of Records",
                                        "Police Clearance", "BRGY Clearance", "NBI Clearance", "Birth Certificate", 
                                        "SSS/GSIS Number", "Government ID", "Pag-IBIG", "Philhealth"
                                    ];
                                    foreach ($requirements as $index => $requirement): 
                                    ?>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="jobRequirements[]" 
                                                value="<?php echo $requirement; ?>" id="req<?php echo $index; ?>" 
                                                <?php echo !empty($error_message) ? 'disabled' : ''; ?>>
                                            <label class="form-check-label" for="req<?php echo $index; ?>"><?php echo $requirement; ?></label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <small class="text-muted">Select all required documents for this position</small>
                            </div>
                            <div class="mb-3">
                                <label for="jobBenefits" class="form-label">Benefits</label>
                                <div class="benefits-checkbox-group">
                                    <?php foreach ($benefits_options as $index => $benefit): ?>
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="jobBenefits[]" 
                                                value="<?php echo htmlspecialchars($benefit); ?>" id="benefit<?php echo $index; ?>"
                                                <?php echo !empty($error_message) ? 'disabled' : ''; ?>>
                                            <label class="form-check-label" for="benefit<?php echo $index; ?>"><?php echo htmlspecialchars($benefit); ?></label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <small class="text-muted">Select the benefits offered for this position</small>
                            </div>
                        </div>

                        <div class="form-section">
                            <h6><i class="fas fa-cog me-2"></i>Additional Settings</h6>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="experienceLevel" class="form-label">Experience Level</label>
                                    <select class="form-select" id="experienceLevel" name="experienceLevel" <?php echo !empty($error_message) ? 'disabled' : ''; ?>>
                                        <option value="">Select Level</option>
                                        <option value="intern">Intern</option>
                                        <option value="entry">Entry Level</option>
                                        <option value="mid">Mid Level</option>
                                        <option value="senior">Senior Level</option>
                                        <option value="director">Director</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="salaryRange" class="form-label">Salary Range (Monthly)</label>
                                    <select class="form-select" id="salaryRange" name="salaryRange" <?php echo !empty($error_message) ? 'disabled' : ''; ?>>
                                        <option value="">Select Range</option>
                                        <option value="below-15000">Below ₱15,000</option>
                                        <option value="15000-30000">₱15,000 - ₱30,000</option>
                                        <option value="30000-50000">₱30,000 - ₱50,000</option>
                                        <option value="50000-100000">₱50,000 - ₱100,000</option>
                                        <option value="100000+">₱100,000 and above</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="applicationDeadline" class="form-label">Application Deadline</label>
                                <input type="date" class="form-control" id="applicationDeadline" name="applicationDeadline" <?php echo !empty($error_message) ? 'disabled' : ''; ?>>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-outline-primary" name="save_draft" <?php echo !empty($error_message) ? 'disabled' : ''; ?>>Save as Draft</button>
                        <button type="submit" class="btn btn-primary" name="publish_job" <?php echo !empty($error_message) ? 'disabled' : ''; ?>>Publish Job</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Applicant Details Modal -->
    <div class="modal fade" id="applicantDetailsModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Applicant Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row mb-4">
                        <div class="col-md-2">
                            <div class="applicant-avatar" style="width: 80px; height: 80px; font-size: 2rem;">
                                <span id="applicantInitial">A</span>
                            </div>
                        </div>
                        <div class="col-md-10">
                            <h3 id="applicantName" class="mb-1">Applicant Name</h3>
                            <p id="applicantPosition" class="text-muted mb-1">Position Applied For</p>
                            <p id="applicantEmail" class="text-muted mb-0">email@example.com</p>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <strong style="color: var(--text-secondary);">Phone Number</strong>
                            <p id="applicantPhone">Not provided</p>
                        </div>
                        <div class="col-md-6">
                            <strong style="color: var(--text-secondary);">Experience</strong>
                            <p id="applicantExperience">Not provided</p>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <strong style="color: var(--text-secondary);">Address</strong>
                            <p id="applicantAddress">Not provided</p>
                        </div>
                        <div class="col-md-6">
                            <strong style="color: var(--text-secondary);">City</strong>
                            <p id="applicantCity">Not provided</p>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <strong style="color: var(--text-secondary);">Interview Date</strong>
                            <p id="applicantInterviewDate">Not scheduled</p>
                        </div>
                        <div class="col-md-6">
                            <strong style="color: var(--text-secondary);">Interview Time</strong>
                            <p id="applicantInterviewTime">Not scheduled</p>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <strong style="color: var(--text-secondary);">Willing to Relocate</strong>
                            <div id="applicantRelocate">
                                <span class="badge bg-secondary">Unknown</span>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <strong style="color: var(--text-secondary);">Requires Sponsorship</strong>
                            <div id="applicantSponsorship">
                                <span class="badge bg-secondary">Unknown</span>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <strong style="color: var(--text-secondary);">How they heard about us</strong>
                        <p id="applicantSource">Not specified</p>
                    </div>

                    <div class="mb-3">
                        <strong style="color: var(--text-secondary);">Skills & Education</strong>
                        <p id="applicantSkillsEducation">Not provided</p>
                    </div>

                    <div class="mb-3">
                        <strong style="color: var(--text-secondary);">Cover Letter</strong>
                        <p id="applicantCoverLetter">No cover letter provided.</p>
                    </div>

                    <div class="mb-3">
                        <strong style="color: var(--text-secondary);">Resume</strong>
                        <div>
                            <a href="#" id="applicantResume" style="color: var(--accent);" target="_blank">
                                <i class="fas fa-file-pdf me-2"></i>View Resume
                            </a>
                        </div>
                    </div>

                    <div class="row mb-3">
                        <div class="col-md-6">
                            <strong style="color: var(--text-secondary);">Applied On</strong>
                            <p id="applicantAppliedDate">Unknown</p>
                        </div>
                        <div class="col-md-6">
                            <strong style="color: var(--text-secondary);">Current Status</strong>
                            <div id="applicantStatus"><span class="badge bg-warning">Pending</span></div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <strong style="color: var(--text-secondary);">Admin Notes</strong>
                        <p id="applicantAdminNotes">No notes available.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-outline-success accept-applicant-modal-btn">
                        <i class="fas fa-check me-2"></i>Accept
                    </button>
                    <button type="button" class="btn btn-outline-danger decline-applicant-modal-btn">
                        <i class="fas fa-times me-2"></i>Decline
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const toastEl = document.getElementById('liveToast');
            const toast = new bootstrap.Toast(toastEl);

            const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            const tooltipList = tooltipTriggerList.map(function(tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });

            const applicantDetailsModal = new bootstrap.Modal(document.getElementById('applicantDetailsModal'));
            let currentApplicantId = null;

            // Job Description Selection Handler
            const jobDescriptionSelect = document.getElementById('jobDescription');
            const customDescriptionContainer = document.getElementById('customDescriptionContainer');
            const customDescriptionTextarea = document.getElementById('customDescription');

            if (jobDescriptionSelect) {
                jobDescriptionSelect.addEventListener('change', function() {
                    if (this.value === 'custom') {
                        customDescriptionContainer.style.display = 'block';
                        if (customDescriptionTextarea) customDescriptionTextarea.required = true;
                    } else {
                        customDescriptionContainer.style.display = 'none';
                        if (customDescriptionTextarea) customDescriptionTextarea.required = false;
                    }
                });
            }

            // Form submission handler for custom description
            const jobForm = document.querySelector('form');
            if (jobForm) {
                jobForm.addEventListener('submit', function(e) {
                    const jobDescriptionSelect = document.getElementById('jobDescription');
                    const customDescriptionTextarea = document.getElementById('customDescription');

                    if (jobDescriptionSelect && jobDescriptionSelect.value === 'custom' && customDescriptionTextarea) {
                        // Use the custom description
                        jobDescriptionSelect.value = customDescriptionTextarea.value;
                    }
                });
            }

            function showToast(message, type = 'success') {
                const toastHeader = toastEl.querySelector('.toast-header');
                const toastBody = toastEl.querySelector('.toast-body');

                let iconClass = 'fas fa-check-circle text-success';
                if (type === 'error') iconClass = 'fas fa-exclamation-circle text-danger';
                if (type === 'warning') iconClass = 'fas fa-exclamation-triangle text-warning';

                toastHeader.innerHTML = `
                    <i class="${iconClass} me-2"></i>
                    <strong class="me-auto">System Notification</strong>
                    <button type="button" class="btn-close" data-bs-dismiss="toast"></button>
                `;

                toastBody.textContent = message;
                toast.show();
            }

            function getApplicantDetails(applicationId) {
                const formData = new FormData();
                formData.append('get_applicant_details', true);
                formData.append('application_id', applicationId);

                fetch('', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.error) {
                            showToast(data.error, 'error');
                            return;
                        }

                        currentApplicantId = applicationId;

                        document.getElementById('applicantInitial').textContent = data.full_name ? data.full_name.charAt(0) : 'A';
                        document.getElementById('applicantName').textContent = data.full_name || 'Not provided';
                        document.getElementById('applicantPosition').textContent = data.position || 'Not provided';
                        document.getElementById('applicantEmail').textContent = data.email || 'Not provided';
                        document.getElementById('applicantPhone').textContent = data.phone || 'Not provided';
                        document.getElementById('applicantExperience').textContent = data.experience ? data.experience + ' years' : 'Not provided';
                        document.getElementById('applicantAddress').textContent = data.address || 'Not provided';
                        document.getElementById('applicantCity').textContent = data.city || 'Not provided';
                        document.getElementById('applicantInterviewDate').textContent = data.interview_date || 'Not scheduled';
                        document.getElementById('applicantInterviewTime').textContent = data.interview_time || 'Not scheduled';

                        const relocateBadge = document.getElementById('applicantRelocate');
                        const sponsorshipBadge = document.getElementById('applicantSponsorship');

                        if (data.willing_to_relocate !== null) {
                            relocateBadge.innerHTML = `<span class="badge ${data.willing_to_relocate == 1 ? 'bg-success' : 'bg-danger'}">${data.willing_to_relocate == 1 ? 'Yes' : 'No'}</span>`;
                        }

                        if (data.requires_sponsorship !== null) {
                            sponsorshipBadge.innerHTML = `<span class="badge ${data.requires_sponsorship == 1 ? 'bg-success' : 'bg-danger'}">${data.requires_sponsorship == 1 ? 'Yes' : 'No'}</span>`;
                        }

                        document.getElementById('applicantSource').textContent = data.heard_about_us || 'Not specified';
                        document.getElementById('applicantSkillsEducation').textContent = data.skills || 'Not provided';
                        document.getElementById('applicantCoverLetter').textContent = data.cover_letter || 'No cover letter provided.';

                        const resumeLink = document.getElementById('applicantResume');
                        if (data.resume_path) {
                            resumeLink.href = data.resume_path;
                            resumeLink.style.display = 'block';
                        } else {
                            resumeLink.style.display = 'none';
                        }

                        const statusElement = document.getElementById('applicantStatus');
                        let statusClass = 'bg-warning';
                        if (data.application_status === 'Accepted') {
                            statusClass = 'bg-success';
                        } else if (data.application_status === 'Declined') {
                            statusClass = 'bg-danger';
                        }
                        statusElement.innerHTML = `<span class="badge ${statusClass}">${data.application_status || 'Pending'}</span>`;

                        if (data.submitted_at) {
                            const appliedDate = new Date(data.submitted_at);
                            document.getElementById('applicantAppliedDate').textContent = appliedDate.toLocaleDateString('en-US', {
                                year: 'numeric',
                                month: 'long',
                                day: 'numeric'
                            });
                        }

                        document.getElementById('applicantAdminNotes').textContent = data.admin_notes || 'No notes available.';

                        applicantDetailsModal.show();
                    })
                    .catch(error => {
                        showToast('Error fetching applicant details: ' + error, 'error');
                    });
            }

            function updateApplicantStatus(applicationId, status) {
                const formData = new FormData();
                formData.append('update_applicant_status', true);
                formData.append('application_id', applicationId);
                formData.append('status', status);

                fetch('', {
                        method: 'POST',
                        body: formData
                    })
                    .then(response => response.text())
                    .then(data => {
                        if (data.trim() === 'success') {
                            showToast('Applicant status updated successfully', 'success');

                            const row = document.querySelector(`tr[data-application-id="${applicationId}"]`);
                            if (row) {
                                const badge = row.querySelector('.applicant-status-badge');
                                badge.textContent = status;

                                if (status === 'Accepted') {
                                    badge.className = 'badge applicant-status-badge bg-success';
                                } else if (status === 'Declined') {
                                    badge.className = 'badge applicant-status-badge bg-danger';
                                }
                            }
                        } else {
                            showToast('Error updating applicant status: ' + data, 'error');
                        }
                    })
                    .catch(error => {
                        showToast('Error: ' + error, 'error');
                    });
            }

            function deleteApplicant(applicationId) {
                if (confirm('Are you sure you want to delete this applicant?')) {
                    const formData = new FormData();
                    formData.append('delete_applicant', true);
                    formData.append('application_id', applicationId);

                    fetch('', {
                            method: 'POST',
                            body: formData
                        })
                        .then(response => response.text())
                        .then(data => {
                            if (data.trim() === 'success') {
                                showToast('Applicant deleted successfully', 'success');

                                const row = document.querySelector(`tr[data-application-id="${applicationId}"]`);
                                if (row) {
                                    row.remove();
                                }
                            } else {
                                showToast('Error deleting applicant: ' + data, 'error');
                            }
                        })
                        .catch(error => {
                            showToast('Error: ' + error, 'error');
                        });
                }
            }

            // Event listeners
            document.querySelectorAll('.accept-applicant-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const applicationId = this.closest('tr').getAttribute('data-application-id');
                    updateApplicantStatus(applicationId, 'Accepted');
                });
            });

            document.querySelectorAll('.decline-applicant-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const applicationId = this.closest('tr').getAttribute('data-application-id');
                    updateApplicantStatus(applicationId, 'Declined');
                });
            });

            document.querySelectorAll('.delete-applicant-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const applicationId = this.closest('tr').getAttribute('data-application-id');
                    deleteApplicant(applicationId);
                });
            });

            document.querySelectorAll('.view-applicant-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const applicationId = this.closest('tr').getAttribute('data-application-id');
                    getApplicantDetails(applicationId);
                });
            });

            const acceptModalBtn = document.querySelector('.accept-applicant-modal-btn');
            const declineModalBtn = document.querySelector('.decline-applicant-modal-btn');
            
            if (acceptModalBtn) {
                acceptModalBtn.addEventListener('click', function() {
                    if (currentApplicantId) {
                        updateApplicantStatus(currentApplicantId, 'Accepted');
                        applicantDetailsModal.hide();
                    }
                });
            }
            
            if (declineModalBtn) {
                declineModalBtn.addEventListener('click', function() {
                    if (currentApplicantId) {
                        updateApplicantStatus(currentApplicantId, 'Declined');
                        applicantDetailsModal.hide();
                    }
                });
            }

            // Filter job postings
            document.querySelectorAll('[data-status]').forEach(button => {
                button.addEventListener('click', function() {
                    const status = this.getAttribute('data-status');

                    document.querySelectorAll('[data-status]').forEach(btn => {
                        btn.classList.remove('active');
                    });
                    this.classList.add('active');

                    document.querySelectorAll('.job-card').forEach(card => {
                        const parent = card.parentElement;
                        if (status === 'all') {
                            parent.style.display = 'block';
                        } else {
                            const cardStatus = card.querySelector('.badge').textContent.toLowerCase();
                            parent.style.display = cardStatus === status ? 'block' : 'none';
                        }
                    });
                });
            });

            // Welcome notification
            setTimeout(() => {
                const hasDatabaseError = <?php echo !empty($error_message) ? 'true' : 'false'; ?>;
                if (!hasDatabaseError) {
                    showToast('Dashboard loaded successfully. You have <?php echo count($recent_applications); ?> applications to review.', 'success');
                } else {
                    showToast('Dashboard loaded with database connection issues. Please check MySQL service.', 'error');
                }
            }, 1000);
        });
    </script>
</body>

</html>