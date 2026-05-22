<?php
include 'db.php';

// ✅ Connect to database
$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// ✅ Default sender info (system or admin)
$sender_id = "SYSTEM";
$sender_name = "System Administrator";

// ✅ Handle Notification Sending
$notification_success = "";
$notification_error = "";

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['send_notification'])) {
    $recipient_type = $_POST['recipient_type']; // 'employee' or 'compliance'
    $subject = trim($_POST['subject']);
    $message = trim($_POST['message']);
    $type = $_POST['type'] ?? 'info';
    $priority = $_POST['priority'] ?? 'medium';
    $related_law_id = $_POST['related_law_id'] ?? null;
    $target_employee_id = $_POST['target_employee'] ?? null;

    if (empty($subject) || empty($message)) {
        $notification_error = "Please fill in both subject and message fields.";
    } else {
        $bulk_success = false;
        $success_count = 0;

        if ($recipient_type === 'employee') {
            if (isset($_POST['employee_id'])) {
                // ✅ Single employee
                $recipient_id = $_POST['employee_id'];
                $notification_id = 'NOTIF_' . uniqid();
                $stmt = $connection->prepare("INSERT INTO notifications 
                    (notification_id, sender_id, recipient_id, subject, message, type, status, created_at) 
                    VALUES (?, ?, ?, ?, ?, ?, 'unread', NOW())");
                $stmt->bind_param("ssssss", $notification_id, $sender_id, $recipient_id, $subject, $message, $type);
                
                if ($stmt->execute()) {
                    $success_count = 1;
                }
                $stmt->close();
            } else {
                // ✅ Multiple employees
                $recipients = $_POST['recipients'] ?? [];
                
                if (empty($recipients)) {
                    $notification_error = "Please select at least one employee.";
                } else {
                    foreach ($recipients as $recipient_id) {
                        $multi_notification_id = 'NOTIF_' . uniqid();
                        $stmt = $connection->prepare("INSERT INTO notifications 
                            (notification_id, sender_id, recipient_id, subject, message, type, status, created_at) 
                            VALUES (?, ?, ?, ?, ?, ?, 'unread', NOW())");
                        $stmt->bind_param("ssssss", $multi_notification_id, $sender_id, $recipient_id, $subject, $message, $type);
                        if ($stmt->execute()) {
                            $success_count++;
                        }
                        $stmt->close();
                    }
                    $bulk_success = true;
                }
            }

            if ($success_count > 0) {
                $notification_success = $bulk_success 
                    ? "Notification sent successfully to $success_count employee(s)!" 
                    : "Notification sent successfully to employee!";
            } elseif (empty($notification_error)) {
                $notification_error = "Failed to send notification.";
            }

        } else {
            // ✅ Compliance notification
            $compliance_type = $_POST['compliance_type'] ?? 'compliance_issue';
            
            // Get target employee name if provided
            $target_employee_name = null;
            if ($target_employee_id) {
                $stmt_emp = $connection->prepare("SELECT CONCAT(first_name, ' ', last_name) AS full_name FROM em_employee WHERE employee_id = ?");
                $stmt_emp->bind_param("s", $target_employee_id);
                $stmt_emp->execute();
                $result_emp = $stmt_emp->get_result();
                $target_employee_name = $result_emp->fetch_assoc()['full_name'] ?? null;
                $stmt_emp->close();
            }

            $notification_id = 'COMP_NOTIF_' . uniqid();
            
            $stmt = $connection->prepare("
                INSERT INTO compliance_notifications 
                (notification_id, sender_id, sender_name, target_employee_id, target_employee_name, subject, message, type, status, priority, related_law_id, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'unread', ?, ?, NOW())
            ");
            
            if ($stmt) {
                $stmt->bind_param(
                    "ssssssssss",
                    $notification_id,
                    $sender_id,
                    $sender_name,
                    $target_employee_id,
                    $target_employee_name,
                    $subject,
                    $message,
                    $compliance_type,
                    $priority,
                    $related_law_id
                );

                if ($stmt->execute()) {
                    $notification_success = "Compliance notification sent successfully to Compliance Inbox!";
                } else {
                    $notification_error = "Failed to send compliance notification: " . $stmt->error;
                }
                $stmt->close();
            } else {
                $notification_error = "Failed to prepare compliance notification statement: " . $connection->error;
            }
        }
    }
}

// ✅ Get employee data if specific employee_id is provided
$employee_data = null;
if (isset($_GET['employee_id'])) {
    $employee_id = $_GET['employee_id'];
    $stmt = $connection->prepare("SELECT * FROM em_employee WHERE employee_id = ?");
    $stmt->bind_param("s", $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $employee_data = $result->fetch_assoc();
    $stmt->close();
}

// ✅ Get all employees for bulk sending
$employees = [];
$employees_result = $connection->query("SELECT employee_id, first_name, last_name, department, position 
    FROM em_employee 
    WHERE status != 'Archived' 
    ORDER BY department, last_name, first_name");
if ($employees_result) {
    $employees = $employees_result->fetch_all(MYSQLI_ASSOC);
}

// ✅ Get laws for compliance notifications
$laws = [];
$laws_result = $connection->query("SELECT compliance_id, law_title FROM calm_labor_law_compliance ORDER BY law_title");
if ($laws_result) {
    $laws = $laws_result->fetch_all(MYSQLI_ASSOC);
}

$connection->close();
?>


<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Send Notification - Kupal University</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #061868;
            --secondary-color: #0d1f5e;
            --accent-color: #4895ef;
            --success-color: #4cc9f0;
            --danger-color: #f72585;
            --warning-color: #ffa502;
            --light-color: #f8f9fa;
            --dark-color: #212529;
            --border-radius: 12px;
            --box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            --transition: all 0.3s ease;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #e4edf5 100%);
            color: var(--dark-color);
            min-height: 100vh;
            margin: 0;
            padding: 20px;
        }
        
        .notification-container {
            max-width: 1000px;
            margin: 0 auto;
        }
        
        .header-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 30px;
            margin-bottom: 25px;
            box-shadow: var(--box-shadow);
            border-left: 4px solid var(--primary-color);
        }
        
        .page-title {
            color: var(--primary-color);
            font-weight: 700;
            margin-bottom: 10px;
        }
        
        .page-subtitle {
            color: #6c757d;
            margin-bottom: 0;
        }
        
        .form-card {
            background: white;
            border-radius: var(--border-radius);
            padding: 30px;
            margin-bottom: 25px;
            box-shadow: var(--box-shadow);
        }
        
        .form-label {
            font-weight: 600;
            color: var(--dark-color);
            margin-bottom: 8px;
        }
        
        .form-control, .form-select {
            border: 2px solid #e9ecef;
            border-radius: 8px;
            padding: 12px 15px;
            transition: var(--transition);
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--accent-color);
            box-shadow: 0 0 0 0.25rem rgba(67, 97, 238, 0.15);
        }
        
        .character-count {
            font-size: 0.8rem;
            color: #6c757d;
            margin-top: 5px;
        }
        
        .character-count.warning {
            color: var(--warning-color);
        }
        
        .character-count.danger {
            color: var(--danger-color);
        }
        
        .notification-preview {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            border-left: 4px solid var(--accent-color);
            margin-top: 20px;
        }
        
        .btn-send {
            background: linear-gradient(to right, var(--primary-color), var(--secondary-color));
            border: none;
            border-radius: 8px;
            padding: 12px 30px;
            font-weight: 600;
            transition: var(--transition);
            color: white;
        }
        
        .btn-send:hover {
            background: linear-gradient(to right, var(--secondary-color), var(--primary-color));
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(67, 97, 238, 0.4);
            color: white;
        }
        
        .btn-secondary {
            background: #6c757d;
            border: none;
            border-radius: 8px;
            padding: 12px 25px;
            font-weight: 600;
            transition: var(--transition);
        }
        
        .btn-secondary:hover {
            background: #5a6268;
            transform: translateY(-2px);
        }
        
        .alert {
            border-radius: 10px;
            border: none;
            padding: 15px 20px;
        }
        
        .alert-success {
            background-color: rgba(76, 201, 240, 0.1);
            color: #0a7ea3;
            border-left: 4px solid var(--success-color);
        }
        
        .alert-danger {
            background-color: rgba(247, 37, 133, 0.1);
            color: var(--danger-color);
            border-left: 4px solid var(--danger-color);
        }
        
        .employee-selection {
            max-height: 300px;
            overflow-y: auto;
            border: 1px solid #e9ecef;
            border-radius: 8px;
            padding: 15px;
        }
        
        .employee-card {
            border: 1px solid #e9ecef;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 10px;
            transition: var(--transition);
            cursor: pointer;
        }
        
        .employee-card:hover {
            border-color: var(--accent-color);
            background-color: rgba(67, 97, 238, 0.05);
        }
        
        .employee-card.selected {
            border-color: var(--primary-color);
            background-color: rgba(67, 97, 238, 0.1);
        }
        
        .department-badge {
            font-size: 0.75rem;
            padding: 4px 8px;
            border-radius: 12px;
            background: var(--primary-color);
            color: white;
        }
        
        .quick-templates {
            margin-top: 20px;
        }
        
        .template-btn {
            margin: 5px;
            font-size: 0.85rem;
        }
        
        .recipient-type-selector {
            display: flex;
            gap: 15px;
            margin-bottom: 20px;
        }
        
        .recipient-option {
            flex: 1;
            text-align: center;
            padding: 15px;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .recipient-option:hover {
            border-color: var(--accent-color);
        }
        
        .recipient-option.selected {
            background: rgba(67, 97, 238, 0.1);
            border-color: var(--accent-color);
        }
        
        .recipient-option h5 {
            margin: 0 0 8px 0;
            font-size: 16px;
        }
        
        .recipient-option p {
            margin: 0;
            font-size: 12px;
            color: #6c757d;
        }
        
        .compliance-fields {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 20px;
            margin-top: 15px;
            border-left: 4px solid var(--warning-color);
        }
        
        .target-employee-card {
            background: rgba(255, 193, 7, 0.1);
            border: 2px dashed #ffc107;
            border-radius: 8px;
            padding: 15px;
            margin-top: 10px;
        }
        
        @media (max-width: 768px) {
            .notification-container {
                padding: 10px;
            }
            
            .header-card, .form-card {
                padding: 20px;
            }
            
            .btn-send, .btn-secondary {
                width: 100%;
                margin-bottom: 10px;
            }
            
            .recipient-type-selector {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="notification-container">
        <!-- Header -->
        <div class="header-card">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="page-title">
                        <i class="fas fa-bell me-2"></i>Send Notification
                    </h1>
                    <p class="page-subtitle">Send notifications to employees or compliance department</p>
                </div>
                <a href="total_employees.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Back to Employees
                </a>
            </div>
        </div>

        <!-- Notification Messages -->
        <?php if ($notification_success): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?= $notification_success ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($notification_error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i><?= $notification_error ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Notification Form -->
        <div class="form-card">
            <form id="notificationForm" action="" method="POST">
                <input type="hidden" name="send_notification" value="1">
                
                <!-- Recipient Type Selection -->
                <div class="recipient-type-selector">
                    <div class="recipient-option selected" data-type="employee">
                        <h5><i class="fas fa-user me-2"></i>Employee</h5>
                        <p>Send to individual employee</p>
                    </div>
                    <div class="recipient-option" data-type="compliance">
                        <h5><i class="fas fa-balance-scale me-2"></i>Compliance Department</h5>
                        <p>Send to compliance inbox</p>
                    </div>
                </div>
                <input type="hidden" name="recipient_type" id="recipient_type" value="employee">

                <!-- Employee Selection (shown by default) -->
                <div id="employee_fields">
                    <div class="row mb-4">
                        <div class="col-12">
                            <h5 class="mb-3"><i class="fas fa-users me-2"></i>Select Recipients</h5>
                            
                            <?php if (isset($_GET['employee_id']) && $employee_data): ?>
                                <!-- Single Employee Mode -->
                                <div class="mb-3">
                                    <label class="form-label">Selected Employee</label>
                                    <input type="hidden" name="employee_id" value="<?= $employee_data['employee_id'] ?>">
                                    <div class="employee-card selected">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <div>
                                                <strong><?= htmlspecialchars($employee_data['first_name'] . ' ' . $employee_data['last_name']) ?></strong>
                                                <br>
                                                <small class="text-muted">
                                                    ID: <?= htmlspecialchars($employee_data['employee_id']) ?> | 
                                                    Position: <?= htmlspecialchars($employee_data['position']) ?>
                                                </small>
                                            </div>
                                            <span class="department-badge"><?= htmlspecialchars($employee_data['department']) ?></span>
                                        </div>
                                    </div>
                                </div>
                            <?php else: ?>
                                <!-- Multiple Employees Mode -->
                                <div class="mb-3">
                                    <label class="form-label">Select Employees</label>
                                    <div class="employee-selection">
                                        <?php foreach ($employees as $employee): ?>
                                            <div class="employee-card" onclick="toggleEmployeeSelection(this, '<?= $employee['employee_id'] ?>')">
                                                <div class="form-check">
                                                    <input class="form-check-input employee-checkbox" 
                                                           type="checkbox" 
                                                           name="recipients[]" 
                                                           value="<?= $employee['employee_id'] ?>" 
                                                           id="emp_<?= $employee['employee_id'] ?>">
                                                    <label class="form-check-label w-100" for="emp_<?= $employee['employee_id'] ?>">
                                                        <div class="d-flex justify-content-between align-items-center">
                                                            <div>
                                                                <strong><?= htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']) ?></strong>
                                                                <br>
                                                                <small class="text-muted">
                                                                    ID: <?= htmlspecialchars($employee['employee_id']) ?> | 
                                                                    Position: <?= htmlspecialchars($employee['position']) ?>
                                                                </small>
                                                            </div>
                                                            <span class="department-badge"><?= htmlspecialchars($employee['department']) ?></span>
                                                        </div>
                                                    </label>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="d-flex gap-2 mt-2">
                                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="selectAllEmployees()">
                                            <i class="fas fa-check-circle me-1"></i>Select All
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="deselectAllEmployees()">
                                            <i class="fas fa-times-circle me-1"></i>Deselect All
                                        </button>
                                    </div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Compliance Fields (hidden by default) -->
                <div id="compliance_fields" class="compliance-fields" style="display: none;">
                    <h5 class="mb-3"><i class="fas fa-balance-scale me-2"></i>Compliance Notification Details</h5>
                    
                    <!-- NEW: Target Employee Selection for Compliance -->
                    <div class="row mb-4">
                        <div class="col-12">
                            <label for="target_employee" class="form-label">
                                <i class="fas fa-user-check me-2"></i>Employee Concerned (Required for Contract Actions)
                            </label>
                            <select class="form-select" id="target_employee" name="target_employee" required>
                                <option value="">-- Select Employee --</option>
                                <?php foreach ($employees as $employee): ?>
                                    <option value="<?= $employee['employee_id'] ?>">
                                        <?= htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name'] . ' - ' . $employee['department'] . ' (' . $employee['position'] . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small class="text-muted">Select the employee this compliance notification is about</small>
                            
                            <!-- Target Employee Preview -->
                            <div id="targetEmployeePreview" class="target-employee-card" style="display: none;">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong id="previewEmployeeName"></strong>
                                        <br>
                                        <small class="text-muted" id="previewEmployeeDetails"></small>
                                    </div>
                                    <span class="department-badge" id="previewEmployeeDept"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="notification_priority" class="form-label">Priority Level</label>
                            <select class="form-select" id="notification_priority" name="priority">
                                <option value="low">Low</option>
                                <option value="medium" selected>Medium</option>
                                <option value="high">High</option>
                                <option value="urgent">Urgent</option>
                            </select>
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label for="related_law_id" class="form-label">Related Law (Optional)</label>
                            <select class="form-select" id="related_law_id" name="related_law_id">
                                <option value="">-- Select Related Law --</option>
                                <?php foreach ($laws as $law): ?>
                                    <option value="<?= $law['compliance_id'] ?>"><?= htmlspecialchars($law['law_title']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="compliance_type" class="form-label">Notification Type</label>
                        <select class="form-select" id="compliance_type" name="compliance_type">
                            <option value="compliance_issue">Compliance Issue</option>
                            <option value="legal_update">Legal Update</option>
                            <option value="policy_violation">Policy Violation</option>
                            <option value="contract_creation">Contract Creation</option>
                            <option value="contract_renewal">Contract Renewal</option>
                            <option value="urgent_compliance">Urgent Compliance Matter</option>
                        </select>
                    </div>
                </div>

                <!-- Notification Content -->
                <div class="row">
                    <div class="col-12">
                        <h5 class="mb-3"><i class="fas fa-edit me-2"></i>Notification Content</h5>
                        
                        <div class="mb-3" id="employee_type_field">
                            <label for="notification_type" class="form-label">Notification Type</label>
                            <select class="form-select" id="notification_type" name="type">
                                <option value="info">Information</option>
                                <option value="warning">Warning</option>
                                <option value="urgent">Urgent</option>
                                <option value="announcement">Announcement</option>
                            </select>
                        </div>
                        
                        <div class="mb-3">
                            <label for="notification_subject" class="form-label">Subject</label>
                            <input type="text" 
                                   class="form-control" 
                                   id="notification_subject" 
                                   name="subject" 
                                   required 
                                   maxlength="100"
                                   placeholder="Enter notification subject">
                            <div class="character-count" id="subjectCount">0/100 characters</div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="notification_message" class="form-label">Message</label>
                            <textarea class="form-control" 
                                      id="notification_message" 
                                      name="message" 
                                      rows="6" 
                                      required
                                      maxlength="500"
                                      placeholder="Enter your notification message here..."></textarea>
                            <div class="character-count" id="messageCount">0/500 characters</div>
                        </div>

                        <!-- Quick Templates -->
                        <div class="quick-templates">
                            <label class="form-label">Quick Templates:</label>
                            <div>
                                <button type="button" class="btn btn-sm btn-outline-primary template-btn" onclick="loadTemplate('contract_renewal')">
                                    Contract Renewal
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-primary template-btn" onclick="loadTemplate('create_contract')">
                                    Create Contract
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-warning template-btn" onclick="loadTemplate('meeting_reminder')">
                                    Meeting Reminder
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-info template-btn" onclick="loadTemplate('general_announcement')">
                                    General Announcement
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger template-btn" onclick="loadTemplate('urgent_notice')">
                                    Urgent Notice
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-success template-btn" onclick="loadTemplate('compliance_issue')">
                                    Compliance Issue
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Preview Section -->
                <div class="row mt-4">
                    <div class="col-12">
                        <h5 class="mb-3"><i class="fas fa-eye me-2"></i>Preview</h5>
                        <div class="notification-preview">
                            <h6 id="previewSubject" class="text-muted mb-2">Subject will appear here</h6>
                            <p id="previewMessage" class="mb-1">Message preview will appear here</p>
                            <small class="text-muted" id="previewType">Type: Information</small>
                            <small class="text-muted d-block" id="previewRecipient">To: Employee</small>
                            <small class="text-muted d-block" id="previewTargetEmployee" style="display: none;"></small>
                        </div>
                    </div>
                </div>

                <!-- Action Buttons -->
                <div class="row mt-4">
                    <div class="col-12">
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-send">
                                <i class="fas fa-paper-plane me-2"></i>Send Notification
                            </button>
                            <button type="button" class="btn btn-secondary" onclick="clearForm()">
                                <i class="fas fa-eraser me-2"></i>Clear Form
                            </button>
                            <button type="button" class="btn btn-outline-secondary" onclick="saveDraft()">
                                <i class="fas fa-save me-2"></i>Save Draft
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Bootstrap & Font Awesome -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/js/all.min.js"></script>

    <script>
    // Employee data for JavaScript - FIXED VERSION
    const employeeData = {};
    <?php foreach ($employees as $employee): ?>
    employeeData["<?= $employee['employee_id'] ?>"] = {
        name: "<?= htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']) ?>",
        department: "<?= htmlspecialchars($employee['department']) ?>",
        position: "<?= htmlspecialchars($employee['position']) ?>"
    };
    <?php endforeach; ?>

    // ===== Recipient Type Selection =====
    document.querySelectorAll('.recipient-option').forEach(option => {
        option.addEventListener('click', function() {
            // Remove selected class from all options
            document.querySelectorAll('.recipient-option').forEach(opt => {
                opt.classList.remove('selected');
            });
            
            // Add selected class to clicked option
            this.classList.add('selected');
            
            // Update hidden field
            const recipientType = this.dataset.type;
            document.getElementById('recipient_type').value = recipientType;
            
            // Toggle fields visibility
            if (recipientType === 'compliance') {
                document.getElementById('employee_fields').style.display = 'none';
                document.getElementById('compliance_fields').style.display = 'block';
                document.getElementById('employee_type_field').style.display = 'none';
                document.getElementById('previewRecipient').textContent = 'To: Compliance Department';
                
                // Show target employee preview
                document.getElementById('previewTargetEmployee').style.display = 'block';
                updateTargetEmployeePreview();
            } else {
                document.getElementById('employee_fields').style.display = 'block';
                document.getElementById('compliance_fields').style.display = 'none';
                document.getElementById('employee_type_field').style.display = 'block';
                document.getElementById('previewRecipient').textContent = 'To: Employee';
                document.getElementById('previewTargetEmployee').style.display = 'none';
            }
            
            updatePreview();
        });
    });

    // ===== Employee Selection Functions =====
    function toggleEmployeeSelection(card, employeeId) {
        const checkbox = card.querySelector('.employee-checkbox');
        checkbox.checked = !checkbox.checked;
        updateCardSelection(card, checkbox.checked);
    }

    function updateCardSelection(card, isSelected) {
        if (isSelected) {
            card.classList.add('selected');
        } else {
            card.classList.remove('selected');
        }
    }

    function selectAllEmployees() {
        document.querySelectorAll('.employee-checkbox').forEach(checkbox => {
            checkbox.checked = true;
            const card = checkbox.closest('.employee-card');
            card.classList.add('selected');
        });
    }

    function deselectAllEmployees() {
        document.querySelectorAll('.employee-checkbox').forEach(checkbox => {
            checkbox.checked = false;
            const card = checkbox.closest('.employee-card');
            card.classList.remove('selected');
        });
    }

    // ===== Target Employee Functions =====
    function updateTargetEmployeePreview() {
        const targetEmployeeId = document.getElementById('target_employee').value;
        const preview = document.getElementById('targetEmployeePreview');
        const employeeName = document.getElementById('previewEmployeeName');
        const employeeDetails = document.getElementById('previewEmployeeDetails');
        const employeeDept = document.getElementById('previewEmployeeDept');
        
        if (targetEmployeeId && employeeData[targetEmployeeId]) {
            const emp = employeeData[targetEmployeeId];
            employeeName.textContent = emp.name;
            employeeDetails.textContent = `ID: ${targetEmployeeId} | Position: ${emp.position}`;
            employeeDept.textContent = emp.department;
            preview.style.display = 'block';
            
            // Update main preview
            document.getElementById('previewTargetEmployee').textContent = `Employee Concerned: ${emp.name}`;
        } else {
            preview.style.display = 'none';
            document.getElementById('previewTargetEmployee').textContent = '';
        }
    }

    // ===== Quick Templates =====
    const templates = {
        contract_renewal: {
            subject: 'Contract Renewal Required',
            message: 'Dear Compliance Team,\n\nPlease process the contract renewal for the selected employee. All necessary documentation has been prepared and is ready for your review.\n\nRequired Actions:\n• Review current contract terms\n• Prepare renewal documentation\n• Schedule compliance review\n• Update employee records\n\nThank you for your prompt attention to this matter.\n\nBest regards,\nHR Department\nKupal University',
            type: 'contract_renewal',
            priority: 'high'
        },
        create_contract: {
            subject: 'New Contract Creation Required',
            message: 'Dear Compliance Team,\n\nA new employment contract needs to be created for the selected employee. Please proceed with the contract creation process following our standard procedures.\n\nRequired Actions:\n• Draft new employment contract\n• Review compliance requirements\n• Prepare onboarding documentation\n• Schedule orientation session\n\nPlease complete this within 3 business days.\n\nBest regards,\nHR Department\nKupal University',
            type: 'contract_creation',
            priority: 'high'
        },
        meeting_reminder: {
            subject: 'Important Meeting Reminder',
            message: 'Dear Employee,\n\nThis is a reminder about the scheduled meeting tomorrow. Please ensure you have prepared the required documents and are available at the specified time.\n\nBest regards,\nHR Department\nKupal University',
            type: 'info'
        },
        general_announcement: {
            subject: 'General Announcement',
            message: 'Dear Employee,\n\nThis is a general announcement regarding important updates. Please take note of the following information.\n\nBest regards,\nHR Department\nKupal University',
            type: 'announcement'
        },
        urgent_notice: {
            subject: 'URGENT: Immediate Attention Required',
            message: 'Dear Employee,\n\nThis is an urgent notification that requires your immediate attention. Please contact the HR department as soon as possible.\n\nBest regards,\nHR Department\nKupal University',
            type: 'urgent'
        },
        compliance_issue: {
            subject: 'Compliance Issue Identified',
            message: 'Compliance Team,\n\nA potential compliance issue has been identified that requires your attention. Please review the matter and take appropriate action.\n\nIssue Details:\n- Description of the issue\n- Potential impact\n- Recommended actions\n\nThank you for your prompt attention to this matter.',
            type: 'compliance_issue',
            priority: 'high'
        }
    };

    function loadTemplate(templateName) {
        const template = templates[templateName];
        if (template) {
            document.getElementById('notification_subject').value = template.subject;
            document.getElementById('notification_message').value = template.message;
            
            // Set type based on recipient
            const recipientType = document.getElementById('recipient_type').value;
            if (recipientType === 'compliance') {
                document.getElementById('compliance_type').value = template.type;
                if (template.priority) {
                    document.getElementById('notification_priority').value = template.priority;
                }
            } else {
                document.getElementById('notification_type').value = template.type;
            }
            
            updateCharacterCounters();
            updatePreview();
        }
    }

    // ===== Character counters and preview =====
    function updateCharacterCounters() {
        const subject = document.getElementById('notification_subject').value;
        const message = document.getElementById('notification_message').value;
        
        // Update subject counter
        const subjectCount = subject.length;
        document.getElementById('subjectCount').textContent = subjectCount + '/100 characters';
        document.getElementById('subjectCount').className = 'character-count ' + (subjectCount > 80 ? (subjectCount >= 100 ? 'danger' : 'warning') : '');
        
        // Update message counter
        const messageCount = message.length;
        document.getElementById('messageCount').textContent = messageCount + '/500 characters';
        document.getElementById('messageCount').className = 'character-count ' + (messageCount > 400 ? (messageCount >= 500 ? 'danger' : 'warning') : '');
    }

    function updatePreview() {
        const subject = document.getElementById('notification_subject').value;
        const message = document.getElementById('notification_message').value;
        const recipientType = document.getElementById('recipient_type').value;
        
        let typeText = '';
        if (recipientType === 'compliance') {
            const typeSelect = document.getElementById('compliance_type');
            typeText = typeSelect.options[typeSelect.selectedIndex].text;
        } else {
            const typeSelect = document.getElementById('notification_type');
            typeText = typeSelect.options[typeSelect.selectedIndex].text;
        }
        
        document.getElementById('previewSubject').textContent = subject || 'Subject will appear here';
        
        // Replace line breaks with <br> tags for HTML display
        const formattedMessage = (message || 'Message preview will appear here').replace(/\n/g, '<br>');
        document.getElementById('previewMessage').innerHTML = formattedMessage;
        
        document.getElementById('previewType').textContent = 'Type: ' + typeText;
        document.getElementById('previewRecipient').textContent = 'To: ' + (recipientType === 'compliance' ? 'Compliance Department' : 'Employee');
    }

    // ===== Form Management =====
    function clearForm() {
        if (confirm('Are you sure you want to clear the form?')) {
            document.getElementById('notificationForm').reset();
            // Reset recipient type to employee
            document.querySelectorAll('.recipient-option').forEach(opt => {
                opt.classList.remove('selected');
                if (opt.dataset.type === 'employee') {
                    opt.classList.add('selected');
                }
            });
            document.getElementById('recipient_type').value = 'employee';
            document.getElementById('employee_fields').style.display = 'block';
            document.getElementById('compliance_fields').style.display = 'none';
            document.getElementById('employee_type_field').style.display = 'block';
            document.getElementById('previewTargetEmployee').style.display = 'none';
            document.getElementById('targetEmployeePreview').style.display = 'none';
            
            updateCharacterCounters();
            updatePreview();
        }
    }

    function saveDraft() {
        const draftData = {
            subject: document.getElementById('notification_subject').value,
            message: document.getElementById('notification_message').value,
            recipient_type: document.getElementById('recipient_type').value,
            type: document.getElementById('recipient_type').value === 'compliance' 
                ? document.getElementById('compliance_type').value 
                : document.getElementById('notification_type').value,
            priority: document.getElementById('notification_priority').value,
            related_law_id: document.getElementById('related_law_id').value,
            target_employee: document.getElementById('target_employee').value
        };
        
        localStorage.setItem('notificationDraft', JSON.stringify(draftData));
        alert('Draft saved successfully!');
    }

    function loadDraft() {
        const savedDraft = localStorage.getItem('notificationDraft');
        if (savedDraft) {
            const draft = JSON.parse(savedDraft);
            if (confirm('A saved draft was found. Would you like to load it?')) {
                document.getElementById('notification_subject').value = draft.subject;
                document.getElementById('notification_message').value = draft.message;
                document.getElementById('recipient_type').value = draft.recipient_type;
                document.getElementById('target_employee').value = draft.target_employee || '';
                
                // Set recipient type UI
                document.querySelectorAll('.recipient-option').forEach(opt => {
                    opt.classList.remove('selected');
                    if (opt.dataset.type === draft.recipient_type) {
                        opt.classList.add('selected');
                    }
                });
                
                // Toggle fields based on recipient type
                if (draft.recipient_type === 'compliance') {
                    document.getElementById('employee_fields').style.display = 'none';
                    document.getElementById('compliance_fields').style.display = 'block';
                    document.getElementById('employee_type_field').style.display = 'none';
                    document.getElementById('compliance_type').value = draft.type;
                    document.getElementById('notification_priority').value = draft.priority;
                    document.getElementById('related_law_id').value = draft.related_law_id;
                    document.getElementById('previewTargetEmployee').style.display = 'block';
                    updateTargetEmployeePreview();
                } else {
                    document.getElementById('employee_fields').style.display = 'block';
                    document.getElementById('compliance_fields').style.display = 'none';
                    document.getElementById('employee_type_field').style.display = 'block';
                    document.getElementById('notification_type').value = draft.type;
                    document.getElementById('previewTargetEmployee').style.display = 'none';
                }
                
                updateCharacterCounters();
                updatePreview();
            }
        }
    }

    // ===== Event listeners =====
    document.addEventListener('DOMContentLoaded', function() {
        // Initialize character counters
        updateCharacterCounters();
        updatePreview();
        
        // Load draft if exists
        loadDraft();
        
        // Add event listeners for real-time updates
        document.getElementById('notification_subject').addEventListener('input', function() {
            updateCharacterCounters();
            updatePreview();
        });
        
        document.getElementById('notification_message').addEventListener('input', function() {
            updateCharacterCounters();
            updatePreview();
        });
        
        document.getElementById('notification_type').addEventListener('change', updatePreview);
        document.getElementById('compliance_type').addEventListener('change', updatePreview);
        document.getElementById('notification_priority').addEventListener('change', updatePreview);
        
        // Target employee change listener
        document.getElementById('target_employee').addEventListener('change', function() {
            updateTargetEmployeePreview();
            updatePreview();
        });
        
        // Form submission validation
        document.getElementById('notificationForm').addEventListener('submit', function(e) {
            const recipientType = document.getElementById('recipient_type').value;
            
            if (recipientType === 'employee') {
                <?php if (!isset($_GET['employee_id'])): ?>
                // Check if at least one employee is selected (for multiple selection mode)
                const selectedEmployees = document.querySelectorAll('input[name="recipients[]"]:checked').length;
                if (selectedEmployees === 0) {
                    e.preventDefault();
                    alert('Please select at least one employee.');
                    return;
                }
                <?php endif; ?>
            } else if (recipientType === 'compliance') {
                // Check if target employee is selected for compliance notifications
                const targetEmployee = document.getElementById('target_employee').value;
                if (!targetEmployee) {
                    e.preventDefault();
                    alert('Please select the employee concerned for this compliance notification.');
                    return;
                }
            }
            
            const subject = document.getElementById('notification_subject').value.trim();
            const message = document.getElementById('notification_message').value.trim();
            
            if (!subject || !message) {
                e.preventDefault();
                alert('Please fill in both subject and message fields.');
                return;
            }
        });
    });
    </script>
</body>
</html>