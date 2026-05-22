<?php
if (!isset($user_role)) {
    session_start();
    include 'connection.php';

    $user_id = $_SESSION['user_id'] ?? null;

    if ($user_id) {
        $query = "
            SELECT e.department
            FROM user_accounts u
            LEFT JOIN em_employee e ON u.employee_id = e.employee_id
            WHERE u.user_id = ?
        ";
        $stmt = $conn->prepare($query);
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $dept = $stmt->get_result()->fetch_assoc()['department'] ?? '';

        // Determine user role (HR/STAFF = Admin)
        $user_role = (stripos($dept, 'HR') !== false || stripos($dept, 'STAFF') !== false)
            ? 'admin'
            : 'employee';
    } else {
        $user_role = 'employee';
    }
}
?>

<!-- Sidebar -->
<div class="sidebar" id="sidebar">

  <?php if ($user_role === 'employee'): ?>
    <a href="e_dashboard.php"><i class="fa fa-tachometer"></i><span>Dashboard</span></a>
      <a href="employees.php"><i class="fa fa-edit"></i><span>Evaluation</span></a>
      <a href="employee_summary.php"><i class="fa fa-users"></i><span>Evaluation Ranking</span></a>

  <?php elseif ($user_role === 'admin'): ?>
    <a href="a_dashboard.php"><i class="fa fa-tachometer"></i><span>Dashboard</span></a>
      <a href="employees.php"><i class="fa fa-edit"></i><span>Evaluation</span></a>
      <a href="employee_summary.php"><i class="fa fa-users"></i><span>Evaluation Ranking</span></a>
      <a href="performance_ranking.php"><i class="fa fa-chart-bar"></i><span>Performance Ranking</span></a>
      <a href="session.php"><i class="fa fa-clock"></i><span>Records of Evaluation</span></a>
      <a href="question_configuration.php"><i class="fa fa-gear"></i><span>Question Configuration</span></a>
  <?php endif; ?>

  <a href="/hrms/logout.php"><i class="fa fa-sign-out"></i><span>Logout</span></a>
</div>

<!-- Sidebar Styling -->
<style>
:root {
  --sidebar-bg: #1a1a2e;
  --sidebar-hover: #252545;
  --sidebar-active: #00d9ff;
  --sidebar-text: #ffffff;
  --sidebar-muted: #b0b0c2;
  --transition-speed: 0.3s;
}

/* Sidebar */
.sidebar {
  height: 100vh;
  width: 220px;
  background-color: var(--sidebar-bg);
  color: var(--sidebar-text);
  position: fixed;
  top: 55px;
  left: 0;
  overflow-x: hidden;
  transition: width var(--transition-speed);
  padding-top: 10px;
  box-shadow: 3px 0 10px rgba(0, 0, 0, 0.4);
  z-index: 1000;
}

.sidebar a {
  display: flex;
  align-items: center;
  padding: 12px 18px;
  color: var(--sidebar-text);
  text-decoration: none;
  font-size: 15px;
  transition: background var(--transition-speed), color var(--transition-speed);
  border-left: 4px solid transparent;
}

.sidebar a i {
  font-size: 18px;
  margin-right: 12px;
  min-width: 22px;
  text-align: center;
  color: var(--sidebar-muted);
  transition: color var(--transition-speed);
}

.sidebar a span {
  flex: 1;
  white-space: nowrap;
}

.sidebar a:hover {
  background-color: var(--sidebar-hover);
  border-left: 4px solid var(--sidebar-active);
}

.sidebar a:hover i {
  color: var(--sidebar-active);
}

.sidebar a.active {
  background-color: var(--sidebar-hover);
  border-left: 4px solid var(--sidebar-active);
  color: var(--sidebar-active);
}

.sidebar.collapsed {
  width: 65px;
}

.sidebar.collapsed a span {
  display: none;
}

.sidebar.collapsed a {
  justify-content: center;
}

.sidebar.collapsed i {
  margin: 0;
}

/* Adjust main content when collapsed */
.main {
  margin-left: 220px;
  margin-top: 60px;
  padding: 20px;
  transition: margin-left var(--transition-speed);
}
.sidebar.collapsed ~ .main {
  margin-left: 65px;
}

/* Responsive: Sidebar auto-collapse on small screens */
@media (max-width: 768px) {
  .sidebar {
    left: -220px;
  }
  .sidebar.active {
    left: 0;
  }
}
</style>

<!-- Sidebar Toggle Script -->
<script>
function toggleSidebar() {
  document.getElementById("sidebar").classList.toggle("collapsed");
}
</script>
