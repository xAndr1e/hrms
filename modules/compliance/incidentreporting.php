<?php
include 'db_config.php';

$tableName = "calm_incidenreports";

// Kunin ang lista ng mga empleyado mula sa em_employee table
$sql = "
SELECT 
    employee_id,
    CONCAT(first_name, ' ', last_name) AS full_name,
    position,
    department,
    status
FROM em_employee 
WHERE status IS NOT NULL
ORDER BY first_name, last_name
";

$result = $conn->query($sql);
$employees = [];
$employeeDirectory = [];

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $employees[] = [
            "id" => $row["employee_id"],
            "name" => $row["full_name"],
            "position" => $row["position"],
            "department" => $row["department"],
            "status" => $row["status"],
            "type" => strtolower($row["department"]) // Gamitin ang department bilang type
        ];
        $employeeDirectory[$row['employee_id']] = $row['full_name'];
    }
}

// Create employee directory for lookup
$employeeDirectory = [];
foreach ($employees as $employee) {
    $employeeDirectory[$employee['id']] = $employee['name'];
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $employee_id         = $_POST['employee_id'] ?? '';
    $employee_name       = $employeeDirectory[$employee_id] ?? 'Unknown';
    $date                = $_POST['date'] ?? '';
    $time                = $_POST['time'] ?? '';
    $location            = $_POST['location'] ?? '';
    $SpecificArea        = $_POST['SpecificArea'] ?? '';
    $AdditionalPersons   = $_POST['AdditionalPersons'] ?? '';
    $Witnesses           = $_POST['Witnesses'] ?? '';
    $Description         = $_POST['Description'] ?? '';
    $EmployeeExplanation = $_POST['EmployeeExplanation'] ?? '';
    $ResultingAction     = $_POST['ResultingAction'] ?? '';
    
    $UploadMedicalReport = NULL;
    
    // I-handle ang file upload
    if (!empty($_FILES['UploadMedicalReport']['name'])) {
        $targetDir = "uploads/";
        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }
        
        $fileName = time() . "_" . basename($_FILES['UploadMedicalReport']['name']);
        $filePath = $targetDir . $fileName;
        
        if (move_uploaded_file($_FILES['UploadMedicalReport']['tmp_name'], $filePath)) {
            $UploadMedicalReport = $fileName;
        }
    }

    // I-insert ang data sa database
    $stmt = $conn->prepare("INSERT INTO calm_incidentreports 
        (employee_id, employee_name, date, time, location, SpecificArea, AdditionalPersons, Witnesses, Description, EmployeeExplanation, ResultingAction, UploadMedicalReport) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");

    if ($stmt) {
        $stmt->bind_param("ssssssssssss", 
            $employee_id, 
            $employee_name, 
            $date, 
            $time, 
            $location, 
            $SpecificArea, 
            $AdditionalPersons, 
            $Witnesses, 
            $Description, 
            $EmployeeExplanation, 
            $ResultingAction, 
            $UploadMedicalReport
        );

        if ($stmt->execute()) {
            echo "<script>alert('Incident report successfully submitted!');</script>";
            header("Location: incidentreporting.php?success=1");
            exit;
        } else {
            echo "<script>alert('Error: " . $stmt->error . "');</script>";
        }
        $stmt->close();
    } else {
        echo "<script>alert('Error preparing statement: " . $conn->error . "');</script>";
    }
}

$conn->close();
?>

<?php if (isset($_GET['success'])): ?>
  <p style="color:lightgreen;">Report submitted successfully!</p>
<?php endif; ?>

<!DOCTYPE html>
<html lang="en">
<head>
 <meta charset="UTF-8">
  <title>Employee Incident Report</title>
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
      box-sizing: border-box;
      font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif;
    }

    body {
      margin: 0;
      padding: 0;
      background: linear-gradient(135deg, var(--bg-primary) 0%, var(--bg-secondary) 100%);
      color: var(--text-primary);
      min-height: 100vh;
      overflow-x: hidden;
    }

    .container {
      max-width: 800px;
      margin: 40px auto;
      padding: 32px;
      background: rgba(255, 255, 255, 0.05);
      backdrop-filter: blur(10px);
      border: 1px solid var(--border);
      border-radius: 24px;
      box-shadow: 0 20px 60px var(--shadow);
      position: relative;
      overflow: hidden;
    }

    .container::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 3px;
      background: var(--gradient);
    }

    h2 {
      text-align: center;
      margin-bottom: 32px;
      font-size: 28px;
      font-weight: 700;
      background: var(--gradient);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
      letter-spacing: -0.5px;
    }

    label {
      display: block;
      margin-top: 20px;
      margin-bottom: 8px;
      font-weight: 600;
      color: var(--text-secondary);
      font-size: 14px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    input, textarea, select {
      width: 100%;
      padding: 16px;
      margin-top: 5px;
      border-radius: 12px;
      border: 1px solid var(--border);
      background: var(--bg-card);
      color: var(--text-primary);
      font-size: 14px;
      transition: all 0.3s ease;
    }

    input:focus, textarea:focus, select:focus {
      outline: none;
      border-color: var(--accent);
      box-shadow: 0 0 0 3px rgba(0, 217, 255, 0.1);
      transform: translateY(-2px);
    }

    textarea {
      min-height: 100px;
      resize: vertical;
    }

    button {
      margin-top: 20px;
      padding: 16px 24px;
      border: none;
      border-radius: 12px;
      font-weight: 600;
      font-size: 14px;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      cursor: pointer;
      width: 100%;
      transition: all 0.3s ease;
      position: relative;
      overflow: hidden;
    }

    button:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 25px var(--shadow);
    }

    button:active {
      transform: translateY(0);
    }

    button:not(.link-btn):not(.btn-danger):not(.btn-secondary):not(.btn-warning) {
      background: var(--gradient);
      color: var(--text-primary);
    }

    .btn-danger {
      background: linear-gradient(135deg, var(--danger), #e74c3c);
      color: white;
    }

    .btn-danger:hover {
      background: linear-gradient(135deg, #ff6b7a, var(--danger));
    }

    .btn-secondary {
      background: linear-gradient(135deg, var(--bg-tertiary), var(--bg-card));
      color: var(--text-secondary);
      border: 1px solid var(--border);
    }

    .btn-secondary:hover {
      background: linear-gradient(135deg, var(--bg-card), var(--bg-tertiary));
      color: var(--text-primary);
    }

    .btn-success {
      background: linear-gradient(135deg, var(--success), #2ecc71);
      color: var(--bg-primary);
    }

    .btn-success:hover {
      background: linear-gradient(135deg, #33ff99, var(--success));
    }

    .link-btn {
      background: transparent !important;
      color: var(--accent) !important;
      text-decoration: none;
      border: 1px solid var(--accent);
      width: auto;
      margin: 16px auto 0;
      display: block;
      text-align: center;
    }

    .link-btn:hover {
      background: rgba(0, 217, 255, 0.1) !important;
      color: var(--accent-hover) !important;
    }

    .admin-btn {
      background: var(--gradient) !important;
      color: var(--text-primary) !important;
      border: none;
    }

    .admin-btn:hover {
      background: linear-gradient(135deg, var(--accent-hover), #5d4de7) !important;
    }

    .hidden {
      display: none;
    }

    /* Employee List Styles */
    .employee-list-section {
      margin-top: 30px;
      padding: 20px;
      background: var(--bg-tertiary);
      border-radius: 16px;
      border: 1px solid var(--border);
    }

    .employee-list-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 16px;
    }

    .employee-list-header h3 {
      margin: 0;
      color: var(--accent);
      font-size: 18px;
    }

    .employee-count {
      background: var(--accent);
      color: var(--bg-primary);
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
    }

    .search-container {
      margin-bottom: 16px;
      position: relative;
    }

    .search-input {
      width: 100%;
      padding: 12px 16px 12px 44px;
      border-radius: 12px;
      border: 1px solid var(--border);
      background: var(--bg-card);
      color: var(--text-primary);
      font-size: 14px;
      transition: all 0.3s ease;
    }

    .search-input:focus {
      outline: none;
      border-color: var(--accent);
      box-shadow: 0 0 0 3px rgba(0, 217, 255, 0.1);
    }

    .search-icon {
      position: absolute;
      left: 16px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--text-muted);
      font-size: 16px;
    }

    .employee-list {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
      gap: 12px;
      max-height: 400px;
      overflow-y: auto;
      padding: 10px;
    }

    .employee-card {
      background: var(--bg-card);
      padding: 12px;
      border-radius: 8px;
      border: 1px solid var(--border);
      transition: all 0.3s ease;
      cursor: pointer;
    }

    .employee-card:hover {
      border-color: var(--accent);
      transform: translateY(-2px);
    }

    .employee-name {
      font-weight: 600;
      color: var(--text-primary);
      font-size: 14px;
      margin-bottom: 4px;
    }

    .employee-id {
      font-size: 11px;
      color: var(--accent);
      font-weight: 600;
      margin-bottom: 4px;
      background: rgba(0, 217, 255, 0.1);
      padding: 2px 6px;
      border-radius: 4px;
      display: inline-block;
    }

    .employee-details {
      font-size: 12px;
      color: var(--text-muted);
    }

    .employee-department {
      display: inline-block;
      padding: 2px 8px;
      background: var(--bg-secondary);
      border-radius: 4px;
      font-size: 10px;
      margin-top: 4px;
    }

    .no-results {
      grid-column: 1 / -1;
      text-align: center;
      color: var(--text-muted);
      font-style: italic;
      padding: 40px;
    }

    /* Table Styles */
    .table-container {
      margin-top: 32px;
      overflow-x: auto;
      border-radius: 16px;
      border: 1px solid var(--border);
    }

    table {
      width: 100%;
      border-collapse: collapse;
      background: var(--bg-card);
    }

    th, td {
      padding: 16px;
      text-align: left;
      border-bottom: 1px solid var(--border);
    }

    th {
      background: var(--bg-tertiary);
      color: var(--accent);
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
      font-size: 12px;
    }

    td {
      color: var(--text-secondary);
    }

    tr:hover {
      background: rgba(255, 255, 255, 0.02);
    }

    tr:last-child td {
      border-bottom: none;
    }

    .actions {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
    }

    .actions button {
      margin: 0;
      padding: 8px 12px;
      font-size: 12px;
      border-radius: 8px;
      width: auto;
      min-width: 60px;
    }

    /* Modal Styles */
    .modal {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(15, 15, 35, 0.9);
      backdrop-filter: blur(8px);
      display: none;
      align-items: center;
      justify-content: center;
      z-index: 1000;
      animation: fadeIn 0.3s ease;
    }

    @keyframes fadeIn {
      from { opacity: 0; }
      to { opacity: 1; }
    }

    .modal-content {
      background: var(--bg-card);
      padding: 32px;
      border-radius: 20px;
      max-width: 600px;
      width: 90%;
      max-height: 80vh;
      overflow-y: auto;
      border: 1px solid var(--border);
      box-shadow: 0 20px 60px var(--shadow);
      animation: slideIn 0.3s ease;
      position: relative;
    }

    .modal-content::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 3px;
      background: var(--gradient);
      border-radius: 20px 20px 0 0;
    }

    @keyframes slideIn {
      from { 
        opacity: 0;
        transform: translateY(20px) scale(0.95);
      }
      to { 
        opacity: 1;
        transform: translateY(0) scale(1);
      }
    }

    .modal-content p {
      margin: 16px 0;
      line-height: 1.6;
    }

    .modal-content p strong {
      color: var(--accent);
      display: inline-block;
      min-width: 150px;
    }

    /* Form Grid */
    .form-grid {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
      margin-top: 20px;
    }

    .form-grid .full-width {
      grid-column: 1 / -1;
    }

    /* Status Indicators */
    .status-badge {
      display: inline-block;
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 12px;
      font-weight: 600;
      text-transform: uppercase;
      letter-spacing: 0.5px;
    }

    .status-active {
      background: rgba(0, 255, 136, 0.2);
      color: var(--success);
      border: 1px solid var(--success);
    }

    .status-pending {
      background: rgba(255, 165, 2, 0.2);
      color: var(--warning);
      border: 1px solid var(--warning);
    }

    .status-admin {
      background: rgba(0, 217, 255, 0.2);
      color: var(--accent);
      border: 1px solid var(--accent);
    }

    /* Loading Animation */
    @keyframes pulse {
      0%, 100% { opacity: 1; }
      50% { opacity: 0.7; }
    }

    .loading {
      animation: pulse 1.5s ease-in-out infinite;
    }

    /* Responsive Design */
    @media (max-width: 768px) {
      .container {
        margin: 20px;
        padding: 20px;
      }

      .employee-list {
        grid-template-columns: 1fr;
      }

      .form-grid {
        grid-template-columns: 1fr;
      }

      .actions {
        flex-direction: column;
      }

      .actions button {
        width: 100%;
      }

      h2 {
        font-size: 24px;
      }

      .modal-content {
        padding: 24px;
        margin: 20px;
        width: calc(100% - 40px);
      }

      table {
        font-size: 14px;
      }

      th, td {
        padding: 12px 8px;
      }
    }

    /* Success/Error Messages - FIXED POSITION */
    .message {
      position: fixed;
      top: 20px;
      right: 20px;
      padding: 16px 24px;
      border-radius: 12px;
      font-weight: 600;
      text-align: center;
      z-index: 9999;
      max-width: 350px;
      box-shadow: 0 8px 32px rgba(0, 0, 0, 0.3);
      animation: slideInRight 0.3s ease;
      backdrop-filter: blur(10px);
      border: 1px solid;
    }

    @keyframes slideInRight {
      from { 
        opacity: 0;
        transform: translateX(100%);
      }
      to { 
        opacity: 1;
        transform: translateX(0);
      }
    }

    .message.success {
      background: rgba(0, 255, 136, 0.15);
      border-color: var(--success);
      color: var(--success);
    }

    .message.error {
      background: rgba(255, 71, 87, 0.15);
      border-color: var(--danger);
      color: var(--danger);
    }

    .message.info {
      background: rgba(0, 217, 255, 0.15);
      border-color: var(--accent);
      color: var(--accent);
    }

    /* Custom Scrollbar */
    ::-webkit-scrollbar {
      width: 6px;
    }

    ::-webkit-scrollbar-track {
      background: var(--bg-secondary);
    }

    ::-webkit-scrollbar-thumb {
      background: var(--accent);
      border-radius: 3px;
    }

    ::-webkit-scrollbar-thumb:hover {
      background: var(--accent-hover);
    }

    /* Button Group */
    .button-group {
      display: flex;
      gap: 12px;
      margin-top: 20px;
    }

    .button-group button {
      margin: 0;
      flex: 1;
    }

    /* Admin Dashboard Specific */
    .admin-info-box {
      background: var(--bg-tertiary);
      padding: 20px;
      border-radius: 12px;
      margin-bottom: 24px;
      text-align: center;
      border: 1px solid var(--accent);
    }

    .admin-info-box h3 {
      margin: 0 0 10px 0;
      color: var(--accent);
      font-size: 20px;
    }

    .admin-info-box p {
      margin: 0;
      color: var(--text-secondary);
      font-size: 14px;
    }
  </style>
</head>
<body>
<?php include 'sidebar.php'; ?>
  <div class="main-content">
<!--  Signup -->
<div id="signupPage" class="container">
  <h2>Employee Registration</h2>
  <div class="form-grid">
    <div>
      <label>Employee ID</label>
      <input type="text" id="signupId" required placeholder="Enter your employee ID">
    </div>
    <div>
      <label>Full Name</label>
      <input type="text" id="signupName" required placeholder="Enter your full name">
    </div>
    <div class="full-width">
      <label>Job Role</label>
      <input type="text" id="signupRole" required placeholder="Enter your job role">
    </div>
    <div class="full-width">
      <label>Password</label>
      <input type="password" id="signupPassword" required placeholder="Create a secure password">
    </div>
  </div>
  <button onclick="signup()" class="btn-success">Create Account</button>
  
  <div class="button-group">
    <button class="link-btn" onclick="showLogin()">Already have an account? Sign In</button>
    <button class="admin-btn" onclick="showAdminLogin()">Admin Login</button>
  </div>
</div>

<!--  Login -->
<div id="loginPage" class="container hidden">
  <h2>Employee Sign In</h2>
  <div class="form-grid">
    <div class="full-width">
      <label>Employee ID</label>
      <input type="text" id="loginId" required placeholder="Enter your employee ID">
    </div>
    <div class="full-width">
      <label>Password</label>
      <input type="password" id="loginPassword" required placeholder="Enter your password">
    </div>
  </div>
  <button onclick="login()" class="btn-success">Sign In</button>
  
  <div class="button-group">
    <button class="link-btn" onclick="showSignup()">New employee? Register here</button>
    <button class="admin-btn" onclick="showAdminLogin()">Admin Login</button>
  </div>
</div>

<!--  Admin Login -->
<div id="adminLoginPage" class="container hidden">
  <h2>Admin Sign In</h2>
  <div class="form-grid">
    <div class="full-width">
      <label>Admin ID</label>
      <input type="text" id="adminLoginId" required placeholder="Enter admin ID">
    </div>
    <div class="full-width">
      <label>Password</label>
      <input type="password" id="adminLoginPassword" required placeholder="Enter admin password">
    </div>
  </div>
  <button onclick="adminLogin()" class="admin-btn">Admin Sign In</button>
  
  <div class="button-group">
    <button class="link-btn" onclick="showLogin()">Employee Login</button>
    <button class="link-btn" onclick="showSignup()">Employee Signup</button>
  </div>
</div>

<!--  Employee Dashboard -->
<div id="dashboard" class="container hidden">
  <h2>Incident Reporting</h2>
  
  <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; padding: 16px; background: var(--bg-tertiary); border-radius: 12px; border: 1px solid var(--border);">
    <div>
      <div style="font-weight: 600; color: var(--accent);" id="welcomeText">Welcome back!</div>
      <div style="font-size: 14px; color: var(--text-muted);" id="userRole">Employee</div>
    </div>
    <button onclick="logout()" class="btn-danger" style="width: auto; margin: 0; padding: 12px 20px;">Sign Out</button>
  </div>

  <form id="incidentForm" action="incidentreporting.php" method="POST" enctype="multipart/form-data">
    <input type="hidden" name="employee_id" id="employeeIdField">
    
    <div class="form-grid">
      <div>
        <label>Incident Date</label>
        <input type="date" name="date" required>
      </div>
      <div>
        <label>Incident Time</label>
        <input type="time" name="time" required>
      </div>
      <div>
        <label>Location</label>
        <input type="text" name="location" required placeholder="Building, floor, room">
      </div>
      <div>
        <label>Specific Area</label>
        <input type="text" name="SpecificArea" placeholder="Detailed area description">
      </div>
      <div>
        <label>Additional Persons</label>
        <input type="text" name="AdditionalPersons" placeholder="Other people involved">
      </div>
      <div>
        <label>Witnesses</label>
        <input type="text" name="Witnesses" placeholder="Names of witnesses">
      </div>
      <div class="full-width">
        <label>Incident Description</label>
        <textarea name="Description" required placeholder="Detailed description of what happened"></textarea>
      </div>
      <div class="full-width">
        <label>Employee Explanation</label>
        <textarea name="EmployeeExplanation" placeholder="Your explanation of the incident"></textarea>
      </div>
      <div class="full-width">
        <label>Resulting Action</label>
        <textarea name="ResultingAction" placeholder="Actions taken after the incident"></textarea>
      </div>
      <div class="full-width">
        <label>Medical Report Upload</label>
        <input type="file" name="UploadMedicalReport" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx">
      </div>
    </div>
    
    <button type="submit" class="btn-success">Submit Incident Report</button>
  </form>

  <div class="table-container">
    <table>
      <thead>
        <tr>
          <th>Employee</th>
          <th>Role</th>
          <th>Date</th>
          <th>Location</th>
          <th>Status</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody id="incidentTable"></tbody>
    </table>
  </div>
</div>

<!--  Admin Dashboard - EMPLOYEE LIST ONLY -->
<div id="adminDashboard" class="container hidden">
  <h2>Admin</h2>
  
  <div class="admin-info-box">
    <h3>Employee Directory</h3>
  </div>
  
  <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; padding: 16px; background: var(--bg-tertiary); border-radius: 12px; border: 1px solid var(--border);">
    <div>
      <div style="font-weight: 600; color: var(--accent);" id="adminWelcomeText">Welcome, Admin!</div>
      <div style="font-size: 14px; color: var(--text-muted);">Employee Directory Access</div>
    </div>
    <button onclick="adminLogout()" class="btn-danger" style="width: auto; margin: 0; padding: 12px 20px;">Sign Out</button>
  </div>

  <!-- Employee List in Admin Dashboard -->
  <div class="employee-list-section">
    <div class="employee-list-header">
      <h3>All Employees</h3>
      <span class="employee-count" id="adminDashboardEmployeeCount"><?php echo count($employees); ?> employees</span>
    </div>
    
    <!-- Search Bar -->
    <div class="search-container">
      <div class="search-icon">🔍</div>
      <input type="text" id="adminDashboardSearch" class="search-input" placeholder="Search employees by name, position, or department...">
    </div>
    
    <div class="employee-list" id="adminDashboardEmployeeList">
      <!-- Employee list will be populated by PHP -->
      <?php if (count($employees) > 0): ?>
        <?php foreach ($employees as $employee): ?>
          <div class="employee-card" 
               data-name="<?php echo htmlspecialchars(strtolower($employee['name'])); ?>" 
               data-position="<?php echo htmlspecialchars(strtolower($employee['position'])); ?>" 
               data-department="<?php echo htmlspecialchars(strtolower($employee['department'])); ?>" 
               data-id="<?php echo htmlspecialchars(strtolower($employee['id'])); ?>">
            <div class="employee-id">ID: <?php echo htmlspecialchars($employee['id']); ?></div>
            <div class="employee-name"><?php echo htmlspecialchars($employee['name']); ?></div>
            <div class="employee-details">
              <div><strong>Position:</strong> <?php echo htmlspecialchars($employee['position']); ?></div>
              <div><strong>Department:</strong> <?php echo htmlspecialchars($employee['department']); ?></div>
              <div class="employee-department status-active"><?php echo htmlspecialchars($employee['status']); ?></div>
            </div>
          </div>
        <?php endforeach; ?>
      <?php else: ?>
        <div class="no-results">
          No employees found in database.
          <div style="margin-top: 10px; font-size: 12px; color: var(--danger);">
            Check your database connection and table structure.
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>
</div>

<!--  Modal View -->
<div id="viewModal" class="modal">
  <div class="modal-content">
    <div id="modalBody"></div>
    <button class="btn-danger" onclick="closeModal()" style="margin-top: 24px;">Close</button>
  </div>
</div>
      </div>
<script>
  const signupPage = document.getElementById("signupPage");
  const loginPage = document.getElementById("loginPage");
  const adminLoginPage = document.getElementById("adminLoginPage");
  const dashboard = document.getElementById("dashboard");
  const adminDashboard = document.getElementById("adminDashboard");
  const form = document.getElementById("incidentForm");
  const tableBody = document.getElementById("incidentTable");
  const modal = document.getElementById("viewModal");
  const modalBody = document.getElementById("modalBody");
  const welcomeText = document.getElementById("welcomeText");
  const userRole = document.getElementById("userRole");
  const adminWelcomeText = document.getElementById("adminWelcomeText");

  let currentEmployee = null;
  let currentAdmin = null;
  
  // Load data from localStorage and preserve state on page refresh
  let employees = JSON.parse(localStorage.getItem("employees")) || [];
  let incidents = JSON.parse(localStorage.getItem("hrIncidents")) || [];
  let currentPage = localStorage.getItem("currentPage") || "login";

  // PHP Employees data from database - passed from PHP
  const phpEmployees = <?php echo json_encode($employees); ?>;

  // Admin credentials
  const adminCredentials = [
    { id: "admin", password: "123", name: "System Administrator" },
  ];

  // Initialize search functionality
  function initializeSearch() {
    const adminDashboardSearch = document.getElementById('adminDashboardSearch');
    
    if (adminDashboardSearch) {
      adminDashboardSearch.addEventListener('input', function() {
        filterEmployees('adminDashboardEmployeeList', this.value.toLowerCase());
      });
    }
  }

  // Filter employees based on search query
  function filterEmployees(containerId, query) {
    const container = document.getElementById(containerId);
    const employeeCards = container.querySelectorAll('.employee-card');
    let visibleCount = 0;
    
    employeeCards.forEach(card => {
      const name = card.getAttribute('data-name');
      const position = card.getAttribute('data-position');
      const department = card.getAttribute('data-department');
      const id = card.getAttribute('data-id');
      
      const matches = name.includes(query) || 
                     position.includes(query) || 
                     department.includes(query) ||
                     id.includes(query);
      
      if (matches || query === '') {
        card.style.display = 'block';
        visibleCount++;
      } else {
        card.style.display = 'none';
      }
    });
    
    // Update count display
    const countElement = document.getElementById('adminDashboardEmployeeCount');
    if (countElement) {
      countElement.textContent = visibleCount + ' employees';
    }
    
    // Show no results message if needed
    let noResults = container.querySelector('.no-results');
    if (visibleCount === 0 && query !== '') {
      if (!noResults) {
        noResults = document.createElement('div');
        noResults.className = 'no-results';
        noResults.textContent = 'No employees found matching your search.';
        container.appendChild(noResults);
      }
    } else if (noResults) {
      noResults.remove();
    }
  }

  //  Page toggle with state preservation
  function showLogin() { 
    signupPage.classList.add("hidden"); 
    loginPage.classList.remove("hidden"); 
    adminLoginPage.classList.add("hidden");
    adminDashboard.classList.add("hidden");
    dashboard.classList.add("hidden");
    clearInputs();
    localStorage.setItem("currentPage", "login");
  }
  
  function showSignup() { 
    loginPage.classList.add("hidden"); 
    signupPage.classList.remove("hidden"); 
    adminLoginPage.classList.add("hidden");
    adminDashboard.classList.add("hidden");
    dashboard.classList.add("hidden");
    clearInputs();
    localStorage.setItem("currentPage", "signup");
  }

  function showAdminLogin() {
    signupPage.classList.add("hidden"); 
    loginPage.classList.add("hidden"); 
    adminLoginPage.classList.remove("hidden");
    adminDashboard.classList.add("hidden");
    dashboard.classList.add("hidden");
    clearInputs();
    localStorage.setItem("currentPage", "adminLogin");
  }

  function showDashboard() {
    signupPage.classList.add("hidden"); 
    loginPage.classList.add("hidden"); 
    adminLoginPage.classList.add("hidden");
    adminDashboard.classList.add("hidden");
    dashboard.classList.remove("hidden");
    localStorage.setItem("currentPage", "dashboard");
  }

  function showAdminDashboard() {
    signupPage.classList.add("hidden"); 
    loginPage.classList.add("hidden"); 
    adminLoginPage.classList.add("hidden");
    dashboard.classList.add("hidden");
    adminDashboard.classList.remove("hidden");
    localStorage.setItem("currentPage", "adminDashboard");
  }

  function clearInputs() {
    document.querySelectorAll('input').forEach(input => {
      if (input.type !== 'hidden' && !input.classList.contains('search-input') && input.type !== 'file') {
        input.value = '';
      }
    });
    document.querySelectorAll('textarea').forEach(textarea => {
      textarea.value = '';
    });
  }

  // Restore previous state on page load
  function restoreState() {
    switch(currentPage) {
      case "signup":
        showSignup();
        break;
      case "adminLogin":
        showAdminLogin();
        break;
      case "dashboard":
        // Check if employee data exists to restore dashboard
        const savedEmployee = localStorage.getItem("currentEmployee");
        if (savedEmployee) {
          currentEmployee = JSON.parse(savedEmployee);
          showDashboard();
          renderTable();
          welcomeText.textContent = `Welcome, ${currentEmployee.name}!`;
          userRole.textContent = currentEmployee.role;
          document.getElementById("employeeIdField").value = currentEmployee.id;
        } else {
          showLogin();
        }
        break;
      case "adminDashboard":
        // Check if admin data exists to restore admin dashboard
        const savedAdmin = localStorage.getItem("currentAdmin");
        if (savedAdmin) {
          currentAdmin = JSON.parse(savedAdmin);
          showAdminDashboard();
          adminWelcomeText.textContent = `Welcome, ${currentAdmin.name}!`;
        } else {
          showAdminLogin();
        }
        break;
      default:
        showLogin();
    }
  }

  //  Sign Up
  function signup() {
    const id = document.getElementById("signupId").value.trim();
    const name = document.getElementById("signupName").value.trim();
    const role = document.getElementById("signupRole").value.trim();
    const password = document.getElementById("signupPassword").value;

    if (!id || !name || !role || !password) {
      showMessage("All fields are required.", "error");
      return;
    }
    
    // Check if employee ID exists in local storage only
    if (employees.find(e => e.id === id)) {
      showMessage("Employee ID already exists! Please use a different ID.", "error");
      return;
    }

    // Add to local storage only (not to database)
    employees.push({ id, name, role, password });
    localStorage.setItem("employees", JSON.stringify(employees));
    
    showMessage("Local account created successfully! Please sign in.", "success");
    
    setTimeout(() => {
      showLogin();
    }, 1500);
  }

  // Employee Login
  function login() {
    const id = document.getElementById("loginId").value.trim();
    const password = document.getElementById("loginPassword").value;

    if (!id || !password) {
      showMessage("Please enter both Employee ID and Password.", "error");
      return;
    }

    // Check local storage for credentials
    const emp = employees.find(e => e.id === id && e.password === password);
    if (emp) {
      currentEmployee = emp;
      localStorage.setItem("currentEmployee", JSON.stringify(currentEmployee));
      showDashboard();
      document.getElementById("employeeIdField").value = currentEmployee.id;
      
      welcomeText.textContent = `Welcome, ${currentEmployee.name}!`;
      userRole.textContent = currentEmployee.role;
      
      renderTable();
      showMessage(`Welcome back, ${currentEmployee.name}!`, "success");
    } else {
      showMessage("Invalid credentials. Please check your Employee ID and Password.", "error");
    }
  }

  // Admin Login
  function adminLogin() {
    const id = document.getElementById("adminLoginId").value.trim();
    const password = document.getElementById("adminLoginPassword").value;

    if (!id || !password) {
      showMessage("Please enter both Admin ID and Password.", "error");
      return;
    }

    // Check admin credentials
    const admin = adminCredentials.find(a => a.id === id && a.password === password);
    if (admin) {
      currentAdmin = admin;
      localStorage.setItem("currentAdmin", JSON.stringify(currentAdmin));
      showAdminDashboard();
      
      adminWelcomeText.textContent = `Welcome, ${currentAdmin.name}!`;
      
      showMessage(`Admin access granted. Welcome, ${currentAdmin.name}!`, "success");
    } else {
      showMessage("Invalid admin credentials.", "error");
    }
  }

  //  Logout
  function logout() { 
    if (confirm("Are you sure you want to sign out?")) {
      currentEmployee = null; 
      localStorage.removeItem("currentEmployee");
      showLogin();
      form.reset();
    }
  }

  function adminLogout() {
    if (confirm("Are you sure you want to sign out?")) {
      currentAdmin = null; 
      localStorage.removeItem("currentAdmin");
      showAdminLogin();
    }
  }

  //  Show messages - FIXED: Now uses fixed positioning
  function showMessage(text, type) {
    const existingMessage = document.querySelector('.message');
    if (existingMessage) existingMessage.remove();
    
    const message = document.createElement('div');
    message.className = `message ${type}`;
    message.textContent = text;
    
    // Add to body instead of container for fixed positioning
    document.body.appendChild(message);
    
    // Auto remove after 5 seconds
    setTimeout(() => {
      if (message.parentNode) {
        message.style.animation = 'slideInRight 0.3s ease reverse';
        setTimeout(() => message.remove(), 300);
      }
    }, 5000);
  }

  //  Render Incidents for Employee
  function renderTable() {
    tableBody.innerHTML = "";
    if (!currentEmployee) return;
    
    const myIncidents = incidents.filter(i => i.employeeId === currentEmployee.id);
    
    if (myIncidents.length === 0) {
      const row = document.createElement("tr");
      row.innerHTML = `<td colspan="6" style="text-align: center; color: var(--text-muted); font-style: italic; padding: 40px;"> No incident reports found. Submit your first report above.</td>`;
      tableBody.appendChild(row);
      return;
    }
    
    myIncidents.forEach((incident, index) => {
      const row = document.createElement("tr");
      const globalIndex = incidents.indexOf(incident);
      
      row.innerHTML = `
        <td><strong>${incident.employeeName}</strong></td>
        <td>${incident.employeeRole}</td>
        <td>${new Date(incident.date).toLocaleDateString()}</td>
        <td>${incident.location}</td>
        <td><span class="status-badge status-active">Submitted</span></td>
        <td class="actions">
          <button class="btn-secondary" onclick="viewIncident(${globalIndex})">View</button>
          <button class="btn-secondary" onclick="editIncident(${globalIndex})">Edit</button>
          <button class="btn-danger" onclick="deleteIncident(${globalIndex})">Delete</button>
        </td>`;
      tableBody.appendChild(row);
    });
    
    localStorage.setItem("hrIncidents", JSON.stringify(incidents));
  }

  // Save incident via AJAX
  form.addEventListener("submit", (e) => {
    e.preventDefault(); // prevent page reload

    if (!currentEmployee) {
      showMessage("You must be signed in to submit a report.", "error");
      return;
    }

    const formData = new FormData(form);

    fetch("incidentreporting.php", {
      method: "POST",
      body: formData
    })
    .then(res => res.ok ? res.text() : Promise.reject(res.statusText))
    .then(() => {
      // Build incident object for UI (without reload)
      const incident = {
        employeeId: currentEmployee.id,
        employeeName: currentEmployee.name,
        employeeRole: currentEmployee.role,
        date: form.date.value,
        time: form.time.value,
        location: form.location.value,
        specificArea: form.SpecificArea.value,
        additionalPersons: form.AdditionalPersons.value,
        witnesses: form.Witnesses.value,
        incidentDescription: form.Description.value,
        employeeExplanation: form.EmployeeExplanation.value,
        resultingAction: form.ResultingAction.value,
        medicalReport: form.UploadMedicalReport.files.length > 0 
            ? URL.createObjectURL(form.UploadMedicalReport.files[0]) 
            : "",
        submittedAt: new Date().toISOString()
      };

      incidents.push(incident);
      localStorage.setItem("hrIncidents", JSON.stringify(incidents));

      showMessage("Incident report submitted successfully!", "success");
      form.reset();
      renderTable();
    })
    .catch(err => {
      showMessage("Error submitting report: " + err, "error");
    });
  });

  //  View Incident
  function viewIncident(index) {
    const incident = incidents[index];
    if (!currentEmployee || incident.employeeId !== currentEmployee.id) return;
    
    modalBody.innerHTML = `
      <h3 style="color: var(--accent); margin-top: 0;">Incident Report Details</h3>
      <p><strong>Employee:</strong> ${incident.employeeName}</p>
      <p><strong>Role:</strong> ${incident.employeeRole}</p>
      <p><strong>Date & Time:</strong> ${new Date(incident.date).toLocaleDateString()} at ${incident.time}</p>
      <p><strong>Location:</strong> ${incident.location}</p>
      <p><strong>Specific Area:</strong> ${incident.specificArea || 'Not specified'}</p>
      <p><strong>Additional Persons:</strong> ${incident.additionalPersons || 'None'}</p>
      <p><strong>Witnesses:</strong> ${incident.witnesses || 'None'}</p>
      <p><strong>Description:</strong></p>
      <div style="background: var(--bg-tertiary); padding: 16px; border-radius: 8px; margin: 8px 0; border-left: 3px solid var(--accent);">${incident.incidentDescription}</div>
      <p><strong>Employee Explanation:</strong></p>
      <div style="background: var(--bg-tertiary); padding: 16px; border-radius: 8px; margin: 8px 0; border-left: 3px solid var(--warning);">${incident.employeeExplanation || 'No explanation provided'}</div>
      <p><strong>Resulting Action:</strong></p>
      <div style="background: var(--bg-tertiary); padding: 16px; border-radius: 8px; margin: 8px 0; border-left: 3px solid var(--success);">${incident.resultingAction || 'No action specified'}</div>
      ${incident.medicalReport ? `<p><strong>Medical Report:</strong></p><img src="${incident.medicalReport}" style="max-width:100%; border-radius: 8px;">` : ""}
    `;
    modal.style.display = "flex";
  }
  
  function closeModal() { 
    modal.style.display = "none"; 
  }

  //  Edit Incident (Employee only)
  function editIncident(index) {
    const incident = incidents[index];
    if (!currentEmployee || incident.employeeId !== currentEmployee.id) return;
    
    form.date.value = incident.date;
    form.time.value = incident.time;
    form.location.value = incident.location;
    form.SpecificArea.value = incident.specificArea;
    form.AdditionalPersons.value = incident.additionalPersons;
    form.Witnesses.value = incident.witnesses;
    form.Description.value = incident.incidentDescription;
    form.EmployeeExplanation.value = incident.employeeExplanation;
    form.ResultingAction.value = incident.resultingAction;
    
    // Remove the incident from array so it will be re-added when form is submitted
    incidents.splice(index, 1);
    renderTable();
    
    showMessage("Report loaded for editing. Make your changes and submit again.", "success");
    form.scrollIntoView({ behavior: 'smooth' });
  }

  // Delete Incident (Employee only)
  function deleteIncident(index) {
    const incident = incidents[index];
    
    // Employees can only delete their own incidents
    if (!currentEmployee || incident.employeeId !== currentEmployee.id) {
      showMessage("You can only delete your own incident reports.", "error");
      return;
    }
    
    if (confirm("Are you sure you want to delete this incident report?")) {
      incidents.splice(index, 1);
      localStorage.setItem("hrIncidents", JSON.stringify(incidents));
      renderTable();
      showMessage("Incident report deleted successfully.", "success");
    }
  }

  // Close modal on escape key
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && modal.style.display === 'flex') {
      closeModal();
    }
  });

  // Initialize search when page loads
  document.addEventListener('DOMContentLoaded', function() {
    initializeSearch();
    restoreState(); // Restore previous state on page load
  });
</script>
</body>
</html>