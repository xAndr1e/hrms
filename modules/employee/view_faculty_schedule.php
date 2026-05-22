<?php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Get employee_id from URL and validate
$employee_id = filter_input(INPUT_GET, 'employee_id', FILTER_VALIDATE_INT);

if (!$employee_id || $employee_id <= 0) {
    die("Invalid Employee ID.");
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
    // Show a more helpful error message
    echo "<!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <title>Employee Not Found - HRMS</title>
        <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css' rel='stylesheet'>
        <link href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css' rel='stylesheet'>
        <style>
            body {
                background: linear-gradient(135deg, #0f0f23, #1a1a2e);
                color: white;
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
            <a href='employee.php' class='btn btn-secondary'>
                <i class='fas fa-arrow-left me-2'></i>Back to Employee List
            </a>
        </div>
    </body>
    </html>";
    exit();
}

$faculty = $result_faculty->fetch_assoc();
$department = $faculty['department'];
$stmt_faculty->close();

// Get all loads for this faculty
$sql_loads = "SELECT day, time_start, time_end, subject_code, course_year, room, type, hours
              FROM em_faculty_loads 
              WHERE employee_id = ?
              ORDER BY FIELD(day,'Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), time_start";
$stmt_loads = $connection->prepare($sql_loads);
$stmt_loads->bind_param("i", $employee_id);
$stmt_loads->execute();
$result_loads = $stmt_loads->get_result();

// Get other faculty in the same department
$sql_department_faculty = "SELECT employee_id, first_name, last_name, position 
                           FROM em_employee 
                           WHERE department = ? AND employee_id != ? 
                           ORDER BY first_name, last_name";
$stmt_dept = $connection->prepare($sql_department_faculty);
$stmt_dept->bind_param("si", $department, $employee_id);
$stmt_dept->execute();
$result_department_faculty = $stmt_dept->get_result();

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

// Time slots
$time_slots = [
    "06:00:00-09:00:00"   => "6:00 - 9:00 AM",
    "09:00:00-12:00:00"   => "9:00 - 12:00 PM", 
    "12:30:00-15:30:00"   => "12:30 - 3:30 PM",
    "15:30:00-18:30:00"   => "3:30 - 6:30 PM"
];
$days = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday'];

$data = [];
$day_totals = array_fill_keys($days, 0);
$total_units = 0;
$subject_types = [];
$time_slots_used = 0;

// Organize loads by slot
while ($row = $result_loads->fetch_assoc()) {
    foreach ($time_slots as $slot_key => $slot_label) {
        list($slot_start, $slot_end) = explode("-", $slot_key);
        if ($row['time_start'] >= $slot_start && $row['time_end'] <= $slot_end) {
            $data[$slot_key][$row['day']][] = $row;
            $day_totals[$row['day']] += $row['hours'];
            $total_units += $row['hours'];
            
            // Track subject types for statistics
            $subject_types[$row['type']] = ($subject_types[$row['type']] ?? 0) + $row['hours'];
        }
    }
}

// Count time slots used
foreach ($data as $slot) {
    if (!empty($slot)) {
        $time_slots_used++;
    }
}

// Count days with load
$days_with_load = count(array_filter($day_totals));

$stmt_loads->close();
$stmt_dept->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Faculty Load Schedule - HRMS</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
<style>
    body { 
        background: linear-gradient(135deg, #0f0f23, #1a1a2e);
        color: white;
        min-height: 100vh;
        padding: 20px;
    }
    .card { 
        background: #252545;
        border: 1px solid #3a3a5c;
        border-radius: 15px;
        box-shadow: 0 8px 32px rgba(0, 0, 0, 0.5);
        max-width: 1400px;
        margin: auto;
    }
    .card-header {
        background: linear-gradient(135deg, #9b59b6, #8e44ad);
        border-bottom: 1px solid #3a3a5c;
        border-radius: 15px 15px 0 0 !important;
    }
    table { 
        text-align:center; 
        background: transparent;
        color: white;
    }
    th { 
        background: #1a1a2e !important;
        color: #9b59b6 !important;
        border-color: #3a3a5c !important;
        font-weight: 600;
    }
    td { 
        border-color: #3a3a5c !important;
        background: #252545;
        vertical-align:middle; 
        min-width: 160px;
    }
    .slot-cell { 
        height: 140px; 
        font-size: 14px;
        transition: all 0.3s ease;
    }
    .slot-cell:hover {
        background: #2d2d5d !important;
        transform: scale(1.02);
    }
    .footer-row { 
        font-weight:bold; 
        background:#1a1a2e !important; 
        color: #b8b8d4;
    }
    .subject-box { 
        margin-bottom: 8px; 
        padding: 8px;
        background: linear-gradient(135deg, #3498db, #2980b9);
        border-radius: 8px;
        border: 1px solid #3a3a5c;
        color: white;
        transition: all 0.3s ease;
    }
    .subject-box:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 15px rgba(52, 152, 219, 0.3);
    }
    .faculty-name {
        color: #9b59b6;
        font-size: 2rem;
        font-weight: bold;
        margin-bottom: 10px;
    }
    .faculty-info {
        color: #b8b8d4;
        font-size: 1.1rem;
        margin-bottom: 5px;
    }
    .stats-card {
        background: #1a1a2e;
        border: 1px solid #3a3a5c;
        border-radius: 10px;
        padding: 15px;
        margin-bottom: 20px;
    }
    .stat-item {
        display: flex;
        justify-content: space-between;
        margin-bottom: 8px;
        padding: 5px 0;
        border-bottom: 1px solid #3a3a5c;
    }
    .empty-slot {
        color: #8b8ba7;
        font-style: italic;
    }
    .type-lecture { background: linear-gradient(135deg, #3498db, #2980b9); }
    .type-lab { background: linear-gradient(135deg, #e74c3c, #c0392b); }
    .type-thesis { background: linear-gradient(135deg, #9b59b6, #8e44ad); }
    .type-special { background: linear-gradient(135deg, #f39c12, #e67e22); }
    .type-default { background: linear-gradient(135deg, #2ecc71, #27ae60); }
    .department-badge {
        background: linear-gradient(135deg, #9b59b6, #8e44ad);
        color: white;
        padding: 5px 12px;
        border-radius: 20px;
        font-size: 0.9rem;
        font-weight: 600;
    }
    .stats-section {
        background: #1a1a2e;
        border: 1px solid #3a3a5c;
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 20px;
    }
    .stats-title {
        color: #9b59b6;
        font-size: 1.2rem;
        font-weight: 600;
        margin-bottom: 15px;
        border-bottom: 2px solid #3a3a5c;
        padding-bottom: 10px;
    }
</style>
</head>
<body>
<div class="card shadow-lg">
    <div class="card-header text-center">
        <h3 class="mb-0"><i class="fas fa-calendar-alt me-2"></i>Faculty Load Schedule</h3>
        <?php if ($department): ?>
        <div class="mt-2">
            <span class="department-badge">
                <i class="fas fa-sitemap me-2"></i><?= htmlspecialchars($department) ?> Department
            </span>
        </div>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <!-- Faculty Information -->
        <div class="text-center mb-4">
            <div class="faculty-name">
                <?= htmlspecialchars($faculty['first_name'] . ' ' . ($faculty['middle'] ? $faculty['middle'] . ' ' : '') . $faculty['last_name']) ?>
            </div>
            <div class="faculty-info">
                <i class="fas fa-id-card me-2"></i>Employee ID: <?= htmlspecialchars($employee_id) ?> | 
                <i class="fas fa-briefcase me-2"></i><?= htmlspecialchars($faculty['position']) ?>
            </div>
            <div class="faculty-info">
                <i class="fas fa-circle me-2 <?= $faculty['status'] === 'Full-time' ? 'text-success' : 'text-warning' ?>"></i>
                Status: <?= htmlspecialchars($faculty['status']) ?> | 
                <i class="fas fa-calendar-day me-2"></i>Date Hired: <?= htmlspecialchars($faculty['date_hired']) ?>
            </div>
        </div>

       

        <!-- Schedule Table -->
        <?php if ($total_units > 0): ?>
        <hr style="border-color: #3a3a5c;">
        <div class="table-responsive">
            <table class="table table-bordered align-middle">
                <thead>
                    <tr>
                        <th style="width: 120px;"><i class="fas fa-clock me-2"></i>Time Slot</th>
                        <?php foreach ($days as $day): ?>
                            <th>
                                <i class="fas fa-calendar-day me-2"></i><?= $day ?>
                                <?php if ($day_totals[$day] > 0): ?>
                                    <br><small class="text-success">(<?= $day_totals[$day] ?> units)</small>
                                <?php endif; ?>
                            </th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($time_slots as $slot_key => $slot_label): ?>
                    <tr>
                        <td class="fw-bold" style="background: #1a1a2e;">
                            <i class="fas fa-calendar me-2"></i><?= $slot_label ?>
                        </td>
                        <?php foreach ($days as $day): ?>
                            <td class="slot-cell">
                                <?php if (!empty($data[$slot_key][$day])): ?>
                                    <?php foreach ($data[$slot_key][$day] as $load): ?>
                                        <?php
                                        $type_class = 'type-default';
                                        if (stripos($load['type'], 'lecture') !== false) $type_class = 'type-lecture';
                                        elseif (stripos($load['type'], 'lab') !== false) $type_class = 'type-lab';
                                        elseif (stripos($load['type'], 'thesis') !== false) $type_class = 'type-thesis';
                                        elseif (stripos($load['type'], 'special') !== false) $type_class = 'type-special';
                                        ?>
                                        <div class="subject-box <?= $type_class ?>">
                                            <strong><?= htmlspecialchars($load['subject_code']) ?></strong><br>
                                            <small><?= htmlspecialchars($load['course_year']) ?></small><br>
                                            <small><i class="fas fa-map-marker-alt"></i> <?= htmlspecialchars($load['room']) ?></small><br>
                                            <small class="fw-bold">(<?= $load['hours'] ?> units)</small>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <span class="empty-slot">No Class</span>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr class="footer-row">
                        <td><i class="fas fa-calculator me-2"></i>Daily Total</td>
                        <?php foreach ($days as $day): ?>
                            <td>
                                <?php if ($day_totals[$day] > 0): ?>
                                    <span class="text-success fw-bold"><?= $day_totals[$day] ?> units</span>
                                <?php else: ?>
                                    <span class="text-muted">0 units</span>
                                <?php endif; ?>
                            </td>
                        <?php endforeach; ?>
                    </tr>
                    <tr class="footer-row">
                        <td colspan="<?= count($days)+1 ?>" class="text-center">
                            <i class="fas fa-chart-line me-2"></i>
                            <strong>Overall Total: <span class="text-success"><?= $total_units ?> units</span></strong>
                        </td>
                    </tr>
                </tfoot>
            </table>
        </div>
        <?php else: ?>
        <div class="text-center py-5">
            <i class="fas fa-calendar-times fa-3x text-muted mb-3"></i>
            <h5 class="text-muted">No Teaching Loads Assigned</h5>
            <p class="text-muted">This faculty member doesn't have any teaching schedule yet.</p>
        </div>
        <?php endif; ?>
    </div>
    <div class="card-footer text-center">
        <a href="faculty.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left me-2"></i>Back to Employee List
        </a>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php $connection->close(); ?>