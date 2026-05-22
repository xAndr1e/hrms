<?php
$mysqli = new mysqli("localhost","root","","mock");
if ($mysqli->connect_error) { die("DB connection failed"); }

$query = "
SELECT e.enrollment_id, e.enrolled_on, e.completion_status, e.feedback,
       emp.employee_name, emp.employee_email,
       t.training_name
FROM lad_course_enrollment e
JOIN lad_employees emp ON e.employee_id = emp.employee_id
JOIN lad_trainings t ON e.training_id = t.training_id
ORDER BY e.enrolled_on DESC
";

$result = $mysqli->query($query);
$enrollments = [];

while ($row = $result->fetch_assoc()) {
    $enrollments[] = $row;
}

echo json_encode($enrollments);
?>
