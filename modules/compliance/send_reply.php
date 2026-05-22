<?php
// send_reply.php - SIMPLE AND RELIABLE VERSION
session_start();

// Database configuration
$servername = "localhost";
$username   = "root";
$password   = "";
$database   = "demo";

// Create connection
$conn = new mysqli($servername, $username, $password, $database);

// Check connection
if ($conn->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Database connection failed: ' . $conn->connect_error]));
}

// Set charset
$conn->set_charset("utf8mb4");

// Get POST data
$original_notification_id = $_POST['original_notification_id'] ?? '';
$recipient_id = $_POST['recipient_id'] ?? '';
$subject = $_POST['subject'] ?? '';
$message = $_POST['message'] ?? '';
$type = $_POST['type'] ?? 'info';
$priority = $_POST['priority'] ?? 'medium';

// Log received data for debugging
error_log("send_reply.php received: original_notification_id=$original_notification_id, recipient_id=$recipient_id");

// Validate required fields
if (empty($original_notification_id) || empty($recipient_id) || empty($subject) || empty($message)) {
    $response = [
        'success' => false, 
        'message' => 'Missing required fields',
        'received_data' => [
            'original_notification_id' => $original_notification_id,
            'recipient_id' => $recipient_id,
            'subject' => $subject,
            'message' => $message
        ]
    ];
    header('Content-Type: application/json');
    echo json_encode($response);
    exit;
}

try {
    // Start transaction
    $conn->begin_transaction();

    // Generate unique notification ID
    $notification_id = 'REPLY_' . uniqid();

    // Fixed sender info
    $sender_id = 'COMPLIANCE_DEPT';
    $sender_name = 'Compliance Department';

    // Get original notification to find target employee
    $original_stmt = $conn->prepare("
        SELECT target_employee_id, target_employee_name, related_law_id 
        FROM compliance_notifications 
        WHERE notification_id = ?
    ");
    $original_stmt->bind_param("s", $original_notification_id);
    $original_stmt->execute();
    $original_result = $original_stmt->get_result();
    $original_notification = $original_result->fetch_assoc();
    $original_stmt->close();

    if (!$original_notification) {
        throw new Exception("Original notification not found");
    }

    $target_employee_id = $original_notification['target_employee_id'] ?? null;
    $target_employee_name = $original_notification['target_employee_name'] ?? null;
    $related_law_id = $original_notification['related_law_id'] ?? null;

    // Insert the reply notification
    $stmt = $conn->prepare("
        INSERT INTO compliance_notifications 
        (notification_id, sender_id, sender_name, target_employee_id, target_employee_name,
         subject, message, type, status, priority, related_law_id, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'unread', ?, ?, NOW())
    ");

    $stmt->bind_param(
        "sssissssss",
        $notification_id,
        $sender_id,
        $sender_name,
        $target_employee_id,
        $target_employee_name,
        $subject,
        $message,
        $type,
        $priority,
        $related_law_id
    );

    if ($stmt->execute()) {
        // Also insert into general notifications table if exists
        $check_table = $conn->query("SHOW TABLES LIKE 'notifications'");
        if ($check_table->num_rows > 0) {
            $regular_notification_id = 'NOTIF_' . uniqid();
            $regular_stmt = $conn->prepare("
                INSERT INTO notifications 
                (notification_id, sender_id, recipient_id, subject, message, type, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 'unread', NOW())
            ");
            
            $regular_stmt->bind_param(
                "ssssss",
                $regular_notification_id,
                $sender_id,
                $recipient_id,
                $subject,
                $message,
                $type
            );
            $regular_stmt->execute();
            $regular_stmt->close();
        }

        // Mark original as replied
        $update_stmt = $conn->prepare("
            UPDATE compliance_notifications 
            SET status = 'replied' 
            WHERE notification_id = ?
        ");
        $update_stmt->bind_param("s", $original_notification_id);
        $update_stmt->execute();
        $update_stmt->close();

        // Commit transaction
        $conn->commit();

        // SUCCESS RESPONSE
        $response = [
            'success' => true,
            'message' => 'Reply sent successfully',
            'notification_id' => $notification_id,
            'redirect' => 'laborlawcompliance.php'
        ];

        header('Content-Type: application/json');
        echo json_encode($response);

    } else {
        $conn->rollback();
        throw new Exception("Failed to insert notification: " . $stmt->error);
    }

    $stmt->close();

} catch (Exception $e) {
    $conn->rollback();
    
    $response = [
        'success' => false, 
        'message' => 'Error: ' . $e->getMessage()
    ];
    
    header('Content-Type: application/json');
    echo json_encode($response);
}

$conn->close();
?>