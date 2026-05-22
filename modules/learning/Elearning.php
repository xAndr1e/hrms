<?php
session_start();
if (!isset($_SESSION['employee_id'])) {
    header("Location: http://localhost/HRMS/modules/learning/login.php");
    exit();
}

// Debug mode - remove in production
error_reporting(E_ALL);
ini_set('display_errors', 1);

include "db.php";
include_once "admin_config.php";

// Input validation function
function validateInput($data) {
    if (empty($data)) return $data;
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data);
    return $data;
}

// Check database connection
if ($conn->connect_error) {
    die("Database connection failed: " . $conn->connect_error);
}

// $isAdmin is already set by admin_config.php - Maria Santos (ID: 1001) is automatically admin
$currentEmployeeId = $_SESSION['employee_id'] ?? '';

// ===== NEW: Database-based Pre-Training Materials Storage =====
// Create pre-training materials table if not exists
$createTableSQL = "CREATE TABLE IF NOT EXISTS lad_pretraining_materials (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_key VARCHAR(50) NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT,
    material_type VARCHAR(50) NOT NULL,
    duration VARCHAR(50),
    content_url TEXT,
    file_path VARCHAR(500),
    created_by VARCHAR(100),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_category (category_key),
    INDEX idx_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";

if (!$conn->query($createTableSQL)) {
    error_log("Error creating pre-training materials table: " . $conn->error);
}

// Initialize session tracking
if (!isset($_SESSION['pretraining_materials'])) {
    $_SESSION['pretraining_materials'] = [];
}

// ===== Course Categories Structure =====
$course_categories = [
    'css' => [
        'title' => 'CSS Fundamentals',
        'icon' => '🎨',
        'color' => '#264de4',
        'description' => 'Learn CSS styling, layouts, and responsive design'
    ],
    'javascript' => [
        'title' => 'JavaScript Programming',
        'icon' => '⚡',
        'color' => '#f7df1e',
        'description' => 'Master JavaScript fundamentals and advanced concepts'
    ],
    'html' => [
        'title' => 'HTML Mastery',
        'icon' => '🌐',
        'color' => '#e34c26',
        'description' => 'HTML5, semantic markup, and web standards'
    ],
    'webdev' => [
        'title' => 'Web Development',
        'icon' => '💻',
        'color' => '#61dafb',
        'description' => 'Full-stack web development techniques'
    ],
    'python' => [
        'title' => 'Python Programming',
        'icon' => '🐍',
        'color' => '#3776ab',
        'description' => 'Python programming from basics to advanced'
    ]
];

// ===== NEW: Handle Add Pre-Training Material =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_pretraining_material']) && $isAdmin) {
    try {
        $category_key = validateInput($_POST['category_key']);
        $title = validateInput($_POST['title']);
        $description = validateInput($_POST['description']);
        $material_type = validateInput($_POST['material_type']);
        $duration = validateInput($_POST['duration']);
        $content_url = validateInput($_POST['content_url'] ?? '');
        $created_by = $_SESSION['username'] ?? 'Admin';
        
        // Save to database
        $stmt = $conn->prepare("INSERT INTO lad_pretraining_materials 
            (category_key, title, description, material_type, duration, content_url, created_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?)");
        
        if ($stmt) {
            $stmt->bind_param("sssssss", $category_key, $title, $description, $material_type, $duration, $content_url, $created_by);
            
            if ($stmt->execute()) {
                $new_id = $stmt->insert_id;
                
                // Also store in session for immediate display
                $new_material = [
                    'id' => $new_id,
                    'title' => $title,
                    'description' => $description,
                    'material_type' => $material_type,
                    'duration' => $duration,
                    'content_url' => $content_url,
                    'file_path' => '',
                    'created_by' => $created_by,
                    'created_at' => date('Y-m-d H:i:s')
                ];
                
                if (!isset($_SESSION['pretraining_materials'][$category_key])) {
                    $_SESSION['pretraining_materials'][$category_key] = [];
                }
                
                $_SESSION['pretraining_materials'][$category_key][] = $new_material;
                $pretraining_msg = "✅ Pre-training material added successfully!";
            } else {
                throw new Exception("Database error: " . $stmt->error);
            }
            $stmt->close();
        } else {
            throw new Exception("Failed to prepare statement");
        }
    } catch (Exception $e) {
        error_log("Pre-training material error: " . $e->getMessage());
        $pretraining_msg = "Error adding material: " . $e->getMessage();
    }
}

// ===== NEW: Handle Delete Pre-Training Material =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_pretraining_id']) && $isAdmin) {
    $delete_id = intval($_POST['delete_pretraining_id']);
    $category_key = validateInput($_POST['category_key']);
    
    try {
        // Delete from database
        $stmt = $conn->prepare("DELETE FROM lad_pretraining_materials WHERE id = ?");
        $stmt->bind_param("i", $delete_id);
        
        if ($stmt->execute()) {
            // Also remove from session
            if (isset($_SESSION['pretraining_materials'][$category_key])) {
                foreach ($_SESSION['pretraining_materials'][$category_key] as $index => $material) {
                    if (isset($material['id']) && $material['id'] == $delete_id) {
                        array_splice($_SESSION['pretraining_materials'][$category_key], $index, 1);
                        break;
                    }
                }
            }
            $pretraining_msg = "✅ Pre-training material deleted successfully!";
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Delete pre-training material error: " . $e->getMessage());
        $pretraining_msg = "Error deleting material: " . $e->getMessage();
    }
}

// ===== NEW: Handle Edit Pre-Training Material =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_pretraining_material']) && $isAdmin) {
    $material_id = intval($_POST['material_id']);
    $category_key = validateInput($_POST['category_key']);
    $title = validateInput($_POST['title']);
    $description = validateInput($_POST['description']);
    $material_type = validateInput($_POST['material_type']);
    $duration = validateInput($_POST['duration']);
    $content_url = validateInput($_POST['content_url'] ?? '');
    
    try {
        // Update in database
        $stmt = $conn->prepare("UPDATE lad_pretraining_materials 
            SET category_key = ?, title = ?, description = ?, material_type = ?, duration = ?, content_url = ?, updated_at = CURRENT_TIMESTAMP 
            WHERE id = ?");
        $stmt->bind_param("ssssssi", $category_key, $title, $description, $material_type, $duration, $content_url, $material_id);
        
        if ($stmt->execute()) {
            // Also update session
            foreach ($_SESSION['pretraining_materials'] as $cat_key => &$materials) {
                foreach ($materials as &$material) {
                    if (isset($material['id']) && $material['id'] == $material_id) {
                        $material['title'] = $title;
                        $material['description'] = $description;
                        $material['material_type'] = $material_type;
                        $material['duration'] = $duration;
                        $material['content_url'] = $content_url;
                        $material['updated_at'] = date('Y-m-d H:i:s');
                        break 2;
                    }
                }
            }
            $pretraining_msg = "✅ Pre-training material updated successfully!";
        }
        $stmt->close();
    } catch (Exception $e) {
        error_log("Edit pre-training material error: " . $e->getMessage());
        $pretraining_msg = "Error updating material: " . $e->getMessage();
    }
}

// ===== Load Pre-Training Materials from Database =====
function loadPretrainingMaterials($conn, $course_categories) {
    $materials = [];
    
    // Load from database
    $stmt = $conn->prepare("SELECT * FROM lad_pretraining_materials ORDER BY created_at DESC");
    if ($stmt) {
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            $category_key = $row['category_key'];
            if (!isset($materials[$category_key])) {
                $materials[$category_key] = [];
            }
            $materials[$category_key][] = $row;
        }
        $stmt->close();
    }
    
    // Ensure all categories exist in the array
    foreach ($course_categories as $key => $category) {
        if (!isset($materials[$key])) {
            $materials[$key] = [];
        }
    }
    
    return $materials;
}

// Load materials from database
$pretraining_materials_db = loadPretrainingMaterials($conn, $course_categories);

// Merge with session materials (session takes precedence for newly added items)
foreach ($pretraining_materials_db as $category => $materials) {
    if (!isset($_SESSION['pretraining_materials'][$category])) {
        $_SESSION['pretraining_materials'][$category] = [];
    }
    
    // Add database materials that aren't already in session
    foreach ($materials as $db_material) {
        $found = false;
        foreach ($_SESSION['pretraining_materials'][$category] as $session_material) {
            if (isset($session_material['id']) && $session_material['id'] == $db_material['id']) {
                $found = true;
                break;
            }
        }
        if (!$found) {
            $_SESSION['pretraining_materials'][$category][] = $db_material;
        }
    }
}

// ===== Get material for editing =====
$edit_material = null;
if (isset($_GET['edit_material']) && $isAdmin) {
    $edit_id = intval($_GET['edit_material']);
    
    foreach ($_SESSION['pretraining_materials'] as $category => $materials) {
        foreach ($materials as $material) {
            if (isset($material['id']) && $material['id'] == $edit_id) {
                $edit_material = $material;
                $edit_material['category_key'] = $category;
                break 2;
            }
        }
    }
}

// ===== Track Pre-Training Material Views =====
if (!isset($_SESSION['pre_training_views'])) {
    $_SESSION['pre_training_views'] = [];
}

if (isset($_GET['view_pre_training'])) {
    $material_id = intval($_GET['material_id'] ?? 0);
    
    // Find material in session storage
    foreach ($_SESSION['pretraining_materials'] as $category => $materials) {
        foreach ($materials as $material) {
            if (isset($material['id']) && $material['id'] == $material_id) {
                // Track views
                if (!isset($_SESSION['pre_training_views'][$material_id])) {
                    $_SESSION['pre_training_views'][$material_id] = [
                        'title' => $material['title'] ?? 'Unknown Material',
                        'category' => $course_categories[$category]['title'] ?? $category,
                        'viewed_at' => date('Y-m-d H:i:s'),
                        'view_count' => 1
                    ];
                } else {
                    $_SESSION['pre_training_views'][$material_id]['view_count']++;
                }
                
                // Redirect to content URL if available
                if (!empty($material['content_url']) && $material['content_url'] != '#') {
                    header("Location: " . $material['content_url']);
                    exit;
                } else {
                    $pre_training_msg = "📚 Now viewing: " . ($material['title'] ?? 'Material');
                }
                break 2;
            }
        }
    }
}

// ===== Helper Functions for Gap Notes Management =====
function getLinkedCoursesFromNotes($gap_notes) {
    // Extract linked courses from gap notes format: [LINKED_COURSE:course_id:course_title]
    preg_match_all('/\[LINKED_COURSE:(\d+):([^\]]+)\]/', $gap_notes, $matches);
    $courses = [];
    for ($i = 0; $i < count($matches[1]); $i++) {
        $courses[] = [
            'course_id' => $matches[1][$i],
            'course_title' => $matches[2][$i]
        ];
    }
    return $courses;
}

function addLinkedCourseToNotes($gap_notes, $course_id, $course_title) {
    // Add linked course tag to gap notes
    $tag = "[LINKED_COURSE:{$course_id}:{$course_title}]";
    if (strpos($gap_notes, $tag) === false) {
        return $gap_notes . "\n" . $tag;
    }
    return $gap_notes;
}

// ===== NEW: Link Course to Skill Gap (Stored in gap_notes) =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['link_course_to_gap']) && $isAdmin) {
    $gap_id = intval($_POST['gap_id']);
    $course_id = intval($_POST['course_id']);
    
    try {
        // Get course title
        $course_stmt = $mysqli->prepare("SELECT course_title FROM lad_elearning WHERE course_id = ?");
        $course_stmt->bind_param("i", $course_id);
        $course_stmt->execute();
        $course_result = $course_stmt->get_result();
        $course_data = $course_result->fetch_assoc();
        $course_title = $course_data['course_title'] ?? 'Unknown Course';
        $course_stmt->close();
        
        // Get existing gap notes
        $gap_stmt = $mysqli->prepare("SELECT gap_notes FROM lad_skillsgap_analysis WHERE skillsgap_id = ?");
        $gap_stmt->bind_param("i", $gap_id);
        $gap_stmt->execute();
        $gap_result = $gap_stmt->get_result();
        $gap_data = $gap_result->fetch_assoc();
        $existing_notes = $gap_data['gap_notes'] ?? '';
        $gap_stmt->close();
        
        // Add course link to notes
        $updated_notes = addLinkedCourseToNotes($existing_notes, $course_id, $course_title);
        
        // Update gap notes
        $update_stmt = $mysqli->prepare("UPDATE lad_skillsgap_analysis SET gap_notes = ? WHERE skillsgap_id = ?");
        $update_stmt->bind_param("si", $updated_notes, $gap_id);
        $update_stmt->execute();
        $update_stmt->close();
        
        $admin_msg = "Course '{$course_title}' linked to skill gap successfully!";
    } catch (Exception $e) {
        error_log("Link course to gap error: " . $e->getMessage());
        $admin_msg = "Error linking course to gap: " . $e->getMessage();
    }
}

// ===== NEW: Recommend Courses Based on Skills Gap =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['recommend_courses']) && $isAdmin) {
    $gap_id = intval($_POST['recommend_gap_id']);
    
    try {
        // Get gap details
        $gap_stmt = $mysqli->prepare("SELECT skill_name, employee_id FROM lad_skillsgap_analysis WHERE skillsgap_id = ?");
        $gap_stmt->bind_param("i", $gap_id);
        $gap_stmt->execute();
        $gap_result = $gap_stmt->get_result();
        $gap_data = $gap_result->fetch_assoc();
        $skill_keyword = $gap_data['skill_name'] ?? '';
        $gap_stmt->close();
        
        // Find matching courses
        $search_pattern = "%{$skill_keyword}%";
        $course_search = $mysqli->prepare("
            SELECT course_id, course_title, description, level 
            FROM lad_elearning 
            WHERE (course_title LIKE ? OR description LIKE ?) 
            AND status = 'Active'
        ");
        $course_search->bind_param("ss", $search_pattern, $search_pattern);
        $course_search->execute();
        $recommended_courses = $course_search->get_result()->fetch_all(MYSQLI_ASSOC);
        $course_search->close();
    } catch (Exception $e) {
        error_log("Recommend courses error: " . $e->getMessage());
        $admin_msg = "Error recommending courses: " . $e->getMessage();
    }
}

// ===== Enhanced Course Completion with Gap Update =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_mark_complete']) && $isAdmin) {
    $course_id = intval($_POST['course_id']);
    $employee_id = intval($_POST['employee_id']);
    $completion_date = validateInput($_POST['completion_date']);
    $score = floatval($_POST['score']);
    
    try {
        // Get employee name from em_employee table
        $emp_stmt = $mysqli->prepare("
            SELECT employee_id, TRIM(CONCAT(IFNULL(first_name,''), ' ', IFNULL(middle,''), ' ', IFNULL(last_name,''))) as full_name 
            FROM em_employee 
            WHERE employee_id = ?
        ");
        $emp_stmt->bind_param("i", $employee_id);
        $emp_stmt->execute();
        $emp_result = $emp_stmt->get_result();
        
        if ($emp_data = $emp_result->fetch_assoc()) {
            $employee_name = $emp_data['full_name'];
            
            // Get course title
            $course_stmt = $mysqli->prepare("SELECT course_title FROM lad_elearning WHERE course_id = ?");
            $course_stmt->bind_param("i", $course_id);
            $course_stmt->execute();
            $course_result = $course_stmt->get_result();
            $course_data = $course_result->fetch_assoc();
            $course_title = $course_data['course_title'] ?? 'Unknown Course';
            $course_stmt->close();
            
            // NEW: Find skill gaps that have this course linked
            $gap_search = $mysqli->prepare("
                SELECT skillsgap_id, skill_name, current_level, required_level, gap_notes
                FROM lad_skillsgap_analysis
                WHERE employee_id = ? AND gap_notes LIKE ?
            ");
            $search_pattern = "%[LINKED_COURSE:{$course_id}:%";
            $gap_search->bind_param("is", $employee_id, $search_pattern);
            $gap_search->execute();
            $gap_result = $gap_search->get_result();
            
            $gaps_updated = 0;
            while ($gap_row = $gap_result->fetch_assoc()) {
                $completion_note = "\n[COMPLETED:" . $completion_date . "] Training: " . $course_title . " (Score: " . $score . "%)";
                $updated_notes = $gap_row['gap_notes'] . $completion_note;
                
                // Update current level if score is high
                $new_level = $gap_row['current_level'];
                if ($score >= 90) {
                    $new_level = $gap_row['required_level'];
                } elseif ($score >= 75) {
                    $new_level = 'Advanced';
                } elseif ($score >= 60) {
                    $new_level = 'Intermediate';
                }
                
                $update_gap = $mysqli->prepare("UPDATE lad_skillsgap_analysis SET gap_notes = ?, current_level = ? WHERE skillsgap_id = ?");
                $update_gap->bind_param("ssi", $updated_notes, $new_level, $gap_row['skillsgap_id']);
                $update_gap->execute();
                $update_gap->close();
                $gaps_updated++;
            }
            $gap_search->close();
            
            // Add to performance report
            $completion_note = "[E-Learning] " . $employee_name . " completed '" . $course_title . "' on " . $completion_date . " (Score: " . $score . "%)";
            if ($gaps_updated > 0) {
                $completion_note .= " - Updated {$gaps_updated} skill gap(s)";
            }
            
            $check_stmt = $mysqli->prepare("SELECT id, comments FROM pm_evaluations WHERE employee_name = ? ORDER BY id DESC LIMIT 1");
            $check_stmt->bind_param("i", $employee_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                $eval_row = $check_result->fetch_assoc();
                $eval_id = $eval_row['id'];
                $existing_comments = $eval_row['comments'];
                $new_comments = $existing_comments . "\n" . $completion_note;
                
                $update_stmt = $mysqli->prepare("UPDATE pm_evaluations SET comments = ? WHERE id = ?");
                $update_stmt->bind_param("si", $new_comments, $eval_id);
                $update_stmt->execute();
                $update_stmt->close();
            } else {
                $position = 'N/A';
                $department = 'N/A';
                $punctuality = 'Good';
                $performance = 'Good';
                $teamwork = 'Good';
                $total_score = 0;
                $average_score = 0.00;
                
                $insert_stmt = $mysqli->prepare("INSERT INTO pm_evaluations (employee_name, position, department, punctuality, performance, teamwork, comments, total_score, average_score) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $insert_stmt->bind_param("issssssid", $employee_id, $position, $department, $punctuality, $performance, $teamwork, $completion_note, $total_score, $average_score);
                $insert_stmt->execute();
                $insert_stmt->close();
            }
            $check_stmt->close();
            
            $admin_msg = "Course completion recorded for {$employee_name}! " . ($gaps_updated > 0 ? "{$gaps_updated} skill gap(s) automatically updated." : "");
        } else {
            $admin_msg = "Error: Employee not found!";
        }
        $emp_stmt->close();
    } catch (Exception $e) {
        error_log("Mark course complete error: " . $e->getMessage());
        $admin_msg = "Error marking course complete: " . $e->getMessage();
    }
}

// ===== Existing code continues... =====
if (!isset($_SESSION['viewed_courses'])) {
    $_SESSION['viewed_courses'] = [];
}

if (isset($_GET['view_course'])) {
    $course_id = intval($_GET['view_course']);
    
    $course_stmt = $mysqli->prepare("SELECT course_title, content_link FROM lad_elearning WHERE course_id = ?");
    $course_stmt->bind_param("i", $course_id);
    $course_stmt->execute();
    $course_result = $course_stmt->get_result();
    $course_data = $course_result->fetch_assoc();
    $course_stmt->close();
    
    if (!isset($_SESSION['viewed_courses'][$course_id])) {
        $_SESSION['viewed_courses'][$course_id] = [
            'title' => $course_data['course_title'],
            'viewed_at' => date('Y-m-d H:i:s'),
            'view_count' => 1
        ];
    } else {
        $_SESSION['viewed_courses'][$course_id]['view_count']++;
    }
    
    if ($course_data['content_link']) {
        header("Location: " . $course_data['content_link']);
        exit;
    }
}

// ===== Handle Add Material =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_material']) && $isAdmin) {
    $title = validateInput($_POST['title']);
    $description = validateInput($_POST['description']);
    $content_type = validateInput($_POST['content_type']);
    $duration = intval($_POST['duration_minutes']);
    $level = validateInput($_POST['level']);
    $instructor = validateInput($_POST['instructor_name']);
    $release_date = validateInput($_POST['release_date']);
    $expiry_date = validateInput($_POST['expiry_date']);
    $status = 'Active';

    $content_link = '';
    if (isset($_FILES['material_file']) && $_FILES['material_file']['error'] === UPLOAD_ERR_OK) {
        $allowed_types = ['pdf', 'doc', 'docx', 'mp4', 'jpg', 'png', 'ppt', 'pptx'];
        $file_extension = strtolower(pathinfo($_FILES['material_file']['name'], PATHINFO_EXTENSION));
        
        if (!in_array($file_extension, $allowed_types)) {
            $admin_msg = "Error: File type not allowed. Allowed types: " . implode(', ', $allowed_types);
        } else {
            $uploadDir = 'uploads/';
            if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);
            $fileName = uniqid() . '_' . basename($_FILES['material_file']['name']);
            $filePath = $uploadDir . $fileName;
            
            if (move_uploaded_file($_FILES['material_file']['tmp_name'], $filePath)) {
                $content_link = $filePath;
            }
        }
    }

    try {
        $stmt = $mysqli->prepare("INSERT INTO lad_elearning (course_title, description, content_type, content_link, duration_minutes, level, instructor_name, release_date, expiry_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssssisssss", $title, $description, $content_type, $content_link, $duration, $level, $instructor, $release_date, $expiry_date, $status);
        $stmt->execute();
        
        // Get the newly created course ID
        $new_course_id = $mysqli->insert_id;
        $stmt->close();
        
        // Automatically create a job entry and send as screening if description has questions
        if (!empty($description)) {
            // Create automatic job entry
            $job_title = "Screening for: " . $title;
            $job_department = "E-Learning Assessment";
            $job_description = "Automatically generated screening from e-learning material";
            $posting_date = date('Y-m-d');
            $closing_date = date('Y-m-d', strtotime('+30 days'));
            
            $job_stmt = $mysqli->prepare("INSERT INTO rao_job_postings (title, department, description, posted_date, application_deadline) VALUES (?, ?, ?, ?, ?)");
            $job_stmt->bind_param("sssss", $job_title, $job_department, $job_description, $posting_date, $closing_date);
            $job_stmt->execute();
            $auto_job_id = $mysqli->insert_id;
            $job_stmt->close();
            
            // Parse description into questions and add to screening
            $questions = array_filter(array_map('trim', explode("\n", $description)));
            $questions_added = 0;
            
            foreach ($questions as $question) {
                if (!empty($question) && strlen($question) > 10) { // Only add substantial lines as questions
                    $insert = $mysqli->prepare("INSERT INTO rao_screening_questions (job_id, question) VALUES (?, ?)");
                    $insert->bind_param("is", $auto_job_id, $question);
                    $insert->execute();
                    $insert->close();
                    $questions_added++;
                }
            }
            
            if ($questions_added > 0) {
                $admin_msg = "Material added successfully! Auto-created Job ID: {$auto_job_id} with {$questions_added} screening questions.";
            } else {
                $admin_msg = "Material added successfully! (No screening questions generated - description needs line-separated questions)";
            }
        } else {
            $admin_msg = "Material added successfully!";
        }
        
        header("Location: Elearning.php");
        exit;
    } catch (Exception $e) {
        error_log("Add material error: " . $e->getMessage());
        $admin_msg = "Error adding material: " . $e->getMessage();
    }
}

// ===== Handle Delete Material =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id']) && $isAdmin) {
    $delete_id = intval($_POST['delete_id']);
    
    try {
        $res = $mysqli->query("SELECT content_link FROM lad_elearning WHERE course_id = $delete_id");
        if ($row = $res->fetch_assoc()) {
            if (!empty($row['content_link']) && file_exists($row['content_link'])) {
                unlink($row['content_link']);
            }
        }
        $mysqli->query("DELETE FROM lad_elearning WHERE course_id = $delete_id");
        header("Location: Elearning.php");
        exit;
    } catch (Exception $e) {
        error_log("Delete material error: " . $e->getMessage());
        $admin_msg = "Error deleting material: " . $e->getMessage();
    }
}

// ===== Bulk Add Completion Records =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_add_completion']) && $isAdmin) {
    $employee_id = intval($_POST['bulk_employee_id']);
    $course_ids = validateInput($_POST['bulk_course_ids']);
    $completion_date = validateInput($_POST['bulk_completion_date']);
    
    try {
        // Get employee name from em_employee table
        $emp_stmt = $mysqli->prepare("
            SELECT employee_id, TRIM(CONCAT(IFNULL(first_name,''), ' ', IFNULL(middle,''), ' ', IFNULL(last_name,''))) as full_name 
            FROM em_employee 
            WHERE employee_id = ?
        ");
        $emp_stmt->bind_param("i", $employee_id);
        $emp_stmt->execute();
        $emp_result = $emp_stmt->get_result();
        
        if ($emp_data = $emp_result->fetch_assoc()) {
            $employee_name = $emp_data['full_name'];
            
            $course_id_array = array_map('trim', explode(',', $course_ids));
            $completion_notes = "";
            
            foreach ($course_id_array as $cid) {
                if (is_numeric($cid)) {
                    $course_stmt = $mysqli->prepare("SELECT course_title FROM lad_elearning WHERE course_id = ?");
                    $course_stmt->bind_param("i", $cid);
                    $course_stmt->execute();
                    $course_result = $course_stmt->get_result();
                    if ($course_row = $course_result->fetch_assoc()) {
                        $completion_notes .= "[E-Learning] Completed: " . $course_row['course_title'] . " on " . $completion_date . "\n";
                    }
                    $course_stmt->close();
                }
            }
            
            $check_stmt = $mysqli->prepare("SELECT id, comments FROM pm_evaluations WHERE employee_name = ? ORDER BY id DESC LIMIT 1");
            $check_stmt->bind_param("i", $employee_id);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                $eval_row = $check_result->fetch_assoc();
                $eval_id = $eval_row['id'];
                $existing_comments = $eval_row['comments'];
                $new_comments = $existing_comments . "\n" . $completion_notes;
                
                $update_stmt = $mysqli->prepare("UPDATE pm_evaluations SET comments = ? WHERE id = ?");
                $update_stmt->bind_param("si", $new_comments, $eval_id);
                $update_stmt->execute();
                $update_stmt->close();
            } else {
                $position = 'N/A';
                $department = 'N/A';
                $punctuality = 'Good';
                $performance = 'Good';
                $teamwork = 'Good';
                $total_score = 0;
                $average_score = 0.00;
                
                $insert_stmt = $mysqli->prepare("INSERT INTO pm_evaluations (employee_name, position, department, punctuality, performance, teamwork, comments, total_score, average_score) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $insert_stmt->bind_param("issssssid", $employee_id, $position, $department, $punctuality, $performance, $teamwork, $completion_notes, $total_score, $average_score);
                $insert_stmt->execute();
                $insert_stmt->close();
            }
            $check_stmt->close();
            
            $admin_msg = "Bulk completion records added for $employee_name!";
        } else {
            $admin_msg = "Error: Employee not found!";
        }
        $emp_stmt->close();
    } catch (Exception $e) {
        error_log("Bulk completion error: " . $e->getMessage());
        $admin_msg = "Error adding bulk completions: " . $e->getMessage();
    }
}

// ===== Send e-learning exam as screening (Manual override) =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['manual_send_screening']) && $isAdmin) {
    $exam_material_id = intval($_POST['exam_material_id']);
    $job_id = intval($_POST['manual_job_id']);

    try {
        $stmt = $mysqli->prepare("SELECT description FROM lad_elearning WHERE course_id = ?");
        $stmt->bind_param("i", $exam_material_id);
        $stmt->execute();
        $stmt->bind_result($exam_desc);
        $stmt->fetch();
        $stmt->close();

        $questions = array_filter(array_map('trim', explode("\n", $exam_desc)));
        $questions_added = 0;

        foreach ($questions as $question) {
            if (!empty($question) && strlen($question) > 10) {
                $insert = $mysqli->prepare("INSERT INTO rao_screening_questions (job_id, question) VALUES (?, ?)");
                $insert->bind_param("is", $job_id, $question);
                $insert->execute();
                $insert->close();
                $questions_added++;
            }
        }
        $admin_msg = "Added {$questions_added} screening questions to Job ID: {$job_id}";
    } catch (Exception $e) {
        error_log("Manual screening error: " . $e->getMessage());
        $admin_msg = "Error adding screening questions: " . $e->getMessage();
    }
}

// ===== Fetch Materials =====
$materials = [];
$res = $conn->query("SELECT * FROM lad_elearning ORDER BY created_at DESC");
while ($row = $res->fetch_assoc()) {
    $materials[] = $row;
}

// ===== Fetch Skills Gaps =====
$skill_gaps = [];
if ($isAdmin) {
    $gaps_query = "
        SELECT sg.*, 
               TRIM(CONCAT(IFNULL(ee.first_name,''), ' ', IFNULL(ee.middle,''), ' ', IFNULL(ee.last_name,''))) as employee_full_name,
               ee.employee_id
        FROM lad_skillsgap_analysis sg
        LEFT JOIN em_employee ee ON sg.employee_id = ee.employee_id
        ORDER BY sg.analysis_date DESC
    ";
    $gaps_result = $mysqli->query($gaps_query);
    if ($gaps_result) {
        while ($gap_row = $gaps_result->fetch_assoc()) {
            $skill_gaps[] = $gap_row;
        }
    }
}

// ===== Fetch All Employees from em_employee table =====
$employees = [];
if ($isAdmin) {
    $sql = "
        SELECT 
            employee_id AS emp_id, 
            TRIM(CONCAT(IFNULL(first_name,''), ' ', IFNULL(middle,''), ' ', IFNULL(last_name,''))) AS full_name,
            position,
            department,
            status AS type
        FROM em_employee 
        ORDER BY full_name
    ";
    
    $empRes = $mysqli->query($sql);
    if ($empRes) {
        while ($empRow = $empRes->fetch_assoc()) {
            $employees[] = $empRow;
        }
    }
}

$viewed_count = count($_SESSION['viewed_courses'] ?? []);
$total_views = 0;
foreach (($_SESSION['viewed_courses'] ?? []) as $view_data) {
    $total_views += $view_data['view_count'] ?? 0;
}

$pre_training_views_count = count($_SESSION['pre_training_views'] ?? []);
$total_pre_training_views = 0;
foreach (($_SESSION['pre_training_views'] ?? []) as $view_data) {
    $total_pre_training_views += $view_data['view_count'] ?? 0;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>E-Learning Management</title>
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
      --accent-light: rgba(0, 217, 255, 0.1);
      --secondary: #6c5ce7;
      --secondary-hover: #5f4dd1;
      --border: #3a3a5c;
      --shadow: rgba(0, 0, 0, 0.5);
    }
    
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }

    body {
      background: var(--bg-primary);
      color: var(--text-primary);
      font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
      line-height: 1.6;
      min-height: 100vh;
    }

    .container {
      max-width: 1600px;
      margin: 0 auto;
      padding: 20px;
    }

    .header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 30px;
      padding: 20px 0;
      border-bottom: 2px solid var(--border);
    }

    .header h1 {
      color: var(--accent);
      font-size: 2.2rem;
      font-weight: 700;
    }

    .back-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 12px 20px;
      background: var(--bg-card);
      color: var(--accent);
      text-decoration: none;
      border-radius: 8px;
      border: 1px solid var(--border);
      transition: all 0.3s ease;
      font-weight: 500;
    }

    .back-btn:hover {
      background: var(--accent-light);
      border-color: var(--accent);
    }

    .user-info {
        background: var(--bg-tertiary);
        padding: 15px 20px;
        border-radius: 8px;
        border: 1px solid var(--border);
        margin-bottom: 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .user-details {
        color: var(--text-secondary);
    }

    .role-badge {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
    }

    .role-admin {
        background: linear-gradient(135deg, var(--accent), var(--secondary));
        color: var(--text-primary);
    }

    .role-employee {
        background: rgba(255, 165, 2, 0.2);
        color: var(--warning);
        border: 1px solid var(--warning);
    }

    .section {
      background: var(--bg-card);
      padding: 25px;
      border-radius: 10px;
      margin-bottom: 25px;
      border: 1px solid var(--border);
      box-shadow: 0 4px 15px var(--shadow);
    }

    .section-title {
      color: var(--accent);
      font-size: 1.4rem;
      margin-bottom: 20px;
      font-weight: 600;
    }

    .form-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
      gap: 16px;
      margin-bottom: 20px;
    }

    input, textarea, select {
      width: 100%;
      padding: 11px 14px;
      background: var(--bg-secondary);
      border: 1px solid var(--border);
      border-radius: 8px;
      color: var(--text-primary);
      font-size: 14px;
      transition: all 0.3s ease;
    }

    input:focus, textarea:focus, select:focus {
      outline: none;
      border-color: var(--accent);
      background: var(--bg-tertiary);
      box-shadow: 0 0 0 3px var(--accent-light);
    }

    textarea {
      min-height: 100px;
      resize: vertical;
      font-family: inherit;
    }

    .btn {
      padding: 11px 22px;
      border: none;
      border-radius: 8px;
      font-size: 14px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s ease;
      text-decoration: none;
      display: inline-flex;
      align-items: center;
      gap: 8px;
    }

    .btn-primary {
      background: linear-gradient(135deg, var(--accent), var(--secondary));
      color: white;
    }

    .btn-primary:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 20px rgba(0, 217, 255, 0.3);
    }

    .btn-secondary {
      background: var(--secondary);
      color: white;
    }

    .btn-secondary:hover {
      background: var(--secondary-hover);
      transform: translateY(-2px);
    }

    .btn-accent {
      background: var(--accent);
      color: var(--bg-primary);
    }

    .btn-accent:hover {
      background: var(--accent-hover);
      transform: translateY(-2px);
    }

    .btn-sm {
      padding: 8px 14px;
      font-size: 12px;
    }

    .btn-danger {
      background: #e74c3c;
      color: white;
    }

    .btn-danger:hover {
      background: #c0392b;
    }

    .btn-warning {
      background: #f39c12;
      color: white;
    }

    .btn-warning:hover {
      background: #e67e22;
    }

    .table-container {
      background: var(--bg-card);
      border-radius: 10px;
      overflow: hidden;
      border: 1px solid var(--border);
      box-shadow: 0 4px 15px var(--shadow);
      margin-bottom: 25px;
    }

    table {
      width: 100%;
      border-collapse: collapse;
    }

    th {
      background: var(--bg-secondary);
      color: var(--accent);
      padding: 14px;
      text-align: left;
      font-weight: 600;
      border-bottom: 1px solid var(--border);
      font-size: 13px;
    }

    td {
      padding: 14px;
      border-bottom: 1px solid var(--border);
      color: var(--text-secondary);
    }

    tr:hover {
      background: var(--bg-tertiary);
    }

    .badge {
      display: inline-block;
      padding: 5px 12px;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
    }

    .badge-critical {
      background: rgba(0, 217, 255, 0.15);
      color: var(--accent);
    }

    .badge-moderate {
      background: rgba(108, 92, 231, 0.15);
      color: var(--secondary);
    }

    .badge-minor {
      background: rgba(108, 92, 231, 0.1);
      color: var(--text-muted);
    }

    .linked-courses {
      background: var(--bg-tertiary);
      padding: 8px;
      border-radius: 6px;
      margin-top: 6px;
      font-size: 12px;
    }

    .linked-courses span {
      display: inline-block;
      background: var(--accent-light);
      color: var(--accent);
      padding: 2px 8px;
      border-radius: 12px;
      margin-right: 4px;
      margin-bottom: 4px;
    }

    .message {
      padding: 12px 14px;
      border-radius: 8px;
      margin-bottom: 20px;
      border: 1px solid var(--border);
    }

    .message-success {
      background: var(--accent-light);
      color: var(--accent);
      border-color: var(--accent);
    }

    .message-info {
      background: rgba(108, 92, 231, 0.1);
      color: var(--secondary);
      border-color: var(--secondary);
    }

    .info-box {
      background: var(--bg-secondary);
      color: var(--text-secondary);
      padding: 14px;
      border-radius: 8px;
      border: 1px solid var(--border);
      margin-bottom: 20px;
      font-size: 13px;
    }

    .recommended-item {
      background: var(--bg-secondary);
      padding: 14px;
      border-radius: 8px;
      margin-bottom: 10px;
      border-left: 3px solid var(--secondary);
    }

    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 16px;
      margin-bottom: 25px;
    }

    .stat-card {
      background: var(--bg-card);
      padding: 20px;
      border-radius: 10px;
      border: 1px solid var(--border);
      text-align: center;
    }

    .stat-number {
      color: var(--accent);
      font-size: 2.2rem;
      font-weight: 700;
      margin-bottom: 8px;
    }

    .stat-label {
      color: var(--text-muted);
      font-size: 13px;
    }

    /* Pre-Training Categories Styles */
    .categories-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
      gap: 20px;
      margin-bottom: 30px;
    }

    .category-card {
      background: var(--bg-card);
      border-radius: 12px;
      padding: 25px;
      border: 1px solid var(--border);
      transition: all 0.3s ease;
      position: relative;
      overflow: hidden;
    }

    .category-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
    }

    .category-header {
      display: flex;
      align-items: center;
      gap: 15px;
      margin-bottom: 20px;
    }

    .category-icon {
      font-size: 2.5rem;
      width: 70px;
      height: 70px;
      border-radius: 50%;
      display: flex;
      align-items: center;
      justify-content: center;
      background: var(--bg-secondary);
    }

    .category-title {
      color: var(--text-primary);
      font-size: 1.3rem;
      font-weight: 600;
      margin-bottom: 5px;
    }

    .category-stats {
      color: var(--text-muted);
      font-size: 0.9rem;
    }

    .materials-list {
      display: flex;
      flex-direction: column;
      gap: 12px;
    }

    .material-item {
      background: var(--bg-tertiary);
      padding: 15px;
      border-radius: 8px;
      border-left: 4px solid;
      transition: all 0.2s ease;
      position: relative;
    }

    .material-item:hover {
      background: var(--bg-secondary);
      transform: translateX(5px);
    }

    .material-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      gap: 10px;
      margin-bottom: 8px;
    }

    .material-title {
      color: var(--text-primary);
      font-weight: 600;
      font-size: 0.95rem;
      flex: 1;
    }

    .material-meta {
      display: flex;
      gap: 10px;
      font-size: 0.8rem;
      color: var(--text-muted);
    }

    .material-type {
      background: rgba(0, 217, 255, 0.2);
      color: var(--accent);
      padding: 2px 8px;
      border-radius: 12px;
      font-size: 0.75rem;
    }

    .material-description {
      color: var(--text-secondary);
      font-size: 0.85rem;
      line-height: 1.4;
    }

    .material-actions {
      display: flex;
      gap: 8px;
      margin-top: 10px;
    }

    .view-btn {
      background: transparent;
      color: var(--accent);
      border: 1px solid var(--accent);
      padding: 6px 12px;
      border-radius: 6px;
      font-size: 0.8rem;
      cursor: pointer;
      transition: all 0.2s ease;
      text-decoration: none;
      display: inline-block;
    }

    .view-btn:hover {
      background: var(--accent);
      color: var(--bg-primary);
    }

    .pre-training-stats {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
      gap: 15px;
      margin-bottom: 20px;
    }

    .pre-training-stat {
      background: var(--bg-tertiary);
      padding: 15px;
      border-radius: 8px;
      text-align: center;
      border: 1px solid var(--border);
    }

    .pre-training-stat .number {
      color: var(--accent);
      font-size: 1.8rem;
      font-weight: 700;
      display: block;
    }

    .pre-training-stat .label {
      color: var(--text-muted);
      font-size: 0.9rem;
    }

    .admin-actions {
      position: absolute;
      top: 15px;
      right: 15px;
      display: flex;
      gap: 5px;
    }

    .fade-in {
      animation: fadeInUp 0.5s ease forwards;
    }

    @keyframes fadeInUp {
      from {
        opacity: 0;
        transform: translateY(15px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    @media (max-width: 768px) {
      .header {
        flex-direction: column;
        gap: 16px;
        align-items: flex-start;
      }
      .form-grid {
        grid-template-columns: 1fr;
      }
      .stats-grid {
        grid-template-columns: 1fr;
      }
      .categories-grid {
        grid-template-columns: 1fr;
      }
      .pre-training-stats {
        grid-template-columns: 1fr;
      }
      th, td {
        padding: 10px;
      }
      .category-header {
        flex-direction: column;
        text-align: center;
      }
      .admin-actions {
        position: static;
        margin-top: 10px;
        justify-content: flex-end;
      }
    }
  </style>
</head>
<body>
  <div class="container">
    <div class="header fade-in">
      <h1>🎓 E-Learning Management</h1>
      <a href="http://localhost/HRMS/modules/learning/employee_dashboard.php" class="back-btn">
        ← Back to Dashboard
      </a>
    </div>

    <!-- User Info Section -->
    <div class="user-info fade-in">
        <div class="user-details">
            <strong>Logged in as:</strong> <?= htmlspecialchars($_SESSION['username'] ?? 'Employee') ?> 
            (ID: <?= htmlspecialchars($currentEmployeeId) ?>) | 
            <strong>Position:</strong> <?= htmlspecialchars($_SESSION['position'] ?? 'Not Set') ?>
        </div>
        <div style="display: flex; align-items: center; gap: 15px;">
            <span class="role-badge <?= $isAdmin ? 'role-admin' : 'role-employee' ?>">
                <?= $isAdmin ? 'Administrator' : 'Employee' ?>
            </span>
        </div>
    </div>

    <?php if(isset($admin_msg)): ?>
      <div class="message message-success fade-in">✅ <?= htmlspecialchars($admin_msg) ?></div>
    <?php endif; ?>

    <?php if(isset($pretraining_msg)): ?>
      <div class="message message-success fade-in"><?= htmlspecialchars($pretraining_msg) ?></div>
    <?php endif; ?>

    <?php if(isset($pre_training_msg)): ?>
      <div class="message message-info fade-in">📚 <?= htmlspecialchars($pre_training_msg) ?></div>
    <?php endif; ?>

    <?php if($isAdmin): ?>
      <div class="info-box fade-in">
        ℹ️ <strong>Skills Gap Integration Active:</strong> Link courses to skill gaps and track progress. Course links are stored in the gap_notes field.
      </div>
    <?php endif; ?>

    <!-- NEW: Pre-Training Materials Section -->
    <div class="section fade-in">
      <h3 class="section-title">📖 Pre-Training Learning Materials</h3>
      <p style="color: var(--text-secondary); margin-bottom: 20px;">
        Review these materials before your virtual training sessions to get the most out of your learning experience.
      </p>

      <?php if(!$isAdmin): ?>
      <div class="pre-training-stats fade-in">
        <div class="pre-training-stat">
          <span class="number"><?= $pre_training_views_count ?></span>
          <span class="label">Materials Viewed</span>
        </div>
        <div class="pre-training-stat">
          <span class="number"><?= $total_pre_training_views ?></span>
          <span class="label">Total Views</span>
        </div>
        <div class="pre-training-stat">
          <span class="number"><?= count($course_categories) ?></span>
          <span class="label">Categories</span>
        </div>
      </div>
      <?php endif; ?>

      <div class="categories-grid">
        <?php foreach ($course_categories as $category_key => $category): ?>
          <div class="category-card fade-in" style="border-left: 4px solid <?= $category['color'] ?>;">
            <div class="category-header">
              <div class="category-icon" style="background: <?= $category['color'] ?>20; border: 2px solid <?= $category['color'] ?>;">
                <?= $category['icon'] ?>
              </div>
              <div>
                <div class="category-title"><?= $category['title'] ?></div>
                <div class="category-stats">
                  <?= count($_SESSION['pretraining_materials'][$category_key] ?? []) ?> learning materials
                </div>
              </div>
            </div>
            
            <div class="materials-list">
              <?php if (isset($_SESSION['pretraining_materials'][$category_key]) && count($_SESSION['pretraining_materials'][$category_key]) > 0): ?>
                <?php foreach ($_SESSION['pretraining_materials'][$category_key] as $material): ?>
                  <?php if (isset($material['title'])): ?>
                  <div class="material-item" style="border-left-color: <?= $category['color'] ?>;">
                    <div class="material-header">
                      <div class="material-title"><?= htmlspecialchars($material['title'] ?? 'Untitled') ?></div>
                      <div class="material-meta">
                        <span class="material-type"><?= htmlspecialchars($material['material_type'] ?? 'tutorial') ?></span>
                        <span><?= htmlspecialchars($material['duration'] ?? 'N/A') ?></span>
                      </div>
                    </div>
                    <div class="material-description">
                      <?= htmlspecialchars($material['description'] ?? 'No description available') ?>
                    </div>
                    <div class="material-actions">
                      <a href="?view_pre_training=1&material_id=<?= $material['id'] ?? 0 ?>" 
                         class="view-btn">
                         <?php 
                         $material_type = $material['material_type'] ?? 'tutorial';
                         if ($material_type === 'video'): ?>▶️
                         <?php elseif ($material_type === 'interactive'): ?>🎮
                         <?php else: ?>📖
                         <?php endif; ?>
                         Review Material
                      </a>
                      <?php if ($isAdmin): ?>
                        <a href="?edit_material=<?= $material['id'] ?? 0 ?>" class="btn btn-sm btn-warning">✏️ Edit</a>
                        <form method="POST" style="display: inline;">
                          <input type="hidden" name="delete_pretraining_id" value="<?= $material['id'] ?? 0 ?>">
                          <input type="hidden" name="category_key" value="<?= $category_key ?>">
                          <button type="submit" class="btn btn-sm btn-danger" onclick="return confirm('Delete this material?')">🗑️ Delete</button>
                        </form>
                      <?php endif; ?>
                    </div>
                    <?php if ($isAdmin && isset($material['created_by'])): ?>
                      <div style="font-size: 0.7rem; color: var(--text-muted); margin-top: 5px;">
                        Created by <?= htmlspecialchars($material['created_by']) ?> on <?= htmlspecialchars($material['created_at'] ?? 'Unknown date') ?>
                      </div>
                    <?php endif; ?>
                  </div>
                  <?php endif; ?>
                <?php endforeach; ?>
              <?php else: ?>
                <div style="text-align: center; padding: 20px; color: var(--text-muted);">
                  No materials available yet.
                  <?php if ($isAdmin): ?>
                    <br><small>Add materials using the form below.</small>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <?php if($isAdmin): ?>
    <!-- NEW: Add Pre-Training Material Form -->
    <div class="section fade-in">
      <h3 class="section-title">➕ <?= $edit_material ? 'Edit' : 'Add' ?> Pre-Training Material</h3>
      <form method="POST" enctype="multipart/form-data">
        <?php if ($edit_material): ?>
          <input type="hidden" name="material_id" value="<?= $edit_material['id'] ?? '' ?>">
          <input type="hidden" name="edit_pretraining_material" value="1">
        <?php else: ?>
          <input type="hidden" name="add_pretraining_material" value="1">
        <?php endif; ?>
        
        <div class="form-grid">
          <select name="category_key" required>
            <option value="">Select Category</option>
            <?php foreach ($course_categories as $key => $cat): ?>
              <option value="<?= $key ?>" <?= (($edit_material['category_key'] ?? '') == $key) ? 'selected' : '' ?>>
                <?= htmlspecialchars($cat['title']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          
          <input type="text" name="title" placeholder="Material Title" 
                 value="<?= htmlspecialchars($edit_material['title'] ?? '') ?>" required>
          
          <select name="material_type" required>
            <option value="">Select Type</option>
            <option value="video" <?= (($edit_material['material_type'] ?? '') == 'video') ? 'selected' : '' ?>>Video</option>
            <option value="interactive" <?= (($edit_material['material_type'] ?? '') == 'interactive') ? 'selected' : '' ?>>Interactive</option>
            <option value="tutorial" <?= (($edit_material['material_type'] ?? '') == 'tutorial') ? 'selected' : '' ?>>Tutorial</option>
            <option value="reading" <?= (($edit_material['material_type'] ?? '') == 'reading') ? 'selected' : '' ?>>Reading</option>
          </select>
          
          <input type="text" name="duration" placeholder="Duration (e.g., 15 min)" 
                 value="<?= htmlspecialchars($edit_material['duration'] ?? '') ?>" required>
        </div>
        
        <textarea name="description" placeholder="Material Description" required><?= htmlspecialchars($edit_material['description'] ?? '') ?></textarea>
        
        <div class="form-grid">
          <input type="url" name="content_url" placeholder="Content URL (optional)" 
                 value="<?= htmlspecialchars($edit_material['content_url'] ?? '') ?>">
        </div>
        
        <div class="info-box">
          💡 <strong>Tip:</strong> You can link to YouTube videos, online tutorials, PDFs, or any web-based learning content.
        </div>
        
        <button type="submit" class="btn btn-primary">
          <?= $edit_material ? '✏️ Update Material' : '➕ Add Material' ?>
        </button>
        
        <?php if ($edit_material): ?>
          <a href="Elearning.php" class="btn btn-secondary">Cancel Edit</a>
        <?php endif; ?>
      </form>
    </div>

    <!-- Skills Gap Overview -->
    <div class="section fade-in">
      <h3 class="section-title">📊 Skills Gap Analysis Overview</h3>
      <?php if (count($skill_gaps) > 0): ?>
      <div class="table-container">
        <table>
          <thead>
            <tr>
              <th>Employee</th>
              <th>Skill</th>
              <th>Current</th>
              <th>Required</th>
              <th>Gap Level</th>
              <th>Linked Courses</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($skill_gaps as $gap): ?>
              <?php
                $current = strtolower($gap['current_level'] ?? '');
                $required = strtolower($gap['required_level'] ?? '');
                $gap_severity = 'minor';
                if ($current == 'beginner' && ($required == 'advanced' || $required == 'expert')) {
                  $gap_severity = 'critical';
                } elseif ($current == 'intermediate' && $required == 'expert') {
                  $gap_severity = 'moderate';
                }
                
                $linked = getLinkedCoursesFromNotes($gap['gap_notes'] ?? '');
              ?>
              <tr>
                <td><?= htmlspecialchars($gap['employee_full_name']) ?></td>
                <td><strong><?= htmlspecialchars($gap['skill_name']) ?></strong></td>
                <td><?= htmlspecialchars($gap['current_level'] ?? 'N/A') ?></td>
                <td><?= htmlspecialchars($gap['required_level'] ?? 'N/A') ?></td>
                <td>
                  <span class="badge badge-<?= $gap_severity ?>">
                    <?= strtoupper($gap_severity) ?>
                  </span>
                </td>
                <td>
                  <?php if (count($linked) > 0): ?>
                    <div class="linked-courses">
                      <?php foreach ($linked as $lc): ?>
                        <span>📚 <?= htmlspecialchars($lc['course_title']) ?></span>
                      <?php endforeach; ?>
                    </div>
                  <?php else: ?>
                    <span style="color: var(--text-muted); font-size: 12px;">No courses linked</span>
                  <?php endif; ?>
                </td>
                <td>
                  <form method="POST" style="display: inline;">
                    <input type="hidden" name="recommend_gap_id" value="<?= $gap['skillsgap_id'] ?>">
                    <button type="submit" name="recommend_courses" class="btn btn-sm" style="background: var(--secondary); color: white;">
                      🔍 Find Courses
                    </button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php else: ?>
        <div class="info-box" style="background: rgba(243, 156, 18, 0.2); border-color: #f39c12;">
          ⚠️ No skill gaps found. Add skill gap analysis data to start linking courses.
        </div>
      <?php endif; ?>
    </div>

    <!-- Recommended Courses (if search was performed) -->
    <?php if (isset($recommended_courses) && count($recommended_courses) > 0): ?>
    <div class="section fade-in">
      <h3 class="section-title">💡 Recommended Courses for "<?= htmlspecialchars($skill_keyword) ?>"</h3>
      <?php foreach ($recommended_courses as $rec): ?>
        <div class="recommended-item">
          <strong><?= htmlspecialchars($rec['course_title']) ?></strong> 
          <span style="color: var(--text-muted);">(<?= htmlspecialchars($rec['level']) ?>)</span>
          <p style="margin-top: 5px; color: var(--text-secondary); font-size: 13px;">
            <?= htmlspecialchars(substr($rec['description'], 0, 150)) ?>...
          </p>
          <form method="POST" style="margin-top: 10px;">
            <input type="hidden" name="gap_id" value="<?= $gap_id ?>">
            <input type="hidden" name="course_id" value="<?= $rec['course_id'] ?>">
            <button type="submit" name="link_course_to_gap" class="btn btn-sm" style="background: #27ae60; color: white;">
              🔗 Link to Gap
            </button>
          </form>
        </div>
      <?php endforeach; ?>
    </div>
    <?php elseif (isset($recommended_courses)): ?>
    <div class="section fade-in">
      <h3 class="section-title">💡 Course Recommendations</h3>
      <div class="info-box" style="background: rgba(243, 156, 18, 0.2); border-color: #f39c12;">
        ⚠️ No courses found matching "<?= htmlspecialchars($skill_keyword) ?>". Try adding courses with related keywords in title or description.
      </div>
    </div>
    <?php endif; ?>

    <!-- Link Course to Skill Gap -->
    <div class="section fade-in">
      <h3 class="section-title">🔗 Link Course to Skill Gap</h3>
      <form method="POST">
        <div class="form-grid">
          <select name="gap_id" required>
            <option value="">Select Skill Gap</option>
            <?php foreach ($skill_gaps as $gap): ?>
              <option value="<?= $gap['skillsgap_id'] ?>">
                <?= htmlspecialchars($gap['employee_full_name']) ?> - <?= htmlspecialchars($gap['skill_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <select name="course_id" required>
            <option value="">Select Course</option>
            <?php foreach ($materials as $mat): ?>
              <option value="<?= $mat['course_id'] ?>">
                <?= htmlspecialchars($mat['course_title']) ?> (<?= htmlspecialchars($mat['level']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" name="link_course_to_gap" class="btn" style="background: #27ae60; color: white;">
          🔗 Create Link
        </button>
      </form>
    </div>

    <!-- Mark Course Completion (Enhanced with Gap Tracking) -->
    <div class="section fade-in">
      <h3 class="section-title">✓ Mark Course Completion & Update Skills</h3>
      <div class="info-box" style="background: rgba(155, 89, 182, 0.2); border-color: #9b59b6;">
        💡 <strong>Smart Update:</strong> When you mark a course as completed, the system automatically updates any linked skill gaps for that employee!
      </div>
      <form method="POST">
        <div class="form-grid">
          <select name="employee_id" required>
            <option value="">Select Employee</option>
            <?php foreach ($employees as $emp): ?>
              <option value="<?= $emp['emp_id'] ?>">
                <?= htmlspecialchars($emp['full_name']) ?> - <?= htmlspecialchars($emp['position']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <select name="course_id" required>
            <option value="">Select Course</option>
            <?php foreach ($materials as $mat): ?>
              <option value="<?= $mat['course_id'] ?>">
                <?= htmlspecialchars($mat['course_title']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <input type="date" name="completion_date" value="<?= date('Y-m-d') ?>" required>
          <input type="number" name="score" placeholder="Score (%)" min="0" max="100" step="0.01" value="100" required>
        </div>
        <button type="submit" name="admin_mark_complete" class="btn" style="background: #27ae60; color: white;">
          ✓ Mark Complete & Update Gaps
        </button>
      </form>
      <div style="margin-top: 15px; padding: 12px; background: var(--bg-tertiary); border-radius: 8px; font-size: 13px;">
        <strong>Score-based Level Updates:</strong><br>
        • 90-100%: Achieves required level<br>
        • 75-89%: Advanced level<br>
        • 60-74%: Intermediate level<br>
        • Below 60%: No level change
      </div>
    </div>

    <!-- Bulk Add Completions -->
    <div class="section fade-in">
      <h3 class="section-title">📋 Bulk Add Completions</h3>
      <form method="POST">
        <div class="form-grid">
          <select name="bulk_employee_id" required>
            <option value="">Select Employee</option>
            <?php foreach ($employees as $emp): ?>
              <option value="<?= $emp['emp_id'] ?>">
                <?= htmlspecialchars($emp['full_name']) ?> - <?= htmlspecialchars($emp['position']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <input type="text" name="bulk_course_ids" placeholder="Course IDs (comma-separated, e.g., 1,2,3)" required>
          <input type="date" name="bulk_completion_date" value="<?= date('Y-m-d') ?>" required>
        </div>
        <button type="submit" name="bulk_add_completion" class="btn" style="background: #f39c12; color: white;">
          📋 Bulk Add
        </button>
      </form>
    </div>

    <!-- Add New Learning Material -->
    <div class="section fade-in">
      <h3 class="section-title">➕ Add New Learning Material</h3>
      <form method="POST" enctype="multipart/form-data">
        <div class="form-grid">
          <input type="text" name="title" placeholder="Material Title" required>
          <input type="text" name="content_type" placeholder="Content Type (PDF, Video, etc.)" required>
          <input type="number" name="duration_minutes" placeholder="Duration (minutes)">
          <select name="level" required>
            <option value="">Select Level</option>
            <option value="Beginner">Beginner</option>
            <option value="Intermediate">Intermediate</option>
            <option value="Advanced">Advanced</option>
            <option value="Expert">Expert</option>
          </select>
          <input type="text" name="instructor_name" placeholder="Instructor Name">
          <input type="date" name="release_date" placeholder="Release Date">
          <input type="date" name="expiry_date" placeholder="Expiry Date">
          <input type="file" name="material_file" required>
        </div>
        <textarea name="description" placeholder="Material Description / Screening Questions (one question per line for automatic screening generation)..." required></textarea>
        <div class="info-box" style="background: rgba(155, 89, 182, 0.2); border-color: #9b59b6; margin-top: 15px;">
          💡 <strong>Auto-Screening:</strong> When you add material, a job posting is automatically created with screening questions from your description (each line becomes a question). You can also manually send to existing jobs below.
        </div>
        <button type="submit" name="add_material" class="btn btn-primary">
          ➕ Add Material & Auto-Generate Screening
        </button>
      </form>
    </div>

    <?php endif; ?>

    <?php if(!$isAdmin): ?>
    <!-- Employee stats and activity sections -->
    <div class="stats-grid fade-in" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin-bottom: 30px;">
      <div style="background: var(--bg-card); padding: 25px; border-radius: 12px; border: 1px solid var(--border); text-align: center;">
        <h3 style="color: var(--accent); font-size: 2rem; margin-bottom: 10px;"><?= $viewed_count ?></h3>
        <p style="color: var(--text-secondary);">Courses Viewed</p>
      </div>
      <div style="background: var(--bg-card); padding: 25px; border-radius: 12px; border: 1px solid var(--border); text-align: center;">
        <h3 style="color: var(--accent); font-size: 2rem; margin-bottom: 10px;"><?= $total_views ?></h3>
        <p style="color: var(--text-secondary);">Total Views</p>
      </div>
      <div style="background: var(--bg-card); padding: 25px; border-radius: 12px; border: 1px solid var(--border); text-align: center;">
        <h3 style="color: var(--accent); font-size: 2rem; margin-bottom: 10px;"><?= count($materials) ?></h3>
        <p style="color: var(--text-secondary);">Available Courses</p>
      </div>
    </div>

    <!-- Employee View History -->
    <?php if ($viewed_count > 0): ?>
    <div class="table-container fade-in">
      <div style="background: var(--bg-tertiary); padding: 15px; border-radius: 8px; margin: 20px;">
        <h4 style="color: var(--accent); margin-bottom: 10px;">📚 Your Learning Activity</h4>
        <?php foreach ($_SESSION['viewed_courses'] as $cid => $view_data): ?>
          <div style="padding: 8px; border-bottom: 1px solid var(--border); font-size: 0.9rem;">
            <strong><?= htmlspecialchars($view_data['title']) ?></strong><br>
            <small style="color: var(--text-muted);">Viewed: <?= htmlspecialchars($view_data['viewed_at']) ?> | Total views: <?= $view_data['view_count'] ?></small>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Pre-Training View History -->
    <?php if ($pre_training_views_count > 0): ?>
    <div class="table-container fade-in">
      <div style="background: var(--bg-tertiary); padding: 15px; border-radius: 8px; margin: 20px;">
        <h4 style="color: var(--accent); margin-bottom: 10px;">📖 Your Pre-Training Activity</h4>
        <?php foreach ($_SESSION['pre_training_views'] as $view_key => $view_data): ?>
          <div style="padding: 8px; border-bottom: 1px solid var(--border); font-size: 0.9rem;">
            <strong><?= htmlspecialchars($view_data['title']) ?></strong><br>
            <small style="color: var(--text-muted);">
              Category: <?= htmlspecialchars($view_data['category']) ?> | 
              Viewed: <?= htmlspecialchars($view_data['viewed_at']) ?> | 
              Total views: <?= $view_data['view_count'] ?>
            </small>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>
    <?php endif; ?>

    <!-- E-Learning Materials Table -->
    <div class="table-container fade-in">
      <h3 class="section-title" style="padding: 20px 20px 0;">📚 E-Learning Materials</h3>
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Title</th>
            <th>Level</th>
            <th>Duration</th>
            <th>Instructor</th>
            <th>File</th>
            <th>Status</th>
            <?php if($isAdmin): ?>
            <th>Actions</th>
            <?php endif; ?>
          </tr>
        </thead>
        <tbody>
          <?php if (count($materials) > 0): ?>
            <?php foreach ($materials as $material): ?>
              <tr>
                <td><?= htmlspecialchars($material['course_id']) ?></td>
                <td>
                  <strong><?= htmlspecialchars($material['course_title']) ?></strong>
                  <div style="font-size: 12px; color: var(--text-muted); margin-top: 5px;">
                    <?= htmlspecialchars(substr($material['description'], 0, 80)) ?><?= strlen($material['description']) > 80 ? '...' : '' ?>
                  </div>
                </td>
                <td>
                  <span class="badge" style="background: rgba(92, 156, 168, 0.2); color: var(--accent);">
                    <?= htmlspecialchars($material['level']) ?>
                  </span>
                </td>
                <td><?= htmlspecialchars($material['duration_minutes']) ?> min</td>
                <td><?= htmlspecialchars($material['instructor_name']) ?></td>
                <td>
                  <?php if ($material['content_link']): ?>
                    <a href="?view_course=<?= $material['course_id'] ?>" style="color: var(--accent); text-decoration: none;">
                      📄 View File
                    </a>
                  <?php else: ?>
                    <span style="color: var(--text-muted);">N/A</span>
                  <?php endif; ?>
                </td>
                <td>
                  <span style="color: <?= $material['status'] === 'Active' ? '#27ae60' : '#e74c3c' ?>; font-weight: 600;">
                    <?= htmlspecialchars($material['status']) ?>
                  </span>
                </td>
                <?php if($isAdmin): ?>
                <td>
                  <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <form method="POST" style="display: inline;">
                      <input type="hidden" name="delete_id" value="<?= $material['course_id'] ?>">
                      <button type="submit" class="btn btn-sm" style="background: #e74c3c; color: white;" onclick="return confirm('Delete this material?')">
                        🗑 Delete
                      </button>
                    </form>
                    <form method="POST" style="display: inline-flex; gap: 5px; align-items: center;">
                      <input type="hidden" name="exam_material_id" value="<?= $material['course_id'] ?>">
                      <input type="number" name="manual_job_id" placeholder="Job ID" required style="padding: 8px; font-size: 12px; width: 80px; background: var(--bg-tertiary); border: 1px solid var(--border); border-radius: 6px; color: var(--text-primary);">
                      <button type="submit" name="manual_send_screening" class="btn btn-sm" style="background: #f39c12; color: white;" title="Manually send to existing job">
                        📝 Add to Job
                      </button>
                    </form>
                  </div>
                </td>
                <?php endif; ?>
              </tr>
            <?php endforeach; ?>
          <?php else: ?>
            <tr>
              <td colspan="<?= $isAdmin ? '8' : '7' ?>" style="text-align: center; padding: 40px; color: var(--text-muted);">
                No learning materials available. <?= $isAdmin ? 'Add materials using the form above.' : '' ?>
              </td>
            </tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      const rows = document.querySelectorAll('tbody tr');
      rows.forEach((row, index) => {
        row.style.animationDelay = `${index * 0.05}s`;
        row.classList.add('fade-in');
      });

      // Add animation to category cards
      const cards = document.querySelectorAll('.category-card');
      cards.forEach((card, index) => {
        card.style.animationDelay = `${index * 0.1}s`;
      });
    });
  </script>
</body>
</html>