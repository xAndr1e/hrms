<?php
include 'db.php';

// Join lad_course_enrollment with course names if you have a course table, else use mapping
$courseNames = [
    'css'=>'CSS',
    'web_development'=>'Web Development',
    'python'=>'Python',
    'html'=>'HTML',
    'javascript'=>'JavaScript'
];

$result = $mysqli->query("SELECT * FROM lad_course_enrollment ORDER BY enrolled_on DESC");
$enrollments = [];
while ($row = $result->fetch_assoc()) {
    $enrollments[] = [
        'employee_name'=>$row['employee_id'],  // or map ID to name if you have employees table
        'employee_email'=>$row['feedback'] ?? '', // if email stored there
        'training_name'=>$courseNames[$row['training_id']] ?? $row['training_id'],
        'completion_status'=>$row['completion_status'],
        'enrolled_on'=>$row['enrolled_on']
    ];
}
echo json_encode($enrollments);
?>
