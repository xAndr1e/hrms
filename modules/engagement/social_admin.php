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

/**
 * Handle bulk actions for posts
 */
function handleBulkActions($pdo) {
    if (isset($_POST['bulk_action']) && !empty($_POST['selected_posts'])) {
        $action = $_POST['bulk_action'];
        $post_ids = $_POST['selected_posts'];
        
        foreach ($post_ids as $post_id) {
            switch ($action) {
                case 'delete':
                    deletePostWithFiles($pdo, $post_id);
                    break;
                case 'feature':
                    $stmt = $pdo->prepare("UPDATE ee_posts SET is_featured = 1 WHERE post_id = ?");
                    $stmt->execute([$post_id]);
                    break;
                case 'unfeature':
                    $stmt = $pdo->prepare("UPDATE ee_posts SET is_featured = 0 WHERE post_id = ?");
                    $stmt->execute([$post_id]);
                    break;
            }
        }
        return true;
    }
    return false;
}

/**
 * Delete post and associated files
 */
function deletePostWithFiles($pdo, $post_id) {
    // Delete associated files
    $stmt = $pdo->prepare("SELECT file_path FROM ee_post_files WHERE post_id = ?");
    $stmt->execute([$post_id]);
    $files = $stmt->fetchAll();
    
    foreach ($files as $file) {
        if (file_exists($file['file_path'])) {
            unlink($file['file_path']);
        }
    }
    
    $stmt = $pdo->prepare("DELETE FROM ee_post_files WHERE post_id = ?");
    $stmt->execute([$post_id]);
    $stmt = $pdo->prepare("DELETE FROM ee_posts WHERE post_id = ?");
    $stmt->execute([$post_id]);
    
    // Create notification for post deletion
    $notification_stmt = $pdo->prepare("
        INSERT INTO ee_notifications (type, title, message) 
        VALUES ('post', 'Post Deleted', ?)
    ");
    $notification_stmt->execute(["Post #{$post_id} has been deleted by admin"]);
}

/**
 * Handle individual post actions
 */
function handlePostActions($pdo) {
    if (isset($_POST['delete_post'])) {
        deletePostWithFiles($pdo, $_POST['post_id']);
        return true;
    }
    
    if (isset($_POST['feature_post'])) {
        $post_id = $_POST['post_id'];
        $stmt = $pdo->prepare("UPDATE ee_posts SET is_featured = 1 WHERE post_id = ?");
        $stmt->execute([$post_id]);
        
        // Create notification for featured post
        $post_info = $pdo->prepare("SELECT title FROM ee_posts WHERE post_id = ?");
        $post_info->execute([$post_id]);
        $post_title = $post_info->fetchColumn();
        
        $notification_stmt = $pdo->prepare("
            INSERT INTO ee_notifications (type, title, message, related_id) 
            VALUES ('post', 'Post Featured', ?, ?)
        ");
        $notification_stmt->execute([
            "Post '{$post_title}' has been featured by admin",
            $post_id
        ]);
        
        return true;
    }
    
    if (isset($_POST['unfeature_post'])) {
        $post_id = $_POST['post_id'];
        $stmt = $pdo->prepare("UPDATE ee_posts SET is_featured = 0 WHERE post_id = ?");
        $stmt->execute([$post_id]);
        
        // Create notification for unfeatured post
        $post_info = $pdo->prepare("SELECT title FROM ee_posts WHERE post_id = ?");
        $post_info->execute([$post_id]);
        $post_title = $post_info->fetchColumn();
        
        $notification_stmt = $pdo->prepare("
            INSERT INTO ee_notifications (type, title, message, related_id) 
            VALUES ('post', 'Post Unfeatured', ?, ?)
        ");
        $notification_stmt->execute([
            "Post '{$post_title}' has been unfeatured by admin",
            $post_id
        ]);
        
        return true;
    }
    
    return false;
}

/**
 * Handle comment deletion
 */
function handleCommentActions($pdo) {
    if (isset($_POST['delete_comment'])) {
        $comment_id = $_POST['comment_id'];
        $stmt = $pdo->prepare("DELETE FROM ee_post_comments WHERE comment_id = ?");
        $stmt->execute([$comment_id]);
        
        // Create notification for comment deletion
        $notification_stmt = $pdo->prepare("
            INSERT INTO ee_notifications (type, title, message) 
            VALUES ('post', 'Comment Deleted', ?)
        ");
        $notification_stmt->execute(["Comment #{$comment_id} has been deleted by admin"]);
        
        return true;
    }
    return false;
}

/**
 * Build WHERE clause for filters
 */
function buildWhereClause(&$params) {
    $where_conditions = [];
    $params = [];

    $filter_date = $_GET['filter_date'] ?? '';
    $filter_author = $_GET['filter_author'] ?? '';
    $filter_featured = $_GET['filter_featured'] ?? '';
    $search_term = $_GET['search'] ?? '';

    if ($filter_date) {
        $where_conditions[] = "DATE(ee_posts.created_at) = ?";
        $params[] = $filter_date;
    }

    if ($filter_author) {
        $where_conditions[] = "ee_posts.author_id = ?";
        $params[] = $filter_author;
    }

    if ($filter_featured !== '') {
        $where_conditions[] = "ee_posts.is_featured = ?";
        $params[] = $filter_featured;
    }

    if ($search_term) {
        $where_conditions[] = "(ee_posts.title LIKE ? OR ee_posts.content LIKE ?)";
        $params[] = "%$search_term%";
        $params[] = "%$search_term%";
    }

    return !empty($where_conditions) ? "WHERE " . implode(" AND ", $where_conditions) : "";
}

/**
 * Get pagination data
 */
function getPaginationData($pdo, $employees_per_page = 10) {
    $current_page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $offset = ($current_page - 1) * $employees_per_page;

    // Get total count of active employees
    $total_employees_stmt = $pdo->query("
        SELECT COUNT(*) as total 
        FROM em_employee 
        WHERE status != 'Archived'
    ");
    $total_employees = $total_employees_stmt->fetch(PDO::FETCH_ASSOC)['total'];
    $total_pages = ceil($total_employees / $employees_per_page);

    return [
        'current_page' => $current_page,
        'total_pages' => $total_pages,
        'total_employees' => $total_employees,
        'offset' => $offset,
        'employees_per_page' => $employees_per_page
    ];
}

/**
 * Get system statistics
 */
function getStatistics($pdo) {
    $total_employees_stmt = $pdo->query("SELECT COUNT(*) FROM em_employee WHERE status != 'Archived'");
    
    return [
        'total_posts' => $pdo->query("SELECT COUNT(*) FROM ee_posts")->fetchColumn(),
        'total_comments' => $pdo->query("SELECT COUNT(*) FROM ee_post_comments")->fetchColumn(),
        'total_likes' => $pdo->query("SELECT COUNT(*) FROM ee_post_likes")->fetchColumn(),
        'featured_posts' => $pdo->query("SELECT COUNT(*) FROM ee_posts WHERE is_featured = 1")->fetchColumn(),
        'active_users' => $pdo->query("SELECT COUNT(DISTINCT author_id) FROM ee_posts WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)")->fetchColumn(),
        'total_users' => $total_employees_stmt->fetchColumn()
    ];
}

// Process actions
$action_performed = false;
$action_performed = $action_performed || handleBulkActions($pdo);
$action_performed = $action_performed || handlePostActions($pdo);
$action_performed = $action_performed || handleCommentActions($pdo);

if ($action_performed) {
    header("Location: social_admin.php?" . http_build_query($_GET));
    exit;
}

// Build filters and get posts
$filter_params = [];
$where_clause = buildWhereClause($filter_params);

// Fetch posts with authors and filters
$sql = "
    SELECT ee_posts.post_id, ee_posts.title, ee_posts.content, ee_posts.is_featured, ee_posts.created_at,
           ee_posts.updated_at, em_employee.first_name, em_employee.last_name, em_employee.employee_id,
           (SELECT COUNT(*) FROM ee_post_comments WHERE ee_post_comments.post_id = ee_posts.post_id) as comment_count,
           (SELECT COUNT(*) FROM ee_post_likes WHERE ee_post_likes.post_id = ee_posts.post_id) as like_count
    FROM ee_posts
    JOIN em_employee ON ee_posts.author_id = em_employee.employee_id
    $where_clause
    ORDER BY ee_posts.created_at DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute($filter_params);
$posts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch recent comments
$stmt = $pdo->query("
    SELECT ee_post_comments.comment_id, ee_post_comments.comment_text, ee_post_comments.created_at,
           ee_post_comments.post_id, em_employee.first_name, em_employee.last_name, em_employee.employee_id,
           ee_posts.title as post_title
    FROM ee_post_comments
    JOIN em_employee ON ee_post_comments.employee_id = em_employee.employee_id
    JOIN ee_posts ON ee_post_comments.post_id = ee_posts.post_id
    ORDER BY ee_post_comments.created_at DESC
    LIMIT 50
");
$comments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get pagination data
$pagination = getPaginationData($pdo);
extract($pagination);

// Get user participation data
$stmt = $pdo->prepare("
    SELECT em_employee.employee_id, em_employee.first_name, em_employee.last_name,
           (SELECT COUNT(*) FROM ee_posts WHERE ee_posts.author_id = em_employee.employee_id) AS post_count,
           (SELECT COUNT(*) FROM ee_post_comments WHERE ee_post_comments.employee_id = em_employee.employee_id) AS comment_count,
           (SELECT COUNT(*) FROM ee_post_likes WHERE ee_post_likes.employee_id = em_employee.employee_id) AS like_count,
           (SELECT MAX(ee_posts.created_at) FROM ee_posts WHERE ee_posts.author_id = em_employee.employee_id) AS last_post,
           (SELECT MAX(ee_post_comments.created_at) FROM ee_post_comments WHERE ee_post_comments.employee_id = em_employee.employee_id) AS last_comment
    FROM em_employee
    WHERE em_employee.status != 'Archived'
    ORDER BY (post_count + comment_count) DESC
    LIMIT :limit OFFSET :offset
");

$stmt->bindValue(':limit', (int)$employees_per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', (int)$offset, PDO::PARAM_INT);
$stmt->execute();
$participation = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get authors for filter dropdown
$authors = $pdo->query("
    SELECT DISTINCT em_employee.employee_id, em_employee.first_name, em_employee.last_name
    FROM em_employee
    JOIN ee_posts ON em_employee.employee_id = ee_posts.author_id
    WHERE em_employee.status != 'Archived'
    ORDER BY em_employee.first_name, em_employee.last_name
")->fetchAll(PDO::FETCH_ASSOC);

// Get images for posts
$images = $pdo->query("SELECT * FROM ee_post_files")->fetchAll(PDO::FETCH_GROUP|PDO::FETCH_ASSOC);

// Get statistics
$stats = getStatistics($pdo);

// Build query string for pagination
$query_params = $_GET;
unset($query_params['page']);
$query_string = !empty($query_params) ? '&' . http_build_query($query_params) : '';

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
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Social Collaboration Admin Panel</title>
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link rel="stylesheet" href="styles/social_admin.css">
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
        <li><a href="communication_admin.php" class="menu-link"><i class="fa-solid fa-bullhorn"></i> Communication Portal</a></li>
        <li><a href="social_admin.php" class="menu-link active"><i class="fa-solid fa-handshake"></i> Social Collaboration</a></li>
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
            <i class="fa-solid fa-handshake"></i> Social Collaboration Admin
        </h1>
    </div>

    <!-- Statistics Dashboard -->
    <div class="stats-grid">
        <div class="stat-card">
            <span class="stat-number"><?= $stats['total_posts'] ?></span>
            <div class="stat-label">📝 Total Posts</div>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?= $stats['total_comments'] ?></span>
            <div class="stat-label">💬 Total Comments</div>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?= $stats['active_users'] ?></span>
            <div class="stat-label">👥 Active Users (7d)</div>
        </div>
        <div class="stat-card">
            <span class="stat-number"><?= $stats['total_users'] ?></span>
            <div class="stat-label">👥 Total Users</div>
        </div>
    </div>

    <!-- Filter Bar -->
    <div class="filter-bar">
        <form method="GET" class="filter-row">
            <div class="filter-group">
                <label for="search">🔍 Search Posts</label>
                <input type="text" name="search" id="search" value="<?= htmlspecialchars($_GET['search'] ?? '') ?>" placeholder="Search title or content...">
            </div>
            <div class="filter-group">
                <label for="filter_date">📅 Date</label>
                <input type="date" name="filter_date" id="filter_date" value="<?= htmlspecialchars($_GET['filter_date'] ?? '') ?>">
            </div>
            <div class="filter-group">
                <label for="filter_author">👤 Author</label>
                <select name="filter_author" id="filter_author">
                    <option value="">All Authors</option>
                    <?php foreach ($authors as $author): ?>
                        <option value="<?= $author['employee_id'] ?>" <?= ($_GET['filter_author'] ?? '') == $author['employee_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($author['first_name'] . ' ' . $author['last_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label for="filter_featured">⭐ Featured</label>
                <select name="filter_featured" id="filter_featured">
                    <option value="">All Posts</option>
                    <option value="1" <?= ($_GET['filter_featured'] ?? '') === '1' ? 'selected' : '' ?>>Featured Only</option>
                    <option value="0" <?= ($_GET['filter_featured'] ?? '') === '0' ? 'selected' : '' ?>>Not Featured</option>
                </select>
            </div>
            <div class="filter-group">
                <button type="submit" class="btn btn-primary">Filter</button>
                <?php if (!empty($_GET)): ?>
                    <a href="social_admin.php" class="btn btn-secondary">Clear</a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Bulk Actions -->
    <div id="bulkActions" class="bulk-actions">
        <form method="POST" class="bulk-form" onsubmit="return confirmBulkAction()">
            <input type="hidden" name="bulk_action" id="bulkActionInput" required>
            <span><strong>Bulk Actions:</strong> <span id="selectedCount">0</span> posts selected</span>
            
            <div class="bulk-buttons">
                <button type="button" class="btn btn-danger btn-sm" onclick="setBulkAction('delete')">
                    🗑️ Delete Selected
                </button>
                <button type="button" class="btn btn-success btn-sm" onclick="setBulkAction('feature')">
                    ⭐ Feature Selected
                </button>
                <button type="button" class="btn btn-warning btn-sm" onclick="setBulkAction('unfeature')">
                    📌 Unfeature Selected
                </button>
            </div>
        </form>
    </div>

                    <section class="section-card">
        <div class="section-header">
            <h2>👥 User Analytics & Management</h2>
            <div class="pagination-info">
                Page <?= $current_page ?> of <?= $total_pages ?> (<?= $total_employees ?> total employees)
            </div>
        </div>

        <!-- Pagination Controls -->
        <?php if ($total_pages > 1): ?>
            <div class="pagination">
                <div class="pagination-controls">
                    <?php if ($current_page > 1): ?>
                        <a href="?page=1<?= $query_string ?>" class="btn btn-primary btn-sm">
                            <i class="fas fa-angle-double-left"></i> First
                        </a>
                        <a href="?page=<?= $current_page - 1 ?><?= $query_string ?>" class="btn btn-primary btn-sm">
                            <i class="fas fa-angle-left"></i> Previous
                        </a>
                    <?php endif; ?>

                    <div class="page-numbers">
                        <?php
                        $start_page = max(1, $current_page - 2);
                        $end_page = min($total_pages, $current_page + 2);
                        
                        for ($i = $start_page; $i <= $end_page; $i++):
                        ?>
                            <a href="?page=<?= $i ?><?= $query_string ?>" 
                               class="btn btn-sm <?= $i == $current_page ? 'btn-accent' : 'btn-primary' ?>">
                                <?= $i ?>
                            </a>
                        <?php endfor; ?>
                    </div>

                    <?php if ($current_page < $total_pages): ?>
                        <a href="?page=<?= $current_page + 1 ?><?= $query_string ?>" class="btn btn-primary btn-sm">
                            Next <i class="fas fa-angle-right"></i>
                        </a>
                        <a href="?page=<?= $total_pages ?><?= $query_string ?>" class="btn btn-primary btn-sm">
                            Last <i class="fas fa-angle-double-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="table-container">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Employee</th>
                        <th>Posts</th>
                        <th>Comments</th>
                        <th>Likes</th>
                        <th>Last Activity</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($participation)): ?>
                        <tr>
                            <td colspan="6" class="empty-table">
                                <div class="empty-state small">
                                    <div class="empty-icon">👥</div>
                                    <h4>No employees found</h4>
                                    <p>No employees match your current criteria.</p>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($participation as $row): ?>
                        <tr>
                            <td class="employee-cell">
                                <div class="employee-info">
                                    <div class="employee-name">
                                        <?= htmlspecialchars($row['first_name'] . " " . $row['last_name']) ?>
                                    </div>
                                    <div class="employee-id">
                                        ID: <?= $row['employee_id'] ?>
                                    </div>
                                </div>
                            </td>
                            <td class="stat-cell posts">
                                <span class="stat-number"><?= $row['post_count'] ?></span>
                            </td>
                            <td class="stat-cell comments">
                                <span class="stat-number"><?= $row['comment_count'] ?></span>
                            </td>
                            <td class="stat-cell likes">
                                <span class="stat-number"><?= $row['like_count'] ?></span>
                            </td>
                            <td class="activity-cell">
                                <?php 
                                $last_activity = max($row['last_post'] ?? '', $row['last_comment'] ?? '');
                                if ($last_activity): 
                                    $days_ago = floor((time() - strtotime($last_activity)) / (60 * 60 * 24));
                                ?>
                                    <div class="activity-info">
                                        <span class="activity-date"><?= date('M j, Y', strtotime($last_activity)) ?></span>
                                        <span class="activity-days <?= $days_ago > 30 ? 'inactive' : 'active' ?>">
                                            <?= $days_ago == 0 ? 'Today' : ($days_ago == 1 ? 'Yesterday' : $days_ago . ' days ago') ?>
                                        </span>
                                    </div>
                                <?php else: ?>
                                    <span class="no-activity">No activity</span>
                                <?php endif; ?>
                            </td>
                            <td class="actions-cell">
                                <div class="action-buttons">
                                    <button class="btn btn-primary btn-sm" 
                                            onclick="viewUserActivity(<?= $row['employee_id'] ?>, '<?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?>')" 
                                            title="View user activity">
                                        <i class="fas fa-chart-bar"></i> Details
                                    </button>
                                    <button class="btn btn-warning btn-sm" 
                                            onclick="viewUserPosts(<?= $row['employee_id'] ?>, '<?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?>')" 
                                            title="View user posts">
                                        <i class="fas fa-file-alt"></i> Posts
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Bottom Pagination -->
        <?php if ($total_pages > 1): ?>
            <div class="pagination bottom">
                <div class="pagination-controls">
                    <?php if ($current_page > 1): ?>
                        <a href="?page=1<?= $query_string ?>" class="btn btn-primary btn-sm">
                            <i class="fas fa-angle-double-left"></i> First
                        </a>
                        <a href="?page=<?= $current_page - 1 ?><?= $query_string ?>" class="btn btn-primary btn-sm">
                            <i class="fas fa-angle-left"></i> Previous
                        </a>
                    <?php endif; ?>

                    <span class="pagination-info">
                        Page <?= $current_page ?> of <?= $total_pages ?>
                    </span>

                    <?php if ($current_page < $total_pages): ?>
                        <a href="?page=<?= $current_page + 1 ?><?= $query_string ?>" class="btn btn-primary btn-sm">
                            Next <i class="fas fa-angle-right"></i>
                        </a>
                        <a href="?page=<?= $total_pages ?><?= $query_string ?>" class="btn btn-primary btn-sm">
                            Last <i class="fas fa-angle-double-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
    </section>

    <!-- Posts Management -->
    <section class="section-card">
        <div class="section-header">
            <h2>📝 Moderate Posts (<?= count($posts) ?>)</h2>
            <div class="section-actions">
                <label class="checkbox-label">
                    <input type="checkbox" id="selectAll" onchange="toggleAllPosts()"> Select All Posts
                </label>
            </div>
        </div>

        <?php if (empty($posts)): ?>
            <div class="empty-state">
                <div class="empty-icon">📭</div>
                <h3>No posts found</h3>
                <p>No posts match your current filter criteria.</p>
            </div>
        <?php else: ?>
            <div class="posts-grid">
                <?php foreach ($posts as $post): ?>
                    <div class="post-card <?= $post['is_featured'] ? 'featured' : '' ?>">
                        <div class="post-checkbox">
                            <input type="checkbox" name="selected_posts[]" value="<?= $post['post_id'] ?>" 
                                   class="post-checkbox-input" onchange="updateBulkActions()">
                        </div>
                        
                        <div class="post-header">
                            <div class="post-author">
                                <div class="author-avatar">
                                    <i class="fas fa-user"></i>
                                </div>
                                <div class="author-info">
                                    <div class="author-name">
                                        <?= htmlspecialchars($post['first_name'] . " " . $post['last_name']) ?>
                                    </div>
                                    <div class="post-meta">
                                        <span class="meta-item">
                                            <i class="fas fa-calendar"></i>
                                            <?= date('M j, Y • g:i A', strtotime($post['created_at'])) ?>
                                        </span>
                                        <?php if ($post['updated_at'] && $post['updated_at'] !== $post['created_at']): ?>
                                            <span class="meta-item">
                                                <i class="fas fa-edit"></i>
                                                Edited <?= date('M j, Y • g:i A', strtotime($post['updated_at'])) ?>
                                            </span>
                                        <?php endif; ?>
                                        <span class="meta-item">
                                            <i class="fas fa-hashtag"></i>
                                            #<?= $post['post_id'] ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="post-actions">
                                <?php if ($post['is_featured']): ?>
                                    <form method="POST" class="action-form">
                                        <input type="hidden" name="post_id" value="<?= $post['post_id'] ?>">
                                        <button type="submit" name="unfeature_post" class="btn btn-warning btn-sm" title="Remove from featured">
                                            <i class="fas fa-star"></i> Unfeature
                                        </button>
                                    </form>
                                <?php else: ?>
                                    <form method="POST" class="action-form">
                                        <input type="hidden" name="post_id" value="<?= $post['post_id'] ?>">
                                        <button type="submit" name="feature_post" class="btn btn-success btn-sm" title="Add to featured">
                                            <i class="fas fa-star"></i> Feature
                                        </button>
                                    </form>
                                <?php endif; ?>
                                
                                <form method="POST" class="action-form">
                                    <input type="hidden" name="post_id" value="<?= $post['post_id'] ?>">
                                    <button type="submit" name="delete_post" class="btn btn-danger btn-sm" 
                                            onclick="return confirm('Are you sure you want to delete this post?')" title="Delete post">
                                        <i class="fas fa-trash"></i> Delete
                                    </button>
                                </form>
                                
                                <button class="btn btn-primary btn-sm" 
                                        onclick="viewPost(<?= $post['post_id'] ?>, <?= htmlspecialchars(json_encode($post['content'])) ?>, '<?= htmlspecialchars($post['first_name'] . ' ' . $post['last_name']) ?>', '<?= htmlspecialchars($post['title'] ?? '') ?>')" 
                                        title="View full post">
                                    <i class="fas fa-eye"></i> View
                                </button>
                            </div>
                        </div>
                        
                        <div class="post-content">
                            <?php if (!empty($post['title'])): ?>
                                <h3 class="post-title"><?= htmlspecialchars($post['title']) ?></h3>
                            <?php endif; ?>
                            <div class="post-text">
                                <?= nl2br(htmlspecialchars(substr($post['content'], 0, 300))) ?>
                                <?= strlen($post['content']) > 300 ? '...' : '' ?>
                            </div>
                            
                            <?php if (!empty($images[$post['post_id']])): ?>
                                <div class="post-images">
                                    <?php foreach (array_slice($images[$post['post_id']], 0, 3) as $img): ?>
                                        <img src="<?= htmlspecialchars($img['file_path']) ?>" alt="Post image" loading="lazy" class="post-image">
                                    <?php endforeach; ?>
                                    <?php if (count($images[$post['post_id']]) > 3): ?>
                                        <div class="image-count">+<?= count($images[$post['post_id']]) - 3 ?> more</div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="post-stats">
                            <div class="stat-item">
                                <i class="fas fa-comment"></i>
                                <span><?= $post['comment_count'] ?> comments</span>
                            </div>
                            <div class="stat-item">
                                <i class="fas fa-heart"></i>
                                <span><?= $post['like_count'] ?> likes</span>
                            </div>
                            <div class="stat-item">
                                <i class="fas fa-id-card"></i>
                                <span>ID: <?= $post['employee_id'] ?></span>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Comments Management -->
    <section class="section-card">
        <div class="section-header">
            <h2>💬 Recent Comments (<?= count($comments) ?>)</h2>
        </div>

        <?php if (empty($comments)): ?>
            <div class="empty-state">
                <div class="empty-icon">💭</div>
                <h3>No comments found</h3>
                <p>There are no comments to display.</p>
            </div>
        <?php else: ?>
            <div class="comments-list">
                <?php foreach ($comments as $comment): ?>
                    <div class="comment-card">
                        <div class="comment-header">
                            <div class="comment-author">
                                <div class="author-avatar">
                                    <i class="fas fa-user"></i>
                                </div>
                                <div class="author-info">
                                    <div class="author-name">
                                        <?= htmlspecialchars($comment['first_name'] . " " . $comment['last_name']) ?>
                                    </div>
                                    <div class="comment-meta">
                                        <span class="meta-item">
                                            <i class="fas fa-calendar"></i>
                                            <?= date('M j, Y • g:i A', strtotime($comment['created_at'])) ?>
                                        </span>
                                        <span class="meta-item">
                                            <i class="fas fa-file-alt"></i>
                                            On: "<?= htmlspecialchars(substr($comment['post_title'], 0, 50)) ?><?= strlen($comment['post_title']) > 50 ? '...' : '' ?>"
                                        </span>
                                        <span class="meta-item">
                                            <i class="fas fa-hashtag"></i>
                                            #<?= $comment['comment_id'] ?>
                                        </span>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="comment-actions">
                                <form method="POST" class="action-form">
                                    <input type="hidden" name="comment_id" value="<?= $comment['comment_id'] ?>">
                                    <button type="submit" name="delete_comment" class="btn btn-danger btn-sm"
                                            onclick="return confirm('Are you sure you want to delete this comment?')" title="Delete comment">
                                        <i class="fas fa-trash"></i> Delete
                                    </button>
                                </form>
                                <button class="btn btn-primary btn-sm" 
                                        onclick="viewComment(<?= htmlspecialchars(json_encode($comment['comment_text'])) ?>, '<?= htmlspecialchars($comment['first_name'] . ' ' . $comment['last_name']) ?>')" 
                                        title="View full comment">
                                    <i class="fas fa-eye"></i> View
                                </button>
                            </div>
                        </div>
                        
                        <div class="comment-content">
                            <?= nl2br(htmlspecialchars(substr($comment['comment_text'], 0, 200))) ?>
                            <?= strlen($comment['comment_text']) > 200 ? '...' : '' ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<!-- View Post Modal -->
<div id="postModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title"><i class="fas fa-eye"></i> View Post</h3>
            <button class="close" onclick="closeModal('postModal')">&times;</button>
        </div>
        <div id="postModalBody" class="modal-body">
            <!-- Content will be loaded here -->
        </div>
    </div>
</div>

<!-- View Comment Modal -->
<div id="commentModal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h3 class="modal-title"><i class="fas fa-eye"></i> View Comment</h3>
            <button class="close" onclick="closeModal('commentModal')">&times;</button>
        </div>
        <div id="commentModalBody" class="modal-body">
            <!-- Content will be loaded here -->
        </div>
    </div>
</div>

<!-- User Activity Modal -->
<div id="userModal" class="modal">
    <div class="modal-content large">
        <div class="modal-header">
            <h3 class="modal-title"><i class="fas fa-chart-bar"></i> User Activity Details</h3>
            <button class="close" onclick="closeModal('userModal')">&times;</button>
        </div>
        <div id="userModalBody" class="modal-body">
            <!-- Content will be loaded here -->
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
// Bulk Actions Functionality
function updateBulkActions() {
    const checkboxes = document.querySelectorAll('input[name="selected_posts[]"]:checked');
    const bulkActions = document.getElementById('bulkActions');
    const selectedCount = document.getElementById('selectedCount');
    
    selectedCount.textContent = checkboxes.length;
    
    if (checkboxes.length > 0) {
        bulkActions.classList.add('show');
    } else {
        bulkActions.classList.remove('show');
        document.getElementById('selectAll').checked = false;
    }
    
    // Update select all checkbox
    const allCheckboxes = document.querySelectorAll('input[name="selected_posts[]"]');
    document.getElementById('selectAll').checked = checkboxes.length === allCheckboxes.length && allCheckboxes.length > 0;
}

function toggleAllPosts() {
    const selectAll = document.getElementById('selectAll').checked;
    const checkboxes = document.querySelectorAll('input[name="selected_posts[]"]');
    
    checkboxes.forEach(checkbox => {
        checkbox.checked = selectAll;
    });
    
    updateBulkActions();
}

function setBulkAction(action) {
    const checkboxes = document.querySelectorAll('input[name="selected_posts[]"]:checked');
    if (checkboxes.length === 0) {
        alert('Please select at least one post to perform bulk actions.');
        return;
    }

    const actionText = {
        'delete': 'DELETE',
        'feature': 'FEATURE', 
        'unfeature': 'UNFEATURE'
    }[action];

    if (confirm(`Are you sure you want to ${actionText} ${checkboxes.length} selected posts?`)) {
        document.getElementById('bulkActionInput').value = action;
        document.querySelector('.bulk-form').submit();
    }
}

function confirmBulkAction() {
    const action = document.querySelector('select[name="bulk_action"]').value;
    const count = document.querySelectorAll('input[name="selected_posts[]"]:checked').length;
    
    if (action === 'delete') {
        return confirm(`Are you sure you want to DELETE ${count} posts? This action cannot be undone.`);
    }
    
    return confirm(`Apply this action to ${count} selected posts?`);
}

// Modal Functions
function openModal(modalId) {
    document.getElementById(modalId).style.display = 'block';
    document.body.style.overflow = 'hidden';
}

function closeModal(modalId) {
    document.getElementById(modalId).style.display = 'none';
    document.body.style.overflow = 'auto';
}

function viewPost(postId, content, author, title = '') {
    const modalBody = document.getElementById('postModalBody');
    modalBody.innerHTML = `
        <div class="modal-user-info">
            <div class="user-avatar-small">
                <i class="fas fa-user"></i>
            </div>
            <div class="user-details">
                <strong>${author}</strong>
                <div class="user-meta">Post ID: #${postId}</div>
            </div>
        </div>
        ${title ? `<h4 class="modal-post-title">${title}</h4>` : ''}
        <div class="modal-content-text">
            <p>${content}</p>
        </div>
    `;
    openModal('postModal');
}

function viewComment(content, author) {
    const modalBody = document.getElementById('commentModalBody');
    modalBody.innerHTML = `
        <div class="modal-user-info">
            <div class="user-avatar-small">
                <i class="fas fa-user"></i>
            </div>
            <div class="user-details">
                <strong>${author}</strong>
            </div>
        </div>
        <div class="modal-content-text">
            <p>${content}</p>
        </div>
    `;
    openModal('commentModal');
}

function viewUserActivity(userId, userName) {
    const modalBody = document.getElementById('userModalBody');
    modalBody.innerHTML = `
        <div class="loading-state">
            <div class="loading-spinner">
                <i class="fas fa-spinner fa-spin"></i>
            </div>
            <h4>Loading ${userName}'s Activity</h4>
            <p>Please wait while we fetch the user details...</p>
        </div>
    `;
    openModal('userModal');
    
    // Simulate loading user activity
    setTimeout(() => {
        modalBody.innerHTML = `
            <div class="user-activity-header">
                <div class="user-profile">
                    <div class="user-avatar-large">
                        <i class="fas fa-user-tie"></i>
                    </div>
                    <div class="user-info">
                        <h4>${userName}</h4>
                        <p>Employee ID: ${userId}</p>
                    </div>
                </div>
            </div>
            
            <div class="activity-stats-grid">
                <div class="activity-stat">
                    <div class="stat-value">-</div>
                    <div class="stat-label">Posts This Week</div>
                </div>
                <div class="activity-stat">
                    <div class="stat-value">-</div>
                    <div class="stat-label">Comments This Week</div>
                </div>
                <div class="activity-stat">
                    <div class="stat-value">-</div>
                    <div class="stat-label">Avg. Engagement</div>
                </div>
            </div>
            
            <div class="activity-section">
                <h5>Recent Activity</h5>
                <div class="activity-list">
                    <p class="no-data">Detailed activity analysis would be loaded here via AJAX in a real implementation.</p>
                </div>
            </div>
        `;
    }, 1500);
}

function viewUserPosts(userId, userName) {
    const modalBody = document.getElementById('userModalBody');
    modalBody.innerHTML = `
        <div class="loading-state">
            <div class="loading-spinner">
                <i class="fas fa-spinner fa-spin"></i>
            </div>
            <h4>Loading ${userName}'s Posts</h4>
            <p>Please wait while we fetch the user's posts...</p>
        </div>
    `;
    openModal('userModal');
    
    // Simulate loading user posts
    setTimeout(() => {
        modalBody.innerHTML = `
            <div class="user-activity-header">
                <div class="user-profile">
                    <div class="user-avatar-large">
                        <i class="fas fa-user-tie"></i>
                    </div>
                    <div class="user-info">
                        <h4>${userName}'s Posts</h4>
                        <p>Employee ID: ${userId}</p>
                    </div>
                </div>
            </div>
            
            <div class="posts-overview">
                <p class="no-data">User's post history would be loaded here via AJAX in a real implementation.</p>
                <p class="no-data">This would include recent posts with options to feature, delete, or edit.</p>
            </div>
        `;
    }, 1000);
}

// Close modals when clicking outside
window.onclick = function(event) {
    const modals = ['postModal', 'commentModal', 'userModal', 'notification-modal'];
    modals.forEach(modalId => {
        const modal = document.getElementById(modalId);
        if (event.target === modal) {
            closeModal(modalId);
        }
    });
}

// Close modals with Escape key
document.addEventListener('keydown', function(event) {
    if (event.key === 'Escape') {
        closeModal('postModal');
        closeModal('commentModal');
        closeModal('userModal');
        closeModal('notification-modal');
    }
});

// Initialize bulk actions on page load
document.addEventListener('DOMContentLoaded', function() {
    updateBulkActions();
    
    // Add search enhancement
    const searchInput = document.getElementById('search');
    if (searchInput) {
        searchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                this.closest('form').submit();
            }
        });
    }
    
    // Auto-refresh statistics every 30 seconds
    setInterval(function() {
        // In a real implementation, this would update statistics via AJAX
        console.log('Statistics would be refreshed here...');
    }, 30000);
});

// Quick filter functions
function applyQuickFilter(filterType, value) {
    const url = new URL(window.location);
    url.searchParams.set(filterType, value);
    window.location.href = url.toString();
}

function clearFilters() {
    window.location.href = 'social_admin.php';
}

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
});
</script>
</body>
</html>