<?php
include 'db.php';

// Connect to database
$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Get history ID and validate
if (!isset($_GET['history_id']) || empty($_GET['history_id'])) {
    die("Error: history_id not provided.");
}

$history_id = filter_input(INPUT_GET, 'history_id', FILTER_VALIDATE_INT);
if (!$history_id || $history_id <= 0) {
    die("Error: Invalid history_id.");
}

// Fetch existing data
$sql = "SELECT * FROM em_employee_history WHERE history_id = ?";
$stmt = $connection->prepare($sql);
$stmt->bind_param("i", $history_id);
$stmt->execute();
$result = $stmt->get_result();
$history = $result->fetch_assoc();

if (!$history) {
    die("Error: Record not found.");
}

// Update data when form is submitted
$success_message = "";
$error_message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $employee_id = filter_input(INPUT_POST, 'employee_id', FILTER_VALIDATE_INT);
    $company_name = trim($_POST['company_name'] ?? '');
    $position = trim($_POST['position'] ?? '');
    $department = trim($_POST['department'] ?? '');
    $start_date = $_POST['start_date'] ?? '';
    $end_date = $_POST['end_date'] ?? '';
    $reason_for_leaving = trim($_POST['reason_for_leaving'] ?? '');

    // Validate required fields
    if (!$employee_id || $employee_id <= 0) {
        $error_message = "Please enter a valid Employee ID.";
    } elseif (empty($company_name) || empty($position) || empty($department) || empty($start_date)) {
        $error_message = "Please fill in all required fields.";
    } else {
        // Check if employee exists
        $check_employee = $connection->prepare("SELECT employee_id FROM em_employee WHERE employee_id = ?");
        $check_employee->bind_param("i", $employee_id);
        $check_employee->execute();
        $employee_result = $check_employee->get_result();
        
        if ($employee_result->num_rows === 0) {
            $error_message = "Error: Employee ID $employee_id does not exist in the system.";
        } else {
            // Update record - CORRECTED COLUMN NAMES
            $update_sql = "UPDATE em_employee_history 
                           SET employee_id=?, company_name=?, position=?, department=?, start_date=?, end_date=?, reason_for_leaving=? 
                           WHERE history_id=?";
            $stmt = $connection->prepare($update_sql);
            $stmt->bind_param("issssssi", $employee_id, $company_name, $position, $department, $start_date, $end_date, $reason_for_leaving, $history_id);

            if ($stmt->execute()) {
                $success_message = "Record updated successfully!";
                // Refresh the data
                $stmt->close();
                $stmt = $connection->prepare("SELECT * FROM em_employee_history WHERE history_id = ?");
                $stmt->bind_param("i", $history_id);
                $stmt->execute();
                $result = $stmt->get_result();
                $history = $result->fetch_assoc();
            } else {
                $error_message = "Error updating record: " . $connection->error;
            }
        }
        $check_employee->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Update Employee History - HRMS</title>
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
        }
        .card-header {
            background: linear-gradient(135deg, #9b59b6, #8e44ad);
            border-bottom: 1px solid #3a3a5c;
            border-radius: 15px 15px 0 0 !important;
        }
        .form-control, .form-select {
            background: #1a1a2e;
            border: 1px solid #3a3a5c;
            color: white;
        }
        .form-control:focus, .form-select:focus {
            background: #16213e;
            border-color: #9b59b6;
            color: white;
            box-shadow: 0 0 0 0.2rem rgba(155, 89, 182, 0.25);
        }
        .form-label {
            color: #b8b8d4;
            font-weight: 600;
        }
        .btn-success {
            background: linear-gradient(135deg, #00ff88, #00cc6d);
            border: none;
        }
        .btn-success:hover {
            background: linear-gradient(135deg, #00cc6d, #00aa55);
            transform: translateY(-2px);
        }
        .required-field::after {
            content: " *";
            color: #ff4757;
        }
    </style>
</head>
<body>
<div class="container mt-4">
    <div class="row justify-content-center">
        <div class="col-lg-8">
            <div class="card shadow-lg">
                <div class="card-header">
                    <h3 class="mb-0"><i class="fas fa-history me-2"></i>Update Employee History</h3>
                </div>
                <div class="card-body">
                    <?php if ($success_message): ?>
                        <div class="alert alert-success alert-dismissible fade show" role="alert">
                            <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($success_message) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>
                    
                    <?php if ($error_message): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error_message) ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                    <?php endif; ?>

                    <form method="POST">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label required-field">Employee ID</label>
                                <input type="number" name="employee_id" class="form-control" 
                                       value="<?= htmlspecialchars($history['employee_id']) ?>" 
                                       required min="1">
                                <div class="form-text text-muted">Enter an existing Employee ID</div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label required-field">Company Name</label>
                                <input type="text" name="company_name" class="form-control" 
                                       value="<?= htmlspecialchars($history['company_name']) ?>" 
                                       required maxlength="100">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label required-field">Position</label>
                                <input type="text" name="position" class="form-control" 
                                       value="<?= htmlspecialchars($history['position']) ?>" 
                                       required maxlength="100">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label required-field">Department</label>
                                <input type="text" name="department" class="form-control" 
                                       value="<?= htmlspecialchars($history['department']) ?>" 
                                       required maxlength="100">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label required-field">Start Date</label>
                                <input type="date" name="start_date" class="form-control" 
                                       value="<?= htmlspecialchars($history['start_date']) ?>" 
                                       required max="<?= date('Y-m-d'); ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">End Date</label>
                                <input type="date" name="end_date" class="form-control" 
                                       value="<?= htmlspecialchars($history['end_date']) ?>" 
                                       max="<?= date('Y-m-d'); ?>">
                                <div class="form-text text-muted">Leave empty if currently working</div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Reason for Leaving</label>
                            <textarea name="reason_for_leaving" class="form-control" rows="3" 
                                      maxlength="255"><?= htmlspecialchars($history['reason_for_leaving']) ?></textarea>
                        </div>

                        <div class="d-flex justify-content-between align-items-center">
                            <a href="history.php" class="btn btn-secondary">
                                <i class="fas fa-arrow-left me-2"></i>Back to History
                            </a>
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-save me-2"></i>Update Record
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php $connection->close(); ?>