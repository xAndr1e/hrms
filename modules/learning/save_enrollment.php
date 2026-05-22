<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['logged_in']) || !$_SESSION['logged_in']) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

$mysqli = new mysqli("localhost","root","","mock");
if ($mysqli->connect_error) {
    echo json_encode(['success' => false, 'message' => $mysqli->connect_error]);
    exit;
}

// Get JSON from request
$data = json_decode(file_get_contents('php://input'), true);
$employee_id = $data['employee_id'];
$course = $data['course'];
$name = $data['name'];
$email = $data['email'];
$responses = json_encode($data['responses']);

// Map course to training_id (adjust IDs as needed)
$course_map = [
    'css' => 1,
    'web_development' => 2,
    'python' => 3,
    'html' => 4,
    'javascript' => 5
];
$training_id = $course_map[$course] ?? null;

if (!$training_id) {
    echo json_encode(['success' => false, 'message' => 'Invalid course']);
    exit;
}

// Insert enrollment
$stmt = $mysqli->prepare("INSERT INTO lad_course_enrollment (employee_id, training_id, enrolled_on, completion_status, feedback) VALUES (?, ?, CURDATE(), 'Enrolled', ?)");
$stmt->bind_param("iis", $employee_id, $training_id, $responses);

if ($stmt->execute()) {
    echo json_encode(['success' => true]);
} else {
    echo json_encode(['success' => false, 'message' => $stmt->error]);
}

$stmt->close();
$mysqli->close();
?>
