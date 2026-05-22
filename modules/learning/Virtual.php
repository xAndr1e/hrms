<?php
session_start();
if (!isset($_SESSION['employee_id'])) {
    header("Location: http://localhost/HRMS/modules/learning/login.php");
    exit();
}

// Include admin configuration for automatic admin detection
include_once "admin_config.php";

// Check if this is an API request
if (isset($_GET['action']) || $_SERVER['REQUEST_METHOD'] === 'POST') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    header('Content-Type: application/json');

    $host = "localhost";
    $user = "root";
    $pass = "";
    $db = "demo";

    $conn = new mysqli($host, $user, $pass, $db);
    if ($conn->connect_error) {
        echo json_encode(["status" => "error", "message" => "DB Connection failed: " . $conn->connect_error]);
        exit;
    }

    $action = $_GET['action'] ?? '';
    $current_employee_id = $_SESSION['employee_id'];
    $is_admin = isAdminView(); // Use automatic admin detection

    // Get all employees from em_employee table - UPDATED
    if ($action === 'get_employees') {
        if (!$is_admin) {
            echo json_encode(["status" => "error", "message" => "Admin access required"]);
            exit;
        }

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
        
        $result = $conn->query($sql);
        $employees = [];
        
        if ($result && $result->num_rows > 0) {
            while ($row = $result->fetch_assoc()) {
                $employees[] = [
                    "id" => $row["emp_id"],
                    "name" => $row["full_name"],
                    "position" => $row["position"],
                    "department" => $row["department"],
                    "type" => $row["type"]
                ];
            }
        }
        
        echo json_encode($employees);
        $conn->close();
        exit;
    }

    if ($action === 'fetch') {
        if ($is_admin) {
            // FIXED: Get sessions without duplicates
            $res = $conn->query("
                SELECT vs.*,
                       GROUP_CONCAT(DISTINCT cp.employee_id ORDER BY cp.employee_id) as assigned_employees,
                       COUNT(DISTINCT cp.employee_id) as assigned_count
                FROM lad_virtual_sessions vs
                LEFT JOIN lad_course_progress cp ON vs.title = cp.course_name
                GROUP BY vs.session_id
                ORDER BY vs.session_datetime ASC
            ");
        } else {
            // FIXED: Regular employees see only their assigned sessions
            $stmt = $conn->prepare("
                SELECT vs.*, cp.status as my_status, cp.progress_percentage
                FROM lad_virtual_sessions vs
                INNER JOIN lad_course_progress cp ON vs.title = cp.course_name
                WHERE cp.employee_id = ?
                GROUP BY vs.session_id
                ORDER BY vs.session_datetime ASC
            ");
            $stmt->bind_param("s", $current_employee_id);
            $stmt->execute();
            $res = $stmt->get_result();
        }
        
        if (!$res) {
            echo json_encode(["status" => "error", "message" => $conn->error]);
            exit;
        }
        
        $out = [];
        while ($row = $res->fetch_assoc()) {
            $out[] = $row;
        }
        echo json_encode($out);
    }

    elseif ($action === 'get_upcoming_notifications') {
        $stmt = $conn->prepare("
            SELECT DISTINCT vs.session_id, vs.title, vs.session_datetime, vs.session_link, vs.description, cp.status
            FROM lad_virtual_sessions vs
            INNER JOIN lad_course_progress cp ON vs.title = cp.course_name
            WHERE cp.employee_id = ? 
            AND cp.status != 'Completed'
            AND vs.session_datetime > NOW()
            AND vs.session_datetime <= DATE_ADD(NOW(), INTERVAL 24 HOUR)
            ORDER BY vs.session_datetime ASC
        ");
        $stmt->bind_param("s", $current_employee_id);
        $stmt->execute();
        $res = $stmt->get_result();
        
        $notifications = [];
        while ($row = $res->fetch_assoc()) {
            $notifications[] = $row;
        }
        echo json_encode($notifications);
    }

    elseif ($action === 'add') {
        // Check if user is admin before allowing session creation
        if (!$is_admin) {
            echo json_encode(["status" => "error", "message" => "Only administrators can create virtual training sessions"]);
            exit;
        }
        
        $raw = file_get_contents("php://input");
        $d = json_decode($raw, true);

        if (!$d) {
            echo json_encode(["status" => "error", "message" => "Invalid JSON received"]);
            exit;
        }

        if (!isset($d['title'], $d['description'], $d['date'], $d['link'])) {
            echo json_encode(["status" => "error", "message" => "Missing required fields"]);
            exit;
        }

        $status = $d['status'] ?? "Upcoming";

        // STRONGER DUPLICATE CHECK - Check all fields including link
        $check_stmt = $conn->prepare("SELECT session_id FROM lad_virtual_sessions WHERE title = ? AND session_datetime = ? AND description = ? AND session_link = ?");
        $check_stmt->bind_param("ssss", $d['title'], $d['date'], $d['description'], $d['link']);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        
        if ($check_result->num_rows > 0) {
            echo json_encode(["status" => "error", "message" => "A session with identical details already exists. Please modify the session details."]);
            $check_stmt->close();
            $conn->close();
            exit;
        }
        $check_stmt->close();

        $stmt = $conn->prepare("INSERT INTO lad_virtual_sessions (title, description, session_datetime, session_link, status) VALUES (?, ?, ?, ?, ?)");
        if (!$stmt) {
            echo json_encode(["status" => "error", "message" => "Prepare failed: " . $conn->error]);
            exit;
        }

        $stmt->bind_param("sssss", $d['title'], $d['description'], $d['date'], $d['link'], $status);

        if ($stmt->execute()) {
            $session_id = $stmt->insert_id;

            // FIXED: Handle course progress entries without duplicates
            if ($is_admin && !empty($d['employee_ids']) && is_array($d['employee_ids'])) {
                foreach ($d['employee_ids'] as $emp_id) {
                    $check = $conn->prepare("SELECT id FROM lad_course_progress WHERE employee_id=? AND course_name=?");
                    if ($check) {
                        $check->bind_param("ss", $emp_id, $d['title']);
                        $check->execute();
                        $check->store_result();

                        if ($check->num_rows === 0) {
                            $insertProgress = $conn->prepare("INSERT INTO lad_course_progress (course_name, employee_id, progress_percentage, status) VALUES (?, ?, 0, 'Not Started')");
                            if ($insertProgress) {
                                $insertProgress->bind_param("ss", $d['title'], $emp_id);
                                $insertProgress->execute();
                                $insertProgress->close();
                            }
                        }
                        $check->close();
                    }
                }
            } else if (!$is_admin) {
                // Regular employee - only add themselves
                $check = $conn->prepare("SELECT id FROM lad_course_progress WHERE employee_id=? AND course_name=?");
                if ($check) {
                    $check->bind_param("ss", $current_employee_id, $d['title']);
                    $check->execute();
                    $check->store_result();

                    if ($check->num_rows === 0) {
                        $insertProgress = $conn->prepare("INSERT INTO lad_course_progress (course_name, employee_id, progress_percentage, status) VALUES (?, ?, 0, 'Not Started')");
                        if ($insertProgress) {
                            $insertProgress->bind_param("ss", $d['title'], $current_employee_id);
                            $insertProgress->execute();
                            $insertProgress->close();
                        }
                    }
                    $check->close();
                }
            }

            echo json_encode(["status" => "success", "id" => $session_id]);
        } else {
            echo json_encode(["status" => "error", "message" => "Insert failed: " . $stmt->error]);
        }
        $stmt->close();
    }

    elseif ($action === 'delete') {
        if (!$is_admin) {
            echo json_encode(["status" => "error", "message" => "Admin access required"]);
            exit;
        }

        $id = intval($_GET['id']);
        
        // FIXED: Also delete associated course progress entries
        $stmt1 = $conn->prepare("DELETE FROM lad_course_progress WHERE course_name = (SELECT title FROM lad_virtual_sessions WHERE session_id = ?)");
        $stmt1->bind_param("i", $id);
        $stmt1->execute();
        $stmt1->close();
        
        $stmt = $conn->prepare("DELETE FROM lad_virtual_sessions WHERE session_id=?");
        if (!$stmt) {
            echo json_encode(["status" => "error", "message" => "Prepare failed: " . $conn->error]);
            exit;
        }
        $stmt->bind_param("i", $id);
        $stmt->execute();
        echo json_encode(["status" => "success"]);
    }

    elseif ($action === 'mark_complete') {
        if (!$is_admin) {
            echo json_encode(["status" => "error", "message" => "Admin access required to mark sessions as complete"]);
            exit;
        }

        $d = json_decode(file_get_contents("php://input"), true);
        if (!$d || !isset($d['session_id'], $d['course_name'], $d['employee_id'])) {
            echo json_encode(["status" => "error", "message" => "Missing required fields"]);
            exit;
        }

        $session_id = intval($d['session_id']);
        $course_name = $d['course_name'];
        $employee_id = $d['employee_id'];

        // Update course progress to 100% and mark as completed
        $stmt2 = $conn->prepare("UPDATE lad_course_progress SET progress_percentage=100, status='Completed', updated_at=NOW() WHERE course_name=? AND employee_id=?");
        if (!$stmt2) {
            echo json_encode(["status" => "error", "message" => "Failed to prepare update: " . $conn->error]);
            exit;
        }
        
        $stmt2->bind_param("ss", $course_name, $employee_id);
        if (!$stmt2->execute()) {
            echo json_encode(["status" => "error", "message" => "Failed to update progress: " . $stmt2->error]);
            $stmt2->close();
            exit;
        }
        $stmt2->close();

        // Check if all employees have completed the session
        $stmt3 = $conn->prepare("
            SELECT COUNT(*) as total, 
                   SUM(CASE WHEN status='Completed' THEN 1 ELSE 0 END) as completed
            FROM lad_course_progress 
            WHERE course_name=?
        ");
        if ($stmt3) {
            $stmt3->bind_param("s", $course_name);
            $stmt3->execute();
            $result3 = $stmt3->get_result();
            $counts = $result3->fetch_assoc();
            $stmt3->close();
            
            if ($counts && $counts['total'] == $counts['completed'] && $counts['total'] > 0) {
                $stmt4 = $conn->prepare("UPDATE lad_virtual_sessions SET status='Completed' WHERE session_id=?");
                if ($stmt4) {
                    $stmt4->bind_param("i", $session_id);
                    $stmt4->execute();
                    $stmt4->close();
                }
            }
        }

        echo json_encode(["status" => "success", "message" => "Session marked complete for employee " . $employee_id]);
    }

    elseif ($action === 'get_session_employees') {
        if (!$is_admin) {
            echo json_encode(["status" => "error", "message" => "Admin access required"]);
            exit;
        }

        $session_id = intval($_GET['session_id']);
        $stmt = $conn->prepare("
            SELECT cp.employee_id, cp.status, cp.progress_percentage
            FROM lad_course_progress cp
            INNER JOIN lad_virtual_sessions vs ON cp.course_name = vs.title
            WHERE vs.session_id = ?
        ");
        $stmt->bind_param("i", $session_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        $employees = [];
        while ($row = $result->fetch_assoc()) {
            $employees[] = $row;
        }
        echo json_encode($employees);
    }

    $conn->close();
    exit;
}

$is_admin = isAdminView(); // Get admin status for the HTML part
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Virtual Training Management</title>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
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
      
      --yellow: #ffa502;
      --yellow-hover: #ff8c00;
      --red: #ff4757;
      --red-hover: #ff3838;
      
      --border: #3a3a5c;
      --shadow: rgba(0, 0, 0, 0.5);
      
      --gradient: linear-gradient(135deg, var(--accent), var(--accent-dark));
      --gradient-yellow: linear-gradient(135deg, var(--yellow), var(--yellow-hover));
      --gradient-red: linear-gradient(135deg, var(--red), var(--red-hover));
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
      margin: 2rem auto;
      padding: 2rem;
      background: var(--bg-secondary);
      border-radius: 20px;
      box-shadow: 0 20px 60px var(--shadow);
      border: 1px solid var(--border);
      animation: fadeIn 0.6s ease-out;
    }

    .header-controls {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 2rem;
      flex-wrap: wrap;
      gap: 1rem;
    }

    .back-nav {
      display: flex;
      align-items: center;
      gap: 1rem;
    }

    .back-link {
      display: inline-flex;
      align-items: center;
      gap: 0.75rem;
      padding: 0.75rem 1.5rem;
      background: var(--gradient);
      color: var(--text-primary);
      text-decoration: none;
      border-radius: 12px;
      font-weight: 600;
      transition: all 0.3s ease;
      box-shadow: 0 4px 15px rgba(0, 217, 255, 0.2);
    }

    .back-link:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 25px rgba(0, 217, 255, 0.3);
    }

    .admin-controls {
      display: flex;
      align-items: center;
      gap: 1rem;
    }

    .admin-indicator {
      background: var(--accent);
      color: var(--text-primary);
      padding: 0.75rem 1.5rem;
      border-radius: 12px;
      font-weight: 600;
      display: flex;
      align-items: center;
      gap: 0.5rem;
      font-size: 0.9rem;
    }

    .user-info {
      background: var(--bg-card);
      padding: 0.75rem 1.5rem;
      border-radius: 12px;
      border: 1px solid var(--border);
      display: flex;
      align-items: center;
      gap: 0.5rem;
      font-size: 0.9rem;
    }

    .user-info.admin {
      border-color: var(--accent);
      box-shadow: 0 0 20px rgba(0, 217, 255, 0.1);
    }

    .admin-badge {
      background: var(--gradient);
      color: var(--text-primary);
      padding: 0.25rem 0.75rem;
      border-radius: 20px;
      font-size: 0.75rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .progress-badge {
      background: var(--gradient);
      color: var(--text-primary);
      padding: 0.35rem 0.85rem;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 700;
      display: inline-flex;
      align-items: center;
      gap: 0.35rem;
    }

    .notification-bell {
      position: relative;
      cursor: pointer;
      font-size: 1.5rem;
      color: var(--text-primary);
      transition: all 0.3s ease;
      padding: 0.5rem;
      border-radius: 50%;
      background: var(--bg-card);
      border: 2px solid var(--border);
      width: 3rem;
      height: 3rem;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .notification-bell:hover {
      transform: scale(1.1);
      border-color: var(--accent);
      box-shadow: 0 0 20px rgba(0, 217, 255, 0.2);
    }

    .notification-bell.has-notifications {
      animation: ring 2s ease-in-out infinite;
    }

    @keyframes ring {
      0%, 100% { transform: rotate(0deg); }
      10%, 30% { transform: rotate(-10deg); }
      20%, 40% { transform: rotate(10deg); }
    }

    .notification-badge {
      position: absolute;
      top: -5px;
      right: -5px;
      background: var(--accent);
      color: var(--bg-primary);
      border-radius: 50%;
      width: 20px;
      height: 20px;
      font-size: 0.7rem;
      font-weight: 700;
      display: flex;
      align-items: center;
      justify-content: center;
      border: 2px solid var(--bg-primary);
      animation: pulse 2s ease-in-out infinite;
    }

    @keyframes pulse {
      0%, 100% { transform: scale(1); }
      50% { transform: scale(1.2); }
    }

    .notification-dropdown {
      position: absolute;
      top: 100%;
      right: 0;
      margin-top: 0.5rem;
      background: var(--bg-card);
      border: 2px solid var(--border);
      border-radius: 16px;
      width: 400px;
      max-height: 500px;
      overflow-y: auto;
      box-shadow: 0 20px 60px var(--shadow);
      z-index: 1000;
      display: none;
      animation: slideDown 0.3s ease-out;
    }

    .notification-dropdown.show {
      display: block;
    }

    .notification-header {
      padding: 1rem 1.5rem;
      border-bottom: 2px solid var(--border);
      display: flex;
      justify-content: space-between;
      align-items: center;
      background: var(--gradient);
      border-radius: 14px 14px 0 0;
      position: sticky;
      top: 0;
      z-index: 1;
    }

    .notification-header h3 {
      margin: 0;
      font-size: 1.1rem;
      color: var(--text-primary);
    }

    .notification-item {
      padding: 1rem 1.5rem;
      border-bottom: 1px solid var(--border);
      transition: all 0.3s ease;
    }

    .notification-item:hover {
      background: var(--bg-tertiary);
    }

    .notification-item:last-child {
      border-bottom: none;
    }

    .notification-item.urgent {
      background: rgba(0, 217, 255, 0.05);
      border-left: 4px solid var(--accent);
    }

    .notification-item.soon {
      background: rgba(0, 217, 255, 0.03);
      border-left: 4px solid var(--accent-dark);
    }

    .notification-item-title {
      font-weight: 600;
      color: var(--text-primary);
      margin-bottom: 0.5rem;
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }

    .notification-item-time {
      font-size: 0.85rem;
      color: var(--text-secondary);
      margin-bottom: 0.5rem;
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }

    .notification-item-description {
      font-size: 0.85rem;
      color: var(--text-muted);
      margin-bottom: 0.75rem;
    }

    .notification-item-actions {
      display: flex;
      gap: 0.5rem;
      margin-top: 0.75rem;
    }

    .notification-item-actions button {
      padding: 0.5rem 1rem;
      border: none;
      border-radius: 8px;
      font-size: 0.85rem;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .notification-item-actions .join-btn {
      background: var(--gradient);
      color: var(--text-primary);
      flex: 1;
    }

    .notification-item-actions .join-btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 15px rgba(0, 217, 255, 0.3);
    }

    .notification-empty {
      padding: 3rem 1.5rem;
      text-align: center;
      color: var(--text-muted);
    }

    .notification-empty i {
      font-size: 3rem;
      margin-bottom: 1rem;
      opacity: 0.5;
    }

    .enable-notifications-btn {
      background: var(--gradient);
      color: var(--text-primary);
      border: none;
      padding: 0.75rem 1.5rem;
      border-radius: 12px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s ease;
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      margin-top: 1rem;
      font-size: 0.9rem;
    }

    .enable-notifications-btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 25px rgba(0, 217, 255, 0.3);
    }

    h1 {
      color: var(--text-primary);
      text-align: center;
      margin-bottom: 2.5rem;
      font-size: 2.5rem;
      font-weight: 700;
    }

    .modal {
      display: none;
      position: fixed;
      z-index: 1000;
      left: 0;
      top: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.8);
      backdrop-filter: blur(10px);
    }

    .modal-content {
      background: var(--bg-card);
      margin: 5% auto;
      padding: 2rem;
      border-radius: 16px;
      width: 90%;
      max-width: 600px;
      border: 1px solid var(--border);
      box-shadow: 0 20px 60px var(--shadow);
      animation: slideDown 0.3s ease-out;
      max-height: 80vh;
      overflow-y: auto;
    }

    @keyframes slideDown {
      from {
        opacity: 0;
        transform: translateY(-30px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    .modal h3 {
      color: var(--accent);
      margin-bottom: 1.5rem;
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }

    .modal input, .modal select {
      width: 100%;
      padding: 1rem;
      margin-bottom: 1.5rem;
      border: 2px solid var(--border);
      border-radius: 12px;
      background: var(--bg-tertiary);
      color: var(--text-primary);
      font-size: 1rem;
    }

    .modal input:focus, .modal select:focus {
      outline: none;
      border-color: var(--accent);
      box-shadow: 0 0 0 3px rgba(0, 217, 255, 0.1);
    }

    .modal-buttons {
      display: flex;
      gap: 1rem;
      justify-content: flex-end;
    }

    .modal-buttons button {
      padding: 0.75rem 1.5rem;
      border: none;
      border-radius: 12px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .modal-buttons .confirm {
      background: var(--gradient);
      color: var(--text-primary);
    }

    .modal-buttons .cancel {
      background: var(--bg-tertiary);
      color: var(--text-secondary);
      border: 1px solid var(--border);
    }

    .modal-buttons button:hover {
      transform: translateY(-2px);
    }

    .employee-list {
      max-height: 300px;
      overflow-y: auto;
      margin-bottom: 1.5rem;
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 1rem;
      background: var(--bg-tertiary);
    }

    .employee-item {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 0.75rem;
      margin-bottom: 0.5rem;
      background: var(--bg-card);
      border-radius: 8px;
      border: 1px solid var(--border);
    }

    .employee-item.completed {
      border-color: var(--yellow);
      background: rgba(255, 165, 2, 0.05);
    }

    .employee-selector {
      margin-bottom: 1.5rem;
    }

    .employee-selector-container {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
      gap: 0.75rem;
      max-height: 400px;
      overflow-y: auto;
      padding: 1rem;
      background: var(--bg-tertiary);
      border: 2px solid var(--border);
      border-radius: 12px;
    }

    .employee-checkbox-item {
      display: flex;
      align-items: flex-start;
      gap: 0.75rem;
      padding: 0.75rem;
      background: var(--bg-card);
      border: 1px solid var(--border);
      border-radius: 8px;
      transition: all 0.3s ease;
      cursor: pointer;
    }

    .employee-checkbox-item:hover {
      background: var(--bg-secondary);
      border-color: var(--accent);
    }

    .employee-checkbox-item input[type="checkbox"] {
      margin: 0;
      cursor: pointer;
      width: 18px;
      height: 18px;
      accent-color: var(--accent);
    }

    .employee-checkbox-label {
      flex: 1;
      cursor: pointer;
      font-size: 0.9rem;
    }

    .employee-checkbox-label .emp-name {
      font-weight: 600;
      color: var(--text-primary);
      display: block;
      margin-bottom: 0.25rem;
    }

    .employee-checkbox-label .emp-details {
      font-size: 0.8rem;
      color: var(--text-secondary);
      display: block;
    }

    .employee-checkbox-label .emp-type {
      display: inline-block;
      padding: 0.2rem 0.5rem;
      border-radius: 12px;
      font-size: 0.7rem;
      font-weight: 600;
      text-transform: uppercase;
      margin-top: 0.25rem;
      background: rgba(0, 217, 255, 0.1);
      color: var(--accent);
      border: 1px solid rgba(0, 217, 255, 0.2);
    }

    .select-all-section {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 0.75rem 1rem;
      background: var(--bg-card);
      border: 1px solid var(--border);
      border-radius: 8px;
      margin-bottom: 0.75rem;
    }

    .select-all-section button {
      padding: 0.5rem 1rem;
      border: none;
      border-radius: 8px;
      font-size: 0.85rem;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s ease;
    }

    .select-all-btn {
      background: var(--gradient-yellow) !important;
      color: var(--bg-primary) !important;
      box-shadow: 0 2px 10px rgba(255, 165, 2, 0.3) !important;
    }

    .select-all-btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 20px rgba(255, 165, 2, 0.5) !important;
    }

    .clear-all-btn {
      background: var(--gradient-red) !important;
      color: var(--text-primary) !important;
      box-shadow: 0 2px 10px rgba(255, 71, 87, 0.3) !important;
    }

    .clear-all-btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 4px 20px rgba(255, 71, 87, 0.5) !important;
    }

    .selected-count {
      font-size: 0.9rem;
      color: var(--text-secondary);
      font-weight: 600;
    }

    .notification-panel {
      position: fixed;
      top: 2rem;
      right: 2rem;
      width: 350px;
      z-index: 1000;
      max-height: 80vh;
      overflow-y: auto;
    }

    .notification {
      background: var(--bg-card);
      backdrop-filter: blur(20px);
      border: 1px solid var(--border);
      color: var(--text-primary);
      padding: 1.25rem;
      border-radius: 12px;
      margin-bottom: 1rem;
      box-shadow: 0 8px 32px var(--shadow);
      animation: slideIn 0.4s ease-out;
      position: relative;
      border-left: 4px solid var(--accent);
    }

    .notification-close {
      position: absolute;
      top: 0.75rem;
      right: 0.75rem;
      background: rgba(255, 255, 255, 0.1);
      border: none;
      color: var(--text-secondary);
      font-size: 1.25rem;
      cursor: pointer;
      padding: 0.25rem;
      width: 2rem;
      height: 2rem;
      border-radius: 50%;
      transition: all 0.3s ease;
      display: flex;
      align-items: center;
      justify-content: center;
    }

    .notification-close:hover {
      background: rgba(0, 217, 255, 0.2);
      color: var(--accent);
    }

    .employee-item button.complete {
      background: var(--gradient-yellow);
      color: var(--bg-primary);
      font-weight: 600;
      border: none;
      border-radius: 8px;
      cursor: pointer;
      transition: all 0.3s ease;
      box-shadow: 0 2px 10px rgba(255, 165, 2, 0.3);
    }

    .employee-item button.complete:hover:not(:disabled) {
      transform: translateY(-2px);
      box-shadow: 0 4px 20px rgba(255, 165, 2, 0.5);
    }

    .employee-item button.complete:disabled {
      opacity: 0.5;
      cursor: not-allowed;
    }

    .fa-spinner {
      animation: spin 1s linear infinite;
    }

    @keyframes spin {
      0% { transform: rotate(0deg); }
      100% { transform: rotate(360deg); }
    }

    @keyframes slideIn {
      from {
        transform: translateX(100%);
        opacity: 0;
      }
      to {
        transform: translateX(0);
        opacity: 1;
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

    .form-section {
      margin-bottom: 2rem;
      padding: 2rem;
      background: var(--bg-card);
      border-radius: 16px;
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

    .form-section input,
    .form-section select,
    .form-section textarea {
      width: 100%;
      padding: 1rem;
      margin-bottom: 1.5rem;
      border: 2px solid var(--border);
      border-radius: 12px;
      background: var(--bg-tertiary);
      color: var(--text-primary);
      font-size: 1rem;
      transition: all 0.3s ease;
      font-family: inherit;
    }

    .form-section input:focus,
    .form-section select:focus,
    .form-section textarea:focus {
      outline: none;
      border-color: var(--accent);
      box-shadow: 0 0 0 3px rgba(0, 217, 255, 0.1);
      background: var(--bg-secondary);
    }

    .form-section select option {
      background: var(--bg-tertiary);
      color: var(--text-primary);
    }

    .form-section button {
      background: var(--gradient);
      color: var(--text-primary);
      border: none;
      padding: 1rem 2rem;
      border-radius: 12px;
      font-weight: 600;
      cursor: pointer;
      transition: all 0.3s ease;
      font-size: 1rem;
      box-shadow: 0 4px 15px rgba(0, 217, 255, 0.2);
      width: 100%;
    }

    .form-section button:hover:not(:disabled) {
      transform: translateY(-2px);
      box-shadow: 0 8px 25px rgba(0, 217, 255, 0.3);
    }

    .form-section button:disabled {
      opacity: 0.6;
      cursor: not-allowed;
      transform: none;
    }

    .admin-only-field {
      display: none;
    }

    table {
      width: 100%;
      border-collapse: separate;
      border-spacing: 0;
      margin-top: 2rem;
      background: var(--bg-card);
      border-radius: 16px;
      overflow: hidden;
      box-shadow: 0 8px 32px var(--shadow);
    }

    table th,
    table td {
      padding: 1rem;
      text-align: left;
      border-bottom: 1px solid var(--border);
    }

    table th {
      background: var(--gradient);
      color: var(--text-primary);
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

    .actions {
      display: flex;
      gap: 0.5rem;
      align-items: center;
      flex-wrap: wrap;
    }

    .actions button {
      padding: 0.5rem 1rem;
      border: none;
      border-radius: 8px;
      cursor: pointer;
      font-weight: 500;
      font-size: 0.85rem;
      transition: all 0.3s ease;
      white-space: nowrap;
    }

    .actions button.delete {
      background: var(--gradient-red);
      color: var(--text-primary);
      box-shadow: 0 2px 10px rgba(255, 71, 87, 0.3);
    }

    .actions button.delete:hover {
      box-shadow: 0 4px 20px rgba(255, 71, 87, 0.5);
    }

    .actions button.complete {
      background: var(--gradient-yellow);
      color: var(--bg-primary);
      box-shadow: 0 2px 10px rgba(255, 165, 2, 0.3);
    }

    .actions button.complete:hover {
      box-shadow: 0 4px 20px rgba(255, 165, 2, 0.5);
    }

    .actions button:hover {
      transform: translateY(-2px);
    }

    .actions button:disabled {
      opacity: 0.5;
      cursor: not-allowed;
      transform: none;
    }

    .session-status {
      padding: 0.5rem 1rem;
      border-radius: 20px;
      font-size: 0.75rem;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
    }

    .status-upcoming {
      background: rgba(0, 217, 255, 0.1);
      color: var(--accent);
      border: 1px solid var(--accent);
    }

    .status-completed {
      background: rgba(0, 217, 255, 0.2);
      color: var(--accent);
      border: 1px solid var(--accent);
    }

    .status-not-started {
      background: rgba(139, 139, 167, 0.1);
      color: var(--text-muted);
      border: 1px solid var(--text-muted);
    }

    a:not(.back-link) {
      color: var(--accent);
      text-decoration: none;
      font-weight: 500;
      transition: all 0.3s ease;
    }

    a:not(.back-link):hover {
      color: var(--accent-hover);
      text-decoration: underline;
    }

    @media (max-width: 768px) {
      .container {
        margin: 1rem;
        padding: 1rem;
        border-radius: 16px;
      }

      .header-controls {
        flex-direction: column;
        align-items: stretch;
      }

      .notification-panel {
        right: 1rem;
        left: 1rem;
        width: auto;
      }

      .notification-dropdown {
        width: 90vw;
        right: -1rem;
      }

      h1 {
        font-size: 2rem;
      }

      table {
        font-size: 0.85rem;
      }

      .actions {
        flex-direction: column;
        gap: 0.25rem;
      }

      .actions button {
        width: 100%;
      }

      .employee-selector-container {
        grid-template-columns: 1fr;
      }
    }

    ::-webkit-scrollbar {
      width: 8px;
    }

    ::-webkit-scrollbar-track {
      background: var(--bg-secondary);
    }

    ::-webkit-scrollbar-thumb {
      background: var(--accent);
      border-radius: 4px;
    }

    ::-webkit-scrollbar-thumb:hover {
      background: var(--accent-hover);
    }
  </style>
</head>
<body>
  <div class="notification-panel" id="notificationPanel"></div>

  <div id="completeModal" class="modal">
    <div class="modal-content">
      <h3><i class="fas fa-check-circle"></i> Mark Training as Complete</h3>
      <div class="employee-list" id="employeeListForCompletion"></div>
      <div class="modal-buttons">
        <button class="cancel" onclick="closeCompleteModal()">Close</button>
      </div>
    </div>
  </div>

  <div class="container">
    <div class="header-controls">
      <div class="back-nav">
        <a href="http://localhost/HRMS/modules/learning/employee_dashboard.php" class="back-link">
          <i class="fas fa-arrow-left"></i>
          Back to Dashboard
        </a>
      </div>
      
      <div class="admin-controls">
        <?php if (!$is_admin): ?>
        <div style="position: relative;">
          <div class="notification-bell" id="notificationBell" onclick="toggleNotificationDropdown()">
            <i class="fas fa-bell"></i>
            <span class="notification-badge" id="notificationCount" style="display: none;">0</span>
          </div>
          <div class="notification-dropdown" id="notificationDropdown">
            <div class="notification-header">
              <h3><i class="fas fa-calendar-alt"></i> Upcoming Sessions</h3>
              <button onclick="toggleNotificationDropdown()" style="background: none; border: none; color: var(--text-primary); cursor: pointer; font-size: 1.2rem;">
                <i class="fas fa-times"></i>
              </button>
            </div>
            <div id="notificationList"></div>
          </div>
        </div>
        <?php endif; ?>
        
        <div class="user-info <?php echo $is_admin ? 'admin' : ''; ?>" id="userInfo">
          <i class="fas fa-user"></i>
          <?php if ($is_admin): ?>
            <span class="admin-badge">Admin</span>
          <?php else: ?>
            <span>Employee</span>
          <?php endif; ?>
          <span><?php echo $_SESSION['employee_id']; ?></span>
        </div>
        
        <?php if ($is_admin): ?>
          <div class="admin-indicator">
            <i class="fas fa-shield-alt"></i>
            Admin Access
          </div>
        <?php endif; ?>
      </div>
    </div>
    
    <h1><i class="fas fa-video"></i> Virtual Training Management</h1>

    <?php if ($is_admin): ?>
    <div class="form-section" id="addSessionForm">
      <h2><i class="fas fa-plus-circle"></i> Add New Virtual Training Session</h2>
      <form id="sessionForm">
        <select id="sessionTitle" required>
          <option value="" disabled selected>Select Training Topic</option>
          <option value="CSS (Virtual)">CSS (Virtual)</option>
          <option value="Web Development (Virtual)">Web Development (Virtual)</option>
          <option value="Python (Virtual)">Python (Virtual)</option>
          <option value="HTML (Virtual)">HTML (Virtual)</option>
          <option value="Javascript (Virtual)">Javascript (Virtual)</option>
        </select>
        <textarea id="sessionDescription" placeholder="Session Description..." rows="4" required></textarea>
        <input type="datetime-local" id="sessionDate" required>
        <input type="url" id="sessionLink" placeholder="Session Link (e.g., Zoom/Teams URL)" required>
        
        <div class="employee-selector" id="employeeSelectorSection">
          <label style="display: block; margin-bottom: 0.75rem; font-weight: 600; color: var(--text-primary);">
            <i class="fas fa-users"></i> Assign to Employees
          </label>
          <div class="select-all-section">
            <span class="selected-count" id="selectedCount">0 employees selected</span>
            <div style="display: flex; gap: 0.5rem;">
              <button type="button" class="select-all-btn" onclick="selectAllEmployees()">
                <i class="fas fa-check-double"></i> Select All
              </button>
              <button type="button" class="clear-all-btn" onclick="clearAllEmployees()">
                <i class="fas fa-times"></i> Clear All
              </button>
            </div>
          </div>
          <div class="employee-selector-container" id="employeeCheckboxes">
            <div style="text-align: center; padding: 2rem; color: var(--text-muted);">
              Loading employees...
            </div>
          </div>
        </div>
        
        <button type="submit" id="submitSessionBtn">
          <i class="fas fa-calendar-plus"></i> 
          Add Session
        </button>
      </form>
    </div>
    <?php else: ?>
    <div class="form-section" style="text-align: center; padding: 3rem;">
      <h2><i class="fas fa-info-circle"></i> Employee Access</h2>
      <p style="color: var(--text-secondary); font-size: 1.1rem; margin-bottom: 2rem;">
        As an employee, you can view and join virtual training sessions assigned to you.<br>
        Only administrators can create new training sessions.
      </p>
      <div style="display: inline-flex; gap: 1rem; flex-wrap: wrap; justify-content: center;">
        <div style="background: var(--bg-tertiary); padding: 1.5rem; border-radius: 12px; border: 1px solid var(--border); min-width: 200px;">
          <i class="fas fa-eye" style="font-size: 2rem; color: var(--accent); margin-bottom: 1rem;"></i>
          <h3 style="margin-bottom: 0.5rem;">View Sessions</h3>
          <p style="color: var(--text-muted); font-size: 0.9rem;">See all training sessions assigned to you</p>
        </div>
        <div style="background: var(--bg-tertiary); padding: 1.5rem; border-radius: 12px; border: 1px solid var(--border); min-width: 200px;">
          <i class="fas fa-external-link-alt" style="font-size: 2rem; color: var(--accent); margin-bottom: 1rem;"></i>
          <h3 style="margin-bottom: 0.5rem;">Join Sessions</h3>
          <p style="color: var(--text-muted); font-size: 0.9rem;">Click session links to join virtual training</p>
        </div>
        <div style="background: var(--bg-tertiary); padding: 1.5rem; border-radius: 12px; border: 1px solid var(--border); min-width: 200px;">
          <i class="fas fa-chart-line" style="font-size: 2rem; color: var(--accent); margin-bottom: 1rem;"></i>
          <h3 style="margin-bottom: 0.5rem;">Track Progress</h3>
          <p style="color: var(--text-muted); font-size: 0.9rem;">Monitor your training completion status</p>
        </div>
      </div>
    </div>
    <?php endif; ?>

    <table id="sessionsTableContainer">
      <thead>
        <tr>
          <th><i class="fas fa-hashtag"></i> ID</th>
          <th><i class="fas fa-book"></i> Title</th>
          <th><i class="fas fa-align-left"></i> Description</th>
          <th><i class="fas fa-clock"></i> Date & Time</th>
          <th><i class="fas fa-signal"></i> Status</th>
          <th class="employee-column"><i class="fas fa-chart-line"></i> Progress</th>
          <th><i class="fas fa-link"></i> Link</th>
          <?php if ($is_admin): ?>
            <th><i class="fas fa-users"></i> Assigned</th>
          <?php endif; ?>
          <?php if ($is_admin): ?>
            <th><i class="fas fa-cogs"></i> Actions</th>
          <?php else: ?>
            <th><i class="fas fa-info-circle"></i> Info</th>
          <?php endif; ?>
        </tr>
      </thead>
      <tbody id="sessionsTable"></tbody>
    </table>
  </div>

  <script>
    let virtualSessions = [];
    let isAdminMode = <?php echo $is_admin ? 'true' : 'false'; ?>;
    let currentEmployeeId = '<?php echo $_SESSION['employee_id']; ?>';
    let currentCompletionSession = null;
    let upcomingNotifications = [];
    let notifiedSessions = new Set();
    let notificationPermission = 'default';
    let allEmployees = [];
    let selectedEmployees = new Set();
    let isSubmitting = false;
    let formInitialized = false;

    async function loadEmployees() {
      try {
        if (!isAdminMode || !document.getElementById('employeeCheckboxes')) {
          return;
        }

        const response = await fetch('?action=get_employees');
        
        if (!response.ok) {
          throw new Error(`HTTP error! status: ${response.status}`);
        }
        
        const result = await response.json();
        
        if (Array.isArray(result)) {
          allEmployees = result;
          renderEmployeeCheckboxes();
        } else if (result && result.status === 'error') {
          console.warn('Employee loading error:', result.message);
          showEmployeeError(result.message);
        } else {
          throw new Error('Invalid response format');
        }
      } catch (error) {
        console.error('Error loading employees:', error);
        showEmployeeError('Failed to load employees: ' + error.message);
      }
    }

    function showEmployeeError(message) {
      const container = document.getElementById('employeeCheckboxes');
      if (container) {
        container.innerHTML = `
          <div style="text-align: center; padding: 2rem; color: var(--red);">
            <i class="fas fa-exclamation-triangle"></i>
            <div style="margin-top: 0.5rem;">${message}</div>
            <button onclick="loadEmployees()" style="margin-top: 1rem; padding: 0.5rem 1rem; background: var(--gradient); color: white; border: none; border-radius: 8px; cursor: pointer;">
              Retry
            </button>
          </div>
        `;
      }
    }

    function renderEmployeeCheckboxes() {
      const container = document.getElementById('employeeCheckboxes');
      if (!container) return;
      
      if (!allEmployees || allEmployees.length === 0) {
        container.innerHTML = '<div style="text-align: center; padding: 2rem; color: var(--text-muted);">No employees found in the system</div>';
        return;
      }

      container.innerHTML = allEmployees.map(emp => `
        <div class="employee-checkbox-item">
          <input type="checkbox" 
                 id="emp_${emp.id}" 
                 value="${emp.id}" 
                 onchange="updateSelectedCount()"
                 ${selectedEmployees.has(emp.id) ? 'checked' : ''}>
          <label for="emp_${emp.id}" class="employee-checkbox-label">
            <span class="emp-name">${emp.name || 'Unknown Employee'}</span>
            <span class="emp-details">${emp.position || 'No position'} - ${emp.department || 'No department'}</span>
            <span class="emp-type">${emp.type || 'Unknown'}</span>
          </label>
        </div>
      `).join('');
    }

    function updateSelectedCount() {
      selectedEmployees.clear();
      document.querySelectorAll('#employeeCheckboxes input[type="checkbox"]:checked').forEach(cb => {
        selectedEmployees.add(cb.value);
      });
      
      document.getElementById('selectedCount').textContent = 
        `${selectedEmployees.size} employee${selectedEmployees.size !== 1 ? 's' : ''} selected`;
    }

    function selectAllEmployees() {
      document.querySelectorAll('#employeeCheckboxes input[type="checkbox"]').forEach(cb => {
        cb.checked = true;
      });
      updateSelectedCount();
    }

    function clearAllEmployees() {
      document.querySelectorAll('#employeeCheckboxes input[type="checkbox"]').forEach(cb => {
        cb.checked = false;
      });
      updateSelectedCount();
    }

    async function requestNotificationPermission() {
      if ('Notification' in window) {
        notificationPermission = await Notification.requestPermission();
        if (notificationPermission === 'granted') {
          showNotification('Notifications Enabled', 'You will now receive alerts for upcoming training sessions');
        } else if (notificationPermission === 'denied') {
          showNotification('Notifications Blocked', 'Please enable notifications in your browser settings');
        }
      }
    }

    async function checkUpcomingNotifications() {
      if (isAdminMode) return;

      try {
        const response = await fetch('?action=get_upcoming_notifications');
        const notifications = await response.json();
        
        upcomingNotifications = notifications;
        updateNotificationBell();
        renderNotificationDropdown();

        notifications.forEach(notification => {
          const sessionTime = new Date(notification.session_datetime);
          const now = new Date();
          const hoursUntil = (sessionTime - now) / (1000 * 60 * 60);

          if (hoursUntil <= 1 && hoursUntil > 0 && !notifiedSessions.has(notification.session_id)) {
            sendBrowserNotification(notification);
            notifiedSessions.add(notification.session_id);
          }
        });
      } catch (error) {
        console.error('Error fetching notifications:', error);
      }
    }

    function sendBrowserNotification(session) {
      if (notificationPermission !== 'granted') return;

      const sessionTime = new Date(session.session_datetime);
      const now = new Date();
      const minutesUntil = Math.floor((sessionTime - now) / (1000 * 60));
      
      const notification = new Notification('🎓 Upcoming Training Session', {
        body: `"${session.title}" starts in ${minutesUntil} minutes!\nClick to join the session.`,
        icon: 'data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512"><path fill="%2300d9ff" d="M0 128C0 92.7 28.7 64 64 64H448c35.3 0 64 28.7 64 64V384c0 35.3-28.7 64-64 64H64c-35.3 0-64-28.7-64-64V128zM256 320a64 64 0 1 0 0-128 64 64 0 1 0 0 128z"/></svg>',
        tag: `session-${session.session_id}`,
        requireInteraction: true,
        data: {
          url: session.session_link,
          sessionId: session.session_id
        }
      });

      notification.onclick = function(event) {
        event.preventDefault();
        window.open(session.session_link, '_blank');
        notification.close();
      };
    }

    function updateNotificationBell() {
      const bell = document.getElementById('notificationBell');
      const badge = document.getElementById('notificationCount');
      
      if (upcomingNotifications.length > 0) {
        badge.textContent = upcomingNotifications.length;
        badge.style.display = 'flex';
        bell.classList.add('has-notifications');
      } else {
        badge.style.display = 'none';
        bell.classList.remove('has-notifications');
      }
    }

    function toggleNotificationDropdown() {
      const dropdown = document.getElementById('notificationDropdown');
      dropdown.classList.toggle('show');
      
      if (dropdown.classList.contains('show')) {
        setTimeout(() => {
          document.addEventListener('click', closeDropdownOutside);
        }, 100);
      }
    }

    function closeDropdownOutside(event) {
      const dropdown = document.getElementById('notificationDropdown');
      const bell = document.getElementById('notificationBell');
      
      if (!dropdown.contains(event.target) && !bell.contains(event.target)) {
        dropdown.classList.remove('show');
        document.removeEventListener('click', closeDropdownOutside);
      }
    }

    function getTimeUntil(sessionDatetime) {
      const sessionTime = new Date(sessionDatetime);
      const now = new Date();
      const diffMs = sessionTime - now;
      const diffHours = Math.floor(diffMs / (1000 * 60 * 60));
      const diffMinutes = Math.floor((diffMs % (1000 * 60 * 60)) / (1000 * 60));
      
      if (diffHours < 1) {
        return { text: `${diffMinutes} minutes`, urgent: true };
      } else if (diffHours < 3) {
        return { text: `${diffHours} hours ${diffMinutes} minutes`, urgent: true };
      } else {
        return { text: `${diffHours} hours`, urgent: false };
      }
    }

    function renderNotificationDropdown() {
      const list = document.getElementById('notificationList');
      
      if (upcomingNotifications.length === 0) {
        list.innerHTML = `
          <div class="notification-empty">
            <i class="fas fa-calendar-check"></i>
            <p>No upcoming sessions in the next 24 hours</p>
            ${notificationPermission !== 'granted' ? `
              <button class="enable-notifications-btn" onclick="requestNotificationPermission()">
                <i class="fas fa-bell"></i>
                Enable Browser Notifications
              </button>
            ` : ''}
          </div>
        `;
        return;
      }

      list.innerHTML = upcomingNotifications.map(notif => {
        const timeInfo = getTimeUntil(notif.session_datetime);
        const urgencyClass = timeInfo.urgent ? 'urgent' : 'soon';
        const sessionDate = new Date(notif.session_datetime);
        
        return `
          <div class="notification-item ${urgencyClass}">
            <div class="notification-item-title">
              <i class="fas fa-video"></i>
              ${notif.title}
            </div>
            <div class="notification-item-time">
              <i class="fas fa-clock"></i>
              Starts in ${timeInfo.text}
            </div>
            <div class="notification-item-time">
              <i class="fas fa-calendar"></i>
              ${sessionDate.toLocaleString()}
            </div>
            <div class="notification-item-description">
              ${notif.description}
            </div>
            <div class="notification-item-actions">
              <button class="join-btn" onclick="window.open('${notif.session_link}', '_blank')">
                <i class="fas fa-external-link-alt"></i> Join Session
              </button>
            </div>
          </div>
        `;
      }).join('');
    }

    function showNotification(title, body) {
      const panel = document.getElementById('notificationPanel');
      const notification = document.createElement('div');
      notification.className = 'notification';
      notification.innerHTML = `
        <button class="notification-close" onclick="closeNotification(this)">
          <i class="fas fa-times"></i>
        </button>
        <div style="font-weight: 600; margin-bottom: 0.5rem;">${title}</div>
        <div style="font-size: 0.9rem;">${body}</div>
      `;
      panel.appendChild(notification);

      setTimeout(() => {
        if (notification.parentNode) {
          closeNotification(notification.querySelector('.notification-close'));
        }
      }, 5000);
    }

    function closeNotification(button) {
      const notification = button.parentElement;
      notification.style.animation = 'slideIn 0.3s ease-out reverse';
      setTimeout(() => {
        if (notification.parentNode) {
          notification.remove();
        }
      }, 300);
    }

    async function openCompleteModal(sessionId, courseName) {
      if (!isAdminMode) {
        showNotification('Access Denied', 'Only administrators can mark sessions as complete');
        return;
      }

      currentCompletionSession = { sessionId, courseName };

      try {
        const response = await fetch(`?action=get_session_employees&session_id=${sessionId}`);
        const employees = await response.json();

        const employeeList = document.getElementById('employeeListForCompletion');
        employeeList.innerHTML = '';

        if (employees.length === 0) {
          employeeList.innerHTML = '<p style="text-align: center; color: var(--text-muted); padding: 1rem;">No employees assigned to this session.</p>';
        } else {
          employees.forEach(emp => {
            const item = document.createElement('div');
            item.className = `employee-item ${emp.status === 'Completed' ? 'completed' : ''}`;
            
            let progressText = `<span class="progress-badge"><i class="fas fa-chart-line"></i> ${emp.progress_percentage}%</span>`;

            item.innerHTML = `
              <div>
                <strong style="color: var(--text-primary);">${emp.employee_id}</strong>
                <div style="font-size: 0.85rem; color: var(--text-secondary); margin-top: 0.25rem;">
                  Status: <span class="session-status ${emp.status === 'Completed' ? 'status-completed' : 'status-not-started'}">${emp.status}</span>
                </div>
                <div style="font-size: 0.85rem; margin-top: 0.25rem;">
                  ${progressText}
                </div>
              </div>
              <button class="complete" onclick="markEmployeeComplete('${emp.employee_id}', '${courseName}', ${sessionId})" 
                      ${emp.status === 'Completed' ? 'disabled' : ''} 
                      style="padding: 0.5rem 1rem;">
                <i class="fas fa-check-circle"></i> ${emp.status === 'Completed' ? 'Completed' : 'Complete'}
              </button>
            `;
            employeeList.appendChild(item);
          });
        }

        document.getElementById('completeModal').style.display = 'block';
      } catch (error) {
        console.error('Error fetching employees:', error);
        showNotification('Error', 'Failed to load employees');
      }
    }

    function closeCompleteModal() {
      document.getElementById('completeModal').style.display = 'none';
      currentCompletionSession = null;
    }

    async function markEmployeeComplete(employeeId, courseName, sessionId) {
      if (!confirm(`Mark training as complete for employee ${employeeId}?\n\nThis will set their progress to 100% and update their skills.`)) {
        return;
      }

      try {
        const response = await fetch('?action=mark_complete', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            session_id: sessionId,
            course_name: courseName,
            employee_id: employeeId
          })
        });

        const result = await response.json();
        
        if (result.status === 'success') {
          showNotification('Training Completed!', `Employee ${employeeId} has completed "${courseName}" with 100% progress`);
          closeCompleteModal();
          fetchSessions();
        } else {
          showNotification('Error', result.message);
        }
      } catch (error) {
        console.error('Error marking complete:', error);
        showNotification('Network Error', 'Failed to mark training as complete');
      }
    }

    async function addSession(title, description, datetime, link, employeeIds = []) {
      if (isSubmitting) {
        showNotification('Please Wait', 'Your previous request is being processed');
        return;
      }

      isSubmitting = true;
      
      const submitBtn = document.getElementById('submitSessionBtn');
      const originalText = submitBtn.innerHTML;
      
      submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Adding Session...';
      submitBtn.disabled = true;

      try {
        const response = await fetch('?action=add', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            title,
            description,
            date: datetime,
            link,
            employee_ids: employeeIds
          })
        });

        const result = await response.json();
        
        if (result.status === 'success') {
          const assignmentMsg = isAdminMode && employeeIds.length > 0 ? 
            ` assigned to ${employeeIds.length} employee${employeeIds.length !== 1 ? 's' : ''}` : 
            ' created and assigned to you';
          showNotification('Session Added Successfully', `"${title}"${assignmentMsg}`);
          fetchSessions();
          
          document.getElementById('sessionForm').reset();
          if (isAdminMode) {
            clearAllEmployees();
          }
          
          if (!isAdminMode) {
            checkUpcomingNotifications();
          }
        } else {
          showNotification('Error Adding Session', result.message);
        }
      } catch (error) {
        console.error('Error adding session:', error);
        showNotification('Network Error', 'Failed to add session');
      } finally {
        submitBtn.innerHTML = originalText;
        submitBtn.disabled = false;
        isSubmitting = false;
      }
    }

    async function deleteSession(id) {
      if (!isAdminMode) {
        showNotification('Access Denied', 'Only administrators can delete sessions');
        return;
      }

      if (!confirm('Are you sure you want to delete this training session?')) {
        return;
      }

      try {
        const response = await fetch(`?action=delete&id=${id}`);
        const result = await response.json();
        
        if (result.status === 'success') {
          fetchSessions();
          showNotification('Session Deleted', 'Training session has been removed');
        } else {
          showNotification('Error', result.message);
        }
      } catch (error) {
        console.error('Error deleting session:', error);
        showNotification('Network Error', 'Failed to delete session');
      }
    }

    function initializeForm() {
      if (formInitialized) return;
      
      const form = document.getElementById('sessionForm');
      if (!form) return;
      
      form.addEventListener('submit', function(e) {
        e.preventDefault();
        
        if (isSubmitting) {
          showNotification('Please Wait', 'Your previous request is still being processed');
          return;
        }
        
        const title = document.getElementById('sessionTitle').value;
        const description = document.getElementById('sessionDescription').value;
        const datetime = document.getElementById('sessionDate').value;
        const link = document.getElementById('sessionLink').value;
        let employeeIds = [];
        
        if (isAdminMode) {
          employeeIds = Array.from(selectedEmployees);
          if (employeeIds.length === 0) {
            if (!confirm('No employees selected. Do you want to create this session without assigning it to anyone?')) {
              return;
            }
          }
        }
        
        addSession(title, description, datetime, link, employeeIds);
      });
      
      formInitialized = true;
    }

    async function fetchSessions() {
      try {
        const response = await fetch('?action=fetch');
        const result = await response.json();
        
        if (Array.isArray(result)) {
          virtualSessions = result;
          renderSessions();
        } else if (result.status === 'error') {
          showNotification('Error', result.message);
        }
      } catch (error) {
        console.error('Error fetching sessions:', error);
        showNotification('Error', 'Failed to fetch sessions');
      }
    }

    function renderSessions() {
      const tbody = document.getElementById('sessionsTable');
      tbody.innerHTML = '';

      if (virtualSessions.length === 0) {
        const message = isAdminMode ? 
          'No virtual training sessions found. Add your first session above!' :
          'No training sessions assigned to you yet.';
        tbody.innerHTML = `<tr><td colspan="${isAdminMode ? '9' : '8'}" style="text-align: center; padding: 2rem; color: var(--text-muted); font-style: italic;">${message}</td></tr>`;
        return;
      }

      virtualSessions.forEach(session => {
        const date = new Date(session.session_datetime);
        
        let sessionStatus = session.status || 'Upcoming';
        let statusClass = sessionStatus === 'Completed' ? 'status-completed' : 'status-upcoming';
        
        const row = document.createElement('tr');

        if (isAdminMode) {
          const assignedEmployees = session.assigned_employees ? 
            `<td>${session.assigned_employees}</td>` : 
            '<td><em style="color: var(--text-muted);">None</em></td>';

          row.innerHTML = `
            <td>${session.session_id}</td>
            <td><strong>${session.title}</strong></td>
            <td>${session.description}</td>
            <td>${date.toLocaleString()}</td>
            <td><span class="session-status ${statusClass}">${sessionStatus}</span></td>
            <td style="display: none;"></td>
            <td><a href="${session.session_link}" target="_blank"><i class="fas fa-external-link-alt"></i> Join Session</a></td>
            ${assignedEmployees}
            <td class="actions">
              <button class="complete" onclick="openCompleteModal(${session.session_id}, '${session.title}')">
                <i class="fas fa-check-circle"></i> Mark Complete
              </button>
              <button class="delete" onclick="deleteSession(${session.session_id})">
                <i class="fas fa-trash"></i> Delete
              </button>
            </td>
          `;
        } else {
          let myStatus = session.my_status || 'Not Started';
          let myProgress = session.progress_percentage || 0;
          let statusClass2 = myStatus === 'Completed' ? 'status-completed' : 'status-not-started';
          
          let progressDisplay = `<span class="progress-badge"><i class="fas fa-chart-line"></i> ${myProgress}%</span>`;

          row.innerHTML = `
            <td>${session.session_id}</td>
            <td><strong>${session.title}</strong></td>
            <td>${session.description}</td>
            <td>${date.toLocaleString()}</td>
            <td><span class="session-status ${statusClass2}">${myStatus}</span></td>
            <td class="employee-column">${progressDisplay}</td>
            <td><a href="${session.session_link}" target="_blank"><i class="fas fa-external-link-alt"></i> Join Session</a></td>
            <td><span style="color: var(--text-muted); font-size: 0.85rem;">View Only</span></td>
          `;
        }

        tbody.appendChild(row);
      });
    }

    document.addEventListener('DOMContentLoaded', function() {
      if (isAdminMode) {
        initializeForm();
        loadEmployees();
      }
      
      fetchSessions();
      
      if ('Notification' in window && Notification.permission === 'default') {
        setTimeout(() => {
          if (confirm('Enable desktop notifications for upcoming training sessions?')) {
            requestNotificationPermission();
          }
        }, 2000);
      } else if ('Notification' in window && Notification.permission === 'granted') {
        notificationPermission = 'granted';
      }

      if (!isAdminMode) {
        checkUpcomingNotifications();
        setInterval(checkUpcomingNotifications, 5 * 60 * 1000);
      }

      setInterval(fetchSessions, 60000);

      setTimeout(() => {
        showNotification(
          'Welcome to Virtual Training',
          `Logged in as Employee ${currentEmployeeId}. ${isAdminMode ? 'Admin mode active - you can create and manage training sessions.' : 'View your assigned trainings and track your progress!'}`
        );
      }, 1000);
    });
  </script>
</body>
</html>