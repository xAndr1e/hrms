<?php
session_start();

// Protect the page: redirect if not logged in
if (!isset($_SESSION['employee_id'])) {
    header("Location: http://localhost/HRMS/modules/learning/login.php");
    exit();
}

// Include admin configuration for automatic admin detection
include_once "admin_config.php";

// Define admin employee IDs (hardcoded for now) - MATCH DASHBOARD LOGIC
$admin_employee_ids = [1001]; // Maria Lopez Santos

// Get employee information from session (prioritize name over username)
$employeeName = isset($_SESSION['name']) ? $_SESSION['name'] : 'Guest';
$employeeId = isset($_SESSION['employee_id']) ? $_SESSION['employee_id'] : 1;
$employee_id = $employeeId;

// Check if current employee is an admin - ALWAYS UPDATE SESSION
if (in_array($employeeId, $admin_employee_ids)) {
    $employeeType = 'Admin';
    $_SESSION['employee_type'] = 'Admin';
} else {
    $employeeType = 'Regular';
    $_SESSION['employee_type'] = 'Regular';
}

// DB connection
$mysqli = new mysqli("localhost","root","","demo");
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$mysqli->query("SET SQL_MODE=''");

// Always fetch and verify employee name from database
$stmt = $mysqli->prepare("SELECT first_name, middle, last_name FROM em_employee WHERE employee_id = ?");
$stmt->bind_param("i", $employeeId);
$stmt->execute();
$result = $stmt->get_result();
if ($row = $result->fetch_assoc()) {
    $firstName = $row['first_name'] ?? '';
    $middleName = $row['middle'] ?? '';
    $lastName = $row['last_name'] ?? '';
    
    $fullName = trim("$firstName " . ($middleName ? "$middleName " : "") . $lastName);
    
    if (!empty($fullName)) {
        $employeeName = $fullName;
        $_SESSION['name'] = $employeeName;
    } else {
        $employeeName = 'Employee ' . $employeeId;
        $_SESSION['name'] = $employeeName;
    }
} else {
    if ($employeeName === 'Guest' || empty($employeeName) || is_numeric($employeeName)) {
        $employeeName = 'Employee ' . $employeeId;
        $_SESSION['name'] = $employeeName;
    }
}
$stmt->close();

// Session storage for admin-added questions
if (!isset($_SESSION['added_questions'])) {
    $_SESSION['added_questions'] = [];
}

/*
 * FETCH ALL TRAINING PROGRAMS FROM lad_training_programs TABLE
 */
$training_query = "
SELECT 
    program_id,
    title,
    trainer,
    lab_room,
    end_date,
    description
FROM lad_training_programs 
ORDER BY end_date ASC
";

$training_result = $mysqli->query($training_query);
$trainings = [];
if ($training_result && $training_result->num_rows > 0) {
    while ($row = $training_result->fetch_assoc()) {
        $trainings[] = [
            "id" => $row["program_id"],
            "title" => $row["title"],
            "trainer" => $row["trainer"],
            "room" => $row["lab_room"],
            "date" => $row["end_date"],
            "description" => $row["description"]
        ];
    }
}

/*
 * AJAX ENDPOINT: Get training details by ID
 */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_training_details') {
    header('Content-Type: application/json');
    $training_id = isset($_GET['training_id']) ? intval($_GET['training_id']) : 0;
    
    if ($training_id) {
        $stmt = $mysqli->prepare("SELECT program_id, title, trainer, lab_room, end_date, description FROM lad_training_programs WHERE program_id = ?");
        $stmt->bind_param("i", $training_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            echo json_encode([
                'success' => true,
                'training' => $row
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Training not found']);
        }
        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid training ID']);
    }
    exit;
}

/*
 * NEW AJAX ENDPOINT: Get latest enrollment data for auto-populate
 */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_enrollment') {
    $emp_id = isset($_GET['employee_id']) ? intval($_GET['employee_id']) : 0;
    
    if ($emp_id) {
        $stmt = $mysqli->prepare("SELECT training_id, enrolled_on, completion_status FROM lad_course_enrollment WHERE employee_id = ? AND completion_status != 'Completed' ORDER BY enrolled_on DESC LIMIT 1");
        $stmt->bind_param("i", $emp_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($row = $result->fetch_assoc()) {
            echo json_encode([
                'success' => true,
                'enrollment' => [
                    'training_id' => $row['training_id'],
                    'enrolled_on' => $row['enrolled_on'],
                    'completion_status' => $row['completion_status']
                ]
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'No active enrollment']);
        }
        $stmt->close();
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid employee ID']);
    }
    exit;
}

/*
 * AJAX ENDPOINT: Get current questions for a course
 */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'get_questions') {
    header('Content-Type: application/json');
    $course_id = isset($_GET['course_id']) ? intval($_GET['course_id']) : 0;
    
    // Default questionnaires mapped by training_id
    $default_questionnaires = [
        1 => ['title'=>'CSS Knowledge Assessment', 'questions'=>['What does CSS stand for?','Which CSS property is used to change the text color of an element?','What is the correct CSS syntax to make all <p> elements bold?']],
        2 => ['title'=>'Web Development Knowledge Assessment', 'questions'=>['What are the three main technologies used in front-end web development?','What does HTTP stand for?','Which protocol is used to transfer web pages from server to browser?']],
        3 => ['title'=>'Python Knowledge Assessment', 'questions'=>['Which function is used to display output in Python?','What is the correct file extension for Python files?','Which keyword is used to create a function in Python?']],
        4 => ['title'=>'HTML Knowledge Assessment', 'questions'=>['What does HTML stand for?','Which HTML tag is used to create a hyperlink?','What is the correct HTML tag for the largest heading?']],
        5 => ['title'=>'JavaScript Knowledge Assessment', 'questions'=>['Which method is used to add an element to the end of an array in JavaScript?','What keyword is used to declare a variable in JavaScript?','Which operator is used to compare both value and type in JavaScript?']]
    ];
    
    $questions = [];
    if (isset($default_questionnaires[$course_id])) {
        $questions = $default_questionnaires[$course_id]['questions'];
    }
    
    // Add session-added questions
    if (isset($_SESSION['added_questions'][$course_id])) {
        $questions = array_merge($questions, $_SESSION['added_questions'][$course_id]);
    }
    
    echo json_encode([
        'success' => true,
        'title' => $default_questionnaires[$course_id]['title'] ?? "Course Assessment",
        'questions' => $questions
    ]);
    exit;
}

/*
 * AJAX-only endpoint: return admin table rows HTML
 */
if (isset($_GET['ajax']) && $_GET['ajax'] === 'admin_table') {
    $enrollments = [];
    $query = "SELECT e.enrollment_id, e.employee_id, e.training_id, e.enrolled_on, e.completion_status, e.feedback,
                     (SELECT TRIM(CONCAT(IFNULL(first_name,''),' ',IFNULL(middle,''),' ',IFNULL(last_name,''))) 
                      FROM em_employee WHERE employee_id = e.employee_id) AS employee_name,
                     t.title, t.end_date
              FROM lad_course_enrollment e
              LEFT JOIN lad_training_programs t ON e.training_id = t.program_id
              ORDER BY e.enrolled_on DESC";
    $stmt = $mysqli->prepare($query);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $row['responses'] = json_decode($row['feedback'], true);
        $session_date = $row['end_date'] ?? null;
        $attendance_status = 'Not tracked';
        if ($session_date) {
            // FIXED: Updated to use taam_attendance table with correct column names
            $att_stmt = $mysqli->prepare("SELECT status FROM taam_attendance WHERE employee_id = ? AND attendance_date = ?");
            $att_stmt->bind_param("is", $row['employee_id'], $session_date);
            $att_stmt->execute();
            $att_result = $att_stmt->get_result();
            if ($att_row = $att_result->fetch_assoc()) {
                $attendance_status = ucfirst($att_row['status']);
            }
            $att_stmt->close();
        }
        $row['attendance_status'] = $attendance_status;
        $enrollments[] = $row;
    }
    $stmt->close();

    foreach ($enrollments as $enrollment) {
        $employee_name = htmlspecialchars($enrollment['employee_name'] ?: 'User', ENT_QUOTES);
        $course_name = htmlspecialchars($enrollment['title'] ?? 'Unknown', ENT_QUOTES);
        $enrolled_on = htmlspecialchars($enrollment['enrolled_on'], ENT_QUOTES);
        $completion = htmlspecialchars($enrollment['completion_status'], ENT_QUOTES);
        $score = 'N/A';
        if ($enrollment['responses'] && isset($enrollment['responses']['_score'])) {
            $score = htmlspecialchars($enrollment['responses']['_score'] . '%', ENT_QUOTES);
        }
        $attendance_status = htmlspecialchars($enrollment['attendance_status'], ENT_QUOTES);
        $enrollment_id = intval($enrollment['enrollment_id']);
        $training_id = intval($enrollment['training_id']);
        $employee_id_row = intval($enrollment['employee_id']);
        $session_date = htmlspecialchars($enrollment['end_date'] ?? '', ENT_QUOTES);

        echo "<tr>";
        echo "<td>{$employee_name}</td>";
        echo "<td>{$course_name}</td>";
        echo "<td>{$enrolled_on}</td>";
        echo "<td>{$completion}</td>";
        echo "<td>{$attendance_status}</td>";
        echo "<td>
                <button class='btn btn-secondary btn-small' onclick='viewDetailed({$enrollment_id}, ".json_encode($enrollment['responses']).")'>View</button>
                <button class='btn btn-primary btn-small' onclick='markAttendanceAdmin({$training_id}, \"{$session_date}\", {$employee_id_row})'>Mark Present</button>
                <button class='btn btn-primary btn-small' onclick='markCompletedAdmin({$enrollment_id})'>Mark Completed</button>
                <button class='btn btn-danger btn-small' onclick='removeEnrollment({$enrollment_id})'>Remove</button>
              </td>";
        echo "</tr>";
    }
    exit;
}

/*
 * POST action handlers (AJAX)
 */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    if ($action === 'enroll') {
        $training_id = $_POST['training_id'] ?? '';
        $responses = $_POST['responses'] ?? '';

        if ($training_id && $employeeId) {
            // Check for pending enrollments
            $pending_check = $mysqli->prepare("SELECT enrollment_id, training_id FROM lad_course_enrollment WHERE employee_id = ? AND completion_status != 'Completed'");
            $pending_check->bind_param("i", $employeeId);
            $pending_check->execute();
            $pending_result = $pending_check->get_result();
            
            if ($pending_result && $pending_result->num_rows > 0) {
                $pending_row = $pending_result->fetch_assoc();
                
                // Get training program title
                $title_stmt = $mysqli->prepare("SELECT title FROM lad_training_programs WHERE program_id = ?");
                $title_stmt->bind_param("i", $pending_row['training_id']);
                $title_stmt->execute();
                $title_result = $title_stmt->get_result();
                $pending_course = 'Unknown';
                if ($title_row = $title_result->fetch_assoc()) {
                    $pending_course = $title_row['title'];
                }
                $title_stmt->close();
                
                echo "incomplete_course|" . $pending_course;
                $pending_check->close();
                exit;
            }
            $pending_check->close();

            // Check if already enrolled
            $check_stmt = $mysqli->prepare("SELECT enrollment_id FROM lad_course_enrollment WHERE employee_id = ? AND training_id = ?");
            $check_stmt->bind_param("ii", $employeeId, $training_id);
            $check_stmt->execute();
            $res = $check_stmt->get_result();
            if ($res && $res->num_rows > 0) {
                echo "already_enrolled";
                $check_stmt->close();
                exit;
            }
            $check_stmt->close();

            // Enroll the employee
            $stmt = $mysqli->prepare("INSERT INTO lad_course_enrollment (employee_id, training_id, enrolled_on, completion_status, feedback) VALUES (?, ?, CURDATE(), 'Enrolled', ?)");
            $stmt->bind_param("iis", $employeeId, $training_id, $responses);
            if ($stmt->execute()) {
                // Get comprehensive training details for auto-fill
                $training_stmt = $mysqli->prepare("SELECT title, trainer, lab_room, end_date, description FROM lad_training_programs WHERE program_id = ?");
                $training_stmt->bind_param("i", $training_id);
                $training_stmt->execute();
                $training_result = $training_stmt->get_result();
                $training_info = $training_result->fetch_assoc();
                $training_stmt->close();
                
                // Format the response with all training details for auto-filling
                $response_data = [
                    'program_title' => $training_info['title'] ?? 'N/A',
                    'trainer_name' => $training_info['trainer'] ?? 'N/A',
                    'lab_room' => $training_info['lab_room'] ?? 'N/A',
                    'schedule_date' => $training_info['end_date'] ?? 'TBA',
                    'description' => $training_info['description'] ?? '',
                    'training_id' => $training_id,
                    'enrollment_date' => date('Y-m-d')
                ];
                
                echo "success|" . json_encode($response_data);
            } else {
                echo "error";
            }
            $stmt->close();
            exit;
        } else {
            echo "error"; exit;
        }
    }

    if ($action === 'remove_enrollment') {
        if (!isset($_SESSION['employee_type']) || $_SESSION['employee_type'] !== 'Admin') {
            echo "unauthorized"; exit;
        }
        $enrollment_id = $_POST['enrollment_id'] ?? '';
        if ($enrollment_id) {
            $stmt = $mysqli->prepare("DELETE FROM lad_course_enrollment WHERE enrollment_id = ?");
            $stmt->bind_param("i", $enrollment_id);
            if ($stmt->execute()) {
                echo "success";
            } else {
                echo "error: " . $stmt->error;
            }
            $stmt->close();
            exit;
        } else { echo "error"; exit; }
    }

    if ($action === 'mark_attendance_admin') {
        if (!isset($_SESSION['employee_type']) || $_SESSION['employee_type'] !== 'Admin') {
            echo "unauthorized"; exit;
        }

        $training_id = $_POST['training_id'] ?? '';
        $session_date = $_POST['session_date'] ?? '';
        $target_employee = $_POST['target_employee'] ?? '';

        if ($training_id && $target_employee && $session_date) {
            $target_employee = intval($target_employee);
            $log_date = $session_date;

            // FIXED: Updated to use taam_attendance table with correct column names
            $check_stmt = $mysqli->prepare("SELECT attendance_id FROM taam_attendance WHERE employee_id = ? AND attendance_date = ?");
            $check_stmt->bind_param("is", $target_employee, $log_date);
            $check_stmt->execute();
            $result = $check_stmt->get_result();

            if ($result->num_rows === 0) {
                // FIXED: Updated to use taam_attendance table with correct column names
                $stmt = $mysqli->prepare("INSERT INTO taam_attendance (employee_id, attendance_date, check_in, status) VALUES (?, ?, NOW(), 'present')");
                $stmt->bind_param("is", $target_employee, $log_date);
                if ($stmt->execute()) {
                    echo "success";
                } else {
                    echo "error: " . $stmt->error;
                }
                $stmt->close();
            } else {
                $att_row = $result->fetch_assoc();
                $attendance_id = $att_row['attendance_id'];
                // FIXED: Updated to use taam_attendance table with correct column names
                $upd = $mysqli->prepare("UPDATE taam_attendance SET status = 'present', check_in = IFNULL(check_in, NOW()) WHERE attendance_id = ?");
                $upd->bind_param("i", $attendance_id);
                if ($upd->execute()) {
                    echo "success";
                } else {
                    echo "error: " . $upd->error;
                }
                $upd->close();
            }
            $check_stmt->close();
            exit;
        } else {
            echo "error: missing params"; exit;
        }
    }

    if ($action === 'mark_completed_admin') {
        if (!isset($_SESSION['employee_type']) || $_SESSION['employee_type'] !== 'Admin') {
            echo "unauthorized"; exit;
        }
        $enrollment_id = $_POST['enrollment_id'] ?? '';
        if ($enrollment_id) {
            $stmt = $mysqli->prepare("UPDATE lad_course_enrollment SET completion_status = 'Completed' WHERE enrollment_id = ?");
            $stmt->bind_param("i", $enrollment_id);
            if ($stmt->execute()) {
                echo "success";
            } else echo "error: " . $stmt->error;
            $stmt->close();
            exit;
        } else { echo "error"; exit; }
    }

    if ($action === 'add_question') {
        if (!isset($_SESSION['employee_type']) || $_SESSION['employee_type'] !== 'Admin') {
            echo "unauthorized"; exit;
        }
        $course_id = intval($_POST['course_id'] ?? 0);
        $question = trim($_POST['question'] ?? '');
        
        if ($course_id && $question !== '') {
            if (!isset($_SESSION['added_questions'][$course_id])) {
                $_SESSION['added_questions'][$course_id] = [];
            }
            $_SESSION['added_questions'][$course_id][] = $question;
            
            $total_questions = count($_SESSION['added_questions'][$course_id]);
            echo json_encode([
                'status' => 'success',
                'message' => 'Question added successfully',
                'total_added' => $total_questions,
                'course_id' => $course_id
            ]);
            exit;
        } else { 
            echo json_encode(['status' => 'error', 'message' => 'Invalid course or question']);
            exit; 
        }
    }

    if ($action === 'save_training_progress') {
        $training_id = $_POST['training_id'] ?? '';
        $progress_status = $_POST['progress_status'] ?? '';
        $notes = $_POST['notes'] ?? '';
        
        if ($training_id && $employeeId) {
            // Store training progress data in session for redirection
            $_SESSION['training_management_data'] = [
                'training_id' => $training_id,
                'progress_status' => $progress_status,
                'notes' => $notes,
                'redirect_to_training' => true
            ];
            
            echo "success";
        } else {
            echo "error";
        }
        exit;
    }

    echo "error";
    exit;
}

// ============================ Page-level Data Fetch ============================

$has_incomplete = false;
$incomplete_course_name = '';
$incomplete_training_id = 0;
$check_incomplete = $mysqli->prepare("SELECT e.training_id, t.title FROM lad_course_enrollment e LEFT JOIN lad_training_programs t ON e.training_id = t.program_id WHERE e.employee_id = ? AND e.completion_status != 'Completed' LIMIT 1");
$check_incomplete->bind_param("i", $employeeId);
$check_incomplete->execute();
$incomplete_result = $check_incomplete->get_result();
if ($incomplete_result && $incomplete_result->num_rows > 0) {
    $has_incomplete = true;
    $incomplete_row = $incomplete_result->fetch_assoc();
    $incomplete_course_name = $incomplete_row['title'] ?? 'Unknown Course';
    $incomplete_training_id = $incomplete_row['training_id'];
}
$check_incomplete->close();

$enrollments = [];
$query = "SELECT e.enrollment_id, e.employee_id, e.training_id, e.enrolled_on, e.completion_status, e.feedback,
                 (SELECT TRIM(CONCAT(IFNULL(first_name,''),' ',IFNULL(middle,''),' ',IFNULL(last_name,''))) 
                  FROM em_employee WHERE employee_id = e.employee_id) AS employee_name,
                 t.title, t.end_date
          FROM lad_course_enrollment e
          LEFT JOIN lad_training_programs t ON e.training_id = t.program_id
          ORDER BY e.enrolled_on DESC";
$stmt = $mysqli->prepare($query);
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $row['responses'] = json_decode($row['feedback'], true);
        $session_date = $row['end_date'] ?? null;
        $attendance_status = 'Not tracked';
        if ($session_date) {
            // FIXED: Updated to use taam_attendance table with correct column names
            $att_stmt = $mysqli->prepare("SELECT status FROM taam_attendance WHERE employee_id = ? AND attendance_date = ?");
            $att_stmt->bind_param("is", $row['employee_id'], $session_date);
            $att_stmt->execute();
            $att_result = $att_stmt->get_result();
            if ($att_row = $att_result->fetch_assoc()) {
                $attendance_status = ucfirst($att_row['status']);
            }
            $att_stmt->close();
        }
        $row['attendance_status'] = $attendance_status;
        $enrollments[] = $row;
    }
}
$stmt->close();

$my_enrollments = [];
foreach ($enrollments as $en) {
    if ($en['employee_id'] == $employeeId) $my_enrollments[] = $en;
}

// Check if we should redirect to training management
if (isset($_SESSION['training_management_data']) && $_SESSION['training_management_data']['redirect_to_training']) {
    $training_data = $_SESSION['training_management_data'];
    unset($_SESSION['training_management_data']);
    
    // Redirect to training.php with data - FIXED URL
    header("Location: training.php?training_id=" . $training_data['training_id'] . 
           "&progress=" . urlencode($training_data['progress_status']) . 
           "&notes=" . urlencode($training_data['notes']) . 
           "&auto_fill=1");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Course Enrollment - E-Learning Management</title>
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
      --accent-dark: #0099bb;
      --accent-glow: rgba(0, 217, 255, 0.3);
      
      --yellow: #ffa502;
      --yellow-hover: #ff8c00;
      --red: #ff4757;
      --red-hover: #ff3838;
      --success: #2ecc71;
      --danger: #ff4757;
      
      --border: #3a3a5c;
      --shadow: rgba(0, 0, 0, 0.5);
      
      --gradient: linear-gradient(135deg, var(--accent), var(--accent-dark));
      --gradient-yellow: linear-gradient(135deg, var(--yellow), var(--yellow-hover));
      --gradient-red: linear-gradient(135deg, var(--red), var(--red-hover));
    }
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; background:var(--bg-primary); color:var(--text-primary); padding:20px; }
.container { max-width:1200px; margin:0 auto; }

.header-section { display:flex; justify-content:space-between; align-items:center; margin-bottom:30px; background:var(--bg-card); padding:20px; border-radius:12px; border:1px solid var(--border); box-shadow:0 4px 20px var(--shadow), 0 0 40px rgba(0, 217, 255, 0.05); }
.back-btn { background:var(--gradient); color:var(--text-primary); padding:12px 20px; border-radius:8px; text-decoration:none; display:flex; align-items:center; gap:8px; font-weight:500; border:none; cursor:pointer; box-shadow: 0 0 20px var(--accent-glow); transition: all 0.3s ease; }
.back-btn:hover { box-shadow: 0 0 30px var(--accent); transform: translateY(-2px); }
.header-info { text-align:center; flex-grow:1; }
.header-info h1 { font-size:2.2rem; color:var(--accent); text-shadow: 0 0 20px var(--accent-glow); }
.header-info p { color:var(--text-secondary); margin-top:5px; }

.section { background:var(--bg-card); border-radius:12px; padding:30px; margin-bottom:30px; border:1px solid var(--border); box-shadow:0 4px 20px var(--shadow), 0 0 40px rgba(0, 217, 255, 0.05); }
.section h2 { margin-bottom:20px; color:var(--accent); font-size:1.5rem; }

.form-group { margin-bottom:20px; }
label { display:block; margin-bottom:8px; color:var(--text-secondary); font-weight:500; }
select, input[type="text"], textarea { width:100%; padding:12px 16px; background:var(--bg-tertiary); border:1px solid var(--border); border-radius:8px; color:var(--text-primary); font-size:16px; transition: all 0.3s ease; }
select:focus, input:focus, textarea:focus { outline: none; border-color: var(--accent); box-shadow: 0 0 0 3px var(--accent-glow); }

.btn { padding:12px 24px; border:none; border-radius:8px; cursor:pointer; font-size:16px; font-weight:500; display:inline-flex; align-items:center; gap:8px; transition: all 0.3s ease; }

.btn-primary { background:var(--gradient); color:var(--text-primary); box-shadow: 0 0 20px var(--accent-glow); }
.btn-primary:hover { box-shadow: 0 0 30px var(--accent); transform: translateY(-2px); }
.btn-secondary { background:var(--accent); color:var(--primary-dark); box-shadow: 0 0 20px var(--accent-glow); }
.btn-secondary:hover { box-shadow: 0 0 30px var(--accent); transform: translateY(-2px); }
.btn-danger { background:var(--danger); color:var(--text-primary); }
.btn-small { padding:8px 16px; font-size:14px; margin:2px; }
.btn:disabled { opacity:0.5; cursor:not-allowed; }

.table-responsive { overflow-x:auto; }
table { width:100%; border-collapse:collapse; margin-top:20px; background:var(--bg-secondary); border-radius:12px; border:1px solid var(--border); }
th, td { padding:16px; text-align:left; border-bottom:1px solid var(--border); }
th { background:var(--bg-tertiary); color:var(--text-secondary); font-weight:600; text-transform:uppercase; font-size:14px; }
tbody tr { transition: all 0.3s ease; }
tbody tr:hover { background: rgba(0, 217, 255, 0.05); border-left: 3px solid var(--accent); }

.questionnaire-section { background:var(--bg-secondary); border-radius:12px; padding:24px; margin-top:20px; display:none; border:1px solid var(--border); }
.question { background:var(--bg-tertiary); padding:20px; border-radius:8px; margin-bottom:15px; border:1px solid var(--border); }

.admin-panel { border:2px dashed rgba(0, 217, 255, 0.3); padding:18px; border-radius:12px; background:rgba(0, 217, 255, 0.03); box-shadow: inset 0 0 30px rgba(0, 217, 255, 0.05); }

.success-message { background:var(--success); color:var(--text-primary); padding:12px 20px; border-radius:8px; margin-bottom:20px; display:none; font-weight:500; box-shadow: 0 0 20px var(--accent-glow); }
.error-message { background:var(--danger); color:var(--text-primary); padding:12px 20px; border-radius:8px; margin-bottom:20px; display:none; font-weight:500; }
.warning-message { background:rgba(0, 217, 255, 0.1); color:var(--text-secondary); padding:16px 20px; border-radius:8px; margin-bottom:20px; font-weight:500; display:flex; align-items:center; gap:12px; border:1px solid rgba(0, 217, 255, 0.3); }

.notification-toast {
    position: fixed;
    top: 20px;
    right: 20px;
    background: linear-gradient(135deg, #2ecc71, #27ae60);
    color: white;
    padding: 20px 25px;
    border-radius: 12px;
    box-shadow: 0 8px 32px rgba(0, 0, 0, 0.4), 0 0 40px rgba(46, 204, 113, 0.3);
    z-index: 10000;
    min-width: 350px;
    max-width: 450px;
    animation: slideInRight 0.4s ease;
    border: 1px solid rgba(255, 255, 255, 0.2);
}

.notification-toast .toast-header {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 12px;
    font-size: 18px;
    font-weight: 600;
}

.notification-toast .toast-body {
    font-size: 14px;
    line-height: 1.5;
    opacity: 0.95;
}

.notification-toast .toast-detail {
    margin-top: 8px;
    padding: 10px;
    background: rgba(0, 0, 0, 0.2);
    border-radius: 6px;
    font-size: 13px;
}

.notification-toast .toast-detail strong {
    color: #fff;
}

.training-info-box {
    background: rgba(0, 217, 255, 0.05);
    border: 1px solid rgba(0, 217, 255, 0.2);
    border-radius: 8px;
    padding: 15px;
    margin-top: 15px;
    display: none;
}

.training-info-box h4 {
    color: var(--accent);
    font-size: 16px;
    margin-bottom: 10px;
}

.training-info-item {
    display: flex;
    justify-content: space-between;
    padding: 8px 0;
    border-bottom: 1px solid var(--border);
    font-size: 14px;
}

.training-info-item:last-child {
    border-bottom: none;
}

.training-info-item label {
    color: var(--text-secondary);
    font-weight: 500;
    margin: 0;
}

.training-info-item span {
    color: var(--text-primary);
    font-weight: 600;
}

.auto-fill-section {
    background: rgba(0, 217, 255, 0.05);
    border: 1px solid rgba(0, 217, 255, 0.3);
    border-radius: 8px;
    padding: 20px;
    margin-top: 20px;
    display: none;
}

.auto-fill-section h3 {
    color: var(--accent);
    margin-bottom: 15px;
    font-size: 1.3rem;
}

.auto-fill-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
    gap: 15px;
    margin-bottom: 20px;
}

.auto-fill-field {
    background: var(--bg-tertiary);
    padding: 15px;
    border-radius: 6px;
    border: 1px solid var(--border);
}

.auto-fill-field label {
    color: var(--text-secondary);
    font-size: 14px;
    margin-bottom: 5px;
    display: block;
}

.auto-fill-field input {
    background: transparent;
    border: none;
    color: var(--text-primary);
    font-size: 16px;
    width: 100%;
    padding: 0;
}

.redirect-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(15, 15, 35, 0.95);
    display: flex;
    justify-content: center;
    align-items: center;
    z-index: 10000;
    flex-direction: column;
    gap: 20px;
}

.redirect-spinner {
    width: 60px;
    height: 60px;
    border: 4px solid var(--border);
    border-top: 4px solid var(--accent);
    border-radius: 50%;
    animation: spin 1s linear infinite;
}

.redirect-message {
    color: var(--text-primary);
    font-size: 18px;
    text-align: center;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

@keyframes slideInRight {
    from {
        transform: translateX(400px);
        opacity: 0;
    }
    to {
        transform: translateX(0);
        opacity: 1;
    }
}

@keyframes slideOutRight {
    from {
        transform: translateX(0);
        opacity: 1;
    }
    to {
        transform: translateX(400px);
        opacity: 0;
    }
}

@media (max-width:768px) {
    .header-section { flex-direction:column; gap:15px; text-align:center; }
    table { font-size:14px; }
    th, td { padding:12px 8px; }
    .notification-toast {
        right: 10px;
        left: 10px;
        min-width: auto;
    }
    .auto-fill-grid {
        grid-template-columns: 1fr;
    }
}
</style>
</head>
<body>
<div class="container">

    <div class="header-section">
        <a href="employee_dashboard.php" class="back-btn">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="m12 19-7-7 7-7"/>
                <path d="M19 12H5"/>
            </svg>
            Back to Dashboard
        </a>
        <div class="header-info">
            <h1>Course Enrollment</h1>
            <p>Welcome, <?php echo htmlspecialchars($employeeName); ?> (<?php echo htmlspecialchars($employeeType); ?>)</p>
        </div>
        <div style="display:flex;gap:8px;align-items:center;">
            <a href="login.php?logout=1" class="btn" style="background:transparent;border:1px solid var(--border);color:var(--text-secondary);padding:10px 12px;border-radius:8px;">Logout</a>
        </div>
    </div>

    <div id="successMessage" class="success-message"></div>
    <div id="errorMessage" class="error-message"></div>

    <?php if ($employeeType === 'Admin'): ?>
    <!-- ADMIN USER VIEW -->
    <div id="panelAdmin" class="section admin-panel">
        <h2>Admin Panel</h2>
        <p style="color:var(--text-secondary); margin-bottom:12px;">Manage enrollments, mark attendance for employees, view full evaluation details, and mark completions.</p>

        <div id="adminTableContainer" class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Training Program</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th>Attendance</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="adminTableBody">
                    <?php
                    foreach ($enrollments as $enrollment) {
                        $employee_name = htmlspecialchars($enrollment['employee_name'] ?: 'User', ENT_QUOTES);
                        $course_name = htmlspecialchars($enrollment['title'] ?? 'Unknown', ENT_QUOTES);
                        $enrolled_on = htmlspecialchars($enrollment['enrolled_on'], ENT_QUOTES);
                        $completion = htmlspecialchars($enrollment['completion_status'], ENT_QUOTES);
                        $attendance_status = htmlspecialchars($enrollment['attendance_status'], ENT_QUOTES);
                        $enrollment_id = intval($enrollment['enrollment_id']);
                        $training_id = intval($enrollment['training_id']);
                        $employee_id_row = intval($enrollment['employee_id']);
                        $session_date = htmlspecialchars($enrollment['end_date'] ?? '', ENT_QUOTES);

                        echo "<tr>";
                        echo "<td>{$employee_name}</td>";
                        echo "<td>{$course_name}</td>";
                        echo "<td>{$enrolled_on}</td>";
                        echo "<td>{$completion}</td>";
                        echo "<td>{$attendance_status}</td>";
                        echo "<td>
                                <button class='btn btn-secondary btn-small' onclick='viewDetailed({$enrollment_id}, ".json_encode($enrollment['responses']).")'>View</button>
                                <button class='btn btn-primary btn-small' onclick='markAttendanceAdmin({$training_id}, \"{$session_date}\", {$employee_id_row})'>Mark Present</button>
                                <button class='btn btn-primary btn-small' onclick='markCompletedAdmin({$enrollment_id})'>Mark Completed</button>
                                <button class='btn btn-danger btn-small' onclick='removeEnrollment({$enrollment_id})'>Remove</button>
                              </td>";
                        echo "</tr>";
                    }
                    ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php else: ?>
    <!-- REGULAR EMPLOYEE VIEW -->
    <div id="panelEmployee" class="section">
        <?php if ($has_incomplete): ?>
        <div class="warning-message">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/>
                <line x1="12" y1="9" x2="12" y2="13"/>
                <line x1="12" y1="17" x2="12.01" y2="17"/>
            </svg>
            <div>
                <strong>Course In Progress!</strong><br>
                You must complete your current course (<strong><?php echo htmlspecialchars($incomplete_course_name); ?></strong>) before enrolling in another. Please wait for an Admin to mark it as completed.
            </div>
        </div>
        <?php endif; ?>

        <h2>Enroll in a Training Program</h2>
        <form id="enrollmentForm" onsubmit="event.preventDefault(); enrollStudent();">
            <div class="form-group">
                <label for="trainingSelect">Select Training Program:</label>
                <select id="trainingSelect" onchange="loadTrainingDetails()" <?php echo $has_incomplete ? 'disabled' : ''; ?>>
                    <option value="">-- Select a Training Program --</option>
                    <?php foreach ($trainings as $training): ?>
                        <option value="<?php echo $training['id']; ?>" 
                            data-title="<?php echo htmlspecialchars($training['title']); ?>"
                            data-trainer="<?php echo htmlspecialchars($training['trainer']); ?>"
                            data-room="<?php echo htmlspecialchars($training['room'] ?? 'N/A'); ?>"
                            data-date="<?php echo htmlspecialchars($training['date']); ?>"
                            <?php echo ($has_incomplete && $training['id'] == $incomplete_training_id) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($training['title']); ?> - <?php echo htmlspecialchars($training['date']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div id="trainingInfoBox" class="training-info-box">
                <h4>📋 Training Details</h4>
                <div class="training-info-item">
                    <label>Trainer:</label>
                    <span id="infoTrainer">-</span>
                </div>
                <div class="training-info-item">
                    <label>Lab Room:</label>
                    <span id="infoRoom">-</span>
                </div>
                <div class="training-info-item">
                    <label>End Date:</label>
                    <span id="infoDate">-</span>
                </div>
            </div>
            
            <div class="form-group">
                <label for="employeeId">Employee ID:</label>
                <input type="text" id="employeeId" value="<?php echo htmlspecialchars($employeeId); ?>" readonly>
            </div>
            <div class="form-group">
                <label for="studentName">Employee Name:</label>
                <input type="text" id="studentName" value="<?php echo htmlspecialchars($employeeName); ?>" readonly>
            </div>
            <div id="studentQuestionnaire" class="questionnaire-section">
                <h3>Knowledge Assessment</h3>
                <p style="color: var(--text-secondary); margin-bottom:15px;">Please answer these questions to help us assess your current knowledge level for this training program.</p>
                <div id="questionnaireQuestions"></div>
            </div>
            <button type="submit" class="btn btn-primary" <?php echo $has_incomplete ? 'disabled' : ''; ?>>
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="8.5" cy="7" r="4"></circle>
                    <line x1="20" y1="8" x2="20" y2="14"></line>
                    <line x1="23" y1="11" x2="17" y2="11"></line>
                </svg>
                Enroll in Training Program
            </button>
        </form>
    </div>

    <!-- Training Management Auto-Fill Section -->
    <div id="trainingManagementSection" class="section" style="display: none;">
        <h2>Training Management</h2>
        <p style="color: var(--text-secondary); margin-bottom: 20px;">
            Your enrollment data has been auto-filled below. You can now proceed with training management.
        </p>
        
        <form id="trainingManagementForm">
            <input type="hidden" id="currentTrainingId" name="training_id">
            
            <div class="auto-fill-grid">
                <div class="auto-fill-field">
                    <label for="trainingProgram">Training Program:</label>
                    <input type="text" id="trainingProgram" name="training_title" readonly>
                </div>
                
                <div class="auto-fill-field">
                    <label for="trainingTrainer">Trainer:</label>
                    <input type="text" id="trainingTrainer" name="trainer" readonly>
                </div>
                
                <div class="auto-fill-field">
                    <label for="trainingLocation">Location/Room:</label>
                    <input type="text" id="trainingLocation" name="location" readonly>
                </div>
                
                <div class="auto-fill-field">
                    <label for="trainingDate">Schedule Date:</label>
                    <input type="text" id="trainingDate" name="training_date" readonly>
                </div>
            </div>
            
            <div class="form-group">
                <label for="trainingDescription">Description:</label>
                <textarea id="trainingDescription" name="description" rows="3" readonly></textarea>
            </div>
            
            <div class="form-group">
                <label for="trainingProgress">Training Progress:</label>
                <select id="trainingProgress" name="progress_status">
                    <option value="not_started">Not Started</option>
                    <option value="in_progress">In Progress</option>
                    <option value="completed">Completed</option>
                </select>
            </div>
            
            <div class="form-group">
                <label for="trainingNotes">Additional Notes:</label>
                <textarea id="trainingNotes" name="notes" rows="3" placeholder="Enter any additional notes about your training..."></textarea>
            </div>
            
            <button type="button" class="btn btn-primary" onclick="submitTrainingManagement()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path>
                    <polyline points="17 21 17 13 7 13 7 21"></polyline>
                    <polyline points="7 3 7 8 15 8"></polyline>
                </svg>
                Save Training Progress & Continue to Training
            </button>
        </form>
    </div>

    <div id="panelMyEnrollments" class="section">
        <h2>My Training Enrollments</h2>
        <div class="table-responsive">
            <table>
                <thead>
                    <tr>
                        <th>Training Program</th>
                        <th>Enrollment Date</th>
                        <th>Status</th>
                        <th>Attendance</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="enrollmentTable">
                    <?php foreach ($my_enrollments as $enrollment): ?>
                    <tr id="enrollment_<?php echo $enrollment['enrollment_id']; ?>">
                        <td><?php echo htmlspecialchars($enrollment['title'] ?? 'Unknown'); ?></td>
                        <td><?php echo htmlspecialchars($enrollment['enrolled_on']); ?></td>
                        <td><span style="color:<?php echo $enrollment['completion_status'] === 'Enrolled' ? 'var(--accent)' : 'var(--success)'; ?>;"><?php echo htmlspecialchars($enrollment['completion_status']); ?></span></td>
                        <td><?php echo htmlspecialchars($enrollment['attendance_status']); ?></td>
                        <td>
                            <?php if ($enrollment['responses']): ?>
                                <button class="btn btn-secondary btn-small" onclick="viewResponses(<?php echo $enrollment['enrollment_id']; ?>)">View Assessment</button>
                            <?php endif; ?>
                            <span class="small" style="color:var(--text-secondary);font-size:13px;">To remove, request Admin</span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

</div>

<script>
const trainingsData = <?php echo json_encode($trainings); ?>;
let currentEmployeeType = "<?php echo $employeeType; ?>";
const hasIncomplete = <?php echo $has_incomplete ? 'true' : 'false'; ?>;
let sessionAddedQuestions = <?php echo json_encode($_SESSION['added_questions'] ?? []); ?>;
let currentTrainingData = null;

function showMessage(message, type='success') {
    const s = document.getElementById('successMessage');
    const e = document.getElementById('errorMessage');
    s.style.display = e.style.display = 'none';
    if (type==='success') { s.textContent = message; s.style.display = 'block'; }
    else { e.textContent = message; e.style.display = 'block'; }
    setTimeout(()=>{ s.style.display = e.style.display = 'none'; }, 5000);
}

function showEnrollmentNotification(trainingInfo) {
    const toast = document.createElement('div');
    toast.className = 'notification-toast';
    toast.innerHTML = `
        <div class="toast-header">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                <polyline points="22 4 12 14.01 9 11.01"></polyline>
            </svg>
            <span>✨ Enrollment Successful!</span>
        </div>
        <div class="toast-body">
            You have been successfully enrolled in the training program.
            <div class="toast-detail">
                <strong>Program:</strong> ${trainingInfo.program_title || 'N/A'}<br>
                <strong>Trainer:</strong> ${trainingInfo.trainer_name || 'N/A'}<br>
                <strong>Date:</strong> ${trainingInfo.schedule_date || 'TBA'}
            </div>
        </div>
    `;
    
    document.body.appendChild(toast);
    
    setTimeout(() => {
        toast.style.animation = 'slideOutRight 0.4s ease';
        setTimeout(() => toast.remove(), 400);
    }, 6000);
}

function loadTrainingDetails() {
    const select = document.getElementById('trainingSelect');
    const infoBox = document.getElementById('trainingInfoBox');
    
    if (!select.value) {
        infoBox.style.display = 'none';
        document.getElementById('studentQuestionnaire').style.display = 'none';
        return;
    }
    
    const option = select.options[select.selectedIndex];
    
    document.getElementById('infoTrainer').textContent = option.dataset.trainer || '-';
    document.getElementById('infoRoom').textContent = option.dataset.room || '-';
    document.getElementById('infoDate').textContent = option.dataset.date || '-';
    
    infoBox.style.display = 'block';
    
    showQuestionnaire();
}

function showQuestionnaire() {
    if (hasIncomplete) {
        showMessage('You must complete your current course before enrolling in another', 'error');
        return;
    }
    
    const selectedTraining = document.getElementById('trainingSelect').value;
    const section = document.getElementById('studentQuestionnaire');
    const container = document.getElementById('questionnaireQuestions');

    if (!selectedTraining) { 
        section.style.display = 'none'; 
        container.innerHTML=''; 
        return; 
    }

    fetch(window.location.href + '?ajax=get_questions&course_id=' + selectedTraining)
    .then(r => r.json())
    .then(data => {
        if (data.success && data.questions && data.questions.length > 0) {
            section.style.display = 'block';
            container.innerHTML = data.questions.map((question, index) => {
                return `<div class="question">
                    <label>${question}</label>
                    <textarea id="q${index}" rows="2" placeholder="Your answer..."></textarea>
                </div>`;
            }).join('');
        } else {
            section.style.display = 'none';
            container.innerHTML = '';
        }
    })
    .catch(err => {
        console.error('Error fetching questions:', err);
        section.style.display = 'none';
    });
}

function collectQuestionnaireResponses() {
    const selectedTraining = document.getElementById('trainingSelect').value;
    if (!selectedTraining) {
        return null;
    }
    
    const container = document.getElementById('questionnaireQuestions');
    const questions = container.querySelectorAll('.question');
    
    const responses = {};
    let totalQuestions = 0;
    
    questions.forEach((questionDiv, index) => {
        const label = questionDiv.querySelector('label');
        const input = document.getElementById(`q${index}`);
        
        if (label && input) {
            const questionText = label.textContent.trim();
            const answerText = input.value.trim();
            responses[questionText] = answerText;
            totalQuestions++;
        }
    });
    
    responses._score = 0;
    responses._correctAnswers = 0;
    responses._totalQuestions = totalQuestions;
    
    return JSON.stringify(responses);
}

// Store enrollment data for auto-filling in training management
function storeEnrollmentData(trainingInfo) {
    currentTrainingData = trainingInfo;
    
    // Store in sessionStorage for immediate use
    sessionStorage.setItem('latest_enrollment', JSON.stringify(trainingInfo));
    
    // Store in localStorage for persistence
    const enrollments = JSON.parse(localStorage.getItem('user_enrollments') || '[]');
    enrollments.push({
        ...trainingInfo,
        enrolled_at: new Date().toISOString()
    });
    localStorage.setItem('user_enrollments', JSON.stringify(enrollments));
}

// Auto-fill training management form with enrolled course details
function autoFillTrainingForm(trainingInfo) {
    currentTrainingData = trainingInfo;
    
    // Fill the training management form
    document.getElementById('trainingProgram').value = trainingInfo.program_title;
    document.getElementById('trainingTrainer').value = trainingInfo.trainer_name;
    document.getElementById('trainingLocation').value = trainingInfo.lab_room;
    document.getElementById('trainingDate').value = trainingInfo.schedule_date;
    document.getElementById('trainingDescription').value = trainingInfo.description;
    document.getElementById('currentTrainingId').value = trainingInfo.training_id;
    
    // Show the training management section
    document.getElementById('trainingManagementSection').style.display = 'block';
    
    // Scroll to the training management section
    document.getElementById('trainingManagementSection').scrollIntoView({ 
        behavior: 'smooth' 
    });
}

function enrollStudent() {
    if (hasIncomplete) {
        showMessage('You must complete your current course before enrolling in another', 'error');
        return;
    }
    
    const trainingId = document.getElementById('trainingSelect').value;
    
    if(!trainingId){ 
        showMessage('Please select a training program','error'); 
        return; 
    }
    
    const responses = collectQuestionnaireResponses();
    
    if (!responses) {
        showMessage('Please answer the assessment questions','error');
        return;
    }
    
    const submitBtn = document.querySelector('#enrollmentForm button[type="submit"]');
    if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"></circle></svg> Enrolling...';
    }
    
    const data = new URLSearchParams();
    data.append('action','enroll');
    data.append('training_id', trainingId);
    data.append('responses', responses);

    fetch(window.location.href,{
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:data.toString()
    })
    .then(r => r.text())
    .then(resp=>{
        resp = resp.trim();
        
        if(resp.startsWith('success|')){ 
            const parts = resp.split('|');
            const trainingInfo = JSON.parse(parts[1]);
            
            // Store enrollment data for auto-filling
            storeEnrollmentData(trainingInfo);
            
            showEnrollmentNotification(trainingInfo);
            showMessage('✓ Enrollment successful! Auto-filling training form...','success'); 
            
            // Auto-fill the training management form
            setTimeout(() => {
                autoFillTrainingForm(trainingInfo);
            }, 1500);
        }
        else if(resp==='already_enrolled'){ 
            showMessage('You are already enrolled in this training program','error');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line></svg> Enroll in Training Program';
            }
        }
        else if(resp.startsWith('incomplete_course|')){ 
            const courseName = resp.split('|')[1];
            showMessage('You must complete your current course (' + courseName + ') before enrolling in another','error');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line></svg> Enroll in Training Program';
            }
        }
        else{ 
            showMessage('Error enrolling. Please try again','error');
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line></svg> Enroll in Training Program';
            }
        }
    })
    .catch(err => {
        console.error('Enrollment error:', err);
        showMessage('Network error. Please try again','error');
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line></svg> Enroll in Training Program';
        }
    });
}

function submitTrainingManagement() {
    const trainingId = document.getElementById('currentTrainingId').value;
    const progressStatus = document.getElementById('trainingProgress').value;
    const notes = document.getElementById('trainingNotes').value;

    if (!trainingId) {
        showMessage('Please enroll in a training program first', 'error');
        return;
    }

    // Show redirect overlay
    showRedirectOverlay();

    const data = new URLSearchParams();
    data.append('action', 'save_training_progress');
    data.append('training_id', trainingId);
    data.append('progress_status', progressStatus);
    data.append('notes', notes);

    fetch(window.location.href, {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: data.toString()
    })
    .then(r => r.text())
    .then(resp => {
        resp = resp.trim();
        if (resp === 'success') {
            showMessage('Training progress saved! Redirecting to Training...', 'success');
            
            // The PHP will handle the redirect via session
            // If PHP redirect doesn't work, use JavaScript fallback
            setTimeout(() => {
                // Fallback redirect to training.php - FIXED URL
                window.location.href = 'training.php?training_id=' + trainingId + 
                    '&progress=' + encodeURIComponent(progressStatus) + 
                    '&notes=' + encodeURIComponent(notes) + 
                    '&auto_fill=1';
            }, 2000);
        } else {
            hideRedirectOverlay();
            showMessage('Error saving training progress', 'error');
        }
    })
    .catch(err => {
        console.error('Error saving training progress:', err);
        hideRedirectOverlay();
        showMessage('Network error saving training progress', 'error');
    });
}

function showRedirectOverlay() {
    const overlay = document.createElement('div');
    overlay.className = 'redirect-overlay';
    overlay.id = 'redirectOverlay';
    overlay.innerHTML = `
        <div class="redirect-spinner"></div>
        <div class="redirect-message">
            Saving your progress and redirecting to Training Management...
        </div>
    `;
    document.body.appendChild(overlay);
}

function hideRedirectOverlay() {
    const overlay = document.getElementById('redirectOverlay');
    if (overlay) {
        overlay.remove();
    }
}

function removeEnrollment(id) {
    if(!confirm('Are you sure you want to remove this enrollment? (Admin only)')) return;
    const data = new URLSearchParams();
    data.append('action','remove_enrollment');
    data.append('enrollment_id',id);

    fetch(window.location.href,{
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:data.toString()
    }).then(r=>r.text()).then(resp=>{
        resp = resp.trim();
        if(resp==='success'){ showMessage('Enrollment removed','success'); refreshAdminTable(); }
        else if(resp==='unauthorized'){ showMessage('Only admins can remove enrollments','error'); }
        else { showMessage('Error removing enrollment','error'); }
    }).catch(()=>showMessage('Error removing enrollment','error'));
}

function viewResponses(id) {
    const row = document.getElementById('enrollment_'+id);
    const responses = row.querySelector('td:nth-child(4)').textContent;
    alert('Assessment Score: '+responses);
}

function markAttendanceAdmin(courseId, sessionDate, employeeId) {
    if(!confirm('Mark present for employee ID '+employeeId+'?')) return;
    const data = new URLSearchParams();
    data.append('action','mark_attendance_admin');
    data.append('training_id',courseId);
    data.append('session_date',sessionDate);
    data.append('target_employee',employeeId);

    fetch(window.location.href, {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:data.toString()
    }).then(r=>r.text()).then(resp=>{
        resp = resp.trim();
        if(resp==='success'){ showMessage('Attendance marked!','success'); refreshAdminTable(); }
        else if(resp==='unauthorized'){ showMessage('You are not authorized','error'); }
        else { showMessage('Error marking attendance','error'); }
    }).catch(()=>showMessage('Error marking attendance','error'));
}

function markCompletedAdmin(enrollmentId) {
    if(!confirm('Mark this enrollment as Completed? This will allow the employee to enroll in new courses.')) return;
    const data = new URLSearchParams();
    data.append('action','mark_completed_admin');
    data.append('enrollment_id', enrollmentId);

    fetch(window.location.href, {
        method:'POST',
        headers:{'Content-Type':'application/x-www-form-urlencoded'},
        body:data.toString()
    }).then(r=>r.text()).then(resp=>{
        resp = resp.trim();
        if(resp==='success'){ 
            showMessage('✓ Marked Completed - Employee can now enroll in new courses','success'); 
            setTimeout(()=>location.reload(),1500);
        }
        else if(resp==='unauthorized'){ showMessage('Unauthorized','error'); }
        else showMessage('Error marking completed','error');
    }).catch(()=>showMessage('Error marking completed','error'));
}

function viewDetailed(enrollmentId, responsesObj) {
    let out = `Enrollment ID: ${enrollmentId}\n\n`;
    try {
        const r = (typeof responsesObj === 'object') ? responsesObj : JSON.parse(responsesObj);
        if (!r) { out += 'No evaluation data.'; alert(out); return; }
        Object.keys(r).forEach(k=>{
            if (k.startsWith('_')) return;
            out += `${k}\nAnswer: ${r[k]}\n\n`;
        });
        out += `---\nScore: ${r._score ?? 'N/A'}\nCorrect: ${r._correctAnswers ?? 'N/A'}\nTotal: ${r._totalQuestions ?? 'N/A'}`;
    } catch(e) {
        out += 'Could not parse evaluation data.';
    }
    alert(out);
}

function refreshAdminTable() {
    fetch(window.location.href + '?ajax=admin_table')
    .then(r => r.text())
    .then(html => {
        document.getElementById('adminTableBody').innerHTML = html;
    }).catch(()=>showMessage('Could not refresh admin table','error'));
}

// Auto-fill training forms on page load
document.addEventListener('DOMContentLoaded', function() {
    // Check if we have enrollment data to auto-fill
    const latestEnrollment = sessionStorage.getItem('latest_enrollment');
    const urlParams = new URLSearchParams(window.location.search);
    
    if (latestEnrollment) {
        const enrollmentData = JSON.parse(latestEnrollment);
        autoFillTrainingForm(enrollmentData);
    }
    
    if (currentEmployeeType === 'Admin') {
        // Admin-specific initialization removed
    } else {
        // Auto-load training details if a training is pre-selected (incomplete course)
        const trainingSelect = document.getElementById('trainingSelect');
        if (trainingSelect && trainingSelect.value) {
            loadTrainingDetails();
        }
    }
});

// Handle URL parameters for Skills Gap integration
document.addEventListener('DOMContentLoaded', function() {
    const params = new URLSearchParams(window.location.search);
    
    if (params.get('from_skillsgap') === '1') {
        const skill = params.get('skill');
        const currentLevel = params.get('current_level');
        const requiredLevel = params.get('required_level');
        
        if (skill) {
            const trainingSelect = document.getElementById('trainingSelect');
            
            if (trainingSelect) {
                const options = trainingSelect.options;
                let matched = false;
                
                for (let i = 0; i < options.length; i++) {
                    const optionText = options[i].text.toLowerCase();
                    const optionValue = options[i].value;
                    const skillLower = skill.toLowerCase();
                    
                    if (optionText.includes(skillLower) || skillLower.includes(optionText)) {
                        trainingSelect.value = optionValue;
                        matched = true;
                        
                        loadTrainingDetails();
                        break;
                    }
                }
                
                if (matched) {
                    const banner = document.createElement('div');
                    banner.style.cssText = `
                        position: fixed;
                        top: 20px;
                        left: 50%;
                        transform: translateX(-50%);
                        background: linear-gradient(135deg, #00d9ff, #1a1a2e);
                        color: white;
                        padding: 15px 30px;
                        border-radius: 8px;
                        box-shadow: 0 8px 24px rgba(0,0,0,0.4), 0 0 40px rgba(0, 217, 255, 0.3);
                        z-index: 10000;
                        font-weight: 600;
                        animation: slideDown 0.3s ease;
                        border: 1px solid rgba(0, 217, 255, 0.3);
                    `;
                    banner.innerHTML = `
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                                <polyline points="22 4 12 14.01 9 11.01"></polyline>
                            </svg>
                            <div>
                                <div style="font-size: 16px; margin-bottom: 4px;">🎯 Training Pre-Selected: ${skill}</div>
                                <div style="font-weight: normal; font-size: 13px; opacity: 0.9;">Target Progress: ${currentLevel} → ${requiredLevel}</div>
                            </div>
                        </div>
                    `;
                    document.body.appendChild(banner);
                    
                    setTimeout(() => {
                        banner.style.opacity = '0';
                        banner.style.transform = 'translateX(-50%) translateY(-100%)';
                        banner.style.transition = 'all 0.3s ease';
                        setTimeout(() => banner.remove(), 300);
                    }, 5000);
                } else {
                    const banner = document.createElement('div');
                    banner.style.cssText = `
                        position: fixed;
                        top: 20px;
                        left: 50%;
                        transform: translateX(-50%);
                        background: linear-gradient(135deg, rgba(0, 217, 255, 0.8), rgba(26, 26, 46, 0.9));
                        color: white;
                        padding: 15px 30px;
                        border-radius: 8px;
                        box-shadow: 0 8px 24px rgba(0,0,0,0.4);
                        z-index: 10000;
                        font-weight: 600;
                        border: 1px solid rgba(0, 217, 255, 0.3);
                    `;
                    banner.innerHTML = `
                        <div style="display: flex; align-items: center; gap: 12px;">
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="12" cy="12" r="10"></circle>
                                <line x1="12" y1="8" x2="12" y2="12"></line>
                                <line x1="12" y1="16" x2="12.01" y2="16"></line>
                            </svg>
                            <div>
                                <div style="font-size: 14px;">Please select a training for: <strong>${skill}</strong></div>
                                <div style="font-weight: normal; font-size: 12px; opacity: 0.9; margin-top: 4px;">Target: ${currentLevel} → ${requiredLevel}</div>
                            </div>
                        </div>
                    `;
                    document.body.appendChild(banner);
                    
                    setTimeout(() => {
                        banner.style.opacity = '0';
                        banner.style.transition = 'opacity 0.3s ease';
                        setTimeout(() => banner.remove(), 300);
                    }, 6000);
                }
            }
        }
    }
});

const style = document.createElement('style');
style.textContent = `
    @keyframes slideDown {
        from {
            transform: translateX(-50%) translateY(-100%);
            opacity: 0;
        }
        to {
            transform: translateX(-50%) translateY(0);
            opacity: 1;
        }
    }
`;
document.head.appendChild(style);
</script>
</body>
</html>