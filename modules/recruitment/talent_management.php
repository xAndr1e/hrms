<?php
// Database configuration
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "demo";

// Start session for messages
session_start();

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Initialize variables for edit functionality
$edit_id = null;
$edit_position_title = '';
$edit_department = '';
$edit_required_count = '';
$edit_current_count = '';

// Handle form submission for new positions
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['add_position'])) {
        $position_title = $_POST['position_title'];
        $department = $_POST['department'];
        $required_count = (int)$_POST['required_count'];
        $current_count = (int)$_POST['current_count'];
        $gap = $required_count - $current_count;

        // Determine demand level based on gap
        if ($gap >= 3) {
            $demand_level = "High";
        } elseif ($gap >= 1) {
            $demand_level = "Medium";
        } else {
            $demand_level = "Low";
        }

        // Insert new position
        $stmt = $conn->prepare("INSERT INTO rao_job_demand (position_title, department, required_count, current_count, gap, demand_level) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param("ssiiis", $position_title, $department, $required_count, $current_count, $gap, $demand_level);

        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Position added successfully!";
        } else {
            $_SESSION['error_message'] = "Error adding position: " . $stmt->error;
        }
        $stmt->close();

        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    if (isset($_POST['update_position'])) {
        $id = (int)$_POST['edit_id'];
        $position_title = $_POST['position_title'];
        $department = $_POST['department'];
        $required_count = (int)$_POST['required_count'];
        $current_count = (int)$_POST['current_count'];
        $gap = $required_count - $current_count;

        if ($gap >= 3) {
            $demand_level = "High";
        } elseif ($gap >= 1) {
            $demand_level = "Medium";
        } else {
            $demand_level = "Low";
        }

        $stmt = $conn->prepare("UPDATE rao_job_demand SET position_title=?, department=?, required_count=?, current_count=?, gap=?, demand_level=? WHERE id=?");
        $stmt->bind_param("ssiiisi", $position_title, $department, $required_count, $current_count, $gap, $demand_level, $id);

        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Position updated successfully!";
        } else {
            $_SESSION['error_message'] = "Error updating position: " . $stmt->error;
        }
        $stmt->close();

        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    if (isset($_POST['delete_position'])) {
        $id = (int)$_POST['delete_id'];
        $stmt = $conn->prepare("DELETE FROM rao_job_demand WHERE id = ?");
        $stmt->bind_param("i", $id);

        if ($stmt->execute()) {
            $_SESSION['success_message'] = "Position deleted successfully!";
        } else {
            $_SESSION['error_message'] = "Error deleting position: " . $stmt->error;
        }
        $stmt->close();

        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    if (isset($_POST['edit_position'])) {
        $id = (int)$_POST['edit_id'];
        $stmt = $conn->prepare("SELECT * FROM rao_job_demand WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows > 0) {
            $position = $result->fetch_assoc();
            $edit_id = $position['id'];
            $edit_position_title = $position['position_title'];
            $edit_department = $position['department'];
            $edit_required_count = $position['required_count'];
            $edit_current_count = $position['current_count'];
        } else {
            $_SESSION['error_message'] = "Position not found!";
        }
        $stmt->close();
    }
}

// Get all job demand data
$result = $conn->query("SELECT * FROM rao_job_demand ORDER BY gap DESC");
$positions = [];
while ($row = $result->fetch_assoc()) {
    $positions[] = $row;
}

// Calculate statistics
$total_required = array_sum(array_column($positions, 'required_count'));
$total_current = array_sum(array_column($positions, 'current_count'));
$total_gap = $total_required - $total_current;

// Get high demand positions
$high_demand = array_filter($positions, function ($pos) {
    return $pos['gap'] > 0;
});

// Group by department
$departments = [];
foreach ($positions as $pos) {
    $dept = $pos['department'];
    if (!isset($departments[$dept])) {
        $departments[$dept] = [
            'required' => 0,
            'current' => 0,
            'gap' => 0,
            'positions' => 0
        ];
    }
    $departments[$dept]['required'] += $pos['required_count'];
    $departments[$dept]['current'] += $pos['current_count'];
    $departments[$dept]['gap'] += $pos['gap'];
    $departments[$dept]['positions'] += 1;
}

// Prepare data for charts
$position_labels = [];
$position_required = [];
$position_current = [];
$department_labels = [];
$department_gaps = [];

foreach ($positions as $pos) {
    $position_labels[] = $pos['position_title'];
    $position_required[] = $pos['required_count'];
    $position_current[] = $pos['current_count'];
}

foreach ($departments as $dept_name => $dept_data) {
    $department_labels[] = $dept_name;
    $department_gaps[] = $dept_data['gap'];
}

// Retrieve session messages
$success_message = isset($_SESSION['success_message']) ? $_SESSION['success_message'] : null;
$error_message = isset($_SESSION['error_message']) ? $_SESSION['error_message'] : null;

unset($_SESSION['success_message']);
unset($_SESSION['error_message']);
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HRMS Dashboard | Job Demand Analyzer</title>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: var(--bg-primary);
            color: var(--text-primary);
            display: flex;
            min-height: 100vh;
            overflow-x: hidden;
        }

        /* Main Content */
        .main-content {
            flex: 1;
            padding: 20px;
            width: 100%;
        }

        /* Header */
        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }

        .header-left {
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .back-button {
            background: var(--bg-secondary);
            color: var(--text-primary);
            border: 1px solid var(--border);
            padding: 10px 18px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-size: 14px;
        }

        .back-button:hover {
            background: var(--bg-tertiary);
            border-color: var(--accent);
            transform: translateX(-3px);
        }

        .page-title {
            font-size: 1.8rem;
            font-weight: 600;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--gradient);
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
        }

        .user-name {
            color: var(--text-secondary);
        }

        /* Dashboard Cards */
        .dashboard-cards {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .card {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px var(--shadow);
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px var(--shadow);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .card-title {
            font-size: 0.9rem;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .card-icon {
            width: 45px;
            height: 45px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
        }

        .icon-primary {
            background: rgba(0, 217, 255, 0.15);
            color: var(--accent);
        }

        .icon-success {
            background: rgba(0, 255, 136, 0.15);
            color: var(--success);
        }

        .icon-warning {
            background: rgba(255, 165, 2, 0.15);
            color: var(--warning);
        }

        .icon-danger {
            background: rgba(255, 71, 87, 0.15);
            color: var(--danger);
        }

        .card-value {
            font-size: 2.2rem;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .card-footer {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        /* Charts */
        .chart-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }

        .chart-card {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px var(--shadow);
        }

        .chart-title {
            font-size: 1.2rem;
            margin-bottom: 20px;
            color: var(--text-primary);
        }

        .chart-container {
            position: relative;
            height: 300px;
        }

        /* Table */
        .table-container {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px var(--shadow);
            margin-bottom: 30px;
        }

        .table-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }

        .table-title {
            font-size: 1.2rem;
            color: var(--text-primary);
        }

        .btn-primary {
            background: var(--accent);
            color: var(--text-primary);
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            transition: background 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
            font-weight: 500;
        }

        .btn-primary:hover {
            background: var(--accent-hover);
        }

        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
        }

        th,
        td {
            padding: 14px 16px;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }

        th {
            color: var(--text-secondary);
            font-weight: 600;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        tr:hover {
            background: rgba(255, 255, 255, 0.03);
        }

        .badge {
            padding: 6px 14px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }

        .badge-high {
            background: rgba(255, 71, 87, 0.2);
            color: var(--danger);
        }

        .badge-medium {
            background: rgba(255, 165, 2, 0.2);
            color: var(--warning);
        }

        .badge-low {
            background: rgba(0, 255, 136, 0.2);
            color: var(--success);
        }

        .actions {
            display: flex;
            gap: 10px;
        }

        .btn-icon {
            width: 34px;
            height: 34px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            border: none;
            transition: all 0.3s ease;
            background: transparent;
            color: var(--text-secondary);
        }

        .btn-edit:hover {
            background: rgba(0, 217, 255, 0.2);
            color: var(--accent);
        }

        .btn-delete:hover {
            background: rgba(255, 71, 87, 0.2);
            color: var(--danger);
        }

        /* Modal */
        .form-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0, 0, 0, 0.85);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }

        .form-modal.active {
            display: flex;
        }

        .form-container {
            background: var(--bg-card);
            border-radius: 12px;
            width: 500px;
            max-width: 100%;
            padding: 30px;
            box-shadow: 0 10px 40px var(--shadow);
        }

        .form-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .form-title {
            font-size: 1.4rem;
            font-weight: 600;
        }

        .close-btn {
            background: none;
            border: none;
            font-size: 28px;
            cursor: pointer;
            color: var(--text-muted);
            transition: color 0.3s ease;
        }

        .close-btn:hover {
            color: var(--text-primary);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: var(--text-secondary);
            font-weight: 500;
        }

        .form-control {
            width: 100%;
            padding: 12px 16px;
            background: var(--bg-secondary);
            border: 1px solid var(--border);
            border-radius: 8px;
            color: var(--text-primary);
            font-size: 14px;
            transition: border-color 0.3s ease;
        }

        .form-control:focus {
            outline: none;
            border-color: var(--accent);
        }

        select.form-control {
            appearance: none;
            background-image: url("data:image/svg+xml;charset=UTF-8,%3csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2300d9ff' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3e%3cpolyline points='6 9 12 15 18 9'%3e%3c/polyline%3e%3c/svg%3e");
            background-repeat: no-repeat;
            background-position: right 12px center;
            background-size: 16px;
            padding-right: 40px;
        }

        .btn-block {
            width: 100%;
        }

        /* Messages */
        .message {
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 0.95rem;
        }

        .message-success {
            background: rgba(0, 255, 136, 0.15);
            color: var(--success);
            border-left: 3px solid var(--success);
        }

        .message-error {
            background: rgba(255, 71, 87, 0.15);
            color: var(--danger);
            border-left: 3px solid var(--danger);
        }

        /* Responsive */
        @media (max-width: 1200px) {
            .chart-grid {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .dashboard-cards {
                grid-template-columns: 1fr;
            }

            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }

            .page-title {
                font-size: 1.4rem;
            }

            .table-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
        }

        /* Scrollbar */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        ::-webkit-scrollbar-track {
            background: var(--bg-secondary);
        }

        ::-webkit-scrollbar-thumb {
            background: var(--border);
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: var(--accent);
        }
    </style>
</head>

<body>
    <div class="main-content">
        <!-- Header -->
        <header class="header">
            <div class="header-left">
                <a href="dashboard.php" class="back-button">
                    <i class="fas fa-arrow-left"></i> Back to Home
                </a>
                <h1 class="page-title">Job Demand Analyzer</h1>
            </div>
            <div class="user-info">
                <div class="user-avatar">AD</div>
                <div class="user-name">Admin User</div>
            </div>
        </header>

        <!-- Messages -->
        <?php if ($success_message): ?>
            <div class="message message-success">
                <i class="fas fa-check-circle"></i>
                <span><?php echo $success_message; ?></span>
            </div>
        <?php endif; ?>

        <?php if ($error_message): ?>
            <div class="message message-error">
                <i class="fas fa-exclamation-circle"></i>
                <span><?php echo $error_message; ?></span>
            </div>
        <?php endif; ?>

        <!-- Dashboard Cards -->
        <div class="dashboard-cards">
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Total Required</div>
                    <div class="card-icon icon-primary">
                        <i class="fas fa-briefcase"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $total_required; ?></div>
                <div class="card-footer">Across all departments</div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div class="card-title">Current Staffing</div>
                    <div class="card-icon icon-success">
                        <i class="fas fa-user-check"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $total_current; ?></div>
                <div class="card-footer">Filled positions</div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div class="card-title">Total Gap</div>
                    <div class="card-icon icon-warning">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $total_gap; ?></div>
                <div class="card-footer">Unfilled positions</div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div class="card-title">High Demand</div>
                    <div class="card-icon icon-danger">
                        <i class="fas fa-chart-line"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo count($high_demand); ?></div>
                <div class="card-footer">Require immediate attention</div>
            </div>
        </div>

        <!-- Charts -->
        <div class="chart-grid">
            <div class="chart-card">
                <h2 class="chart-title">Staffing Gap by Position</h2>
                <div class="chart-container">
                    <canvas id="positionChart"></canvas>
                </div>
            </div>

            <div class="chart-card">
                <h2 class="chart-title">Staffing by Department</h2>
                <div class="chart-container">
                    <canvas id="departmentChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Table -->
        <div class="table-container">
            <div class="table-header">
                <h2 class="table-title">Position Demand Analysis</h2>
                <button class="btn-primary" onclick="openForm('add')">
                    <i class="fas fa-plus"></i> Add Position
                </button>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Position Title</th>
                            <th>Department</th>
                            <th>Required</th>
                            <th>Current</th>
                            <th>Gap</th>
                            <th>Demand Level</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($positions as $position): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($position['position_title']); ?></td>
                                <td><?php echo htmlspecialchars($position['department']); ?></td>
                                <td><?php echo $position['required_count']; ?></td>
                                <td><?php echo $position['current_count']; ?></td>
                                <td><?php echo $position['gap']; ?></td>
                                <td>
                                    <span class="badge badge-<?php echo strtolower($position['demand_level']); ?>">
                                        <?php echo $position['demand_level']; ?>
                                    </span>
                                </td>
                                <td class="actions">
                                    <form method="post" style="display: inline;">
                                        <input type="hidden" name="edit_id" value="<?php echo $position['id']; ?>">
                                        <button type="submit" name="edit_position" class="btn-icon btn-edit" title="Edit">
                                            <i class="fas fa-edit"></i>
                                        </button>
                                    </form>
                                    <form method="post" style="display: inline;">
                                        <input type="hidden" name="delete_id" value="<?php echo $position['id']; ?>">
                                        <button type="submit" name="delete_position" class="btn-icon btn-delete" title="Delete" onclick="return confirm('Are you sure?')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Form Modal -->
    <div class="form-modal" id="formModal">
        <div class="form-container">
            <div class="form-header">
                <h2 class="form-title"><?php echo $edit_id ? 'Edit Position' : 'Add New Position'; ?></h2>
                <button class="close-btn" onclick="closeForm()">&times;</button>
            </div>
            <form method="post">
                <?php if ($edit_id): ?>
                    <input type="hidden" name="edit_id" value="<?php echo $edit_id; ?>">
                <?php endif; ?>

                <div class="form-group">
                    <label for="position_title">Position Title</label>
                    <input type="text" id="position_title" name="position_title" class="form-control"
                        value="<?php echo htmlspecialchars($edit_position_title); ?>" required>
                </div>

                <div class="form-group">
                    <label for="department">Department</label>
                    <select id="department" name="department" class="form-control" required>
                        <option value="">Select Department</option>
                        <option value="Faculty" <?php echo $edit_department == 'Faculty' ? 'selected' : ''; ?>>Faculty</option>
                        <option value="HR/Staff" <?php echo $edit_department == 'HR/Staff' ? 'selected' : ''; ?>>HR/Staff</option>
                        <option value="Liabilities" <?php echo $edit_department == 'Liabilities' ? 'selected' : ''; ?>>Liabilities</option>

                    </select>
                </div>

                <div class="form-group">
                    <label for="required_count">Required Count</label>
                    <input type="number" id="required_count" name="required_count" min="0"
                        value="<?php echo $edit_required_count; ?>" class="form-control" required>
                </div>

                <div class="form-group">
                    <label for="current_count">Current Count</label>
                    <input type="number" id="current_count" name="current_count" min="0"
                        value="<?php echo $edit_current_count; ?>" class="form-control" required>
                </div>

                <?php if ($edit_id): ?>
                    <button type="submit" name="update_position" class="btn-primary btn-block">
                        <i class="fas fa-save"></i> Update Position
                    </button>
                <?php else: ?>
                    <button type="submit" name="add_position" class="btn-primary btn-block">
                        <i class="fas fa-plus"></i> Add Position
                    </button>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <script>
        // Chart data
        const positionData = {
            labels: <?php echo json_encode($position_labels); ?>,
            required: <?php echo json_encode($position_required); ?>,
            current: <?php echo json_encode($position_current); ?>
        };

        const departmentData = {
            labels: <?php echo json_encode($department_labels); ?>,
            gaps: <?php echo json_encode($department_gaps); ?>
        };

        // Position Chart
        const positionCtx = document.getElementById('positionChart').getContext('2d');
        const positionChart = new Chart(positionCtx, {
            type: 'bar',
            data: {
                labels: positionData.labels,
                datasets: [{
                    label: 'Required',
                    data: positionData.required,
                    backgroundColor: '#00d9ff',
                    borderColor: '#00d9ff',
                    borderWidth: 0,
                    borderRadius: 6
                }, {
                    label: 'Current',
                    data: positionData.current,
                    backgroundColor: '#6c5ce7',
                    borderColor: '#6c5ce7',
                    borderWidth: 0,
                    borderRadius: 6
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                        labels: {
                            color: '#b8b8d4',
                            font: {
                                size: 12
                            },
                            padding: 15,
                            usePointStyle: true
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        grid: {
                            color: 'rgba(58, 58, 92, 0.3)',
                            drawBorder: false
                        },
                        ticks: {
                            color: '#8b8ba7',
                            font: {
                                size: 11
                            }
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        },
                        ticks: {
                            color: '#8b8ba7',
                            font: {
                                size: 11
                            },
                            maxRotation: 45,
                            minRotation: 45
                        }
                    }
                }
            }
        });

        // Department Chart
        const departmentCtx = document.getElementById('departmentChart').getContext('2d');
        const departmentChart = new Chart(departmentCtx, {
            type: 'doughnut',
            data: {
                labels: departmentData.labels,
                datasets: [{
                    data: departmentData.gaps,
                    backgroundColor: [
                        '#00d9ff',
                        '#6c5ce7',
                        '#00ff88',
                        '#ffa502',
                        '#ff4757',
                        '#00bfef',
                        '#5f27cd',
                        '#48dbfb'
                    ],
                    borderWidth: 0,
                    hoverOffset: 10
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'right',
                        labels: {
                            color: '#b8b8d4',
                            font: {
                                size: 11
                            },
                            padding: 12,
                            usePointStyle: true
                        }
                    }
                },
                cutout: '65%'
            }
        });

        // Modal functions
        function openForm(type) {
            document.getElementById('formModal').classList.add('active');
        }

        function closeForm() {
            document.getElementById('formModal').classList.remove('active');
        }

        // Close modal on outside click
        window.onclick = function(event) {
            const modal = document.getElementById('formModal');
            if (event.target === modal) {
                closeForm();
            }
        };

        // Auto-open edit form
        <?php if ($edit_id): ?>
            document.addEventListener('DOMContentLoaded', function() {
                openForm('edit');
            });
        <?php endif; ?>

        // Chart resize
        window.addEventListener('resize', function() {
            positionChart.resize();
            departmentChart.resize();
        });

        setTimeout(() => {
            positionChart.resize();
            departmentChart.resize();
        }, 100);
    </script>
</body>

</html>

<?php
$conn->close();
?>