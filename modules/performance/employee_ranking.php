<?php
// --- Database Connection ---
include 'connection.php';

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { 
    die("Connection failed: " . $conn->connect_error); 
}

// --- Filters ---
$search   = $_GET['search'] ?? '';
$deptOnly = $_GET['deptOnly'] ?? 'all';

// --- Pagination ---
$limit  = 15; 
$page   = isset($_GET['page']) && is_numeric($_GET['page']) ? (int)$_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// --- Department Filter Condition ---
$where = "WHERE CONCAT(e.first_name, ' ', e.last_name, ' ', e.department, ' ', e.position) LIKE ?";
$params = [];
$types  = "s";
$searchTerm = "%" . $search . "%";

if ($deptOnly !== "all") {
    $where .= " AND e.department = ?";
    $params[] = $deptOnly;
    $types .= "s";
}

// --- Main Query ---
$sql = "
    SELECT SQL_CALC_FOUND_ROWS
           e.employee_id AS id,
           e.first_name, e.last_name, e.middle, e.department, e.position,
           COUNT(DISTINCT s.id) AS eval_count, AVG(ev.score) AS overall_avg
    FROM em_employee e
    LEFT JOIN pm_evaluation_sessions s ON e.employee_id = s.employee_id
    LEFT JOIN pm_evaluations ev ON s.id = ev.session_id
    $where
    GROUP BY e.employee_id
";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, $searchTerm, ...$params);
} else {
    $stmt->bind_param($types, $searchTerm);
}
$stmt->execute();
$result = $stmt->get_result();

$employees = [];
$maxEvalCount = 0;

// --- Collect results ---
while ($row = $result->fetch_assoc()) {
    if ($row['eval_count'] == 0) continue;
    $employees[] = $row;
    if ($row['eval_count'] > $maxEvalCount) {
        $maxEvalCount = $row['eval_count'];
    }
}

// --- Weighted Score Calculation ---
foreach ($employees as &$emp) {
    $weight = ($maxEvalCount > 0) ? ($emp['eval_count'] / $maxEvalCount) : 1;
    $emp['weighted_score'] = $emp['overall_avg'] * $weight;
}
unset($emp);

// --- Sort by Weighted Score DESC ---
usort($employees, function($a, $b) {
    return $b['weighted_score'] <=> $a['weighted_score'];
});

// --- Manual Pagination ---
$totalRows   = count($employees);
$totalPages  = max(1, ceil($totalRows / $limit));
$pagedEmployees = array_slice($employees, $offset, $limit);

// --- Evaluation Summary ---
$evaluatedResult = $conn->query("
    SELECT COUNT(DISTINCT e.employee_id) AS evaluated_count
    FROM em_employee e
    INNER JOIN pm_evaluation_sessions s ON e.employee_id = s.employee_id
");
$evaluatedCount = $evaluatedResult->fetch_assoc()['evaluated_count'] ?? 0;

$totalEmployeesResult = $conn->query("SELECT COUNT(*) AS total FROM em_employee");
$totalEmployees = $totalEmployeesResult->fetch_assoc()['total'] ?? 0;

// --- Helper Functions ---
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
    body {
      margin: 0; font-family: Arial, sans-serif;
      background: #121212; color: #e0e0e0;
    }
    h2 { text-align: center; color: #fff; }
    .main {
      margin-left: 220px; margin-top: 60px; padding: 20px;
    }
    table {
      width: 100%; border-collapse: collapse; margin-top: 20px;
      background: #1e1e1e; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.6);
    }
    th, td {
      border: 1px solid #333; padding: 10px; text-align: center; color: #ddd;
    }
    th {
      background: #2b2b2b; color: #fff; font-weight: bold;
    }
    .high { background: #2e7d32; color: #fff; font-weight: bold; }
    .medium { background: #f9a825; color: #000; font-weight: bold; }
    .low { background: #c62828; color: #fff; font-weight: bold; }

    .pagination { margin-top: 15px; text-align: center; }
    .pagination a {
      padding: 6px 12px; margin: 2px; border: 1px solid #00bcd4;
      color: #00bcd4; border-radius: 4px; text-decoration: none;
    }
    .pagination a.active { background: #00bcd4; color: white; }

    .filter-form { text-align: center; margin-bottom: 15px; }
    .filter-form label { margin-right: 10px; color: #fff; }
    .filter-form select, .filter-form input {
      padding: 5px 10px; background: #1e1e1e; color: #fff; border: 1px solid #555; border-radius: 4px;
    }
    .filter-form button {
      padding: 6px 12px; border: none; background: #03a9f4; color: white; border-radius: 4px; cursor: pointer;
    }
    .filter-form button:hover { background: #0288d1; }

    .summary-box {
      margin: 15px auto; padding: 12px 20px;
      background: #1b5e20; border: 1px solid #388e3c;
      border-radius: 8px; max-width: 420px;
      text-align: center; font-weight: bold; color: #c8e6c9;
    }

    .training-link {
      color: #03a9f4; text-decoration: none; margin-left: 8px; font-size: 13px;
    }
    .training-link:hover { text-decoration: underline; }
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
<?php include "sidebar.php"; ?>

<div class="main">
  <h2>Employee Evaluation Ranking (Weighted by # of Evaluations)</h2>

  <form method="GET" class="filter-form" id="filterForm">
    <label for="deptOnly">Department: </label>
    <select name="deptOnly" id="deptOnly" onchange="autoSubmit()">
      <option value="all" <?= $deptOnly === 'all' ? 'selected' : '' ?>>All</option>
      <option value="HR/STAFF" <?= $deptOnly === 'HR/STAFF' ? 'selected' : '' ?>>HR/STAFF</option>
      <option value="FACULTY" <?= $deptOnly === 'FACULTY' ? 'selected' : '' ?>>FACULTY</option>
      <option value="SUPPORT" <?= $deptOnly === 'SUPPORT' ? 'selected' : '' ?>>SUPPORT</option>
    </select>

    <label for="search">Search: </label>
    <input type="text" name="search" id="search" value="<?= htmlspecialchars($search) ?>" placeholder="Name, Dept, Position" onkeyup="autoSubmit()">

    <button type="button" onclick="resetFilters()">Reset</button>
  </form>

  <div class="summary-box">
    <?= $evaluatedCount ?> employees evaluated out of <?= $totalEmployees ?> total employees
    (<?= $totalEmployees > 0 ? round(($evaluatedCount / $totalEmployees) * 100, 1) : 0 ?>%)
  </div>

  <table>
    <tr>
      <th>Rank</th>
      <th>Employee</th>
      <th>Department</th>
      <th>Position</th>
      <th>Total Evaluations</th>
      <th>Overall Average</th>
      <th>Weighted Score</th>
      <th>Remarks</th>
      <th>Training Recommendation</th>
    </tr>
    <?php 
    $rank = $offset + 1;
    foreach ($pagedEmployees as $row):
      $remarks = getRemarks($row['overall_avg']);
      $remarksClass = avgClass($row['overall_avg']);
    ?>
    <tr>
      <td><?= $rank++ ?></td>
      <td><?= $row['last_name'] . ", " . $row['first_name'] . " " . $row['middle'] ?></td>
      <td><?= $row['department'] ?></td>
      <td><?= $row['position'] ?></td>
      <td><?= $row['eval_count'] ?></td>
      <td class="<?= $remarksClass ?>"><?= number_format($row['overall_avg'], 2) ?></td>
      <td><?= number_format($row['weighted_score'], 2) ?></td>
      <td class="<?= $remarksClass ?>">
        <?= $remarks ?>
        <?php if ($remarks === "Needs Improvement"): ?>
          <a href="training_recommendations.php?employee_id=<?= $row['id'] ?>" class="training-link">
            ➤ View Training Recommendation
          </a>
        <?php endif; ?>
      </td>
    </tr>
    <?php endforeach; ?>
  </table>

  <div class="pagination">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
      <a href="?deptOnly=<?= urlencode($deptOnly) ?>&search=<?= urlencode($search) ?>&page=<?= $i ?>" class="<?= $i == $page ? 'active' : '' ?>">
        <?= $i ?>
      </a>
    <?php endfor; ?>
  </div>
</div>

<script src="layout.js"></script>
</body>
</html>
