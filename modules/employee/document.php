<?php  
include 'db.php';  
$connection = new mysqli($servername, $username, $password, $database); 
if ($connection->connect_error) {     
    die("Connection failed: " . $connection->connect_error); 
} 

$base = "/hrms/modules/employee";  

// --- Update Contract Status Automatically ---
function updateContractStatus($connection) {
    $sql = "UPDATE em_document_management 
            SET expiry_status = CASE 
                WHEN contract_expiry IS NULL THEN 'active'
                WHEN contract_expiry < CURDATE() THEN 'expired'
                WHEN contract_expiry <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 'expiring_soon'
                ELSE 'active'
            END,
            days_until_expiry = DATEDIFF(contract_expiry, CURDATE())
            WHERE contract_expiry IS NOT NULL";
    
    return $connection->query($sql);
}

// Run contract status update
updateContractStatus($connection);

// --- Upload Multiple PDF Handler --- 
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['pdf_files'])) {     
    $document_id = intval($_POST['document_id']);     
    $pdf_files = $_FILES['pdf_files'];
    
    $uploaded_files = [];
    $errors = [];
    
    // Get existing PDF files
    $existing_pdfs = [];
    $stmt = $connection->prepare("SELECT pdf_file FROM em_document_management WHERE document_id = ?");
    $stmt->bind_param("i", $document_id);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($row = $result->fetch_assoc() && !empty($row['pdf_file'])) {
        $existing_pdfs = json_decode($row['pdf_file'], true) ?: [];
    }
    $stmt->close();
    
    // Process each uploaded file
    for ($i = 0; $i < count($pdf_files['name']); $i++) {
        if ($pdf_files['error'][$i] === UPLOAD_ERR_OK) {
            $file_tmp = $pdf_files['tmp_name'][$i];
            $file_name = $pdf_files['name'][$i];
            $file_size = $pdf_files['size'][$i];
            
            // Validate file type
            $file_type = mime_content_type($file_tmp);
            if ($file_type !== 'application/pdf') {
                $errors[] = "File '$file_name' is not a valid PDF.";
                continue;
            }
            
            // Validate file size (max 10MB)
            if ($file_size > 10 * 1024 * 1024) {
                $errors[] = "File '$file_name' is too large. Maximum size is 10MB.";
                continue;
            }
            
            // Read file content
            $pdf_data = file_get_contents($file_tmp);
            $pdf_data_encoded = base64_encode($pdf_data);
            
            // Add to uploaded files array
            $uploaded_files[] = [
                'name' => $file_name,
                'data' => $pdf_data_encoded,
                'size' => $file_size,
                'uploaded_at' => date('Y-m-d H:i:s')
            ];
        }
    }
    
    // Combine existing and new files
    $all_files = array_merge($existing_pdfs, $uploaded_files);
    $pdf_files_json = json_encode($all_files);
    
    // Update database
    $stmt = $connection->prepare("UPDATE em_document_management SET pdf_file = ? WHERE document_id = ?");
    $stmt->bind_param("si", $pdf_files_json, $document_id);
    
    if ($stmt->execute()) {
        $success_msg = count($uploaded_files) . " PDF file(s) uploaded successfully!";
        if (!empty($errors)) {
            $success_msg .= " Errors: " . implode(', ', $errors);
        }
        echo "<script>alert('$success_msg'); window.location.href='document.php';</script>";
    } else {
        echo "<script>alert('Error uploading PDF files'); window.location.href='document.php';</script>";
    }
    $stmt->close();
}

// --- Delete Single PDF Handler ---
if (isset($_GET['delete_pdf'])) {
    $document_id = intval($_GET['document_id']);
    $pdf_index = intval($_GET['delete_pdf']);
    
    // Get existing PDF files
    $stmt = $connection->prepare("SELECT pdf_file FROM em_document_management WHERE document_id = ?");
    $stmt->bind_param("i", $document_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc() && !empty($row['pdf_file'])) {
        $pdf_files = json_decode($row['pdf_file'], true) ?: [];
        
        // Remove the specified PDF
        if (isset($pdf_files[$pdf_index])) {
            array_splice($pdf_files, $pdf_index, 1);
            $pdf_files_json = json_encode($pdf_files);
            
            // Update database
            $update_stmt = $connection->prepare("UPDATE em_document_management SET pdf_file = ? WHERE document_id = ?");
            $update_stmt->bind_param("si", $pdf_files_json, $document_id);
            
            if ($update_stmt->execute()) {
                echo "<script>alert('PDF file deleted successfully!'); window.location.href='document.php';</script>";
            } else {
                echo "<script>alert('Error deleting PDF file'); window.location.href='document.php';</script>";
            }
            $update_stmt->close();
        }
    }
    $stmt->close();
}

// --- Update Contract Expiry Handler ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_contract'])) {
    $document_id = intval($_POST['document_id']);
    $contract_expiry = $_POST['contract_expiry'];
    
    $stmt = $connection->prepare("UPDATE em_document_management SET contract_expiry = ? WHERE document_id = ?");
    $stmt->bind_param("si", $contract_expiry, $document_id);
    
    if ($stmt->execute()) {
        // Update contract status after setting expiry date
        updateContractStatus($connection);
        echo "<script>alert('Contract expiry date updated successfully!'); window.location.href='document.php';</script>";
    } else {
        echo "<script>alert('Error updating contract expiry date'); window.location.href='document.php';</script>";
    }
    $stmt->close();
}

// --- Fetch all data with employee names --- 
$sql = "SELECT d.*, e.first_name, e.last_name, e.position 
        FROM em_document_management d 
        LEFT JOIN em_employee e ON d.employee_id = e.employee_id 
        ORDER BY d.contract_expiry ASC, d.document_id DESC";
$result = $connection->query($sql);

// Get contract statistics
$contract_stats = $connection->query("
    SELECT 
        COUNT(*) as total_contracts,
        SUM(CASE WHEN expiry_status = 'active' THEN 1 ELSE 0 END) as active_contracts,
        SUM(CASE WHEN expiry_status = 'expiring_soon' THEN 1 ELSE 0 END) as expiring_soon,
        SUM(CASE WHEN expiry_status = 'expired' THEN 1 ELSE 0 END) as expired_contracts
    FROM em_document_management 
    WHERE contract_expiry IS NOT NULL
")->fetch_assoc();

// Get document statistics
$total_docs = $connection->query("SELECT COUNT(*) as total FROM em_document_management")->fetch_assoc()['total'] ?? 0;
$with_pdf = $connection->query("SELECT COUNT(*) as total FROM em_document_management WHERE pdf_file IS NOT NULL AND pdf_file != '[]'")->fetch_assoc()['total'] ?? 0;
$without_pdf = $total_docs - $with_pdf;
?>
<!DOCTYPE html> 
<html lang="en"> 
<head>     
    <meta charset="UTF-8">     
    <title>Employee Documents - Contract Tracking - Kupal University</title>     
    <meta name="viewport" content="width=device-width, initial-scale=1.0">     
    <link rel="stylesheet" href="/hrms/public/styles/header.css">     
    <link rel="stylesheet" href="/hrms/public/styles/sidebar.css">     
    <link rel="icon" href="<?= $base ?>/img/k.png" type="image/png">       
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">     
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>         
        :root {
            --bg-primary: #0f0f23;
            --bg-secondary: #1a1a2e;
            --bg-tertiary: #16213e;
            --bg-card: #16213e;
            --bg-table: #16213e;
            --bg-table-header: #0f3460;
            --bg-table-hover: #1a2b4d;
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

        .search-container { 
            margin-bottom: 25px; 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            gap: 15px; 
        }         

        .search-box input {             
            width: 300px; 
            padding: 12px 20px; 
            border-radius: 25px; 
            border: 1px solid var(--border);
            background: var(--bg-card);
            color: var(--text-primary);
            outline: none; 
            transition: all 0.3s ease;
            font-size: 0.95rem;
        }         

        .search-box input::placeholder {
            color: var(--text-muted);
        }

        .search-box input:focus {             
            border-color: var(--text-secondary);
            box-shadow: 0 0 15px rgba(184, 184, 212, 0.3);
            background: var(--bg-tertiary);
        }         

        .action-buttons { 
            display: flex; 
            gap: 10px; 
        }

        .btn-add { 
            background: linear-gradient(135deg, var(--text-secondary), #8b8ba7);
            border: none; 
            border-radius: 25px; 
            padding: 12px 25px; 
            color: var(--bg-primary); 
            text-decoration: none; 
            display: flex; 
            align-items: center; 
            gap: 8px; 
            transition: all 0.3s ease; 
            font-weight: 600;
        } 

        .btn-add:hover { 
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(184, 184, 212, 0.4);
            color: var(--bg-primary); 
            text-decoration: none; 
        }

        /* Contract Status Badges */
        .contract-status {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-active {
            background: rgba(0, 255, 136, 0.2);
            color: var(--success);
            border: 1px solid var(--success);
        }

        .status-expiring {
            background: rgba(255, 165, 2, 0.2);
            color: var(--warning);
            border: 1px solid var(--warning);
        }

        .status-expired {
            background: rgba(255, 71, 87, 0.2);
            color: var(--danger);
            border: 1px solid var(--danger);
        }

        .days-count {
            font-weight: 700;
            font-size: 0.8rem;
        }

        .days-positive {
            color: var(--success);
        }

        .days-warning {
            color: var(--warning);
        }

        .days-danger {
            color: var(--danger);
        }

        /* Table Container with Horizontal Scroll */
        .table-wrapper {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 25px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 32px var(--shadow);
            overflow: hidden;
        }

        .table-scroll-container {
            overflow-x: auto;
            overflow-y: hidden;
            -webkit-overflow-scrolling: touch;
            border-radius: 10px;
            background: var(--bg-table);
        }

        .table {
            background: var(--bg-table);
            color: var(--text-primary);
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
            min-width: 1200px;
            width: 100%;
        }

        .table thead th {
            background: var(--bg-table-header);
            color: var(--text-primary);
            border-bottom: 2px solid var(--border);
            padding: 15px 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.75rem;
            white-space: nowrap;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .table tbody tr {
            background: var(--bg-card);
            transition: all 0.3s ease;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .table tbody tr:nth-child(even) {
            background: var(--bg-table);
        }

        .table tbody tr.expiring-soon {
            background: rgba(255, 165, 2, 0.2);
            border-left: 3px solid var(--warning);
        }

        .table tbody tr.expired {
            background: rgba(255, 71, 87, 0.2);
            border-left: 3px solid var(--danger);
        }

        .table tbody tr:hover {
            background: var(--bg-table-hover);
            transform: translateX(5px);
            box-shadow: 0 4px 15px var(--shadow);
        }

        .table tbody td {
            padding: 12px 12px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            vertical-align: middle;
            color: var(--text-primary);
            font-size: 0.8rem;
            white-space: nowrap;
            background: transparent;
        }

        .table tbody tr:last-child td {
            border-bottom: none;
        }

        /* Button Styling */
        .btn {
            border-radius: 8px;
            padding: 6px 12px;
            font-size: 0.75rem;
            transition: all 0.3s ease;
            border: 1px solid transparent;
            margin: 2px;
            white-space: nowrap;
        }

        .btn-primary {
            background: transparent;
            color: #6c5ce7;
            border-color: #6c5ce7;
        }

        .btn-primary:hover {
            background: #6c5ce7;
            color: var(--bg-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(108, 92, 231, 0.3);
        }

        .btn-danger {
            background: transparent;
            color: var(--danger);
            border-color: var(--danger);
        }

        .btn-danger:hover {
            background: var(--danger);
            color: var(--bg-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(255, 71, 87, 0.3);
        }

        .btn-secondary {
            background: transparent;
            color: var(--text-secondary);
            border-color: var(--text-secondary);
        }

        .btn-secondary:hover {
            background: var(--text-secondary);
            color: var(--bg-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(184, 184, 212, 0.3);
        }

        .btn-warning {
            background: transparent;
            color: var(--warning);
            border-color: var(--warning);
        }

        .btn-warning:hover {
            background: var(--warning);
            color: var(--bg-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(255, 165, 2, 0.3);
        }

        /* PDF Actions */
        .pdf-actions {
            display: flex;
            flex-direction: column;
            gap: 8px;
            align-items: center;
            min-width: 200px;
        }

        .pdf-list {
            max-height: 150px;
            overflow-y: auto;
            width: 100%;
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 8px;
            background: var(--bg-secondary);
        }

        .pdf-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 4px 8px;
            margin-bottom: 4px;
            background: var(--bg-card);
            border-radius: 4px;
            font-size: 0.7rem;
        }

        .pdf-item:last-child {
            margin-bottom: 0;
        }

        .pdf-item-actions {
            display: flex;
            gap: 4px;
        }

        .upload-form {
            display: flex;
            flex-direction: column;
            gap: 8px;
            align-items: center;
            width: 100%;
        }

        .file-input {
            background: var(--bg-secondary);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 6px;
            color: var(--text-primary);
            font-size: 0.75rem;
            width: 100%;
        }

        .file-input::file-selector-button {
            background: var(--accent);
            color: var(--bg-primary);
            border: none;
            padding: 4px 8px;
            border-radius: 4px;
            cursor: pointer;
            margin-right: 8px;
        }

        /* Stats Summary */
        .stats-summary {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }

        .stat-card {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            border: 1px solid var(--border);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: var(--text-secondary);
            box-shadow: 0 8px 25px rgba(184, 184, 212, 0.2);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .stat-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 500;
        }

        .stat-expiring .stat-number { color: var(--warning); }
        .stat-expired .stat-number { color: var(--danger); }
        .stat-active .stat-number { color: var(--success); }

        /* Modal Styling */
        .modal-content {
            background: var(--bg-secondary);
            color: var(--text-primary);
            border: 1px solid var(--border);
            border-radius: 15px;
        }

        .modal-header {
            border-bottom: 1px solid var(--border);
            background: var(--bg-tertiary);
        }

        .modal-footer {
            border-top: 1px solid var(--border);
            background: var(--bg-tertiary);
        }

        .form-control {
            background: var(--bg-card);
            border: 1px solid var(--border);
            color: var(--text-primary);
        }

        .form-control:focus {
            background: var(--bg-tertiary);
            border-color: var(--accent);
            color: var(--text-primary);
            box-shadow: 0 0 0 0.2rem rgba(0, 217, 255, 0.25);
        }

        .form-label {
            color: var(--text-secondary);
        }

        /* Responsive Design */
        @media (max-width: 768px) { 
            .main-content { 
                margin-left: 0; 
                padding: 20px; 
            } 
            
            .dashboard-header {
                padding: 20px;
                margin-bottom: 20px;
            }
            
            .page-title {
                font-size: 2rem;
            }
            
            .search-container { 
                flex-direction: column; 
                align-items: stretch; 
            } 
            
            .search-box input { 
                width: 100%; 
            } 
            
            .action-buttons { 
                justify-content: center; 
            } 
            
            .table-wrapper {
                padding: 15px;
            }

            .table-scroll-container {
                margin: 0 -15px;
                padding: 0 15px;
            }

            .stats-summary {
                grid-template-columns: 1fr;
                gap: 15px;
            }

            .pdf-actions {
                min-width: 150px;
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
        <h1 class="page-title">Employee Documents - Contract Tracking</h1>
        <p class="page-subtitle">Manage employee documents and track contract expiration dates</p>
        
        <!-- Contract Statistics -->
        <div class="stats-summary">
            <div class="stat-card stat-active">
                <div class="stat-number"><?= $contract_stats['active_contracts'] ?? 0 ?></div>
                <div class="stat-label">Active Contracts</div>
            </div>
            <div class="stat-card stat-expiring">
                <div class="stat-number"><?= $contract_stats['expiring_soon'] ?? 0 ?></div>
                <div class="stat-label">Expiring Soon (30 days)</div>
            </div>
            <div class="stat-card stat-expired">
                <div class="stat-number"><?= $contract_stats['expired_contracts'] ?? 0 ?></div>
                <div class="stat-label">Expired Contracts</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $contract_stats['total_contracts'] ?? 0 ?></div>
                <div class="stat-label">Total Tracked Contracts</div>
            </div>
        </div>
    </div>

    <!-- Search Box and Add Button Container -->
    <div class="search-container">
        <!-- Search Box (Live Filter) -->     
        <div class="search-box">         
            <input type="text" id="searchInput" placeholder="Search by Employee Name, Document ID, Contract Status...">     
        </div>
        
        <!-- Add Document Button -->
        <div class="action-buttons">
            <a href="add_document.php" class="btn-add">
                <i class="fas fa-plus"></i> Add Document
            </a>
        </div>
    </div>

    <!-- Table Container with Horizontal Scroll -->
    <div class="table-wrapper">         
        <div class="table-scroll-container">
            <table class="table table-hover align-middle" id="documentTable">             
                <thead>                 
    <tr>                     
        <th>Doc ID</th>                     
        <th>Employee</th>                     
        <th>Position</th>                     
        <th>Education</th>                     
        <th>Certificate</th>                     
        <th>Training</th>                     
        <th>License No.</th>
        <th>SSS</th>
        <th>Pag-IBIG</th>
        <th>PhilHealth</th>
        <th>NBI Clearance</th>
        <th>Police Clearance</th>
        <th>Barangay Clearance</th>
        <th>Contract Expiry</th>                     
        <th>Days Left</th>                     
        <th>Status</th>                     
        <th>Date Uploaded</th>                     
        <th>PDF Files</th>                     
        <th>Actions</th>                 
    </tr>             
</thead>
             
                </thead>             
                <tbody>                 
                    <?php if ($result && $result->num_rows > 0): ?>                     
                        <?php while ($row = $result->fetch_assoc()): 
                            $status_class = '';
                            $row_class = '';
                            $days_class = '';
                            
                            if ($row['expiry_status'] === 'expiring_soon') {
                                $status_class = 'status-expiring';
                                $row_class = 'expiring-soon';
                                $days_class = 'days-warning';
                            } elseif ($row['expiry_status'] === 'expired') {
                                $status_class = 'status-expired';
                                $row_class = 'expired';
                                $days_class = 'days-danger';
                            } else {
                                $status_class = 'status-active';
                                $days_class = 'days-positive';
                            }
                            
                            // Get PDF files
                            $pdf_files = [];
                            if (!empty($row['pdf_file'])) {
                                $pdf_files = json_decode($row['pdf_file'], true) ?: [];
                            }
                        ?>                         
                            <tr class="<?= $row_class ?>">                             
                                <td><strong><?= htmlspecialchars($row['document_id']) ?></strong></td>                             
                                <td>
                                    <strong><?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?></strong>
                                    <br><small class="text-muted">ID: <?= htmlspecialchars($row['employee_id']) ?></small>
                                </td>                             
                                <td><?= htmlspecialchars($row['position']) ?></td>                             
                                <td><?= htmlspecialchars($row['educational_attainment']) ?></td>                             
                                <td><?= htmlspecialchars($row['certificate_type']) ?></td>                             
                                <td><?= htmlspecialchars($row['training']) ?></td><td><?= htmlspecialchars($row['license_no']) ?></td>
<td><?= htmlspecialchars($row['sss']) ?></td>
<td><?= htmlspecialchars($row['pag_ibig']) ?></td>
<td><?= htmlspecialchars($row['philhealth']) ?></td>
<td><?= htmlspecialchars($row['nbi_clearance']) ?></td>
<td><?= htmlspecialchars($row['police_clearance']) ?></td>
<td><?= htmlspecialchars($row['baranggay_clearance']) ?></td>
  

                                <td>
                                    <?php if ($row['contract_expiry']): ?>
                                        <?= htmlspecialchars($row['contract_expiry']) ?>
                                    <?php else: ?>
                                        <span class="text-muted">Not set</span>
                                    <?php endif; ?>
                                </td>                             
                                <td>
                                    <?php if ($row['days_until_expiry'] !== null && $row['days_until_expiry'] > 0): ?>
                                        <span class="days-count <?= $days_class ?>">
                                            <?= $row['days_until_expiry'] ?> days
                                        </span>
                                    <?php elseif ($row['days_until_expiry'] !== null && $row['days_until_expiry'] <= 0): ?>
                                        <span class="days-count days-danger">
                                            Expired
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">-</span>
                                    <?php endif; ?>
                                </td>                             
                                <td>
                                    <?php if ($row['contract_expiry']): ?>
                                        <span class="contract-status <?= $status_class ?>">
                                            <?= htmlspecialchars($row['expiry_status']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span class="text-muted">Not tracked</span>
                                    <?php endif; ?>
                                </td>                             
                                <td><?= htmlspecialchars($row['date_uploaded']) ?></td>                             
                                <td>
                                    <div class="pdf-actions">
                                        <?php if (!empty($pdf_files)): ?>
                                            <div class="pdf-list">
                                                <?php foreach ($pdf_files as $index => $pdf_file): ?>
                                                    <div class="pdf-item">
                                                        <span title="<?= htmlspecialchars($pdf_file['name']) ?>">
                                                            <i class="fas fa-file-pdf text-danger me-1"></i>
                                                            <?= htmlspecialchars(substr($pdf_file['name'], 0, 15)) . (strlen($pdf_file['name']) > 15 ? '...' : '') ?>
                                                        </span>
                                                        <div class="pdf-item-actions">
                                                            <a href="view_pdf.php?document_id=<?= $row['document_id'] ?>&pdf_index=<?= $index ?>" 
                                                               target="_blank" class="btn btn-sm btn-secondary" title="View PDF">
                                                                <i class="fas fa-eye"></i>
                                                            </a>
                                                            <a href="delete_pdf.php?document_id=<?= $row['document_id'] ?>&pdf_index=<?= $index ?>" 
   class="btn btn-sm btn-danger" 
   onclick="return confirm('Are you sure you want to delete this PDF file?');"
   title="Delete PDF">
    <i class="fas fa-trash"></i>
</a>
                                                        </div>
                                                    </div>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php else: ?>
                                            <span style="color: var(--text-muted); font-size: 0.8rem;">No PDF files</span>
                                        <?php endif; ?>
                                        
                                        <!-- Upload Multiple PDF Form -->                                 
                                        <form action="document.php" method="post" enctype="multipart/form-data" class="upload-form">                                     
                                            <input type="hidden" name="document_id" value="<?= $row['document_id'] ?>">                                     
                                            <input type="file" name="pdf_files[]" accept="application/pdf" multiple class="file-input">                                     
                                            <button type="submit" class="btn btn-sm btn-primary" title="Upload PDF Files">
                                                <i class="fas fa-upload"></i> Upload PDFs
                                            </button>                                 
                                        </form>
                                    </div>
                                </td>                             
                                <td>
                                    <div class="btn-group" role="group">
                                        <a class="btn btn-sm btn-primary" href="update_document.php?document_id=<?= $row['document_id'] ?>" title="Update Document">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <button class="btn btn-sm btn-warning" 
                                                onclick="openContractModal(<?= $row['document_id'] ?>, '<?= $row['contract_expiry'] ?>')"
                                                title="Set Contract Expiry">
                                            <i class="fas fa-calendar-alt"></i>
                                        </button>
                                    </div>
                                </td>                         
                            </tr>                     
                        <?php endwhile; ?>                 
                    <?php else: ?>                     
                        <tr>
                            <td colspan="12" class="text-center" style="color: var(--text-secondary);">
                                No document records found.
                            </td>
                        </tr>                 
                    <?php endif; ?>             
                </tbody>         
            </table>     
        </div>
    </div> 
</div> 

<!-- Contract Expiry Modal -->
<div class="modal fade" id="contractModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Set Contract Expiry Date</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="contractForm" method="post">
                    <input type="hidden" name="update_contract" value="1">
                    <input type="hidden" name="document_id" id="modalDocumentId">
                    
                    <div class="mb-3">
                        <label for="contract_expiry" class="form-label">Contract Expiry Date</label>
                        <input type="date" class="form-control" id="contract_expiry" name="contract_expiry" required>
                    </div>
                    
                    <div class="alert alert-info">
                        <small>
                            <i class="fas fa-info-circle"></i> 
                            Contracts expiring within 30 days will be marked as "Expiring Soon". 
                            Expired contracts will be automatically detected.
                        </small>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="submitContractForm()">Save Expiry Date</button>
            </div>
        </div>
    </div>
</div>

<!-- Search Script --> 
<script> 
document.getElementById("searchInput").addEventListener("keyup", function() {     
    let filter = this.value.toUpperCase();     
    let rows = document.querySelector("#documentTable tbody").rows;     
    for (let i = 0; i < rows.length; i++) {         
        let cells = rows[i].cells;         
        let match = false;         
        // Search across ALL columns         
        for (let j = 0; j < cells.length; j++) {             
            if (cells[j].textContent.toUpperCase().indexOf(filter) > -1) {                 
                match = true;                 
                break;             
            }         
        }         
        rows[i].style.display = match ? "" : "none";     
    } 
});

// Contract Modal Functions
function openContractModal(documentId, expiryDate) {
    document.getElementById('modalDocumentId').value = documentId;
    document.getElementById('contract_expiry').value = expiryDate || '';
    
    const modal = new bootstrap.Modal(document.getElementById('contractModal'));
    modal.show();
}

function submitContractForm() {
    document.getElementById('contractForm').submit();
}

// Add hover effects
document.addEventListener('DOMContentLoaded', function() {
    const rows = document.querySelectorAll('#documentTable tbody tr');
    
    rows.forEach(row => {
        row.addEventListener('mouseenter', function() {
            this.style.transform = 'translateX(5px)';
        });
        
        row.addEventListener('mouseleave', function() {
            this.style.transform = 'translateX(0)';
        });
    });
});
</script> 

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body> 
</html> 
<?php $connection->close(); ?>