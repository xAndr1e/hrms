<?php
include "db.php";
session_start();

if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'employee') {
    header("Location: login.php");
    exit;
}
$username = $_SESSION['username'] ?? "Employee";
$user_id = $_SESSION['user_id'] ?? "N/A";
$employee_id = $_SESSION['employee_id'] ?? null;
$recognition_points = $_SESSION['recognition_points'] ?? 0;

// NOTIFICATION SYSTEM SETUP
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

/**
 * Create a new notification for an employee
 */
function createEmployeeNotification($pdo, $employee_id, $type, $title, $message, $related_id = null) {
    $stmt = $pdo->prepare("
        INSERT INTO ee_notifications (employee_id, type, title, message, related_id) 
        VALUES (?, ?, ?, ?, ?)
    ");
    $stmt->execute([$employee_id, $type, $title, $message, $related_id]);
    return $pdo->lastInsertId();
}

// Handle post deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_post'])) {
    $post_id = (int)$_POST['post_id'];
    
    // Verify ownership
    $stmt = $pdo->prepare("SELECT author_id FROM ee_posts WHERE post_id = ?");
    $stmt->execute([$post_id]);
    $post = $stmt->fetch();
    
    if ($post && $post['author_id'] == $employee_id) {
        // Delete associated files first
        $stmt = $pdo->prepare("SELECT file_path FROM ee_post_files WHERE post_id = ?");
        $stmt->execute([$post_id]);
        $files = $stmt->fetchAll();
        
        foreach ($files as $file) {
            if (file_exists($file['file_path'])) {
                unlink($file['file_path']);
            }
        }
        
        // Delete file records
        $stmt = $pdo->prepare("DELETE FROM ee_post_files WHERE post_id = ?");
        $stmt->execute([$post_id]);
        
        // Delete the post
        $stmt = $pdo->prepare("DELETE FROM ee_posts WHERE post_id = ?");
        $stmt->execute([$post_id]);

        // Create notification for post deletion
        createEmployeeNotification($pdo, $employee_id, 'post', 'Post Deleted', 
            'Your post has been successfully deleted.');
    }
    
    header("Location: social_employee.php");
    exit;
}

// Handle post update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_post'])) {
    $post_id = (int)$_POST['post_id'];
    $content = $_POST['content'];
    
    // Verify ownership
    $stmt = $pdo->prepare("SELECT author_id FROM ee_posts WHERE post_id = ?");
    $stmt->execute([$post_id]);
    $post = $stmt->fetch();
    
    if ($post && $post['author_id'] == $employee_id) {
        // Update the post (with updated_at if column exists)
        try {
            $stmt = $pdo->prepare("UPDATE ee_posts SET content = ?, updated_at = NOW() WHERE post_id = ?");
            $stmt->execute([$content, $post_id]);
        } catch (PDOException $e) {
            // If updated_at column doesn't exist, update without it
            $stmt = $pdo->prepare("UPDATE ee_posts SET content = ? WHERE post_id = ?");
            $stmt->execute([$content, $post_id]);
        }
        
        // Handle new image upload
        if (!empty($_FILES['post_image']['name'])) {
            $uploadDir = "uploads/";
            if (!is_dir($uploadDir)) mkdir($uploadDir);

            $fileName = time() . "_" . basename($_FILES['post_image']['name']);
            $targetPath = $uploadDir . $fileName;

            if (move_uploaded_file($_FILES['post_image']['tmp_name'], $targetPath)) {
                $stmt = $pdo->prepare("INSERT INTO ee_post_files (post_id, file_path) VALUES (?, ?)");
                $stmt->execute([$post_id, $targetPath]);
            }
        }

        // Create notification for post update
        createEmployeeNotification($pdo, $employee_id, 'post', 'Post Updated', 
            'Your post has been successfully updated.');
    }
    
    header("Location: social_employee.php");
    exit;
}

// Handle new post with optional image
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['content']) && !isset($_POST['update_post'])) {
    $stmt = $pdo->prepare("INSERT INTO ee_posts (author_id, content, created_at) VALUES (?, ?, NOW())");
    $stmt->execute([$employee_id, $_POST['content']]);
    $post_id = $pdo->lastInsertId();

    // Handle image upload
    if (!empty($_FILES['post_image']['name'])) {
        $uploadDir = "uploads/";
        if (!is_dir($uploadDir)) mkdir($uploadDir);

        $fileName = time() . "_" . basename($_FILES['post_image']['name']);
        $targetPath = $uploadDir . $fileName;

        if (move_uploaded_file($_FILES['post_image']['tmp_name'], $targetPath)) {
            $stmt = $pdo->prepare("INSERT INTO ee_post_files (post_id, file_path) VALUES (?, ?)");
            $stmt->execute([$post_id, $targetPath]);
        }
    }

    // Create notification for new post
    createEmployeeNotification($pdo, $employee_id, 'post', 'Post Published', 
        'Your post has been published successfully!');

    header("Location: social_employee.php");
    exit;
}

// Fetch posts
$posts = $pdo->query("
    SELECT ee_posts.post_id, ee_posts.content, ee_posts.created_at, ee_posts.updated_at, ee_posts.author_id,
           em_employee.first_name, em_employee.last_name
    FROM ee_posts
    JOIN em_employee ON ee_posts.author_id = em_employee.employee_id
    ORDER BY ee_posts.created_at DESC
")->fetchAll(PDO::FETCH_ASSOC);

// Fetch images per post
$images = $pdo->query("SELECT * FROM ee_post_files")->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Social Collaboration (Employee)</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="styles/social_employee.css">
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
                <div class="points-badge">
                    ⭐ <?= $recognition_points ?> Points
                </div>
            <?php endif; ?>
        </div>
        
        <h2>Employee Panel</h2>
        <ul>
            <li><a href="e.dashboard.php" class="menu-link" data-section="overview"><i class="fa-solid fa-gauge-high"></i> Dashboard Overview</a></li>
            <li><a href="surveys_employee.php" class="menu-link"><i class="fa-solid fa-square-poll-vertical"></i> Participate in Surveys</a></li>
            <li><a href="recognition_employee.php" class="menu-link"><i class="fa-solid fa-trophy"></i> Recognition & Rewards</a></li>
            <li><a href="grievances_employee.php" class="menu-link"><i class="fa-solid fa-scale-balanced"></i> Submit Grievances</a></li>
            <li><a href="social_employee.php" class="menu-link active"><i class="fa-solid fa-handshake"></i> Social Collaboration</a></li>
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
                <i class="fa-solid fa-handshake"></i> Social Collaboration
            </h1>
        </div>

    <!-- New post form -->
    <form method="POST" enctype="multipart/form-data" class="card post-form">
        <textarea name="content" placeholder="Share an update with your team..." required></textarea>
        <input type="file" name="post_image" accept="image/*" title="Add an image to your post">
        <button type="submit" class="btn btn-primary">
            <span>📝</span>
            Post Update
        </button>
    </form>

    <!-- Posts list -->
    <?php if (empty($posts)): ?>
        <div class="card">
            <p style="text-align: center; color: var(--text-muted); font-style: italic;">
                No posts yet. Be the first to share an update! 🚀
            </p>
        </div>
    <?php else: ?>
        <?php foreach ($posts as $p): ?>
            <div class="card post">
                <div class="post-header">
                    <div class="post-info">
                        <div class="post-author"><?= htmlspecialchars($p['first_name'] . " " . $p['last_name']) ?></div>
                        <div class="post-time">
                            <?= date('M j, Y • g:i A', strtotime($p['created_at'])) ?>
                            <?php if ($p['updated_at'] && $p['updated_at'] !== $p['created_at']): ?>
                                <span class="edited-indicator">• Edited <?= date('M j, Y • g:i A', strtotime($p['updated_at'])) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if ($p['author_id'] == $employee_id): ?>
                        <div class="post-actions">
                            <button class="btn btn-edit" onclick="openEditModal(<?= $p['post_id'] ?>, <?= htmlspecialchars(json_encode($p['content'])) ?>)">
                                ✏️ Edit
                            </button>
                            <button class="btn btn-delete" onclick="confirmDelete(<?= $p['post_id'] ?>)">
                                🗑️ Delete
                            </button>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="post-content">
                    <p><?= nl2br(htmlspecialchars($p['content'])) ?></p>
                    <?php if (!empty($images[$p['post_id']])): ?>
                        <?php foreach ($images[$p['post_id']] as $img): ?>
                            <img src="<?= htmlspecialchars($img['file_path']) ?>" alt="Post image" loading="lazy">
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- Edit Modal -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">✏️ Edit Post</h3>
            <button class="close" onclick="closeEditModal()">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" class="edit-form">
            <input type="hidden" name="update_post" value="1">
            <input type="hidden" name="post_id" id="editPostId">
            <textarea name="content" id="editContent" placeholder="Edit your post..." required></textarea>
            <input type="file" name="post_image" accept="image/*" title="Add a new image">
            <div class="modal-actions">
                <button type="button" class="btn btn-cancel" onclick="closeEditModal()">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span>💾</span>
                    Update Post
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title">🗑️ Delete Post</h3>
            <button class="close" onclick="closeDeleteModal()">&times;</button>
        </div>
        <p style="color: var(--text-secondary); margin: 20px 0;">
            Are you sure you want to delete this post? This action cannot be undone.
        </p>
        <form method="POST" style="margin: 0;">
            <input type="hidden" name="delete_post" value="1">
            <input type="hidden" name="post_id" id="deletePostId">
            <div class="modal-actions">
                <button type="button" class="btn btn-cancel" onclick="closeDeleteModal()">Cancel</button>
                <button type="submit" class="btn btn-delete">
                    <span>🗑️</span>
                    Delete Post
                </button>
            </div>
        </form>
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
// Form enhancement
document.querySelector('.post-form').addEventListener('submit', function(e) {
    const button = this.querySelector('button');
    const originalText = button.innerHTML;
    button.innerHTML = '<span>⏳</span> Posting...';
    button.disabled = true;
    
    setTimeout(() => {
        if (button.disabled) {
            button.innerHTML = originalText;
            button.disabled = false;
        }
    }, 3000);
});

// Auto-resize textarea
const textareas = document.querySelectorAll('textarea');
textareas.forEach(textarea => {
    textarea.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 300) + 'px';
    });
});

// Edit Modal Functions
function openEditModal(postId, content) {
    document.getElementById('editPostId').value = postId;
    document.getElementById('editContent').value = content;
    document.getElementById('editModal').style.display = 'block';
    document.body.style.overflow = 'hidden';
    
    // Auto-resize the edit textarea
    const textarea = document.getElementById('editContent');
    textarea.style.height = 'auto';
    textarea.style.height = Math.min(textarea.scrollHeight, 300) + 'px';
    textarea.focus();
}

function closeEditModal() {
    document.getElementById('editModal').style.display = 'none';
    document.body.style.overflow = 'auto';
}

// Delete Modal Functions
function confirmDelete(postId) {
    document.getElementById('deletePostId').value = postId;
    document.getElementById('deleteModal').style.display = 'block';
    document.body.style.overflow = 'hidden';
}

function closeDeleteModal() {
    document.getElementById('deleteModal').style.display = 'none';
    document.body.style.overflow = 'auto';
}

// Close modals when clicking outside
window.onclick = function(event) {
    const editModal = document.getElementById('editModal');
    const deleteModal = document.getElementById('deleteModal');
    const notificationModal = document.getElementById('notification-modal');
    const modalOverlay = document.getElementById('notification-modal-overlay');
    
    if (event.target === editModal) {
        closeEditModal();
    }
    if (event.target === deleteModal) {
        closeDeleteModal();
    }
    if (event.target === modalOverlay) {
        closeNotificationModal();
    }
}

// Close modals with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeEditModal();
        closeDeleteModal();
        closeNotificationModal();
    }
});

// Edit form enhancement
document.querySelector('.edit-form').addEventListener('submit', function(e) {
    const button = this.querySelector('button[type="submit"]');
    const originalText = button.innerHTML;
    button.innerHTML = '<span>⏳</span> Updating...';
    button.disabled = true;
});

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