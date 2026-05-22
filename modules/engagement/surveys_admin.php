<?php
include 'db.php';

session_start();
if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'admin') {
    header("Location: login.php");
    exit;
}

$username = $_SESSION['username'] ?? "Administrator";
$user_id = $_SESSION['user_id'] ?? "N/A";
$current_user_id = $_SESSION['user_id'] ?? null;
$employee_id = $_SESSION['employee_id'] ?? "N/A";

// NOTIFICATION SYSTEM SETUP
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

/**
 * Create notification for survey actions
 */
function createSurveyNotification($pdo, $type, $title, $message, $related_id = null) {
    $stmt = $pdo->prepare("
        INSERT INTO ee_notifications (type, title, message, related_id) 
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$type, $title, $message, $related_id]);
    return $pdo->lastInsertId();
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
        'broadcast' => 'broadcast-tower',
        'reward' => 'gift'
    ];
    return $icons[$type] ?? 'bell';
}

// AJAX API ENDPOINTS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajax_action'])) {
    header('Content-Type: application/json');
    
    try {
        switch ($_POST['ajax_action']) {
            case 'create_survey':
                $pdo->beginTransaction();
                
                $stmt = $pdo->prepare("
                    INSERT INTO ee_surveys (title, description, is_anonymous, scheduled_date, created_by)
                    VALUES (?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $_POST['title'],
                    $_POST['description'],
                    isset($_POST['is_anonymous']) ? 1 : 0,
                    $_POST['scheduled_date'],
                    $current_user_id
                ]);
                $survey_id = $pdo->lastInsertId();

                if (!empty($_POST['questions'])) {
                    foreach ($_POST['questions'] as $q) {
                        if (empty($q['text'])) continue;

                        $stmtQ = $pdo->prepare("INSERT INTO ee_survey_questions (survey_id, question_text, question_type) VALUES (?, ?, ?)");
                        $stmtQ->execute([$survey_id, $q['text'], $q['type']]);
                        $question_id = $pdo->lastInsertId();

                        if ($q['type'] === 'multiple_choice' && !empty($q['options'])) {
                            foreach ($q['options'] as $opt) {
                                if (!empty($opt)) {
                                    $pdo->prepare("INSERT INTO ee_survey_options (question_id, option_text) VALUES (?, ?)")
                                        ->execute([$question_id, $opt]);
                                }
                            }
                        }
                        if ($q['type'] === 'rating' && !empty($q['min']) && !empty($q['max'])) {
                            for ($i = $q['min']; $i <= $q['max']; $i++) {
                                $pdo->prepare("INSERT INTO ee_survey_options (question_id, option_text) VALUES (?, ?)")
                                    ->execute([$question_id, (string)$i]);
                            }
                        }
                    }
                }
                
                // Create notification for new survey
                createSurveyNotification(
                    $pdo, 
                    'survey', 
                    'New Survey Created', 
                    "Survey '{$_POST['title']}' has been created by admin",
                    $survey_id
                );
                
                $pdo->commit();
                echo json_encode(['success' => true, 'message' => 'Survey created successfully!', 'survey_id' => $survey_id]);
                break;

            case 'update_survey':
                $pdo->prepare("UPDATE ee_surveys SET title=?, description=?, is_anonymous=?, scheduled_date=? WHERE survey_id=?")
                    ->execute([
                        $_POST['title'],
                        $_POST['description'],
                        isset($_POST['is_anonymous']) ? 1 : 0,
                        $_POST['scheduled_date'],
                        $_POST['survey_id']
                    ]);
                
                // Create notification for survey update
                createSurveyNotification(
                    $pdo, 
                    'survey', 
                    'Survey Updated', 
                    "Survey '{$_POST['title']}' has been updated by admin",
                    $_POST['survey_id']
                );
                
                echo json_encode(['success' => true, 'message' => 'Survey updated successfully!']);
                break;

            case 'add_question':
                $stmtQ = $pdo->prepare("INSERT INTO ee_survey_questions (survey_id, question_text, question_type) VALUES (?, ?, ?)");
                $stmtQ->execute([$_POST['survey_id'], $_POST['text'], $_POST['type']]);
                $question_id = $pdo->lastInsertId();

                if ($_POST['type'] === 'multiple_choice' && !empty($_POST['options'])) {
                    foreach ($_POST['options'] as $opt) {
                        if (!empty($opt)) {
                            $pdo->prepare("INSERT INTO ee_survey_options (question_id, option_text) VALUES (?, ?)")
                                ->execute([$question_id, $opt]);
                        }
                    }
                }
                if ($_POST['type'] === 'rating' && !empty($_POST['min']) && !empty($_POST['max'])) {
                    for ($i = $_POST['min']; $i <= $_POST['max']; $i++) {
                        $pdo->prepare("INSERT INTO ee_survey_options (question_id, option_text) VALUES (?, ?)")
                            ->execute([$question_id, (string)$i]);
                    }
                }
                
                // Create notification for new question
                $survey_info = $pdo->prepare("SELECT title FROM ee_surveys WHERE survey_id = ?");
                $survey_info->execute([$_POST['survey_id']]);
                $survey_title = $survey_info->fetchColumn();
                
                createSurveyNotification(
                    $pdo, 
                    'survey', 
                    'Question Added', 
                    "New question added to survey '{$survey_title}'",
                    $_POST['survey_id']
                );
                
                echo json_encode(['success' => true, 'message' => 'Question added successfully!', 'question_id' => $question_id]);
                break;

            case 'update_question':
                $pdo->prepare("UPDATE ee_survey_questions SET question_text=?, question_type=? WHERE question_id=?")
                    ->execute([$_POST['text'], $_POST['type'], $_POST['question_id']]);

                $pdo->prepare("DELETE FROM ee_survey_options WHERE question_id=?")->execute([$_POST['question_id']]);

                if ($_POST['type'] === 'multiple_choice' && !empty($_POST['options'])) {
                    foreach ($_POST['options'] as $opt) {
                        if (!empty($opt)) {
                            $pdo->prepare("INSERT INTO ee_survey_options (question_id, option_text) VALUES (?, ?)")
                                ->execute([$_POST['question_id'], $opt]);
                        }
                    }
                }
                if ($_POST['type'] === 'rating' && !empty($_POST['min']) && !empty($_POST['max'])) {
                    for ($i = $_POST['min']; $i <= $_POST['max']; $i++) {
                        $pdo->prepare("INSERT INTO ee_survey_options (question_id, option_text) VALUES (?, ?)")
                            ->execute([$_POST['question_id'], (string)$i]);
                    }
                }
                
                // Create notification for question update
                $question_info = $pdo->prepare("
                    SELECT q.question_text, s.title as survey_title, s.survey_id 
                    FROM ee_survey_questions q 
                    JOIN ee_surveys s ON q.survey_id = s.survey_id 
                    WHERE q.question_id = ?
                ");
                $question_info->execute([$_POST['question_id']]);
                $question_data = $question_info->fetch(PDO::FETCH_ASSOC);
                
                createSurveyNotification(
                    $pdo, 
                    'survey', 
                    'Question Updated', 
                    "Question '{$question_data['question_text']}' updated in survey '{$question_data['survey_title']}'",
                    $question_data['survey_id']
                );
                
                echo json_encode(['success' => true, 'message' => 'Question updated successfully!']);
                break;

            case 'delete_question':
                $qid = $_POST['question_id'];
                
                // Get question and survey info before deletion
                $question_info = $pdo->prepare("
                    SELECT q.question_text, s.title as survey_title, s.survey_id 
                    FROM ee_survey_questions q 
                    JOIN ee_surveys s ON q.survey_id = s.survey_id 
                    WHERE q.question_id = ?
                ");
                $question_info->execute([$qid]);
                $question_data = $question_info->fetch(PDO::FETCH_ASSOC);
                
                $pdo->prepare("DELETE FROM ee_survey_options WHERE question_id=?")->execute([$qid]);
                $pdo->prepare("DELETE FROM ee_survey_questions WHERE question_id=?")->execute([$qid]);
                
                // Create notification for question deletion
                createSurveyNotification(
                    $pdo, 
                    'survey', 
                    'Question Deleted', 
                    "Question '{$question_data['question_text']}' removed from survey '{$question_data['survey_title']}'",
                    $question_data['survey_id']
                );
                
                echo json_encode(['success' => true, 'message' => 'Question deleted successfully!']);
                break;

            case 'delete_survey':
                $survey_id = $_POST['survey_id'];
                
                // Get survey title before deletion for notification
                $survey_info = $pdo->prepare("SELECT title FROM ee_surveys WHERE survey_id = ?");
                $survey_info->execute([$survey_id]);
                $survey_title = $survey_info->fetchColumn();
                
                $pdo->prepare("DELETE FROM ee_survey_options WHERE question_id IN (SELECT question_id FROM ee_survey_questions WHERE survey_id=?)")->execute([$survey_id]);
                $pdo->prepare("DELETE FROM ee_survey_questions WHERE survey_id=?")->execute([$survey_id]);
                $pdo->prepare("DELETE FROM ee_surveys WHERE survey_id=?")->execute([$survey_id]);
                
                // Create notification for survey deletion
                createSurveyNotification(
                    $pdo, 
                    'survey', 
                    'Survey Deleted', 
                    "Survey '{$survey_title}' has been deleted by admin"
                );
                
                echo json_encode(['success' => true, 'message' => 'Survey deleted successfully!']);
                break;

            default:
                echo json_encode(['success' => false, 'message' => 'Invalid action']);
        }
    } catch (Exception $e) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
    }
    exit;
}

// FETCH SURVEYS
$surveys = $pdo->query("SELECT * FROM ee_surveys ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
?>

<!DOCTYPE html>
<html>
<head>
    <title>Survey Management</title>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="styles/surveys_admin.css" rel="stylesheet">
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
        <li><a href="surveys_admin.php" class="menu-link active"><i class="fa-solid fa-square-poll-vertical"></i> Survey Management</a></li>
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

<div class="container">
    <div class="module-header">
        <h1 class="page-title">
            <i class="fas fa-poll"></i> Survey Management
        </h1>
    </div>

    <!-- CREATE NEW SURVEY FORM -->
    <div class="card">
        <div class="section-title">
            <i class="fas fa-plus-circle"></i>
            Create New Survey
        </div>
        
        <form id="createSurveyForm">
            <div id="formAlert"></div>
            
            <div class="form-group">
                <label><i class="fas fa-heading"></i> Survey Title</label>
                <input type="text" name="title" required placeholder="Enter survey title...">
            </div>

            <div class="form-group">
                <label><i class="fas fa-align-left"></i> Description</label>
                <textarea name="description" placeholder="Describe your survey's purpose..."></textarea>
            </div>

            <div class="form-group">
                <label><i class="fas fa-calendar"></i> Schedule Date</label>
                <input type="date" name="scheduled_date">
            </div>

            <div class="checkbox-group">
                <input type="checkbox" name="is_anonymous" value="1" id="anonymous">
                <label for="anonymous"><i class="fas fa-user-secret"></i> Make this survey anonymous</label>
            </div>

            <div class="section-title" style="margin-top: 1.5rem;">
                <i class="fas fa-question-circle"></i>
                Survey Questions
            </div>
            <div id="questions"></div>
            
            <div class="button-group">
                <button type="button" class="btn btn-secondary" onclick="addQuestion()">
                    <i class="fas fa-plus"></i> Add Question
                </button>
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-save"></i> Save Survey
                </button>
            </div>
        </form>
    </div>

    <!-- SURVEYS LIST -->
    <div class="section-title" style="margin: 1.5rem 0 1rem 0;">
        <i class="fas fa-list"></i>
        Manage Surveys (<span id="surveyCount"><?= count($surveys) ?></span>)
    </div>
    
    <div id="surveysContainer">
        <?php if (empty($surveys)): ?>
            <div class="card empty-state">
                <i class="fas fa-clipboard-list"></i>
                <h3 style="color: var(--text-secondary); margin-bottom: 0.5rem;">No surveys yet</h3>
                <p>Create your first survey using the form above!</p>
            </div>
        <?php else: ?>
            <div class="surveys-grid">
                <?php foreach ($surveys as $s): 
                    $questionCount = $pdo->prepare("SELECT COUNT(*) FROM ee_survey_questions WHERE survey_id=?");
                    $questionCount->execute([$s['survey_id']]);
                    $qCount = $questionCount->fetchColumn();
                ?>
                    <div class="survey-card" id="survey-<?= $s['survey_id'] ?>">
                        <div class="survey-card-header">
                            <div class="survey-card-info" onclick="openSurveyModal(<?= $s['survey_id'] ?>)" style="cursor: pointer; flex: 1;">
                                <h3><?= htmlspecialchars($s['title']) ?></h3>
                                <p><?= htmlspecialchars($s['description']) ?: 'No description provided' ?></p>
                            </div>
                            <div class="survey-actions">
                                <button type="button" class="btn btn-secondary" onclick="openSurveyModal(<?= $s['survey_id'] ?>)">
                                    <i class="fas fa-edit"></i> Edit
                                </button>
                                <button type="button" class="btn btn-danger" onclick="deleteSurvey(<?= $s['survey_id'] ?>)">
                                    <i class="fas fa-trash"></i> Delete
                                </button>
                            </div>
                        </div>
                        
                        <div class="survey-meta">
                            <div class="meta-item">
                                <i class="fas fa-calendar"></i>
                                <span><?= $s['scheduled_date'] ?: 'Not scheduled' ?></span>
                            </div>
                            <span class="question-count"><?= $qCount ?> questions</span>
                            <?php if ($s['is_anonymous']): ?>
                                <span class="badge badge-success">
                                    <i class="fas fa-user-secret"></i> Anonymous
                                </span>
                            <?php else: ?>
                                <span class="badge badge-danger">
                                    <i class="fas fa-user"></i> Public
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- SURVEY MODAL -->
                    <div id="surveyModal<?= $s['survey_id'] ?>" class="modal">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h2><?= htmlspecialchars($s['title']) ?></h2>
                                <span class="close" onclick="closeSurveyModal(<?= $s['survey_id'] ?>)">&times;</span>
                            </div>
                            <div class="modal-body">
                                <!-- EDIT SURVEY DETAILS -->
                                <div class="section-title">
                                    <i class="fas fa-edit"></i>
                                    Edit Survey Details
                                </div>
                                
                                <form id="updateSurveyForm<?= $s['survey_id'] ?>">
                                    <div id="updateAlert<?= $s['survey_id'] ?>"></div>
                                    <input type="hidden" name="survey_id" value="<?= $s['survey_id'] ?>">
                                    <input type="hidden" name="ajax_action" value="update_survey">
                                    
                                    <div class="form-group">
                                        <label>Survey Title</label>
                                        <input type="text" name="title" value="<?= htmlspecialchars($s['title']) ?>" required>
                                    </div>

                                    <div class="form-group">
                                        <label>Description</label>
                                        <textarea name="description"><?= htmlspecialchars($s['description']) ?></textarea>
                                    </div>

                                    <div class="form-group">
                                        <label>Schedule Date</label>
                                        <input type="date" name="scheduled_date" value="<?= $s['scheduled_date'] ?>">
                                    </div>

                                    <div class="checkbox-group">
                                        <input type="checkbox" name="is_anonymous" value="1" id="anonymous_<?= $s['survey_id'] ?>" <?= $s['is_anonymous'] ? 'checked' : '' ?>>
                                        <label for="anonymous_<?= $s['survey_id'] ?>"><i class="fas fa-user-secret"></i> Make this survey anonymous</label>
                                    </div>

                                    <div class="button-group">
                                        <button type="submit" class="btn btn-success">
                                            <i class="fas fa-save"></i> Save Changes
                                        </button>
                                    </div>
                                </form>

                                <hr>

                                <!-- ADD NEW QUESTION -->
                                <div class="section-title">
                                    <i class="fas fa-plus-circle"></i>
                                    Add New Question
                                </div>
                                
                                <form id="addQuestionForm<?= $s['survey_id'] ?>">
                                    <div id="addQuestionAlert<?= $s['survey_id'] ?>"></div>
                                    <input type="hidden" name="survey_id" value="<?= $s['survey_id'] ?>">
                                    <input type="hidden" name="ajax_action" value="add_question">
                                    
                                    <div class="form-group">
                                        <label>Question Text</label>
                                        <input type="text" name="text" required placeholder="Enter your question...">
                                    </div>

                                    <div class="form-group">
                                        <label>Question Type</label>
                                        <select name="type" onchange="handleModalTypeChange(this, 'new_<?= $s['survey_id'] ?>')">
                                            <option value="text">Text Response</option>
                                            <option value="multiple_choice">Multiple Choice</option>
                                            <option value="rating">Rating Scale</option>
                                        </select>
                                    </div>

                                    <div id="extra-new_<?= $s['survey_id'] ?>"></div>

                                    <div class="button-group">
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-plus"></i> Add Question
                                        </button>
                                    </div>
                                </form>

                                <hr>

                                <!-- EXISTING QUESTIONS -->
                                <div class="section-title">
                                    <i class="fas fa-questions"></i>
                                    Existing Questions (<span id="questionCount<?= $s['survey_id'] ?>"><?= $qCount ?></span>)
                                </div>
                                
                                <div id="questionsContainer<?= $s['survey_id'] ?>">
                                    <?php
                                        $stmtQ = $pdo->prepare("SELECT * FROM ee_survey_questions WHERE survey_id=? ORDER BY question_id");
                                        $stmtQ->execute([$s['survey_id']]);
                                        $questions = $stmtQ->fetchAll(PDO::FETCH_ASSOC);

                                        if (empty($questions)): ?>
                                            <p style="color: var(--text-muted); text-align: center; padding: 1.5rem;">
                                                <i class="fas fa-info-circle"></i> No questions added yet.
                                            </p>
                                        <?php else:
                                            foreach ($questions as $idx => $q): ?>
                                                <div class="question-block" id="question-<?= $q['question_id'] ?>">
                                                    <div class="section-title">
                                                        <i class="fas fa-question-circle"></i>
                                                        Question <?= $idx + 1 ?>
                                                    </div>

                                                    <form id="updateQuestionForm<?= $q['question_id'] ?>">
                                                        <div id="updateQuestionAlert<?= $q['question_id'] ?>"></div>
                                                        <input type="hidden" name="question_id" value="<?= $q['question_id'] ?>">
                                                        <input type="hidden" name="ajax_action" value="update_question">
                                                        
                                                        <div class="form-group">
                                                            <label>Question Text</label>
                                                            <input type="text" name="text" value="<?= htmlspecialchars($q['question_text']) ?>" required>
                                                        </div>
                                                        
                                                        <div class="form-group">
                                                            <label>Question Type</label>
                                                            <select name="type" onchange="handleModalTypeChange(this, '<?= $q['question_id'] ?>')">
                                                                <option value="text" <?= $q['question_type']=='text'?'selected':'' ?>>Text Response</option>
                                                                <option value="multiple_choice" <?= $q['question_type']=='multiple_choice'?'selected':'' ?>>Multiple Choice</option>
                                                                <option value="rating" <?= $q['question_type']=='rating'?'selected':'' ?>>Rating Scale</option>
                                                            </select>
                                                        </div>

                                                        <div id="extra-<?= $q['question_id'] ?>">
                                                            <?php
                                                                $stmtO = $pdo->prepare("SELECT * FROM ee_survey_options WHERE question_id=? ORDER BY option_id");
                                                                $stmtO->execute([$q['question_id']]);
                                                                $options = $stmtO->fetchAll(PDO::FETCH_ASSOC);

                                                                if ($q['question_type'] === 'multiple_choice'): ?>
                                                                    <div class="form-group">
                                                                        <label><i class="fas fa-list"></i> Answer Options</label>
                                                                        <div id="opts-<?= $q['question_id'] ?>">
                                                                            <?php foreach ($options as $opt): ?>
                                                                                <div class="option-input">
                                                                                    <input type="text" name="options[]" value="<?= htmlspecialchars($opt['option_text']) ?>">
                                                                                </div>
                                                                            <?php endforeach; ?>
                                                                            <div class="option-input">
                                                                                <input type="text" name="options[]" placeholder="Add new option...">
                                                                            </div>
                                                                        </div>
                                                                        <button type="button" class="btn btn-secondary" onclick="addModalOption('<?= $q['question_id'] ?>')">
                                                                            <i class="fas fa-plus"></i> Add Option
                                                                        </button>
                                                                    </div>
                                                                <?php endif; ?>

                                                                <?php if ($q['question_type'] === 'rating' && $options): ?>
                                                                    <div class="form-group">
                                                                        <label><i class="fas fa-star"></i> Rating Range</label>
                                                                        <div class="form-row">
                                                                            <input type="number" name="min" value="<?= $options[0]['option_text'] ?>" min="1">
                                                                            <input type="number" name="max" value="<?= end($options)['option_text'] ?>" min="1">
                                                                        </div>
                                                                    </div>
                                                                <?php endif; ?>
                                                        </div>

                                                        <div class="button-group">
                                                            <button type="submit" class="btn btn-success">
                                                                <i class="fas fa-save"></i> Update
                                                            </button>
                                                            <button type="button" class="btn btn-danger" onclick="deleteQuestion(<?= $q['question_id'] ?>, <?= $s['survey_id'] ?>)">
                                                                <i class="fas fa-trash"></i> Delete
                                                            </button>
                                                        </div>
                                                    </form>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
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
    let qCount = 0;
    
    // Initialize event listeners when DOM is loaded
    document.addEventListener('DOMContentLoaded', function() {
        // Create survey form
        document.getElementById('createSurveyForm').addEventListener('submit', function(e) {
            e.preventDefault();
            createSurvey();
        });

        // Add hidden field to all forms
        document.querySelectorAll('form').forEach(form => {
            if (!form.querySelector('input[name="ajax_action"]')) {
                const action = form.id.replace('Form', '').replace(/\d+$/, '');
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'ajax_action';
                hiddenInput.value = action;
                form.appendChild(hiddenInput);
            }
        });

        // Add submit event listeners to all dynamic forms
        document.addEventListener('submit', function(e) {
            if (e.target.id && e.target.id.startsWith('updateSurveyForm')) {
                e.preventDefault();
                const surveyId = e.target.id.replace('updateSurveyForm', '');
                updateSurvey(surveyId);
            }
            
            if (e.target.id && e.target.id.startsWith('addQuestionForm')) {
                e.preventDefault();
                const surveyId = e.target.id.replace('addQuestionForm', '');
                addQuestionToSurvey(surveyId);
            }
            
            if (e.target.id && e.target.id.startsWith('updateQuestionForm')) {
                e.preventDefault();
                const questionId = e.target.id.replace('updateQuestionForm', '');
                updateQuestion(questionId);
            }
        });

        // Initialize modal type handlers
        <?php foreach ($surveys as $s): 
            $stmtQ = $pdo->prepare("SELECT * FROM ee_survey_questions WHERE survey_id=?");
            $stmtQ->execute([$s['survey_id']]);
            $questions = $stmtQ->fetchAll(PDO::FETCH_ASSOC);
            
            foreach ($questions as $q): 
                if ($q['question_type'] === 'multiple_choice' || $q['question_type'] === 'rating'): ?>
                    handleModalTypeChange(document.querySelector('select[name="type"][onchange*="<?= $q['question_id'] ?>"]'), '<?= $q['question_id'] ?>');
                <?php endif; 
            endforeach; 
        endforeach; ?>

        // Initialize notification modal functionality
        initializeNotificationModal();
    });

    // AJAX Functions
    function ajaxRequest(formData, successCallback) {
        const submitBtn = document.activeElement;
        const originalText = submitBtn.innerHTML;
        
        // Show loading state
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
        submitBtn.disabled = true;
        
        fetch('', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                successCallback(data);
            } else {
                showAlert('danger', data.message);
            }
        })
        .catch(error => {
            console.error('Error:', error);
            showAlert('danger', 'An error occurred. Please try again.');
        })
        .finally(() => {
            // Restore button state
            submitBtn.innerHTML = originalText;
            submitBtn.disabled = false;
        });
    }

    function createSurvey() {
        const form = document.getElementById('createSurveyForm');
        const formData = new FormData(form);
        formData.append('ajax_action', 'create_survey');

        ajaxRequest(formData, function(data) {
            showAlert('success', data.message);
            form.reset();
            document.getElementById('questions').innerHTML = '';
            qCount = 0;
            
            // Refresh surveys list after a short delay
            setTimeout(() => {
                location.reload();
            }, 1500);
        });
    }

    function updateSurvey(surveyId) {
        const form = document.getElementById('updateSurveyForm' + surveyId);
        const formData = new FormData(form);

        ajaxRequest(formData, function(data) {
            showAlert('success', data.message, 'updateAlert' + surveyId);
            
            // Update the survey card title
            const surveyCard = document.querySelector('#survey-' + surveyId + ' h3');
            if (surveyCard) {
                surveyCard.textContent = form.querySelector('input[name="title"]').value;
            }
        });
    }

    function addQuestionToSurvey(surveyId) {
        const form = document.getElementById('addQuestionForm' + surveyId);
        const formData = new FormData(form);

        ajaxRequest(formData, function(data) {
            showAlert('success', data.message, 'addQuestionAlert' + surveyId);
            form.reset();
            document.getElementById('extra-new_' + surveyId).innerHTML = '';
            
            // Refresh questions list
            setTimeout(() => {
                location.reload();
            }, 1000);
        });
    }

    function updateQuestion(questionId) {
        const form = document.getElementById('updateQuestionForm' + questionId);
        const formData = new FormData(form);

        ajaxRequest(formData, function(data) {
            showAlert('success', data.message, 'updateQuestionAlert' + questionId);
        });
    }

    function deleteQuestion(questionId, surveyId) {
        if (!confirm('Are you sure you want to delete this question?')) return;

        const formData = new FormData();
        formData.append('ajax_action', 'delete_question');
        formData.append('question_id', questionId);

        ajaxRequest(formData, function(data) {
            showAlert('success', data.message);
            document.getElementById('question-' + questionId).remove();
            
            // Update question count
            const questionCount = document.getElementById('questionCount' + surveyId);
            if (questionCount) {
                questionCount.textContent = parseInt(questionCount.textContent) - 1;
            }
        });
    }

    function deleteSurvey(surveyId) {
        if (!confirm('Are you sure you want to delete this survey? This action cannot be undone.')) return;

        const formData = new FormData();
        formData.append('ajax_action', 'delete_survey');
        formData.append('survey_id', surveyId);

        ajaxRequest(formData, function(data) {
            showAlert('success', data.message);
            document.getElementById('survey-' + surveyId).remove();
            
            // Update survey count
            const surveyCount = document.getElementById('surveyCount');
            if (surveyCount) {
                surveyCount.textContent = parseInt(surveyCount.textContent) - 1;
            }
            
            // Show empty state if no surveys left
            if (parseInt(surveyCount.textContent) === 0) {
                document.getElementById('surveysContainer').innerHTML = `
                    <div class="card empty-state">
                        <i class="fas fa-clipboard-list"></i>
                        <h3 style="color: var(--text-secondary); margin-bottom: 0.5rem;">No surveys yet</h3>
                        <p>Create your first survey using the form above!</p>
                    </div>
                `;
            }
        });
    }

    function showAlert(type, message, containerId = 'formAlert') {
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert alert-${type}`;
        alertDiv.innerHTML = `
            <i class="fas fa-${type === 'success' ? 'check-circle' : 'exclamation-circle'}"></i>
            ${message}
        `;
        
        const container = document.getElementById(containerId);
        container.innerHTML = '';
        container.appendChild(alertDiv);
        
        // Auto-remove alert after 5 seconds
        setTimeout(() => {
            alertDiv.remove();
        }, 5000);
    }

    // UI Helper Functions
    function addQuestion() {
        qCount++;
        const div = document.createElement("div");
        div.classList.add("question-block");
        div.innerHTML = `
            <div class="section-title">
                <i class="fas fa-question-circle"></i>
                Question ${qCount}
            </div>
            
            <div class="form-group">
                <label>Question Text</label>
                <input type="text" name="questions[${qCount}][text]" required placeholder="Enter your question...">
            </div>

            <div class="form-group">
                <label>Question Type</label>
                <select name="questions[${qCount}][type]" onchange="handleTypeChange(this, ${qCount})">
                    <option value="text">Text Response</option>
                    <option value="multiple_choice">Multiple Choice</option>
                    <option value="rating">Rating Scale</option>
                </select>
            </div>

            <div id="extra-${qCount}"></div>
            
            <div class="button-group">
                <button type="button" class="btn btn-danger" onclick="removeQuestion(this)">
                    <i class="fas fa-trash"></i> Remove
                </button>
            </div>
        `;
        document.getElementById("questions").appendChild(div);
    }

    function removeQuestion(button) {
        button.closest('.question-block').remove();
    }

    function handleTypeChange(select, id) {
        const extraDiv = document.getElementById("extra-" + id);
        extraDiv.innerHTML = "";

        if (select.value === "multiple_choice") {
            extraDiv.innerHTML = `
                <div class="form-group">
                    <label><i class="fas fa-list"></i> Answer Options</label>
                    <div id="opts-${id}">
                        <div class="option-input">
                            <input type="text" name="questions[${id}][options][]" placeholder="Option 1">
                        </div>
                    </div>
                    <button type="button" class="btn btn-secondary" onclick="addOption(${id})">
                        <i class="fas fa-plus"></i> Add Option
                    </button>
                </div>
            `;
        }

        if (select.value === "rating") {
            extraDiv.innerHTML = `
                <div class="form-group">
                    <label><i class="fas fa-star"></i> Rating Range</label>
                    <div class="form-row">
                        <input type="number" name="questions[${id}][min]" placeholder="Min (e.g., 1)" min="1" value="1">
                        <input type="number" name="questions[${id}][max]" placeholder="Max (e.g., 5)" min="1" value="5">
                    </div>
                </div>
            `;
        }
    }

    function addOption(id) {
        const optsContainer = document.getElementById("opts-" + id);
        const optionCount = optsContainer.children.length + 1;
        const div = document.createElement("div");
        div.classList.add("option-input");
        div.innerHTML = `<input type="text" name="questions[${id}][options][]" placeholder="Option ${optionCount}">`;
        optsContainer.appendChild(div);
    }

    function handleModalTypeChange(select, id) {
        const extraDiv = document.getElementById("extra-" + id);
        extraDiv.innerHTML = "";

        if (select.value === "multiple_choice") {
            extraDiv.innerHTML = `
                <div class="form-group">
                    <label><i class="fas fa-list"></i> Answer Options</label>
                    <div id="opts-${id}">
                        <div class="option-input">
                            <input type="text" name="options[]" placeholder="Option 1">
                        </div>
                    </div>
                    <button type="button" class="btn btn-secondary" onclick="addModalOption('${id}')">
                        <i class="fas fa-plus"></i> Add Option
                    </button>
                </div>
            `;
        }

        if (select.value === "rating") {
            extraDiv.innerHTML = `
                <div class="form-group">
                    <label><i class="fas fa-star"></i> Rating Range</label>
                    <div class="form-row">
                        <input type="number" name="min" placeholder="Min (e.g., 1)" min="1" value="1">
                        <input type="number" name="max" placeholder="Max (e.g., 5)" min="1" value="5">
                    </div>
                </div>
            `;
        }
    }

    function addModalOption(id) {
        const optsContainer = document.getElementById("opts-" + id);
        if (optsContainer) {
            const optionCount = optsContainer.children.length + 1;
            const div = document.createElement("div");
            div.classList.add("option-input");
            div.innerHTML = `<input type="text" name="options[]" placeholder="Option ${optionCount}">`;
            optsContainer.appendChild(div);
        }
    }

    function openSurveyModal(surveyId) {
        document.getElementById("surveyModal" + surveyId).style.display = "block";
        document.body.style.overflow = "hidden";
    }

    function closeSurveyModal(surveyId) {
        document.getElementById("surveyModal" + surveyId).style.display = "none";
        document.body.style.overflow = "auto";
    }

    // Notification Modal Functionality
    function initializeNotificationModal() {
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
    }

    window.onclick = function(event) {
        if (event.target.classList.contains('modal')) {
            event.target.style.display = "none";
            document.body.style.overflow = "auto";
        }
        if (event.target.id === 'notification-modal-overlay') {
            closeNotificationModal();
        }
    }

    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            const openModals = document.querySelectorAll('.modal[style*="block"]');
            openModals.forEach(modal => {
                modal.style.display = 'none';
                document.body.style.overflow = 'auto';
            });
            closeNotificationModal();
        }
    });

    function closeNotificationModal() {
        const notificationModal = document.getElementById('notification-modal');
        const modalOverlay = document.getElementById('notification-modal-overlay');
        if (notificationModal) {
            notificationModal.classList.remove('active');
            modalOverlay.classList.remove('active');
            document.body.style.overflow = '';
        }
    }
</script>
</body>
</html>