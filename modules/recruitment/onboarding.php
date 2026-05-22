<?php
// Database configuration
$servername = "localhost";
$username   = "root";
$password   = "";
$dbname     = "demo";

try {
    $pdo = new PDO("mysql:host={$servername};dbname={$dbname}", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Fetch applicants for dropdown
$applicants_sql = "SELECT id, full_name, email, position FROM rao_applications WHERE application_status = 'Accepted' ORDER BY full_name";
$applicants_result = $pdo->query($applicants_sql);
$applicants = $applicants_result->fetchAll(PDO::FETCH_ASSOC);

// Check and update table structure if needed
try {
    $checkTable = $pdo->query("DESCRIBE rao_new_hires");
    $columns = $checkTable->fetchAll(PDO::FETCH_COLUMN);
    
    $alterations = [];
    if (!in_array('status', $columns)) {
        $alterations[] = "ADD status VARCHAR(20) DEFAULT 'active'";
    }
    if (!in_array('completion_date', $columns)) {
        $alterations[] = "ADD completion_date DATE NULL";
    }
    if (!in_array('progress', $columns)) {
        $alterations[] = "ADD progress INT DEFAULT 0";
    }
    if (!in_array('onboarding_days', $columns)) {
        $alterations[] = "ADD onboarding_days INT DEFAULT 10";
    }
    if (!in_array('days_remaining', $columns)) {
        $alterations[] = "ADD days_remaining INT DEFAULT 10";
    }
    if (!in_array('application_id', $columns)) {
        $alterations[] = "ADD application_id INT NULL";
    }
    if (!in_array('last_progress_update', $columns)) {
        $alterations[] = "ADD last_progress_update DATE NULL";
    }
    if (!in_array('current_day', $columns)) {
        $alterations[] = "ADD current_day INT DEFAULT 0";
    }
    
    if (!empty($alterations)) {
        $alterSQL = "ALTER TABLE rao_new_hires " . implode(", ", $alterations);
        $pdo->exec($alterSQL);
    }
} catch (PDOException $e) {
    // Table might not exist, let's create it
    $pdo->exec("CREATE TABLE IF NOT EXISTS rao_new_hires (
        id INT AUTO_INCREMENT PRIMARY KEY,
        application_id INT NULL,
        first_name VARCHAR(50) NOT NULL,
        last_name VARCHAR(50) NOT NULL,
        email VARCHAR(100) UNIQUE NOT NULL,
        phone VARCHAR(20),
        position VARCHAR(100) NOT NULL,
        department VARCHAR(100) NOT NULL,
        start_date DATE NOT NULL,
        manager VARCHAR(100) NOT NULL,
        onboarding_plan VARCHAR(50) NOT NULL,
        onboarding_days INT DEFAULT 10,
        days_remaining INT DEFAULT 10,
        current_day INT DEFAULT 0,
        notes TEXT,
        status VARCHAR(20) DEFAULT 'active',
        progress INT DEFAULT 0,
        last_progress_update DATE NULL,
        completion_date DATE NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
}

// Check/create additional tables
try {
    // Check/create rao_onboarding_tasks table
    $pdo->exec("CREATE TABLE IF NOT EXISTS rao_onboarding_tasks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        hire_id INT NOT NULL,
        title VARCHAR(255) NOT NULL,
        description TEXT,
        due_date DATE NOT NULL,
        assignee VARCHAR(100),
        status ENUM('pending', 'completed', 'overdue') DEFAULT 'pending',
        completed_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (hire_id) REFERENCES rao_new_hires(id) ON DELETE CASCADE
    )");

    // Check/create rao_onboarding_checklists table
    $pdo->exec("CREATE TABLE IF NOT EXISTS rao_onboarding_checklists (
        id INT AUTO_INCREMENT PRIMARY KEY,
        hire_id INT NOT NULL,
        title VARCHAR(255) NOT NULL,
        completed BOOLEAN DEFAULT FALSE,
        completed_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (hire_id) REFERENCES rao_new_hires(id) ON DELETE CASCADE
    )");
} catch (PDOException $e) {
    error_log("Error creating tables: " . $e->getMessage());
}

// Define onboarding plan durations for college instructors
$onboardingPlanDurations = [
    'standard' => 10,
    'it_instructor' => 14,
    'criminology_instructor' => 10,
    'tourism_instructor' => 10,
    'hospitality_instructor' => 10,
    'education_instructor' => 10,
    'engineering_instructor' => 14,
    'business_instructor' => 10
];

// Function to update daily progress automatically
function updateDailyProgress($pdo) {
    try {
        // Get all active onboardings
        $stmt = $pdo->query("SELECT id, start_date, onboarding_days, current_day, progress, last_progress_update FROM rao_new_hires WHERE status = 'active'");
        $onboardings = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $today = date('Y-m-d');
        
        foreach ($onboardings as $onboarding) {
            $startDate = new DateTime($onboarding['start_date']);
            $currentDate = new DateTime($today);
            
            // Calculate days since start
            $daysSinceStart = $startDate->diff($currentDate)->days;
            
            // Only update if we haven't updated today and onboarding is in progress
            if ($onboarding['last_progress_update'] != $today && $daysSinceStart >= 0) {
                
                // Calculate current day (starts from 1 on start date)
                $currentDay = $daysSinceStart + 1;
                
                // Don't exceed total onboarding days
                if ($currentDay > $onboarding['onboarding_days']) {
                    $currentDay = $onboarding['onboarding_days'];
                }
                
                // Calculate progress percentage
                $progress = round(($currentDay / $onboarding['onboarding_days']) * 100);
                
                // Update the record
                $updateStmt = $pdo->prepare("
                    UPDATE rao_new_hires 
                    SET current_day = ?, 
                        progress = ?, 
                        days_remaining = GREATEST(0, onboarding_days - ?),
                        last_progress_update = ?
                    WHERE id = ?
                ");
                
                $updateStmt->execute([
                    $currentDay,
                    $progress,
                    $currentDay,
                    $today,
                    $onboarding['id']
                ]);
                
                // Check if onboarding is completed
                if ($currentDay >= $onboarding['onboarding_days']) {
                    $completeStmt = $pdo->prepare("
                        UPDATE rao_new_hires 
                        SET status = 'completed', 
                            progress = 100, 
                            completion_date = ?,
                            days_remaining = 0
                        WHERE id = ?
                    ");
                    $completeStmt->execute([$today, $onboarding['id']]);
                }
            }
        }
    } catch (PDOException $e) {
        // Log error but don't break the page
        error_log("Error updating daily progress: " . $e->getMessage());
    }
}

// Call the function to update progress
updateDailyProgress($pdo);

// Process form submissions
$message = '';

// Handle complete onboarding
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['complete_onboarding'])) {
    $hire_id = intval($_POST['hire_id']);
    $today = date('Y-m-d');
    
    try {
        $stmt = $pdo->prepare("
            UPDATE rao_new_hires 
            SET status = 'completed', 
                progress = 100, 
                completion_date = ?,
                days_remaining = 0,
                current_day = onboarding_days
            WHERE id = ?
        ");
        if ($stmt->execute([$today, $hire_id])) {
            $message = "Onboarding marked as completed successfully!";
        } else {
            $message = "Error completing onboarding.";
        }
    } catch (PDOException $e) {
        $message = "Error: " . $e->getMessage();
    }
}

// Handle advance day
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_progress'])) {
    $hire_id = intval($_POST['hire_id']);
    
    try {
        // Get current progress
        $stmt = $pdo->prepare("SELECT current_day, onboarding_days FROM rao_new_hires WHERE id = ?");
        $stmt->execute([$hire_id]);
        $hire = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($hire) {
            $new_day = min($hire['current_day'] + 1, $hire['onboarding_days']);
            $progress = round(($new_day / $hire['onboarding_days']) * 100);
            $days_remaining = max(0, $hire['onboarding_days'] - $new_day);
            
            $updateStmt = $pdo->prepare("
                UPDATE rao_new_hires 
                SET current_day = ?, 
                    progress = ?, 
                    days_remaining = ?,
                    last_progress_update = CURDATE()
                WHERE id = ?
            ");
            
            if ($updateStmt->execute([$new_day, $progress, $days_remaining, $hire_id])) {
                $message = "Progress updated successfully!";
                
                // Check if completed
                if ($new_day >= $hire['onboarding_days']) {
                    $completeStmt = $pdo->prepare("
                        UPDATE rao_new_hires 
                        SET status = 'completed', 
                            progress = 100, 
                            completion_date = CURDATE(),
                            days_remaining = 0
                        WHERE id = ?
                    ");
                    $completeStmt->execute([$hire_id]);
                    $message = "Onboarding completed successfully!";
                }
            } else {
                $message = "Error updating progress.";
            }
        }
    } catch (PDOException $e) {
        $message = "Error: " . $e->getMessage();
    }
}

// Add function to generate tasks for new hire
function generateOnboardingTasks($pdo, $hire_id, $plan_type, $start_date) {
    $tasks = [];
    
    // Common tasks for all plans
    $common_tasks = [
        ['Send welcome email and contract', 'HR Department', 0],
        ['Create faculty record in system', 'HR Department', 0],
        ['Faculty handbook review', 'HR Department', 3],
        ['Department introductions', 'Department Chair', 2]
    ];

    // Plan specific tasks
    $plan_tasks = [
        'it_instructor' => [
            ['Setup development environment', 'IT Department', 1],
            ['Technical assessment review', 'BSIS Chair', 4],
            ['Programming lab access', 'IT Department', 2]
        ],
        'standard' => [
            ['Basic system access setup', 'IT Department', 1],
            ['Department orientation', 'Department Chair', 3]
        ]
    ];

    // Combine tasks based on plan
    $tasks = array_merge($common_tasks, $plan_tasks[$plan_type] ?? $plan_tasks['standard']);

    // Insert tasks into database
    $stmt = $pdo->prepare("INSERT INTO rao_onboarding_tasks (hire_id, title, assignee, due_date, status) VALUES (?, ?, ?, ?, 'pending')");

    foreach ($tasks as $task) {
        $due_date = date('Y-m-d', strtotime($start_date . " +{$task[2]} days"));
        $stmt->execute([$hire_id, $task[0], $task[1], $due_date]);
    }
}

// Process new hire form submission
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_new_hire'])) {
    $application_id  = trim($_POST['application_id']);
    $start_date      = trim($_POST['start_date']);
    $manager         = trim($_POST['manager']);
    $onboarding_plan = trim($_POST['onboarding_plan']);
    $notes           = trim($_POST['notes']);
    
    // Validate required fields
    if (empty($application_id) || empty($start_date) || empty($manager) || empty($onboarding_plan)) {
        $message = "Error: All required fields must be filled.";
    } else {
        // Get applicant details
        $applicant_sql = "SELECT full_name, email, position FROM rao_applications WHERE id = ?";
        $stmt = $pdo->prepare($applicant_sql);
        $stmt->execute([$application_id]);
        $applicant = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$applicant) {
            $message = "Error: Applicant not found.";
        } else {
            $name_parts = explode(' ', $applicant['full_name'], 2);
            $first_name = $name_parts[0];
            $last_name = isset($name_parts[1]) ? $name_parts[1] : '';
            
            $department = getDepartmentFromPosition($applicant['position']);
            $onboarding_days = $onboardingPlanDurations[$onboarding_plan] ?? 10;
            
            $checkStmt = $pdo->prepare("SELECT COUNT(*) FROM rao_new_hires WHERE email = ?");
            $checkStmt->execute([$applicant['email']]);
            if ($checkStmt->fetchColumn() > 0) {
                $message = "Error: Employee with this email already exists in onboarding.";
            } else {
                try {
                    $pdo->beginTransaction();

                    $stmt = $pdo->prepare("INSERT INTO rao_new_hires (application_id, first_name, last_name, email, position, department, start_date, manager, onboarding_plan, onboarding_days, days_remaining, notes, status, progress) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', 0)");
                
                    if ($stmt->execute([$application_id, $first_name, $last_name, $applicant['email'], $applicant['position'], $department, $start_date, $manager, $onboarding_plan, $onboarding_days, $onboarding_days, $notes])) {
                        $hire_id = $pdo->lastInsertId();
                        
                        // Generate tasks for the new hire
                        generateOnboardingTasks($pdo, $hire_id, $onboarding_plan, $start_date);
                        
                        // Generate default checklist items
                        $checklist_items = [
                            'Employment contract signed',
                            'Tax forms completed',
                            'Benefits enrollment',
                            'Equipment assigned',
                            'Security training completed'
                        ];
                        
                        $checklist_stmt = $pdo->prepare("INSERT INTO rao_onboarding_checklists (hire_id, title) VALUES (?, ?)");
                        foreach ($checklist_items as $item) {
                            $checklist_stmt->execute([$hire_id, $item]);
                        }
                        
                        $pdo->commit();
                        $message = "New hire added successfully with onboarding plan!";
                    }
                } catch (PDOException $e) {
                    $pdo->rollBack();
                    $message = "Error: " . $e->getMessage();
                    error_log("Onboarding error: " . $e->getMessage());
                }
            }
        }
    }
}

function getDepartmentFromPosition($position) {
    $departmentMap = [
        'Information Systems Instructor' => 'BSIS',
        'IT Instructor' => 'BSIS',
        'Computer Science Instructor' => 'BSIS',
        'Criminology Instructor' => 'BSCrim',
        'Tourism Instructor' => 'BSTM',
        'Hospitality Instructor' => 'BSHRM',
        'HRM Instructor' => 'BSHRM',
        'Education Instructor' => 'BSED',
        'Secondary Education Instructor' => 'BSED',
        'Engineering Instructor' => 'BSCpE',
        'Computer Engineering Instructor' => 'BSCpE',
        'Business Administration Instructor' => 'BSBA',
        'Business Instructor' => 'BSBA',
        'Information Systems Instructor / IT Instructor' => 'BSIS',
        'Criminology Instructor' => 'BSCrim',
        'Tourism Instructor' => 'BSTM',
        'Hospitality Instructor / HRM Instructor' => 'BSHRM',
        'Education Instructor / Secondary Education Instructor' => 'BSED',
        'EngineeringComputer Engineering Instructor' => 'BSCpE',
        'AdministrationBusiness Administration Instructor' => 'BSBA'
    ];
    
    return $departmentMap[$position] ?? 'General';
}

// Update progress and days remaining with enhanced logic
try {
    // First update based on current day calculations
    $updateProgress = $pdo->prepare("
        UPDATE rao_new_hires 
        SET progress = 
            CASE 
                WHEN current_day = 0 THEN 0
                ELSE ROUND((current_day / onboarding_days) * 100)
            END,
        days_remaining = GREATEST(0, onboarding_days - current_day)
        WHERE status = 'active'
    ");
    $updateProgress->execute();
    
    // Auto-complete onboardings that have reached their duration
    $completeOnboardings = $pdo->prepare("
        UPDATE rao_new_hires 
        SET status = 'completed', 
            progress = 100, 
            completion_date = CURDATE(),
            days_remaining = 0
        WHERE status = 'active' AND current_day >= onboarding_days
    ");
    $completeOnboardings->execute();
} catch (PDOException $e) {
    // Error updating progress
    error_log("Error in progress calculation: " . $e->getMessage());
}

// Fetch active and completed hires
try {
    $stmtHires = $pdo->query("SELECT * FROM rao_new_hires WHERE status = 'active' ORDER BY start_date ASC");
    $activeHires = $stmtHires->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $activeHires = [];
}

try {
    $stmtCompleted = $pdo->query("SELECT * FROM rao_new_hires WHERE status = 'completed' ORDER BY completion_date DESC LIMIT 5");
    $completedHires = $stmtCompleted->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $completedHires = [];
}

// Generate dynamic tasks based on onboarding plan and progress (no separate table needed)
function getDynamicTasks($hire, $onboardingPlanDurations) {
    $tasks = ['pending' => [], 'completed' => [], 'overdue' => []];
    
    if (!$hire) return $tasks;
    
    $currentDay = $hire['current_day'];
    $totalDays = $hire['onboarding_days'];
    $plan = $hire['onboarding_plan'];
    
    // Define task templates for each plan
    $taskTemplates = [
        'standard' => [
            ['Send welcome email and contract', 0, 'HR Department'],
            ['Prepare faculty office and workstation', 1, 'IT Department'],
            ['Schedule new faculty orientation', 2, 'Academic Affairs'],
            ['Create faculty record in system', 0, 'HR Department'],
            ['Assign faculty mentor', 1, 'Department Chair'],
            ['Faculty handbook and policy review', 3, 'HR Department'],
            ['Department introductions and meeting', 2, 'Department Chair'],
            ['Learning Management System access', 4, 'IT Department'],
            ['Curriculum and syllabus review', 5, 'Department Chair'],
            ['Classroom technology setup', 6, 'IT Department'],
            ['Faculty email and account creation', 1, 'IT Department'],
            ['Library resource access setup', 7, 'Library Department'],
            ['First week faculty check-in', 5, 'Department Chair'],
            ['Onboarding completion review', 9, 'HR Department']
        ],
        'it_instructor' => [
            ['Send welcome email and contract', 0, 'HR Department'],
            ['Prepare IT lab and faculty workstation', 1, 'IT Department'],
            ['Schedule BSIS department orientation', 2, 'BSIS Chair'],
            ['Create faculty record in system', 0, 'HR Department'],
            ['Assign senior IT faculty mentor', 1, 'BSIS Chair'],
            ['Faculty handbook and academic policies', 3, 'HR Department'],
            ['BSIS department introductions', 2, 'BSIS Chair'],
            ['Learning Management System (Canvas) training', 4, 'IT Department'],
            ['IT curriculum and course materials review', 5, 'BSIS Chair'],
            ['Computer lab and software access setup', 6, 'IT Department'],
            ['Specialized software installation', 7, 'IT Department'],
            ['Development environment setup', 8, 'IT Department'],
            ['Faculty email and technology accounts', 1, 'IT Department'],
            ['Library and research database access', 7, 'Library Department'],
            ['Academic integrity and ethics training', 9, 'Academic Affairs'],
            ['Student information system training', 10, 'Registrar Office'],
            ['First teaching observation schedule', 11, 'BSIS Chair'],
            ['Faculty development program introduction', 12, 'Academic Affairs'],
            ['Onboarding completion and teaching readiness', 13, 'HR Department']
        ]
    ];
    
    // Use the plan-specific tasks or fall back to standard
    $tasksForPlan = $taskTemplates[$plan] ?? $taskTemplates['standard'];
    
    $today = time();
    $startDate = strtotime($hire['start_date']);
    
    foreach ($tasksForPlan as $index => $task) {
        $dueDate = $startDate + ($task[1] * 24 * 60 * 60);
        $isCompleted = $currentDay > $task[1];
        $isOverdue = !$isCompleted && $dueDate < $today;
        
        $taskData = [
            'id' => $index + 1,
            'title' => $task[0],
            'due_date' => date('Y-m-d', $dueDate),
            'assignee' => $task[2],
            'scheduled_day' => $task[1] + 1
        ];
        
        if ($isCompleted) {
            $tasks['completed'][] = $taskData;
        } elseif ($isOverdue) {
            $tasks['overdue'][] = $taskData;
        } else {
            $tasks['pending'][] = $taskData;
        }
    }
    
    return $tasks;
}

// Get tasks for the first active hire
$tasks = ['pending' => [], 'completed' => [], 'overdue' => []];
if (count($activeHires) > 0) {
    $tasks = getDynamicTasks($activeHires[0], $onboardingPlanDurations);
}

// Calculate stats
$activeCount = count($activeHires);
$completedCount = count($completedHires);

$stageCounts = [
    'preboarding' => 0,
    'firstday' => 0,
    'firstweek' => 0,
    'firstmonth' => 0
];

foreach ($activeHires as $hire) {
    $startDate = strtotime($hire['start_date']);
    $daysDiff = floor((time() - $startDate) / (60 * 60 * 24));
    
    if ($daysDiff < 0) {
        $stageCounts['preboarding']++;
    } elseif ($daysDiff <= 1) {
        $stageCounts['firstday']++;
    } elseif ($daysDiff <= 7) {
        $stageCounts['firstweek']++;
    } else {
        $stageCounts['firstmonth']++;
    }
}

$checklistItems = [
    ['id' => 1, 'title' => 'Employment contract signed', 'completed' => true],
    ['id' => 2, 'title' => 'Tax forms completed', 'completed' => true],
    ['id' => 3, 'title' => 'Benefits enrollment', 'completed' => false],
    ['id' => 4, 'title' => 'Equipment assigned', 'completed' => false],
    ['id' => 5, 'title' => 'Security training completed', 'completed' => false]
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Onboarding - Talent Acquisition System</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Your existing CSS styles remain exactly the same */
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
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: var(--bg-primary);
            color: var(--text-primary);
            min-height: 100vh;
            overflow-x: hidden;
        }

        .main-content {
            padding: 20px;
            width: 100%;
            max-width: 1600px;
            margin: 0 auto;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .back-button {
            background: var(--bg-secondary);
            color: var(--text-primary);
            border: 1px solid var(--border);
            padding: 10px 18px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-size: 14px;
        }

        .back-button:hover {
            background: var(--bg-tertiary);
            border-color: var(--accent);
            transform: translateX(-3px);
            color: var(--text-primary);
        }

        .page-title {
            font-size: 1.8rem;
            font-weight: 600;
        }

        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .card {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px var(--shadow);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px var(--shadow);
        }

        .card-header-stats {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .card-title {
            font-size: 0.9rem;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .card-icon {
            width: 45px;
            height: 45px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
        }

        .icon-primary {
            background: rgba(0, 217, 255, 0.15);
            color: var(--accent);
        }

        .icon-success {
            background: rgba(0, 255, 136, 0.15);
            color: var(--success);
        }

        .icon-warning {
            background: rgba(255, 165, 2, 0.15);
            color: var(--warning);
        }

        .icon-danger {
            background: rgba(255, 71, 87, 0.15);
            color: var(--danger);
        }

        .card-value {
            font-size: 2.2rem;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .btn-primary {
            background: var(--accent);
            color: var(--text-primary);
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 500;
            font-size: 14px;
        }

        .btn-primary:hover {
            background: var(--accent-hover);
            transform: translateY(-2px);
        }

        .btn-secondary {
            background: var(--bg-secondary);
            color: var(--text-primary);
            border: 1px solid var(--border);
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 500;
            font-size: 0.85rem;
        }

        .btn-secondary:hover {
            background: var(--bg-tertiary);
            border-color: var(--accent);
        }

        .btn-success {
            background: rgba(0, 255, 136, 0.2);
            color: var(--success);
            border: 1px solid var(--success);
            padding: 6px 12px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.85rem;
        }

        .btn-success:hover {
            background: rgba(0, 255, 136, 0.3);
        }

        .btn-warning {
            background: rgba(255, 165, 2, 0.2);
            color: var(--warning);
            border: 1px solid var(--warning);
            padding: 6px 12px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.7rem;
        }

        .btn-warning:hover {
            background: rgba(255, 165, 2, 0.3);
        }

        .pipeline-container {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 25px;
            box-shadow: 0 4px 12px var(--shadow);
            margin-bottom: 30px;
        }

        .pipeline-title {
            font-size: 1.2rem;
            margin-bottom: 20px;
            color: var(--text-primary);
        }

        .pipeline-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            text-align: center;
        }

        .stage-item {
            padding: 20px;
            background: var(--bg-secondary);
            border-radius: 10px;
            border: 1px solid var(--border);
        }

        .stage-count {
            font-size: 2rem;
            font-weight: bold;
            color: var(--accent);
            margin-bottom: 10px;
        }

        .stage-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .content-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }

        .section-card {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px var(--shadow);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }

        .section-title {
            font-size: 1.1rem;
            color: var(--text-primary);
        }

        .filter-group {
            display: flex;
            gap: 5px;
        }

        .filter-btn {
            background: var(--bg-secondary);
            color: var(--text-secondary);
            border: 1px solid var(--border);
            padding: 6px 12px;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.8rem;
        }

        .filter-btn.active {
            background: var(--accent);
            color: var(--text-primary);
            border-color: var(--accent);
        }

        .onboarding-item {
            background: var(--bg-secondary);
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 15px;
            border: 1px solid var(--border);
        }

        .onboarding-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 10px;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .avatar {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--accent), #6c5ce7);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            font-size: 1.2rem;
        }

        .user-details h5 {
            margin: 0 0 5px 0;
            font-size: 1rem;
            color: var(--text-primary);
        }

        .user-details p {
            margin: 2px 0;
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        .badge {
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
        }

        .badge-warning {
            background: rgba(255, 165, 2, 0.2);
            color: var(--warning);
        }

        .badge-success {
            background: rgba(0, 255, 136, 0.2);
            color: var(--success);
        }

        .badge-primary {
            background: rgba(0, 217, 255, 0.2);
            color: var(--accent);
        }

        .progress-container {
            margin-top: 10px;
        }

        .progress-bar-container {
            width: 100%;
            height: 8px;
            background: var(--bg-tertiary);
            border-radius: 10px;
            overflow: hidden;
            margin-top: 8px;
        }

        .progress-bar-fill {
            height: 100%;
            background: linear-gradient(90deg, var(--accent), #6c5ce7);
            transition: width 0.3s ease;
        }

        .progress-text {
            font-size: 0.85rem;
            color: var(--text-secondary);
            margin-top: 5px;
        }

        .tab-container {
            margin-top: 15px;
        }

        .tab-buttons {
            display: flex;
            gap: 10px;
            margin-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }

        .tab-btn {
            background: none;
            border: none;
            color: var(--text-secondary);
            padding: 10px 15px;
            cursor: pointer;
            border-bottom: 2px solid transparent;
            transition: all 0.3s ease;
        }

        .tab-btn.active {
            color: var(--accent);
            border-bottom-color: var(--accent);
        }

        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        .task-item {
            background: var(--bg-tertiary);
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 10px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            border: 1px solid var(--border);
        }

        .task-details h6 {
            margin: 0 0 5px 0;
            font-size: 0.9rem;
            color: var(--text-primary);
        }

        .task-details small {
            color: var(--text-muted);
            font-size: 0.75rem;
        }

        .checklist-item {
            padding: 12px;
            background: var(--bg-secondary);
            border-radius: 8px;
            margin-bottom: 10px;
            border: 1px solid var(--border);
        }

        .form-check {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-check input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: var(--accent);
        }

        .form-check label {
            cursor: pointer;
            color: var(--text-primary);
            font-size: 0.9rem;
        }

        .table-container {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px var(--shadow);
        }

        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
        }

        th, td {
            padding: 14px 16px;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }

        th {
            color: var(--text-secondary);
            font-weight: 600;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        tr:hover {
            background: rgba(255, 255, 255, 0.03);
        }

        .form-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.85);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .form-modal.active {
            display: flex;
        }

        .form-container {
            background: var(--bg-card);
            border-radius: 12px;
            width: 900px;
            max-width: 100%;
            padding: 30px;
            box-shadow: 0 10px 40px var(--shadow);
            max-height: 90vh;
            overflow-y: auto;
        }

        .form-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .form-title {
            font-size: 1.4rem;
            font-weight: 600;
        }

        .close-btn {
            background: none;
            border: none;
            font-size: 28px;
            cursor: pointer;
            color: var(--text-muted);
            transition: color 0.3s ease;
            line-height: 1;
        }

        .close-btn:hover {
            color: var(--text-primary);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: var(--text-secondary);
            font-weight: 500;
            font-size: 0.9rem;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            background: var(--bg-secondary);
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--text-primary);
            font-size: 14px;
            transition: border-color 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--accent);
        }

        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2300d9ff' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
            padding-right: 40px;
        }

        textarea.form-control {
            resize: vertical;
            min-height: 80px;
        }

        .applicant-info {
            background: var(--bg-secondary);
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid var(--accent);
        }

        .applicant-info h6 {
            margin-bottom: 10px;
            color: var(--text-primary);
        }

        .applicant-info p {
            margin: 5px 0;
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }

        .form-footer {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
        }

        .message {
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 0.95rem;
            background: rgba(0, 217, 255, 0.15);
            color: var(--accent);
            border-left: 3px solid var(--accent);
        }

        @media (max-width: 1200px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .dashboard-cards {
                grid-template-columns: 1fr;
            }

            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }

            .pipeline-grid {
                grid-template-columns: 1fr 1fr;
            }

            .form-row {
                grid-template-columns: 1fr;
            }
        }

        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--bg-secondary);
        }

        ::-webkit-scrollbar-thumb {
            background: var(--border);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--accent);
        }
    </style>
</head>
<body>
    <?php if($message): ?>
        <div class="message" style="position: fixed; top: 20px; right: 20px; z-index: 3000;">
            <i class="fas fa-info-circle"></i>
            <?php echo htmlspecialchars($message); ?>
        </div>
    <?php endif; ?>

    <div class="main-content">
        <div class="header">
            <div class="header-left">
                <a href="dashboard.php" class="back-button">
                    <i class="fas fa-arrow-left"></i> Back to Home
                </a>
                <h1 class="page-title">Employee Onboarding</h1>
            </div>
            <button class="btn-primary" onclick="openModal()">
                <i class="fas fa-plus"></i> Add New Onboarding
            </button>
        </div>

        <div class="dashboard-cards">
            <div class="card">
                <div class="card-header-stats">
                    <div class="card-title">Active Onboarding</div>
                    <div class="card-icon icon-primary">
                        <i class="fas fa-user-plus"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $activeCount; ?></div>
            </div>
            <div class="card">
                <div class="card-header-stats">
                    <div class="card-title">Completed This Month</div>
                    <div class="card-icon icon-success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $completedCount; ?></div>
            </div>
            <div class="card">
                <div class="card-header-stats">
                    <div class="card-title">Tasks Completed</div>
                    <div class="card-icon icon-warning">
                        <i class="fas fa-tasks"></i>
                    </div>
                </div>
                <div class="card-value">
                    <?php 
                    $totalTasks = count($tasks['pending']) + count($tasks['completed']) + count($tasks['overdue']);
                    $completedTasks = count($tasks['completed']);
                    echo $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100) : 0;
                    ?>%
                </div>
            </div>
            <div class="card">
                <div class="card-header-stats">
                    <div class="card-title">Avg. Days to Complete</div>
                    <div class="card-icon icon-danger">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                <div class="card-value">
                    <?php
                    $totalDays = 0;
                    $count = 0;
                    foreach ($completedHires as $hire) {
                        if (!empty($hire['completion_date']) && !empty($hire['start_date'])) {
                            $start = new DateTime($hire['start_date']);
                            $end = new DateTime($hire['completion_date']);
                            $totalDays += $start->diff($end)->days;
                            $count++;
                        }
                    }
                    echo $count > 0 ? round($totalDays / $count, 1) : '0';
                    ?>
                </div>
            </div>
        </div>

        <div class="pipeline-container">
            <h3 class="pipeline-title">Onboarding Pipeline</h3>
            <div class="pipeline-grid">
                <div class="stage-item">
                    <div class="stage-count"><?php echo $stageCounts['preboarding']; ?></div>
                    <div class="stage-label">Pre-Boarding</div>
                </div>
                <div class="stage-item">
                    <div class="stage-count"><?php echo $stageCounts['firstday']; ?></div>
                    <div class="stage-label">First Day</div>
                </div>
                <div class="stage-item">
                    <div class="stage-count"><?php echo $stageCounts['firstweek']; ?></div>
                    <div class="stage-label">First Week</div>
                </div>
                <div class="stage-item">
                    <div class="stage-count"><?php echo $stageCounts['firstmonth']; ?></div>
                    <div class="stage-label">First Month</div>
                </div>
            </div>
        </div>

        <div class="content-grid">
            <div class="section-card">
                <div class="section-header">
                    <h3 class="section-title">Active Onboarding</h3>
                    <div class="filter-group">
                        <button class="filter-btn active" data-filter="all">All</button>
                        <button class="filter-btn" data-filter="week">This Week</button>
                    </div>
                </div>
                <div id="active-list">
                    <?php if(empty($activeHires)): ?>
                        <p style="text-align: center; color: var(--text-muted);">No active onboardings.</p>
                    <?php else: ?>
                        <?php foreach($activeHires as $hire): 
                            $startDate = strtotime($hire['start_date']);
                            $daysDiff = floor((time() - $startDate) / (60 * 60 * 24));
                            $progress = $hire['progress'];
                            $status = "Pre-boarding";
                            $daysRemaining = $hire['days_remaining'];
                            
                            if ($daysDiff >= 0) {
                                if ($daysDiff <= 1) {
                                    $status = "Day 1";
                                } elseif ($daysDiff <= 7) {
                                    $status = "Week 1";
                                } else {
                                    $status = "Month 1";
                                }
                            }
                            
                            $initials = strtoupper(substr($hire['first_name'],0,1) . substr($hire['last_name'],0,1));
                        ?>
                            <div class="onboarding-item">
                                <div class="onboarding-header">
                                    <div class="user-info">
                                        <div class="avatar"><?php echo htmlspecialchars($initials); ?></div>
                                        <div class="user-details">
                                            <h5><?php echo htmlspecialchars($hire['first_name'].' '.$hire['last_name']); ?></h5>
                                            <p><?php echo htmlspecialchars($hire['position']); ?></p>
                                            <p><i class="fas fa-calendar"></i> Start: <?php echo date("M d, Y", strtotime($hire['start_date'])); ?></p>
                                            <p><i class="fas fa-clock"></i> Day <?php echo $hire['current_day']; ?> of <?php echo $hire['onboarding_days']; ?> • <?php echo $daysRemaining; ?> days remaining</p>
                                        </div>
                                    </div>
                                    <span class="badge badge-warning"><?php echo $status; ?></span>
                                </div>
                                <div class="progress-container">
                                    <div class="progress-bar-container">
                                        <div class="progress-bar-fill" style="width: <?php echo $progress; ?>%;"></div>
                                    </div>
                                    <div class="progress-text"><?php echo $progress; ?>% Complete</div>
                                </div>
                                <div style="margin-top: 10px; text-align: right; display: flex; gap: 10px; justify-content: flex-end;">
                                    <form method="post" style="margin: 0;">
                                        <input type="hidden" name="hire_id" value="<?php echo $hire['id']; ?>">
                                        <button type="submit" name="update_progress" class="btn-warning">
                                            <i class="fas fa-forward"></i> Advance Day
                                        </button>
                                    </form>
                                    <form method="post" style="margin: 0;">
                                        <input type="hidden" name="hire_id" value="<?php echo $hire['id']; ?>">
                                        <button type="submit" name="complete_onboarding" class="btn-success">
                                            <i class="fas fa-check"></i> Mark Complete
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <div class="section-card">
                <div class="section-header">
                    <h3 class="section-title">Onboarding Tasks</h3>
                </div>
                <div class="tab-container">
                    <div class="tab-buttons">
                        <button class="tab-btn active" data-tab="pending">Pending (<?php echo count($tasks['pending']); ?>)</button>
                        <button class="tab-btn" data-tab="completed">Completed (<?php echo count($tasks['completed']); ?>)</button>
                        <button class="tab-btn" data-tab="overdue">Overdue (<?php echo count($tasks['overdue']); ?>)</button>
                    </div>
                    <div class="tab-content active" id="pending">
                        <?php foreach($tasks['pending'] as $task): ?>
                        <div class="task-item">
                            <div class="task-details">
                                <h6><?php echo htmlspecialchars($task['title']); ?></h6>
                                <small><i class="fas fa-calendar"></i> Due: <?php echo date("M d, Y", strtotime($task['due_date'])); ?></small>
                                <small style="margin-left: 10px;"><i class="fas fa-user"></i> <?php echo htmlspecialchars($task['assignee']); ?></small>
                                <?php if (isset($task['scheduled_day'])): ?>
                                    <small style="margin-left: 10px;"><i class="fas fa-calendar-day"></i> Day <?php echo $task['scheduled_day']; ?></small>
                                <?php endif; ?>
                            </div>
                            <span class="badge badge-primary">Pending</span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="tab-content" id="completed">
                        <?php foreach($tasks['completed'] as $task): ?>
                        <div class="task-item">
                            <div class="task-details">
                                <h6><?php echo htmlspecialchars($task['title']); ?></h6>
                                <small><i class="fas fa-calendar"></i> Due: <?php echo date("M d, Y", strtotime($task['due_date'])); ?></small>
                                <small style="margin-left: 10px;"><i class="fas fa-user"></i> <?php echo htmlspecialchars($task['assignee']); ?></small>
                                <?php if (isset($task['scheduled_day'])): ?>
                                    <small style="margin-left: 10px;"><i class="fas fa-calendar-day"></i> Day <?php echo $task['scheduled_day']; ?></small>
                                <?php endif; ?>
                            </div>
                            <span class="badge badge-success">Completed</span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="tab-content" id="overdue">
                        <?php foreach($tasks['overdue'] as $task): ?>
                        <div class="task-item">
                            <div class="task-details">
                                <h6><?php echo htmlspecialchars($task['title']); ?></h6>
                                <small><i class="fas fa-calendar"></i> Due: <?php echo date("M d, Y", strtotime($task['due_date'])); ?></small>
                                <small style="margin-left: 10px;"><i class="fas fa-user"></i> <?php echo htmlspecialchars($task['assignee']); ?></small>
                                <?php if (isset($task['scheduled_day'])): ?>
                                    <small style="margin-left: 10px;"><i class="fas fa-calendar-day"></i> Day <?php echo $task['scheduled_day']; ?></small>
                                <?php endif; ?>
                            </div>
                            <span class="badge" style="background: rgba(255, 71, 87, 0.2); color: var(--danger);">Overdue</span>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div style="margin-top: 30px;">
                    <h3 class="section-title" style="margin-bottom: 15px;">Onboarding Checklist</h3>
                    <?php foreach($checklistItems as $item): ?>
                    <div class="checklist-item">
                        <div class="form-check">
                            <input type="checkbox" id="check-<?php echo $item['id']; ?>" <?php echo $item['completed'] ? 'checked' : ''; ?>>
                            <label for="check-<?php echo $item['id']; ?>"><?php echo htmlspecialchars($item['title']); ?></label>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="table-container">
            <h3 class="section-title">Recently Completed Onboardings</h3>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Employee</th>
                            <th>Position</th>
                            <th>Department</th>
                            <th>Start Date</th>
                            <th>Completion Date</th>
                            <th>Duration</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(empty($completedHires)): ?>
                            <tr>
                                <td colspan="8" style="text-align: center; color: var(--text-muted);">No completed onboardings yet.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach($completedHires as $hire): 
                                $start = new DateTime($hire['start_date']);
                                $end = new DateTime($hire['completion_date']);
                                $duration = $start->diff($end)->days;
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars($hire['first_name'].' '.$hire['last_name']); ?></td>
                                <td><?php echo htmlspecialchars($hire['position']); ?></td>
                                <td><?php echo htmlspecialchars($hire['department']); ?></td>
                                <td><?php echo date("M d, Y", strtotime($hire['start_date'])); ?></td>
                                <td><?php echo date("M d, Y", strtotime($hire['completion_date'])); ?></td>
                                <td><?php echo $duration; ?> days</td>
                                <td><span class="badge badge-success">Completed</span></td>
                                <td>
                                    <button class="btn-secondary">
                                        <i class="fas fa-eye"></i> View
                                    </button>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Add New Hire Modal -->
    <div class="form-modal" id="addModal">
        <div class="form-container">
            <div class="form-header">
                <h5 class="form-title">Add New Onboarding</h5>
                <button class="close-btn" onclick="closeModal()">&times;</button>
            </div>
            <form method="post" action="">
                <div class="form-group">
                    <label for="application_id">Select Applicant *</label>
                    <select class="form-control" id="application_id" name="application_id" required onchange="updateApplicantInfo()">
                        <option value="">Select Applicant</option>
                        <?php foreach ($applicants as $applicant): ?>
                            <option value="<?= $applicant['id'] ?>" 
                                    data-name="<?= htmlspecialchars($applicant['full_name']) ?>" 
                                    data-email="<?= htmlspecialchars($applicant['email']) ?>" 
                                    data-position="<?= htmlspecialchars($applicant['position']) ?>">
                                <?= htmlspecialchars($applicant['full_name']) ?> - <?= htmlspecialchars($applicant['position']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div id="applicantInfo" class="applicant-info" style="display: none;">
                    <h6>Applicant Information</h6>
                    <p><strong>Name:</strong> <span id="selectedName"></span></p>
                    <p><strong>Email:</strong> <span id="selectedEmail"></span></p>
                    <p><strong>Position:</strong> <span id="selectedPosition"></span></p>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="startDate">Start Date *</label>
                        <input type="date" class="form-control" id="startDate" name="start_date" required>
                    </div>
                    <div class="form-group">
                        <label for="manager">Manager *</label>
                        <select class="form-control" id="manager" name="manager" required>
                            <option value="">Select manager...</option>
                            <option value="Dr. Sarah Johnson (BSIS Chair)">Dr. Sarah Johnson (BSIS Chair)</option>
                            <option value="Dr. Michael Chen (BSCrim Chair)">Dr. Michael Chen (BSCrim Chair)</option>
                            <option value="Dr. Emily Williams (BSTM Chair)">Dr. Emily Williams (BSTM Chair)</option>
                            <option value="Dr. David Brown (BSHRM Chair)">Dr. David Brown (BSHRM Chair)</option>
                            <option value="Dr. Maria Garcia (BSED Chair)">Dr. Maria Garcia (BSED Chair)</option>
                            <option value="Dr. Robert Wilson (BSCpE Chair)">Dr. Robert Wilson (BSCpE Chair)</option>
                            <option value="Dr. Lisa Anderson (BSBA Chair)">Dr. Lisa Anderson (BSBA Chair)</option>
                        </select>
                    </div>
                </div>
                <div class="form-group">
                    <label for="onboardingPlan">Onboarding Plan *</label>
                    <select class="form-control" id="onboardingPlan" name="onboarding_plan" required>
                        <option value="">Select onboarding plan...</option>
                        <option value="standard">Standard Faculty (10 days)</option>
                        <option value="it_instructor">IT Instructor (14 days)</option>
                        <option value="criminology_instructor">Criminology Instructor (10 days)</option>
                        <option value="tourism_instructor">Tourism Instructor (10 days)</option>
                        <option value="hospitality_instructor">Hospitality Instructor (10 days)</option>
                        <option value="education_instructor">Education Instructor (10 days)</option>
                        <option value="engineering_instructor">Engineering Instructor (14 days)</option>
                        <option value="business_instructor">Business Instructor (10 days)</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="notes">Notes</label>
                    <textarea class="form-control" id="notes" name="notes"></textarea>
                </div>
                <div class="form-footer">
                    <button type="button" class="btn-secondary" onclick="closeModal()">Cancel</button>
                    <button type="submit" name="add_new_hire" class="btn-primary">Start Onboarding</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function openModal() {
            document.getElementById('addModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('addModal').classList.remove('active');
        }

        function updateApplicantInfo() {
            const select = document.getElementById('application_id');
            const selectedOption = select.options[select.selectedIndex];
            const applicantInfo = document.getElementById('applicantInfo');
            
            if (selectedOption.value) {
                document.getElementById('selectedName').textContent = selectedOption.getAttribute('data-name');
                document.getElementById('selectedEmail').textContent = selectedOption.getAttribute('data-email');
                document.getElementById('selectedPosition').textContent = selectedOption.getAttribute('data-position');
                applicantInfo.style.display = 'block';
            } else {
                applicantInfo.style.display = 'none';
            }
        }

        // Tab functionality
        document.querySelectorAll('.tab-btn').forEach(button => {
            button.addEventListener('click', function() {
                document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
                document.querySelectorAll('.tab-content').forEach(content => content.classList.remove('active'));
                
                this.classList.add('active');
                document.getElementById(this.getAttribute('data-tab')).classList.add('active');
            });
        });

        // Filter functionality
        document.querySelectorAll('.filter-btn').forEach(button => {
            button.addEventListener('click', function() {
                document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
                this.classList.add('active');
                
                const filter = this.getAttribute('data-filter');
                const items = document.querySelectorAll('.onboarding-item');
                
                if (filter === 'week') {
                    items.forEach((item, index) => {
                        item.style.display = index < 2 ? 'block' : 'none';
                    });
                } else {
                    items.forEach(item => {
                        item.style.display = 'block';
                    });
                }
            });
        });

        // Enhanced checklist functionality
        document.querySelectorAll('.form-check input[type="checkbox"]').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                const itemId = this.getAttribute('data-id');
                fetch('onboarding.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `toggle_checklist=1&checklist_id=${itemId}&completed=${this.checked}`
                })
                .then(response => response.json())
                .then(data => {
                    if (!data.success) {
                        this.checked = !this.checked; // revert on error
                        alert('Error updating checklist item');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    this.checked = !this.checked; // revert on error
                });
            });
        });

        // Task completion handler
        document.querySelectorAll('.task-complete-btn').forEach(button => {
            button.addEventListener('click', function() {
                const taskId = this.getAttribute('data-task-id');
                if (confirm('Mark this task as completed?')) {
                    const form = document.createElement('form');
                    form.method = 'POST';
                    form.innerHTML = `
                        <input type="hidden" name="complete_task" value="1">
                        <input type="hidden" name="task_id" value="${taskId}">
                    `;
                    document.body.appendChild(form);
                    form.submit();
                }
            });
        });

        // Progress update functionality
        function updateProgress(hireId) {
            fetch('onboarding.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `update_progress=1&hire_id=${hireId}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    location.reload();
                } else {
                    alert('Error updating progress');
                }
            })
            .catch(error => console.error('Error:', error));
        }

        // Auto-refresh active hires every 5 minutes
        setInterval(() => {
            if (!document.hidden) {
                location.reload();
            }
        }, 300000);
    </script>
</body>
</html>