<?php
session_start();
$servername = "localhost";
$username   = "root";
$password   = "";
$database   = "demo";

// ✅ Create connection
$conn = new mysqli($servername, $username, $password, $database);

// ✅ Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset to avoid encoding issues
$conn->set_charset("utf8mb4");

$tableName = "calm_labor_law_compliance";

// ===== AUTHENTICATION FUNCTIONS =====
function loginUser($username, $password, $role) {
    // For demo purposes - in production, use proper password hashing and database validation
    $valid_admin_password = 'admin123';
    $valid_users = [
        'admin' => 'admin123',
        'user' => 'user123',
        'hr' => 'hr123'
    ];
    
    if ($role === 'admin' && $password === $valid_admin_password) {
        $_SESSION['user'] = [
            'username' => $username,
            'role' => 'admin',
            'logged_in' => true,
            'login_time' => date('Y-m-d H:i:s')
        ];
        return true;
    } 
    elseif (isset($valid_users[$role]) && $password === $valid_users[$role]) {
        $_SESSION['user'] = [
            'username' => $username,
            'role' => $role,
            'logged_in' => true,
            'login_time' => date('Y-m-d H:i:s')
        ];
        return true;
    }
    
    return false;
}

function logoutUser() {
    session_destroy();
    session_start();
    return true;
}

function isLoggedIn() {
    return isset($_SESSION['user']) && $_SESSION['user']['logged_in'] === true;
}

function getCurrentRole() {
    return isset($_SESSION['user']) ? $_SESSION['user']['role'] : null;
}

function isAdmin() {
    return isLoggedIn() && getCurrentRole() === 'admin';
}

function requireLogin() {
    if (!isLoggedIn()) {
        header('Location: login.php');
        exit();
    }
}

function requireAdmin() {
    requireLogin();
    if (!isAdmin()) {
        http_response_code(403);
        die('Access denied. Admin privileges required.');
    }
}

// Handle authentication requests
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'login') {
        $username = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'user';
        
        if (loginUser($username, $password, $role)) {
            echo json_encode(['success' => true, 'message' => 'Login successful']);
            exit;
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
            exit;
        }
    }
    
    if ($_POST['action'] === 'logout') {
        if (logoutUser()) {
            echo json_encode(['success' => true, 'message' => 'Logout successful']);
            exit;
        } else {
            echo json_encode(['success' => false, 'message' => 'Logout failed']);
            exit;
        }
    }
}

// API endpoint for getting laws
if (isset($_GET['action']) && $_GET['action'] === 'get_laws') {
    header('Content-Type: application/json');
    
    if (!isLoggedIn()) {
        echo json_encode(['success' => false, 'message' => 'Not authenticated']);
        exit;
    }
    
    $laws = getAllLaws();
    echo json_encode(['success' => true, 'data' => $laws]);
    exit;
}

// Redirect to login if not authenticated
if (!isLoggedIn()) {
    header('Location: login.php');
    exit();
}

// ===== APPLICATION FUNCTIONS =====
function getAllLaws() {
    global $conn;
    if (!$conn) {
        error_log("Database connection failed");
        return [];
    }
    
    try {
        $result = $conn->query("
            SELECT 
                compliance_id as id,
                law_title as title,
                description,
                jurisdiction,
                category,
                status,
                evidence_link as evidence,
                remarks,
                effective_date as effectiveDate,
                renewal_frequency as cycle,
                next_renewal_date as nextRenewal,
                owner,
                last_renewal_date as lastRenewal
            FROM calm_labor_law_compliance 
            ORDER BY compliance_id DESC
        ");
        
        if (!$result) {
            error_log("Query failed: " . $conn->error);
            return [];
        }
        
        $laws = [];
        while ($row = $result->fetch_assoc()) {
            // Convert evidence string to array if needed
            if (!empty($row['evidence']) && is_string($row['evidence'])) {
                $row['evidence'] = array_filter(array_map('trim', explode(',', $row['evidence'])));
            }
            $laws[] = $row;
        }
        
        error_log("Retrieved " . count($laws) . " laws from database");
        return $laws;
    } catch (Exception $e) {
        error_log("Database error in getAllLaws: " . $e->getMessage());
        return [];
    }
}

function getComplianceNotifications($limit = 10) {
    global $conn;
    if (!$conn) return [];
    
    try {
        $stmt = $conn->prepare("
            SELECT cn.*, e.first_name, e.last_name, e.department,
                   cllc.law_title as related_law_title
            FROM compliance_notifications cn
            LEFT JOIN em_employee e ON cn.sender_id = e.employee_id
            LEFT JOIN calm_labor_law_compliance cllc ON cn.related_law_id = cllc.compliance_id
            ORDER BY cn.created_at DESC
            LIMIT ?
        ");
        $stmt->bind_param("i", $limit);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $notifications = [];
        while ($row = $result->fetch_assoc()) {
            $notifications[] = $row;
        }
        return $notifications;
    } catch (Exception $e) {
        try {
            $stmt = $conn->prepare("SELECT * FROM compliance_notifications ORDER BY created_at DESC LIMIT ?");
            $stmt->bind_param("i", $limit);
            $stmt->execute();
            $result = $stmt->get_result();
            
            $notifications = [];
            while ($row = $result->fetch_assoc()) {
                $notifications[] = $row;
            }
            return $notifications;
        } catch (Exception $e2) {
            error_log("Database error: " . $e2->getMessage());
            return [];
        }
    }
}

function getNewComplianceNotifications($lastCheckTime) {
    global $conn;
    if (!$conn) return [];
    
    try {
        $stmt = $conn->prepare("
            SELECT cn.*, e.first_name, e.last_name, e.department,
                   cllc.law_title as related_law_title
            FROM compliance_notifications cn
            LEFT JOIN em_employee e ON cn.sender_id = e.employee_id
            LEFT JOIN calm_labor_law_compliance cllc ON cn.related_law_id = cllc.compliance_id
            WHERE cn.created_at > ?
            ORDER BY cn.created_at DESC
            LIMIT 50
        ");
        $stmt->bind_param("s", $lastCheckTime);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $notifications = [];
        while ($row = $result->fetch_assoc()) {
            $notifications[] = $row;
        }
        return $notifications;
    } catch (Exception $e) {
        error_log("Database error: " . $e->getMessage());
        return [];
    }
}

function markComplianceNotificationAsRead($notification_id) {
    global $conn;
    if (!$conn) return false;
    
    try {
        $stmt = $conn->prepare("UPDATE compliance_notifications SET status = 'read' WHERE notification_id = ?");
        $stmt->bind_param("s", $notification_id);
        return $stmt->execute();
    } catch (Exception $e) {
        error_log("Database error: " . $e->getMessage());
        return false;
    }
}

function getUnreadComplianceCount() {
    global $conn;
    if (!$conn) return 0;
    
    try {
        $result = $conn->query("SELECT COUNT(*) as count FROM compliance_notifications WHERE status = 'unread'");
        $row = $result->fetch_assoc();
        return $row['count'] ?? 0;
    } catch (Exception $e) {
        error_log("Database error: " . $e->getMessage());
        return 0;
    }
}

function createLaw($data) {
    global $conn;
    if (!$conn) {
        error_log("Database connection failed in createLaw");
        return false;
    }
    
    try {
        // Debug: Log the received data
        error_log("Create Law Data: " . print_r($data, true));
        
        // Calculate next renewal date
        $nextRenewal = null;
        if (!empty($data['lastRenewal']) && !empty($data['cycle']) && $data['cycle'] > 0) {
            $lastRenewal = new DateTime($data['lastRenewal']);
            $lastRenewal->modify('+' . $data['cycle'] . ' months');
            $nextRenewal = $lastRenewal->format('Y-m-d');
        }
        
        $stmt = $conn->prepare("
            INSERT INTO calm_labor_law_compliance 
            (law_title, description, jurisdiction, category, status, evidence_link, 
             remarks, effective_date, renewal_frequency, next_renewal_date, owner, last_renewal_date)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        if (!$stmt) {
            error_log("Prepare failed: " . $conn->error);
            return false;
        }
        
        // Handle evidence links
        $evidence = '';
        if (!empty($data['evidence'])) {
            $evidence = is_array($data['evidence']) ? implode(', ', $data['evidence']) : $data['evidence'];
        }
        
        $title = $data['title'] ?? '';
        $description = $data['description'] ?? '';
        $jurisdiction = $data['jurisdiction'] ?? '';
        $category = $data['category'] ?? '';
        $effectiveDate = !empty($data['effectiveDate']) ? $data['effectiveDate'] : null;
        $cycle = !empty($data['cycle']) ? intval($data['cycle']) : 0;
        $owner = $data['owner'] ?? '';
        $status = 'Compliant';
        $remarks = $description;
        $lastRenewalDate = !empty($data['lastRenewal']) ? $data['lastRenewal'] : null;
        
        error_log("Binding params: title=$title, jurisdiction=$jurisdiction, category=$category, effectiveDate=$effectiveDate");
        
        $stmt->bind_param("ssssssssisss", 
            $title, $description, $jurisdiction, $category, 
            $status, $evidence, $remarks, $effectiveDate, 
            $cycle, $nextRenewal, $owner, $lastRenewalDate
        );
        
        $result = $stmt->execute();
        
        if ($result) {
            $newId = $conn->insert_id;
            error_log("Law created successfully! ID: " . $newId . ", Title: " . $title);
            return true;
        } else {
            error_log("Execute failed: " . $stmt->error);
            return false;
        }
    } catch (Exception $e) {
        error_log("Create law error: " . $e->getMessage());
        return false;
    }
}

function updateLaw($data) {
    global $conn;
    if (!$conn) return false;
    
    try {
        // Calculate next renewal date
        $nextRenewal = null;
        if (!empty($data['lastRenewal']) && !empty($data['cycle']) && $data['cycle'] > 0) {
            $lastRenewal = new DateTime($data['lastRenewal']);
            $lastRenewal->modify('+' . $data['cycle'] . ' months');
            $nextRenewal = $lastRenewal->format('Y-m-d');
        }
        
        $stmt = $conn->prepare("
            UPDATE calm_labor_law_compliance 
            SET law_title = ?, description = ?, jurisdiction = ?, category = ?, 
                evidence_link = ?, remarks = ?, effective_date = ?, renewal_frequency = ?,
                next_renewal_date = ?, owner = ?, last_renewal_date = ?
            WHERE compliance_id = ?
        ");
        
        $evidence = !empty($data['evidence']) && is_array($data['evidence']) ? $data['evidence'][0] : '';
        $evidence = !empty($data['evidence']) && is_string($data['evidence']) ? $data['evidence'] : $evidence;
        
        $title = $data['title'] ?? '';
        $description = $data['description'] ?? '';
        $jurisdiction = $data['jurisdiction'] ?? '';
        $category = $data['category'] ?? '';
        $effectiveDate = $data['effectiveDate'] ?? null;
        $cycle = $data['cycle'] ?? 0;
        $owner = $data['owner'] ?? '';
        $lastRenewalDate = !empty($data['lastRenewal']) ? $data['lastRenewal'] : null;
        $id = $data['id'];
        
        $stmt->bind_param("sssssssissi", 
            $title, $description, $jurisdiction, $category, 
            $evidence, $description, $effectiveDate, $cycle, 
            $nextRenewal, $owner, $lastRenewalDate, $id
        );
        
        return $stmt->execute();
    } catch (Exception $e) {
        error_log("Update law error: " . $e->getMessage());
        return false;
    }
}

function deleteLaw($id) {
    global $conn;
    if (!$conn) return false;
    
    try {
        $stmt = $conn->prepare("DELETE FROM calm_labor_law_compliance WHERE compliance_id = ?");
        $stmt->bind_param("i", $id);
        return $stmt->execute();
    } catch (Exception $e) {
        error_log("Delete law error: " . $e->getMessage());
        return false;
    }
}

function resetData() {
    global $conn;
    if (!$conn) return false;
    
    try {
        return $conn->query("TRUNCATE TABLE calm_labor_law_compliance");
    } catch (Exception $e) {
        error_log("Reset data error: " . $e->getMessage());
        return false;
    }
}

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'create_law':
                if (!isAdmin()) {
                    echo "<script>alert('Access denied. Admin privileges required.'); window.location.reload();</script>";
                    exit;
                }
                $success = createLaw($_POST);
                if ($success) {
                    echo "<script>alert('Law created successfully!'); window.location.href = window.location.href;</script>";
                } else {
                    echo "<script>alert('Failed to create law.'); window.location.reload();</script>";
                }
                exit;
                break;
                
            case 'update_law':
                if (!isAdmin()) {
                    echo "<script>alert('Access denied. Admin privileges required.'); window.location.reload();</script>";
                    exit;
                }
                $success = updateLaw($_POST);
                if ($success) {
                    echo "<script>alert('Law updated successfully!'); window.location.href = window.location.href;</script>";
                } else {
                    echo "<script>alert('Failed to update law.'); window.location.reload();</script>";
                }
                exit;
                break;
                
            case 'delete_law':
                if (!isAdmin()) {
                    echo "<script>alert('Access denied. Admin privileges required.'); window.location.reload();</script>";
                    exit;
                }
                $success = deleteLaw($_POST['id']);
                if ($success) {
                    echo "<script>alert('Law deleted successfully!'); window.location.href = window.location.href;</script>";
                } else {
                    echo "<script>alert('Failed to delete law.'); window.location.reload();</script>";
                }
                exit;
                break;
                
            case 'reset_data':
                if (!isAdmin()) {
                    echo "<script>alert('Access denied. Admin privileges required.'); window.location.reload();</script>";
                    exit;
                }
                $success = resetData();
                if ($success) {
                    echo "<script>alert('Data reset successfully!'); window.location.href = window.location.href;</script>";
                } else {
                    echo "<script>alert('Failed to reset data.'); window.location.reload();</script>";
                }
                exit;
                break;

            case 'mark_notification_read':
                $success = markComplianceNotificationAsRead($_POST['notification_id']);
                if ($success) {
                    echo json_encode(['success' => true]);
                    exit;
                } else {
                    echo json_encode(['success' => false]);
                    exit;
                }
                break;
        }
    }
}

// API endpoint for real-time notifications
if (isset($_GET['action']) && $_GET['action'] === 'check_new_notifications') {
    $lastCheck = $_GET['last_check'] ?? date('Y-m-d H:i:s', strtotime('-1 hour'));
    $notifications = getNewComplianceNotifications($lastCheck);
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'notifications' => $notifications,
        'timestamp' => date('Y-m-d H:i:s')
    ]);
    exit;
}

// Load laws data
$laws = getAllLaws();
$complianceNotifications = getComplianceNotifications();
$unreadCount = getUnreadComplianceCount();

// Store last check time for real-time updates
if (!isset($_SESSION['last_notification_check'])) {
    $_SESSION['last_notification_check'] = date('Y-m-d H:i:s');
}

$currentUser = $_SESSION['user'] ?? null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>Labor Law Compliance</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    :root{
      --bg:#0b0f14;          /* page background */
      --panel:#121821;       /* card/panel */
      --panel-2:#0f141c;     /* header/footer */
      --muted:#8aa0b4;       /* subtle text */
      --text:#e6eef6;        /* primary text */
      --accent:#6dd6ff;      /* brand */
      --accent-2:#7df7c3;    /* secondary brand */
      --danger:#ff7a7a;      /* danger */
      --warn:#ffd36e;        /* warning */
      --ok:#7dffb0;          /* ok */
      --border:#223246;      /* border */
      --shadow: 0 10px 30px rgba(70, 64, 64, 0.35);
      --radius: 16px;
    }
    *{box-sizing:border-box}
    html,body{height:100%}
    body{
      margin:0; background:linear-gradient(180deg,var(--bg),#0a0d12 60%);
      color:var(--text); font-family:Inter,system-ui,Segoe UI,Roboto,Arial,sans-serif;
      letter-spacing:.2px;
    }
    header{
      position:sticky; top:0; z-index:5;
      display:flex; align-items:center; gap:16px; padding:14px 18px;
      background:linear-gradient(180deg,var(--panel-2),rgba(56, 56, 56, 0.6));
      border-bottom:1px solid var(--border);
      backdrop-filter:saturate(120%) blur(8px);
    }
    .logo{display:flex; align-items:center; gap:10px; font-weight:700}
    .logo .dot{width:10px;height:10px;border-radius:50%;background:var(--accent);box-shadow:0 0 12px var(--accent)}
    .logo small{color:var(--muted); font-weight:500}

    .toolbar{display:flex; flex-wrap:wrap; align-items:center; gap:10px; margin-left:auto}
    button, .btn{cursor:pointer; border:1px solid var(--border); color:var(--text); background:linear-gradient(180deg,#172133,#121a29); padding:10px 14px; border-radius:12px; box-shadow:var(--shadow); font-weight:600}
    button:hover{border-color:#395579}
    .btn-accent{background:linear-gradient(180deg,#0f2a44,#0c2034); border-color:#2d4666}
    .btn-accent:hover{border-color:#3c6797}
    .btn-danger{background:linear-gradient(180deg,#3b1010,#2a0c0c); border-color:#6b2a2a}
    .btn-ghost{background:transparent; box-shadow:none}
    input, select, textarea{
      background:#0a1220; color:var(--text); border:1px solid var(--border);
      padding:10px 12px; border-radius:10px; outline:0; width:100%;
    }
    input::placeholder{color:#6f8091}

    main{display:grid; grid-template-columns: 280px 1fr; gap:16px; padding:16px; align-items:start}
    @media (max-width: 980px){ main{grid-template-columns:1fr} }

    .card{background:linear-gradient(180deg,var(--panel),#0f1722); border:1px solid var(--border); border-radius:var(--radius); box-shadow:var(--shadow)}
    .card h3{margin:0 0 12px 0; font-size:16px; color:#dbe9f9}
    .card .content{padding:16px}

    .filters{display:grid; grid-template-columns:1fr; gap:10px}
    .filters .row{display:grid; grid-template-columns:1fr 1fr; gap:10px}
    @media (max-width: 520px){ .filters .row{grid-template-columns:1fr} }

    .chips{display:flex; gap:8px; flex-wrap:wrap}
    .chip{font-size:12px; padding:6px 10px; border:1px solid var(--border); border-radius:999px; color:var(--muted)}

    .table-wrap{overflow:auto; max-height:68vh; border-top:1px solid var(--border)}
    table{width:100%; border-collapse:separate; border-spacing:0}
    thead th{position:sticky; top:0; z-index:2; background:#0e1520; text-align:left; font-weight:700; font-size:12px; letter-spacing:.4px; color:#aac0d6; border-bottom:1px solid var(--border); padding:12px 10px}
    tbody td{padding:12px 10px; border-bottom:1px solid #162235; vertical-align:top}
    tbody tr:hover{background:rgba(109,214,255,.04)}
    th.sortable{cursor:pointer}

    .status{display:inline-flex; align-items:center; gap:6px; padding:6px 10px; border-radius:999px; font-size:12px; border:1px solid var(--border)}
    .status.ok{background:rgba(125,255,176,.08); color:var(--ok); border-color:rgba(125,255,176,.3)}
    .status.warn{background:rgba(255,211,110,.08); color:var(--warn); border-color:rgba(255,211,110,.3)}
    .status.bad{background:rgba(255,122,122,.08); color:var(--danger); border-color:rgba(255,122,122,.35)}
    .status.idle{background:rgba(138,160,180,.08); color:#c7d4e2; border-color:rgba(138,160,180,.25)}

    /* FIXED KPI STYLES - 4 containers na magkakasya */
    .kpi{display:grid; grid-template-columns:repeat(4,1fr); gap:12px; width:100%}
    @media (max-width:980px){ .kpi{grid-template-columns:repeat(2,1fr)} }
    @media (max-width:520px){ .kpi{grid-template-columns:1fr} }
    
    .kpi .tile{
      padding:14px; 
      border:1px solid var(--border); 
      border-radius:14px; 
      background:linear-gradient(180deg,#0f1722,#0b111a);
      min-height: 80px;
      display: flex;
      flex-direction: column;
      justify-content: center;
    }
    .kpi .tile h4{
      margin:0; 
      font-size:12px; 
      color:#a4bed8;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }
    .kpi .tile .n{
      font-size:28px; 
      font-weight:800; 
      margin-top:6px;
      color: var(--text);
    }

    .row-flex{display:flex; gap:10px; flex-wrap:wrap}
    .row-flex > *{flex:1}

    .pill{display:inline-flex; align-items:center; gap:6px; padding:6px 10px; border-radius:999px; border:1px dashed var(--border); color:#bcd2e6; font-size:12px}

    .footer{padding:10px 16px; color:var(--muted); font-size:12px; border-top:1px solid var(--border)}

    dialog{border:1px solid var(--border); border-radius:16px; padding:0; background:linear-gradient(180deg,#0f1722,#0a111a); color:var(--text); width:min(720px,96vw)}
    dialog::backdrop{background:rgba(7,9,13,.65); backdrop-filter:blur(3px)}
    .modal-head{display:flex; align-items:center; justify-content:space-between; padding:14px 16px; border-bottom:1px solid var(--border); background:#0e1620}
    .modal-body{padding:16px; display:grid; gap:12px}
    .modal-grid{display:grid; grid-template-columns:1fr 1fr; gap:10px}
    @media (max-width:680px){ .modal-grid{grid-template-columns:1fr} }
    .modal-actions{display:flex; gap:10px; justify-content:flex-end; padding:14px 16px; border-top:1px solid var(--border)}

    .empty{padding:28px; text-align:center; color:#a3b4c4}

    .tag{padding:4px 8px; border-radius:999px; border:1px solid var(--border); font-size:11px; color:#b7c7d8}

    .sr-only{position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); border:0}
    
    /* User role styles */
    .user-controls {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .role-badge {
      background: rgba(125, 247, 195, 0.1);
      color: var(--accent-2);
      padding: 6px 12px;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
      border: 1px solid rgba(125, 247, 195, 0.3);
    }

    .role-badge.admin {
      background: rgba(109, 214, 255, 0.1);
      color: var(--accent);
      border-color: rgba(109, 214, 255, 0.3);
    }

    .role-badge.user {
      background: rgba(255, 211, 110, 0.1);
      color: var(--warn);
      border-color: rgba(255, 211, 110, 0.3);
    }

    .view-only-notice {
      background: rgba(255, 211, 110, 0.1);
      border: 1px solid rgba(255, 211, 110, 0.3);
      color: var(--warn);
      padding: 8px 12px;
      border-radius: 8px;
      font-size: 12px;
      margin-bottom: 12px;
    }

    .disabled-control {
      opacity: 0.6;
      pointer-events: none;
    }
    
    /* Inbox Styles */
    .inbox-container {
      position: relative;
    }

    .inbox-btn {
      position: relative;
      background: transparent;
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 8px 12px;
      color: var(--text);
      cursor: pointer;
      display: flex;
      align-items: center;
      gap: 6px;
      transition: all 0.3s;
    }

    .inbox-btn:hover {
      border-color: var(--accent);
      background: rgba(109, 214, 255, 0.1);
    }

    .inbox-badge {
      position: absolute;
      top: -6px;
      right: -6px;
      background: var(--danger);
      color: white;
      border-radius: 50%;
      width: 18px;
      height: 18px;
      font-size: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-weight: bold;
    }

    .inbox-dropdown {
      position: absolute;
      top: 100%;
      right: 0;
      margin-top: 8px;
      background: linear-gradient(180deg, var(--panel), #0f1722);
      border: 1px solid var(--border);
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      width: 380px;
      max-height: 500px;
      overflow: hidden;
      z-index: 1000;
      display: none;
    }

    .inbox-dropdown.show {
      display: block;
    }

    .inbox-header {
      padding: 12px 16px;
      border-bottom: 1px solid var(--border);
      background: var(--panel-2);
    }

    .inbox-header h4 {
      margin: 0;
      font-size: 14px;
      color: var(--text);
    }

    .inbox-list {
      max-height: 400px;
      overflow-y: auto;
    }

    .inbox-item {
      padding: 12px 16px;
      border-bottom: 1px solid var(--border);
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .inbox-item:hover {
      background: rgba(109, 214, 255, 0.08) !important;
      transform: translateX(4px);
    }

    .inbox-item.unread {
      background: rgba(109, 214, 255, 0.05);
      border-left: 4px solid var(--accent);
    }

    .inbox-item:active {
      transform: translateX(2px);
    }

    .inbox-item-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 6px;
    }

    .inbox-sender {
      font-weight: 600;
      font-size: 12px;
      color: var(--accent);
    }

    .inbox-time {
      font-size: 10px;
      color: var(--muted);
    }

    .inbox-subject {
      font-weight: 600;
      font-size: 12px;
      color: var(--text);
      margin-bottom: 4px;
    }

    .inbox-preview {
      font-size: 11px;
      color: var(--muted);
      line-height: 1.4;
    }

    .inbox-law {
      font-size: 10px;
      color: var(--accent-2);
      margin-top: 4px;
    }

    .inbox-footer {
      padding: 10px 16px;
      border-top: 1px solid var(--border);
      text-align: center;
      display: flex;
      justify-content: space-between;
    }

    .inbox-footer a {
      color: var(--accent);
      text-decoration: none;
      font-size: 12px;
    }

    .inbox-footer a:hover {
      text-decoration: underline;
    }

    .message-modal {
      width: min(600px, 90vw);
    }

    .message-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 12px;
    }

    .message-sender {
      font-weight: 600;
      color: var(--accent);
    }

    .message-date {
      font-size: 12px;
      color: var(--muted);
    }

    .message-subject {
      font-size: 16px;
      font-weight: 700;
      margin-bottom: 12px;
      color: var(--text);
    }

    .message-content {
      background: rgba(255, 255, 255, 0.05);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 16px;
      font-size: 13px;
      line-height: 1.5;
      color: var(--text);
    }

    .priority-badge {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 2px 6px;
      border-radius: 4px;
      font-size: 10px;
      font-weight: 600;
      margin-left: 6px;
    }

    .priority-urgent { background: rgba(255, 122, 122, 0.2); color: var(--danger); }
    .priority-high { background: rgba(255, 211, 110, 0.2); color: var(--warn); }
    .priority-medium { background: rgba(109, 214, 255, 0.2); color: var(--accent); }
    .priority-low { background: rgba(138, 160, 180, 0.2); color: var(--muted); }

    /* Real-time notification styles */
    @keyframes pulse {
      0% { transform: scale(1); }
      50% { transform: scale(1.05); }
      100% { transform: scale(1); }
    }
    
    .new-notification {
      animation: pulse 0.6s ease-in-out 2;
    }
    
    .notification-toast {
      position: fixed;
      top: 20px;
      right: 20px;
      background: var(--accent);
      color: white;
      padding: 12px 16px;
      border-radius: 8px;
      box-shadow: 0 4px 12px rgba(0,0,0,0.3);
      z-index: 10000;
      cursor: pointer;
      max-width: 300px;
    }
    
    .notification-toast:hover {
      background: var(--secondary-color);
    }

    /* Loading state for notifications */
    .inbox-loading {
      opacity: 0.6;
      pointer-events: none;
    }

    /* Empty state styling */
    .inbox-empty {
      text-align: center;
      padding: 40px 20px;
      color: var(--muted);
    }

    .inbox-empty i {
      font-size: 48px;
      margin-bottom: 16px;
      opacity: 0.5;
    }

    /* Loading spinner */
    .loading {
      display: inline-block;
      width: 20px;
      height: 20px;
      border: 3px solid rgba(255,255,255,.3);
      border-radius: 50%;
      border-top-color: #fff;
      animation: spin 1s ease-in-out infinite;
    }

    @keyframes spin {
      to { transform: rotate(360deg); }
    }
  </style>
</head>
<body>
  <div class="main-content">
  <div id="appScreen">
    <header>
      <div class="logo" aria-label="App logo">
        <span class="dot" aria-hidden="true"></span>
        <span>Labor Law Compliance</span>
        <small>Welcome, <?= htmlspecialchars($currentUser['username'] ?? 'Guest') ?></small>
      </div>

      <div class="user-controls">
        <!-- Inbox Notification -->
        <div class="inbox-container" id="inboxContainer">
          <button class="inbox-btn" id="inboxBtn">
            📬 Compliance Inbox
            <span class="inbox-badge" id="inboxBadge" style="display: <?= $unreadCount > 0 ? 'flex' : 'none' ?>;"><?= $unreadCount ?></span>
          </button>
          <div class="inbox-dropdown" id="inboxDropdown">
            <div class="inbox-header">
              <h4>Compliance Notifications</h4>
              <small>Legal issues, policy violations, compliance matters</small>
            </div>
            <div class="inbox-list" id="inboxList">
              <?php if (empty($complianceNotifications)): ?>
                <div class="inbox-empty">
                  <div>📋</div>
                  <div>No compliance notifications</div>
                </div>
              <?php else: ?>
                <?php foreach ($complianceNotifications as $notification): ?>
                  <div class="inbox-item <?= $notification['status'] === 'unread' ? 'unread' : '' ?>" 
                       data-notification-id="<?= $notification['notification_id'] ?>">
                    <div class="inbox-item-header">
                      <div class="inbox-sender">
                        <?= htmlspecialchars($notification['sender_name'] ?: ($notification['first_name'] ? $notification['first_name'] . ' ' . $notification['last_name'] : 'Unknown Sender')) ?>
                        <span class="priority-badge priority-<?= $notification['priority'] ?>">
                          <?= strtoupper($notification['priority']) ?>
                        </span>
                      </div>
                      <div class="inbox-time">
                        <?= date('M j, g:i A', strtotime($notification['created_at'])) ?>
                      </div>
                    </div>
                    <div class="inbox-subject">
                      [<?= strtoupper($notification['type']) ?>] <?= htmlspecialchars($notification['subject']) ?>
                    </div>
                    <div class="inbox-preview">
                      <?= htmlspecialchars(substr($notification['message'], 0, 100)) ?>...
                    </div>
                    <?php if ($notification['related_law_title']): ?>
                      <div class="inbox-law">Related to: <?= htmlspecialchars($notification['related_law_title']) ?></div>
                    <?php endif; ?>
                  </div>
                <?php endforeach; ?>
              <?php endif; ?>
            </div>
            <div class="inbox-footer">
              <a href="#" id="viewAllNotifications">View All Notifications</a>
              <a href="#" id="markAllRead">Mark all as read</a>
            </div>
          </div>
        </div>

        <span class="role-badge <?= $currentUser['role'] ?? 'user' ?>" id="userRoleBadge">
          <?= ucfirst($currentUser['role'] ?? 'User') ?>
        </span>
        <button id="btnLogout" class="btn-ghost">Logout</button>
      </div>
      <div class="toolbar" role="toolbar" aria-label="Main actions">
        <button class="btn-accent" id="btnAddLaw" <?= !isAdmin() ? 'disabled' : '' ?>> Add Law</button>
        <button id="btnAddTask" <?= !isAdmin() ? 'disabled' : '' ?>> New Task</button>
        <button id="btnExport" <?= !isAdmin() ? 'disabled' : '' ?>> Export</button>
        <label class="btn-ghost <?= !isAdmin() ? 'disabled-control' : '' ?>" for="importFile"> Import
          <input id="importFile" type="file" accept="application/json" class="sr-only" <?= !isAdmin() ? 'disabled' : '' ?> />
        </label>
        <button id="btnPrint"> </button>
        <button id="btnReset" class="btn-danger" title="Clear local data" <?= !isAdmin() ? 'disabled' : '' ?>> Reset Data</button>
      </div>
    </header>

    <main>
      <!-- Left: Filters & KPIs -->
      <aside class="card" aria-label="Filters">
        <div class="content">
          <h3>Quick Filters</h3>
          <div class="filters">
            <input id="q" type="search" placeholder="Search title, description, owner… (⌘/Ctrl + K)" />
            <div class="row">
              <select id="fJurisdiction">
                <option value="">All jurisdictions</option>
              </select>
              <select id="fCategory">
                <option value="">All categories</option>
              </select>
            </div>
            <div class="row">
              <select id="fStatus">
                <option value="">All status</option>
                <option>Compliant</option>
                <option>Upcoming</option>
                <option>Overdue</option>
                <option>Not Started</option>
              </select>
              <select id="fOwner">
                <option value="">All owners</option>
              </select>
            </div>
            <div class="chips" id="activeChips"></div>
          </div>

          <div style="height:12px"></div>
          <h3>KPIs</h3>
          <section class="kpi" id="kpi">
            <!-- 4 containers will be injected here -->
          </section>

          <div style="height:14px"></div>
          <h3>Compliance Snapshot</h3>
          <div class="content" style="padding:0">
            <canvas id="chartPie" height="220" aria-label="Compliance distribution" role="img"></canvas>
          </div>
        </div>
        <div class="footer">Connected to MySQL Database • Live Data</div>
      </aside>

      <!-- Right: Table -->
      <section class="card" aria-label="Register">
        <div class="content">
          <div class="row-flex" style="align-items:center">
            <h3 style="flex:1">Register of Labor Laws & Obligations</h3>
            <span class="pill">Today: <span id="today"></span></span>
          </div>
          <?php if (!isAdmin()): ?>
          <div class="view-only-notice">
            📖 <strong>View Only Mode:</strong> You are logged in as <?= ucfirst($currentUser['role'] ?? 'User') ?>. 
            Some features are disabled. Contact administrator for full access.
          </div>
          <?php endif; ?>
          <div class="table-wrap">
            <table id="tbl">
              <thead>
                <tr>
                  <th class="sortable" data-key="title">Law / Obligation</th>
                  <th class="sortable" data-key="jurisdiction">Jurisdiction</th>
                  <th>Category</th>
                  <th>Owner</th>
                  <th class="sortable" data-key="effectiveDate">Effective</th>
                  <th>Renewal</th>
                  <th>Status</th>
                  <th>Evidence</th>
                  <th id="actionsHeader" style="display: <?= isAdmin() ? 'table-cell' : 'none' ?>">Actions</th>
                </tr>
              </thead>
              <tbody id="rows">
                <!-- rows injected -->
              </tbody>
            </table>
          </div>
        </div>
        <div class="footer" id="footerNote">0 items</div>
      </section>
    </main>

    <!-- Law Modal -->
    <dialog id="dlgLaw">
      <form method="dialog" id="lawForm">
        <div class="modal-head">
          <strong id="lawModalTitle">Add Law / Obligation</strong>
          <button value="cancel" class="btn-ghost">✖</button>
        </div>
        <div class="modal-body">
          <div class="modal-grid">
            <div>
              <label>Title
                <input id="lawTitle" required placeholder="e.g., DOLE Occupational Safety & Health Standards" />
              </label>
            </div>
            <div>
              <label>Jurisdiction
                <input id="lawJurisdiction" list="dlJur" placeholder="e.g., Philippines" />
              </label>
              <datalist id="dlJur"></datalist>
            </div>
            <div>
              <label>Category
                <input id="lawCategory" list="dlCat" placeholder="e.g., Health & Safety" />
              </label>
              <datalist id="dlCat"></datalist>
            </div>
            <div>
              <label>Owner / Responsible
                <input id="lawOwner" list="dlOwner" placeholder="e.g., HR Manager" />
              </label>
              <datalist id="dlOwner"></datalist>
            </div>
            <div>
              <label>Effective Date
                <input id="lawEffective" type="date" required />
              </label>
            </div>
            <div>
              <label>Renewal Cycle (months)
                <input id="lawCycle" type="number" min="0" step="1" placeholder="0 = none" />
              </label>
            </div>
            <div>
              <label>Last Renewal / Assessment
                <input id="lawLastRenewal" type="date" />
              </label>
            </div>
            <div>
              <label>Evidence Links (comma-separated URLs)
                <input id="lawEvidence" placeholder="https://…, https://…" />
              </label>
            </div>
          </div>
          <label>Description / Notes
            <textarea id="lawDesc" rows="4" placeholder="Key obligations, coverage, penalties, source link, internal policy reference…"></textarea>
          </label>
          <input type="hidden" id="lawId" />
        </div>
        <div class="modal-actions">
          <button value="cancel" class="btn-ghost">Cancel</button>
          <button id="btnDeleteLaw" class="btn-danger" type="button" hidden>Delete</button>
          <button id="btnSaveLaw" class="btn-accent" value="default">Save</button>
        </div>
      </form>
    </dialog>

    <!-- Message View Modal -->
    <dialog id="dlgMessage" class="message-modal">
      <form method="dialog">
        <div class="modal-head">
          <strong>Compliance Notification</strong>
          <button value="cancel" class="btn-ghost">✖</button>
        </div>
        <div class="modal-body">
          <div class="message-header">
            <div>
              <div class="message-sender" id="messageSender"></div>
              <div class="message-date" id="messageDate"></div>
            </div>
          </div>
          <div class="message-subject" id="messageSubject"></div>
          <div class="message-content" id="messageContent"></div>
          <div class="message-attachments" id="messageAttachments" style="display: none;">
            <h4>Related Law</h4>
            <div id="attachmentsList"></div>
          </div>
        </div>
        <div class="modal-actions">
          <button value="cancel" class="btn-ghost">Close</button>
          <button type="button" class="btn-accent" id="btnReply">Reply</button>
        </div>
      </form>
    </dialog>

    <datalist id="dlStatus">
      <option>Compliant</option>
      <option>Upcoming</option>
      <option>Overdue</option>
      <option>Not Started</option>
    </datalist>
  </div>
</div>

  <!-- Chart.js CDN -->
  <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

  <script>
    // ===== AUTHENTICATION =====
    async function logout() {
        try {
            const response = await fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'action=logout'
            });
            const result = await response.json();
            
            if (result.success) {
                window.location.href = 'login.php';
            } else {
                alert('Logout failed: ' + result.message);
            }
        } catch (error) {
            console.error('Logout error:', error);
            alert('Logout failed. Please try again.');
        }
    }

    // ===== USER ROLE CHECK =====
    const isAdmin = <?= isAdmin() ? 'true' : 'false' ?>;
    const currentRole = '<?= $currentUser['role'] ?? 'user' ?>';

    // ===== CLICKABLE INBOX FUNCTIONALITY =====
    function openComplianceNotification(notificationId) {
        // Mark as read first
        markNotificationAsRead(notificationId);
        
        // Open in new view_notification.php page
        window.open(`view_notification.php?id=${notificationId}`, '_blank');
    }

    // ===== REAL-TIME NOTIFICATION SYSTEM =====
    let lastCheckTime = '<?= $_SESSION['last_notification_check'] ?>';
    let isChecking = false;
    let notificationCheckInterval;

    // Function to check for new notifications
    async function checkForNewNotifications() {
        if (isChecking) return;
        
        isChecking = true;
        try {
            const response = await fetch(`?action=check_new_notifications&last_check=${encodeURIComponent(lastCheckTime)}`);
            const result = await response.json();
            
            if (result.success && result.notifications.length > 0) {
                // Update last check time
                lastCheckTime = result.timestamp;
                
                // Add new notifications to the inbox
                result.notifications.forEach(notification => {
                    addNotificationToInbox(notification);
                });
                
                // Update badge count
                updateBadgeCount();
                
                // Show notification alert
                showNewNotificationAlert(result.notifications.length);
            }
        } catch (error) {
            console.error('Error checking notifications:', error);
        } finally {
            isChecking = false;
        }
    }

    // Function to add notification to inbox (SINGLE SOURCE)
    function addNotificationToInbox(notification) {
        const inboxList = document.getElementById('inboxList');
        
        // Check if notification already exists to prevent duplicates
        const existingNotification = document.querySelector(`[data-notification-id="${notification.notification_id}"]`);
        if (existingNotification) {
            return; // Notification already exists, don't add duplicate
        }
        
        const notificationElement = createNotificationElement(notification);
        
        // Add to top of the list
        if (inboxList.firstChild) {
            inboxList.insertBefore(notificationElement, inboxList.firstChild);
        } else {
            inboxList.appendChild(notificationElement);
        }
        
        // Highlight new notification
        notificationElement.classList.add('new-notification');
        setTimeout(() => {
            notificationElement.classList.remove('new-notification');
        }, 3000);
    }

    // Function to create notification element
    function createNotificationElement(notification) {
        const element = document.createElement('div');
        element.className = `inbox-item ${notification.status === 'unread' ? 'unread' : ''}`;
        element.setAttribute('data-notification-id', notification.notification_id);
        
        const priorityClass = `priority-${notification.priority}`;
        const time = new Date(notification.created_at).toLocaleString('en-US', {
            month: 'short',
            day: 'numeric',
            hour: 'numeric',
            minute: '2-digit',
            hour12: true
        });
        
        const senderName = notification.sender_name || 
                          (notification.first_name ? 
                           `${notification.first_name} ${notification.last_name}` : 
                           'Unknown Sender');
        
        element.innerHTML = `
            <div class="inbox-item-header">
                <div class="inbox-sender">
                    ${escapeHtml(senderName)}
                    <span class="priority-badge ${priorityClass}">
                        ${notification.priority.toUpperCase()}
                    </span>
                </div>
                <div class="inbox-time">${time}</div>
            </div>
            <div class="inbox-subject">
                [${notification.type.toUpperCase()}] ${escapeHtml(notification.subject)}
            </div>
            <div class="inbox-preview">
                ${escapeHtml(notification.message.substring(0, 100))}...
            </div>
            ${notification.related_law_title ? 
                `<div class="inbox-law">Related to: ${escapeHtml(notification.related_law_title)}</div>` : ''}
        `;
        
        // Add click event listener
        element.addEventListener('click', function(e) {
            e.preventDefault();
            openComplianceNotification(notification.notification_id);
        });
        
        return element;
    }

    // Function to show new notification alert
    function showNewNotificationAlert(count) {
        // Show in-app notification toast
        showInAppNotification(count);
        
        // Update browser tab title
        updateBrowserTitle(count);
    }

    // Function to show in-app notification
    function showInAppNotification(count) {
        // Remove existing toast if any
        const existingToast = document.getElementById('newNotificationToast');
        if (existingToast) {
            existingToast.remove();
        }
        
        // Create new notification toast
        const toast = document.createElement('div');
        toast.id = 'newNotificationToast';
        toast.className = 'notification-toast';
        toast.onclick = () => {
            toast.remove();
            toggleInbox();
        };
        
        toast.innerHTML = `
            <strong>📬 New Notification${count > 1 ? 's' : ''}</strong>
            <div>${count} new compliance notification${count > 1 ? 's' : ''} received</div>
            <small>Click to view</small>
        `;
        
        document.body.appendChild(toast);
        
        // Auto remove after 5 seconds
        setTimeout(() => {
            if (toast.parentNode) {
                toast.remove();
            }
        }, 5000);
    }

    // Request notification permission
    function requestNotificationPermission() {
        if ('Notification' in window && Notification.permission === 'default') {
            Notification.requestPermission().then(permission => {
                console.log('Notification permission:', permission);
            });
        }
    }

    // ===== MODIFIED INBOX FUNCTIONS =====
    function toggleInbox() {
        const dropdown = document.getElementById('inboxDropdown');
        const isShowing = dropdown.classList.contains('show');
        
        dropdown.classList.toggle('show');
    }

    async function refreshInbox() {
        try {
            const response = await fetch(`?action=check_new_notifications`);
            const result = await response.json();
            
            if (result.success) {
                // Clear current inbox
                const inboxList = document.getElementById('inboxList');
                inboxList.innerHTML = '';
                
                // Add all notifications (this replaces everything, no duplicates)
                result.notifications.forEach(notification => {
                    const element = createNotificationElement(notification);
                    inboxList.appendChild(element);
                });
                
                // Update badge count
                updateBadgeCount();
                
                // Update last check time
                lastCheckTime = result.timestamp;
            }
        } catch (error) {
            console.error('Error refreshing inbox:', error);
        }
    }

    // ===== ENHANCED BADGE COUNT =====
    function updateBadgeCount() {
        const unreadItems = document.querySelectorAll('.inbox-item.unread');
        const badge = document.getElementById('inboxBadge');
        const unreadCount = unreadItems.length;
        
        badge.textContent = unreadCount;
        badge.style.display = unreadCount > 0 ? 'flex' : 'none';
        
        // Update browser tab title
        updateBrowserTitle(unreadCount);
    }

    function updateBrowserTitle(unreadCount) {
        const baseTitle = 'Labor Law Compliance';
        if (unreadCount > 0) {
            document.title = `(${unreadCount}) ${baseTitle}`;
        } else {
            document.title = baseTitle;
        }
    }

    // ===== INITIALIZATION =====
    document.addEventListener('DOMContentLoaded', function() {
        // Initialize logout button
        document.getElementById('btnLogout').addEventListener('click', logout);

        // Initialize clickable inbox items - ONLY ONCE
        document.querySelectorAll('.inbox-item[data-notification-id]').forEach(item => {
            item.addEventListener('click', function(e) {
                e.preventDefault();
                const notificationId = this.getAttribute('data-notification-id');
                openComplianceNotification(notificationId);
            });
        });

        // Request notification permission
        requestNotificationPermission();
        
        // Start checking for new notifications every 30 seconds
        notificationCheckInterval = setInterval(checkForNewNotifications, 30000);
        
        // Check immediately on load (after a short delay)
        setTimeout(checkForNewNotifications, 2000);
        
        // Also check when window gains focus
        window.addEventListener('focus', checkForNewNotifications);

        // Inbox button event listener
        document.getElementById('inboxBtn').addEventListener('click', toggleInbox);

        // Mark all as read
        document.getElementById('markAllRead').addEventListener('click', function(e) {
            e.preventDefault();
            markAllAsRead();
        });

        // View all notifications
        document.getElementById('viewAllNotifications').addEventListener('click', function(e) {
            e.preventDefault();
            // You can implement view all page here
            alert('View All Notifications feature would show all notifications in a separate page.');
        });

        // Close inbox when clicking outside
        document.addEventListener('click', function(event) {
            const inboxContainer = document.getElementById('inboxContainer');
            if (!inboxContainer.contains(event.target)) {
                document.getElementById('inboxDropdown').classList.remove('show');
            }
        });

        // Disable admin controls for non-admin users
        if (!isAdmin) {
            const adminControls = ['btnAddLaw', 'btnAddTask', 'btnExport', 'importFile', 'btnReset'];
            adminControls.forEach(id => {
                const element = document.getElementById(id);
                if (element) {
                    element.classList.add('disabled-control');
                }
            });
        }
    });

    // Cleanup on page unload
    window.addEventListener('beforeunload', function() {
        if (notificationCheckInterval) {
            clearInterval(notificationCheckInterval);
        }
    });

    // ===== ENHANCED NOTIFICATION MARKING =====
    async function markNotificationAsRead(notificationId) {
        try {
            const response = await fetch('', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: `action=mark_notification_read&notification_id=${notificationId}`
            });
            const result = await response.json();
            
            if (result.success) {
                // Update the specific notification element
                const notificationElement = document.querySelector(`[data-notification-id="${notificationId}"]`);
                if (notificationElement) {
                    notificationElement.classList.remove('unread');
                }
                updateBadgeCount();
            }
            return result;
        } catch (error) {
            console.error('Error marking notification as read:', error);
            return { success: false };
        }
    }

    async function markAllAsRead() {
        const unreadNotifications = document.querySelectorAll('.inbox-item.unread');
        
        const promises = [];
        for (const item of unreadNotifications) {
            const notificationId = item.getAttribute('data-notification-id');
            promises.push(markNotificationAsRead(notificationId));
        }
        
        // Wait for all mark as read operations to complete
        await Promise.all(promises);
        
        // Update UI
        document.querySelectorAll('.inbox-item.unread').forEach(item => {
            item.classList.remove('unread');
        });
        
        updateBadgeCount();
        
        alert('All notifications marked as read!');
    }

    // ===== FIXED APPLICATION FUNCTIONS =====
    const lawAPI = {
      async getAll() {
        try {
          const response = await fetch('?action=get_laws');
          if (!response.ok) {
            throw new Error('Network response was not ok');
          }
          const result = await response.json();
          return result;
        } catch (error) {
          console.error('Error fetching laws:', error);
          return { success: false, data: [] };
        }
      },
      
      async create(law) {
        try {
          const formData = new FormData();
          Object.keys(law).forEach(key => {
            formData.append(key, law[key]);
          });
          
          const response = await fetch('', {
            method: 'POST',
            body: formData
          });
          
          return { success: true }; // The PHP will handle the redirect
        } catch (error) {
          console.error('Error creating law:', error);
          return { success: false };
        }
      },
      
      async update(law) {
        try {
          const formData = new FormData();
          Object.keys(law).forEach(key => {
            formData.append(key, law[key]);
          });
          
          const response = await fetch('', {
            method: 'POST',
            body: formData
          });
          
          return { success: true }; // The PHP will handle the redirect
        } catch (error) {
          console.error('Error updating law:', error);
          return { success: false };
        }
      },
      
      async delete(id) {
        try {
          const formData = new FormData();
          formData.append('action', 'delete_law');
          formData.append('id', id);
          
          const response = await fetch('', {
            method: 'POST',
            body: formData
          });
          
          return { success: true }; // The PHP will handle the redirect
        } catch (error) {
          console.error('Error deleting law:', error);
          return { success: false };
        }
      }
    };

    // Utilities
    const $ = sel => document.querySelector(sel);
    const $$ = sel => Array.from(document.querySelectorAll(sel));

    const todayISO = () => new Date().toISOString().slice(0,10);
    const toISO = d => new Date(d).toISOString().slice(0,10);
    const addMonths = (iso, m) => {
      if(!iso || !m) return '';
      const d = new Date(iso + 'T00:00:00');
      d.setMonth(d.getMonth() + Number(m));
      return toISO(d);
    };
    const daysBetween = (a,b) => Math.round((new Date(a) - new Date(b)) / (1000*60*60*24));

    // Status engine
    function computeNextRenewal(law){
      if(!law.cycle || Number(law.cycle) <= 0){ return ''; }
      const base = law.lastRenewal || law.effectiveDate || todayISO();
      return addMonths(base, Number(law.cycle));
    }

    function computeStatus(law){
      const next = computeNextRenewal(law);
      const dToday = todayISO();
      if(!next){ return { code:'Compliant', cls:'ok', hint:'No renewal cycle' }; }
      const delta = daysBetween(next, dToday);
      if(delta < 0) return { code:'Overdue', cls:'bad', hint: `${Math.abs(delta)} day(s) past due` };
      if(delta <= 30) return { code:'Upcoming', cls:'warn', hint:`due in ${delta} day(s)` };
      return { code:'Compliant', cls:'ok', hint:`next on ${next}` };
    }

    // Rendering
    async function loadInitialData() {
      console.log('Loading initial data...');
      
      // Use PHP data directly from server-side
      const phpLaws = <?= json_encode($laws) ?>;
      console.log('PHP Laws data:', phpLaws);
      
      if (phpLaws && phpLaws.length > 0) {
        DB.laws = phpLaws;
        console.log('Using PHP data, count:', DB.laws.length);
      } else {
        // Fallback to API call
        console.log('No PHP data, trying API call...');
        const result = await lawAPI.getAll();
        if (result.success) {
          DB.laws = result.data;
          console.log('API data loaded, count:', DB.laws.length);
        } else {
          console.error('Failed to load data from both sources');
          DB.laws = [];
        }
      }
      
      render();
      console.log('Final laws count:', DB.laws.length);
    }

    function render(){
      console.log('Rendering with laws count:', DB.laws.length);
      $('#today').textContent = new Date().toDateString();

      // Debug: Show raw data
      console.log('Raw laws data:', DB.laws);

      // populate filter options
      const uniq = (arr) => Array.from(new Set(arr.filter(Boolean))).sort();
      const jurs = uniq(DB.laws.map(l=>l.jurisdiction));
      const cats = uniq(DB.laws.map(l=>l.category));
      const owners = uniq(DB.laws.map(l=>l.owner));
      fillSelect('#fJurisdiction', [''].concat(jurs));
      fillSelect('#fCategory', [''].concat(cats));
      fillSelect('#fOwner', [''].concat(owners));
      fillDatalist('#dlJur', jurs);
      fillDatalist('#dlCat', cats);
      fillDatalist('#dlOwner', owners);

      // apply filters
      const q = $('#q').value.trim().toLowerCase();
      const fj = $('#fJurisdiction').value; const fc = $('#fCategory').value; const fs = $('#fStatus').value; const fo = $('#fOwner').value;
      const filtered = DB.laws.filter(l=>{
        const st = computeStatus(l).code;
        const okQ = !q || [l.title,l.description,l.owner,l.jurisdiction,l.category].join(' ').toLowerCase().includes(q);
        const okJ = !fj || l.jurisdiction===fj; const okC = !fc || l.category===fc; const okS = !fs || st===fs; const okO = !fo || l.owner===fo;
        return okQ && okJ && okC && okS && okO;
      });

      // table
      const tbody = $('#rows');
      if(filtered.length===0){ 
        tbody.innerHTML = `<tr><td colspan="9" class="empty">No records found. ${DB.laws.length === 0 ? 'Try adding a new law.' : 'Try clearing filters.'}</td></tr>`; 
        console.log('No laws to display after filtering');
      }
      else{
        tbody.innerHTML = filtered.map(rowHtml).join('');
        console.log('Rendered ' + filtered.length + ' filtered laws');
      }
      $('#footerNote').textContent = `${filtered.length} item(s) • ${DB.laws.length} total`;

      // KPIs - FIXED: 4 containers na magkakasya
      const counts = { total: DB.laws.length, Compliant:0, Upcoming:0, Overdue:0, 'Not Started':0 };
      DB.laws.forEach(l=>{ counts[computeStatus(l).code]++; });
      $('#kpi').innerHTML = kpiHtml(counts);

      renderChips();
      drawPie(counts);
    }

    function rowHtml(l){
      const s = computeStatus(l);
      const next = computeNextRenewal(l);
      const evidence = (l.evidence||[]).map(u=>`<a href="${esc(u)}" target="_blank" class="tag">link</a>`).join(' ');
      
      let actionsHtml = '';
      if (isAdmin) {
        actionsHtml = `
          <div class="row-flex">
            <button onclick="openLaw('${l.id}')">Edit</button>
            <button onclick="quickMark('${l.id}')">Mark Renewed</button>
          </div>
        `;
      } else {
        actionsHtml = `<span style="color: var(--muted); font-size: 12px;">View only</span>`;
      }
      
      return `<tr>
        <td><div style="font-weight:700">${esc(l.title)}</div><div style="color:var(--muted); font-size:12px">${esc(l.description||'')}</div></td>
        <td>${esc(l.jurisdiction||'—')}</td>
        <td><span class="tag">${esc(l.category||'—')}</span></td>
        <td>${esc(l.owner||'—')}</td>
        <td>${esc(l.effectiveDate||'—')}</td>
        <td>${l.cycle? `${l.cycle} mo · next ${next||'—'}`: '—'}</td>
        <td><span class="status ${s.cls}" title="${esc(s.hint)}">${s.code}</span></td>
        <td>${evidence||'—'}</td>
        <td>${actionsHtml}</td>
      </tr>`
    }

    // FIXED KPI HTML - 4 containers na properly arranged
    function kpiHtml(c){
      const tiles = [
        {label:'Total Obligations', n:c.total, color: 'var(--accent)'},
        {label:'Compliant', n:c.Compliant, color: 'var(--ok)'},
        {label:'Upcoming (≤30d)', n:c.Upcoming, color: 'var(--warn)'},
        {label:'Overdue', n:c.Overdue, color: 'var(--danger)'}
      ];
      return tiles.map(t=>`
        <div class="tile">
          <h4>${t.label}</h4>
          <div class="n" style="color: ${t.color}">${t.n}</div>
        </div>
      `).join('');
    }

    function renderChips(){
      const chips = [];
      const add = (label, val, reset) => { if(val) chips.push(`<span class='chip'>${label}: ${esc(val)} <a href='#' onclick="${reset};return false;" title='clear'>✖</a></span>`); };
      add('q', $('#q').value, `$('#q').value=''; render()`);
      add('jurisdiction', $('#fJurisdiction').value, `$('#fJurisdiction').value=''; render()`);
      add('category', $('#fCategory').value, `$('#fCategory').value=''; render()`);
      add('status', $('#fStatus').value, `$('#fStatus').value=''; render()`);
      add('owner', $('#fOwner').value, `$('#fOwner').value=''; render()`);
      $('#activeChips').innerHTML = chips.join(' ');
    }

    // Charts
    let pie;
    function drawPie(counts){
      const data = [counts.Compliant, counts.Upcoming, counts.Overdue, counts['Not Started']];
      const labels = ['Compliant','Upcoming','Overdue','Not Started'];
      const el = $('#chartPie');
      if(window.Chart){
        if(pie) pie.destroy();
        pie = new Chart(el, { 
          type: 'doughnut', 
          data: { 
            labels, 
            datasets:[{ 
              data,
              backgroundColor: [
                'rgba(125, 255, 176, 0.8)',
                'rgba(255, 211, 110, 0.8)',
                'rgba(255, 122, 122, 0.8)',
                'rgba(138, 160, 180, 0.8)'
              ]
            }] 
          }, 
          options: { 
            plugins:{ 
              legend:{ 
                labels:{ 
                  color:'#cfe0f4',
                  font: { size: 11 }
                } 
              } 
            }, 
            maintainAspectRatio:false 
          } 
        });
      }
    }

    // CRUD: Laws - FIXED FUNCTIONS
    async function openLaw(id){
      if (!isAdmin) {
        alert('Access denied. Admin privileges required to edit laws.');
        return;
      }
      
      if(id) {
        const law = DB.laws.find(l => l.id == id) || { id: '', title: '', jurisdiction: '', category: '', owner: '', description: '', effectiveDate: '', cycle: '', lastRenewal: '', evidence: [] };
        populateLawForm(law);
      } else {
        populateLawForm({ id: '', title: '', jurisdiction: '', category: '', owner: '', description: '', effectiveDate: '', cycle: '', lastRenewal: '', evidence: [] });
      }
    }

    function populateLawForm(law) {
      $('#lawId').value = law.id;
      $('#lawTitle').value = law.title; 
      $('#lawJurisdiction').value = law.jurisdiction; 
      $('#lawCategory').value = law.category; 
      $('#lawOwner').value = law.owner; 
      $('#lawDesc').value = law.description||'';
      $('#lawEffective').value = law.effectiveDate||''; 
      $('#lawCycle').value = law.cycle||''; 
      $('#lawLastRenewal').value = law.lastRenewal||'';
      $('#lawEvidence').value = (law.evidence||[]).join(', ');
      $('#btnDeleteLaw').hidden = !law.id;
      $('#lawModalTitle').textContent = law.id ? 'Edit Law / Obligation' : 'Add Law / Obligation';
      $('#dlgLaw').showModal();
    }

    async function delLaw(id){
      if (!isAdmin) {
        alert('Access denied. Admin privileges required to delete laws.');
        return;
      }
      
      if(!confirm('Delete this record?')) return;
      const result = await lawAPI.delete(id);
      if(result.success) {
        // Page will reload from PHP redirect
      } else {
        alert('Delete failed');
      }
    }

    async function quickMark(id){
      if (!isAdmin) {
        alert('Access denied. Admin privileges required to modify laws.');
        return;
      }
      
      const law = DB.laws.find(l => l.id == id);
      if(!law) return;
      
      const now = todayISO();
      
      // Create update data
      const updateData = {
        action: 'update_law',
        id: law.id,
        title: law.title,
        jurisdiction: law.jurisdiction,
        category: law.category,
        owner: law.owner,
        description: law.description,
        effectiveDate: law.effectiveDate,
        cycle: law.cycle,
        lastRenewal: now, // Update last renewal to today
        evidence: Array.isArray(law.evidence) ? law.evidence.join(', ') : law.evidence
      };
      
      const result = await lawAPI.update(updateData);
      if(result.success) {
        // Page will reload from PHP redirect
      } else {
        alert('Update failed');
      }
    }

    // FIXED SAVE LAW FUNCTION
    $('#btnSaveLaw').addEventListener('click', async (e)=>{
      if (!isAdmin) {
        alert('Access denied. Admin privileges required to save laws.');
        return;
      }
      
      e.preventDefault();
      
      // Basic validation
      const title = $('#lawTitle').value.trim();
      const category = $('#lawCategory').value.trim();
      const effectiveDate = $('#lawEffective').value;
      const owner = $('#lawOwner').value.trim();
      
      if(!title){ 
        alert('Title is required.'); 
        $('#lawTitle').focus();
        return; 
      }
      
      if(!category){ 
        alert('Category is required.'); 
        $('#lawCategory').focus();
        return; 
      }
      
      if(!effectiveDate){ 
        alert('Effective Date is required.'); 
        $('#lawEffective').focus();
        return; 
      }
      
      if(!owner){ 
        alert('Owner is required.'); 
        $('#lawOwner').focus();
        return; 
      }

      const id = $('#lawId').value;
      const lawData = {
        title: title,
        jurisdiction: $('#lawJurisdiction').value.trim(),
        category: category,
        owner: owner,
        description: $('#lawDesc').value.trim(),
        effectiveDate: effectiveDate,
        cycle: $('#lawCycle').value ? parseInt($('#lawCycle').value) : 0,
        lastRenewal: $('#lawLastRenewal').value || '',
        evidence: $('#lawEvidence').value.trim()
      };

      // Show loading state
      const saveBtn = $('#btnSaveLaw');
      const originalText = saveBtn.textContent;
      saveBtn.innerHTML = '<span class="loading"></span> Saving...';
      saveBtn.disabled = true;

      try {
        let result;
        if (id) {
          // Update existing law
          lawData.action = 'update_law';
          lawData.id = id;
          result = await lawAPI.update(lawData);
        } else {
          // Create new law
          lawData.action = 'create_law';
          result = await lawAPI.create(lawData);
        }
        
        if (result.success) {
          // The PHP will handle the page reload with success message
          $('#dlgLaw').close();
        } else {
          alert('Save failed. Please try again.');
        }
      } catch (error) {
        console.error('Save error:', error);
        alert('Save failed: ' + error.message);
      } finally {
        // Restore button state
        saveBtn.textContent = originalText;
        saveBtn.disabled = false;
      }
    });

    $('#btnDeleteLaw').addEventListener('click', async (e)=>{
      if (!isAdmin) {
        alert('Access denied. Admin privileges required to delete laws.');
        return;
      }
      
      e.preventDefault();
      const id = $('#lawId').value; 
      if(!id) return;
      await delLaw(id); 
      $('#dlgLaw').close();
    });

    $('#btnAddLaw').addEventListener('click', ()=> {
      if (!isAdmin) {
        alert('Access denied. Admin privileges required to add laws.');
        return;
      }
      openLaw('');
    });

    // Filters & search
    ['q','fJurisdiction','fCategory','fStatus','fOwner'].forEach(id=> $('#'+id).addEventListener('input', render));

    // Keyboard shortcut for search
    document.addEventListener('keydown', (e)=>{
      if((e.ctrlKey||e.metaKey) && e.key.toLowerCase()==='k'){ e.preventDefault(); $('#q').focus(); }
    });

    // Export/Import/Print/Reset
    $('#btnExport').addEventListener('click', ()=> {
      if (!isAdmin) {
        alert('Access denied. Admin privileges required to export data.');
        return;
      }
      
      const dataStr = JSON.stringify(DB, null, 2);
      const blob = new Blob([dataStr], {type:'application/json'});
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = 'labor-law-compliance.json';
      a.click();
      URL.revokeObjectURL(a.href);
    });
    
    $('#importFile').addEventListener('change', async (e)=>{
      if (!isAdmin) {
        alert('Access denied. Admin privileges required to import data.');
        return;
      }
      
      try{ 
        if(e.target.files[0]){ 
          const text = await e.target.files[0].text();
          const data = JSON.parse(text);
          if(!data || !Array.isArray(data.laws)) throw new Error('Invalid file');
          
          // Import each law
          for (const law of data.laws) {
            await lawAPI.create(law);
          }
          
          await loadInitialData();
          alert('Imported successfully!'); 
        } 
      } catch(err){ 
        alert('Import failed: '+ err.message); 
      } finally{ 
        e.target.value = ''; 
      }
    });
    
    $('#btnPrint').addEventListener('click', ()=> window.print());
    
    $('#btnReset').addEventListener('click', async ()=>{
      if (!isAdmin) {
        alert('Access denied. Admin privileges required to reset data.');
        return;
      }
      
      if(confirm('This will clear ALL data from the database. This action cannot be undone. Continue?')){ 
        try {
          const formData = new FormData();
          formData.append('action', 'reset_data');
          
          const response = await fetch('', {
            method: 'POST',
            body: formData
          });
          
          // PHP will handle the redirect with success message
        } catch (error) {
          alert('Reset failed: ' + error.message);
        }
      } 
    });

    // Helpers
    function esc(s){ 
      if (!s) return '';
      return s.toString().replace(/[&<>"']/g, m => 
        ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;','\'':'&#39;'}[m])
      ); 
    }
    
    function fillSelect(sel, items){ 
      const el = $(sel); 
      const val = el.value; 
      el.innerHTML = items.map(v=>`<option value="${esc(v)}">${v||'—'}</option>`).join(''); 
      if(items.includes(val)) el.value = val; 
    }
    
    function fillDatalist(sel, items){ 
      const el = $(sel); 
      el.innerHTML = items.map(v=>`<option value="${esc(v)}">`).join(''); 
    }

    function escapeHtml(text) {
      const map = {
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;'
      };
      return text.replace(/[&<>"']/g, function(m) { return map[m]; });
    }

    // Global DB - Initialize with PHP data
    let DB = { laws: <?= json_encode($laws) ?> };

    // Initialize the application
    loadInitialData();
  </script>
</body>
</html>