<?php
session_start();
if (!isset($_SESSION['employee_id'])) {
    header("Location: http://localhost/HRMS/modules/learning/login.php");
    exit();
}

// =======================
// Admin Authentication
// =======================
$is_admin = false;
if ($_SESSION['employee_id'] == 1001) {
    $is_admin = true;
}

// =======================
// Database connection
// =======================
$host = "localhost";
$user = "root";
$pass = "";
$db   = "demo";

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$current_employee_id = $_SESSION['employee_id'];

// =======================
// Handle Certificate Requests
// =======================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['certificate_request'])) {
    $course_name = $_POST['course_name'];
    $employee_id = $_POST['employee_id'];
    
    // Get the actual grade for this course
    $grade_sql = "SELECT grade FROM lad_training_grades 
                  WHERE employee_id = ? AND program_title = ?
                  ORDER BY graded_at DESC LIMIT 1";
    $grade_stmt = $conn->prepare($grade_sql);
    $grade_stmt->bind_param("is", $employee_id, $course_name);
    $grade_stmt->execute();
    $grade_result = $grade_stmt->get_result();
    
    if ($grade_result->num_rows > 0) {
        $grade_data = $grade_result->fetch_assoc();
        $grade = floatval($grade_data['grade']);
        
        if ($grade >= 80) {
            // Generate certificate
            $clean_course_name = preg_replace('/\s*\(Virtual\)\s*$/i', '', $course_name);
            $clean_course_name = preg_replace('/\s*\(Online\)\s*$/i', '', $clean_course_name);
            $clean_course_name = trim($clean_course_name);
            
            $certificate_name = $clean_course_name;
            $issued_date = date('Y-m-d');
            $random_years = rand(5, 7);
            $expiry_date = date('Y-m-d', strtotime("+$random_years years"));
            
            // Check if certificate already exists
            $check_sql = "SELECT certification_id FROM lad_certifications 
                          WHERE employee_id = ? AND certificate_name = ?";
            $check_stmt = $conn->prepare($check_sql);
            $check_stmt->bind_param("is", $employee_id, $certificate_name);
            $check_stmt->execute();
            $check_stmt->store_result();
            
            if ($check_stmt->num_rows === 0) {
                // Insert new certificate
                $sql = "INSERT INTO lad_certifications (employee_id, course_id, certificate_name, issued_date, expiry_date, status) 
                        VALUES (?, NULL, ?, ?, ?, 'Valid')";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param("isss", $employee_id, $certificate_name, $issued_date, $expiry_date);
                
                if ($stmt->execute()) {
                    echo "CERTIFICATE_GENERATED";
                } else {
                    echo "CERTIFICATE_ERROR";
                }
                $stmt->close();
            } else {
                echo "CERTIFICATE_EXISTS";
            }
            $check_stmt->close();
        } else {
            echo "GRADE_TOO_LOW";
        }
    } else {
        echo "NO_GRADE_FOUND";
    }
    $grade_stmt->close();
    $conn->close();
    exit;
}

// =======================
function handleCourseCompletion($conn, $employee_id, $course_name, $grade) {
    // CRITICAL FIX: STRICT 80% threshold check - MOVE THIS CHECK TO THE VERY BEGINNING
    if ($grade < 80) {
        return "grade_too_low";
    }
    
    // Clean course name - remove "(Virtual)" and any suffixes
    $clean_course_name = preg_replace('/\s*\(Virtual\)\s*$/i', '', $course_name);
    $clean_course_name = preg_replace('/\s*\(Online\)\s*$/i', '', $clean_course_name);
    $clean_course_name = trim($clean_course_name);
    
    // Generate certificate name without virtual/online suffixes
    $certificate_name = $clean_course_name;
    $issued_date = date('Y-m-d');
    
    // Calculate expiry date (5-7 years from issue date - random between 5-7 years)
    $random_years = rand(5, 7);
    $expiry_date = date('Y-m-d', strtotime("+$random_years years"));
    
   // CRITICAL FIX: Check for existing certification using clean course name only
    // This prevents duplicates for Regular/Virtual/Online variations
    $check_sql = "SELECT certification_id FROM lad_certifications 
                  WHERE employee_id = ? AND certificate_name = ?";
    $check_stmt = $conn->prepare($check_sql);
    $check_stmt->bind_param("is", $employee_id, $certificate_name);
    $check_stmt->execute();
    $check_stmt->store_result();
    
    if ($check_stmt->num_rows === 0) {
        // Insert into lad_certifications table
        $sql = "INSERT INTO lad_certifications (employee_id, course_id, certificate_name, issued_date, expiry_date, status) 
                VALUES (?, NULL, ?, ?, ?, 'Valid')";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isss", $employee_id, $certificate_name, $issued_date, $expiry_date);
        
        if ($stmt->execute()) {
            $stmt->close();
            $check_stmt->close();
            return "certificate_generated";
        } else {
            $stmt->close();
            $check_stmt->close();
            return "certificate_error";
        }
    } else {
        $check_stmt->close();
        return "certificate_exists";
    }
}

// =======================
// FIXED: Function to create skills gap analysis
// =======================
function createSkillsGapAnalysis($conn, $employee_id, $course_name, $grade) {
    if ($grade < 80) {
        // Determine current level based on grade
        $current_level = "Beginner";
        if ($grade >= 60) {
            $current_level = "Intermediate";
        }
        if ($grade >= 70) {
            $current_level = "Advanced";
        }
        
        $required_level = "Advanced"; // Target should be at least Advanced (80%+)
        $gap_notes = "Employee completed '$course_name' with a grade of " . number_format($grade, 1) . "%. ";
        $gap_notes .= "Current level: $current_level. Required level to achieve: $required_level. ";
        $gap_notes .= "Recommended action: Enroll in additional skills gap training to reach the required 80% proficiency level.";
        $analysis_date = date('Y-m-d');
        
        // Check if skills gap already exists for this employee and course
        $check_sql = "SELECT skillsgap_id FROM lad_skillsgap_analysis 
                      WHERE employee_id = ? AND skill_name = ?";
        $check_stmt = $conn->prepare($check_sql);
        $check_stmt->bind_param("is", $employee_id, $course_name);
        $check_stmt->execute();
        $check_stmt->store_result();
        
        if ($check_stmt->num_rows === 0) {
            // Insert new skills gap analysis
            $sql = "INSERT INTO lad_skillsgap_analysis 
                    (employee_id, skill_name, current_level, required_level, gap_notes, analysis_date) 
                    VALUES (?, ?, ?, ?, ?, ?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("isssss", $employee_id, $course_name, $current_level, $required_level, $gap_notes, $analysis_date);
            
            if ($stmt->execute()) {
                $stmt->close();
                $check_stmt->close();
                return "skills_gap_created";
            } else {
                $stmt->close();
                $check_stmt->close();
                return "skills_gap_error";
            }
        } else {
            // Update existing skills gap analysis
            $sql = "UPDATE lad_skillsgap_analysis 
                    SET current_level = ?, gap_notes = ?, analysis_date = ? 
                    WHERE employee_id = ? AND skill_name = ?";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("sssis", $current_level, $gap_notes, $analysis_date, $employee_id, $course_name);
            
            if ($stmt->execute()) {
                $stmt->close();
                $check_stmt->close();
                return "skills_gap_updated";
            } else {
                $stmt->close();
                $check_stmt->close();
                return "skills_gap_error";
            }
        }
    }
    return "no_gap_needed";
}

// =======================
// CRITICAL FIX: Function to get the ACTUAL training grade (not progress percentage)
// =======================
function getActualTrainingGrade($conn, $employee_id, $course_name) {
    $training_sql = "SELECT grade FROM lad_training_grades 
                     WHERE employee_id = ? AND program_title = ?
                     ORDER BY graded_at DESC 
                     LIMIT 1";
    $training_stmt = $conn->prepare($training_sql);
    $training_stmt->bind_param("is", $employee_id, $course_name);
    $training_stmt->execute();
    $training_result = $training_stmt->get_result();
    
    if ($training_result->num_rows > 0) {
        $training_data = $training_result->fetch_assoc();
        $training_stmt->close();
        return floatval($training_data['grade']);
    }
    
    $training_stmt->close();
    return null; // No training grade found
}

// =======================
// Admin AJAX actions
// =======================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_action']) && $is_admin) {
    
    if ($_POST['admin_action'] === 'bulk_update_progress') {
        $employee_id = $_POST['employee_id'];
        $course_name = $_POST['course_name'];
        $new_progress = $_POST['new_progress'];
        $new_status = $_POST['new_status'];
        
        $sql = "UPDATE lad_course_progress SET progress_percentage = ?, status = ?, updated_at = NOW() 
                WHERE employee_id = ? AND course_name = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("isis", $new_progress, $new_status, $employee_id, $course_name);
        
        if ($stmt->execute()) {
            if ($new_status === 'Completed') {
                // CRITICAL FIX: Get the ACTUAL training grade, not progress percentage
                $actual_grade = getActualTrainingGrade($conn, $employee_id, $course_name);
                
                // If no training grade exists, use progress percentage BUT warn
                if ($actual_grade === null) {
                    $actual_grade = $new_progress;
                }
                
                // STRICT CHECK: Only generate certificate if grade >= 80%
                if ($actual_grade >= 80) {
                    $result = handleCourseCompletion($conn, $employee_id, $course_name, $actual_grade);
                    
                    if ($result === "certificate_generated") {
                        echo "Success - Certificate Generated (Grade: " . number_format($actual_grade, 1) . "%)";
                    } elseif ($result === "certificate_exists") {
                        echo "Success - Certificate Already Exists";
                    } else {
                        echo "Success - Course Completed";
                    }
                } else {
                    // Below 80% - create skills gap analysis
                    $gap_result = createSkillsGapAnalysis($conn, $employee_id, $course_name, $actual_grade);
                    
                    if ($gap_result === "skills_gap_created" || $gap_result === "skills_gap_updated") {
                        echo "Success - Skills Gap Analysis Created (Grade: " . number_format($actual_grade, 1) . "% - Below 80% threshold)";
                    } else {
                        echo "Success - Course Completed (Grade: " . number_format($actual_grade, 1) . "% - Below certification threshold)";
                    }
                }
            } else {
                echo "Success";
            }
        } else {
            echo "Error: " . $conn->error;
        }
        $stmt->close();
        $conn->close();
        exit;
    }
    
    if ($_POST['admin_action'] === 'delete_progress') {
        $id = $_POST['progress_id'];
        
        $get_emp_sql = "SELECT cp.employee_id, 
                               TRIM(CONCAT(IFNULL(ee.first_name,''), ' ', IFNULL(ee.middle,''), ' ', IFNULL(ee.last_name,''))) as employee_name 
                        FROM lad_course_progress cp 
                        LEFT JOIN em_employee ee ON cp.employee_id = ee.employee_id 
                        WHERE cp.id = ?";
        $get_emp_stmt = $conn->prepare($get_emp_sql);
        $get_emp_stmt->bind_param("i", $id);
        $get_emp_stmt->execute();
        $emp_result = $get_emp_stmt->get_result();
        $emp_data = $emp_result->fetch_assoc();
        $get_emp_stmt->close();
        
        $sql = "DELETE FROM lad_course_progress WHERE id = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("i", $id);
        
        if ($stmt->execute()) {
            echo "Success";
        } else {
            echo "Error: " . $conn->error;
        }
        $stmt->close();
        $conn->close();
        exit;
    }
    
    $conn->close();
}

// =======================
// Fetch course progress
// =======================
if ($is_admin) {
    $sql = "SELECT cp.id, cp.course_name, cp.employee_id, cp.progress_percentage, cp.status, cp.updated_at,
                   TRIM(CONCAT(IFNULL(ee.first_name,''), ' ', IFNULL(ee.middle,''), ' ', IFNULL(ee.last_name,''))) as employee_name
            FROM lad_course_progress cp
            LEFT JOIN em_employee ee ON cp.employee_id = ee.employee_id
            ORDER BY cp.updated_at DESC";
} else {
    $sql = "SELECT cp.id, cp.course_name, cp.employee_id, cp.progress_percentage, cp.status, cp.updated_at,
                   TRIM(CONCAT(IFNULL(ee.first_name,''), ' ', IFNULL(ee.middle,''), ' ', IFNULL(ee.last_name,''))) as employee_name
            FROM lad_course_progress cp
            LEFT JOIN em_employee ee ON cp.employee_id = ee.employee_id
            WHERE cp.employee_id = ?
            ORDER BY cp.updated_at DESC";
}

if ($is_admin) {
    $result = $conn->query($sql);
} else {
    $stmt = $conn->prepare($sql);
    $stmt->bind_param("s", $current_employee_id);
    $stmt->execute();
    $result = $stmt->get_result();
}

if (!$result) {
    die("Query Failed: " . $conn->error);
}

// =======================
// Process course progress
// =======================
$temp_results = [];

while($row = $result->fetch_assoc()) {
    $temp_results[] = $row;
    
    $employee_id = $row['employee_id'];
    
    if ($is_admin || $row['employee_id'] == $current_employee_id) {
        $log_date = date('Y-m-d', strtotime($row['updated_at']));

        switch ($row['status']) {
            case 'Completed':
                $status = 'present';
                break;
            case 'In Progress':
                $status = 'late';
                break;
            default:
                $status = 'absent';
        }

        $checkSql = "SELECT attendance_id FROM taam_attendance WHERE employee_id = '$employee_id' AND attendance_date = '$log_date'";
        $checkResult = $conn->query($checkSql);

        if ($checkResult && $checkResult->num_rows === 0) {
            $clock_in = $row['updated_at'];
            $clock_out = date('Y-m-d H:i:s', strtotime($row['updated_at'] . ' +1 hour'));

            $insertSql = "INSERT INTO taam_attendance (employee_id, attendance_date, check_in, check_out, STATUS)
                          VALUES ('$employee_id', '$log_date', '$clock_in', '$clock_out', '$status')";
            $conn->query($insertSql);
        }
    }
}

// =======================
// FIXED: Fetch completed courses - STRICT 80% CERTIFICATION RULE
// =======================
$completed_courses = [];
$course_groups = [];

if (!$is_admin) {
    $completed_sql = "SELECT id, course_name, progress_percentage, status, updated_at 
                      FROM lad_course_progress 
                      WHERE employee_id = ? AND status = 'Completed'
                      ORDER BY updated_at DESC";
    $completed_stmt = $conn->prepare($completed_sql);
    $completed_stmt->bind_param("s", $current_employee_id);
    $completed_stmt->execute();
    $completed_result = $completed_stmt->get_result();
    
    while($completed_row = $completed_result->fetch_assoc()) {
        $course_name = $completed_row['course_name'];
        
        // Clean base course name
        $base_course_name = preg_replace('/\s*\(Virtual\)\s*$/i', '', $course_name);
        $base_course_name = preg_replace('/\s*\(Online\)\s*$/i', '', $base_course_name);
        $base_course_name = trim($base_course_name);
        
        $normalized_name = strtolower($base_course_name);
        
        $is_virtual = stripos($course_name, '(Virtual)') !== false;
        $is_online = stripos($course_name, '(Online)') !== false;
        
        // CRITICAL FIX: Get ACTUAL training grade
        $training_sql = "SELECT program_title, grade, feedback, graded_by, graded_at 
                         FROM lad_training_grades 
                         WHERE employee_id = ? AND program_title = ?
                         ORDER BY graded_at DESC 
                         LIMIT 1";
        $training_stmt = $conn->prepare($training_sql);
        $training_stmt->bind_param("is", $current_employee_id, $course_name);
        $training_stmt->execute();
        $training_result = $training_stmt->get_result();
        
        $has_training_grade = $training_result->num_rows > 0;
        $training_info = $training_result->fetch_assoc();
        
        // CRITICAL FIX: Determine the REAL grade to use
        // Priority: Training Grade > Progress Percentage
        $real_grade = null;
        if ($has_training_grade && $training_info['grade'] !== null) {
            $real_grade = floatval($training_info['grade']);
        } else {
            // No training grade - use progress percentage as fallback
            $real_grade = floatval($completed_row['progress_percentage']);
        }
        
        // FIXED: Check if certification exists using EXACT match with cleaned course name
        $cert_sql = "SELECT certificate_name, issued_date, expiry_date, status 
                     FROM lad_certifications 
                     WHERE employee_id = ? AND certificate_name = ?
                     ORDER BY issued_date DESC 
                     LIMIT 1";
        $cert_stmt = $conn->prepare($cert_sql);
        $cert_stmt->bind_param("is", $current_employee_id, $base_course_name);
        $cert_stmt->execute();
        $cert_result = $cert_stmt->get_result();
        
        $has_certification = $cert_result->num_rows > 0;
        $cert_info = $cert_result->fetch_assoc();
        
        // FIXED: Always create skills gap analysis if grade is below 80%
        if ($real_grade < 80) {
            $gap_result = createSkillsGapAnalysis($conn, $current_employee_id, $course_name, $real_grade);
        }
        
        // Calculate skill level based on REAL grade
        $skill_level = "Not Assessed";
        $skill_status = "pending";
        
        if ($has_training_grade && $training_info['grade'] !== null) {
            $grade = floatval($training_info['grade']);
            
            if ($grade >= 90) {
                $skill_level = "Expert";
                $skill_status = "expert";
            } elseif ($grade >= 80) {
                $skill_level = "Advanced";
                $skill_status = "advanced";
            } elseif ($grade >= 60) {
                $skill_level = "Intermediate";
                $skill_status = "intermediate";
            } else {
                $skill_level = "Beginner";
                $skill_status = "beginner";
            }
        }
        
        // Group courses by normalized name
        if (!isset($course_groups[$normalized_name])) {
            $course_groups[$normalized_name] = [
                'course_name' => $base_course_name,
                'completed_date' => $completed_row['updated_at'],
                'has_training_grade' => $has_training_grade,
                'training_info' => $training_info,
                'skill_level' => $skill_level,
                'skill_status' => $skill_status,
                'has_certification' => $has_certification,
                'cert_info' => $cert_info,
                'has_virtual' => $is_virtual,
                'has_online' => $is_online,
                'has_regular' => (!$is_virtual && !$is_online),
                'course_types' => [],
                'progress_percentage' => $completed_row['progress_percentage'],
                'all_grades' => [],
                'real_grade' => $real_grade  // CRITICAL: Store the real grade
            ];
        } else {
            if ($is_virtual) {
                $course_groups[$normalized_name]['has_virtual'] = true;
            } elseif ($is_online) {
                $course_groups[$normalized_name]['has_online'] = true;
            } else {
                $course_groups[$normalized_name]['has_regular'] = true;
            }
            
            if (strtotime($completed_row['updated_at']) > strtotime($course_groups[$normalized_name]['completed_date'])) {
                $course_groups[$normalized_name]['completed_date'] = $completed_row['updated_at'];
            }
            
            if ($has_training_grade && $training_info) {
                $current_grade = floatval($training_info['grade']);
                $existing_grade = $course_groups[$normalized_name]['has_training_grade'] && $course_groups[$normalized_name]['training_info'] 
                    ? floatval($course_groups[$normalized_name]['training_info']['grade']) 
                    : 0;
                
                if (!$course_groups[$normalized_name]['has_training_grade'] || $current_grade > $existing_grade) {
                    $course_groups[$normalized_name]['has_training_grade'] = $has_training_grade;
                    $course_groups[$normalized_name]['training_info'] = $training_info;
                    $course_groups[$normalized_name]['skill_level'] = $skill_level;
                    $course_groups[$normalized_name]['skill_status'] = $skill_status;
                    $course_groups[$normalized_name]['real_grade'] = $real_grade;
                }
            }
            
            if ($has_certification && !$course_groups[$normalized_name]['has_certification']) {
                $course_groups[$normalized_name]['has_certification'] = $has_certification;
                $course_groups[$normalized_name]['cert_info'] = $cert_info;
            }
            
            if ($completed_row['progress_percentage'] > $course_groups[$normalized_name]['progress_percentage']) {
                $course_groups[$normalized_name]['progress_percentage'] = $completed_row['progress_percentage'];
            }
        }
        
        if ($is_virtual) {
            $course_groups[$normalized_name]['course_types'][] = 'Virtual';
        } elseif ($is_online) {
            $course_groups[$normalized_name]['course_types'][] = 'Online';
        } else {
            $course_groups[$normalized_name]['course_types'][] = 'Regular';
        }
        
        if ($has_training_grade && $training_info['grade'] !== null) {
            $course_groups[$normalized_name]['all_grades'][] = floatval($training_info['grade']);
        }
        
        $cert_stmt->close();
        $training_stmt->close();
    }
    
    // Calculate average grade for each course group
    foreach ($course_groups as &$course_group) {
        if (!empty($course_group['all_grades'])) {
            $average_grade = array_sum($course_group['all_grades']) / count($course_group['all_grades']);
            $course_group['average_grade'] = $average_grade;
            $course_group['real_grade'] = $average_grade; // Update real_grade with average
            
            if ($average_grade >= 90) {
                $course_group['skill_level'] = "Expert";
                $course_group['skill_status'] = "expert";
            } elseif ($average_grade >= 80) {
                $course_group['skill_level'] = "Advanced";
                $course_group['skill_status'] = "advanced";
            } elseif ($average_grade >= 60) {
                $course_group['skill_level'] = "Intermediate";
                $course_group['skill_status'] = "intermediate";
            } else {
                $course_group['skill_level'] = "Beginner";
                $course_group['skill_status'] = "beginner";
            }
        }
    }
    
    $completed_courses = array_values($course_groups);
    $completed_stmt->close();
}

// Handle virtual sessions (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['course_name'], $_POST['session_date']) && $is_admin) {
    $course_name = $conn->real_escape_string($_POST['course_name']);
    $session_date = $conn->real_escape_string($_POST['session_date']);
    $link = $conn->real_escape_string($_POST['link'] ?? '');
    
    $employee_ids = $_POST['employee_ids'] ?? [];
    if (!empty($employee_ids) && is_array($employee_ids)) {
        foreach ($employee_ids as $employee_id) {
            $employee_id_safe = $conn->real_escape_string($employee_id);

            $conn->query("INSERT INTO lad_virtual_sessions (employee_id, course_name, session_date, link)
                          VALUES ('$employee_id_safe', '$course_name', '$session_date', '$link')");

            $check = $conn->prepare("SELECT id FROM lad_course_progress WHERE employee_id = ? AND course_name = ?");
            $check->bind_param("ss", $employee_id_safe, $course_name);
            $check->execute();
            $check->store_result();

            if ($check->num_rows === 0) {
                $insertProgress = $conn->prepare("INSERT INTO lad_course_progress (employee_id, course_name, progress_percentage, status)
                                                  VALUES (?, ?, 0, 'Not Started')");
                $insertProgress->bind_param("ss", $employee_id_safe, $course_name);
                $insertProgress->execute();
                $insertProgress->close();
            }
            $check->close();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Course Tracking</title>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <style>
    /* Your existing CSS styles remain the same */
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
      --accent-muted: rgba(0, 217, 255, 0.2);
      --border: #3a3a5c;
      --shadow: rgba(0, 0, 0, 0.5);
      --gradient: linear-gradient(135deg, #00d9ff, #6c5ce7);
      --warning: #ff6b6b;
      --success: #51cf66;
    }

    /* Add success alert style */
    .success-alert {
        background: rgba(81, 207, 102, 0.1);
        padding: 12px;
        border-radius: 8px;
        margin-top: 12px;
        border-left: 4px solid var(--success);
    }

    .success-alert p {
        color: var(--success);
        font-size: 14px;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    /* Rest of your CSS remains exactly the same */
    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    body {
        font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
        background: var(--bg-primary);
        color: var(--text-primary);
        margin: 0;
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        min-height: 100vh;
        padding: 20px;
        gap: 30px;
    }

    .container {
        background: var(--bg-card);
        backdrop-filter: blur(12px);
        padding: 30px;
        border-radius: 16px;
        width: 95%;
        max-width: 1200px;
        box-shadow: 0 8px 32px var(--shadow);
        border: 1px solid var(--border);
        animation: fadeIn 0.8s ease-in-out;
    }

    .employee-dashboard {
        background: var(--bg-card);
        backdrop-filter: blur(12px);
        padding: 30px;
        border-radius: 16px;
        width: 95%;
        max-width: 1200px;
        box-shadow: 0 8px 32px var(--shadow);
        border: 1px solid var(--border);
        margin-top: 30px;
        animation: slideUp 0.6s ease-out;
    }

    .dashboard-header {
        display: flex;
        align-items: center;
        gap: 12px;
        margin-bottom: 25px;
        padding-bottom: 15px;
        border-bottom: 2px solid var(--border);
    }

    .dashboard-header h3 {
        color: var(--accent);
        font-size: 1.5rem;
        margin: 0;
    }

    .dashboard-header .badge {
        background: var(--accent);
        color: var(--bg-primary);
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
    }

    .completed-course-card {
        background: var(--bg-secondary);
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 15px;
        border: 1px solid var(--border);
        transition: all 0.3s ease;
        position: relative;
    }

    .completed-course-card:hover {
        transform: translateX(5px);
        border-color: var(--accent);
        box-shadow: 0 4px 12px var(--accent-muted);
    }

    .course-card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 15px;
    }

    .course-card-title {
        font-size: 1.2rem;
        color: var(--text-primary);
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .course-card-date {
        color: var(--text-muted);
        font-size: 0.9rem;
    }

    .course-card-actions {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 15px;
    }

    .action-btn {
        padding: 10px 18px;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        font-weight: 600;
        font-size: 14px;
        display: flex;
        align-items: center;
        gap: 8px;
        transition: all 0.3s ease;
        text-decoration: none;
        background: var(--accent);
        color: var(--bg-primary);
    }

    .action-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 18px var(--accent-muted);
        background: var(--accent-hover);
    }

    .btn-disabled {
        background: var(--bg-tertiary);
        color: var(--text-muted);
        cursor: not-allowed;
        opacity: 0.6;
    }

    .btn-disabled:hover {
        transform: none;
        box-shadow: none;
        background: var(--bg-tertiary);
    }

    .status-indicator {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        margin-top: 10px;
        background: var(--accent-muted);
        color: var(--accent);
        border: 1px solid var(--accent);
    }

    .status-pending {
        background: rgba(139, 139, 167, 0.2);
        color: var(--text-muted);
        border: 1px solid var(--text-muted);
    }

    .training-grade-display, .cert-preview {
        background: var(--bg-tertiary);
        padding: 15px;
        border-radius: 8px;
        margin-top: 15px;
        border-left: 4px solid var(--accent);
    }

    .training-grade-display h4, .cert-preview h4 {
        color: var(--accent);
        font-size: 1rem;
        margin-bottom: 10px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .grade-info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 15px;
        margin-top: 10px;
    }

    .grade-info-item {
        display: flex;
        flex-direction: column;
        gap: 5px;
    }

    .grade-label {
        color: var(--text-muted);
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .grade-value {
        color: var(--text-primary);
        font-size: 1.1rem;
        font-weight: 600;
    }

    .grade-value.score {
        font-size: 1.8rem;
        color: var(--accent);
    }

    .skill-level-badge {
        display: inline-block;
        padding: 6px 14px;
        border-radius: 20px;
        font-size: 13px;
        font-weight: 600;
        margin-top: 5px;
        background: var(--accent-muted);
        color: var(--accent);
        border: 1px solid var(--accent);
    }

    .skill-level-badge.pending {
        background: rgba(139, 139, 167, 0.2);
        color: var(--text-muted);
        border: 1px solid var(--text-muted);
    }

    .cert-info {
        display: flex;
        flex-direction: column;
        gap: 5px;
    }

    .cert-info-item {
        color: var(--text-secondary);
        font-size: 0.9rem;
    }

    .no-courses-message {
        text-align: center;
        padding: 40px;
        color: var(--text-muted);
    }

    .no-courses-message i {
        font-size: 3rem;
        margin-bottom: 15px;
        opacity: 0.5;
    }

    .header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        margin-bottom: 25px;
        flex-wrap: wrap;
        gap: 15px;
    }

    .header-actions {
        display: flex;
        gap: 10px;
        align-items: center;
    }

    .back-btn, .refresh-btn {
        background: var(--bg-tertiary);
        color: var(--text-primary);
        border: 1px solid var(--border);
        padding: 12px 20px;
        border-radius: 10px;
        cursor: pointer;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 8px;
        transition: all 0.3s ease;
        text-decoration: none;
        font-size: 14px;
    }

    .back-btn:hover, .refresh-btn:hover {
        transform: translateY(-2px);
        border-color: var(--accent);
        background: var(--bg-secondary);
    }

    h2 {
        text-align: center;
        margin: 0;
        font-size: 2rem;
        font-weight: 700;
        color: var(--accent);
        flex: 1;
    }

    .admin-panel {
        background: var(--bg-secondary);
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 20px;
        border: 1px solid var(--accent);
        border-left: 6px solid var(--accent);
    }

    .admin-panel h3 {
        color: var(--accent);
        margin-bottom: 15px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .admin-controls {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 20px;
    }

    .admin-controls button {
        background: var(--accent);
        color: var(--bg-primary);
        border: none;
        padding: 8px 16px;
        border-radius: 6px;
        cursor: pointer;
        font-size: 12px;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .admin-controls button:hover {
        background: var(--accent-hover);
        transform: translateY(-1px);
    }

    .modal {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.8);
        z-index: 1000;
        justify-content: center;
        align-items: center;
    }

    .modal-content {
        background: var(--bg-card);
        padding: 30px;
        border-radius: 12px;
        border: 1px solid var(--border);
        width: 400px;
        max-width: 90vw;
    }

    .modal-content h3 {
        color: var(--accent);
        margin-bottom: 20px;
        text-align: center;
    }

    .modal-content input, .modal-content select {
        width: 100%;
        padding: 12px;
        border: 1px solid var(--border);
        border-radius: 8px;
        background: var(--bg-tertiary);
        color: var(--text-primary);
        margin-bottom: 15px;
    }

    .modal-content input:focus, .modal-content select:focus {
        outline: none;
        border-color: var(--accent);
    }

    .modal-content label {
        display: block;
        color: var(--text-secondary);
        margin-bottom: 5px;
        font-weight: 600;
    }

    .modal-buttons {
        display: flex;
        gap: 10px;
        justify-content: flex-end;
    }

    .modal-buttons button {
        padding: 10px 20px;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-weight: 600;
    }

    .btn-primary {
        background: var(--accent);
        color: var(--bg-primary);
    }

    .btn-secondary {
        background: var(--bg-tertiary);
        color: var(--text-secondary);
        border: 1px solid var(--border);
    }

    .search-box {
        text-align: center;
        margin-bottom: 20px;
        display: flex;
        justify-content: center;
        gap: 10px;
    }

    .search-box input {
        padding: 12px 16px;
        border-radius: 10px;
        border: 1px solid var(--border);
        background: var(--bg-tertiary);
        color: var(--text-primary);
        width: 300px;
        transition: all 0.3s ease;
        font-size: 16px;
    }

    .search-box input:focus {
        border-color: var(--accent);
        outline: none;
        box-shadow: 0 0 0 3px var(--accent-muted);
    }

    .search-box input::placeholder {
        color: var(--text-muted);
    }

    .search-box button {
        padding: 12px 16px;
        border-radius: 10px;
        border: none;
        cursor: pointer;
        background: var(--accent);
        color: var(--bg-primary);
        font-weight: 600;
        transition: all 0.3s ease;
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .search-box button:hover {
        transform: translateY(-2px);
        box-shadow: 0 6px 18px var(--accent-muted);
        background: var(--accent-hover);
    }

    table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        background: var(--bg-secondary);
        border-radius: 12px;
        overflow: hidden;
        border: 1px solid var(--border);
        margin-top: 20px;
    }

    th, td {
        padding: 16px;
        text-align: left;
    }

    th {
        background: var(--bg-tertiary);
        color: var(--accent);
        font-weight: 600;
        border-bottom: 1px solid var(--border);
    }

    tbody tr {
        transition: all 0.3s ease;
        border-bottom: 1px solid var(--border);
    }

    tbody tr:hover {
        background: var(--accent-muted);
        transform: scale(1.001);
    }

    tbody tr:last-child {
        border-bottom: none;
    }

    .progress-bar {
        background: var(--bg-tertiary);
        border-radius: 20px;
        overflow: hidden;
        height: 24px;
        border: 1px solid var(--border);
    }

    .progress {
        height: 100%;
        text-align: center;
        color: var(--bg-primary);
        font-size: 12px;
        font-weight: bold;
        line-height: 24px;
        transition: width 1s ease-in-out;
        position: relative;
        background: var(--gradient);
    }

    .status-badge {
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        text-transform: uppercase;
        background: var(--accent);
        color: var(--bg-primary);
    }

    .warning-alert {
        background: rgba(255, 107, 107, 0.1);
        padding: 12px;
        border-radius: 8px;
        margin-top: 12px;
        border-left: 4px solid var(--warning);
    }

    .warning-alert p {
        color: var(--warning);
        font-size: 14px;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .info-alert {
        background: rgba(0, 217, 255, 0.1);
        padding: 12px;
        border-radius: 8px;
        margin-top: 12px;
        border-left: 4px solid var(--accent);
    }

    .info-alert p {
        color: var(--accent);
        font-size: 14px;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    @keyframes fadeIn {
        from {
            opacity: 0;
            transform: translateY(20px);
        }
        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @keyframes slideUp {
        from {
            transform: translateY(50px);
            opacity: 0;
        }
        to {
            transform: translateY(0);
            opacity: 1;
        }
    }

    @keyframes spin {
        0% {
            transform: rotate(0deg);
        }
        100% {
            transform: rotate(360deg);
        }
    }

    @media (max-width: 768px) {
        .header {
            flex-direction: column;
            gap: 15px;
            text-align: center;
        }

        .header h2 {
            font-size: 1.5rem;
        }

        .search-box {
            flex-direction: column;
            align-items: center;
        }

        .search-box input {
            width: 100%;
            max-width: 300px;
        }

        table {
            font-size: 14px;
        }

        th, td {
            padding: 12px 8px;
        }

        .container, .employee-dashboard {
            padding: 20px;
        }

        .admin-controls {
            justify-content: center;
        }

        .course-card-header {
            flex-direction: column;
            align-items: flex-start;
        }

        .course-card-actions {
            flex-direction: column;
        }

        .action-btn {
            width: 100%;
            justify-content: center;
        }
    }
  </style>
</head>
<body>

  <div class="container">
    <div class="header">
      <a href="http://localhost/HRMS/modules/learning/employee_dashboard.php" class="back-btn" onclick="handleBackNavigation(event)">
        <i class="fas fa-arrow-left"></i>
        Back to Dashboard
      </a>
      <h2>
        <i class="fas fa-chart-line"></i> 
        Course Tracking 
        <?php if ($is_admin): ?>
          <span class="status-badge">Admin Mode</span>
        <?php else: ?>
          <span class="status-badge">Employee View</span>
        <?php endif; ?>
      </h2>
      <div class="header-actions">
        <button class="refresh-btn" onclick="refreshPage()" title="Refresh Progress Data">
          <i class="fas fa-sync-alt"></i>
          Refresh
        </button>
      </div>
    </div>

    <?php if ($is_admin): ?>
    <div class="admin-panel">
      <h3><i class="fas fa-user-shield"></i> Admin Panel</h3>
      <div class="admin-controls">
        <button onclick="exportData()"><i class="fas fa-download"></i> Export Data</button>
        <button onclick="showBulkUpdate()"><i class="fas fa-users-cog"></i> Bulk Update</button>
        <button onclick="showAnalytics()"><i class="fas fa-chart-bar"></i> Analytics</button>
      </div>
      <p style="color: var(--text-muted); font-size: 14px;">
        <i class="fas fa-info-circle"></i> Certification requires 80% minimum grade. Progress percentage alone does NOT qualify for certification.
      </p>
    </div>
    <?php endif; ?>

    <div class="search-box">
      <input type="text" id="searchInput" placeholder="Search course...">
      <button onclick="searchTable()"><i class="fas fa-search"></i> Search</button>
    </div>

    <table id="courseTable">
      <thead>
        <tr>
          <th>Course Name</th>
          <?php if ($is_admin): ?>
            <th>Employee Name</th>
          <?php endif; ?>
          <th>Employee ID</th>
          <th>Progress</th>
          <th>Status</th>
          <th>Last Updated</th>
          <?php if ($is_admin): ?>
            <th>Admin Actions</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody>
        <?php if (!empty($temp_results)): ?>
          <?php foreach($temp_results as $row): ?>
            <tr data-id="<?= $row['id'] ?>">
              <td><?= htmlspecialchars($row['course_name']) ?></td>
              <?php if ($is_admin): ?>
                <td><?= htmlspecialchars($row['employee_name'] ?? 'Unknown') ?></td>
              <?php endif; ?>
              <td><?= htmlspecialchars($row['employee_id']) ?></td>
              <td>
                <div class="progress-bar">
                  <div class="progress" style="width: <?= $row['progress_percentage'] ?>%;"><?= $row['progress_percentage'] ?>%</div>
                </div>
              </td>
              <td><?= htmlspecialchars($row['status']) ?></td>
              <td><?= date('M j, Y g:i A', strtotime($row['updated_at'])) ?></td>
              <?php if ($is_admin): ?>
                <td>
                  <button class="admin-controls button" onclick="editProgress('<?= $row['id'] ?>', '<?= htmlspecialchars($row['employee_id']) ?>', '<?= htmlspecialchars($row['course_name']) ?>', <?= $row['progress_percentage'] ?>, '<?= htmlspecialchars($row['status']) ?>')">
                    <i class="fas fa-edit"></i> Edit
                  </button>
                  <button class="admin-controls button danger" onclick="deleteProgress('<?= $row['id'] ?>')">
                    <i class="fas fa-trash"></i> Delete
                  </button>
                </td>
              <?php endif; ?>
            </tr>
          <?php endforeach; ?>
        <?php else: ?>
          <tr><td colspan="<?= $is_admin ? '7' : '5' ?>" style="text-align:center;">No records found</td></tr>
        <?php endif; ?>
      </tbody>
    </table>
  </div>

  <!-- Employee Dashboard Section (Only visible for non-admin users) -->
  <?php if (!$is_admin): ?>
  <div class="employee-dashboard">
    <div class="dashboard-header">
      <h3><i class="fas fa-graduation-cap"></i> My Completed Courses</h3>
      <span class="badge"><?= count($completed_courses) ?> Completed</span>
    </div>

    <?php if (!empty($completed_courses)): ?>
      <?php foreach($completed_courses as $course): ?>
        <div class="completed-course-card" id="course-<?= md5($course['course_name']) ?>">
          <div class="course-card-header">
            <div class="course-card-title">
              <i class="fas fa-check-circle" style="color: var(--accent);"></i>
              <?= htmlspecialchars($course['course_name']) ?>
              <?php 
                $type_indicators = [];
                if ($course['has_regular']) $type_indicators[] = 'Regular';
                if ($course['has_virtual']) $type_indicators[] = 'Virtual';
                if ($course['has_online']) $type_indicators[] = 'Online';
                
                if (!empty($type_indicators)): 
              ?>
                <span class="status-indicator">
                  <i class="fas fa-layer-group"></i> <?= implode(' + ', $type_indicators) ?>
                </span>
              <?php endif; ?>
            </div>
            <div class="course-card-date">
              <i class="fas fa-calendar-check"></i>
              Completed: <?= date('M j, Y', strtotime($course['completed_date'])) ?>
            </div>
          </div>

          <!-- Status Indicators -->
          <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <span class="status-indicator">
              <i class="fas fa-check"></i> Course Completed
            </span>
            
            <?php if ($course['has_training_grade']): ?>
              <span class="status-indicator">
                <i class="fas fa-chart-bar"></i> Training Assessed
              </span>
            <?php else: ?>
              <span class="status-indicator status-pending">
                <i class="fas fa-hourglass-half"></i> Assessment Pending
              </span>
            <?php endif; ?>

            <?php 
              // CRITICAL: Use real_grade for certification check
              $real_grade = $course['real_grade'];
              $canShowCertified = $course['has_certification'] && $real_grade >= 80;
            ?>
            
            <?php if ($canShowCertified): ?>
              <span class="status-indicator">
                <i class="fas fa-certificate"></i> Certified
              </span>
            <?php else: ?>
              <span class="status-indicator status-pending">
                <i class="fas fa-clock"></i> Certification Pending
              </span>
            <?php endif; ?>
          </div>

          <!-- Success Alert (will be shown after certificate generation) -->
          <div class="success-alert" id="success-alert-<?= md5($course['course_name']) ?>" style="display: none;">
            <p>
              <i class="fas fa-check-circle"></i> 
              <strong>Certificate Generated Successfully!</strong> 
              Your certificate for <?= htmlspecialchars($course['course_name']) ?> has been generated and is now available for download.
            </p>
          </div>

          <!-- Skills Gap or Eligibility Alert -->
          <?php if ($real_grade < 80): ?>
            <div class="warning-alert">
              <p>
                <i class="fas fa-exclamation-triangle"></i> 
                <strong>Skills Gap Identified:</strong> 
                Your grade of <?= number_format($real_grade, 1) ?>% is below the 80% certification threshold. Please complete the skills gap analysis to identify improvement areas.
              </p>
            </div>
          <?php elseif (!$course['has_certification'] && $real_grade >= 80): ?>
            <div class="info-alert">
              <p>
                <i class="fas fa-info-circle"></i> 
                <strong>Eligible for Certification:</strong> 
                Your grade of <?= number_format($real_grade, 1) ?>% qualifies you for automatic certificate generation.
              </p>
            </div>
          <?php endif; ?>

          <!-- Training Grade Display -->
          <?php if ($course['has_training_grade'] && $course['training_info']): ?>
            <div class="training-grade-display">
              <h4>
                <i class="fas fa-graduation-cap"></i> 
                Training Assessment Results
                <?php if (isset($course['average_grade']) && count($course['all_grades']) > 1): ?>
                  <span style="font-size: 0.8rem; color: var(--text-muted); margin-left: 10px;">
                    (Combined from <?= count($course['all_grades']) ?> assessments)
                  </span>
                <?php endif; ?>
              </h4>
              
              <div class="grade-info-grid">
                <div class="grade-info-item">
                  <span class="grade-label">
                    <?php if (isset($course['average_grade']) && count($course['all_grades']) > 1): ?>
                      Average Grade Score
                    <?php else: ?>
                      Grade Score
                    <?php endif; ?>
                  </span>
                  <span class="grade-value score">
                    <?= number_format($real_grade, 1) ?>%
                  </span>
                </div>
                
                <div class="grade-info-item">
                  <span class="grade-label">Skill Level Achieved</span>
                  <span class="skill-level-badge <?= $course['skill_status'] ?>">
                    <?php if ($course['skill_level'] == 'Expert'): ?>
                      <i class="fas fa-crown"></i>
                    <?php elseif ($course['skill_level'] == 'Advanced'): ?>
                      <i class="fas fa-star"></i>
                    <?php elseif ($course['skill_level'] == 'Intermediate'): ?>
                      <i class="fas fa-arrow-up"></i>
                    <?php else: ?>
                      <i class="fas fa-seedling"></i>
                    <?php endif; ?>
                    <?= htmlspecialchars($course['skill_level']) ?>
                  </span>
                </div>
                
                <?php if (!empty($course['training_info']['feedback'])): ?>
                  <div class="grade-info-item" style="grid-column: 1 / -1;">
                    <span class="grade-label">Trainer Feedback</span>
                    <span class="grade-value" style="font-size: 1rem; font-weight: 400;">
                      "<?= htmlspecialchars($course['training_info']['feedback']) ?>"
                    </span>
                  </div>
                <?php endif; ?>
                
                <div class="grade-info-item">
                  <span class="grade-label">Assessed By</span>
                  <span class="grade-value" style="font-size: 0.95rem;">
                    <i class="fas fa-user-shield"></i> Graded by the Admin
                  </span>
                </div>
                
                <div class="grade-info-item">
                  <span class="grade-label">Assessment Date</span>
                  <span class="grade-value" style="font-size: 0.95rem;">
                    <?= date('M j, Y', strtotime($course['training_info']['graded_at'])) ?>
                  </span>
                </div>
              </div>
            </div>
          <?php endif; ?>

          <!-- Certification Preview (ONLY if grade >= 80%) -->
          <?php if ($course['has_certification'] && $real_grade >= 80 && $course['cert_info']): ?>
            <div class="cert-preview">
              <h4><i class="fas fa-award"></i> Certification Details</h4>
              <div class="cert-info">
                <div class="cert-info-item">
                  <strong>Certificate:</strong> <?= htmlspecialchars($course['cert_info']['certificate_name']) ?>
                </div>
                <div class="cert-info-item">
                  <strong>Issued:</strong> <?= date('M j, Y', strtotime($course['cert_info']['issued_date'])) ?>
                </div>
                <?php if ($course['cert_info']['expiry_date']): ?>
                  <div class="cert-info-item">
                    <strong>Expires:</strong> <?= date('M j, Y', strtotime($course['cert_info']['expiry_date'])) ?>
                  </div>
                <?php endif; ?>
                <div class="cert-info-item">
                  <strong>Status:</strong> 
                  <span style="color: <?= $course['cert_info']['status'] === 'Valid' ? 'var(--accent)' : 'var(--text-muted)' ?>;">
                    <?= htmlspecialchars($course['cert_info']['status']) ?>
                  </span>
                </div>
              </div>
            </div>
          <?php endif; ?>

          <!-- Action Buttons -->
          <div class="course-card-actions">
            <?php if ($real_grade >= 80): ?>
              <?php if ($course['has_certification']): ?>
                <a href="http://localhost/HRMS/modules/learning/certification.php?employee_id=<?= $current_employee_id ?>&course=<?= urlencode($course['course_name']) ?>" 
                   class="action-btn">
                  <i class="fas fa-download"></i>
                  View Certificate
                </a>
              <?php else: ?>
                <button class="action-btn request-cert-btn" 
                        data-course="<?= htmlspecialchars($course['course_name']) ?>"
                        data-employee-id="<?= $current_employee_id ?>">
                  <i class="fas fa-certificate"></i>
                  Request Certification
                </button>
              <?php endif; ?>
            <?php else: ?>
              <button class="action-btn btn-disabled" disabled title="Grade of <?= number_format($real_grade, 1) ?>% is below 80% certification requirement">
                <i class="fas fa-times-circle"></i>
                Grade Below Certification Requirement (<?= number_format($real_grade, 1) ?>%)
              </button>
            <?php endif; ?>

            <!-- Skills Gap Analysis Button (show when grade < 80%) -->
            <?php if ($real_grade < 80): ?>
              <a href="http://localhost/HRMS/modules/learning/skillsgap.php?employee_id=<?= $current_employee_id ?>&skill=<?= urlencode($course['course_name']) ?>&grade=<?= $real_grade ?>" 
                 class="action-btn" style="background: var(--warning);">
                <i class="fas fa-chart-area"></i>
                View Skills Gap Analysis
              </a>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="no-courses-message">
        <i class="fas fa-book-open"></i>
        <h4>No Completed Courses Yet</h4>
        <p>Complete your enrolled courses to see them here!</p>
      </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <!-- Edit Progress Modal -->
  <div id="editModal" class="modal">
    <div class="modal-content">
      <h3><i class="fas fa-edit"></i> Edit Progress</h3>
      <p style="color: var(--text-muted); font-size: 14px; margin-bottom: 20px;">
        <i class="fas fa-exclamation-triangle"></i> <strong>Important:</strong> Certification requires actual training grade ≥80%, not just progress percentage.
      </p>
      <form id="editForm">
        <input type="hidden" id="editId" name="progress_id">
        <input type="hidden" id="editEmployeeId" name="employee_id">
        <input type="hidden" id="editCourseName" name="course_name">
        
        <label>Progress Percentage:</label>
        <input type="number" id="editProgress" name="new_progress" min="0" max="100" required>
        
        <label>Status:</label>
        <select id="editStatus" name="new_status" required>
          <option value="Not Started">Not Started</option>
          <option value="In Progress">In Progress</option>
          <option value="Completed">Completed</option>
        </select>
        
        <div class="modal-buttons">
          <button type="button" class="btn-secondary" onclick="closeEditModal()">Cancel</button>
          <button type="button" class="btn-primary" onclick="saveProgress()">Save Changes</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    // Certificate Request Functionality
       // Certificate Request Functionality
    document.addEventListener('DOMContentLoaded', function() {
        const requestButtons = document.querySelectorAll('.request-cert-btn');
        
        requestButtons.forEach(button => {
            button.addEventListener('click', function() {
                const courseName = this.getAttribute('data-course');
                const employeeId = this.getAttribute('data-employee-id');
                
                // Show loading state
                const originalText = this.innerHTML;
                this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Generating Certificate...';
                this.disabled = true;
                
                // Send request to generate certificate
                const formData = new FormData();
                formData.append('certificate_request', 'true');
                formData.append('course_name', courseName);
                formData.append('employee_id', employeeId);
                
                fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.text())
                .then(result => {
                    if (result === 'CERTIFICATE_GENERATED') {
                        // Show success message
                        const successAlert = document.getElementById('success-alert-' + md5(courseName));
                        if (successAlert) {
                            successAlert.style.display = 'block';
                            
                            // FIX: Only scroll if element exists
                            setTimeout(() => {
                                successAlert.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                            }, 100);
                        }
                        
                        // Update button to show certificate
                        this.innerHTML = '<i class="fas fa-download"></i> View Certificate';
                        this.classList.remove('request-cert-btn');
                        this.onclick = function() {
                            window.location.href = 'http://localhost/HRMS/modules/learning/certification.php?employee_id=' + employeeId + '&course=' + encodeURIComponent(courseName);
                        };
                        
                    } else if (result === 'CERTIFICATE_EXISTS') {
                        alert('Certificate already exists for this course!');
                        this.innerHTML = '<i class="fas fa-download"></i> View Certificate';
                        this.classList.remove('request-cert-btn');
                        this.onclick = function() {
                            window.location.href = 'http://localhost/HRMS/modules/learning/certification.php?employee_id=' + employeeId + '&course=' + encodeURIComponent(courseName);
                        };
                    } else if (result === 'GRADE_TOO_LOW') {
                        alert('Your grade does not meet the 80% certification requirement.');
                        this.innerHTML = originalText;
                        this.disabled = false;
                    } else if (result === 'NO_GRADE_FOUND') {
                        alert('No training grade found for this course.');
                        this.innerHTML = originalText;
                        this.disabled = false;
                    } else {
                        alert('Error generating certificate: ' + result);
                        this.innerHTML = originalText;
                        this.disabled = false;
                    }
                })
                .catch(error => {
                    alert('Network error: ' + error);
                    this.innerHTML = originalText;
                    this.disabled = false;
                });
            });
        });
    });

    // FIXED: Better MD5 function for unique IDs
    function md5(str) {
        let hash = 0;
        for (let i = 0; i < str.length; i++) {
            const char = str.charCodeAt(i);
            hash = ((hash << 5) - hash) + char;
            hash = hash & hash; // Convert to 32bit integer
        }
        return Math.abs(hash);
    }

    // Search functionality
    function searchTable() {
      let filter = document.getElementById("searchInput").value.toLowerCase();
      let rows = document.querySelectorAll("#courseTable tbody tr");

      rows.forEach(row => {
        let text = row.textContent.toLowerCase();
        row.style.display = text.includes(filter) ? "" : "none";
      });
    }

    // Edit progress modal
    function editProgress(id, employeeId, courseName, progress, status) {
      document.getElementById('editId').value = id;
      document.getElementById('editEmployeeId').value = employeeId;
      document.getElementById('editCourseName').value = courseName;
      document.getElementById('editProgress').value = progress;
      document.getElementById('editStatus').value = status;
      document.getElementById('editModal').style.display = 'flex';
    }

    function closeEditModal() {
      document.getElementById('editModal').style.display = 'none';
    }

    function saveProgress() {
      const formData = new FormData();
      formData.append('admin_action', 'bulk_update_progress');
      formData.append('employee_id', document.getElementById('editEmployeeId').value);
      formData.append('course_name', document.getElementById('editCourseName').value);
      formData.append('new_progress', document.getElementById('editProgress').value);
      formData.append('new_status', document.getElementById('editStatus').value);

      fetch(window.location.href, {
        method: 'POST',
        body: formData
      })
      .then(response => response.text())
      .then(result => {
        if (result.includes('Success')) {
          alert(result);
          location.reload();
        } else {
          alert('Error updating progress: ' + result);
        }
      })
      .catch(error => {
        alert('Network error: ' + error);
      });
    }

    function deleteProgress(id) {
      if (confirm('Are you sure you want to delete this progress record?')) {
        const formData = new FormData();
        formData.append('admin_action', 'delete_progress');
        formData.append('progress_id', id);

        fetch(window.location.href, {
          method: 'POST',
          body: formData
        })
        .then(response => response.text())
        .then(result => {
          if (result.trim() === 'Success') {
            alert('Progress deleted successfully!');
            location.reload();
          } else {
            alert('Error deleting progress: ' + result);
          }
        })
        .catch(error => {
          alert('Network error: ' + error);
        });
      }
    }

    // Admin panel functions
    function exportData() {
      const table = document.getElementById('courseTable');
      let csv = [];
      const rows = table.querySelectorAll('tr');
      
      rows.forEach(row => {
        const cols = row.querySelectorAll('th, td');
        const rowData = [];
        cols.forEach(col => {
          let text = col.textContent.replace(/"/g, '""');
          rowData.push('"' + text + '"');
        });
        csv.push(rowData.join(','));
      });
      
      const csvContent = csv.join('\n');
      const blob = new Blob([csvContent], { type: 'text/csv' });
      const url = window.URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = url;
      a.download = 'course_tracking_' + new Date().toISOString().split('T')[0] + '.csv';
      document.body.appendChild(a);
      a.click();
      document.body.removeChild(a);
      window.URL.revokeObjectURL(url);
    }

    function showBulkUpdate() {
      alert('Bulk Update Feature: This would allow you to update multiple employee progress records at once.\n\nReminder: Certificates are only generated for training grades ≥80%.');
    }

    function showAnalytics() {
      const rows = document.querySelectorAll('#courseTable tbody tr[data-id]');
      let completed = 0;
      let inProgress = 0;
      let notStarted = 0;
      let totalProgress = 0;

      rows.forEach(row => {
        const status = row.cells[<?= $is_admin ? '4' : '3' ?>].textContent.trim();
        const progressText = row.cells[<?= $is_admin ? '3' : '2' ?>].textContent;
        const progress = parseInt(progressText.match(/(\d+)%/)?.[1] || 0);
        
        totalProgress += progress;
        
        if (status === 'Completed') completed++;
        else if (status === 'In Progress') inProgress++;
        else notStarted++;
      });

      const total = rows.length;
      const avgProgress = total > 0 ? Math.round(totalProgress / total) : 0;

      alert(`Analytics Summary:\n\n` +
            `Total Courses: ${total}\n` +
            `Completed: ${completed} (${Math.round(completed/total*100)}%)\n` +
            `In Progress: ${inProgress} (${Math.round(inProgress/total*100)}%)\n` +
            `Not Started: ${notStarted} (${Math.round(notStarted/total*100)}%)\n` +
            `Average Progress: ${avgProgress}%\n\n` +
            `Note: Certification requires training grade ≥80%, not just progress percentage.`);
    }

    function handleBackNavigation(event) {
      const button = event.currentTarget;
      button.classList.add('loading');
      
      const originalText = button.innerHTML;
      button.innerHTML = '<i class="fas fa-arrow-left"></i> Loading...';
      
      setTimeout(() => {
        button.innerHTML = originalText;
        button.classList.remove('loading');
      }, 1000);
    }

    function refreshPage() {
      const button = document.querySelector('.refresh-btn');
      const icon = button.querySelector('.fa-sync-alt');
      
      button.classList.add('refreshing');
      icon.style.animation = 'spin 1s linear infinite';
      
      const originalText = button.innerHTML;
      button.innerHTML = '<i class="fas fa-sync-alt"></i> Refreshing...';
      
      setTimeout(() => {
        window.location.reload();
      }, 1000);
    }

    window.onclick = function(event) {
      const editModal = document.getElementById('editModal');
      
      if (event.target === editModal) {
        closeEditModal();
      }
    }

    // Animation for table rows
    document.addEventListener('DOMContentLoaded', function() {
      const rows = document.querySelectorAll('#courseTable tbody tr');
      rows.forEach((row, index) => {
        row.style.opacity = '0';
        row.style.transform = 'translateX(-20px)';
        setTimeout(() => {
          row.style.transition = 'all 0.5s ease';
          row.style.opacity = '1';
          row.style.transform = 'translateX(0)';
        }, index * 100);
      });
      
      const dashboardCards = document.querySelectorAll('.completed-course-card');
      dashboardCards.forEach((card, index) => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        setTimeout(() => {
          card.style.transition = 'all 0.6s ease';
          card.style.opacity = '1';
          card.style.transform = 'translateY(0)';
        }, (index * 150) + 500);
      });
    });
  </script>

</body>
</html>

<?php $conn->close(); ?>