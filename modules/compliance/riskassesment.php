
<?php

include 'db_config.php';

$tableName = 'risk_assessments'; // <-- change this if your table uses a different name

ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/riskassesment_error.log');

function sendJson($data, $code = 200) {
  http_response_code($code);
  header('Content-Type: application/json; charset=utf-8');
  echo json_encode($data);
  exit;
}

// Only handle AJAX-style requests here and exit; otherwise render the page below.
if (php_sapi_name() !== 'cli' && (isset($_GET['action']) || $_SERVER['REQUEST_METHOD'] === 'POST')) {
  $action = $_GET['action'] ?? $_POST['action'] ?? null;

  // list risks
  if ($action === 'risks' && $_SERVER['REQUEST_METHOD'] === 'GET') {
    $res = $conn->query("SELECT * FROM `{$tableName}` ORDER BY assessment_date DESC");
    if ($res === false) sendJson(['success' => false, 'error' => $conn->error], 500);
    $rows = [];
    while ($r = $res->fetch_assoc()) {
      $rows[] = $r;
    }
    sendJson($rows);
  }

  // create risk
  if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $area = $_POST['risk_area'] ?? '';
    $description = $_POST['description'] ?? '';
    $likelihood = $_POST['likelihood'] ?? '';
    $impact = $_POST['impact'] ?? '';
    $mitigation = $_POST['mitigation_plan'] ?? '';
    $assessed_by = $_POST['assessed_by'] ?? '';
    $assessment_date = $_POST['assessment_date'] ?? date('Y-m-d');
    $related_incident = $_POST['related_incident'] ?? '';

    $sql = "INSERT INTO `{$tableName}` (risk_area, description, likelihood, impact, mitigation_plan, assessed_by, assessment_date, related_incident)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) sendJson(['success' => false, 'error' => $conn->error], 500);
    $stmt->bind_param('ssssssss', $area, $description, $likelihood, $impact, $mitigation, $assessed_by, $assessment_date, $related_incident);
    if ($stmt->execute()) {
      sendJson(['success' => true, 'id' => $stmt->insert_id]);
    } else {
      sendJson(['success' => false, 'error' => $stmt->error], 500);
    }
  }

  // update risk (expects risk_id)
  if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['risk_id'] ?? 0);
    if (!$id) sendJson(['success' => false, 'error' => 'Missing risk_id'], 400);
    $area = $_POST['risk_area'] ?? '';
    $description = $_POST['description'] ?? '';
    $likelihood = $_POST['likelihood'] ?? '';
    $impact = $_POST['impact'] ?? '';
    $mitigation = $_POST['mitigation_plan'] ?? '';
    $assessed_by = $_POST['assessed_by'] ?? '';
    $assessment_date = $_POST['assessment_date'] ?? date('Y-m-d');
    $related_incident = $_POST['related_incident'] ?? '';

    $sql = "UPDATE `{$tableName}` SET risk_area = ?, description = ?, likelihood = ?, impact = ?, mitigation_plan = ?, assessed_by = ?, assessment_date = ?, related_incident = ? WHERE risk_id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) sendJson(['success' => false, 'error' => $conn->error], 500);
    $stmt->bind_param('ssssssssi', $area, $description, $likelihood, $impact, $mitigation, $assessed_by, $assessment_date, $related_incident, $id);
    if ($stmt->execute()) {
      sendJson(['success' => true]);
    } else {
      sendJson(['success' => false, 'error' => $stmt->error], 500);
    }
  }

  // delete risk
  if ($action === 'delete' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = intval($_POST['risk_id'] ?? 0);
    if (!$id) sendJson(['success' => false, 'error' => 'Missing risk_id'], 400);
    $stmt = $conn->prepare("DELETE FROM `{$tableName}` WHERE risk_id = ?");
    if (!$stmt) sendJson(['success' => false, 'error' => $conn->error], 500);
    $stmt->bind_param('i', $id);
    if ($stmt->execute()) sendJson(['success' => true]);
    sendJson(['success' => false, 'error' => $stmt->error], 500);
  }

  // fallback
  sendJson(['success' => false, 'error' => 'Invalid action'], 400);
}

?>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Risk Assessment</title>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
      --warning: #ffa500;
      --border: #3a3a5c;
      --shadow: rgba(0, 0, 0, 0.5);
      --gradient: linear-gradient(135deg, var(--accent), #6c5ce7);
    }
    
    body { 
      margin: 0; 
      font-family: Arial, sans-serif; 
      background: var(--bg-primary); 
      color: var(--text-primary); 
      font-size: 12px;
    }
    
    header { 
      padding: 1px; 
      text-align: center; 
      box-shadow: 0 1px 3px var(--shadow);
      position: relative;
    }
    
    h1 { 
      margin: 0; 
      font-size: 35px; 
    }
    
    .hidden { 
      display: none; 
    }
    
    /* Login Styles - Matching Labor Law Compliance */
    .login-container { 
      display: flex; 
      justify-content: center; 
      align-items: center; 
      height: 100vh; 
      background: var(--bg-secondary); 
    }
    
    .login-card {
      background: var(--bg-card);
      border: 1px solid var(--border);
      border-radius: 6px;
      box-shadow: 0 2px 4px var(--shadow);
      padding: 20px;
      width: 100%;
      max-width: 350px;
    }
    
    .login-card h2 {
      margin-top: 0;
      text-align: center;
      margin-bottom: 20px;
      color: var(--text-primary);
    }
    
    .login-card .form-group {
      margin-bottom: 12px;
    }
    
    .login-card label {
      display: block;
      margin-bottom: 4px;
      color: var(--text-secondary);
      font-weight: 500;
    }
    
    .role-selector {
      display: flex;
      gap: 8px;
      margin-bottom: 16px;
    }
    
    .role-option {
      flex: 1;
      text-align: center;
      padding: 10px;
      border: 1px solid var(--border);
      border-radius: 4px;
      cursor: pointer;
      transition: all 0.2s;
    }
    
    .role-option:hover {
      border-color: var(--accent);
    }
    
    .role-option.selected {
      background: rgba(0, 217, 255, 0.1);
      border-color: var(--accent);
    }
    
    .role-option h3 {
      margin: 0 0 4px 0;
      font-size: 14px;
    }
    
    .role-option p {
      margin: 0;
      font-size: 10px;
      color: var(--text-muted);
    }
    
    .login-card input {
      width: 100%;
      padding: 6px;
      border: 1px solid var(--border);
      border-radius: 4px;
      background: var(--bg-secondary);
      color: var(--text-primary);
      box-sizing: border-box;
    }
    
    .login-card button {
      width: 100%;
      padding: 8px;
      border: none;
      border-radius: 4px;
      background: var(--accent);
      color: #000;
      font-weight: bold;
      cursor: pointer;
      transition: background 0.3s;
      margin-top: 10px;
    }
    
    .login-card button:hover {
      background: var(--accent-hover);
    }
    
    .demo-credentials {
      margin-top: 15px;
      font-size: 10px;
      color: var(--text-muted);
      text-align: center;
    }
    
    .logout-btn { 
      position: absolute; 
      top: 6px; 
      right: 6px; 
      background: var(--danger); 
      border: none; 
      padding: 4px 8px; 
      color: #fff; 
      border-radius: 4px; 
      cursor: pointer;
      transition: background 0.3s;
      font-size: 10px;
    }
    
    .logout-btn:hover {
      background: #ff2e43;
    }
    
    .summary { 
      display: flex; 
      justify-content: space-around; 
      margin: 10px; 
      gap: 6px; 
      flex-wrap: wrap; 
    }
    
    .card { 
      background: var(--bg-card); 
      padding: 8px; 
      border-radius: 6px; 
      text-align: center; 
      flex: 1;
      min-width: 80px;
      box-shadow: 0 1px 3px var(--shadow);
      border: 1px solid var(--border);
    }
    
    .card h2 {
      margin: 0;
      font-size: 16px;
    }
    
    .card p {
      margin: 2px 0 0;
      color: var(--text-secondary);
      font-size: 10px;
    }
    
    table { 
      width: calc(100% - 20px); 
      border-collapse: collapse; 
      margin: 10px; 
      box-shadow: 0 1px 3px var(--shadow);
      border-radius: 4px;
      overflow: hidden;
      font-size: 11px;
    }
    
    th, td { 
      border: 1px solid var(--border); 
      padding: 6px; 
      text-align: left; 
    }
    
    th { 
      background: var(--bg-tertiary); 
      color: var(--text-primary);
      font-weight: bold;
      font-size: 11px;
    }
    
    td {
      background: var(--bg-card);
      color: var(--text-secondary);
    }
    
    input, select, textarea { 
      width: 100%; 
      padding: 4px; 
      border: none; 
      border-radius: 3px; 
      background: var(--bg-secondary); 
      color: var(--text-primary); 
      box-sizing: border-box;
      font-size: 10px;
    }
    
    textarea {
      resize: vertical;
      min-height: 60px;
    }
    
    .btn-add { 
      background: var(--success); 
      color: #000; 
      margin: 6px 0; 
      padding: 6px 10px; 
      border-radius: 4px; 
      cursor: pointer;
      border: none;
      font-weight: bold;
      transition: background 0.3s;
      font-size: 11px;
    }
    
    .btn-add:hover {
      background: #00e077;
    }
    
    .btn-del { 
      background: var(--danger); 
      color: #fff; 
      padding: 3px 6px; 
      border-radius: 3px; 
      cursor: pointer;
      border: none;
      transition: background 0.3s;
      font-size: 10px;
    }
    
    .btn-del:hover {
      background: #ff2e43;
    }
    
    .btn-approve {
      background: var(--success);
      color: #000;
      padding: 3px 6px;
      border-radius: 3px;
      cursor: pointer;
      border: none;
      transition: background 0.3s;
      font-size: 10px;
      margin-right: 4px;
    }
    
    .btn-approve:hover {
      background: #00e077;
    }
    
    .btn-reject {
      background: var(--warning);
      color: #000;
      padding: 3px 6px;
      border-radius: 3px;
      cursor: pointer;
      border: none;
      transition: background 0.3s;
      font-size: 10px;
    }
    
    .btn-reject:hover {
      background: #ffb733;
    }
    
    h2 {
      margin-left: 10px;
      color: var(--text-primary);
      font-size: 14px;
      margin-top: 12px;
      margin-bottom: 6px;
    }
    
    .chart-container {
      height: 150px;
      margin: 0 10px;
      background: var(--bg-card);
      border-radius: 6px;
      padding: 8px;
      box-shadow: 0 1px 3px var(--shadow);
      border: 1px solid var(--border);
    }
    
    .search-container {
      margin: 10px;
      display: flex;
      gap: 8px;
    }
    
    .search-input {
      flex: 1;
      padding: 6px;
      border-radius: 4px;
      background: var(--bg-secondary);
      color: var(--text-primary);
      border: 1px solid var(--border);
      font-size: 11px;
    }
    
    .user-controls {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-left: auto;
    }
    
    .role-badge {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 4px 8px;
      border-radius: 999px;
      font-size: 10px;
      background: rgba(0, 217, 255, 0.1);
      color: var(--accent);
      border: 1px solid rgba(0, 217, 255, 0.3);
    }
    
    .view-only-notice {
      color: var(--warning);
      padding: 6px 10px;
      border-radius: 4px;
      font-size: 10px;
      margin: 0 10px 8px;
    }
    
    .disabled-control {
      opacity: 0.6;
      pointer-events: none;
    }

    /* Employee List Styles */
    .employee-list-container {
      margin-top: 15px;
      max-height: 200px;
      overflow-y: auto;
      border: 1px solid var(--border);
      border-radius: 4px;
      background: var(--bg-secondary);
    }
    
    .employee-item {
      padding: 8px;
      border-bottom: 1px solid var(--border);
      cursor: pointer;
      transition: background 0.2s;
      font-size: 11px;
    }
    
    .employee-item:hover {
      background: rgba(0, 217, 255, 0.1);
    }
    
    .employee-item:last-child {
      border-bottom: none;
    }
    
    .employee-name {
      font-weight: bold;
      color: var(--text-primary);
    }
    
    .employee-details {
      font-size: 9px;
      color: var(--text-muted);
      margin-top: 2px;
    }
    
    .employee-id {
      font-size: 9px;
      color: var(--accent);
      background: rgba(0, 217, 255, 0.1);
      padding: 1px 4px;
      border-radius: 2px;
      display: inline-block;
      margin-right: 5px;
    }
    
    /* Inbox Styles */
    .inbox-container {
      margin: 10px;
      background: var(--bg-card);
      border-radius: 6px;
      padding: 10px;
      box-shadow: 0 1px 3px var(--shadow);
      border: 1px solid var(--border);
      max-height: 300px;
      overflow-y: auto;
    }
    
    .inbox-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 10px;
      padding-bottom: 8px;
      border-bottom: 1px solid var(--border);
    }
    
    .inbox-title {
      font-size: 14px;
      font-weight: bold;
      color: var(--text-primary);
    }
    
    .inbox-badge {
      background: var(--accent);
      color: #000;
      border-radius: 10px;
      padding: 2px 8px;
      font-size: 10px;
      font-weight: bold;
    }
    
    .inbox-item {
      padding: 8px;
      border-bottom: 1px solid var(--border);
      transition: background 0.2s;
    }
    
    .inbox-item:last-child {
      border-bottom: none;
    }
    
    .inbox-item:hover {
      background: rgba(0, 217, 255, 0.05);
    }
    
    .inbox-item-header {
      display: flex;
      justify-content: space-between;
      margin-bottom: 4px;
    }
    
    .inbox-item-sender {
      font-weight: bold;
      color: var(--text-primary);
      font-size: 11px;
    }
    
    .inbox-item-date {
      color: var(--text-muted);
      font-size: 9px;
    }
    
    .inbox-item-subject {
      font-weight: bold;
      color: var(--accent);
      font-size: 11px;
      margin-bottom: 4px;
    }
    
    .inbox-item-message {
      color: var(--text-secondary);
      font-size: 10px;
      margin-bottom: 6px;
      line-height: 1.3;
    }
    
    .inbox-item-actions {
      display: flex;
      gap: 6px;
      justify-content: flex-end;
    }
    
    .inbox-empty {
      text-align: center;
      padding: 20px;
      color: var(--text-muted);
      font-size: 11px;
    }
    
    /* Status Badges */
    .status-badge {
      padding: 3px 8px;
      border-radius: 10px;
      font-size: 9px;
      font-weight: bold;
      text-transform: uppercase;
    }
    
    .status-pending {
      background: rgba(255, 165, 2, 0.2);
      color: var(--warning);
      border: 1px solid rgba(255, 165, 2, 0.3);
    }
    
    .status-approved {
      background: rgba(0, 255, 136, 0.2);
      color: var(--success);
      border: 1px solid rgba(0, 255, 136, 0.3);
    }
    
    .status-rejected {
      background: rgba(255, 71, 87, 0.2);
      color: var(--danger);
      border: 1px solid rgba(255, 71, 87, 0.3);
    }
    
    .btn-view {
      background: var(--accent);
      color: #000;
      padding: 3px 6px;
      border-radius: 3px;
      cursor: pointer;
      border: none;
      transition: background 0.3s;
      font-size: 10px;
      margin-right: 4px;
    }
    
    .btn-view:hover {
      background: var(--accent-hover);
    }
    
    /* Modal Styles */
    .modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.7);
      z-index: 1000;
      justify-content: center;
      align-items: center;
    }
    
    .modal-content {
      background: var(--bg-card);
      border-radius: 6px;
      padding: 15px;
      width: 90%;
      max-width: 500px;
      box-shadow: 0 4px 8px var(--shadow);
      border: 1px solid var(--border);
    }
    
    .modal-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 15px;
      padding-bottom: 10px;
      border-bottom: 1px solid var(--border);
    }
    
    .modal-title {
      font-size: 16px;
      font-weight: bold;
      color: var(--text-primary);
    }
    
    .modal-close {
      background: none;
      border: none;
      color: var(--text-secondary);
      font-size: 18px;
      cursor: pointer;
    }
    
    .modal-close:hover {
      color: var(--text-primary);
    }
    
    .modal-body {
      margin-bottom: 15px;
    }
    
    .modal-footer {
      display: flex;
      justify-content: flex-end;
      gap: 8px;
    }
    
    .form-row {
      display: flex;
      gap: 10px;
      margin-bottom: 10px;
    }
    
    .form-group {
      flex: 1;
    }
    
    .form-group label {
      display: block;
      margin-bottom: 4px;
      color: var(--text-secondary);
      font-size: 11px;
    }
    
    /* Tabs */
    .tabs {
      display: flex;
      margin: 10px;
      border-bottom: 1px solid var(--border);
    }
    
    .tab {
      padding: 8px 16px;
      cursor: pointer;
      border: 1px solid transparent;
      border-bottom: none;
      border-radius: 4px 4px 0 0;
      margin-right: 4px;
      font-size: 11px;
      transition: all 0.2s;
    }
    
    .tab:hover {
      background: rgba(0, 217, 255, 0.1);
    }
    
    .tab.active {
      background: var(--bg-card);
      border-color: var(--border);
      color: var(--accent);
    }
    
    .tab-content {
      display: none;
    }
    
    .tab-content.active {
      display: block;
    }
  </style>
</head>
<body>
  <?php include 'sidebar.php'; ?>
  <div class="main-content">
  <!-- Login Page -->
  <div id="loginPage" class="login-container">
    <div class="login-card">
      <h2>Risk Assessment</h2>
      <p style="text-align: center; color: var(--text-muted); margin-bottom: 15px; font-size: 11px;">Select your role to continue</p>
      
      <div class="role-selector">
        <div class="role-option" data-role="employee">
          <h3>Employee</h3>
          <p>View only access</p>
        </div>
        <div class="role-option" data-role="admin">
          <h3>Admin</h3>
          <p>Full access</p>
        </div>
      </div>
      
      <form id="adminLoginForm" style="display: none;">
        <div class="form-group">
          <label for="adminPassword">Admin Password</label>
          <input type="password" id="adminPassword" required placeholder="Enter admin password">
        </div>
        <button type="submit">Login as Admin</button>
      </form>
      
      <div id="employeeLoginSection" style="display: none;">
        <div class="form-group">
          <label for="employeeId">Employee ID</label>
          <input type="text" id="employeeId" required placeholder="Enter your employee ID">
        </div>
        <div class="form-group">
          <label for="employeePassword">Password</label>
          <input type="password" id="employeePassword" required placeholder="Enter your password">
        </div>
        <button id="btnEmployeeLogin">Login as Employee</button>
      </div>
    </div>
  </div>

  <!-- Main App -->
  <div id="appPage" class="hidden">
    <header>
      <h1>Risk Assessment</h1>
      <div class="user-controls">
        <span class="role-badge" id="userRoleBadge"></span>
        <button class="logout-btn" onclick="logout()">Logout</button>
      </div>
    </header>

    <div id="userNotice" class="view-only-notice" style="display: none;">
      You are in view-only mode. Please contact an administrator to make changes.
    </div>

    <div class="tabs">
      <div class="tab active" data-tab="dashboard">Dashboard</div>
      <div class="tab" data-tab="inbox" id="inboxTabHeader" style="display: none;">Inbox</div>
      <div class="tab" data-tab="submit-risk" id="submitRiskTab">Submit Risk</div>
    </div>

    <!-- Dashboard Tab -->
    <div id="dashboardTab" class="tab-content active">
      <div class="summary">
        <div class="card"><h2 id="riskCount">0</h2><p>Total Risks</p></div>
        <div class="card"><h2 id="highPct">0%</h2><p>High</p></div>
        <div class="card"><h2 id="mediumPct">0%</h2><p>Medium</p></div>
        <div class="card"><h2 id="lowPct">0%</h2><p>Low</p></div>
        <div class="card"><h2 id="pendingCount">0</h2><p>Pending</p></div>
      </div>

      <h2>Risk Distribution</h2>
      <div class="chart-container">
        <canvas id="riskChart"></canvas>
      </div>

      <h2>Risk Details</h2>
      <div class="search-container">
        <input type="text" class="search-input" placeholder="Search Compliance Area or Risk Factor..." onkeyup="filterTable()">
      </div>
      <table id="riskTable">
        <thead>
          <tr>
            <th>Compliance Area</th>
            <th>Risk Factor</th>
            <th>Criteria</th>
            <th>Mitigation</th>
            <th>Responsible</th>
            <th>Deadline</th>
            <th>Level</th>
            <th id="actionsHeader">Action</th>
          </tr>
        </thead>
        <tbody></tbody>
      </table>
      <div style="text-align:center;">
        <button class="btn-add" id="btnAddRisk" onclick="addRow()">+ Add Risk</button>
      </div>
    </div>

    <!-- Inbox Tab - ADMIN ONLY -->
    <div id="inboxTab" class="tab-content">
      <div class="inbox-container">
        <div class="inbox-header">
          <div class="inbox-title">Risk Submissions</div>
          <div class="inbox-badge" id="inboxCount">0</div>
        </div>
        <div id="inboxList">
          <!-- Inbox items will be populated here -->
        </div>
      </div>
    </div>

    <!-- Submit Risk Tab -->
    <div id="submitRiskTabContent" class="tab-content">
      <div class="inbox-container">
        <h3 style="margin-top: 0;">Submit New Risk</h3>
        <p style="color: var(--text-muted); font-size: 11px; margin-bottom: 15px;">
          Use this form to submit potential risks from your department for review by administrators.
        </p>
        
        <div class="form-group">
          <label for="riskArea">Compliance Area</label>
          <input type="text" id="riskArea" placeholder="e.g., Data Privacy, Access Control">
        </div>
        
        <div class="form-group">
          <label for="riskFactor">Risk Factor</label>
          <input type="text" id="riskFactor" placeholder="Brief description of the risk">
        </div>
        
        <div class="form-group">
          <label for="riskCriteria">Criteria/Evidence</label>
          <textarea id="riskCriteria" placeholder="Describe the criteria or evidence for this risk"></textarea>
        </div>
        
        <div class="form-group">
          <label for="riskMitigation">Suggested Mitigation</label>
          <textarea id="riskMitigation" placeholder="Suggest how this risk could be mitigated"></textarea>
        </div>
        
        <div class="form-row">
          <div class="form-group">
            <label for="riskLevel">Risk Level</label>
            <select id="riskLevel">
              <option value="Low">Low</option>
              <option value="Medium">Medium</option>
              <option value="High">High</option>
            </select>
          </div>
          
          <div class="form-group">
            <label for="riskDeadline">Suggested Deadline</label>
            <input type="date" id="riskDeadline">
          </div>
        </div>
        
        <div style="text-align: right; margin-top: 15px;">
          <button class="btn-add" onclick="submitRisk()">Submit Risk</button>
        </div>
      </div>
    </div>
  </div>

  <!-- Modal for Risk Details -->
  <div id="riskModal" class="modal">
    <div class="modal-content">
      <div class="modal-header">
        <div class="modal-title">Risk Submission Details</div>
        <button class="modal-close" onclick="closeModal()">&times;</button>
      </div>
      <div class="modal-body" id="modalBody">
        <!-- Modal content will be populated here -->
      </div>
      <div class="modal-footer" id="modalFooter">
        <!-- Modal buttons will be populated here -->
      </div>
    </div>
  </div>
  </div>

  <script>
    // ===== Authentication & Role Management =====
    const ADMIN_PASSWORD = '123';
    
    let currentUser = null;
    let role = null;
    
    // Get employees data from localStorage (from incident reporting system)
    function getEmployeesFromLocalStorage() {
      try {
        const employeesData = localStorage.getItem("employees");
        return employeesData ? JSON.parse(employeesData) : [];
      } catch (error) {
        console.error("Error loading employees from localStorage:", error);
        return [];
      }
    }

    // Sample fallback employee data if localStorage is empty
    const fallbackEmployees = [
      { id: "EMP001", name: "Juan Dela Cruz", position: "Software Developer", department: "IT", password: "password123" },
      { id: "EMP002", name: "Maria Santos", position: "HR Manager", department: "Human Resources", password: "password123" },
      { id: "EMP003", name: "Pedro Reyes", position: "Finance Officer", department: "Finance", password: "password123" }
    ];

    let risks = [
      { area:"Access Control", factor:"Unauthorized access", criteria:"Logs & audits", mitigation:"Strict access controls", person:"IT Security Officer", deadline:"2025-12-31", level:"High" },
      { area:"Audit & Reporting", factor:"Inaccurate reports", criteria:"Audit trail accuracy", mitigation:"Regular audits", person:"Internal Auditor", deadline:"2025-10-15", level:"Medium" },
      { area:"Contract Compliance", factor:"Breach of contract", criteria:"Review contracts", mitigation:"Contract reviews", person:"Legal Officer", deadline:"2025-11-20", level:"High" },
      { area:"Data Privacy", factor:"GDPR violation", criteria:"Privacy adherence", mitigation:"Training + DPO checks", person:"Data Privacy Officer", deadline:"2025-09-30", level:"High" }
    ];

    // Inbox for risk submissions
    let riskSubmissions = [];

    const tbody = document.querySelector("#riskTable tbody");
    let chart;

    async function loadRisksFromServer() {
      try {
        const res = await fetch('riskassesment.php?action=risks');
        if (!res.ok) throw new Error('Network response was not ok');
        const rows = await res.json();
        if (Array.isArray(rows) && rows.length) {
          // Map DB fields to UI risk structure
          risks = rows.map(r => ({
            id: r.risk_id || r.id || null,
            area: r.risk_area || '',
            factor: r.description || '',
            criteria: r.related_incident || '',
            mitigation: r.mitigation_plan || '',
            person: r.assessed_by || '',
            deadline: r.assessment_date || '',
            level: r.impact || 'Low'
          }));
        }
      } catch (err) {
        console.warn('Could not load risks from server, using local data', err);
      }
    }

    function login(selectedRole, userData = null, password = '') {
      if (selectedRole === 'admin') {
        if (password === ADMIN_PASSWORD) {
          currentUser = { role: 'admin', name: 'Administrator' };
          role = 'admin';
          localStorage.setItem('currentUser', JSON.stringify(currentUser));
          return true;
        }
        return false;
      } else if (selectedRole === 'employee') {
        // Verify employee credentials against localStorage data
        const employees = getEmployeesFromLocalStorage();
        const allEmployees = employees.length > 0 ? employees : fallbackEmployees;
        
        const employee = allEmployees.find(emp => 
          emp.id === userData?.id && emp.password === password
        );
        
        if (employee) {
          currentUser = { 
            role: 'employee', 
            name: employee.name,
            id: employee.id,
            position: employee.position,
            department: employee.department
          };
          role = 'employee';
          localStorage.setItem('currentUser', JSON.stringify(currentUser));
          return true;
        }
        return false;
      }
      return false;
    }
    
    function logout() {
      currentUser = null;
      role = null;
      localStorage.removeItem('currentUser');
      showLoginScreen();
    }
    
    function checkAuth() {
      const savedUser = localStorage.getItem('currentUser');
      if (savedUser) {
        currentUser = JSON.parse(savedUser);
        role = currentUser.role;
        showAppScreen();
      } else {
        showLoginScreen();
      }
    }
    
    function showLoginScreen() {
      document.getElementById('loginPage').style.display = 'flex';
      document.getElementById('appPage').style.display = 'none';
      resetRoleSelection();
    }
    
    async function showAppScreen() {
      document.getElementById('loginPage').style.display = 'none';
      document.getElementById('appPage').style.display = 'block';
      updateUIForRole();
      await loadRisksFromServer();
      renderTable(); 
      updateSummary(); 
      updateChart();
      loadRiskSubmissions();
      updateInbox();
    }
    
    function updateUIForRole() {
      const isAdmin = currentUser && currentUser.role === 'admin';
      const isEmployee = currentUser && currentUser.role === 'employee';
      
      // Update role badge
      if (isAdmin) {
        document.getElementById('userRoleBadge').textContent = 'Administrator';
      } else if (isEmployee) {
        document.getElementById('userRoleBadge').textContent = `${currentUser.name} (Employee)`;
      } else {
        document.getElementById('userRoleBadge').textContent = 'Unknown';
      }
      
      // Show/hide user notice
      document.getElementById('userNotice').style.display = isEmployee ? 'block' : 'none';
      
      // Enable/disable controls based on role
      const adminControls = [
        'btnAddRisk'
      ];
      
      adminControls.forEach(id => {
        const element = document.getElementById(id);
        if (element) {
          if (isEmployee) {
            element.classList.add('disabled-control');
            element.disabled = true;
          } else {
            element.classList.remove('disabled-control');
            element.disabled = false;
          }
        }
      });
      
      // Hide actions column for employees
      document.getElementById('actionsHeader').style.display = isEmployee ? 'none' : 'table-cell';
      
      // Show/hide submit risk tab based on role
      document.getElementById('submitRiskTab').style.display = isEmployee ? 'block' : 'none';
      
      // Show/hide inbox tab based on role - ADMIN ONLY
      document.getElementById('inboxTabHeader').style.display = isAdmin ? 'block' : 'none';
    }
    
    function resetRoleSelection() {
      document.querySelectorAll('.role-option').forEach(option => {
        option.classList.remove('selected');
      });
      document.getElementById('adminLoginForm').style.display = 'none';
      document.getElementById('employeeLoginSection').style.display = 'none';
      
      // Clear form fields
      document.getElementById('employeeId').value = '';
      document.getElementById('employeePassword').value = '';
      document.getElementById('adminPassword').value = '';
    }

    function saveData(){ 
      renderTable(); 
      updateSummary(); 
      updateChart(); 
    }
    
    async function addRow(){
      if(role!=="admin") return alert("Access Denied: Admin only");
      // Create minimal record on server
      try {
        const fd = new FormData();
        fd.append('action','create');
        fd.append('risk_area','');
        fd.append('description','');
        fd.append('likelihood','Low');
        fd.append('impact','Low');
        fd.append('mitigation_plan','');
        fd.append('assessed_by','');
        fd.append('assessment_date','');
        fd.append('related_incident','');

        const res = await fetch('riskassesment.php',{method:'POST', body:fd});
        const data = await res.json();
        if(data.success && data.id) {
          risks.unshift({ id: data.id, area:'', factor:'', criteria:'', mitigation:'', person:'', deadline:'', level:'Low' });
        } else {
          // fallback to local if server failed
          risks.unshift({ area:'', factor:'', criteria:'', mitigation:'', person:'', deadline:'', level:'Low' });
        }
      } catch (err) {
        console.error('Create error', err);
        risks.unshift({ area:'', factor:'', criteria:'', mitigation:'', person:'', deadline:'', level:'Low' });
      }

      saveData();
    }
    
    async function deleteRow(i){
      if(role!=="admin") return alert("Access Denied: Admin only");
      const r = risks[i];
      if (r && r.id) {
        try {
          const body = new URLSearchParams();
          body.append('action','delete');
          body.append('risk_id', r.id);
          const res = await fetch('riskassesment.php', { method: 'POST', body });
          const data = await res.json();
          if (!data.success) throw new Error(data.error || 'Delete failed');
        } catch (err) {
          console.error('Delete failed, will remove locally', err);
        }
      }
      risks.splice(i,1);
      saveData();
    }
    
    async function updateField(i, field, value){
      if(role!=="admin") return;
      risks[i][field]=value; 

      const r = risks[i];
      // If the record has an id, persist update to server
      if (r && r.id) {
        // Map UI fields to DB fields
        const body = new URLSearchParams();
        body.append('action','update');
        body.append('risk_id', r.id);
        body.append('risk_area', r.area);
        body.append('description', r.factor);
        // Use level as impact; likelihood left empty
        body.append('likelihood', '');
        body.append('impact', r.level || 'Low');
        body.append('mitigation_plan', r.mitigation || '');
        body.append('assessed_by', r.person || '');
        body.append('assessment_date', r.deadline || '');
        body.append('related_incident', r.criteria || '');

        try {
          const res = await fetch('riskassesment.php', { method: 'POST', body });
          const data = await res.json();
          if (!data.success) console.error('Update failed:', data.error);
        } catch (err) {
          console.error('Update error', err);
        }
      }

      saveData();
    }

    function filterTable() {
      const searchTerm = document.querySelector('.search-input').value.toLowerCase();
      const rows = tbody.getElementsByTagName('tr');
      
      for (let i = 0; i < rows.length; i++) {
        const cells = rows[i].getElementsByTagName('td');
        let found = false;
        
        for (let j = 0; j < cells.length; j++) {
          const cellText = cells[j].textContent || cells[j].innerText;
          if (cellText.toLowerCase().indexOf(searchTerm) > -1) {
            found = true;
            break;
          }
        }
        
        rows[i].style.display = found ? '' : 'none';
      }
    }

    function renderTable(){
      tbody.innerHTML="";
      risks.forEach((r,i)=>{
        const tr=document.createElement("tr");
        tr.innerHTML= role==="admin" ? `
          <td><input value="${r.area}" onchange="updateField(${i},'area',this.value)"></td>
          <td><input value="${r.factor}" onchange="updateField(${i},'factor',this.value)"></td>
          <td><input value="${r.criteria}" onchange="updateField(${i},'criteria',this.value)"></td>
          <td><input value="${r.mitigation}" onchange="updateField(${i},'mitigation',this.value)"></td>
          <td><input value="${r.person}" onchange="updateField(${i},'person',this.value)"></td>
          <td><input type="date" value="${r.deadline}" onchange="updateField(${i},'deadline',this.value)"></td>
          <td>
            <select onchange="updateField(${i},'level',this.value)">
              <option ${r.level==="High"?"selected":""}>High</option>
              <option ${r.level==="Medium"?"selected":""}>Medium</option>
              <option ${r.level==="Low"?"selected":""}>Low</option>
            </select>
          </td>
          <td><button class="btn-del" onclick="deleteRow(${i})">Delete</button></td>
        ` : `
          <td>${r.area}</td>
          <td>${r.factor}</td>
          <td>${r.criteria}</td>
          <td>${r.mitigation}</td>
          <td>${r.person}</td>
          <td>${r.deadline}</td>
          <td>${r.level}</td>
          <td>-</td>
        `;
        tbody.appendChild(tr);
      });
      document.getElementById("btnAddRisk").style.display=(role==="admin")?"inline-block":"none";
    }

    function updateSummary(){
      const total=risks.length;
      const high=risks.filter(r=>r.level==="High").length;
      const med=risks.filter(r=>r.level==="Medium").length;
      const low=risks.filter(r=>r.level==="Low").length;
      const pending = riskSubmissions.filter(s => s.status === 'pending').length;
      
      document.getElementById("riskCount").innerText=total;
      document.getElementById("highPct").innerText=total?Math.round(high/total*100)+"%":"0%";
      document.getElementById("mediumPct").innerText=total?Math.round(med/total*100)+"%":"0%";
      document.getElementById("lowPct").innerText=total?Math.round(low/total*100)+"%":"0%";
      document.getElementById("pendingCount").innerText = pending;
    }

    function updateChart(){
      const areas=[...new Set(risks.map(r=>r.area).filter(a=>a))];
      const counts=areas.map(a=>risks.filter(r=>r.area===a).length);
      if(chart) chart.destroy();
      chart=new Chart(document.getElementById("riskChart"),{
        type:"bar",
        data:{ 
          labels:areas.length?areas:["No Data"], 
          datasets:[{ 
            label:"Risks", 
            data:areas.length?counts:[0], 
            backgroundColor:"rgba(80, 87, 87, 0.8)",
            borderColor: "rgba(30, 209, 241, 1)",
            borderWidth: 1
          }] 
        },
        options:{
          responsive:true, 
          maintainAspectRatio:false, 
          plugins:{ 
            legend:{
              labels:{
                color:"#b8b8d4",
                font: {
                  size: 9
                }
              }
            }
          }, 
          scales:{ 
            y:{
              ticks:{
                color:"#b8b8d4",
                font: {
                  size: 8
                }
              },
              grid: {
                color: "rgba(58, 58, 92, 0.3)"
              }
            }, 
            x:{
              ticks:{
                color:"#b8b8d4",
                font: {
                  size: 8
                }
              },
              grid: {
                color: "rgba(58, 58, 92, 0.3)"
              }
            } 
          } 
        }
      });
    }
    
    // ===== Inbox System =====
    function loadRiskSubmissions() {
      // In a real app, this would come from a database
      // For demo purposes, we'll use localStorage
      const savedSubmissions = localStorage.getItem('riskSubmissions');
      if (savedSubmissions) {
        riskSubmissions = JSON.parse(savedSubmissions);
      }
    }
    
    function saveRiskSubmissions() {
      localStorage.setItem('riskSubmissions', JSON.stringify(riskSubmissions));
    }
    
    function updateInbox() {
      const inboxList = document.getElementById('inboxList');
      const inboxCount = document.getElementById('inboxCount');
      
      // Filter submissions based on user role
      let displaySubmissions = [];
      if (role === 'admin') {
        // Admins see all submissions
        displaySubmissions = riskSubmissions;
      } else if (role === 'employee') {
        // Employees cannot see the inbox at all
        return; // Early return since employees can't access inbox
      }
      
      // Update inbox count
      const pendingCount = displaySubmissions.filter(s => s.status === 'pending').length;
      inboxCount.textContent = pendingCount;
      
      // Update inbox list
      if (displaySubmissions.length === 0) {
        inboxList.innerHTML = '<div class="inbox-empty">No risk submissions found</div>';
        return;
      }
      
      inboxList.innerHTML = '';
      displaySubmissions.forEach((submission, index) => {
        const item = document.createElement('div');
        item.className = 'inbox-item';
        
        const statusClass = submission.status === 'approved' ? 'status-approved' : 
                           submission.status === 'rejected' ? 'status-rejected' : 'status-pending';
        
        item.innerHTML = `
          <div class="inbox-item-header">
            <div class="inbox-item-sender">${submission.department} Department</div>
            <div class="inbox-item-date">${submission.date}</div>
          </div>
          <div class="inbox-item-subject">${submission.area}: ${submission.factor}</div>
          <div class="inbox-item-message">${submission.criteria.substring(0, 100)}${submission.criteria.length > 100 ? '...' : ''}</div>
          <div class="inbox-item-actions">
            <span class="status-badge ${statusClass}">${submission.status}</span>
            <button class="btn-view" onclick="viewSubmission(${index})">View</button>
            ${role === 'admin' && submission.status === 'pending' ? `
              <button class="btn-approve" onclick="approveSubmission(${index})">Approve</button>
              <button class="btn-reject" onclick="rejectSubmission(${index})">Reject</button>
            ` : ''}
          </div>
        `;
        
        inboxList.appendChild(item);
      });
    }
    
    function submitRisk() {
      if (!currentUser || role !== 'employee') {
        alert('Only employees can submit risks');
        return;
      }
      
      const area = document.getElementById('riskArea').value;
      const factor = document.getElementById('riskFactor').value;
      const criteria = document.getElementById('riskCriteria').value;
      const mitigation = document.getElementById('riskMitigation').value;
      const level = document.getElementById('riskLevel').value;
      const deadline = document.getElementById('riskDeadline').value;
      
      if (!area || !factor || !criteria) {
        alert('Please fill in all required fields');
        return;
      }
      
      const newSubmission = {
        id: 'RS' + Date.now(),
        area,
        factor,
        criteria,
        mitigation,
        level,
        deadline,
        department: currentUser.department,
        submittedBy: currentUser.id,
        submittedByName: currentUser.name,
        date: new Date().toLocaleDateString(),
        status: 'pending'
      };
      
      riskSubmissions.unshift(newSubmission);
      saveRiskSubmissions();
      updateInbox();
      updateSummary();
      
      // Clear form
      document.getElementById('riskArea').value = '';
      document.getElementById('riskFactor').value = '';
      document.getElementById('riskCriteria').value = '';
      document.getElementById('riskMitigation').value = '';
      document.getElementById('riskLevel').value = 'Low';
      document.getElementById('riskDeadline').value = '';
      
      alert('Risk submitted successfully! It will be reviewed by an administrator.');
      
      // Switch to dashboard tab (employees can't access inbox)
      switchTab('dashboard');
    }
    
    function viewSubmission(index) {
      const submission = riskSubmissions[index];
      const modal = document.getElementById('riskModal');
      const modalBody = document.getElementById('modalBody');
      const modalFooter = document.getElementById('modalFooter');
      
      modalBody.innerHTML = `
        <div class="form-group">
          <label>Compliance Area</label>
          <div style="padding: 6px; background: var(--bg-secondary); border-radius: 3px;">${submission.area}</div>
        </div>
        
        <div class="form-group">
          <label>Risk Factor</label>
          <div style="padding: 6px; background: var(--bg-secondary); border-radius: 3px;">${submission.factor}</div>
        </div>
        
        <div class="form-group">
          <label>Criteria/Evidence</label>
          <div style="padding: 6px; background: var(--bg-secondary); border-radius: 3px; min-height: 60px;">${submission.criteria}</div>
        </div>
        
        <div class="form-group">
          <label>Suggested Mitigation</label>
          <div style="padding: 6px; background: var(--bg-secondary); border-radius: 3px; min-height: 60px;">${submission.mitigation}</div>
        </div>
        
        <div class="form-row">
          <div class="form-group">
            <label>Risk Level</label>
            <div style="padding: 6px; background: var(--bg-secondary); border-radius: 3px;">${submission.level}</div>
          </div>
          
          <div class="form-group">
            <label>Suggested Deadline</label>
            <div style="padding: 6px; background: var(--bg-secondary); border-radius: 3px;">${submission.deadline || 'Not specified'}</div>
          </div>
        </div>
        
        <div class="form-row">
          <div class="form-group">
            <label>Submitted By</label>
            <div style="padding: 6px; background: var(--bg-secondary); border-radius: 3px;">${submission.submittedByName} (${submission.department})</div>
          </div>
          
          <div class="form-group">
            <label>Status</label>
            <div style="padding: 6px; background: var(--bg-secondary); border-radius: 3px;">${submission.status}</div>
          </div>
        </div>
      `;
      
      if (role === 'admin' && submission.status === 'pending') {
        modalFooter.innerHTML = `
          <button class="btn-approve" onclick="approveSubmission(${index}); closeModal()">Approve</button>
          <button class="btn-reject" onclick="rejectSubmission(${index}); closeModal()">Reject</button>
          <button class="btn-del" onclick="closeModal()">Close</button>
        `;
      } else {
        modalFooter.innerHTML = `
          <button class="btn-del" onclick="closeModal()">Close</button>
        `;
      }
      
      modal.style.display = 'flex';
    }
    
    function approveSubmission(index) {
      if (role !== 'admin') return;
      
      const submission = riskSubmissions[index];
      submission.status = 'approved';
      
      // Add to main risks list
      risks.push({
        area: submission.area,
        factor: submission.factor,
        criteria: submission.criteria,
        mitigation: submission.mitigation,
        person: 'To be assigned',
        deadline: submission.deadline || '2025-12-31',
        level: submission.level
      });
      
      saveRiskSubmissions();
      saveData();
      updateInbox();
      
      alert('Risk approved and added to the main list');
    }
    
    function rejectSubmission(index) {
      if (role !== 'admin') return;
      
      riskSubmissions[index].status = 'rejected';
      saveRiskSubmissions();
      updateInbox();
      
      alert('Risk rejected');
    }
    
    function closeModal() {
      document.getElementById('riskModal').style.display = 'none';
    }
    
    // ===== Tab Management =====
    function switchTab(tabName) {
      // Hide all tab contents
      document.querySelectorAll('.tab-content').forEach(tab => {
        tab.classList.remove('active');
      });
      
      // Remove active class from all tabs
      document.querySelectorAll('.tab').forEach(tab => {
        tab.classList.remove('active');
      });
      
      // Show selected tab content
      document.getElementById(tabName + 'Tab').classList.add('active');
      
      // Add active class to selected tab
      document.querySelector(`.tab[data-tab="${tabName}"]`).classList.add('active');
    }
    
    // ===== Login/Logout =====
    // Role selection
    document.querySelectorAll('.role-option').forEach(option => {
      option.addEventListener('click', () => {
        document.querySelectorAll('.role-option').forEach(o => o.classList.remove('selected'));
        option.classList.add('selected');
        
        if (option.dataset.role === 'admin') {
          document.getElementById('adminLoginForm').style.display = 'block';
          document.getElementById('employeeLoginSection').style.display = 'none';
        } else if (option.dataset.role === 'employee') {
          document.getElementById('adminLoginForm').style.display = 'none';
          document.getElementById('employeeLoginSection').style.display = 'block';
        }
      });
    });
    
    // Admin login
    document.getElementById('adminLoginForm').addEventListener('submit', (e) => {
      e.preventDefault();
      const password = document.getElementById('adminPassword').value;
      
      if (login('admin', null, password)) {
        showAppScreen();
      } else {
        alert('Invalid admin password');
      }
    });
    
    // Employee login (uses incident report credentials)
    document.getElementById('btnEmployeeLogin').addEventListener('click', () => {
      const employeeId = document.getElementById('employeeId').value.trim();
      const employeePassword = document.getElementById('employeePassword').value;
      
      if (!employeeId || !employeePassword) {
        alert('Please enter both Employee ID and Password');
        return;
      }
      
      const userData = { id: employeeId };
      
      if (login('employee', userData, employeePassword)) {
        showAppScreen();
      } else {
        alert('Invalid employee credentials. Please check your Employee ID and Password.\n\nNote: Use the same credentials you use for incident reporting.');
      }
    });
    
    // Tab switching
    document.querySelectorAll('.tab').forEach(tab => {
      tab.addEventListener('click', () => {
        switchTab(tab.dataset.tab);
      });
    });
    
    // ===== Init =====
    checkAuth();
  </script>
</body>
</html>