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

// --- Filters ---
$employee_filter   = $_GET['employee_id'] ?? "";
$department_filter = $_GET['department'] ?? "";
$search_name       = $_GET['search_name'] ?? "";

// Build WHERE clause
$where = [];
if ($employee_filter) $where[] = "e.employee_id = " . intval($employee_filter);
if ($department_filter) $where[] = "e.department = '" . $conn->real_escape_string($department_filter) . "'";
if ($search_name) {
    $search = $conn->real_escape_string($search_name);
    $where[] = "(e.first_name LIKE '%$search%' OR e.last_name LIKE '%$search%' OR e.middle LIKE '%$search%')";
}
$whereClause = $where ? "WHERE " . implode(" AND ", $where) : "";

// --- Pagination ---
$limit = 20;
$page  = isset($_GET['page']) && is_numeric($_GET['page']) ? (int) $_GET['page'] : 1;
$offset = ($page - 1) * $limit;

$totalResult = $conn->query("SELECT COUNT(*) as total FROM em_employee e $whereClause");
$totalRows  = $totalResult->fetch_assoc()['total'] ?? 0;
$totalPages = $totalRows > 0 ? ceil($totalRows / $limit) : 1;

// --- Dropdown Data ---
$employees = $conn->query("SELECT employee_id, first_name, last_name, middle FROM em_employee ORDER BY last_name, first_name, middle");
$departments = $conn->query("SELECT DISTINCT department FROM em_employee ORDER BY department");

// --- Main Data ---
$sessions = $conn->query("
    SELECT 
        e.employee_id,
        e.first_name,
        e.last_name,
        e.middle,
        e.department,
        e.position,
        COUNT(DISTINCT s.id) AS eval_count,
        AVG(ev.score) AS overall_avg,
        MAX(s.created_at) AS latest_session
    FROM em_employee e
    LEFT JOIN pm_evaluation_sessions s ON e.employee_id = s.employee_id
    LEFT JOIN pm_evaluations ev ON s.id = ev.session_id
    $whereClause
    GROUP BY e.employee_id
    ORDER BY latest_session DESC
    LIMIT $limit OFFSET $offset
");

function avgClass($avg) {
    if ($avg === null) return "";
    if ($avg >= 4.0) return "high";
    if ($avg >= 2.5) return "medium";
    return "low";
}
function getRemarks($avg) {
    if ($avg === null) return "Not Yet Evaluated";
    if ($avg >= 4.0) return "Excellent";
    if ($avg >= 2.5) return "Satisfactory";
    return "Needs Improvement";
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Evaluation Results</title>
  <link rel="stylesheet" href="layout.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
      font-family: 'Segoe UI', sans-serif;
      background: var(--bg-primary);
      color: var(--text-primary);
      margin: 0;
      padding: 20px;
    }

    h2 {
      text-align: center;
      color: var(--accent);
      text-shadow: 0 0 10px var(--accent);
    }

    .main {
      margin-left: 220px;
      padding: 20px;
    }

    /* Table */
    table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 20px;
      background: var(--bg-card);
      border-radius: 8px;
      overflow: hidden;
      box-shadow: 0 0 12px var(--shadow);
    }

    th, td {
      padding: 10px;
      border-bottom: 1px solid var(--border);
      text-align: center;
      color: var(--text-secondary);
    }

    th {
      background: var(--bg-secondary);
      color: var(--accent);
      letter-spacing: 0.5px;
    }

    tr:hover {
      background: rgba(255, 255, 255, 0.05);
      transition: 0.3s;
    }

    .high {
      background: rgba(0, 255, 136, 0.15);
      color: var(--success);
      font-weight: bold;
    }
    .medium {
      background: rgba(255, 165, 2, 0.15);
      color: var(--warning);
      font-weight: bold;
    }
    .low {
      background: rgba(255, 71, 87, 0.15);
      color: var(--danger);
      font-weight: bold;
    }

    /* Filter form */
    form.filter-form {
      margin-bottom: 20px;
      background: var(--bg-tertiary);
      padding: 15px;
      border-radius: 8px;
      box-shadow: 0 0 10px var(--shadow);
    }

    form label {
      color: var(--text-secondary);
      margin-right: 10px;
    }

    form select, form input {
      padding: 6px 10px;
      margin-right: 10px;
      background: var(--bg-secondary);
      color: var(--text-primary);
      border: 1px solid var(--border);
      border-radius: 6px;
      transition: 0.3s;
    }

    form select:focus, form input:focus {
      border-color: var(--accent);
      box-shadow: 0 0 6px var(--accent);
      outline: none;
    }

    .btn-reset {
      background: var(--danger);
      color: #fff;
      border: none;
      border-radius: 6px;
      padding: 6px 12px;
      cursor: pointer;
      transition: 0.3s;
    }

    .btn-reset:hover {
      background: #e03a4a;
    }

    /* View Button */
    .btn-view {
      background: var(--accent);
      color: #000;
      padding: 6px 12px;
      border-radius: 6px;
      font-weight: 600;
      text-decoration: none;
      transition: 0.3s;
    }

    .btn-view:hover {
      background: var(--accent-hover);
      color: #000;
    }

    /* Pagination */
    .pagination {
      margin-top: 15px;
      text-align: center;
    }

    .pagination a {
      padding: 6px 12px;
      margin: 2px;
      border: 1px solid var(--accent);
      color: var(--accent);
      border-radius: 6px;
      text-decoration: none;
      transition: 0.3s;
    }

    .pagination a.active {
      background: var(--accent);
      color: #000;
      font-weight: bold;
    }

    .pagination a:hover {
      background: var(--accent-hover);
      color: #000;
    }
  </style>
</head>
<body>

<?php include "header.php"; ?>
<?php 
$user_role = strtolower($user_role);
include 'sidebar.php'; 
?>
<div class="main">
  <h2>Employee Evaluation Records</h2>

  <!-- Filter Form -->
  <form method="GET" class="filter-form" id="filterForm">
    <label>Employee: 
      <select name="employee_id" onchange="document.getElementById('filterForm').submit()">
        <option value="">-- All Employees --</option>
        <?php while ($emp = $employees->fetch_assoc()): ?>
          <option value="<?= $emp['employee_id'] ?>" <?= ($employee_filter == $emp['employee_id']) ? "selected" : "" ?>>
            <?= $emp['last_name'] . ", " . $emp['first_name'] ?>
          </option>
        <?php endwhile; ?>
      </select>
    </label>

    <label>Department: 
      <select name="department" onchange="document.getElementById('filterForm').submit()">
        <option value="">-- All Departments --</option>
        <?php while ($dep = $departments->fetch_assoc()): ?>
          <option value="<?= $dep['department'] ?>" <?= ($department_filter == $dep['department']) ? "selected" : "" ?>>
            <?= $dep['department'] ?>
          </option>
        <?php endwhile; ?>
      </select>
    </label>

    <label>Search Name:
      <input type="text" name="search_name" value="<?= htmlspecialchars($search_name) ?>" placeholder="Enter name..." id="searchInput">
    </label>

    <button type="button" class="btn-reset" onclick="resetFilters()">Reset</button>
  </form>

  <!-- Results Table -->
  <table>
    <tr>
      <th>Employee</th>
      <th>Department - Position</th>
      <th>(Year-Quarter)</th>
      <th>Overall Avg</th>
      <th>Remarks</th>
      <th>Action</th>
    </tr>
    <?php if ($sessions && $sessions->num_rows > 0): ?>
      <?php while ($row = $sessions->fetch_assoc()): ?>
      <tr>
        <td><?= $row['last_name'] . ", " . $row['first_name'] . " " . $row['middle'] ?></td> 
        <td><?= $row['department'] ?> - <?= $row['position'] ?></td>
        <td>
          <?php 
            if ($row['latest_session']) {
                $month = date("n", strtotime($row['latest_session']));
                $year  = date("Y", strtotime($row['latest_session']));
                $quarter = ceil($month / 3);
                $suffix = ["","1st","2nd","3rd","4th"][$quarter];
                echo $year . " - " . $suffix . " Quarter";
            } else {
                echo "-";
            }
          ?>
        </td>
        <td class="<?= avgClass($row['overall_avg']) ?>">
            <?= $row['overall_avg'] ? number_format($row['overall_avg'], 2) : '-' ?>
        </td>
        <td class="<?= avgClass($row['overall_avg']) ?>">
            <?= getRemarks($row['overall_avg']) ?>
        </td>
        <td>
          <a href="employee_results.php?id=<?= $row['employee_id'] ?>" class="btn-view">View</a>
        </td>
      </tr>
      <?php endwhile; ?>
    <?php else: ?>
      <tr><td colspan="6">No records found.</td></tr>
    <?php endif; ?>
  </table>

  <!-- Pagination -->
  <div class="pagination">
    <?php for ($i = 1; $i <= $totalPages; $i++): 
        $params = $_GET; 
        $params['page'] = $i;
        $url = "?" . http_build_query($params);
    ?>
      <a href="<?= $url ?>" class="<?= $i == $page ? 'active' : '' ?>">
        <?= $i ?>
      </a>
    <?php endfor; ?>
  </div>
</div>

<script src="layout.js"></script>
<script>
let typingTimer;
let doneTypingInterval = 500;

document.getElementById("searchInput").addEventListener("keyup", function() {
  clearTimeout(typingTimer);
  typingTimer = setTimeout(() => {
    document.getElementById("filterForm").submit();
  }, doneTypingInterval);
});

document.getElementById("searchInput").addEventListener("keydown", function() {
  clearTimeout(typingTimer);
});

function resetFilters() {
  document.querySelector('[name="employee_id"]').value = "";
  document.querySelector('[name="department"]').value = "";
  document.querySelector('[name="search_name"]').value = "";
  document.getElementById('filterForm').submit();
}
</script>
</body>
</html>
