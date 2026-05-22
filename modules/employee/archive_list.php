<?php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Handle Restore Action
if (isset($_GET['restore_id'])) {
    $employee_id = filter_input(INPUT_GET, 'restore_id', FILTER_VALIDATE_INT);
    
    if ($employee_id && $employee_id > 0) {
        // Start transaction for restore
        $connection->begin_transaction();
        
        try {
            // 1. Restore em_personal_info from archive
            $stmt = $connection->prepare("
                INSERT INTO em_personal_info 
                (personal_id, employee_id, date_of_birth, gender, civil_status, contact_number, email, address, emergency_name, emergency_contact)
                SELECT personal_id, employee_id, date_of_birth, gender, civil_status, contact_number, email, address, emergency_name, emergency_contact
                FROM em_personal_info_archive 
                WHERE employee_id = ?
            ");
            $stmt->bind_param("i", $employee_id);
            $stmt->execute();
            $stmt->close();
            
            // 2. Restore em_document_management from archive
            $stmt = $connection->prepare("
                INSERT INTO em_document_management 
                (document_id, employee_id, educational_attainment, certificate_type, training, license_no, sss, pag_ibig, philhealth, nbi_clearance, police_clearance, baranggay_clearance, date_uploaded, pdf_file)
                SELECT document_id, employee_id, educational_attainment, certificate_type, training, license_no, sss, pag_ibig, philhealth, nbi_clearance, police_clearance, baranggay_clearance, date_uploaded, pdf_file
                FROM em_document_management_archive 
                WHERE employee_id = ?
            ");
            $stmt->bind_param("i", $employee_id);
            $stmt->execute();
            $stmt->close();
            
            // 3. Restore em_employee_history from archive
            $stmt = $connection->prepare("
                INSERT INTO em_employee_history 
                (history_id, employee_id, company_name, position, department, start_date, end_date, reason_for_leaving)
                SELECT history_id, employee_id, company_name, position, department, start_date, end_date, reason_for_leaving
                FROM em_employee_history_archive 
                WHERE employee_id = ?
            ");
            $stmt->bind_param("i", $employee_id);
            $stmt->execute();
            $stmt->close();
            
            // 4. Update em_employee status back to 'Full-time'
            $stmt = $connection->prepare("UPDATE em_employee SET status = 'Full-time' WHERE employee_id = ?");
            $stmt->bind_param("i", $employee_id);
            $stmt->execute();
            $stmt->close();
            
            // 5. Update user_accountss archive_status
            $stmt = $connection->prepare("UPDATE user_accountss SET archive_status = 0 WHERE employee_id = ?");
            $stmt->bind_param("s", $employee_id);
            $stmt->execute();
            $stmt->close();
            
            // 6. Delete from archive tables after successful restore
            $connection->query("DELETE FROM em_personal_info_archive WHERE employee_id = $employee_id");
            $connection->query("DELETE FROM em_document_management_archive WHERE employee_id = $employee_id");
            $connection->query("DELETE FROM em_employee_history_archive WHERE employee_id = $employee_id");
            
            // Commit transaction
            $connection->commit();
            $restore_message = "Employee successfully restored with all data!";
            $message_type = "success";
            
        } catch (Exception $e) {
            // Rollback transaction on error
            $connection->rollback();
            $restore_message = "Error restoring employee: " . $e->getMessage();
            $message_type = "error";
        }
    }
}

// Get all archived employees
$sql = "SELECT * FROM em_employee WHERE status = 'Archived' ORDER BY department, last_name, first_name";
$result = $connection->query($sql);

$active = 'archive_list.php';
$base = "/hrms/modules/employee";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Archived Employees - Kupal University</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/hrms/public/styles/header.css">
    <link rel="stylesheet" href="/hrms/public/styles/sidebar.css">
    <link rel="icon" href="<?php echo $base; ?>/img/k.png" type="image/png">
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

        /* Navigation Buttons */
        .nav-buttons {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
        }

        .btn-nav {
            padding: 12px 25px;
            border: none;
            border-radius: 10px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--accent), #6c5ce7);
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, var(--accent-hover), #5b4cd6);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 217, 255, 0.3);
        }

        .btn-secondary {
            background: var(--bg-card);
            color: var(--text-primary);
            border: 1px solid var(--border);
        }

        .btn-secondary:hover {
            background: var(--bg-tertiary);
            border-color: var(--accent);
        }

        /* Search Box Styling */
        .search-box {
            margin-bottom: 25px;
            display: flex;
            justify-content: flex-end;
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
            border-color: var(--accent);
            box-shadow: 0 0 15px rgba(0, 217, 255, 0.3);
            background: var(--bg-tertiary);
        }

        /* Table Styling */
        .table-container {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 25px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 32px var(--shadow);
            overflow: hidden;
        }

        .table {
            background: transparent;
            color: var(--text-primary);
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }

        .table thead th {
            background: var(--bg-tertiary);
            color: var(--text-primary);
            border-bottom: 2px solid var(--accent);
            padding: 15px 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.85rem;
        }

        .table tbody tr {
            background: var(--bg-card);
            transition: all 0.3s ease;
            border-bottom: 1px solid var(--border);
        }

        .table tbody tr:hover {
            background: var(--bg-tertiary);
            transform: translateX(5px);
            box-shadow: 0 4px 15px var(--shadow);
        }

        .table tbody td {
            padding: 15px 12px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
            color: var(--text-secondary);
        }

        .table tbody tr:last-child td {
            border-bottom: none;
        }

        /* Status Badges */
        .status-badge {
            padding: 6px 16px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .status-archived {
            background: rgba(255, 71, 87, 0.2);
            color: var(--danger);
            border: 1px solid var(--danger);
        }

        /* Department Badges */
        .department-badge {
            padding: 6px 12px;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .dept-hr {
            background: rgba(0, 217, 255, 0.2);
            color: var(--accent);
            border: 1px solid var(--accent);
        }

        .dept-faculty {
            background: rgba(255, 165, 2, 0.2);
            color: var(--warning);
            border: 1px solid var(--warning);
        }

        .dept-liabilities {
            background: rgba(255, 71, 87, 0.2);
            color: var(--danger);
            border: 1px solid var(--danger);
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 8px;
            justify-content: center;
        }

        .btn-action {
            padding: 6px 12px;
            border: none;
            border-radius: 8px;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .btn-restore {
            background: rgba(0, 255, 136, 0.2);
            color: var(--success);
            border: 1px solid var(--success);
        }

        .btn-restore:hover {
            background: var(--success);
            color: var(--bg-primary);
        }

        .btn-view {
            background: rgba(0, 217, 255, 0.2);
            color: var(--accent);
            border: 1px solid var(--accent);
        }

        .btn-view:hover {
            background: var(--accent);
            color: var(--bg-primary);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-secondary);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            color: var(--text-muted);
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            color: var(--text-secondary);
        }

        .empty-state p {
            font-size: 1rem;
            margin-bottom: 0;
        }

        /* Animation */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .table-container {
            animation: fadeInUp 0.6s ease-out;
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
            border-color: var(--accent);
            box-shadow: 0 8px 25px rgba(0, 217, 255, 0.2);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .stat-total { color: var(--accent); }
        .stat-hr { color: var(--success); }
        .stat-faculty { color: var(--warning); }
        .stat-liabilities { color: var(--danger); }

        .stat-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 500;
        }

        /* Alert Messages */
        .alert-message {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: 1px solid;
            animation: fadeInUp 0.5s ease-out;
        }

        .alert-success {
            background: rgba(0, 255, 136, 0.1);
            color: var(--success);
            border-color: var(--success);
        }

        .alert-error {
            background: rgba(255, 71, 87, 0.1);
            color: var(--danger);
            border-color: var(--danger);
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
            
            .nav-buttons {
                flex-direction: column;
            }
            
            .search-box {
                justify-content: center;
            }
            
            .search-box input {
                width: 100%;
            }
            
            .table-container {
                padding: 15px;
                overflow-x: auto;
            }
            
            .stats-summary {
                grid-template-columns: 1fr;
                gap: 15px;
            }
            
            .action-buttons {
                flex-direction: column;
                gap: 5px;
            }
        }

        /* Scrollbar Styling */
        .table-container::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        .table-container::-webkit-scrollbar-track {
            background: var(--bg-tertiary);
            border-radius: 10px;
        }

        .table-container::-webkit-scrollbar-thumb {
            background: var(--accent);
            border-radius: 10px;
        }

        .table-container::-webkit-scrollbar-thumb:hover {
            background: var(--accent-hover);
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
        <h1 class="page-title">Archived Employees</h1>
        <p class="page-subtitle">View and manage archived employee records</p>
        
        <!-- Navigation Buttons -->
        <div class="nav-buttons">
            <a href="total_employees.php" class="btn-nav btn-primary">
                <i class="fas fa-arrow-left"></i> Back to Active Employees
            </a>
      
        </div>
        
        <!-- Stats Summary -->
        <div class="stats-summary">
            <?php
            // Get counts for archived employees by department
            $hr_count = $connection->query("SELECT COUNT(*) as total FROM em_employee WHERE department = 'HR/STAFF' AND status = 'Archived'")->fetch_assoc()['total'] ?? 0;
            $faculty_count = $connection->query("SELECT COUNT(*) as total FROM em_employee WHERE department = 'FACULTY' AND status = 'Archived'")->fetch_assoc()['total'] ?? 0;
            $liabilities_count = $connection->query("SELECT COUNT(*) as total FROM em_employee WHERE department = 'LIABILITIES' AND status = 'Archived'")->fetch_assoc()['total'] ?? 0;
            $total_count = $hr_count + $faculty_count + $liabilities_count;
            ?>
            <div class="stat-card">
                <div class="stat-number stat-total"><?= $total_count ?></div>
                <div class="stat-label">Total Archived</div>
            </div>
            <div class="stat-card">
                <div class="stat-number stat-hr"><?= $hr_count ?></div>
                <div class="stat-label">HR/Staff Archived</div>
            </div>
            <div class="stat-card">
                <div class="stat-number stat-faculty"><?= $faculty_count ?></div>
                <div class="stat-label">Faculty Archived</div>
            </div>
            <div class="stat-card">
                <div class="stat-number stat-liabilities"><?= $liabilities_count ?></div>
                <div class="stat-label">Liabilities Archived</div>
            </div>
        </div>
    </div>

    <!-- Restore Message -->
    <?php if (isset($restore_message)): ?>
        <div class="alert-message alert-<?= $message_type ?>">
            <i class="fas <?= $message_type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> me-2"></i>
            <?= htmlspecialchars($restore_message) ?>
        </div>
    <?php endif; ?>

    <!-- Search Box -->
    <div class="search-box">
        <input type="text" id="searchInput" placeholder="Search archived employees by name, ID, position, or department...">
    </div>

    <!-- Archived Employees Table -->
    <div class="table-container">
        <?php if ($result && $result->num_rows > 0): ?>
            <table class="table table-hover align-middle" id="employeeTable">
                <thead>
                    <tr>
                        <th>Employee ID</th>
                        <th>Last Name</th>
                        <th>First Name</th>
                        <th>Middle</th>
                        <th>Position</th>
                        <th>Department</th>
                        <th>Status</th>
                        <th>Date Hired</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <?php
                        // Determine department badge class
                        $deptClass = '';
                        if ($row['department'] === 'HR/STAFF') {
                            $deptClass = 'dept-hr';
                        } elseif ($row['department'] === 'FACULTY') {
                            $deptClass = 'dept-faculty';
                        } elseif ($row['department'] === 'LIABILITIES') {
                            $deptClass = 'dept-liabilities';
                        }
                        ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($row['employee_id']) ?></strong></td>
                            <td><?= htmlspecialchars($row['last_name']) ?></td>
                            <td><?= htmlspecialchars($row['first_name']) ?></td>
                            <td><?= htmlspecialchars($row['middle']) ?></td>
                            <td><?= htmlspecialchars($row['position']) ?></td>
                            <td><span class="department-badge <?= $deptClass ?>"><?= htmlspecialchars($row['department']) ?></span></td>
                            <td><span class="status-badge status-archived"><?= htmlspecialchars($row['status']) ?></span></td>
                            <td><?= htmlspecialchars($row['date_hired']) ?></td>
                            <td>
                                <div class="action-buttons">
                                    <a href="?restore_id=<?= $row['employee_id'] ?>" class="btn-action btn-restore">
                                        <i class="fas fa-undo"></i> Restore
                                    </a>
                                    <a href="view_employee.php?employee_id=<?= $row['employee_id'] ?>" class="btn-action btn-view">
                                        <i class="fas fa-eye"></i> View
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-archive"></i>
                <h3>No Archived Employees</h3>
                <p>There are currently no archived employee records.</p>
                <div style="margin-top: 20px;">
                    <a href="total_employees.php" class="btn-nav btn-primary">
                        <i class="fas fa-users"></i> View Active Employees
                    </a>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Search Script -->
<script>
document.getElementById("searchInput").addEventListener("keyup", function() {
    var filter = this.value.toUpperCase();
    var rows = document.querySelector("#employeeTable tbody").rows;

    for (let i = 0; i < rows.length; i++) {
        let employeeId = rows[i].cells[0].textContent.toUpperCase();
        let lastName = rows[i].cells[1].textContent.toUpperCase();
        let firstName = rows[i].cells[2].textContent.toUpperCase();
        let position = rows[i].cells[4].textContent.toUpperCase();
        let department = rows[i].cells[5].textContent.toUpperCase();

        rows[i].style.display = (employeeId.indexOf(filter) > -1 || 
                               lastName.indexOf(filter) > -1 || 
                               firstName.indexOf(filter) > -1 ||
                               position.indexOf(filter) > -1 ||
                               department.indexOf(filter) > -1) ? "" : "none";
    }
});

// Add hover effects
document.addEventListener('DOMContentLoaded', function() {
    const rows = document.querySelectorAll('#employeeTable tbody tr');
    
    rows.forEach(row => {
        row.addEventListener('mouseenter', function() {
            this.style.transform = 'translateX(5px)';
        });
        
        row.addEventListener('mouseleave', function() {
            this.style.transform = 'translateX(0)';
        });
    });

    // Add animation to stat cards
    const statCards = document.querySelectorAll('.stat-card');
    statCards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
    });

    // Add confirmation for restore
    const restoreButtons = document.querySelectorAll('.btn-restore');
    restoreButtons.forEach(button => {
        button.addEventListener('click', function(e) {
            if (!confirm('Are you sure you want to restore this employee? This will restore ALL their archived data including personal info, documents, and history.')) {
                e.preventDefault();
            }
        });
    });
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php $connection->close(); ?>