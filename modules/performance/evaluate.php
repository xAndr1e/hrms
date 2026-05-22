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
    SELECT e.employee_id AS emp_id, e.first_name, e.last_name, e.department
    FROM user_accounts u
    LEFT JOIN em_employee e ON u.employee_id = e.employee_id
    WHERE u.user_id = ?
";
$stmt = $conn->prepare($user_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();
$stmt->close();

$logged_emp_id = $user['emp_id'] ?? null;
$full_name  = ($user['first_name'] ?? 'User') . ' ' . ($user['last_name'] ?? '');
$department = $user['department'] ?? '';
$user_role  = ($department === 'HR/STAFF') ? 'Admin' : 'Employee';

// --- Get employee to evaluate ---
$employee_id = $_GET['id'] ?? null;
if (!$employee_id) { 
    die("No employee selected."); 
}

// --- Prevent self-evaluation ---
if ($logged_emp_id && $logged_emp_id == $employee_id) {
    die("<p style='color:red; text-align:center; margin-top:100px;'>⚠ You cannot evaluate yourself.</p>");
}

// ✅ Fetch employee details
$emp_stmt = $conn->prepare("SELECT * FROM em_employee WHERE employee_id = ?");
$emp_stmt->bind_param("i", $employee_id);
$emp_stmt->execute();
$emp = $emp_stmt->get_result()->fetch_assoc();
$emp_stmt->close();

if (!$emp) {
    die("Employee not found.");
}

// ✅ Fetch questions based on employee's position
$position = $conn->real_escape_string($emp['position']);
$questions = $conn->query("SELECT * FROM pm_questions WHERE position = '$position' ORDER BY category, id");

// ✅ Prevent duplicate evaluation
$already = $conn->query("
    SELECT id FROM pm_evaluation_sessions 
    WHERE employee_id = $employee_id AND evaluator_id = $user_id
")->num_rows > 0;

if ($_SERVER["REQUEST_METHOD"] == "POST" && !$already) {
    $scores = $_POST['score'] ?? [];
    $comment = trim($_POST['feedback'] ?? "");

    // ✅ 1. Create an evaluation session (one per evaluation)
    $stmt = $conn->prepare("
        INSERT INTO pm_evaluation_sessions (employee_id, evaluator_id, evaluator_name, created_at)
        VALUES (?, ?, ?, NOW())
    ");
    $stmt->bind_param("iis", $employee_id, $user_id, $full_name);
    $stmt->execute();
    $session_id = $stmt->insert_id;
    $stmt->close();

    // ✅ 2. Save each question’s score
    $stmt = $conn->prepare("
        INSERT INTO pm_evaluations (employee_id, session_id, category, question_id, score, evaluated_at)
        VALUES (?, ?, ?, ?, ?, NOW())
    ");
    foreach ($scores as $question_id => $value) {
        $catRes = $conn->query("SELECT category FROM pm_questions WHERE id = $question_id");
        $catRow = $catRes->fetch_assoc();
        $category = $catRow ? $catRow['category'] : NULL;

        $stmt->bind_param("iisii", $employee_id, $session_id, $category, $question_id, $value);
        $stmt->execute();
    }
    $stmt->close();

    // ✅ 3. Save feedback if provided
    if (!empty($comment)) {
        $stmt = $conn->prepare("
            INSERT INTO pm_feedback (employee_id, session_id, comment, created_at)
            VALUES (?, ?, ?, NOW())
        ");
        $stmt->bind_param("iis", $employee_id, $session_id, $comment);
        $stmt->execute();
        $stmt->close();
    }

    // ✅ Redirect
    header("Location: employees.php?session_id=$session_id&success=1");
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
  <title>Evaluation Form</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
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
        background: var(--bg-primary);
        color: var(--text-primary);
        font-family: "Segoe UI", sans-serif;
        margin: 0;
        padding: 0;
        margin-left: 40px;
        margin-top: 100px;
    }

    .main {
        background: var(--bg-secondary);
        border-radius: 12px;
        box-shadow: 0 4px 15px var(--shadow);
        padding: 30px;
        margin: 20px auto;
        max-width: 1200px;
    }

    h2 {
        color: var(--accent);
        margin-bottom: 10px;
        text-align: center;
    }

    p {
        color: var(--text-secondary);
        line-height: 1.6;
    }

    table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 15px;
        background: var(--bg-card);
        border-radius: 10px;
        overflow: hidden;
    }

    th, td {
        padding: 10px;
        text-align: center;
        border-bottom: 1px solid var(--border);
        color: var(--text-primary);
    }

    th {
        background: var(--bg-tertiary);
        color: var(--accent);
    }

    .category {
        background: var(--bg-tertiary);
        font-weight: bold;
        text-align: left;
        color: var(--success);
    }

    input[type="radio"] {
        transform: scale(1.2);
        cursor: pointer;
    }

    textarea.feedback-box {
        width: 100%;
        min-height: 100px;
        margin-top: 10px;
        padding: 10px;
        border-radius: 8px;
        border: 1px solid var(--border);
        resize: vertical;
        font-family: inherit;
        font-size: 14px;
        background: var(--bg-card);
        color: var(--text-primary);
    }

    textarea.feedback-box:focus {
        outline: none;
        border-color: var(--accent);
        box-shadow: 0 0 8px var(--accent);
    }

    .submit-btn {
        background: var(--gradient);
        color: #fff;
        border: none;
        padding: 10px 20px;
        font-size: 16px;
        border-radius: 8px;
        cursor: pointer;
        transition: 0.3s ease;
        box-shadow: 0 4px 10px var(--shadow);
    }

    .submit-btn:hover {
        transform: translateY(-2px);
        background: var(--accent-hover);
    }

    label {
        color: var(--text-secondary);
        font-weight: bold;
    }

    tr:hover td {
        background: rgba(255,255,255,0.05);
    }

    @media (max-width: 768px) {
        body {
            margin-left: 0;
            margin-top: 60px;
        }
        .main {
            width: 95%;
            padding: 15px;
        }
        table, th, td {
            font-size: 13px;
        }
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
  <h2>Employee Evaluation Form</h2>
  <p>
    <b>Employee:</b> <?= htmlspecialchars($emp['last_name'] . ", " . $emp['first_name'] . " " . $emp['middle']) ?><br>
    <b>Department:</b> <?= htmlspecialchars($emp['department']) ?><br>
    <b>Position:</b> <?= htmlspecialchars($emp['position']) ?><br>
    <b>Evaluator:</b> <?= htmlspecialchars($full_name) ?>
  </p>

  <?php if ($already): ?>
      <p style="color: var(--danger); text-align: center;">⚠ You have already evaluated this employee.</p>
  <?php elseif ($questions->num_rows === 0): ?>
      <p style="color: var(--danger); text-align: center;">⚠ No evaluation questions found for this position (<?= htmlspecialchars($emp['position']) ?>).</p>
  <?php else: ?>
  <form method="POST">
  <?php
  $current_category = "";
  while ($q = $questions->fetch_assoc()) {
      if ($q['category'] != $current_category) {
          if ($current_category != "") echo "</table><br>";
          echo "<table>";
          echo "<tr class='category'><td colspan='6'>Category {$q['category']}</td></tr>";
          echo "<tr><th>Question</th><th>1</th><th>2</th><th>3</th><th>4</th><th>5</th></tr>";
          $current_category = $q['category'];
      }
      echo "<tr><td style='text-align:left'>{$q['question_text']}</td>";
      for ($i=1; $i<=5; $i++) {
          echo "<td><input type='radio' name='score[{$q['id']}]' value='$i' required></td>";
      }
      echo "</tr>";
  }
  echo "</table>";
  ?>

  <div style="margin-top: 20px;">
      <label>General Comments:</label><br>
      <textarea name="feedback" class="feedback-box" placeholder="Provide overall comments or suggestions..."></textarea>
  </div>

  <div style="text-align: right; margin-top: 15px;">
    <button type="submit" class="submit-btn">Submit Evaluation</button>
  </div>
  </form>
  <?php endif; ?>
</div>

<script src="layout.js"></script>
</body>
</html>
