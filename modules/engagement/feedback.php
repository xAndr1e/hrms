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

$surveys = $pdo->query("SELECT * FROM ee_surveys")->fetchAll(PDO::FETCH_ASSOC);
$selectedSurvey = null;
$responses = [];
$selectedEmployee = null;
$employeeResponses = [];

// Check if it's an AJAX request for employee responses
$isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && 
          strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

if (isset($_GET['survey_id'])) {
    $sid = $_GET['survey_id'];

    $stmt = $pdo->prepare("SELECT * FROM ee_surveys WHERE survey_id=?");
    $stmt->execute([$sid]);
    $selectedSurvey = $stmt->fetch(PDO::FETCH_ASSOC);

    // Get all unique employees who submitted this survey
    $participantSql = "SELECT s.submission_id, s.submitted_at, 
                              e.employee_id, e.first_name, e.last_name, e.department, e.position
                      FROM ee_survey_submissions s
                      JOIN em_employee e ON s.employee_id = e.employee_id
                      WHERE s.survey_id = ?
                      ORDER BY s.submitted_at DESC";
    $participantStmt = $pdo->prepare($participantSql);
    $participantStmt->execute([$sid]);
    $participants = $participantStmt->fetchAll(PDO::FETCH_ASSOC);
    
    $participantCount = count($participants);

    // Count TOTAL survey submissions for this survey
    $submissionSql = "SELECT COUNT(*) as total_submissions 
                     FROM ee_survey_submissions 
                     WHERE survey_id = ?";
    $submissionStmt = $pdo->prepare($submissionSql);
    $submissionStmt->execute([$sid]);
    $totalSubmissions = $submissionStmt->fetch(PDO::FETCH_ASSOC)['total_submissions'];

    // Count total question responses for this survey
    $questionResponseSql = "SELECT COUNT(*) as total_answers 
                           FROM ee_survey_responses 
                           WHERE survey_id = ?";
    $questionResponseStmt = $pdo->prepare($questionResponseSql);
    $questionResponseStmt->execute([$sid]);
    $totalAnswers = $questionResponseStmt->fetch(PDO::FETCH_ASSOC)['total_answers'];

    // Calculate total questions in survey
    $totalQuestionsStmt = $pdo->prepare("SELECT COUNT(*) FROM ee_survey_questions WHERE survey_id = ?");
    $totalQuestionsStmt->execute([$sid]);
    $totalQuestions = $totalQuestionsStmt->fetchColumn();

    // FIXED: Calculate completion rate safely
    if ($totalSubmissions > 0 && $totalQuestions > 0) {
        $avgCompletionRate = round(($totalAnswers / ($totalSubmissions * $totalQuestions)) * 100, 1);
    } else {
        $avgCompletionRate = 0;
    }

    // Get all responses for this survey with employee details
    $sql = "SELECT r.*, q.question_text, q.question_type, o.option_text,
                   e.first_name, e.last_name, e.department, e.position,
                   s.submitted_at
            FROM ee_survey_responses r
            JOIN ee_survey_questions q ON r.question_id = q.question_id
            LEFT JOIN ee_survey_options o ON r.option_id = o.option_id
            JOIN em_employee e ON r.employee_id = e.employee_id
            JOIN ee_survey_submissions s ON (r.survey_id = s.survey_id AND r.employee_id = s.employee_id)
            WHERE r.survey_id=?
            ORDER BY r.employee_id, q.question_id, r.response_id";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([$sid]);
    $responses = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Check if an employee is selected (for AJAX or regular request)
    if (isset($_GET['employee_id']) || isset($_POST['employee_id'])) {
        $selectedEmployeeId = $_GET['employee_id'] ?? $_POST['employee_id'];
        
        // Find the selected employee details
        foreach ($participants as $participant) {
            if ($participant['employee_id'] == $selectedEmployeeId) {
                $selectedEmployee = $participant;
                break;
            }
        }

        // Get responses only for the selected employee
        if ($selectedEmployee) {
            $employeeResponseSql = "SELECT r.*, q.question_text, q.question_type, o.option_text,
                                           e.first_name, e.last_name, e.department, e.position,
                                           s.submitted_at
                                    FROM ee_survey_responses r
                                    JOIN ee_survey_questions q ON r.question_id = q.question_id
                                    LEFT JOIN ee_survey_options o ON r.option_id = o.option_id
                                    JOIN em_employee e ON r.employee_id = e.employee_id
                                    JOIN ee_survey_submissions s ON (r.survey_id = s.survey_id AND r.employee_id = s.employee_id)
                                    WHERE r.survey_id = ? AND r.employee_id = ?
                                    ORDER BY q.question_id";
            $employeeStmt = $pdo->prepare($employeeResponseSql);
            $employeeStmt->execute([$sid, $selectedEmployeeId]);
            $employeeResponses = $employeeStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        // If it's an AJAX request, return only the employee responses HTML
        if ($isAjax) {
            ob_start();
            // Include employee responses partial directly
            if ($selectedEmployee && !empty($employeeResponses)): ?>
                <div class="employee-responses-section">
                    <div class="question-block">
                        <div class="employee-header">
                            <div class="employee-info">
                                <div class="employee-avatar">
                                    <i class="fas fa-user-tie"></i>
                                </div>
                                <div class="employee-details">
                                    <h3><?= htmlspecialchars($selectedEmployee['first_name'] . ' ' . $selectedEmployee['last_name']) ?></h3>
                                    <div class="employee-meta">
                                        <?= htmlspecialchars($selectedEmployee['department']) ?> • 
                                        <?= htmlspecialchars($selectedEmployee['position']) ?> • 
                                        Submitted: <?= date('M j, Y g:i A', strtotime($selectedEmployee['submitted_at'])) ?>
                                    </div>
                                </div>
                            </div>
                            <button type="button" class="close-employee" onclick="closeEmployeeResponses()">
                                <i class="fas fa-times"></i>
                                Close
                            </button>
                        </div>

                        <h2 class="section-title">
                            <i class="fas fa-comments"></i>
                            Individual Responses
                        </h2>

                        <?php
                        // Group employee responses by question
                        $employeeGrouped = [];
                        foreach ($employeeResponses as $r) {
                            $qid = $r['question_id'];
                            if (!isset($employeeGrouped[$qid])) {
                                $employeeGrouped[$qid] = [
                                    'text' => $r['question_text'],
                                    'type' => $r['question_type'],
                                    'responses' => []
                                ];
                            }
                            $employeeGrouped[$qid]['responses'][] = $r;
                        }
                        ?>

                        <?php $questionNumber = 1; ?>
                        <?php foreach ($employeeGrouped as $qid => $qdata): ?>
                            <div class="question-block" style="margin-top: 1.5rem;">
                                <div class="question-title">
                                    <span class="question-number"><?= $questionNumber++ ?></span>
                                    <span><?= htmlspecialchars($qdata['text']) ?></span>
                                </div>

                                <div class="question-stats">
                                    <div class="stat-badge">
                                        Type: <span class="value"><?= ucfirst(str_replace('_', ' ', $qdata['type'])) ?></span>
                                    </div>
                                </div>

                                <div class="response-summary">
                                    <?php foreach ($qdata['responses'] as $resp): ?>
                                        <?php if ($qdata['type'] === 'multiple_choice'): ?>
                                            <div class="choice-summary">
                                                <div class="choice-option">
                                                    <span class="choice-text">Selected: <?= htmlspecialchars($resp['option_text'] ?? 'No option selected') ?></span>
                                                </div>
                                            </div>
                                        <?php elseif ($qdata['type'] === 'rating'): ?>
                                            <div class="rating-summary">
                                                <div class="rating-info">
                                                    <h4><i class="fas fa-star"></i> Rating Given</h4>
                                                    <div class="avg-rating">
                                                        <?= $resp['rating_value'] ?>/5
                                                        <div class="rating-stars">
                                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                                <i class="fas fa-star" style="color: <?= $i <= $resp['rating_value'] ? 'var(--warning)' : 'var(--text-muted)' ?>"></i>
                                                            <?php endfor; ?>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <div class="text-responses">
                                                <div class="text-response">
                                                    <div class="text-response-content">
                                                        <?= nl2br(htmlspecialchars($resp['response_text'] ?? 'No response provided')) ?>
                                                    </div>
                                                </div>
                                            </div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php elseif ($selectedEmployee && empty($employeeResponses)): ?>
                <div class="empty-state">
                    <i class="fas fa-user-slash"></i>
                    <h3>No Responses Found</h3>
                    <p>This employee hasn't provided any responses for this survey.</p>
                </div>
            <?php endif;
            $html = ob_get_clean();
            echo $html;
            exit;
        }
    }
}

// If it's an AJAX request for employee data, we've already handled it
if ($isAjax) {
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
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Survey Feedback</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="styles/feedback.css">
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
        <li><a href="feedback.php" class="menu-link active"><i class="fa-solid fa-chart-line"></i> Survey Analytics</a></li>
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

    <div class="container">
        <div class="module-header">
            <h1 class="page-title">
                <i class="fas fa-poll"></i> Survey Feedback
            </h1>
        </div>

        <form method="GET" class="survey-selector" id="surveyForm">
            <label for="survey_id"><i class="fas fa-list"></i> Select Survey</label>
            <div class="select-wrapper">
                <select name="survey_id" id="survey_id" class="survey-select">
                    <option value="">Choose a survey...</option>
                    <?php foreach ($surveys as $s): ?>
                        <option value="<?= $s['survey_id'] ?>" 
                                <?= isset($_GET['survey_id']) && $_GET['survey_id'] == $s['survey_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($s['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="view-button">
                <i class="fas fa-eye"></i>
                View Results
            </button>
        </form>

        <?php if ($selectedSurvey): ?>
            <div class="responses-section">
                <div class="stats-card fade-in">
                    <div class="stat-item">
                        <div class="stat-value"><?= $participantCount ?></div>
                        <div class="stat-label">Participants</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?= $totalQuestions ?></div>
                        <div class="stat-label">Questions</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?= $totalSubmissions ?></div>
                        <div class="stat-label">Survey Submissions</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-value"><?= $avgCompletionRate ?>%</div>
                        <div class="stat-label">Completion Rate</div>
                    </div>
                </div>

                <!-- Participants Section -->
                <div class="question-block">
                    <div class="question-title">
                        <span class="question-number"><i class="fas fa-users"></i></span>
                        <span>Survey Participants (<?= $participantCount ?> employees)</span>
                    </div>

                    <div class="participants-list">
                        <!-- List Header -->
                        <div class="list-header">
                            <div></div>
                            <div>Employee Details</div>
                            <div class="header-completion">Completion</div>
                            <div class="header-date">Submitted</div>
                        </div>
                        
                        <!-- Participant Rows -->
                        <?php foreach ($participants as $participant): ?>
                            <?php
                            // Count responses for this specific participant
                            $responseCountSql = "SELECT COUNT(*) as response_count 
                                                FROM ee_survey_responses 
                                                WHERE survey_id = ? AND employee_id = ?";
                            $responseCountStmt = $pdo->prepare($responseCountSql);
                            $responseCountStmt->execute([$sid, $participant['employee_id']]);
                            $responseCount = $responseCountStmt->fetch(PDO::FETCH_ASSOC)['response_count'];
                            
                            // FIXED: Calculate individual completion rate safely
                            if ($totalQuestions > 0 && $responseCount > 0) {
                                $individualCompletion = round(($responseCount / $totalQuestions) * 100);
                            } else {
                                $individualCompletion = 0;
                            }
                            $isSelected = ($selectedEmployee && $selectedEmployee['employee_id'] == $participant['employee_id']);
                            ?>
                            <div class="participant-row <?= $isSelected ? 'selected' : '' ?>" 
                                 data-employee-id="<?= $participant['employee_id'] ?>"
                                 onclick="loadEmployeeResponses(<?= $participant['employee_id'] ?>, this)">
                                <div class="participant-avatar">
                                    <i class="fas fa-user"></i>
                                </div>
                                <div class="participant-info">
                                    <div class="participant-name"><?= htmlspecialchars($participant['first_name'] . ' ' . $participant['last_name']) ?></div>
                                    <div class="participant-details">
                                        <span class="participant-dept"><?= htmlspecialchars($participant['department']) ?></span>
                                        <span class="participant-position"><?= htmlspecialchars($participant['position']) ?></span>
                                    </div>
                                </div>
                                <div class="participant-completion">
                                    <span class="completion-percent"><?= $individualCompletion ?>%</span>
                                    <span class="completion-label">complete</span>
                                </div>
                                <div class="participant-date">
                                    <?= date('M j, Y', strtotime($participant['submitted_at'])) ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- Employee Responses Container -->
                <div id="employeeResponsesContainer">
                    <?php if ($selectedEmployee && !empty($employeeResponses)): ?>
                        <div class="employee-responses-section">
                            <div class="question-block">
                                <div class="employee-header">
                                    <div class="employee-info">
                                        <div class="employee-avatar">
                                            <i class="fas fa-user-tie"></i>
                                        </div>
                                        <div class="employee-details">
                                            <h3><?= htmlspecialchars($selectedEmployee['first_name'] . ' ' . $selectedEmployee['last_name']) ?></h3>
                                            <div class="employee-meta">
                                                <?= htmlspecialchars($selectedEmployee['department']) ?> • 
                                                <?= htmlspecialchars($selectedEmployee['position']) ?> • 
                                                Submitted: <?= date('M j, Y g:i A', strtotime($selectedEmployee['submitted_at'])) ?>
                                            </div>
                                        </div>
                                    </div>
                                    <button type="button" class="close-employee" onclick="closeEmployeeResponses()">
                                        <i class="fas fa-times"></i>
                                        Close
                                    </button>
                                </div>

                                <h2 class="section-title">
                                    <i class="fas fa-comments"></i>
                                    Individual Responses
                                </h2>

                                <?php
                                // Group employee responses by question
                                $employeeGrouped = [];
                                foreach ($employeeResponses as $r) {
                                    $qid = $r['question_id'];
                                    if (!isset($employeeGrouped[$qid])) {
                                        $employeeGrouped[$qid] = [
                                            'text' => $r['question_text'],
                                            'type' => $r['question_type'],
                                            'responses' => []
                                        ];
                                    }
                                    $employeeGrouped[$qid]['responses'][] = $r;
                                }
                                ?>

                                <?php $questionNumber = 1; ?>
                                <?php foreach ($employeeGrouped as $qid => $qdata): ?>
                                    <div class="question-block" style="margin-top: 1.5rem;">
                                        <div class="question-title">
                                            <span class="question-number"><?= $questionNumber++ ?></span>
                                            <span><?= htmlspecialchars($qdata['text']) ?></span>
                                        </div>

                                        <div class="question-stats">
                                            <div class="stat-badge">
                                                Type: <span class="value"><?= ucfirst(str_replace('_', ' ', $qdata['type'])) ?></span>
                                            </div>
                                        </div>

                                        <div class="response-summary">
                                            <?php foreach ($qdata['responses'] as $resp): ?>
                                                <?php if ($qdata['type'] === 'multiple_choice'): ?>
                                                    <div class="choice-summary">
                                                        <div class="choice-option">
                                                            <span class="choice-text">Selected: <?= htmlspecialchars($resp['option_text'] ?? 'No option selected') ?></span>
                                                        </div>
                                                    </div>
                                                <?php elseif ($qdata['type'] === 'rating'): ?>
                                                    <div class="rating-summary">
                                                        <div class="rating-info">
                                                            <h4><i class="fas fa-star"></i> Rating Given</h4>
                                                            <div class="avg-rating">
                                                                <?= $resp['rating_value'] ?>/5
                                                                <div class="rating-stars">
                                                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                                                        <i class="fas fa-star" style="color: <?= $i <= $resp['rating_value'] ? 'var(--warning)' : 'var(--text-muted)' ?>"></i>
                                                                    <?php endfor; ?>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php else: ?>
                                                    <div class="text-responses">
                                                        <div class="text-response">
                                                            <div class="text-response-content">
                                                                <?= nl2br(htmlspecialchars($resp['response_text'] ?? 'No response provided')) ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php elseif ($selectedEmployee && empty($employeeResponses)): ?>
                        <div class="empty-state">
                            <i class="fas fa-user-slash"></i>
                            <h3>No Responses Found</h3>
                            <p>This employee hasn't provided any responses for this survey.</p>
                        </div>
                    <?php else: ?>
                        <div class="empty-state">
                            <i class="fas fa-mouse-pointer"></i>
                            <h3>Select an Employee</h3>
                            <p>Click on an employee from the list above to view their individual responses.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-clipboard-list"></i>
                <h3>Select a Survey</h3>
                <p>Choose a survey from the dropdown above to view its responses and feedback.</p>
            </div>
        <?php endif; ?>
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
        // Load employee responses via AJAX
        function loadEmployeeResponses(employeeId, clickedElement) {
            const surveyId = document.getElementById('survey_id').value;
            const container = document.getElementById('employeeResponsesContainer');
            
            // Remove selected class from all rows
            document.querySelectorAll('.participant-row').forEach(row => {
                row.classList.remove('selected');
            });
            
            // Add selected class to clicked row
            clickedElement.classList.add('selected');
            
            // Show loading state
            container.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-spinner fa-spin"></i>
                    <h3>Loading Responses...</h3>
                    <p>Please wait while we load the employee's responses.</p>
                </div>
            `;
            
            // AJAX request - use GET instead of POST to avoid form submission issues
            const xhr = new XMLHttpRequest();
            xhr.open('GET', '?survey_id=' + surveyId + '&employee_id=' + employeeId + '&ajax=true', true);
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            
            xhr.onload = function() {
                if (xhr.status === 200) {
                    container.innerHTML = xhr.responseText;
                    
                    // Scroll to the responses section for better UX
                    container.scrollIntoView({ behavior: 'smooth', block: 'start' });
                } else {
                    container.innerHTML = `
                        <div class="empty-state">
                            <i class="fas fa-exclamation-triangle"></i>
                            <h3>Error Loading Responses</h3>
                            <p>There was a problem loading the employee's responses. Please try again.</p>
                        </div>
                    `;
                }
            };
            
            xhr.onerror = function() {
                container.innerHTML = `
                    <div class="empty-state">
                        <i class="fas fa-exclamation-triangle"></i>
                        <h3>Network Error</h3>
                        <p>Unable to load responses. Please check your connection and try again.</p>
                    </div>
                `;
            };
            
            xhr.send();
        }

        // Close employee responses
        function closeEmployeeResponses() {
            const container = document.getElementById('employeeResponsesContainer');
            container.innerHTML = `
                <div class="empty-state">
                    <i class="fas fa-mouse-pointer"></i>
                    <h3>Select an Employee</h3>
                    <p>Click on an employee from the list above to view their individual responses.</p>
                </div>
            `;
            
            // Remove selected class from all rows
            document.querySelectorAll('.participant-row').forEach(row => {
                row.classList.remove('selected');
            });
        }

        // Prevent form from auto-submitting on select change
        document.getElementById('survey_id').addEventListener('change', function() {
            // Just update the form, don't submit automatically
            console.log('Survey changed to:', this.value);
        });

        // Add smooth scrolling to page load
        document.addEventListener('DOMContentLoaded', function() {
            if (window.location.hash === '#employeeResponsesContainer') {
                document.getElementById('employeeResponsesContainer').scrollIntoView({ 
                    behavior: 'smooth' 
                });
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