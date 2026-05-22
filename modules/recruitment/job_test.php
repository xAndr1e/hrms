<?php
// Database connection settings
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "demo";

// Create connection
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Fetch applicants for dropdown
$applicants_sql = "SELECT id, full_name, email, position FROM rao_applications WHERE application_status = 'Accepted' ORDER BY full_name";
$applicants_result = $conn->query($applicants_sql);
$applicants = [];
while ($row = $applicants_result->fetch_assoc()) {
    $applicants[] = $row;
}

// Handle insert new examinee
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_examinee'])) {
    $application_id = $_POST['application_id'];
    $course = $_POST['course'];
    $test_score = !empty($_POST['test_score']) ? $_POST['test_score'] : null;
    $test_date = !empty($_POST['test_date']) ? $_POST['test_date'] : null;
    $to_offer = isset($_POST['to_offer']) ? 1 : 0;
    
    // Get applicant details
    $applicant_sql = "SELECT full_name, email FROM rao_applications WHERE id = ?";
    $stmt = $conn->prepare($applicant_sql);
    $stmt->bind_param("i", $application_id);
    $stmt->execute();
    $applicant_result = $stmt->get_result();
    $applicant = $applicant_result->fetch_assoc();
    $stmt->close();
    
    $insert_sql = "INSERT INTO rao_examinees (application_id, full_name, email, course, test_score, test_date, to_offer) 
                   VALUES (?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($insert_sql);
    $stmt->bind_param("isssisi", $application_id, $applicant['full_name'], $applicant['email'], $course, $test_score, $test_date, $to_offer);
    
    if ($stmt->execute()) {
        $success_message = "Examinee added successfully!";
    } else {
        $error_message = "Error adding examinee: " . $stmt->error;
    }
    
    $stmt->close();
}

// Handle update examinee
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_examinee'])) {
    $id = $_POST['id'];
    $course = $_POST['course'];
    $test_score = !empty($_POST['test_score']) ? $_POST['test_score'] : null;
    $test_date = !empty($_POST['test_date']) ? $_POST['test_date'] : null;
    $to_offer = isset($_POST['to_offer']) ? 1 : 0;
    
    $update_sql = "UPDATE rao_examinees SET course = ?, test_score = ?, test_date = ?, to_offer = ? WHERE id = ?";
    $stmt = $conn->prepare($update_sql);
    $stmt->bind_param("sisii", $course, $test_score, $test_date, $to_offer, $id);
    
    if ($stmt->execute()) {
        $success_message = "Examinee updated successfully!";
    } else {
        $error_message = "Error updating examinee: " . $stmt->error;
    }
    
    $stmt->close();
}

// Handle delete examinee
if (isset($_GET['delete_id'])) {
    $delete_id = $_GET['delete_id'];
    
    $delete_sql = "DELETE FROM rao_examinees WHERE id = ?";
    $stmt = $conn->prepare($delete_sql);
    $stmt->bind_param("i", $delete_id);
    
    if ($stmt->execute()) {
        $success_message = "Examinee deleted successfully!";
    } else {
        $error_message = "Error deleting examinee: " . $stmt->error;
    }
    
    $stmt->close();
}

// Handle filters
$course_filter = isset($_GET['course_filter']) ? $_GET['course_filter'] : '';
$score_filter = isset($_GET['score_filter']) ? intval($_GET['score_filter']) : 0;
$offer_filter = isset($_GET['offer_filter']) ? $_GET['offer_filter'] : '';

// Build WHERE clause for filters
$where_conditions = [];
$params = [];
$types = '';

if (!empty($course_filter)) {
    $where_conditions[] = "course = ?";
    $params[] = $course_filter;
    $types .= 's';
}

if ($score_filter > 0) {
    $where_conditions[] = "test_score >= ?";
    $params[] = $score_filter;
    $types .= 'i';
}

if ($offer_filter !== '') {
    $where_conditions[] = "to_offer = ?";
    $params[] = $offer_filter;
    $types .= 'i';
}

$where_sql = '';
if (!empty($where_conditions)) {
    $where_sql = "WHERE " . implode(" AND ", $where_conditions);
}

// Fetch examinee data with filters
$sql = "SELECT * FROM rao_examinees $where_sql ORDER BY created_at DESC";
$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$result = $stmt->get_result();

// Get unique courses for filter dropdown
$courses_sql = "SELECT DISTINCT course FROM rao_examinees ORDER BY course";
$courses_result = $conn->query($courses_sql);
$courses = [];
while ($row = $courses_result->fetch_assoc()) {
    $courses[] = $row['course'];
}

// Get data for charts
$score_distribution = array_fill(0, 5, 0);
$course_performance = [];
$monthly_performance = [];

$chart_data_sql = "SELECT test_score, course, test_date, to_offer FROM rao_examinees WHERE test_score IS NOT NULL";
$chart_data_result = $conn->query($chart_data_sql);

if ($chart_data_result->num_rows > 0) {
    while ($row = $chart_data_result->fetch_assoc()) {
        $score = $row['test_score'];
        if ($score >= 0 && $score <= 20) $score_distribution[0]++;
        elseif ($score <= 40) $score_distribution[1]++;
        elseif ($score <= 60) $score_distribution[2]++;
        elseif ($score <= 80) $score_distribution[3]++;
        else $score_distribution[4]++;
        
        $course = $row['course'];
        if (!isset($course_performance[$course])) {
            $course_performance[$course] = ['total' => 0, 'count' => 0];
        }
        $course_performance[$course]['total'] += $score;
        $course_performance[$course]['count']++;
        
        if ($row['test_date']) {
            $month = date('Y-m', strtotime($row['test_date']));
            if (!isset($monthly_performance[$month])) {
                $monthly_performance[$month] = ['total' => 0, 'count' => 0];
            }
            $monthly_performance[$month]['total'] += $score;
            $monthly_performance[$month]['count']++;
        }
    }
}

$course_labels = [];
$course_avgs = [];
foreach ($course_performance as $course => $data) {
    $course_labels[] = $course;
    $course_avgs[] = round($data['total'] / $data['count'], 1);
}

$month_labels = [];
$month_avgs = [];
foreach ($monthly_performance as $month => $data) {
    $month_labels[] = $month;
    $month_avgs[] = round($data['total'] / $data['count'], 1);
}

// Get statistics
$total_examinees_sql = "SELECT COUNT(*) as total FROM rao_examinees";
$total_result = $conn->query($total_examinees_sql);
$total_examinees = $total_result->fetch_assoc()['total'];

$avg_score_sql = "SELECT AVG(test_score) as avg_score FROM rao_examinees WHERE test_score IS NOT NULL";
$avg_result = $conn->query($avg_score_sql);
$avg_score = round($avg_result->fetch_assoc()['avg_score'], 1);

$offers_sql = "SELECT COUNT(*) as offers FROM rao_examinees WHERE to_offer = 1";
$offers_result = $conn->query($offers_sql);
$offers_made = $offers_result->fetch_assoc()['offers'];

$pending_sql = "SELECT COUNT(*) as pending FROM rao_examinees WHERE test_score IS NULL";
$pending_result = $conn->query($pending_sql);
$pending_evaluation = $pending_result->fetch_assoc()['pending'];

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Examinee Management System</title>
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
            min-height: 100vh;
            overflow-x: hidden;
        }

        .main-content {
            padding: 20px;
            width: 100%;
            max-width: 1600px;
            margin: 0 auto;
        }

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
            color: var(--text-primary);
        }

        .page-title {
            font-size: 1.8rem;
            font-weight: 600;
        }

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

        .card-header-stats {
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

        .filter-section {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 4px 12px var(--shadow);
        }

        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            align-items: end;
        }

        .form-group {
            margin-bottom: 0;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: var(--text-secondary);
            font-weight: 500;
            font-size: 0.9rem;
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
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 500;
            font-size: 14px;
        }

        .btn-primary:hover {
            background: var(--accent-hover);
            transform: translateY(-2px);
        }

        .btn-secondary {
            background: var(--bg-secondary);
            color: var(--text-primary);
            border: 1px solid var(--border);
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 500;
            font-size: 14px;
        }

        .btn-secondary:hover {
            background: var(--bg-tertiary);
            border-color: var(--accent);
        }

        .table-responsive {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
        }

        th, td {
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

        .badge-success {
            background: rgba(0, 255, 136, 0.2);
            color: var(--success);
        }

        .badge-secondary {
            background: rgba(139, 139, 167, 0.2);
            color: var(--text-muted);
        }

        .actions {
            display: flex;
            gap: 8px;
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

        .btn-view:hover {
            background: rgba(108, 92, 231, 0.2);
            color: #6c5ce7;
        }

        .btn-edit:hover {
            background: rgba(0, 217, 255, 0.2);
            color: var(--accent);
        }

        .btn-delete:hover {
            background: rgba(255, 71, 87, 0.2);
            color: var(--danger);
        }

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
            width: 600px;
            max-width: 100%;
            padding: 30px;
            box-shadow: 0 10px 40px var(--shadow);
            max-height: 90vh;
            overflow-y: auto;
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
            line-height: 1;
        }

        .close-btn:hover {
            color: var(--text-primary);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .applicant-info {
            background: var(--bg-secondary);
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
            border-left: 4px solid var(--accent);
        }

        .applicant-info h6 {
            margin-bottom: 10px;
            color: var(--text-primary);
        }

        .applicant-info p {
            margin: 5px 0;
            color: var(--text-secondary);
            font-size: 0.9rem;
        }

        .form-check {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-check input[type="checkbox"] {
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: var(--accent);
        }

        .btn-block {
            width: 100%;
        }

        .message {
            padding: 14px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 0.95rem;
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 3000;
            min-width: 300px;
            animation: slideIn 0.3s ease;
        }

        @keyframes slideIn {
            from {
                transform: translateX(400px);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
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

            .filter-grid {
                grid-template-columns: 1fr;
            }

            .table-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
        }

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
    <?php if (isset($success_message)): ?>
        <div class="message message-success" id="successMessage">
            <i class="fas fa-check-circle"></i>
            <?php echo $success_message; ?>
        </div>
    <?php endif; ?>
    
    <?php if (isset($error_message)): ?>
        <div class="message message-error" id="errorMessage">
            <i class="fas fa-exclamation-circle"></i>
            <?php echo $error_message; ?>
        </div>
    <?php endif; ?>

    <div class="main-content">
        <div class="header">
            <div class="header-left">
                <a href="dashboard.php" class="back-button">
                    <i class="fas fa-arrow-left"></i> Back to Home
                </a>
                <h1 class="page-title">Examinee Management</h1>
            </div>
        </div>

        <div class="dashboard-cards">
            <div class="card">
                <div class="card-header-stats">
                    <div class="card-title">Total Examinees</div>
                    <div class="card-icon icon-primary">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $total_examinees; ?></div>
            </div>
            <div class="card">
                <div class="card-header-stats">
                    <div class="card-title">Average Score</div>
                    <div class="card-icon icon-success">
                        <i class="fas fa-chart-line"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $avg_score; ?>%</div>
            </div>
            <div class="card">
                <div class="card-header-stats">
                    <div class="card-title">Offers Made</div>
                    <div class="card-icon icon-warning">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $offers_made; ?></div>
            </div>
            <div class="card">
                <div class="card-header-stats">
                    <div class="card-title">Pending Evaluation</div>
                    <div class="card-icon icon-danger">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $pending_evaluation; ?></div>
            </div>
        </div>

        <div class="chart-grid">
            <div class="chart-card">
                <h3 class="chart-title">Test Score Distribution</h3>
                <div class="chart-container">
                    <canvas id="scoreDistributionChart"></canvas>
                </div>
            </div>
            <div class="chart-card">
                <h3 class="chart-title">Performance by Course</h3>
                <div class="chart-container">
                    <canvas id="coursePerformanceChart"></canvas>
                </div>
            </div>
        </div>

        <div class="filter-section">
            <form method="GET" action="">
                <div class="filter-grid">
                    <div class="form-group">
                        <label for="courseFilter">Course</label>
                        <select class="form-control" id="courseFilter" name="course_filter">
                            <option value="">All Courses</option>
                            <?php foreach ($courses as $course): ?>
                                <option value="<?php echo $course; ?>" <?php echo ($course_filter == $course) ? 'selected' : ''; ?>>
                                    <?php echo $course; ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label for="scoreFilter">Min. Score: <span id="scoreValue"><?php echo $score_filter; ?>%</span></label>
                        <input type="range" class="form-control" id="scoreFilter" name="score_filter" 
                               min="0" max="100" value="<?php echo $score_filter; ?>" 
                               oninput="document.getElementById('scoreValue').textContent = this.value + '%'"
                               style="padding: 0; height: 6px; appearance: auto;">
                    </div>
                    <div class="form-group">
                        <label for="offerFilter">Offer Status</label>
                        <select class="form-control" id="offerFilter" name="offer_filter">
                            <option value="">All</option>
                            <option value="1" <?php echo ($offer_filter === '1') ? 'selected' : ''; ?>>Offer Made</option>
                            <option value="0" <?php echo ($offer_filter === '0') ? 'selected' : ''; ?>>No Offer</option>
                        </select>
                    </div>
                    <div class="form-group" style="display: flex; gap: 10px;">
                        <button type="submit" class="btn-primary" style="flex: 1;">
                            <i class="fas fa-filter"></i> Apply
                        </button>
                        <a href="?" class="btn-secondary" style="flex: 1; text-decoration: none; justify-content: center;">
                            <i class="fas fa-redo"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <div class="table-container">
            <div class="table-header">
                <h3 class="table-title">Examinee Records</h3>
                <button class="btn-primary" onclick="openAddModal()">
                    <i class="fas fa-plus"></i> Add New
                </button>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Course</th>
                            <th>Test Score</th>
                            <th>Test Date</th>
                            <th>Offer</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result->num_rows > 0): ?>
                            <?php while($row = $result->fetch_assoc()): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($row['full_name']); ?></td>
                                    <td><?php echo htmlspecialchars($row['email']); ?></td>
                                    <td><?php echo htmlspecialchars($row['course']); ?></td>
                                    <td><?php echo $row['test_score'] !== null ? $row['test_score'] : 'N/A'; ?></td>
                                    <td><?php echo $row['test_date'] ? date('M j, Y', strtotime($row['test_date'])) : 'N/A'; ?></td>
                                    <td>
                                        <?php if ($row['to_offer'] == 1): ?>
                                            <span class="badge badge-success">Yes</span>
                                        <?php else: ?>
                                            <span class="badge badge-secondary">No</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="actions">
                                            <button class="btn-icon btn-view" onclick="viewExaminee(<?php echo htmlspecialchars(json_encode($row)); ?>)">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button class="btn-icon btn-edit" onclick="editExaminee(<?php echo htmlspecialchars(json_encode($row)); ?>)">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <button class="btn-icon btn-delete" onclick="deleteExaminee(<?php echo $row['id']; ?>)">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" style="text-align: center; color: var(--text-muted);">No examinee records found</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="chart-card">
            <h3 class="chart-title">Monthly Performance Trend</h3>
            <div class="chart-container">
                <canvas id="monthlyPerformanceChart"></canvas>
            </div>
        </div>
    </div>

    <!-- Add Examinee Modal -->
    <div class="form-modal" id="addExamineeModal">
        <div class="form-container">
            <div class="form-header">
                <h5 class="form-title">Add New Examinee</h5>
                <button class="close-btn" onclick="closeAddModal()">&times;</button>
            </div>
            <form method="POST" action="">
                <div class="form-group">
                    <label for="application_id">Select Applicant</label>
                    <select class="form-control" id="application_id" name="application_id" required onchange="updateApplicantInfo()">
                        <option value="">Select Applicant</option>
                        <?php foreach ($applicants as $applicant): ?>
                            <option value="<?= $applicant['id'] ?>" 
                                    data-name="<?= htmlspecialchars($applicant['full_name']) ?>" 
                                    data-email="<?= htmlspecialchars($applicant['email']) ?>" 
                                    data-position="<?= htmlspecialchars($applicant['position']) ?>">
                                <?= htmlspecialchars($applicant['full_name']) ?> - <?= htmlspecialchars($applicant['position']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div id="applicantInfo" class="applicant-info" style="display: none;">
                    <h6>Applicant Information</h6>
                    <p><strong>Name:</strong> <span id="selectedName"></span></p>
                    <p><strong>Email:</strong> <span id="selectedEmail"></span></p>
                    <p><strong>Position:</strong> <span id="selectedPosition"></span></p>
                </div>
                
                <div class="form-group">
                    <label for="course">Course</label>
                    <select class="form-control" id="course" name="course" required>
                        <option value="">Select a course</option>
                        <?php foreach ($courses as $course): ?>
                            <option value="<?php echo $course; ?>"><?php echo $course; ?></option>
                        <?php endforeach; ?>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="test_score">Test Score (0-100)</label>
                    <input type="number" class="form-control" id="test_score" name="test_score" min="0" max="100">
                </div>
                <div class="form-group">
                    <label for="test_date">Test Date</label>
                    <input type="date" class="form-control" id="test_date" name="test_date">
                </div>
                <div class="form-group form-check">
                    <input type="checkbox" id="to_offer" name="to_offer" value="1">
                    <label for="to_offer">Make Offer</label>
                </div>
                <div style="display: flex; gap: 10px; margin-top: 25px;">
                    <button type="button" class="btn-secondary" style="flex: 1;" onclick="closeAddModal()">Cancel</button>
                    <button type="submit" name="add_examinee" class="btn-primary" style="flex: 1;">Add Examinee</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Examinee Modal -->
    <div class="form-modal" id="editExamineeModal">
        <div class="form-container">
            <div class="form-header">
                <h5 class="form-title">Edit Examinee</h5>
                <button class="close-btn" onclick="closeEditModal()">&times;</button>
            </div>
            <form method="POST" action="">
                <input type="hidden" name="id" id="edit_id">
                <div class="applicant-info">
                    <h6>Applicant Information</h6>
                    <p><strong>Name:</strong> <span id="edit_applicant_name"></span></p>
                    <p><strong>Email:</strong> <span id="edit_applicant_email"></span></p>
                </div>
                <div class="form-group">
                    <label for="edit_course">Course</label>
                    <select class="form-control" id="edit_course" name="course" required>
                        <option value="">Select a course</option>
                        <?php foreach ($courses as $course): ?>
                            <option value="<?php echo $course; ?>"><?php echo $course; ?></option>
                        <?php endforeach; ?>
                        <option value="Other">Other</option>
                    </select>
                </div>
                <div class="form-group">
                    <label for="edit_test_score">Test Score (0-100)</label>
                    <input type="number" class="form-control" id="edit_test_score" name="test_score" min="0" max="100">
                </div>
                <div class="form-group">
                    <label for="edit_test_date">Test Date</label>
                    <input type="date" class="form-control" id="edit_test_date" name="test_date">
                </div>
                <div class="form-group form-check">
                    <input type="checkbox" id="edit_to_offer" name="to_offer" value="1">
                    <label for="edit_to_offer">Make Offer</label>
                </div>
                <div style="display: flex; gap: 10px; margin-top: 25px;">
                    <button type="button" class="btn-secondary" style="flex: 1;" onclick="closeEditModal()">Cancel</button>
                    <button type="submit" name="update_examinee" class="btn-primary" style="flex: 1;">Update Examinee</button>
                </div>
            </form>
        </div>
    </div>

    <!-- View Examinee Modal -->
    <div class="form-modal" id="viewExamineeModal">
        <div class="form-container">
            <div class="form-header">
                <h5 class="form-title">Examinee Details</h5>
                <button class="close-btn" onclick="closeViewModal()">&times;</button>
            </div>
            <div class="form-group">
                <label>Full Name</label>
                <p id="view_full_name" style="color: var(--text-primary); font-size: 1rem;"></p>
            </div>
            <div class="form-group">
                <label>Email</label>
                <p id="view_email" style="color: var(--text-primary); font-size: 1rem;"></p>
            </div>
            <div class="form-group">
                <label>Course</label>
                <p id="view_course" style="color: var(--text-primary); font-size: 1rem;"></p>
            </div>
            <div class="form-group">
                <label>Test Score</label>
                <p id="view_test_score" style="color: var(--text-primary); font-size: 1rem;"></p>
            </div>
            <div class="form-group">
                <label>Test Date</label>
                <p id="view_test_date" style="color: var(--text-primary); font-size: 1rem;"></p>
            </div>
            <div class="form-group">
                <label>Offer Status</label>
                <p id="view_to_offer" style="color: var(--text-primary); font-size: 1rem;"></p>
            </div>
            <button type="button" class="btn-primary btn-block" style="margin-top: 25px;" onclick="closeViewModal()">Close</button>
        </div>
    </div>

    <script>
        // Modal Functions
        function openAddModal() {
            document.getElementById('addExamineeModal').classList.add('active');
        }

        function closeAddModal() {
            document.getElementById('addExamineeModal').classList.remove('active');
        }

        function closeEditModal() {
            document.getElementById('editExamineeModal').classList.remove('active');
        }

        function closeViewModal() {
            document.getElementById('viewExamineeModal').classList.remove('active');
        }

        function updateApplicantInfo() {
            const select = document.getElementById('application_id');
            const selectedOption = select.options[select.selectedIndex];
            const applicantInfo = document.getElementById('applicantInfo');
            
            if (selectedOption.value) {
                document.getElementById('selectedName').textContent = selectedOption.getAttribute('data-name');
                document.getElementById('selectedEmail').textContent = selectedOption.getAttribute('data-email');
                document.getElementById('selectedPosition').textContent = selectedOption.getAttribute('data-position');
                applicantInfo.style.display = 'block';
            } else {
                applicantInfo.style.display = 'none';
            }
        }

        function editExaminee(data) {
            document.getElementById('edit_id').value = data.id;
            document.getElementById('edit_applicant_name').textContent = data.full_name;
            document.getElementById('edit_applicant_email').textContent = data.email;
            document.getElementById('edit_course').value = data.course;
            document.getElementById('edit_test_score').value = data.test_score;
            document.getElementById('edit_test_date').value = data.test_date;
            document.getElementById('edit_to_offer').checked = (data.to_offer == 1);
            document.getElementById('editExamineeModal').classList.add('active');
        }

        function viewExaminee(data) {
            document.getElementById('view_full_name').textContent = data.full_name;
            document.getElementById('view_email').textContent = data.email;
            document.getElementById('view_course').textContent = data.course;
            document.getElementById('view_test_score').textContent = data.test_score || 'N/A';
            document.getElementById('view_test_date').textContent = data.test_date || 'N/A';
            document.getElementById('view_to_offer').textContent = (data.to_offer == 1) ? 'Yes' : 'No';
            document.getElementById('viewExamineeModal').classList.add('active');
        }

        function deleteExaminee(id) {
            if (confirm('Are you sure you want to delete this examinee?')) {
                window.location.href = '?delete_id=' + id;
            }
        }

        // Auto-hide messages
        setTimeout(function() {
            const successMsg = document.getElementById('successMessage');
            const errorMsg = document.getElementById('errorMessage');
            if (successMsg) successMsg.style.display = 'none';
            if (errorMsg) errorMsg.style.display = 'none';
        }, 3000);

        // Charts
        const chartColors = {
            primary: '#00d9ff',
            success: '#00ff88',
            warning: '#ffa502',
            danger: '#ff4757',
            purple: '#6c5ce7',
            teal: '#1abc9c'
        };

        // Score Distribution Chart
        const scoreDistCtx = document.getElementById('scoreDistributionChart').getContext('2d');
        new Chart(scoreDistCtx, {
            type: 'bar',
            data: {
                labels: ['0-20', '21-40', '41-60', '61-80', '81-100'],
                datasets: [{
                    label: 'Number of Examinees',
                    data: <?php echo json_encode($score_distribution); ?>,
                    backgroundColor: [
                        chartColors.danger,
                        chartColors.warning,
                        chartColors.primary,
                        chartColors.success,
                        chartColors.teal
                    ],
                    borderWidth: 0,
                    borderRadius: 8
                }]
            },
            options: {
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0,
                            color: '#b8b8d4'
                        },
                        grid: {
                            color: '#3a3a5c'
                        }
                    },
                    x: {
                        ticks: {
                            color: '#b8b8d4'
                        },
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });

        // Course Performance Chart
        const coursePerfCtx = document.getElementById('coursePerformanceChart').getContext('2d');
        new Chart(coursePerfCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode($course_labels); ?>,
                datasets: [{
                    data: <?php echo json_encode($course_avgs); ?>,
                    backgroundColor: [
                        chartColors.primary,
                        chartColors.success,
                        chartColors.warning,
                        chartColors.purple,
                        chartColors.danger,
                        chartColors.teal
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                maintainAspectRatio: false,
                cutout: '70%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: {
                            color: '#b8b8d4',
                            padding: 15,
                            font: {
                                size: 11
                            }
                        }
                    }
                }
            }
        });

        // Monthly Performance Chart
        const monthlyPerfCtx = document.getElementById('monthlyPerformanceChart').getContext('2d');
        new Chart(monthlyPerfCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($month_labels); ?>,
                datasets: [{
                    label: 'Average Score',
                    data: <?php echo json_encode($month_avgs); ?>,
                    fill: true,
                    backgroundColor: 'rgba(0, 217, 255, 0.1)',
                    borderColor: chartColors.primary,
                    tension: 0.4,
                    pointBackgroundColor: chartColors.primary,
                    pointRadius: 5,
                    pointHoverRadius: 7,
                    borderWidth: 3
                }]
            },
            options: {
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        labels: {
                            color: '#b8b8d4'
                        }
                    }
                },
                scales: {
                    y: {
                        min: 0,
                        max: 100,
                        ticks: {
                            color: '#b8b8d4'
                        },
                        grid: {
                            color: '#3a3a5c'
                        }
                    },
                    x: {
                        ticks: {
                            color: '#b8b8d4'
                        },
                        grid: {
                            color: '#3a3a5c'
                        }
                    }
                }
            }
        });

        // Close modals when clicking outside
        window.onclick = function(event) {
            if (event.target.classList.contains('form-modal')) {
                event.target.classList.remove('active');
            }
        }
    </script>
</body>
</html>