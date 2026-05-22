<?php
include 'db.php';

// Database connection
$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Get all employees for filter
$employees_query = "SELECT employee_id, first_name, last_name, department FROM em_employee WHERE status != 'Archived' ORDER BY first_name, last_name";
$employees_result = $connection->query($employees_query);
$employees = [];

if ($employees_result && $employees_result->num_rows > 0) {
    while ($row = $employees_result->fetch_assoc()) {
        $employees[] = $row;
    }
}

// Handle filters
$selected_employee = $_GET['employee'] ?? 'all';
$selected_status = $_GET['status'] ?? 'all';
$selected_priority = $_GET['priority'] ?? 'all';

// Build query based on filters
$notifications_query = "
    SELECT cn.*, e.department, e.position 
    FROM compliance_notifications cn 
    LEFT JOIN em_employee e ON cn.target_employee_id = e.employee_id 
    WHERE 1=1
";

$params = [];
$types = '';

if ($selected_employee !== 'all') {
    $notifications_query .= " AND cn.target_employee_id = ?";
    $params[] = $selected_employee;
    $types .= 's';
}

if ($selected_status !== 'all') {
    $notifications_query .= " AND cn.status = ?";
    $params[] = $selected_status;
    $types .= 's';
}

if ($selected_priority !== 'all') {
    $notifications_query .= " AND cn.priority = ?";
    $params[] = $selected_priority;
    $types .= 's';
}

$notifications_query .= " ORDER BY cn.created_at DESC";

$stmt = $connection->prepare($notifications_query);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$notifications_result = $stmt->get_result();

$all_notifications = [];
$stats = [
    'total' => 0,
    'unread' => 0,
    'urgent' => 0,
    'today' => 0
];

while ($row = $notifications_result->fetch_assoc()) {
    $all_notifications[] = $row;
    $stats['total']++;
    
    if ($row['status'] == 'unread') {
        $stats['unread']++;
    }
    
    if ($row['priority'] == 'urgent') {
        $stats['urgent']++;
    }
    
    if (date('Y-m-d', strtotime($row['created_at'])) == date('Y-m-d')) {
        $stats['today']++;
    }
}
$stmt->close();

$active = 'inbox';
$base = "/hrms";
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Compliance Inbox - Kupal University</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/hrms/public/styles/header.css">
    <link rel="stylesheet" href="/hrms/public/styles/sidebar.css">
    <link rel="icon" href="/hrms/img/k.png" type="image/png">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --bg-primary: #0f0f23;
            --bg-secondary: #1a1a2e;
            --bg-tertiary: #16213e;
            --bg-card: #252545;
            --text-primary: #ffffff;
            --text-secondary: #b8b8d4;
            --text-muted: #8b8ba7;
            --accent: #00d9ff;
            --accent-hover: #00bfef;
            --success: #00ff88;
            --danger: #ff4757;
            --warning: #ffa502;
            --border: #3a3a5c;
            --shadow: rgba(0, 0, 0, 0.5);
            --gradient: linear-gradient(135deg, var(--accent), #6c5ce7);
            --compliance: #9333ea;
        }

        body {
            background: var(--bg-primary);
            color: var(--text-primary);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            margin: 0;
        }

        .main-content {
            margin-left: 250px;
            padding: 30px;
            min-height: 100vh;
            background: var(--bg-primary);
        }

        .dashboard-header {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 32px var(--shadow);
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
        }

        .page-subtitle {
            color: var(--text-secondary);
            font-size: 1.1rem;
            margin-bottom: 0;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin: 25px 0;
        }

        .stat-card {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            border: 1px solid var(--border);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            border-color: var(--accent);
            box-shadow: 0 8px 25px rgba(0, 217, 255, 0.2);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .stat-total { color: var(--accent); }
        .stat-unread { color: var(--compliance); }
        .stat-urgent { color: var(--danger); }
        .stat-today { color: var(--success); }

        .stat-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 500;
        }

        /* Navigation Buttons */
        .nav-buttons {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .btn-nav {
            padding: 12px 25px;
            border: none;
            border-radius: 10px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-primary {
            background: linear-gradient(135deg, var(--accent), #6c5ce7);
            color: white;
        }

        .btn-primary:hover {
            background: linear-gradient(135deg, var(--accent-hover), #5b4cd6);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 217, 255, 0.3);
        }

        .btn-compliance {
            background: linear-gradient(135deg, var(--compliance), #7c3aed);
            color: white;
        }

        .btn-compliance:hover {
            background: linear-gradient(135deg, #7c3aed, #6d28d9);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(147, 51, 234, 0.3);
        }

        .btn-secondary {
            background: var(--bg-card);
            color: var(--text-primary);
            border: 1px solid var(--border);
        }

        .btn-secondary:hover {
            background: var(--bg-tertiary);
            border-color: var(--accent);
        }

        /* Filter Section */
        .filter-section {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 25px;
            border: 1px solid var(--border);
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            align-items: end;
        }

        .filter-group {
            display: flex;
            flex-direction: column;
        }

        .filter-label {
            color: var(--text-primary);
            font-weight: 600;
            margin-bottom: 8px;
        }

        .filter-select {
            padding: 10px 12px;
            border-radius: 8px;
            border: 1px solid var(--border);
            background: var(--bg-card);
            color: var(--text-primary);
            font-size: 0.9rem;
        }

        .filter-select:focus {
            outline: none;
            border-color: var(--accent);
        }

        .filter-actions {
            display: flex;
            gap: 10px;
        }

        /* Inbox Container */
        .inbox-container {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 25px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 32px var(--shadow);
        }

        .inbox-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }

        .inbox-title {
            font-size: 1.5rem;
            font-weight: 600;
            margin: 0;
        }

        /* Notification Cards */
        .notification-card {
            background: var(--bg-card);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 15px;
            border: 1px solid var(--border);
            transition: all 0.3s ease;
            position: relative;
        }

        .notification-card.unread {
            background: rgba(147, 51, 234, 0.1);
            border-color: var(--compliance);
            border-left: 4px solid var(--compliance);
        }

        .notification-card.urgent {
            background: rgba(255, 71, 87, 0.1);
            border-color: var(--danger);
            border-left: 4px solid var(--danger);
        }

        .notification-card:hover {
            transform: translateX(5px);
            box-shadow: 0 4px 15px var(--shadow);
        }

        .notification-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 10px;
        }

        .notification-subject {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--text-primary);
            margin: 0;
            flex: 1;
        }

        .notification-meta {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        .notification-employee {
            color: var(--accent);
            font-weight: 500;
        }

        .notification-department {
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .notification-date {
            color: var(--text-muted);
            font-size: 0.9rem;
        }

        .notification-priority {
            padding: 4px 8px;
            border-radius: 10px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .priority-urgent { background: rgba(255, 71, 87, 0.2); color: var(--danger); }
        .priority-high { background: rgba(255, 165, 2, 0.2); color: var(--warning); }
        .priority-medium { background: rgba(0, 217, 255, 0.2); color: var(--accent); }
        .priority-low { background: rgba(139, 139, 167, 0.2); color: var(--text-muted); }

        .notification-type {
            background: rgba(147, 51, 234, 0.2);
            color: var(--compliance);
            padding: 4px 8px;
            border-radius: 10px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .notification-message {
            color: var(--text-secondary);
            line-height: 1.5;
            margin-bottom: 15px;
            white-space: pre-wrap;
        }

        .notification-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-top: 15px;
            border-top: 1px solid var(--border);
        }

        .notification-sender {
            color: var(--text-muted);
            font-size: 0.9rem;
        }

        .notification-actions {
            display: flex;
            gap: 10px;
        }

        .btn-action {
            padding: 6px 12px;
            border: none;
            border-radius: 6px;
            font-size: 0.8rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .btn-mark-read {
            background: rgba(0, 217, 255, 0.2);
            color: var(--accent);
            border: 1px solid var(--accent);
        }

        .btn-mark-read:hover {
            background: var(--accent);
            color: var(--bg-primary);
        }

        .btn-reply {
            background: rgba(147, 51, 234, 0.2);
            color: var(--compliance);
            border: 1px solid var(--compliance);
        }

        .btn-reply:hover {
            background: var(--compliance);
            color: white;
        }

        .btn-delete {
            background: rgba(255, 71, 87, 0.2);
            color: var(--danger);
            border: 1px solid var(--danger);
        }

        .btn-delete:hover {
            background: var(--danger);
            color: white;
        }

        /* Status Badges */
        .status-badge {
            padding: 4px 8px;
            border-radius: 10px;
            font-size: 0.7rem;
            font-weight: 600;
            text-transform: uppercase;
        }

        .status-unread {
            background: rgba(147, 51, 234, 0.2);
            color: var(--compliance);
        }

        .status-read {
            background: rgba(139, 139, 167, 0.2);
            color: var(--text-muted);
        }

        .status-archived {
            background: rgba(255, 71, 87, 0.2);
            color: var(--danger);
        }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-secondary);
        }

        .empty-state i {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .empty-state h3 {
            margin: 0 0 10px 0;
            color: var(--text-primary);
        }

        /* Alert Messages */
        .alert-message {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 20px;
            border: 1px solid;
            animation: fadeInUp 0.5s ease-out;
        }

        .alert-success {
            background: rgba(0, 255, 136, 0.1);
            color: var(--success);
            border-color: var(--success);
        }

        .alert-info {
            background: rgba(0, 217, 255, 0.1);
            color: var(--accent);
            border-color: var(--accent);
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 20px;
            }
            
            .dashboard-header {
                padding: 20px;
            }
            
            .page-title {
                font-size: 2rem;
            }
            
            .inbox-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .notification-header {
                flex-direction: column;
                gap: 10px;
            }
            
            .notification-meta {
                flex-wrap: wrap;
            }
            
            .nav-buttons {
                flex-direction: column;
            }
            
            .notification-footer {
                flex-direction: column;
                gap: 10px;
                align-items: flex-start;
            }
            
            .notification-actions {
                width: 100%;
                justify-content: flex-start;
            }
            
            .filter-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Animation */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</head>
<body>
<?php
    include_once('../../public/partials/header.php');
    include_once('../../public/partials/sidebar.php');
?>

<div class="main-content">
    <!-- Dashboard Header -->
    <div class="dashboard-header">
        <h1 class="page-title">Compliance Inbox</h1>
        <p class="page-subtitle">Monitor all compliance notifications sent to employees</p>
        
        <!-- Stats Grid -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number stat-total"><?= $stats['total'] ?></div>
                <div class="stat-label">Total Messages</div>
            </div>
            <div class="stat-card">
                <div class="stat-number stat-unread"><?= $stats['unread'] ?></div>
                <div class="stat-label">Unread Messages</div>
            </div>
            <div class="stat-card">
                <div class="stat-number stat-urgent"><?= $stats['urgent'] ?></div>
                <div class="stat-label">Urgent Priority</div>
            </div>
            <div class="stat-card">
                <div class="stat-number stat-today"><?= $stats['today'] ?></div>
                <div class="stat-label">Sent Today</div>
            </div>
        </div>
    </div>

    <!-- Navigation Buttons -->
    <div class="nav-buttons">
        <a href="../compliance/compliance_notifications.php" class="btn-nav btn-compliance">
            <i class="fas fa-shield-alt"></i> Compliance Center
        </a>
        <a href="total_employees.php" class="btn-nav btn-primary">
            <i class="fas fa-users"></i> Employee Directory
        </a>
        <button class="btn-nav btn-secondary" onclick="refreshInbox()">
            <i class="fas fa-sync-alt"></i> Refresh Inbox
        </button>
    </div>

    <!-- Filter Section -->
    <div class="filter-section">
        <form method="GET" id="filterForm">
            <div class="filter-grid">
                <div class="filter-group">
                    <label class="filter-label">Filter by Employee</label>
                    <select name="employee" class="filter-select" onchange="this.form.submit()">
                        <option value="all">All Employees</option>
                        <?php foreach ($employees as $employee): ?>
                            <option value="<?= $employee['employee_id'] ?>" <?= $selected_employee == $employee['employee_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($employee['first_name'] . ' ' . $employee['last_name']) ?> (<?= htmlspecialchars($employee['department']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label class="filter-label">Filter by Status</label>
                    <select name="status" class="filter-select" onchange="this.form.submit()">
                        <option value="all" <?= $selected_status == 'all' ? 'selected' : '' ?>>All Status</option>
                        <option value="unread" <?= $selected_status == 'unread' ? 'selected' : '' ?>>Unread</option>
                        <option value="read" <?= $selected_status == 'read' ? 'selected' : '' ?>>Read</option>
                        <option value="archived" <?= $selected_status == 'archived' ? 'selected' : '' ?>>Archived</option>
                    </select>
                </div>
                
                <div class="filter-group">
                    <label class="filter-label">Filter by Priority</label>
                    <select name="priority" class="filter-select" onchange="this.form.submit()">
                        <option value="all" <?= $selected_priority == 'all' ? 'selected' : '' ?>>All Priority</option>
                        <option value="urgent" <?= $selected_priority == 'urgent' ? 'selected' : '' ?>>Urgent</option>
                        <option value="high" <?= $selected_priority == 'high' ? 'selected' : '' ?>>High</option>
                        <option value="medium" <?= $selected_priority == 'medium' ? 'selected' : '' ?>>Medium</option>
                        <option value="low" <?= $selected_priority == 'low' ? 'selected' : '' ?>>Low</option>
                    </select>
                </div>
                
                <div class="filter-actions">
                    <button type="button" class="btn-nav btn-secondary" onclick="clearFilters()">
                        <i class="fas fa-times"></i> Clear Filters
                    </button>
                </div>
            </div>
        </form>
    </div>

    <!-- Inbox Container -->
    <div class="inbox-container">
        <div class="inbox-header">
            <div>
                <h2 class="inbox-title">All Compliance Notifications</h2>
                <p style="color: var(--text-secondary); margin: 5px 0 0 0;">
                    Showing <?= count($all_notifications) ?> messages
                    <?php if ($selected_employee !== 'all'): ?>
                        for selected employee
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <!-- Notifications List -->
        <div id="notificationsList">
            <?php if (empty($all_notifications)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <h3>No Messages Found</h3>
                    <p>No compliance notifications match your current filters.</p>
                    <button class="btn-nav btn-primary" onclick="clearFilters()">
                        <i class="fas fa-times"></i> Clear Filters
                    </button>
                </div>
            <?php else: ?>
                <?php foreach ($all_notifications as $notification): ?>
                    <div class="notification-card <?= $notification['status'] == 'unread' ? 'unread' : '' ?> <?= $notification['priority'] == 'urgent' ? 'urgent' : '' ?>" 
                         data-status="<?= $notification['status'] ?>" 
                         data-priority="<?= $notification['priority'] ?>">
                        
                        <div class="notification-header">
                            <h3 class="notification-subject">
                                <i class="fas fa-<?= $notification['priority'] == 'urgent' ? 'exclamation-triangle' : 'envelope' ?>"></i>
                                <?= htmlspecialchars($notification['subject']) ?>
                            </h3>
                            <div class="notification-meta">
                                <span class="status-badge status-<?= $notification['status'] ?>">
                                    <?= ucfirst($notification['status']) ?>
                                </span>
                                <span class="notification-priority priority-<?= $notification['priority'] ?>">
                                    <?= ucfirst($notification['priority']) ?>
                                </span>
                                <span class="notification-type">
                                    <?= str_replace('_', ' ', $notification['type']) ?>
                                </span>
                            </div>
                        </div>

                        <div class="notification-meta" style="margin-bottom: 10px;">
                            <span class="notification-employee">
                                <i class="fas fa-user"></i> 
                                <?= htmlspecialchars($notification['target_employee_name']) ?>
                            </span>
                            <span class="notification-department">
                                • <?= htmlspecialchars($notification['department'] ?? 'N/A') ?>
                            </span>
                            <span class="notification-date">
                                • <i class="far fa-clock"></i> 
                                <?= date('M j, Y g:i A', strtotime($notification['created_at'])) ?>
                            </span>
                        </div>

                        <div class="notification-message">
                            <?= nl2br(htmlspecialchars($notification['message'])) ?>
                        </div>

                        <div class="notification-footer">
                            <div class="notification-sender">
                                <strong>Sent by:</strong> <?= htmlspecialchars($notification['sender_name']) ?> 
                                (<?= htmlspecialchars($notification['sender_id']) ?>)
                            </div>
                            
                            <div class="notification-actions">
                                <?php if ($notification['status'] == 'unread'): ?>
                                    <button class="btn-action btn-mark-read" onclick="markAsRead('<?= $notification['notification_id'] ?>')">
                                        <i class="fas fa-check"></i> Mark Read
                                    </button>
                                <?php endif; ?>
                                
                                <button class="btn-action btn-reply" 
                                        onclick="sendNewMessage('<?= $notification['target_employee_id'] ?>', '<?= htmlspecialchars(addslashes($notification['target_employee_name'])) ?>')">
                                    <i class="fas fa-reply"></i> Send New Message
                                </button>
                                
                                <button class="btn-action btn-delete" 
                                        onclick="deleteNotification('<?= $notification['notification_id'] ?>')">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Bootstrap & Font Awesome -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/js/all.min.js"></script>

<script>
// Refresh inbox
function refreshInbox() {
    const refreshBtn = event.target;
    const originalText = refreshBtn.innerHTML;
    
    refreshBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Refreshing...';
    refreshBtn.disabled = true;
    
    setTimeout(() => {
        location.reload();
    }, 1000);
}

// Clear all filters
function clearFilters() {
    window.location.href = 'inbox.php';
}

// Mark notification as read
function markAsRead(notificationId) {
    if (confirm('Mark this notification as read?')) {
        fetch('mark_as_read.php?notification_id=' + notificationId)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('success', 'Notification marked as read');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showNotification('error', 'Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('error', 'Network error. Please try again.');
            });
    }
}

// Send new message to employee
function sendNewMessage(employeeId, employeeName) {
    // Redirect to total_employees with pre-filled data
    window.location.href = `total_employees.php?reply_to=${employeeId}&name=${encodeURIComponent(employeeName)}`;
}

// Delete notification
function deleteNotification(notificationId) {
    if (confirm('Are you sure you want to delete this notification? This action cannot be undone.')) {
        fetch('delete_notification.php?notification_id=' + notificationId)
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    showNotification('success', 'Notification deleted successfully');
                    setTimeout(() => location.reload(), 1000);
                } else {
                    showNotification('error', 'Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                showNotification('error', 'Network error. Please try again.');
            });
    }
}

// Show notification
function showNotification(type, message) {
    // Remove existing notifications
    const existingNotifications = document.querySelectorAll('.alert-message');
    existingNotifications.forEach(notification => notification.remove());
    
    const notification = document.createElement('div');
    notification.className = `alert-message alert-${type}`;
    notification.innerHTML = `
        <div style="display: flex; align-items: center; gap: 10px;">
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i>
            <span>${message}</span>
        </div>
    `;
    
    document.querySelector('.main-content').insertBefore(notification, document.querySelector('.filter-section'));
    
    setTimeout(() => {
        notification.remove();
    }, 5000);
}

// Auto-refresh every 2 minutes
setInterval(() => {
    console.log('Auto-refreshing inbox...');
    // You can implement AJAX refresh here instead of full page reload
}, 120000);

// Add animations
document.addEventListener('DOMContentLoaded', function() {
    const notifications = document.querySelectorAll('.notification-card');
    
    notifications.forEach((notification, index) => {
        notification.style.animationDelay = `${index * 0.1}s`;
    });
});
</script>
</body>
</html>
<?php $connection->close(); ?>