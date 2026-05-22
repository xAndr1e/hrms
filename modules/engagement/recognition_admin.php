<?php
session_start();
include 'db.php';

if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'admin') {
    header("Location: login.php");
    exit;
}

$username = $_SESSION['username'] ?? "Administrator";
$user_id = $_SESSION['user_id'] ?? "N/A";
$admin_id = $_SESSION['employee_id'] ?? null;
$employee_id = $admin_id ?? "N/A";

// Get notifications from database
$notifications = $pdo->query("
    SELECT 
        notification_id,
        type,
        title,
        message,
        related_id,
        is_read,
        created_at
    FROM ee_notifications 
    ORDER BY created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

$unread_notifications_count = $pdo->query("SELECT COUNT(*) FROM ee_notifications WHERE is_read = 0")->fetchColumn();

// Handle mark as read action
if (isset($_POST['mark_notification_read']) && isset($_POST['notification_id'])) {
    $notification_id = $_POST['notification_id'];
    $stmt = $pdo->prepare("UPDATE ee_notifications SET is_read = 1 WHERE notification_id = ?");
    $stmt->execute([$notification_id]);
    header("Location: ".$_SERVER['PHP_SELF']);
    exit;
}

// Handle mark all as read
if (isset($_POST['mark_all_read'])) {
    $stmt = $pdo->prepare("UPDATE ee_notifications SET is_read = 1 WHERE is_read = 0");
    $stmt->execute();
    header("Location: ".$_SERVER['PHP_SELF']);
    exit;
}

// Fetch admin name
if ($admin_id) {
    $stmt = $pdo->prepare("SELECT CONCAT(first_name, ' ', last_name) AS full_name FROM em_employee WHERE employee_id = ?");
    $stmt->execute([$admin_id]);
    $admin_name = $stmt->fetchColumn();
}

// Handle various admin actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // 🟢 ADD NEW REWARD
    if ($action === 'add_reward') {
        $reward = trim($_POST['reward_name']);
        $points_required = (int)$_POST['points_required'];
        $description = $_POST['description'] ?? '';

        $stmt = $pdo->prepare("
            INSERT INTO ee_rewards (reward_name, points_required, description)
            VALUES (?, ?, ?)
        ");
        
        try {
            $result = $stmt->execute([$reward, $points_required, $description]);
            if ($result) {
                $_SESSION['success_message'] = "✅ Reward added successfully!";
                
                // Create notification for new reward
                $notification_stmt = $pdo->prepare("
                    INSERT INTO ee_notifications (type, title, message) 
                    VALUES ('reward', 'New Reward Added', ?)
                ");
                $notification_stmt->execute(["New reward created: {$reward} ({$points_required} points)"]);
            } else {
                $_SESSION['error_message'] = "❌ Failed to add reward";
            }
        } catch (Exception $e) {
            $_SESSION['error_message'] = "❌ Error adding reward: " . $e->getMessage();
        }
        
        // Redirect to prevent form resubmission
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    // 🟢 ASSIGN REWARD
    if ($action === 'assign_reward') {
        $employee_id = $_POST['employee_id'];
        $reward_id = (int)$_POST['reward_id'];

        // Check if employee has enough points for this reward and is not archived
        $points_check = $pdo->prepare("
            SELECT 
                ep.total_points,
                r.points_required,
                CONCAT(e.first_name, ' ', e.last_name) AS employee_name,
                r.reward_name,
                e.status
            FROM ee_employee_points ep
            JOIN em_employee e ON ep.employee_id = e.employee_id
            JOIN ee_rewards r ON r.reward_id = ?
            WHERE ep.employee_id = ? AND e.status != 'archived'
        ");
        $points_check->execute([$reward_id, $employee_id]);
        $points_data = $points_check->fetch(PDO::FETCH_ASSOC);

        if ($points_data) {
            if ($points_data['total_points'] >= $points_data['points_required']) {
                // Employee has enough points - proceed with assignment
                $stmt = $pdo->prepare("
                    INSERT INTO ee_employee_rewards 
                    (employee_id, reward_id, employee_name, reward_name, assigned_by, assigned_date, status)
                    VALUES (?, ?, ?, ?, ?, NOW(), 'pending')
                ");
                $stmt->execute([
                    $employee_id, 
                    $reward_id, 
                    $points_data['employee_name'], 
                    $points_data['reward_name'], 
                    $admin_name
                ]);
                
                // Deduct points from employee
                $deduct_points = $pdo->prepare("
                    UPDATE ee_employee_points 
                    SET total_points = total_points - ? 
                    WHERE employee_id = ?
                ");
                $deduct_points->execute([$points_data['points_required'], $employee_id]);
                
                $_SESSION['success_message'] = "✅ Reward assigned successfully! " . $points_data['points_required'] . " points deducted from " . $points_data['employee_name'];
                
                // Create notification for reward assignment
                $notification_stmt = $pdo->prepare("
                    INSERT INTO ee_notifications (type, title, message, related_id) 
                    VALUES ('reward', 'Reward Assigned', ?, ?)
                ");
                $notification_stmt->execute([
                    "Reward assigned: {$points_data['reward_name']} to {$points_data['employee_name']}",
                    $reward_id
                ]);
            } else {
                $_SESSION['error_message'] = "❌ Cannot assign reward: " . $points_data['employee_name'] . " has only " . $points_data['total_points'] . " points, but this reward requires " . $points_data['points_required'] . " points.";
            }
        } else {
            $_SESSION['error_message'] = "❌ Error: Employee not found in points system, reward not found, or employee is archived.";
        }
        
        // Redirect to prevent form resubmission
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    // 🟢 MODERATE NOMINATION
    if ($action === 'moderate_nomination') {
        $nomination_id = (int)$_POST['nomination_id'];
        $status = $_POST['status'];

        $stmt = $pdo->prepare("
            UPDATE ee_recognition_nominations
            SET status = ?, reviewed_by = ?, reviewed_at = NOW()
            WHERE id = ?
        ");
        $stmt->execute([$status, $admin_name, $nomination_id]);

        if ($status === 'approved') {
            $nom_stmt = $pdo->prepare("
                SELECT nominee_id, nominee_name, points_awarded 
                FROM ee_recognition_nominations 
                WHERE id = ?
            ");
            $nom_stmt->execute([$nomination_id]);
            $nomination = $nom_stmt->fetch(PDO::FETCH_ASSOC);

            if ($nomination) {
                // Check if nominee is not archived before awarding points
                $employee_check = $pdo->prepare("SELECT status FROM em_employee WHERE employee_id = ?");
                $employee_check->execute([$nomination['nominee_id']]);
                $employee_status = $employee_check->fetchColumn();
                
                if ($employee_status !== 'archive') {
                    $pdo->prepare("
                        INSERT INTO ee_employee_points (employee_id, employee_name, total_points, nominations_received)
                        VALUES (?, ?, ?, 1)
                        ON DUPLICATE KEY UPDATE 
                            total_points = total_points + VALUES(total_points),
                            nominations_received = nominations_received + 1
                    ")->execute([$nomination['nominee_id'], $nomination['nominee_name'], $nomination['points_awarded']]);
                    
                    // Create notification for approved nomination
                    $notification_stmt = $pdo->prepare("
                        INSERT INTO ee_notifications (type, title, message, related_id) 
                        VALUES ('nomination', 'Nomination Approved', ?, ?)
                    ");
                    $notification_stmt->execute([
                        "Nomination approved: {$nomination['nominee_name']} received {$nomination['points_awarded']} points",
                        $nomination_id
                    ]);
                }
            }
        } else {
            // Create notification for rejected nomination
            $nom_stmt = $pdo->prepare("SELECT nominee_name FROM ee_recognition_nominations WHERE id = ?");
            $nom_stmt->execute([$nomination_id]);
            $nomination = $nom_stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($nomination) {
                $notification_stmt = $pdo->prepare("
                    INSERT INTO ee_notifications (type, title, message, related_id) 
                    VALUES ('nomination', 'Nomination Rejected', ?, ?)
                ");
                $notification_stmt->execute([
                    "Nomination rejected for {$nomination['nominee_name']}",
                    $nomination_id
                ]);
            }
        }
        
        $_SESSION['success_message'] = "✅ Nomination " . $status . " successfully!";
        
        // Redirect to prevent form resubmission
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    // 🟢 TOGGLE REWARD STATUS
    if ($action === 'toggle_reward_status') {
        $reward_id = (int)$_POST['reward_id'];
        
        // Get current status
        $stmt = $pdo->prepare("SELECT status, reward_name FROM ee_rewards WHERE reward_id = ?");
        $stmt->execute([$reward_id]);
        $reward_data = $stmt->fetch(PDO::FETCH_ASSOC);
        $current_status = $reward_data['status'];
        
        // Toggle status
        $new_status = ($current_status === 'active') ? 'inactive' : 'active';
        
        $update_stmt = $pdo->prepare("UPDATE ee_rewards SET status = ? WHERE reward_id = ?");
        $result = $update_stmt->execute([$new_status, $reward_id]);
        
        if ($result) {
            $_SESSION['success_message'] = "✅ Reward status updated to " . $new_status . "!";
            
            // Create notification for reward status change
            $notification_stmt = $pdo->prepare("
                INSERT INTO ee_notifications (type, title, message, related_id) 
                VALUES ('reward', 'Reward Status Updated', ?, ?)
            ");
            $notification_stmt->execute([
                "Reward '{$reward_data['reward_name']}' status changed to {$new_status}",
                $reward_id
            ]);
        } else {
            $_SESSION['error_message'] = "❌ Failed to update reward status";
        }
        
        // Redirect to prevent form resubmission
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    // 🟢 DELETE REWARD
    if ($action === 'delete_reward') {
        $reward_id = (int)$_POST['reward_id'];
        
        // Get reward name before deletion
        $stmt = $pdo->prepare("SELECT reward_name FROM ee_rewards WHERE reward_id = ?");
        $stmt->execute([$reward_id]);
        $reward_name = $stmt->fetchColumn();
        
        // Check if reward is assigned to any employee
        $check_stmt = $pdo->prepare("SELECT COUNT(*) FROM ee_employee_rewards WHERE reward_id = ?");
        $check_stmt->execute([$reward_id]);
        $assigned_count = $check_stmt->fetchColumn();
        
        if ($assigned_count > 0) {
            $_SESSION['error_message'] = "❌ Cannot delete reward: It has been assigned to employees.";
        } else {
            $stmt = $pdo->prepare("DELETE FROM ee_rewards WHERE reward_id = ?");
            $result = $stmt->execute([$reward_id]);
            
            if ($result) {
                $_SESSION['success_message'] = "✅ Reward deleted successfully!";
                
                // Create notification for reward deletion
                $notification_stmt = $pdo->prepare("
                    INSERT INTO ee_notifications (type, title, message) 
                    VALUES ('reward', 'Reward Deleted', ?)
                ");
                $notification_stmt->execute(["Reward '{$reward_name}' has been deleted from the system"]);
            } else {
                $_SESSION['error_message'] = "❌ Failed to delete reward";
            }
        }
        
        // Redirect to prevent form resubmission
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }
}

// Check for session messages and clear them after displaying
$success_message = $_SESSION['success_message'] ?? '';
$error_message = $_SESSION['error_message'] ?? '';

// Clear the session messages
unset($_SESSION['success_message']);
unset($_SESSION['error_message']);

// Fetch data for display
try {
    // Get employees with their current points (excluding archived employees)
    $sql = "
        SELECT 
            e.employee_id AS id, 
            CONCAT(e.first_name, ' ', e.last_name) AS full_name,
            COALESCE(ep.total_points, 0) AS current_points
        FROM em_employee e
        LEFT JOIN ee_employee_points ep ON e.employee_id = ep.employee_id
        WHERE e.status != 'archived'
        ORDER BY full_name
    ";
    $stmt = $pdo->query($sql);
    $employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get pending nominations (excluding archived nominees)
    $pending_nominations = $pdo->query("
        SELECT rn.* 
        FROM ee_recognition_nominations rn
        JOIN em_employee e ON rn.nominee_id = e.employee_id
        WHERE rn.status = 'pending' AND e.status != 'archived'
        ORDER BY rn.created_at ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Get all rewards
    $rewards = $pdo->query("
        SELECT * FROM ee_rewards 
        ORDER BY points_required ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Get recognition trends (excluding archived employees)
    $trends = $pdo->query("
        SELECT 
            DATE(rn.created_at) as date,
            COUNT(*) as nominations,
            SUM(CASE WHEN rn.status = 'approved' THEN 1 ELSE 0 END) as approved
        FROM ee_recognition_nominations rn
        JOIN em_employee e ON rn.nominee_id = e.employee_id
        WHERE rn.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND e.status != 'archived'
        GROUP BY DATE(rn.created_at)
        ORDER BY date DESC
        LIMIT 30
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Get recent rewards assigned (excluding archived employees)
    $recent_rewards = $pdo->query("
        SELECT er.* 
        FROM ee_employee_rewards er
        JOIN em_employee e ON er.employee_id = e.employee_id
        WHERE e.status != 'archived'
        ORDER BY er.assigned_date DESC 
        LIMIT 10
    ")->fetchAll(PDO::FETCH_ASSOC);

    // Get top performers (excluding archived employees)
    $top_performers = $pdo->query("
        SELECT ep.* 
        FROM ee_employee_points ep
        JOIN em_employee e ON ep.employee_id = e.employee_id
        WHERE e.status != 'archived'
        ORDER BY ep.total_points DESC 
        LIMIT 5
    ")->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    error_log("Database error: " . $e->getMessage());
    $employees = $pending_nominations = $rewards = $trends = $recent_rewards = $top_performers = [];
}

function getNotificationIcon($type) {
    $icons = [
        'grievance' => 'exclamation-triangle',
        'nomination' => 'trophy',
        'survey' => 'poll',
        'post' => 'users',
        'announcement' => 'bullhorn',
        'broadcast' => 'broadcast-tower',
        'reward' => 'gift'
    ];
    return $icons[$type] ?? 'bell';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Recognition & Rewards Management</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="styles/recognition_admin.css" rel="stylesheet">
</head>
<body>
    
<aside class="sidebar">
    <div class="sidebar-header">
        <div class="user-avatar">
            <i class="fas fa-user-tie"></i>
        </div>
        <h1><?= htmlspecialchars($username) ?></h1>
        <div class="welcome-text">Administrator</div>
        <p class="welcome-text"><?= htmlspecialchars($employee_id) ?></p>
    </div>
    
    <h2>Admin Panel</h2>
    <ul>
        <li><a href="a.dashboard.php" class="menu-link"><i class="fa-solid fa-gauge-high"></i> Dashboard Overview</a></li>
        <li><a href="surveys_admin.php" class="menu-link"><i class="fa-solid fa-square-poll-vertical"></i> Survey Management</a></li>
        <li><a href="feedback.php" class="menu-link"><i class="fa-solid fa-chart-line"></i> Survey Analytics</a></li>
        <li><a href="recognition_admin.php" class="menu-link active"><i class="fa-solid fa-trophy"></i> Recognition & Rewards</a></li>
        <li><a href="grievances_admin.php" class="menu-link"><i class="fa-solid fa-scale-balanced"></i> Grievance Management</a></li>
        <li><a href="communication_admin.php" class="menu-link"><i class="fa-solid fa-bullhorn"></i> Communication Portal</a></li>
        <li><a href="social_admin.php" class="menu-link"><i class="fa-solid fa-handshake"></i> Social Collaboration</a></li>
        <li>
            <a href="#" class="menu-link notification-link" id="notification-sidebar-link">
                <i class="fa-solid fa-bell"></i> Notifications
                <span class="notification-badge <?= $unread_notifications_count == 0 ? 'read-none' : ($unread_notifications_count <= 2 ? 'read-low' : '') ?>" 
                      id="sidebar-notification-badge">
                    <?= $unread_notifications_count ?>
                </span>
            </a>
        </li>
        <li><a href="/hrms/index.php" class="menu-link"><i class="fa-solid fa-house"></i> Back to Home</a></li>
    </ul>
</aside>

    <div class="container">
        <!-- Display Success/Error Messages -->
        <?php if ($success_message): ?>
            <div class="notification success" id="session-notification">
                <?= htmlspecialchars($success_message) ?>
            </div>
        <?php endif; ?>
        
        <?php if ($error_message): ?>
            <div class="notification error" id="session-notification">
                <?= htmlspecialchars($error_message) ?>
            </div>
        <?php endif; ?>

        <div class="module-header">
            <h1 class="page-title">
                <i class="fa-solid fa-award"></i> Recognition & Rewards Admin
            </h1>
        </div>

        <!-- Quick Stats -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?= count($pending_nominations) ?></div>
                <div class="stat-label">Pending Nominations</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= count($rewards) ?></div>
                <div class="stat-label">Active Rewards</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= count($recent_rewards) ?></div>
                <div class="stat-label">Recent Assignments</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?= array_sum(array_column($trends, 'nominations')) ?></div>
                <div class="stat-label">Monthly Nominations</div>
            </div>
        </div>

        <div class="tabs">
            <button class="tab active" onclick="showTab('moderate')">Moderate Nominations</button>
            <button class="tab" onclick="showTab('trends')">Recognition Trends</button>
            <button class="tab" onclick="showTab('rewards')">Manage Rewards</button>
            <button class="tab" onclick="showTab('assign')">Assign Rewards</button>
        </div>

        <!-- Moderate Nominations Tab -->
        <div id="moderate" class="tab-content active">
            <div class="card">
                <h2>📋 Pending Nominations</h2>
                
                <?php if (empty($pending_nominations)): ?>
                    <p style="text-align: center; color: var(--text-muted); padding: 2rem;">
                        No pending nominations to review.
                    </p>
                <?php else: ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Nominee</th>
                                    <th>Nominator</th>
                                    <th>Reason</th>
                                    <th>Points</th>
                                    <th>Date</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pending_nominations as $nom): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($nom['nominee_name']) ?></td>
                                        <td><?= htmlspecialchars($nom['nominator_name']) ?></td>
                                        <td><?= htmlspecialchars(substr($nom['reason'], 0, 100)) ?>...</td>
                                        <td><span style="color: var(--accent);"><?= $nom['points_awarded'] ?></span></td>
                                        <td><?= date('M j, Y', strtotime($nom['created_at'])) ?></td>
                                        <td>
                                            <form method="POST" style="display: inline-block; margin: 0;">
                                                <input type="hidden" name="action" value="moderate_nomination">
                                                <input type="hidden" name="nomination_id" value="<?= $nom['id'] ?>">
                                                <button type="submit" name="status" value="approved" class="btn btn-success btn-small">Approve</button>
                                                <button type="submit" name="status" value="rejected" class="btn btn-danger btn-small">Reject</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Trends Tab -->
        <div id="trends" class="tab-content">
            <div class="card">
                <h2>📈 Recognition Trends (Last 30 Days)</h2>
                
                <div class="chart-container">
                    <p>📊 Chart visualization would be displayed here<br>
                    Total Nominations: <?= array_sum(array_column($trends, 'nominations')) ?><br>
                    Approved: <?= array_sum(array_column($trends, 'approved')) ?><br>
                    Approval Rate: <?= count($trends) > 0 ? round(array_sum(array_column($trends, 'approved')) / array_sum(array_column($trends, 'nominations')) * 100, 1) : 0 ?>%
                    </p>
                </div>
                
                <h3 style="color: var(--accent); margin-top: 2rem;">📊 Top Performers</h3>
                <div class="table-container">
                    <table>
                        <thead>
                            <tr>
                                <th>Employee</th>
                                <th>Total Points</th>
                                <th>Nominations</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($top_performers as $performer): ?>
                                <tr>
                                    <td><?= htmlspecialchars($performer['employee_name']) ?></td>
                                    <td><span class="points-display"><?= $performer['total_points'] ?> pts</span></td>
                                    <td><?= $performer['nominations_received'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Manage Rewards Tab -->
        <div id="rewards" class="tab-content">
            <div class="card">
                <h2>🎁 Add New Reward</h2>
                
                <form method="POST">
                    <input type="hidden" name="action" value="add_reward">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="reward_name">Reward Name</label>
                            <input type="text" name="reward_name" id="reward_name" placeholder="e.g., Gift Card, Extra Day Off" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="points_required">Points Required</label>
                            <input type="number" name="points_required" id="points_required" min="1" placeholder="100" required>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="description">Description (Optional)</label>
                        <textarea name="description" id="description" placeholder="Additional details about the reward..."></textarea>
                    </div>
                    
                    <button type="submit" class="btn">Add Reward</button>
                </form>
            </div>

            <div class="card">
                <h2>🎯 Available Rewards</h2>
                
                <?php if (empty($rewards)): ?>
                    <p style="text-align: center; color: var(--text-muted); padding: 2rem;">
                        No rewards available. Add some rewards above!
                    </p>
                <?php else: ?>
                    <?php foreach ($rewards as $reward): ?>
                        <div class="reward-item" id="reward-<?= $reward['reward_id'] ?>">
                            <div class="reward-info">
                                <h3><?= htmlspecialchars($reward['reward_name'] ?? 'Unknown Reward') ?></h3>
                                <?php if (!empty($reward['description'])): ?>
                                    <p class="reward-description"><?= htmlspecialchars($reward['description']) ?></p>
                                <?php endif; ?>
                                <div>
                                    <span class="reward-points"><?= $reward['points_required'] ?? 0 ?> points</span>
                                    <?php if (isset($reward['status'])): ?>
                                        <span class="reward-status <?= $reward['status'] === 'active' ? 'status-active' : 'status-inactive' ?>">
                                            <?= $reward['status'] === 'active' ? 'Active' : 'Inactive' ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="reward-actions">
                                <?php if (isset($reward['status'])): ?>
                                    <button class="toggle-status <?= $reward['status'] === 'active' ? 'active' : 'inactive' ?>" 
                                            onclick="toggleRewardStatus(<?= $reward['reward_id'] ?>, this)">
                                        <?= $reward['status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                    </button>
                                <?php endif; ?>
                                <button class="delete-reward" onclick="deleteReward(<?= $reward['reward_id'] ?>)">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Assign Rewards Tab -->
        <div id="assign" class="tab-content">
            <div class="card">
                <h2>🎖️ Assign Reward to Employee</h2>
                
                <div class="points-info">
                    <strong>💡 Points System Information:</strong><br>
                    • Employees earn points through approved nominations<br>
                    • Rewards require specific point amounts<br>
                    • Points are deducted when rewards are assigned<br>
                    • Only active employees with sufficient points can receive rewards<br>
                    • Archived employees are excluded from the system
                </div>
                
                <form method="POST" id="assignRewardForm">
                    <input type="hidden" name="action" value="assign_reward">
                    
                    <div class="form-row">
                        <div class="form-group">
                            <label for="employee_id">Select Employee</label>
                            <select name="employee_id" id="employee_id" required onchange="updateEmployeeInfo()">
                                <option value="">-- Choose Employee --</option>
                                <?php foreach ($employees as $emp): ?>
                                    <option value="<?= htmlspecialchars($emp['id']) ?>" data-points="<?= $emp['current_points'] ?>">
                                        <?= htmlspecialchars($emp['full_name']) ?> (<?= $emp['current_points'] ?> pts)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div id="employeePointsInfo" class="points-info" style="display: none; margin-top: 10px;">
                                <strong>Current Points:</strong> <span id="currentPoints">0</span>
                            </div>
                        </div>
                        
                        <div class="form-group">
                            <label for="reward_id">Select Reward</label>
                            <select name="reward_id" id="reward_id" required onchange="updateRewardInfo()">
                                <option value="">-- Choose Reward --</option>
                                <?php foreach ($rewards as $reward): ?>
                                    <option value="<?= $reward['reward_id'] ?>" data-points-required="<?= $reward['points_required'] ?>">
                                        <?= htmlspecialchars($reward['reward_name']) ?> (<?= $reward['points_required'] ?> pts)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div id="rewardPointsInfo" class="reward-points-info" style="display: none; margin-top: 10px;">
                                <strong>Points Required:</strong> <span id="pointsRequired">0</span>
                            </div>
                        </div>
                    </div>
                    
                    <div id="validationMessage" class="points-info warning" style="display: none; margin: 1rem 0;"></div>
                    <div id="successMessage" class="validation-success" style="display: none; margin: 1rem 0;"></div>
                    
                    <button type="submit" class="btn" id="assignButton">Assign Reward</button>
                </form>
            </div>

            <div class="card">
                <h2>📋 Recent Reward Assignments</h2>
                
                <?php if (empty($recent_rewards)): ?>
                    <p style="text-align: center; color: var(--text-muted); padding: 2rem;">
                        No rewards assigned yet.
                    </p>
                <?php else: ?>
                    <div class="table-container">
                        <table>
                            <thead>
                                <tr>
                                    <th>Employee</th>
                                    <th>Reward</th>
                                    <th>Assigned By</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent_rewards as $reward): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($reward['employee_name']) ?></td>
                                        <td><?= htmlspecialchars($reward['reward_name']) ?></td>
                                        <td><?= htmlspecialchars($reward['assigned_by']) ?></td>
                                        <td><?= date('M j, Y', strtotime($reward['assigned_date'])) ?></td>
                                        <td>
                                            <span class="status-badge status-<?= $reward['status'] ?>">
                                                <?= ucfirst($reward['status']) ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

<!-- Notification Modal -->
<div class="notification-modal" id="notification-modal">
    <div class="modal-header">
        <h3><i class="fa-solid fa-bell"></i> Notifications</h3>
        <button class="close-notification-modal" id="close-notification-modal">&times;</button>
    </div>
    <div class="modal-body">
        <div class="notification-filters">
            <button class="filter-btn active" data-filter="all">All</button>
            <button class="filter-btn" data-filter="unread">Unread</button>
            <button class="filter-btn" data-filter="read">Read</button>
        </div>
        
        <div class="notification-list-container">
            <?php if (empty($notifications)): ?>
                <div class="notification-item">
                    <div class="notification-content">
                        <div class="notification-title">No notifications</div>
                        <div class="notification-message">You're all caught up!</div>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($notifications as $notification): ?>
                    <div class="notification-item <?= $notification['is_read'] ? '' : 'unread' ?>">
                        <div class="notification-icon">
                            <i class="fa-solid fa-<?= getNotificationIcon($notification['type']) ?>"></i>
                        </div>
                        <div class="notification-content">
                            <div class="notification-title"><?= htmlspecialchars($notification['title']) ?></div>
                            <div class="notification-message"><?= htmlspecialchars($notification['message']) ?></div>
                            <div class="notification-time">
                                <?= date('M j, Y g:i A', strtotime($notification['created_at'])) ?>
                            </div>
                        </div>
                        <div class="notification-actions">
                            <?php if (!$notification['is_read']): ?>
                                <form method="POST" style="display: inline;">
                                    <input type="hidden" name="notification_id" value="<?= $notification['notification_id'] ?>">
                                    <button type="submit" name="mark_notification_read" class="mark-read-btn">Mark Read</button>
                                </form>
                            <?php else: ?>
                                <span class="mark-read-btn" style="background: var(--text-muted); cursor: default;">Read</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        
        <div class="notification-stats">
            <div class="stat-item">
                <span class="stat-number" id="unread-count"><?= $unread_notifications_count ?></span>
                <span class="stat-label">Unread</span>
            </div>
            <div class="stat-item">
                <span class="stat-number" id="total-count"><?= count($notifications) ?></span>
                <span class="stat-label">Total</span>
            </div>
        </div>
    </div>
    <div class="modal-footer">
        <?php if ($unread_notifications_count > 0): ?>
            <form method="POST" style="flex: 1;">
                <button type="submit" name="mark_all_read" class="modal-btn btn-secondary">Mark All as Read</button>
            </form>
        <?php endif; ?>
        <button class="modal-btn btn-primary" id="view-all-notifications">View All Notifications</button>
    </div>
</div>

<!-- Modal Overlay -->
<div class="modal-overlay" id="notification-modal-overlay"></div>
    
    <script>
        // Auto-hide session notifications after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const sessionNotification = document.getElementById('session-notification');
            if (sessionNotification) {
                setTimeout(() => {
                    sessionNotification.style.opacity = '0';
                    sessionNotification.style.transform = 'translateX(100%)';
                    setTimeout(() => {
                        if (sessionNotification.parentNode) {
                            sessionNotification.remove();
                        }
                    }, 300);
                }, 5000);
            }
        });

        function showTab(tabName) {
            const tabContents = document.querySelectorAll('.tab-content');
            tabContents.forEach(content => content.classList.remove('active'));
            
            const tabs = document.querySelectorAll('.tab');
            tabs.forEach(tab => tab.classList.remove('active'));
            
            document.getElementById(tabName).classList.add('active');
            event.target.classList.add('active');
        }

        function updateEmployeeInfo() {
            const employeeSelect = document.getElementById('employee_id');
            const employeePointsInfo = document.getElementById('employeePointsInfo');
            const currentPointsSpan = document.getElementById('currentPoints');
            const selectedOption = employeeSelect.options[employeeSelect.selectedIndex];
            
            if (selectedOption.value) {
                const points = selectedOption.getAttribute('data-points');
                currentPointsSpan.textContent = points + ' points';
                employeePointsInfo.style.display = 'block';
                validateAssignment();
            } else {
                employeePointsInfo.style.display = 'none';
                hideValidationMessage();
            }
        }

        function updateRewardInfo() {
            const rewardSelect = document.getElementById('reward_id');
            const rewardPointsInfo = document.getElementById('rewardPointsInfo');
            const pointsRequiredSpan = document.getElementById('pointsRequired');
            const selectedOption = rewardSelect.options[rewardSelect.selectedIndex];
            
            if (selectedOption.value) {
                const pointsRequired = selectedOption.getAttribute('data-points-required');
                pointsRequiredSpan.textContent = pointsRequired + ' points';
                rewardPointsInfo.style.display = 'block';
                validateAssignment();
            } else {
                rewardPointsInfo.style.display = 'none';
                hideValidationMessage();
            }
        }

        function validateAssignment() {
            const employeeSelect = document.getElementById('employee_id');
            const rewardSelect = document.getElementById('reward_id');
            const validationMessage = document.getElementById('validationMessage');
            const successMessage = document.getElementById('successMessage');
            const assignButton = document.getElementById('assignButton');
            
            const selectedEmployee = employeeSelect.options[employeeSelect.selectedIndex];
            const selectedReward = rewardSelect.options[rewardSelect.selectedIndex];
            
            if (selectedEmployee.value && selectedReward.value) {
                const employeePoints = parseInt(selectedEmployee.getAttribute('data-points'));
                const rewardPointsRequired = parseInt(selectedReward.getAttribute('data-points-required'));
                
                if (employeePoints >= rewardPointsRequired) {
                    validationMessage.style.display = 'none';
                    successMessage.innerHTML = `
                        <strong>✅ Ready to Assign!</strong><br>
                        <strong>${selectedEmployee.text.split(' (')[0]}</strong> has <strong>${employeePoints} points</strong><br>
                        This reward requires <strong>${rewardPointsRequired} points</strong><br>
                        <strong>${employeePoints - rewardPointsRequired} points</strong> will remain after assignment
                    `;
                    successMessage.style.display = 'block';
                    assignButton.disabled = false;
                    assignButton.textContent = `Assign Reward (Deduct ${rewardPointsRequired} points)`;
                } else {
                    successMessage.style.display = 'none';
                    validationMessage.innerHTML = `
                        <strong>⚠️ Insufficient Points:</strong><br>
                        <strong>${selectedEmployee.text.split(' (')[0]}</strong> has <strong>${employeePoints} points</strong><br>
                        This reward requires <strong>${rewardPointsRequired} points</strong><br>
                        They need <strong>${rewardPointsRequired - employeePoints} more points</strong> to qualify
                    `;
                    validationMessage.style.display = 'block';
                    assignButton.disabled = true;
                    assignButton.textContent = 'Cannot Assign - Insufficient Points';
                }
            } else {
                hideValidationMessage();
                assignButton.disabled = false;
                assignButton.textContent = 'Assign Reward';
            }
        }

        function hideValidationMessage() {
            const validationMessage = document.getElementById('validationMessage');
            const successMessage = document.getElementById('successMessage');
            validationMessage.style.display = 'none';
            successMessage.style.display = 'none';
        }

        // Initialize the form validation
        document.addEventListener('DOMContentLoaded', function() {
            const assignButton = document.getElementById('assignButton');
            assignButton.addEventListener('click', function(e) {
                const employeeSelect = document.getElementById('employee_id');
                const rewardSelect = document.getElementById('reward_id');
                
                const selectedEmployee = employeeSelect.options[employeeSelect.selectedIndex];
                const selectedReward = rewardSelect.options[rewardSelect.selectedIndex];
                
                if (selectedEmployee.value && selectedReward.value) {
                    const employeePoints = parseInt(selectedEmployee.getAttribute('data-points'));
                    const rewardPointsRequired = parseInt(selectedReward.getAttribute('data-points-required'));
                    
                    if (employeePoints < rewardPointsRequired) {
                        e.preventDefault();
                        alert(`Cannot assign reward: Employee has insufficient points.\n\nCurrent: ${employeePoints} points\nRequired: ${rewardPointsRequired} points\nMissing: ${rewardPointsRequired - employeePoints} points`);
                    } else {
                        const employeeName = selectedEmployee.text.split(' (')[0];
                        const rewardName = selectedReward.text.split(' (')[0];
                        
                        if (!confirm(`Are you sure you want to assign this reward?\n\nReward: ${rewardName}\nEmployee: ${employeeName}\nPoints to deduct: ${rewardPointsRequired}\nRemaining points: ${employeePoints - rewardPointsRequired}`)) {
                            e.preventDefault();
                        }
                    }
                }
            });
        });

        function toggleRewardStatus(rewardId, buttonElement) {
            const formData = new FormData();
            formData.append('reward_id', rewardId);
            formData.append('action', 'toggle_reward_status');
            
            fetch('ajax_handler.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update button text and class
                    buttonElement.textContent = data.new_status === 'active' ? 'Deactivate' : 'Activate';
                    buttonElement.className = `toggle-status ${data.new_status === 'active' ? 'active' : 'inactive'}`;
                    
                    // Update status badge
                    const rewardItem = document.getElementById(`reward-${rewardId}`);
                    const statusBadge = rewardItem.querySelector('.reward-status');
                    if (statusBadge) {
                        statusBadge.textContent = data.new_status === 'active' ? 'Active' : 'Inactive';
                        statusBadge.className = `reward-status status-${data.new_status}`;
                    }
                    
                    showNotification('✅ ' + data.message, 'success');
                } else {
                    showNotification('❌ ' + data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('❌ Error updating reward status. Please try again.', 'error');
            });
        }

        function deleteReward(rewardId) {
            if (!confirm('Are you sure you want to delete this reward? This action cannot be undone.')) {
                return;
            }
            
            const formData = new FormData();
            formData.append('reward_id', rewardId);
            formData.append('action', 'delete_reward');
            
            fetch('ajax_handler.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    const rewardElement = document.getElementById(`reward-${rewardId}`);
                    if (rewardElement) {
                        // Add fade-out animation
                        rewardElement.style.opacity = '0';
                        rewardElement.style.transform = 'translateX(-100px)';
                        rewardElement.style.transition = 'all 0.3s ease';
                        
                        setTimeout(() => {
                            rewardElement.remove();
                            showNotification('✅ ' + data.message, 'success');
                        }, 300);
                    }
                } else {
                    showNotification('❌ ' + data.message, 'error');
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('❌ Error deleting reward. Please try again.', 'error');
            });
        }

        function showNotification(message, type) {
            // Remove any existing notifications (except session notifications)
            const existingNotifications = document.querySelectorAll('.notification:not(#session-notification)');
            existingNotifications.forEach(notification => {
                if (notification.parentNode) {
                    notification.parentNode.removeChild(notification);
                }
            });
            
            const notification = document.createElement('div');
            notification.className = `notification ${type}`;
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                padding: 1rem 1.5rem;
                border-radius: 8px;
                color: white;
                font-weight: 600;
                z-index: 10000;
                box-shadow: 0 4px 12px rgba(0,0,0,0.3);
                transition: all 0.3s ease;
                max-width: 400px;
                word-wrap: break-word;
                opacity: 0;
                transform: translateX(100%);
            `;
            
            if (type === 'success') {
                notification.style.background = 'var(--success, #28a745)';
            } else {
                notification.style.background = 'var(--danger, #dc3545)';
            }
            
            notification.textContent = message;
            document.body.appendChild(notification);
            
            // Animate in
            setTimeout(() => {
                notification.style.opacity = '1';
                notification.style.transform = 'translateX(0)';
            }, 10);
            
            // Auto remove after 5 seconds
            setTimeout(() => {
                notification.style.opacity = '0';
                notification.style.transform = 'translateX(100%)';
                setTimeout(() => {
                    if (notification.parentNode) {
                        notification.parentNode.removeChild(notification);
                    }
                }, 300);
            }, 5000);
        }

        // Notification Modal Functionality
        document.addEventListener('DOMContentLoaded', function() {
            const notificationModal = document.getElementById('notification-modal');
            const notificationLink = document.getElementById('notification-sidebar-link');
            const closeModalBtn = document.getElementById('close-notification-modal');
            const modalOverlay = document.getElementById('notification-modal-overlay');
            const filterButtons = document.querySelectorAll('.filter-btn');
            
            // Open modal when notification link is clicked
            notificationLink.addEventListener('click', function(e) {
                e.preventDefault();
                openNotificationModal();
            });
            
            // Close modal when close button is clicked
            closeModalBtn.addEventListener('click', closeNotificationModal);
            
            // Close modal when overlay is clicked
            modalOverlay.addEventListener('click', closeNotificationModal);
            
            // Filter functionality
            filterButtons.forEach(btn => {
                btn.addEventListener('click', function() {
                    filterButtons.forEach(b => b.classList.remove('active'));
                    this.classList.add('active');
                    filterNotifications(this.dataset.filter);
                });
            });
            
            // View all notifications
            document.getElementById('view-all-notifications').addEventListener('click', function() {
                // You can redirect to a dedicated notifications page here
                alert('This would redirect to a full notifications management page');
                closeNotificationModal();
            });
            
            function openNotificationModal() {
                notificationModal.classList.add('active');
                modalOverlay.classList.add('active');
                document.body.style.overflow = 'hidden';
            }
            
            function closeNotificationModal() {
                notificationModal.classList.remove('active');
                modalOverlay.classList.remove('active');
                document.body.style.overflow = '';
            }
            
            function filterNotifications(filter) {
                const notifications = document.querySelectorAll('.notification-item');
                notifications.forEach(notification => {
                    const isRead = !notification.classList.contains('unread');
                    
                    if (filter === 'all') {
                        notification.style.display = 'flex';
                    } else if (filter === 'unread' && !isRead) {
                        notification.style.display = 'flex';
                    } else if (filter === 'read' && isRead) {
                        notification.style.display = 'flex';
                    } else {
                        notification.style.display = 'none';
                    }
                });
            }
            
            // Close modal with Escape key
            document.addEventListener('keydown', function(e) {
                if (e.key === 'Escape' && notificationModal.classList.contains('active')) {
                    closeNotificationModal();
                }
            });
        });
    </script>
</body>
</html>