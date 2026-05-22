<?php
session_start();
include 'db.php';

if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'admin') {
    header("Location: login.php");
    exit;
}

$username = $_SESSION['username'] ?? "Administrator";
$user_id = $_SESSION['user_id'] ?? "N/A";
$admin_id = $_SESSION['employee_id'] ?? null;

// Fetch admin name
if ($admin_id) {
    $stmt = $pdo->prepare("SELECT CONCAT(first_name, ' ', last_name) AS full_name FROM em_employee WHERE employee_id = ?");
    $stmt->execute([$admin_id]);
    $admin_name = $stmt->fetchColumn();
}

// Handle form submission
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register'])) {
    $employee_id = $_POST['employee_id'] ?? '';
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    
    // Validate inputs
    if (empty($employee_id) || empty($email) || empty($password)) {
        $message = "All fields are required!";
        $message_type = "error";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Please enter a valid email address!";
        $message_type = "error";
    } elseif (strlen($password) < 8) {
        $message = "Password must be at least 8 characters long!";
        $message_type = "error";
    } else {
        try {
            // Check if employee already has an account
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_accounts WHERE employee_id = ?");
            $stmt->execute([$employee_id]);
            $account_exists = $stmt->fetchColumn();
            
            if ($account_exists) {
                $message = "This employee already has an account!";
                $message_type = "error";
            } else {
                // Check if email is already taken
                $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_accounts WHERE email = ?");
                $stmt->execute([$email]);
                $email_exists = $stmt->fetchColumn();
                
                if ($email_exists) {
                    $message = "This email address is already registered!";
                    $message_type = "error";
                } else {
                    // Store password as plain text (NO HASHING)
                    $plain_password = $password;
                    
                    // Insert into user_accounts table with plain text password
                    $stmt = $pdo->prepare("INSERT INTO user_accounts (employee_id, email, password) VALUES (?, ?, ?)");
                    $stmt->execute([$employee_id, $email, $plain_password]);
                    
                    $message = "Employee account created successfully!";
                    $message_type = "success";
                    
                    // Refresh the page to update employee list
                    header("Location: employee_registration.php?message=" . urlencode($message) . "&type=" . urlencode($message_type));
                    exit;
                }
            }
        } catch (PDOException $e) {
            $message = "Error: " . $e->getMessage();
            $message_type = "error";
        }
    }
}

// Get message from URL if redirected
if (isset($_GET['message']) && isset($_GET['type'])) {
    $message = $_GET['message'];
    $message_type = $_GET['type'];
}

// Fetch employees without accounts
$stmt = $pdo->prepare("
    SELECT e.* 
    FROM em_employee e 
    LEFT JOIN user_accounts ua ON e.employee_id = ua.employee_id 
    WHERE ua.employee_id IS NULL 
    ORDER BY e.last_name, e.first_name
");
$stmt->execute();
$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Registration Module</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="styles/employee_registration.css">
</head>
<body>
    <div class="container">
        <div class="module-header">
            <a href="index.php" class="btn-return">
                <i class="fas fa-arrow-left"></i>
                <span>Return to Module Selection</span>
            </a>
            
            <h1 class="page-title">
                <i class="fas fa-user-plus"></i> Employee Registration
            </h1>
            
            <div class="user-info">
                <div class="user-avatar">
                    <i class="fas fa-user-shield"></i>
                </div>
                <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($username) ?></span>
                    <span class="user-role">Administrator</span>
                </div>
            </div>
        </div>

        <?php if ($message): ?>
            <div class="notification <?php echo $message_type; ?> show" id="notification">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2 class="card-title"><i class="fas fa-user-plus"></i> Create Employee Account</h2>
            
            <form id="registrationForm" method="POST">
                <input type="hidden" name="register" value="1">
                
                <div class="form-group">
                    <label for="employeeSelect">Select Employee</label>
                    <select id="employeeSelect" name="employee_id" required>
                        <option value="">-- Choose an employee --</option>
                        <?php foreach ($employees as $employee): ?>
                            <option value="<?php echo $employee['employee_id']; ?>" 
                                    data-firstname="<?php echo htmlspecialchars($employee['first_name']); ?>"
                                    data-lastname="<?php echo htmlspecialchars($employee['last_name']); ?>"
                                    data-middle="<?php echo htmlspecialchars($employee['middle'] ?? ''); ?>"
                                    data-position="<?php echo htmlspecialchars($employee['position']); ?>"
                                    data-department="<?php echo htmlspecialchars($employee['department']); ?>"
                                    data-status="<?php echo htmlspecialchars($employee['status']); ?>">
                                <?php echo htmlspecialchars($employee['first_name'] . ' ' . ($employee['middle'] ? $employee['middle'] . ' ' : '') . $employee['last_name'] . ' - ' . $employee['position']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="employee-details-preview" id="employeeDetails" style="display: none;">
                    <div class="detail-card">
                        <h4>Employee Details</h4>
                        <div class="detail-row">
                            <span class="detail-label">Position:</span>
                            <span id="detailPosition"></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Department:</span>
                            <span id="detailDepartment"></span>
                        </div>
                        <div class="detail-row">
                            <span class="detail-label">Status:</span>
                            <span id="detailStatus"></span>
                        </div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="email">Email Address</label>
                    <input type="email" id="email" name="email" required>
                </div>
                
                <div class="form-group">
                    <label for="password">Password</label>
                    <div class="password-field">
                        <input type="password" id="password" name="password" required>
                        <span class="password-toggle" id="passwordToggle">
                            <i class="fas fa-eye"></i>
                        </span>
                    </div>
                    <div class="password-strength">
                        <div class="password-strength-bar" id="passwordStrength"></div>
                    </div>
                </div>
                
                <div class="form-group">
                    <label for="confirmPassword">Confirm Password</label>
                    <input type="password" id="confirmPassword" required>
                </div>
                
                <button type="submit" class="btn btn-block btn-primary">
                    <i class="fas fa-user-check"></i> Create Account
                </button>
            </form>
        </div>
    </div>

    <script>
        // DOM Elements
        const employeeSelect = document.getElementById('employeeSelect');
        const employeeDetails = document.getElementById('employeeDetails');
        const detailPosition = document.getElementById('detailPosition');
        const detailDepartment = document.getElementById('detailDepartment');
        const detailStatus = document.getElementById('detailStatus');
        const email = document.getElementById('email');
        const password = document.getElementById('password');
        const confirmPassword = document.getElementById('confirmPassword');
        const passwordToggle = document.getElementById('passwordToggle');
        const passwordStrength = document.getElementById('passwordStrength');
        const registrationForm = document.getElementById('registrationForm');
        const notification = document.getElementById('notification');

        // Handle employee selection
        employeeSelect.addEventListener('change', function() {
            const selectedOption = this.options[this.selectedIndex];
            const employeeId = selectedOption.value;
            
            if (employeeId) {
                // Get employee data from data attributes
                const firstName = selectedOption.getAttribute('data-firstname');
                const lastName = selectedOption.getAttribute('data-lastname');
                const position = selectedOption.getAttribute('data-position');
                const department = selectedOption.getAttribute('data-department');
                const status = selectedOption.getAttribute('data-status');
                
                // Show employee details
                employeeDetails.style.display = 'block';
                detailPosition.textContent = position;
                detailDepartment.textContent = department;
                detailStatus.textContent = status;
                
                // Generate email based on employee name
                const emailBase = firstName.toLowerCase() + '.' + lastName.toLowerCase();
                email.value = emailBase + '@company.com';
                
                // Generate a secure password
                const generatedPassword = generatePassword();
                password.value = generatedPassword;
                confirmPassword.value = generatedPassword;
                
                // Update password strength
                updatePasswordStrength(generatedPassword);
            } else {
                // Hide employee details if no employee selected
                employeeDetails.style.display = 'none';
                email.value = '';
                password.value = '';
                confirmPassword.value = '';
                passwordStrength.className = 'password-strength-bar';
            }
        });
        
        // Update password strength indicator
        function updatePasswordStrength(pwd) {
            let strength = 0;
            
            // Length check
            if (pwd.length >= 8) strength++;
            if (pwd.length >= 12) strength++;
            
            // Character variety checks
            if (/[a-z]/.test(pwd)) strength++;
            if (/[A-Z]/.test(pwd)) strength++;
            if (/[0-9]/.test(pwd)) strength++;
            if (/[^A-Za-z0-9]/.test(pwd)) strength++;
            
            // Update strength bar
            passwordStrength.className = 'password-strength-bar';
            
            if (strength <= 3) {
                passwordStrength.classList.add('strength-weak');
            } else if (strength <= 5) {
                passwordStrength.classList.add('strength-medium');
            } else {
                passwordStrength.classList.add('strength-strong');
            }
        }

        // Toggle password visibility
        passwordToggle.addEventListener('click', () => {
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            confirmPassword.setAttribute('type', type);
            
            const icon = passwordToggle.querySelector('i');
            icon.className = type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
        });

        // Form submission validation
        registrationForm.addEventListener('submit', (e) => {
            if (!employeeSelect.value) {
                e.preventDefault();
                alert('Please select an employee first');
                return;
            }
            
            if (password.value !== confirmPassword.value) {
                e.preventDefault();
                alert('Passwords do not match');
                return;
            }
            
            if (password.value.length < 8) {
                e.preventDefault();
                alert('Password must be at least 8 characters long');
                return;
            }
        });

        // Password strength real-time update
        password.addEventListener('input', () => {
            updatePasswordStrength(password.value);
        });

        // Initialize the page
        document.addEventListener('DOMContentLoaded', () => {
            // Auto-hide notification after 5 seconds
            if (notification) {
                setTimeout(() => {
                    notification.classList.remove('show');
                }, 5000);
            }
        });
    </script>
</body>
</html>