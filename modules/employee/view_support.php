<?php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Join support_operation and personal_info based on employee ID
$sql = "SELECT 
            s.id, s.first_name, s.last_name, s.middle, s.position, s.department, s.status, s.date_hired,
            p.date_of_birth, p.gender, p.civil_status, p.contact_number, p.email, p.address, 
            p.emergency_name, p.emergency_contact
        FROM em_support_operation_dep s
        LEFT JOIN em_personal_info p ON s.id = p.id
        WHERE s.id = $id
        LIMIT 1";

$result = $connection->query($sql);
if (!$result || $result->num_rows === 0) {
    die("No information found.");
}
$row = $result->fetch_assoc();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>View Employee Info</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f8f9fa; padding: 30px; }
        .card { max-width: 800px; margin: auto; }
        .label { font-weight: bold; color: #555; }
    </style>
</head>
<body>

<div class="card shadow">
    <div class="card-header bg-primary text-white">
        <h4>Employee Full Information</h4>
    </div>
    <div class="card-body">
        <h5 class="mb-3"><?= htmlspecialchars($row['first_name'] . ' ' . $row['middle'] . ' ' . $row['last_name']) ?></h5>
        <p><span class="label">Position:</span> <?= htmlspecialchars($row['position']) ?></p>
        <p><span class="label">Department:</span> <?= htmlspecialchars($row['department']) ?></p>
        <p><span class="label">Status:</span> <?= htmlspecialchars($row['status']) ?></p>
        <p><span class="label">Date Hired:</span> <?= htmlspecialchars($row['date_hired']) ?></p>
        <hr>
        <h6>Personal Information</h6>
        <p><span class="label">Date of Birth:</span> <?= htmlspecialchars($row['date_of_birth']) ?></p>
        <p><span class="label">Gender:</span> <?= htmlspecialchars($row['gender']) ?></p>
        <p><span class="label">Civil Status:</span> <?= htmlspecialchars($row['civil_status']) ?></p>
        <p><span class="label">Contact Number:</span> <?= htmlspecialchars($row['contact_number']) ?></p>
        <p><span class="label">Email:</span> <?= htmlspecialchars($row['email']) ?></p>
        <p><span class="label">Address:</span> <?= htmlspecialchars($row['address']) ?></p>
        <hr>
        <h6>Emergency Contact</h6>
        <p><span class="label">Name:</span> <?= htmlspecialchars($row['emergency_name']) ?></p>
        <p><span class="label">Contact:</span> <?= htmlspecialchars($row['emergency_contact']) ?></p>
    </div>
    <div class="card-footer text-end">
        <a href="support_operation.php" class="btn btn-secondary">Back to List</a>
    </div>
</div>

</body>
</html>

<?php $connection->close(); ?>
