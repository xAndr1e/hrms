<?php
include 'db.php';

function checkExpiringContracts($connection) {
    // Get contracts expiring in 7 days
    $sql = "SELECT d.*, e.first_name, e.last_name, e.email 
            FROM em_document_management d 
            JOIN em_employee e ON d.employee_id = e.employee_id 
            WHERE d.contract_end_date = DATE_ADD(CURDATE(), INTERVAL 7 DAY) 
            AND d.contract_status != 'expired'";
    
    $result = $connection->query($sql);
    
    while ($row = $result->fetch_assoc()) {
        // Send notification to HR
        sendContractNotification($connection, $row, 'hr');
        // Send notification to employee
        sendContractNotification($connection, $row, 'employee');
    }
}

function sendContractNotification($connection, $contract, $recipient_type) {
    $notification_id = 'NOTIF_' . uniqid();
    $sender_id = 'SYSTEM';
    
    if ($recipient_type === 'hr') {
        $recipient_id = 'HR_DEPT'; // Or specific HR employee ID
        $subject = "Contract Expiration Alert: {$contract['first_name']} {$contract['last_name']}";
        $message = "The contract for {$contract['first_name']} {$contract['last_name']} (ID: {$contract['employee_id']}) will expire on {$contract['contract_end_date']}. Please take necessary action.";
    } else {
        $recipient_id = $contract['employee_id'];
        $subject = "Your Contract Expiration Notice";
        $message = "Dear {$contract['first_name']}, your employment contract will expire on {$contract['contract_end_date']}. Please contact HR for renewal.";
    }
    
    $stmt = $connection->prepare("INSERT INTO notifications (notification_id, sender_id, recipient_id, subject, message, type, status) VALUES (?, ?, ?, ?, ?, 'urgent', 'unread')");
    $stmt->bind_param("sssss", $notification_id, $sender_id, $recipient_id, $subject, $message);
    $stmt->execute();
    $stmt->close();
}

// Run this function daily via cron job
checkExpiringContracts($connection);
?>