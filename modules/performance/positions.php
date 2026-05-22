<?php
session_start();
include 'connection.php'; // must define $conn = new mysqli(...)

// --- Access control: require login ---
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

$user_id = $_SESSION['user_id'];

// --- Fetch logged-in employee info ---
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

// --- Pagination and Search ---
$limit = 10; // items per page
$page = isset($_GET['page']) && is_numeric($_GET['page']) ? intval($_GET['page']) : 1;
$offset = ($page - 1) * $limit;
$search = $_GET['search'] ?? '';

// --- Base query ---
$search_sql = "";
$params = [];
$types = "";

if (!empty($search)) {
    $search_sql = "WHERE position LIKE ?";
    $params[] = "%$search%";
    $types .= "s";
}

// --- Count total records ---
$count_sql = "SELECT COUNT(DISTINCT position) AS total FROM em_employee $search_sql";
$stmt = $conn->prepare($count_sql);
if (!empty($search)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$total_rows = $stmt->get_result()->fetch_assoc()['total'];
$stmt->close();

$total_pages = ceil($total_rows / $limit);

// --- Fetch paginated data ---
$query = "SELECT DISTINCT position FROM em_employee $search_sql ORDER BY position ASC LIMIT ? OFFSET ?";
$stmt = $conn->prepare($query);

if (!empty($search)) {
    $params[] = $limit;
    $params[] = $offset;
    $types .= "ii";
    $stmt->bind_param($types, ...$params);
} else {
    $stmt->bind_param("ii", $limit, $offset);
}

$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html>
<head>
    <title>Positions List</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="layout.css">
    <style>
        :root {
            --bg-primary: #0f0f23;
            --bg-secondary: #1a1a2e;
            --bg-card: #252545;
            --text-primary: #ffffff;
            --text-secondary: #b8b8d4;
            --accent: #00d9ff;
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
            text-align: center;
            color: var(--accent);
            margin-bottom: 20px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            background: var(--bg-card);
            border-radius: 10px;
            overflow: hidden;
            box-shadow: 0 0 10px rgba(0,0,0,0.5);
        }
        th, td {
            padding: 10px;
            border-bottom: 1px solid var(--border);
            text-align: center;
            color: var(--text-secondary);
        }
        th {
            background: var(--bg-secondary);
            text-transform: uppercase;
            color: var(--accent);
        }
        tr:hover {
            background: rgba(255,255,255,0.05);
        }
        .btn {
            padding: 6px 14px;
            border: none;
            border-radius: 5px;
            font-weight: 600;
            cursor: pointer;
            transition: 0.3s;
        }
        .btn-config {
            background: var(--accent);
            color: #000;
            text-decoration: none;
        }
        .btn-config:hover {
            background: #00bde0;
        }
        .main {
            margin-left: 220px;
            padding: 20px;
        }
        /* Search box */
        .search-box {
            margin-bottom: 20px;
            text-align: right;
        }
        .search-box input[type="text"] {
            padding: 8px 12px;
            width: 250px;
            border-radius: 5px;
            border: 1px solid var(--border);
            background: var(--bg-card);
            color: var(--text-primary);
        }
        .search-box button {
            padding: 8px 14px;
            border: none;
            border-radius: 5px;
            background: var(--accent);
            color: #000;
            font-weight: bold;
            cursor: pointer;
        }
        .search-box button:hover {
            background: #00bde0;
        }
        /* Pagination */
        .pagination {
            margin-top: 20px;
            text-align: center;
        }
        .pagination a {
            display: inline-block;
            margin: 0 5px;
            padding: 6px 12px;
            background: var(--bg-card);
            color: var(--text-secondary);
            border: 1px solid var(--border);
            border-radius: 5px;
            text-decoration: none;
        }
        .pagination a.active {
            background: var(--accent);
            color: #000;
            font-weight: bold;
        }
        .pagination a:hover {
            background: #00bde0;
            color: #000;
        }
    </style>
</head>
<body>

<?php 
$user_role = strtolower($user_role);
include 'sidebar.php'; 
?><?php include 'header.php'; ?>

<div class="main">  
    <h2>All Employee Positions</h2>

    <!-- 🔍 Search Box -->
    <form method="GET" class="search-box">
        <input type="text" name="search" placeholder="Search position..." value="<?= htmlspecialchars($search) ?>">
        <button type="submit"><i class="fa fa-search"></i> Search</button>
    </form>

    <!-- 🧾 Table -->
    <table>
        <tr>
            <th>Position</th>
            <th>Action</th>
        </tr>
        <?php if ($result && $result->num_rows > 0): ?>
            <?php while ($row = $result->fetch_assoc()): ?>
            <tr>
                <td><?= htmlspecialchars($row['position']) ?></td>
                <td>
                    <a href="question_configuration.php?position=<?= urlencode($row['position']) ?>" class="btn btn-config">
                        Configure
                    </a>
                </td>
            </tr>
            <?php endwhile; ?>
        <?php else: ?>
            <tr><td colspan="2">No positions found.</td></tr>
        <?php endif; ?>
    </table>

    <!-- 📄 Pagination -->
    <div class="pagination">
        <?php if ($total_pages > 1): ?>
            <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>" 
                   class="<?= ($i == $page) ? 'active' : '' ?>"><?= $i ?></a>
            <?php endfor; ?>
        <?php endif; ?>
    </div>
</div>

<script src="layout.js"></script>
</body>
</html>
