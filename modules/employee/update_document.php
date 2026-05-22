<?php
include 'db.php';

// Create DB connection
$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Get document ID from URL - CHANGED: using 'document_id' instead of 'id'
$document_id = filter_input(INPUT_GET, 'document_id', FILTER_VALIDATE_INT);

if (!$document_id || $document_id <= 0) {
    die("Invalid document ID.");
}

$success_message = "";
$error_message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Get and sanitize form values
    $educational_attainment = trim($_POST["educational_attainment"] ?? '');
    $certificate_type = trim($_POST["certificate_type"] ?? '');
    $training = trim($_POST["training"] ?? '');
    $license_no = trim($_POST["license_no"] ?? '');
    $sss = trim($_POST["sss"] ?? '');
    $pag_ibig = trim($_POST["pag_ibig"] ?? '');
    $philhealth = trim($_POST["philhealth"] ?? '');
    $nbi_clearance = trim($_POST["nbi_clearance"] ?? '');
    $police_clearance = trim($_POST["police_clearance"] ?? '');
    $baranggay_clearance = trim($_POST["baranggay_clearance"] ?? '');
    $date_uploaded = $_POST["date_uploaded"] ?? '';

    // Validate required fields
    if (empty($educational_attainment) || empty($certificate_type) || empty($date_uploaded)) {
        $error_message = "Please fill in all required fields.";
    } else {
        // Update the record
        $stmt = $connection->prepare("UPDATE em_document_management SET 
            educational_attainment=?, certificate_type=?, training=?, license_no=?, sss=?, pag_ibig=?, philhealth=?, 
            nbi_clearance=?, police_clearance=?, baranggay_clearance=?, date_uploaded=? 
            WHERE document_id=?");

        $stmt->bind_param("sssssssssssi", 
            $educational_attainment, $certificate_type, $training, $license_no, $sss, $pag_ibig, $philhealth,
            $nbi_clearance, $police_clearance, $baranggay_clearance, $date_uploaded, $document_id
        );

        if ($stmt->execute()) {
            $success_message = "Document updated successfully!";
            // Refresh document data
            $stmt->close();
            $stmt = $connection->prepare("SELECT * FROM em_document_management WHERE document_id = ?");
            $stmt->bind_param("i", $document_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $document = $result->fetch_assoc();
        } else {
            $error_message = "Error updating document: " . $stmt->error;
        }
        $stmt->close();
    }
} else {
    // Fetch existing document for display in the form
    $stmt = $connection->prepare("SELECT * FROM em_document_management WHERE document_id = ?");
    $stmt->bind_param("i", $document_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $document = $result->fetch_assoc();

    if (!$document) {
        die("Document not found.");
    }
    $stmt->close();
}

$connection->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Update Document - HRMS</title>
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
        .section-title {
            color: #9b59b6;
            border-bottom: 2px solid #9b59b6;
            padding-bottom: 10px;
            margin: 25px 0 15px 0;
        }
    </style>
</head>
<body>
<div class="container mt-4">
    <div class="card shadow-lg">
        <div class="card-header">
            <h3 class="mb-0"><i class="fas fa-file-edit me-2"></i>Update Document</h3>
            <p class="mb-0 mt-2">Document ID: <?= htmlspecialchars($document_id) ?></p>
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

            <form method="post">
                <h4 class="section-title"><i class="fas fa-graduation-cap me-2"></i>Education & Training</h4>
                
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label required-field">Educational Attainment</label>
                        <input type="text" class="form-control" name="educational_attainment" 
                               value="<?= htmlspecialchars($document['educational_attainment']) ?>" 
                               required maxlength="100"
                               placeholder="e.g., Bachelor's Degree in Computer Science">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label required-field">Certificate Type</label>
                        <input type="text" class="form-control" name="certificate_type" 
                               value="<?= htmlspecialchars($document['certificate_type']) ?>" 
                               required maxlength="100"
                               placeholder="e.g., Diploma, Certificate of Completion">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Training</label>
                        <input type="text" class="form-control" name="training" 
                               value="<?= htmlspecialchars($document['training']) ?>"
                               maxlength="150"
                               placeholder="e.g., Leadership Training, Technical Skills">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">License No.</label>
                        <input type="text" class="form-control" name="license_no" 
                               value="<?= htmlspecialchars($document['license_no']) ?>"
                               maxlength="50"
                               placeholder="Professional license number">
                    </div>
                </div>

                <h4 class="section-title"><i class="fas fa-id-card me-2"></i>Government IDs & Numbers</h4>
                
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">SSS Number</label>
                        <input type="text" class="form-control" name="sss" 
                               value="<?= htmlspecialchars($document['sss']) ?>"
                               maxlength="20"
                               placeholder="SSS number">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">PAG-IBIG Number</label>
                        <input type="text" class="form-control" name="pag_ibig" 
                               value="<?= htmlspecialchars($document['pag_ibig']) ?>"
                               maxlength="20"
                               placeholder="PAG-IBIG number">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">PhilHealth Number</label>
                        <input type="text" class="form-control" name="philhealth" 
                               value="<?= htmlspecialchars($document['philhealth']) ?>"
                               maxlength="20"
                               placeholder="PhilHealth number">
                    </div>
                </div>

                <h4 class="section-title"><i class="fas fa-shield-alt me-2"></i>Clearances</h4>
                
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label">NBI Clearance</label>
                        <input type="text" class="form-control" name="nbi_clearance" 
                               value="<?= htmlspecialchars($document['nbi_clearance']) ?>"
                               maxlength="50"
                               placeholder="NBI clearance details">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Police Clearance</label>
                        <input type="text" class="form-control" name="police_clearance" 
                               value="<?= htmlspecialchars($document['police_clearance']) ?>"
                               maxlength="50"
                               placeholder="Police clearance details">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label">Barangay Clearance</label>
                        <input type="text" class="form-control" name="baranggay_clearance" 
                               value="<?= htmlspecialchars($document['baranggay_clearance']) ?>"
                               maxlength="50"
                               placeholder="Barangay clearance details">
                    </div>
                </div>

                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label required-field">Date Uploaded</label>
                        <input type="date" class="form-control" name="date_uploaded" 
                               value="<?= htmlspecialchars($document['date_uploaded']) ?>" 
                               required max="<?= date('Y-m-d'); ?>">
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-4">
                    <a href="document.php" class="btn btn-secondary">
                        <i class="fas fa-arrow-left me-2"></i>Back to Documents
                    </a>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-save me-2"></i>Update Document
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>