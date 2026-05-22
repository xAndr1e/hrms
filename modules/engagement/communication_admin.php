<?php
include 'db.php';

session_start();
if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'admin') {
    header("Location: login.php");
    exit;
}
$username = $_SESSION['username'] ?? "Administrator";
$user_id = $_SESSION['user_id'] ?? "N/A";
$employee_id = $_SESSION['employee_id'] ?? "N/A";

// Function to get the admin employee ID from user_accounts
function getAdminEmployeeId($pdo, $user_id) {
    // Get the employee_id from user_accounts for the current admin user
    $stmt = $pdo->prepare("SELECT employee_id FROM user_accounts WHERE user_id = ?");
    $stmt->execute([$user_id]);
    
    if ($user = $stmt->fetch(PDO::FETCH_ASSOC)) {
        return $user['employee_id'];
    }
    
    // If no user account found, try to find any admin employee
    $stmt = $pdo->prepare("SELECT u.employee_id FROM user_accounts u 
                          JOIN em_employee e ON u.employee_id = e.employee_id 
                          WHERE e.position LIKE ? OR e.department = ? 
                          LIMIT 1");
    $stmt->execute(['%Admin%', 'HR/STAFF']);
    
    if ($admin = $stmt->fetch(PDO::FETCH_ASSOC)) {
        return $admin['employee_id'];
    }
    
    // If still no admin found, use the first employee
    $stmt = $pdo->query("SELECT employee_id FROM em_employee LIMIT 1");
    if ($employee = $stmt->fetch(PDO::FETCH_ASSOC)) {
        return $employee['employee_id'];
    }
    
    throw new Exception("No employee records found in the system.");
}

// Get the admin employee ID to use for database operations
$admin_employee_id = getAdminEmployeeId($pdo, $user_id);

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (isset($_POST['post_announcement'])) {
        $title = trim($_POST['title'] ?? '');
        $content = trim($_POST['content'] ?? '');

        if ($title !== '' && $content !== '') {
            $stmt = $pdo->prepare("INSERT INTO ee_announcements (title, content, created_by) VALUES (?, ?, ?)");
            $stmt->execute([$title, $content, $admin_employee_id]);
            $announcement_id = $pdo->lastInsertId();

            // Create notification for new announcement
            $notification_stmt = $pdo->prepare("
                INSERT INTO ee_notifications (type, title, message, related_id) 
                VALUES ('announcement', 'New Announcement', ?, ?)
            ");
            $notification_stmt->execute(["New announcement published: " . $title, $announcement_id]);

            if (!empty($_FILES['images']) && !empty($_FILES['images']['name'][0])) {
                $uploadDir = __DIR__ . '/uploads/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0777, true);

                $allowedMime = ['image/jpeg','image/png','image/gif','image/webp'];
                $maxBytes = 4 * 1024 * 1024; 

                foreach ($_FILES['images']['tmp_name'] as $i => $tmpName) {
                    $origName = basename($_FILES['images']['name'][$i]);
                    if (!is_uploaded_file($tmpName)) continue;

                    $finfo = finfo_open(FILEINFO_MIME_TYPE);
                    $mime = finfo_file($finfo, $tmpName);
                    finfo_close($finfo);

                    if (!in_array($mime, $allowedMime)) continue;
                    if (filesize($tmpName) > $maxBytes) continue;

                    $ext = pathinfo($origName, PATHINFO_EXTENSION);
                    $safeName = time() . '_' . bin2hex(random_bytes(6)) . '.' . $ext;
                    $target = $uploadDir . $safeName;

                    if (move_uploaded_file($tmpName, $target)) {
                        $relPath = 'uploads/' . $safeName;
                        $stmtF = $pdo->prepare("INSERT INTO ee_announcement_files (announcement_id, file_path) VALUES (?, ?)");
                        $stmtF->execute([$announcement_id, $relPath]);
                    }
                }
            }
        }

        header("Location: communication_admin.php");
        exit;
    }

    if (isset($_POST['delete_comment'])) {
        $comment_id = (int)($_POST['comment_id'] ?? 0);
        if ($comment_id > 0) {
            $stmt = $pdo->prepare("DELETE FROM ee_comments WHERE comment_id = ?");
            $stmt->execute([$comment_id]);
        }
        header("Location: communication_admin.php");
        exit;
    }

    if (isset($_POST['send_notification'])) {
        $text = trim($_POST['notification_text'] ?? '');
        if ($text !== '') {
            // Create notification for broadcast message
            $notification_stmt = $pdo->prepare("
                INSERT INTO ee_notifications (type, title, message) 
                VALUES ('broadcast', 'Broadcast Message', ?)
            ");
            $notification_stmt->execute([$text]);

            // fetch employees (excluding the admin employee)
            $emps = $pdo->query("SELECT employee_id FROM em_employee WHERE employee_id != " . (int)$admin_employee_id)->fetchAll();
            $stmtIns = $pdo->prepare("INSERT INTO ee_messages (sender_id, receiver_id, content) VALUES (?, ?, ?)");
            foreach ($emps as $e) {
                $receiver = (int)$e['employee_id'];
                $stmtIns->execute([$admin_employee_id, $receiver, $text]);
            }
        }
        header("Location: communication_admin.php");
        exit;
    }

    if (isset($_POST['delete_announcement'])) {
        $aid = (int)($_POST['announcement_id'] ?? 0);
        if ($aid > 0) {
            $stmt = $pdo->prepare("DELETE FROM ee_announcements WHERE announcement_id = ?");
            $stmt->execute([$aid]);
        }
        header("Location: communication_admin.php");
        exit;
    }
}

$annStmt = $pdo->query("
    SELECT a.*, CONCAT(e.first_name,' ',e.last_name) AS author
    FROM ee_announcements a
    LEFT JOIN em_employee e ON a.created_by = e.employee_id
    ORDER BY a.created_at DESC
");
$announcements = $annStmt->fetchAll();

$files = [];
$comments = [];
$annIds = array_column($announcements, 'announcement_id');
if ($annIds) {
    $in = str_repeat('?,', count($annIds)-1) . '?';
    $fstmt = $pdo->prepare("SELECT announcement_id, file_path FROM ee_announcement_files WHERE announcement_id IN ($in) ORDER BY uploaded_at ASC");
    $fstmt->execute($annIds);
    foreach ($fstmt->fetchAll() as $r) {
        $files[$r['announcement_id']][] = $r['file_path'];
    }

    $cstmt = $pdo->prepare("
        SELECT c.*, CONCAT(e.first_name,' ',e.last_name) AS commenter
        FROM ee_comments c
        LEFT JOIN em_employee e ON c.employee_id = e.employee_id
        WHERE c.announcement_id IN ($in)
        ORDER BY c.created_at ASC
    ");
    $cstmt->execute($annIds);
    foreach ($cstmt->fetchAll() as $r) {
        $comments[$r['announcement_id']][] = $r;
    }
}

function getNotificationIcon($type) {
    $icons = [
        'grievance' => 'exclamation-triangle',
        'nomination' => 'trophy',
        'survey' => 'poll',
        'post' => 'users',
        'announcement' => 'bullhorn',
        'broadcast' => 'broadcast-tower'
    ];
    return $icons[$type] ?? 'bell';
}
?>

<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Admin Communication Portal</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
<link rel="stylesheet" href="styles/communication_admin.css">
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
        <li><a href="recognition_admin.php" class="menu-link"><i class="fa-solid fa-trophy"></i> Recognition & Rewards</a></li>
        <li><a href="grievances_admin.php" class="menu-link"><i class="fa-solid fa-scale-balanced"></i> Grievance Management</a></li>
        <li><a href="communication_admin.php" class="menu-link active"><i class="fa-solid fa-bullhorn"></i> Communication Portal</a></li>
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
        <div class="module-header">
            <h1 class="page-title">
                <i class="fa-solid fa-bullhorn"></i> Communication Admin Portal
            </h1>
        </div>

        <!-- Post Announcement Card -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-bullhorn"></i>
                <h2>Post Announcement</h2>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label class="form-label">Title</label>
                    <input type="text" name="title" class="form-control" placeholder="Enter announcement title..." required>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Content</label>
                    <textarea name="content" class="form-control" placeholder="Write your announcement content..." required></textarea>
                </div>
                
                <div class="form-group">
                    <label class="form-label">Images (Optional)</label>
                    <div class="file-input">
                        <input type="file" name="images[]" multiple accept="image/*">
                        <div class="file-input-label">
                            <i class="fas fa-cloud-upload-alt"></i>
                            <span>Click to upload images or drag and drop</span>
                        </div>
                    </div>
                    <div class="form-note">
                        <i class="fas fa-info-circle"></i>
                        Supported formats: JPG, PNG, GIF, WebP. Max 4MB per image.
                    </div>
                </div>
                
                <button type="submit" name="post_announcement" class="btn btn-primary">
                    <i class="fas fa-paper-plane"></i>
                    Publish Announcement
                </button>
            </form>
        </div>

        <!-- Send Notification Card -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-bell"></i>
                <h2>Broadcast Notification</h2>
            </div>
            <form method="POST">
                <div class="form-group">
                    <label class="form-label">Message</label>
                    <textarea name="notification_text" class="form-control" placeholder="Enter notification message..." required></textarea>
                </div>
                
                <button type="submit" name="send_notification" class="btn btn-primary">
                    <i class="fas fa-broadcast-tower"></i>
                    Send to All Employees
                </button>
            </form>
        </div>

        <!-- Announcements Management -->
        <div class="card">
            <div class="card-header">
                <i class="fas fa-newspaper"></i>
                <h2>Manage Announcements</h2>
            </div>
            
            <?php if (empty($announcements)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <p>No announcements have been posted yet.</p>
                </div>
            <?php else: ?>
                <?php foreach ($announcements as $a): ?>
                    <div class="announcement">
                        <div class="announcement-header">
                            <div>
                                <div class="announcement-title"><?= htmlspecialchars($a['title']) ?></div>
                                <div class="announcement-meta">
                                    <span><i class="fas fa-user"></i> <?= htmlspecialchars($a['author'] ?? 'Unknown') ?></span>
                                    <span><i class="fas fa-calendar"></i> <?= $a['created_at'] ?></span>
                                </div>
                            </div>
                            <form method="POST" onsubmit="return confirm('Are you sure you want to delete this announcement? This will also remove all associated comments and files.');">
                                <input type="hidden" name="announcement_id" value="<?= (int)$a['announcement_id'] ?>">
                                <button type="submit" name="delete_announcement" class="btn btn-danger">
                                    <i class="fas fa-trash"></i>
                                    Delete
                                </button>
                            </form>
                        </div>

                        <div class="announcement-content">
                            <?= nl2br(htmlspecialchars($a['content'])) ?>
                        </div>

                        <!-- Images -->
                        <?php if (!empty($files[$a['announcement_id']])): ?>
                            <div class="announcement-images">
                                <?php foreach ($files[$a['announcement_id']] as $fp): ?>
                                    <img src="<?= htmlspecialchars($fp) ?>" class="announcement-image" alt="Announcement image">
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Comments Section -->
                        <div class="comments-section">
                            <div class="comments-header">
                                <i class="fas fa-comments"></i>
                                <span>Comments (<?= count($comments[$a['announcement_id']] ?? []) ?>)</span>
                            </div>
                            
                            <?php if (empty($comments[$a['announcement_id']])): ?>
                                <div class="empty-state">
                                    <i class="fas fa-comment-slash"></i>
                                    <p>No comments yet.</p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($comments[$a['announcement_id']] as $c): ?>
                                    <div class="comment">
                                        <div class="comment-header">
                                            <div>
                                                <div class="comment-author"><?= htmlspecialchars($c['commenter'] ?? 'User') ?></div>
                                                <div class="comment-date"><?= $c['created_at'] ?></div>
                                            </div>
                                            <form method="POST" onsubmit="return confirm('Are you sure you want to delete this comment?');">
                                                <input type="hidden" name="comment_id" value="<?= (int)$c['comment_id'] ?>">
                                                <button type="submit" name="delete_comment" class="btn btn-danger">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                        <div class="comment-content">
                                            <?= nl2br(htmlspecialchars($c['comment_text'])) ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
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