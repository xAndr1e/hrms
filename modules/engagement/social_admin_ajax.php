<?php
include 'db.php';
session_start();

// Get POST parameters
$page = $_POST['page'] ?? 1;
$search_term = $_POST['search'] ?? '';
$filter_date = $_POST['filter_date'] ?? '';
$filter_author = $_POST['filter_author'] ?? '';
$filter_featured = $_POST['filter_featured'] ?? '';

// Your existing pagination logic here, but only output the table HTML
$employees_per_page = 10;
$offset = ($page - 1) * $employees_per_page;

// ... rest of your pagination code from the original file

// Output only the table HTML (not the entire page)
?>
<div class="table-container">
    <table>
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
                    <td colspan="6" style="text-align: center; color: var(--text-muted); font-style: italic;">
                        No employees found on this page.
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($participation as $row): ?>
                <tr>
                    <td>
                        <strong><?= htmlspecialchars($row['first_name'] . " " . $row['last_name']) ?></strong>
                        <br><small style="color: var(--text-muted);">ID: <?= $row['employee_id'] ?></small>
                    </td>
                    <td>
                        <span style="color: var(--accent); font-weight: 600;"><?= $row['post_count'] ?></span>
                    </td>
                    <td>
                        <span style="color: var(--success); font-weight: 600;"><?= $row['comment_count'] ?></span>
                    </td>
                    <td>
                        <span style="color: var(--warning); font-weight: 600;"><?= $row['like_count'] ?></span>
                    </td>
                    <td>
                        <?php 
                        $last_activity = max($row['last_post'] ?? '', $row['last_comment'] ?? '');
                        if ($last_activity): 
                        ?>
                            <span class="user-active"><?= date('M j, Y', strtotime($last_activity)) ?></span>
                        <?php else: ?>
                            <span class="user-inactive">No activity</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button class="btn btn-primary btn-sm" onclick="viewUserActivity(<?= $row['employee_id'] ?>, '<?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?>')" title="View user activity">
                            📊 Details
                        </button>
                        <button class="btn btn-warning btn-sm" onclick="viewUserPosts(<?= $row['employee_id'] ?>, '<?= htmlspecialchars($row['first_name'] . ' ' . $row['last_name']) ?>')" title="View user posts">
                            📝 Posts
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Pagination controls for AJAX -->
<?php if ($total_pages > 1): ?>
<div class="pagination">
    <div class="pagination-controls">
        <?php if ($page > 1): ?>
            <a href="?page=1" class="btn btn-primary btn-sm" onclick="loadUserAnalytics(1); return false;">
                ⏮️ First
            </a>
            <a href="?page=<?= $page - 1 ?>" class="btn btn-primary btn-sm" onclick="loadUserAnalytics(<?= $page - 1 ?>); return false;">
                ◀️ Previous
            </a>
        <?php endif; ?>

        <span class="pagination-info">
            Page <?= $page ?> of <?= $total_pages ?>
        </span>

        <?php if ($page < $total_pages): ?>
            <a href="?page=<?= $page + 1 ?>" class="btn btn-primary btn-sm" onclick="loadUserAnalytics(<?= $page + 1 ?>); return false;">
                Next ▶️
            </a>
            <a href="?page=<?= $total_pages ?>" class="btn btn-primary btn-sm" onclick="loadUserAnalytics(<?= $total_pages ?>); return false;">
                Last ⏭️
            </a>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>