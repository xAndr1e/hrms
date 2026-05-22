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
    $educational_attainment = $_POST['educational_attainment'];
    $certificate_type = $_POST['certificate_type'];
    $training = $_POST['training'];
    $license_no = $_POST['license_no'];
    $sss = $_POST['sss'];
    $pag_ibig = $_POST['pag_ibig'];
    $philhealth = $_POST['philhealth'];
    $nbi_clearance = $_POST['nbi_clearance'];
    $police_clearance = $_POST['police_clearance'];
    $baranggay_clearance = $_POST['baranggay_clearance'];
    
    // Check if Employee ID already exists in document management
    $check_stmt = $connection->prepare("SELECT employee_id FROM em_document_management WHERE employee_id = ?");
    $check_stmt->bind_param("i", $employee_id);
    $check_stmt->execute();
    $check_result = $check_stmt->get_result();
    
    if ($check_result->num_rows > 0) {
        $error_message = "Error: Employee ID $employee_id already has document records. Please use a different ID or update the existing document records.";
    } else {
        // Handle PDF file upload
        $pdf_file = null;
        if (isset($_FILES['pdf_file']) && $_FILES['pdf_file']['error'] === UPLOAD_ERR_OK) {
            $pdf_tmp = $_FILES['pdf_file']['tmp_name'];
            $pdf_file = file_get_contents($pdf_tmp);
        }

        // Insert into database
        $stmt = $connection->prepare("INSERT INTO em_document_management 
            (employee_id, educational_attainment, certificate_type, training, license_no, 
             sss, pag_ibig, philhealth, nbi_clearance, police_clearance, baranggay_clearance, pdf_file, date_uploaded) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
        
        if ($stmt) {
            $null = NULL;
            if ($pdf_file) {
                $stmt->bind_param("issssssssssb", $employee_id, $educational_attainment, $certificate_type, $training, $license_no, 
                                $sss, $pag_ibig, $philhealth, $nbi_clearance, $police_clearance, $baranggay_clearance, $null);
                $stmt->send_long_data(11, $pdf_file);
            } else {
                $stmt->bind_param("issssssssss", $employee_id, $educational_attainment, $certificate_type, $training, $license_no, 
                                $sss, $pag_ibig, $philhealth, $nbi_clearance, $police_clearance, $baranggay_clearance);
            }

            if ($stmt->execute()) {
                $success_message = "Document added successfully!";
                // Clear form fields
                $_POST = array();
            } else {
                $error_message = "Error adding document: " . $stmt->error;
            }
            $stmt->close();
        } else {
            $error_message = "Error preparing statement: " . $connection->error;
        }
    }
    $check_stmt->close();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Add New Document - HRMS</title>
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
        
        .alert-info {
            background: rgba(0, 217, 255, 0.2);
            color: var(--accent);
            border: 1px solid var(--accent);
        }
        
        .required-field::after {
            content: " *";
            color: var(--danger);
        }
        
        .existing-record-alert {
            background: rgba(255, 165, 2, 0.2);
            border: 1px solid var(--warning);
            color: var(--warning);
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 25px;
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
        <h1 class="page-title">Add New Document</h1>
        <p class="page-subtitle">Add document records for employee credentials and clearances</p>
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

        <div class="existing-record-alert">
            <i class="fas fa-info-circle me-2"></i>
            <strong>Note:</strong> Each Employee ID can only have one document record. 
            If the Employee ID already exists in document records, please use the Update function instead.
        </div>

        <form action="add_document.php" method="post" enctype="multipart/form-data">
            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="employee_id" class="form-label required-field">Employee ID</label>
                    <input type="number" class="form-control" id="employee_id" name="employee_id" 
                           value="<?= isset($_POST['employee_id']) ? htmlspecialchars($_POST['employee_id']) : '' ?>" 
                           required
                           placeholder="Enter employee ID"
                           min="1">
                    <div class="form-text">Enter a unique Employee ID that doesn't have existing document records.</div>
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="educational_attainment" class="form-label">Educational Attainment</label>
                    <input type="text" class="form-control" id="educational_attainment" name="educational_attainment"
                           value="<?= isset($_POST['educational_attainment']) ? htmlspecialchars($_POST['educational_attainment']) : '' ?>"
                           placeholder="Enter educational attainment">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="certificate_type" class="form-label">Certificate Type</label>
                    <input type="text" class="form-control" id="certificate_type" name="certificate_type"
                           value="<?= isset($_POST['certificate_type']) ? htmlspecialchars($_POST['certificate_type']) : '' ?>"
                           placeholder="Enter certificate type">
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="training" class="form-label">Training</label>
                    <input type="text" class="form-control" id="training" name="training"
                           value="<?= isset($_POST['training']) ? htmlspecialchars($_POST['training']) : '' ?>"
                           placeholder="Enter training details">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="license_no" class="form-label">License No.</label>
                    <input type="text" class="form-control" id="license_no" name="license_no"
                           value="<?= isset($_POST['license_no']) ? htmlspecialchars($_POST['license_no']) : '' ?>"
                           placeholder="Enter license number">
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="sss" class="form-label">SSS</label>
                    <input type="text" class="form-control" id="sss" name="sss"
                           value="<?= isset($_POST['sss']) ? htmlspecialchars($_POST['sss']) : '' ?>"
                           placeholder="Enter SSS number">
                </div>
            </div>

            <div class="row">
                <div class="col-md-6 mb-3">
                    <label for="pag_ibig" class="form-label">PAG-IBIG</label>
                    <input type="text" class="form-control" id="pag_ibig" name="pag_ibig"
                           value="<?= isset($_POST['pag_ibig']) ? htmlspecialchars($_POST['pag_ibig']) : '' ?>"
                           placeholder="Enter PAG-IBIG number">
                </div>
                
                <div class="col-md-6 mb-3">
                    <label for="philhealth" class="form-label">PhilHealth</label>
                    <input type="text" class="form-control" id="philhealth" name="philhealth"
                           value="<?= isset($_POST['philhealth']) ? htmlspecialchars($_POST['philhealth']) : '' ?>"
                           placeholder="Enter PhilHealth number">
                </div>
            </div>

            <div class="row">
                <div class="col-md-4 mb-3">
                    <label for="nbi_clearance" class="form-label">NBI Clearance</label>
                    <input type="text" class="form-control" id="nbi_clearance" name="nbi_clearance"
                           value="<?= isset($_POST['nbi_clearance']) ? htmlspecialchars($_POST['nbi_clearance']) : '' ?>"
                           placeholder="Enter NBI clearance details">
                </div>
                
                <div class="col-md-4 mb-3">
                    <label for="police_clearance" class="form-label">Police Clearance</label>
                    <input type="text" class="form-control" id="police_clearance" name="police_clearance"
                           value="<?= isset($_POST['police_clearance']) ? htmlspecialchars($_POST['police_clearance']) : '' ?>"
                           placeholder="Enter police clearance details">
                </div>
                
                <div class="col-md-4 mb-3">
                    <label for="baranggay_clearance" class="form-label">Barangay Clearance</label>
                    <input type="text" class="form-control" id="baranggay_clearance" name="baranggay_clearance"
                           value="<?= isset($_POST['baranggay_clearance']) ? htmlspecialchars($_POST['baranggay_clearance']) : '' ?>"
                           placeholder="Enter barangay clearance details">
                </div>
            </div>

            <div class="mb-4">
                <label for="pdf_file" class="form-label">Upload PDF File</label>
                <input type="file" class="form-control" id="pdf_file" name="pdf_file" accept="application/pdf">
                <div class="form-text">Optional: Upload a PDF document (Max size: 16MB)</div>
            </div>

            <div class="action-buttons">
                <a href="document.php" class="btn btn-secondary">
                    <i class="fas fa-arrow-left me-2"></i>Back to Documents
                </a>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save me-2"></i>Add Document
                </button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

<?php $connection->close(); ?>