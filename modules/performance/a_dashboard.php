<?php
session_start();
include 'connection.php';

// --- Access control: require login ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// --- Fetch logged-in employee info ---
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
$stmt->close();

$employee_id = $user_result['employee_id'] ?? 'N/A';
$full_name   = ($user_result['first_name'] ?? 'User') . ' ' . ($user_result['last_name'] ?? '');
$department  = $user_result['department'] ?? '';
$user_role   = ($department === 'HR/STAFF') ? 'Admin' : 'Employee';
$is_admin    = (strtolower($user_role) === 'admin');

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// --- Evaluation Counts ---
$total_employees = $conn->query("SELECT COUNT(*) as total FROM em_employee")->fetch_assoc()['total'] ?? 0;
$total_evaluated = $conn->query("SELECT COUNT(DISTINCT employee_id) as evaluated FROM pm_evaluations")->fetch_assoc()['evaluated'] ?? 0;
$total_not_eval  = $conn->query("
    SELECT COUNT(*) as not_eval
    FROM em_employee e
    WHERE e.employee_id NOT IN (SELECT DISTINCT employee_id FROM pm_evaluations)
")->fetch_assoc()['not_eval'] ?? 0;

// --- Attendance Filter & View Mode ---
$filter = $_GET['filter'] ?? 'weekly';
$selected_date = $_GET['date'] ?? date('Y-m-d');
$selected_year = date('Y', strtotime($selected_date));
$selected_month = date('m', strtotime($selected_date));

// Admin view mode toggle
if ($is_admin) {
    if (isset($_GET['view'])) {
        $_SESSION['view_mode'] = $_GET['view'];
    }
    $view_mode = $_SESSION['view_mode'] ?? 'overall';
} else {
    $view_mode = 'self';
}

// --- Determine Date Filter ---
switch ($filter) {
    case 'weekly':
        $where_date = "WEEK(attendance_date) = WEEK('$selected_date') AND YEAR(attendance_date) = YEAR('$selected_date')";
        $group_by   = "DAY(attendance_date)";
        $label_field = "DAY(attendance_date)";
        break;
    case 'monthly':
        $where_date = "YEAR(attendance_date) = $selected_year AND MONTH(attendance_date) = $selected_month";
        $group_by   = "DAY(attendance_date)";
        $label_field = "DAY(attendance_date)";
        break;
    case 'yearly':
        $where_date = "YEAR(attendance_date) = $selected_year";
        $group_by   = "MONTH(attendance_date)";
        $label_field = "MONTH(attendance_date)";
        break;
    default:
        $where_date = "YEAR(attendance_date) = $selected_year AND MONTH(attendance_date) = $selected_month";
        $group_by   = "DAY(attendance_date)";
        $label_field = "DAY(attendance_date)";
        break;
}

// --- Attendance Query ---
if ($is_admin && $view_mode === 'overall') {
    $attendance_query = "
        SELECT 
            $label_field AS label,
            COUNT(DISTINCT CASE WHEN status = 'present' THEN employee_id END) AS present_count,
            COUNT(DISTINCT CASE WHEN status = 'absent' THEN employee_id END) AS absent_count,
            COUNT(DISTINCT CASE WHEN status = 'late' THEN employee_id END) AS late_count
        FROM taam_attendance
        WHERE $where_date
        GROUP BY $group_by
        ORDER BY $group_by
    ";
    $result = $conn->query($attendance_query);
} else {
    $attendance_query = "
        SELECT 
            $label_field AS label,
            SUM(CASE WHEN status = 'present' THEN 1 ELSE 0 END) AS present_count,
            SUM(CASE WHEN status = 'absent' THEN 1 ELSE 0 END) AS absent_count,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) AS late_count
        FROM taam_attendance
        WHERE $where_date AND employee_id = ?
        GROUP BY $group_by
        ORDER BY $group_by
    ";
    $stmt = $conn->prepare($attendance_query);
    $stmt->bind_param("i", $employee_id);
    $stmt->execute();
    $result = $stmt->get_result();
}

// --- Store attendance data ---
$attendance_data = [];
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $attendance_data[$row['label']] = [
            'present' => (int)$row['present_count'],
            'absent'  => (int)$row['absent_count'],
            'late'    => (int)$row['late_count']
        ];
    }
}

// --- Prepare Chart Data ---
$labels = $present = $absent = $late = [];
$y_axis_max = 0;

if ($filter === 'weekly' || $filter === 'monthly') {
    $days_in_month = cal_days_in_month(CAL_GREGORIAN, $selected_month, $selected_year);
    for ($day = 1; $day <= $days_in_month; $day++) {
        $labels[]  = $day;
        $present[] = $attendance_data[$day]['present'] ?? 0;
        $absent[]  = $attendance_data[$day]['absent'] ?? 0;
        $late[]    = $attendance_data[$day]['late'] ?? 0;
    }
    $y_axis_max = max(max($present), max($absent), max($late), 5);
} elseif ($filter === 'yearly') {
    $months = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'May',6=>'Jun',7=>'Jul',8=>'Aug',9=>'Sep',10=>'Oct',11=>'Nov',12=>'Dec'];
    foreach ($months as $num => $abbr) {
        $labels[]  = $abbr;
        $present[] = $attendance_data[$num]['present'] ?? 0;
        $absent[]  = $attendance_data[$num]['absent'] ?? 0;
        $late[]    = $attendance_data[$num]['late'] ?? 0;
    }
    $y_axis_max = max(max($present), max($absent), max($late), 31);
}

$days    = json_encode($labels);
$present = json_encode($present);
$absent  = json_encode($absent);
$late    = json_encode($late);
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
.welcome-box small { display: block; font-size: 14px; color: var(--text-secondary); }
.box-container { display: flex; gap: 20px; background: var(--bg-card); margin: 30px 60px; padding: 20px; border-radius: 12px; box-shadow: 0 4px 8px rgba(0,0,0,0.3); justify-content: center; }
.stat { flex: 1; text-align: center; padding: 15px; border-radius: 10px; color: white; }
.green { background: #00c853; }
.red { background: #d50000; }
.yellow { background: #ffb300; }
.chart-wrapper { display: flex; justify-content: space-between; align-items: stretch; margin: 20px 60px; gap: 20px; }
.line-chart-container { flex: 2; background: var(--bg-card); padding: 25px; padding-bottom: 80px; border-radius: 12px; box-shadow: 0 4px 8px rgba(0,0,0,0.3); height: 400px; }
.chart-title { font-weight: bold; text-align: center; margin-bottom: 10px; font-size: 15px; color: var(--text-primary); }

/* --- Pie Chart Container --- */
.pie-chart-container {
    width: 100%;
    max-width: 280px;
    background: var(--bg-card);
    padding: 20px;
    border-radius: 12px;
    box-shadow: 0 4px 8px rgba(0,0,0,0.3);

    display: flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    margin: 0 auto;
}

.pie-chart-container canvas {
    width: 100% !important;
    max-width: 200px;
    height: auto !important;
}

.chart-controls {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 12px;
}
.left-controls { display: flex; align-items: center; gap: 10px; }
.right-controls { display: flex; align-items: center; }
.date-input { background: #fff; color: #000; border: 1px solid #ccc; border-radius: 6px; padding: 6px 10px; font-size: 13px; outline: none; transition: 0.2s; }
.date-input:hover { box-shadow: 0 0 5px rgba(0,0,0,0.2); }
.today-btn { background: #007bff; color: #fff; border: none; border-radius: 6px; padding: 6px 10px; font-size: 13px; cursor: pointer; transition: 0.2s; }
.today-btn:hover { background: #0056b3; }
.filter-select { background: var(--bg-secondary); color: white; border: 1px solid var(--accent); border-radius: 6px; padding: 6px 10px; font-size: 13px; cursor: pointer; }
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

  <div class="box-container">
    <div class="stat green"><h2><?= $total_evaluated ?></h2><p>Evaluated</p></div>
    <div class="stat red"><h2><?= $total_not_eval ?></h2><p>Not Evaluated</p></div>
    <div class="stat yellow"><h2><?= $total_employees ?></h2><p>Total Employees</p></div>
  </div>

  <div class="chart-wrapper">
    <div class="pie-chart-container">
      <div class="chart-title">Evaluation Summary</div>
      <canvas id="evaluationChart"></canvas>
    </div>

    <div class="line-chart-container">
      <div class="chart-title"><?= $is_admin ? ($view_mode==='overall'?'Overall Employee Attendance':'My Attendance') : 'My Attendance' ?> (<?= ucfirst($filter) ?>)</div>

      <form method="get" class="chart-controls">
        <div class="left-controls">
          <label style="color:white;">Select Date:</label>
          <input type="date" name="date" value="<?= htmlspecialchars($selected_date) ?>" class="date-input" onchange="autoAdjustFilter(this.value)">
          <button type="button" class="today-btn" onclick="goToday()">Today</button>
        </div>
        <div class="right-controls">
          <?php if($is_admin): ?>
          <select class="filter-select" name="view" onchange="this.form.submit()">
            <option value="overall" <?= $view_mode==='overall'?'selected':'' ?>>Overall</option>
            <option value="self" <?= $view_mode==='self'?'selected':'' ?>>Self</option>
          </select>
          <?php endif; ?>
          <select class="filter-select" name="filter" onchange="this.form.submit()">
            <option value="weekly" <?= $filter==='weekly'?'selected':'' ?>>Weekly</option>
            <option value="monthly" <?= $filter==='monthly'?'selected':'' ?>>Monthly</option>
            <option value="yearly" <?= $filter==='yearly'?'selected':'' ?>>Yearly</option>
          </select>
        </div>
      </form>

      <canvas id="attendanceChart"></canvas>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels"></script>
<script>
function autoAdjustFilter(selectedDate) {
  if (!selectedDate) return;
  document.querySelector('.date-input').form.submit();
}
function goToday() {
  const now = new Date();
  document.querySelector('.date-input').value = now.toISOString().split('T')[0];
  document.querySelector('.date-input').form.submit();
}

// --- Evaluation Pie Chart ---
new Chart(document.getElementById('evaluationChart'), {
  type: 'pie',
  data: {
    labels: ['Evaluated','Not Evaluated'],
    datasets: [{data:[<?= $total_evaluated ?>,<?= $total_not_eval ?>],backgroundColor:['#00c853','#d50000'],borderWidth:2}]
  },
  options: {
    plugins:{legend:{position:'bottom',labels:{color:'white'}},datalabels:{color:'#fff',font:{weight:'bold',size:16},formatter:(val,ctx)=>{let total=ctx.chart.data.datasets[0].data.reduce((a,b)=>a+b,0);return total?((val/total)*100).toFixed(1)+'%':'0%';},align:'center',anchor:'center'}}
  },
  plugins:[ChartDataLabels]
});

// --- Attendance Bar Chart ---
new Chart(document.getElementById('attendanceChart'), {
  type:'bar',
  data:{
    labels:<?= $days ?>,
    datasets:[
      {label:'Present',data:<?= $present ?>,backgroundColor:'#00c853'},
      {label:'Absent',data:<?= $absent ?>,backgroundColor:'#d50000'},
      {label:'Late',data:<?= $late ?>,backgroundColor:'#ffb300'}
    ]
  },
  options:{
    responsive:true,
    maintainAspectRatio:false,
    scales:{
      y:{beginAtZero:true,max:<?= $y_axis_max ?>,ticks:{color:'white'},grid:{color:'#333'},title:{display:true,text:'Total Days',color:'white',font:{weight:'bold'}}},
      x:{ticks:{color:'white'},grid:{display:false}}
    },
    plugins:{
      legend:{position:'bottom',labels:{color:'white'}},
      datalabels:{color:'#fff',anchor:'end',align:'top',formatter:val=>val>0?val:''}
    }
  },
  plugins:[ChartDataLabels]
});
</script>
</body>
</html>
