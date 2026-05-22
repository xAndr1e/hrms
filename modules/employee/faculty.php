<?php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Handle Archive Action - Redirect to confirmation page
if (isset($_GET['archive_id'])) {
    $employee_id = filter_input(INPUT_GET, 'archive_id', FILTER_VALIDATE_INT);
    
    if ($employee_id && $employee_id > 0) {
        // Redirect to archive confirmation page
        header("Location: archive_confirm.php?employee_id=" . $employee_id);
        exit();
    }
}

// Changed from em_faculty_dep to em_employee with department filter for FACULTY
$sql = "SELECT * FROM em_employee WHERE department = 'FACULTY' AND status != 'Archived'";
$result = $connection->query($sql);

$active = 'faculty';
$base = "/hrms/modules/employee";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Faculty Employee List - Kupal University</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/hrms/public/styles/header.css">
    <link rel="stylesheet" href="/hrms/public/styles/sidebar.css">
    <link rel="icon" href="<?= $base ?>/img/k.png" type="image/png">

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
            --info: #17a2b8;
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
            border-color: var(--warning);
            box-shadow: 0 0 15px rgba(255, 165, 2, 0.3);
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
            border-bottom: 2px solid var(--warning);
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
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
            display: inline-block;
            min-width: 80px;
            text-align: center;
            line-height: 1.2;
        }

        .status-full-time {
            background: rgba(0, 255, 136, 0.2);
            color: #00ff88;
            border: 1px solid #00ff88;
        }

        .status-part-time {
            background: rgba(255, 165, 2, 0.2);
            color: #ffa502;
            border: 1px solid #ffa502;
        }

        .status-contractual {
            background: rgba(0, 217, 255, 0.2);
            color: #00d9ff;
            border: 1px solid #00d9ff;
        }

        .status-probationary {
            background: rgba(108, 92, 231, 0.2);
            color: #6c5ce7;
            border: 1px solid #6c5ce7;
        }

        .status-archived {
            background: rgba(255, 71, 87, 0.2);
            color: #ff4757;
            border: 1px solid #ff4757;
        }

        .status-inactive {
            background: rgba(139, 139, 167, 0.2);
            color: #8b8ba7;
            border: 1px solid #8b8ba7;
        }

        .status-active {
            background: rgba(0, 255, 136, 0.2);
            color: #00ff88;
            border: 1px solid #00ff88;
        }

        /* Department Badges */
        .department-badge {
            padding: 6px 12px;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            white-space: nowrap;
            display: inline-block;
            min-width: 80px;
            text-align: center;
            line-height: 1.2;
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

        /* Button Styling */
        .btn-group .btn {
            border-radius: 8px;
            margin: 0 2px;
            transition: all 0.3s ease;
            border: 1px solid transparent;
        }

        .btn-outline-info {
            color: var(--accent);
            border-color: var(--accent);
        }

        .btn-outline-info:hover {
            background: var(--accent);
            color: var(--bg-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 217, 255, 0.3);
        }

        .btn-outline-secondary {
            color: var(--text-secondary);
            border-color: var(--text-secondary);
        }

        .btn-outline-secondary:hover {
            background: var(--text-secondary);
            color: var(--bg-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(184, 184, 212, 0.3);
        }

        .btn-outline-warning {
            color: var(--warning);
            border-color: var(--warning);
        }

        .btn-outline-warning:hover {
            background: var(--warning);
            color: var(--bg-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(255, 165, 2, 0.3);
        }

        .btn-outline-success {
            color: var(--success);
            border-color: var(--success);
        }

        .btn-outline-success:hover {
            background: var(--success);
            color: var(--bg-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(0, 255, 136, 0.3);
        }

        .btn-outline-primary {
            color: #6c5ce7;
            border-color: #6c5ce7;
        }

        .btn-outline-primary:hover {
            background: #6c5ce7;
            color: var(--bg-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(108, 92, 231, 0.3);
        }

        .btn-outline-danger {
            color: var(--danger);
            border-color: var(--danger);
        }

        .btn-outline-danger:hover {
            background: var(--danger);
            color: var(--bg-primary);
            transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(255, 71, 87, 0.3);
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
            border-color: var(--warning);
            box-shadow: 0 8px 25px rgba(255, 165, 2, 0.2);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .stat-total { color: var(--warning); }
        .stat-full-time { color: var(--success); }
        .stat-part-time { color: var(--info); }

        .stat-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 500;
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
            
            .btn-group {
                display: flex;
                flex-direction: column;
                gap: 5px;
            }
            
            .btn-group .btn {
                margin: 2px 0;
            }
            
            .stats-summary {
                grid-template-columns: 1fr;
                gap: 15px;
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
            background: var(--warning);
            border-radius: 10px;
        }

        .table-container::-webkit-scrollbar-thumb:hover {
            background: #ffb732;
        }
    </style>
</head>
<body>
<?php
    include_once('../../public/partials/header.php');
    include_once ('../../public/partials/sidebar.php');
?>

<div class="main-content">
    <!-- Dashboard Header -->
    <div class="dashboard-header">
        <h1 class="page-title">Faculty Department</h1>
        <p class="page-subtitle">Manage and view all faculty members and teaching staff</p>
        
        <!-- Stats Summary -->
        <?php
        // Get stats for faculty - updated for Full-time/Part-time only
        $stats_sql = "SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'Full-time' THEN 1 ELSE 0 END) as full_time,
            SUM(CASE WHEN status = 'Part-time' THEN 1 ELSE 0 END) as part_time
            FROM em_employee WHERE department = 'FACULTY' AND status != 'Archived'";
        $stats_result = $connection->query($stats_sql);
        $stats = $stats_result->fetch_assoc();
        ?>
        <div class="stats-summary">
            <div class="stat-card">
                <div class="stat-number stat-total"><?= $stats['total'] ?? 0 ?></div>
                <div class="stat-label">Total Faculty</div>
            </div>
            <div class="stat-card">
                <div class="stat-number stat-full-time"><?= $stats['full_time'] ?? 0 ?></div>
                <div class="stat-label">Full-time Faculty</div>
            </div>
            <div class="stat-card">
                <div class="stat-number stat-part-time"><?= $stats['part_time'] ?? 0 ?></div>
                <div class="stat-label">Part-time Faculty</div>
            </div>
        </div>
    </div>

    <!-- Search Box -->
    <div class="search-box">
        <input type="text" id="searchInput" placeholder="Search by name, employee ID, position, or department...">
    </div>

    <!-- Employee Table -->
    <div class="table-container">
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
                <?php 
                if ($result && $result->num_rows > 0) {
                    while ($row = $result->fetch_assoc()):
                        // Status badge mapping
                        if ($row['status'] === 'Full-time') {
                            $badgeClass = 'status-full-time';
                            $statusText = 'FULL-TIME';
                        } else {
                            $badgeClass = 'status-part-time';
                            $statusText = 'PART-TIME';
                        }
                        
                        // Department badge
                        $deptClass = 'dept-faculty';
                ?>
                <tr>
                    <td><strong><?= htmlspecialchars($row['employee_id']) ?></strong></td>
                    <td><?= htmlspecialchars($row['last_name']) ?></td>
                    <td><?= htmlspecialchars($row['first_name']) ?></td>
                    <td><?= htmlspecialchars($row['middle']) ?></td>
                    <td><?= htmlspecialchars($row['position']) ?></td>
                    <td>
                        <span class="department-badge <?= $deptClass ?>">
                            <?= htmlspecialchars($row['department']) ?>
                        </span>
                    </td>
                    <td><span class="status-badge <?= $badgeClass ?>"><?= $statusText ?></span></td>
                    <td><?= htmlspecialchars($row['date_hired']) ?></td>
                    <td>
                        <div class="btn-group" role="group" style="display: flex; flex-direction: row; gap: 6px;">
                            <a class="btn btn-sm btn-outline-info" href="view_employee.php?employee_id=<?= $row['employee_id'] ?>" title="View Info">
                                <i class="fas fa-eye"></i>
                            </a>
                            <a class="btn btn-sm btn-outline-secondary" href="view_document.php?employee_id=<?= $row['employee_id'] ?>" title="View Documents">
                                <i class="fas fa-file-alt"></i>
                            </a>
                            <a class="btn btn-sm btn-outline-warning" href="view_history.php?employee_id=<?= $row['employee_id'] ?>" title="View History">
                                <i class="fas fa-history"></i>
                            </a>
                            <a class="btn btn-sm btn-outline-success" href="view_faculty_schedule.php?employee_id=<?= $row['employee_id'] ?>" title="View Loads">
                                <i class="fas fa-book"></i>
                            </a>
                            <a class="btn btn-sm btn-outline-primary" href="update_employee.php?employee_id=<?= $row['employee_id'] ?>" title="Update Record">
                                <i class="fas fa-edit"></i>
                            </a>
                            <a class="btn btn-sm btn-outline-danger" href="?archive_id=<?= $row['employee_id'] ?>" 
                               title="Archive Employee"
                               onclick="return confirm('Are you sure you want to archive this faculty member? This will archive ALL their data including personal info, documents, history, and teaching loads.')">
                                <i class="fas fa-archive"></i>
                            </a>
                        </div>
                    </td>
                </tr>
                <?php 
                    endwhile;
                } else {
                    echo '<tr><td colspan="9" class="text-center text-muted py-4">No faculty members found</td></tr>';
                }
                ?>
            </tbody>
        </table>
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
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php $connection->close(); ?>