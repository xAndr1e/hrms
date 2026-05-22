<?php
session_start(); 
include "db.php";
include_once "admin_config.php";

/******************************
 * 1) SESSION / USER CONTEXT
 ******************************/

if (!isset($_SESSION['employee_id'])) {
    header("Location: http://localhost/HRMS/modules/learning/login.php");
    exit();
}

$employeeType = $_SESSION['employee_type'] ?? '';
$username     = $_SESSION['username']      ?? '';
$position     = $_SESSION['position']      ?? 'Not Set';
$currentEmployeeId = $_SESSION['employee_id'] ?? '';

// Admin check using automatic detection from admin_config.php
// $isAdmin is already set by admin_config.php - no need to call isAdmin() function

/********************************************
 * 2) FETCH EMPLOYEES FROM em_employee TABLE
 ********************************************/
$all_employees = [];
try {
    $stmt = $pdo->query("
        SELECT 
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
        ORDER BY full_name
    ");
    $all_employees = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    error_log("Employee fetch failed: " . $e->getMessage());
}

/********************************************
 * 3) HANDLE CERTIFICATE VIEWING
 ********************************************/
if (isset($_GET['view_certificate'])) {
    $certId = $_GET['cert_id'] ?? '';
    
    if ($certId) {
        try {
            // Get certificate details with security check
            if ($isAdmin) {
                $stmt = $pdo->prepare("SELECT * FROM lad_certifications WHERE certification_id = ?");
                $stmt->execute([$certId]);
            } else {
                $stmt = $pdo->prepare("SELECT * FROM lad_certifications WHERE certification_id = ? AND employee_id = ?");
                $stmt->execute([$certId, $currentEmployeeId]);
            }
            
            $cert = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($cert) {
                // Get employee details
                $employee_name = 'Unknown Employee';
                $emp_dept = 'N/A';
                $emp_pos = 'N/A';
                
                foreach ($all_employees as $emp) {
                    if ($emp['employee_id'] == $cert['employee_id']) {
                        $employee_name = $emp['full_name'];
                        $emp_dept = $emp['department'] ?? 'N/A';
                        $emp_pos = $emp['position'] ?? 'N/A';
                        break;
                    }
                }
                
                // Store certificate data for modal display
                $viewCert = $cert;
                $viewCert['employee_name'] = $employee_name;
                $viewCert['department'] = $emp_dept;
                $viewCert['position_title'] = $emp_pos;
            }
        } catch(PDOException $e) {
            error_log("Certificate view failed: " . $e->getMessage());
        }
    }
}

/********************************************
 * 4) HANDLE DELETE CERTIFICATION (ADMIN ONLY)
 ********************************************/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_certification']) && $isAdmin) {
    $certId = $_POST['cert_id'] ?? '';
    
    if ($certId) {
        try {
            $deleteStmt = $pdo->prepare("DELETE FROM lad_certifications WHERE certification_id = ?");
            $deleteStmt->execute([$certId]);
            
            header("Location: ?deleted=1");
            exit;
        } catch(PDOException $e) {
            error_log("Delete certification failed: " . $e->getMessage());
            header("Location: ?deleted=0");
            exit;
        }
    }
}

/********************************************
 * 5) HANDLE ADD NEW CERTIFICATION (ADMIN ONLY)
 ********************************************/
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_certification']) && $isAdmin) {
    try {
        $employee_id      = $_POST['employee_id'] ?? '';
        $certificate_name = $_POST['certificate_name'] ?? '';
        $issued_date      = $_POST['issued_date'] ?? '';
        $expiry_date      = $_POST['expiry_date'] ?? '';
        $status           = $_POST['status'] ?? 'Valid';
        $course_id        = $_POST['course_id'] ?? null;

        // VALIDATION 1: Check expiry date is at least 5 years from issued date
        if ($expiry_date) {
            $issued = new DateTime($issued_date);
            $expiry = new DateTime($expiry_date);
            $interval = $issued->diff($expiry);
            $years_diff = $interval->y + ($interval->m / 12);
            
            if ($years_diff < 5) {
                header("Location: ?added=0&error=" . urlencode("Certificate expiry must be at least 5 years from issue date"));
                exit;
            }
        }

        // VALIDATION 2: Check employee's skills gap analysis result
        $skillsGapStmt = $pdo->prepare("
            SELECT skill_name, current_level, required_level, gap_notes 
            FROM lad_skillsgap_analysis 
            WHERE employee_id = ? 
            ORDER BY analysis_date DESC
        ");
        $skillsGapStmt->execute([$employee_id]);
        $skillsGaps = $skillsGapStmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (!empty($skillsGaps)) {
            // Count how many skills have "Low" or "Beginner" current level
            $lowSkillCount = 0;
            $totalSkills = count($skillsGaps);
            
            foreach ($skillsGaps as $gap) {
                $currentLevel = strtolower($gap['current_level'] ?? '');
                // Check if current level is Low, Beginner, or Basic
                if (in_array($currentLevel, ['low', 'beginner', 'basic', 'novice'])) {
                    $lowSkillCount++;
                }
            }
            
            // If more than 50% of skills are low level, prevent certification
            $lowPercentage = ($lowSkillCount / $totalSkills) * 100;
            if ($lowPercentage > 50) {
                header("Location: ?added=0&error=" . urlencode("Cannot add certification: Employee has too many low-level skills ($lowSkillCount out of $totalSkills skills are at beginner/low level - " . round($lowPercentage, 1) . "%). Employee needs skill improvement first."));
                exit;
            }
        }

        // Handle file upload
        $uploaded_file = '';
        if (isset($_FILES['certificate_file']) && $_FILES['certificate_file']['error'] === 0) {
            $upload_dir = 'cert_files/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0777, true);
            }
            
            $file_ext = pathinfo($_FILES['certificate_file']['name'], PATHINFO_EXTENSION);
            $uploaded_file = 'cert_' . $employee_id . '_' . time() . '.' . $file_ext;
            
            if (!move_uploaded_file($_FILES['certificate_file']['tmp_name'], $upload_dir . $uploaded_file)) {
                $uploaded_file = '';
            }
        }

        // Insert Certification
        $stmt = $pdo->prepare("
            INSERT INTO lad_certifications 
            (employee_id, course_id, certificate_name, issued_date, expiry_date, status) 
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $employee_id,
            $course_id,
            $certificate_name,
            $issued_date,
            $expiry_date ?: null,
            $status
        ]);

        header("Location: ?added=1");
        exit;

    } catch(PDOException $e) {
        header("Location: ?added=0&error=" . urlencode($e->getMessage()));
        exit;
    }
}

/********************************************
 * 6) HANDLE AJAX REQUEST FOR PAST COURSES
 ********************************************/
if (isset($_GET['ajax']) && $_GET['ajax'] === 'past_courses' && isset($_GET['employee_id'])) {
    $employee_id = $_GET['employee_id'];
    
    // Security check: Non-admin users can only see their own records
    if (!$isAdmin && $employee_id != $currentEmployeeId) {
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Access denied']);
        exit;
    }
    
    try {
        $stmt = $pdo->prepare("
            SELECT certification_id, certificate_name, issued_date, expiry_date, status 
            FROM lad_certifications 
            WHERE employee_id = ? 
            ORDER BY issued_date DESC
        ");
        $stmt->execute([$employee_id]);
        $courses = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        header('Content-Type: application/json');
        echo json_encode($courses);
        exit;
    } catch(PDOException $e) {
        header('Content-Type: application/json');
        echo json_encode(['error' => $e->getMessage()]);
        exit;
    }
}

/********************************************
 * 7) FETCH CERTIFICATIONS FROM DATABASE
 ********************************************/
try {
    // Role-based query: Admin sees all, Employee sees only their own
    if ($isAdmin) {
        $stmt = $pdo->query("
            SELECT 
                c.certification_id,
                c.employee_id,
                c.course_id,
                c.certificate_name as course_name,
                c.issued_date as issue_date,
                c.expiry_date,
                c.status as certification_status
            FROM lad_certifications c
            ORDER BY c.employee_id, c.issued_date DESC
        ");
    } else {
        $stmt = $pdo->prepare("
            SELECT 
                c.certification_id,
                c.employee_id,
                c.course_id,
                c.certificate_name as course_name,
                c.issued_date as issue_date,
                c.expiry_date,
                c.status as certification_status
            FROM lad_certifications c
            WHERE c.employee_id = ?
            ORDER BY c.issued_date DESC
        ");
        $stmt->execute([$currentEmployeeId]);
    }
    
    $all_certifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // DEBUG: Check for actual duplicates in the database
    $cert_ids = [];
    $duplicate_ids = [];
    foreach ($all_certifications as $cert) {
        $cert_id = $cert['certification_id'];
        if (in_array($cert_id, $cert_ids)) {
            $duplicate_ids[] = $cert_id;
        }
        $cert_ids[] = $cert_id;
    }

    if (!empty($duplicate_ids)) {
        error_log("DUPLICATE CERTIFICATION IDs FOUND: " . implode(', ', $duplicate_ids));
    }

    // Get employee names from all_employees array
    $employee_names = [];
    foreach ($all_employees as $emp) {
        $employee_names[$emp['employee_id']] = $emp['full_name'];
    }

    // Add employee names to certifications and remove any duplicates
    $unique_certifications = [];
    $seen_cert_ids = [];
    
    foreach ($all_certifications as $cert) {
        $cert_id = $cert['certification_id'];
        
        // Only add if we haven't seen this certification_id before
        if (!in_array($cert_id, $seen_cert_ids)) {
            $cert['employee_name'] = $employee_names[$cert['employee_id']] ?? 'Employee #' . $cert['employee_id'];
            $cert['score'] = null;
            $cert['certification_file'] = '';
            $cert['completion_date'] = $cert['issue_date'];
            
            $unique_certifications[] = $cert;
            $seen_cert_ids[] = $cert_id;
        }
    }
    
    $all_certifications = $unique_certifications;
    
} catch(PDOException $e) {
    die("Database query failed: " . $e->getMessage());
}

/********************************************
 * 8) ADD STATUS (Active/Expired) PER RECORD
 ********************************************/
foreach ($all_certifications as &$cert) {
    $cert['expiry_date']         = $cert['expiry_date']         ?? null;
    $cert['completion_date']     = $cert['completion_date']     ?? null;
    $cert['score']               = $cert['score']               ?? null;
    $cert['certification_file']  = $cert['certification_file']  ?? null;

    $expiry_date  = $cert['expiry_date'] ? new DateTime($cert['expiry_date']) : null;
    $current_date = new DateTime();

    if ($expiry_date && $expiry_date < $current_date) {
        $cert['certification_status'] = 'Expired';
    } else {
        $cert['certification_status'] = $cert['certification_status'] === 'Valid' ? 'Active' : $cert['certification_status'];
    }
    
    // Calculate days until expiry
    if ($expiry_date) {
        $interval = $current_date->diff($expiry_date);
        $days_until_expiry = $interval->days;
        if ($expiry_date < $current_date) {
            $days_until_expiry = -$days_until_expiry;
        }
        $cert['days_until_expiry'] = $days_until_expiry;
    } else {
        $cert['days_until_expiry'] = null;
    }
}
unset($cert);

/********************************************
 * 9) FILTERING
 ********************************************/
$employee_filter = '';
$status_filter   = '';
$expiry_filter   = '';

if ($isAdmin) {
    $employee_filter = isset($_GET['employee']) ? $_GET['employee'] : '';
    $status_filter   = isset($_GET['status']) ? $_GET['status'] : '';
}

// Expiry filter available for both admin and employee
$expiry_filter = isset($_GET['expiry']) ? $_GET['expiry'] : '';

$certifications = $all_certifications;

if ($isAdmin && $employee_filter) {
    $certifications = array_filter($certifications, function($cert) use ($employee_filter) {
        return (isset($cert['employee_id']) && $cert['employee_id'] == $employee_filter) || 
               (isset($cert['employee_name']) && stripos($cert['employee_name'], $employee_filter) !== false);
    });
}

if ($isAdmin && $status_filter) {
    $certifications = array_filter($certifications, function($cert) use ($status_filter) {
        return isset($cert['certification_status']) && 
               strtolower($cert['certification_status']) == strtolower($status_filter);
    });
}

// Filter for certificates expiring within 5 months (150 days)
if ($expiry_filter === 'expiring_soon') {
    $certifications = array_filter($certifications, function($cert) {
        $days = $cert['days_until_expiry'] ?? null;
        return $days !== null && $days >= 0 && $days <= 150;
    });
}

/********************************************
 * 10) UNIQUE EMPLOYEES FOR DROPDOWN (ADMIN ONLY)
 ********************************************/
$employees = [];
if ($isAdmin) {
    $seen_employees = [];
    foreach ($all_certifications as $cert) {
        $key = $cert['employee_id'] ?? '';
        if ($key !== '' && !isset($seen_employees[$key])) {
            $employees[] = [
                'employee_id'   => $cert['employee_id'],
                'employee_name' => $cert['employee_name'] ?? $cert['employee_id']
            ];
            $seen_employees[$key] = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certification Management</title>
    <style>
    /* ALL YOUR EXISTING CSS STYLES REMAIN UNCHANGED */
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
        font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
        background: var(--bg-primary);
        color: var(--text-primary);
        line-height: 1.6;
        min-height: 100vh;
    }

    .container {
        max-width: 1400px;
        margin: 0 auto;
        padding: 20px;
        background: var(--bg-secondary);
        border-radius: 12px;
        box-shadow: 0 8px 32px var(--shadow);
        border: 1px solid var(--border);
        margin-top: 20px;
        margin-bottom: 20px;
    }

    h1 {
        background: var(--gradient);
        -webkit-background-clip: text;
        -webkit-text-fill-color: transparent;
        background-clip: text;
        text-align: center;
        font-size: 2.5rem;
        font-weight: 700;
        margin-bottom: 30px;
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
        background: var(--gradient);
        color: var(--text-primary);
    }

    .role-employee {
        background: rgba(255, 165, 2, 0.2);
        color: var(--warning);
        border: 1px solid var(--warning);
    }

    .flash {
        margin: 20px 0;
        padding: 15px 20px;
        border-radius: 8px;
        font-size: 14px;
        border-left: 4px solid;
        animation: slideIn 0.3s ease-out;
    }

    .flash.success {
        background: rgba(0, 255, 136, 0.1);
        color: var(--success);
        border-left-color: var(--success);
    }

    .flash.error {
        background: rgba(255, 71, 87, 0.1);
        color: var(--danger);
        border-left-color: var(--danger);
    }

    .flash.warning {
        background: rgba(255, 165, 2, 0.1);
        color: var(--warning);
        border-left-color: var(--warning);
    }

    @keyframes slideIn {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .modal {
        display: none;
        position: fixed;
        z-index: 1000;
        left: 0;
        top: 0;
        width: 100%;
        height: 100%;
        background: rgba(15, 15, 35, 0.9);
        backdrop-filter: blur(5px);
        animation: fadeIn 0.3s ease;
    }

    .modal-content {
        background: var(--bg-secondary);
        margin: 5% auto;
        padding: 30px;
        border-radius: 16px;
        width: 90%;
        max-width: 600px;
        border: 1px solid var(--border);
        box-shadow: 0 20px 60px var(--shadow);
        animation: slideUp 0.3s ease;
        max-height: 80vh;
        overflow-y: auto;
    }

    @keyframes fadeIn {
        from { opacity: 0; }
        to { opacity: 1; }
    }

    @keyframes slideUp {
        from { opacity: 0; transform: translateY(50px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .close {
        color: var(--text-muted);
        float: right;
        font-size: 28px;
        font-weight: bold;
        cursor: pointer;
        transition: color 0.3s ease;
    }

    .close:hover {
        color: var(--accent);
    }

    .modal h2 {
        color: var(--text-primary);
        margin-bottom: 25px;
        font-size: 1.5rem;
    }

    .form-group {
        margin-bottom: 20px;
    }

    .form-group label {
        display: block;
        margin-bottom: 8px;
        font-weight: 600;
        color: var(--text-secondary);
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .form-group input, .form-group select, .form-group textarea {
        width: 100%;
        padding: 12px 16px;
        border: 1px solid var(--border);
        background: var(--bg-tertiary);
        color: var(--text-primary);
        border-radius: 8px;
        transition: all 0.3s ease;
        font-size: 14px;
    }

    .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
        outline: none;
        border-color: var(--accent);
        box-shadow: 0 0 0 3px rgba(0, 217, 255, 0.1);
    }

    .btn {
        padding: 12px 24px;
        border: none;
        border-radius: 8px;
        cursor: pointer;
        font-size: 14px;
        font-weight: 600;
        transition: all 0.3s ease;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin-right: 10px;
    }

    .btn-primary {
        background: var(--gradient);
        color: var(--text-primary);
        box-shadow: 0 4px 15px rgba(0, 217, 255, 0.3);
    }

    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(0, 217, 255, 0.4);
    }

    .btn-success {
        background: linear-gradient(135deg, var(--success), #00cc73);
        color: var(--bg-primary);
        box-shadow: 0 4px 15px rgba(0, 255, 136, 0.3);
    }

    .btn-success:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(0, 255, 136, 0.4);
    }

    .btn-danger {
        background: linear-gradient(135deg, var(--danger), #e63946);
        color: var(--text-primary);
        box-shadow: 0 4px 15px rgba(255, 71, 87, 0.3);
    }

    .btn-danger:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(255, 71, 87, 0.4);
    }

    .btn-secondary {
        background: var(--bg-tertiary);
        color: var(--text-secondary);
        border: 1px solid var(--border);
    }

    .btn-secondary:hover {
        background: var(--bg-card);
        color: var(--text-primary);
    }

    .cert-view-modal {
        max-width: 800px;
    }

    .cert-details {
        background: var(--bg-tertiary);
        padding: 25px;
        border-radius: 12px;
        border: 1px solid var(--border);
        margin: 20px 0;
    }

    .cert-header {
        text-align: center;
        border-bottom: 2px solid var(--accent);
        padding-bottom: 20px;
        margin-bottom: 25px;
    }

    .cert-title {
        font-size: 1.8rem;
        font-weight: 700;
        color: var(--accent);
        margin-bottom: 10px;
    }

    .cert-subtitle {
        color: var(--text-secondary);
        font-size: 1rem;
    }

    .cert-info {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }

    .cert-field {
        background: var(--bg-secondary);
        padding: 15px;
        border-radius: 8px;
        border: 1px solid var(--border);
    }

    .cert-field label {
        color: var(--text-muted);
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 5px;
        display: block;
    }

    .cert-field .value {
        color: var(--text-primary);
        font-weight: 600;
        font-size: 14px;
    }

    .cert-actions {
        display: flex;
        gap: 15px;
        justify-content: center;
        margin-top: 25px;
        padding-top: 20px;
        border-top: 1px solid var(--border);
    }

    .filters {
        background: var(--bg-tertiary);
        padding: 25px;
        border-radius: 12px;
        margin-bottom: 30px;
        border: 1px solid var(--border);
        display: flex;
        gap: 20px;
        align-items: center;
        flex-wrap: wrap;
    }

    .filter-group {
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .filter-group label {
        color: var(--text-secondary);
        font-weight: 600;
        white-space: nowrap;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    select, input[type="text"], input[type="date"], input[type="file"], input[type="password"] {
        padding: 12px 16px;
        border: 1px solid var(--border);
        background: var(--bg-card);
        color: var(--text-primary);
        border-radius: 8px;
        min-width: 150px;
        font-size: 14px;
        transition: all 0.3s ease;
    }

    select:focus, input:focus {
        outline: none;
        border-color: var(--accent);
        box-shadow: 0 0 0 3px rgba(0, 217, 255, 0.1);
    }

    .filter-btn {
        padding: 12px 20px;
        background: var(--gradient);
        color: var(--text-primary);
        border: none;
        border-radius: 8px;
        cursor: pointer;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .filter-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(0, 217, 255, 0.4);
    }

    .clear-btn {
        padding: 12px 20px;
        background: var(--bg-tertiary);
        color: var(--text-secondary);
        border: 1px solid var(--border);
        border-radius: 8px;
        cursor: pointer;
        text-decoration: none;
        display: inline-block;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .clear-btn:hover {
        background: var(--bg-card);
        color: var(--text-primary);
    }

    .expiring-soon-badge {
        background: rgba(255, 165, 2, 0.2) !important;
        color: var(--warning) !important;
        border: 2px solid var(--warning) !important;
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 10px;
        font-weight: 700;
        margin-left: 8px;
        display: inline-block;
    }

    table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 20px;
        background: var(--bg-secondary);
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 8px 32px var(--shadow);
    }

    table th {
        background: var(--bg-tertiary);
        color: var(--text-primary);
        padding: 16px 12px;
        text-align: left;
        font-weight: 600;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-bottom: 2px solid var(--border);
    }

    table td {
        padding: 16px 12px;
        border-bottom: 1px solid var(--border);
        color: var(--text-secondary);
        vertical-align: middle;
    }

    table tr:hover {
        background: rgba(0, 217, 255, 0.05) !important;
    }

    .status-badge {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 700;
        text-align: center;
        display: inline-block;
        min-width: 70px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
    }

    .status-active {
        background: rgba(0, 255, 136, 0.2);
        color: var(--success);
        border: 1px solid var(--success);
    }
    
    .status-valid {
        background: rgba(38, 255, 0, 0.67);
        color: var(--success);
        border: 1px solid var(--success);
    }
    
    .status-expired {
        background: rgba(255, 71, 87, 0.2);
        color: var(--danger);
        border: 1px solid var(--danger);
    }

    .attempt-badge {
        background: linear-gradient(135deg, var(--warning), #ff8c42);
        color: var(--bg-primary);
        padding: 4px 8px;
        border-radius: 12px;
        font-size: 10px;
        font-weight: 700;
        margin-left: 8px;
        display: inline-block;
    }

    .employee-type-badge {
        display: inline-block;
        padding: 2px 8px;
        border-radius: 12px;
        font-size: 10px;
        font-weight: 700;
        margin-left: 8px;
        text-transform: uppercase;
    }

    .employee-type-faculty {
        background: rgba(0, 255, 136, 0.2);
        color: var(--success);
        border: 1px solid var(--success);
    }

    .employee-type-staff {
        background: rgba(255, 165, 2, 0.2);
        color: var(--warning);
        border: 1px solid var(--warning);
    }

    .actions {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    .actions button {
        padding: 8px 16px;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-size: 12px;
        font-weight: 600;
        transition: all 0.3s ease;
    }

    .view-btn {
        background: var(--gradient);
        color: var(--text-primary);
    }

    .view-btn:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 15px rgba(0, 217, 255, 0.3);
    }

    .download-btn {
        background: linear-gradient(135deg, var(--success), #00cc73);
        color: var(--bg-primary);
    }

    .download-btn:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 15px rgba(0, 255, 136, 0.3);
    }

    .delete-btn {
        background: linear-gradient(135deg, var(--danger), #e63946);
        color: var(--text-primary);
    }

    .delete-btn:hover {
        transform: translateY(-1px);
        box-shadow: 0 4px 15px rgba(255, 71, 87, 0.3);
    }

    .no-records {
        text-align: center;
        color: var(--text-muted);
        font-style: italic;
        padding: 40px;
    }

    .past-courses-section {
        margin-top: 40px;
        background: var(--bg-tertiary);
        padding: 30px;
        border-radius: 12px;
        border: 1px solid var(--border);
        box-shadow: 0 8px 32px var(--shadow);
    }

    .past-courses-section h3 {
        color: var(--text-primary);
        margin-bottom: 20px;
        font-size: 1.3rem;
        font-weight: 600;
    }

    .employee-search {
        display: flex;
        gap: 15px;
        margin-bottom: 20px;
        align-items: center;
    }

    .employee-search input {
        flex: 1;
        max-width: 300px;
    }

    #pastCoursesTable {
        display: none;
    }

    .loading {
        text-align: center;
        color: var(--text-muted);
        padding: 40px;
        font-style: italic;
    }

    .legend-section {
        margin-top: 30px;
        padding: 25px;
        background: var(--bg-tertiary);
        border-radius: 12px;
        border: 1px solid var(--border);
    }

    .legend-section p {
        color: var(--text-secondary);
        margin-bottom: 10px;
    }

    .legend-section strong {
        color: var(--text-primary);
    }

    .employee-view {
        background: var(--bg-tertiary);
        padding: 20px;
        border-radius: 8px;
        margin-bottom: 20px;
        border: 1px solid var(--border);
    }

    .employee-view h3 {
        color: var(--accent);
        margin-bottom: 15px;
    }

    @media (max-width: 768px) {
        .container {
            padding: 15px;
            margin: 10px;
        }

        h1 {
            font-size: 2rem;
        }

        .filters {
            flex-direction: column;
            align-items: stretch;
        }

        .filter-group {
            flex-direction: column;
            align-items: stretch;
        }

        .employee-search {
            flex-direction: column;
            align-items: stretch;
        }

        .user-info {
            flex-direction: column;
            gap: 10px;
            text-align: center;
        }

        .cert-info {
            grid-template-columns: 1fr;
        }

        table {
            font-size: 12px;
        }

        table th, table td {
            padding: 12px 8px;
        }

        .btn {
            justify-content: center;
        }

        .actions {
            flex-direction: column;
        }
    }
    </style>
</head>
<body>
    <div class="container">
        <a href="http://localhost/HRMS/modules/learning/employee_dashboard.php" class="btn btn-secondary" style="margin-bottom: 20px;">
            Back to Dashboard
        </a>

        <h1>Certification Management - <?= $isAdmin ? 'Full Training History' : 'My Certifications' ?></h1>

        <div class="user-info">
            <div class="user-details">
                <strong>Logged in as:</strong> <?= htmlspecialchars($username) ?> 
                (ID: <?= htmlspecialchars($currentEmployeeId) ?>) | 
                <strong>Position:</strong> <?= htmlspecialchars($position) ?>
            </div>
            <div style="display: flex; align-items: center; gap: 15px;">
                <span class="role-badge <?= $isAdmin ? 'role-admin' : 'role-employee' ?>">
                    <?= $isAdmin ? 'Administrator' : 'Employee' ?>
                </span>
            </div>
        </div>

        <?php if (isset($_GET['download']) && $_GET['download'] === 'error'): ?>
            <div class="flash error">Download failed: <?= htmlspecialchars($_GET['message'] ?? 'Unknown error') ?></div>
        <?php endif; ?>
        
        <?php if (isset($_GET['added'])): ?>
            <?php if ($_GET['added'] === '1'): ?>
                <div class="flash success">New certification added successfully!</div>
            <?php else: ?>
                <div class="flash error">
                    Failed to add certification. 
                    <?php if (isset($_GET['error'])): ?>
                        <br><strong>Error details:</strong> <?= htmlspecialchars($_GET['error']) ?>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (isset($_GET['deleted'])): ?>
            <?php if ($_GET['deleted'] === '1'): ?>
                <div class="flash success">Certification deleted successfully!</div>
            <?php else: ?>
                <div class="flash error">Failed to delete certification. Please try again.</div>
            <?php endif; ?>
        <?php endif; ?>
        
        <?php if ($isAdmin): ?>
            <div style="margin-bottom: 20px;">
                <button onclick="document.getElementById('addCertModal').style.display='block'" class="btn btn-success">
                    Add New Certification
                </button>
            </div>
            
            <form method="GET" class="filters">
                <div class="filter-group">
                    <label for="employee">Employee:</label>
                    <select name="employee" id="employee">
                        <option value="">All Employees</option>
                        <?php foreach ($employees as $emp): ?>
                            <option value="<?= htmlspecialchars($emp['employee_id']) ?>" 
                                    <?= ($employee_filter == $emp['employee_id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($emp['employee_id']) ?> - <?= htmlspecialchars($emp['employee_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label for="status">Status:</label>
                    <select name="status" id="status">
                        <option value="">All Status</option>
                        <option value="active" <?= ($status_filter == 'active') ? 'selected' : '' ?>>Active</option>
                        <option value="expired" <?= ($status_filter == 'expired') ? 'selected' : '' ?>>Expired</option>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label for="expiry">Expiry:</label>
                    <select name="expiry" id="expiry">
                        <option value="">All Certificates</option>
                        <option value="expiring_soon" <?= ($expiry_filter == 'expiring_soon') ? 'selected' : '' ?>>Expiring Within 5 Months</option>
                    </select>
                </div>
                
                <button type="submit" class="filter-btn">Filter</button>
                <a href="?" class="clear-btn">Clear Filters</a>
            </form>
        <?php else: ?>
            <form method="GET" class="filters">
                <div class="filter-group">
                    <label for="expiry">Filter:</label>
                    <select name="expiry" id="expiry">
                        <option value="">All My Certificates</option>
                        <option value="expiring_soon" <?= ($expiry_filter == 'expiring_soon') ? 'selected' : '' ?>>Expiring Within 5 Months</option>
                    </select>
                </div>
                <button type="submit" class="filter-btn">Filter</button>
                <a href="?" class="clear-btn">Clear Filter</a>
            </form>
            
            <div class="employee-view">
                <h3>Your Certification Records</h3>
                <p>Below are all your certification records. You can view and download your certificates.</p>
                <p>Use the filter above to find certificates that will expire within 5 months.</p>
            </div>
        <?php endif; ?>

        <div id="certViewModal" class="modal">
            <div class="modal-content cert-view-modal">
                <span class="close" onclick="closeCertModal()">&times;</span>
                <div id="certViewContent">
                </div>
            </div>
        </div>

        <?php if ($isAdmin): ?>
        <div id="addCertModal" class="modal">
            <div class="modal-content">
                <span class="close" onclick="document.getElementById('addCertModal').style.display='none'">&times;</span>
                <h2>Add New Certification</h2>
                
                <div class="validation-info" style="background: rgba(255, 165, 2, 0.1); border: 1px solid var(--warning); padding: 12px; border-radius: 8px; margin-bottom: 20px; font-size: 13px; color: var(--warning);">
                    <strong>⚠️ Certification Requirements:</strong>
                    <ul style="margin: 8px 0 0 20px;">
                        <li>Certificate expiry must be at least <strong>5 years</strong> from issue date</li>
                        <li>Employee must NOT have more than 50% of skills at <strong>Low/Beginner</strong> level</li>
                        <li>System checks skills gap analysis to ensure employee readiness</li>
                    </ul>
                </div>
                
                <form method="POST" enctype="multipart/form-data">
                    <div class="form-group">
                        <label for="employee_id">Employee:</label>
                        <select name="employee_id" id="employee_id" required>
                            <option value="">-- Select Employee --</option>
                            <?php
                            foreach ($all_employees as $emp) {
                                $empName = htmlspecialchars($emp['full_name']);
                                $empDept = htmlspecialchars($emp['department'] ?? 'N/A');
                                $empPos  = htmlspecialchars($emp['position'] ?? 'N/A');
                                $empType = htmlspecialchars(ucfirst($emp['type']));
                                $empId = htmlspecialchars($emp['employee_id']);
                                
                                echo "<option value='$empId'>$empName - $empDept - $empPos [$empType]</option>";
                            }
                            ?>
                        </select>
                        <small style="color: var(--text-muted); display: block; margin-top: 8px; font-size: 12px;">Employees are pulled from the unified employee table</small>
                    </div>

                    <div class="form-group">
                        <label for="course_id">Course:</label>
                        <select name="course_id" id="course_id" required>
                            <option value="">-- Select Course --</option>
                            <?php
                            $courseStmt = $pdo->query("SELECT course_id, course_title FROM lad_elearning WHERE status = 'Active' ORDER BY course_title");
                            while ($course = $courseStmt->fetch(PDO::FETCH_ASSOC)) {
                                $title = htmlspecialchars($course['course_title']);
                                echo "<option value='{$course['course_id']}'>$title</option>";
                            }
                            ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="certificate_name">Certificate/Course Name:</label>
                        <input type="text" name="certificate_name" id="certificate_name" required>
                    </div>

                    <div class="form-group">
                        <label for="issued_date">Issued Date:</label>
                        <input type="date" name="issued_date" id="issued_date" required>
                    </div>

                    <div class="form-group">
                        <label for="expiry_date">Expiry Date (must be at least 5 years from issue date):</label>
                        <input type="date" name="expiry_date" id="expiry_date" required>
                    </div>

                    <div class="form-group">
                        <label for="status">Status:</label>
                        <select name="status" id="status">
                            <option value="Valid">Valid</option>
                            <option value="Expired">Expired</option>
                            <option value="Pending">Pending</option>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="certificate_file">Certificate File (Optional):</label>
                        <input type="file" name="certificate_file" id="certificate_file" accept=".pdf,.jpg,.jpeg,.png">
                    </div>

                    <div>
                        <button type="submit" name="add_certification" class="btn btn-primary">Save Certification</button>
                        <button type="button" onclick="document.getElementById('addCertModal').style.display='none'" class="btn btn-secondary">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($isAdmin): ?>
        <div class="past-courses-section">
            <h3>Employee Past Courses</h3>
            <p style="color: var(--text-secondary); margin-bottom: 15px;">
                Search for any employee's past certifications
            </p>
            <div class="employee-search">
                <input type="text" id="searchEmployeeId" placeholder="Enter Employee ID">
                <button onclick="loadPastCourses()" class="btn btn-primary">Search Past Courses</button>
            </div>
            
            <div id="pastCoursesTable">
                <table>
                    <thead>
                        <tr>
                            <th>Certificate Name</th>
                            <th>Issued Date</th>
                            <th>Expiry Date</th>
                            <th>Status</th>
                            <th>Course ID</th>
                        </tr>
                    </thead>
                    <tbody id="pastCoursesBody">
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <table>
            <thead>
                <tr>
                    <th>Certification ID</th>
                    <?php if ($isAdmin): ?><th>Employee ID</th><?php endif; ?>
                    <?php if ($isAdmin): ?><th>Employee Name</th><?php endif; ?>
                    <th>Course Name</th>
                    <th>Issue Date</th>
                    <th>Expiry Date</th>
                    <th>Status</th>
                    <th>Course ID</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($certifications)): ?>
    <tr>
        <td colspan="<?= $isAdmin ? '9' : '6' ?>" class="no-records">
            <?php if ($expiry_filter === 'expiring_soon'): ?>
                No certificates expiring within 5 months found.
            <?php else: ?>
                <?= $isAdmin ? 'No certification records found.' : 'You have no certification records.' ?>
            <?php endif; ?>
        </td>
    </tr>
<?php else: ?>
    <?php 
                    $attempt_counter = [];
                    foreach ($all_certifications as $cert) {
                        $emp_course_key = ($cert['employee_id'] ?? '') . '_' . ($cert['course_name'] ?? '');
                        if (!isset($attempt_counter[$emp_course_key])) {
                            $attempt_counter[$emp_course_key] = [];
                        }
                        $attempt_counter[$emp_course_key][] = $cert;
                    }
                    
                    $displayed_attempts = [];
                    
                     foreach ($certifications as $certification): 
        $certId        = $certification['certification_id'] ?? '';
        $empId         = $certification['employee_id']      ?? '';
        $empName       = $certification['employee_name']    ?? '';
        $courseName    = $certification['course_name']      ?? '';
        $issueDate     = $certification['issue_date']       ?? '';
        $expiryDate    = $certification['expiry_date']      ?? '';
        $status        = $certification['certification_status'] ?? 'Active';
        $courseId      = $certification['course_id']        ?? '';
        $daysUntilExpiry = $certification['days_until_expiry'] ?? null;
        
        $showExpiringBadge = ($daysUntilExpiry !== null && $daysUntilExpiry >= 0 && $daysUntilExpiry <= 150);
    ?>
        <tr>
            <td><?= htmlspecialchars($certId) ?></td>
            <?php if ($isAdmin): ?><td><?= htmlspecialchars($empId) ?></td><?php endif; ?>
            <?php if ($isAdmin): ?><td><?= htmlspecialchars($empName) ?></td><?php endif; ?>
            <td>
                <?= htmlspecialchars($courseName) ?>
                <!-- REMOVED: Attempt badge logic -->
            </td>
            <td><?= htmlspecialchars($issueDate) ?></td>
            <td>
                <?= htmlspecialchars($expiryDate) ?>
                <?php if ($showExpiringBadge): ?>
                    <span class="expiring-soon-badge">
                        Expires in <?= $daysUntilExpiry ?> days
                    </span>
                <?php endif; ?>
            </td>
            <td>
                <span class="status-badge status-<?= strtolower($status) ?>">
                    <?= htmlspecialchars($status) ?>
                </span>
            </td>
            <td><?= htmlspecialchars($courseId) ?></td>
            <td class="actions">
                <button type="button" onclick="viewCertificate('<?= htmlspecialchars($certId) ?>')" class="view-btn">
                    View
                </button>
                
                <form method="POST" action="download_certificate.php" target="_blank" style="display: inline;">
                    <input type="hidden" name="cert_id" value="<?= htmlspecialchars($certId) ?>">
                    <input type="hidden" name="download_type" value="view">
                    <button type="submit" class="download-btn">View Certificate</button>
                </form>
                
                <?php if ($isAdmin): ?>
                    <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this certification?');">
                        <input type="hidden" name="cert_id" value="<?= htmlspecialchars($certId) ?>">
                        <button type="submit" name="delete_certification" class="delete-btn">Delete</button>
                    </form>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
<?php endif; ?>
            </tbody>
        </table>
        
        <?php if (isset($viewCert)): ?>
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                viewCertificateData(<?= json_encode($viewCert) ?>);
            });
        </script>
        <?php endif; ?>
        
        <div class="legend-section">
            <p><strong>Legend:</strong></p>
            <p>
                <span class="status-badge status-active">Active</span> - Certification is currently valid<br>
                <span class="status-badge status-expired">Expired</span> - Certification has expired<br>
                <span class="status-badge status-valid">Valid</span> - Certification is valid<br>
                <span class="expiring-soon-badge">Expires in X days</span> - Certificate will expire within 5 months (150 days)<br>
                <?php if ($isAdmin): ?>
                    <span class="employee-type-badge employee-type-faculty">Faculty</span> - Faculty employee<br>
                    <span class="employee-type-badge employee-type-staff">Staff</span> - Staff employee<br>
                <?php endif; ?>
            </p>
            <p><strong>Total Records:</strong> <?= count($certifications) ?></p>
            <?php if (!$isAdmin): ?>
                <p><em>Note: As an employee, you can only view and download your own certifications.</em></p>
                <p><em>Use the "View" button to see detailed certificate information and the "View Certificate" button to get a professional certificate copy.</em></p>
                <p><em>Use the filter to find certificates that will expire within 5 months so you can plan for renewals.</em></p>
            <?php else: ?>
                <p><strong>Admin Note:</strong> When adding certifications, ensure the expiry date is at least 5 years from issue date and that the employee does not have more than 50% of their skills at beginner/low level in the skills gap analysis.</p>
                <p><strong>Unified Employee System:</strong> This system pulls employees from the unified em_employee table with department-based categorization.</p>
                <p><strong>Total Unique Employees Available:</strong> <?= count($all_employees) ?> (across all departments)</p>
            <?php endif; ?>
        </div>
    </div>

    <script>
        const isAdmin = <?= $isAdmin ? 'true' : 'false' ?>;
        
        <?php if ($isAdmin): ?>
        const modal = document.getElementById('addCertModal');
        const closeBtn = document.querySelector('#addCertModal .close');
        
        if (closeBtn) {
            closeBtn.onclick = function() {
                modal.style.display = 'none';
            }
        }
        
        window.onclick = function(event) {
            if (event.target === modal) {
                modal.style.display = 'none';
            }
        }
        
        const issuedDateInput = document.getElementById('issued_date');
        const expiryDateInput = document.getElementById('expiry_date');
        
        if (issuedDateInput) {
            issuedDateInput.valueAsDate = new Date();
            
            const minExpiryDate = new Date();
            minExpiryDate.setFullYear(minExpiryDate.getFullYear() + 5);
            if (expiryDateInput) {
                expiryDateInput.min = minExpiryDate.toISOString().split('T')[0];
            }
        }
        
        if (issuedDateInput && expiryDateInput) {
            issuedDateInput.addEventListener('change', function() {
                const issueDate = new Date(this.value);
                const minExpiry = new Date(issueDate);
                minExpiry.setFullYear(minExpiry.getFullYear() + 5);
                expiryDateInput.min = minExpiry.toISOString().split('T')[0];
                
                if (expiryDateInput.value) {
                    const currentExpiry = new Date(expiryDateInput.value);
                    if (currentExpiry < minExpiry) {
                        expiryDateInput.value = '';
                        alert('Expiry date must be at least 5 years from the issue date. Please select a new expiry date.');
                    }
                }
            });
            
            expiryDateInput.addEventListener('change', function() {
                if (issuedDateInput.value) {
                    const issueDate = new Date(issuedDateInput.value);
                    const expiryDate = new Date(this.value);
                    const yearsDiff = (expiryDate - issueDate) / (1000 * 60 * 60 * 24 * 365.25);
                    
                    if (yearsDiff < 5) {
                        alert('Certificate expiry must be at least 5 years from the issue date.');
                        this.value = '';
                    }
                }
            });
        }
        <?php endif; ?>

        function viewCertificate(certId) {
            window.location.href = '?view_certificate=1&cert_id=' + encodeURIComponent(certId);
        }

        function viewCertificateData(certData) {
            const modal = document.getElementById('certViewModal');
            const content = document.getElementById('certViewContent');
            
            const statusClass = certData.status ? certData.status.toLowerCase() : 'active';
            
            content.innerHTML = `
                <div class="cert-details">
                    <div class="cert-header">
                        <div class="cert-title">Certificate of Completion</div>
                        <div class="cert-subtitle">Official Training Record</div>
                    </div>
                    
                    <div class="cert-info">
                        <div class="cert-field">
                            <label>Employee Name</label>
                            <div class="value">${certData.employee_name || 'N/A'}</div>
                        </div>
                        
                        <div class="cert-field">
                            <label>Employee ID</label>
                            <div class="value">${certData.employee_id || 'N/A'}</div>
                        </div>
                        
                        <div class="cert-field">
                            <label>Department</label>
                            <div class="value">${certData.department || 'N/A'}</div>
                        </div>
                        
                        <div class="cert-field">
                            <label>Position</label>
                            <div class="value">${certData.position_title || 'N/A'}</div>
                        </div>
                        
                        <div class="cert-field">
                            <label>Course/Certificate Name</label>
                            <div class="value">${certData.certificate_name || 'N/A'}</div>
                        </div>
                        
                        <div class="cert-field">
                            <label>Course ID</label>
                            <div class="value">${certData.course_id || 'N/A'}</div>
                        </div>
                        
                        <div class="cert-field">
                            <label>Issue Date</label>
                            <div class="value">${certData.issued_date || 'N/A'}</div>
                        </div>
                        
                        <div class="cert-field">
                            <label>Expiry Date</label>
                            <div class="value">${certData.expiry_date || 'No Expiry'}</div>
                        </div>
                        
                        <div class="cert-field">
                            <label>Certification ID</label>
                            <div class="value">${certData.certification_id || 'N/A'}</div>
                        </div>
                        
                        <div class="cert-field">
                            <label>Status</label>
                            <div class="value">
                                <span class="status-badge status-${statusClass}">
                                    ${certData.status || 'Active'}
                                </span>
                            </div>
                        </div>
                    </div>
                    
                    <div class="cert-actions">
                        <form method="POST" action="download_certificate.php" target="_blank" style="display: inline;">
                            <input type="hidden" name="cert_id" value="${certData.certification_id}">
                            <input type="hidden" name="download_type" value="view">
                            <button type="submit" class="btn btn-success">
                                View Certificate
                            </button>
                        </form>
                        <button type="button" onclick="closeCertModal()" class="btn btn-secondary">
                            Close
                        </button>
                    </div>
                </div>
            `;
            
            modal.style.display = 'block';
        }

        function closeCertModal() {
            document.getElementById('certViewModal').style.display = 'none';
            if (window.location.search.includes('view_certificate')) {
                window.history.replaceState({}, document.title, window.pathname);
            }
        }

        window.addEventListener('click', function(event) {
            const certModal = document.getElementById('certViewModal');
            if (event.target === certModal) {
                closeCertModal();
            }
        });
        
        <?php if ($isAdmin): ?>
        async function loadPastCourses() {
            const employeeId = document.getElementById('searchEmployeeId').value.trim();
            
            if (!employeeId) {
                alert('Please enter an Employee ID');
                return;
            }
            
            const tbody = document.getElementById('pastCoursesBody');
            const tableDiv = document.getElementById('pastCoursesTable');
            
            tbody.innerHTML = '<tr><td colspan="5" class="loading">Loading past courses...</td></tr>';
            tableDiv.style.display = 'block';
            
            try {
                const response = await fetch(`?ajax=past_courses&employee_id=${encodeURIComponent(employeeId)}`);
                const data = await response.json();
                
                if (data.error) {
                    tbody.innerHTML = `<tr><td colspan="5" class="no-records">Error: ${data.error}</td></tr>`;
                    return;
                }
                
                if (data.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="5" class="no-records">No past courses found for this employee.</td></tr>';
                    return;
                }
                
                tbody.innerHTML = '';
                data.forEach(course => {
                    const statusClass = course.status ? course.status.toLowerCase() : 'active';
                    const row = `
                        <tr>
                            <td>${course.certificate_name || 'N/A'}</td>
                            <td>${course.issued_date || 'N/A'}</td>
                            <td>${course.expiry_date || 'No expiry'}</td>
                            <td>
                                <span class="status-badge status-${statusClass}">
                                    ${course.status || 'Active'}
                                </span>
                            </td>
                            <td>${course.course_id || 'N/A'}</td>
                        </tr>
                    `;
                    tbody.innerHTML += row;
                });
                
            } catch (error) {
                tbody.innerHTML = '<tr><td colspan="5" class="no-records">Error loading past courses. Please try again.</td></tr>';
                console.error('Error:', error);
            }
        }
        
        const searchInput = document.getElementById('searchEmployeeId');
        if (searchInput) {
            searchInput.addEventListener('keypress', function(e) {
                if (e.key === 'Enter') {
                    loadPastCourses();
                }
            });
        }
        <?php endif; ?>
    </script>
</body>
</html>