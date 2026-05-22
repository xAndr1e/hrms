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
    $employee_id = $_POST['employee_id'];
    $company_name = $_POST['company_name'];
    $position = $_POST['position'];
    $department = $_POST['department'];
    $start_date = $_POST['start_date'];
    $end_date = $_POST['end_date'];
    $reason_for_leaving = $_POST['reason_for_leaving'];

    // Insert into database
    $stmt = $connection->prepare("INSERT INTO em_employee_history 
        (employee_id, company_name, position, department, start_date, end_date, reason_for_leaving) 
        VALUES (?, ?, ?, ?, ?, ?, ?)");
    
    if ($stmt) {
        $stmt->bind_param("issssss", $employee_id, $company_name, $position, $department, $start_date, $end_date, $reason_for_leaving);

        if ($stmt->execute()) {
            $success_message = "Work history added successfully!";
            // Clear form fields
            $_POST = array();
        } else {
            $error_message = "Error adding work history: " . $stmt->error;
        }
        $stmt->close();
    } else {
        $error_message = "Error preparing statement: " . $connection->error;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Add Work History - HRMS</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/hrms/public/styles/header.css">
    <link rel="stylesheet" href="/hrms/public/styles/sidebar.css">
    <link rel="icon" href="<?= $base ?>/img/k.png" type="image/png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">

    <style>
        :root {
            --bg-primary: #0f0f23;
            --bg-secondary: #1a1a2e;
            --bg-tertiary: #16213e;
            --bg-card: #252545;
            --text-primary: #ffffff;
            --text-secondary: #b8b8d4;
            --text-muted: #8b8ba7;
            --accent: #00d9ff;
            --accent-hover: #00bfef;
            --success: #00ff88;
            --danger: #ff4757;
            --warning: #ffa502;
            --border: #3a3a5c;
            --shadow: rgba(0, 0, 0, 0.5);
            --gradient: linear-gradient(135deg, var(--accent), #6c5ce7);
        }

        body {
            background: var(--bg-primary);
            color: var(--text-primary);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            margin: 0;
        }

        .main-content { 
            margin-left: 250px; 
            padding: 30px; 
            min-height: 100vh;
            background: var(--bg-primary);
        }

        .dashboard-header {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 32px var(--shadow);
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
        }

        .page-subtitle {
            color: var(--text-secondary);
            font-size: 1.1rem;
            margin-bottom: 0;
        }
        
        .card-box { 
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 30px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 32px var(--shadow);
            max-width: 900px;
            margin: 0 auto;
        }
        
        .form-label { 
            font-weight: 600; 
            color: var(--text-primary);
            margin-bottom: 8px; 
        }
        
        .form-control {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 12px 15px;
            color: var(--text-primary);
            transition: all 0.3s ease;
        }
        
        .form-control:focus {
            background: var(--bg-tertiary);
            border-color: var(--accent);
            color: var(--text-primary);
            box-shadow: 0 0 0 0.2rem rgba(0, 217, 255, 0.25);
        }
        
        .form-control::placeholder {
            color: var(--text-muted);
        }
        
        .form-text {
            color: var(--text-muted);
            font-size: 0.85rem;
        }
        
        .btn { 
            border-radius: 25px; 
            padding: 12px 30px; 
            font-weight: 600;
            border: none;
            transition: all 0.3s ease;
        }
        
        .btn-primary { 
            background: var(--accent);
            color: var(--bg-primary);
        }
        
        .btn-primary:hover { 
            background: var(--accent-hover);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(0, 217, 255, 0.4);
        }
        
        .btn-secondary { 
            background: var(--text-secondary);
            color: var(--bg-primary);
        }
        
        .btn-secondary:hover { 
            background: var(--text-muted);
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(184, 184, 212, 0.4);
        }
        
        .action-buttons {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 30px;
        }
        
        .alert {
            border-radius: 12px;
            margin-bottom: 25px;
            border: none;
            padding: 20px;
        }
        
        .alert-success {
            background: rgba(0, 255, 136, 0.2);
            color: var(--success);
            border: 1px solid var(--success);
        }
        
        .alert-danger {
            background: rgba(255, 71, 87, 0.2);
            color: var(--danger);
            border: 1px solid var(--danger);
        }
        
        .required-field::after {
            content: " *";
            color: var(--danger);
        }
        
        @media (max-width: 768px) { 
            .main-content { 
                margin-left: 0; 
                padding: 20px; 
            } 
            .action-buttons {
                flex-direction: column;
            }
            .btn {
                width: 100%;
            }
            .card-box {
                padding: 20px;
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
    <!-- Dashboard Header -->
    <div class="dashboard-header">
        <h1 class="page-title">Add Work History</h1>
        <p class="page-subtitle">Add employment background and career progression records</p>
    </div>

    <div class="card-box">
        <?php if ($success_message): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i><?= $success_message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i><?= $error_message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <form action="add_history.php" method="post">
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="employee_id" class="form-label required-field">Employee ID</label>
                    <input type="number" class="form-control" id="employee_id" name="employee_id" 
                           value="<?= isset($_POST['employee_id']) ? htmlspecialchars($_POST['employee_id']) : '' ?>" 
                           required
                           placeholder="Enter employee ID"
                           min="1">
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="company_name" class="form-label required-field">Company Name</label>
                    <input type="text" class="form-control" id="company_name" name="company_name"
                           value="<?= isset($_POST['company_name']) ? htmlspecialchars($_POST['company_name']) : '' ?>"
                           required
                           placeholder="Enter company name">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="position" class="form-label required-field">Position</label>
                    <input type="text" class="form-control" id="position" name="position"
                           value="<?= isset($_POST['position']) ? htmlspecialchars($_POST['position']) : '' ?>"
                           required
                           placeholder="Enter position title">
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="department" class="form-label">Department</label>
                    <input type="text" class="form-control" id="department" name="department"
                           value="<?= isset($_POST['department']) ? htmlspecialchars($_POST['department']) : '' ?>"
                           placeholder="Enter department">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="start_date" class="form-label required-field">Start Date</label>
                    <input type="date" class="form-control" id="start_date" name="start_date"
                           value="<?= isset($_POST['start_date']) ? htmlspecialchars($_POST['start_date']) : '' ?>"
                           required>
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="end_date" class="form-label">End Date</label>
                    <input type="date" class="form-control" id="end_date" name="end_date"
                           value="<?= isset($_POST['end_date']) ? htmlspecialchars($_POST['end_date']) : '' ?>">
                    <div class="form-text">Leave blank if currently employed</div>
                </div>
            </div>

            <div class="mb-3">
                <label for="reason_for_leaving" class="form-label">Reason for Leaving</label>
                <textarea class="form-control" id="reason_for_leaving" name="reason_for_leaving" rows="3"
                          placeholder="Enter reason for leaving (if applicable)"><?= isset($_POST['reason_for_leaving']) ? htmlspecialchars($_POST['reason_for_leaving']) : '' ?></textarea>
            </div>

            <div class="action-buttons">
                <a href="history.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Back to History
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-2"></i>Add History
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php $connection->close(); ?>