<?php
include 'db.php';

// Connect to database
$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Get personal_id from URL
if (!isset($_GET['personal_id'])) {
    die("Error: Personal ID not provided.");
}
$personal_id = $_GET['personal_id'];

// Fetch existing data - CORRECTED: using personal_id
$sql = "SELECT * FROM em_personal_info WHERE personal_id = ?";
$stmt = $connection->prepare($sql);
$stmt->bind_param("i", $personal_id);
$stmt->execute();
$result = $stmt->get_result();
$employee = $result->fetch_assoc();

if (!$employee) {
    die("Error: Record not found.");
}

// Update data when form is submitted
$success_message = "";
$error_message = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $employee_id = $_POST['employee_id'];
    $date_of_birth = $_POST['date_of_birth'];
    $gender = $_POST['gender'];
    $civil_status = $_POST['civil_status'];
    $contact_number = $_POST['contact_number'];
    $email = $_POST['email'];
    $address = $_POST['address'];
    $emergency_name = $_POST['emergency_name'];
    $emergency_contact = $_POST['emergency_contact'];

    // Validate employee exists
    $check_sql = "SELECT employee_id FROM em_employee WHERE employee_id = ?";
    $check_stmt = $connection->prepare($check_sql);
    $check_stmt->bind_param("i", $employee_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows === 0) {
        $error_message = "Error: Employee ID $employee_id does not exist.";
    } else {
        // CORRECTED: using personal_id in WHERE clause and including employee_id in update
        $update_sql = "UPDATE em_personal_info 
                       SET employee_id=?, date_of_birth=?, gender=?, civil_status=?, contact_number=?, email=?, address=?, emergency_name=?, emergency_contact=? 
                       WHERE personal_id=?";
        $stmt = $connection->prepare($update_sql);
        $stmt->bind_param("issssssssi", $employee_id, $date_of_birth, $gender, $civil_status, $contact_number, $email, $address, $emergency_name, $emergency_contact, $personal_id);

        if ($stmt->execute()) {
            $success_message = "Record updated successfully!";
            // Refresh data
            $stmt->close();
            $stmt = $connection->prepare("SELECT * FROM em_personal_info WHERE personal_id = ?");
            $stmt->bind_param("i", $personal_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $employee = $result->fetch_assoc();
        } else {
            $error_message = "Error: " . $connection->error;
        }
    }
    $check_stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Update Personal Information - HRMS</title>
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
    </style>
</head>
<body>
<div class="container mt-5">
    <div class="card shadow-lg">
        <div class="card-header">
            <h3 class="mb-0"><i class="fas fa-user-edit me-2"></i>Update Personal Information</h3>
            <p class="mb-0 mt-2">Personal ID: <?= htmlspecialchars($personal_id) ?></p>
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
                        <label class="form-label">Employee ID</label>
                        <input type="number" name="employee_id" class="form-control" 
                               value="<?= htmlspecialchars($employee['employee_id']) ?>" 
                               required min="1">
                        <div class="form-text text-muted">Enter an existing Employee ID</div>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Date of Birth</label>
                        <input type="date" name="date_of_birth" class="form-control" 
                               value="<?= htmlspecialchars($employee['date_of_birth']) ?>" 
                               required max="<?= date('Y-m-d'); ?>">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Gender</label>
                        <select name="gender" class="form-select" required>
                            <option value="Male" <?= $employee['gender'] == 'Male' ? 'selected' : '' ?>>Male</option>
                            <option value="Female" <?= $employee['gender'] == 'Female' ? 'selected' : '' ?>>Female</option>
                            <option value="Other" <?= $employee['gender'] == 'Other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Civil Status</label>
                        <select name="civil_status" class="form-select" required>
                            <option value="Single" <?= $employee['civil_status'] == 'Single' ? 'selected' : '' ?>>Single</option>
                            <option value="Married" <?= $employee['civil_status'] == 'Married' ? 'selected' : '' ?>>Married</option>
                            <option value="Divorced" <?= $employee['civil_status'] == 'Divorced' ? 'selected' : '' ?>>Divorced</option>
                            <option value="Widowed" <?= $employee['civil_status'] == 'Widowed' ? 'selected' : '' ?>>Widowed</option>
                        </select>
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Contact Number</label>
                        <input type="text" name="contact_number" class="form-control" 
                               value="<?= htmlspecialchars($employee['contact_number']) ?>" 
                               required maxlength="20">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Email</label>
                        <input type="email" name="email" class="form-control" 
                               value="<?= htmlspecialchars($employee['email']) ?>" 
                               required maxlength="255">
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Address</label>
                    <textarea name="address" class="form-control" rows="3" required
                              maxlength="255"><?= htmlspecialchars($employee['address']) ?></textarea>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Emergency Contact Name</label>
                        <input type="text" name="emergency_name" class="form-control" 
                               value="<?= htmlspecialchars($employee['emergency_name']) ?>" 
                               required maxlength="20">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Emergency Contact Number</label>
                        <input type="text" name="emergency_contact" class="form-control" 
                               value="<?= htmlspecialchars($employee['emergency_contact']) ?>" 
                               required maxlength="20">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center">
                    <a href="personal_info.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Back to Personal Info
                    </a>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save me-2"></i>Update Information
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php $connection->close(); ?>