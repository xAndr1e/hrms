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

// Get employee basic info - CORRECTED: using em_employee table
$sql_employee = "SELECT employee_id, first_name, middle, last_name, position, department 
                 FROM em_employee 
                 WHERE employee_id = ? 
                 LIMIT 1";
$stmt_employee = $connection->prepare($sql_employee);
$stmt_employee->bind_param("i", $employee_id);
$stmt_employee->execute();
$result_employee = $stmt_employee->get_result();

if (!$result_employee || $result_employee->num_rows === 0) {
    die("Employee not found.");
}
$employee = $result_employee->fetch_assoc();
$stmt_employee->close();

// Get all history records of employee - CORRECTED: using employee_id column
$sql_history = "SELECT history_id, company_name, position, department, start_date, end_date, reason_for_leaving 
                FROM em_employee_history 
                WHERE employee_id = ? 
                ORDER BY start_date DESC";
$stmt_history = $connection->prepare($sql_history);
$stmt_history->bind_param("i", $employee_id);
$stmt_history->execute();
$result_history = $stmt_history->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>View Employment History - HRMS</title>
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
            max-width: 1200px;
            margin: auto;
        }
        .card-header {
            background: linear-gradient(135deg, #9b59b6, #8e44ad);
            border-bottom: 1px solid #3a3a5c;
            border-radius: 15px 15px 0 0 !important;
        }
        .label {
            font-weight: bold;
            color: #b8b8d4;
        }
        .employee-name {
            color: #9b59b6;
            font-size: 1.8rem;
            font-weight: bold;
            margin-bottom: 10px;
        }
        .employee-info {
            color: #b8b8d4;
            font-size: 1rem;
            margin-bottom: 20px;
        }
        .table {
            background: transparent;
            color: white;
        }
        .table th {
            background: #1a1a2e;
            color: #9b59b6;
            border-color: #3a3a5c;
        }
        .table td {
            border-color: #3a3a5c;
            background: #252545;
        }
        .table-hover tbody tr:hover {
            background: #2d2d5d;
        }
        .no-history {
            background: #1a1a2e;
            border-radius: 8px;
            padding: 30px;
            text-align: center;
            border: 1px solid #3a3a5c;
        }
    </style>
</head>
<body>

<div class="card shadow-lg">
    <div class="card-header text-center">
        <h3 class="mb-0"><i class="fas fa-history me-2"></i>Employment History</h3>
        
        <!-- Employee Header -->
        <div class="employee-name mt-3">
            <?= htmlspecialchars($employee['first_name'] . ' ' . ($employee['middle'] ? $employee['middle'] . ' ' : '') . $employee['last_name']) ?>
        </div>
        <div class="employee-info">
            Employee ID: <?= htmlspecialchars($employee_id) ?> | 
            Current Position: <?= htmlspecialchars($employee['position'] ?? 'Not specified') ?> | 
            Department: <?= htmlspecialchars($employee['department'] ?? 'Not specified') ?>
        </div>
    </div>
    
    <div class="card-body">
        <!-- History Records -->
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h5 class="mb-0"><i class="fas fa-building me-2"></i>Previous Employment Records</h5>
            <span class="badge bg-primary">
                <?= $result_history->num_rows ?> record(s) found
            </span>
        </div>

        <?php if ($result_history && $result_history->num_rows > 0): ?>
            <div class="table-responsive">
                <table class="table table-hover table-bordered align-middle">
                    <thead>
                        <tr>
                            <th><i class="fas fa-building me-1"></i>Company Name</th>
                            <th><i class="fas fa-briefcase me-1"></i>Position</th>
                            <th><i class="fas fa-sitemap me-1"></i>Department</th>
                            <th><i class="fas fa-calendar-start me-1"></i>Start Date</th>
                            <th><i class="fas fa-calendar-end me-1"></i>End Date</th>
                            <th><i class="fas fa-sign-out-alt me-1"></i>Reason for Leaving</th>
                            <th><i class="fas fa-cog me-1"></i>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $result_history->fetch_assoc()): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['company_name']) ?></td>
                                <td><?= htmlspecialchars($row['position']) ?></td>
                                <td><?= htmlspecialchars($row['department']) ?></td>
                                <td><?= htmlspecialchars($row['start_date']) ?></td>
                                <td>
                                    <?php 
                                    if ($row['end_date']) {
                                        echo htmlspecialchars($row['end_date']);
                                    } else {
                                        echo '<span class="badge bg-success">Current</span>';
                                    }
                                    ?>
                                </td>
                                <td><?= htmlspecialchars($row['reason_for_leaving'] ?: 'Not specified') ?></td>
                                <td>
                                    <div class="btn-group btn-group-sm" role="group">
                                        <a href="update_history.php?history_id=<?= $row['history_id'] ?>" 
                                           class="btn btn-outline-primary" 
                                           title="Edit Record">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="delete_history.php?history_id=<?= $row['history_id'] ?>" 
                                           class="btn btn-outline-danger" 
                                           title="Delete Record"
                                           onclick="return confirm('Are you sure you want to delete this history record?');">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="no-history">
                <i class="fas fa-inbox fa-3x mb-3 text-muted"></i>
                <h5 class="text-muted">No Employment History Found</h5>
                <p class="text-muted mb-3">This employee doesn't have any previous employment records yet.</p>
                <a href="add_history.php?employee_id=<?= $employee_id ?>" class="btn btn-primary">
                    <i class="fas fa-plus me-2"></i>Add First Employment Record
                </a>
            </div>
        <?php endif; ?>
    </div>
    
    <div class="card-footer text-center">
        <button onclick="goBack()" class="btn btn-secondary">
        <i class="fas fa-arrow-left me-2"></i>Back
    </button>
        <a href="add_history.php?employee_id=<?= $employee_id ?>" class="btn btn-primary me-2">
            <i class="fas fa-plus me-2"></i>Add New Record
        </a>
        <a href="view_employee.php?employee_id=<?= $employee_id ?>" class="btn btn-info">
            <i class="fas fa-user me-2"></i>View Employee
        </a>
    </div>
</div>
<script>
function goBack() {
    // Check kung may previous page sa browser history
    if (document.referrer && document.referrer !== window.location.href) {
        window.history.back();
    } else {
        // Fallback kung walang history
        window.location.href = 'index.php';
    }
}
</script>
</body>
</html>

<?php 
$stmt_history->close();
$connection->close(); 
?>