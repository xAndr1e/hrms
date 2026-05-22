<?php

include 'connection.php';

$emp_id = $_GET['emp_id'] ?? null;
if (!$emp_id) {
    die("<h2 style='color:white;text-align:center;'>Invalid Employee ID</h2>");
}

// --- Fetch Employee Info ---
$emp = $conn->prepare("SELECT id, first_name, last_name, department FROM employees_all WHERE id = ?");
$emp->bind_param("i", $emp_id);
$emp->execute();
$empResult = $emp->get_result();
$employee = $empResult->fetch_assoc();

if (!$employee) {
    die("<h2 style='color:white;text-align:center;'>Employee not found.</h2>");
}

// --- Handle Training Status Update ---
if (isset($_GET['action']) && $_GET['action'] == 'mark_completed' && isset($_GET['rec_id'])) {
    $rec_id = $_GET['rec_id'];
    $update = $conn->prepare("UPDATE training_recommendations SET status = 'Completed', completed_date = NOW() WHERE id = ?");
    $update->bind_param("i", $rec_id);
    $update->execute();
    echo "<script>alert('Training marked as completed.'); window.location.href='training_recommendations.php?emp_id=$emp_id';</script>";
    exit;
}

// --- Fetch Training Recommendations ---
$recQuery = $conn->prepare("
    SELECT tr.id, tr.category, tr.recommendation_text, tr.status, tr.created_at, tr.completed_date, 
           lt.training_id, lt.program_title, lt.description
    FROM training_recommendations tr
    LEFT JOIN lad_training lt ON tr.training_id = lt.training_id
    WHERE tr.employee_id = ?
    ORDER BY tr.created_at DESC
");
$recQuery->bind_param("i", $emp_id);
$recQuery->execute();
$recs = $recQuery->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Training Recommendations</title>
<link rel="stylesheet" href="sidebar+header.css">
<style>
body {
    background: #1e1e2f;
    color: #fff;
    font-family: Arial, sans-serif;
    margin: 0;
    padding: 20px;
}
.container {
    margin-left: 260px;
    padding: 20px;
}
h1 {
    color: #4ade80;
    text-align: center;
}
h2 {
    color: #a5b4fc;
    text-align: center;
}
table {
    width: 100%;
    border-collapse: collapse;
    margin-top: 30px;
    border-radius: 8px;
    overflow: hidden;
}
th, td {
    padding: 10px;
    border: 1px solid #444;
    text-align: center;
}
th {
    background: #2a2a3d;
    color: #4ade80;
}
tr:nth-child(even) {
    background: #2c2c40;
}
.status-pending {
    color: #facc15;
    font-weight: bold;
}
.status-completed {
    color: #4ade80;
    font-weight: bold;
}
button {
    background: #4ade80;
    color: #000;
    border: none;
    padding: 6px 10px;
    border-radius: 6px;
    cursor: pointer;
    font-weight: bold;
}
button:hover {
    background: #22c55e;
}
a {
    color: #60a5fa;
    text-decoration: none;
}
a:hover {
    text-decoration: underline;
}
.training-box {
    background: #2a2a3d;
    border-radius: 10px;
    padding: 15px;
    margin-top: 10px;
    text-align: left;
}
.training-box h3 {
    color: #4ade80;
    margin-bottom: 5px;
}
.training-box p {
    color: #cbd5e1;
}
</style>
</head>

<body>
<?php include "header.php"; ?>
<?php include "sidebar.php"; ?>

<div class="container">
    <h1>Training Recommendations</h1>
    <h2><?php echo htmlspecialchars($employee['last_name'] . ", " . $employee['first_name']); ?> - 
    <?php echo htmlspecialchars($employee['department']); ?></h2>

    <?php if ($recs->num_rows > 0): ?>
    <table>
        <tr>
            <th>#</th>
            <th>Category</th>
            <th>Recommendation</th>
            <th>Training Program</th>
            <th>Status</th>
            <th>Action</th>
        </tr>
        <?php 
        $i = 1;
        while ($rec = $recs->fetch_assoc()): 
            $statusClass = strtolower($rec['status']) === 'completed' ? 'status-completed' : 'status-pending';
        ?>
        <tr>
            <td><?php echo $i++; ?></td>
            <td><?php echo htmlspecialchars($rec['category']); ?></td>
            <td style="text-align:left;"><?php echo htmlspecialchars($rec['recommendation_text']); ?></td>
            <td>
                <?php 
                if ($rec['program_title']) {
                    echo "<div class='training-box'>";
                    echo "<h3>" . htmlspecialchars($rec['program_title']) . "</h3>";
                    echo "<p>" . htmlspecialchars($rec['description']) . "</p>";
                    echo "</div>";
                } else {
                    echo "<i>No specific training matched.</i>";
                }
                ?>
            </td>
            <td class="<?php echo $statusClass; ?>"><?php echo htmlspecialchars($rec['status']); ?></td>
            <td>
                <?php if ($rec['status'] === "Pending"): ?>
                    <a href="training_recommendations.php?emp_id=<?php echo $emp_id; ?>&action=mark_completed&rec_id=<?php echo $rec['id']; ?>">
                        <button>Mark Completed</button>
                    </a>
                <?php else: ?>
                    <i>Completed on <?php echo date("M d, Y", strtotime($rec['completed_date'])); ?></i>
                <?php endif; ?>
            </td>
        </tr>
        <?php endwhile; ?>
    </table>
    <?php else: ?>
        <p style="text-align:center;color:#aaa;margin-top:40px;">No training recommendations found for this employee.</p>
    <?php endif; ?>
</div>

<script src="layout.js"></script>
</body>
</html>
