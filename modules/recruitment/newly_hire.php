<?php
// Start session at the very beginning
session_start();

// Database configuration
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

// Initialize variables
$applicant_id = $department = $status = $date_hired = "";
$success_message = "";
$error_message = "";

// Load applicants (id, full_name, position) from rao_applications
$applicants = [];
$app_q = $conn->query("SELECT id, full_name, position FROM rao_applications WHERE full_name IS NOT NULL AND full_name <> '' ORDER BY full_name");
if ($app_q && $app_q->num_rows > 0) {
    while ($r = $app_q->fetch_assoc()) {
        $applicants[] = $r;
    }
    $app_q->free_result();
}

// Process form submission
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Get form data and sanitize
    $applicant_id = isset($_POST['applicant_id']) ? trim($_POST['applicant_id']) : '';
    $department = isset($_POST['department']) ? trim($_POST['department']) : '';
    $status = isset($_POST['status']) ? trim($_POST['status']) : '';
    $date_hired = isset($_POST['date_hired']) ? trim($_POST['date_hired']) : '';
    
    // Debug: Check what values are being received
    error_log("Form Data - applicant_id: '$applicant_id', department: '$department', status: '$status', date_hired: '$date_hired'");
    
    // Validate required fields - check for empty string or '0'
    if (empty($applicant_id) || $applicant_id === '0' || empty($department) || empty($status) || empty($date_hired)) {
        $error_message = "All fields are required! Please select a valid applicant.";
        error_log("Validation failed - applicant_id: '$applicant_id', department: '$department', status: '$status', date_hired: '$date_hired'");
    } else {
        // Convert applicant_id to integer for database query
        $applicant_id_int = intval($applicant_id);
        
        if ($applicant_id_int <= 0) {
            $error_message = "Invalid applicant selected. Please try again.";
            error_log("Invalid applicant_id after conversion: $applicant_id_int");
        } else {
            // Get applicant details directly from database to ensure accuracy
            $stmt = $conn->prepare("SELECT full_name, position FROM rao_applications WHERE id = ?");
            if ($stmt) {
                $stmt->bind_param("i", $applicant_id_int);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $applicant_details = $result->fetch_assoc();
                    $full_name = $applicant_details['full_name'];
                    $position = $applicant_details['position'];
                    
                    // Improved name parsing logic
                    $name_parts = array_filter(explode(' ', trim($full_name)));
                    
                    if (count($name_parts) >= 2) {
                        $last_name = array_pop($name_parts);
                        $first_name = array_shift($name_parts);
                        $middle = implode(' ', $name_parts);
                    } else {
                        // Fallback for single name
                        $first_name = $full_name;
                        $last_name = "";
                        $middle = "";
                    }
                    
                    // Map department values to match ENUM in database
                    $department_map = [
                        'Faculty' => 'FACULTY',
                        'Staff' => 'HR/STAFF', 
                        'Liabilities' => 'LIABILITIES'
                    ];
                    
                    $db_department = $department_map[$department] ?? $department;
                    
                    // Debug the values before insertion
                    error_log("Inserting - first_name: $first_name, last_name: $last_name, middle: $middle, position: $position, department: $db_department, status: $status, date_hired: $date_hired");
                    
                    // Prepare and bind - let MySQL handle auto-increment
                    $insert_stmt = $conn->prepare("INSERT INTO em_employee (last_name, first_name, middle, position, department, status, date_hired) VALUES (?, ?, ?, ?, ?, ?, ?)");
                    if ($insert_stmt) {
                        $insert_stmt->bind_param("sssssss", $last_name, $first_name, $middle, $position, $db_department, $status, $date_hired);
                        
                        // Execute the statement
                        if ($insert_stmt->execute()) {
                            $new_employee_id = $insert_stmt->insert_id;
                            
                            // Store success message in session
                            $_SESSION['success_message'] = "New employee added successfully! Employee ID: " . $new_employee_id;
                            
                            // Redirect to prevent form resubmission
                            header("Location: " . $_SERVER['PHP_SELF']);
                            exit();
                        } else {
                            $error_message = "Database Error: " . $insert_stmt->error;
                            error_log("Insert Error: " . $insert_stmt->error);
                        }
                        
                        $insert_stmt->close();
                    } else {
                        $error_message = "Prepare failed: " . $conn->error;
                        error_log("Prepare Error: " . $conn->error);
                    }
                } else {
                    $error_message = "Error: Applicant not found in database!";
                    error_log("Applicant ID $applicant_id_int not found");
                }
                $stmt->close();
            } else {
                $error_message = "Database preparation failed: " . $conn->error;
            }
        }
    }
}

// Check for success message in session
if (isset($_SESSION['success_message'])) {
    $success_message = $_SESSION['success_message'];
    unset($_SESSION['success_message']); // Clear the message after displaying
}

// Fetch existing employees
$employees_result = $conn->query("SELECT * FROM em_employee ORDER BY date_hired DESC");

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Newly Hired - HR Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --bg-primary: #0f0f23;
            --bg-secondary: #1a1a2e;
            --bg-tertiary: #16213e;
            --bg-card: #252545;
            --bg-hover: #2a2a5a;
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
            --shadow-hover: rgba(0, 217, 255, 0.2);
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
            line-height: 1.6;
        }

        .navbar {
            background-color: var(--bg-secondary);
            padding: 18px 25px;
            box-shadow: 0 4px 12px var(--shadow);
            border-bottom: 1px solid var(--border);
            position: sticky;
            top: 0;
            z-index: 100;
        }

        .navbar-brand {
            color: var(--text-primary);
            font-weight: 700;
            font-size: 1.4rem;
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            transition: color 0.3s ease;
        }

        .navbar-brand:hover {
            color: var(--accent);
        }

        .main-content {
            padding: 35px;
            max-width: 1400px;
            margin: 0 auto;
        }

        .page-header {
            margin-bottom: 40px;
        }

        .page-header h2 {
            color: var(--text-primary);
            font-weight: 600;
            font-size: 2rem;
            margin-bottom: 5px;
        }

        .page-header p {
            color: var(--text-muted);
            font-size: 1.1rem;
        }

        .back-button {
            background: var(--bg-tertiary);
            color: var(--text-primary);
            border: 1px solid var(--border);
            padding: 10px 18px;
            border-radius: 8px;
            text-decoration: none;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            margin-bottom: 25px;
            cursor: pointer;
        }

        .back-button:hover {
            background: var(--bg-card);
            border-color: var(--accent);
            color: var(--text-primary);
            transform: translateX(-3px);
            box-shadow: 0 4px 12px var(--shadow-hover);
        }

        .alert {
            border: none;
            border-radius: 10px;
            padding: 15px 20px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
            backdrop-filter: blur(10px);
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

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 35px;
        }

        .stats-card {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 12px var(--shadow);
            transition: all 0.3s ease;
            border: 1px solid var(--border);
            position: relative;
            overflow: hidden;
        }

        .stats-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--accent), transparent);
        }

        .stats-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px var(--shadow-hover);
            border-color: var(--accent);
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
            background: rgba(0, 217, 255, 0.15);
            color: var(--accent);
            transition: transform 0.3s ease;
        }

        .stats-card:hover .stats-icon {
            transform: scale(1.1);
        }

        .stats-value {
            font-size: 2.2rem;
            font-weight: bold;
            color: var(--text-primary);
            margin-bottom: 5px;
            line-height: 1;
        }

        .stats-label {
            font-size: 0.9rem;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
            box-shadow: 0 4px 12px var(--shadow);
            margin-bottom: 25px;
            transition: all 0.3s ease;
        }

        .card:hover {
            box-shadow: 0 6px 20px var(--shadow-hover);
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
            font-size: 1.2rem;
        }

        .card-body {
            padding: 25px;
        }

        .btn {
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 500;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            cursor: pointer;
            text-decoration: none;
            font-size: 0.9rem;
            line-height: 1;
        }

        .btn-primary {
            background: var(--accent);
            color: #000;
        }

        .btn-primary:hover {
            background: var(--accent-hover);
            transform: translateY(-2px);
            color: #000;
            box-shadow: 0 4px 12px var(--shadow-hover);
        }

        .btn-sm {
            padding: 8px 16px;
            font-size: 0.85rem;
        }

        .btn-outline-light {
            border: 1px solid var(--border);
            color: var(--text-secondary);
            background: transparent;
        }

        .btn-outline-light:hover {
            background: var(--bg-tertiary);
            border-color: var(--accent);
            color: var(--text-primary);
            transform: translateY(-2px);
        }

        .form-label {
            color: var(--text-secondary);
            font-weight: 500;
            margin-bottom: 8px;
            display: block;
        }

        .form-control, .form-select {
            background: var(--bg-tertiary);
            border: 1px solid var(--border);
            color: var(--text-primary);
            padding: 12px 16px;
            border-radius: 8px;
            width: 100%;
            transition: all 0.3s ease;
            font-size: 0.95rem;
        }

        .form-control:focus, .form-select:focus {
            background: var(--bg-tertiary);
            border-color: var(--accent);
            color: var(--text-primary);
            box-shadow: 0 0 0 3px rgba(0, 217, 255, 0.1);
            outline: none;
        }

        .form-select {
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2300d9ff' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
            padding-right: 40px;
            appearance: none;
        }

        .form-select option {
            background: var(--bg-tertiary);
            color: var(--text-primary);
        }

        .table-responsive {
            overflow-x: auto;
            border-radius: 10px;
            margin: 0 -5px;
            padding: 0 5px;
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
            padding: 16px 20px;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.85rem;
            letter-spacing: 0.5px;
            position: sticky;
            top: 0;
        }

        .table tbody td {
            padding: 16px 20px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
            background: var(--bg-card);
            transition: all 0.3s ease;
            color: var(--text-primary);
        }

        .table tbody tr {
            transition: all 0.3s ease;
        }

        .table tbody tr:hover {
            background: var(--bg-hover);
        }

        .table tbody tr:hover td {
            background: var(--bg-hover);
            color: var(--text-primary);
            transform: scale(1.02);
        }

        .badge {
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .bg-success {
            background: rgba(0, 255, 136, 0.2) !important;
            color: var(--success) !important;
            border: 1px solid rgba(0, 255, 136, 0.3);
        }

        .bg-warning {
            background: rgba(255, 165, 2, 0.2) !important;
            color: var(--warning) !important;
            border: 1px solid rgba(255, 165, 2, 0.3);
        }

        .bg-secondary {
            background: rgba(184, 184, 212, 0.2) !important;
            color: var(--text-secondary) !important;
            border: 1px solid rgba(184, 184, 212, 0.3);
        }

        .text-muted {
            color: var(--text-muted) !important;
        }

        .form-text {
            color: var(--text-muted) !important;
            font-size: 0.85rem;
        }

        .id-badge {
            background: var(--bg-tertiary);
            padding: 6px 12px;
            border-radius: 6px;
            font-family: monospace;
            font-size: 0.85rem;
            color: var(--accent);
            border: 1px solid var(--border);
        }

        .applicant-info {
            background: var(--bg-tertiary);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 20px;
            margin-top: 15px;
            transition: all 0.3s ease;
        }

        .applicant-info.hidden {
            display: none;
        }

        .applicant-info:hover {
            border-color: var(--accent);
            box-shadow: 0 4px 12px var(--shadow-hover);
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .action-buttons .btn {
            white-space: nowrap;
        }

        @media (max-width: 768px) {
            .main-content {
                padding: 20px 15px;
            }

            .stats-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }

            .stats-card {
                padding: 20px;
            }

            .stats-value {
                font-size: 1.8rem;
            }

            .card-header {
                flex-direction: column;
                align-items: flex-start;
                padding: 15px 20px;
            }

            .card-body {
                padding: 20px;
            }

            .table-responsive {
                margin: 0 -10px;
                padding: 0 10px;
            }

            .table thead th,
            .table tbody td {
                padding: 12px 15px;
                font-size: 0.9rem;
            }

            .action-buttons {
                flex-direction: column;
                width: 100%;
            }

            .action-buttons .btn {
                width: 100%;
                justify-content: center;
            }

            .page-header h2 {
                font-size: 1.6rem;
            }

            .navbar {
                padding: 15px 20px;
            }
        }
    </style>
</head>
<body>
    <nav class="navbar">
        <div class="navbar-brand">
            <i class="fas fa-user-tie"></i> Newly Hired Management
        </div>
    </nav>

    <div class="main-content">
        <a href="dashboard.php" class="back-button">
            <i class="fas fa-arrow-left"></i> Back to Home
        </a>

        <div class="page-header">
            <h2><i class="fas fa-user-tie me-2"></i>Newly Hired</h2>
            <p>Track and manage newly hired faculty and staff</p>
        </div>

        <!-- Display success/error messages -->
        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_message); ?>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error_message); ?>
            </div>
        <?php endif; ?>

        <?php
        // Calculate statistics
        $total_employees = 0;
        $faculty_count = 0;
        $staff_count = 0;
        $liabilities_count = 0;
        
        if ($employees_result && $employees_result->num_rows > 0) {
            $total_employees = $employees_result->num_rows;
            // Reset pointer to beginning for counting
            $employees_result->data_seek(0);
            
            while($row = $employees_result->fetch_assoc()) {
                if ($row['department'] == 'FACULTY') {
                    $faculty_count++;
                } else if ($row['department'] == 'HR/STAFF') {
                    $staff_count++;
                } else if ($row['department'] == 'LIABILITIES') {
                    $liabilities_count++;
                }
            }
            // Reset pointer again for displaying later
            $employees_result->data_seek(0);
        }
        ?>

        <div class="stats-grid">
            <div class="stats-card">
                <div class="stats-card-header">
                    <div>
                        <div class="stats-value"><?php echo $total_employees; ?></div>
                        <div class="stats-label">Total New Hires</div>
                    </div>
                    <div class="stats-icon"><i class="fas fa-users"></i></div>
                </div>
            </div>
            <div class="stats-card">
                <div class="stats-card-header">
                    <div>
                        <div class="stats-value"><?php echo $faculty_count; ?></div>
                        <div class="stats-label">Faculty Members</div>
                    </div>
                    <div class="stats-icon"><i class="fas fa-chalkboard-user"></i></div>
                </div>
            </div>
            <div class="stats-card">
                <div class="stats-card-header">
                    <div>
                        <div class="stats-value"><?php echo $staff_count; ?></div>
                        <div class="stats-label">Staff Members</div>
                    </div>
                    <div class="stats-icon"><i class="fas fa-briefcase"></i></div>
                </div>
            </div>
            <div class="stats-card">
                <div class="stats-card-header">
                    <div>
                        <div class="stats-value"><?php echo $liabilities_count; ?></div>
                        <div class="stats-label">Liabilities</div>
                    </div>
                    <div class="stats-icon"><i class="fas fa-file-invoice-dollar"></i></div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <h4><i class="fas fa-plus-circle me-2"></i>Add New Hire</h4>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER["PHP_SELF"]); ?>" id="employeeForm">
                            <div class="mb-3">
                                <label class="form-label">Select Applicant *</label>
                                <select class="form-select" id="applicant_select" name="applicant_id" required>
                                    <option value="">-- Choose applicant --</option>
                                    <?php foreach ($applicants as $a): ?>
                                        <?php
                                            $display = $a['full_name'];
                                            if (!empty($a['position'])) $display .= ' — ' . $a['position'];
                                        ?>
                                        <option value="<?php echo htmlspecialchars($a['id'], ENT_QUOTES, 'UTF-8'); ?>" 
                                                data-fullname="<?php echo htmlspecialchars($a['full_name'], ENT_QUOTES, 'UTF-8'); ?>"
                                                data-position="<?php echo htmlspecialchars($a['position'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($display, ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">Employee ID will be auto-generated</div>
                            </div>

                            <div id="applicant_info" class="applicant-info hidden">
                                <h6>Applicant Information:</h6>
                                <div><strong>Name:</strong> <span id="info_name"></span></div>
                                <div><strong>Position:</strong> <span id="info_position"></span></div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Department *</label>
                                <select class="form-select" name="department" id="department" required>
                                    <option value="">Select Department</option>
                                    <option value="Faculty">Faculty</option>
                                    <option value="Staff">Staff</option>
                                    <option value="Liabilities">Liabilities</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Status *</label>
                                <select class="form-select" name="status" id="status" required>
                                    <option value="">Select Status</option>
                                    <option value="Full-time">Full-Time</option>
                                    <option value="Part-time">Part-Time</option>
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Date Hired *</label>
                                <input type="date" class="form-control" name="date_hired" id="date_hired" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>

                            <button type="submit" class="btn btn-primary w-100">
                                <i class="fas fa-save"></i> Add New Hire
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <h4><i class="fas fa-list me-2"></i>Recent New Hires</h4>
                        <div>
                            <button class="btn btn-sm btn-outline-light" onclick="refreshTable()">
                                <i class="fas fa-sync-alt me-1"></i>Refresh
                            </button>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Name</th>
                                        <th>Position</th>
                                        <th>Department</th>
                                        <th>Date Hired</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if ($employees_result && $employees_result->num_rows > 0): ?>
                                        <?php while($row = $employees_result->fetch_assoc()): ?>
                                            <tr>
                                                <td><span class="id-badge"><?php echo $row['employee_id']; ?></span></td>
                                                <td><?php echo htmlspecialchars($row['last_name'] . ', ' . $row['first_name'] . ($row['middle'] ? ' ' . $row['middle'] : '')); ?></td>
                                                <td><?php echo htmlspecialchars($row['position']); ?></td>
                                                <td>
                                                    <span class="badge 
                                                        <?php 
                                                        if ($row['department'] == 'FACULTY') echo 'bg-success';
                                                        elseif ($row['department'] == 'HR/STAFF') echo 'bg-warning';
                                                        else echo 'bg-secondary';
                                                        ?>
                                                    ">
                                                        <?php echo str_replace('_', ' ', $row['department']); ?>
                                                    </span>
                                                </td>
                                                <td><?php echo date('M j, Y', strtotime($row['date_hired'])); ?></td>
                                                <td>
                                                    <span class="badge <?php echo ($row['status'] == 'Full-time') ? 'bg-success' : 'bg-warning'; ?>">
                                                        <?php echo $row['status']; ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <div class="action-buttons">
                                                        <button class="btn btn-sm btn-outline-light" title="Edit">
                                                            <i class="fas fa-edit"></i>
                                                        </button>
                                                        <button class="btn btn-sm btn-outline-light" title="Delete" onclick="confirmDelete(<?php echo $row['employee_id']; ?>)">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">
                                                <i class="fas fa-users fa-2x mb-3"></i><br>
                                                No employees found. Add your first new hire using the form.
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0-alpha1/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const applicantSelect = document.getElementById('applicant_select');
        const applicantInfo = document.getElementById('applicant_info');
        const infoName = document.getElementById('info_name');
        const infoPosition = document.getElementById('info_position');
        const employeeForm = document.getElementById('employeeForm');

        // Prevent form resubmission on page refresh
        if (window.history.replaceState) {
            window.history.replaceState(null, null, window.location.href);
        }

        if (applicantSelect) {
            applicantSelect.addEventListener('change', function() {
                const selectedOption = this.options[this.selectedIndex];
                
                console.log('Selected value:', this.value); // Debug log
                
                if (!this.value || this.value === '' || this.value === '0') {
                    applicantInfo.classList.add('hidden');
                    return;
                }

                // Use data attributes for more reliable data
                const fullName = selectedOption.getAttribute('data-fullname') || '';
                const position = selectedOption.getAttribute('data-position') || '';

                console.log('Full name:', fullName, 'Position:', position); // Debug log

                // Show applicant information
                infoName.textContent = fullName;
                infoPosition.textContent = position;
                applicantInfo.classList.remove('hidden');
            });
        }

        // Enhanced form validation
        if (employeeForm) {
            employeeForm.addEventListener('submit', function(e) {
                const applicantId = document.getElementById('applicant_select').value;
                const department = document.getElementById('department').value;
                const status = document.getElementById('status').value;
                const dateHired = document.getElementById('date_hired').value;
                
                console.log('Form submit - Applicant ID:', applicantId); // Debug log
                
                if (!applicantId || applicantId === '' || applicantId === '0') {
                    e.preventDefault();
                    alert('Please select a valid applicant from the dropdown.');
                    return false;
                }
                
                if (!department || department === '') {
                    e.preventDefault();
                    alert('Please select a department.');
                    return false;
                }
                
                if (!status || status === '') {
                    e.preventDefault();
                    alert('Please select a status.');
                    return false;
                }
                
                if (!dateHired || dateHired === '') {
                    e.preventDefault();
                    alert('Please select a date hired.');
                    return false;
                }
                
                // All validation passed
                console.log('Form validation passed, submitting...'); // Debug log
                return true;
            });
        }

        function refreshTable() {
            location.reload();
        }

        function confirmDelete(employeeId) {
            if (confirm('Are you sure you want to delete this employee? This action cannot be undone.')) {
                // Here you would typically make an AJAX call or form submission to delete the employee
                alert('Delete functionality for employee ID: ' + employeeId + ' would be implemented here.');
                // Example: window.location.href = 'delete_employee.php?id=' + employeeId;
            }
        }

        // Auto-hide success message after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const successAlert = document.querySelector('.alert-success');
            if (successAlert) {
                setTimeout(() => {
                    successAlert.style.opacity = '0';
                    setTimeout(() => {
                        successAlert.remove();
                    }, 300);
                }, 5000);
            }
        });
    </script>
</body>
</html>