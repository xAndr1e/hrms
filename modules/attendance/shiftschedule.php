<?php
include 'db.php';
$connection = $conn;

// Get employee_id from URL first for use in POST handling
$employee_id = filter_input(INPUT_GET, 'employee_id', FILTER_VALIDATE_INT);

// Handle Add and Delete actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'delete_load' && isset($_POST['loads_id'])) {
            $loads_id = filter_input(INPUT_POST, 'loads_id', FILTER_VALIDATE_INT);
            if ($loads_id && $employee_id) {
                $sql_delete = "DELETE FROM em_faculty_loads WHERE loads_id = ?";
                $stmt_delete = $connection->prepare($sql_delete);
                $stmt_delete->bind_param("i", $loads_id);
                if ($stmt_delete->execute()) {
                    header("Location: " . $_SERVER['PHP_SELF'] . "?employee_id=" . $employee_id . "&success=deleted");
                    exit();
                }
                $stmt_delete->close();
            }
        }
        elseif ($_POST['action'] === 'add_load') {
            $employee_id = filter_input(INPUT_POST, 'employee_id', FILTER_VALIDATE_INT);
            $day = $_POST['day'] ?? '';
            $time_slot = $_POST['time_slot'] ?? '';
            $subject_code = $_POST['subject_code'] ?? '';
            $course_year = $_POST['course_year'] ?? '';
            $room = $_POST['room'] ?? '';
            $hours = filter_input(INPUT_POST, 'hours', FILTER_VALIDATE_FLOAT);
            
            if ($employee_id && $day && $time_slot && $subject_code) {
                // Parse time slot
                list($time_start, $time_end) = explode("-", $time_slot);
                
                $sql_insert = "INSERT INTO em_faculty_loads (employee_id, day, time_start, time_end, subject_code, course_year, room, type, hours) 
                              VALUES (?, ?, ?, ?, ?, ?, ?, 'Lecture', ?)";
                $stmt_insert = $connection->prepare($sql_insert);
                $stmt_insert->bind_param("issssssd", $employee_id, $day, $time_start, $time_end, $subject_code, $course_year, $room, $hours);
                if ($stmt_insert->execute()) {
                    header("Location: " . $_SERVER['PHP_SELF'] . "?employee_id=" . $employee_id . "&success=added");
                    exit();
                }
                $stmt_insert->close();
            }
        }
    }
}

// Validate employee_id
if (!$employee_id || $employee_id <= 0) {
    header("Location: faculty.php");
    exit();
}

// Get faculty info from em_employee table
$sql_faculty = "SELECT employee_id, first_name, middle, last_name, position, department, status, date_hired
                FROM em_employee
                WHERE employee_id = ? 
                LIMIT 1";
$stmt_faculty = $connection->prepare($sql_faculty);
$stmt_faculty->bind_param("i", $employee_id);
$stmt_faculty->execute();
$result_faculty = $stmt_faculty->get_result();

if (!$result_faculty || $result_faculty->num_rows === 0) {
    echo "<!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <title>Employee Not Found - HRMS</title>
        <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'>
        <link href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css' rel='stylesheet'>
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
                min-height: 100vh;
                padding: 20px;
            }
        </style>
    </head>
    <body>
        <div class='container text-center mt-5'>
            <div class='alert alert-warning'>
                <i class='fas fa-exclamation-triangle fa-2x mb-3'></i>
                <h3>Employee Not Found</h3>
                <p>No employee record found for Employee ID: $employee_id</p>
                <p>Please check if the employee exists in the system.</p>
            </div>
            <a href='view_faculty_load.php' class='btn btn-secondary'>
                <i class='fas fa-arrow-left me-2'></i>Back to Faculty List
            </a>
        </div>
    </body>
    </html>";
    exit();
}

$faculty = $result_faculty->fetch_assoc();
$department = $faculty['department'];
$stmt_faculty->close();

// Get all loads for this faculty (using loads_id)
$sql_loads = "SELECT loads_id, day, time_start, time_end, subject_code, course_year, room, type, hours
              FROM em_faculty_loads 
              WHERE employee_id = ?
              ORDER BY FIELD(day,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), time_start";
$stmt_loads = $connection->prepare($sql_loads);
$stmt_loads->bind_param("i", $employee_id);
$stmt_loads->execute();
$result_loads = $stmt_loads->get_result();

// Get total units for this employee
$sql_total_units = "SELECT SUM(hours) as total_units FROM em_faculty_loads WHERE employee_id = ?";
$stmt_total_units = $connection->prepare($sql_total_units);
$stmt_total_units->bind_param("i", $employee_id);
$stmt_total_units->execute();
$result_total_units = $stmt_total_units->get_result();
$total_units_row = $result_total_units->fetch_assoc();
$total_employee_units = $total_units_row['total_units'] ?? 0;
$stmt_total_units->close();

// Get department statistics
$sql_dept_stats = "SELECT 
                    COUNT(*) as total_faculty,
                    SUM(CASE WHEN status = 'Full-time' THEN 1 ELSE 0 END) as full_time_faculty
                   FROM em_employee 
                   WHERE department = ?";
$stmt_stats = $connection->prepare($sql_dept_stats);
$stmt_stats->bind_param("s", $department);
$stmt_stats->execute();
$dept_stats_result = $stmt_stats->get_result();
$dept_stats = $dept_stats_result->fetch_assoc();
$stmt_stats->close();

// Define time slots and days
$time_slots = [
    "06:00:00-09:00:00" => "6:00 - 9:00 AM",
    "09:00:00-12:00:00" => "9:00 - 12:00 PM", 
    "12:30:00-15:30:00" => "12:30 - 3:30 PM",
    "15:30:00-18:30:00" => "3:30 - 6:30 PM"
];
$days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];

$data = [];
$day_totals = array_fill_keys($days, 0);
$total_units = 0;
$subject_types = [];

// Initialize empty data structure for all time slots and days
foreach ($time_slots as $slot_key => $slot_label) {
    foreach ($days as $day) {
        $data[$slot_key][$day] = [];
    }
}

// Organize loads by time slots
while ($row = $result_loads->fetch_assoc()) {
    foreach ($time_slots as $slot_key => $slot_label) {
        list($slot_start, $slot_end) = explode("-", $slot_key);
        if ($row['time_start'] >= $slot_start && $row['time_end'] <= $slot_end) {
            $data[$slot_key][$row['day']][] = $row;
            $day_totals[$row['day']] += $row['hours'];
            $total_units += $row['hours'];
            $subject_types[$row['type']] = ($subject_types[$row['type']] ?? 0) + $row['hours'];
        }
    }
}

$stmt_loads->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Faculty Load Schedule - HRMS</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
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
        --success: #83948cff;
        --danger: #ff4757;
        --warning: #ffa502;
        --border: #3a3a5c;
        --shadow: rgba(0, 0, 0, 0.5);
        --gradient: linear-gradient(135deg, var(--accent), #6c5ce7);
    }
    
    body { 
        background: var(--bg-primary); 
        color: var(--text-primary); 
        min-height: 100vh;
        margin: 0;
        padding: 0;
    }
    
    .main-content {
        margin-left: 250px; /* Adjust based on your sidebar width */
        padding: 20px;
        min-height: 100vh;
        transition: margin-left 0.3s ease;
    }
    
    /* Container styling */
    .container-centered {
        max-width: 1400px;
        margin: 0 auto;
        padding: 0 15px;
    }
    
    .card { 
        background: var(--bg-card); 
        border: 1px solid var(--border); 
        border-radius: 15px; 
        margin: 0 auto;
        box-shadow: 0 8px 32px var(--shadow); 
    }
    
    .card-header { 
        background: var(--gradient); 
        border-bottom: 1px solid var(--border); 
        border-radius: 15px 15px 0 0 !important; 
        color: var(--text-primary);
    }
    
    th { 
        background: var(--bg-secondary) !important; 
        color: var(--text-primary) !important; 
        border-color: var(--border) !important; 
        font-weight: 600; 
    }
    
    td { 
        border-color: var(--border) !important; 
        background: var(--bg-tertiary); 
        color: var(--text-primary);
        vertical-align: middle; 
        min-width: 160px; 
    }
    
    .slot-cell { 
        height: 140px; 
        font-size: 14px; 
        transition: all 0.3s ease; 
        position: relative; 
    }
    
    .slot-cell:hover { 
        background: var(--bg-card) !important; 
        transform: scale(1.02); 
    }
    
    .subject-box { 
        margin-bottom: 8px; 
        padding: 8px; 
        border-radius: 8px; 
        border: 1px solid var(--border); 
        color: var(--text-primary) !important; 
        position: relative; 
    }
    
    .type-lecture { background: linear-gradient(135deg, #3498db, #2980b9); }
    .type-lab { background: linear-gradient(135deg, #e74c3c, #c0392b); }
    .type-thesis { background: linear-gradient(135deg, #9b59b6, #8e44ad); }
    .type-special { background: linear-gradient(135deg, #f39c12, #e67e22); }
    .type-default { background: linear-gradient(135deg, #2ecc71, #27ae60); }
    
    .faculty-name { 
        color: var(--text-primary) !important; 
        font-size: 2rem; 
        font-weight: bold; 
    }
    
    .department-badge { 
        background: var(--gradient); 
        color: var(--text-primary) !important; 
        padding: 5px 12px; 
        border-radius: 20px; 
        font-size: 0.9rem; 
    }
    
    .empty-slot { 
        color: var(--text-muted) !important; 
        font-style: italic; 
    }
    
    .no-loads-message { 
        background: var(--bg-secondary); 
        border-radius: 10px; 
        padding: 20px; 
        margin: 20px 0;
        border: 1px solid var(--border);
        color: var(--text-secondary) !important;
    }
    
    .action-buttons { 
        position: absolute; 
        top: 5px; 
        right: 5px; 
        opacity: 0; 
        transition: opacity 0.3s ease;
    }
    
    .subject-box:hover .action-buttons { opacity: 1; }
    
    .btn-action { 
        padding: 2px 6px; 
        margin-left: 2px; 
        border: none; 
        border-radius: 4px; 
        font-size: 10px;
    }
    
    .btn-delete { 
        background: var(--danger); 
        color: var(--text-primary) !important; 
    }
    
    .btn-delete:hover { 
        background: #c0392b; 
    }
    
    .add-btn { 
        background: var(--success); 
        border: none; 
        border-radius: 20px; 
        padding: 5px 12px;
        font-size: 12px;
        margin-top: 5px;
        color: var(--text-primary) !important;
    }
    
    .add-btn:hover { 
        background: #0b0b0bff; 
        color: var(--text-primary) !important;
    }
    
    .modal-content { 
        background: var(--bg-card); 
        border: 1px solid var(--border); 
        color: var(--text-primary) !important;
    }
    
    .modal-header { 
        border-bottom: 1px solid var(--border); 
    }
    
    .modal-footer { 
        border-top: 1px solid var(--border); 
    }
    
    .form-control, .form-select { 
        background: var(--bg-secondary); 
        border: 1px solid var(--border); 
        color: var(--text-primary) !important; 
    }
    
    .form-control:focus, .form-select:focus { 
        background: var(--bg-secondary); 
        border-color: var(--accent); 
        color: var(--text-primary) !important; 
        box-shadow: 0 0 0 0.2rem rgba(0, 217, 255, 0.25);
    }
    
    .total-units-badge { 
        background: var(--gradient); 
        color: var(--text-primary) !important; 
        padding: 8px 16px; 
        border-radius: 20px; 
        font-size: 1.1rem;
        font-weight: bold;
    }
    
    .alert-success {
        background: linear-gradient(135deg, var(--success), #161717ff);
        color: var(--text-primary) !important;
        border: 1px solid var(--success);
    }
    
    .btn-secondary {
        background: var(--bg-secondary);
        border: 1px solid var(--border);
        color: var(--text-primary) !important;
    }
    
    .btn-secondary:hover {
        background: var(--bg-tertiary);
        border: 1px solid var(--accent);
        color: var(--text-primary) !important;
    }
    
    .btn-primary {
        background: var(--gradient);
        border: none;
        color: var(--text-primary) !important;
    }
    
    .btn-primary:hover {
        background: linear-gradient(135deg, var(--accent-hover), #5b4cd9);
        color: var(--text-primary) !important;
    }
    
    .text-success { color: var(--success) !important; }
    .text-info { color: var(--accent) !important; }
    .text-warning { color: var(--warning) !important; }
    .text-primary { color: var(--accent) !important; }
    
    .card.bg-dark {
        background: var(--bg-secondary) !important;
        border: 1px solid var(--border);
    }
    
    .border-secondary {
        border-color: var(--border) !important;
    }

    /* Responsive adjustments */
    @media (max-width: 768px) {
        .main-content {
            margin-left: 0;
            padding: 15px;
        }
        
        .container-centered {
            padding: 0 10px;
        }
        
        .faculty-name {
            font-size: 1.5rem;
        }
        
        .slot-cell {
            height: 120px;
            font-size: 12px;
        }
    }

    /* WHITE TEXT STYLES */
    .text-white { color: #ffffff !important; }
    .text-light { color: #f8f9fa !important; }
    
    /* Ensure all text is white */
    .card-body,
    .card-title,
    .card-text,
    .form-label,
    .modal-title,
    .alert,
    .table,
    small,
    .text-muted {
        color: #ffffff !important;
    }
    
    /* Specific white text overrides */
    .faculty-info-text,
    .summary-text,
    .department-text,
    .subject-text,
    .slot-text {
        color: #ffffff !important;
    }
    
    /* Make sure all text in subject boxes is white */
    .subject-box strong,
    .subject-box small,
    .subject-box .text-muted {
        color: #ffffff !important;
    }
    
    /* Ensure table headers and cells have white text */
    th, td {
        color: #ffffff !important;
    }
    
    /* Modal text colors */
    .modal-body,
    .modal-footer {
        color: #ffffff !important;
    }
    
    /* Form labels and text */
    .form-control::placeholder {
        color: #b8b8d4 !important;
    }
    
    /* Success message text */
    .alert-success {
        color: #ffffff !important;
    }
    
    /* Make sure all small text is visible */
    small, .text-muted {
        color: #cccccc !important;
    }
    
    /* Button text colors */
    .btn {
        color: #ffffff !important;
    }
    
    /* Ensure all text in no-loads message is visible */
    .no-loads-message h5,
    .no-loads-message p {
        color: #ffffff !important;
    }
</style>
</head>
<body>
     <?php include 'sidebar.php'; ?>
     
     <div class="main-content">
        <div class="container-centered">
            <div class="card shadow-lg">
                <div class="card-header text-center">
                    <h3 class="mb-0 text-white"><i class="fas fa-calendar-alt me-2"></i>Faculty Load Schedule</h3>
                    <?php if ($department): ?>
                    <div class="mt-2">
                        <span class="department-badge"><i class="fas fa-sitemap me-2"></i><?= htmlspecialchars($department) ?> Department</span>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="card-body">
                    <!-- Success Messages -->
                    <?php if (isset($_GET['success'])): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i>
                            <?php 
                            if ($_GET['success'] === 'added') echo "Teaching load added successfully!";
                            elseif ($_GET['success'] === 'deleted') echo "Teaching load deleted successfully!";
                            ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endif; ?>

                    <!-- Faculty Info -->
                    <div class="text-center mb-4">
                        <div class="faculty-name text-white">
                            <?= htmlspecialchars($faculty['first_name'] . ' ' . ($faculty['middle'] ? $faculty['middle'].' ' : '') . $faculty['last_name']) ?>
                        </div>
                        <div class="text-white">
                            <i class="fas fa-id-card me-2"></i>ID: <?= htmlspecialchars($employee_id) ?> | 
                            <i class="fas fa-briefcase me-2"></i><?= htmlspecialchars($faculty['position']) ?> |
                            <i class="fas fa-circle me-2 <?= $faculty['status'] === 'Full-time' ? 'text-success' : 'text-warning' ?>"></i><?= htmlspecialchars($faculty['status']) ?>
                        </div>
                        <div class="text-white"><i class="fas fa-calendar-day me-2"></i>Date Hired: <?= htmlspecialchars($faculty['date_hired']) ?></div>
                        
                        <!-- Total Units Badge -->
                        <div class="mt-3">
                            <span class="total-units-badge text-white">
                                <i class="fas fa-chart-bar me-2"></i>Total Units: <?= number_format($total_employee_units, 1) ?>
                            </span>
                        </div>
                    </div>

                    <!-- Schedule Table -->
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle">
                            <thead>
                                <tr>
                                    <th class="text-white"><i class="fas fa-clock me-2"></i>Time Slot</th>
                                    <?php foreach ($days as $day): ?>
                                        <th class="text-white"><?= $day ?><br><small class="text-success">(<?= $day_totals[$day] ?> units)</small></th>
                                    <?php endforeach; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($time_slots as $slot_key => $slot_label): ?>
                                <tr>
                                    <td class="fw-bold text-white" style="background: var(--bg-secondary);"><?= $slot_label ?></td>
                                    <?php foreach ($days as $day): ?>
                                        <td class="slot-cell text-white">
                                            <?php if (!empty($data[$slot_key][$day])): ?>
                                                <?php foreach ($data[$slot_key][$day] as $load): ?>
                                                    <div class="subject-box <?= getTypeClass($load['type']) ?>">
                                                        <div class="action-buttons">
                                                            <form method="POST" style="display: inline;">
                                                                <input type="hidden" name="action" value="delete_load">
                                                                <input type="hidden" name="loads_id" value="<?= $load['loads_id'] ?>">
                                                                <button type="submit" class="btn-action btn-delete" 
                                                                        onclick="return confirm('Are you sure you want to delete <?= htmlspecialchars($load['subject_code']) ?>?')">
                                                                    <i class="fas fa-times"></i>
                                                                </button>
                                                            </form>
                                                        </div>
                                                        <strong class="text-white"><?= htmlspecialchars($load['subject_code']) ?></strong><br>
                                                        <small class="text-white"><?= htmlspecialchars($load['course_year']) ?></small><br>
                                                        <small class="text-white"><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($load['room']) ?></small><br>
                                                        <small class="fw-bold text-white">(<?= $load['hours'] ?> units)</small>
                                                    </div>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <span class="empty-slot text-black"><i class="fas fa-minus-circle me-1"></i>No Class</span>
                                            <?php endif; ?>
                                            
                                            <!-- Add Button for each time slot -->
                                            <button class="btn add-btn w-100 text-white" 
                                                    data-bs-toggle="modal" 
                                                    data-bs-target="#addLoadModal"
                                                    data-day="<?= $day ?>"
                                                    data-time-slot="<?= $slot_key ?>">
                                                <i class="fas fa-plus me-1"></i>Add Load
                                            </button>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($total_units === 0): ?>
                    <div class="no-loads-message text-center">
                        <i class="fas fa-info-circle fa-2x text-info mb-3"></i>
                        <h5 class="text-info text-white">No Teaching Loads Assigned</h5>
                        <p class="text-muted mb-0 text-white">This faculty member doesn't have any teaching schedule yet. Use the 'Add Load' buttons to assign classes.</p>
                    </div>
                    <?php endif; ?>

                    <!-- Summary Statistics -->
                    <div class="row mt-4">
                        <div class="col-md-6">
                            <div class="card bg-dark border-secondary">
                                <div class="card-body">
                                    <h6 class="card-title text-primary text-white"><i class="fas fa-chart-pie me-2"></i>Load Summary</h6>
                                    <p class="mb-1 text-white">Total Units: <span class="text-warning fw-bold"><?= number_format($total_employee_units, 1) ?></span></p>
                                    <?php if (!empty($subject_types)): ?>
                                        <?php foreach ($subject_types as $type => $hours): ?>
                                            <p class="mb-1 text-white"><?= htmlspecialchars($type) ?>: <span class="text-info"><?= number_format($hours, 1) ?> units</span></p>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="card bg-dark border-secondary">
                                <div class="card-body">
                                    <h6 class="card-title text-primary text-white"><i class="fas fa-users me-2"></i>Department Info</h6>
                                    <p class="mb-1 text-white">Total Faculty: <span class="text-info"><?= $dept_stats['total_faculty'] ?? 0 ?></span></p>
                                    <p class="mb-0 text-white">Full-time Faculty: <span class="text-success"><?= $dept_stats['full_time_faculty'] ?? 0 ?></span></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="card-footer text-center">
                    <a href="faculty.php" class="btn btn-secondary text-white">
                        <i class="fas fa-arrow-left me-2"></i>Back to Faculty List
                    </a>
                </div>
            </div>

            <!-- Add Load Modal -->
            <div class="modal fade" id="addLoadModal" tabindex="-1" aria-labelledby="addLoadModalLabel" aria-hidden="true">
                <div class="modal-dialog">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title text-white" id="addLoadModalLabel"><i class="fas fa-plus-circle me-2"></i>Add Teaching Load</h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <form method="POST">
                            <div class="modal-body text-white">
                                <input type="hidden" name="action" value="add_load">
                                <input type="hidden" name="employee_id" value="<?= $employee_id ?>">
                                <input type="hidden" name="day" id="modalDay">
                                <input type="hidden" name="time_slot" id="modalTimeSlot">
                                
                                <div class="mb-3">
                                    <label class="form-label text-white">Subject Code</label>
                                    <input type="text" class="form-control" name="subject_code" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label text-white">Course/Year</label>
                                    <input type="text" class="form-control" name="course_year" placeholder="e.g., BSIT-3" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label text-white">Room</label>
                                    <input type="text" class="form-control" name="room" placeholder="e.g., Room 101" required>
                                </div>
                                
                                <div class="mb-3">
                                    <label class="form-label text-white">Hours/Units</label>
                                    <input type="number" class="form-control" name="hours" step="0.5" min="0.5" max="6" value="3" required>
                                    <small class="text-muted text-white">Current Total: <?= number_format($total_employee_units, 1) ?> units</small>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary text-white" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary text-white">Add Load</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
     </div> 

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Set modal data when Add button is clicked
    document.addEventListener('DOMContentLoaded', function() {
        var addLoadModal = document.getElementById('addLoadModal');
        addLoadModal.addEventListener('show.bs.modal', function (event) {
            var button = event.relatedTarget;
            var day = button.getAttribute('data-day');
            var timeSlot = button.getAttribute('data-time-slot');
            
            document.getElementById('modalDay').value = day;
            document.getElementById('modalTimeSlot').value = timeSlot;
            
            // Update modal title with selected day and time
            var timeLabel = button.closest('tr').querySelector('td.fw-bold').textContent;
            addLoadModal.querySelector('.modal-title').innerHTML = 
                '<i class="fas fa-plus-circle me-2"></i>Add Teaching Load - ' + day + ' (' + timeLabel + ')';
        });
    });
</script>
</body>
</html>

<?php
// Helper function to get CSS class based on subject type
function getTypeClass($type) {
    $type_class = 'type-default';
    if (stripos($type, 'lecture') !== false) $type_class = 'type-lecture';
    elseif (stripos($type, 'lab') !== false) $type_class = 'type-lab';
    elseif (stripos($type, 'thesis') !== false) $type_class = 'type-thesis';
    elseif (stripos($type, 'special') !== false) $type_class = 'type-special';
    return $type_class;
}
?>