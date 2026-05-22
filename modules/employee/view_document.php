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

// Get document details by employee_id with employee information
$sql = "SELECT d.*, e.first_name, e.last_name, e.middle, e.position, e.department 
        FROM em_document_management d 
        LEFT JOIN em_employee e ON d.employee_id = e.employee_id 
        WHERE d.employee_id = ? 
        LIMIT 1";

$stmt = $connection->prepare($sql);
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$result = $stmt->get_result();

if (!$result || $result->num_rows === 0) {
    // Show a more helpful error message
    echo "<!DOCTYPE html>
    <html lang='en'>
    <head>
        <meta charset='UTF-8'>
        <title>Document Not Found - HRMS</title>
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
                <h3>No Document Record Found</h3>
                <p>No document record found for Employee ID: $employee_id</p>
                <p>Please add document information first.</p>
            </div>
            <a href='document.php' class='btn btn-secondary me-2'>
                <i class='fas fa-arrow-left me-2'></i>Back to Documents
            </a>
            <a href='add_document.php?employee_id=$employee_id' class='btn btn-primary'>
                <i class='fas fa-plus me-2'></i>Add Document
            </a>
        </div>
    </body>
    </html>";
    exit();
}

$row = $result->fetch_assoc();
$stmt->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>View Document Information - HRMS</title>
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
            min-width: 200px;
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
        .employee-info {
            color: #b8b8d4;
            font-size: 1rem;
            margin-bottom: 20px;
        }
    </style>
</head>
<body>

<div class="card shadow-lg">
    <div class="card-header text-center">
        <h3 class="mb-0"><i class="fas fa-file-alt me-2"></i>Employee Document Information</h3>
        
        <!-- Employee Header -->
        <div class="employee-name mt-3">
            <?= htmlspecialchars($row['first_name'] . ' ' . ($row['middle'] ? $row['middle'] . ' ' : '') . $row['last_name']) ?>
        </div>
        <div class="employee-info">
            Employee ID: <?= htmlspecialchars($employee_id) ?> | 
            Position: <?= htmlspecialchars($row['position'] ?? 'Not specified') ?> | 
            Department: <?= htmlspecialchars($row['department'] ?? 'Not specified') ?>
        </div>
    </div>
    
    <div class="card-body">
        <!-- Education & Training Section -->
        <h5 class="section-title"><i class="fas fa-graduation-cap me-2"></i>Education & Training</h5>
        <div class="info-row">
            <span class="label">Educational Attainment:</span>
            <span class="value"><?= htmlspecialchars($row['educational_attainment'] ?? 'Not specified') ?></span>
        </div>
        <div class="info-row">
            <span class="label">Certificate Type:</span>
            <span class="value"><?= htmlspecialchars($row['certificate_type'] ?? 'Not specified') ?></span>
        </div>
        <div class="info-row">
            <span class="label">Training:</span>
            <span class="value"><?= htmlspecialchars($row['training'] ?? 'Not specified') ?></span>
        </div>
        <div class="info-row">
            <span class="label">License No.:</span>
            <span class="value"><?= htmlspecialchars($row['license_no'] ?? 'Not specified') ?></span>
        </div>

        <!-- Government IDs Section -->
        <h5 class="section-title"><i class="fas fa-id-card me-2"></i>Government IDs & Numbers</h5>
        <div class="row">
            <div class="col-md-4">
                <div class="info-row">
                    <span class="label">SSS Number:</span>
                    <span class="value"><?= htmlspecialchars($row['sss'] ?? 'Not specified') ?></span>
                </div>
            </div>
            <div class="col-md-4">
                <div class="info-row">
                    <span class="label">PAG-IBIG Number:</span>
                    <span class="value"><?= htmlspecialchars($row['pag_ibig'] ?? 'Not specified') ?></span>
                </div>
            </div>
            <div class="col-md-4">
                <div class="info-row">
                    <span class="label">PhilHealth Number:</span>
                    <span class="value"><?= htmlspecialchars($row['philhealth'] ?? 'Not specified') ?></span>
                </div>
            </div>
        </div>

        <!-- Clearances Section -->
        <h5 class="section-title"><i class="fas fa-shield-alt me-2"></i>Clearances</h5>
        <div class="row">
            <div class="col-md-4">
                <div class="info-row">
                    <span class="label">NBI Clearance:</span>
                    <span class="value"><?= htmlspecialchars($row['nbi_clearance'] ?? 'Not specified') ?></span>
                </div>
            </div>
            <div class="col-md-4">
                <div class="info-row">
                    <span class="label">Police Clearance:</span>
                    <span class="value"><?= htmlspecialchars($row['police_clearance'] ?? 'Not specified') ?></span>
                </div>
            </div>
            <div class="col-md-4">
                <div class="info-row">
                    <span class="label">Barangay Clearance:</span>
                    <span class="value"><?= htmlspecialchars($row['baranggay_clearance'] ?? 'Not specified') ?></span>
                </div>
            </div>
        </div>

        <!-- Document Details -->
        <h5 class="section-title"><i class="fas fa-calendar-alt me-2"></i>Document Details</h5>
        <div class="info-row">
            <span class="label">Date Uploaded:</span>
            <span class="value"><?= htmlspecialchars($row['date_uploaded'] ?? 'Not specified') ?></span>
        </div>
    </div>
    <div class="card-footer text-center">
    <!-- Palitan ang line na ito -->
    <button onclick="goBack()" class="btn btn-secondary">
        <i class="fas fa-arrow-left me-2"></i>Back
    </button>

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