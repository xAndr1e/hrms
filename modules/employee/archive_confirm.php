<?php
// archive_confirm.php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Validate and sanitize the employee_id
$employee_id = filter_input(INPUT_GET, 'employee_id', FILTER_VALIDATE_INT);

if (!$employee_id || $employee_id <= 0) {
    die("Invalid Employee ID.");
}

$success_message = "";
$error_message = "";
$employee_info = [];

// Fetch employee basic info for confirmation
$stmt = $connection->prepare("SELECT employee_id, first_name, last_name, middle, position, department FROM em_employee WHERE employee_id = ?");
$stmt->bind_param("i", $employee_id);
$stmt->execute();
$result = $stmt->get_result();
$employee_info = $result->fetch_assoc();
$stmt->close();

if (!$employee_info) {
    die("Employee not found.");
}

// Check if employee has data in other tables
$has_personal_info = $connection->query("SELECT COUNT(*) as count FROM em_personal_info WHERE employee_id = $employee_id")->fetch_assoc()['count'];
$has_documents = $connection->query("SELECT COUNT(*) as count FROM em_document_management WHERE employee_id = $employee_id")->fetch_assoc()['count'];
$has_history = $connection->query("SELECT COUNT(*) as count FROM em_employee_history WHERE employee_id = $employee_id")->fetch_assoc()['count'];
$has_user_account = $connection->query("SELECT COUNT(*) as count FROM user_accountss WHERE employee_id = '$employee_id'")->fetch_assoc()['count'];

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['confirm_archive'])) {
    $archive_reason = trim($_POST['archive_reason'] ?? '');
    
    if (empty($archive_reason)) {
        $error_message = "Please provide a reason for archiving.";
    } else {
        // Start transaction
        $connection->begin_transaction();
        
        try {
            // 1. Archive em_personal_info
            if ($has_personal_info > 0) {
                $stmt = $connection->prepare("
                    INSERT INTO em_personal_info_archive 
                    (personal_id, employee_id, date_of_birth, gender, civil_status, contact_number, email, address, emergency_name, emergency_contact, archive_reason, archived_date)
                    SELECT personal_id, employee_id, date_of_birth, gender, civil_status, contact_number, email, address, emergency_name, emergency_contact, ?, NOW()
                    FROM em_personal_info 
                    WHERE employee_id = ?
                ");
                $stmt->bind_param("si", $archive_reason, $employee_id);
                $stmt->execute();
                $stmt->close();
            }
            
            // 2. Archive em_document_management
            if ($has_documents > 0) {
                $stmt = $connection->prepare("
                    INSERT INTO em_document_management_archive 
                    (document_id, employee_id, educational_attainment, certificate_type, training, license_no, sss, pag_ibig, philhealth, nbi_clearance, police_clearance, baranggay_clearance, date_uploaded, pdf_file, archive_reason, archived_date)
                    SELECT document_id, employee_id, educational_attainment, certificate_type, training, license_no, sss, pag_ibig, philhealth, nbi_clearance, police_clearance, baranggay_clearance, date_uploaded, pdf_file, ?, NOW()
                    FROM em_document_management 
                    WHERE employee_id = ?
                ");
                $stmt->bind_param("si", $archive_reason, $employee_id);
                $stmt->execute();
                $stmt->close();
            }
            
            // 3. Archive em_employee_history
            if ($has_history > 0) {
                $stmt = $connection->prepare("
                    INSERT INTO em_employee_history_archive 
                    (history_id, employee_id, company_name, position, department, start_date, end_date, reason_for_leaving, archive_reason, archived_date)
                    SELECT history_id, employee_id, company_name, position, department, start_date, end_date, reason_for_leaving, ?, NOW()
                    FROM em_employee_history 
                    WHERE employee_id = ?
                ");
                $stmt->bind_param("si", $archive_reason, $employee_id);
                $stmt->execute();
                $stmt->close();
            }
            
            // 4. Update em_employee status
            $stmt = $connection->prepare("UPDATE em_employee SET status = 'Archived' WHERE employee_id = ?");
            $stmt->bind_param("i", $employee_id);
            $stmt->execute();
            $stmt->close();
            
            // 5. Update user_accountss archive_status
            if ($has_user_account > 0) {
                $stmt = $connection->prepare("UPDATE user_accountss SET archive_status = 1 WHERE employee_id = ?");
                $stmt->bind_param("s", $employee_id);
                $stmt->execute();
                $stmt->close();
            }
            
            // 6. Delete from original tables
            if ($has_personal_info > 0) {
                $connection->query("DELETE FROM em_personal_info WHERE employee_id = $employee_id");
            }
            if ($has_documents > 0) {
                $connection->query("DELETE FROM em_document_management WHERE employee_id = $employee_id");
            }
            if ($has_history > 0) {
                $connection->query("DELETE FROM em_employee_history WHERE employee_id = $employee_id");
            }
            
            // Commit transaction
            $connection->commit();
            $success_message = "Employee and all related records have been successfully archived!";
            
        } catch (Exception $e) {
            // Rollback transaction on error
            $connection->rollback();
            $error_message = "Error archiving employee: " . $e->getMessage();
        }
    }
}

$connection->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Archive Employee - HRMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #0f0f23, #1a1a2e);
            color: white;
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            max-width: 800px;
        }
        .card {
            background: #252545;
            border: 1px solid #3a3a5c;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.5);
        }
        .card-header {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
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
            border-color: #e74c3c;
            color: white;
            box-shadow: 0 0 0 0.2rem rgba(231, 76, 60, 0.25);
        }
        .form-label {
            color: #b8b8d4;
            font-weight: 600;
        }
        .btn-danger {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
            border: none;
        }
        .btn-danger:hover {
            background: linear-gradient(135deg, #c0392b, #a93226);
            transform: translateY(-2px);
        }
        .employee-info {
            background: #d8d8ddff;
            border: 1px solid #3a3a5c;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .data-summary {
            background: #c2c2caff;
            border: 1px solid #3a3a5c;
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }
        .data-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #3a3a5c;
        }
        .data-item:last-child {
            border-bottom: none;
        }
        .warning-box {
            background: linear-gradient(135deg, #f39c12, #e67e22);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
        }
        .required-field::after {
            content: " *";
            color: #ff4757;
        }
    </style>
</head>
<body>
<div class="container mt-4">
    <div class="card shadow-lg">
        <div class="card-header">
            <h3 class="mb-0"><i class="fas fa-archive me-2"></i>Archive Employee</h3>
        </div>
        <div class="card-body">
            <?php if ($success_message): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($success_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    <div class="mt-3">
                        <a href="total_employees.php" class="btn btn-success me-2">
                            <i class="fas fa-users me-2"></i>Back to Employees
                        </a>
                        <a href="archive_list.php" class="btn btn-info">
                            <i class="fas fa-archive me-2"></i>View Archives
                        </a>
                    </div>
                </div>
            <?php elseif (!$success_message): ?>
            
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <div class="warning-box">
                <h4><i class="fas fa-exclamation-triangle me-2"></i>Warning</h4>
                <p class="mb-0">You are about to archive an employee. This action will:</p>
                <ul class="mb-0">
                    <li>Move ALL employee data to archive tables</li>
                    <li>Change employee status to 'Archived'</li>
                    <li>Remove records from active tables</li>
                    <li>Deactivate user account (if exists)</li>
                    <li><strong>This action cannot be undone!</strong></li>
                </ul>
            </div>

            <div class="employee-info">
                <h5>Employee Information</h5>
                <div class="row">
                    <div class="col-md-6">
                        <strong>Employee ID:</strong> <?= htmlspecialchars($employee_info['employee_id']) ?>
                    </div>
                    <div class="col-md-6">
                        <strong>Name:</strong> <?= htmlspecialchars($employee_info['first_name'] . ' ' . $employee_info['last_name']) ?>
                    </div>
                </div>
                <div class="row mt-2">
                    <div class="col-md-6">
                        <strong>Position:</strong> <?= htmlspecialchars($employee_info['position']) ?>
                    </div>
                    <div class="col-md-6">
                        <strong>Department:</strong> <?= htmlspecialchars($employee_info['department']) ?>
                    </div>
                </div>
            </div>

            <div class="data-summary">
                <h5>Data to be Archived</h5>
                <div class="data-item">
                    <span>Personal Information</span>
                    <span class="badge bg-<?= $has_personal_info > 0 ? 'success' : 'secondary' ?>">
                        <?= $has_personal_info > 0 ? 'Yes' : 'No data' ?>
                    </span>
                </div>
                <div class="data-item">
                    <span>Documents & Certificates</span>
                    <span class="badge bg-<?= $has_documents > 0 ? 'success' : 'secondary' ?>">
                        <?= $has_documents > 0 ? 'Yes' : 'No data' ?>
                    </span>
                </div>
                <div class="data-item">
                    <span>Employment History</span>
                    <span class="badge bg-<?= $has_history > 0 ? 'success' : 'secondary' ?>">
                        <?= $has_history > 0 ? 'Yes' : 'No data' ?>
                    </span>
                </div>
                <div class="data-item">
                    <span>User Account</span>
                    <span class="badge bg-<?= $has_user_account > 0 ? 'success' : 'secondary' ?>">
                        <?= $has_user_account > 0 ? 'Yes' : 'No account' ?>
                    </span>
                </div>
            </div>

            <form method="post">
                <div class="mb-3">
                    <label class="form-label required-field">Reason for Archiving</label>
                    <textarea class="form-control" name="archive_reason" rows="4" 
                              placeholder="Please provide the reason for archiving this employee (e.g., resigned, terminated, end of contract, etc.)..." 
                              required maxlength="500"></textarea>
                    <div class="form-text text-muted">Maximum 500 characters</div>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <a href="total_employees.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Cancel
                    </a>
                    <button type="submit" name="confirm_archive" class="btn btn-danger">
                        <i class="fas fa-archive me-2"></i>Confirm Archive
                    </button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>