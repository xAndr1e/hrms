<?php
// Database connection
include 'db.php';
$connection = $conn;
session_start();
$employee_id = $_SESSION['employee_id'] ?? null;
$username = $_SESSION['username'] ?? 'User';


// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'submit_overtime') {
    $employee_id = $_POST['employee_id'];
    $date = $_POST['date'];
    $department = $_POST['department'];
    $start_time = $_POST['start_time'];
    $end_time = $_POST['end_time'];   
    $hours = $_POST['hours'];
    $reason = $_POST['reason'];
    
    // Get employee name for database insertion
    $sql_emp_name = "SELECT first_name, last_name FROM em_employee WHERE employee_id = ?";
    $stmt_emp = $connection->prepare($sql_emp_name);
    $stmt_emp->bind_param("i", $employee_id);
    $stmt_emp->execute();
    $result_emp = $stmt_emp->get_result();
    $employee_data = $result_emp->fetch_assoc();
    $employee_name = $employee_data['first_name'] . ' ' . $employee_data['last_name'];
    $stmt_emp->close();
    
    // Insert overtime request into database
    $sql_insert = "INSERT INTO taam_overtime_requests 
                   (employee_id, employee_name, overtime_date, department, start_time, end_time, 
                    total_hours, reason, status, created_at)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', NOW())";
    
    $stmt = $connection->prepare($sql_insert);
    $stmt->bind_param("isssssds", $employee_id, $employee_name, $date, $department, 
                      $start_time, $end_time, $hours, $reason);
    
    if ($stmt->execute()) {
        $request_id = $stmt->insert_id;
        
        // ===== AUTOMATIC ATTENDANCE RECORD CREATION =====
        // Create or update attendance record for the overtime date
        
        $check_in_time = strtotime($start_time);
        $check_out_time = strtotime($end_time);
        $working_hours = round(($check_out_time - $check_in_time) / 3600, 1);
        
        // Calculate late minutes (default to 6:00 AM expected start)
        $expected_start = strtotime('06:00:00');
        $late_minutes = 0;
        
        // Get expected schedule for this day from faculty loads
        $day_of_week = date('l', strtotime($date));
        $sql_schedule = "SELECT time_start FROM em_faculty_loads WHERE employee_id = ? AND day = ? LIMIT 1";
        $stmt_schedule = $connection->prepare($sql_schedule);
        $stmt_schedule->bind_param("is", $employee_id, $day_of_week);
        $stmt_schedule->execute();
        $result_schedule = $stmt_schedule->get_result();
        
        if ($result_schedule->num_rows > 0) {
            $schedule = $result_schedule->fetch_assoc();
            $expected_start = strtotime($schedule['time_start']);
        }
        $stmt_schedule->close();
        
        if ($check_in_time > $expected_start) {
            $late_minutes = round(($check_in_time - $expected_start) / 60);
        }
        
        // Determine status
        $status = 'present';
        if ($late_minutes > 0) {
            $status = 'late';
        }
        
        // Create notes for overtime
        $attendance_notes = "OVERTIME: " . $reason;
        
        // Check if attendance record already exists
        $sql_check = "SELECT attendance_id FROM taam_attendance WHERE employee_id = ? AND attendance_date = ?";
        $stmt_check = $connection->prepare($sql_check);
        $stmt_check->bind_param("is", $employee_id, $date);
        $stmt_check->execute();
        $result_check = $stmt_check->get_result();
        
        if ($result_check->num_rows > 0) {
            // Update existing attendance record
            $sql_update = "UPDATE taam_attendance 
                          SET STATUS = ?, check_in = ?, check_out = ?, working_hours = ?, late_minutes = ?, 
                              notes = CONCAT(IFNULL(notes, ''), '\n', ?)
                          WHERE employee_id = ? AND attendance_date = ?";
            $stmt_update = $connection->prepare($sql_update);
            $stmt_update->bind_param("sssdisis", $status, $start_time, $end_time, $working_hours, 
                                    $late_minutes, $attendance_notes, $employee_id, $date);
            $stmt_update->execute();
            $stmt_update->close();
        } else {
            // Insert new attendance record
            $sql_insert_att = "INSERT INTO taam_attendance 
                              (employee_id, attendance_date, STATUS, check_in, check_out, working_hours, late_minutes, notes)
                              VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
            $stmt_insert_att = $connection->prepare($sql_insert_att);
            $stmt_insert_att->bind_param("issssdis", $employee_id, $date, $status, $start_time, 
                                        $end_time, $working_hours, $late_minutes, $attendance_notes);
            $stmt_insert_att->execute();
            $stmt_insert_att->close();
        }
        $stmt_check->close();
        
        // AUTO-UPDATE FACULTY ATTENDANCE LOGS if applicable
        if ($status === 'present' || $status === 'late') {
            // Get faculty loads for this day
            $sql_faculty_loads = "SELECT day, time_start, time_end, subject_code, room 
                                 FROM em_faculty_loads 
                                 WHERE employee_id = ? AND day = ?";
            $stmt_loads = $connection->prepare($sql_faculty_loads);
            $stmt_loads->bind_param("is", $employee_id, $day_of_week);
            $stmt_loads->execute();
            $result_loads = $stmt_loads->get_result();

            while ($class = $result_loads->fetch_assoc()) {
                $class_start_time = strtotime($class['time_start']);
                $class_end_time = strtotime($class['time_end']);

                // Check if overtime period overlaps with class time
                $class_status = 'absent';
                $class_late_minutes = 0;
                $actual_time_in = null;
                $actual_time_out = null;

                if ($check_in_time <= $class_end_time && $check_out_time >= $class_start_time) {
                    $class_status = 'present';
                    $actual_time_in = ($check_in_time <= $class_start_time) ? $class['time_start'] : $start_time;
                    $actual_time_out = ($check_out_time >= $class_end_time) ? $class['time_end'] : $end_time;

                    // Calculate late minutes for this specific class
                    if (strtotime($actual_time_in) > $class_start_time) {
                        $class_late_minutes = round((strtotime($actual_time_in) - $class_start_time) / 60);
                    }

                    if ($class_late_minutes > 0) {
                        $class_status = 'late';
                    }
                }

                // Check if log already exists for this class
                $sql_check_log = "SELECT id FROM taam_faculty_attendance_logs 
                                 WHERE employee_id = ? AND attendance_date = ? 
                                 AND class_day = ? AND class_time_start = ? AND subject_code = ?";
                $stmt_check_log = $connection->prepare($sql_check_log);
                $stmt_check_log->bind_param("issss", $employee_id, $date, $class['day'], 
                                           $class['time_start'], $class['subject_code']);
                $stmt_check_log->execute();
                $result_check_log = $stmt_check_log->get_result();

                if ($result_check_log->num_rows > 0) {
                    // Update existing log
                    $sql_update_log = "UPDATE taam_faculty_attendance_logs 
                                      SET actual_time_in = ?, actual_time_out = ?, STATUS = ?, late_minutes = ?, 
                                          notes = CONCAT(IFNULL(notes, ''), '\nOVERTIME')
                                      WHERE employee_id = ? AND attendance_date = ? 
                                      AND class_day = ? AND class_time_start = ? AND subject_code = ?";
                    $stmt_update_log = $connection->prepare($sql_update_log);
                    $stmt_update_log->bind_param(
                        "sssissssss",
                        $actual_time_in,
                        $actual_time_out,
                        $class_status,
                        $class_late_minutes,
                        $employee_id,
                        $date,
                        $class['day'],
                        $class['time_start'],
                        $class['subject_code']
                    );
                    $stmt_update_log->execute();
                    $stmt_update_log->close();
                } else {
                    // Insert new log
                    $overtime_note = "OVERTIME";
                    $sql_insert_log = "INSERT INTO taam_faculty_attendance_logs 
                                      (employee_id, attendance_date, class_day, class_time_start, class_time_end, 
                                       subject_code, room, actual_time_in, actual_time_out, STATUS, late_minutes, notes)
                                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                    $stmt_insert_log = $connection->prepare($sql_insert_log);
                    $stmt_insert_log->bind_param(
                        "isssssssssis",
                        $employee_id,
                        $date,
                        $class['day'],
                        $class['time_start'],
                        $class['time_end'],
                        $class['subject_code'],
                        $class['room'],
                        $actual_time_in,
                        $actual_time_out,
                        $class_status,
                        $class_late_minutes,
                        $overtime_note
                    );
                    $stmt_insert_log->execute();
                    $stmt_insert_log->close();
                }

                $stmt_check_log->close();
            }

            $stmt_loads->close();
        }
        
        $success_message = "Overtime request submitted successfully! Attendance record has been automatically created/updated.";
    } else {
        $error_message = "Error submitting overtime request: " . $connection->error;
    }
    $stmt->close();
}

// Get employee information if employee_id is provided
$employee_info = null;
if ($employee_id) {
    $sql_employee = "SELECT employee_id, first_name, middle, last_name, department, position 
                     FROM em_employee WHERE employee_id = ?";
    $stmt = $connection->prepare($sql_employee);
    $stmt->bind_param("i", $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $employee_info = $result->fetch_assoc();
    $stmt->close();
}

// Get all employees for dropdown
$sql_employees = "SELECT employee_id, first_name, last_name, department FROM em_employee ORDER BY first_name";
$result_employees = $connection->query($sql_employees);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TAAM - Overtime Request</title>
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
    --info: #17a2b8;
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
    line-height: 1.6;
    display: flex;
    min-height: 100vh;
}

/* Sidebar Styles */
.sidebar {
    width: 280px;
    background: var(--bg-secondary);
    padding: 20px;
    border-right: 1px solid var(--border);
    height: 100vh;
    position: fixed;
    overflow-y: auto;
}

.sidebar-header {
    text-align: center;
    margin-bottom: 30px;
    padding-bottom: 20px;
    border-bottom: 1px solid var(--border);
}

.user-avatar {
    width: 80px;
    height: 80px;
    background: var(--gradient);
    border-radius: 50%;
    margin: 0 auto 15px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 2rem;
}

.sidebar h1 {
    font-size: 1.3rem;
    margin-bottom: 5px;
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
    margin: 25px 0 15px;
}

.sidebar ul {
    list-style: none;
}

.sidebar ul li {
    margin-bottom: 8px;
}

.menu-link {
    display: flex;
    align-items: center;
    padding: 12px 15px;
    color: var(--text-secondary);
    text-decoration: none;
    border-radius: 8px;
    transition: all 0.3s ease;
}

.menu-link:hover {
    background: var(--bg-tertiary);
    color: var(--text-primary);
    transform: translateX(5px);
}

.menu-link i {
    margin-right: 10px;
    width: 20px;
    text-align: center;
}

/* Main Content Styles */
.main-content {
    flex: 1;
    margin-left: 280px;
    padding: 30px;
    background: var(--bg-primary);
}

.container {
    max-width: 1000px;
    margin: 0 auto;
}

/* Header Styles */
header {
    margin-bottom: 30px;
    text-align: center;
}

.logo {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 15px;
    margin-bottom: 10px;
}

.logo i {
    font-size: 2.5rem;
    color: var(--accent);
}

.logo h1 {
    font-size: 2.2rem;
    background: var(--gradient);
    -webkit-background-clip: text;
    -webkit-text-fill-color: transparent;
    background-clip: text;
}

.subtitle {
    color: var(--text-muted);
    font-size: 1.1rem;
}

/* Card Styles */
.request-card {
    background: var(--bg-card);
    border-radius: 15px;
    padding: 0;
    margin-bottom: 30px;
    border: 1px solid var(--border);
    box-shadow: 0 8px 25px var(--shadow);
    overflow: hidden;
}

.card-header {
    background: var(--bg-tertiary);
    padding: 20px 30px;
    border-bottom: 1px solid var(--border);
}

.card-header h2 {
    display: flex;
    align-items: center;
    gap: 10px;
    color: var(--text-primary);
    font-size: 1.4rem;
}

.card-header i {
    color: var(--accent);
}

/* Form Styles */
#overtime-form {
    padding: 30px;
}

.form-group {
    margin-bottom: 25px;
}

.form-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
}

label {
    display: block;
    margin-bottom: 8px;
    color: var(--text-secondary);
    font-weight: 500;
}

label.required::after {
    content: " *";
    color: var(--danger);
}

input, select, textarea {
    width: 100%;
    padding: 12px 15px;
    background: var(--bg-secondary);
    border: 1px solid var(--border);
    border-radius: 8px;
    color: var(--text-primary);
    font-size: 1rem;
    transition: all 0.3s ease;
}

input:focus, select:focus, textarea:focus {
    outline: none;
    border-color: var(--accent);
    box-shadow: 0 0 0 2px rgba(0, 217, 255, 0.2);
}

input:read-only {
    background: var(--bg-tertiary);
    color: var(--text-muted);
    cursor: not-allowed;
}

textarea {
    resize: vertical;
    min-height: 100px;
}

small {
    color: var(--text-muted);
    font-size: 0.85rem;
    margin-top: 5px;
    display: block;
}

/* Hours Preview */
.hours-preview {
    margin-top: 8px;
    padding: 8px 12px;
    background: var(--bg-tertiary);
    border-radius: 6px;
    text-align: center;
    border: 1px solid var(--border);
}

#hours-display {
    color: var(--accent);
    font-weight: bold;
    font-size: 1.1rem;
}

/* Button Styles */
.form-actions {
    display: flex;
    gap: 15px;
    margin-top: 30px;
    flex-wrap: wrap;
}

.btn {
    padding: 12px 25px;
    border: none;
    border-radius: 8px;
    font-size: 1rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.3s ease;
    display: flex;
    align-items: center;
    gap: 8px;
    text-decoration: none;
}

.btn-primary {
    background: var(--gradient);
    color: white;
}

.btn-primary:hover {
    transform: translateY(-2px);
    box-shadow: 0 5px 15px rgba(0, 217, 255, 0.4);
}

.btn-secondary {
    background: var(--bg-tertiary);
    color: var(--text-primary);
    border: 1px solid var(--border);
}

.btn-secondary:hover {
    background: var(--bg-secondary);
    transform: translateY(-2px);
}

/* Message Styles */
.auto-attendance-note {
    background: var(--bg-tertiary);
    border: 1px solid var(--info);
    border-radius: 10px;
    padding: 15px 20px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 12px;
    color: var(--text-secondary);
}

.auto-attendance-note i {
    color: var(--info);
    font-size: 1.2rem;
}

.success-message, .error-message {
    padding: 15px 20px;
    border-radius: 10px;
    margin-bottom: 25px;
    display: flex;
    align-items: center;
    gap: 12px;
}

.success-message {
    background: rgba(0, 255, 136, 0.1);
    border: 1px solid var(--success);
    color: var(--success);
}

.error-message {
    background: rgba(255, 71, 87, 0.1);
    border: 1px solid var(--danger);
    color: var(--danger);
}

.success-message i, .error-message i {
    font-size: 1.2rem;
}

/* Info Box */
.info-box {
    background: var(--bg-tertiary);
    border-radius: 15px;
    padding: 25px;
    border: 1px solid var(--border);
}

.info-box h3 {
    display: flex;
    align-items: center;
    gap: 10px;
    margin-bottom: 15px;
    color: var(--text-primary);
}

.info-box h3 i {
    color: var(--info);
}

.info-box ul {
    list-style: none;
    padding-left: 0;
}

.info-box li {
    padding: 8px 0;
    color: var(--text-secondary);
    position: relative;
    padding-left: 20px;
}

.info-box li::before {
    content: "•";
    color: var(--accent);
    position: absolute;
    left: 0;
    font-weight: bold;
}

.info-box strong {
    color: var(--accent);
}

/* Back Link */
.back-link {
    margin-bottom: 20px;
}

.back-link a {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    color: var(--text-secondary);
    text-decoration: none;
    transition: color 0.3s ease;
}

.back-link a:hover {
    color: var(--accent);
}

/* Responsive Design */
@media (max-width: 1024px) {
    .sidebar {
        width: 250px;
    }
    .main-content {
        margin-left: 250px;
    }
}

@media (max-width: 768px) {
    .sidebar {
        transform: translateX(-100%);
        transition: transform 0.3s ease;
        z-index: 1000;
    }
    
    .sidebar.active {
        transform: translateX(0);
    }
    
    .main-content {
        margin-left: 0;
        padding: 20px;
    }
    
    .form-row {
        grid-template-columns: 1fr;
    }
    
    .form-actions {
        flex-direction: column;
    }
    
    .btn {
        width: 100%;
        justify-content: center;
    }
}

@media (max-width: 480px) {
    .container {
        padding: 0 10px;
    }
    
    #overtime-form {
        padding: 20px;
    }
    
    .logo {
        flex-direction: column;
        gap: 10px;
    }
    
    .logo h1 {
        font-size: 1.8rem;
    }
}
</style>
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
    <div class="container">
        <div class="back-link">
           
               
            </a>
        </div>

        <header>
            <div class="logo">
                <i class="fas fa-clock"></i>
                <h1>Overtime Request</h1>
            </div>
            <p class="subtitle">Submit your overtime work request for approval</p>
        </header>

        <div class="auto-attendance-note">
            <i class="fas fa-info-circle"></i>
            <strong>Automatic Attendance Recording:</strong> When you submit an overtime request, an attendance record will be automatically created or updated in the attendance calendar.
        </div>

        <?php if (isset($success_message)): ?>
        <div class="success-message" style="display: flex;">
            <i class="fas fa-check-circle"></i>
            <span><?php echo $success_message; ?></span>
        </div>
        <?php endif; ?>

        <?php if (isset($error_message)): ?>
        <div class="error-message">
            <i class="fas fa-exclamation-circle"></i>
            <span><?php echo $error_message; ?></span>
        </div>
        <?php endif; ?>

        <div class="request-card">
            <div class="card-header">
                <h2><i class="fas fa-plus-circle"></i> New Overtime Request</h2>
            </div>

            <form id="overtime-form" method="POST">
                <input type="hidden" name="action" value="submit_overtime">
                
                <div class="form-group">
                    <label for="employee-select" class="required">Employee</label>
                    <select id="employee-select" name="employee_id" required onchange="updateEmployeeInfo()">
                        <option value="">Select Employee</option>
                        <?php 
                        $result_employees->data_seek(0);
                        while ($emp = $result_employees->fetch_assoc()): 
                        ?>
                        <option value="<?php echo $emp['employee_id']; ?>" 
                                data-dept="<?php echo htmlspecialchars($emp['department']); ?>"
                                <?php echo ($employee_info && $emp['employee_id'] == $employee_info['employee_id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']); ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="date" class="required">Date of Overtime</label>
                        <input type="date" id="date" name="date" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="department" class="required">Department</label>
                        <input type="text" id="department" name="department" 
                               placeholder="Auto-filled from selection" 
                               value="<?php echo $employee_info ? htmlspecialchars($employee_info['department']) : ''; ?>" 
                               readonly required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="start-time" class="required">Start Time</label>
                        <input type="time" id="start-time" name="start_time" value="17:00" required>
                    </div>
                    <div class="form-group">
                        <label for="end-time" class="required">End Time</label>
                        <input type="time" id="end-time" name="end_time" value="19:00" required>
                    </div>
                    <div class="form-group">
                        <label for="hours" class="required">Total Hours</label>
                        <input type="number" id="hours" name="hours" min="0.5" step="0.5" placeholder="0.0" required readonly>
                        <div class="hours-preview">
                            <span id="hours-display">2.0</span> hours
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="reason" class="required">Reason for Overtime</label>
                    <textarea id="reason" name="reason" rows="3" placeholder="Please provide a detailed reason for the overtime work..." required></textarea>
                    <small>Explain why overtime was necessary and what was accomplished.</small>
                </div>
                
                <div class="success-message" id="success-message">
                    <i class="fas fa-check-circle"></i>
                    <span>Your overtime request has been submitted successfully!</span>
                </div>
                
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-paper-plane"></i> Submit Request & Create Attendance
                    </button>
                    <button type="reset" class="btn btn-secondary">
                        <i class="fas fa-redo"></i> Clear Form
                    </button>
                </div>
            </form>
        </div>

        <div class="info-box">
            <h3><i class="fas fa-info-circle"></i> Overtime Policy</h3>
            <ul>
                <li>Overtime must be pre-approved by your supervisor whenever possible</li>
                <li>Overtime requests should be submitted within 3 days of the overtime work</li>
                <li>Weekend overtime rates are 1.5x the regular hourly rate</li>
                <li>Holiday overtime rates are 2x the regular hourly rate</li>
                <li>Meal breaks of 30 minutes are automatically deducted for overtime over 3 hours</li>
                <li><strong>Attendance records are automatically created when overtime is submitted</strong></li>
            </ul>
        </div>
    </div>
  </div>

    <script>
        function updateEmployeeInfo() {
            const select = document.getElementById('employee-select');
            const selectedOption = select.options[select.selectedIndex];
            
            if (selectedOption.value) {
                document.getElementById('department').value = selectedOption.getAttribute('data-dept');
            } else {
                document.getElementById('department').value = '';
            }
        }

        function calculateHours() {
            const startTime = document.getElementById('start-time');
            const endTime = document.getElementById('end-time');
            const hoursInput = document.getElementById('hours');
            const hoursDisplay = document.getElementById('hours-display');
            
            if (startTime.value && endTime.value) {
                const start = new Date(`2000-01-01T${startTime.value}`);
                const end = new Date(`2000-01-01T${endTime.value}`);
                
                if (end < start) {
                    end.setDate(end.getDate() + 1);
                }
                
                const diffMs = end - start;
                const diffHrs = diffMs / (1000 * 60 * 60);
                
                let finalHours = diffHrs;
                if (diffHrs > 3) {
                    finalHours = diffHrs - 0.5;
                }
                
                finalHours = Math.round(finalHours * 2) / 2;
                
                hoursInput.value = finalHours.toFixed(1);
                hoursDisplay.textContent = finalHours.toFixed(1);
            }
        }
        
        document.getElementById('start-time').addEventListener('change', calculateHours);
        document.getElementById('end-time').addEventListener('change', calculateHours);
        
        document.getElementById('overtime-form').addEventListener('submit', function(e) {
            const requiredFields = this.querySelectorAll('[required]');
            let isValid = true;
            
            requiredFields.forEach(field => {
                if (!field.value) {
                    isValid = false;
                    field.style.borderColor = '#e74c3c';
                } else {
                    field.style.borderColor = '#2a2a4a';
                }
            });
            
            if (!isValid) {
                e.preventDefault();
                alert('Please fill in all required fields.');
            }
        });
        
        document.getElementById('overtime-form').addEventListener('reset', function() {
            document.getElementById('hours-display').textContent = '0.0';
            calculateHours();
        });
        
        calculateHours();
        
        <?php if (isset($success_message)): ?>
        setTimeout(function() {
            window.location.href = 'attendance_calendar.php<?php echo $employee_id ? "?employee_id=" . $employee_id : ""; ?>';
        }, 3000);
        <?php endif; ?>
    </script>
</body>
</html>

<?php
$connection->close();
?>