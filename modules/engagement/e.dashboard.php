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

// NOTIFICATION SYSTEM SETUP - CORRECTED
try {
    $notifications_stmt = $pdo->prepare("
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
    ");
    $notifications_stmt->execute([$employee_id]);
    $notifications = $notifications_stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $unread_stmt = $pdo->prepare("SELECT COUNT(*) FROM ee_notifications WHERE (employee_id = ? OR employee_id IS NULL) AND is_read = 0");
    $unread_stmt->execute([$employee_id]);
    $unread_notifications_count = $unread_stmt->fetchColumn();
    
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

/**
 * Get notification icon based on type
 */
function getNotificationIcon($type) {
    $icons = [
        'grievance' => 'exclamation-triangle',
        'nomination' => 'trophy',
        'survey' => 'poll',
        'post' => 'users',
        'announcement' => 'bullhorn',
        'message' => 'envelope',
        'recognition' => 'award',
        'reward' => 'gift',
        'system' => 'cog'
    ];
    return $icons[$type] ?? 'bell';
}

// Fetch counts from database
$pending_surveys = 0;
$recognition_points = 0;
$active_grievances = 0;
$unread_messages = 0;

try {
    // Count pending surveys (surveys not submitted by this employee)
    $survey_query = "
        SELECT COUNT(*) as count 
        FROM ee_surveys s 
        WHERE s.survey_id NOT IN (
            SELECT survey_id 
            FROM ee_survey_submissions 
            WHERE employee_id = ?
        )
        AND (s.scheduled_date IS NULL OR s.scheduled_date <= CURDATE())
    ";
    $stmt = $pdo->prepare($survey_query);
    $stmt->execute([$employee_id]);
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $pending_surveys = $row['count'];
    }
    $stmt->closeCursor();

    // Count recognition points (sum of approved recognitions for this employee)
    $recognition_query = "
        SELECT COALESCE(SUM(points), 0) as total_points 
        FROM ee_recognitions 
        WHERE receiver_id = ? AND status = 'approved'
    ";
    $stmt = $pdo->prepare($recognition_query);
    $stmt->execute([$employee_id]);
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $recognition_points = $row['total_points'];
    }
    $stmt->closeCursor();

    // Count active grievances (grievances submitted by this employee that are not resolved)
    $grievance_query = "
        SELECT COUNT(*) as count 
        FROM ee_grievances 
        WHERE employee_id = ? AND status != 'resolved'
    ";
    $stmt = $pdo->prepare($grievance_query);
    $stmt->execute([$employee_id]);
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $active_grievances = $row['count'];
    }
    $stmt->closeCursor();

    // Count unread messages (messages where this employee is the receiver and not read)
    $messages_query = "
        SELECT COUNT(*) as count 
        FROM ee_messages 
        WHERE receiver_id = ? AND is_read = 0
    ";
    $stmt = $pdo->prepare($messages_query);
    $stmt->execute([$employee_id]);
    if ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $unread_messages = $row['count'];
    }
    $stmt->closeCursor();

} catch (Exception $e) {
    // Log error but don't show to user for security
    error_log("Dashboard count error: " . $e->getMessage());
}

// Fetch recent announcements
$recent_announcements = [];
try {
    $announcement_query = "
        SELECT a.title, a.content, a.created_at, 
               e.first_name, e.last_name
        FROM ee_announcements a
        LEFT JOIN em_employee e ON a.created_by = e.employee_id
        ORDER BY a.created_at DESC 
        LIMIT 5
    ";
    $stmt = $pdo->query($announcement_query);
    if ($stmt) {
        $recent_announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log("Announcements fetch error: " . $e->getMessage());
}

// Fetch recent posts from admin and other employees
$recent_posts = [];
try {
    $posts_query = "
        SELECT p.post_id, p.title, p.content, p.created_at, p.is_featured,
               e.first_name, e.last_name, e.employee_id
        FROM ee_posts p
        JOIN em_employee e ON p.author_id = e.employee_id
        ORDER BY p.is_featured DESC, p.created_at DESC 
        LIMIT 10
    ";
    $stmt = $pdo->query($posts_query);
    if ($stmt) {
        $recent_posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Exception $e) {
    error_log("Posts fetch error: " . $e->getMessage());
}

// Fetch recent surveys
$recent_surveys = [];
try {
    $survey_query = "
        SELECT s.survey_id, s.title, s.description, s.created_at,
               CASE WHEN ss.submission_id IS NOT NULL THEN 1 ELSE 0 END as completed
        FROM ee_surveys s
        LEFT JOIN ee_survey_submissions ss ON s.survey_id = ss.survey_id AND ss.employee_id = ?
        WHERE s.scheduled_date IS NULL OR s.scheduled_date <= CURDATE()
        ORDER BY s.created_at DESC 
        LIMIT 3
    ";
    $stmt = $pdo->prepare($survey_query);
    $stmt->execute([$employee_id]);
    $recent_surveys = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
} catch (Exception $e) {
    error_log("Recent surveys fetch error: " . $e->getMessage());
}

// Fetch recent grievances
$recent_grievances = [];
try {
    $grievance_query = "
        SELECT grievance_id, category, description, status, created_at
        FROM ee_grievances 
        WHERE employee_id = ?
        ORDER BY created_at DESC 
        LIMIT 3
    ";
    $stmt = $pdo->prepare($grievance_query);
    $stmt->execute([$employee_id]);
    $recent_grievances = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
} catch (Exception $e) {
    error_log("Recent grievances fetch error: " . $e->getMessage());
}

// Fetch recent messages
$recent_messages = [];
try {
    $message_query = "
        SELECT m.message_id, m.content, m.is_read, m.created_at,
               e.first_name, e.last_name
        FROM ee_messages m
        JOIN em_employee e ON m.sender_id = e.employee_id
        WHERE m.receiver_id = ?
        ORDER BY m.created_at DESC 
        LIMIT 3
    ";
    $stmt = $pdo->prepare($message_query);
    $stmt->execute([$employee_id]);
    $recent_messages = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
} catch (Exception $e) {
    error_log("Recent messages fetch error: " . $e->getMessage());
}

// Fetch recent recognitions
$recent_recognitions = [];
try {
    $recognition_query = "
        SELECT r.message, r.points, r.badge, r.created_at, r.status,
               e.first_name, e.last_name
        FROM ee_recognitions r
        JOIN em_employee e ON r.giver_id = e.employee_id
        WHERE r.receiver_id = ?
        ORDER BY r.created_at DESC 
        LIMIT 3
    ";
    $stmt = $pdo->prepare($recognition_query);
    $stmt->execute([$employee_id]);
    $recent_recognitions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $stmt->closeCursor();
} catch (Exception $e) {
    error_log("Recent recognitions fetch error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Employee Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="styles/e.dashboard.css">
</head>
<body>
    
<div class="dashboard-container">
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
            <li><a href="e.dashboard.php" class="menu-link active" data-section="overview"><i class="fa-solid fa-gauge-high"></i> Dashboard Overview</a></li>
            <li><a href="surveys_employee.php" class="menu-link"><i class="fa-solid fa-square-poll-vertical"></i> Participate in Surveys</a></li>
            <li><a href="recognition_employee.php" class="menu-link"><i class="fa-solid fa-trophy"></i> Recognition & Rewards</a></li>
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

    <!-- Main Content -->
    <main class="main-content">
        <div class="content">
            <!-- Overview Section -->
            <div class="section active" id="overview">
                <div class="dashboard-header">
                    <h1><i class="fas fa-tachometer-alt"></i> Dashboard Overview</h1>
                    <p>Welcome back, <?= htmlspecialchars($username) ?>! Here's what's happening in your organization.</p>
                </div>
                <!-- Recent Activities Section - Moved to Top -->
                <div class="recent-activities">
                    <!-- Quick Stats Cards -->
                    <div class="activity-card">
                        <h4>📈 Quick Stats</h4>
                        <div class="quick-stats">
                            <div class="quick-stat-item">
                                <div class="quick-stat-number"><?= $pending_surveys ?></div>
                                <div class="quick-stat-label">Pending Surveys</div>
                            </div>
                            <div class="quick-stat-item">
                                <div class="quick-stat-number"><?= $recognition_points ?></div>
                                <div class="quick-stat-label">Recognition Points</div>
                            </div>
                            <div class="quick-stat-item">
                                <div class="quick-stat-number"><?= $active_grievances ?></div>
                                <div class="quick-stat-label">Active Grievances</div>
                            </div>
                            <div class="quick-stat-item">
                                <div class="quick-stat-number"><?= $unread_messages ?></div>
                                <div class="quick-stat-label">Unread Messages</div>
                            </div>
                        </div>
                    </div>

                    <!-- Recent Surveys -->
                    <div class="activity-card">
                        <h4>📋 Your Surveys</h4>
                        <?php if (!empty($recent_surveys)): ?>
                            <?php foreach ($recent_surveys as $survey): ?>
                                <div class="activity-item">
                                    <div class="activity-title"><?= htmlspecialchars($survey['title']) ?></div>
                                    <div class="activity-meta">
                                        <?= date('M j, Y', strtotime($survey['created_at'])) ?>
                                        <span class="status-badge <?= $survey['completed'] ? 'status-completed' : 'status-pending' ?>">
                                            <?= $survey['completed'] ? 'Completed' : 'Pending' ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="activity-item">
                                <div class="activity-meta">No surveys available</div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Recent Recognitions -->
                    <div class="activity-card">
                        <h4>⭐ Your Recognitions</h4>
                        <?php if (!empty($recent_recognitions)): ?>
                            <?php foreach ($recent_recognitions as $recognition): ?>
                                <div class="activity-item">
                                    <?php if (!empty($recognition['badge'])): ?>
                                        <div class="badge-icon">🏅 <?= htmlspecialchars($recognition['badge']) ?></div>
                                    <?php endif; ?>
                                    <div class="activity-title">
                                        From: <?= htmlspecialchars($recognition['first_name'] . ' ' . $recognition['last_name']) ?>
                                    </div>
                                    <div class="activity-description">
                                        "<?= htmlspecialchars($recognition['message']) ?>"
                                    </div>
                                    <div class="activity-meta">
                                        <?= date('M j, Y', strtotime($recognition['created_at'])) ?>
                                        <?php if ($recognition['points'] > 0): ?>
                                            <span class="points-badge">+<?= $recognition['points'] ?> pts</span>
                                        <?php endif; ?>
                                        <span class="status-badge status-<?= $recognition['status'] ?>">
                                            <?= ucfirst($recognition['status']) ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="activity-item">
                                <div class="activity-meta">No recognitions yet</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Announcements and Posts Section - Middle -->
                <div class="posts-section">
                    <!-- Announcements -->
                    <div class="card">
                        <h3>📢 Company Announcements</h3>
                        <?php if (!empty($recent_announcements)): ?>
                            <?php foreach ($recent_announcements as $announcement): ?>
                                <div class="post-item">
                                    <div class="post-header">
                                        <div class="post-title"><?= htmlspecialchars($announcement['title']) ?></div>
                                        <div class="post-date"><?= date('M j, Y g:i A', strtotime($announcement['created_at'])) ?></div>
                                    </div>
                                    <div class="post-content">
                                        <?= nl2br(htmlspecialchars($announcement['content'])) ?>
                                    </div>
                                    <div class="post-author">
                                        Posted by: <?= htmlspecialchars($announcement['first_name'] . ' ' . $announcement['last_name']) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="no-content">
                                No announcements at the moment.
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Employee Posts -->
                    <div class="card">
                        <h3>💬 Community Posts</h3>
                        <?php if (!empty($recent_posts)): ?>
                            <?php foreach ($recent_posts as $post): ?>
                                <div class="post-item <?= $post['is_featured'] ? 'featured-post' : '' ?>">
                                    <?php if ($post['is_featured']): ?>
                                        <div class="featured-badge">⭐ Featured</div>
                                    <?php endif; ?>
                                    <div class="post-header">
                                        <div class="post-title"><?= htmlspecialchars($post['title']) ?></div>
                                        <div class="post-date"><?= date('M j, Y g:i A', strtotime($post['created_at'])) ?></div>
                                    </div>
                                    <div class="post-content">
                                        <?= nl2br(htmlspecialchars(substr($post['content'], 0, 300))) . (strlen($post['content']) > 300 ? '...' : '') ?>
                                    </div>
                                    <div class="post-author">
                                        Posted by: <?= htmlspecialchars($post['first_name'] . ' ' . $post['last_name']) ?>
                                        <?php if ($post['employee_id'] == $employee_id): ?>
                                            <span class="your-post-badge">Your Post</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="no-content">
                                No posts yet. Be the first to share something!
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Recent Messages & Grievances Section -->
                <div class="recent-activities">
                    <!-- Recent Messages -->
                    <div class="activity-card">
                        <h4>📫 Recent Messages</h4>
                        <?php if (!empty($recent_messages)): ?>
                            <?php foreach ($recent_messages as $message): ?>
                                <div class="activity-item <?= !$message['is_read'] ? 'message-unread' : '' ?>">
                                    <div class="activity-title">
                                        From: <?= htmlspecialchars($message['first_name'] . ' ' . $message['last_name']) ?>
                                    </div>
                                    <div class="activity-description">
                                        <?= htmlspecialchars(substr($message['content'], 0, 100)) . (strlen($message['content']) > 100 ? '...' : '') ?>
                                    </div>
                                    <div class="activity-meta">
                                        <?= date('M j, Y g:i A', strtotime($message['created_at'])) ?>
                                        <?php if (!$message['is_read']): ?>
                                            <span class="status-badge status-pending">Unread</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="activity-item">
                                <div class="activity-meta">No messages</div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- Recent Grievances -->
                    <div class="activity-card">
                        <h4>⚖️ Your Grievances</h4>
                        <?php if (!empty($recent_grievances)): ?>
                            <?php foreach ($recent_grievances as $grievance): ?>
                                <div class="activity-item">
                                    <div class="activity-title"><?= htmlspecialchars($grievance['category']) ?></div>
                                    <div class="activity-description">
                                        <?= htmlspecialchars(substr($grievance['description'], 0, 100)) . (strlen($grievance['description']) > 100 ? '...' : '') ?>
                                    </div>
                                    <div class="activity-meta">
                                        <?= date('M j, Y', strtotime($grievance['created_at'])) ?>
                                        <span class="status-badge status-<?= $grievance['status'] ?>">
                                            <?= ucfirst(str_replace('_', ' ', $grievance['status'])) ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <div class="activity-item">
                                <div class="activity-meta">No grievances submitted</div>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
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
document.addEventListener('DOMContentLoaded', function() {
    const menuLinks = document.querySelectorAll('.menu-link');
    const sections = document.querySelectorAll('.section');

    menuLinks.forEach(link => {
        link.addEventListener('click', function(e) {
            // Only handle section switching for links with data-section attribute
            const sectionId = this.getAttribute('data-section');
            
            if (sectionId) {
                // This is an internal section link - prevent default and switch sections
                e.preventDefault();
                
                // Remove active class from all links and sections
                menuLinks.forEach(l => l.classList.remove('active'));
                sections.forEach(s => s.classList.remove('active'));
                
                // Add active class to clicked link
                this.classList.add('active');
                
                // Show corresponding section
                document.getElementById(sectionId).classList.add('active');
                
                // Smooth scroll to top of content
                window.scrollTo({ top: 0, behavior: 'smooth' });
            }
            // If no data-section attribute, allow normal navigation to other pages
        });
    });

    // Notification Modal Functionality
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