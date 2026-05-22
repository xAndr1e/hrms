<?php
// Database configuration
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

// Handle form submissions
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['add_medical_record'])) {
        // Split the applicant_position value into name and position
        $applicant_position = $_POST['applicant_position'];
        $parts = explode(' - ', $applicant_position, 2);
        $applicant_name = $parts[0];
        $position = isset($parts[1]) ? $parts[1] : '';
        
        // Add medical screening record
        $sql = "INSERT INTO rao_medical_screening (applicant_name, position, clinic, medical_status, result, age, gender, height, weight, blood_type, blood_pressure, heart_rate, respiratory_rate, temperature, blood_test, urinalysis, xray, drug_test, vision, color_blind_test, hearing, findings, date_examined, physician_name) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("ssssssssssssssssssssssss", 
            $applicant_name, 
            $position, 
            $_POST['clinic'], 
            $_POST['medical_status'], 
            $_POST['result'], 
            $_POST['age'], 
            $_POST['gender'], 
            $_POST['height'], 
            $_POST['weight'], 
            $_POST['blood_type'], 
            $_POST['blood_pressure'], 
            $_POST['heart_rate'], 
            $_POST['respiratory_rate'], 
            $_POST['temperature'], 
            $_POST['blood_test'], 
            $_POST['urinalysis'], 
            $_POST['xray'], 
            $_POST['drug_test'], 
            $_POST['vision'], 
            $_POST['color_blind_test'], 
            $_POST['hearing'], 
            $_POST['findings'], 
            $_POST['date_examined'], 
            $_POST['physician_name']);
        
        $stmt->execute();
        $stmt->close();
    }
    
    if (isset($_POST['upload_resume'])) {
        // Robust resume upload handler
        if (!isset($_FILES['resume_file'])) {
            echo "No file uploaded.";
        } else {
            $file = $_FILES['resume_file'];

            // Report PHP upload errors
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errors = [
                    UPLOAD_ERR_INI_SIZE => 'The uploaded file exceeds upload_max_filesize.',
                    UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the MAX_FILE_SIZE directive.',
                    UPLOAD_ERR_PARTIAL => 'The uploaded file was only partially uploaded.',
                    UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
                    UPLOAD_ERR_NO_TMP_DIR => 'Missing a temporary folder.',
                    UPLOAD_ERR_CANT_WRITE => 'Failed to write file to disk.',
                    UPLOAD_ERR_EXTENSION => 'A PHP extension stopped the file upload.',
                ];
                $msg = isset($errors[$file['error']]) ? $errors[$file['error']] : 'Unknown upload error.';
                echo "Upload error: " . $msg;
            } else {
                $target_dir = __DIR__ . "/uploads/";
                if (!is_dir($target_dir)) {
                    if (!mkdir($target_dir, 0755, true)) {
                        echo "Failed to create uploads directory. Check permissions.";
                        goto _upload_done;
                    }
                }

                // Basic checks
                $maxBytes = 5 * 1024 * 1024; // 5 MB limit (adjust as needed)
                if ($file['size'] > $maxBytes) {
                    echo "File too large. Max " . ($maxBytes/1024/1024) . " MB.";
                    goto _upload_done;
                }

                // Validate extension and MIME (PDF)
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
                if ($ext !== 'pdf' || ($mime !== 'application/pdf' && $mime !== 'application/octet-stream')) {
                    echo "Only PDF files are allowed. Detected type: {$mime}";
                    goto _upload_done;
                }

                // Create unique filename to avoid collisions
                $safeName = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', basename($file['name']));
                $unique = time() . '_' . bin2hex(random_bytes(6)) . '_' . $safeName;
                $target_file = $target_dir . $unique;

                if (move_uploaded_file($file['tmp_name'], $target_file)) {
                    $webPath = 'sidebar/uploads/' . $unique; // adjust if you serve uploads from different URL
                    $sql = "INSERT INTO rao_resumes (file_name, file_path) VALUES (?, ?)";
                    $stmt = $conn->prepare($sql);
                    $origName = $file['name'];
                    $stmt->bind_param("ss", $origName, $webPath);
                    if ($stmt->execute()) {
                        echo "Upload successful: " . htmlspecialchars($origName);
                    } else {
                        echo "Database error: " . $conn->error;
                        // Optionally unlink($target_file);
                    }
                    $stmt->close();
                } else {
                    echo "Failed to move uploaded file. Check permissions for {$target_dir}";
                }
            }
        }
        _upload_done:
     }
}

// Fetch data for display
$resumes_result = $conn->query("SELECT * FROM rao_resumes ORDER BY uploaded_at DESC LIMIT 5");
$medical_result = $conn->query("SELECT * FROM rao_medical_screening ORDER BY date_examined DESC LIMIT 5");
$pending_count = $conn->query("SELECT COUNT(*) as count FROM rao_medical_screening WHERE result = 'Pending'")->fetch_assoc()['count'];
$passed_count = $conn->query("SELECT COUNT(*) as count FROM rao_medical_screening WHERE result = 'Passed'")->fetch_assoc()['count'];
$rejected_count = $conn->query("SELECT COUNT(*) as count FROM rao_medical_screening WHERE result = 'Rejected'")->fetch_assoc()['count'];
$resume_count = $conn->query("SELECT COUNT(*) as count FROM rao_resumes")->fetch_assoc()['count'];

// Load applicants with positions in "Name - Position" format
$applicant_positions = [];
$app_q = $conn->query("SELECT full_name, position FROM rao_applications WHERE full_name IS NOT NULL AND full_name <> '' ORDER BY full_name, position");

if ($app_q && $app_q->num_rows > 0) {
    while ($r = $app_q->fetch_assoc()) {
        $full = trim($r['full_name']);
        $pos = trim($r['position']);
        if ($full === '') continue;
        
        $combined_value = $full . ' - ' . $pos;
        $applicant_positions[] = $combined_value;
    }
    $app_q->free();
}

// Remove duplicates while preserving order
$applicant_positions = array_unique($applicant_positions);
sort($applicant_positions);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Medical Screening & Resume Management</title>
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

        /* Sidebar Styles */
        .sidebar {
            width: 250px;
            background: var(--bg-secondary);
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            overflow-y: auto;
            transition: all 0.3s ease;
            z-index: 1000;
            border-right: 1px solid var(--border);
        }

        .sidebar-header {
            padding: 20px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .logo {
            width: 40px;
            height: 40px;
            background: var(--gradient);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .logo-text {
            font-weight: bold;
            font-size: 1.2rem;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .sidebar-menu {
            padding: 20px 0;
        }

        .menu-item {
            padding: 12px 20px;
            display: flex;
            align-items: center;
            gap: 12px;
            color: var(--text-secondary);
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
            cursor: pointer;
        }

        .menu-item:hover {
            background: var(--bg-tertiary);
            color: var(--text-primary);
            border-left-color: var(--accent);
        }

        .menu-item.active {
            background: var(--bg-tertiary);
            color: var(--text-primary);
            border-left-color: var(--accent);
        }

        .menu-item i {
            width: 20px;
            text-align: center;
        }

        /* Main Content Styles */
        .main-content {
            flex: 1;
            margin-left: 250px;
            padding: 20px;
            transition: all 0.3s ease;
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }

        .page-title {
            font-size: 1.8rem;
            font-weight: 600;
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: 15px;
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
            font-size: 1rem;
            color: var(--text-secondary);
        }

        .card-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(0, 217, 255, 0.1);
            color: var(--accent);
        }

        .card-value {
            font-size: 2rem;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .card-footer {
            display: flex;
            align-items: center;
            gap: 5px;
            font-size: 0.9rem;
            color: var(--text-muted);
        }

        .trend-up {
            color: var(--success);
        }

        .trend-down {
            color: var(--danger);
        }

        /* Tables */
        .table-container {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px var(--shadow);
            margin-bottom: 30px;
            overflow-x: auto;
        }

        .table-title {
            font-size: 1.2rem;
            margin-bottom: 15px;
            color: var(--text-primary);
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }

        th {
            color: var(--text-secondary);
            font-weight: 600;
        }

        .status-pending {
            color: var(--warning);
        }

        .status-passed {
            color: var(--success);
        }

        .status-rejected {
            color: var(--danger);
        }

        /* Forms */
        .form-container {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px var(--shadow);
            margin-bottom: 30px;
        }

        .form-title {
            font-size: 1.2rem;
            margin-bottom: 20px;
            color: var(--text-primary);
        }

        .form-group {
            margin-bottom: 15px;
        }

        label {
            display: block;
            margin-bottom: 5px;
            color: var(--text-secondary);
        }

        input, select, textarea {
            width: 100%;
            padding: 10px;
            background: var(--bg-secondary);
            border: 1px solid var(--border);
            border-radius: 6px;
            color: var(--text-primary);
        }

        button {
            background: var(--accent);
            color: var(--text-primary);
            border: none;
            padding: 10px 20px;
            border-radius: 6px;
            cursor: pointer;
            transition: background 0.3s ease;
        }

        button:hover {
            background: var(--accent-hover);
        }

        /* Back Button */
        .back-button {
            background: var(--bg-secondary);
            color: var(--text-primary);
            border: 1px solid var(--border);
            padding: 8px 16px;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 5px;
            margin-bottom: 20px;
            width: fit-content;
        }

        .back-button:hover {
            background: var(--bg-tertiary);
            border-color: var(--accent);
        }

        /* Tabs */
        .tab-content {
            display: none;
        }

        .tab-content.active {
            display: block;
        }

        /* Responsive Design */
        @media (max-width: 992px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .sidebar.active {
                transform: translateX(0);
            }
            
            .main-content {
                margin-left: 0;
            }
        }

        @media (max-width: 576px) {
            .dashboard-cards {
                grid-template-columns: 1fr;
            }
            
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="sidebar-header">
            <div class="logo"></div>
            <div class="logo-text">MedScreen</div>
        </div>
        <div class="sidebar-menu">
            <a href="../dashboard.php" class="menu-item active" data-tab="dashboard" style="text-decoration: none; color: inherit;">
                <i>📊</i> Dashboard
            </a>
            <div class="menu-item" data-tab="medical">
                <i>🏥</i> Medical Screening
            </div>
            <div class="menu-item" data-tab="resumes">
                <i>📄</i> Resumes
            </div>
            <div class="menu-item" data-tab="add-medical">
                <i>➕</i> Add Medical Record
            </div>
            <div class="menu-item" data-tab="upload-resume">
                <i>📤</i> Upload Resume
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <div class="page-title">Medical Screening & Resume Management</div>
            <div class="user-info">
                <div class="user-avatar">AD</div>
                <span>Admin User</span>
            </div>
        </div>

        <!-- Dashboard Tab -->
        <div class="tab-content active" id="dashboard">
            <div class="dashboard-cards">
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">Total Resumes</div>
                        <div class="card-icon">📄</div>
                    </div>
                    <div class="card-value"><?php echo $resume_count; ?></div>
                    <div class="card-footer">
                        <span class="trend-up">+12%</span> from last month
                    </div>
                </div>
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">Pending Screenings</div>
                        <div class="card-icon">⏳</div>
                    </div>
                    <div class="card-value"><?php echo $pending_count; ?></div>
                    <div class="card-footer">
                        <span class="trend-up">+5%</span> from last week
                    </div>
                </div>
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">Passed Screenings</div>
                        <div class="card-icon">✅</div>
                    </div>
                    <div class="card-value"><?php echo $passed_count; ?></div>
                    <div class="card-footer">
                        <span class="trend-up">+8%</span> from last week
                    </div>
                </div>
                <div class="card">
                    <div class="card-header">
                        <div class="card-title">Rejected Screenings</div>
                        <div class="card-icon">❌</div>
                    </div>
                    <div class="card-value"><?php echo $rejected_count; ?></div>
                    <div class="card-footer">
                        <span class="trend-down">-3%</span> from last week
                    </div>
                </div>
            </div>

            <div class="table-container">
                <div class="table-title">Recent Medical Screenings</div>
                <table>
                    <thead>
                        <tr>
                            <th>Applicant Name</th>
                            <th>Position</th>
                            <th>Clinic</th>
                            <th>Status</th>
                            <th>Date Examined</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = $medical_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['applicant_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['position']); ?></td>
                            <td><?php echo htmlspecialchars($row['clinic']); ?></td>
                            <td class="status-<?php echo strtolower($row['result']); ?>"><?php echo $row['result']; ?></td>
                            <td><?php echo $row['date_examined']; ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

            <div class="table-container">
                <div class="table-title">Recent Resumes</div>
                <table>
                    <thead>
                        <tr>
                            <th>File Name</th>
                            <th>Upload Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($row = $resumes_result->fetch_assoc()): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($row['file_name']); ?></td>
                            <td><?php echo $row['uploaded_at']; ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Medical Screening Tab -->
        <div class="tab-content" id="medical">
            <button class="back-button" onclick="goToDashboard()">← Back to Dashboard</button>
            <div class="table-container">
                <div class="table-title">All Medical Screenings</div>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Applicant Name</th>
                            <th>Position</th>
                            <th>Clinic</th>
                            <th>Status</th>
                            <th>Age</th>
                            <th>Gender</th>
                            <th>Date Examined</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $all_medical = $conn->query("SELECT * FROM rao_medical_screening ORDER BY date_examined DESC");
                        while($row = $all_medical->fetch_assoc()): 
                        ?>
                        <tr>
                            <td><?php echo $row['id']; ?></td>
                            <td><?php echo htmlspecialchars($row['applicant_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['position']); ?></td>
                            <td><?php echo htmlspecialchars($row['clinic']); ?></td>
                            <td class="status-<?php echo strtolower($row['result']); ?>"><?php echo $row['result']; ?></td>
                            <td><?php echo $row['age']; ?></td>
                            <td><?php echo $row['gender']; ?></td>
                            <td><?php echo $row['date_examined']; ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Resumes Tab -->
        <div class="tab-content" id="resumes">
            <button class="back-button" onclick="goToDashboard()">← Back to Dashboard</button>
            <div class="table-container">
                <div class="table-title">All Resumes</div>
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>File Name</th>
                            <th>File Path</th>
                            <th>Upload Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $all_resumes = $conn->query("SELECT * FROM rao_resumes ORDER BY uploaded_at DESC");
                        while($row = $all_resumes->fetch_assoc()): 
                        ?>
                        <tr>
                            <td><?php echo $row['id']; ?></td>
                            <td><?php echo htmlspecialchars($row['file_name']); ?></td>
                            <td><?php echo htmlspecialchars($row['file_path']); ?></td>
                            <td><?php echo $row['uploaded_at']; ?></td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Add Medical Record Tab -->
        <div class="tab-content" id="add-medical">
            <button class="back-button" onclick="goToDashboard()">← Back to Dashboard</button>
            <div class="form-container">
                <div class="form-title">Add Medical Screening Record</div>
                <form method="POST">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                        <div class="form-group">
                            <label for="applicant_position">Applicant & Position</label>
                            <select id="applicant_position" name="applicant_position" required>
                                <option value="">Select applicant and position</option>
                                <?php if (!empty($applicant_positions)): ?>
                                    <?php foreach ($applicant_positions as $option): ?>
                                        <option value="<?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($option, ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <option value="">No applicants available</option>
                                <?php endif; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="clinic">Clinic</label>
                            <input type="text" id="clinic" name="clinic">
                        </div>
                        <div class="form-group">
                            <label for="medical_status">Medical Status</label>
                            <input type="text" id="medical_status" name="medical_status">
                        </div>
                        <div class="form-group">
                            <label for="result">Result</label>
                            <select id="result" name="result">
                                <option value="Pending">Pending</option>
                                <option value="Passed">Passed</option>
                                <option value="Rejected">Rejected</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="age">Age</label>
                            <input type="number" id="age" name="age">
                        </div>
                        <div class="form-group">
                            <label for="gender">Gender</label>
                            <select id="gender" name="gender">
                                <option value="">Select</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="height">Height</label>
                            <input type="text" id="height" name="height" placeholder="e.g., 5'10&quot;">
                        </div>
                        <div class="form-group">
                            <label for="weight">Weight</label>
                            <input type="text" id="weight" name="weight" placeholder="e.g., 70 kg">
                        </div>
                        <div class="form-group">
                            <label for="blood_type">Blood Type</label>
                            <input type="text" id="blood_type" name="blood_type">
                        </div>
                        <div class="form-group">
                            <label for="blood_pressure">Blood Pressure</label>
                            <input type="text" id="blood_pressure" name="blood_pressure" placeholder="e.g., 120/80">
                        </div>
                        <div class="form-group">
                            <label for="heart_rate">Heart Rate</label>
                            <input type="text" id="heart_rate" name="heart_rate" placeholder="e.g., 72 bpm">
                        </div>
                        <div class="form-group">
                            <label for="respiratory_rate">Respiratory Rate</label>
                            <input type="text" id="respiratory_rate" name="respiratory_rate" placeholder="e.g., 16 breaths/min">
                        </div>
                        <div class="form-group">
                            <label for="temperature">Temperature</label>
                            <input type="text" id="temperature" name="temperature" placeholder="e.g., 98.6°F">
                        </div>
                        <div class="form-group">
                            <label for="blood_test">Blood Test</label>
                            <input type="text" id="blood_test" name="blood_test">
                        </div>
                        <div class="form-group">
                            <label for="urinalysis">Urinalysis</label>
                            <input type="text" id="urinalysis" name="urinalysis">
                        </div>
                        <div class="form-group">
                            <label for="xray">X-Ray</label>
                            <input type="text" id="xray" name="xray">
                        </div>
                        <div class="form-group">
                            <label for="drug_test">Drug Test</label>
                            <input type="text" id="drug_test" name="drug_test">
                        </div>
                        <div class="form-group">
                            <label for="vision">Vision</label>
                            <input type="text" id="vision" name="vision" placeholder="e.g., 20/20">
                        </div>
                        <div class="form-group">
                            <label for="color_blind_test">Color Blind Test</label>
                            <input type="text" id="color_blind_test" name="color_blind_test">
                        </div>
                        <div class="form-group">
                            <label for="hearing">Hearing</label>
                            <input type="text" id="hearing" name="hearing">
                        </div>
                    </div>
                    <div class="form-group">
                        <label for="findings">Findings</label>
                        <textarea id="findings" name="findings" rows="4"></textarea>
                    </div>
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 15px;">
                        <div class="form-group">
                            <label for="date_examined">Date Examined</label>
                            <input type="date" id="date_examined" name="date_examined">
                        </div>
                        <div class="form-group">
                            <label for="physician_name">Physician Name</label>
                            <input type="text" id="physician_name" name="physician_name">
                        </div>
                    </div>
                    <button type="submit" name="add_medical_record">Add Medical Record</button>
                </form>
            </div>
        </div>

        <!-- Upload Resume Tab -->
        <div class="tab-content" id="upload-resume">
            <button class="back-button" onclick="goToDashboard()">← Back to Dashboard</button>
            <div class="form-container">
                <div class="form-title">Upload Resume</div>
                <form method="POST" enctype="multipart/form-data">
                    <div class="form-group">
                        <label for="resume_file">Select PDF File</label>
                        <input type="file" id="resume_file" name="resume_file" accept=".pdf" required>
                    </div>
                    <button type="submit" name="upload_resume">Upload Resume</button>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Tab functionality (skip actual anchor links so real navigation works)
        document.querySelectorAll('.menu-item').forEach(item => {
            // If this is a real link (<a href="...">), don't attach the tab handler so the browser will navigate.
            if (item.tagName && item.tagName.toLowerCase() === 'a') return;

            item.addEventListener('click', function() {
                // Remove active class from all menu items and tab contents
                document.querySelectorAll('.menu-item').forEach(i => i.classList.remove('active'));
                document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));
                
                // Add active class to clicked menu item
                this.classList.add('active');
                
                // Show corresponding tab content
                const tabId = this.getAttribute('data-tab');
                if (tabId) {
                    const tabEl = document.getElementById(tabId);
                    if (tabEl) tabEl.classList.add('active');
                }
            });
        });

        // Back to Dashboard function
        function goToDashboard() {
            // Remove active class from all menu items and tab contents
            document.querySelectorAll('.menu-item').forEach(i => i.classList.remove('active'));
            document.querySelectorAll('.tab-content').forEach(t => t.classList.remove('active'));
            
            // Add active class to dashboard menu item
            const dashItem = document.querySelector('[data-tab="dashboard"]');
            if (dashItem) dashItem.classList.add('active');
            
            // Show dashboard tab content
            const dashTab = document.getElementById('dashboard');
            if (dashTab) dashTab.classList.add('active');
        }
    </script>
</body>
</html>
<?php
$conn->close();
?>