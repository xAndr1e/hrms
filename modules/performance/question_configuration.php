<?php
session_start();
include 'connection.php'; // must define $conn = new mysqli(...)

// --- Access control: require login ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// --- Fetch logged-in employee name, ID & role ---
// --- Fetch logged-in employee name, ID & role (derived from department) ---
$user_query = "
    SELECT e.employee_id, e.first_name, e.last_name, e.department
    FROM user_accounts u
    LEFT JOIN em_employee e ON u.employee_id = e.employee_id
    WHERE u.user_id = ?
";
$stmt = $conn->prepare($user_query);
$stmt->bind_param("i", $user_id);
$stmt->execute();
$user_result = $stmt->get_result()->fetch_assoc();

$employee_id = $user_result['employee_id'] ?? 'N/A';
$full_name   = ($user_result['first_name'] ?? 'User') . ' ' . ($user_result['last_name'] ?? '');
$department  = $user_result['department'] ?? '';

$user_role = ($department === 'HR/STAFF') ? 'Admin' : 'Employee';
$is_admin  = (strtolower($user_role) === 'admin');

$stmt->close();

// Get position from URL
$position = $_GET['position'] ?? null;
if (!$position) {
    header("Location: positions.php");
    exit;
}

// CRUD operations
if (isset($_POST['add'])) {
    $category = $_POST['category'];
    $question = $_POST['question_text'];
    $conn->query("INSERT INTO pm_questions (category, question_text, position) VALUES ('$category', '$question', '$position')");
    header("Location: question_configuration.php?position=" . urlencode($position));
    exit;
}

if (isset($_POST['update'])) {
    $id = $_POST['id'];
    $category = $_POST['category'];
    $question = $_POST['question_text'];
    $conn->query("UPDATE pm_questions SET category='$category', question_text='$question' WHERE id=$id");
    header("Location: question_configuration.php?position=" . urlencode($position));
    exit;
}

if (isset($_GET['delete'])) {
    $id = $_GET['delete'];
    $conn->query("DELETE FROM pm_questions WHERE id=$id");
    header("Location: question_configuration.php?position=" . urlencode($position));
    exit;
}

// Get all questions for this position
$result = $conn->query("SELECT * FROM pm_questions WHERE position='$position' ORDER BY category ASC, id ASC");
?>
<!DOCTYPE html>
<html>
<head>
    <title>Configure Questions - <?= htmlspecialchars($position) ?></title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --bg-primary: #0f0f23;
            --bg-secondary: #1a1a2e;
            --bg-card: #252545;
            --text-primary: #ffffff;
            --text-secondary: #b8b8d4;
            --accent: #00d9ff;
            --success: #00ff88;
            --danger: #ff4757;
            --border: #3a3a5c;
        }
        body {
            background: var(--bg-primary);
            color: var(--text-primary);
            font-family: 'Segoe UI', sans-serif;
            margin: 0;
            padding: 20px;
        }
        h2 {
            color: var(--accent);
            text-align: center;
            margin-bottom: 10px;
        }
        a.back {
            display: inline-block;
            margin-bottom: 20px;
            color: var(--accent);
            text-decoration: none;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            background: var(--bg-card);
            border-radius: 8px;
            overflow: hidden;
        }
        th, td {
            padding: 10px;
            border-bottom: 1px solid var(--border);
            text-align: center;
        }
        th {
            background: var(--bg-secondary);
        }
        .btn {
            padding: 6px 14px;
            border: none;
            border-radius: 5px;
            font-weight: 600;
            cursor: pointer;
        }
        .btn-add {
            background: var(--accent);
            color: #000;
            margin-bottom: 10px;
            float: right;
        }
        .btn-edit {
            background: var(--success);
            color: #000;
        }
        .btn-delete {
            background: var(--danger);
            color: #fff;
        }
        /* Modal */
        .modal {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.7);
            z-index: 10;
        }
        .modal-content {
            background: var(--bg-card);
            margin: 8% auto;
            padding: 20px;
            border: 1px solid var(--border);
            border-radius: 10px;
            width: 400px;
        }
        input[type=text] {
            width: 100%;
            padding: 8px;
            margin: 6px 0;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: var(--bg-secondary);
            color: var(--text-primary);
        }
        .close {
            float: right;
            color: var(--text-secondary);
            cursor: pointer;
        }
        .close:hover { color: var(--accent); }
    </style>
</head>
<body>
<?php 
$user_role = strtolower($user_role);
include 'sidebar.php'; 
?><?php include 'header.php'; ?>
<div class="main">  

<a href="positions.php" class="back"><i class="fa fa-arrow-left"></i> Back to Positions</a>
<h2>Questions for <?= htmlspecialchars($position) ?></h2>

<button id="openModal" class="btn btn-add">+ Add Question</button>

<!-- Add Modal -->
<div id="addModal" class="modal">
    <div class="modal-content">
        <span class="close" id="closeModal">&times;</span>
        <h3>Add Question</h3>
        <form method="POST">
            <input type="text" name="category" placeholder="Category" required><br>
            <input type="text" name="question_text" placeholder="Question Text" required><br>
            <button type="submit" name="add" class="btn btn-add">Save</button>
        </form>
    </div>
</div>

<!-- Edit Modal -->
<div id="editModal" class="modal">
    <div class="modal-content">
        <span class="close" id="closeEdit">&times;</span>
        <h3>Edit Question</h3>
        <form method="POST">
            <input type="hidden" name="id" id="edit_id">
            <input type="text" name="category" id="edit_category" placeholder="Category" required><br>
            <input type="text" name="question_text" id="edit_question" placeholder="Question Text" required><br>
            <button type="submit" name="update" class="btn btn-edit">Update</button>
        </form>
    </div>
</div>

<table>
    <tr>
        <th>Category</th>
        <th>Question</th>
        <th>Actions</th>
    </tr>
    <?php while ($q = $result->fetch_assoc()): ?>
    <tr>
        <td><?= htmlspecialchars($q['category']) ?></td>
        <td><?= htmlspecialchars($q['question_text']) ?></td>
        <td>
            <button class="btn btn-edit editBtn"
                data-id="<?= $q['id'] ?>"
                data-category="<?= htmlspecialchars($q['category'], ENT_QUOTES) ?>"
                data-question="<?= htmlspecialchars($q['question_text'], ENT_QUOTES) ?>"
            >Edit</button>
            <a href="?delete=<?= $q['id'] ?>&position=<?= urlencode($position) ?>" class="btn btn-delete" onclick="return confirm('Delete this question?')">Delete</a>
        </td>
    </tr>
    <?php endwhile; ?>
</table>

<script>
const addModal = document.getElementById("addModal");
const addBtn = document.getElementById("openModal");
const closeAdd = document.getElementById("closeModal");
if (addBtn) addBtn.onclick = () => addModal.style.display = "block";
if (closeAdd) closeAdd.onclick = () => addModal.style.display = "none";
window.onclick = e => { if (e.target == addModal) addModal.style.display = "none"; }

const editModal = document.getElementById("editModal");
const closeEdit = document.getElementById("closeEdit");
document.querySelectorAll(".editBtn").forEach(btn => {
    btn.onclick = function() {
        document.getElementById("edit_id").value = this.dataset.id;
        document.getElementById("edit_category").value = this.dataset.category;
        document.getElementById("edit_question").value = this.dataset.question;
        editModal.style.display = "block";
    }
});
if (closeEdit) closeEdit.onclick = () => editModal.style.display = "none";
window.onclick = e => { if (e.target == editModal) editModal.style.display = "none"; }
</script>

</body>
</html>
