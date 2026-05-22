<?php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die(json_encode(['success' => false, 'message' => 'Database connection failed']));
}

if (isset($_GET['notification_id'])) {
    $notification_id = $_GET['notification_id'];
    
    $stmt = $connection->prepare("UPDATE compliance_notifications SET status = 'read' WHERE notification_id = ?");
    $stmt->bind_param("s", $notification_id);
    
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Notification marked as read']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to mark as read']);
    }
    
    $stmt->close();
} else {
    echo json_encode(['success' => false, 'message' => 'No notification ID provided']);
}

$connection->close();
?>