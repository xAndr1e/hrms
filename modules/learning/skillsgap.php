<?php
session_start();

if (!isset($_SESSION['employee_id'])) {
    header("Location: http://localhost/HRMS/modules/learning/login.php");
    exit();
}

// Include admin config for automatic admin detection
include_once "admin_config.php";

// $isAdmin is already set by admin_config.php - Maria Santos (ID: 1001) is automatically admin
$currentEmployeeId = $_SESSION['employee_id'] ?? '';

// Database connection
$mysqli = new mysqli("localhost", "root", "", "demo");
if ($mysqli->connect_error) {
    die("Connection failed: " . $mysqli->connect_error);
}

/********************************************
 * UPDATED: FETCH EMPLOYEES FROM em_employee TABLE
 ********************************************/
$employees = [];
$sql = "SELECT 
            employee_id, 
            CONCAT(first_name, ' ', last_name) AS full_name, 
            position, 
            department, 
            status,
            CASE 
                WHEN department = 'FACULTY' THEN 'faculty'
                WHEN department = 'HR/STAFF' THEN 'staff' 
                WHEN department = 'LIABILITIES' THEN 'staff'
                ELSE 'employee'
            END AS type
        FROM em_employee 
        WHERE status IN ('Full-time', 'Part-time')
        ORDER BY full_name";

$result = $mysqli->query($sql);
if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $employees[] = [
            "id" => $row["employee_id"],
            "name" => $row["full_name"],
            "position" => $row["position"],
            "department" => $row["department"],
            "status" => $row["status"],
            "type" => $row["type"]
        ];
    }
}

// Function to get employee name by ID
function getEmployeeNameById($mysqli, $employeeId) {
    $query = "SELECT 
                employee_id,
                CONCAT(first_name, ' ', last_name) AS full_name,
                CASE 
                    WHEN department = 'FACULTY' THEN 'faculty'
                    WHEN department = 'HR/STAFF' THEN 'staff' 
                    WHEN department = 'LIABILITIES' THEN 'staff'
                    ELSE 'employee'
                END AS type
              FROM em_employee 
              WHERE employee_id = ?";
    
    $stmt = $mysqli->prepare($query);
    $stmt->bind_param("i", $employeeId);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($row = $result->fetch_assoc()) {
        $stmt->close();
        return $row['full_name'];
    }
    
    $stmt->close();
    return null;
}

// Function to check certificate eligibility based on grade
function isCertificateEligible($grade) {
    return $grade >= 80; // 80% and above = eligible for certificate
}

// Function to get employee's completed courses and training performance
function getEmployeeTrainingPerformance($mysqli, $employeeId) {
    $trainingData = [];
    
    // Get course progress data
    $courseQuery = "SELECT course_name, progress_percentage, status 
                    FROM lad_course_progress 
                    WHERE employee_id = ? AND status = 'Completed'";
    $courseStmt = $mysqli->prepare($courseQuery);
    $courseStmt->bind_param("s", $employeeId);
    $courseStmt->execute();
    $courseResult = $courseStmt->get_result();
    
    $completedCourses = [];
    while ($row = $courseResult->fetch_assoc()) {
        $completedCourses[] = [
            'course_name' => $row['course_name'],
            'progress' => $row['progress_percentage'],
            'status' => $row['status']
        ];
    }
    $courseStmt->close();
    
    // Get training grades data - REMOVED certificate_eligible column
    $gradeQuery = "SELECT program_title, grade, feedback 
                   FROM lad_training_grades 
                   WHERE employee_id = ?";
    $gradeStmt = $mysqli->prepare($gradeQuery);
    $gradeStmt->bind_param("i", $employeeId);
    $gradeStmt->execute();
    $gradeResult = $gradeStmt->get_result();
    
    $trainingGrades = [];
    while ($row = $gradeResult->fetch_assoc()) {
        $trainingGrades[] = [
            'program_title' => $row['program_title'],
            'grade' => $row['grade'],
            'feedback' => $row['feedback'],
            'certificate_eligible' => isCertificateEligible($row['grade']) // Calculate eligibility
        ];
    }
    $gradeStmt->close();
    
    return [
        'completed_courses' => $completedCourses,
        'training_grades' => $trainingGrades
    ];
}

// Function to automatically analyze ALL skill gaps based on completed courses and grades
function analyzeAllSkillGapsFromTraining($mysqli, $employeeId) {
    $trainingData = getEmployeeTrainingPerformance($mysqli, $employeeId);
    $skillGaps = [];
    
    // Define required skills and their target levels
    $requiredSkills = [
        'Web Development' => 'Intermediate',
        'HTML' => 'Intermediate', 
        'CSS' => 'Intermediate',
        'Javascript' => 'Intermediate',
        'JavaScript' => 'Intermediate',
        'Python' => 'Beginner'  // Note: Python only requires Beginner level
    ];
    
    foreach ($requiredSkills as $skill => $requiredLevel) {
        // IMPROVED: Check if employee has completed relevant courses for this skill
        $relevantCourses = array_filter($trainingData['completed_courses'], function($course) use ($skill) {
            $courseName = strtolower($course['course_name']);
            $skillName = strtolower($skill);
            
            // Enhanced matching logic
            $matches = false;
            
            // Direct skill name match
            if (stripos($courseName, $skillName) !== false) {
                $matches = true;
            }
            // Course name contains skill or vice versa
            elseif (stripos($skillName, $courseName) !== false) {
                $matches = true;
            }
            // Common abbreviations and variations
            elseif ($skill === 'CSS' && (stripos($courseName, 'css') !== false || stripos($courseName, 'cascading') !== false)) {
                $matches = true;
            }
            elseif ($skill === 'HTML' && (stripos($courseName, 'html') !== false || stripos($courseName, 'hypertext') !== false)) {
                $matches = true;
            }
            elseif (($skill === 'Javascript' || $skill === 'JavaScript') && 
                   (stripos($courseName, 'javascript') !== false || stripos($courseName, 'js') !== false)) {
                $matches = true;
            }
            elseif ($skill === 'Python' && stripos($courseName, 'python') !== false) {
                $matches = true;
            }
            elseif ($skill === 'Web Development' && 
                   (stripos($courseName, 'web') !== false || stripos($courseName, 'development') !== false ||
                    stripos($courseName, 'frontend') !== false || stripos($courseName, 'front-end') !== false ||
                    stripos($courseName, 'backend') !== false || stripos($courseName, 'fullstack') !== false)) {
                $matches = true;
            }
            
            return $matches;
        });
        
        // IMPROVED: Check if employee has grades for relevant training programs
        $relevantGrades = array_filter($trainingData['training_grades'], function($grade) use ($skill) {
            $programTitle = strtolower($grade['program_title']);
            $skillName = strtolower($skill);
            
            // Enhanced matching logic for program titles
            $matches = false;
            
            // Direct skill name match
            if (stripos($programTitle, $skillName) !== false) {
                $matches = true;
            }
            // Program title contains skill or vice versa
            elseif (stripos($skillName, $programTitle) !== false) {
                $matches = true;
            }
            // Common abbreviations and variations
            elseif ($skill === 'CSS' && (stripos($programTitle, 'css') !== false || stripos($programTitle, 'cascading') !== false)) {
                $matches = true;
            }
            elseif ($skill === 'HTML' && (stripos($programTitle, 'html') !== false || stripos($programTitle, 'hypertext') !== false)) {
                $matches = true;
            }
            elseif (($skill === 'Javascript' || $skill === 'JavaScript') && 
                   (stripos($programTitle, 'javascript') !== false || stripos($programTitle, 'js') !== false)) {
                $matches = true;
            }
            elseif ($skill === 'Python' && stripos($programTitle, 'python') !== false) {
                $matches = true;
            }
            elseif ($skill === 'Web Development' && 
                   (stripos($programTitle, 'web') !== false || stripos($programTitle, 'development') !== false ||
                    stripos($programTitle, 'frontend') !== false || stripos($programTitle, 'front-end') !== false ||
                    stripos($programTitle, 'backend') !== false || stripos($programTitle, 'fullstack') !== false)) {
                $matches = true;
            }
            
            return $matches;
        });
        
        // Determine current level based on training performance
        $currentLevel = 'Beginner'; // Default
        
        // FIXED: Only set to Intermediate if grades are GOOD (80%+)
        if (!empty($relevantCourses)) {
            // Course completed but check grades for actual level
            if (!empty($relevantGrades)) {
                $totalGrade = 0;
                foreach ($relevantGrades as $grade) {
                    $totalGrade += $grade['grade'];
                }
                $averageGrade = $totalGrade / count($relevantGrades);
                
                if ($averageGrade >= 80) {
                    $currentLevel = 'Intermediate';
                } else {
                    $currentLevel = 'Beginner'; // Course completed but poor grades
                }
            } else {
                $currentLevel = 'Beginner'; // Course completed but no grades yet
            }
        }
        
        // Certificate eligibility tracking
        $certificateEligible = false;
        $needsTraining = false;
        $averageGrade = 0;
        
        // FIXED: Adjust level based on grade performance
        if (!empty($relevantGrades)) {
            $totalGrade = 0;
            foreach ($relevantGrades as $grade) {
                $totalGrade += $grade['grade'];
            }
            $averageGrade = $totalGrade / count($relevantGrades);
            
            // Apply certificate rules AND adjust skill level
            if ($averageGrade >= 80) {
                $currentLevel = 'Intermediate';
                $certificateEligible = true;
                $needsTraining = false;
            } elseif ($averageGrade >= 70) {
                // BELOW 80% = Should create skill gap for Intermediate requirement
                $currentLevel = 'Beginner';
                $certificateEligible = false;
                $needsTraining = true;
            } else {
                // Below 70% = Definitely Beginner
                $currentLevel = 'Beginner';
                $certificateEligible = false;
                $needsTraining = true;
            }
        }
        
        // Calculate if there's a gap
        $levels = ['Beginner' => 1, 'Intermediate' => 2, 'Advanced' => 3];
        $currentIndex = $levels[$currentLevel] ?? 1;
        $requiredIndex = $levels[$requiredLevel] ?? 1;
        
        $hasGap = $currentIndex < $requiredIndex;
        
        // Training analysis
        $hasCompletedCourses = !empty($relevantCourses);
        $hasTrainingGrades = !empty($relevantGrades);
        
        $recommendation = '';
        $certificateStatus = '';
        
        // Enhanced recommendation based on your certificate rules
        if ($hasCompletedCourses && $hasTrainingGrades) {
            if ($averageGrade >= 80) {
                $certificateStatus = "ELIGIBLE FOR CERTIFICATE";
                $recommendation = "🎉 EXCELLENT - Grade: " . number_format($averageGrade, 2) . "% - Certificate can be issued";
            } elseif ($averageGrade >= 70) {
                $certificateStatus = "NEEDS TRAINING - NO CERTIFICATE";
                $recommendation = "📚 REQUIRES ADDITIONAL TRAINING - Grade: " . number_format($averageGrade, 2) . "% (Below 80%) - Cannot issue certificate";
            } else {
                $certificateStatus = "NEEDS TRAINING - NO CERTIFICATE";
                $recommendation = "🚨 REQUIRES SIGNIFICANT TRAINING - Grade: " . number_format($averageGrade, 2) . "% - Cannot issue certificate";
            }
        } elseif ($hasCompletedCourses && !$hasTrainingGrades) {
            $certificateStatus = "AWAITING ASSESSMENT";
            $recommendation = "⏳ COURSE COMPLETED - Awaiting grade assessment for certificate eligibility";
            $needsTraining = true;
        } elseif (!$hasCompletedCourses && $hasTrainingGrades) {
            $certificateStatus = "INCOMPLETE TRAINING";
            $recommendation = "❌ HAS GRADES BUT COURSE NOT COMPLETED - Cannot determine certificate eligibility";
            $needsTraining = true;
        } else {
            $certificateStatus = "NO TRAINING DATA";
            $recommendation = "📝 NO COMPLETED COURSES OR GRADES - Training required";
            $needsTraining = true;
        }
        
        $skillGaps[] = [
            'skill_name' => $skill,
            'current_level' => $currentLevel,
            'required_level' => $requiredLevel,
            'has_gap' => $hasGap,
            'training_analysis' => [
                'has_completed_courses' => $hasCompletedCourses,
                'completed_courses_count' => count($relevantCourses),
                'has_training_grades' => $hasTrainingGrades,
                'average_grade' => $averageGrade,
                'certificate_eligible' => $certificateEligible,
                'needs_training' => $needsTraining,
                'certificate_status' => $certificateStatus,
                'recommendation' => $recommendation
            ]
        ];
    }
    
    return $skillGaps;
}

// Function to get recommended training programs based on skill gaps
function getRecommendedTrainingPrograms($mysqli, $skillName) {
    // Map skills to relevant training program keywords
    $skillKeywords = [
        'CSS' => ['CSS', 'Web Design', 'Frontend', 'Styling'],
        'HTML' => ['HTML', 'Web Development', 'Frontend', 'Markup'],
        'Javascript' => ['JavaScript', 'JS', 'Web Development', 'Programming', 'Frontend'],
        'JavaScript' => ['JavaScript', 'JS', 'Web Development', 'Programming', 'Frontend'],
        'Python' => ['Python', 'Programming', 'Backend', 'Development'],
        'Web Development' => ['Web', 'Development', 'Frontend', 'Backend', 'Full Stack']
    ];
    
    $keywords = $skillKeywords[$skillName] ?? [$skillName];
    
    // Build dynamic search query
    $searchConditions = [];
    foreach ($keywords as $keyword) {
        $searchConditions[] = "title LIKE '%" . $mysqli->real_escape_string($keyword) . "%'";
        $searchConditions[] = "description LIKE '%" . $mysqli->real_escape_string($keyword) . "%'";
    }
    
    $whereClause = implode(' OR ', $searchConditions);
    
    $query = "SELECT program_id, title, trainer, lab_room, end_date, description, created_at 
              FROM lad_training_programs 
              WHERE end_date >= CURDATE() AND ($whereClause)
              ORDER BY end_date ASC
              LIMIT 5";
    
    $result = $mysqli->query($query);
    $programs = [];
    
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $programs[] = $row;
        }
    }
    
    return $programs;
}

// Function to get comprehensive employee profile with AUTOMATIC skill gap analysis
function getEmployeeProfileWithTraining($mysqli, $isAdmin, $employeeId = null) {
    $data = [];
    
    if ($isAdmin) {
        // For admin, get all employees with training data
        $employees = [];
        $empQuery = "SELECT employee_id, CONCAT(first_name, ' ', last_name) as full_name 
                     FROM em_employee 
                     WHERE status IN ('Full-time', 'Part-time')";
        $empResult = $mysqli->query($empQuery);
        
        if ($empResult && $empResult->num_rows > 0) {
            while ($emp = $empResult->fetch_assoc()) {
                $skillGaps = analyzeAllSkillGapsFromTraining($mysqli, $emp['employee_id']);
                
                foreach ($skillGaps as $gap) {
                    if ($gap['has_gap']) {
                        $recommendedPrograms = getRecommendedTrainingPrograms($mysqli, $gap['skill_name']);
                        
                        $data[] = [
                            'employee_id'     => $emp['employee_id'],
                            'employee_name'   => $emp['full_name'],
                            'skill_name'      => $gap['skill_name'],
                            'current_level'   => $gap['current_level'],
                            'required_level'  => $gap['required_level'],
                            'training_analysis' => $gap['training_analysis'],
                            'recommended_programs' => $recommendedPrograms
                        ];
                    }
                }
            }
        }
    } else {
        // For employee, only get their own data
        $skillGaps = analyzeAllSkillGapsFromTraining($mysqli, $employeeId);
        $employeeName = getEmployeeNameById($mysqli, $employeeId);
        
        foreach ($skillGaps as $gap) {
            if ($gap['has_gap']) {
                $recommendedPrograms = getRecommendedTrainingPrograms($mysqli, $gap['skill_name']);
                
                $data[] = [
                    'employee_id'     => $employeeId,
                    'employee_name'   => $employeeName,
                    'skill_name'      => $gap['skill_name'],
                    'current_level'   => $gap['current_level'],
                    'required_level'  => $gap['required_level'],
                    'training_analysis' => $gap['training_analysis'],
                    'recommended_programs' => $recommendedPrograms
                ];
            }
        }
    }
    
    return $data;
}

// Function to get skills gap report with performance correlation
function getSkillsGapPerformanceReport($mysqli, $isAdmin, $employeeId = null) {
    $data = [];
    
    if ($isAdmin) {
        // For admin, get report for all employees
        $employees = [];
        $empQuery = "SELECT employee_id, CONCAT(first_name, ' ', last_name) as full_name 
                     FROM em_employee 
                     WHERE status IN ('Full-time', 'Part-time')";
        $empResult = $mysqli->query($empQuery);
        
        if ($empResult && $empResult->num_rows > 0) {
            while ($emp = $empResult->fetch_assoc()) {
                $skillGaps = analyzeAllSkillGapsFromTraining($mysqli, $emp['employee_id']);
                $gapsWithIssues = array_filter($skillGaps, function($gap) { return $gap['has_gap']; });
                
                if (!empty($skillGaps)) { // Show even if no gaps, to see progress
                    $trainingSummary = getEmployeeTrainingPerformance($mysqli, $emp['employee_id']);
                    $completedCoursesCount = count($trainingSummary['completed_courses']);
                    $gradedTrainingsCount = count($trainingSummary['training_grades']);
                    
                    // NEW: Count certificate eligible trainings
                    $certificateEligibleCount = 0;
                    foreach ($trainingSummary['training_grades'] as $training) {
                        if (isCertificateEligible($training['grade'])) {
                            $certificateEligibleCount++;
                        }
                    }
                    
                    $priority = calculateTrainingPriority(count($gapsWithIssues), $completedCoursesCount);
                    
                    $data[] = [
                        'employee_id'          => $emp['employee_id'],
                        'employee_name'        => $emp['full_name'],
                        'total_skills'         => count($skillGaps),
                        'skills_with_gaps'     => count($gapsWithIssues),
                        'gap_percentage'       => count($skillGaps) > 0 ? 
                                                 round((count($gapsWithIssues) / count($skillGaps)) * 100, 2) : 0,
                        'completed_courses'    => $completedCoursesCount,
                        'graded_trainings'     => $gradedTrainingsCount,
                        'certificate_eligible' => $certificateEligibleCount,
                        'training_priority'    => $priority
                    ];
                }
            }
        }
    } else {
        // For employee, only get their own report
        $skillGaps = analyzeAllSkillGapsFromTraining($mysqli, $employeeId);
        $gapsWithIssues = array_filter($skillGaps, function($gap) { return $gap['has_gap']; });
        $employeeName = getEmployeeNameById($mysqli, $employeeId);
        
        if (!empty($skillGaps)) {
            $trainingSummary = getEmployeeTrainingPerformance($mysqli, $employeeId);
            $completedCoursesCount = count($trainingSummary['completed_courses']);
            $gradedTrainingsCount = count($trainingSummary['training_grades']);
            
            // NEW: Count certificate eligible trainings
            $certificateEligibleCount = 0;
            foreach ($trainingSummary['training_grades'] as $training) {
                if (isCertificateEligible($training['grade'])) {
                    $certificateEligibleCount++;
                }
            }
            
            $priority = calculateTrainingPriority(count($gapsWithIssues), $completedCoursesCount);
            
            $data[] = [
                'employee_id'          => $employeeId,
                'employee_name'        => $employeeName,
                'total_skills'         => count($skillGaps),
                'skills_with_gaps'     => count($gapsWithIssues),
                'gap_percentage'       => count($skillGaps) > 0 ? 
                                         round((count($gapsWithIssues) / count($skillGaps)) * 100, 2) : 0,
                'completed_courses'    => $completedCoursesCount,
                'graded_trainings'     => $gradedTrainingsCount,
                'certificate_eligible' => $certificateEligibleCount,
                'training_priority'    => $priority
            ];
        }
    }
    
    return $data;
}

// Function to calculate training priority (updated with training data)
function calculateTrainingPriority($skillsWithGaps, $completedCoursesCount) {
    if ($skillsWithGaps >= 3 && $completedCoursesCount == 0) {
        return 'Critical';
    } elseif ($skillsWithGaps >= 2 && $completedCoursesCount <= 1) {
        return 'High';
    } elseif ($skillsWithGaps >= 1 && $completedCoursesCount <= 2) {
        return 'Medium';
    } else {
        return 'Low';
    }
}

// Get data for display
if ($isAdmin) {
    $employeeProfiles = getEmployeeProfileWithTraining($mysqli, true, null);
    $skillsGapReport = getSkillsGapPerformanceReport($mysqli, true, null);
} else {
    $employeeProfiles = getEmployeeProfileWithTraining($mysqli, false, $_SESSION['employee_id']);
    $skillsGapReport = getSkillsGapPerformanceReport($mysqli, false, $_SESSION['employee_id']);
}

// DEBUG: Output raw data for troubleshooting
error_log("=== DEBUG: Raw Training Data ===");
$debugTrainingData = getEmployeeTrainingPerformance($mysqli, $_SESSION['employee_id']);
error_log("Completed Courses: " . json_encode($debugTrainingData['completed_courses']));
error_log("Training Grades: " . json_encode($debugTrainingData['training_grades']));
error_log("=== END DEBUG ===");

// Handle CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv');
    $filename = $isAdmin ? 'comprehensive_skills_performance_report.csv' : 'my_skills_performance_report.csv';
    header('Content-Disposition: attachment;filename="' . $filename . '"');

    $output = fopen('php://output', 'w');
    
    fputcsv($output, [
        'Employee Name', 'Total Skills Analyzed', 'Skills with Gaps', 'Gap Percentage', 
        'Completed Courses', 'Graded Trainings', 'Certificate Eligible', 'Training Priority'
    ]);
    
    foreach ($skillsGapReport as $report) {
        fputcsv($output, [
            $report['employee_name'],
            $report['total_skills'],
            $report['skills_with_gaps'],
            $report['gap_percentage'] . '%',
            $report['completed_courses'],
            $report['graded_trainings'],
            $report['certificate_eligible'],
            $report['training_priority']
        ]);
    }

    fclose($output);
    $mysqli->close();
    exit;
}

// DO NOT CLOSE $mysqli HERE - Keep it open for HTML rendering below
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Skills Gap Analysis</title>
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
        --success: #00ff88;
        --danger: #ff4757;
        --warning: #ffa502;
        
        --border: #3a3a5c;
        --shadow: rgba(0, 0, 0, 0.5);
        --gradient: linear-gradient(135deg, var(--accent), #6c5ce7);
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

    .container {
        max-width: 1400px;
        margin: 20px auto;
        padding: 20px;
        background: var(--bg-secondary);
        border-radius: 12px;
        box-shadow: 0 8px 32px var(--shadow);
        border: 1px solid var(--border);
    }

    h1 {
        text-align: center;
        font-size: 2.5rem;
        margin-bottom: 2rem;
        color: var(--accent);
        font-weight: 700;
    }

    .section {
        margin-bottom: 30px;
        padding: 25px;
        background: var(--bg-card);
        border-radius: 12px;
        border: 1px solid var(--border);
        box-shadow: 0 4px 16px var(--shadow);
    }

    .section h2 {
        margin-bottom: 20px;
        color: var(--text-primary);
        font-size: 1.5rem;
        font-weight: 600;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
        background: var(--bg-card);
        border-radius: 12px;
        overflow: hidden;
    }

    th {
        background: var(--bg-tertiary);
        color: var(--text-secondary);
        padding: 16px 12px;
        text-align: left;
        font-weight: 600;
        font-size: 14px;
        text-transform: uppercase;
    }

    td {
        background: var(--bg-card);
        padding: 12px;
        border-bottom: 1px solid var(--border);
        color: var(--text-secondary);
        font-size: 14px;
    }

    tr:hover td {
        background: var(--bg-tertiary);
        color: var(--text-primary);
    }

    .navigation-header {
        margin-bottom: 20px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 15px;
    }

    .back-btn {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 10px 20px;
        background: var(--bg-tertiary);
        color: var(--text-secondary);
        text-decoration: none;
        border-radius: 8px;
        border: 1px solid var(--border);
        font-weight: 500;
        transition: all 0.3s ease;
    }

    .back-btn:hover {
        background: var(--accent);
        color: var(--bg-primary);
        transform: translateX(-3px);
    }

    .role-badge {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 700;
        text-transform: uppercase;
    }

    .role-admin {
        background: var(--gradient);
        color: var(--text-primary);
    }

    .role-employee {
        background: rgba(255, 165, 2, 0.2);
        color: var(--warning);
        border: 1px solid var(--warning);
    }

    .training-programs-card {
        background: var(--bg-tertiary);
        border: 1px solid var(--border);
        border-radius: 8px;
        padding: 15px;
        margin-top: 10px;
    }

    .training-program-item {
        background: var(--bg-secondary);
        border-left: 3px solid var(--accent);
        padding: 12px;
        margin-bottom: 10px;
        border-radius: 6px;
        transition: all 0.3s ease;
        cursor: pointer;
    }

    .training-program-item:hover {
        transform: translateX(5px);
        box-shadow: 0 4px 12px rgba(0, 217, 255, 0.2);
    }

    .training-program-item:last-child {
        margin-bottom: 0;
    }

    .program-title {
        font-weight: 600;
        color: var(--accent);
        font-size: 14px;
        margin-bottom: 5px;
    }

    .program-details {
        font-size: 12px;
        color: var(--text-muted);
        line-height: 1.5;
    }

    .program-meta {
        display: flex;
        gap: 15px;
        flex-wrap: wrap;
        margin-top: 8px;
    }

    .program-meta span {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 11px;
        color: var(--text-secondary);
    }

    .enroll-btn {
        display: inline-block;
        margin-top: 8px;
        padding: 6px 16px;
        background: var(--accent);
        color: var(--bg-primary);
        border-radius: 6px;
        font-size: 12px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.3s ease;
    }

    .enroll-btn:hover {
        background: var(--accent-hover);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 217, 255, 0.3);
    }

    .action-buttons {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 12px;
    }

    .enroll-course-btn {
        display: inline-block;
        padding: 8px 18px;
        background: var(--accent);
        color: var(--bg-primary);
        border-radius: 6px;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.3s ease;
        border: 2px solid var(--accent);
    }

    .enroll-course-btn:hover {
        background: var(--accent-hover);
        border-color: var(--accent-hover);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 217, 255, 0.3);
    }

    .request-training-btn {
        display: inline-block;
        padding: 8px 18px;
        background: transparent;
        color: var(--accent);
        border-radius: 6px;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.3s ease;
        border: 2px solid var(--accent);
    }

    .request-training-btn:hover {
        background: var(--accent);
        color: var(--bg-primary);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 217, 255, 0.3);
    }

    .skill-action-card {
        background: var(--bg-tertiary);
        border: 2px solid var(--border);
        border-radius: 10px;
        padding: 20px;
        margin-top: 15px;
    }

    .skill-action-card h4 {
        color: var(--text-primary);
        font-size: 16px;
        margin-bottom: 15px;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .skill-action-card p {
        color: var(--text-muted);
        font-size: 13px;
        line-height: 1.6;
        margin-bottom: 15px;
    }

    .no-programs {
        color: var(--text-muted);
        font-style: italic;
        font-size: 13px;
        text-align: center;
        padding: 15px;
    }

    .badge {
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        display: inline-block;
    }

    .badge-critical { 
        background: rgba(255, 71, 87, 0.2); 
        color: var(--danger); 
        border: 1px solid var(--danger); 
    }
    
    .badge-high { 
        background: rgba(255, 165, 2, 0.2); 
        color: var(--warning); 
        border: 1px solid var(--warning); 
    }
    
    .badge-medium { 
        background: rgba(0, 217, 255, 0.2); 
        color: var(--accent); 
        border: 1px solid var(--accent); 
    }
    
    .badge-low { 
        background: rgba(0, 255, 136, 0.2); 
        color: var(--success); 
        border: 1px solid var(--success); 
    }

    .level-badge {
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        text-transform: uppercase;
    }

    .level-beginner {
        background: rgba(255, 165, 2, 0.2);
        color: var(--warning);
        border: 1px solid var(--warning);
    }

    .level-intermediate {
        background: rgba(0, 217, 255, 0.2);
        color: var(--accent);
        border: 1px solid var(--accent);
    }

    .level-advanced {
        background: rgba(0, 255, 136, 0.2);
        color: var(--success);
        border: 1px solid var(--success);
    }

    .export-btn {
        display: inline-block;
        padding: 12px 24px;
        margin-top: 15px;
        background: var(--accent);
        color: var(--bg-primary);
        text-decoration: none;
        border-radius: 8px;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .export-btn:hover {
        background: var(--accent-hover);
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(0, 217, 255, 0.3);
    }

    .no-data {
        text-align: center;
        padding: 40px 20px;
        color: var(--text-muted);
        font-style: italic;
    }

    .summary-cards {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 20px;
        margin-bottom: 25px;
    }

    .summary-card {
        background: var(--bg-tertiary);
        padding: 20px;
        border-radius: 10px;
        border: 1px solid var(--border);
        text-align: center;
        transition: transform 0.3s ease;
    }

    .summary-card:hover {
        transform: translateY(-5px);
    }

    .summary-number {
        font-size: 2rem;
        font-weight: bold;
        color: var(--accent);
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

    .training-analysis-card {
        background: var(--bg-tertiary);
        border: 1px solid var(--border);
        border-radius: 8px;
        padding: 15px;
        margin-top: 10px;
    }

    .training-analysis-item {
        background: var(--bg-secondary);
        padding: 12px;
        margin-bottom: 8px;
        border-radius: 6px;
        border-left: 3px solid var(--accent);
    }

    .certification-ready {
        border-left: 3px solid var(--success);
        background: rgba(0, 255, 136, 0.1);
    }

    .certification-pending {
        border-left: 3px solid var(--warning);
        background: rgba(255, 165, 2, 0.1);
    }

    .certification-not-ready {
        border-left: 3px solid var(--danger);
        background: rgba(255, 71, 87, 0.1);
    }

    .certification-badge {
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        margin-left: 10px;
    }

    .badge-ready {
        background: rgba(0, 255, 136, 0.2);
        color: var(--success);
        border: 1px solid var(--success);
    }

    .badge-pending {
        background: rgba(255, 165, 2, 0.2);
        color: var(--warning);
        border: 1px solid var(--warning);
    }

    .badge-not-ready {
        background: rgba(255, 71, 87, 0.2);
        color: var(--danger);
        border: 1px solid var(--danger);
    }

    .auto-analysis-notice {
        background: var(--bg-tertiary);
        border: 2px solid var(--accent);
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 20px;
        text-align: center;
    }

    .auto-analysis-notice h3 {
        color: var(--accent);
        margin-bottom: 10px;
    }

    .auto-analysis-notice p {
        color: var(--text-secondary);
        font-size: 14px;
    }

    .progress-summary {
        background: var(--bg-tertiary);
        border: 1px solid var(--border);
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 20px;
    }

    .progress-summary h4 {
        color: var(--accent);
        margin-bottom: 10px;
    }

    .progress-item {
        display: flex;
        justify-content: space-between;
        margin-bottom: 8px;
        padding: 8px;
        background: var(--bg-secondary);
        border-radius: 6px;
    }

    .certificate-rules {
        background: var(--bg-tertiary);
        border: 2px solid var(--accent);
        border-radius: 10px;
        padding: 20px;
        margin-bottom: 20px;
    }

    .certificate-rules h4 {
        color: var(--accent);
        margin-bottom: 15px;
        text-align: center;
    }

    .rules-list {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
        gap: 15px;
    }

    .rule-item {
        background: var(--bg-secondary);
        padding: 15px;
        border-radius: 8px;
        border-left: 4px solid var(--accent);
    }

    .rule-item.eligible {
        border-left-color: var(--success);
    }

    .rule-item.not-eligible {
        border-left-color: var(--danger);
    }

    .rule-title {
        font-weight: 600;
        margin-bottom: 5px;
        color: var(--text-primary);
    }

    .rule-desc {
        font-size: 13px;
        color: var(--text-secondary);
    }

    .debug-info {
        background: var(--bg-tertiary);
        border: 1px solid var(--warning);
        border-radius: 8px;
        padding: 15px;
        margin-bottom: 20px;
        font-size: 12px;
        color: var(--text-muted);
    }

    .debug-info h4 {
        color: var(--warning);
        margin-bottom: 10px;
    }

    .training-data-card {
        background: var(--bg-secondary);
        border: 1px solid var(--border);
        border-radius: 8px;
        padding: 15px;
        margin-top: 10px;
    }

    .training-data-item {
        background: var(--bg-tertiary);
        padding: 10px;
        margin-bottom: 8px;
        border-radius: 6px;
        border-left: 3px solid var(--accent);
    }

    @media (max-width: 768px) {
        .container { padding: 15px; }
        h1 { font-size: 2rem; }
        table { font-size: 12px; }
    }
</style>
</head>
<body>
    <div class="container">
        <div class="navigation-header">
            <a href="http://localhost/HRMS/modules/learning/employee_dashboard.php" class="back-btn">
                ← Back to Dashboard
            </a>
        </div>

        <div class="user-info">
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
        
        <h1>Skills Gap Analysis</h1>

        <!-- NEW: Certificate Rules Display -->
        <div class="certificate-rules">
            <h4>📜 Certificate Eligibility Rules</h4>
            <div class="rules-list">
                <div class="rule-item eligible">
                    <div class="rule-title">✅ 80% and Above</div>
                    <div class="rule-desc">ELIGIBLE FOR CERTIFICATE - Excellent performance, certificate can be issued</div>
                </div>
                <div class="rule-item not-eligible">
                    <div class="rule-title">❌ Below 80%</div>
                    <div class="rule-desc">REQUIRES TRAINING - Cannot issue certificate, additional training needed</div>
                </div>
                <div class="rule-item">
                    <div class="rule-title">⏳ No Grades Yet</div>
                    <div class="rule-desc">AWAITING ASSESSMENT - Course completed but needs grade evaluation</div>
                </div>
            </div>
        </div>

        <div class="auto-analysis-notice">
            <h3>🔄 Automatic Skills Gap Analysis</h3>
            <p>This system automatically analyzes your skills gaps based on completed courses and training performance.</p>
            <p><strong>Certificate Rules:</strong> 80%+ grade = Certificate Eligible | Below 80% = Needs Training (No Certificate)</p>
        </div>

        <?php
        // Display training progress summary
        $trainingData = getEmployeeTrainingPerformance($mysqli, $currentEmployeeId);
        $completedCourses = $trainingData['completed_courses'];
        $trainingGrades = $trainingData['training_grades'];
        
        // NEW: Calculate certificate eligible count
        $certificateEligibleCount = 0;
        foreach ($trainingGrades as $training) {
            if (isCertificateEligible($training['grade'])) {
                $certificateEligibleCount++;
            }
        }
        ?>
        
        <div class="progress-summary">
            <h4>📊 Your Training Progress Summary</h4>
            <div class="progress-item">
                <span>Completed Courses:</span>
                <strong><?= count($completedCourses) ?></strong>
            </div>
            <div class="progress-item">
                <span>Graded Trainings:</span>
                <strong><?= count($trainingGrades) ?></strong>
            </div>
            <div class="progress-item">
                <span>Certificate Eligible:</span>
                <strong style="color: <?= $certificateEligibleCount > 0 ? 'var(--success)' : 'var(--text-secondary)' ?>">
                    <?= $certificateEligibleCount ?> / <?= count($trainingGrades) ?>
                </strong>
            </div>
            <div class="progress-item">
                <span>Skills Being Monitored:</span>
                <strong>5</strong>
            </div>
        </div>

        <?php
        // Display debug information for troubleshooting
        $debugTrainingData = getEmployeeTrainingPerformance($mysqli, $currentEmployeeId);
        if (!empty($debugTrainingData['completed_courses']) || !empty($debugTrainingData['training_grades'])): 
        ?>
        <div class="debug-info">
            <h4>🔍 Training Data Found</h4>
            <p>Your system has detected the following training data:</p>
            
            <?php if (!empty($debugTrainingData['completed_courses'])): ?>
            <div class="training-data-card">
                <strong>✅ Completed Courses:</strong>
                <?php foreach ($debugTrainingData['completed_courses'] as $course): ?>
                    <div class="training-data-item">
                        📚 <?= htmlspecialchars($course['course_name']) ?> 
                        - Progress: <?= $course['progress'] ?>%
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
            
            <?php if (!empty($debugTrainingData['training_grades'])): ?>
            <div class="training-data-card">
                <strong>📝 Training Grades:</strong>
                <?php foreach ($debugTrainingData['training_grades'] as $grade): ?>
                    <div class="training-data-item">
                        🎯 <?= htmlspecialchars($grade['program_title']) ?> 
                        - Grade: <?= $grade['grade'] ?>%
                        <?= isCertificateEligible($grade['grade']) ? '✅ Certificate Eligible' : '❌ Needs Training' ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($skillsGapReport)): ?>
        <div class="section">
            <h2>📊 Skills Gap & Training Performance Report</h2>
            
            <?php if ($isAdmin): ?>
                <div class="summary-cards">
                    <div class="summary-card">
                        <h4>Total Employees</h4>
                        <span class="summary-number"><?= count($skillsGapReport) ?></span>
                    </div>
                    <div class="summary-card">
                        <h4>Critical Priority</h4>
                        <span class="summary-number"><?= count(array_filter($skillsGapReport, function($r) { return $r['training_priority'] === 'Critical'; })) ?></span>
                    </div>
                    <div class="summary-card">
                        <h4>Certificate Eligible</h4>
                        <span class="summary-number"><?= array_sum(array_column($skillsGapReport, 'certificate_eligible')) ?></span>
                    </div>
                </div>
            <?php endif; ?>
            
            <table>
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Skills with Gaps</th>
                        <th>Completed Courses</th>
                        <th>Graded Trainings</th>
                        <th>Certificate Eligible</th>
                        <th>Gap %</th>
                        <th>Priority</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($skillsGapReport as $report): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($report['employee_name']) ?></strong></td>
                            <td><?= $report['skills_with_gaps'] ?> / <?= $report['total_skills'] ?></td>
                            <td><?= $report['completed_courses'] ?></td>
                            <td><?= $report['graded_trainings'] ?></td>
                            <td>
                                <strong style="color: <?= $report['certificate_eligible'] > 0 ? 'var(--success)' : 'var(--text-secondary)' ?>">
                                    <?= $report['certificate_eligible'] ?> / <?= $report['graded_trainings'] ?>
                                </strong>
                            </td>
                            <td><?= $report['gap_percentage'] ?>%</td>
                            <td>
                                <span class="badge badge-<?= strtolower($report['training_priority']) ?>">
                                    <?= $report['training_priority'] ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            
            <a href="?export=csv" class="export-btn">📊 Export Report</a>
        </div>
        <?php endif; ?>

        <div class="section">
            <h2>🎯 Automatic Skills Gap Analysis with Training Performance</h2>
            
            <?php if (empty($employeeProfiles)): ?>
                <div class="no-data">
                    <?php if ($isAdmin): ?>
                        No skills gaps found across all employees.
                    <?php else: ?>
                        🎉 No skills gaps detected! Your training performance meets the required skill levels!<br>
                        <small>You have completed <?= count($completedCourses) ?> courses and have <?= count($trainingGrades) ?> graded trainings.</small>
                        
                        <?php if (!empty($debugTrainingData['completed_courses']) || !empty($debugTrainingData['training_grades'])): ?>
                        <div style="margin-top: 15px; padding: 15px; background: var(--bg-tertiary); border-radius: 8px;">
                            <strong>Note:</strong> Your training data was found but no skill gaps were detected. 
                            This means your current skill levels meet or exceed the required levels.
                        </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Skill</th>
                            <th>Current → Required</th>
                            <th>Training Performance</th>
                            <th>Action Options</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($employeeProfiles as $profile): 
                            $trainingAnalysis = $profile['training_analysis'];
                            $certificationClass = $trainingAnalysis['certificate_eligible'] ? 'certification-ready' : 
                                                ($trainingAnalysis['has_completed_courses'] ? 'certification-pending' : 'certification-not-ready');
                            $certificationBadge = $trainingAnalysis['certificate_eligible'] ? 'badge-ready' : 
                                                ($trainingAnalysis['has_completed_courses'] ? 'badge-pending' : 'badge-not-ready');
                            $certificationText = $trainingAnalysis['certificate_status'];
                        ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($profile['employee_name']) ?></strong></td>
                                <td><?= htmlspecialchars($profile['skill_name']) ?></td>
                                <td>
                                    <span class="level-badge level-<?= strtolower($profile['current_level']) ?>">
                                        <?= htmlspecialchars($profile['current_level']) ?>
                                    </span>
                                    →
                                    <span class="level-badge level-<?= strtolower($profile['required_level']) ?>">
                                        <?= htmlspecialchars($profile['required_level']) ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="training-analysis-card <?= $certificationClass ?>">
                                        <div style="font-size: 13px; font-weight: 600; margin-bottom: 8px;">
                                            📊 Training Analysis:
                                            <span class="certification-badge <?= $certificationBadge ?>">
                                                <?= $certificationText ?>
                                            </span>
                                        </div>
                                        <div style="font-size: 12px; color: var(--text-secondary);">
                                            <div>✅ Completed Courses: <?= $trainingAnalysis['completed_courses_count'] ?></div>
                                            <div>📝 Average Grade: <?= $trainingAnalysis['average_grade'] > 0 ? number_format($trainingAnalysis['average_grade'], 2) . '%' : 'N/A' ?></div>
                                            <div style="margin-top: 8px; font-style: italic;">
                                                <?= $trainingAnalysis['recommendation'] ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="skill-action-card">
                                        <?php if ($isAdmin): ?>
                                            <!-- Admin View: Training Management -->
                                            <h4>👨‍💼 Training Management</h4>
                                            <p>Employee training progress is automatically monitored.</p>
                                            <p><strong>Certificate Rules Applied:</strong> 80%+ = Certificate | Below 80% = Training Required</p>
                                            
                                            <div style="font-size: 12px; color: var(--text-muted); margin-top: 10px; font-style: italic;">
                                                Employee: <strong><?= htmlspecialchars($profile['employee_name']) ?></strong><br>
                                                Automatic analysis based on completed courses and grades.
                                            </div>
                                        <?php else: ?>
                                            <!-- Employee View: Enroll & Request Training -->
                                            <h4>🎯 Take Action to Close This Gap</h4>
                                            <p>Choose how you want to develop this skill:</p>
                                            
                                            <div class="action-buttons">
                                                <?php
                                                // Course enrollment URL with skill pre-filled
                                                $courseEnrollUrl = 'http://localhost/HRMS/modules/learning/courseenrollment.php?' . http_build_query([
                                                    'skill' => $profile['skill_name'],
                                                    'current_level' => $profile['current_level'],
                                                    'required_level' => $profile['required_level'],
                                                    'employee_id' => $profile['employee_id'],
                                                    'from_skillsgap' => '1'
                                                ]);
                                                ?>
                                                <a href="<?= htmlspecialchars($courseEnrollUrl) ?>" class="enroll-course-btn">
                                                    📖 Enroll in Course
                                                </a>
                                                
                                                <?php if (!empty($profile['recommended_programs'])): ?>
                                                    <?php
                                                    $firstProgram = $profile['recommended_programs'][0];
                                                    $trainingUrl = 'http://localhost/HRMS/modules/learning/training.php?' . http_build_query([
                                                        'course' => $firstProgram['title'],
                                                        'trainer' => $firstProgram['trainer'],
                                                        'lab_room' => $firstProgram['lab_room'] ?? '',
                                                        'end_date' => $firstProgram['end_date'],
                                                        'description' => $firstProgram['description'] ?? '',
                                                        'employee_id' => $profile['employee_id'],
                                                        'skill' => $profile['skill_name'],
                                                        'from_skillsgap' => '1'
                                                    ]);
                                                    ?>
                                                    <a href="<?= htmlspecialchars($trainingUrl) ?>" class="request-training-btn">
                                                        🎓 Request Training Program
                                                    </a>
                                                <?php endif; ?>
                                            </div>
                                            
                                            <?php if (!empty($profile['recommended_programs'])): ?>
                                                <div class="training-programs-card" style="margin-top: 15px;">
                                                    <div style="font-size: 13px; color: var(--text-secondary); margin-bottom: 10px; font-weight: 600;">
                                                        💡 Available Training Programs:
                                                    </div>
                                                    <?php foreach ($profile['recommended_programs'] as $program): ?>
                                                        <div class="training-program-item">
                                                            <div class="program-title">
                                                                📚 <?= htmlspecialchars($program['title']) ?>
                                                            </div>
                                                            <div class="program-meta">
                                                                <span>👨‍🏫 <?= htmlspecialchars($program['trainer']) ?></span>
                                                                <?php if ($program['lab_room']): ?>
                                                                    <span>📍 <?= htmlspecialchars($program['lab_room']) ?></span>
                                                                <?php endif; ?>
                                                                <span>📅 Ends: <?= date('M d, Y', strtotime($program['end_date'])) ?></span>
                                                            </div>
                                                            <?php if ($program['description']): ?>
                                                                <div class="program-details">
                                                                    <?= htmlspecialchars(substr($program['description'], 0, 80)) ?><?= strlen($program['description']) > 80 ? '...' : '' ?>
                                                                </div>
                                                            <?php endif; ?>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </div>
                                            <?php else: ?>
                                                <div style="font-size: 12px; color: var(--text-muted); margin-top: 10px; font-style: italic;">
                                                    No training programs available yet. Consider enrolling in a course instead.
                                                </div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
<?php
// Close database connection at the very end
$mysqli->close();
?>