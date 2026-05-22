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
    SELECT e.first_name, e.last_name, e.department
    FROM user_accounts u
    LEFT JOIN em_employee e ON u.employee_id = e.employee_id
    WHERE u.user_id = ?
";
$stmt = $conn->prepare($user_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

// --- Derive role from department ---
$full_name  = ($user['first_name'] ?? 'User') . ' ' . ($user['last_name'] ?? '');
$department = $user['department'] ?? '';
$user_role  = ($department === 'HR/STAFF') ? 'Admin' : 'Employee';

if ($conn->connect_error) { 
    die("Connection failed: " . $conn->connect_error); 
}

// --- Get filters ---
$search   = $_GET['search'] ?? '';
$dept     = $_GET['dept'] ?? '';
$position = $_GET['position'] ?? '';

// --- Pagination ---
$limit  = 20;
$page   = isset($_GET['page']) && is_numeric($_GET['page']) ? (int) $_GET['page'] : 1;
$offset = ($page - 1) * $limit;

// --- Build WHERE conditions ---
$where = [];
if (!empty($search)) {
    $searchEsc = $conn->real_escape_string($search);
    $where[] = "(first_name LIKE '%$searchEsc%' OR last_name LIKE '%$searchEsc%')";
}
if (!empty($dept)) {
    $deptEsc = $conn->real_escape_string($dept);
    $where[] = "department = '$deptEsc'";
}
if (!empty($position)) {
    $posEsc = $conn->real_escape_string($position);
    $where[] = "position = '$posEsc'";
}
$whereSQL = count($where) > 0 ? "WHERE " . implode(" AND ", $where) : "";

// --- Get total employees with filters ---
$totalResult = $conn->query("SELECT COUNT(*) AS total FROM em_employee $whereSQL");
$totalRows   = $totalResult->fetch_assoc()['total'] ?? 0;
$totalPages  = $totalRows > 0 ? ceil($totalRows / $limit) : 1;

// --- Fetch employees ---
$result = $conn->query("
    SELECT employee_id, first_name, last_name, middle, department, position, status, date_hired
    FROM em_employee
    $whereSQL
    ORDER BY last_name, first_name
    LIMIT $limit OFFSET $offset
");

// --- Get all departments & positions ---
$deptResult = $conn->query("SELECT DISTINCT department FROM em_employee ORDER BY department");
$departments = [];
while($d = $deptResult->fetch_assoc()) { $departments[] = $d['department']; }

$posResult = $conn->query("SELECT DISTINCT position FROM em_employee ORDER BY position");
$positions = [];
while($p = $posResult->fetch_assoc()) { $positions[] = $p['position']; }

// --- Get employees already evaluated by this user ---
$evaluated = [];
$eval_query = $conn->prepare("SELECT employee_id FROM pm_evaluation_sessions WHERE evaluator_id = ?");
$eval_query->bind_param("i", $user_id);
$eval_query->execute();
$eval_result = $eval_query->get_result();
while ($rowEval = $eval_result->fetch_assoc()) {
    $evaluated[] = $rowEval['employee_id'];
}
$eval_query->close();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Employee List</title>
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
      --accent: #00d9ff;
      --accent-hover: #00bfef;
      --border: #3a3a5c;
      --shadow: rgba(0, 0, 0, 0.5);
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
    }

    h2 {
      text-align: center;
      color: var(--accent);
      text-shadow: 0 0 10px var(--accent);
      margin-bottom: 20px;
    }

    .filters {
      display: flex;
      gap: 20px;
      flex-wrap: wrap;
      justify-content: flex-start;
      background: var(--bg-tertiary);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 15px 20px;
      box-shadow: 0 0 15px var(--shadow);
      margin-bottom: 20px;
    }

    .filters input, .filters select {
      background: var(--bg-card);
      border: 1px solid var(--border);
      border-radius: 6px;
      color: var(--text-primary);
      padding: 6px 10px;
      font-size: 14px;
      transition: all 0.3s;
      min-width: 180px;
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
      border-bottom: 1px solid var(--border);
      padding: 10px 8px;
      text-align: center;
    }

    th {
      background: var(--bg-secondary);
      color: var(--accent);
    }

    tr:hover {
      background: rgba(0, 217, 255, 0.08);
    }

    .button {
      background: var(--accent);
      color: var(--bg-primary);
      border: none;
      padding: 6px 12px;
      border-radius: 6px;
      text-decoration: none;
      font-weight: 600;
      transition: all 0.3s;
      display: inline-block;
    }

    .button:hover {
      background: var(--accent-hover);
      transform: scale(1.05);
    }

    .button.disabled {
      background: gray;
      color: #ccc;
      cursor: not-allowed;
      pointer-events: none;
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
  </style>

  <script>
    function autoSubmit() {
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
  <h2><i class="fa-solid fa-users"></i> Employee List</h2>

  <form method="get" id="filterForm">
    <div class="filters">
      <div>
        <label for="search">Search Name</label>
        <input type="text" id="search" name="search" placeholder="Search by name"
               value="<?= htmlspecialchars($search) ?>" oninput="autoSubmit()">
      </div>

      <div>
        <label for="dept">Department</label>
        <select id="dept" name="dept" onchange="autoSubmit()">
          <option value="">All Departments</option>
          <?php foreach ($departments as $d): ?>
            <option value="<?= htmlspecialchars($d) ?>" <?= $d == $dept ? 'selected' : '' ?>>
              <?= htmlspecialchars($d) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div>
        <label for="position">Position</label>
        <select id="position" name="position" onchange="autoSubmit()">
          <option value="">All Positions</option>
          <?php foreach ($positions as $p): ?>
            <option value="<?= htmlspecialchars($p) ?>" <?= $p == $position ? 'selected' : '' ?>>
              <?= htmlspecialchars($p) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </form>

  <table>
    <tr>
      <th>ID</th>
      <th>Name</th>
      <th>Department - Position</th>
      <th>Status</th>
      <th>Date Hired</th>
      <th>Action</th>
    </tr>
    <?php while($row = $result->fetch_assoc()): ?>
    <tr>
      <td><?= $row['employee_id'] ?></td>
      <td><?= htmlspecialchars($row['last_name'] . ", " . $row['first_name'] . " " . $row['middle']) ?></td>
      <td><?= htmlspecialchars($row['department']) ?> - <?= htmlspecialchars($row['position']) ?></td>
      <td><?= htmlspecialchars($row['status']) ?></td>
      <td><?= htmlspecialchars($row['date_hired']) ?></td>
      <td>
        <?php if (in_array($row['employee_id'], $evaluated)): ?>
          <a class="button disabled"><i class="fa-solid fa-check"></i> Done</a>
        <?php else: ?>
          <a class="button" href="evaluate.php?id=<?= $row['employee_id'] ?>">
            <i class="fa-solid fa-pen"></i> Evaluate
          </a>
        <?php endif; ?>
      </td>
    </tr>
    <?php endwhile; ?>
  </table>

  <div class="pagination">
    <?php for ($i = 1; $i <= $totalPages; $i++): ?>
      <a href="?search=<?= urlencode($search) ?>&dept=<?= urlencode($dept) ?>&position=<?= urlencode($position) ?>&page=<?= $i ?>" 
         class="<?= $i == $page ? 'active' : '' ?>">
        <?= $i ?>
      </a>
    <?php endfor; ?>
  </div>
</div>

<script src="layout.js"></script>
</body>
</html>
