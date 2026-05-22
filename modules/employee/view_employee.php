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

// Join em_employee and em_personal_info based on employee_id
$sql = "SELECT 
            e.employee_id, e.first_name, e.last_name, e.middle, e.position, e.department, e.status, e.date_hired,
            p.date_of_birth, p.gender, p.civil_status, p.contact_number, p.email, p.address, 
            p.emergency_name, p.emergency_contact
        FROM em_employee e
        LEFT JOIN em_personal_info p ON e.employee_id = p.employee_id
        WHERE e.employee_id = ?
        LIMIT 1";

$stmt = $connection->prepare($sql);
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$result = $stmt->get_result();

if (!$result || $result->num_rows === 0) {
    die("No employee information found.");
}
$row = $result->fetch_assoc();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>View Employee Information - HRMS</title>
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
            max-width: 900px;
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
            min-width: 150px;
            display: inline-block;
        }
        .value {
            color: #ffffff;
        }
        .section-title {
            color: #9b59b6;
            border-bottom: 2px solid #9b59b6;
            padding-bottom: 10px;
            margin: 25px 0 15px 0;
        }
        .info-row {
            margin-bottom: 12px;
            padding: 8px 0;
            border-bottom: 1px solid #3a3a5c;
        }
        .employee-name {
            color: #9b59b6;
            font-size: 1.8rem;
            font-weight: bold;
            margin-bottom: 10px;
        }
        .employee-id {
            color: #b8b8d4;
            font-size: 1rem;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>

<div class="card shadow-lg">
    <div class="card-header text-center">
        <h3 class="mb-0"><i class="fas fa-user-circle me-2"></i>Employee Full Information</h3>
    </div>
    <div class="card-body">
        <!-- Employee Header -->
        <div class="text-center mb-4">
            <div class="employee-name">
                <?= htmlspecialchars($row['first_name'] . ' ' . ($row['middle'] ? $row['middle'] . ' ' : '') . $row['last_name']) ?>
            </div>
            <div class="employee-id">
                Employee ID: <?= htmlspecialchars($row['employee_id']) ?>
            </div>
        </div>

        <!-- Employment Information -->
        <h5 class="section-title"><i class="fas fa-briefcase me-2"></i>Employment Information</h5>
        <div class="row">
            <div class="col-md-6">
                <div class="info-row">
                    <span class="label">Position:</span>
                    <span class="value"><?= htmlspecialchars($row['position'] ?? 'Not specified') ?></span>
                </div>
                <div class="info-row">
                    <span class="label">Department:</span>
                    <span class="value"><?= htmlspecialchars($row['department'] ?? 'Not specified') ?></span>
                </div>
            </div>
            <div class="col-md-6">
                <div class="info-row">
                    <span class="label">Status:</span>
                    <span class="value">
                        <?php 
                        $status = $row['status'] ?? 'Unknown';
                        $status_class = $status === 'Active' ? 'text-success' : 'text-warning';
                        ?>
                        <span class="<?= $status_class ?>">
                            <i class="fas fa-circle me-1" style="font-size: 0.7em;"></i>
                            <?= htmlspecialchars($status) ?>
                        </span>
                    </span>
                </div>
                <div class="info-row">
                    <span class="label">Date Hired:</span>
                    <span class="value"><?= htmlspecialchars($row['date_hired'] ?? 'Not specified') ?></span>
                </div>
            </div>
        </div>

        <!-- Personal Information -->
        <h5 class="section-title"><i class="fas fa-user me-2"></i>Personal Information</h5>
        <div class="row">
            <div class="col-md-6">
                <div class="info-row">
                    <span class="label">Date of Birth:</span>
                    <span class="value"><?= htmlspecialchars($row['date_of_birth'] ?? 'Not specified') ?></span>
                </div>
                <div class="info-row">
                    <span class="label">Gender:</span>
                    <span class="value"><?= htmlspecialchars($row['gender'] ?? 'Not specified') ?></span>
                </div>
                <div class="info-row">
                    <span class="label">Civil Status:</span>
                    <span class="value"><?= htmlspecialchars($row['civil_status'] ?? 'Not specified') ?></span>
                </div>
            </div>
            <div class="col-md-6">
                <div class="info-row">
                    <span class="label">Contact Number:</span>
                    <span class="value"><?= htmlspecialchars($row['contact_number'] ?? 'Not specified') ?></span>
                </div>
                <div class="info-row">
                    <span class="label">Email:</span>
                    <span class="value"><?= htmlspecialchars($row['email'] ?? 'Not specified') ?></span>
                </div>
            </div>
        </div>

        <!-- Address -->
        <div class="info-row">
            <span class="label">Address:</span>
            <span class="value"><?= htmlspecialchars($row['address'] ?? 'Not specified') ?></span>
        </div>

        <!-- Emergency Contact -->
        <h5 class="section-title"><i class="fas fa-phone-alt me-2"></i>Emergency Contact</h5>
        <div class="row">
            <div class="col-md-6">
                <div class="info-row">
                    <span class="label">Contact Name:</span>
                    <span class="value"><?= htmlspecialchars($row['emergency_name'] ?? 'Not specified') ?></span>
                </div>
            </div>
            <div class="col-md-6">
                <div class="info-row">
                    <span class="label">Contact Number:</span>
                    <span class="value"><?= htmlspecialchars($row['emergency_contact'] ?? 'Not specified') ?></span>
                </div>
            </div>
        </div>
    </div>
 <div class="card-footer text-center">
    <!-- Palitan ang line na ito -->
    <button onclick="goBack()" class="btn btn-secondary">
        <i class="fas fa-arrow-left me-2"></i>Back
    </button>
    
    <a href="update_employee.php?employee_id=<?= $row['employee_id'] ?>" class="btn btn-primary">
        <i class="fas fa-edit me-2"></i>Edit Employee
    </a>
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

<?php $connection->close(); ?>