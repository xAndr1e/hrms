<?php
// Database connection
include 'db.php';
$connection = $conn;

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add_holiday' || $action === 'edit_holiday') {
        $holiday_id = $_POST['holiday_id'] ?? null;
        $holiday_name = $_POST['holiday_name'];
        $holiday_date = $_POST['holiday_date'];
        $holiday_type = $_POST['holiday_type'];
        $holiday_description = $_POST['holiday_description'] ?? '';
        
        if ($action === 'edit_holiday' && $holiday_id) {
            // Update existing holiday
            $sql = "UPDATE taam_holidays 
                    SET holiday_name = ?, holiday_date = ?, holiday_type = ?, description = ?
                    WHERE id = ?";
            $stmt = $connection->prepare($sql);
            $stmt->bind_param("ssssi", $holiday_name, $holiday_date, $holiday_type, $holiday_description, $holiday_id);
            $stmt->execute();
            $stmt->close();
            $success_message = "Holiday updated successfully!";
        } else {
            // Add new holiday
            $sql = "INSERT INTO taam_holidays (holiday_name, holiday_date, holiday_type, description) 
                    VALUES (?, ?, ?, ?)";
            $stmt = $connection->prepare($sql);
            $stmt->bind_param("ssss", $holiday_name, $holiday_date, $holiday_type, $holiday_description);
            $stmt->execute();
            $stmt->close();
            $success_message = "Holiday added successfully!";
        }
        
        // ===== AUTOMATIC ATTENDANCE RECORDING =====
        // Create or update attendance records for all employees on this holiday date
        
        // Get all active employees
        $sql_employees = "SELECT employee_id FROM em_employee WHERE status = 'active'";
        $result_employees = $connection->query($sql_employees);
        
        $attendance_updated = 0;
        $attendance_created = 0;
        
        while ($emp = $result_employees->fetch_assoc()) {
            $emp_id = $emp['employee_id'];
            
            // Check if attendance record already exists for this employee on this date
            $sql_check = "SELECT attendance_id FROM taam_attendance 
                         WHERE employee_id = ? AND attendance_date = ?";
            $stmt_check = $connection->prepare($sql_check);
            $stmt_check->bind_param("is", $emp_id, $holiday_date);
            $stmt_check->execute();
            $result_check = $stmt_check->get_result();
            
            $holiday_notes = "HOLIDAY: " . $holiday_name . " (" . ucfirst($holiday_type) . ")";
            
            if ($result_check->num_rows > 0) {
                // Update existing attendance record
                $sql_update = "UPDATE taam_attendance 
                              SET status = 'holiday', notes = ?
                              WHERE employee_id = ? AND attendance_date = ?";
                $stmt_update = $connection->prepare($sql_update);
                $stmt_update->bind_param("sis", $holiday_notes, $emp_id, $holiday_date);
                $stmt_update->execute();
                $stmt_update->close();
                $attendance_updated++;
            } else {
                // Insert new attendance record
                $sql_insert = "INSERT INTO taam_attendance 
                              (employee_id, attendance_date, status, notes, created_at)
                              VALUES (?, ?, 'holiday', ?, NOW())";
                $stmt_insert = $connection->prepare($sql_insert);
                $stmt_insert->bind_param("iss", $emp_id, $holiday_date, $holiday_notes);
                $stmt_insert->execute();
                $stmt_insert->close();
                $attendance_created++;
            }
            
            $stmt_check->close();
        }
        
        $success_message .= " Attendance records: $attendance_created created, $attendance_updated updated.";
        
        header("Location: " . $_SERVER['PHP_SELF'] . "?success=" . urlencode($success_message));
        exit();
        
    } elseif ($action === 'delete_holiday') {
        $holiday_id = $_POST['holiday_id'];
        
        // Get holiday info before deleting
        $sql_get = "SELECT holiday_date, holiday_name FROM taam_holidays WHERE id = ?";
        $stmt_get = $connection->prepare($sql_get);
        $stmt_get->bind_param("i", $holiday_id);
        $stmt_get->execute();
        $result_get = $stmt_get->get_result();
        $holiday_info = $result_get->fetch_assoc();
        $stmt_get->close();
        
        // Delete holiday
        $sql = "DELETE FROM taam_holidays WHERE id = ?";
        $stmt = $connection->prepare($sql);
        $stmt->bind_param("i", $holiday_id);
        $stmt->execute();
        $stmt->close();
        
        // Remove holiday attendance records
        $sql_remove = "DELETE FROM taam_attendance 
                      WHERE attendance_date = ? AND status = 'holiday' 
                      AND notes LIKE ?";
        $stmt_remove = $connection->prepare($sql_remove);
        $like_pattern = "%HOLIDAY: " . $holiday_info['holiday_name'] . "%";
        $stmt_remove->bind_param("ss", $holiday_info['holiday_date'], $like_pattern);
        $stmt_remove->execute();
        $deleted_count = $stmt_remove->affected_rows;
        $stmt_remove->close();
        
        $success_message = "Holiday deleted successfully! Removed $deleted_count attendance records.";
        header("Location: " . $_SERVER['PHP_SELF'] . "?success=" . urlencode($success_message));
        exit();
    }
}

// Get all holidays - FIXED QUERY
// First, let's check the table structure
$check_table = $connection->query("DESCRIBE taam_holidays");
$columns = [];
while ($col = $check_table->fetch_assoc()) {
    $columns[] = $col['Field'];
}

// Build query based on actual column names
if (in_array('holiday_date', $columns)) {
    $sql_holidays = "SELECT * FROM taam_holidays ORDER BY holiday_date";
} else {
    // Fallback if column names are different
    $sql_holidays = "SELECT * FROM taam_holidays ORDER BY date";
}

$result_holidays = $connection->query($sql_holidays);

$holidays = [];
if ($result_holidays) {
    while ($row = $result_holidays->fetch_assoc()) {
        $holidays[] = $row;
    }
} else {
    die("Database error: " . $connection->error);
}

// Get all active employees for dashboard
$sql_employee_count = "SELECT COUNT(*) as total FROM em_employee WHERE status = 'active'";
$result_count = $connection->query($sql_employee_count);
$employee_count = $result_count ? $result_count->fetch_assoc()['total'] : 0;

// Get employees with their current status
$sql_employees = "SELECT employee_id, first_name, last_name, department, position, status 
                  FROM em_employee WHERE status = 'active' ORDER BY first_name";
$result_employees = $connection->query($sql_employees);

$employees = [];
if ($result_employees) {
    while ($row = $result_employees->fetch_assoc()) {
        $employees[] = $row;
    }
}

$success_msg = isset($_GET['success']) ? $_GET['success'] : '';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TAAM - Holiday Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --dark-bg: #1a1a2e;
            --darker-bg: #16213e;
            --border-color: #2a2a4a;
            --text-light: #ecf0f1;
            --primary: #3498db;
            --secondary: #2980b9;
        }
        
        body {
            background: linear-gradient(135deg, #0f0f23 0%, #1a1a2e 50%, #16213e 100%);
            color: var(--text-light);
            line-height: 1.4;
            padding: 10px;
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 0.85rem;
        }
        
        .container {
            max-width: 1100px;
            margin: 0 auto;
        }
        
        header {
            text-align: center;
            margin-bottom: 15px;
            padding: 12px;
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: white;
            border-radius: 6px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
        }
        
        h1 {
            font-size: 1.5rem;
            margin-bottom: 5px;
        }
        
        .subtitle {
            font-size: 0.85rem;
            opacity: 0.9;
        }

        .back-link {
            margin-bottom: 10px;
        }

        .btn-outline-secondary {
            background: transparent;
            border: 1px solid #34495e;
            color: var(--text-light);
            font-size: 0.8rem;
        }

        .btn-outline-secondary:hover {
            background: #34495e;
            color: white;
        }

        .auto-attendance-note {
            background: rgba(46, 204, 113, 0.1);
            border: 1px solid #2ecc71;
            border-radius: 5px;
            padding: 10px;
            margin-bottom: 12px;
            color: #2ecc71;
            font-size: 0.8rem;
        }

        .auto-attendance-note i {
            font-size: 0.9rem;
            margin-right: 5px;
        }

        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 12px;
            margin-bottom: 15px;
        }
        
        .dashboard-card {
            background: var(--dark-bg);
            border: 1px solid var(--border-color);
            border-radius: 6px;
            padding: 12px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
            text-align: center;
            border-left: 3px solid var(--primary);
        }
        
        .dashboard-card i {
            font-size: 1.2rem;
            margin-bottom: 6px;
            color: var(--primary);
        }
        
        .dashboard-card h3 {
            font-size: 1.3rem;
            margin-bottom: 3px;
            color: var(--primary);
        }
        
        .dashboard-card p {
            font-size: 0.8rem;
            margin: 0;
        }
        
        .form-section {
            background: var(--dark-bg);
            border: 1px solid var(--border-color);
            border-radius: 6px;
            padding: 15px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
            margin-bottom: 15px;
        }
        
        .section-title {
            font-size: 1.1rem;
            margin-bottom: 12px;
            padding-bottom: 6px;
            border-bottom: 1px solid var(--border-color);
            color: var(--primary);
        }
        
        .form-group {
            margin-bottom: 12px;
        }
        
        label {
            display: block;
            margin-bottom: 4px;
            font-weight: 600;
            color: var(--text-light);
            font-size: 0.85rem;
        }

        .required::after {
            content: " *";
            color: #e74c3c;
        }
        
        input, select, textarea {
            width: 100%;
            padding: 8px;
            border: 1px solid var(--border-color);
            border-radius: 4px;
            font-size: 0.85rem;
            transition: border 0.3s;
            background: #2c3e50;
            color: var(--text-light);
        }
        
        input:focus, select:focus, textarea:focus {
            border-color: var(--primary);
            outline: none;
            box-shadow: 0 0 0 2px rgba(52, 152, 219, 0.2);
        }
        
        textarea {
            min-height: 60px;
            resize: vertical;
        }
        
        .btn-group {
            display: flex;
            gap: 6px;
            margin-top: 15px;
        }
        
        button {
            padding: 8px 12px;
            border: none;
            border-radius: 4px;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.3s;
            flex: 1;
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
        }
        
        .btn-primary:hover {
            background: var(--secondary);
        }
        
        .btn-secondary {
            background: #6c757d;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #545b62;
        }
        
        .btn-danger {
            background: #dc3545;
            color: white;
        }
        
        .btn-danger:hover {
            background: #c82333;
        }

        .btn-sm {
            padding: 4px 8px;
            font-size: 0.75rem;
        }
        
        .holidays-list {
            background: var(--dark-bg);
            border: 1px solid var(--border-color);
            border-radius: 6px;
            padding: 15px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
            margin-bottom: 15px;
        }
        
        .holiday-card {
            background: rgba(255, 255, 255, 0.05);
            border-left: 3px solid var(--primary);
            padding: 10px;
            margin-bottom: 10px;
            border-radius: 4px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: transform 0.2s;
        }
        
        .holiday-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
        }
        
        .holiday-info h3 {
            margin-bottom: 3px;
            color: var(--primary);
            font-size: 1rem;
        }
        
        .holiday-date {
            color: #ffffff !important;
            font-size: 0.8rem;
        }
        
        .holiday-actions {
            display: flex;
            gap: 6px;
        }
        
        .holiday-actions button {
            padding: 5px 8px;
            font-size: 0.8rem;
        }

        .holiday-type-badge {
            padding: 2px 5px;
            border-radius: 3px;
            color: white;
            font-size: 0.7rem;
            font-weight: 600;
            margin-left: 6px;
        }
        
        .regular-holiday {
            background: #ff6b6b;
        }
        
        .special-holiday {
            background: #4ecdc4;
        }
        
        .observance-holiday {
            background: #95a5a6;
        }

        .holiday-card.holiday-regular {
            border-left-color: #ff6b6b;
        }
        
        .holiday-card.holiday-special {
            border-left-color: #4ecdc4;
        }
        
        .holiday-card.holiday-observance {
            border-left-color: #95a5a6;
        }
        
        .notification {
            position: fixed;
            top: 10px;
            right: 10px;
            padding: 10px 15px;
            border-radius: 4px;
            color: white;
            font-weight: 500;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
            z-index: 1000;
            max-width: 300px;
            font-size: 0.85rem;
        }
        
        .notification.success {
            background: #28a745;
        }
        
        .notification.error {
            background: #dc3545;
        }

        .notification.warning {
            background: #ffc107;
            color: #212529;
        }
        
        .empty-state {
            text-align: center;
            padding: 15px;
            color: #ffffff !important;
        }
        
        .empty-state i {
            font-size: 2rem;
            margin-bottom: 8px;
            color: #ffffff !important;
        }

        .empty-state h3 {
            font-size: 1.1rem;
        }

        .employee-section {
            background: var(--dark-bg);
            border: 1px solid var(--border-color);
            border-radius: 6px;
            padding: 15px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.3);
            margin-bottom: 15px;
        }

        .employee-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 10px;
            margin-top: 12px;
        }

        .employee-card {
            border: 1px solid var(--border-color);
            border-radius: 5px;
            padding: 10px;
            background: rgba(255, 255, 255, 0.05);
            transition: all 0.3s;
        }

        .employee-card:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.3);
        }

        .employee-name {
            font-weight: 600;
            color: var(--primary);
            margin-bottom: 3px;
            font-size: 0.9rem;
        }

        .employee-department {
            color: #ffffff !important;
            font-size: 0.8rem;
        }

        .sync-status {
            font-size: 0.7rem;
            padding: 2px 5px;
            border-radius: 6px;
            background: #28a745;
            color: white;
            display: inline-block;
            margin-top: 6px;
        }

        .text-muted {
            color: #ffffff !important;
            font-size: 0.8rem;
        }
        
        .modal-content {
            background: var(--dark-bg);
            color: var(--text-light);
            font-size: 0.85rem;
        }
        
        .modal-header, .modal-footer {
            border-color: var(--border-color);
            padding: 12px 15px;
        }
        
        .modal-body {
            padding: 15px;
        }
        
        .btn-close {
            filter: invert(1);
        }

        .main-content {
            margin-left: 0;
        }

        @media (max-width: 768px) {
            body {
                padding: 8px;
                font-size: 0.8rem;
            }
            
            .container {
                max-width: 100%;
            }
            
            .dashboard-cards {
                grid-template-columns: repeat(2, 1fr);
                gap: 8px;
            }
            
            .employee-grid {
                grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            }
            
            .holiday-card {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .holiday-actions {
                margin-top: 8px;
                width: 100%;
            }
            
            .holiday-actions button {
                flex: 1;
            }
        }
    </style>
</head>
<body>
    <?php include 'sidebar.php'; ?>
    <div class="main-content">
        <div class="container">
            <header>
                <h1><i class="fas fa-calendar-alt"></i> Holiday Management</h1>
                <p class="subtitle">Auto-sync with Attendance Tracking</p>
            </header>

            <?php if ($success_msg): ?>
            <div class="notification success" id="notification">
                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success_msg); ?>
            </div>
            <script>
                setTimeout(() => {
                    const notif = document.getElementById('notification');
                    if (notif) notif.style.display = 'none';
                }, 5000);
            </script>
            <?php endif; ?>

            <div class="auto-attendance-note">
                <i class="fas fa-sync-alt"></i>
                <strong>Automatic Attendance:</strong> Holidays automatically sync with employee attendance records.
            </div>

            <!-- Dashboard Cards -->
            <div class="dashboard-cards">
                <div class="dashboard-card">
                    <i class="fas fa-calendar-day"></i>
                    <h3><?php echo count($holidays); ?></h3>
                    <p>Total Holidays</p>
                </div>
                <div class="dashboard-card">
                    <i class="fas fa-users"></i>
                    <h3><?php echo $employee_count; ?></h3>
                    <p>Active Employees</p>
                </div>
                <div class="dashboard-card">
                    <i class="fas fa-check-circle"></i>
                    <h3><?php echo count($holidays) * $employee_count; ?></h3>
                    <p>Attendance Records</p>
                </div>
                <div class="dashboard-card">
                    <i class="fas fa-calendar-check"></i>
                    <h3><?php 
                        $upcoming = 0;
                        $today = date('Y-m-d');
                        foreach($holidays as $h) {
                            $holidayDate = isset($h['holiday_date']) ? $h['holiday_date'] : (isset($h['date']) ? $h['date'] : '');
                            if($holidayDate >= $today) $upcoming++;
                        }
                        echo $upcoming;
                    ?></h3>
                    <p>Upcoming Holidays</p>
                </div>
            </div>
            
            <!-- Holiday Management Form -->
            <section class="form-section">
                <h2 class="section-title">Add/Edit Holiday</h2>
                <form id="holiday-form" method="POST">
                    <input type="hidden" name="action" id="form-action" value="add_holiday">
                    <input type="hidden" name="holiday_id" id="holiday-id">
                    
                    <div class="form-group">
                        <label for="holiday-name" class="required">Holiday Name</label>
                        <input type="text" name="holiday_name" id="holiday-name" placeholder="e.g., Independence Day" required>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="holiday-date" class="required">Date</label>
                                <input type="date" name="holiday_date" id="holiday-date" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-group">
                                <label for="holiday-type" class="required">Holiday Type</label>
                                <select name="holiday_type" id="holiday-type" required>
                                    <option value="">Select type</option>
                                    <option value="regular">Regular Holiday</option>
                                    <option value="special">Special Holiday</option>
                                    <option value="observance">Observance</option>
                                </select>
                            </div>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="holiday-description">Description (Optional)</label>
                        <textarea name="holiday_description" id="holiday-description" placeholder="Add details about this holiday..."></textarea>
                    </div>
                    
                    <div class="btn-group">
                        <button type="submit" class="btn-primary" id="save-btn">
                            <i class="fas fa-save"></i> Save Holiday
                        </button>
                        <button type="button" class="btn-secondary" id="reset-btn">
                            <i class="fas fa-redo"></i> Reset
                        </button>
                    </div>
                </form>
            </section>

            <!-- Holidays List -->
            <section class="holidays-list">
                <h2 class="section-title">Saved Holidays</h2>
                <div id="holidays-container">
                    <?php if (count($holidays) === 0): ?>
                    <div class="empty-state">
                        <i class="fas fa-calendar-plus"></i>
                        <h3>No holidays added yet</h3>
                        <p>Use the form above to add your first holiday</p>
                    </div>
                    <?php else: ?>
                        <?php 
                        // Sort holidays by date
                        usort($holidays, function($a, $b) {
                            $dateA = isset($a['holiday_date']) ? $a['holiday_date'] : (isset($a['date']) ? $a['date'] : '');
                            $dateB = isset($b['holiday_date']) ? $b['holiday_date'] : (isset($b['date']) ? $b['date'] : '');
                            return strtotime($dateA) - strtotime($dateB);
                        });
                        
                        foreach($holidays as $holiday): 
                            // Use correct column names
                            $holidayDate = isset($holiday['holiday_date']) ? $holiday['holiday_date'] : (isset($holiday['date']) ? $holiday['date'] : '');
                            $holidayName = isset($holiday['holiday_name']) ? $holiday['holiday_name'] : (isset($holiday['name']) ? $holiday['name'] : '');
                            $holidayType = isset($holiday['holiday_type']) ? $holiday['holiday_type'] : (isset($holiday['type']) ? $holiday['type'] : '');
                            $holidayDesc = isset($holiday['description']) ? $holiday['description'] : '';
                            
                            $date = new DateTime($holidayDate);
                            $formatted_date = $date->format('M j, Y');
                            
                            $type_class = 'regular-holiday';
                            $type_display = 'Regular';
                            if ($holidayType === 'special') {
                                $type_class = 'special-holiday';
                                $type_display = 'Special';
                            }
                            if ($holidayType === 'observance') {
                                $type_class = 'observance-holiday';
                                $type_display = 'Observance';
                            }
                        ?>
                        <div class="holiday-card holiday-<?php echo $holidayType; ?>">
                            <div class="holiday-info">
                                <h3>
                                    <?php echo htmlspecialchars($holidayName); ?>
                                    <span class="holiday-type-badge <?php echo $type_class; ?>">
                                        <?php echo $type_display; ?>
                                    </span>
                                </h3>
                                <p class="holiday-date"><?php echo $formatted_date; ?></p>
                                <?php if (!empty($holidayDesc)): ?>
                                <p class="mt-1"><?php echo htmlspecialchars($holidayDesc); ?></p>
                                <?php endif; ?>
                                <small class="text-muted">
                                    <i class="fas fa-sync-alt"></i> Synced with <?php echo $employee_count; ?> employees
                                </small>
                            </div>
                            <div class="holiday-actions">
                                <button class="btn-secondary edit-btn" 
                                        data-id="<?php echo $holiday['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($holidayName); ?>"
                                        data-date="<?php echo $holidayDate; ?>"
                                        data-type="<?php echo $holidayType; ?>"
                                        data-description="<?php echo htmlspecialchars($holidayDesc); ?>">
                                    <i class="fas fa-edit"></i> Edit
                                </button>
                                <button class="btn-danger delete-btn" 
                                        data-id="<?php echo $holiday['id']; ?>"
                                        data-name="<?php echo htmlspecialchars($holidayName); ?>">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Employee Integration -->
            <section class="employee-section">
                <h2 class="section-title">Employee Integration</h2>
                <p class="text-muted mb-2">Active employees with auto-synced attendance</p>
                <div class="employee-grid">
                    <?php foreach(array_slice($employees, 0, 6) as $employee): ?>
                    <div class="employee-card">
                        <div class="employee-name">
                            <?php echo htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']); ?>
                        </div>
                        <div class="employee-department">
                            <?php echo htmlspecialchars($employee['department']); ?>
                        </div>
                        <span class="sync-status">
                            <i class="fas fa-sync"></i> Auto-synced
                        </span>
                    </div>
                    <?php endforeach; ?>
                    <?php if (count($employees) > 6): ?>
                    <div class="employee-card text-center">
                        <div class="employee-name">
                            +<?php echo count($employees) - 6; ?> more
                        </div>
                        <div class="employee-department">
                            employees
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </section>
        </div>

        <!-- Delete Confirmation Modal -->
        <div class="modal fade" id="deleteModal" tabindex="-1">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title">Confirm Delete</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <form method="POST" id="deleteForm">
                        <input type="hidden" name="action" value="delete_holiday">
                        <input type="hidden" name="holiday_id" id="delete-holiday-id">
                        <div class="modal-body">
                            <p>Delete <strong id="delete-holiday-name"></strong>?</p>
                            <p class="text-warning"><i class="fas fa-exclamation-triangle"></i> This will remove all holiday attendance records.</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger">Delete</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                // Edit button functionality
                const editButtons = document.querySelectorAll('.edit-btn');
                editButtons.forEach(button => {
                    button.addEventListener('click', function() {
                        const id = this.getAttribute('data-id');
                        const name = this.getAttribute('data-name');
                        const date = this.getAttribute('data-date');
                        const type = this.getAttribute('data-type');
                        const description = this.getAttribute('data-description');
                        
                        // Fill form with holiday data
                        document.getElementById('form-action').value = 'edit_holiday';
                        document.getElementById('holiday-id').value = id;
                        document.getElementById('holiday-name').value = name;
                        document.getElementById('holiday-date').value = date;
                        document.getElementById('holiday-type').value = type;
                        document.getElementById('holiday-description').value = description;
                        
                        // Update button text
                        document.getElementById('save-btn').innerHTML = '<i class="fas fa-save"></i> Update Holiday';
                        
                        // Scroll to form
                        document.querySelector('.form-section').scrollIntoView({ 
                            behavior: 'smooth' 
                        });
                    });
                });
                
                // Delete button functionality
                const deleteButtons = document.querySelectorAll('.delete-btn');
                const deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
                
                deleteButtons.forEach(button => {
                    button.addEventListener('click', function() {
                        const id = this.getAttribute('data-id');
                        const name = this.getAttribute('data-name');
                        
                        document.getElementById('delete-holiday-id').value = id;
                        document.getElementById('delete-holiday-name').textContent = name;
                        
                        deleteModal.show();
                    });
                });
                
                // Reset form functionality
                document.getElementById('reset-btn').addEventListener('click', function() {
                    document.getElementById('holiday-form').reset();
                    document.getElementById('form-action').value = 'add_holiday';
                    document.getElementById('holiday-id').value = '';
                    document.getElementById('save-btn').innerHTML = '<i class="fas fa-save"></i> Save Holiday';
                });
                
                // Set minimum date to today for the date picker
                const today = new Date().toISOString().split('T')[0];
                document.getElementById('holiday-date').min = today;
            });
        </script>
    </div>
</body>
</html>