<?php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Get faculty basic info
$sql_faculty = "SELECT id, first_name, middle, last_name, position, department 
                FROM em_faculty_dep 
                WHERE id = $id 
                LIMIT 1";
$result_faculty = $connection->query($sql_faculty);
if (!$result_faculty || $result_faculty->num_rows === 0) {
    die("Faculty member not found.");
}
$faculty = $result_faculty->fetch_assoc();

// Get all history records of the faculty member
$sql_history = "SELECT history_id, company_name, position, department, start_date, end_date, reason_for_leaving 
                FROM em_employee_history 
                WHERE id = $id";
$result_history = $connection->query($sql_history);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>View Faculty History</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f8f9fa;
            padding: 30px;
        }
        .card {
            max-width: 1000px;
            margin: auto;
        }
        .label {
            font-weight: bold;
            color: #555;
        }
    </style>
</head>
<body>

<div class="card shadow">
    <div class="card-header bg-warning text-dark">
        <h4>Faculty Employment History</h4>
    </div>
    <div class="card-body">
        <h5 class="mb-3">
            <?= htmlspecialchars($faculty['first_name'] . ' ' . $faculty['middle'] . ' ' . $faculty['last_name']) ?>
        </h5>
        <p><span class="label">Position:</span> <?= htmlspecialchars($faculty['position']) ?></p>
        <p><span class="label">Department:</span> <?= htmlspecialchars($faculty['department']) ?></p>
        <hr>

        <h6>History Records</h6>
        <?php if ($result_history && $result_history->num_rows > 0): ?>
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle">
                    <thead class="table-light">
                        <tr>
                            <th>Company Name</th>
                            <th>Position</th>
                            <th>Department</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Reason for Leaving</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $result_history->fetch_assoc()): ?>
                            <tr>
                                <td><?= htmlspecialchars($row['company_name']) ?></td>
                                <td><?= htmlspecialchars($row['position']) ?></td>
                                <td><?= htmlspecialchars($row['department']) ?></td>
                                <td><?= htmlspecialchars($row['start_date']) ?></td>
                                <td><?= htmlspecialchars($row['end_date']) ?></td>
                                <td><?= htmlspecialchars($row['reason_for_leaving']) ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <p class="text-muted">No employment history found for this faculty member.</p>
        <?php endif; ?>
    </div>
    <div class="card-footer text-end">
        <a href="faculty.php" class="btn btn-secondary">Back to List</a>
    </div>
</div>

</body>
</html>

<?php $connection->close(); ?>
