<?php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Handle confirmation and deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm_delete'])) {
    $document_id = intval($_POST['document_id']);
    $pdf_index = intval($_POST['pdf_index']);
    
    // Get existing PDF files
    $stmt = $connection->prepare("SELECT pdf_file FROM em_document_management WHERE document_id = ?");
    $stmt->bind_param("i", $document_id);
    $stmt->execute();
    $stmt->store_result();
    $stmt->bind_result($pdf_files_json);
    
    $deleted = false;
    $filename = '';

    if ($stmt->num_rows > 0) {
        $stmt->fetch();
        
        $pdf_files = json_decode($pdf_files_json, true);
        
        if (is_array($pdf_files) && isset($pdf_files[$pdf_index])) {
            $filename = $pdf_files[$pdf_index]['name'];
            
            // Remove the PDF
            array_splice($pdf_files, $pdf_index, 1);
            
            $updated_pdf_files_json = json_encode($pdf_files);
            
            $update_stmt = $connection->prepare("UPDATE em_document_management SET pdf_file = ? WHERE document_id = ?");
            $update_stmt->bind_param("si", $updated_pdf_files_json, $document_id);
            
            if ($update_stmt->execute()) {
                $deleted = true;
            }
            
            $update_stmt->close();
        }
    }
    
    $stmt->close();
    $connection->close();

    if ($deleted) {
        echo "<script>
            alert('PDF file \"$filename\" deleted successfully!');
            window.location.href = 'document.php';
        </script>";
    } else {
        echo "<script>
            alert('Error: PDF file could not be deleted.');
            window.location.href = 'document.php';
        </script>";
    }
    exit;
}

// Show confirmation page for GET requests
if (isset($_GET['document_id']) && isset($_GET['pdf_index'])) {
    $document_id = intval($_GET['document_id']);
    $pdf_index = intval($_GET['pdf_index']);

    // Get PDF file details for confirmation
    $stmt = $connection->prepare("SELECT pdf_file, first_name, last_name FROM em_document_management d LEFT JOIN em_employee e ON d.employee_id = e.employee_id WHERE d.document_id = ?");
    $stmt->bind_param("i", $document_id);
    $stmt->execute();
    $stmt->store_result();
    $stmt->bind_result($pdf_files_json, $first_name, $last_name);
    
    $pdf_info = null;
    $employee_name = $first_name . ' ' . $last_name;

    if ($stmt->num_rows > 0) {
        $stmt->fetch();
        
        $pdf_files = json_decode($pdf_files_json, true);
        
        if (is_array($pdf_files) && isset($pdf_files[$pdf_index])) {
            $pdf_info = $pdf_files[$pdf_index];
        }
    }
    
    $stmt->close();
    $connection->close();
    
    if (!$pdf_info) {
        echo "<script>
            alert('Error: PDF file not found.');
            window.location.href = 'document.php';
        </script>";
        exit;
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Confirm Delete PDF</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #0f0f23, #1a1a2e);
            color: #ffffff;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .confirmation-card {
            background: #16213e;
            border-radius: 15px;
            padding: 30px;
            border: 1px solid #3a3a5c;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.5);
            max-width: 500px;
            width: 100%;
        }
        .warning-icon {
            font-size: 48px;
            color: #ff4757;
            margin-bottom: 20px;
        }
        .btn-danger {
            background: linear-gradient(135deg, #ff4757, #ff3742);
            border: none;
            border-radius: 8px;
            padding: 10px 25px;
        }
        .btn-secondary {
            background: transparent;
            border: 1px solid #8b8ba7;
            color: #8b8ba7;
            border-radius: 8px;
            padding: 10px 25px;
        }
        .btn-danger:hover {
            background: linear-gradient(135deg, #ff3742, #ff2e3a);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(255, 71, 87, 0.3);
        }
        .file-details {
            background: #1a1a2e;
            border-radius: 8px;
            padding: 15px;
            margin: 20px 0;
        }
    </style>
</head>
<body>
    <div class="confirmation-card text-center">
        <div class="warning-icon">⚠️</div>
        <h3 class="mb-4">Confirm Delete PDF</h3>
        
        <div class="file-details text-start">
            <p><strong>PDF File:</strong> <?= htmlspecialchars($pdf_info['name']) ?></p>
            <p><strong>Employee:</strong> <?= htmlspecialchars($employee_name) ?></p>
            <p><strong>Document ID:</strong> <?= $document_id ?></p>
            <p><strong>File Size:</strong> <?= round($pdf_info['size'] / 1024 / 1024, 2) ?> MB</p>
            <p><strong>Uploaded:</strong> <?= date('M j, Y g:i A', strtotime($pdf_info['uploaded_at'])) ?></p>
        </div>
        
        <p class="text-warning mb-4">
            <i class="fas fa-exclamation-triangle"></i>
            This action cannot be undone. The PDF file will be permanently deleted.
        </p>
        
        <form method="post" class="d-flex gap-3 justify-content-center">
            <input type="hidden" name="confirm_delete" value="1">
            <input type="hidden" name="document_id" value="<?= $document_id ?>">
            <input type="hidden" name="pdf_index" value="<?= $pdf_index ?>">
            
            <button type="submit" class="btn btn-danger">
                <i class="fas fa-trash"></i> Delete PDF
            </button>
            <a href="document.php" class="btn btn-secondary">
                <i class="fas fa-times"></i> Cancel
            </a>
        </form>
    </div>

    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/js/all.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php
} else {
    // Missing parameters
    echo "<script>
        alert('Error: Missing parameters.');
        window.location.href = 'document.php';
    </script>";
}
?>