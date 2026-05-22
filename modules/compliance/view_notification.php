<?php
$servername = "localhost";
$username   = "root";
$password   = "";
$database   = "demo";

// ✅ Create connection
$conn = new mysqli($servername, $username, $password, $database);

// ✅ Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set charset to avoid encoding issues
$conn->set_charset("utf8mb4");

// Get notification ID from URL
$notification_id = $_GET['id'] ?? null;

if (!$notification_id) {
    header("Location: laborlawcompliance.php");
    exit();
}

// Fetch notification details - FIXED COLUMN NAMES
$stmt = $conn->prepare("
    SELECT 
        cn.*, 
        e.first_name, 
        e.last_name, 
        e.department,
        e.position,
        cllc.law_title,
        cllc.description AS law_description,
        cllc.jurisdiction,
        cllc.category,
        cllc.effective_date,
        cllc.status AS law_status
    FROM compliance_notifications cn
    LEFT JOIN em_employee e ON cn.target_employee_id = e.employee_id
    LEFT JOIN calm_labor_law_compliance cllc ON cn.related_law_id = cllc.compliance_id
    WHERE cn.notification_id = ?
");

$stmt->bind_param("s", $notification_id);
$stmt->execute();
$result = $stmt->get_result();
$notification = $result->fetch_assoc();

if (!$notification) {
    header("Location: laborlawcompliance.php");
    exit();
}

// Mark notification as read
$update_stmt = $conn->prepare("UPDATE compliance_notifications SET status = 'read' WHERE notification_id = ?");
$update_stmt->bind_param("s", $notification_id);
$update_stmt->execute();

// ✅ FIXED: Get sender information (from notification data)
$sender_name = $notification['sender_name'] ?? 'System Administrator';
$sender_department = "Administration";
$sender_position = "System";

// ✅ FIXED: Get target employee information
$employee_name = "";
$employee_department = "";
$employee_position = "";

if ($notification['target_employee_name']) {
    $employee_name = $notification['target_employee_name'];
} elseif ($notification['first_name']) {
    $employee_name = $notification['first_name'] . ' ' . $notification['last_name'];
    $employee_department = $notification['department'] ?? '';
    $employee_position = $notification['position'] ?? '';
}

// Format dates
$created_date = date('F j, Y', strtotime($notification['created_at']));
$created_time = date('g:i A', strtotime($notification['created_at']));
$created_full = date('F j, Y \a\t g:i A', strtotime($notification['created_at']));

// Priority badge styling
$priority_styles = [
    'urgent' => 'priority-urgent',
    'high' => 'priority-high',
    'medium' => 'priority-medium',
    'low' => 'priority-low'
];

$priority_style = $priority_styles[$notification['priority']] ?? 'priority-medium';

$conn->close();
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Compliance Notification - <?= htmlspecialchars($notification['subject']) ?></title>
    <style>
        :root {
            --bg: #0b0f14;
            --panel: #121821;
            --panel-2: #0f141c;
            --muted: #8aa0b4;
            --text: #e6eef6;
            --accent: #6dd6ff;
            --accent-2: #7df7c3;
            --danger: #ff7a7a;
            --warn: #ffd36e;
            --ok: #7dffb0;
            --border: #223246;
            --radius: 16px;
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            background: linear-gradient(135deg, var(--bg), #0a0d12);
            color: var(--text);
            line-height: 1.6;
            min-height: 100vh;
            padding: 20px;
        }

        .notification-container {
            max-width: 800px;
            margin: 0 auto;
            background: linear-gradient(180deg, var(--panel), #0f1722);
            border: 1px solid var(--border);
            border-radius: var(--radius);
            overflow: hidden;
            box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3);
        }

        .notification-header {
            background: linear-gradient(180deg, var(--panel-2), rgba(56, 56, 56, 0.6));
            padding: 24px;
            border-bottom: 1px solid var(--border);
        }

        .back-button {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--accent);
            text-decoration: none;
            font-weight: 500;
            margin-bottom: 16px;
            padding: 8px 16px;
            border: 1px solid var(--border);
            border-radius: 8px;
            transition: all 0.3s;
            background: rgba(109, 214, 255, 0.1);
        }

        .back-button:hover {
            background: rgba(109, 214, 255, 0.2);
            border-color: var(--accent);
            transform: translateX(-2px);
        }

        .notification-title {
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 8px;
            color: var(--text);
            line-height: 1.3;
        }

        .notification-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            color: var(--muted);
            font-size: 14px;
            margin-top: 16px;
        }

        .meta-item {
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .priority-badge {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            text-transform: uppercase;
        }

        .priority-urgent { 
            background: rgba(255, 122, 122, 0.2); 
            color: var(--danger); 
            border: 1px solid rgba(255, 122, 122, 0.3); 
        }
        .priority-high { 
            background: rgba(255, 211, 110, 0.2); 
            color: var(--warn); 
            border: 1px solid rgba(255, 211, 110, 0.3); 
        }
        .priority-medium { 
            background: rgba(109, 214, 255, 0.2); 
            color: var(--accent); 
            border: 1px solid rgba(109, 214, 255, 0.3); 
        }
        .priority-low { 
            background: rgba(138, 160, 180, 0.2); 
            color: var(--muted); 
            border: 1px solid rgba(138, 160, 180, 0.3); 
        }

        .notification-body {
            padding: 32px;
        }

        .message-content {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 24px;
            margin-bottom: 24px;
            white-space: pre-wrap;
            line-height: 1.8;
            font-size: 14px;
        }

        .section {
            margin-bottom: 32px;
        }

        .section-title {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 16px;
            color: var(--accent);
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .sender-info {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            background: rgba(255, 255, 255, 0.03);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 20px;
        }

        .info-item {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }

        .info-label {
            font-size: 12px;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .info-value {
            font-weight: 500;
            color: var(--text);
        }

        .target-employee-card {
            background: rgba(125, 247, 195, 0.05);
            border: 1px solid rgba(125, 247, 195, 0.2);
            border-radius: 12px;
            padding: 20px;
            margin-top: 12px;
        }

        .employee-name {
            font-weight: 600;
            color: var(--accent-2);
            margin-bottom: 8px;
            font-size: 16px;
        }

        .employee-meta {
            display: flex;
            gap: 12px;
            font-size: 12px;
            color: var(--muted);
            margin-bottom: 12px;
        }

        .law-card {
            background: rgba(109, 214, 255, 0.05);
            border: 1px solid rgba(109, 214, 255, 0.2);
            border-radius: 12px;
            padding: 20px;
            margin-top: 12px;
        }

        .law-title {
            font-weight: 600;
            color: var(--accent);
            margin-bottom: 8px;
            font-size: 16px;
        }

        .law-meta {
            display: flex;
            gap: 12px;
            font-size: 12px;
            color: var(--muted);
            margin-bottom: 12px;
        }

        .law-description {
            margin-top: 12px;
            font-size: 14px;
            line-height: 1.6;
            color: var(--text);
        }

        .law-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            margin-top: 8px;
        }

        .status-compliant { background: rgba(125, 255, 176, 0.1); color: var(--ok); border: 1px solid rgba(125, 255, 176, 0.3); }
        .status-upcoming { background: rgba(255, 211, 110, 0.1); color: var(--warn); border: 1px solid rgba(255, 211, 110, 0.3); }
        .status-overdue { background: rgba(255, 122, 122, 0.1); color: var(--danger); border: 1px solid rgba(255, 122, 122, 0.3); }

        .notification-actions {
            display: flex;
            gap: 12px;
            padding: 24px;
            border-top: 1px solid var(--border);
            background: var(--panel-2);
            flex-wrap: wrap;
        }

        .btn {
            padding: 12px 24px;
            border: 1px solid var(--border);
            border-radius: 8px;
            background: linear-gradient(180deg, #172133, #121a29);
            color: var(--text);
            text-decoration: none;
            font-weight: 500;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-size: 14px;
            border: none;
        }

        .btn:hover {
            border-color: var(--accent);
            transform: translateY(-1px);
        }

        .btn-primary {
            background: linear-gradient(180deg, #0f2a44, #0c2034);
            border-color: #2d4666;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            border: 1px solid var(--border);
        }

        .status-read { background: rgba(138, 160, 180, 0.1); color: var(--muted); }
        .status-unread { background: rgba(109, 214, 255, 0.1); color: var(--accent); }

        .type-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            background: rgba(109, 214, 255, 0.1);
            color: var(--accent);
            border: 1px solid rgba(109, 214, 255, 0.3);
        }

        .action-buttons {
            display: flex;
            gap: 8px;
            margin-top: 16px;
        }

        .action-btn {
            padding: 8px 16px;
            border: 1px solid var(--border);
            border-radius: 6px;
            background: transparent;
            color: var(--text);
            text-decoration: none;
            font-size: 12px;
            transition: all 0.3s;
            border: none;
        }

        .action-btn:hover {
            background: rgba(109, 214, 255, 0.1);
            border-color: var(--accent);
        }

        @media (max-width: 768px) {
            body {
                padding: 10px;
            }

            .notification-header {
                padding: 16px;
            }

            .notification-body {
                padding: 20px;
            }

            .notification-actions {
                flex-direction: column;
            }

            .sender-info {
                grid-template-columns: 1fr;
            }

            .notification-meta {
                flex-direction: column;
                gap: 8px;
            }
        }

        .notification-id {
            font-family: 'Courier New', monospace;
            background: rgba(255, 255, 255, 0.05);
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            color: var(--muted);
        }

        .divider {
            height: 1px;
            background: var(--border);
            margin: 24px 0;
            opacity: 0.5;
        }

        /* Reply Modal Styles */
        .form-control {
            background: #0a1220;
            color: var(--text);
            border: 1px solid var(--border);
            padding: 10px 12px;
            border-radius: 10px;
            outline: 0;
            width: 100%;
            font-family: inherit;
        }

        .form-control:read-only {
            background: rgba(138, 160, 180, 0.1);
            color: var(--muted);
        }

        .template-preview {
            background: rgba(125, 247, 195, 0.05);
            border: 1px solid rgba(125, 247, 195, 0.2);
            border-radius: 8px;
            padding: 12px;
            margin-top: 10px;
        }

        .preview-content {
            margin-top: 8px;
            padding: 10px;
            background: rgba(255, 255, 255, 0.05);
            border-radius: 6px;
            font-size: 13px;
            line-height: 1.5;
            white-space: pre-wrap;
            max-height: 200px;
            overflow-y: auto;
        }

        .modal-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        @media (max-width: 680px) {
            .modal-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Loading spinner */
        .loading {
            opacity: 0.7;
            pointer-events: none;
        }
    </style>
</head>
<body>
    <div class="notification-container">
        <!-- Header -->
        <div class="notification-header">
            <a href="laborlawcompliance.php" class="back-button">
                ← Back to Compliance Dashboard
            </a>
            
            <h1 class="notification-title">
                <?= htmlspecialchars($notification['subject']) ?>
            </h1>
            
            <div class="notification-meta">
                <div class="meta-item">
                    <span>📅</span>
                    <span><?= $created_full ?></span>
                </div>
                
                <div class="meta-item">
                    <span class="priority-badge <?= $priority_style ?>">
                        <?= ucfirst($notification['priority']) ?> Priority
                    </span>
                </div>
                
                <div class="meta-item">
                    <span class="type-badge">
                        <?= strtoupper(str_replace('_', ' ', $notification['type'])) ?>
                    </span>
                </div>
                
                <div class="meta-item">
                    <span class="status-badge status-read">
                        Read
                    </span>
                </div>
            </div>

            <div class="meta-item" style="margin-top: 8px;">
                <span>🆔</span>
                <span class="notification-id"><?= htmlspecialchars($notification['notification_id']) ?></span>
            </div>
        </div>

        <!-- Body -->
        <div class="notification-body">
            <!-- Message Content -->
            <div class="section">
                <h2 class="section-title">
                    <span>📝</span>
                    Message Content
                </h2>
                <div class="message-content">
                    <?= nl2br(htmlspecialchars($notification['message'])) ?>
                </div>
            </div>

            <div class="divider"></div>

            <!-- Sender Information -->
            <div class="section">
                <h2 class="section-title">
                    <span>👤</span>
                    Sender Information
                </h2>
                <div class="sender-info">
                    <div class="info-item">
                        <span class="info-label">Sender Name</span>
                        <span class="info-value"><?= htmlspecialchars($sender_name) ?></span>
                    </div>
                    
                    <div class="info-item">
                        <span class="info-label">Department</span>
                        <span class="info-value"><?= htmlspecialchars($sender_department) ?></span>
                    </div>
                    
                    <div class="info-item">
                        <span class="info-label">Position</span>
                        <span class="info-value"><?= htmlspecialchars($sender_position) ?></span>
                    </div>
                    
                    <div class="info-item">
                        <span class="info-label">Sender ID</span>
                        <span class="info-value"><?= htmlspecialchars($notification['sender_id']) ?></span>
                    </div>
                </div>

                <div class="action-buttons">
                    <button onclick="openReplyModal('<?= $notification_id ?>', '<?= htmlspecialchars($sender_name) ?>')" class="action-btn">
                        📧 Reply to Sender
                    </button>
                    <a href="notification_form.php?forward=<?= $notification_id ?>" class="action-btn">
                        ↪️ Forward
                    </a>
                </div>
            </div>

            <!-- Target Employee Information -->
            <?php if ($employee_name): ?>
            <div class="divider"></div>
            <div class="section">
                <h2 class="section-title">
                    <span>🎯</span>
                    Employee Concerned
                </h2>
                <div class="target-employee-card">
                    <div class="employee-name">
                        <?= htmlspecialchars($employee_name) ?>
                    </div>
                    
                    <div class="employee-meta">
                        <?php if ($employee_department): ?>
                            <span>🏢 <?= htmlspecialchars($employee_department) ?></span>
                        <?php endif; ?>
                        
                        <?php if ($employee_position): ?>
                            <span>💼 <?= htmlspecialchars($employee_position) ?></span>
                        <?php endif; ?>
                        
                        <?php if ($notification['target_employee_id']): ?>
                            <span>🆔 ID: <?= htmlspecialchars($notification['target_employee_id']) ?></span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="action-buttons">
                        <?php if ($notification['target_employee_id']): ?>
                            <a href="total_employees.php?employee_id=<?= $notification['target_employee_id'] ?>" class="action-btn">
                                👁️ View Employee Profile
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Related Law Information -->
            <?php if ($notification['law_title']): ?>
            <div class="divider"></div>
            <div class="section">
                <h2 class="section-title">
                    <span>⚖️</span>
                    Related Labor Law
                </h2>
                <div class="law-card">
                    <div class="law-title">
                        <?= htmlspecialchars($notification['law_title']) ?>
                    </div>
                    
                    <div class="law-meta">
                        <?php if ($notification['jurisdiction']): ?>
                            <span>📍 <?= htmlspecialchars($notification['jurisdiction']) ?></span>
                        <?php endif; ?>
                        
                        <?php if ($notification['category']): ?>
                            <span>📁 <?= htmlspecialchars($notification['category']) ?></span>
                        <?php endif; ?>
                        
                        <?php if ($notification['effective_date']): ?>
                            <span>📅 Effective: <?= date('M j, Y', strtotime($notification['effective_date'])) ?></span>
                        <?php endif; ?>
                    </div>
                    
                    <?php if ($notification['law_description']): ?>
                        <div class="law-description">
                            <?= nl2br(htmlspecialchars($notification['law_description'])) ?>
                        </div>
                    <?php endif; ?>

                    <?php if ($notification['law_status']): ?>
                        <div class="law-status status-<?= strtolower($notification['law_status']) ?>">
                            <?= ucfirst($notification['law_status']) ?>
                        </div>
                    <?php endif; ?>

                    <div class="action-buttons">
                        <a href="laborlawcompliance.php?view_law=<?= $notification['related_law_id'] ?>" class="action-btn">
                            🔍 View Law Details
                        </a>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <!-- Additional Information -->
            <div class="divider"></div>
            <div class="section">
                <h2 class="section-title">
                    <span>ℹ️</span>
                    Additional Information
                </h2>
                <div class="sender-info">
                    <div class="info-item">
                        <span class="info-label">Notification Type</span>
                        <span class="info-value"><?= ucfirst(str_replace('_', ' ', $notification['type'])) ?></span>
                    </div>
                    
                    <div class="info-item">
                        <span class="info-label">Priority Level</span>
                        <span class="info-value"><?= ucfirst($notification['priority']) ?></span>
                    </div>
                    
                    <div class="info-item">
                        <span class="info-label">Status</span>
                        <span class="info-value"><?= ucfirst($notification['status']) ?></span>
                    </div>
                    
                    <div class="info-item">
                        <span class="info-label">Created</span>
                        <span class="info-value"><?= $created_full ?></span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Actions -->
        <div class="notification-actions">
            <button onclick="openReplyModal('<?= $notification_id ?>', '<?= htmlspecialchars($sender_name) ?>')" class="btn btn-primary">
                📧 Reply to Sender
            </button>
            
            <a href="laborlawcompliance.php" class="btn">
                📋 Back to Compliance
            </a>
            
            <button onclick="window.print()" class="btn">
                🖨️ Print Notification
            </button>

            <a href="notification_form.php?forward=<?= $notification_id ?>" class="btn">
                ↪️ Forward
            </a>
        </div>
    </div>

    <!-- Reply Modal -->
    <dialog id="dlgReply">
      <form method="dialog" id="replyForm">
        <div class="modal-head" style="display:flex; align-items:center; justify-content:space-between; padding:14px 16px; border-bottom:1px solid var(--border); background:#0e1620">
          <strong>Reply to Notification</strong>
          <button type="button" value="cancel" class="btn-ghost" style="background:transparent; border:none; color:var(--text); font-size:18px; cursor:pointer">✖</button>
        </div>
        <div class="modal-body" style="padding:16px; display:grid; gap:12px">
          <div class="modal-grid">
            <div>
              <label style="display:block; margin-bottom:8px; font-weight:600;">Recipient</label>
              <input type="text" id="replyRecipient" readonly class="form-control" />
            </div>
            <div>
              <label style="display:block; margin-bottom:8px; font-weight:600;">Quick Templates</label>
              <select id="replyTemplate" class="form-control">
                <option value="">Select a template...</option>
                <option value="contract_created">Contract Has Been Created</option>
                <option value="contract_renewed">Contract Has Been Renewed</option>
                <option value="custom">Custom Message</option>
              </select>
            </div>
          </div>
          
          <div>
            <label style="display:block; margin-bottom:8px; font-weight:600;">Subject</label>
            <input type="text" id="replySubject" class="form-control" placeholder="Reply subject..." />
          </div>
          
          <div>
            <label style="display:block; margin-bottom:8px; font-weight:600;">Message</label>
            <textarea id="replyMessage" rows="6" class="form-control" placeholder="Type your reply message..."></textarea>
          </div>
          
          <div class="template-preview" id="templatePreview" style="display: none;">
            <strong>Template Preview:</strong>
            <div id="previewContent" class="preview-content"></div>
          </div>
        </div>
        <div class="modal-actions" style="display:flex; gap:10px; justify-content:flex-end; padding:14px 16px; border-top:1px solid var(--border)">
          <button type="button" value="cancel" class="btn-ghost" style="background:transparent; border:1px solid var(--border); color:var(--text); padding:10px 14px; border-radius:12px; cursor:pointer">Cancel</button>
          <button type="button" id="btnSendReply" class="btn-accent" style="background:linear-gradient(180deg,#0f2a44,#0c2034); border:1px solid #2d4666; color:var(--text); padding:10px 14px; border-radius:12px; cursor:pointer; font-weight:600">Send Reply</button>
        </div>
      </form>
    </dialog>

    <script>
        // Reply Modal Functionality
        const replyTemplates = {
            contract_created: {
                subject: "RE: Contract Creation Confirmation",
                message: `Dear {sender_name},

Thank you for your notification regarding the contract creation.

CONTRACT CREATION CONFIRMATION

We are pleased to inform you that the contract has been successfully created and recorded in our system. 

✅ **Creation Status**: COMPLETED
✅ **System Entry**: CONFIRMED
✅ **Stakeholder Notification**: SENT

**Contract Details:**
• Creation Date: ${new Date().toLocaleDateString()}
• Status: Active
• Review Schedule: As per company policy

**Next Steps:**
1. Contract is now active
2. Internal review initiated
3. Compliance check scheduled

Please ensure all physical documentation is properly filed. Should you need to make any amendments or require additional information, please contact the compliance department within 5 business days.

Best regards,

**Compliance Department**
Labor Law Compliance System`
            },
            contract_renewed: {
                subject: "RE: Contract Renewal Confirmation",
                message: `Dear {sender_name},

Thank you for your notification regarding the contract renewal.

CONTRACT RENEWAL CONFIRMATION

We are pleased to confirm that the contract renewal process has been successfully completed.

✅ **Renewal Status**: APPROVED
✅ **Terms Validation**: COMPLETED
✅ **System Update**: CONFIRMED

**Renewal Details:**
• Renewal Date: ${new Date().toLocaleDateString()}
• Contract Status: Active (Renewed)
• Next Review Date: ${new Date(new Date().setMonth(new Date().getMonth() + 6)).toLocaleDateString()}
• Validity Period: Next 12 months

**Important Notes:**
• All terms and conditions remain unchanged unless otherwise specified
• The renewal has been communicated to all relevant parties
• Please update your internal records accordingly

Should there be any discrepancies or if you require the renewed contract documentation, please contact us within 3 business days.

Best regards,

**Compliance Department**
Labor Law Compliance System`
            }
        };

        function openReplyModal(notificationId, senderName) {
            // Set recipient
            document.getElementById('replyRecipient').value = senderName;
            
            // Reset form
            document.getElementById('replyTemplate').value = '';
            document.getElementById('replySubject').value = '';
            document.getElementById('replyMessage').value = '';
            document.getElementById('templatePreview').style.display = 'none';
            
            // Show modal
            document.getElementById('dlgReply').showModal();
        }

        // Template selection handler
        document.getElementById('replyTemplate').addEventListener('change', function() {
            const template = this.value;
            const preview = document.getElementById('templatePreview');
            const previewContent = document.getElementById('previewContent');
            const subjectInput = document.getElementById('replySubject');
            const messageInput = document.getElementById('replyMessage');
            const senderName = document.getElementById('replyRecipient').value;
            
            if (template && template !== 'custom') {
                const templateData = replyTemplates[template];
                subjectInput.value = templateData.subject;
                
                // Replace placeholder with actual sender name
                const message = templateData.message.replace(/{sender_name}/g, senderName);
                messageInput.value = message;
                
                // Show preview
                previewContent.textContent = message;
                preview.style.display = 'block';
            } else {
                // Clear for custom message
                if (template === 'custom') {
                    subjectInput.value = 'RE: <?= htmlspecialchars($notification["subject"]) ?>';
                    messageInput.value = '';
                }
                preview.style.display = 'none';
            }
        });

        // Send reply handler - SIMPLE AND RELIABLE VERSION
        document.getElementById('btnSendReply').addEventListener('click', async function(e) {
            e.preventDefault();
            
            const subject = document.getElementById('replySubject').value.trim();
            const message = document.getElementById('replyMessage').value.trim();
            
            if (!subject) {
                alert('Please enter a subject for your reply.');
                return;
            }
            
            if (!message) {
                alert('Please enter a message for your reply.');
                return;
            }
            
            // Show loading state
            const originalText = this.innerHTML;
            this.innerHTML = '⏳ Sending...';
            this.disabled = true;
            
            try {
                console.log('Starting to send reply...');
                
                // Create form data instead of JSON
                const formData = new FormData();
                formData.append('original_notification_id', '<?= $notification_id ?>');
                formData.append('recipient_id', '<?= $notification["sender_id"] ?>');
                formData.append('subject', subject);
                formData.append('message', message);
                formData.append('type', 'info');
                formData.append('priority', 'medium');
                
                // Try regular form submission first
                const response = await fetch('send_reply.php', {
                    method: 'POST',
                    body: formData
                });

                console.log('Response status:', response.status);
                
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }

                const result = await response.text();
                console.log('Raw response:', result);
                
                // Try to parse as JSON, if fails show raw response
                try {
                    const jsonResult = JSON.parse(result);
                    if (jsonResult.success) {
                        alert('✅ Reply sent successfully!');
                        document.getElementById('dlgReply').close();
                        setTimeout(() => window.location.reload(), 1000);
                    } else {
                        alert('❌ Failed: ' + jsonResult.message);
                    }
                } catch (parseError) {
                    // If not JSON, check if it contains success message
                    if (result.includes('success') || result.includes('Success')) {
                        alert('✅ Reply sent successfully!');
                        document.getElementById('dlgReply').close();
                        setTimeout(() => window.location.reload(), 1000);
                    } else {
                        alert('❌ Server response: ' + result);
                    }
                }
                
            } catch (error) {
                console.error('Full error:', error);
                alert('❌ Network error: ' + error.message + '\n\nPlease check:\n1. send_reply.php exists in same folder\n2. File permissions are correct\n3. No PHP syntax errors');
            } finally {
                // Restore button state
                this.innerHTML = originalText;
                this.disabled = false;
            }
        });

        // Close modal when clicking cancel
        document.querySelectorAll('#dlgReply button[value="cancel"]').forEach(button => {
            button.addEventListener('click', function() {
                document.getElementById('dlgReply').close();
            });
        });

        // Update browser title with notification subject
        document.title = "<?= htmlspecialchars($notification['subject']) ?> - Compliance Notification";

        // Keyboard shortcuts
        document.addEventListener('keydown', function(e) {
            // Escape key to go back
            if (e.key === 'Escape') {
                if (document.getElementById('dlgReply').open) {
                    document.getElementById('dlgReply').close();
                } else {
                    window.location.href = 'laborlawcompliance.php';
                }
            }
            
            // Ctrl+P or Cmd+P for print
            if ((e.ctrlKey || e.metaKey) && e.key === 'p') {
                e.preventDefault();
                window.print();
            }

            // R key for reply
            if (e.key === 'r' && !e.ctrlKey && !e.metaKey && !document.getElementById('dlgReply').open) {
                e.preventDefault();
                openReplyModal('<?= $notification_id ?>', '<?= htmlspecialchars($sender_name) ?>');
            }
        });

        // Auto-focus on page load for better accessibility
        document.addEventListener('DOMContentLoaded', function() {
            const backButton = document.querySelector('.back-button');
            if (backButton) {
                backButton.focus();
            }
        });
    </script>
</body>
</html>