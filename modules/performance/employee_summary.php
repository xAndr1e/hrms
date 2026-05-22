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

// Get filters
$search   = $_GET['search'] ?? '';
$deptOnly = $_GET['deptOnly'] ?? 'all';

// Pagination
$limit = 15; 
$page  = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// Department filter
$deptCondition = "";
if ($deptOnly !== "all") {
    $deptCondition = " AND e.department = ?";
}

// --- Employee Source (now from em_employee) ---
$employeeSource = "em_employee AS e";

// SQL query
$sql = "
    SELECT SQL_CALC_FOUND_ROWS
           e.employee_id AS id, 
           e.first_name, 
           e.last_name, 
           e.middle, 
           e.department, 
           e.position,
           COUNT(DISTINCT s.id) AS eval_count, 
           AVG(ev.score) AS overall_avg
    FROM $employeeSource
    LEFT JOIN pm_evaluation_sessions s ON e.employee_id = s.employee_id
    LEFT JOIN pm_evaluations ev ON s.id = ev.session_id
    WHERE CONCAT(e.first_name, ' ', e.last_name, ' ', e.department, ' ', e.position) LIKE ?
    $deptCondition
    GROUP BY e.employee_id
    ORDER BY overall_avg DESC, eval_count DESC, e.last_name, e.first_name
    LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($sql);
$searchTerm = "%" . $search . "%";
if ($deptOnly !== "all") {
    $stmt->bind_param("ssii", $searchTerm, $deptOnly, $limit, $offset);
} else {
    $stmt->bind_param("sii", $searchTerm, $limit, $offset);
}
$stmt->execute();
$employee_summary = $stmt->get_result();

// Get total rows
$totalResult = $conn->query("SELECT FOUND_ROWS() as total");
$totalRows = $totalResult->fetch_assoc()['total'];
$totalPages = $totalRows > 0 ? ceil($totalRows / $limit) : 1;

// Helper functions (same as before)
function avgClass($avg) {
    if ($avg === null) return "";
    if ($avg >= 4.0) return "high";
    if ($avg >= 2.5) return "medium";
    return "low";
}
function getRemarks($avg) {
    if ($avg === null) return "";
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
  <title>Employee Evaluation Ranking</title>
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
      margin: 0;
      font-family: 'Segoe UI', Arial, sans-serif;
      background: var(--bg-primary);
      color: var(--text-primary);
    }

    .main {
      margin-left: 220px;
      margin-top: 60px;
      padding: 20px;
      transition: margin-left 0.3s;
    }

    h2 {
      text-align: center;
      color: var(--accent);
      text-shadow: 0 0 10px var(--accent);
    }

    .filter-form {
      display: flex;
      justify-content: center;
      align-items: center;
      gap: 12px;
      margin-bottom: 20px;
      background: var(--bg-tertiary);
      padding: 12px 20px;
      border-radius: 12px;
      box-shadow: 0 0 15px var(--shadow);
    }

    .filter-form select,
    .filter-form input {
      background: var(--bg-card);
      color: var(--text-primary);
      border: 1px solid var(--border);
      border-radius: 6px;
      padding: 6px 10px;
      outline: none;
      transition: border 0.3s, box-shadow 0.3s;
    }

    .filter-form select:focus,
    .filter-form input:focus {
      border-color: var(--accent);
      box-shadow: 0 0 5px var(--accent);
    }

    .filter-form button {
      background: var(--accent);
      color: var(--bg-primary);
      border: none;
      padding: 8px 14px;
      border-radius: 6px;
      cursor: pointer;
      font-weight: bold;
      transition: background 0.3s, transform 0.2s;
    }

    .filter-form button:hover {
      background: var(--accent-hover);
      transform: scale(1.05);
    }

    table {
      width: 100%;
      border-collapse: collapse;
      background: var(--bg-card);
      border-radius: 10px;
      overflow: hidden;
      box-shadow: 0 0 15px var(--shadow);
    }

    th, td {
      padding: 12px 10px;
      text-align: center;
      border-bottom: 1px solid var(--border);
    }

    th {
      background: var(--bg-secondary);
      color: var(--accent);
      text-transform: uppercase;
      letter-spacing: 1px;
    }

    tr:hover {
      background: rgba(0, 217, 255, 0.08);
      transition: background 0.3s;
    }

    .high {
      background: rgba(0, 255, 136, 0.1);
      color: var(--success);
      font-weight: bold;
    }
    .medium {
      background: rgba(255, 165, 2, 0.1);
      color: var(--warning);
      font-weight: bold;
    }
    .low {
      background: rgba(255, 71, 87, 0.1);
      color: var(--danger);
      font-weight: bold;
    }

    .pagination {
      margin-top: 20px;
      text-align: center;
    }

    .pagination a {
      color: var(--accent);
      padding: 6px 12px;
      margin: 3px;
      border: 1px solid var(--accent);
      border-radius: 6px;
      text-decoration: none;
      transition: all 0.3s;
    }

    .pagination a.active {
      background: var(--accent);
      color: var(--bg-primary);
      font-weight: bold;
    }

    .pagination a:hover {
      background: var(--accent-hover);
      color: var(--bg-primary);
    }
  </style>

  <script>
    function autoSubmit() { document.getElementById("filterForm").submit(); }
    function resetFilters() {
      document.getElementById("deptOnly").value = "all";
      document.getElementById("search").value = "";
      document.getElementById("filterForm").submit();
    }
  </script>
</head>
<body>

<?php include "header.php"; ?>
<?php 
$user_role = strtolower($user_role);
include 'sidebar.php'; 
?>
<div class="main">
  <h2><i class="fa-solid fa-ranking-star"></i> Employee Evaluation Ranking</h2>

  <form method="GET" class="filter-form" id="filterForm">
    <label for="deptOnly">Department:</label>
    <select name="deptOnly" id="deptOnly" onchange="autoSubmit()">
      <option value="all" <?= $deptOnly === 'all' ? 'selected' : '' ?>>All</option>
      <option value="Staff" <?= $deptOnly === 'Staff' ? 'selected' : '' ?>>Staff</option>
      <option value="Liabilities" <?= $deptOnly === 'Liabilities' ? 'selected' : '' ?>>Liabilities</option>
      <option value="Faculty" <?= $deptOnly === 'Faculty' ? 'selected' : '' ?>>Faculty</option>
    </select>

    <label for="search">Search:</label>
    <input type="text" name="search" id="search" value="<?= htmlspecialchars($search) ?>" placeholder="Name, Dept, Position" onkeyup="autoSubmit()">
    <button type="button" onclick="resetFilters()"><i class="fa-solid fa-rotate"></i> Reset</button>
  </form>

  <table>
    <tr>
      <th>Rank</th>
      <th>Employee</th>
      <th>Department</th>
      <th>Position</th>
      <th>Overall Average</th>
      <th>Remarks</th>
    </tr>
    <?php 
    $rank = $offset + 1;
    while ($row = $employee_summary->fetch_assoc()):
        if ($row['eval_count'] == 0) continue;
    ?>
    <tr>
      <td><?= $rank++ ?></td>
      <td><?= $row['last_name'] . ", " . $row['first_name'] . " " . $row['middle'] ?></td>
      <td><?= $row['department'] ?></td>
      <td><?= $row['position'] ?></td>
      <td class="<?= avgClass($row['overall_avg']) ?>">
        <?= number_format($row['overall_avg'], 2) ?>
      </td>
      <td class="<?= avgClass($row['overall_avg']) ?>">
        <?= getRemarks($row['overall_avg']) ?>
      </td>
    </tr>
    <?php endwhile; ?>
  </table>

  <div class="pagination">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
      <a href="?deptOnly=<?= urlencode($deptOnly) ?>&search=<?= urlencode($search) ?>&page=<?= $i ?>" 
         class="<?= $i == $page ? 'active' : '' ?>">
        <?= $i ?>
      </a>
    <?php endfor; ?>
  </div>
</div>

<script src="layout.js"></script>
</body>
</html>
