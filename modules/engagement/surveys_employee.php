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

// Fetch recognition points
$recognition_points = 0;
try {
    $stmt = $pdo->prepare("SELECT COALESCE(SUM(points_awarded), 0) as total_points 
                          FROM ee_recognition_nominations 
                          WHERE nominee_id = ? AND status = 'approved'");
    $stmt->execute([$employee_id]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $recognition_points = $result['total_points'] ?? 0;
} catch (Exception $e) {
    error_log("Recognition points error: " . $e->getMessage());
}

// Get all surveys
$surveys = $pdo->query("SELECT * FROM ee_surveys ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);

// Check which surveys the employee has already submitted
$submitted_surveys = [];
if ($employee_id) {
    $stmt = $pdo->prepare("SELECT survey_id FROM ee_survey_submissions WHERE employee_id = ?");
    $stmt->execute([$employee_id]);
    $submitted_surveys = $stmt->fetchAll(PDO::FETCH_COLUMN);
}

// Handle survey details if survey_id is provided
$surveyDetails = null;
$questions = [];
$already_submitted = false;

if (isset($_GET['survey_id'])) {
    $sid = $_GET['survey_id'];
    
    // Check if already submitted
    if (in_array($sid, $submitted_surveys)) {
        $already_submitted = true;
    }
    
    // Get survey details
    $stmt = $pdo->prepare("SELECT * FROM ee_surveys WHERE survey_id = ?");
    $stmt->execute([$sid]);
    $surveyDetails = $stmt->fetch(PDO::FETCH_ASSOC);

    // Get questions for this survey
    $qstmt = $pdo->prepare("SELECT * FROM ee_survey_questions WHERE survey_id = ?");
    $qstmt->execute([$sid]);
    $questions = $qstmt->fetchAll(PDO::FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Surveys</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="styles/surveys_employee.css">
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
            <li><a href="e.dashboard.php" class="menu-link"><i class="fa-solid fa-gauge-high"></i> Dashboard Overview</a></li>
            <li><a href="surveys_employee.php" class="menu-link active"><i class="fa-solid fa-square-poll-vertical"></i> Participate in Surveys</a></li>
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
            <li><a href="/hrms/index.php" class="menu-link"><i class="fa-solid fa-house"></i> Back to Home</a></li>
        </ul>
    </aside>

    <div class="container">
        <div class="module-header">
            <h1 class="page-title">
                <i class="fas fa-poll"></i> Employee Surveys
            </h1>
            <p class="page-subtitle">Share your feedback and help us improve</p>
        </div>

        <?php if (empty($surveys)): ?>
            <div class="empty-state">
                <i class="fas fa-clipboard-list"></i>
                <h3>No Surveys Available</h3>
                <p>There are currently no surveys available. Please check back later for new opportunities to share your feedback.</p>
            </div>
        <?php else: ?>
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-number"><?= count($surveys) ?></div>
                    <div class="stat-label">Total Surveys</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?= count($submitted_surveys) ?></div>
                    <div class="stat-label">Completed</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?= count($surveys) - count($submitted_surveys) ?></div>
                    <div class="stat-label">Pending</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number"><?= $recognition_points ?></div>
                    <div class="stat-label">Your Points</div>
                </div>
            </div>

            <div class="survey-list">
                <?php foreach ($surveys as $index => $s): 
                    $is_completed = in_array($s['survey_id'], $submitted_surveys);
                ?>
                    <div class="survey-card fade-in <?= $is_completed ? 'completed' : 'available' ?>">
                        <div class="survey-header">
                            <div class="survey-icon">
                                <i class="fas fa-<?= $is_completed ? 'check-circle' : 'comments' ?>"></i>
                            </div>
                            <div class="survey-info">
                                <h3><?= htmlspecialchars($s['title']) ?></h3>
                                <p class="survey-description"><?= htmlspecialchars($s['description'] ?: 'No description provided') ?></p>
                            </div>
                            <?php if ($is_completed): ?>
                                <span class="status-badge completed">
                                    <i class="fas fa-check"></i>
                                    Completed
                                </span>
                            <?php else: ?>
                                <span class="status-badge available">
                                    <i class="fas fa-play"></i>
                                    Available
                                </span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="survey-meta">
                            <div class="meta-item">
                                <i class="fas fa-calendar"></i>
                                Created: <?= date('M j, Y', strtotime($s['created_at'])) ?>
                            </div>
                            <?php if ($s['scheduled_date']): ?>
                                <div class="meta-item">
                                    <i class="fas fa-clock"></i>
                                    Due: <?= date('M j, Y', strtotime($s['scheduled_date'])) ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($s['is_anonymous']): ?>
                                <div class="meta-item">
                                    <i class="fas fa-user-secret"></i>
                                    Anonymous
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="survey-actions">
                            <?php if ($is_completed): ?>
                                <span class="btn btn-disabled">
                                    <i class="fas fa-check-circle"></i>
                                    Already Completed
                                </span>
                            <?php else: ?>
                                <a href="?survey_id=<?= $s['survey_id'] ?>" class="btn btn-primary">
                                    <i class="fas fa-play"></i>
                                    Start Survey
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Survey Modal -->
    <?php if ($surveyDetails && !$already_submitted): ?>
        <div class="modal active">
            <div class="modal-content">
                <div class="modal-header">
                    <h2 class="modal-title">
                        <i class="fas fa-poll"></i>
                        <?= htmlspecialchars($surveyDetails['title']) ?>
                    </h2>
                    <button class="close-btn" onclick="window.location.href='surveys_employee.php'">
                        <i class="fas fa-times"></i>
                    </button>
                </div>

                <div class="modal-body">
                    <div class="survey-info-card">
                        <div class="info-item">
                            <i class="fas fa-align-left"></i>
                            <div>
                                <strong>Description</strong>
                                <p><?= htmlspecialchars($surveyDetails['description'] ?: 'No description provided') ?></p>
                            </div>
                        </div>
                        <?php if ($surveyDetails['is_anonymous']): ?>
                            <div class="info-item">
                                <i class="fas fa-user-secret"></i>
                                <div>
                                    <strong>Anonymous Survey</strong>
                                    <p>Your responses will not be linked to your identity</p>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>

                    <form method="POST" action="employee_submit_response.php" id="surveyForm" class="survey-form">
                        <input type="hidden" name="survey_id" value="<?= $surveyDetails['survey_id'] ?>">
                        <input type="hidden" name="employee_id" value="<?= $employee_id ?>">
                        
                        <div class="questions-container">
                            <?php foreach ($questions as $index => $q): ?>
                                <div class="question-card">
                                    <div class="question-header">
                                        <span class="question-number">Q<?= $index + 1 ?></span>
                                        <h3 class="question-text"><?= htmlspecialchars($q['question_text']) ?></h3>
                                    </div>

                                    <div class="question-input">
                                        <?php if ($q['question_type'] === 'multiple_choice'): ?>
                                            <?php
                                            $opts = $pdo->prepare("SELECT * FROM ee_survey_options WHERE question_id = ?");
                                            $opts->execute([$q['question_id']]);
                                            $options = $opts->fetchAll(PDO::FETCH_ASSOC);
                                            ?>
                                            <div class="options-grid">
                                                <?php foreach ($options as $opt): ?>
                                                    <label class="option-card">
                                                        <input type="radio" 
                                                               name="questions[<?= $q['question_id'] ?>]" 
                                                               value="<?= $opt['option_id'] ?>" 
                                                               required>
                                                        <div class="option-content">
                                                            <span class="option-text"><?= htmlspecialchars($opt['option_text']) ?></span>
                                                        </div>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>

                                        <?php elseif ($q['question_type'] === 'rating'): ?>
                                            <div class="rating-container">
                                                <select name="questions[<?= $q['question_id'] ?>]" class="rating-select" required>
                                                    <option value="">Select your rating</option>
                                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                                        <option value="<?= $i ?>">
                                                            <?= str_repeat('⭐', $i) ?> (<?= $i ?>/5)
                                                            <?php 
                                                                $labels = ['', 'Poor', 'Fair', 'Good', 'Very Good', 'Excellent'];
                                                                echo ' - ' . $labels[$i];
                                                            ?>
                                                        </option>
                                                    <?php endfor; ?>
                                                </select>
                                            </div>

                                        <?php else: ?>
                                            <textarea name="questions[<?= $q['question_id'] ?>]" 
                                                      class="text-input" 
                                                      placeholder="Share your thoughts here..."
                                                      rows="4"
                                                      required></textarea>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="form-actions">
                            <button type="button" class="btn btn-secondary" onclick="window.location.href='surveys_employee.php'">
                                <i class="fas fa-arrow-left"></i>
                                Back to Surveys
                            </button>
                            <button type="submit" class="btn btn-primary submit-btn">
                                <i class="fas fa-paper-plane"></i>
                                Submit Survey
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Already Submitted Modal -->
    <?php if ($already_submitted): ?>
        <div class="modal active">
            <div class="modal-content">
                <div class="submitted-message">
                    <div class="success-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <h3>Survey Already Completed</h3>
                    <p>You have already submitted your response for "<strong><?= htmlspecialchars($surveyDetails['title']) ?></strong>".</p>
                    <p>Thank you for your participation!</p>
                    <a href="surveys_employee.php" class="btn btn-primary">
                        <i class="fas fa-arrow-left"></i>
                        Back to Surveys
                    </a>
                </div>
            </div>
        </div>
    <?php endif; ?>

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
            // Add animation delays to survey cards
            const surveyCards = document.querySelectorAll('.survey-card');
            surveyCards.forEach((card, index) => {
                card.style.animationDelay = (index * 0.1) + 's';
            });

            // Form submission handler
            const surveyForm = document.getElementById('surveyForm');
            if (surveyForm) {
                surveyForm.addEventListener('submit', function(e) {
                    const submitBtn = this.querySelector('.submit-btn');
                    submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
                    submitBtn.disabled = true;
                });
            }

            // Option card selection
            document.querySelectorAll('.option-card input').forEach(radio => {
                radio.addEventListener('change', function() {
                    document.querySelectorAll('.option-card').forEach(card => {
                        card.classList.remove('selected');
                    });
                    if (this.checked) {
                        this.closest('.option-card').classList.add('selected');
                    }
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
                if (e.key === 'Escape') {
                    if (notificationModal.classList.contains('active')) {
                        closeNotificationModal();
                    } else {
                        window.location.href = 'surveys_employee.php';
                    }
                }
            });
        });

        // Close survey modal when clicking outside
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('modal')) {
                window.location.href = 'surveys_employee.php';
            }
        });
    </script>
</body>
</html>