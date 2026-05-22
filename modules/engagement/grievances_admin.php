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

// --- HANDLE ASSIGN / STATUS UPDATES / DELETE ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['assign_grievance'])) {
        $grievance_id = (int)$_POST['grievance_id'];
        $assigned_to = !empty($_POST['assigned_to']) ? (int)$_POST['assigned_to'] : null;
        $stmt = $pdo->prepare("UPDATE ee_grievances SET assigned_to = ? WHERE grievance_id = ?");
        $stmt->execute([$assigned_to, $grievance_id]);
        
        // Create notification for grievance assignment
        if ($assigned_to) {
            $grievance_info = $pdo->prepare("SELECT category FROM ee_grievances WHERE grievance_id = ?");
            $grievance_info->execute([$grievance_id]);
            $grievance = $grievance_info->fetch(PDO::FETCH_ASSOC);
            
            $hr_info = $pdo->prepare("SELECT CONCAT(first_name, ' ', last_name) AS hr_name FROM em_employee WHERE employee_id = ?");
            $hr_info->execute([$assigned_to]);
            $hr = $hr_info->fetch(PDO::FETCH_ASSOC);
            
            $notification_stmt = $pdo->prepare("
                INSERT INTO ee_notifications (type, title, message, related_id) 
                VALUES ('grievance', 'Grievance Assigned', ?, ?)
            ");
            $notification_stmt->execute([
                "Grievance #{$grievance_id} ({$grievance['category']}) assigned to " . $hr['hr_name'],
                $grievance_id
            ]);
        }
    }

    if (isset($_POST['update_status'])) {
        $grievance_id = (int)$_POST['grievance_id'];
        $status = in_array($_POST['status'], ['open','in_review','resolved']) ? $_POST['status'] : 'open';
        $stmt = $pdo->prepare("UPDATE ee_grievances SET status = ? WHERE grievance_id = ?");
        $stmt->execute([$status, $grievance_id]);
        
        // Create notification for status update
        $grievance_info = $pdo->prepare("SELECT category FROM ee_grievances WHERE grievance_id = ?");
        $grievance_info->execute([$grievance_id]);
        $grievance = $grievance_info->fetch(PDO::FETCH_ASSOC);
        
        $notification_stmt = $pdo->prepare("
            INSERT INTO ee_notifications (type, title, message, related_id) 
            VALUES ('grievance', 'Grievance Status Updated', ?, ?)
        ");
        $notification_stmt->execute([
            "Grievance #{$grievance_id} ({$grievance['category']}) status changed to " . ucfirst($status),
            $grievance_id
        ]);
    }

    if (isset($_POST['delete_grievance'])) {
        $grievance_id = (int)$_POST['grievance_id'];
        $stmt = $pdo->prepare("DELETE FROM ee_grievances WHERE grievance_id = ?");
        $stmt->execute([$grievance_id]);
        
        // Create notification for grievance deletion
        $notification_stmt = $pdo->prepare("
            INSERT INTO ee_notifications (type, title, message) 
            VALUES ('grievance', 'Grievance Deleted', ?)
        ");
        $notification_stmt->execute(["Grievance #{$grievance_id} has been deleted from the system"]);
        
        // Redirect to prevent accidental re-deletion on page refresh
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }
}

// --- FETCH ALL GRIEVANCES (with concatenated names) ---
$q = "
    SELECT g.*,
           CONCAT(e1.first_name, ' ', e1.last_name) AS employee_name,
           CONCAT(e2.first_name, ' ', e2.last_name) AS hr_name
    FROM ee_grievances g
    LEFT JOIN em_employee e1 ON g.employee_id = e1.employee_id
    LEFT JOIN em_employee e2 ON g.assigned_to = e2.employee_id
    ORDER BY g.created_at DESC
";
$stmt = $pdo->query($q);
$grievances = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --- FETCH HR STAFF (only from HR/STAFF department) ---
try {
    $staffStmt = $pdo->query("SELECT employee_id, CONCAT(first_name,' ',last_name) AS full_name, department 
                             FROM em_employee 
                             WHERE department = 'HR/STAFF' 
                             AND status != 'Archived'
                             ORDER BY first_name, last_name");
    $hrStaff = $staffStmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // In case of error, fallback to empty array
    $hrStaff = [];
}

// --- GENERATE SIMPLE COMPLIANCE REPORT (CSV) ---
if (isset($_POST['generate_report'])) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=grievance_report.csv');
    $output = fopen('php://output', 'w');
    fputcsv($output, ["ID", "Category", "Description", "Status", "Employee", "Assigned To", "Created At"]);
    foreach ($grievances as $g) {
        fputcsv($output, [
            $g['grievance_id'],
            $g['category'],
            // include full description in report; trim to 100 chars to avoid huge CSV cells:
            mb_substr($g['description'], 0, 100),
            $g['status'],
            $g['employee_name'] ? $g['employee_name'] : "Anonymous",
            $g['hr_name'] ? $g['hr_name'] : "Unassigned",
            $g['created_at']
        ]);
    }
    fclose($output);
    exit;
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
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <title>Grievance Handling Admin</title>
    <link rel="stylesheet" href="styles/grievances_admin.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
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
        <li><a href="grievances_admin.php" class="menu-link active"><i class="fa-solid fa-scale-balanced"></i> Grievance Management</a></li>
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
    <div class="module-header">
            <h1 class="page-title">
                <i class="fa-solid fa-shield-halved"></i> Grievance Handling Admin
            </h1>
        </div>

    <?php if (empty($hrStaff)): ?>
        <div class="warning-message">
            <i class="fas fa-exclamation-triangle"></i>
            <strong>No HR/Staff members found.</strong> 
            Please ensure you have employees in the HR/STAFF department with active status to assign grievances.
        </div>
    <?php endif; ?>

    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Employee</th>
                <th>Category</th>
                <th>Description</th>
                <th>Status</th>
                <th>Assigned To</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if (empty($grievances)): ?>
                <tr>
                    <td colspan="7" class="small">
                        No grievances found in the system.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($grievances as $g): ?>
                    <tr>
                        <td><strong>#<?= htmlspecialchars($g['grievance_id']) ?></strong></td>
                        <td>
                            <?= $g['employee_name'] ? htmlspecialchars($g['employee_name']) : "<em>Anonymous</em>" ?>
                        </td>
                        <td><?= htmlspecialchars($g['category']) ?></td>
                        <td class="desc" title="<?= htmlspecialchars($g['description']) ?>">
                            <?= htmlspecialchars(mb_substr($g['description'], 0, 80)) ?>
                            <?= (mb_strlen($g['description']) > 80) ? '...' : '' ?>
                        </td>
                        <td>
                            <span class="status <?= htmlspecialchars($g['status']) ?>">
                                <?= htmlspecialchars($g['status']) ?>
                            </span>
                        </td>
                        <td>
                            <?= $g['hr_name'] ? htmlspecialchars($g['hr_name']) : "<em>Unassigned</em>" ?>
                        </td>
                        <td class="actions">
                            <!-- Assign HR -->
                            <div class="action-row">
                                <form method="POST" class="inline">
                                    <input type="hidden" name="grievance_id" value="<?= htmlspecialchars($g['grievance_id']) ?>">
                                    <select name="assigned_to" required>
                                        <option value="">-- Assign HR --</option>
                                        <?php if (!empty($hrStaff)): ?>
                                            <?php foreach ($hrStaff as $hr): ?>
                                                <option value="<?= htmlspecialchars($hr['employee_id']) ?>">
                                                    <?= htmlspecialchars($hr['full_name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <option value="" disabled>No HR/Staff available</option>
                                        <?php endif; ?>
                                    </select>
                                    <button type="submit" name="assign_grievance" <?= empty($hrStaff) ? 'disabled' : '' ?>>Assign</button>
                                </form>
                            </div>
                            
                            <!-- Update Status -->
                            <div class="action-row">
                                <form method="POST" class="inline">
                                    <input type="hidden" name="grievance_id" value="<?= htmlspecialchars($g['grievance_id']) ?>">
                                    <select name="status" required>
                                        <option value="open" <?= $g['status'] == 'open' ? 'selected' : '' ?>>Open</option>
                                        <option value="in_review" <?= $g['status'] == 'in_review' ? 'selected' : '' ?>>In Review</option>
                                        <option value="resolved" <?= $g['status'] == 'resolved' ? 'selected' : '' ?>>Resolved</option>
                                    </select>
                                    <button type="submit" name="update_status">Update</button>
                                </form>
                            </div>

                            <!-- Delete Grievance -->
                            <div class="action-row delete-row">
                                <button type="button" class="delete-btn" onclick="showDeleteModal(<?= htmlspecialchars($g['grievance_id']) ?>, '<?= htmlspecialchars(addslashes($g['employee_name'] ?: 'Anonymous')) ?>')">
                                    🗑️ Delete
                                </button>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Delete Confirmation Modal -->
<div id="deleteModal" class="modal">
    <div class="modal-content">
        <h3>⚠️ Confirm Deletion</h3>
        <p>Are you sure you want to permanently delete this grievance?</p>
        <p><strong>Employee:</strong> <span id="deleteEmployeeName"></span><br>
           <strong>Grievance ID:</strong> #<span id="deleteGrievanceId"></span></p>
        <p style="color: var(--danger); font-weight: 600;">This action cannot be undone!</p>
        
        <div class="modal-buttons">
            <form method="POST" style="display: inline;">
                <input type="hidden" name="grievance_id" id="modalGrievanceId">
                <button type="submit" name="delete_grievance" class="confirm-btn">
                    Yes, Delete
                </button>
            </form>
            <button type="button" class="cancel-btn" onclick="hideDeleteModal()">
                Cancel
            </button>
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
function showDeleteModal(grievanceId, employeeName) {
    document.getElementById('deleteGrievanceId').textContent = grievanceId;
    document.getElementById('deleteEmployeeName').textContent = employeeName;
    document.getElementById('modalGrievanceId').value = grievanceId;
    document.getElementById('deleteModal').style.display = 'block';
    
    // Prevent body scroll when modal is open
    document.body.style.overflow = 'hidden';
}

function hideDeleteModal() {
    document.getElementById('deleteModal').style.display = 'none';
    document.body.style.overflow = 'auto';
}

// Close modal when clicking outside of it
window.onclick = function(event) {
    const modal = document.getElementById('deleteModal');
    if (event.target === modal) {
        hideDeleteModal();
    }
}

// Close modal with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        hideDeleteModal();
    }
});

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