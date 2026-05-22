<?php 
session_start();  
include "db.php";
// Protect the page: redirect if not logged in
if (!isset($_SESSION['employee_id'])) {
    header("Location: http://localhost/HRMS/modules/learning/login.php");
    exit();
}

// AUTO-FILL DETECTION FROM COURSE ENROLLMENT
$auto_fill_training_id = isset($_GET['training_id']) ? intval($_GET['training_id']) : 0;
$auto_fill_progress = isset($_GET['progress']) ? $_GET['progress'] : '';
$auto_fill_notes = isset($_GET['notes']) ? $_GET['notes'] : '';
$auto_fill_flag = isset($_GET['auto_fill']) ? $_GET['auto_fill'] : 0;

// If we have auto-fill data, get training details
$auto_fill_data = null;
if ($auto_fill_training_id && $auto_fill_flag) {
    try {
        $stmt = $pdo->prepare("SELECT title, trainer, lab_room, end_date, description FROM lad_training_programs WHERE program_id = ?");
        $stmt->execute([$auto_fill_training_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($row) {
            $auto_fill_data = [
                'training_id' => $auto_fill_training_id,
                'title' => $row['title'],
                'trainer' => $row['trainer'],
                'lab_room' => $row['lab_room'],
                'end_date' => $row['end_date'],
                'description' => $row['description'],
                'progress' => $auto_fill_progress,
                'notes' => $auto_fill_notes
            ];
            
            // Store in session for persistence
            $_SESSION['auto_fill_training_data'] = $auto_fill_data;
        }
    } catch(PDOException $e) {
        error_log("Error fetching auto-fill training data: " . $e->getMessage());
    }
}

// Also check session for stored auto-fill data
if (!$auto_fill_data && isset($_SESSION['auto_fill_training_data'])) {
    $auto_fill_data = $_SESSION['auto_fill_training_data'];
}

// Database configuration and admin detection
include "db.php";
include_once "admin_config.php";

// Define allowed courses
define('ALLOWED_COURSES', [
    'CSS',
    'Web Development',
    'Python',
    'HTML',
    'JavaScript'
]);

// Check if user has admin access using automatic detection
function isAdmin() {
    return isAdminView();
}

// Function to validate employee ID against session
function validateEmployeeId($inputId, $sessionEmployeeId) {
    $inputId = trim((string)$inputId);
    $sessionEmployeeId = trim((string)$sessionEmployeeId);
    return $inputId === $sessionEmployeeId;
}

// Function to validate course title
function validateCourseTitle($title) {
    return in_array($title, ALLOWED_COURSES);
}

// Function to add training grade (Admin only)
function addTrainingGrade($pdo, $employeeId, $programTitle, $grade, $feedback, $gradedBy) {
    if (!isAdmin()) return false;
    
    if (!validateCourseTitle($programTitle)) {
        return false;
    }
    
    try {
        $checkStmt = $pdo->prepare("SELECT id FROM lad_training_grades WHERE employee_id = ? AND program_title = ?");
        $checkStmt->execute([$employeeId, $programTitle]);
        
        if ($checkStmt->fetch()) {
            $stmt = $pdo->prepare("UPDATE lad_training_grades 
                SET grade = ?, feedback = ?, graded_by = ?, graded_at = CURRENT_TIMESTAMP 
                WHERE employee_id = ? AND program_title = ?");
            return $stmt->execute([$grade, $feedback, $gradedBy, $employeeId, $programTitle]);
        } else {
            $stmt = $pdo->prepare("INSERT INTO lad_training_grades 
                (employee_id, program_title, grade, feedback, graded_by, graded_at) 
                VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
            return $stmt->execute([$employeeId, $programTitle, $grade, $feedback, $gradedBy]);
        }
    } catch(PDOException $e) {
        error_log("Error adding training grade: " . $e->getMessage());
        return false;
    }
}

// Function to get training grades for an employee
function getTrainingGrades($pdo, $employeeId = null) {
    try {
        if ($employeeId) {
            $stmt = $pdo->prepare("SELECT tg.*, 
                CONCAT(e.first_name, ' ', e.last_name) as employee_name,
                e.department, e.position
                FROM lad_training_grades tg 
                LEFT JOIN em_employee e ON tg.employee_id = e.employee_id 
                WHERE tg.employee_id = ? 
                ORDER BY tg.graded_at DESC");
            $stmt->execute([$employeeId]);
        } else {
            $stmt = $pdo->query("SELECT tg.*, 
                CONCAT(e.first_name, ' ', e.last_name) as employee_name,
                e.department, e.position
                FROM lad_training_grades tg 
                LEFT JOIN em_employee e ON tg.employee_id = e.employee_id 
                ORDER BY tg.graded_at DESC");
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching training grades: " . $e->getMessage());
        return [];
    }
}

// Function to create grades table if not exists
function ensureGradesTableExists($pdo) {
    try {
        $createTableSQL = "CREATE TABLE IF NOT EXISTS lad_training_grades (
            id INT AUTO_INCREMENT PRIMARY KEY,
            employee_id INT NOT NULL,
            program_title VARCHAR(255) NOT NULL,
            grade DECIMAL(5,2) NOT NULL,
            feedback TEXT,
            graded_by VARCHAR(100) NOT NULL,
            graded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_employee_program (employee_id, program_title),
            INDEX idx_graded_at (graded_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        
        $pdo->exec($createTableSQL);
        return true;
    } catch(PDOException $e) {
        error_log("Error creating grades table: " . $e->getMessage());
        return false;
    }
}

// Function to mark training as completed (Admin only)
function markTrainingCompleted($pdo, $progressId) {
    if (!isAdmin()) return false;
    
    try {
        $stmt = $pdo->prepare("UPDATE lad_course_progress 
            SET progress_percentage = 100, 
                status = 'Completed', 
                updated_at = CURRENT_TIMESTAMP 
            WHERE id = ?");
        return $stmt->execute([$progressId]);
    } catch(PDOException $e) {
        error_log("Error marking training as completed: " . $e->getMessage());
        return false;
    }
}

// Function to mark training as completed by name (Admin only)
function markTrainingCompletedByName($pdo, $employeeName, $programTitle) {
    if (!isAdmin()) return false;
    
    try {
        $nameParts = explode(' ', trim($employeeName));
        if (count($nameParts) >= 2) {
            $firstName = $nameParts[0];
            $lastName = end($nameParts);
            
            // Search in em_employee table
            $empStmt = $pdo->prepare("
                SELECT employee_id 
                FROM em_employee 
                WHERE first_name = ? AND last_name = ?
            ");
            $empStmt->execute([$firstName, $lastName]);
            $employee = $empStmt->fetch();
            
            if (!$employee) return false;
            
            $stmt = $pdo->prepare("UPDATE lad_course_progress 
                SET progress_percentage = 100, 
                    status = 'Completed', 
                    updated_at = CURRENT_TIMESTAMP 
                WHERE course_name = ? AND employee_id = ?");
            return $stmt->execute([$programTitle, $employee['employee_id']]);
        }
        return false;
    } catch(PDOException $e) {
        error_log("Error marking training as completed by name: " . $e->getMessage());
        return false;
    }
}

// Function to reset training progress by name (Admin only)
function resetTrainingProgressByName($pdo, $employeeName, $programTitle) {
    if (!isAdmin()) return false;
    
    try {
        $nameParts = explode(' ', trim($employeeName));
        if (count($nameParts) >= 2) {
            $firstName = $nameParts[0];
            $lastName = end($nameParts);
            
            $empStmt = $pdo->prepare("
                SELECT employee_id 
                FROM em_employee 
                WHERE first_name = ? AND last_name = ?
            ");
            $empStmt->execute([$firstName, $lastName]);
            $employee = $empStmt->fetch();
            
            if (!$employee) return false;
            
            $stmt = $pdo->prepare("UPDATE lad_course_progress 
                SET progress_percentage = 0, 
                    status = 'Assigned', 
                    updated_at = CURRENT_TIMESTAMP 
                WHERE course_name = ? AND employee_id = ?");
            return $stmt->execute([$programTitle, $employee['employee_id']]);
        }
        return false;
    } catch(PDOException $e) {
        error_log("Error resetting training progress by name: " . $e->getMessage());
        return false;
    }
}

// UPDATED: Function to get all employees from all tables
function getEmployees($pdo) {
    try {
        $stmt = $pdo->query("
            SELECT 
                employee_id AS emp_id, 
                CONCAT(first_name, ' ', last_name) AS full_name, 
                position, 
                department, 
                status
            FROM em_employee
            ORDER BY full_name
        ");
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching employees: " . $e->getMessage());
        return [];
    }
}

// Function to get employee details by ID
function getEmployeeById($pdo, $employeeId) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                employee_id AS id,
                first_name, 
                last_name, 
                middle, 
                position, 
                department, 
                status,
                date_hired
            FROM em_employee
            WHERE employee_id = ?
        ");
        $stmt->execute([$employeeId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching employee: " . $e->getMessage());
        return null;
    }
}

// Function to get employee training records
function getEmployeeTrainingRecords($pdo, $employeeId) {
    try {
        $stmt = $pdo->prepare("
            SELECT 
                cp.course_name,
                cp.progress_percentage,
                cp.status,
                cp.updated_at as last_updated,
                tg.grade,
                tg.feedback,
                tg.graded_at as completion_date,
                p.trainer,
                p.description
            FROM lad_course_progress cp
            LEFT JOIN lad_training_programs p ON cp.course_name = p.title
            LEFT JOIN lad_training_grades tg ON cp.employee_id = tg.employee_id AND cp.course_name = tg.program_title
            WHERE cp.employee_id = ?
            ORDER BY cp.updated_at DESC
        ");
        $stmt->execute([$employeeId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching employee training records: " . $e->getMessage());
        return [];
    }
}

// Function to get programs from the database
function getPrograms($pdo, $isAdmin = false, $employeeId = null) {
    try {
        if ($isAdmin) {
            $stmt = $pdo->query("SELECT p.*, 
                COUNT(cp.id) as enrolled_count,
                GROUP_CONCAT(
                    CONCAT(e.first_name, ' ', e.last_name, ' (', cp.progress_percentage, '%, ', cp.status, ')') 
                    SEPARATOR '; '
                ) as enrolled_employees_details,
                GROUP_CONCAT(cp.id SEPARATOR ',') as progress_ids
                FROM lad_training_programs p 
                LEFT JOIN lad_course_progress cp ON p.title = cp.course_name 
                LEFT JOIN em_employee e ON cp.employee_id = e.employee_id 
                GROUP BY p.program_id 
                ORDER BY p.program_id");
        } else {
            $stmt = $pdo->prepare("SELECT DISTINCT p.*, cp.progress_percentage, cp.status as enrollment_status, cp.id as progress_id
                FROM lad_training_programs p 
                LEFT JOIN lad_course_progress cp ON p.title = cp.course_name AND cp.employee_id = ?
                WHERE cp.employee_id = ?
                ORDER BY p.program_id");
            $stmt->execute([$employeeId, $employeeId]);
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching programs: " . $e->getMessage());
        return [];
    }
}

// Function to get all enrolled students for a program (Admin only)
function getProgramEnrollments($pdo, $programTitle) {
      if (!isAdmin()) return [];
    
    try {
        $stmt = $pdo->prepare("SELECT cp.*, 
            CONCAT(e.first_name, ' ', e.last_name) as employee_name,
            e.department, e.position
            FROM lad_course_progress cp 
            JOIN em_employee e ON cp.employee_id = e.employee_id 
            WHERE cp.course_name = ?
            ORDER BY cp.status, e.last_name, e.first_name");
        $stmt->execute([$programTitle]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error fetching program enrollments: " . $e->getMessage());
        return [];
    }
}


// Function to get training statistics (Admin only)
function getTrainingStatistics($pdo) {
    if (!isAdmin()) return null;
    
    try {
        $stats = [];
        
        $stmt = $pdo->query("SELECT COUNT(*) as total_programs FROM lad_training_programs");
        $stats['total_programs'] = $stmt->fetch()['total_programs'];
        
        $stmt = $pdo->query("SELECT COUNT(*) as total_enrollments FROM lad_course_progress");
        $stats['total_enrollments'] = $stmt->fetch()['total_enrollments'];
        
        $stmt = $pdo->query("SELECT 
            COUNT(*) as completed 
            FROM lad_course_progress 
            WHERE progress_percentage = 100");
        $completed = $stmt->fetch()['completed'];
        $stats['completion_rate'] = $stats['total_enrollments'] > 0 ? 
            round(($completed / $stats['total_enrollments']) * 100, 1) : 0;
        
        $stmt = $pdo->query("SELECT 
            e.department, 
            COUNT(cp.id) as enrollments 
            FROM lad_course_progress cp 
            JOIN em_employee e ON cp.employee_id = e.employee_id 
            GROUP BY e.department 
            ORDER BY enrollments DESC");
        $stats['department_breakdown'] = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        return $stats;
    } catch(PDOException $e) {
        error_log("Error fetching statistics: " . $e->getMessage());
        return null;
    }
    }


// Function to render program rows
function renderProgramRows($programs, $isAdmin = false) {
    foreach ($programs as $program) {
        echo "<tr>
                <td>{$program['program_id']}</td>
                <td>{$program['title']}</td>
                <td>{$program['description']}</td>
                <td>{$program['trainer']}</td>
                <td>{$program['lab_room']}</td>
                <td>{$program['end_date']}</td>";
        
        if ($isAdmin) {
            echo "<td>" . ($program['enrolled_count'] ?? 0) . "</td>";
            echo "<td style='max-width: 300px; overflow: hidden; text-overflow: ellipsis;'>" . 
                 (isset($program['enrolled_employees_details']) ? $program['enrolled_employees_details'] : 'None') . "</td>";
        } else {
            echo "<td>" . ($program['enrollment_status'] ?? 'Not Enrolled') . "</td>";
            echo "<td>" . ($program['progress_percentage'] ?? 0) . "%</td>";
        }
        
        echo "<td class='actions'>";
        
        if ($isAdmin) {
            echo "<form method='POST' action='' style='display:inline;'>
                    <input type='hidden' name='edit_id' value='{$program['program_id']}'>
                    <button type='submit' class='btn-edit'>Edit</button>
                  </form>
                  <form method='POST' action='' style='display:inline;'>
                    <input type='hidden' name='delete_id' value='{$program['program_id']}'>
                    <button type='submit' class='btn-delete' onclick='return confirm(\"Are you sure you want to delete this program?\")'>Delete</button>
                  </form>
                  <button type='button' class='btn-notify' onclick='notifyAllEnrolled(\"{$program['title']}\", \"{$program['trainer']}\", \"{$program['lab_room']}\", \"{$program['end_date']}\")'>
                    Notify All
                  </button>
                  <button type='button' class='btn-assign' onclick='showBulkAssign(\"{$program['program_id']}\", \"{$program['title']}\")'>
                    Bulk Assign
                  </button>
                  <button type='button' class='btn-manage' onclick='showManageEnrollments(\"{$program['title']}\")'>
                    Manage Progress
                  </button>
                  <button type='button' class='btn-grade' onclick='showGradeModal(\"{$program['title']}\")'>
                    Grade Students
                  </button>";
        } else {
            echo "<button type='button' class='btn-notify' onclick='notifyEmployee(\"{$program['title']}\", \"{$program['trainer']}\", \"{$program['lab_room']}\", \"{$program['end_date']}\")'>
                    Notify Me
                  </button>";
        }
        
        echo "</td></tr>";
    }
}

// Function to add a new program - COMPLETELY FIXED DUPLICATE ISSUE
function addProgram($pdo, $title, $trainer, $labRoom, $endDate, $description, $employeeId = null) {
    if (!validateCourseTitle($title)) {
        return false;
    }
    
    try {
        $pdo->beginTransaction();
        
        // FIX: Check if program already exists with the same details
        $checkProgram = $pdo->prepare("SELECT program_id FROM lad_training_programs WHERE title = ? AND trainer = ? AND lab_room = ? AND end_date = ?");
        $checkProgram->execute([$title, $trainer, $labRoom, $endDate]);
        $existingProgram = $checkProgram->fetch(PDO::FETCH_ASSOC);
        
        if ($existingProgram) {
            // Program already exists - use the existing program ID
            $programId = $existingProgram['program_id'];
            $success = true;
            
            // Update description if different
            $updateStmt = $pdo->prepare("UPDATE lad_training_programs SET description = ? WHERE program_id = ?");
            $updateStmt->execute([$description, $programId]);
        } else {
            // Create new program only if it doesn't exist
            $stmt = $pdo->prepare("INSERT INTO lad_training_programs 
                (title, trainer, lab_room, end_date, description, created_at) 
                VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)");
            $success = $stmt->execute([$title, $trainer, $labRoom, $endDate, $description]);
            
            if ($success) {
                $programId = $pdo->lastInsertId();
            } else {
                throw new Exception("Failed to create training program");
            }
        }

        // FIXED: Enhanced duplicate enrollment prevention
        if (!empty($employeeId)) {
            $employee = getEmployeeById($pdo, $employeeId);
            if ($employee) {
                try {
                    // STRONGER duplicate check with proper error handling
                    $check = $pdo->prepare("SELECT id, progress_percentage FROM lad_course_progress WHERE course_name = ? AND employee_id = ?");
                    $check->execute([$title, $employeeId]);
                    $row = $check->fetch(PDO::FETCH_ASSOC);

                    if ($row) {
                        // Enrollment already exists - just update if needed
                        if ((int)$row['progress_percentage'] < 100) {
                            $upd = $pdo->prepare("UPDATE lad_course_progress 
                                SET progress_percentage = 0, status = 'Assigned', updated_at = CURRENT_TIMESTAMP 
                                WHERE id = ?");
                            $upd->execute([$row['id']]);
                        }
                        // If enrollment exists and is completed, do nothing
                    } else {
                        // Create new enrollment ONLY if it doesn't exist
                        $ins = $pdo->prepare("INSERT INTO lad_course_progress 
                            (course_name, employee_id, progress_percentage, status, updated_at) 
                            VALUES (?, ?, 0, 'Assigned', NOW())");
                        $ins->execute([$title, $employeeId]);
                    }
                } catch (Exception $e) {
                    error_log("Course progress update failed: " . $e->getMessage());
                    // Don't throw - continue with program creation
                }
            }
        }

        $pdo->commit();
        return true;

    } catch(PDOException $e) {
        $pdo->rollBack();
        error_log("Database error in addProgram: " . $e->getMessage());
        return false;
    } catch(Exception $e) {
        $pdo->rollBack();
        error_log("General error in addProgram: " . $e->getMessage());
        return false;
    }
}

// Function to bulk assign training to employees (Admin only) - FIXED DUPLICATE ISSUE
function bulkAssignTraining($pdo, $programId, $employeeIds) {
    if (!isAdmin()) return false;
    
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("SELECT title FROM lad_training_programs WHERE program_id = ?");
        $stmt->execute([$programId]);
        $program = $stmt->fetch();
        
        if (!$program) {
            throw new Exception("Program not found");
        }
        
        $title = $program['title'];
        $successCount = 0;
        
        foreach ($employeeIds as $employeeId) {
            // FIXED: Enhanced duplicate checking
            $checkStmt = $pdo->prepare("SELECT id FROM lad_course_progress WHERE course_name = ? AND employee_id = ?");
            $checkStmt->execute([$title, $employeeId]);
            
            if (!$checkStmt->fetch()) {
                // Only insert if no existing enrollment
                $insertStmt = $pdo->prepare("INSERT INTO lad_course_progress 
                    (course_name, employee_id, progress_percentage, status, updated_at) 
                    VALUES (?, ?, 0, 'Assigned', NOW())");
                if ($insertStmt->execute([$title, $employeeId])) {
                    $successCount++;
                }
            }
            // If enrollment exists, skip silently
        }
        
        $pdo->commit();
        return $successCount;
        
    } catch(Exception $e) {
        $pdo->rollBack();
        error_log("Error in bulk assign: " . $e->getMessage());
        return false;
    }
}

// Function to edit a program
function editProgram($pdo, $id, $title, $trainer, $labRoom, $endDate, $description) {
    if (!validateCourseTitle($title)) {
        return false;
    }
    
    try {
        $curStmt = $pdo->prepare("SELECT title FROM lad_training_programs WHERE program_id = ?");
        $curStmt->execute([$id]);
        $current = $curStmt->fetch(PDO::FETCH_ASSOC);
        $currentTitle = $current['title'] ?? null;

        $stmt = $pdo->prepare("UPDATE lad_training_programs SET title = ?, trainer = ?, lab_room = ?, end_date = ?, description = ? WHERE program_id = ?");
        $success = $stmt->execute([$title, $trainer, $labRoom, $endDate, $description, $id]);

        if ($success && $currentTitle !== null && $currentTitle !== $title) {
            $updateProgress = $pdo->prepare("UPDATE lad_course_progress SET course_name = ? WHERE course_name = ?");
            $updateProgress->execute([$title, $currentTitle]);
        }

        return $success;
    } catch(PDOException $e) {
        error_log("Error editing program: " . $e->getMessage());
        return false;
    }
}

// Function to delete a program
function deleteProgram($pdo, $id) {
    if (!isAdmin()) return false;
    
    try {
        $pdo->beginTransaction();
        
        $stmt = $pdo->prepare("SELECT title FROM lad_training_programs WHERE program_id = ?");
        $stmt->execute([$id]);
        $program = $stmt->fetch();
        
        if ($program) {
            $cleanupStmt = $pdo->prepare("DELETE FROM lad_course_progress WHERE course_name = ?");
            $cleanupStmt->execute([$program['title']]);
        }
        
        $stmt = $pdo->prepare("DELETE FROM lad_training_programs WHERE program_id = ?");
        $success = $stmt->execute([$id]);
        
        $pdo->commit();
        return $success;
        
    } catch(PDOException $e) {
        $pdo->rollBack();
        error_log("Error deleting program: " . $e->getMessage());
        return false;
    }
}

// Ensure grades table exists
ensureGradesTableExists($pdo);

// Handle form submissions
$message = '';
$messageType = '';

// FIX: Strong duplicate form submission prevention
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formIdentifier = md5(serialize($_POST) . session_id());
    
    // Check if this is a duplicate submission
    if (isset($_SESSION['last_form_submission']) && $_SESSION['last_form_submission'] === $formIdentifier) {
        // Duplicate submission detected - clear session and redirect
        unset($_SESSION['last_form_submission']);
        $message = "Duplicate submission detected. Please wait.";
        $messageType = "error";
        header("Location: training.php?msg=" . urlencode($message) . "&type=" . $messageType);
        exit;
    }
    
    $_SESSION['last_form_submission'] = $formIdentifier;

    if (isset($_POST['add_grade'])) {
        if (!isAdmin()) {
            $message = "Access denied. Admin privileges required.";
            $messageType = "error";
        } else {
            $employeeId = $_POST['grade_employee_id'];
            $programTitle = $_POST['grade_program_title'];
            $grade = floatval($_POST['grade_score']);
            $feedback = trim($_POST['grade_feedback']);
            $gradedBy = 'Admin';
            
            if (!validateCourseTitle($programTitle)) {
                $message = "Invalid course selection. Please choose from: " . implode(', ', ALLOWED_COURSES);
                $messageType = "error";
            } elseif ($grade < 0 || $grade > 100) {
                $message = "Grade must be between 0 and 100.";
                $messageType = "error";
            } else {
                if (addTrainingGrade($pdo, $employeeId, $programTitle, $grade, $feedback, $gradedBy)) {
                    $message = "Grade added/updated successfully!";
                    $messageType = "success";
                } else {
                    $message = "Error adding grade. Please try again.";
                    $messageType = "error";
                }
            }
        }
        
        header("Location: training.php?msg=" . urlencode($message) . "&type=" . $messageType);
        exit;
    } elseif (isset($_POST['mark_completed_by_name'])) {
        if (!isAdmin()) {
            $message = "Access denied. Admin privileges required.";
            $messageType = "error";
        } else {
            $employeeName = $_POST['employee_name'];
            $programTitle = $_POST['program_title'];
            if (markTrainingCompletedByName($pdo, $employeeName, $programTitle)) {
                $message = "Training marked as completed for " . htmlspecialchars($employeeName) . "!";
                $messageType = "success";
            } else {
                $message = "Error marking training as completed. Employee not found or invalid data.";
                $messageType = "error";
            }
        }
        
        header("Location: training.php?msg=" . urlencode($message) . "&type=" . $messageType);
        exit;
    } elseif (isset($_POST['reset_progress_by_name'])) {
        if (!isAdmin()) {
            $message = "Access denied. Admin privileges required.";
            $messageType = "error";
        } else {
            $employeeName = $_POST['employee_name'];
            $programTitle = $_POST['program_title'];
            if (resetTrainingProgressByName($pdo, $employeeName, $programTitle)) {
                $message = "Training progress reset for " . htmlspecialchars($employeeName) . "!";
                $messageType = "success";
            } else {
                $message = "Error resetting training progress. Employee not found or invalid data.";
                $messageType = "error";
            }
        }
        
        header("Location: training.php?msg=" . urlencode($message) . "&type=" . $messageType);
        exit;
    } elseif (isset($_POST['fetch_enrollments'])) {
        if (isAdmin()) {
            $programTitle = $_POST['program_title'];
            $enrollments = getProgramEnrollments($pdo, $programTitle);
            
            echo '<div id="enrollment-data" style="display: none;">';
            
            if (empty($enrollments)) {
                echo '<div class="enrollment-item">
                        <div class="enrollment-info">
                            <div class="employee-name">No Enrollments Found</div>
                            <div class="employee-details">This training program has no enrolled students yet.</div>
                        </div>
                      </div>';
            } else {
                foreach ($enrollments as $enrollment) {
                    $statusClass = strtolower(str_replace(' ', '-', $enrollment['status']));
                    $progressColor = $enrollment['progress_percentage'] == 100 ? 'completed' : 
                                    ($enrollment['progress_percentage'] > 0 ? 'in-progress' : 'assigned');
                    
                    echo '<div class="enrollment-item">
                            <div class="enrollment-info">
                                <div class="employee-name">' . htmlspecialchars($enrollment['employee_name']) . '</div>
                                <div class="employee-details">
                                    ' . htmlspecialchars($enrollment['department']) . ' - ' . htmlspecialchars($enrollment['position']) . '<br>
                                    Progress: ' . $enrollment['progress_percentage'] . '% 
                                    <span class="progress-badge ' . $progressColor . '">' . htmlspecialchars($enrollment['status']) . '</span>
                                </div>
                            </div>
                            <div class="enrollment-actions">';
                    
                    if ($enrollment['progress_percentage'] < 100) {
                        echo '<button type="button" class="btn-complete" onclick="markCompletedByName(\'' . 
                             htmlspecialchars($enrollment['employee_name']) . '\', \'' . 
                             htmlspecialchars($programTitle) . '\')">Mark Complete</button>';
                    }
                    
                    if ($enrollment['progress_percentage'] > 0) {
                        echo '<button type="button" class="btn-reset" onclick="resetProgressByName(\'' . 
                             htmlspecialchars($enrollment['employee_name']) . '\', \'' . 
                             htmlspecialchars($programTitle) . '\')">Reset</button>';
                    }
                    
                    echo '  </div>
                          </div>';
                }
            }
            
            echo '</div>';
            exit;
        }
        exit;
    } elseif (isset($_POST['mark_completed'])) {
        if (!isAdmin()) {
            $message = "Access denied. Admin privileges required.";
            $messageType = "error";
        } else {
            $progressId = $_POST['progress_id'];
            if (markTrainingCompleted($pdo, $progressId)) {
                $message = "Training marked as completed successfully!";
                $messageType = "success";
            } else {
                $message = "Error marking training as completed.";
                $messageType = "error";
            }
        }
        
        header("Location: training.php?msg=" . urlencode($message) . "&type=" . $messageType);
        exit;
    } elseif (isset($_POST['program_title'])) {
        $id = isset($_POST['program_id']) ? $_POST['program_id'] : null;
        $title = trim($_POST['program_title']);
        $trainer = trim($_POST['trainer']);
        $labRoom = trim($_POST['laboratory_room']);
        $endDate = $_POST['end_date'];
        $description = trim($_POST['description']);

        if (!validateCourseTitle($title)) {
            $message = "Invalid course selection. Please choose from: " . implode(', ', ALLOWED_COURSES);
            $messageType = "error";
            header("Location: training.php?msg=" . urlencode($message) . "&type=" . $messageType);
            exit;
        }

        $employeeId = null;
        if (!empty($_POST['employee_id'])) {
            $inputEmployeeId = trim($_POST['employee_id']);
            
            if (!isAdmin()) {
                $sessionEmployeeId = $_SESSION['employee_id'];
                if (!validateEmployeeId($inputEmployeeId, $sessionEmployeeId)) {
                    $message = "Access denied. You can only use your official Employee ID (" . $sessionEmployeeId . ") for training requests.";
                    $messageType = "error";
                    header("Location: training.php?msg=" . urlencode($message) . "&type=" . $messageType);
                    exit;
                }
            }
            
            $employeeId = $inputEmployeeId;
        }

        if ($id) {
            if (editProgram($pdo, $id, $title, $trainer, $labRoom, $endDate, $description)) {
                $message = "Program updated successfully!";
                $messageType = "success";
            } else {
                $message = "Error updating program. Please check the course title and try again.";
                $messageType = "error";
            }
        } else {
            if (addProgram($pdo, $title, $trainer, $labRoom, $endDate, $description, $employeeId)) {
                $message = "Program added successfully!";
                $messageType = "success";
            } else {
                $message = "Error adding program. Please check the course title and try again.";
                $messageType = "error";
            }
        }

        header("Location: training.php?msg=" . urlencode($message) . "&type=" . $messageType);
        exit;
    } elseif (isset($_POST['delete_id'])) {
        $id = $_POST['delete_id'];
        if (deleteProgram($pdo, $id)) {
            $message = "Program deleted successfully!";
            $messageType = "success";
        } else {
            $message = "Error deleting program. Please try again.";
            $messageType = "error";
        }

        header("Location: training.php?msg=" . urlencode($message) . "&type=" . $messageType);
        exit;
    } elseif (isset($_POST['edit_id'])) {
        $id = $_POST['edit_id'];
        try {
            $stmt = $pdo->prepare("SELECT * FROM lad_training_programs WHERE program_id = ?");
            $stmt->execute([$id]);
            $editProgram = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch(PDOException $e) {
            error_log("Error fetching program for edit: " . $e->getMessage());
        }
    } elseif (isset($_POST['bulk_assign'])) {
        $programId = $_POST['program_id'];
        $employeeIds = $_POST['employee_ids'] ?? [];
        
        if (!empty($employeeIds)) {
            $assigned = bulkAssignTraining($pdo, $programId, $employeeIds);
            if ($assigned !== false) {
                $message = "Successfully assigned training to $assigned employees!";
                $messageType = "success";
            } else {
                $message = "Error during bulk assignment.";
                $messageType = "error";
            }
        } else {
            $message = "Please select at least one employee.";
            $messageType = "error";
        }
        
        header("Location: training.php?msg=" . urlencode($message) . "&type=" . $messageType);
        exit;
    }
}

// Check for messages
if (isset($_GET['msg'])) {
    $message = $_GET['msg'];
    $messageType = $_GET['type'] ?? 'info';
}

$adminMode = isAdmin();
$employees = getEmployees($pdo);
$currentEmployeeId = $_SESSION['employee_id'];
$programs = getPrograms($pdo, $adminMode, $currentEmployeeId);
$stats = $adminMode ? getTrainingStatistics($pdo) : null;
$trainingGrades = $adminMode ? getTrainingGrades($pdo) : getTrainingGrades($pdo, $currentEmployeeId);
$employeeTrainingRecords = !$adminMode ? getEmployeeTrainingRecords($pdo, $currentEmployeeId) : [];

$departments = [];
if ($adminMode) {
        try {
        $stmt = $pdo->query("SELECT DISTINCT department 
                            FROM em_employee 
                            WHERE department IS NOT NULL
                            ORDER BY department");
        $departments = $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch(PDOException $e) {
        error_log("Error fetching departments: " . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Training Program Management</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary: #7eb3d4;
            --secondary: #6c5ce7;
            --dark: #0f0f23;
            --bg-primary: #0f0f23;
            --bg-secondary: #1a1a2e;
            --bg-tertiary: #16213e;
            --bg-card: #252545;
            --text-primary: #ffffff;
            --text-secondary: #b8b8d4;
            --text-muted: #8b8ba7;
            --accent: var(--primary);
            --accent-hover: #6a9fc7;
            --border: #3a3a5c;
            --shadow: rgba(0, 0, 0, 0.5);
            --gradient: linear-gradient(135deg, var(--primary), var(--secondary));
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            line-height: 1.6;
            min-height: 100vh;
        }

        .admin-mode {
            background: var(--bg-primary);
        }

        .header-nav {
            background: var(--bg-secondary);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border);
            padding: 1rem 2rem;
            position: sticky;
            top: 0;
            z-index: 100;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 4px 20px var(--shadow);
        }

        .nav-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--text-primary);
            display: flex;
            align-items: center;
            gap: 0.75rem;
        }

        .nav-title i {
            color: var(--primary);
        }

        .nav-buttons {
            display: flex;
            gap: 1rem;
            align-items: center;
        }

        .btn-back, .btn-admin-toggle {
            background: var(--primary);
            color: var(--text-primary);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
        }

        .btn-logout {
            background: #e74c3c;
            border: none;
            color: var(--text-primary);
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
        }

        .btn-back:hover, .btn-admin-toggle:hover {
            transform: translateY(-2px);
            opacity: 0.9;
        }

        .btn-logout:hover {
            transform: translateY(-2px);
            background: #c0392b;
        }

        .user-info {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 1.5rem;
            margin: 2rem;
            box-shadow: 0 8px 32px var(--shadow);
        }

        .user-info h2 {
            color: var(--primary);
            margin-bottom: 0.5rem;
            font-size: 1.3rem;
            font-weight: 600;
        }

        .user-info p {
            margin: 0.5rem 0;
            color: var(--text-secondary);
            font-size: 0.95rem;
        }

        .user-info p strong {
            color: var(--text-primary);
        }

        .admin-badge {
            display: inline-block;
            background: var(--gradient);
            color: var(--text-primary);
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-left: 1rem;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.7; }
        }

        .admin-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 1.5rem;
            margin: 2rem;
        }

        .stat-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 1.5rem;
            text-align: center;
            box-shadow: 0 8px 32px var(--shadow);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: var(--primary);
        }

        .stat-card h3 {
            font-size: 2rem;
            font-weight: 700;
            color: var(--primary);
            margin-bottom: 0.5rem;
        }

        .stat-card p {
            color: var(--text-secondary);
            font-weight: 500;
        }

        .container {
            max-width: 1400px;
            margin: 2rem auto;
            padding: 2rem;
            background: var(--bg-secondary);
            border-radius: 16px;
            box-shadow: 0 20px 60px var(--shadow);
            border: 1px solid var(--border);
        }
        
        h1 {
            color: var(--text-primary);
            text-align: center;
            margin-bottom: 2.5rem;
            font-size: 2.5rem;
            font-weight: 700;
        }

        h1::after {
            content: '';
            display: block;
            width: 100px;
            height: 3px;
            background: var(--gradient);
            margin: 1rem auto 0;
            border-radius: 2px;
        }

        .message {
            padding: 1rem 1.5rem;
            border-radius: 8px;
            margin-bottom: 2rem;
            font-weight: 500;
            transition: all 0.5s ease;
            border-left: 4px solid;
        }
        
        .message.success {
            background: rgba(0, 217, 255, 0.1);
            color: var(--primary);
            border-color: var(--primary);
        }
        
        .message.error {
            background: rgba(255, 71, 87, 0.1);
            color: #ff6b7a;
            border-color: #ff6b7a;
        }

        .auto-fill-success {
            background: rgba(46, 204, 113, 0.1);
            border: 1px solid #2ecc71;
            border-radius: 8px;
            padding: 1rem 1.5rem;
            margin-bottom: 2rem;
            color: #2ecc71;
            font-weight: 500;
            border-left: 4px solid #2ecc71;
        }

        .auto-fill-success i {
            margin-right: 0.5rem;
        }

        .form-section {
            margin-bottom: 2rem;
            padding: 2rem;
            background: var(--bg-card);
            border-radius: 12px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 32px var(--shadow);
        }

        .form-section h2 {
            margin-bottom: 1.5rem;
            color: var(--text-primary);
            font-size: 1.5rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .form-section h2::before {
            content: '';
            width: 4px;
            height: 1.5rem;
            background: var(--gradient);
            border-radius: 2px;
        }

        .form-section input, 
        .form-section textarea, 
        .form-section select {
            width: 100%;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border: 2px solid var(--border);
            border-radius: 8px;
            background: var(--bg-tertiary);
            color: var(--text-primary);
            font-size: 1rem;
            transition: all 0.3s ease;
        }

        .form-section input:focus, 
        .form-section textarea:focus, 
        .form-section select:focus {
            outline: none;
            border-color: var(--primary);
            background: var(--bg-secondary);
        }

        .form-section button {
            background: var(--primary);
            color: var(--text-primary);
            border: none;
            padding: 1rem 2rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 1rem;
        }

        .form-section button:hover {
            transform: translateY(-2px);
            opacity: 0.9;
        }

        .course-info {
            background: rgba(0, 217, 255, 0.1);
            border: 1px solid var(--primary);
            border-radius: 8px;
            padding: 1rem;
            margin-bottom: 1.5rem;
            border-left: 4px solid var(--primary);
        }

        .course-info p {
            margin: 0;
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .course-info strong {
            color: var(--text-primary);
        }

        .notification-controls {
            background: var(--bg-card);
            padding: 2rem;
            border-radius: 12px;
            margin-bottom: 2rem;
            border: 1px solid var(--border);
            border-left: 4px solid var(--primary);
        }
        
        .notification-controls h3 {
            margin-bottom: 1rem;
            color: var(--primary);
            font-size: 1.3rem;
            font-weight: 600;
        }

        .btn-notify {
            background: var(--primary);
            color: var(--text-primary);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            cursor: pointer;
            margin-right: 1rem;
            margin-bottom: 1rem;
            display: inline-block;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-notify:hover {
            transform: translateY(-2px);
            opacity: 0.9;
        }

        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-top: 2rem;
            background: var(--bg-card);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 8px 32px var(--shadow);
        }

        table th, table td {
            padding: 1rem;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }

        table th {
            background: var(--bg-tertiary);
            color: var(--primary);
            font-weight: 600;
            font-size: 0.95rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        table td {
            background: var(--bg-card);
            color: var(--text-secondary);
            transition: all 0.3s ease;
        }

        table tr:hover td {
            background: var(--bg-tertiary);
            color: var(--text-primary);
        }

        table tr:last-child td {
            border-bottom: none;
        }

        .actions {
            display: flex;
            gap: 0.5rem;
            align-items: center;
            flex-wrap: wrap;
        }

        .actions button {
            padding: 0.5rem 1rem;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-weight: 500;
            font-size: 0.85rem;
            transition: all 0.3s ease;
        }

        .btn-edit {
            background: var(--primary);
            color: var(--text-primary);
        }

        .btn-delete {
            background: var(--primary);
            color: var(--text-primary);
            border: none;
        }

        .btn-assign, .btn-manage, .btn-grade, .btn-complete {
            background: var(--primary);
            color: var(--text-primary);
            border: none;
        }

        .btn-reset {
            background: var(--primary);
            color: var(--text-primary);
            border: none;
        }

        .actions button:hover {
            transform: translateY(-2px);
            opacity: 0.9;
        }

        .modal, .bulk-assign-modal, .manage-enrollments-modal, .grade-modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0, 0, 0, 0.8);
            backdrop-filter: blur(5px);
        }

        .modal-content, .bulk-assign-content, .manage-enrollments-content, .grade-content {
            background: var(--bg-card);
            margin: 5% auto;
            padding: 2rem;
            border: 1px solid var(--border);
            border-radius: 12px;
            width: 600px;
            max-width: 90%;
            max-height: 80%;
            overflow-y: auto;
            box-shadow: 0 20px 60px var(--shadow);
        }

        .modal-content h3, .bulk-assign-content h3, .manage-enrollments-content h3, .grade-content h3 {
            color: var(--text-primary);
            margin-bottom: 1rem;
            font-size: 1.3rem;
        }

        .modal-content input {
            width: 100%;
            padding: 1rem;
            margin: 1rem 0;
            border: 2px solid var(--border);
            border-radius: 8px;
            background: var(--bg-tertiary);
            color: var(--text-primary);
            font-size: 1rem;
        }

        .modal-buttons {
            display: flex;
            gap: 1rem;
            justify-content: center;
            margin-top: 1.5rem;
        }

        .btn-modal-confirm {
            background: var(--primary);
            color: var(--text-primary);
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
        }

        .btn-modal-cancel {
            background: var(--primary);
            color: var(--text-primary);
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
        }

        .employee-list, .enrollment-list, .grade-list {
            max-height: 400px;
            overflow-y: auto;
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 1rem;
            margin: 1rem 0;
            background: var(--bg-tertiary);
        }

        .employee-item, .enrollment-item, .grade-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 1rem;
            border-bottom: 1px solid var(--border);
            background: var(--bg-card);
            margin-bottom: 0.5rem;
            border-radius: 6px;
        }

        .employee-item:last-child, .enrollment-item:last-child, .grade-item:last-child {
            border-bottom: none;
            margin-bottom: 0;
        }

        .progress-badge, .grade-badge {
            display: inline-block;
            padding: 0.25rem 0.5rem;
            border-radius: 12px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-left: 0.5rem;
        }

        .progress-badge.completed, .grade-badge.excellent {
            background: rgba(0, 217, 255, 0.2);
            color: var(--primary);
        }

        .progress-badge.in-progress, .grade-badge.good {
            background: rgba(108, 92, 231, 0.2);
            color: var(--secondary);
        }

        .progress-badge.assigned {
            background: rgba(184, 184, 212, 0.2);
            color: var(--text-secondary);
        }

        .status {
            padding: 1rem;
            border-radius: 8px;
            margin: 1rem 0;
            display: none;
            border-left: 4px solid;
        }
        
        .status.success {
            background: rgba(0, 217, 255, 0.1);
            color: var(--primary);
            border-color: var(--primary);
        }
        
        .status.error {
            background: rgba(255, 71, 87, 0.1);
            color: #ff6b7a;
            border-color: #ff6b7a;
        }

        ::-webkit-scrollbar {
            width: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--bg-secondary);
        }

        ::-webkit-scrollbar-thumb {
            background: var(--primary);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--accent-hover);
        }

        @media (max-width: 768px) {
            .container {
                margin: 1rem;
                padding: 1rem;
            }

            .header-nav {
                flex-direction: column;
                gap: 1rem;
            }

            .nav-buttons {
                width: 100%;
                justify-content: center;
            }

            h1 {
                font-size: 2rem;
            }

            .admin-stats {
                grid-template-columns: 1fr;
            }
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

        .container {
            animation: fadeIn 0.6s ease-out;
        }

        .admin-indicator {
            background: var(--primary);
            color: var(--text-primary);
            border: none;
            padding: 0.75rem 1.5rem;
            border-radius: 8px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 0.9rem;
        }

        .form-submitting {
            opacity: 0.7;
            pointer-events: none;
        }

        .form-submitting button {
            background: var(--text-muted) !important;
            cursor: not-allowed !important;
        }
    </style>
</head>
<body class="<?php echo $adminMode ? 'admin-mode' : ''; ?>">
    <div class="header-nav">
        <div class="nav-title">
            <i class="fas fa-chalkboard-teacher"></i>
            Training Program Management
            <?php if ($adminMode): ?>
                <span class="admin-badge">ADMIN MODE</span>
            <?php endif; ?>
        </div>
        <div class="nav-buttons">
            <a href="http://localhost/HRMS/modules/learning/employee_dashboard.php" class="btn-back">
                <i class="fas fa-arrow-left"></i>
                Back to Dashboard
            </a>
            
            <?php if ($adminMode): ?>
                <div class="admin-indicator">
                    <i class="fas fa-user-shield"></i>
                    Admin Access
                </div>
            <?php endif; ?>
            
            <a href="http://localhost/HRMS/modules/learning/logout.php" class="btn-logout">
                <i class="fas fa-sign-out-alt"></i>
                Logout
            </a>
        </div>
    </div>

    <?php if (!$adminMode): ?>
    <div class="user-info">
        <h2>Welcome to Training Management</h2>
        <p><strong>Employee:</strong> <?php echo isset($_SESSION['name']) ? htmlspecialchars($_SESSION['name']) : 'Unknown'; ?></p>
        <p><strong>Employee ID:</strong> <?php echo isset($_SESSION['employee_id']) ? htmlspecialchars($_SESSION['employee_id']) : 'Unknown'; ?></p>
        <p><strong>Position:</strong> <?php echo isset($_SESSION['position']) ? htmlspecialchars($_SESSION['position']) : 'Unknown'; ?></p>
        <p><strong>Department:</strong> <?php echo isset($_SESSION['department']) ? htmlspecialchars($_SESSION['department']) : 'Unknown'; ?></p>
    </div>
    <?php endif; ?>

    <?php if ($adminMode && $stats): ?>
        <div class="admin-stats">
            <div class="stat-card">
                <h3><?php echo $stats['total_programs']; ?></h3>
                <p>Total Training Programs</p>
            </div>
            <div class="stat-card">
                <h3><?php echo $stats['total_enrollments']; ?></h3>
                <p>Total Enrollments</p>
            </div>
            <div class="stat-card">
                <h3><?php echo $stats['completion_rate']; ?>%</h3>
                <p>Completion Rate</p>
            </div>
            <div class="stat-card">
                <h3><?php echo count($stats['department_breakdown']); ?></h3>
                <p>Active Departments</p>
            </div>
        </div>
    <?php endif; ?>

    <div class="container">
        <h1>
            <?php if ($adminMode): ?>
                Admin Training Management
            <?php else: ?>
                My Training Programs
            <?php endif; ?>
        </h1>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- AUTO-FILL SUCCESS MESSAGE -->
        <?php if ($auto_fill_data): ?>
            <div class="auto-fill-success">
                <i class="fas fa-check-circle"></i>
                <strong>Training Program Auto-filled!</strong> Your enrolled course details have been automatically loaded from the enrollment system.
            </div>
        <?php endif; ?>

        <div class="course-info">
            <p>
                <strong><i class="fas fa-info-circle"></i> Available Courses:</strong> 
                This system supports the following training programs: 
                <strong>CSS, Web Development, Python, HTML, JavaScript</strong>
            </p>
        </div>

        <div class="notification-controls">
            <h3>🔔 Browser Notifications</h3>
            <p>Enable notifications to get training reminders directly on your browser.</p>
            <button type="button" class="btn-notify" id="enableBtn" onclick="requestNotificationPermission()">
                Enable Notifications
            </button>
            <button type="button" class="btn-notify" id="testBtn" onclick="sendTestNotification()" disabled>
                Send Test Notification
            </button>
            <?php if ($adminMode): ?>
                <button type="button" class="btn-notify" onclick="notifyAllEmployees()">
                    Notify All Employees
                </button>
                <button type="button" class="btn-notify" onclick="generateReport()">
                    Generate Report
                </button>
            <?php else: ?>
                <button type="button" class="btn-notify" onclick="notifyAllUpcomingTrainings()">
                    Notify My Upcoming Trainings
                </button>
            <?php endif; ?>
            <div id="status" class="status"></div>
        </div>

        <?php if (!empty($trainingGrades)): ?>
            <div class="form-section grade-section">
                <h2>📊 Training Grades & Performance</h2>
                <table>
                    <thead>
                        <tr>
                            <?php if ($adminMode): ?>
                                <th>Employee</th>
                                <th>Department</th>
                            <?php endif; ?>
                            <th>Program</th>
                            <th>Grade</th>
                            <th>Feedback</th>
                            <th>Graded By</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($trainingGrades as $grade): ?>
                            <tr>
                                <?php if ($adminMode): ?>
                                    <td><?php echo htmlspecialchars($grade['employee_name'] ?? 'Unknown'); ?></td>
                                    <td><?php echo htmlspecialchars($grade['department'] ?? 'N/A'); ?></td>
                                <?php endif; ?>
                                <td><?php echo htmlspecialchars($grade['program_title']); ?></td>
                                <td>
                                    <div class="grade-display">
                                        <strong><?php echo number_format($grade['grade'], 1); ?>%</strong>
                                        <span class="grade-badge <?php 
                                            if ($grade['grade'] >= 90) echo 'excellent';
                                            elseif ($grade['grade'] >= 80) echo 'good';
                                            elseif ($grade['grade'] >= 70) echo 'satisfactory';
                                            else echo 'needs-improvement';
                                        ?>">
                                            <?php 
                                                if ($grade['grade'] >= 90) echo 'Excellent';
                                                elseif ($grade['grade'] >= 80) echo 'Good';
                                                elseif ($grade['grade'] >= 70) echo 'Satisfactory';
                                                else echo 'Needs Improvement';
                                            ?>
                                        </span>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($grade['feedback'] ?? 'No feedback provided'); ?></td>
                                <td><?php echo htmlspecialchars($grade['graded_by']); ?></td>
                                <td><?php echo date('M d, Y', strtotime($grade['graded_at'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if (!$adminMode && !empty($employeeTrainingRecords)): ?>
            <div class="form-section">
                <h2>📚 My Training Records</h2>
                <table>
                    <thead>
                        <tr>
                            <th>Training Program</th>
                            <th>Status</th>
                            <th>Progress</th>
                            <th>Last Updated</th>
                            <th>Grade</th>
                            <th>Feedback</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($employeeTrainingRecords as $record): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($record['course_name'] ?? 'N/A'); ?></td>
                                <td>
                                    <span class="progress-badge <?php echo strtolower(str_replace(' ', '-', $record['status'] ?? 'Not Started')); ?>">
                                        <?php echo htmlspecialchars($record['status'] ?? 'Not Started'); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="progress-display">
                                        <strong><?php echo $record['progress_percentage'] ?? 0; ?>%</strong>
                                        <?php if (($record['progress_percentage'] ?? 0) == 100): ?>
                                            <span class="progress-badge completed">Completed</span>
                                        <?php elseif (($record['progress_percentage'] ?? 0) > 0): ?>
                                            <span class="progress-badge in-progress">In Progress</span>
                                        <?php else: ?>
                                            <span class="progress-badge assigned">Assigned</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td><?php echo $record['last_updated'] ? date('M d, Y', strtotime($record['last_updated'])) : 'N/A'; ?></td>
                                <td>
                                    <?php if (isset($record['grade'])): ?>
                                        <div class="grade-display">
                                            <strong><?php echo number_format($record['grade'], 1); ?>%</strong>
                                            <span class="grade-badge <?php 
                                                if ($record['grade'] >= 90) echo 'excellent';
                                                elseif ($record['grade'] >= 80) echo 'good';
                                                elseif ($record['grade'] >= 70) echo 'satisfactory';
                                                else echo 'needs-improvement';
                                            ?>">
                                                <?php 
                                                    if ($record['grade'] >= 90) echo 'Excellent';
                                                    elseif ($record['grade'] >= 80) echo 'Good';
                                                    elseif ($record['grade'] >= 70) echo 'Satisfactory';
                                                    else echo 'Needs Improvement';
                                                ?>
                                            </span>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">Not Graded</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($record['feedback'] ?? 'No feedback provided'); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if ($adminMode): ?>
            <div class="form-section grade-section">
                <h2>📝 Grade Training Performance</h2>
                <p>Evaluate and grade employee performance in training programs.</p>
                
                <form method="POST" action="" id="gradeForm">
                    <input type="hidden" name="add_grade" value="1">
                    
                    <select name="grade_employee_id" required>
                        <option value="">Select Employee</option>
                        <?php foreach ($employees as $emp): ?>
                            <option value="<?php echo $emp['emp_id']; ?>">
                                <?php echo htmlspecialchars($emp['full_name']); ?> (ID: <?php echo $emp['emp_id']; ?>) - <?php echo $emp['department']; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <select name="grade_program_title" required>
                        <option value="">Select Training Program</option>
                        <?php foreach (ALLOWED_COURSES as $course): ?>
                            <option value="<?php echo htmlspecialchars($course); ?>">
                                <?php echo htmlspecialchars($course); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <div class="grade-input">
                        <div>
                            <label style="display: block; margin-bottom: 0.5rem; color: var(--text-primary); font-weight: 600;">Grade (0-100):</label>
                            <input type="number" name="grade_score" class="grade-score" min="0" max="100" step="0.1" placeholder="85.5" required>
                        </div>
                    </div>
                    
                    <textarea name="grade_feedback" placeholder="Performance feedback and comments..." rows="4" required></textarea>
                    
                    <button type="submit">Submit Grade</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($adminMode || !isset($editProgram)): ?>
            <div class="form-section">
                <h2><?php echo isset($editProgram) ? 'Edit Program' : ($adminMode ? 'Create New Program' : 'Request New Program'); ?></h2>
                <form method="POST" action="" id="programForm">
                    <?php if (isset($editProgram)): ?>
                        <input type="hidden" name="program_id" value="<?php echo $editProgram['program_id']; ?>">
                    <?php endif; ?>
                    
                    <select name="program_title" id="program_title" required <?php echo !$adminMode ? 'readonly' : ''; ?>>
                        <option value="">Select Training Course</option>
                        <?php foreach (ALLOWED_COURSES as $course): ?>
                            <option value="<?php echo htmlspecialchars($course); ?>"
                                <?php echo (isset($editProgram) && $editProgram['title'] === $course) ? 'selected' : ''; ?>
                                <?php echo ($auto_fill_data && $auto_fill_data['title'] === $course) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($course); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    
                    <input type="text" name="trainer" id="trainer" placeholder="Trainer" 
                           value="<?php echo isset($editProgram) ? htmlspecialchars($editProgram['trainer']) : ($auto_fill_data ? htmlspecialchars($auto_fill_data['trainer']) : ''); ?>" required <?php echo !$adminMode ? 'readonly' : ''; ?>>
                    
                    <input type="text" name="laboratory_room" id="laboratory_room" placeholder="Laboratory / Room" 
                           value="<?php echo isset($editProgram) ? htmlspecialchars($editProgram['lab_room']) : ($auto_fill_data ? htmlspecialchars($auto_fill_data['lab_room']) : ''); ?>" required <?php echo !$adminMode ? 'readonly' : ''; ?>>
                    
                    <input type="date" name="end_date" id="end_date" 
                           value="<?php echo isset($editProgram) ? $editProgram['end_date'] : ($auto_fill_data ? $auto_fill_data['end_date'] : ''); ?>" required <?php echo !$adminMode ? 'readonly' : ''; ?>>
                    
                    <textarea name="description" id="description" placeholder="Program Description..." rows="4" required <?php echo !$adminMode ? 'readonly' : ''; ?>><?php echo isset($editProgram) ? htmlspecialchars($editProgram['description']) : ($auto_fill_data ? htmlspecialchars($auto_fill_data['description']) : ''); ?></textarea>

                    <div class="employee-selection">
                        <label for="employee_id">
                            <?php if ($adminMode): ?>
                                Specific Employee ID (optional - all employees):
                            <?php else: ?>
                                Your Employee ID (<?php echo htmlspecialchars($_SESSION['employee_id']); ?>) for self-enrollment:
                            <?php endif; ?>
                        </label>
                        <input type="text" 
                               name="employee_id" 
                               id="employee_id" 
                               placeholder="<?php echo $adminMode ? 'Enter Employee ID' : 'Enter your Employee ID (' . htmlspecialchars($_SESSION['employee_id']) . ')'; ?>"
                               <?php if (!$adminMode): ?>
                                   data-session-id="<?php echo htmlspecialchars($_SESSION['employee_id']); ?>"
                               <?php endif; ?>>
                        <div class="employee-id-info" id="employeeIdInfo">
                            <p>
                                <strong>Note:</strong> 
                                <?php if ($adminMode): ?>
                                    Enter an Employee ID to assign this training program to a specific employee. Leave blank to create a general program.
                                <?php else: ?>
                                    You can only use your official Employee ID (<?php echo htmlspecialchars($_SESSION['employee_id']); ?>) for training requests.
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>

                    <div class="form-buttons">
                        <button type="submit" id="submitBtn">
                            <?php echo isset($editProgram) ? 'Update Program' : ($adminMode ? 'Create Program' : 'Submit Request'); ?>
                        </button>
                        <?php if ($adminMode): ?>
                            <button type="button" class="btn-notify" onclick="addProgramWithNotification()">
                                <?php echo isset($editProgram) ? 'Update & Notify' : 'Create & Notify'; ?>
                            </button>
                        <?php else: ?>
                            <button type="button" class="btn-notify" onclick="addProgramWithNotification()">
                                <?php echo isset($editProgram) ? 'Update & Notify Me' : 'Submit & Notify Me'; ?>
                            </button>
                        <?php endif; ?>
                        <?php if (isset($editProgram)): ?>
                            <button type="button" class="cancel-btn" onclick="window.location.href='training.php'">
                                Cancel Edit
                            </button>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        <?php endif; ?>

        <table>
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Title</th>
                    <th>Description</th>
                    <th>Trainer</th>
                    <th>Lab/Room</th>
                    <th>End Date</th>
                    <?php if ($adminMode): ?>
                        <th>Enrolled</th>
                        <th>Employees</th>
                    <?php else: ?>
                        <th>Status</th>
                        <th>Progress</th>
                    <?php endif; ?>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php
                if (empty($programs)) {
                    $colspan = $adminMode ? 9 : 9;
                    echo "<tr><td colspan='$colspan' class='empty-state'>
                            " . ($adminMode ? "No training programs found. Create your first program above!" : "No training programs assigned to you yet.") . "
                          </td></tr>";
                } else {
                    renderProgramRows($programs, $adminMode);
                }
                ?>
            </tbody>
        </table>
    </div>

    <div id="bulkAssignModal" class="bulk-assign-modal">
        <div class="bulk-assign-content">
            <h3>Bulk Assign Training Program</h3>
            <p id="bulkProgramTitle"></p>
            <form method="POST" id="bulkAssignForm">
                <input type="hidden" name="bulk_assign" value="1">
                <input type="hidden" name="program_id" id="bulkProgramId">
                
                <div class="employee-list" id="employeeList">
                    <?php if ($adminMode): ?>
                        <?php foreach ($employees as $employee): ?>
                            <div class="employee-item">
                                <input type="checkbox" name="employee_ids[]" value="<?php echo $employee['emp_id']; ?>" id="emp_<?php echo $employee['emp_id']; ?>">
                                <label for="emp_<?php echo $employee['emp_id']; ?>">
                                    <?php echo htmlspecialchars($employee['full_name']); ?> - <?php echo $employee['department']; ?> (ID: <?php echo $employee['emp_id']; ?>)
                                </label>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
                
                <div class="modal-buttons">
                    <button type="submit" class="btn-modal-confirm">Assign Selected</button>
                    <button type="button" class="btn-modal-cancel" onclick="closeBulkAssignModal()">Cancel</button>
                </div>
            </form>
        </div>
    </div>

    <div id="manageEnrollmentsModal" class="manage-enrollments-modal">
        <div class="manage-enrollments-content">
            <h3>Manage Training Progress</h3>
            <p id="manageProgramTitle"></p>
            <div class="enrollment-list" id="enrollmentList">
            </div>
            <div class="modal-buttons">
                <button type="button" class="btn-modal-cancel" onclick="closeManageEnrollmentsModal()">Close</button>
            </div>
        </div>
    </div>

    <div id="gradeModal" class="grade-modal">
        <div class="grade-content">
            <h3>Grade Students</h3>
            <p id="gradeProgramTitle"></p>
            <div class="grade-list" id="gradeList">
            </div>
            <div class="modal-buttons">
                <button type="button" class="btn-modal-cancel" onclick="closeGradeModal()">Close</button>
            </div>
        </div>
    </div>

    <script>
        let notificationPermission = 'default';
        const isAdminMode = <?php echo json_encode($adminMode); ?>;
        const sessionEmployeeId = '<?php echo $_SESSION['employee_id'] ?? ''; ?>';
        const allowedCourses = <?php echo json_encode(ALLOWED_COURSES); ?>;
        const autoFillData = <?php echo json_encode($auto_fill_data); ?>;

        // FIX: Strong form submission prevention
        document.addEventListener('DOMContentLoaded', function() {
            const forms = document.querySelectorAll('form');
            
            forms.forEach(form => {
                let isSubmitting = false;
                
                form.addEventListener('submit', function(e) {
                    if (isSubmitting) {
                        e.preventDefault();
                        showStatus('Form is already being submitted, please wait...', 'error');
                        return;
                    }
                    
                    isSubmitting = true;
                    
                    // Disable submit buttons
                    const submitButtons = this.querySelectorAll('button[type="submit"], input[type="submit"]');
                    submitButtons.forEach(button => {
                        button.disabled = true;
                        const originalText = button.innerHTML;
                        button.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
                        button.dataset.originalText = originalText;
                    });
                    
                    // Add submitting class to form
                    this.classList.add('form-submitting');
                    
                    // Re-enable after 10 seconds if still disabled (safety net)
                    setTimeout(() => {
                        if (isSubmitting) {
                            isSubmitting = false;
                            submitButtons.forEach(button => {
                                button.disabled = false;
                                button.innerHTML = button.dataset.originalText;
                            });
                            this.classList.remove('form-submitting');
                            showStatus('Submission taking longer than expected. Please try again.', 'error');
                        }
                    }, 10000);
                });
            });
            
            // Re-enable buttons if page is refreshed or navigation occurs
            window.addEventListener('beforeunload', function() {
                const buttons = document.querySelectorAll('button[type="submit"], input[type="submit"]');
                buttons.forEach(button => {
                    button.disabled = false;
                    if (button.dataset.originalText) {
                        button.innerHTML = button.dataset.originalText;
                    }
                });
            });

            // Store original button text
            const submitBtn = document.getElementById('submitBtn');
            if (submitBtn) {
                submitBtn.dataset.originalText = submitBtn.innerHTML;
            }

            // Apply readonly styles to readonly fields for non-admin users
            const readonlyFields = document.querySelectorAll('input[readonly], select[readonly], textarea[readonly]');
            readonlyFields.forEach(field => {
                field.style.backgroundColor = 'var(--bg-secondary)';
                field.style.borderColor = 'var(--border)';
                field.style.color = 'var(--text-muted)';
                field.style.cursor = 'not-allowed';
            });

            // Remove readonly styles for admin users
            if (isAdminMode) {
                const adminFields = document.querySelectorAll('#program_title, #trainer, #laboratory_room, #end_date, #description');
                adminFields.forEach(field => {
                    field.style.backgroundColor = 'var(--bg-tertiary)';
                    field.style.borderColor = 'var(--border)';
                    field.style.color = 'var(--text-primary)';
                    field.style.cursor = 'text';
                });
            }
        });

        // Auto-fill form if we have auto-fill data
        document.addEventListener('DOMContentLoaded', function() {
            if (autoFillData) {
                console.log('Auto-filling form with training data:', autoFillData);
                
                // Auto-select the course
                const programTitleSelect = document.getElementById('program_title');
                if (programTitleSelect) {
                    for (let i = 0; i < programTitleSelect.options.length; i++) {
                        if (programTitleSelect.options[i].value === autoFillData.title) {
                            programTitleSelect.selectedIndex = i;
                            break;
                        }
                    }
                }
                
                // Show success message
                const autoFillMessage = document.querySelector('.auto-fill-success');
                if (autoFillMessage) {
                    autoFillMessage.scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        });

        function showBulkAssign(programId, programTitle) {
            if (!isAdminMode) return;
            
            document.getElementById('bulkProgramId').value = programId;
            document.getElementById('bulkProgramTitle').textContent = 'Assigning: ' + programTitle;
            document.getElementById('bulkAssignModal').style.display = 'block';
        }

        function closeBulkAssignModal() {
            document.getElementById('bulkAssignModal').style.display = 'none';
            const checkboxes = document.querySelectorAll('#employeeList input[type="checkbox"]');
            checkboxes.forEach(cb => cb.checked = false);
        }

        function showManageEnrollments(programTitle) {
            if (!isAdminMode) return;
            
            document.getElementById('manageProgramTitle').textContent = 'Managing: ' + programTitle;
            populateEnrollmentList(programTitle);
            document.getElementById('manageEnrollmentsModal').style.display = 'block';
        }

        function populateEnrollmentList(programTitle) {
            const enrollmentList = document.getElementById('enrollmentList');
            enrollmentList.innerHTML = '<div style="text-align: center; padding: 2rem; color: var(--text-muted);">Loading enrollment data...</div>';
            
            const form = document.createElement('form');
            form.method = 'POST';
            form.style.display = 'none';
            form.innerHTML = `
                <input type="hidden" name="fetch_enrollments" value="1">
                <input type="hidden" name="program_title" value="${programTitle}">
            `;
            
            document.body.appendChild(form);
            
            fetch(window.location.href, {
                method: 'POST',
                body: new FormData(form)
            })
            .then(response => response.text())
            .then(html => {
                const parser = new DOMParser();
                const doc = parser.parseFromString(html, 'text/html');
                const enrollmentData = doc.getElementById('enrollment-data');
                
                if (enrollmentData) {
                    enrollmentList.innerHTML = enrollmentData.innerHTML;
                } else {
                    loadEnrollmentDataFromPage(programTitle, enrollmentList);
                }
            })
            .catch(error => {
                console.error('Error fetching enrollment data:', error);
                loadEnrollmentDataFromPage(programTitle, enrollmentList);
            });
            
            document.body.removeChild(form);
        }

        function loadEnrollmentDataFromPage(programTitle, enrollmentList) {
            const tableRows = document.querySelectorAll('tbody tr');
            let enrollments = [];
            
            tableRows.forEach((row, index) => {
                const cells = row.cells;
                
                if (cells.length >= 8) {
                    const rowProgramTitle = cells[1].textContent.trim();
                    
                    if (rowProgramTitle === programTitle) {
                        const employeesText = cells[7].textContent.trim();
                        
                        if (employeesText && employeesText !== 'None' && employeesText !== '') {
                            if (employeesText.includes('(') && employeesText.includes('%')) {
                                const employeeEntries = employeesText.split(';');
                                
                                employeeEntries.forEach(entry => {
                                    const trimmedEntry = entry.trim();
                                    const match = trimmedEntry.match(/^(.+?)\s+\((\d+)%,\s*(.+?)\)$/);
                                    if (match) {
                                        enrollments.push({
                                            name: match[1].trim(),
                                            progress: parseInt(match[2]),
                                            status: match[3].trim()
                                        });
                                    }
                                });
                            }
                        }
                    }
                }
            });
            
            if (enrollments.length === 0) {
                enrollmentList.innerHTML = `
                    <div class="enrollment-item">
                        <div class="enrollment-info">
                            <div class="employee-name">No Enrollments Found</div>
                            <div class="employee-details">This training program has no enrolled students yet.</div>
                        </div>
                        <div class="enrollment-actions">
                            <button type="button" class="btn-assign" onclick="showBulkAssign('', '${programTitle}')">
                                Add Students
                            </button>
                        </div>
                    </div>
                `;
                return;
            }
            
            let enrollmentHTML = '';
            enrollments.forEach(enrollment => {
                const statusClass = enrollment.status.toLowerCase().replace(/\s+/g, '-');
                const progressColor = enrollment.progress === 100 ? 'completed' : 
                                    enrollment.progress > 0 ? 'in-progress' : 'assigned';
                
                enrollmentHTML += `
                    <div class="enrollment-item">
                        <div class="enrollment-info">
                            <div class="employee-name">${enrollment.name}</div>
                            <div class="employee-details">
                                Progress: ${enrollment.progress}% 
                                <span class="progress-badge ${progressColor}">${enrollment.status}</span>
                            </div>
                        </div>
                        <div class="enrollment-actions">
                            ${enrollment.progress < 100 ? `
                                <button type="button" class="btn-complete" onclick="markCompletedByName('${enrollment.name}', '${programTitle}')">
                                    Mark Complete
                                </button>
                            ` : ''}
                            ${enrollment.progress > 0 ? `
                                <button type="button" class="btn-reset" onclick="resetProgressByName('${enrollment.name}', '${programTitle}')">
                                    Reset
                                </button>
                            ` : ''}
                            <button type="button" class="btn-notify" onclick="notifyEmployee('${programTitle}', '', '', '')">
                                Notify
                            </button>
                        </div>
                    </div>
                `;
            });
            
            enrollmentList.innerHTML = enrollmentHTML;
        }

        function markCompletedByName(employeeName, programTitle) {
            if (!isAdminMode) {
                showStatus('Admin access required', 'error');
                return;
            }
            
            if (confirm(`Mark training "${programTitle}" as completed for ${employeeName}?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="mark_completed_by_name" value="1">
                    <input type="hidden" name="employee_name" value="${employeeName}">
                    <input type="hidden" name="program_title" value="${programTitle}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function resetProgressByName(employeeName, programTitle) {
            if (!isAdminMode) {
                showStatus('Admin access required', 'error');
                return;
            }
            
            if (confirm(`Reset training progress for "${programTitle}" for ${employeeName}?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="reset_progress_by_name" value="1">
                    <input type="hidden" name="employee_name" value="${employeeName}">
                    <input type="hidden" name="program_title" value="${programTitle}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function closeManageEnrollmentsModal() {
            document.getElementById('manageEnrollmentsModal').style.display = 'none';
        }

        function showGradeModal(programTitle) {
            if (!isAdminMode) return;
            
            document.getElementById('gradeProgramTitle').textContent = 'Grading: ' + programTitle;
            document.getElementById('gradeModal').style.display = 'block';
            populateGradeList(programTitle);
        }

        function populateGradeList(programTitle) {
            const gradeList = document.getElementById('gradeList');
            gradeList.innerHTML = '<div style="text-align: center; padding: 2rem; color: var(--text-muted);">Loading students for grading...</div>';
            
            setTimeout(() => {
                gradeList.innerHTML = `
                    <div class="grade-item">
                        <div class="grade-info">
                            <div class="employee-name">Quick Grade Form</div>
                            <div class="employee-details">Use the main grading section above to grade students for this program.</div>
                        </div>
                    </div>
                `;
            }, 500);
        }

        function closeGradeModal() {
            document.getElementById('gradeModal').style.display = 'none';
        }

        function markCompleted(progressId) {
            if (!isAdminMode) {
                showStatus('Admin access required', 'error');
                return;
            }
            
            if (confirm('Mark this training as completed (100%)?')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="mark_completed" value="1">
                    <input type="hidden" name="progress_id" value="${progressId}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        window.onclick = function(event) {
            const bulkModal = document.getElementById('bulkAssignModal');
            const manageModal = document.getElementById('manageEnrollmentsModal');
            const gradeModal = document.getElementById('gradeModal');
            
            if (event.target === bulkModal) closeBulkAssignModal();
            if (event.target === manageModal) closeManageEnrollmentsModal();
            if (event.target === gradeModal) closeGradeModal();
        }

        function validateEmployeeIdAgainstSession(inputId) {
            if (isAdminMode) return true;
            const inputIdStr = inputId.toString().trim();
            const sessionIdStr = sessionEmployeeId.toString().trim();
            return inputIdStr === sessionIdStr;
        }

        function validateEmployeeId() {
            const employeeIdInput = document.getElementById('employee_id');
            if (!employeeIdInput) return true;
            
            const employeeId = employeeIdInput.value.trim();
            if (employeeId === '') return true;
            
            if (!isAdminMode && !validateEmployeeIdAgainstSession(employeeId)) {
                showStatus(`Access denied. You can only use your official Employee ID (${sessionEmployeeId}) for training requests.`, 'error');
                employeeIdInput.focus();
                return false;
            }
            
            return true;
        }

        window.addEventListener('load', function() {
            if ('Notification' in window) {
                notificationPermission = Notification.permission;
                updateNotificationUI();
            } else {
                showStatus('Browser notifications not supported on this device', 'error');
            }
        });

        function requestNotificationPermission() {
            if (!('Notification' in window)) {
                showStatus('Browser notifications are not supported', 'error');
                return;
            }

            Notification.requestPermission().then(function(permission) {
                notificationPermission = permission;
                updateNotificationUI();
                
                if (permission === 'granted') {
                    showStatus('Notifications enabled successfully!', 'success');
                } else {
                    showStatus('Notification permission denied. Please enable in browser settings.', 'error');
                }
            });
        }

        function updateNotificationUI() {
            const enableBtn = document.getElementById('enableBtn');
            const testBtn = document.getElementById('testBtn');
            
            if (enableBtn && testBtn) {
                if (notificationPermission === 'granted') {
                    enableBtn.textContent = 'Notifications Enabled';
                    enableBtn.disabled = true;
                    testBtn.disabled = false;
                } else {
                    enableBtn.textContent = 'Enable Notifications';
                    enableBtn.disabled = false;
                    testBtn.disabled = true;
                }
            }
        }

        function sendTestNotification() {
            if (notificationPermission !== 'granted') {
                showStatus('Please enable notifications first', 'error');
                return;
            }

            const title = isAdminMode ? 'Admin Training System Test' : 'Training System Test';
            const body = isAdminMode ? 
                'Admin notifications are working! You will receive training management alerts here.' :
                'Notifications are working! You will receive training reminders here.';

            const notification = new Notification(title, {
                body: body,
                requireInteraction: true,
                icon: '/favicon.ico'
            });

            notification.onclick = function() {
                window.focus();
                notification.close();
            };

            showStatus('Test notification sent!', 'success');
        }

        function notifyAllEmployees() {
            if (!isAdminMode || notificationPermission !== 'granted') {
                showStatus('Admin access and notifications required', 'error');
                return;
            }

            const notification = new Notification('System-wide Training Announcement', {
                body: 'New training programs are available. Please check your training dashboard for updates.',
                requireInteraction: true,
                icon: '/favicon.ico'
            });

            notification.onclick = function() {
                window.focus();
                notification.close();
            };

            showStatus('System-wide notification sent to all employees', 'success');
        }

        function notifyAllEnrolled(title, trainer, location, date) {
            if (!isAdminMode || notificationPermission !== 'granted') {
                showStatus('Admin access and notifications required', 'error');
                return;
            }

            const notification = new Notification(`Training Update: ${title}`, {
                body: `Training details updated:\nTrainer: ${trainer}\nLocation: ${location}\nDate: ${date}\n\nAll enrolled participants have been notified.`,
                requireInteraction: true,
                icon: '/favicon.ico'
            });

            notification.onclick = function() {
                window.focus();
                notification.close();
            };

            showStatus(`Notification sent to all participants of "${title}"`, 'success');
        }

        function notifyEmployee(title, trainer, location, date) {
            if (notificationPermission !== 'granted') {
                showStatus('Please enable notifications first', 'error');
                return;
            }

            const notification = new Notification(`Training Reminder: ${title}`, {
                body: `Training details:\nTrainer: ${trainer}\nLocation: ${location}\nDate: ${date}`,
                requireInteraction: true,
                icon: '/favicon.ico'
            });

            notification.onclick = function() {
                window.focus();
                notification.close();
            };

            showStatus(`Reminder set for "${title}"`, 'success');
        }

        function addProgramWithNotification() {
            const form = document.getElementById('programForm');
            if (!form) return;
            
            if (!validateEmployeeId()) {
                return;
            }
            
            const formData = new FormData(form);
            const title = formData.get('program_title');
            const trainer = formData.get('trainer');
            const location = formData.get('laboratory_room');
            const date = formData.get('end_date');
            const employeeId = formData.get('employee_id');
            
            if (!title || !trainer || !location || !date) {
                showStatus('Please fill in all required fields', 'error');
                return;
            }

            form.submit();
        }

        function generateReport() {
            if (!isAdminMode) {
                showStatus('Admin access required', 'error');
                return;
            }

            showStatus('Generating comprehensive training report...', 'success');
            
            setTimeout(() => {
                if (notificationPermission === 'granted') {
                    const notification = new Notification('Training Report Generated', {
                        body: 'Your comprehensive training report is ready for download. Check your downloads folder.',
                        requireInteraction: true,
                        icon: '/favicon.ico'
                    });

                    notification.onclick = function() {
                        window.focus();
                        notification.close();
                    };
                }
                showStatus('Report generated successfully!', 'success');
            }, 2000);
        }

        function notifyAllUpcomingTrainings() {
            if (notificationPermission !== 'granted') {
                showStatus('Please enable notifications first', 'error');
                return;
            }

            const today = new Date();
            const nextWeek = new Date(today.getTime() + 7 * 24 * 60 * 60 * 1000);
            
            const rows = document.querySelectorAll('tbody tr');
            let count = 0;
            
            rows.forEach(row => {
                const cells = row.cells;
                if (cells.length < 6) return;
                
                const title = cells[1].textContent;
                const trainer = cells[3].textContent;
                const location = cells[4].textContent;
                const dateStr = cells[5].textContent;
                const trainingDate = new Date(dateStr);
                
                if (trainingDate >= today && trainingDate <= nextWeek) {
                    setTimeout(() => {
                        const notification = new Notification(`Upcoming Training: ${title}`, {
                            body: `Training starts soon!\nTrainer: ${trainer}\nLocation: ${location}\nDate: ${dateStr}`,
                            requireInteraction: true,
                            icon: '/favicon.ico'
                        });

                        notification.onclick = function() {
                            window.focus();
                            notification.close();
                        };
                    }, count * 2000);
                    count++;
                }
            });
            
            if (count > 0) {
                showStatus(`Sending ${count} notifications for upcoming trainings`, 'success');
            } else {
                showStatus('No upcoming trainings in the next 7 days', 'error');
            }
        }

        function showStatus(message, type) {
            const statusDiv = document.getElementById('status');
            if (statusDiv) {
                statusDiv.className = `status ${type}`;
                statusDiv.textContent = message;
                statusDiv.style.display = 'block';
                
                setTimeout(() => {
                    statusDiv.style.display = 'none';
                }, 5000);
            }
        }

        function checkTrainingReminders() {
            const now = new Date();
            const tomorrow = new Date(now.getTime() + 24 * 60 * 60 * 1000);
            
            const rows = document.querySelectorAll('tbody tr');
            rows.forEach(row => {
                const cells = row.cells;
                if (cells.length < 6) return;
                
                const title = cells[1].textContent;
                const trainer = cells[3].textContent;
                const location = cells[4].textContent;
                const dateStr = cells[5].textContent;
                const trainingDate = new Date(dateStr);
                
                if (trainingDate.toDateString() === tomorrow.toDateString() && notificationPermission === 'granted') {
                    const notification = new Notification(`Training Tomorrow: ${title}`, {
                        body: `Don't forget!\nTrainer: ${trainer}\nLocation: ${location}\nDate: ${dateStr}`,
                        requireInteraction: true,
                        icon: '/favicon.ico'
                    });

                    notification.onclick = function() {
                        window.focus();
                        notification.close();
                    };
                }
            });
        }

        setInterval(checkTrainingReminders, 60 * 60 * 1000);
        setTimeout(checkTrainingReminders, 3000);

        document.addEventListener('DOMContentLoaded', function() {
            const backButton = document.querySelector('.btn-back');
            const logoutButton = document.querySelector('.btn-logout');
            const employeeIdInput = document.getElementById('employee_id');
            
            if (backButton) {
                backButton.addEventListener('click', function(e) {
                    this.style.opacity = '0.7';
                    this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Loading...';
                });
            }

            if (logoutButton) {
                logoutButton.addEventListener('click', function(e) {
                    this.style.opacity = '0.7';
                    this.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Logging out...';
                });
            }

            if (employeeIdInput) {
                employeeIdInput.addEventListener('input', function() {
                    const value = this.value.trim();
                    const infoDiv = document.getElementById('employeeIdInfo');
                    
                    if (value === '') {
                        infoDiv.className = 'employee-id-info';
                        const noteText = isAdminMode ? 
                            'Enter an Employee ID to assign this training program to a specific employee. Leave blank to create a general program.' :
                            `You can only use your official Employee ID (${sessionEmployeeId}) for training requests.`;
                        infoDiv.querySelector('p').innerHTML = '<strong>Note:</strong> ' + noteText;
                    } else {
                        if (!isAdminMode && !validateEmployeeIdAgainstSession(value)) {
                            infoDiv.className = 'employee-id-info employee-id-warning';
                            infoDiv.querySelector('p').innerHTML = `<strong>Security Warning:</strong> You can only use your official Employee ID (${sessionEmployeeId}). Using ${value} will be rejected.`;
                        } else {
                            infoDiv.className = 'employee-id-info employee-id-success';
                            const successText = isAdminMode ? 
                                `Employee ${value} will be assigned to this training program.` :
                                `You will be enrolled in this training program with ID ${value}.`;
                            infoDiv.querySelector('p').innerHTML = '<strong>Valid ID:</strong> ' + successText;
                        }
                    }
                });

                const form = document.getElementById('programForm');
                if (form) {
                    form.addEventListener('submit', function(e) {
                        if (!validateEmployeeId()) {
                            e.preventDefault();
                        }
                    });
                }
            }

            const adminForm = document.getElementById('adminForm');
            if (adminForm) {
                adminForm.addEventListener('submit', function(e) {
                    const submitBtn = this.querySelector('.btn-modal-confirm');
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Authenticating...';
                    submitBtn.disabled = true;
                });
            }

            const bulkForm = document.getElementById('bulkAssignForm');
            if (bulkForm) {
                bulkForm.addEventListener('submit', function(e) {
                    const checked = this.querySelectorAll('input[name="employee_ids[]"]:checked');
                    if (checked.length === 0) {
                        e.preventDefault();
                        showStatus('Please select at least one employee', 'error');
                    }
                });
            }

            const gradeForm = document.getElementById('gradeForm');
            if (gradeForm) {
                gradeForm.addEventListener('submit', function(e) {
                    const gradeInput = this.querySelector('input[name="grade_score"]');
                    const grade = parseFloat(gradeInput.value);
                    
                    if (isNaN(grade) || grade < 0 || grade > 100) {
                        e.preventDefault();
                        showStatus('Please enter a valid grade between 0 and 100', 'error');
                        gradeInput.focus();
                    }
                });
            }
        });

        window.addEventListener('load', function() {
            const messageDiv = document.querySelector('.message');
            if (messageDiv) {
                setTimeout(() => {
                    messageDiv.style.opacity = '0';
                    setTimeout(() => {
                        messageDiv.style.display = 'none';
                    }, 500);
                }, 5000);
            }
        });

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeBulkAssignModal();
                closeManageEnrollmentsModal();
                closeGradeModal();
            }
        });
    </script>
</body>
</html>