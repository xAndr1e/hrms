<?php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);

if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Validate and sanitize employee_id
$employee_id = filter_input(INPUT_GET, 'employee_id', FILTER_VALIDATE_INT);
if (!$employee_id || $employee_id <= 0) {
    die("Invalid Employee ID.");
}

$success_message = "";
$error_message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Sanitize and validate input
    $last_name = trim($_POST["last_name"] ?? '');
    $first_name = trim($_POST["first_name"] ?? '');
    $middle = trim($_POST["middle"] ?? '');
    $position = trim($_POST["position"] ?? '');
    $department = trim($_POST["department"] ?? '');
    $status = $_POST["status"] ?? '';
    $date_hired = $_POST["date_hired"] ?? '';

    // Validate required fields
    if (empty($last_name) || empty($first_name) || empty($position) || 
        empty($department) || empty($status) || empty($date_hired)) {
        $error_message = "Please fill in all required fields.";
    } elseif (!in_array($department, ['HR/STAFF', 'FACULTY', 'LIABILITIES'])) {
        $error_message = "Invalid department selected.";
    } elseif (!in_array($status, ['Full-time', 'Part-time', 'Archived'])) {
        $error_message = "Invalid status value. Must be 'Full-time', 'Part-time', or 'Archived'.";
    } else {
        // Update employee record
        $stmt = $connection->prepare("UPDATE em_employee 
            SET last_name=?, first_name=?, middle=?, position=?, department=?, status=?, date_hired=? 
            WHERE employee_id=?");
        $stmt->bind_param("sssssssi", $last_name, $first_name, $middle, $position, $department, $status, $date_hired, $employee_id);

        if ($stmt->execute()) {
            $success_message = "Employee updated successfully!";
            // Refresh employee data
            $stmt->close();
            $stmt = $connection->prepare("SELECT * FROM em_employee WHERE employee_id = ?");
            $stmt->bind_param("i", $employee_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $employee = $result->fetch_assoc();
        } else {
            $error_message = "Error updating employee: " . $stmt->error;
        }
        $stmt->close();
    }
} else {
    // Fetch existing data
    $stmt = $connection->prepare("SELECT * FROM em_employee WHERE employee_id = ?");
    $stmt->bind_param("i", $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $employee = $result->fetch_assoc();

    if (!$employee) {
        die("Employee not found.");
    }
    $stmt->close();
}

$connection->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Update Employee - HRMS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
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
    <div class="card shadow-lg">
        <div class="card-header">
            <h3 class="mb-0"><i class="fas fa-user-edit me-2"></i>Update Employee</h3>
            <p class="mb-0 mt-2">Employee ID: <?= htmlspecialchars($employee_id) ?></p>
        </div>
        <div class="card-body">
            <?php if ($error_message): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error_message) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>

            <form method="post">
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label required-field">Last Name</label>
                        <input type="text" class="form-control" name="last_name" 
                               value="<?= htmlspecialchars($employee['last_name']) ?>" required maxlength="100">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label required-field">First Name</label>
                        <input type="text" class="form-control" name="first_name" 
                               value="<?= htmlspecialchars($employee['first_name']) ?>" required maxlength="100">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Middle Name</label>
                        <input type="text" class="form-control" name="middle" 
                               value="<?= htmlspecialchars($employee['middle']) ?>" maxlength="100">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label required-field">Position</label>
                        <input type="text" class="form-control" name="position" 
                               value="<?= htmlspecialchars($employee['position']) ?>" required maxlength="150">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label required-field">Department</label>
                        <select name="department" class="form-select" required>
                            <option value="">Select Department</option>
                            <option value="HR/STAFF" <?= $employee['department'] === 'HR/STAFF' ? 'selected' : '' ?>>HR/STAFF</option>
                            <option value="FACULTY" <?= $employee['department'] === 'FACULTY' ? 'selected' : '' ?>>FACULTY</option>
                            <option value="LIABILITIES" <?= $employee['department'] === 'LIABILITIES' ? 'selected' : '' ?>>LIABILITIES</option>
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label required-field">Status</label>
                        <select name="status" class="form-select" required>
                            <option value="">Select Status</option>
                            <option value="Full-time" <?= $employee['status'] === 'Full-time' ? 'selected' : '' ?>>Full-time</option>
                            <option value="Part-time" <?= $employee['status'] === 'Part-time' ? 'selected' : '' ?>>Part-time</option>
                            <option value="Archived" <?= $employee['status'] === 'Archived' ? 'selected' : '' ?>>Archived</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label required-field">Date Hired</label>
                        <input type="date" class="form-control" name="date_hired" 
                               value="<?= htmlspecialchars($employee['date_hired']) ?>" required max="<?= date('Y-m-d'); ?>">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <button type="button" onclick="goBack()" class="btn btn-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Back
                    </button>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save me-2"></i>Update Employee
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function goBack() {
    if (document.referrer && document.referrer !== window.location.href) {
        window.history.back();
    } else {
        window.location.href = 'index.php';
    }
}

// ✅ Show SweetAlert and go back if update succeeded
<?php if (!empty($success_message)): ?>
Swal.fire({
    title: 'Success!',
    text: '<?= addslashes($success_message) ?>',
    icon: 'success',
    confirmButtonColor: '#00cc6d',
    confirmButtonText: 'OK'
}).then(() => {
    goBack();
});
<?php endif; ?>
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
