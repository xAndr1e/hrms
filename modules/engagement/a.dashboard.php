<?php
include 'db.php';

session_start();
if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'admin') {
    header("Location: login.php");
    exit;
}
$username = $_SESSION['username'] ?? "Administrator";
$employee_id = $_SESSION['employee_id'] ?? "";

// Get statistics
$stats = [
    'total_surveys' => $pdo->query("SELECT COUNT(*) FROM ee_surveys")->fetchColumn(),
    'pending_responses' => $pdo->query("SELECT COUNT(DISTINCT survey_id) FROM ee_survey_responses")->fetchColumn(),
    'total_nominations' => $pdo->query("SELECT COUNT(*) FROM ee_recognition_nominations WHERE status='pending'")->fetchColumn(),
    'active_employees' => $pdo->query("SELECT COUNT(*) FROM ee_employee_points WHERE total_points > 0")->fetchColumn(),
    'open_grievances' => $pdo->query("SELECT COUNT(*) FROM ee_grievances WHERE status='open'")->fetchColumn(),
    'in_review_grievances' => $pdo->query("SELECT COUNT(*) FROM ee_grievances WHERE status='in_review'")->fetchColumn(),
    'total_announcements' => $pdo->query("SELECT COUNT(*) FROM ee_announcements")->fetchColumn(),
    'total_posts' => $pdo->query("SELECT COUNT(*) FROM ee_posts")->fetchColumn(),
    'total_comments' => $pdo->query("SELECT COUNT(*) FROM ee_post_comments")->fetchColumn(),
    'active_rewards' => $pdo->query("SELECT COUNT(*) FROM ee_rewards WHERE status='active'")->fetchColumn(),
];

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

// Get recent activities
$recent_surveys = $pdo->query("SELECT title, created_at FROM ee_surveys ORDER BY created_at DESC LIMIT 5")->fetchAll();
$recent_grievances = $pdo->query("SELECT category, status, created_at FROM ee_grievances ORDER BY created_at DESC LIMIT 5")->fetchAll();
$recent_nominations = $pdo->query("SELECT nominee_name, nominator_name, created_at FROM ee_recognition_nominations ORDER BY created_at DESC LIMIT 5")->fetchAll();
$recent_posts = $pdo->query("
    SELECT ee_posts.content, ee_posts.created_at, CONCAT(em_employee.first_name, ' ', em_employee.last_name) AS author
    FROM ee_posts
    JOIN em_employee ON ee_posts.author_id = em_employee.employee_id
    ORDER BY ee_posts.created_at DESC LIMIT 5
")->fetchAll();

// Get all recent employee posts for the bottom section
$employee_posts = $pdo->query("
    SELECT 
        ee_posts.post_id,
        ee_posts.title,
        ee_posts.content,
        ee_posts.is_featured,
        ee_posts.created_at,
        ee_posts.updated_at,
        CONCAT(em_employee.first_name, ' ', em_employee.last_name) AS author_name,
        em_employee.employee_id,
        (SELECT COUNT(*) FROM ee_post_comments WHERE ee_post_comments.post_id = ee_posts.post_id) as comment_count,
        (SELECT COUNT(*) FROM ee_post_likes WHERE ee_post_likes.post_id = ee_posts.post_id) as like_count
    FROM ee_posts
    JOIN em_employee ON ee_posts.author_id = em_employee.employee_id
    WHERE em_employee.status != 'Archived'
    ORDER BY ee_posts.created_at DESC
    LIMIT 15
")->fetchAll(PDO::FETCH_ASSOC);

// Get images for posts
$images = $pdo->query("SELECT * FROM ee_post_files")->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Admin Dashboard</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="styles/a.dashboard.css">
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
        <li><a href="a.dashboard.php" class="menu-link active"><i class="fa-solid fa-gauge-high"></i> Dashboard Overview</a></li>
        <li><a href="surveys_admin.php" class="menu-link"><i class="fa-solid fa-square-poll-vertical"></i> Survey Management</a></li>
        <li><a href="feedback.php" class="menu-link"><i class="fa-solid fa-chart-line"></i> Survey Analytics</a></li>
        <li><a href="recognition_admin.php" class="menu-link"><i class="fa-solid fa-trophy"></i> Recognition & Rewards</a></li>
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

<!-- Main Content -->
<main class="main-content">
    <div class="content">
        <!-- Dashboard Overview Section -->
        <div class="section active" id="overview">
            <!-- Dashboard Overview Header -->
            <div class="dashboard-header">
                <h1><i class="fas fa-tachometer-alt"></i> Dashboard Overview</h1>
                <p>Welcome back, <?= htmlspecialchars($username) ?>! Here's what's happening in your organization.</p>
            </div>

            <!-- Statistics Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-poll"></i></div>
                    <div class="stat-number"><?= $stats['total_surveys'] ?></div>
                    <div class="stat-label">Total Surveys</div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-award"></i></div>
                    <div class="stat-number"><?= $stats['total_nominations'] ?></div>
                    <div class="stat-label">Pending Nominations</div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-exclamation-triangle"></i></div>
                    <div class="stat-number"><?= $stats['open_grievances'] ?></div>
                    <div class="stat-label">Open Grievances</div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                    <div class="stat-number"><?= $stats['active_employees'] ?></div>
                    <div class="stat-label">Active Employees</div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-bullhorn"></i></div>
                    <div class="stat-number"><?= $stats['total_announcements'] ?></div>
                    <div class="stat-label">Announcements</div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-comments"></i></div>
                    <div class="stat-number"><?= $stats['total_posts'] ?></div>
                    <div class="stat-label">Social Posts</div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-search"></i></div>
                    <div class="stat-number"><?= $stats['in_review_grievances'] ?></div>
                    <div class="stat-label">Grievances In Review</div>
                </div>

                <div class="stat-card">
                    <div class="stat-icon"><i class="fas fa-gift"></i></div>
                    <div class="stat-number"><?= $stats['active_rewards'] ?></div>
                    <div class="stat-label">Active Rewards</div>
                </div>
            </div>

            <!-- Recent Activities Grid -->
            <div class="recent-activities">
                <!-- Recent Surveys -->
                <div class="activity-card">
                    <h3><i class="fas fa-poll"></i> Recent Surveys</h3>
                    <?php if (empty($recent_surveys)): ?>
                        <div class="empty-state">No surveys created yet</div>
                    <?php else: ?>
                        <ul class="activity-list">
                            <?php foreach ($recent_surveys as $survey): ?>
                                <li class="activity-item">
                                    <div class="activity-title"><?= htmlspecialchars($survey['title']) ?></div>
                                    <div class="activity-meta">
                                        <i class="fas fa-calendar"></i>
                                        <?= date('M j, Y', strtotime($survey['created_at'])) ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <!-- Recent Grievances -->
                <div class="activity-card">
                    <h3><i class="fas fa-exclamation-circle"></i> Recent Grievances</h3>
                    <?php if (empty($recent_grievances)): ?>
                        <div class="empty-state">No grievances submitted</div>
                    <?php else: ?>
                        <ul class="activity-list">
                            <?php foreach ($recent_grievances as $grievance): ?>
                                <li class="activity-item">
                                    <div class="activity-title">
                                        <span><?= htmlspecialchars($grievance['category']) ?></span>
                                        <span class="status-badge status-<?= htmlspecialchars($grievance['status']) ?>">
                                            <?= htmlspecialchars($grievance['status']) ?>
                                        </span>
                                    </div>
                                    <div class="activity-meta">
                                        <i class="fas fa-calendar"></i>
                                        <?= date('M j, Y', strtotime($grievance['created_at'])) ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <!-- Recent Nominations -->
                <div class="activity-card">
                    <h3><i class="fas fa-star"></i> Recent Nominations</h3>
                    <?php if (empty($recent_nominations)): ?>
                        <div class="empty-state">No nominations submitted</div>
                    <?php else: ?>
                        <ul class="activity-list">
                            <?php foreach ($recent_nominations as $nomination): ?>
                                <li class="activity-item">
                                    <div class="activity-title">
                                        <?= htmlspecialchars($nomination['nominator_name']) ?> nominated 
                                        <?= htmlspecialchars($nomination['nominee_name']) ?>
                                    </div>
                                    <div class="activity-meta">
                                        <i class="fas fa-calendar"></i>
                                        <?= date('M j, Y', strtotime($nomination['created_at'])) ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>

                <!-- Recent Social Posts -->
                <div class="activity-card">
                    <h3><i class="fas fa-comments"></i> Recent Posts</h3>
                    <?php if (empty($recent_posts)): ?>
                        <div class="empty-state">No posts published</div>
                    <?php else: ?>
                        <ul class="activity-list">
                            <?php foreach ($recent_posts as $post): ?>
                                <li class="activity-item">
                                    <div class="activity-title">
                                        <span><?= htmlspecialchars($post['author']) ?></span>
                                        <span class="status-badge status-completed">Posted</span>
                                    </div>
                                    <div class="activity-meta">
                                        <?= htmlspecialchars(substr($post['content'], 0, 60)) ?>...
                                    </div>
                                    <div class="activity-meta">
                                        <i class="fas fa-calendar"></i>
                                        <?= date('M j, Y', strtotime($post['created_at'])) ?>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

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
                <button type="submit" name="mark_all_read" class="btn btn-secondary">Mark All as Read</button>
            </form>
        <?php endif; ?>
        <button class="btn btn-primary" id="view-all-notifications">View All Notifications</button>
    </div>
</div>

<!-- Modal Overlay -->
<div class="modal-overlay" id="notification-modal-overlay"></div>

<script>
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

// Add hover effects for activity cards
document.addEventListener('DOMContentLoaded', function() {
    const activityCards = document.querySelectorAll('.activity-card');
    
    activityCards.forEach(card => {
        card.addEventListener('mouseenter', function() {
            this.style.transform = 'translateY(-3px)';
        });
        
        card.addEventListener('mouseleave', function() {
            this.style.transform = 'translateY(0)';
        });
    });
});
</script>
</body>
</html>

<?php
function getNotificationIcon($type) {
    $icons = [
        'grievance' => 'exclamation-triangle',
        'nomination' => 'trophy',
        'survey' => 'poll',
        'post' => 'users'
    ];
    return $icons[$type] ?? 'bell';
}
?>