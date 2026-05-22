<?php
// filepath: c:\Users\John Robert\OneDrive\Documents\XAMPPP\htdocs\hrms\modules\learning\download_certificate.php

// Start session FIRST - before any output
session_start();

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Check if user is logged in
if (!isset($_SESSION['employee_id'])) {
    header("Location: http://localhost/HRMS/modules/learning/login.php");
    exit();
}

// Include database and admin config
include "db.php";
include_once "admin_config.php";

// $isAdmin is already set by admin_config.php
$currentEmployeeId = $_SESSION['employee_id'] ?? '';

// Check if request is valid
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cert_id'])) {
    $certId = $_POST['cert_id'];
    
    // Validate cert_id is numeric
    if (!is_numeric($certId)) {
        header("Location: certification.php?download=error&message=" . urlencode("Invalid certificate ID"));
        exit();
    }
    
    // Check download type
    $downloadType = $_POST['download_type'] ?? 'view'; // 'view', 'html', or 'pdf'
    
    try {
        // Get certificate details with security check
        if ($isAdmin) {
            $stmt = $pdo->prepare("SELECT * FROM lad_certifications WHERE certification_id = ?");
            $stmt->execute([$certId]);
        } else {
            // Non-admin can only download their own certificates
            $stmt = $pdo->prepare("SELECT * FROM lad_certifications WHERE certification_id = ? AND employee_id = ?");
            $stmt->execute([$certId, $currentEmployeeId]);
        }
        
        $cert = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$cert) {
            header("Location: certification.php?download=error&message=" . urlencode("Certificate not found or access denied"));
            exit();
        }
        
        // Get employee details from em_employee table
        $empStmt = $pdo->prepare("SELECT employee_id, last_name, first_name, middle, position, department FROM em_employee WHERE employee_id = ?");
        $empStmt->execute([$cert['employee_id']]);
        $emp = $empStmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$emp) {
            // If employee not found, use default values
            $employee_name = 'Unknown Employee';
            $emp = [
                'first_name' => 'Unknown',
                'last_name' => 'Employee',
                'middle' => '',
                'department' => 'N/A',
                'position' => 'N/A'
            ];
        } else {
            // Build employee name from correct columns
            $firstName = $emp['first_name'] ?? '';
            $lastName = $emp['last_name'] ?? '';
            $middleName = $emp['middle'] ?? '';
            
            // Build full name
            if (!empty($middleName)) {
                $employee_name = trim($firstName . ' ' . $middleName . ' ' . $lastName);
            } else {
                $employee_name = trim($firstName . ' ' . $lastName);
            }
            
            if (empty($employee_name)) {
                $employee_name = 'Unknown Employee';
            }
            
            // Ensure department and position exist with proper defaults
            $emp['department'] = $emp['department'] ?? 'N/A';
            $emp['position'] = $emp['position'] ?? 'N/A';
        }
        
        // Generate certificate HTML content
        $certificate_html = generateCertificateHTML($cert, $employee_name, $emp);
        
        // Handle different download types
        switch($downloadType) {
            case 'html':
                // Download as HTML file
                header('Content-Type: text/html; charset=utf-8');
                header('Content-Disposition: attachment; filename="certificate_' . $cert['employee_id'] . '_' . $certId . '.html"');
                break;
                
            case 'pdf':
                // For PDF generation (requires PDF library)
                header('Content-Type: application/pdf');
                header('Content-Disposition: attachment; filename="certificate_' . $cert['employee_id'] . '_' . $certId . '.pdf"');
                break;
                
            case 'view':
            default:
                // Display directly in browser
                header('Content-Type: text/html; charset=utf-8');
                break;
        }
        
        echo $certificate_html;
        exit;
        
    } catch(PDOException $e) {
        // Log the actual error
        error_log("Certificate download error: " . $e->getMessage());
        error_log("Certificate ID: " . $certId);
        error_log("Employee ID: " . $currentEmployeeId);
        
        header("Location: certification.php?download=error&message=" . urlencode("Download failed: " . $e->getMessage()));
        exit;
    }
} else {
    // No POST data or missing cert_id
    header("Location: certification.php?download=error&message=" . urlencode("Invalid request"));
    exit;
}

function getEmployeePhoto($emp_details, $employee_id) {
    // Check if employee has photo in database
    if (isset($emp_details['photo']) && !empty($emp_details['photo'])) {
        // If photo path exists in database
        $photo_path = $emp_details['photo'];
        
        // Check if it's a full URL or relative path
        if (filter_var($photo_path, FILTER_VALIDATE_URL)) {
            return $photo_path;
        } else {
            // Convert relative path to full URL
            return "http://localhost/HRMS/" . ltrim($photo_path, '/');
        }
    }
    
    // Default fallback image
    return "https://cdn.pixabay.com/photo/2015/10/05/22/37/blank-profile-picture-973460_640.png";
}

function generateCertificateHTML($cert, $employee_name, $emp_details) {
    $issue_date_formatted = $cert['issued_date'] ? date('F j, Y', strtotime($cert['issued_date'])) : 'N/A';
    $expiry_date_formatted = $cert['expiry_date'] ? date('F j, Y', strtotime($cert['expiry_date'])) : 'No Expiry';
    $current_date = date('F j, Y');
    
    // Get employee photo
    $photo_url = getEmployeePhoto($emp_details, $cert['employee_id']);
    
    // Escape all user input for security
    $safe_employee_name = htmlspecialchars($employee_name, ENT_QUOTES, 'UTF-8');
    $safe_cert_name = htmlspecialchars($cert['certificate_name'], ENT_QUOTES, 'UTF-8');
    $safe_cert_id = htmlspecialchars($cert['certification_id'], ENT_QUOTES, 'UTF-8');
    $safe_emp_id = htmlspecialchars($cert['employee_id'], ENT_QUOTES, 'UTF-8');
    $safe_dept = htmlspecialchars($emp_details['department'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
    $safe_position = htmlspecialchars($emp_details['position'] ?? 'N/A', ENT_QUOTES, 'UTF-8');
    $safe_status = htmlspecialchars($cert['status'], ENT_QUOTES, 'UTF-8');
    $safe_photo_url = htmlspecialchars($photo_url, ENT_QUOTES, 'UTF-8');
    
    return '
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Certificate of Completion - ' . $safe_employee_name . '</title>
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
        
        @page { 
            margin: 20mm; 
            size: A4 landscape;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: Georgia, "Times New Roman", serif;
            margin: 0;
            padding: 20px;
            background: #f5f5f5;
            color: var(--text-primary);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        
        .certificate {
            width: 100%;
            max-width: 1100px;
            height: auto;
            aspect-ratio: 1100 / 850;
            background: #ffffff;
            position: relative;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.15);
            border: 2px solid var(--border);
        }
        
        .left-design {
            position: absolute;
            left: 0;
            top: 0;
            width: 35%;
            height: 100%;
            background: var(--gradient);
            clip-path: polygon(0 0, 100% 0, 85% 100%, 0 100%);
        }
        
        .diagonal-stripe {
            position: absolute;
            width: 120%;
            height: 200px;
            background: var(--accent-hover);
            transform: rotate(-45deg);
            top: -50px;
            left: -10%;
            opacity: 0.3;
        }
        
        .medal {
            position: absolute;
            left: 50%;
            top: 35%;
            transform: translate(-50%, -50%);
            width: 240px;
            height: 240px;
        }
        
        .medal-outer {
            width: 240px;
            height: 240px;
            background: radial-gradient(circle, var(--accent) 40%, var(--accent-hover) 70%, #6c5ce7 100%);
            border-radius: 50%;
            position: relative;
            box-shadow: 0 8px 20px var(--shadow);
        }
        
        .medal-inner {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 180px;
            height: 180px;
            background: linear-gradient(135deg, var(--bg-card) 0%, var(--bg-tertiary) 100%);
            border-radius: 50%;
            border: 3px solid var(--accent);
            display: flex;
            align-items: center;
            justify-content: center;
            overflow: hidden;
        }
        
        .medal-inner .employee-photo {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .medal-spikes {
            position: absolute;
            width: 100%;
            height: 100%;
            top: 0;
            left: 0;
        }
        
        .spike {
            position: absolute;
            width: 0;
            height: 0;
            border-left: 8px solid transparent;
            border-right: 8px solid transparent;
            border-bottom: 30px solid var(--danger);
            top: 50%;
            left: 50%;
            transform-origin: center bottom;
        }
        
        .ribbon {
            position: absolute;
            bottom: -100px;
            left: 50%;
            transform: translateX(-50%);
            width: 70px;
            height: 120px;
            background: linear-gradient(to bottom, var(--danger) 0%, #c0392b 100%);
            clip-path: polygon(0 0, 100% 0, 100% 85%, 50% 100%, 0 85%);
            box-shadow: 0 5px 15px var(--shadow);
        }
        
        .ribbon::before {
            content: "";
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 30px;
            background: linear-gradient(to bottom, rgba(255, 255, 255, 0.3), transparent);
        }
        
        .employee-info-panel {
            position: absolute;
            bottom: 40px;
            left: 50%;
            transform: translateX(-50%);
            width: 80%;
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(10px);
            border-radius: 15px;
            padding: 20px 15px;
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.3);
            border: 2px solid rgba(255, 255, 255, 0.2);
        }
        
        .info-item {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 12px;
            margin-bottom: 8px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            border-left: 3px solid var(--accent);
            transition: all 0.3s ease;
        }
        
        .info-item:last-child {
            margin-bottom: 0;
        }
        
        .info-item:hover {
            background: rgba(255, 255, 255, 0.2);
            transform: translateX(5px);
        }
        
        .info-icon {
            font-size: 18px;
            width: 36px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.25);
            border-radius: 50%;
            flex-shrink: 0;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.2);
        }
        
        .info-text {
            flex: 1;
        }
        
        .info-label {
            font-size: 10px;
            font-weight: 700;
            color: rgba(255, 255, 255, 0.8);
            text-transform: uppercase;
            letter-spacing: 1px;
            margin-bottom: 3px;
        }
        
        .info-value {
            font-size: 14px;
            color: #ffffff;
            font-weight: 600;
            text-shadow: 0 1px 2px rgba(0, 0, 0, 0.2);
        }
        
        .right-content {
            position: absolute;
            right: 0;
            top: 0;
            width: 65%;
            height: 100%;
            padding: 30px 50px 30px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        
        .cert-main-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 10px 0;
        }
        
        .cert-header {
            margin-bottom: 10px;
            flex-shrink: 0;
        }
        
        .cert-title {
            font-size: 56px;
            font-weight: bold;
            letter-spacing: 6px;
            color: #2c3e50;
            margin-bottom: 0;
            text-align: right;
            line-height: 1;
        }
        
        .header-banner {
            background: var(--gradient);
            color: white;
            padding: 10px 35px;
            position: relative;
            margin-top: 5px;
            clip-path: polygon(0 0, 95% 0, 100% 50%, 95% 100%, 0 100%);
        }
        
        .cert-subtitle {
            font-size: 32px;
            font-style: italic;
            color: #ffffff;
            margin: 0;
            text-align: right;
            line-height: 1;
        }
        
        .presented-to {
            font-size: 16px;
            color: #555;
            text-align: center;
            margin: 15px 0 10px;
        }
        
        .employee-name {
            font-size: 48px;
            font-family: "Brush Script MT", cursive;
            color: var(--accent);
            text-align: center;
            margin: 10px 0;
            border-bottom: 2px solid #e0e0e0;
            padding-bottom: 6px;
        }
        
        .description {
            font-size: 15px;
            color: #666;
            text-align: center;
            line-height: 1.4;
            margin: 12px 0 10px;
        }
        
        .course-name {
            font-size: 28px;
            font-weight: 700;
            color: #2c3e50;
            margin: 10px 0;
            font-style: italic;
            padding: 10px 25px;
            background: #f8f9fa;
            border-left: 4px solid var(--accent);
            border-radius: 8px;
            text-align: center;
        }
        
        .details-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 8px;
            margin-top: 15px;
            padding: 0;
        }
        
        .detail-item {
            display: flex;
            align-items: center;
            gap: 8px;
            padding: 8px 10px;
            background: #f8f9fa;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
            transition: all 0.3s ease;
        }
        
        .detail-item:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 217, 255, 0.2);
            border-color: var(--accent);
        }
        
        .detail-icon {
            font-size: 16px;
            width: 28px;
            height: 28px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--gradient);
            border-radius: 50%;
            flex-shrink: 0;
        }
        
        .detail-content {
            flex: 1;
            min-width: 0;
        }
        
        .detail-label {
            font-weight: 600;
            color: var(--accent);
            font-size: 9px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 2px;
        }
        
        .detail-value {
            color: #2c3e50;
            font-size: 11px;
            font-weight: 500;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        
        .signatures {
            display: flex;
            justify-content: space-between;
            margin-top: 15px;
            padding-top: 15px;
            flex-shrink: 0;
        }
        
        .signature-block {
            text-align: center;
            width: 45%;
        }
        
        .signature-line {
            border-top: 2px solid #333;
            margin-bottom: 6px;
            width: 100%;
            height: 35px;
        }
        
        .signature-name {
            font-size: 16px;
            font-style: italic;
            color: #2c3e50;
            margin-bottom: 3px;
        }
        
        .signature-title {
            font-size: 13px;
            color: #777;
        }
        
        .status-badge {
            display: inline-block;
            padding: 8px 20px;
            border-radius: 30px;
            font-weight: 700;
            font-size: 11px;
            margin: 10px 0;
            text-transform: uppercase;
            letter-spacing: 2px;
            border: 2px solid;
        }
        
        .status-valid, .status-active {
            background: rgba(0, 255, 136, 0.1);
            color: var(--success);
            border-color: var(--success);
        }
        
        .status-expired {
            background: rgba(255, 71, 87, 0.1);
            color: var(--danger);
            border-color: var(--danger);
        }
        
        .status-pending {
            background: rgba(255, 165, 2, 0.1);
            color: var(--warning);
            border-color: var(--warning);
        }
        
        .cert-footer {
            margin-top: 10px;
            padding-top: 10px;
            border-top: 1px solid #ddd;
            font-size: 9px;
            color: #999;
            text-align: center;
            line-height: 1.4;
            flex-shrink: 0;
        }
        
        .cert-footer p {
            margin: 2px 0;
        }
        
        .certificate-controls {
            position: fixed;
            top: 20px;
            right: 20px;
            background: #ffffff;
            padding: 15px;
            border-radius: 12px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, 0.15);
            z-index: 1000;
            border: 1px solid #e0e0e0;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        .certificate-controls button {
            background: linear-gradient(135deg, #8B4513, #A0522D);
            color: #ffffff;
            border: none;
            padding: 12px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            transition: all 0.3s ease;
            white-space: nowrap;
        }
        
        .certificate-controls button:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(139, 69, 19, 0.3);
        }
        
        .certificate-controls .close-btn {
            background: #e74c3c;
            color: #ffffff;
        }
        
        .certificate-controls .close-btn:hover {
            background: #c0392b;
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.3);
        }
        
        @media print {
            body {
                background: #ffffff;
                padding: 0;
            }
            .certificate {
                box-shadow: none;
            }
            .certificate-controls {
                display: none;
            }
        }
        
        @media (max-width: 768px) {
            .certificate {
                width: 100%;
                height: auto;
                padding: 20px;
            }
            
            .left-design {
                width: 100%;
                height: 300px;
                clip-path: none;
                position: relative;
            }
            
            .medal {
                left: 50%;
                transform: translate(-50%, 0);
                top: 80px;
            }
            
            .employee-info-panel {
                bottom: 20px;
                width: 90%;
            }
            
            .right-content {
                width: 100%;
                position: relative;
                margin-top: 300px;
                padding: 40px 20px;
            }
            
            .cert-title {
                font-size: 48px;
            }
            
            .employee-name {
                font-size: 42px;
            }
        }
    </style>
</head>
<body>
    <!-- Certificate Controls -->
    <div class="certificate-controls">
        <button onclick="window.print()" title="Print Certificate">🖨️ Print</button>
        <button onclick="downloadAsHTML()" title="Download as HTML">📄 Save HTML</button>
        <button onclick="fitToScreen()" title="Fit to Screen">🖥️ Fit Screen</button>
        <button onclick="window.close()" class="close-btn" title="Close">✕</button>
    </div>

    <div class="certificate">
        <div class="left-design">
            <div class="diagonal-stripe"></div>
            
            <!-- Medal with Employee Photo Inside -->
            <div class="medal">
                <div class="medal-outer">
                    <div class="medal-spikes">
                        <div class="spike" style="transform: translate(-50%, -50%) rotate(0deg);"></div>
                        <div class="spike" style="transform: translate(-50%, -50%) rotate(30deg);"></div>
                        <div class="spike" style="transform: translate(-50%, -50%) rotate(60deg);"></div>
                        <div class="spike" style="transform: translate(-50%, -50%) rotate(90deg);"></div>
                        <div class="spike" style="transform: translate(-50%, -50%) rotate(120deg);"></div>
                        <div class="spike" style="transform: translate(-50%, -50%) rotate(150deg);"></div>
                        <div class="spike" style="transform: translate(-50%, -50%) rotate(180deg);"></div>
                        <div class="spike" style="transform: translate(-50%, -50%) rotate(210deg);"></div>
                        <div class="spike" style="transform: translate(-50%, -50%) rotate(240deg);"></div>
                        <div class="spike" style="transform: translate(-50%, -50%) rotate(270deg);"></div>
                        <div class="spike" style="transform: translate(-50%, -50%) rotate(300deg);"></div>
                        <div class="spike" style="transform: translate(-50%, -50%) rotate(330deg);"></div>
                    </div>
                    <div class="medal-inner">
                        <img src="' . $safe_photo_url . '" 
                             alt="' . $safe_employee_name . '" 
                             class="employee-photo"
                             onerror="this.src=\'https://cdn.pixabay.com/photo/2015/10/05/22/37/blank-profile-picture-973460_640.png\'">
                    </div>
                </div>
                <div class="ribbon"></div>
            </div>
            
            <!-- Employee Info Panel Below Medal -->
            <div class="employee-info-panel">
                <div class="info-item">
                    <div class="info-icon">👤</div>
                    <div class="info-text">
                        <div class="info-label">Employee ID</div>
                        <div class="info-value">' . $safe_emp_id . '</div>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-icon">🏢</div>
                    <div class="info-text">
                        <div class="info-label">Department</div>
                        <div class="info-value">' . $safe_dept . '</div>
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-icon">💼</div>
                    <div class="info-text">
                        <div class="info-label">Position</div>
                        <div class="info-value">' . $safe_position . '</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="right-content">
            <div class="cert-header">
                <div class="cert-title">CERTIFICATE</div>
                <div class="header-banner">
                    <div class="cert-subtitle">of Completion</div>
                </div>
            </div>

            <div class="cert-main-content">
                <div class="presented-to">This certifies that</div>

                <div class="employee-name">' . strtoupper($safe_employee_name) . '</div>

                <div class="description">
                    has successfully completed the course
                </div>
                
                <div class="course-name">' . $safe_cert_name . '</div>
                
                <div style="text-align: center; margin: 8px 0;">
                    <div class="status-badge status-' . strtolower($safe_status) . '">
                        ' . $safe_status . '
                    </div>
                </div>
                
                <div class="details-grid">
                    <div class="detail-item">
                        <div class="detail-icon">📜</div>
                        <div class="detail-content">
                            <div class="detail-label">Certificate ID</div>
                            <div class="detail-value">' . $safe_cert_id . '</div>
                        </div>
                    </div>
                    
                    <div class="detail-item">
                        <div class="detail-icon">📅</div>
                        <div class="detail-content">
                            <div class="detail-label">Issue Date</div>
                            <div class="detail-value">' . $issue_date_formatted . '</div>
                        </div>
                    </div>
                    
                    <div class="detail-item">
                        <div class="detail-icon">⏰</div>
                        <div class="detail-content">
                            <div class="detail-label">Expiry Date</div>
                            <div class="detail-value">' . $expiry_date_formatted . '</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="signatures">
                <div class="signature-block">
                    <div class="signature-line"></div>
                    <div class="signature-name">_______________</div>
                    <div class="signature-title">Authorized Signatory</div>
                </div>

                <div class="signature-block">
                    <div class="signature-line"></div>
                    <div class="signature-name">_______________</div>
                    <div class="signature-title">Authorized Signatory</div>
                </div>
            </div>

            <div class="cert-footer">
                <p>This certificate was generated on ' . $current_date . '</p>
                <p>Human Resource Management System - Training & Development Module</p>
                <p>Certificate verification: Certificate ID ' . $safe_cert_id . '</p>
            </div>
        </div>
    </div>

    <script>
        let isScaled = false;
        
        function downloadAsHTML() {
            const form = document.createElement("form");
            form.method = "POST";
            form.action = window.location.href;
            
            const certIdInput = document.createElement("input");
            certIdInput.type = "hidden";
            certIdInput.name = "cert_id";
            certIdInput.value = "' . $safe_cert_id . '";
            
            const downloadTypeInput = document.createElement("input");
            downloadTypeInput.type = "hidden";
            downloadTypeInput.name = "download_type";
            downloadTypeInput.value = "html";
            
            form.appendChild(certIdInput);
            form.appendChild(downloadTypeInput);
            document.body.appendChild(form);
            form.submit();
            document.body.removeChild(form);
        }
        
        function fitToScreen() {
            const certificate = document.querySelector(".certificate");
            const body = document.body;
            const controls = document.querySelector(".certificate-controls");
            
            if (!isScaled) {
                // Calculate scale to fit screen
                const windowWidth = window.innerWidth - 40; // 20px padding each side
                const windowHeight = window.innerHeight - 40;
                const certWidth = 1100; // max-width of certificate
                const certHeight = 850; // calculated height
                
                const scaleX = windowWidth / certWidth;
                const scaleY = windowHeight / certHeight;
                const scale = Math.min(scaleX, scaleY, 1); // never scale up, only down
                
                certificate.style.transform = `scale(${scale})`;
                certificate.style.transformOrigin = "center center";
                body.style.padding = "20px";
                
                controls.querySelector("button[onclick*=\'fitToScreen\']").innerHTML = "🔍 Reset View";
                isScaled = true;
            } else {
                // Reset to original
                certificate.style.transform = "none";
                body.style.padding = "20px";
                
                controls.querySelector("button[onclick*=\'fitToScreen\']").innerHTML = "🖥️ Fit Screen";
                isScaled = false;
            }
        }
        
        // Auto-fit on load if screen is small
        window.addEventListener("load", function() {
            if (window.innerWidth < 1200) {
                fitToScreen();
            }
        });
    </script>
</body>
</html>';
}
?>