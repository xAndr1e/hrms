<?php
include "db.php";
session_start();

if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'employee') {
    header("Location: login.php");
    exit;
}

$username = $_SESSION['username'] ?? "Employee";
$user_id = $_SESSION['user_id'] ?? "N/A";
$current_user_id = $_SESSION['employee_id'];
$current_user_name = $username;
$recognition_points = 0;

// Fetch user points
$points_stmt = $pdo->prepare("SELECT available_points FROM ee_employee_points WHERE employee_id = ?");
$points_stmt->execute([$current_user_id]);
$points_data = $points_stmt->fetch(PDO::FETCH_ASSOC);
if ($points_data) {
    $recognition_points = $points_data['available_points'];
}
$employee_id = $current_user_id;

/**
 * NOTIFICATION SYSTEM FUNCTIONS
 */
function getNotificationIcon($type) {
    $icons = [
        'nomination' => 'trophy',
        'recognition' => 'award',
        'reward' => 'gift',
        'badge' => 'medal',
        'points' => 'star',
        'system' => 'cog',
        'grievance' => 'exclamation-triangle',
        'survey' => 'poll',
        'post' => 'users',
        'announcement' => 'bullhorn',
        'message' => 'envelope'
    ];
    return $icons[$type] ?? 'bell';
}

function createEmployeeNotification($pdo, $employee_id, $type, $title, $message, $related_id = null) {
    $stmt = $pdo->prepare("
        INSERT INTO ee_notifications (employee_id, type, title, message, related_id) 
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$employee_id, $type, $title, $message, $related_id]);
    return $pdo->lastInsertId();
}

function getEmployeeNotifications($pdo, $employee_id, $limit = null) {
    $sql = "
        SELECT 
            notification_id,
            type,
            title,
            message,
            related_id,
            is_read,
            created_at
        FROM ee_notifications 
        WHERE employee_id = ? OR employee_id IS NULL
        ORDER BY created_at DESC
    ";
    
    if ($limit) {
        $sql .= " LIMIT " . intval($limit);
    }
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$employee_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function countUnreadNotifications($pdo, $employee_id) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) 
        FROM ee_notifications 
        WHERE (employee_id = ? OR employee_id IS NULL) AND is_read = 0
    ");
    $stmt->execute([$employee_id]);
    return $stmt->fetchColumn();
}

function checkAndAwardBadges($pdo, $employee_id) {
    $points_stmt = $pdo->prepare("SELECT total_points, nominations_received FROM ee_employee_points WHERE employee_id = ?");
    $points_stmt->execute([$employee_id]);
    $data = $points_stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$data) return;
    
    $badges_to_award = [];
    
    // Point-based badges
    if ($data['total_points'] >= 50) $badges_to_award[] = ['Rising Star', '⭐'];
    if ($data['total_points'] >= 100) $badges_to_award[] = ['Team Player', '🤝'];
    if ($data['total_points'] >= 200) $badges_to_award[] = ['Excellence Award', '🏆'];
    if ($data['total_points'] >= 500) $badges_to_award[] = ['Legend', '👑'];
    
    // Nomination-based badges
    if ($data['nominations_received'] >= 5) $badges_to_award[] = ['Popular Choice', '💫'];
    if ($data['nominations_received'] >= 10) $badges_to_award[] = ['Community Favorite', '❤️'];
    
    // Award badges
    foreach ($badges_to_award as $badge) {
        $check_stmt = $pdo->prepare("SELECT id FROM ee_employee_badges WHERE employee_id = ? AND badge_name = ?");
        $check_stmt->execute([$employee_id, $badge[0]]);
        
        if (!$check_stmt->fetch()) {
            $pdo->prepare("
                INSERT INTO ee_employee_badges (employee_id, badge_name, badge_icon) 
                VALUES (?, ?, ?)
            ")->execute([$employee_id, $badge[0], $badge[1]]);
            
            // Create notification for badge
            createEmployeeNotification($pdo, $employee_id, 'badge', 'New Badge Earned!', 
                "Congratulations! You've earned the '{$badge[0]}' badge. Keep up the great work!");
        }
    }
}

// NOTIFICATION SYSTEM SETUP
try {
    $notifications = getEmployeeNotifications($pdo, $current_user_id, 20);
    $unread_notifications_count = countUnreadNotifications($pdo, $current_user_id);
} catch (Exception $e) {
    error_log("Notifications fetch error: " . $e->getMessage());
    $notifications = [];
    $unread_notifications_count = 0;
}

// Handle mark as read action
if (isset($_POST['mark_notification_read']) && isset($_POST['notification_id'])) {
    $notification_id = $_POST['notification_id'];
    $stmt = $pdo->prepare("UPDATE ee_notifications SET is_read = 1 WHERE notification_id = ? AND (employee_id = ? OR employee_id IS NULL)");
    $stmt->execute([$notification_id, $current_user_id]);
    header("Location: ".$_SERVER['PHP_SELF']);
    exit;
}

// Handle mark all as read
if (isset($_POST['mark_all_read'])) {
    $stmt = $pdo->prepare("UPDATE ee_notifications SET is_read = 1 WHERE (employee_id = ? OR employee_id IS NULL) AND is_read = 0");
    $stmt->execute([$current_user_id]);
    header("Location: ".$_SERVER['PHP_SELF']);
    exit;
}

// Fetch all ACTIVE employees (excluding archived)
$sql = "
    SELECT employee_id AS id, CONCAT(first_name, ' ', last_name) AS full_name 
    FROM em_employee 
    WHERE status != 'archived'
    ORDER BY full_name
";
$stmt = $pdo->query($sql);
$employees = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Handle nomination submission
if (($_POST['action'] ?? '') === 'nominate') {
    $nominee_id = $_POST['employee_id'];
    $reason = $_POST['reason'];
    $points = 10; // Default points
    
    // Get nominee name
    $nominee_stmt = $pdo->prepare("
        SELECT full_name FROM (
            SELECT employee_id AS id, CONCAT(first_name, ' ', last_name) AS full_name 
            FROM em_employee 
            WHERE status != 'archived'
        ) AS all_employees WHERE id = ?
    ");
    $nominee_stmt->execute([$nominee_id]);
    $nominee_name = $nominee_stmt->fetchColumn();
    
    // Insert nomination
    $stmt = $pdo->prepare("
        INSERT INTO ee_recognition_nominations (nominee_id, nominee_name, nominator_id, nominator_name, reason, points_awarded) 
        VALUES (?, ?, ?, ?, ?, ?)
    ");
    $stmt->execute([$nominee_id, $nominee_name, $current_user_id, $current_user_name, $reason, $points]);
    $nomination_id = $pdo->lastInsertId();
    
    // Update points using transaction system
    $pdo->prepare("
        INSERT INTO ee_employee_points (employee_id, employee_name, total_points, available_points, nominations_received) 
        VALUES (?, ?, ?, ?, 1) 
        ON DUPLICATE KEY UPDATE 
        total_points = total_points + VALUES(total_points), 
        available_points = available_points + VALUES(available_points),
        nominations_received = nominations_received + 1
    ")->execute([$nominee_id, $nominee_name, $points, $points]);
    
    // Log point transaction
    $pdo->prepare("
        INSERT INTO ee_point_transactions (employee_id, transaction_type, points, source_type, source_id, description)
        VALUES (?, 'earned', ?, 'nomination', ?, ?)
    ")->execute([$nominee_id, $points, $nomination_id, "Points earned from nomination: " . substr($reason, 0, 100)]);
    
    // Create notification for nominee
    createEmployeeNotification($pdo, $nominee_id, 'nomination', 'You Were Nominated!', 
        "{$current_user_name} nominated you for recognition: " . substr($reason, 0, 100), $nomination_id);
    
    // Create notification for nominator
    createEmployeeNotification($pdo, $current_user_id, 'nomination', 'Nomination Submitted', 
        "You successfully nominated {$nominee_name} for recognition.", $nomination_id);
    
    // Check for badges
    checkAndAwardBadges($pdo, $nominee_id);
    
    $success_message = "Nomination submitted successfully!";
}

// Handle reward acceptance
if (($_POST['action'] ?? '') === 'accept_reward') {
    $emp_reward_id = $_POST['emp_reward_id'] ?? null;
    
    if ($emp_reward_id) {
        // Get reward details first - ENSURE emp_reward_id is selected
        $reward_stmt = $pdo->prepare("
            SELECT er.emp_reward_id, er.employee_id, er.reward_id, er.status, 
                   er.redeemed_at, er.employee_name, er.reward_name, er.assigned_by, er.assigned_date,
                   eer.reward_name as reward_name_actual, eer.description, eer.points_required 
            FROM ee_employee_rewards er 
            JOIN ee_rewards eer ON er.reward_id = eer.reward_id 
            WHERE er.emp_reward_id = ? AND er.employee_id = ? AND er.status = 'pending'
        ");
        $reward_stmt->execute([$emp_reward_id, $current_user_id]);
        $reward = $reward_stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($reward) {
            // Check if user has enough available points
            $points_stmt = $pdo->prepare("SELECT available_points FROM ee_employee_points WHERE employee_id = ?");
            $points_stmt->execute([$current_user_id]);
            $user_points = $points_stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($user_points && $user_points['available_points'] >= $reward['points_required']) {
                // Update reward status to redeemed
                $stmt = $pdo->prepare("UPDATE ee_employee_rewards SET status = 'redeemed', redeemed_at = CURRENT_TIMESTAMP WHERE emp_reward_id = ? AND employee_id = ?");
                $stmt->execute([$reward['emp_reward_id'], $current_user_id]);
                
                // Deduct points from available balance
                $pdo->prepare("
                    UPDATE ee_employee_points 
                    SET available_points = available_points - ? 
                    WHERE employee_id = ?
                ")->execute([$reward['points_required'], $current_user_id]);
                
                // Log point transaction
                $pdo->prepare("
                    INSERT INTO ee_point_transactions (employee_id, transaction_type, points, source_type, source_id, description)
                    VALUES (?, 'spent', ?, 'reward_redemption', ?, ?)
                ")->execute([
                    $current_user_id, 
                    $reward['points_required'], 
                    $reward['emp_reward_id'], 
                    "Points spent on reward: " . ($reward['reward_name_actual'] ?? $reward['reward_name'])
                ]);
                
                // Create notification for reward redemption
                createEmployeeNotification($pdo, $current_user_id, 'reward', 'Reward Redeemed!', 
                    "You successfully redeemed '" . ($reward['reward_name_actual'] ?? $reward['reward_name']) . "' for {$reward['points_required']} points.", 
                    $reward['emp_reward_id']);
                
                $reward_success_message = "Reward accepted successfully!";
                
                // Refresh points
                $points_stmt = $pdo->prepare("SELECT available_points FROM ee_employee_points WHERE employee_id = ?");
                $points_stmt->execute([$current_user_id]);
                $points_data = $points_stmt->fetch(PDO::FETCH_ASSOC);
                if ($points_data) {
                    $recognition_points = $points_data['available_points'];
                }
            } else {
                $reward_error_message = "Insufficient points to accept this reward.";
            }
        } else {
            $reward_error_message = "Reward not found or already redeemed.";
        }
    } else {
        $reward_error_message = "Invalid reward ID.";
    }
}

// Fetch leaderboard data
$leaderboard_stmt = $pdo->query("
    SELECT ep.*, eb.badge_count 
    FROM ee_employee_points ep 
    LEFT JOIN (
        SELECT employee_id, COUNT(*) as badge_count 
        FROM ee_employee_badges 
        GROUP BY employee_id
    ) eb ON ep.employee_id = eb.employee_id
    ORDER BY ep.available_points DESC 
    LIMIT 10
");
$leaderboard = $leaderboard_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch recent nominations
$recent_stmt = $pdo->query("
    SELECT * FROM ee_recognition_nominations 
    ORDER BY created_at DESC 
    LIMIT 5
");
$recent_nominations = $recent_stmt->fetchAll(PDO::FETCH_ASSOC);

// Get current user's data
$user_data_stmt = $pdo->prepare("
    SELECT ep.*, COUNT(eb.id) as badge_count 
    FROM ee_employee_points ep 
    LEFT JOIN ee_employee_badges eb ON ep.employee_id = eb.employee_id 
    WHERE ep.employee_id = ?
    GROUP BY ep.employee_id
");
$user_data_stmt->execute([$current_user_id]);
$user_data = $user_data_stmt->fetch(PDO::FETCH_ASSOC);

// Initialize user_data if not exists
if (!$user_data) {
    $user_data = [
        'total_points' => 0,
        'available_points' => 0,
        'nominations_received' => 0,
        'badge_count' => 0
    ];
}

// Get user's badges
$user_badges_stmt = $pdo->prepare("SELECT * FROM ee_employee_badges WHERE employee_id = ? ORDER BY earned_at DESC");
$user_badges_stmt->execute([$current_user_id]);
$user_badges = $user_badges_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch user's rewards
$user_rewards_stmt = $pdo->prepare("
    SELECT er.emp_reward_id, er.employee_id, er.reward_id, er.status, 
           er.redeemed_at, er.employee_name, er.reward_name, er.assigned_by, er.assigned_date,
           eer.reward_name as reward_name_actual, eer.description, eer.points_required 
    FROM ee_employee_rewards er 
    JOIN ee_rewards eer ON er.reward_id = eer.reward_id 
    WHERE er.employee_id = ? 
    ORDER BY 
        CASE er.status 
            WHEN 'pending' THEN 1
            WHEN 'redeemed' THEN 2
            WHEN 'expired' THEN 3
        END,
        er.assigned_date DESC
");
$user_rewards_stmt->execute([$current_user_id]);
$user_rewards = $user_rewards_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch user's point transactions for profile
$user_transactions_stmt = $pdo->prepare("
    SELECT * FROM ee_point_transactions 
    WHERE employee_id = ? 
    ORDER BY created_at DESC 
    LIMIT 10
");
$user_transactions_stmt->execute([$current_user_id]);
$user_transactions = $user_transactions_stmt->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Recognition System</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="styles/recognition_employee.css">
</head>
<body>

    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="user-avatar">
                <i class="fas fa-user-tie"></i>
            </div>
            <h1><?= htmlspecialchars($username) ?></h1>
            <div class="welcome-text">Employee</div>
            <p class="welcome-text">ID: <?= htmlspecialchars($employee_id) ?></p>
            <?php if ($recognition_points > 0): ?>
                <div class="points-badge" style="margin-top: 0.5rem;">
                    ⭐ <?= $recognition_points ?> Points
                </div>
            <?php endif; ?>
        </div>
        
        <h2>Employee Panel</h2>
        <ul>
            <li><a href="e.dashboard.php" class="menu-link" data-section="overview"><i class="fa-solid fa-gauge-high"></i> Dashboard Overview</a></li>
            <li><a href="surveys_employee.php" class="menu-link"><i class="fa-solid fa-square-poll-vertical"></i> Participate in Surveys</a></li>
            <li><a href="recognition_employee.php" class="menu-link active"><i class="fa-solid fa-trophy"></i> Recognition & Rewards</a></li>
            <li><a href="grievances_employee.php" class="menu-link"><i class="fa-solid fa-scale-balanced"></i> Submit Grievances</a></li>
            <li><a href="social_employee.php" class="menu-link"><i class="fa-solid fa-handshake"></i> Social Collaboration</a></li>
            <li>
                <a href="#" class="menu-link notification-link" id="notification-sidebar-link">
                    <i class="fa-solid fa-bell"></i> Notifications
                    <span class="notification-badge <?= $unread_notifications_count == 0 ? 'read-none' : ($unread_notifications_count <= 2 ? 'read-low' : '') ?>" 
                          id="sidebar-notification-badge">
                        <?= $unread_notifications_count ?>
                    </span>
                </a>
            </li>
            <li><a href="/hrms/index.php" class="menu-link"><i class="fa-solid fa-house"></i>Back to Home</a></li>
        </ul>
    </aside>

    <div class="container">
        <div class="module-header">
            <h1 class="page-title">
                <i class="fa-solid fa-award"></i> Employee Recognition
            </h1>
        </div>

        <div class="tabs">
            <button class="tab active" onclick="showTab('nominate')">Nominate Peers</button>
            <button class="tab" onclick="showTab('leaderboard')">Recognition Wall</button>
            <button class="tab" onclick="showTab('profile')">My Profile</button>
            <button class="tab" onclick="showTab('rewards')">My Rewards</button>
        </div>

        <!-- Nominate Tab -->
        <div id="nominate" class="tab-content active">
            <div class="card">
                <h2>🌟 Nominate a Colleague</h2>
                
                <?php if (isset($success_message)): ?>
                    <div class="success-message"><?= htmlspecialchars($success_message) ?></div>
                <?php endif; ?>

                <form method="POST">
                    <input type="hidden" name="action" value="nominate">
                    
                    <div class="form-group">
                        <label for="employee_id">Select Employee to Nominate</label>
                        <select name="employee_id" id="employee_id" required>
                            <option value="">-- Choose a colleague --</option>
                            <?php foreach ($employees as $emp): ?>
                                <?php if ($emp['id'] !== $current_user_id): ?>
                                    <option value="<?= htmlspecialchars($emp['id']) ?>">
                                        <?= htmlspecialchars($emp['full_name']) ?>
                                    </option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label for="reason">Why are you nominating this person?</label>
                        <textarea name="reason" id="reason" 
                                  placeholder="Describe their outstanding contribution, teamwork, or achievement..." 
                                  required></textarea>
                    </div>

                    <button type="submit" class="btn">Submit Nomination</button>
                </form>
            </div>

            <div class="card">
                <h2>📋 Recent Nominations</h2>
                <div class="nominations-list">
                    <?php if (empty($recent_nominations)): ?>
                        <p style="color: var(--text-muted); text-align: center; padding: 2rem;">
                            No nominations yet. Be the first to recognize someone!
                        </p>
                    <?php else: ?>
                        <?php foreach ($recent_nominations as $nom): ?>
                            <div class="nomination-item">
                                <div class="nomination-header">
                                    <div class="nominee-name"><?= htmlspecialchars($nom['nominee_name']) ?></div>
                                    <div class="nomination-date"><?= date('M j, Y', strtotime($nom['created_at'])) ?></div>
                                </div>
                                <p style="color: var(--text-secondary); margin-bottom: 0.5rem;">
                                    <strong>Nominated by:</strong> <?= htmlspecialchars($nom['nominator_name']) ?>
                                </p>
                                <p style="color: var(--text-primary);">
                                    <?= htmlspecialchars($nom['reason']) ?>
                                </p>
                                <div style="margin-top: 1rem;">
                                    <span class="badge">+<?= $nom['points_awarded'] ?> points</span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Leaderboard Tab -->
        <div id="leaderboard" class="tab-content">
            <div class="card">
                <h2>🏆 Recognition Leaderboard</h2>
                <p style="color: var(--text-secondary); margin-bottom: 1rem;">
                    <i class="fas fa-info-circle"></i> Ranked by available points (total points earned minus points spent)
                </p>
                <div class="leaderboard">
                    <?php if (empty($leaderboard)): ?>
                        <p style="color: var(--text-muted); text-align: center; padding: 2rem;">
                            No recognition data available yet.
                        </p>
                    <?php else: ?>
                        <?php foreach ($leaderboard as $index => $employee): ?>
                            <div class="leaderboard-item">
                                <div class="rank <?= $index === 0 ? 'gold' : ($index === 1 ? 'silver' : ($index === 2 ? 'bronze' : '')) ?>">
                                    <?= $index + 1 ?>
                                </div>
                                <div class="employee-info">
                                    <div class="employee-name"><?= htmlspecialchars($employee['employee_name']) ?></div>
                                    <div class="points">
                                        <?= $employee['available_points'] ?> available points • 
                                        <?= $employee['total_points'] ?> total earned • 
                                        <?= $employee['nominations_received'] ?> nominations
                                    </div>
                                </div>
                                <?php if (($employee['badge_count'] ?? 0) > 0): ?>
                                    <div class="badges">
                                        <div class="badge">🏅 <?= $employee['badge_count'] ?> badges</div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Profile Tab -->
        <div id="profile" class="tab-content">
            <div class="card">
                <h2>👤 My Recognition Profile</h2>
                
                <div class="stats-grid">
                    <div class="stat-card">
                        <div class="stat-number"><?= $user_data['total_points'] ?? 0 ?></div>
                        <div class="stat-label">Total Points Earned</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?= $user_data['available_points'] ?? 0 ?></div>
                        <div class="stat-label">Available Points</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?= $user_data['nominations_received'] ?? 0 ?></div>
                        <div class="stat-label">Nominations Received</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-number"><?= $user_data['badge_count'] ?? 0 ?></div>
                        <div class="stat-label">Badges Earned</div>
                    </div>
                </div>
            </div>

            <!-- Badges Display -->
            <?php if (!empty($user_badges)): ?>
            <div class="card">
                <h2>🏅 My Badges</h2>
                <div class="badges-grid">
                    <?php foreach ($user_badges as $badge): ?>
                        <div class="badge-item">
                            <div class="badge-icon"><?= $badge['badge_icon'] ?></div>
                            <div class="badge-name"><?= htmlspecialchars($badge['badge_name']) ?></div>
                            <div class="badge-date" style="font-size: 0.8rem; color: var(--text-muted);">
                                Earned: <?= date('M j, Y', strtotime($badge['earned_at'])) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

            <!-- Recent Transactions -->
            <div class="card">
                <h2>📊 Recent Point Transactions</h2>
                <div class="transactions-list">
                    <?php if (empty($user_transactions)): ?>
                        <p style="color: var(--text-muted); text-align: center; padding: 2rem;">
                            No point transactions yet.
                        </p>
                    <?php else: ?>
                        <?php foreach ($user_transactions as $transaction): ?>
                            <div class="transaction-item" style="border: 1px solid var(--border-color); border-radius: 8px; padding: 1rem; margin-bottom: 0.5rem; background: var(--card-bg);">
                                <div style="display: flex; justify-content: space-between; align-items: center;">
                                    <div>
                                        <strong style="color: <?= $transaction['transaction_type'] === 'earned' ? 'var(--success-color)' : 'var(--error-color)' ?>;">
                                            <?= $transaction['transaction_type'] === 'earned' ? '+' : '-' ?><?= $transaction['points'] ?> points
                                        </strong>
                                        <div style="color: var(--text-secondary); font-size: 0.875rem;">
                                            <?= htmlspecialchars($transaction['description']) ?>
                                        </div>
                                    </div>
                                    <div style="color: var(--text-muted); font-size: 0.875rem;">
                                        <?= date('M j, Y g:i A', strtotime($transaction['created_at'])) ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Rewards Tab -->
        <div id="rewards" class="tab-content">
            <div class="card">
                <h2>🎁 My Rewards</h2>
                
                <?php if (isset($reward_success_message)): ?>
                    <div class="success-message"><?= htmlspecialchars($reward_success_message) ?></div>
                <?php endif; ?>
                
                <?php if (isset($reward_error_message)): ?>
                    <div class="error-message"><?= htmlspecialchars($reward_error_message) ?></div>
                <?php endif; ?>

                <div style="background: var(--info-bg); border: 1px solid var(--info-border); border-radius: 8px; padding: 1rem; margin-bottom: 1.5rem;">
                    <strong>Your Available Points: <?= $user_data['available_points'] ?? 0 ?></strong>
                    <div style="color: var(--text-secondary); font-size: 0.875rem; margin-top: 0.25rem;">
                        Total Points Earned: <?= $user_data['total_points'] ?? 0 ?>
                    </div>
                </div>

                <div class="rewards-list">
                    <?php if (empty($user_rewards)): ?>
                        <p style="color: var(--text-muted); text-align: center; padding: 2rem;">
                            No rewards assigned to you yet.
                        </p>
                    <?php else: ?>
                        <?php foreach ($user_rewards as $reward): ?>
                            <?php if (!isset($reward['emp_reward_id'])) continue; ?>
                            <div class="reward-item" style="border: 1px solid var(--border-color); border-radius: 8px; padding: 1.5rem; margin-bottom: 1rem; background: var(--card-bg);">
                                <div class="reward-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem;">
                                    <h3 style="margin: 0; color: var(--primary-color);">
                                        <?= htmlspecialchars($reward['reward_name_actual'] ?? $reward['reward_name']) ?>
                                    </h3>
                                    <span class="status-badge <?= $reward['status'] ?>" 
                                        style="padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.875rem; font-weight: 500;
                                                <?= $reward['status'] === 'pending' ? 'background: #fff3cd; color: #856404; border: 1px solid #ffeaa7;' : 
                                                    ($reward['status'] === 'redeemed' ? 'background: #d1ecf1; color: #0c5460; border: 1px solid #bee5eb;' : 
                                                    'background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb;') ?>">
                                        <?= ucfirst($reward['status']) ?>
                                    </span>
                                </div>
                                
                                <p style="color: var(--text-secondary); margin-bottom: 1rem;">
                                    <?= htmlspecialchars($reward['description']) ?>
                                </p>
                                
                                <div class="reward-details" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 1.5rem;">
                                    <div>
                                        <strong>Points Required:</strong> <?= $reward['points_required'] ?>
                                    </div>
                                    <div>
                                        <strong>Assigned By:</strong> <?= htmlspecialchars($reward['assigned_by'] ?? 'System') ?>
                                    </div>
                                    <div>
                                        <strong>Assigned Date:</strong> <?= date('M j, Y', strtotime($reward['assigned_date'])) ?>
                                    </div>
                                    <?php if ($reward['status'] === 'redeemed' && $reward['redeemed_at']): ?>
                                        <div>
                                            <strong>Redeemed Date:</strong> <?= date('M j, Y g:i A', strtotime($reward['redeemed_at'])) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($reward['status'] === 'pending'): ?>
                                    <form method="POST" style="margin-top: 1rem;">
                                        <input type="hidden" name="action" value="accept_reward">
                                        <input type="hidden" name="emp_reward_id" value="<?= htmlspecialchars($reward['emp_reward_id']) ?>">
                                        <button type="submit" class="btn" style="background: var(--success-color);"
                                                <?= ($user_data['available_points'] ?? 0) < $reward['points_required'] ? 'disabled' : '' ?>>
                                            <i class="fas fa-check"></i> 
                                            <?= ($user_data['available_points'] ?? 0) >= $reward['points_required'] ? 'Accept Reward' : 'Insufficient Points' ?>
                                        </button>
                                        <?php if (($user_data['available_points'] ?? 0) < $reward['points_required']): ?>
                                            <div style="color: var(--error-color); font-size: 0.875rem; margin-top: 0.5rem;">
                                                You need <?= $reward['points_required'] - ($user_data['available_points'] ?? 0) ?> more points to accept this reward.
                                            </div>
                                        <?php endif; ?>
                                    </form>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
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
        function showTab(tabName) {
            // Hide all tab contents
            const tabContents = document.querySelectorAll('.tab-content');
            tabContents.forEach(content => content.classList.remove('active'));
            
            // Remove active class from all tabs
            const tabs = document.querySelectorAll('.tab');
            tabs.forEach(tab => tab.classList.remove('active'));
            
            // Show selected tab content
            document.getElementById(tabName).classList.add('active');
            
            // Add active class to clicked tab
            event.target.classList.add('active');
        }

        // Notification Modal Functionality
        document.addEventListener('DOMContentLoaded', function() {
            const notificationModal = document.getElementById('notification-modal');
            const notificationLink = document.getElementById('notification-sidebar-link');
            const closeModalBtn = document.getElementById('close-notification-modal');
            const modalOverlay = document.getElementById('notification-modal-overlay');
            const filterButtons = document.querySelectorAll('.filter-btn');
            
            // Open modal when notification link is clicked
            if (notificationLink) {
                notificationLink.addEventListener('click', function(e) {
                    e.preventDefault();
                    openNotificationModal();
                });
            }
            
            // Close modal when close button is clicked
            if (closeModalBtn) {
                closeModalBtn.addEventListener('click', closeNotificationModal);
            }
            
            // Close modal when overlay is clicked
            if (modalOverlay) {
                modalOverlay.addEventListener('click', closeNotificationModal);
            }
            
            // Filter functionality
            if (filterButtons.length > 0) {
                filterButtons.forEach(btn => {
                    btn.addEventListener('click', function() {
                        filterButtons.forEach(b => b.classList.remove('active'));
                        this.classList.add('active');
                        filterNotifications(this.dataset.filter);
                    });
                });
            }
            
            // View all notifications
            const viewAllBtn = document.getElementById('view-all-notifications');
            if (viewAllBtn) {
                viewAllBtn.addEventListener('click', function() {
                    alert('This would redirect to a full notifications management page');
                    closeNotificationModal();
                });
            }
            
            function openNotificationModal() {
                if (notificationModal) {
                    notificationModal.classList.add('active');
                    modalOverlay.classList.add('active');
                    document.body.style.overflow = 'hidden';
                }
            }
            
            function closeNotificationModal() {
                if (notificationModal) {
                    notificationModal.classList.remove('active');
                    modalOverlay.classList.remove('active');
                    document.body.style.overflow = '';
                }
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

            // Auto-resize textareas
            const textareas = document.querySelectorAll('textarea');
            textareas.forEach(textarea => {
                textarea.addEventListener('input', function() {
                    this.style.height = 'auto';
                    this.style.height = Math.min(this.scrollHeight, 300) + 'px';
                });
            });
        });
    </script>
</body>
</html>