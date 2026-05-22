<?php
session_start();
include 'connection.php'; // must define $conn = new mysqli(...)

// --- Access control: require login ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

/* ===============================================
   👤 FETCH LOGGED-IN EMPLOYEE INFO (for header)
   =============================================== */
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

$full_name = ($user_result['first_name'] ?? 'User') . ' ' . ($user_result['last_name'] ?? '');
$department = $user_result['department'] ?? '';
$user_role = ($department === 'HR/STAFF') ? 'Admin' : 'Employee';
$is_admin  = (strtolower($user_role) === 'admin');

/* ===============================================
   📋 FETCH SESSION DETAILS
   =============================================== */
$session_id = $_GET['session_id'] ?? null;
if (!$session_id) { die("No evaluation session selected."); }

$session = $conn->query("
    SELECT s.*, e.first_name, e.last_name, e.middle, e.department, e.position
    FROM pm_evaluation_sessions s
    JOIN em_employee e ON s.employee_id = e.employee_id
    WHERE s.id = $session_id
")->fetch_assoc();

if (!$session) { die("Session not found."); }

/* ===============================================
   📊 FETCH EVALUATION DETAILS
   =============================================== */
$evaluations = $conn->query("
    SELECT ev.*, q.question_text, q.category 
    FROM pm_evaluations ev
    JOIN pm_questions q ON ev.question_id = q.id
    WHERE ev.session_id = $session_id
    ORDER BY q.category, q.id
");

$avgResult = $conn->query("SELECT AVG(score) as avg_score FROM pm_evaluations WHERE session_id = $session_id");
$avgScore = $avgResult->fetch_assoc()['avg_score'];

$feedbackResult = $conn->query("SELECT comment FROM pm_feedback WHERE session_id = $session_id LIMIT 1");
$feedbackRow = $feedbackResult->fetch_assoc();
$feedbackComment = $feedbackRow['comment'] ?? 'No feedback provided.';
?>
<!DOCTYPE html>
<html>
<head>
  <title>Evaluation Results</title>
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
    }

    body {
        background: var(--bg-primary);
        color: var(--text-primary);
        font-family: "Segoe UI", sans-serif;
        margin-left: 200px;
        padding: 0;
    }

    .main {
        background: var(--bg-secondary);
        border-radius: 12px;
        box-shadow: 0 4px 15px var(--shadow);
        padding: 30px;
        margin: 20px auto;
        max-width: 900px;
    }

    h2 {
        color: var(--accent);
        text-align: center;
        margin-bottom: 20px;
    }

    p {
        color: var(--text-secondary);
        line-height: 1.6;
    }

    table {
        width: 100%;
        border-collapse: collapse;
        margin-bottom: 20px;
        background: var(--bg-card);
        border-radius: 10px;
        overflow: hidden;
    }

    th, td {
        padding: 10px;
        text-align: left;
        border-bottom: 1px solid var(--border);
        color: var(--text-primary);
    }

    th {
        background: var(--bg-tertiary);
        color: var(--accent);
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .category {
        background: var(--bg-tertiary);
        font-weight: bold;
        color: var(--success);
        text-align: left;
    }

    tr:hover td {
        background: rgba(255, 255, 255, 0.05);
    }

    .feedback-box {
        background: var(--bg-card);
        border-left: 4px solid var(--accent);
        padding: 15px;
        margin-top: 20px;
        border-radius: 10px;
        color: var(--text-secondary);
        font-style: italic;
        white-space: pre-wrap;
        box-shadow: 0 4px 8px var(--shadow);
    }

    .feedback-box b {
        color: var(--accent);
    }

    .avg-score {
        font-size: 18px;
        color: var(--accent);
        font-weight: bold;
    }

    .info-line {
        border-left: 3px solid var(--accent);
        padding-left: 10px;
        margin-bottom: 10px;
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
  <h2>Evaluation Results</h2>

  <div class="info-line">
    <p>
      <b>Employee:</b> <?= htmlspecialchars($session['last_name'] . ", " . $session['first_name'] . " " . $session['middle']) ?><br>
      <b>Department:</b> <?= htmlspecialchars($session['department']) ?><br>
      <b>Position:</b> <?= htmlspecialchars($session['position']) ?><br>
      <b>Evaluator:</b> <?= htmlspecialchars($session['evaluator_name']) ?><br>
      <b>Date:</b> <?= htmlspecialchars($session['created_at']) ?><br>
      <span class="avg-score">Average Score: <?= number_format($avgScore, 2) ?> / 5</span>
    </p>
  </div>

  <?php
  $current_category = "";
  while ($row = $evaluations->fetch_assoc()) {
      if ($row['category'] != $current_category) {
          if ($current_category != "") echo "</table>";
          echo "<table>";
          echo "<tr class='category'><td colspan='2'>Category {$row['category']}</td></tr>";
          echo "<tr><th>Question</th><th>Score</th></tr>";
          $current_category = $row['category'];
      }
      echo "<tr><td>{$row['question_text']}</td><td>{$row['score']}</td></tr>";
  }
  echo "</table>";
  ?>

  <div class="feedback-box">
    <b>360° Feedback / Comments:</b><br>
    <?= nl2br(htmlspecialchars($feedbackComment)) ?>
  </div>

</div>

<script src="layout.js"></script>
</body>
</html>
