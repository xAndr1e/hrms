<?php
include "db.php";
session_start();

if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'employee') {
    header("Location: login.php");
    exit;
}

$username = $_SESSION['username'] ?? "Employee";
$employee_id = $_SESSION['employee_id'] ?? 0;

if (!$employee_id) {
    header("Location: login.php");
    exit;
}

// Initialize read_messages session array if it doesn't exist
if (!isset($_SESSION['read_messages'])) {
    $_SESSION['read_messages'] = [];
}

// ---- Handle actions: add comment, send message ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Add comment
    if (isset($_POST['add_comment'])) {
        $aid = (int)($_POST['announcement_id'] ?? 0);
        $text = trim($_POST['comment_text'] ?? '');
        if ($aid > 0 && $text !== '') {
            $stmt = $pdo->prepare("INSERT INTO ee_comments (announcement_id, employee_id, comment_text, created_at) VALUES (?, ?, ?, NOW())");
            $stmt->execute([$aid, $employee_id, $text]);
        }
        header("Location: communication_employee.php");
        exit;
    }

    // Send direct message
    if (isset($_POST['send_message'])) {
        $receiver_id = (int)($_POST['receiver_id'] ?? 0);
        $msg = trim($_POST['message_content'] ?? '');
        if ($receiver_id > 0 && $msg !== '' && $receiver_id !== $employee_id) {
            $stmt = $pdo->prepare("INSERT INTO ee_messages (sender_id, receiver_id, content, created_at) VALUES (?, ?, ?, NOW())");
            $stmt->execute([$employee_id, $receiver_id, $msg]);
        }
        header("Location: communication_employee.php");
        exit;
    }
}

// ---- Fetch announcements with files and comments ----
$annStmt = $pdo->query("
    SELECT a.announcement_id, a.title, a.content, a.created_at, 
           CONCAT(e.first_name, ' ', e.last_name) AS author
    FROM ee_announcements a
    LEFT JOIN em_employee e ON a.created_by = e.employee_id
    ORDER BY a.created_at DESC
");
$announcements = $annStmt->fetchAll(PDO::FETCH_ASSOC) ?? [];

$files = [];
$comments = [];

if (!empty($announcements)) {
    $annIds = array_column($announcements, 'announcement_id');
    $placeholders = implode(',', array_fill(0, count($annIds), '?'));

    // Fetch files
    $fstmt = $pdo->prepare("
        SELECT announcement_id, file_path 
        FROM ee_announcement_files 
        WHERE announcement_id IN ($placeholders) 
        ORDER BY uploaded_at ASC
    ");
    $fstmt->execute($annIds);
    foreach ($fstmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $files[$r['announcement_id']][] = $r['file_path'];
    }

    // Fetch comments
    $cstmt = $pdo->prepare("
        SELECT c.announcement_id, c.comment_id, c.employee_id, c.comment_text, c.created_at,
               CONCAT(e.first_name, ' ', e.last_name) AS commenter
        FROM ee_comments c
        LEFT JOIN em_employee e ON c.employee_id = e.employee_id
        WHERE c.announcement_id IN ($placeholders)
        ORDER BY c.created_at ASC
    ");
    $cstmt->execute($annIds);
    foreach ($cstmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $comments[$r['announcement_id']][] = $r;
    }
}

// ---- Fetch current employee info ----
$empStmt = $pdo->prepare("SELECT CONCAT(first_name, ' ', last_name) AS full_name FROM em_employee WHERE employee_id = ?");
$empStmt->execute([$employee_id]);
$currentUser = $empStmt->fetch(PDO::FETCH_ASSOC);
$userName = $currentUser['full_name'] ?? 'Employee';

// ---- Fetch all employees for recipient list ----
$empsStmt = $pdo->prepare("
    SELECT employee_id, CONCAT(first_name, ' ', last_name) AS full_name 
    FROM em_employee 
    WHERE employee_id != ? 
    ORDER BY first_name, last_name
");
$empsStmt->execute([$employee_id]);
$employees = $empsStmt->fetchAll(PDO::FETCH_ASSOC) ?? [];

// ---- Fetch messages received by current employee ----
$messagesStmt = $pdo->prepare("
    SELECT m.message_id, m.content, m.created_at,
           CONCAT(e.first_name, ' ', e.last_name) AS sender_name,
           e.employee_id AS sender_id
    FROM ee_messages m
    LEFT JOIN em_employee e ON m.sender_id = e.employee_id
    WHERE m.receiver_id = ?
    ORDER BY m.created_at DESC
");
$messagesStmt->execute([$employee_id]);
$receivedMessages = $messagesStmt->fetchAll(PDO::FETCH_ASSOC) ?? [];

// Calculate unread count
$unreadCount = 0;
foreach ($receivedMessages as $message) {
    if (!in_array($message['message_id'], $_SESSION['read_messages'])) {
        $unreadCount++;
    }
}

// Mark messages as read in session when viewing
foreach ($receivedMessages as $message) {
    if (!in_array($message['message_id'], $_SESSION['read_messages'])) {
        $_SESSION['read_messages'][] = $message['message_id'];
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Employee Communication Portal</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="styles/communication_employee.css">
</head>
<body>
    <div class="container">
        <div class="module-header">
            <a href="e.dashboard.php" class="btn-return">
                <i class="fas fa-arrow-left"></i>
                <span>Return to Dashboard</span>
            </a>
            
            <h1 class="page-title">
                <i class="fa-solid fa-bullhorn"></i> Communication
            </h1>
            
            <div class="user-info">
                <div class="user-avatar">
                    <i class="fas fa-user-shield"></i>
                </div>
                <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($username) ?></span>
                    <span class="user-role">Employee</span>
                </div>
            </div>
        </div>

        <!-- Announcements Section -->
        <section class="announcements-section">
            <?php if (empty($announcements)): ?>
                <div class="card">
                    <div class="empty-state">
                        <i class="fas fa-bullhorn"></i>
                        <p>No announcements available at the moment.</p>
                        <p>Check back later for company updates and news!</p>
                    </div>
                </div>
            <?php else: ?>
                <?php foreach ($announcements as $a): ?>
                    <div class="card announcement-card">
                        <div class="announcement-header">
                            <div>
                                <h2 class="announcement-title"><?= htmlspecialchars($a['title']) ?></h2>
                                <div class="announcement-meta">
                                    <span><i class="fas fa-user"></i> <?= htmlspecialchars($a['author'] ?? 'Unknown') ?></span>
                                    <span><i class="fas fa-calendar"></i> <?= date('M d, Y H:i', strtotime($a['created_at'])) ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="announcement-content">
                            <?= nl2br(htmlspecialchars($a['content'])) ?>
                        </div>

                        <!-- Announcement Files -->
                        <?php if (!empty($files[$a['announcement_id']])): ?>
                            <div class="announcement-files">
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
                                <div class="empty-comments">
                                    <i class="fas fa-comment-slash"></i>
                                    <p>No comments yet. Be the first to share your thoughts!</p>
                                </div>
                            <?php else: ?>
                                <div class="comments-list">
                                    <?php foreach ($comments[$a['announcement_id']] as $c): ?>
                                        <div class="comment">
                                            <div class="comment-header">
                                                <span class="comment-author"><?= htmlspecialchars($c['commenter'] ?? 'User') ?></span>
                                                <span class="comment-date"><?= date('M d, Y H:i', strtotime($c['created_at'])) ?></span>
                                            </div>
                                            <div class="comment-content">
                                                <?= nl2br(htmlspecialchars($c['comment_text'])) ?>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <!-- Add Comment Form -->
                            <form method="POST" class="comment-form">
                                <input type="hidden" name="announcement_id" value="<?= (int)$a['announcement_id'] ?>">
                                <div class="form-group">
                                    <input type="text" name="comment_text" class="form-control" placeholder="Share your thoughts..." maxlength="500" required>
                                </div>
                                <button type="submit" name="add_comment" class="btn btn-primary">
                                    <i class="fas fa-paper-plane"></i> Comment
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

    <script>
    function toggleReply(messageId, senderId) {
        const replySection = document.getElementById(`reply-${messageId}`);
        const isActive = replySection.classList.contains('active');
        
        // Close all other reply sections
        document.querySelectorAll('.reply-section').forEach(section => {
            section.classList.remove('active');
        });
        
        // Toggle current section
        if (!isActive) {
            replySection.classList.add('active');
            // Scroll to the reply section
            replySection.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        }
    }

    // Close reply sections when clicking outside
    document.addEventListener('click', function(event) {
        if (!event.target.closest('.reply-section') && !event.target.closest('.btn-toggle-reply')) {
            document.querySelectorAll('.reply-section').forEach(section => {
                section.classList.remove('active');
            });
        }
    });
    </script>
</body>
</html>