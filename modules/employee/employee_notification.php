<?php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Function to check for new employees and send notifications
function checkNewEmployees($connection) {
    // Get the last check time from a settings table or file
    $lastCheckFile = 'last_employee_check.txt';
    $lastCheckTime = file_exists($lastCheckFile) ? (int)file_get_contents($lastCheckFile) : strtotime('-1 day');
    
    // Query for new employees added since last check using date_hired instead of created_at
    $query = "SELECT * FROM em_employee 
              WHERE UNIX_TIMESTAMP(date_hired) > ? 
              AND status != 'Archived' 
              ORDER BY date_hired DESC";
    
    $stmt = $connection->prepare($query);
    $stmt->bind_param("i", $lastCheckTime);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $newEmployees = [];
    while ($row = $result->fetch_assoc()) {
        $newEmployees[] = $row;
    }
    
    $stmt->close();
    
    // If there are new employees, send notification
    if (!empty($newEmployees)) {
        sendNewEmployeeNotification($connection, $newEmployees);
    }
    
    // Update last check time
    file_put_contents($lastCheckFile, time());
    
    return $newEmployees;
}

// Function to send notification about new employees
function sendNewEmployeeNotification($connection, $newEmployees) {
    $sender_id = "SYSTEM";
    $sender_name = "Employee Management System";
    
    $count = count($newEmployees);
    $subject = "New Employee" . ($count > 1 ? "s Added" : " Added");
    
    $message = "The following new employee" . ($count > 1 ? "s have" : " has") . " been added to the system:\n\n";
    
    foreach ($newEmployees as $employee) {
        $message .= "• " . $employee['first_name'] . " " . $employee['last_name'] . 
                   " (" . $employee['employee_id'] . ")\n";
        $message .= "  Position: " . $employee['position'] . "\n";
        $message .= "  Department: " . $employee['department'] . "\n";
        $message .= "  Date Hired: " . date('M j, Y g:i A', strtotime($employee['date_hired'])) . "\n\n";
    }
    
    $message .= "Total new employees: " . $count . "\n";
    $message .= "Please review and complete any necessary onboarding procedures.";
    
    // Send to HR department (you can modify the recipient as needed)
    $notification_id = 'NEW_EMP_' . uniqid();
    
    $stmt = $connection->prepare("
        INSERT INTO compliance_notifications 
        (notification_id, sender_id, sender_name, subject, message, type, status, priority, created_at)
        VALUES (?, ?, ?, ?, ?, 'new_employee', 'unread', 'high', NOW())
    ");
    
    $stmt->bind_param(
        "sssss",
        $notification_id,
        $sender_id,
        $sender_name,
        $subject,
        $message
    );
    
    if ($stmt->execute()) {
        error_log("New employee notification sent for " . $count . " employee(s)");
    } else {
        error_log("Failed to send new employee notification: " . $stmt->error);
    }
    
    $stmt->close();
}

// Function to get new employee statistics for dashboard - FIXED VERSION
function getNewEmployeeStats($connection, $days = 7) {
    // Use date_hired instead of created_at
    $query = "SELECT 
                COUNT(*) as total_new,
                DATE(date_hired) as join_date,
                department
              FROM em_employee 
              WHERE date_hired >= DATE_SUB(CURDATE(), INTERVAL ? DAY)
              AND status != 'Archived'
              GROUP BY DATE(date_hired), department
              ORDER BY join_date DESC";
    
    $stmt = $connection->prepare($query);
    $stmt->bind_param("i", $days);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $stats = [];
    while ($row = $result->fetch_assoc()) {
        $stats[] = $row;
    }
    
    $stmt->close();
    return $stats;
}

// Function to get today's new employees count - FIXED VERSION
function getTodayNewEmployeesCount($connection) {
    $query = "SELECT COUNT(*) as today_count 
              FROM em_employee 
              WHERE DATE(date_hired) = CURDATE() 
              AND status != 'Archived'";
    
    $result = $connection->query($query);
    $row = $result->fetch_assoc();
    
    return $row['today_count'] ?? 0;
}

// Function to get recent new employees (last 30 days)
function getRecentNewEmployees($connection, $limit = 10) {
    $query = "SELECT employee_id, first_name, last_name, position, department, date_hired
              FROM em_employee 
              WHERE date_hired >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
              AND status != 'Archived'
              ORDER BY date_hired DESC 
              LIMIT ?";
    
    $stmt = $connection->prepare($query);
    $stmt->bind_param("i", $limit);
    $stmt->execute();
    $result = $stmt->get_result();
    
    $employees = [];
    while ($row = $result->fetch_assoc()) {
        $employees[] = $row;
    }
    
    $stmt->close();
    return $employees;
}

// Check for new employees when this file is accessed directly
if (basename(__FILE__) == basename($_SERVER['PHP_SELF'])) {
    $newEmployees = checkNewEmployees($connection);
    
    if (!empty($newEmployees)) {
        echo json_encode([
            'success' => true,
            'message' => 'Found ' . count($newEmployees) . ' new employee(s)',
            'count' => count($newEmployees),
            'employees' => $newEmployees
        ]);
    } else {
        echo json_encode([
            'success' => true,
            'message' => 'No new employees found',
            'count' => 0,
            'employees' => []
        ]);
    }
}

// Don't close connection here as it might be included in other files
?>