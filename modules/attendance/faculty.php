<?php
include 'db.php';
session_start();

$username = $_SESSION['username'] ?? 'Admin';
$employee_id = $_SESSION['employee_id'] ?? '0000';

// Changed from em_faculty_dep to em_employee with department filter for FACULTY
$sql = "SELECT * FROM em_employee WHERE department = 'FACULTY'";
$result = $conn->query($sql); // FIXED: Changed $connection to $conn

$active = 'faculty';
$base = "/hrms/modules/employee";
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Faculty Employee List - Bestlink College</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="<?= $base ?>/img/k.png" type="image/png">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <link href="faculty.css" rel="stylesheet" />
</head>
<body>

<aside class="sidebar">
            <div class="sidebar-header">
                <div class="user-avatar">
                    <i class="fas fa-user-tie"></i>
                </div>
                <h1><?= htmlspecialchars($username) ?></h1>
                <div class="welcome-text">Administrator</div>
                <p class="welcome-text"><?= htmlspecialchars($employee_id) ?></p>
            </div>
            
            <h2>Admin Panel</h2>
            <ul>
                <li><a href="faculty.php" class="menu-link"><i class="fas fa-calendar-alt"></i> Shift Schedule</a></li>
                <li><a href="attendancetracking.php" class="menu-link"><i class="fas fa-clipboard-check"></i> Attendance Tracking</a></li>
                <li><a href="leave_approval.php" class="menu-link"><i class="fas fa-file-signature"></i> Leave Approval</a></li>
                <li><a href="overtimerequest.php" class="menu-link"><i class="fas fa-clock"></i> Overtime Request</a></li>
                <li><a href="calendar2.php" class="menu-link"><i class="fas fa-calendar-day"></i> Holiday Management</a></li>
                <li><a href="/hrms/index.php" class="menu-link"><i class="fas fa-home"></i> Back to Home</a></li>
            </ul>
</aside> 

<div class="container">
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
                FROM em_employee WHERE department = 'FACULTY'";
            $stats_result = $conn->query($stats_sql); // FIXED: Changed $connection to $conn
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
                            // Updated badge classes for Full-time/Part-time only
                            if ($row['status'] === 'Full-time') {
                                $badgeClass = 'status-full-time';
                            } else {
                                $badgeClass = 'status-part-time';
                            }
                    ?>
                    <tr>
                        <td class="text-truncate"><strong><?= htmlspecialchars($row['employee_id']) ?></strong></td>
                        <td class="text-truncate"><?= htmlspecialchars($row['last_name']) ?></td>
                        <td class="text-truncate"><?= htmlspecialchars($row['first_name']) ?></td>
                        <td class="text-truncate"><?= htmlspecialchars($row['middle']) ?></td>
                        <td class="text-truncate"><?= htmlspecialchars($row['position']) ?></td>
                        <td class="text-truncate"><?= htmlspecialchars($row['department']) ?></td>
                        <td><span class="status-badge <?= $badgeClass ?>"><?= htmlspecialchars($row['status']) ?></span></td>
                        <td><?= htmlspecialchars($row['date_hired']) ?></td>
                        <td>
                            <div class="btn-group" role="group">
                                <a class="btn btn-sm btn-outline-success" href="shiftschedule.php?employee_id=<?= $row['employee_id'] ?>" title="View Loads">
                                    <i class="fas fa-book"></i>
                                </a>
                            </div>
                        </td>
                    </tr>
                    <?php 
                        endwhile;
                    } else {
                        echo '<tr><td colspan="9" class="no-data">No faculty members found</td></tr>';
                    }
                    ?>
                </tbody>
            </table>
        </div>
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
            this.style.transform = 'translateX(3px)';
        });
        
        row.addEventListener('mouseleave', function() {
            this.style.transform = 'translateX(0)';
        });
    });

    // Add animation to stat cards
    const statCards = document.querySelectorAll('.stat-card');
    statCards.forEach((card, index) => {
        card.style.animationDelay = (index * 0.1) + 's';
    });
});
</script>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
<?php $conn->close(); ?>