<?php
include 'db.php';
$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

$base = "/hrms/modules/employee";

// Handle form submission
$success_message = "";
$error_message = "";

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get and validate input
    $employee_id = filter_input(INPUT_POST, 'employee_id', FILTER_VALIDATE_INT);
    $date_of_birth = $_POST['date_of_birth'] ?? '';
    $gender = trim($_POST['gender'] ?? '');
    $civil_status = trim($_POST['civil_status'] ?? '');
    $contact_number = trim($_POST['contact_number'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $emergency_name = trim($_POST['emergency_name'] ?? '');
    $emergency_contact = trim($_POST['emergency_contact'] ?? '');

    // Validate required fields
    if (!$employee_id || $employee_id <= 0) {
        $error_message = "Please enter a valid Employee ID.";
    } elseif (empty($date_of_birth) || empty($gender) || empty($civil_status) || 
               empty($contact_number) || empty($address) || empty($emergency_name) || 
               empty($emergency_contact)) {
        $error_message = "Please fill in all required fields.";
    } else {
        // Check if Employee ID exists in main employee table
        $check_main_stmt = $connection->prepare("SELECT employee_id FROM em_employee WHERE employee_id = ?");
        $check_main_stmt->bind_param("i", $employee_id);
        $check_main_stmt->execute();
        $main_result = $check_main_stmt->get_result();
        
        if ($main_result->num_rows === 0) {
            $error_message = "Error: Employee ID $employee_id does not exist in the system. Please add the employee first.";
        } else {
            // Check if personal info already exists for this Employee ID
            $check_stmt = $connection->prepare("SELECT personal_id FROM em_personal_info WHERE employee_id = ?");
            $check_stmt->bind_param("i", $employee_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                $error_message = "Error: Personal information for Employee ID $employee_id already exists. Please use the update function instead.";
            } else {
                // Insert into database - note: email is NOT NULL in your table
                $stmt = $connection->prepare("INSERT INTO em_personal_info 
                    (employee_id, date_of_birth, gender, civil_status, contact_number, email, address, emergency_name, emergency_contact) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                
                if ($stmt) {
                    // Provide empty string if email is not provided (since email is NOT NULL in your table)
                    $email = empty($email) ? '' : $email;
                    
                    $stmt->bind_param("issssssss", $employee_id, $date_of_birth, $gender, $civil_status, $contact_number, 
                                     $email, $address, $emergency_name, $emergency_contact);

                    if ($stmt->execute()) {
                        $success_message = "Personal information added successfully!";
                        // Clear form fields
                        $_POST = array();
                    } else {
                        $error_message = "Error adding personal information: " . $stmt->error;
                    }
                    $stmt->close();
                } else {
                    $error_message = "Error preparing statement: " . $connection->error;
                }
            }
            $check_stmt->close();
        }
        $check_main_stmt->close();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Add Personal Information - HRMS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/hrms/public/styles/header.css">
    <link rel="stylesheet" href="/hrms/public/styles/sidebar.css">
    <link rel="icon" href="<?= $base ?>/img/k.png" type="image/png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

    <style>
        .main-content { margin-left: 250px; padding: 40px; }
        .page-title h2 { font-size: 32px; font-weight: bold; color: #333; margin-bottom: 20px; }
        
        .card-box { 
            background: #fff; 
            border-radius: 12px; 
            padding: 30px; 
            box-shadow: 0 0 10px rgba(0,0,0,0.1); 
            max-width: 800px; 
            margin: 0 auto; 
        }
        
        .form-label { 
            font-weight: 600; 
            color: #333; 
            margin-bottom: 8px; 
        }
        
        .form-control {
            border-radius: 8px;
            border: 1px solid #ddd;
            padding: 10px 12px;
            transition: 0.3s;
        }
        
        .form-control:focus {
            border-color: #007bff;
            box-shadow: 0 0 0 0.2rem rgba(0,123,255,.25);
        }
        
        .btn { 
            border-radius: 20px; 
            padding: 10px 25px; 
            font-weight: 600; 
        }
        
        .btn-primary { 
            background-color: #007bff; 
            border: none; 
        }
        
        .btn-primary:hover { 
            background-color: #0056b3; 
        }
        
        .btn-secondary { 
            background-color: #6c757d; 
            border: none; 
        }
        
        .btn-secondary:hover { 
            background-color: #565e64; 
        }
        
        .action-buttons {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 30px;
        }
        
        .alert {
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .required-field::after {
            content: " *";
            color: #dc3545;
        }
        
        .existing-record-alert {
            background-color: #fff3cd;
            border-color: #ffeaa7;
            color: #856404;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        @media (max-width: 768px) { 
            .main-content { margin-left: 0; padding: 20px; } 
            .action-buttons {
                flex-direction: column;
            }
            .btn {
                width: 100%;
            }
        }
    </style>
</head>
<body>
<?php
    include_once('../../public/partials/header.php');
    include_once('../../public/partials/sidebar.php');
?>

<div class="main-content">
    <div class="page-title">
        <h2><i class="fas fa-user-plus me-2"></i>Add Personal Information</h2>
    </div>

    <div class="card-box">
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

        <div class="existing-record-alert">
            <i class="fas fa-info-circle me-2"></i>
            <strong>Note:</strong> 
            <ul class="mb-0 mt-2">
                <li>Employee ID must already exist in the main employee records</li>
                <li>Each Employee ID can only have one personal information record</li>
                <li>If the Employee ID already has personal info, please use the Update function instead</li>
                <li>Email field is required in the database</li>
            </ul>
        </div>

        <form action="add_info.php" method="post">
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="employee_id" class="form-label required-field">Employee ID</label>
                    <input type="number" class="form-control" id="employee_id" name="employee_id" 
                           value="<?= isset($_POST['employee_id']) ? htmlspecialchars($_POST['employee_id']) : '' ?>" 
                           required
                           placeholder="Enter employee ID"
                           min="1">
                    <div class="form-text">Enter an existing Employee ID from the main employee records.</div>
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="date_of_birth" class="form-label required-field">Date of Birth</label>
                    <input type="date" class="form-control" id="date_of_birth" name="date_of_birth"
                           value="<?= isset($_POST['date_of_birth']) ? htmlspecialchars($_POST['date_of_birth']) : '' ?>"
                           required
                           max="<?= date('Y-m-d'); ?>">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="gender" class="form-label required-field">Gender</label>
                    <select class="form-control" id="gender" name="gender" required>
                        <option value="">Select Gender</option>
                        <option value="Male" <?= (isset($_POST['gender']) && $_POST['gender'] === 'Male') ? 'selected' : '' ?>>Male</option>
                        <option value="Female" <?= (isset($_POST['gender']) && $_POST['gender'] === 'Female') ? 'selected' : '' ?>>Female</option>
                        <option value="Other" <?= (isset($_POST['gender']) && $_POST['gender'] === 'Other') ? 'selected' : '' ?>>Other</option>
                    </select>
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="civil_status" class="form-label required-field">Civil Status</label>
                    <select class="form-control" id="civil_status" name="civil_status" required>
                        <option value="">Select Civil Status</option>
                        <option value="Single" <?= (isset($_POST['civil_status']) && $_POST['civil_status'] === 'Single') ? 'selected' : '' ?>>Single</option>
                        <option value="Married" <?= (isset($_POST['civil_status']) && $_POST['civil_status'] === 'Married') ? 'selected' : '' ?>>Married</option>
                        <option value="Divorced" <?= (isset($_POST['civil_status']) && $_POST['civil_status'] === 'Divorced') ? 'selected' : '' ?>>Divorced</option>
                        <option value="Widowed" <?= (isset($_POST['civil_status']) && $_POST['civil_status'] === 'Widowed') ? 'selected' : '' ?>>Widowed</option>
                    </select>
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="contact_number" class="form-label required-field">Contact Number</label>
                    <input type="text" class="form-control" id="contact_number" name="contact_number"
                           value="<?= isset($_POST['contact_number']) ? htmlspecialchars($_POST['contact_number']) : '' ?>"
                           required
                           placeholder="Enter contact number"
                           maxlength="20">
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="email" class="form-label required-field">Email</label>
                    <input type="email" class="form-control" id="email" name="email"
                           value="<?= isset($_POST['email']) ? htmlspecialchars($_POST['email']) : '' ?>"
                           required
                           placeholder="Enter email address"
                           maxlength="255">
                    <div class="form-text text-warning">Email is required in the database.</div>
                </div>
            </div>

            <div class="mb-3">
                <label for="address" class="form-label required-field">Address</label>
                <textarea class="form-control" id="address" name="address" rows="3"
                          required
                          placeholder="Enter complete address"
                          maxlength="255"><?= isset($_POST['address']) ? htmlspecialchars($_POST['address']) : '' ?></textarea>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="emergency_name" class="form-label required-field">Emergency Contact Name</label>
                    <input type="text" class="form-control" id="emergency_name" name="emergency_name"
                           value="<?= isset($_POST['emergency_name']) ? htmlspecialchars($_POST['emergency_name']) : '' ?>"
                           required
                           placeholder="Enter emergency contact name"
                           maxlength="20">
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="emergency_contact" class="form-label required-field">Emergency Contact Number</label>
                    <input type="text" class="form-control" id="emergency_contact" name="emergency_contact"
                           value="<?= isset($_POST['emergency_contact']) ? htmlspecialchars($_POST['emergency_contact']) : '' ?>"
                           required
                           placeholder="Enter emergency contact number"
                           maxlength="20">
                </div>
            </div>

            <div class="action-buttons">
                <a href="personal_info.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Back to Personal Info
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-2"></i>Add Personal Info
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php $connection->close(); ?>