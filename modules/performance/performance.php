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


// --- Check DB connection ---
if ($conn->connect_error) { 
    die("Connection failed: " . $conn->connect_error); 
}

// --- Evaluation counts (using em_employee) ---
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

// --- Attendance data (sample static data for now) ---
$attendance_data = [
  "Mon" => ["present" => 45, "absent" => 5],
  "Tue" => ["present" => 47, "absent" => 3],
  "Wed" => ["present" => 50, "absent" => 0],
  "Thu" => ["present" => 44, "absent" => 6],
  "Fri" => ["present" => 46, "absent" => 4],
  "Sat" => ["present" => 48, "absent" => 2],
  "Sun" => ["present" => 40, "absent" => 10]
];

$days    = json_encode(array_keys($attendance_data));
$present = json_encode(array_column($attendance_data, 'present'));
$absent  = json_encode(array_column($attendance_data, 'absent'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Dashboard - Bestlink College HR</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <link rel="stylesheet" href="layout.css">
  <style>
    body { 
      font-family: Arial, sans-serif; 
      background: #f5f6fa; 
      margin: 0;
    }
    .main {
      margin-left: 220px;
      margin-top: 60px;
      padding: 20px;
    }
    .welcome-box {
      background: #fff;
      margin: 20px 60px;
      padding: 15px 20px;
      border-radius: 12px;
      box-shadow: 0 4px 8px rgba(0,0,0,0.1);
      font-size: 18px;
      font-weight: bold;
      color: #333;
    }
    .welcome-box small {
      display: block;
      font-size: 14px;
      font-weight: normal;
      color: #777;
    }
    .box-container {
      display: flex;
      gap: 20px;
      background: #fff;
      margin: 30px 60px;
      padding: 20px;
      border-radius: 12px;
      box-shadow: 0 4px 8px rgba(0,0,0,0.1);
      justify-content: center;
    }
    .stat {
      flex: 1;
      text-align: center;
      padding: 15px;
      border-radius: 10px;
      color: white;
    }
    .green { background: #4CAF50; }
    .red { background: #E57373; }
    .yellow { background: #FFC107; }
    .stat h2 { margin: 0; font-size: 28px; }
    .stat p { margin-top: 5px; font-weight: bold; }
    .chart-wrapper {
      display: flex;
      justify-content: center;
      align-items: flex-start;
      gap: 30px;
      margin: 20px 60px;
      flex-wrap: wrap;
    }
    .chart-container, .line-chart-container {
      background: #fff;
      padding: 20px;
      border-radius: 12px;
      box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    }
    .chart-container { width: 250px; }
    .line-chart-container { width: 420px; }
    .chart-title {
      font-weight: bold;
      text-align: center;
      margin-bottom: 10px;
      font-size: 15px;
      color: #333;
    }
    canvas {
      width: 100% !important;
      height: 200px !important;
    }
  </style>
</head>
<body>

<?php include "header.php"; ?>
<?php 
$user_role = strtolower($user_role);
include 'sidebar.php'; 
?>



<script src="layout.js"></script>
</body>
</html>
