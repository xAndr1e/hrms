<?php
  include 'db_config.php';

  $tableName = "calm_policy_documents";

  // Prevent PHP warnings/notices from being printed (they break JSON responses).
  ini_set('display_errors', 0);
  error_reporting(E_ALL);
  ini_set('log_errors', 1);
  ini_set('error_log', __DIR__ . '/policy_documents_error.log');

  // Start output buffering to prevent accidental HTML/whitespace from leaking into JSON responses
  if (!ob_get_level()) {
    ob_start();
  }

  // Helper to send JSON and exit. It clears any output buffers first so only clean JSON is returned.
  function sendJson($data, $code = 200) {
    // Clear any output buffers
    while (ob_get_level() > 0) {
      ob_end_clean();
    }

    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
  }

  // Ensure the target table has a `category` column; try to add it if missing.
  function ensureCategoryColumnExists($conn, $tableName) {
    // Check if the column exists
    $safeTable = $conn->real_escape_string($tableName);
    $res = $conn->query("SHOW COLUMNS FROM `{$safeTable}` LIKE 'category'");
    if ($res === false) {
      return "Table check failed: " . $conn->error;
    }
    if ($res->num_rows === 0) {
      // Attempt to add the column
      $alter = "ALTER TABLE `{$safeTable}` ADD COLUMN `category` VARCHAR(100) DEFAULT 'General' AFTER `description`";
      if ($conn->query($alter) === FALSE) {
        return "Failed to add category column: " . $conn->error;
      }
    }
    return true;
  }

  // Try to ensure the primary key column `policy_id` is AUTO_INCREMENT.
  // Returns true on success or if already auto-increment, otherwise returns error string.
  function ensurePrimaryAutoIncrement($conn, $tableName) {
    $safeTable = $conn->real_escape_string($tableName);
    $db = $conn->real_escape_string($conn->query("SELECT DATABASE() as db")->fetch_assoc()['db'] ?? '');
    // Check INFORMATION_SCHEMA for the EXTRA attribute
    $sql = "SELECT EXTRA FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '{$safeTable}' AND COLUMN_NAME = 'policy_id'";
    $res = $conn->query($sql);
    if ($res && ($row = $res->fetch_assoc())) {
      if (stripos($row['EXTRA'] ?? '', 'auto_increment') !== false) {
        return true; // already auto increment
      }
      // Attempt to alter the column to add AUTO_INCREMENT (best-effort)
      $alter = "ALTER TABLE `{$safeTable}` MODIFY `policy_id` INT NOT NULL AUTO_INCREMENT";
      if ($conn->query($alter) === FALSE) {
        return "Failed to set AUTO_INCREMENT on policy_id: " . $conn->error;
      }
      return true;
    }
    return "policy_id column not found or cannot read schema";
  }

  // Try to ensure schema is ready. If it fails during an AJAX-like request, return JSON error to avoid HTML/500.
  $ensure = ensureCategoryColumnExists($conn, $tableName);
  if ($ensure !== true) {
    error_log("policy_documents: ensureCategoryColumnExists error: " . $ensure);
    if ($_SERVER['REQUEST_METHOD'] === 'POST' || isset($_GET['list'])) {
      sendJson(['success' => false, 'error' => 'Database schema error: ' . $ensure], 500);
    }
  }

  // File Upload
  if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_FILES["file"])) {
      $title = $_POST['title'] ?? $_FILES["file"]["name"];
      $desc = $_POST['description'] ?? '';
      $category = $_POST['category'] ?? 'General';
      $uploaded_by = "VERIFIED ADMIN"; // CHANGED: Added VERIFIED ADMIN
      $status = "Active";
      $version = "1.0";

      $targetDir = "uploads/";
      if (!is_dir($targetDir)) mkdir($targetDir, 0777, true);
      $filename = time() . "_" . basename($_FILES["file"]["name"]);
      $targetFile = $targetDir . $filename;

      if (move_uploaded_file($_FILES["file"]["tmp_name"], $targetFile)) {
      // Update the SQL to include category
    $sql = "INSERT INTO {$tableName} (policy_title, description, category, version, effective_date, expiry_date, uploaded_by, file_path, status) VALUES (?, ?, ?, ?, NOW(), NULL, ?, ?, ?)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
      sendJson(["success" => false, "error" => "Prepare failed: " . $conn->error], 500);
    }

    // types: s=title, s=desc, s=category, s=version, s=uploaded_by, s=targetFile, s=status
    if (!$stmt->bind_param("sssssss", $title, $desc, $category, $version, $uploaded_by, $targetFile, $status)) {
      sendJson(["success" => false, "error" => "Bind failed: " . $stmt->error], 500);
    }

    // Execute with exception handling — if there's a duplicate primary key '0' error we attempt to fix table
    try {
      $ok = $stmt->execute();
      if ($ok) {
        sendJson(["success" => true, "message" => "Document uploaded successfully!"]);
      } else {
        // execution failed without exception
        sendJson(["success" => false, "error" => "Database error: " . $stmt->error], 500);
      }
    } catch (Throwable $e) {
      // Log and attempt to repair common cause (policy_id not AUTO_INCREMENT)
      error_log('policy_documents upload error: ' . $e->getMessage());
      if (stripos($e->getMessage(), "Duplicate entry '0' for key 'PRIMARY'") !== false) {
        $ensure = ensurePrimaryAutoIncrement($conn, $tableName);
        if ($ensure === true) {
          // retry execute once
          try {
            $ok2 = $stmt->execute();
            if ($ok2) {
              sendJson(["success" => true, "message" => "Document uploaded successfully after fixing table!"]);
            }
          } catch (Throwable $e2) {
            error_log('policy_documents retry error: ' . $e2->getMessage());
            sendJson(["success" => false, "error" => "Retry failed after attempting to fix DB schema: " . $e2->getMessage()], 500);
          }
        } else {
          sendJson(["success" => false, "error" => "Database schema issue: " . $ensure . ". Please run ALTER TABLE to set policy_id AUTO_INCREMENT."], 500);
        }
      }

      // Generic fallback
      sendJson(["success" => false, "error" => "Database exception: " . $e->getMessage()], 500);
    }
      } else {
      sendJson(["success" => false, "error" => "File upload failed"], 500);
      }
      exit;
  }

  // List Documents
  if (isset($_GET["list"])) {
    try {
      $result = $conn->query("SELECT * FROM {$tableName} ORDER BY policy_id DESC");
      $docs = [];
      if ($result) {
        while ($row = $result->fetch_assoc()) {
          $row['uploadedAt'] = $row['effective_date'];
          $row['id'] = $row['policy_id'];
          $row['title'] = $row['policy_title'];
          $row['filename'] = basename($row['file_path']);
          $row['url'] = $row['file_path'];
          // Add category to the response
          $row['category'] = $row['category'] ?? 'General';
          $docs[] = $row;
        }
      }
      sendJson($docs);
    } catch (Throwable $e) {
      error_log('policy_documents list error: ' . $e->getMessage());
      sendJson(['success' => false, 'error' => 'Failed to list documents: ' . $e->getMessage()], 500);
    }
    exit;
  }

  // Delete Document
  if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_id'])) {
      $id = intval($_POST['delete_id']);
      
    $stmt = $conn->prepare("SELECT file_path FROM {$tableName} WHERE policy_id = ?");
    if (!$stmt) sendJson(["success"=>false, "error"=>"Prepare failed: " . $conn->error]);
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $result = $stmt->get_result();
      
    if ($row = $result->fetch_assoc()) {
      $file_path = $row['file_path'];
      if (file_exists($file_path)) {
        unlink($file_path);
      }
    }
      
    $stmt = $conn->prepare("DELETE FROM {$tableName} WHERE policy_id = ?");
    if (!$stmt) sendJson(["success"=>false, "error"=>"Prepare failed: " . $conn->error]);
    $stmt->bind_param("i", $id);
      
    if ($stmt->execute()) {
      sendJson(["success" => true, "message" => "Document deleted successfully!"]);
    } else {
      sendJson(["success" => false, "error" => "Database deletion failed"]);
    }
      exit;
  }

  // Delete All Documents
  if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_all'])) {
    try {
      $result = $conn->query("SELECT file_path FROM {$tableName}");
      $deleted_count = 0;
      if ($result) {
        while ($row = $result->fetch_assoc()) {
          $file_path = $row['file_path'];
          if (file_exists($file_path)) {
            unlink($file_path);
            $deleted_count++;
          }
        }
      }

      if ($conn->query("DELETE FROM {$tableName}")) {
        sendJson(["success" => true, "message" => "All {$deleted_count} documents deleted successfully!"]);
      } else {
        sendJson(["success" => false, "error" => "Database deletion failed: " . $conn->error], 500);
      }
    } catch (Throwable $e) {
      error_log('policy_documents delete_all error: ' . $e->getMessage());
      sendJson(["success" => false, "error" => "Failed to delete all documents: " . $e->getMessage()], 500);
    }
    exit;
  }
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width,initial-scale=1" />
  <title>Policy Documents</title>
  <style>
    :root{
      --bg:#0f172a; --panel:#0b1220; --muted:#94a3b8; --text:#e6eef8;
      --accent:#60a5fa; --success:#10b981; --warn:#f59e0b; --danger:#ef4444;
      --card:#0b1220; --border:#1f2937; --glass: rgba(52, 47, 47, 0.02);
    }
    *{box-sizing:border-box;font-family:Inter, ui-sans-serif, system-ui;}
    html,body{height:100%;margin:0;background:linear-gradient(180deg,var(--bg),#071027);color:var(--text);}
    .container{max-width:1000px;margin:28px auto;padding:20px;}
    header{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:18px}
    h1{font-size:20px;color:var(--accent);margin:0}
    .controls{display:flex;gap:8px;align-items:center}
    .input, .btn, .select, textarea{border:1px solid var(--border);background:var(--panel);color:var(--text);padding:8px;border-radius:8px}
    .btn{cursor:pointer;transition:all 0.2s}
    .btn:hover{transform:translateY(-1px)}
    .btn.danger{background:var(--danger);color:white;border:0}
    .btn.warn{background:var(--warn);color:#0b0b0b;border:0}
    .btn.success{background:var(--success);color:white;border:0}
    .panel{background:linear-gradient(180deg, rgba(255,255,255,0.02), rgba(255,255,255,0.01));padding:14px;border-radius:12px;border:1px solid var(--border);box-shadow:0 6px 30px rgba(2,6,23,0.6)}
    .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(300px,1fr));gap:12px;margin-top:14px}
    .card{padding:12px;border-radius:10px;background:var(--card);border:1px solid var(--border);display:flex;justify-content:space-between;gap:10px;transition:all 0.2s}
    .card:hover{transform:translateY(-2px);box-shadow:0 4px 12px rgba(0,0,0,0.3)}
    .meta{color:var(--muted);font-size:13px;margin-top:6px}
    .actions{display:flex;flex-direction:column;gap:8px;align-items:flex-end}
    .row{display:flex;gap:10px;align-items:center}
    .modal-bg{position:fixed;inset:0;background:rgba(2,6,23,0.6);display:flex;align-items:center;justify-content:center;z-index:50}
    .modal{width:90vw;max-width:1100px;height:82vh;border-radius:10px;overflow:hidden;background:var(--panel);display:flex;flex-direction:column;border:1px solid var(--border)}
    .modal .head{display:flex;justify-content:space-between;align-items:center;padding:10px;border-bottom:1px solid var(--border)}
    .modal .viewer{flex:1;background:#071022}
    .small{font-size:13px;color:var(--muted)}
    .badge{padding:6px 8px;border-radius:999px;font-size:12px;background:var(--glass);border:1px solid var(--border);color:var(--muted)}
    
    /* Notification Styles */
    .notification {
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 12px 20px;
        border-radius: 8px;
        color: white;
        font-weight: 500;
        z-index: 1000;
        transform: translateX(400px);
        transition: transform 0.3s ease;
        max-width: 300px;
        box-shadow: 0 4px 12px rgba(0,0,0,0.3);
    }
    .notification.show {
        transform: translateX(0);
    }
    .notification.success { background: var(--success); }
    .notification.error { background: var(--danger); }
    .notification.info { background: var(--accent); }
    
    .file-info {
        background: var(--glass);
        padding: 8px 12px;
        border-radius: 6px;
        margin-top: 8px;
        font-size: 12px;
        border: 1px solid var(--border);
    }
    
    /* Category Styles */
    .category-tag {
        display: inline-block;
        padding: 4px 8px;
        background: var(--accent);
        color: white;
        border-radius: 4px;
        font-size: 11px;
        margin-top: 4px;
    }
    
    .category-filter {
        display: flex;
        gap: 8px;
        align-items: center;
        margin-bottom: 14px;
    }
    
    .category-badge {
        padding: 6px 12px;
        background: var(--glass);
        border: 1px solid var(--border);
        border-radius: 20px;
        font-size: 13px;
        cursor: pointer;
        transition: all 0.2s;
    }
    
    .category-badge:hover {
        background: var(--accent);
        color: white;
    }
    
    .category-badge.active {
        background: var(--accent);
        color: white;
        border-color: var(--accent);
    }

    /* VERIFIED ADMIN Badge */
    .verified-admin-badge {
        display: inline-block;
        padding: 4px 8px;
        background: var(--success);
        color: white;
        border-radius: 4px;
        font-size: 11px;
        margin-top: 4px;
        font-weight: bold;
    }
  </style>
</head>
<body>
  <?php include 'sidebar.php'; ?>
  <div class="main-content">
  <div class="container">
    <header>
      <h1>Policy Documents</h1>
      <div class="controls">
        <div id="roleArea" class="panel row"></div>
        <button id="clearAllBtn" class="btn danger" style="display:none">Clear All</button>
      </div>
    </header>

    <section class="panel">
      <form id="uploadForm" class="row" style="align-items:center;gap:12px">
        <div style="flex:1">
          <input id="fileInput" class="input" type="file" accept="application/pdf" style="width:100%"/>
          <div id="fileInfo" class="file-info" style="display:none"></div>
        </div>
        <!-- CATEGORY SELECT ADDED BACK -->
        <select id="categorySelect" class="select">
          <option value="General">General</option>
          <option value="HR">HR Policies</option>
          <option value="IT">IT Policies</option>
          <option value="Finance">Finance</option>
          <option value="TimeAndAttendance">TimeAndAttendance</option>
          <option value="WorkContract">WorkContract</option>
          <option value="Security">Security</option>
        </select>
        <button id="uploadBtn" class="btn success" type="submit" disabled>Upload PDF</button>
        <input id="search" class="input" placeholder="Search policies..." />
      </form>
    </section>

    <!-- Category Filter -->
    <div class="category-filter">
      <span class="small">Filter by category:</span>
      <div id="categoryFilters" class="row">
        <!-- Categories will be populated by JavaScript -->
      </div>
    </div>

    <section id="listSection">
      <div id="emptyNotice" class="panel small" style="text-align:center;margin-top:14px;display:none">
        NO DOCUMENTS YET—UPLOAD ONE TO GET STARTED.
      </div>
      <div id="grid" class="grid" style="margin-top:14px"></div>
    </section>
  </div>

  <!-- Viewer Modal -->
  <div id="viewModal" style="display:none" class="modal-bg">
    <div class="modal">
      <div class="head">
        <div>
          <div style="font-weight:600;color:var(--accent)" id="view_title"></div>
          <div class="small" id="view_filename"></div>
        </div>
        <div class="row">
          <button id="downloadView" class="btn">Download</button>
          <button id="closeView" class="btn danger">Close</button>
        </div>
      </div>
      <div class="viewer" id="viewerFrame"></div>
    </div>
  </div>
  </div>

  <!-- Notification Container -->
  <div id="notificationContainer"></div>

<script>
const ADMIN_PASS = '123';
let role = 'viewer';
let docs = [];
let selectedCategory = 'All';
const roleArea = document.getElementById('roleArea');
const clearAllBtn = document.getElementById('clearAllBtn');
const uploadForm = document.getElementById('uploadForm');
const fileInput = document.getElementById('fileInput');
const fileInfo = document.getElementById('fileInfo');
const categorySelect = document.getElementById('categorySelect'); // ADDED BACK
const uploadBtn = document.getElementById('uploadBtn');
const searchInput = document.getElementById('search');
const categoryFilters = document.getElementById('categoryFilters');
const grid = document.getElementById('grid');
const emptyNotice = document.getElementById('emptyNotice');
const viewModal = document.getElementById('viewModal');
const viewTitle = document.getElementById('view_title');
const viewFilename = document.getElementById('view_filename');
const viewerFrame = document.getElementById('viewerFrame');
const closeView = document.getElementById('closeView');
const downloadView = document.getElementById('downloadView');
const notificationContainer = document.getElementById('notificationContainer');

// Available categories - ALL CATEGORIES ADDED BACK
const categories = ['All', 'General', 'HR', 'IT', 'Finance', 'TimeAndAttendance', 'WorkContract', 'Security'];

// Notification System
function showNotification(message, type = 'success') {
    const notification = document.createElement('div');
    notification.className = `notification ${type}`;
    notification.textContent = message;
    notificationContainer.appendChild(notification);
    
    setTimeout(() => notification.classList.add('show'), 100);
    
    setTimeout(() => {
        notification.classList.remove('show');
        setTimeout(() => notification.remove(), 300);
    }, 4000);
}

function renderRoleArea(){
  roleArea.innerHTML = '';
  if(role==='viewer'){
    const form=document.createElement('form');
    form.onsubmit=e=>{
      e.preventDefault();
      if(document.getElementById('passInput').value===ADMIN_PASS){
        role='admin';
        renderRoleArea();
        updateControls();
        showNotification('Admin access granted!', 'success');
      } else {
        showNotification('Wrong password!', 'error');
      }
    }
    const pass=document.createElement('input');
    pass.type='password'; pass.placeholder='Admin password'; pass.className='input'; pass.id='passInput';
    const btn=document.createElement('button'); btn.className='btn'; btn.textContent='Login as Admin';
    form.appendChild(pass);form.appendChild(btn);roleArea.appendChild(form);
  }else{
    const badge=document.createElement('div');badge.className='badge';badge.textContent='Admin';
    const logout=document.createElement('button');logout.className='btn danger';logout.textContent='Logout';
    logout.onclick=()=>{
      role='viewer';
      renderRoleArea();
      updateControls();
      showNotification('Logged out successfully', 'info');
    };
    roleArea.appendChild(badge);roleArea.appendChild(logout);
  }
}

function updateControls(){
  uploadBtn.disabled=role!=='admin';
  uploadBtn.style.opacity=role==='admin'?'1':'0.6';
  clearAllBtn.style.display=role==='admin'?'inline-block':'none';
  renderList();
}

// Render category filters - ALL CATEGORIES ADDED BACK
function renderCategoryFilters() {
  categoryFilters.innerHTML = '';
  
  categories.forEach(category => {
    const badge = document.createElement('div');
    badge.className = `category-badge ${category === selectedCategory ? 'active' : ''}`;
    badge.textContent = category;
    badge.onclick = () => {
      selectedCategory = category;
      renderCategoryFilters();
      renderList();
    };
    categoryFilters.appendChild(badge);
  });
}

// File input change handler
fileInput.addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
        fileInfo.style.display = 'block';
        fileInfo.innerHTML = `
            <strong>Selected file:</strong> ${file.name}<br>
            <strong>Size:</strong> ${(file.size / 1024 / 1024).toFixed(2)} MB<br>
            <strong>Type:</strong> ${file.type}
        `;
        uploadBtn.disabled = false;
    } else {
        fileInfo.style.display = 'none';
        uploadBtn.disabled = true;
    }
});

uploadForm.onsubmit=async e=>{
  e.preventDefault();
  if(role!=='admin'){
    showNotification('Only admin can upload documents!', 'error');
    return;
  }
  
  const f=fileInput.files[0]; 
  if(!f){
    showNotification('Please choose a PDF file!', 'error');
    return;
  }

  // Show uploading notification
  showNotification('Uploading document...', 'info');
  
  let fd=new FormData(); 
  fd.append("file",f); 
  fd.append("title",f.name); 
  fd.append("description","");
  fd.append("category", categorySelect.value); // CHANGED: Use selected category from dropdown
  
  try {
    const res=await fetch("policy_documents.php",{method:"POST",body:fd});
    const data=await res.json();
    
    if(data.success){
      showNotification(data.message || 'Document uploaded successfully!', 'success');
      fileInput.value = '';
      fileInfo.style.display = 'none';
      uploadBtn.disabled = true;
      loadDocs();
    } else {
      showNotification(data.error || 'Upload failed!', 'error');
    }
  } catch(error) {
    showNotification('Network error: ' + error.message, 'error');
  }
};

async function loadDocs(){
  try {
    const res=await fetch("policy_documents.php?list=1");
    docs=await res.json(); 
    
    // Add category property to documents if not present
    docs.forEach(doc => {
      if (!doc.category) {
        // Assign a random category for existing documents
        const randomCategory = categories[Math.floor(Math.random() * (categories.length - 1)) + 1];
        doc.category = randomCategory;
      }
    });
    
    renderList();
  } catch(error) {
    showNotification('Failed to load documents', 'error');
  }
}

function renderList(){
  grid.innerHTML='';
  const q=searchInput.value.toLowerCase();
  
  // Filter by category and search
  const filtered=docs.filter(d => {
    const matchesCategory = selectedCategory === 'All' || d.category === selectedCategory;
    const matchesSearch = !q || (d.title||'').toLowerCase().includes(q);
    return matchesCategory && matchesSearch;
  });
  
  emptyNotice.style.display=filtered.length===0?'block':'none';
  
  filtered.forEach(d=>{
    const c=document.createElement('div');
    c.className='card';
    c.setAttribute('data-doc-id', d.id);
    
    const left=document.createElement('div');
    left.style.flex='1';
    left.innerHTML=`
      <div style="font-weight:600;color:var(--accent)">${d.title}</div>
      <div class="category-tag">${d.category || 'General'}</div>
      <div class="verified-admin-badge">VERIFIED ADMIN</div>
      <div class="meta">${d.description||'No description'}</div>
      <div class="small meta">Uploaded: ${new Date(d.uploadedAt).toLocaleString()}</div>
      <div class="small meta">File: ${d.filename}</div>
    `;
    
    const right=document.createElement('div');
    right.className='actions';
    
    const v=document.createElement('button');
    v.className='btn';
    v.textContent='View';
    v.onclick=()=>openViewer(d);
    
    const dl=document.createElement('button');
    dl.className='btn';
    dl.textContent='Download';
    dl.onclick=()=>{
      window.open(d.url,'_blank');
      showNotification('Download started...', 'info');
    };
    
    right.appendChild(v);
    right.appendChild(dl);
    
    if(role==='admin'){
      const del=document.createElement('button');
      del.className='btn danger'; 
      del.textContent='Delete';
      del.onclick = (function(docId, docTitle) {
        return function(e) {
          e.stopPropagation();
          deleteSingleDoc(docId, docTitle);
        };
      })(d.id, d.title);
      right.appendChild(del);
    }
    
    c.appendChild(left);
    c.appendChild(right);
    grid.appendChild(c);
  });
}

function openViewer(d){
  viewTitle.textContent=d.title;
  viewFilename.textContent=d.filename;
  viewerFrame.innerHTML=`<iframe src="${d.url}" style="width:100%;height:100%" frameborder="0"></iframe>`;
  viewModal.style.display='flex';
}

closeView.onclick=()=>{
  viewModal.style.display='none';
  viewerFrame.innerHTML='';
}

downloadView.onclick=()=>{
  window.open(viewFilename.textContent,'_blank');
  showNotification('Download started...', 'info');
}

// FIXED: Single document deletion - COMPLETELY SEPARATE FUNCTION
async function deleteSingleDoc(id, title){
  console.log('Deleting single document:', id, title);
  if(!confirm(`Are you sure you want to delete "${title}"?`)) return;
  
  try {
    const res=await fetch("policy_documents.php",{
      method:"POST",
      headers:{"Content-Type":"application/x-www-form-urlencoded"},
      body:"delete_id="+id
    });
    
    const data=await res.json();
    
    if(data.success){
      showNotification(data.message || 'Document deleted successfully!', 'success');
      loadDocs();
    } else {
      showNotification(data.error || 'Failed to delete document', 'error');
    }
  } catch(error) {
    showNotification('Network error: ' + error.message, 'error');
  }
}

// FIXED: Separate function for clearing all documents
async function deleteAllDocs(){
  if(docs.length === 0) {
    showNotification('No documents to delete!', 'info');
    return;
  }
  
  if(confirm(`Are you sure you want to delete ALL ${docs.length} documents? This action cannot be undone!`)){
    showNotification(`Deleting all documents...`, 'info');
    
    try {
      const res=await fetch("policy_documents.php",{
        method:"POST",
        headers:{"Content-Type":"application/x-www-form-urlencoded"},
        body:"delete_all=1"
      });
      
      const data=await res.json();
      
      if(data.success){
        showNotification(data.message || 'All documents deleted successfully!', 'success');
        loadDocs();
      } else {
        showNotification(data.error || 'Failed to delete all documents', 'error');
      }
    } catch(error) {
      showNotification('Network error: ' + error.message, 'error');
    }
  }
}

// FIXED: Use the correct function for Clear All button
clearAllBtn.onclick = deleteAllDocs;

searchInput.oninput=()=>renderList();

function init(){
  renderRoleArea();
  renderCategoryFilters();
  updateControls();
  loadDocs();
}

init();
</script>
</body>
</html>