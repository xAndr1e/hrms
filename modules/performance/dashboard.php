<?php
session_start();
include 'connection.php';

// --- Access control: require login ---
if (!isset($_SESSION['user_id'])) {
  header("Location: login.php");
  exit();
}

$user_id = $_SESSION['user_id'];

// --- Fetch logged-in employee name, ID & role ---
$user_query = "
    SELECT e.employee_id, e.first_name, e.last_name, e.department
    FROM user_accounts u
    LEFT JOIN em_employee e ON u.employee_id = e.employee_id
    WHERE u.user_id = ?
";
$stmt = $conn->prepare($user_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_result = $stmt->get_result()->fetch_assoc();

$employee_id = $user_result['employee_id'] ?? 'N/A';
$full_name   = ($user_result['first_name'] ?? 'User') . ' ' . ($user_result['last_name'] ?? '');
$department  = $user_result['department'] ?? '';

$user_role = ($department === 'HR/STAFF') ? 'Admin' : 'Employee';
$is_admin  = (strtolower($user_role) === 'admin');

$stmt->close();

if ($conn->connect_error) {
  die("Connection failed: " . $conn->connect_error);
}

// --- Evaluation counts ---
$total_employees_sql = "SELECT COUNT(*) as total FROM em_employee";
$evaluated_sql       = "SELECT COUNT(DISTINCT employee_id) as evaluated FROM pm_evaluations";
$not_evaluated_sql   = "
    SELECT COUNT(*) as not_eval
    FROM em_employee e
    WHERE e.employee_id NOT IN (SELECT DISTINCT employee_id FROM pm_evaluations)
";

$total_employees = $conn->query($total_employees_sql)->fetch_assoc()['total'] ?? 0;
$total_evaluated = $conn->query($evaluated_sql)->fetch_assoc()['evaluated'] ?? 0;
$total_not_eval  = $conn->query($not_evaluated_sql)->fetch_assoc()['not_eval'] ?? 0;

// --- 📅 Attendance filter (weekly, monthly, yearly) ---
$filter = $_GET['filter'] ?? 'weekly';

// --- 🧠 Remember Admin View Mode (overall/self) ---
if ($is_admin) {
  if (isset($_GET['view'])) {
    $_SESSION['view_mode'] = $_GET['view'];
  }
  $view_mode = $_SESSION['view_mode'] ?? 'overall';
} else {
  $view_mode = 'self';
}

if ($filter === 'weekly') {
  $where_date = "WEEK(attendance_date) = WEEK(CURDATE()) AND YEAR(attendance_date) = YEAR(CURDATE())";
} elseif ($filter === 'monthly') {
  $where_date = "MONTH(attendance_date) = MONTH(CURDATE()) AND YEAR(attendance_date) = YEAR(CURDATE())";
} elseif ($filter === 'yearly') {
  $where_date = "YEAR(attendance_date) = YEAR(CURDATE())";
}

// --- Query Attendance ---
if ($is_admin) {
  if ($view_mode === 'self') {
    // 👤 Admin’s own attendance
    $where_date_clause = $where_date;
    $group_by = ($filter === 'yearly') ? "MONTH(attendance_date)" : "DAY(attendance_date)";
    $label_field = ($filter === 'yearly') ? "MONTHNAME(attendance_date)" : "DAY(attendance_date)";

    $attendance_query = "
      SELECT 
        $label_field AS label,
        SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present_count,
        SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS absent_count,
        SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS late_count
      FROM taam_attendance
      WHERE $where_date_clause AND employee_id = ?
      GROUP BY $group_by
      ORDER BY MIN(attendance_date)
    ";
    $stmt = $conn->prepare($attendance_query);
    $stmt->bind_param("i", $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();

    $attendance_data = [];
    if ($result && $result->num_rows > 0) {
      while ($row = $result->fetch_assoc()) {
        $attendance_data[$row['label']] = [
          'present' => (int)$row['present_count'],
          'absent' => (int)$row['absent_count'],
          'late' => (int)$row['late_count']
        ];
      }
    }
  } else {
    // ✅ Admin: overall totals (unique employees counted once per status)
    $attendance_query = "
      SELECT 
        COUNT(DISTINCT CASE WHEN status = 'present' THEN employee_id END) AS present_count,
        COUNT(DISTINCT CASE WHEN status = 'absent' THEN employee_id END) AS absent_count,
        COUNT(DISTINCT CASE WHEN status = 'late' THEN employee_id END) AS late_count
      FROM taam_attendance
      WHERE $where_date
    ";
    $attendance_totals = $conn->query($attendance_query)->fetch_assoc();

    $attendance_data = [
      'present' => (int)($attendance_totals['present_count'] ?? 0),
      'absent'  => (int)($attendance_totals['absent_count'] ?? 0),
      'late'    => (int)($attendance_totals['late_count'] ?? 0)
    ];
  }
} else {
  // 👤 Employee: personal trend per day/month
  $where_date_clause = $where_date;
  $group_by = ($filter === 'yearly') ? "MONTH(attendance_date)" : "DAY(attendance_date)";
  $label_field = ($filter === 'yearly') ? "MONTHNAME(attendance_date)" : "DAY(attendance_date)";

  $attendance_query = "
    SELECT 
      $label_field AS label,
      SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present_count,
      SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS absent_count,
      SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS late_count
    FROM taam_attendance
    WHERE $where_date_clause AND employee_id = ?
    GROUP BY $group_by
    ORDER BY MIN(attendance_date)
  ";
  $stmt = $conn->prepare($attendance_query);
  $stmt->bind_param("i", $employee_id);
  $stmt->execute();
  $result = $stmt->get_result();

  $attendance_data = [];
  if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
      $attendance_data[$row['label']] = [
        'present' => (int)$row['present_count'],
        'absent' => (int)$row['absent_count'],
        'late' => (int)$row['late_count']
      ];
    }
  }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Dashboard - Bestlink College HR</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="layout.css">
  <style>
    body { font-family: Arial, sans-serif; background: var(--bg-primary); color: var(--text-primary); margin: 0; }
    .main { margin-left: 220px; margin-top: 60px; padding: 20px; }
    .welcome-box { background: var(--bg-card); margin: 20px 60px; padding: 15px 20px; border-radius: 12px; box-shadow: 0 4px 8px rgba(0,0,0,0.3); font-size: 18px; font-weight: bold; color: var(--text-primary); }
    .welcome-box small { display: block; font-size: 14px; font-weight: normal; color: var(--text-secondary); }
    .box-container { display: flex; gap: 20px; background: var(--bg-card); margin: 30px 60px; padding: 20px; border-radius: 12px; box-shadow: 0 4px 8px rgba(0,0,0,0.3); justify-content: center; }
    .stat { flex: 1; text-align: center; padding: 15px; border-radius: 10px; color: white; }
    .green { background: #00c853; }
    .red { background: #d50000; }
    .yellow { background: #ffb300; }
    .chart-wrapper { display: flex; justify-content: space-between; align-items: stretch; margin: 20px 60px; gap: 20px; flex-wrap: nowrap; }
    .chart-container { flex: 1; max-width: 280px; background: var(--bg-card); padding: 20px; border-radius: 12px; box-shadow: 0 4px 8px rgba(0,0,0,0.3); align-self: flex-start; }
    .line-chart-container { flex: 2; background: var(--bg-card); padding: 25px; border-radius: 12px; box-shadow: 0 4px 8px rgba(0,0,0,0.3); width: 500px; height: 300px; position: relative; }
    .chart-title { font-weight: bold; text-align: center; margin-bottom: 10px; font-size: 15px; color: var(--text-primary); }
    .filter-select { position: absolute; top: 0; right: 10px; background: var(--bg-secondary); color: white; border: 1px solid var(--accent); border-radius: 6px; padding: 5px; font-size: 13px; }
  </style>
</head>
<body>

<?php include "header.php"; ?>
<?php $user_role = strtolower($user_role); include 'sidebar.php'; ?>

<div class="main">
  <div class="welcome-box">
    👋 Welcome back, <strong><?= htmlspecialchars($full_name) ?></strong> (<?= htmlspecialchars($user_role) ?>)
    <small>Employee ID: <?= htmlspecialchars($employee_id) ?></small>
  </div>

  <h2 style="color: var(--accent); margin-left: 60px;">
    <i class="fa-solid fa-chart-pie"></i> Dashboard
  </h2>

  <div class="box-container">
    <div class="stat green"><h2><?= $total_evaluated ?></h2><p>Evaluated</p></div>
    <div class="stat red"><h2><?= $total_not_eval ?></h2><p>Not Evaluated</p></div>
    <div class="stat yellow"><h2><?= $total_employees ?></h2><p>Total Employees</p></div>
  </div>

  <div class="chart-wrapper">
    <div class="chart-container">
      <div class="chart-title">Evaluation Summary</div>
      <canvas id="evaluationChart"></canvas>
    </div>

    <div class="line-chart-container">
      <div class="chart-title">
        <?php if ($is_admin): ?>
          <?= $view_mode === 'self' ? 'My Attendance' : 'Overall Employee Attendance Totals' ?> (<?= ucfirst($filter) ?>)
        <?php else: ?>
          My Attendance (<?= ucfirst($filter) ?>)
        <?php endif; ?>
      </div>

      <?php if ($is_admin): ?>
        <div style="position:absolute; top:0; left:10px; display:flex; gap:8px;">
          <a href="?filter=<?= $filter ?>&view=overall" style="background:<?= $view_mode==='overall'?'var(--accent)':'var(--bg-secondary)' ?>; color:white; padding:5px 10px; border-radius:6px; text-decoration:none; font-size:13px;">Overall</a>
          <a href="?filter=<?= $filter ?>&view=self" style="background:<?= $view_mode==='self'?'var(--accent)':'var(--bg-secondary)' ?>; color:white; padding:5px 10px; border-radius:6px; text-decoration:none; font-size:13px;">Self</a>
        </div>
      <?php endif; ?>

      <!-- 📅 Filter Dropdown -->
      <form method="get" style="margin:0;">
        <input type="hidden" name="view" value="<?= $view_mode ?>"> <!-- ✅ Keep view mode -->
        <select class="filter-select" name="filter" onchange="this.form.submit()">
          <option value="weekly" <?= $filter==='weekly'?'selected':'' ?>>Weekly</option>
          <option value="monthly" <?= $filter==='monthly'?'selected':'' ?>>Monthly</option>
          <option value="yearly" <?= $filter==='yearly'?'selected':'' ?>>Yearly</option>
        </select>
      </form>

      <canvas id="attendanceChart"></canvas>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels"></script>
<script>
const varAccent = getComputedStyle(document.documentElement).getPropertyValue('--accent') || '#00d9ff';

new Chart(document.getElementById('evaluationChart').getContext('2d'), {
  type: 'pie',
  data: {
    labels: ['Evaluated', 'Not Evaluated'],
    datasets: [{
      data: [<?= $total_evaluated ?>, <?= $total_not_eval ?>],
      backgroundColor: ['#00c853', '#d50000'],
      borderColor: varAccent,
      borderWidth: 2
    }]
  },
  options: {
    plugins: {
      legend: { position: 'bottom', labels: { color: 'white' } },
      datalabels: {
        color: '#fff',
        font: { weight: 'bold', size: 12 },
        formatter: (value, ctx) => {
          let total = ctx.chart.data.datasets[0].data.reduce((a, b) => a + b, 0);
          return total ? ((value / total) * 100).toFixed(1) + '%' : '0%';
        }
      }
    }
  },
  plugins: [ChartDataLabels]
});

<?php if ($is_admin && $view_mode === 'overall'): ?>
// ✅ Admin: Overall totals bar chart
new Chart(document.getElementById('attendanceChart').getContext('2d'), {
  type: 'bar',
  data: {
    labels: ['Present', 'Absent', 'Late'],
    datasets: [{
      label: 'Total Employees',
      data: [<?= $attendance_data['present'] ?>, <?= $attendance_data['absent'] ?>, <?= $attendance_data['late'] ?>],
      backgroundColor: ['#00c853', '#d50000', '#ffb300']
    }]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      datalabels: {
        color: '#fff',
        anchor: 'end',
        align: 'top',
        font: { weight: 'bold', size: 13 }
      }
    },
    scales: {
      y: { beginAtZero: true, ticks: { color: 'white' }, grid: { color: '#333' } },
      x: { ticks: { color: 'white' }, grid: { display: false } }
    }
  },
  plugins: [ChartDataLabels]
});
<?php else: ?>
// 👤 Employee or Admin (self): Trend per day/month
new Chart(document.getElementById('attendanceChart').getContext('2d'), {
  type: 'bar',
  data: {
    labels: <?= json_encode(array_keys($attendance_data)) ?>,
    datasets: [
      { label: 'Present', data: <?= json_encode(array_column($attendance_data, 'present')) ?>, backgroundColor: '#00c853' },
      { label: 'Absent', data: <?= json_encode(array_column($attendance_data, 'absent')) ?>, backgroundColor: '#d50000' },
      { label: 'Late', data: <?= json_encode(array_column($attendance_data, 'late')) ?>, backgroundColor: '#ffb300' }
    ]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    scales: {
      y: { beginAtZero: true, ticks: { color: 'white' }, grid: { color: '#333' } },
      x: { ticks: { color: 'white' }, grid: { display: false } }
    },
    plugins: {
      legend: { position: 'bottom', labels: { color: 'white' } },
      datalabels: { color: '#fff', anchor: 'end', align: 'top', font: { weight: 'bold', size: 12 } }
    }
  },
  plugins: [ChartDataLabels]
});
<?php endif; ?>
</script>

<script src="layout.js"></script>
</body>
</html>
