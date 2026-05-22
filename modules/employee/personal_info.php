<?php 
include 'db.php';
$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

$sql = "SELECT * FROM em_personal_info";
$result = $connection->query($sql);

$active = 'personal_info';
$base = "/hrms/modules/employee";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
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

        /* Search Container */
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
            border-color: #9b59b6;
            box-shadow: 0 0 15px rgba(155, 89, 182, 0.3);
            background: var(--bg-tertiary);
        }

        /* Action Buttons */
        .action-buttons { 
            display: flex; 
            gap: 10px; 
        }

        .btn-add { 
            background: linear-gradient(135deg, #9b59b6, #8e44ad);
            border: none; 
            border-radius: 25px; 
            padding: 12px 25px; 
            color: white; 
            text-decoration: none; 
            display: flex; 
            align-items: center; 
            gap: 8px; 
            transition: all 0.3s ease; 
            font-size: 14px;
            font-weight: 600;
        } 

        .btn-add:hover { 
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(155, 89, 182, 0.4);
            color: white; 
            text-decoration: none; 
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
            border-bottom: 2px solid #9b59b6;
            padding: 15px 12px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.8rem;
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
            padding: 12px 10px;
            border-bottom: 1px solid var(--border);
            vertical-align: middle;
            color: var(--text-secondary);
            font-size: 0.85rem;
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
            border-color: #9b59b6;
            box-shadow: 0 8px 25px rgba(155, 89, 182, 0.2);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 5px;
            color: var(--text-primary);
        }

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
            
            .table-container {
                padding: 15px;
                overflow-x: auto;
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
            background: #9b59b6;
            border-radius: 10px;
        }

        .table-container::-webkit-scrollbar-thumb:hover {
            background: #8e44ad;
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
        <h1 class="page-title">Personal Information</h1>
        <p class="page-subtitle">Manage and view all employee personal records and contact information</p>
        
        <!-- Stats Summary -->
        <div class="stats-summary">
            <?php
            // Get personal info statistics
            $total_records = $connection->query("SELECT COUNT(*) as total FROM em_personal_info")->fetch_assoc()['total'] ?? 0;
            $with_email = $connection->query("SELECT COUNT(*) as total FROM em_personal_info WHERE email IS NOT NULL AND email != ''")->fetch_assoc()['total'] ?? 0;
            $with_emergency = $connection->query("SELECT COUNT(*) as total FROM em_personal_info WHERE emergency_name IS NOT NULL AND emergency_name != ''")->fetch_assoc()['total'] ?? 0;
            ?>
            <div class="stat-card">
                <div class="stat-number"><?= $total_records ?></div>
                <div class="stat-label">Total Records</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $with_email ?></div>
                <div class="stat-label">With Email</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= $with_emergency ?></div>
                <div class="stat-label">Emergency Contacts</div>
            </div>
        </div>
    </div>

    <!-- Search Box and Add Button Container -->
    <div class="search-container">
        <!-- Search Box -->
        <div class="search-box">
            <input type="text" id="searchInput" placeholder="Search by Personal ID, Employee ID, or email...">
        </div>
        
        <!-- Add Info Button -->
        <div class="action-buttons">
            <a href="add_info.php" class="btn-add">
                <i class="fas fa-plus"></i> Add Personal Info
            </a>
        </div>
    </div>

    <!-- Employee Table -->
    <div class="table-container">
        <table class="table table-hover align-middle" id="employeeTable">
            <thead>
                <tr>
                    <th>Personal ID</th>
                    <th>Employee ID</th>
                    <th>Date of Birth</th>
                    <th>Gender</th>
                    <th>Civil Status</th>
                    <th>Contact Number</th>
                    <th>Email</th>
                    <th>Address</th>
                    <th>Emergency Name</th>
                    <th>Emergency Contact</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && $result->num_rows > 0): ?>
                    <?php while ($row = $result->fetch_assoc()): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($row['personal_id']) ?></strong></td>
                            <td><?= htmlspecialchars($row['employee_id']) ?></td> <!-- FIXED: Changed from 'id' to 'employee_id' -->
                            <td><?= htmlspecialchars($row['date_of_birth']) ?></td>
                            <td><?= htmlspecialchars($row['gender']) ?></td>
                            <td><?= htmlspecialchars($row['civil_status']) ?></td>
                            <td><?= htmlspecialchars($row['contact_number']) ?></td>
                            <td><?= htmlspecialchars($row['email']) ?></td>
                            <td><?= htmlspecialchars($row['address']) ?></td>
                            <td><?= htmlspecialchars($row['emergency_name']) ?></td>
                            <td><?= htmlspecialchars($row['emergency_contact']) ?></td>
                            <td>
                                <div class="btn-group" role="group">
                                    <a class="btn btn-sm btn-primary" href="update_personal.php?personal_id=<?= $row['personal_id'] ?>" title="Update Record"> <!-- FIXED: Changed parameter -->
                                        <i class="fas fa-edit"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="11" class="text-center" style="color: var(--text-secondary);">
                            No personal records found.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Search Script -->
<script>
document.getElementById("searchInput").addEventListener("keyup", function() {
    let filter = this.value.toUpperCase();
    let rows = document.querySelector("#employeeTable tbody").rows;
    for (let i = 0; i < rows.length; i++) {
        let personalId = rows[i].cells[0].textContent.toUpperCase();
        let employeeId = rows[i].cells[1].textContent.toUpperCase();
        let email = rows[i].cells[6].textContent.toUpperCase();
        
        let match = personalId.indexOf(filter) > -1 || 
                   employeeId.indexOf(filter) > -1 || 
                   email.indexOf(filter) > -1;
        
        rows[i].style.display = match ? "" : "none";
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