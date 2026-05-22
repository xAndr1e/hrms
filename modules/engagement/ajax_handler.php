<?php
session_start();
include 'db.php';

// Verify admin access
if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$response = ['success' => false, 'message' => 'Unknown action'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Handle reward deletion
    if ($action === 'delete_reward') {
        $reward_id = (int)($_POST['reward_id'] ?? 0);

        if ($reward_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid reward ID']);
            exit;
        }

        try {
            // Check if reward exists
            $check_stmt = $pdo->prepare("SELECT reward_id FROM ee_rewards WHERE reward_id = ?");
            $check_stmt->execute([$reward_id]);

            if (!$check_stmt->fetch()) {
                echo json_encode(['success' => false, 'message' => 'Reward not found']);
                exit;
            }

            // Delete the reward
            $delete_stmt = $pdo->prepare("DELETE FROM ee_rewards WHERE reward_id = ?");
            $result = $delete_stmt->execute([$reward_id]);

            if ($result) {
                echo json_encode(['success' => true, 'message' => 'Reward deleted successfully']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to delete reward']);
            }
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit;
    }

    // Handle reward status toggle
    if ($action === 'toggle_reward_status') {
        $reward_id = (int)($_POST['reward_id'] ?? 0);

        if ($reward_id <= 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid reward ID']);
            exit;
        }

        try {
            // Get current status
            $stmt = $pdo->prepare("SELECT status FROM ee_rewards WHERE reward_id = ?");
            $stmt->execute([$reward_id]);
            $current = $stmt->fetchColumn();

            if (!$current) {
                echo json_encode(['success' => false, 'message' => 'Reward not found']);
                exit;
            }

            $new_status = ($current === 'active') ? 'inactive' : 'active';

            // Update status
            $update_stmt = $pdo->prepare("UPDATE ee_rewards SET status = ? WHERE reward_id = ?");
            $result = $update_stmt->execute([$new_status, $reward_id]);

            if ($result) {
                echo json_encode(['success' => true, 'message' => 'Status updated', 'new_status' => $new_status]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update status']);
            }
        } catch (Exception $e) {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
        exit;
    }
}

header('Content-Type: application/json');
echo json_encode($response);
?>