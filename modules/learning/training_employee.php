<?php
session_start();

// Make sure employee is logged in
if (!isset($_SESSION['employee_id'])) {
    header("Location: ../../auth/employee_.php");
    exit;
}

$employeeId = $_SESSION['employee_id'];

// Database connection
$host = 'localhost';
$dbname = 'mock';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Connection failed: " . $e->getMessage());
}

// Handle enrollment
if(isset($_POST['enroll'])){
    $programId = intval($_POST['program_id']);

    // Get program details
    $stmt = $pdo->prepare("SELECT title FROM lad_training_programs WHERE program_id = ?");
    $stmt->execute([$programId]);
    $program = $stmt->fetch(PDO::FETCH_ASSOC);

    if($program){
        // Check if already enrolled
        $check = $pdo->prepare("SELECT id FROM lad_course_progress WHERE course_name = ? AND employee_id = ?");
        $check->execute([$program['title'], $employeeId]);
        if ($check->rowCount() === 0) {
            // Insert course progress at 50%
            $ins = $pdo->prepare("
                INSERT INTO lad_course_progress (course_name, employee_id, progress_percentage, status, updated_at)
                VALUES (?, ?, 50, 'In Progress', NOW())
            ");
            $ins->execute([$program['title'], $employeeId]);

            // Optional: Create performance entry
            $perfStmt = $pdo->prepare("
                INSERT INTO pm_evaluations 
                (employee_name, position, department, punctuality, performance, teamwork, comments, total_score, average_score, submitted_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            // You may fetch actual employee name/position/department from em_admin
            $empStmt = $pdo->prepare("SELECT first_name, last_name, position, department FROM em_admin WHERE id = ?");
            $empStmt->execute([$employeeId]);
            $emp = $empStmt->fetch(PDO::FETCH_ASSOC);
            $employeeName = $emp['first_name'] . ' ' . $emp['last_name'];

            $perfStmt->execute([
                $employeeName,
                $emp['position'],
                $emp['department'],
                'On Time',       // punctuality
                'Satisfactory',  // performance
                'Collaborative', // teamwork
                'Enrolled in program: ' . $program['title'], // comments
                90,              // total score
                90.00            // average score
            ]);

            $message = "✅ You are now enrolled in '{$program['title']}'!";
        } else {
            $message = "⚠ You are already enrolled in '{$program['title']}'!";
        }
    } else {
        $message = "❌ Program not found!";
    }
}

// Fetch available programs (not yet enrolled)
$stmt = $pdo->prepare("
    SELECT * FROM lad_training_programs
    WHERE program_id NOT IN (
        SELECT id FROM lad_course_progress WHERE employee_id = ?
    )
    ORDER BY title
");
$stmt->execute([$employeeId]);
$availablePrograms = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch already enrolled programs
$stmt2 = $pdo->prepare("
    SELECT * FROM lad_course_progress
    WHERE employee_id = ?
    ORDER BY updated_at DESC
");
$stmt2->execute([$employeeId]);
$enrolledPrograms = $stmt2->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Employee Training Enrollment</title>
</head>
<body>
<h2>Welcome, Employee!</h2>

<?php if(isset($message)) echo "<p>$message</p>"; ?>

<h3>Available Programs</h3>
<?php if(!empty($availablePrograms)): ?>
<form method="POST" action="">
    <select name="program_id" required>
        <option value="">--Select a Program--</option>
        <?php foreach($availablePrograms as $prog): ?>
            <option value="<?php echo $prog['program_id']; ?>">
                <?php echo $prog['title'] . " (Ends: " . $prog['end_date'] . ")"; ?>
            </option>
        <?php endforeach; ?>
    </select>
    <button type="submit" name="enroll">Enroll</button>
</form>
<?php else: ?>
<p>No available programs to enroll in.</p>
<?php endif; ?>

<h3>My Enrolled Programs</h3>
<?php if(!empty($enrolledPrograms)): ?>
<table border="1" cellpadding="5">
    <tr>
        <th>Course Name</th>
        <th>Progress (%)</th>
        <th>Status</th>
        <th>Last Updated</th>
    </tr>
    <?php foreach($enrolledPrograms as $ep): ?>
    <tr>
        <td><?php echo htmlspecialchars($ep['course_name']); ?></td>
        <td><?php echo htmlspecialchars($ep['progress_percentage']); ?></td>
        <td><?php echo htmlspecialchars($ep['status']); ?></td>
        <td><?php echo htmlspecialchars($ep['updated_at']); ?></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php else: ?>
<p>You have not enrolled in any programs yet.</p>
<?php endif; ?>

</body>
</html>
