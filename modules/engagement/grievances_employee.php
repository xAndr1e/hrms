<?php
include "db.php";
session_start();

if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'employee') {
    header("Location: login.php");
    exit;
}

$username = $_SESSION['username'] ?? "Employee";
$user_id = $_SESSION['user_id'] ?? "N/A";
$employee_id = $_SESSION['employee_id'] ?? "N/A";
$recognition_points = $_SESSION['recognition_points'] ?? 0;

/**
 * NOTIFICATION SYSTEM FUNCTIONS
 */
function getNotificationIcon($type) {
    $icons = [
        'grievance' => 'exclamation-triangle',
        'nomination' => 'trophy',
        'recognition' => 'award',
        'reward' => 'gift',
        'badge' => 'medal',
        'points' => 'star',
        'system' => 'cog',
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

// NOTIFICATION SYSTEM SETUP
try {
    $notifications = getEmployeeNotifications($pdo, $employee_id, 20);
    $unread_notifications_count = countUnreadNotifications($pdo, $employee_id);
} catch (Exception $e) {
    error_log("Notifications fetch error: " . $e->getMessage());
    $notifications = [];
    $unread_notifications_count = 0;
}

// Handle mark as read action
if (isset($_POST['mark_notification_read']) && isset($_POST['notification_id'])) {
    $notification_id = $_POST['notification_id'];
    $stmt = $pdo->prepare("UPDATE ee_notifications SET is_read = 1 WHERE notification_id = ? AND (employee_id = ? OR employee_id IS NULL)");
    $stmt->execute([$notification_id, $employee_id]);
    header("Location: ".$_SERVER['PHP_SELF']);
    exit;
}

// Handle mark all as read
if (isset($_POST['mark_all_read'])) {
    $stmt = $pdo->prepare("UPDATE ee_notifications SET is_read = 1 WHERE (employee_id = ? OR employee_id IS NULL) AND is_read = 0");
    $stmt->execute([$employee_id]);
    header("Location: ".$_SERVER['PHP_SELF']);
    exit;
}

// --- SUBMIT GRIEVANCE ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_grievance'])) {
    $submitted_employee_id = isset($_POST['is_anonymous']) ? null : $employee_id;
    $category = $_POST['category'];
    $description = $_POST['description'];
    $is_anonymous = isset($_POST['is_anonymous']) ? 1 : 0;

    $stmt = $pdo->prepare("INSERT INTO ee_grievances (employee_id, category, description, is_anonymous) 
                           VALUES (?, ?, ?, ?)");
    $stmt->execute([$submitted_employee_id, $category, $description, $is_anonymous]);
    $grievance_id = $pdo->lastInsertId();

    // Create notification for the employee
    if (!$is_anonymous) {
        createEmployeeNotification($pdo, $employee_id, 'grievance', 'Grievance Submitted', 
            "Your {$category} grievance has been submitted successfully. Reference ID: #{$grievance_id}", $grievance_id);
    } else {
        createEmployeeNotification($pdo, $employee_id, 'grievance', 'Anonymous Grievance Submitted', 
            "Your anonymous {$category} grievance has been submitted. Reference ID: #{$grievance_id}", $grievance_id);
    }

    // Create system notification for HR (this would typically go to HR users)
    // createEmployeeNotification($pdo, null, 'grievance', 'New Grievance Received', 
    //     "A new {$category} grievance has been submitted" . ($is_anonymous ? " anonymously" : ""), $grievance_id);

    $success_message = "Grievance submitted successfully! Reference ID: #{$grievance_id}";
}

// --- FETCH GRIEVANCES FOR THIS EMPLOYEE WITH HR ASSIGNEE ---
$stmt = $pdo->prepare("SELECT g.*, 
                              CONCAT(h.first_name, ' ', h.last_name) as hr_assigned_name,
                              h.department as hr_department
                       FROM ee_grievances g
                       LEFT JOIN em_employee h ON g.assigned_to = h.employee_id
                       WHERE g.employee_id = ? OR (g.is_anonymous = 1 AND g.employee_id IS NULL)
                       ORDER BY g.created_at DESC");
$stmt->execute([$employee_id]);
$grievances = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Check for status updates and create notifications
foreach ($grievances as $grievance) {
    if ($grievance['status'] === 'resolved' && $grievance['employee_id'] == $employee_id) {
        // Check if we already notified about this resolution
        $check_stmt = $pdo->prepare("
            SELECT notification_id FROM ee_notifications 
            WHERE employee_id = ? AND type = 'grievance' AND related_id = ? 
            AND message LIKE '%resolved%'
        ");
        $check_stmt->execute([$employee_id, $grievance['grievance_id']]);
        
        if (!$check_stmt->fetch()) {
            createEmployeeNotification($pdo, $employee_id, 'grievance', 'Grievance Resolved!', 
                "Your {$grievance['category']} grievance (#{$grievance['grievance_id']}) has been resolved!", 
                $grievance['grievance_id']);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Grievance Portal</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="styles/grievances_employee.css">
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
            <li><a href="recognition_employee.php" class="menu-link"><i class="fa-solid fa-trophy"></i> Recognition & Rewards</a></li>
            <li><a href="grievances_employee.php" class="menu-link active"><i class="fa-solid fa-scale-balanced"></i> Submit Grievances</a></li>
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
                <i class="fa-solid fa-shield-halved"></i> Grievances Submission
            </h1>
    </div>
    
    <?php if (isset($success_message)): ?>
        <div class="success-message">
            <i class="fas fa-check-circle"></i> <?= $success_message ?>
        </div>
    <?php endif; ?>
    
    <div class="form-container">
        <h2>🗣️ Submit New Grievance</h2>
        <form method="POST" id="grievanceForm">
            <div class="form-group">
                <label for="category">Category:</label>
                <select name="category" id="category" required>
                    <option value="">-- Select Category --</option>
                    <option value="Harassment">Harassment</option>
                    <option value="Workplace Conflict">Workplace Conflict</option>
                    <option value="Salary Issue">Salary Issue</option>
                    <option value="Discrimination">Discrimination</option>
                    <option value="Work Environment">Work Environment</option>
                    <option value="Management Issues">Management Issues</option>
                    <option value="Other">Other</option>
                </select>
            </div>

            <div class="form-group">
                <label for="description">Description:</label>
                <textarea name="description" id="description" placeholder="Please provide detailed information about your grievance..." required></textarea>
            </div>

            <div class="checkbox-container">
                <input type="checkbox" name="is_anonymous" id="anonymous">
                <label for="anonymous">🕶️ Submit Anonymously (Your identity will be kept confidential)</label>
            </div>

            <button type="submit" name="submit_grievance" class="submit-btn">
                Submit Grievance
            </button>
        </form>
    </div>

    <div id="notification" class="notification"></div>
    
    <h2>📋 My Grievances</h2>
    
    <div class="table-container">
        <?php if (empty($grievances)): ?>
            <div class="empty-state">
                <h3>No Grievances Found</h3>
                <p>You haven't submitted any grievances yet. Use the form above to submit your first grievance.</p>
            </div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Category</th>
                        <th>Description</th>
                        <th>Status</th>
                        <th>Assigned HR</th>
                        <th>Submitted</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($grievances as $g): ?>
                    <tr>
                        <td class="grievance-id">#<?= htmlspecialchars($g['grievance_id']) ?></td>
                        <td><?= htmlspecialchars($g['category']) ?></td>
                        <td>
                            <div class="description-preview" title="<?= htmlspecialchars($g['description']) ?>">
                                <?= htmlspecialchars(substr($g['description'], 0, 80)) ?><?= strlen($g['description']) > 80 ? '...' : '' ?>
                            </div>
                        </td>
                        <td>
                            <span class="status <?= htmlspecialchars($g['status']) ?>">
                                <?= htmlspecialchars($g['status']) ?>
                            </span>
                        </td>
                        <td>
                            <?php if (!empty($g['hr_assigned_name'])): ?>
                                <div class="hr-assigned">
                                    <strong><?= htmlspecialchars($g['hr_assigned_name']) ?></strong>
                                    <?php if (!empty($g['hr_department'])): ?>
                                        <br><small><?= htmlspecialchars($g['hr_department']) ?></small>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <span class="not-assigned">Not assigned yet</span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars(date('M j, Y g:i A', strtotime($g['created_at']))) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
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
// Enhanced notification system
function showNotification(message, type = 'success') {
    const notification = document.getElementById('notification');
    notification.textContent = message;
    notification.className = `notification ${type}`;
    notification.classList.add('show');
    
    // Auto-hide after 5 seconds
    setTimeout(() => {
        notification.classList.remove('show');
    }, 5000);
}

// Check for resolved grievances and show notification
function checkUpdates() {
    const statuses = document.querySelectorAll(".status");
    let hasResolved = false;
    
    statuses.forEach(status => {
        if (status.textContent.trim().toLowerCase() === "resolved" && !hasResolved) {
            hasResolved = true;
            showNotification("🎉 Great news! One of your grievances has been resolved!", 'success');
        }
    });
}

// Form submission enhancement
document.getElementById('grievanceForm').addEventListener('submit', function(e) {
    const submitBtn = this.querySelector('.submit-btn');
    submitBtn.classList.add('loading');
    submitBtn.textContent = 'Submitting...';
});

// Check for updates when page loads
window.addEventListener('load', () => {
    checkUpdates();
    
    // Add some interactive feedback
    const inputs = document.querySelectorAll('input, select, textarea');
    inputs.forEach(input => {
        input.addEventListener('focus', function() {
            this.parentElement.style.transform = 'translateY(-2px)';
        });
        
        input.addEventListener('blur', function() {
            this.parentElement.style.transform = 'translateY(0)';
        });
    });
});

// Real-time character count for textarea
const textarea = document.getElementById('description');
if (textarea) {
    const charCount = document.createElement('div');
    charCount.style.cssText = `
        text-align: right; 
        font-size: 0.9rem; 
        color: var(--text-muted); 
        margin-top: 5px;
    `;
    textarea.parentElement.appendChild(charCount);
    
    textarea.addEventListener('input', function() {
        const count = this.value.length;
        charCount.textContent = `${count} characters`;
        
        if (count < 20) {
            charCount.style.color = 'var(--danger)';
        } else if (count < 50) {
            charCount.style.color = 'var(--warning)';
        } else {
            charCount.style.color = 'var(--success)';
        }
    });
    
    // Initialize character count
    textarea.dispatchEvent(new Event('input'));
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
});
</script>
</body>
</html>