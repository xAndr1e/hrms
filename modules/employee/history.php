<?php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Check table structure first
$check_columns = $connection->query("SHOW COLUMNS FROM em_employee_history");
$columns = [];
while ($col = $check_columns->fetch_assoc()) {
    $columns[] = $col['Field'];
}

// Determine the correct employee ID column name
$employee_id_column = 'id'; // default
if (in_array('employee_id', $columns)) {
    $employee_id_column = 'employee_id';
} elseif (in_array('emp_id', $columns)) {
    $employee_id_column = 'emp_id';
} elseif (in_array('id', $columns)) {
    $employee_id_column = 'id';
}

$sql = "SELECT * FROM em_employee_history";
$result = $connection->query($sql);

$active = 'history';
$base = "/hrms/modules/employee";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Employee Work History - Kupal University</title>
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
            border-color: #00ff88;
            box-shadow: 0 0 15px rgba(0, 255, 136, 0.3);
            background: var(--bg-tertiary);
        }

        .action-buttons { 
            display: flex; 
            gap: 10px; 
        }

        .btn-add { 
            background: linear-gradient(135deg, #00ff88, #00cc6a);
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
            box-shadow: 0 8px 20px rgba(0, 255, 136, 0.4);
            color: var(--bg-primary); 
            text-decoration: none; 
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
        }

        .table {
            background: transparent;
            color: var(--text-primary);
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
            min-width: 1000px;
            width: 100%;
        }

        .table thead th {
            background: var(--bg-tertiary);
            color: var(--text-primary);
            border-bottom: 2px solid #00ff88;
            padding: 15px 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.8rem;
            white-space: nowrap;
            position: sticky;
            top: 0;
            z-index: 10;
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
            padding: 12px 12px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
            color: var(--text-secondary);
            font-size: 0.85rem;
            white-space: nowrap;
        }

        .table tbody tr:last-child td {
            border-bottom: none;
        }

        /* Button Styling */
        .btn {
            border-radius: 8px;
            padding: 6px 12px;
            font-size: 0.8rem;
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

        .table-wrapper {
            animation: fadeInUp 0.6s ease-out;
        }

        /* Fixed column styling for better scrolling */
        .fixed-column {
            position: sticky;
            left: 0;
            background: var(--bg-card);
            z-index: 5;
            border-right: 2px solid var(--border);
        }

        .fixed-column-header {
            position: sticky;
            left: 0;
            background: var(--bg-tertiary);
            z-index: 15;
            border-right: 2px solid #00ff88;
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
        }

        /* Scrollbar Styling */
        .table-scroll-container::-webkit-scrollbar {
            height: 12px;
        }

        .table-scroll-container::-webkit-scrollbar-track {
            background: var(--bg-tertiary);
            border-radius: 10px;
            margin: 0 10px;
        }

        .table-scroll-container::-webkit-scrollbar-thumb {
            background: #00ff88;
            border-radius: 10px;
            border: 2px solid var(--bg-tertiary);
        }

        .table-scroll-container::-webkit-scrollbar-thumb:hover {
            background: #00cc6a;
        }
    </style>
</head>
<body>
<?php
    include_once('../../public/partials/header.php');
    include_once ('../../public/partials/sidebar.php');
?>
<!-- Main Content -->
<div class="main-content">
    <!-- Dashboard Header -->
    <div class="dashboard-header">
        <h1 class="page-title">Employee Work History</h1>
        <p class="page-subtitle">Track and manage employee career progression and employment background</p>
    </div>

    <!-- Search Box and Add Button Container -->
    <div class="search-container">
        <!-- Search Box -->
        <div class="search-box">
            <input type="text" id="searchInput" placeholder="Search by Employee ID, Company, Position...">
        </div>
        
        <!-- Add History Button -->
        <div class="action-buttons">
            <a href="add_history.php" class="btn-add">
                <i class="fas fa-plus"></i> Add History
            </a>
        </div>
    </div>

    <!-- Table Container with Horizontal Scroll -->
    <div class="table-wrapper">
        <div class="table-scroll-container">
            <table class="table table-hover align-middle" id="historyTable">
                <thead>
                    <tr>
                        <th class="fixed-column-header">History ID</th>
                        <th>Employee ID</th>
                        <th>Company Name</th>
                        <th>Position</th>
                        <th>Department</th>
                        <th>Start Date</th>
                        <th>End Date</th>
                        <th>Reason for Leaving</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($result && $result->num_rows > 0): ?>
                        <?php while ($row = $result->fetch_assoc()): ?>
                            <tr>
                                <td class="fixed-column"><strong><?= htmlspecialchars($row['history_id']) ?></strong></td>
                                <td><?= htmlspecialchars($row[$employee_id_column] ?? 'N/A') ?></td>
                                <td><?= htmlspecialchars($row['company_name'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['position'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['department'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['start_date'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['end_date'] ?? '') ?></td>
                                <td><?= htmlspecialchars($row['reason_for_leaving'] ?? '') ?></td>
                                <td>
                                    <div class="btn-group" role="group">
                                        <a class="btn btn-sm btn-primary" href="update_history.php?history_id=<?= $row['history_id'] ?>" title="Update History">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                      
                                    </div>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="9" class="text-center" style="color: var(--text-secondary);">
                                No history records found.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Search Script -->
<script>
document.getElementById("searchInput").addEventListener("keyup", function() {
    let filter = this.value.toUpperCase();
    let rows = document.querySelector("#historyTable tbody").rows;
    for (let i = 0; i < rows.length; i++) {
        let cells = rows[i].cells;
        let match = false;
        // Search across multiple columns (Employee ID, Company, Position, Department)
        for (let j = 1; j < 5; j++) {
            if (cells[j].textContent.toUpperCase().indexOf(filter) > -1) {
                match = true;
                break;
            }
        }
        rows[i].style.display = match ? "" : "none";
    }
});

// Add hover effects
document.addEventListener('DOMContentLoaded', function() {
    const rows = document.querySelectorAll('#historyTable tbody tr');
    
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