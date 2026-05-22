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

// --- Function to determine remark based on average score ---
function getRemarks($avg) {
    if ($avg >= 90) return "Excellent";
    if ($avg >= 80) return "Very Good";
    if ($avg >= 70) return "Good";
    if ($avg >= 60) return "Satisfactory";
    return "Needs Improvement";
}

// --- Get all employees with their average scores and evaluation counts ---
$sql = "
SELECT 
    e.employee_id AS id,
    CONCAT(e.last_name, ', ', e.first_name) AS full_name,
    e.department,
    COUNT(DISTINCT es.id) AS total_evaluations,
    AVG(ev.score) AS overall_avg
FROM em_employee e
LEFT JOIN pm_evaluation_sessions es ON e.employee_id = es.employee_id
LEFT JOIN pm_evaluations ev ON es.id = ev.session_id
GROUP BY e.employee_id
HAVING total_evaluations > 0
ORDER BY overall_avg DESC
";
$result = $conn->query($sql);

$employees = [];
$total_employees = $conn->query("SELECT COUNT(*) as cnt FROM em_employee")->fetch_assoc()['cnt'];

// --- Calculate weighted ranking ---
while ($row = $result->fetch_assoc()) {
    $row['remarks'] = getRemarks($row['overall_avg']);
    $weight = $row['total_evaluations'] / $total_employees;
    $row['weighted_score'] = $row['overall_avg'] * $weight;
    $employees[] = $row;
}

usort($employees, function($a, $b) {
    return $b['weighted_score'] <=> $a['weighted_score'];
});

// --- Generate Training Recommendations ---
foreach ($employees as &$row) {
    $row['recommendation'] = '-'; // Default

    $catStmt = $conn->prepare("
        SELECT q.category, AVG(ev.score) AS avg_score
        FROM pm_evaluations ev
        INNER JOIN pm_evaluation_sessions s ON ev.session_id = s.id
        INNER JOIN pm_questions q ON ev.question_id = q.id
        WHERE s.employee_id = ?
        GROUP BY q.category
        HAVING avg_score IS NOT NULL
        ORDER BY avg_score ASC
    ");
    $catStmt->bind_param("i", $row['id']);
    $catStmt->execute();
    $catResult = $catStmt->get_result();

    $lowest = $catResult->fetch_assoc();
    if ($lowest) {
        $lowestCategory = $lowest['category'];
        $lowestScore = round($lowest['avg_score'], 2);

        if ($row['remarks'] === "Needs Improvement" || $lowestScore < 70) {
            $trainStmt = $conn->prepare("
                SELECT training_id, program_title
                FROM lad_training
                WHERE program_title LIKE CONCAT('%', ?, '%')
                   OR description LIKE CONCAT('%', ?, '%')
                ORDER BY training_id ASC
                LIMIT 1
            ");
            $trainStmt->bind_param("ss", $lowestCategory, $lowestCategory);
            $trainStmt->execute();
            $trainResult = $trainStmt->get_result();
            $training = $trainResult->fetch_assoc();

            if ($training) {
                $recommendation = $training['program_title'];
                $training_id = $training['training_id'];
            } else {
                $recommendation = "Training on " . htmlspecialchars($lowestCategory);
                $training_id = NULL;
            }

            // Check if recommendation already exists
            $check = $conn->prepare("
                SELECT id FROM pm_training_recommendations 
                WHERE employee_id = ? AND category = ? AND status = 'Pending'
            ");
            $check->bind_param("is", $row['id'], $lowestCategory);
            $check->execute();
            $exists = $check->get_result()->num_rows > 0;

            if (!$exists) {
                $insert = $conn->prepare("
                    INSERT INTO pm_training_recommendations (employee_id, category, recommendation_text, training_id, status, created_at)
                    VALUES (?, ?, ?, ?, 'Pending', NOW())
                ");
                $insert->bind_param("issi", $row['id'], $lowestCategory, $recommendation, $training_id);
                $insert->execute();
            }

            $row['recommendation'] = $recommendation;
        }
    }
}
unset($row);

// --- Save computed ranking results to database ---
$conn->query("TRUNCATE TABLE pm_employee_performance_ranking");
$rank = 1;
foreach ($employees as $emp) {
    $stmt = $conn->prepare("
        INSERT INTO pm_employee_performance_ranking 
        (employee_id, full_name, department, total_evaluations, average_score, weighted_score, remarks, recommendation, ranking_position)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmt->bind_param(
        "issiddssi",
        $emp['id'],
        $emp['full_name'],
        $emp['department'],
        $emp['total_evaluations'],
        $emp['overall_avg'],
        $emp['weighted_score'],
        $emp['remarks'],
        $emp['recommendation'],
        $rank
    );
    $stmt->execute();
    $rank++;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Employee Performance Ranking</title>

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
    font-family: "Poppins", Arial, sans-serif;
    margin: 0;
    padding: 20px;
    line-height: 1.6;
}

.main {
    margin-left: 250px;
    padding: 20px;
}

h1 {
    text-align: center;
    font-size: 1.8rem;
    color: var(--accent);
    margin-bottom: 25px;
    text-shadow: 0 0 10px rgba(0, 217, 255, 0.3);
}

/* Table Styling */
table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 20px;
    background: var(--bg-card);
    border: 1px solid var(--border);
    border-radius: 12px;
    box-shadow: 0 0 15px var(--shadow);
    overflow: hidden;
}

th, td {
    padding: 12px 15px;
    text-align: center;
    color: var(--text-secondary);
    border-bottom: 1px solid var(--border);
}

th {
    background: var(--bg-tertiary);
    color: var(--accent);
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.05em;
}

tr:nth-child(even) {
    background: var(--bg-secondary);
}

tr:hover {
    background: rgba(0, 217, 255, 0.05);
    transition: background 0.3s ease;
}

/* Progress Bars */
.progress-container {
    width: 100%;
    background: var(--bg-tertiary);
    border-radius: 10px;
    overflow: hidden;
    height: 8px;
    margin-top: 6px;
}

.progress-bar {
    height: 8px;
    background: var(--gradient);
    transition: width 0.4s ease;
}

/* Remarks Colors */
.remark-excellent { color: var(--success); font-weight: 600; }
.remark-verygood { color: var(--accent); font-weight: 600; }
.remark-good { color: #3b82f6; font-weight: 600; }
.remark-satisfactory { color: var(--warning); font-weight: 600; }
.remark-needsimprovement { color: var(--danger); font-weight: 600; }

/* Responsive */
@media (max-width: 768px) {
    table, th, td {
        font-size: 0.85rem;
        padding: 8px;
    }
    h1 {
        font-size: 1.4rem;
    }
}
</style>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="layout.css">
</head>

<body>
<?php include "header.php"; ?>
<?php 
$user_role = strtolower($user_role);
include 'sidebar.php'; 
?>
<div class="main">
<h1>Employee Performance Ranking</h1>

<table>
<tr>
    <th>Rank</th>
    <th>Employee Name</th>
    <th>Department</th>
    <th>Total Evaluations</th>
    <th>Average Score</th>
    <th>Weighted Score</th>
    <th>Remarks</th>
    <th>Training Recommendation</th>
</tr>

<?php
$rank = 1;
foreach ($employees as $emp) {
    $evalPercent = round(($emp['total_evaluations'] / $total_employees) * 100, 1);
    $remark = $emp['remarks'];
    $remarkClass = 'remark-' . strtolower(str_replace(' ', '', $remark));

    echo "<tr>";
    echo "<td>{$rank}</td>";
    echo "<td>" . htmlspecialchars($emp['full_name']) . "</td>";
    echo "<td>" . htmlspecialchars($emp['department']) . "</td>";
    echo "<td>{$emp['total_evaluations']} / {$total_employees} ({$evalPercent}%)";
    echo "<div class='progress-container'><div class='progress-bar' style='width:{$evalPercent}%;'></div></div></td>";
    echo "<td>" . number_format($emp['overall_avg'], 2) . "</td>";
    echo "<td>" . number_format($emp['weighted_score'], 2) . "</td>";
    echo "<td class='{$remarkClass}'>" . htmlspecialchars($remark) . "</td>";
    echo "<td>" . htmlspecialchars($emp['recommendation']) . "</td>";
    echo "</tr>";
    $rank++;
}
?>
</table>

<script src="layout.js"></script>
</div>
</body>
</html>
