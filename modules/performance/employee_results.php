<?php
session_start();
include 'connection.php'; // must define $conn = new mysqli(...)

// --- Access control: require login ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// --- Fetch logged-in employee name, ID & role ---
// --- Fetch logged-in employee name, ID & role (derived from department) ---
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

// Get employee ID
$employee_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
if ($employee_id <= 0) {
    die("Invalid employee ID.");
}

/* ===============================================
   🧩 FETCH EMPLOYEE DETAILS (from em_employee)
   =============================================== */
$employee = $conn->query("
    SELECT employee_id, first_name, last_name, middle, department, position
    FROM em_employee
    WHERE employee_id = $employee_id
")->fetch_assoc();

if (!$employee) {
    die("Employee not found.");
}

/* ===============================================
   📄 PAGINATION SETUP
   =============================================== */
$limit  = 20;
$page   = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$offset = ($page - 1) * $limit;

/* ===============================================
   🔗 FETCH EVALUATION SESSIONS (no union)
   =============================================== */
$sql_sessions = "
    SELECT 
        s.id AS session_id, 
        s.evaluator_name, 
        s.created_at, 
        AVG(ev.score) AS session_avg
    FROM pm_evaluation_sessions s
    LEFT JOIN pm_evaluations ev ON s.id = ev.session_id
    WHERE s.employee_id = $employee_id
    GROUP BY s.id, s.evaluator_name, s.created_at
    ORDER BY s.created_at DESC
    LIMIT $limit OFFSET $offset
";
$sessions = $conn->query($sql_sessions);

/* Count total sessions */
$countResult = $conn->query("
    SELECT COUNT(DISTINCT s.id) AS total
    FROM pm_evaluation_sessions s
    WHERE s.employee_id = $employee_id
");
$totalRows = $countResult->fetch_assoc()['total'] ?? 0;
$totalPages = ceil($totalRows / $limit);

/* ===============================================
   🧮 COMPUTE TOTAL AVERAGE
   =============================================== */
$totalAvgResult = $conn->query("
    SELECT AVG(ev.score) AS total_avg
    FROM pm_evaluation_sessions s
    LEFT JOIN pm_evaluations ev ON s.id = ev.session_id
    WHERE s.employee_id = $employee_id
");
$totalAvg = $totalAvgResult->fetch_assoc()['total_avg'];

/* ===============================================
   🧠 HELPER FUNCTIONS
   =============================================== */
function avgClass($avg) {
    if ($avg === null) return "";
    if ($avg >= 4.0) return "high";
    if ($avg >= 2.5) return "medium";
    return "low";
}
function getRemarks($avg) {
    if ($avg === null) return "-";
    if ($avg >= 4.0) return "Excellent";
    if ($avg >= 2.5) return "Satisfactory";
    return "Needs Improvement";
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Employee Results</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="layout.css">

<style>
:root {
  --bg-primary: #0f0f23;
  --bg-secondary: #1a1a2e;
  --bg-tertiary: #16213e;
  --bg-card: #252545;
  --text-primary: #ffffff;
  --text-secondary: #b8b8d4;
  --accent: #00d9ff;
  --accent-hover: #00bfef;
  --success: #00ff88;
  --danger: #ff4757;
  --warning: #ffa502;
  --border: #3a3a5c;
  --shadow: rgba(0, 0, 0, 0.5);
}
body {
  background: var(--bg-primary);
  color: var(--text-primary);
  font-family: "Segoe UI", sans-serif;
  margin: 0; padding: 0;
}
.main {
  padding: 30px;
  background: var(--bg-secondary);
  min-height: 100vh;
  box-shadow: inset 0 0 10px var(--shadow);
}
h2 { text-align: center; color: var(--accent); margin-bottom: 20px; }
table {
  width: 100%;
  border-collapse: collapse;
  background: var(--bg-card);
  border-radius: 10px;
  overflow: hidden;
  box-shadow: 0 4px 10px var(--shadow);
}
th, td {
  border: 1px solid var(--border);
  padding: 10px;
  text-align: center;
  color: var(--text-secondary);
}
th { background: var(--bg-tertiary); color: var(--text-primary); text-transform: uppercase; }
tr:hover td { background: rgba(0, 217, 255, 0.1); }
.high { background: rgba(0,255,136,0.15); color: var(--success); font-weight: bold; }
.medium { background: rgba(255,165,2,0.15); color: var(--warning); font-weight: bold; }
.low { background: rgba(255,71,87,0.15); color: var(--danger); font-weight: bold; }
.btn-view {
  background: var(--accent);
  color: #fff;
  padding: 6px 12px;
  border-radius: 5px;
  transition: 0.3s;
}
.btn-view:hover { background: var(--accent-hover); }
.pagination { margin-top: 20px; text-align: center; }
.pagination a, .pagination strong {
  color: var(--text-primary);
  border: 1px solid var(--border);
  background: var(--bg-tertiary);
  padding: 6px 10px; margin: 3px; border-radius: 4px;
}
.pagination a:hover { background: var(--accent); color: #fff; }
.pagination strong { background: var(--accent); color: #fff; border-color: var(--accent); }
.avg-underline { text-decoration: underline; color: var(--accent); }
</style>
</head>
<body>

<?php include "header.php"; ?>
<?php 
$user_role = strtolower($user_role);
include 'sidebar.php'; 
?>
<div class="main">
  <p><a href="session.php">← Back to All Employees</a></p>
  <h2>Evaluation Results for <?= htmlspecialchars($employee['last_name'] . ", " . $employee['first_name'] . " " . $employee['middle']) ?></h2>

  <p><b>Department:</b> <?= htmlspecialchars($employee['department']) ?><br>
  <b>Position:</b> <?= htmlspecialchars($employee['position']) ?></p>

  <p><b>Total Average:</b>
    <?php if ($totalAvg): ?>
      <span class="avg-underline"><?= number_format($totalAvg, 2) ?></span>
      (<?= getRemarks($totalAvg) ?>)
    <?php else: ?> - <?php endif; ?>
  </p>

  <table>
    <tr>
      <th>Year - Quarter</th>
      <th>Evaluator</th>
      <th>Session Avg</th>
      <th>Remarks</th>
      <th>Action</th>
    </tr>
    <?php if ($sessions->num_rows > 0): ?>
      <?php while ($row = $sessions->fetch_assoc()): ?>
        <tr>
          <td>
            <?php 
              $month = date("n", strtotime($row['created_at']));
              $year  = date("Y", strtotime($row['created_at']));
              $quarter = ceil($month / 3);
              $suffix = ["","1st","2nd","3rd","4th"][$quarter];
              echo $year . " - " . $suffix . " Qtr";
            ?>
          </td>
          <td><?= htmlspecialchars($row['evaluator_name']) ?></td>
          <td class="<?= avgClass($row['session_avg']) ?>">
            <?= $row['session_avg'] ? number_format($row['session_avg'], 2) : '-' ?>
          </td>
          <td class="<?= avgClass($row['session_avg']) ?>">
            <?= getRemarks($row['session_avg']) ?>
          </td>
          <td><a href="results.php?session_id=<?= $row['session_id'] ?>" class="btn-view">View Details</a></td>
        </tr>
      <?php endwhile; ?>
    <?php else: ?>
      <tr><td colspan="5">No evaluation sessions found for this employee.</td></tr>
    <?php endif; ?>
  </table>

  <?php if ($totalPages > 1): ?>
  <div class="pagination">
    <?php if ($page > 1): ?>
      <a href="?id=<?= $employee_id ?>&page=<?= $page-1 ?>">« Prev</a>
    <?php endif; ?>

    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
      <?php if ($i == $page): ?>
        <strong><?= $i ?></strong>
      <?php else: ?>
        <a href="?id=<?= $employee_id ?>&page=<?= $i ?>"><?= $i ?></a>
      <?php endif; ?>
    <?php endfor; ?>

    <?php if ($page < $totalPages): ?>
      <a href="?id=<?= $employee_id ?>&page=<?= $page+1 ?>">Next »</a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

</body>
</html>
