<?php
// Start session for flash messages
session_start();

// Database configuration
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "demo";

// Create connection (MySQLi)
$conn = new mysqli($servername, $username, $password, $dbname);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Ensure rao_offers has commonly used columns (avoid INSERT failures)
$col = $conn->query("SHOW COLUMNS FROM `rao_offers` LIKE 'additional_notes'");
if ($col && $col->num_rows === 0) {
    $alterSql = "ALTER TABLE `rao_offers` ADD COLUMN `additional_notes` TEXT NULL AFTER `benefits`";
    if (!$conn->query($alterSql)) {
        error_log("Failed to add additional_notes column to rao_offers: " . $conn->error);
    } else {
        error_log("Added missing column additional_notes to rao_offers.");
    }
}

/**
 * Create or get applicant account and send offer to their dedicated account
 */
function createWebOfferAccess($offer_id, $offer_row, $conn)
{
    // Ensure we have an access_token for the offer
    $access_token = $offer_row['access_token'] ?? null;

    if (empty($access_token)) {
        $access_token = bin2hex(random_bytes(32));
        $upd = $conn->prepare("UPDATE rao_offers SET access_token = ? WHERE id = ?");
        if (!$upd) {
            error_log("prepare failed (UPDATE access_token): " . $conn->error);
        } else {
            $upd->bind_param("si", $access_token, $offer_id);
            $upd->execute();
            $upd->close();
        }
    }

    // Get applicant email from the offer
    $applicant_email = $offer_row['candidate_email'] ?? $offer_row['email'] ?? '';

    if (!empty($applicant_email)) {
        // Check if applicant account exists
        $account_sql = "SELECT user_id FROM rao_accounts WHERE email = ?";
        $stmt = $conn->prepare($account_sql);
        $stmt->bind_param("s", $applicant_email);
        $stmt->execute();
        $result = $stmt->get_result();
        $account = $result->fetch_assoc();
        $stmt->close();

        $user_id = null;

        // If account doesn't exist, create one
        if (!$account) {
            $applicant_name = $offer_row['candidate_name'] ?? $offer_row['full_name'] ?? 'Applicant';

            // Generate username from email
            $username = explode('@', $applicant_email)[0];
            // Ensure username is unique
            $base_username = $username;
            $counter = 1;
            while (true) {
                $check_sql = "SELECT user_id FROM rao_accounts WHERE username = ?";
                $check_stmt = $conn->prepare($check_sql);
                $check_stmt->bind_param("s", $username);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                $check_stmt->close();

                if ($check_result->num_rows === 0) {
                    break;
                }
                $username = $base_username . $counter;
                $counter++;
            }

            // Generate temporary password
            $temp_password = bin2hex(random_bytes(8));
            $hashed_password = password_hash($temp_password, PASSWORD_DEFAULT);

            // Create account
            $insert_sql = "INSERT INTO rao_accounts (username, password, email, full_name, role, status) VALUES (?, ?, ?, ?, 'Employee', 'Active')";
            $stmt = $conn->prepare($insert_sql);
            $stmt->bind_param("ssss", $username, $hashed_password, $applicant_email, $applicant_name);

            if ($stmt->execute()) {
                $user_id = $stmt->insert_id;

                // Store temp credentials in session for display
                $_SESSION['temp_credentials'][$user_id] = [
                    'username' => $username,
                    'temp_password' => $temp_password,
                    'email' => $applicant_email
                ];
            }
            $stmt->close();
        } else {
            $user_id = $account['user_id'];
        }

        // Link offer to user account if we have a user_id
        if ($user_id) {
            try {
                // First check if user_id column exists in rao_offers
                $check_column = $conn->query("SHOW COLUMNS FROM rao_offers LIKE 'user_id'");
                if ($check_column->num_rows == 0) {
                    // Add the column if it doesn't exist
                    $conn->query("ALTER TABLE rao_offers ADD COLUMN user_id INT NULL AFTER application_id");
                }

                $link_sql = "UPDATE rao_offers SET user_id = ? WHERE id = ?";
                $stmt = $conn->prepare($link_sql);
                $stmt->bind_param("ii", $user_id, $offer_id);
                $stmt->execute();
                $stmt->close();
            } catch (Exception $e) {
                // Log error but don't break the process
                error_log("Error linking offer to user: " . $e->getMessage());
            }
        }
    }

    // Construct direct applicant URL
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $url = "http://{$host}/HR/applicant_offers.php";

    // Optional: attempt to write an access/log entry if a table exists
    try {
        $stmt = $conn->prepare("INSERT INTO rao_offer_access (offer_id, access_token, created_at) VALUES (?, ?, NOW())");
        if ($stmt) {
            $stmt->bind_param("is", $offer_id, $access_token);
            $stmt->execute();
            $stmt->close();
        }
    } catch (Exception $e) {
        // ignore - optional table may not exist
    }

    return $url;
}

// Fetch applicants for dropdown
$applicants_sql = "SELECT id, full_name, email, position 
                   FROM rao_applications 
                   WHERE application_status = 'Accepted' 
                   ORDER BY full_name";
$applicants_result = $conn->query($applicants_sql);

$applicants = [];
if ($applicants_result && $applicants_result->num_rows > 0) {
    while ($row = $applicants_result->fetch_assoc()) {
        $applicants[] = $row;
    }
}

// Fetch offers with user account info if available
$offers = [];
// Check if user_id column exists in rao_offers
$check_user_id = $conn->query("SHOW COLUMNS FROM rao_offers LIKE 'user_id'");
$has_user_id = $check_user_id->num_rows > 0;

if ($has_user_id) {
    $sql = "SELECT ro.*, ra.full_name, ra.email, ra.position, rac.username, rac.user_id 
            FROM rao_offers ro 
            LEFT JOIN rao_applications ra ON ro.application_id = ra.id 
            LEFT JOIN rao_accounts rac ON ro.user_id = rac.user_id 
            ORDER BY ro.created_at DESC";
} else {
    $sql = "SELECT ro.*, ra.full_name, ra.email, ra.position 
            FROM rao_offers ro 
            LEFT JOIN rao_applications ra ON ro.application_id = ra.id 
            ORDER BY ro.created_at DESC";
}

$result = $conn->query($sql);

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $offers[] = $row;
    }
}

// Calculate statistics
$total_offers = count($offers);
$sent_offers = 0;
$accepted_offers = 0;
$rejected_offers = 0;

foreach ($offers as $offer) {
    if ($offer['status'] === 'sent') $sent_offers++;
    if ($offer['status'] === 'accepted') $accepted_offers++;
    if ($offer['status'] === 'rejected' || $offer['status'] === 'rescinded') $rejected_offers++;
}

// Handle form submission and AJAX actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // If this is an AJAX action, handle it first and exit
    if (!empty($_POST['action'])) {
        $action = $_POST['action'];

        if ($action === 'send_offer') {
            $offer_id = intval($_POST['offer_id']);

            // Get offer details
            $offer_sql = "SELECT ro.*, ra.email, ra.full_name FROM rao_offers ro 
                          LEFT JOIN rao_applications ra ON ro.application_id = ra.id 
                          WHERE ro.id = ?";
            $stmt = $conn->prepare($offer_sql);
            if (!$stmt) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Database prepare failed: ' . $conn->error]);
                exit();
            }
            $stmt->bind_param("i", $offer_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $offer = $result->fetch_assoc();
            $stmt->close();

            if ($offer) {
                // Generate token if not exists
                if (empty($offer['access_token'])) {
                    $token = bin2hex(random_bytes(32));
                    $token_sql = "UPDATE rao_offers SET access_token = ? WHERE id = ?";
                    $stmt = $conn->prepare($token_sql);
                    if (!$stmt) {
                        header('Content-Type: application/json');
                        echo json_encode(['success' => false, 'message' => 'Database prepare failed: ' . $conn->error]);
                        exit();
                    }
                    $stmt->bind_param("si", $token, $offer_id);
                    $stmt->execute();
                    $stmt->close();
                } else {
                    $token = $offer['access_token'];
                }

                // Update offer status and sent_date
                $update_sql = "UPDATE rao_offers SET status = 'sent', sent_date = NOW() WHERE id = ?";
                $stmt = $conn->prepare($update_sql);
                $stmt->bind_param("i", $offer_id);
                $ok = $stmt->execute();
                $stmt->close();

                if ($ok) {
                    // Create web access and user account
                    $url = createWebOfferAccess($offer_id, $offer, $conn);

                    // Check if we have temporary credentials to display
                    $message = 'Offer sent successfully! Applicant can now view it in their portal.';
                    if (isset($_SESSION['temp_credentials'])) {
                        $temp_creds = end($_SESSION['temp_credentials']); // Get the last created credentials
                        $message .= "<br><strong>Login credentials for applicant:</strong><br>";
                        $message .= "Username: <code>{$temp_creds['username']}</code><br>";
                        $message .= "Temporary Password: <code>{$temp_creds['temp_password']}</code><br>";
                        $message .= "Portal URL: <code>{$url}</code>";
                    }

                    echo json_encode(['success' => true, 'message' => $message, 'url' => $url]);
                } else {
                    echo json_encode(['success' => false, 'message' => 'Failed to update offer status.']);
                }
            } else {
                echo json_encode(['success' => false, 'message' => 'Offer not found.']);
            }

            exit();
        }

        if ($action === 'update_offer_status') {
            $offer_id = intval($_POST['offer_id']);
            $new_status = $_POST['status'];

            $sql = "UPDATE rao_offers SET status = ?, updated_at = NOW()";
            if ($new_status === 'rescinded') {
                $sql .= ", response_date = NOW()";
            }
            $sql .= " WHERE id = ?";

            $stmt = $conn->prepare($sql);
            $stmt->bind_param("si", $new_status, $offer_id);
            if ($stmt->execute()) {
                echo json_encode(['success' => true, 'message' => 'Offer status updated successfully!']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Failed to update offer status.']);
            }
            $stmt->close();
            exit();
        }

        // unknown action
        echo json_encode(['success' => false, 'message' => 'Unknown action']);
        exit();
    }

    // Normal form submission to create offer (not AJAX action)
    $status = $_POST['status'] ?? 'draft';
    $application_id = intval($_POST['application_id']);

    // Get applicant details
    $applicant_sql = "SELECT full_name, email, position FROM rao_applications WHERE id = ?";
    $stmt = $conn->prepare($applicant_sql);
    $stmt->bind_param("i", $application_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $applicant = $result->fetch_assoc();
    $stmt->close();

    if ($applicant) {
        // Initialize fields submitted by the form (provide safe defaults)
        $salary = isset($_POST['salary']) ? floatval($_POST['salary']) : 0;
        $signing_bonus = isset($_POST['signing_bonus']) ? floatval($_POST['signing_bonus']) : 0;
        $annual_bonus = isset($_POST['annual_bonus']) ? floatval($_POST['annual_bonus']) : 0;
        $start_date = !empty($_POST['start_date']) ? $_POST['start_date'] : null;
        $sent_date = null; // will be set when sending
        $token = ''; // empty by default; send action will create token

        // Handle benefits selection
        $benefits = $_POST['benefits'] ?? '';
        if ($benefits === 'custom' && isset($_POST['custom_benefits']) && is_array($_POST['custom_benefits'])) {
            $benefits = implode(', ', $_POST['custom_benefits']);
        }

        $additional_notes = $_POST['additional_notes'] ?? '';

        $sql = "INSERT INTO rao_offers (candidate_name, candidate_email, application_id, position, salary, signing_bonus, annual_bonus, benefits, additional_notes, status, sent_date, start_date, access_token)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            die("Prepare failed for INSERT rao_offers: " . $conn->error);
        }

        // bind types:
        $stmt->bind_param(
            "ssissddssssss",
            $applicant['full_name'],
            $applicant['email'],
            $application_id,
            $applicant['position'],
            $salary,
            $signing_bonus,
            $annual_bonus,
            $benefits,
            $additional_notes,
            $status,
            $sent_date,
            $start_date,
            $token
        );

        if ($stmt->execute()) {
            $offer_id = $stmt->insert_id;

            // If status is 'sent', create web access and user account for applicant
            if ($status === 'sent') {
                createWebOfferAccess($offer_id, $applicant, $conn);
            }

            $_SESSION['success_message'] = "Offer created successfully!";
            header("Location: " . $_SERVER['PHP_SELF']);
            exit();
        } else {
            die("ERROR: Could not insert data. " . $stmt->error);
        }
    } else {
        die("ERROR: Applicant not found.");
    }
}
?>
<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Offer Management - Talent Acquisition System</title>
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
            flex-wrap: wrap;
            gap: 15px;
        }

        .table-title {
            font-size: 1.2rem;
            color: var(--text-primary);
        }

        .filter-group {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .filter-btn {
            background: var(--bg-secondary);
            color: var(--text-secondary);
            border: 1px solid var(--border);
            padding: 8px 16px;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.3s ease;
            font-size: 0.9rem;
            font-weight: 500;
        }

        .filter-btn:hover {
            background: var(--bg-tertiary);
            color: var(--text-primary);
        }

        .filter-btn.active {
            background: var(--accent);
            color: var(--text-primary);
            border-color: var(--accent);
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

        .badge-draft {
            background: rgba(139, 139, 167, 0.2);
            color: var(--text-muted);
        }

        .badge-sent {
            background: rgba(0, 217, 255, 0.2);
            color: var(--accent);
        }

        .badge-accepted {
            background: rgba(0, 255, 136, 0.2);
            color: var(--success);
        }

        .badge-rejected,
        .badge-rescinded {
            background: rgba(255, 71, 87, 0.2);
            color: var(--danger);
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
            padding: 6px 12px;
            width: auto;
            font-size: 0.85rem;
        }

        .btn-view:hover {
            background: rgba(108, 92, 231, 0.2);
            color: #6c5ce7;
        }

        .btn-send:hover {
            background: rgba(0, 217, 255, 0.2);
            color: var(--accent);
        }

        .btn-track:hover {
            background: rgba(0, 255, 136, 0.2);
            color: var(--success);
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
            width: 900px;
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

        textarea.form-control {
            resize: vertical;
            min-height: 100px;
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

        .form-section {
            background: var(--bg-secondary);
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .form-section h6 {
            color: var(--text-primary);
            margin-bottom: 15px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .form-row {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px;
        }

        .form-footer {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            margin-top: 25px;
            padding-top: 20px;
            border-top: 1px solid var(--border);
        }

        .profile-img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
        }

        .candidate-info {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .candidate-details {
            display: flex;
            flex-direction: column;
        }

        .candidate-name {
            font-weight: 500;
            color: var(--text-primary);
        }

        .candidate-email {
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        .hidden {
            display: none;
        }

        .details-container {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 30px;
            box-shadow: 0 4px 12px var(--shadow);
            margin-bottom: 30px;
        }

        .details-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 15px;
            border-bottom: 1px solid var(--border);
        }

        .details-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
        }

        .detail-section h5 {
            color: var(--text-primary);
            margin-bottom: 20px;
            font-size: 1.1rem;
        }

        .timeline {
            position: relative;
            padding-left: 30px;
        }

        .timeline::before {
            content: '';
            position: absolute;
            left: 8px;
            top: 0;
            bottom: 0;
            width: 2px;
            background: var(--border);
        }

        .timeline-item {
            position: relative;
            margin-bottom: 25px;
        }

        .timeline-item::before {
            content: '';
            position: absolute;
            left: -26px;
            top: 5px;
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: var(--accent);
            border: 3px solid var(--bg-card);
        }

        .timeline-item h6 {
            color: var(--text-primary);
            margin-bottom: 5px;
            font-size: 0.95rem;
        }

        .timeline-item p {
            color: var(--text-muted);
            font-size: 0.85rem;
        }

        .info-table {
            width: 100%;
        }

        .info-table tr {
            border-bottom: 1px solid var(--border);
        }

        .info-table tr:last-child {
            border-bottom: none;
        }

        .info-table th {
            padding: 12px 0;
            color: var(--text-secondary);
            font-weight: 500;
            text-align: left;
            width: 40%;
        }

        .info-table td {
            padding: 12px 0;
            color: var(--text-primary);
        }

        .action-grid {
            display: grid;
            gap: 10px;
            margin-top: 20px;
        }

        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            padding: 15px 25px;
            border-radius: 8px;
            color: white;
            z-index: 3000;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
            transform: translateX(400px);
            transition: transform 0.3s ease;
        }

        .notification.show {
            transform: translateX(0);
        }

        .notification.success {
            background: var(--success);
        }

        .notification.error {
            background: var(--danger);
        }

        .notification.warning {
            background: var(--warning);
        }

        .web-access-info {
            background: rgba(0, 217, 255, 0.1);
            border: 1px solid var(--accent);
            border-radius: 8px;
            padding: 15px;
            margin: 15px 0;
        }

        .account-created-info {
            background: rgba(0, 255, 136, 0.1);
            border: 1px solid var(--success);
            border-radius: 8px;
            padding: 15px;
            margin: 15px 0;
        }

        .web-access-info h6,
        .account-created-info h6 {
            color: var(--accent);
            margin-bottom: 10px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .account-created-info h6 {
            color: var(--success);
        }

        .access-link {
            background: var(--bg-secondary);
            padding: 10px;
            border-radius: 5px;
            font-family: monospace;
            word-break: break-all;
            margin: 10px 0;
            border: 1px solid var(--border);
        }

        .credentials {
            background: var(--bg-secondary);
            padding: 12px;
            border-radius: 6px;
            margin: 10px 0;
            border: 1px solid var(--border);
        }

        .credential-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 5px 0;
        }

        .credential-value {
            font-family: monospace;
            background: var(--bg-primary);
            padding: 4px 8px;
            border-radius: 4px;
            font-weight: bold;
        }

        .form-check {
            margin-bottom: 10px;
            padding: 5px;
            border-radius: 5px;
            transition: background-color 0.2s;
        }

        .form-check:hover {
            background-color: rgba(0, 217, 255, 0.1);
        }

        .form-check-input {
            background-color: var(--bg-tertiary);
            border: 1px solid var(--border);
        }

        .form-check-input:checked {
            background-color: var(--accent);
            border-color: var(--accent);
        }

        .form-check-input:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 0.2rem rgba(0, 217, 255, 0.25);
        }

        .form-check-label {
            color: var(--text-primary);
            margin-left: 5px;
        }

        .benefits-checkbox-group {
            max-height: 200px;
            overflow-y: auto;
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 15px;
            background: var(--bg-tertiary);
        }

        @media (max-width: 1200px) {
            .details-grid {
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

            .table-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .form-row {
                grid-template-columns: 1fr;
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
    <div class="main-content">
        <div class="header">
            <div class="header-left">
                <a href="dashboard.php" class="back-button">
                    <i class="fas fa-arrow-left"></i> Back to Home
                </a>
                <h1 class="page-title">Offer Management</h1>
            </div>
            <button class="btn-primary" onclick="openCreateModal()">
                <i class="fas fa-plus"></i> Create New Offer
            </button>
        </div>

        <?php if (isset($_SESSION['success_message'])): ?>
            <div class="notification success show">
                <i class="fas fa-check-circle"></i>
                <?php echo $_SESSION['success_message'];
                unset($_SESSION['success_message']); ?>
            </div>
        <?php endif; ?>

        <div class="dashboard-cards">
            <div class="card">
                <div class="card-header-stats">
                    <div class="card-title">Total Offers</div>
                    <div class="card-icon icon-primary">
                        <i class="fas fa-file-contract"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $total_offers; ?></div>
            </div>
            <div class="card">
                <div class="card-header-stats">
                    <div class="card-title">Sent Offers</div>
                    <div class="card-icon icon-warning">
                        <i class="fas fa-paper-plane"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $sent_offers; ?></div>
            </div>
            <div class="card">
                <div class="card-header-stats">
                    <div class="card-title">Accepted</div>
                    <div class="card-icon icon-success">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $accepted_offers; ?></div>
            </div>
            <div class="card">
                <div class="card-header-stats">
                    <div class="card-title">Rejected/Rescinded</div>
                    <div class="card-icon icon-danger">
                        <i class="fas fa-times-circle"></i>
                    </div>
                </div>
                <div class="card-value"><?php echo $rejected_offers; ?></div>
            </div>
        </div>

        <div class="table-container">
            <div class="table-header">
                <h3 class="table-title">Offer Management</h3>
                <div class="filter-group">
                    <button class="filter-btn active" data-status="all">All</button>
                    <button class="filter-btn" data-status="draft">Draft</button>
                    <button class="filter-btn" data-status="sent">Sent</button>
                    <button class="filter-btn" data-status="accepted">Accepted</button>
                    <button class="filter-btn" data-status="rejected">Rejected</button>
                </div>
            </div>
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Candidate</th>
                            <th>Position</th>
                            <th>Salary</th>
                            <th>Status</th>
                            <th>Sent Date</th>
                            <th>Response Date</th>
                            <th>Account</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody id="offers-table-body">
                        <?php foreach ($offers as $offer): ?>
                            <?php
                            $statusClass = 'badge-draft';
                            if ($offer['status'] === 'sent') $statusClass = 'badge-sent';
                            else if ($offer['status'] === 'accepted') $statusClass = 'badge-accepted';
                            else if ($offer['status'] === 'rejected' || $offer['status'] === 'rescinded') $statusClass = 'badge-rejected';

                            $sentDate = $offer['sent_date'] ? date('M j, Y', strtotime($offer['sent_date'])) : '-';
                            $responseDate = $offer['response_date'] ? date('M j, Y', strtotime($offer['response_date'])) : '-';

                            // Format salary display
                            $salaryDisplay = formatSalaryDisplay($offer['salary']);

                            $accountStatus = '-';
                            if (isset($offer['user_id']) && $offer['user_id']) {
                                $accountStatus = '<span style="color: var(--success);"><i class="fas fa-check-circle"></i> Created</span>';
                            } elseif ($offer['status'] === 'sent') {
                                $accountStatus = '<span style="color: var(--accent);"><i class="fas fa-user-plus"></i> Ready</span>';
                            }
                            ?>
                            <tr data-status="<?php echo $offer['status']; ?>">
                                <td><?php echo $offer['id']; ?></td>
                                <td>
                                    <div class="candidate-info">
                                        <img src="https://via.placeholder.com/40" class="profile-img" alt="Profile">
                                        <div class="candidate-details">
                                            <span class="candidate-name"><?php echo htmlspecialchars($offer['full_name']); ?></span>
                                            <span class="candidate-email"><?php echo htmlspecialchars($offer['email']); ?></span>
                                        </div>
                                    </div>
                                </td>
                                <td><?php echo htmlspecialchars($offer['position']); ?></td>
                                <td><?php echo $salaryDisplay; ?></td>
                                <td><span class="badge <?php echo $statusClass; ?>"><?php echo ucfirst($offer['status']); ?></span></td>
                                <td><?php echo $sentDate; ?></td>
                                <td><?php echo $responseDate; ?></td>
                                <td><?php echo $accountStatus; ?></td>
                                <td>
                                    <div class="actions">
                                        <button class="btn-icon btn-view" onclick="viewOffer(<?php echo htmlspecialchars(json_encode($offer)); ?>)">
                                            View
                                        </button>
                                        <?php if ($offer['status'] === 'draft'): ?>
                                            <button class="btn-icon btn-send" onclick="sendOffer(<?php echo $offer['id']; ?>)">
                                                Send
                                            </button>
                                        <?php else: ?>
                                            <button class="btn-icon btn-track" onclick="viewOffer(<?php echo htmlspecialchars(json_encode($offer)); ?>)">
                                                Track
                                            </button>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="details-container hidden" id="offer-details-section">
            <div class="details-header">
                <h3 id="offer-details-title">Offer Details</h3>
                <button class="btn-secondary" onclick="closeDetails()">
                    <i class="fas fa-times"></i> Close
                </button>
            </div>
            <div id="offer-details-content"></div>
        </div>
    </div>

    <!-- Create Offer Modal -->
    <div class="form-modal" id="createOfferModal">
        <div class="form-container">
            <div class="form-header">
                <h5 class="form-title">Create New Offer</h5>
                <button class="close-btn" onclick="closeCreateModal()">&times;</button>
            </div>
            <form method="POST" action="">
                <div class="form-section">
                    <h6><i class="fas fa-user-tie"></i> Candidate Information</h6>
                    <div class="form-group">
                        <label for="application_id">Select Applicant *</label>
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
                </div>

                <div class="form-section">
                    <h6><i class="fas fa-file-invoice-dollar"></i> Compensation Details</h6>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="salary">Base Salary Range (PHP) *</label>
                            <select class="form-control" id="salary" name="salary" required>
                                <option value="">Select Monthly Salary Range</option>
                                <option value="below-10000">Below ₱10,000</option>
                                <option value="10000-15000">₱10,000 – ₱15,000</option>
                                <option value="15000-20000">₱15,001 – ₱20,000</option>
                                <option value="20000-25000">₱20,001 – ₱25,000</option>
                                <option value="25000-30000">₱25,001 – ₱30,000</option>
                                <option value="30000-40000">₱30,001 – ₱40,000</option>
                                <option value="40000-50000">₱40,001 – ₱50,000</option>
                                <option value="50000-75000">₱50,001 – ₱75,000</option>
                                <option value="75000-100000">₱75,001 – ₱100,000</option>
                                <option value="100000-150000">₱100,001 – ₱150,000</option>
                                <option value="150000-200000">₱150,001 – ₱200,000</option>
                                <option value="200000-300000">₱200,001 – ₱300,000</option>
                                <option value="300000-above">Above ₱300,000</option>
                            </select>

                        </div>
                        <div class="form-group">
                            <label for="signing_bonus">Signing Bonus (PHP)</label>
                            <select class="form-control" id="signing_bonus" name="signing_bonus">
                                <option value="0">No Signing Bonus</option>
                                <option value="25000">PHP 25,000</option>
                                <option value="50000">PHP 50,000</option>
                                <option value="75000">PHP 75,000</option>
                                <option value="100000">PHP 100,000</option>
                                <option value="150000">PHP 150,000</option>
                                <option value="200000">PHP 200,000</option>
                                <option value="250000">PHP 250,000</option>
                                <option value="500000">PHP 500,000</option>
                                <option value="1000000">PHP 1,000,000</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-group">
                            <label for="annual_bonus">Annual Bonus Potential (%)</label>
                            <select class="form-control" id="annual_bonus" name="annual_bonus">
                                <option value="0">No Annual Bonus</option>
                                <option value="5">5% of Base Salary</option>
                                <option value="10">10% of Base Salary</option>
                                <option value="15">15% of Base Salary</option>
                                <option value="20">20% of Base Salary</option>
                                <option value="25">25% of Base Salary</option>
                                <option value="30">30% of Base Salary</option>
                                <option value="40">40% of Base Salary</option>
                                <option value="50">50% of Base Salary</option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="start_date">Proposed Start Date</label>
                            <input type="date" class="form-control" id="start_date" name="start_date">
                        </div>
                    </div>
                </div>

                <div class="form-section">
                    <h6><i class="fas fa-sticky-note"></i> Benefits & Perks</h6>
                    <div class="form-group">
                        <label for="benefits">Select Benefits Package *</label>
                        <select class="form-control" id="benefits" name="benefits" required>
                            <option value="">Select Benefits Package</option>
                            <option value="Standard Benefits Package">Standard Benefits Package</option>
                            <option value="Comprehensive Benefits Package">Comprehensive Benefits Package</option>
                            <option value="Executive Benefits Package">Executive Benefits Package</option>
                            <option value="Academic Benefits Package">Academic Benefits Package</option>
                            <option value="custom">Custom Benefits Package</option>
                        </select>
                    </div>

                    <div id="customBenefitsContainer" style="display: none;">
                        <div class="form-group">
                            <label>Select Custom Benefits</label>
                            <div class="benefits-checkbox-group">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Health Insurance" id="benefitHealth">
                                    <label class="form-check-label" for="benefitHealth">Health Insurance</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Dental Insurance" id="benefitDental">
                                    <label class="form-check-label" for="benefitDental">Dental Insurance</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Vision Insurance" id="benefitVision">
                                    <label class="form-check-label" for="benefitVision">Vision Insurance</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Life Insurance" id="benefitLife">
                                    <label class="form-check-label" for="benefitLife">Life Insurance</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Retirement Plan (GSIS)" id="benefitRetirement">
                                    <label class="form-check-label" for="benefitRetirement">Retirement Plan (GSIS)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Paid Time Off (PTO)" id="benefitPTO">
                                    <label class="form-check-label" for="benefitPTO">Paid Time Off (PTO)</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Sick Leave" id="benefitSick">
                                    <label class="form-check-label" for="benefitSick">Sick Leave</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Vacation Leave" id="benefitVacation">
                                    <label class="form-check-label" for="benefitVacation">Vacation Leave</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Maternity/Paternity Leave" id="benefitMaternity">
                                    <label class="form-check-label" for="benefitMaternity">Maternity/Paternity Leave</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Professional Development" id="benefitDevelopment">
                                    <label class="form-check-label" for="benefitDevelopment">Professional Development</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Tuition Reimbursement" id="benefitTuition">
                                    <label class="form-check-label" for="benefitTuition">Tuition Reimbursement</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Flexible Work Hours" id="benefitFlexible">
                                    <label class="form-check-label" for="benefitFlexible">Flexible Work Hours</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Remote Work Options" id="benefitRemote">
                                    <label class="form-check-label" for="benefitRemote">Remote Work Options</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Performance Bonuses" id="benefitBonuses">
                                    <label class="form-check-label" for="benefitBonuses">Performance Bonuses</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Year-end Bonus" id="benefitYearEnd">
                                    <label class="form-check-label" for="benefitYearEnd">Year-end Bonus</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Transportation Allowance" id="benefitTransport">
                                    <label class="form-check-label" for="benefitTransport">Transportation Allowance</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Meal Allowance" id="benefitMeal">
                                    <label class="form-check-label" for="benefitMeal">Meal Allowance</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Clothing Allowance" id="benefitClothing">
                                    <label class="form-check-label" for="benefitClothing">Clothing Allowance</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Rice Subsidy" id="benefitRice">
                                    <label class="form-check-label" for="benefitRice">Rice Subsidy</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Phone Allowance" id="benefitPhone">
                                    <label class="form-check-label" for="benefitPhone">Phone/Internet Allowance</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Wellness Program" id="benefitWellness">
                                    <label class="form-check-label" for="benefitWellness">Wellness Program</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="custom_benefits[]" value="Gym Membership" id="benefitGym">
                                    <label class="form-check-label" for="benefitGym">Gym Membership</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="additional_notes">Offer Note</label>
                        <select class="form-control" id="additional_notes" name="additional_notes" onchange="toggleCustomNote()" required>
                            <option value="">Select a Note</option>
                            <option value="We are pleased to offer you this position at our company.">
                                We are pleased to offer you this position at our company.
                            </option>
                            <option value="Congratulations! We are excited to have you join our team.">
                                Congratulations! We are excited to have you join our team.
                            </option>
                            <option value="We appreciate your interest and are happy to extend an employment offer.">
                                We appreciate your interest and are happy to extend an employment offer.
                            </option>
                            <option value="custom">Custom Note...</option>
                        </select>

                        <!-- Hidden custom note text area -->
                        <textarea
                            class="form-control mt-2"
                            id="custom_note"
                            name="custom_note"
                            placeholder="Write your custom note here..."
                            style="display: none;"></textarea>
                    </div>

                </div>

                <div class="form-footer">
                    <button type="button" class="btn-secondary" onclick="closeCreateModal()">Cancel</button>
                    <button type="submit" class="btn-secondary" name="status" value="draft">Save as Draft</button>
                    <button type="submit" class="btn-primary" name="status" value="sent">Create & Send Offer</button>
                </div>
            </form>
        </div>
    </div>

    <div id="notification" class="notification"></div>

    <script>
        const offers = <?php echo json_encode($offers); ?>;
        let currentFilter = "all";

        function openCreateModal() {
            document.getElementById('createOfferModal').classList.add('active');
        }

        function closeCreateModal() {
            document.getElementById('createOfferModal').classList.remove('active');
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

        // Benefits selection handler
        const benefitsSelect = document.getElementById('benefits');
        const customBenefitsContainer = document.getElementById('customBenefitsContainer');

        benefitsSelect.addEventListener('change', function() {
            if (this.value === 'custom') {
                customBenefitsContainer.style.display = 'block';
            } else {
                customBenefitsContainer.style.display = 'none';
            }
        });

        document.querySelectorAll('.filter-btn').forEach(button => {
            button.addEventListener('click', function() {
                document.querySelectorAll('.filter-btn').forEach(btn => btn.classList.remove('active'));
                this.classList.add('active');
                currentFilter = this.getAttribute('data-status');
                filterTable();
            });
        });

        function filterTable() {
            const rows = document.querySelectorAll('#offers-table-body tr');
            rows.forEach(row => {
                const status = row.getAttribute('data-status');
                if (currentFilter === 'all' || status === currentFilter) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        }

        function showNotification(message, type = 'success') {
            const notification = document.getElementById('notification');
            notification.innerHTML = message;
            notification.className = `notification ${type} show`;

            setTimeout(() => {
                notification.classList.remove('show');
            }, 8000);
        }

        function sendOffer(offerId) {
            if (confirm('Are you sure you want to send this offer? The applicant will be able to view it in their portal.')) {
                fetch('<?php echo $_SERVER['PHP_SELF']; ?>', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                        },
                        body: 'action=send_offer&offer_id=' + offerId
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            showNotification(data.message, 'success');
                            setTimeout(() => {
                                location.reload();
                            }, 3000);
                        } else {
                            showNotification(data.message, 'error');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        showNotification('An error occurred while sending the offer.', 'error');
                    });
            }
        }

        function viewOffer(offer) {
            const sentDate = offer.sent_date ? formatDate(offer.sent_date) : '-';
            const responseDate = offer.response_date ? formatDate(offer.response_date) : '-';
            const createdDate = formatDate(offer.created_at);
            const startDate = offer.start_date ? formatDate(offer.start_date) : '-';

            let expectedResponseDate = '-';
            if (offer.sent_date) {
                const sent = new Date(offer.sent_date);
                sent.setDate(sent.getDate() + 7);
                expectedResponseDate = formatDate(sent.toISOString().split('T')[0]);
            }

            let statusClass = 'badge-draft';
            if (offer.status === 'sent') statusClass = 'badge-sent';
            else if (offer.status === 'accepted') statusClass = 'badge-accepted';
            else if (offer.status === 'rejected' || offer.status === 'rescinded') statusClass = 'badge-rejected';

            // Format salary display
            let salaryDisplay = formatSalaryDisplay(offer.salary);

            // Format signing bonus display
            let signingBonusDisplay = 'None';
            const signingBonus = parseFloat(offer.signing_bonus);
            if (signingBonus > 0) {
                signingBonusDisplay = `PHP ${signingBonus.toLocaleString()}`;
            }

            // Format annual bonus display
            let annualBonusDisplay = 'None';
            const annualBonus = parseFloat(offer.annual_bonus);
            if (annualBonus > 0) {
                annualBonusDisplay = `${annualBonus}% of base salary`;
            }

            // Format benefits display
            let benefitsDisplay = offer.benefits || 'Standard benefits package';
            let benefitsDescription = '';

            // Add descriptions for predefined packages
            if (benefitsDisplay === 'Standard Benefits Package') {
                benefitsDescription = ' (Health Insurance, Retirement Plan, Paid Time Off)';
            } else if (benefitsDisplay === 'Comprehensive Benefits Package') {
                benefitsDescription = ' (Health, Dental, Vision Insurance, Retirement Plan, PTO, Professional Development)';
            } else if (benefitsDisplay === 'Executive Benefits Package') {
                benefitsDescription = ' (Comprehensive Insurance, Performance Bonuses, Car Allowance, Club Membership)';
            } else if (benefitsDisplay === 'Academic Benefits Package') {
                benefitsDescription = ' (Health Insurance, Research Grants, Conference Allowance, Sabbatical Leave)';
            }

            let actionsHTML = '';
            if (offer.status === 'draft') {
                actionsHTML = `
                    <button class="btn-primary" onclick="sendOffer(${offer.id})">
                        <i class="fas fa-paper-plane"></i> Send to Applicant Portal
                    </button>
                    <button class="btn-secondary" onclick="editOffer(${offer.id})">
                        <i class="fas fa-edit"></i> Edit Offer
                    </button>
                `;
            } else if (offer.status === 'sent') {
                actionsHTML = `
                    <button class="btn-primary" onclick="sendOffer(${offer.id})">
                        <i class="fas fa-sync-alt"></i> Resend to Portal
                    </button>
                    <button class="btn-secondary" onclick="extendOffer(${offer.id})">
                        <i class="fas fa-clock"></i> Extend Deadline
                    </button>
                    <button class="btn-secondary" style="background: rgba(255, 71, 87, 0.2); color: var(--danger);" onclick="rescindOffer(${offer.id})">
                        <i class="fas fa-times"></i> Rescind Offer
                    </button>
                `;
            } else if (offer.status === 'accepted') {
                actionsHTML = `
                    <button class="btn-primary" onclick="startOnboarding(${offer.id})">
                        <i class="fas fa-user-plus"></i> Start Onboarding
                    </button>
                `;
            } else {
                actionsHTML = `
                    <button class="btn-secondary" onclick="requestFeedback(${offer.id})">
                        <i class="fas fa-comment"></i> Request Feedback
                    </button>
                    <button class="btn-secondary" onclick="archiveOffer(${offer.id})">
                        <i class="fas fa-archive"></i> Archive Offer
                    </button>
                `;
            }

            // Account information
            let accountInfoHTML = '';
            if (offer.user_id) {
                accountInfoHTML = `
                    <div class="account-created-info">
                        <h6><i class="fas fa-user-check"></i> Account Created</h6>
                        <p><strong>Account Status:</strong> Active</p>
                        <p><strong>User ID:</strong> ${offer.user_id}</p>
                        <p><strong>Username:</strong> ${offer.username || 'Not available'}</p>
                        <p><small><i class="fas fa-info-circle"></i> Applicant can log in to view their offers at the applicant portal.</small></p>
                    </div>
                `;
            } else if (offer.status === 'sent') {
                accountInfoHTML = `
                    <div class="web-access-info">
                        <h6><i class="fas fa-user-plus"></i> Account Ready</h6>
                        <p><strong>Account Status:</strong> Will be created when offer is sent</p>
                        <p><small><i class="fas fa-info-circle"></i> System will automatically create an account for the applicant when the offer is sent.</small></p>
                    </div>
                `;
            }

            const detailsContent = `
                <div class="details-grid">
                    <div class="detail-section">
                        <h5>Candidate Information</h5>
                        <div style="display: flex; align-items: center; gap: 15px; margin-bottom: 20px;">
                            <img src="https://via.placeholder.com/80" style="width: 80px; height: 80px; border-radius: 50%;" alt="Profile">
                            <div>
                                <h4 style="margin: 0; color: var(--text-primary);">${offer.full_name}</h4>
                                <p style="margin: 5px 0; color: var(--text-muted);">${offer.position}</p>
                                <p style="margin: 5px 0; color: var(--text-secondary);"><i class="fas fa-envelope"></i> ${offer.email}</p>
                                <p style="margin: 5px 0; color: var(--text-secondary);"><i class="fas fa-id-badge"></i> Application ID: ${offer.application_id}</p>
                                ${offer.user_id ? `<p style="margin: 5px 0; color: var(--text-secondary);"><i class="fas fa-user"></i> Account ID: ${offer.user_id}</p>` : ''}
                            </div>
                        </div>
                        
                        <h5>Offer Timeline</h5>
                        <div class="timeline">
                            <div class="timeline-item">
                                <h6>Offer Created</h6>
                                <p>${createdDate}</p>
                            </div>
                            ${offer.sent_date ? `
                            <div class="timeline-item">
                                <h6>Offer Sent to Web Portal</h6>
                                <p>${sentDate}</p>
                            </div>
                            ` : ''}
                            <div class="timeline-item">
                                <h6>${offer.status === 'sent' ? 'Awaiting Response' : 'Response Received'}</h6>
                                <p>${offer.status === 'sent' ? `Expected by ${expectedResponseDate}` : `Response Date: ${responseDate}`}</p>
                            </div>
                            ${offer.response_date ? `
                            <div class="timeline-item">
                                <h6>Offer ${offer.status.charAt(0).toUpperCase() + offer.status.slice(1)}</h6>
                                <p>${responseDate}</p>
                            </div>
                            ` : ''}
                        </div>
                    </div>
                    
                    <div class="detail-section">
                        <h5>Compensation Details</h5>
                        <table class="info-table">
                            <tr>
                                <th> Range</th>
                                <td>${salaryDisplay}</td>
                            </tr>
                            ${offer.signing_bonus > 0 ? `
                            <tr>
                                <th>Signing Bonus</th>
                                <td>${signingBonusDisplay}</td>
                            </tr>
                            ` : ''}
                            ${offer.annual_bonus > 0 ? `
                            <tr>
                                <th>Annual Bonus Potential</th>
                                <td>${annualBonusDisplay}</td>
                            </tr>
                            ` : ''}
                            <tr>
                                <th>Benefits Package</th>
                                <td>${benefitsDisplay}${benefitsDescription}</td>
                            </tr>
                            ${offer.additional_notes ? `
                            <tr>
                                <th>Additional Notes</th>
                                <td>${offer.additional_notes}</td>
                            </tr>
                            ` : ''}
                            <tr>
                                <th>Proposed Start Date</th>
                                <td>${startDate}</td>
                            </tr>
                            <tr>
                                <th>Status</th>
                                <td><span class="badge ${statusClass}">${offer.status.charAt(0).toUpperCase() + offer.status.slice(1)}</span></td>
                            </tr>
                        </table>
                        
                        ${accountInfoHTML}
                        
                        <h5 style="margin-top: 30px;">Actions</h5>
                        <div class="action-grid">
                            ${actionsHTML}
                        </div>
                    </div>
                </div>
            `;

            document.getElementById('offer-details-title').textContent = `Offer Details - #${offer.id}`;
            document.getElementById('offer-details-content').innerHTML = detailsContent;
            document.getElementById('offer-details-section').classList.remove('hidden');
            document.getElementById('offer-details-section').scrollIntoView({
                behavior: 'smooth'
            });
        }

        function closeDetails() {
            document.getElementById('offer-details-section').classList.add('hidden');
        }

        function formatDate(dateString) {
            if (!dateString) return '-';
            const date = new Date(dateString);
            return date.toLocaleDateString('en-US', {
                year: 'numeric',
                month: 'short',
                day: 'numeric'
            });
        }

        function formatSalaryDisplay(salary) {
            const salaryNum = parseFloat(salary);
            if (salaryNum === 250000) return 'PHP 250,000 - PHP 500,000';
            else if (salaryNum === 500000) return 'PHP 500,000 - PHP 750,000';
            else if (salaryNum === 750000) return 'PHP 750,000 - PHP 1,000,000';
            else if (salaryNum === 1000000) return 'PHP 1,000,000 - PHP 1,500,000';
            else if (salaryNum === 1500000) return 'PHP 1,500,000 - PHP 2,000,000';
            else if (salaryNum === 2000000) return 'PHP 2,000,000 - PHP 3,000,000';
            else if (salaryNum === 3000000) return 'PHP 3,000,000 - PHP 5,000,000';
            else if (salaryNum === 5000000) return 'PHP 5,000,000+';
            else return `PHP ${salaryNum.toLocaleString()}`;
        }

        function editOffer(offerId) {
            alert(`Edit functionality for offer #${offerId} would be implemented here.`);
        }

        function resendOffer(offerId) {
            sendOffer(offerId);
        }

        function extendOffer(offerId) {
            alert(`Extend functionality for offer #${offerId} would be implemented here.`);
        }

        function rescindOffer(offerId) {
            if (confirm('Are you sure you want to rescind this offer? This action cannot be undone.')) {
                fetch('<?php echo $_SERVER['PHP_SELF']; ?>', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded'
                        },
                        body: 'action=update_offer_status&offer_id=' + offerId + '&status=rescinded'
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            showNotification(data.message, 'success');
                            setTimeout(() => {
                                location.reload();
                            }, 2000);
                        } else {
                            showNotification(data.message, 'error');
                        }
                    })
                    .catch(error => {
                        console.error('Error:', error);
                        showNotification('An error occurred while rescinding the offer.', 'error');
                    });
            }
        }

        function startOnboarding(offerId) {
            alert(`Onboarding functionality for offer #${offerId} would be implemented here.`);
        }

        function requestFeedback(offerId) {
            alert(`Feedback request functionality for offer #${offerId} would be implemented here.`);
        }

        function archiveOffer(offerId) {
            if (confirm('Are you sure you want to archive this offer?')) {
                alert(`Offer #${offerId} has been archived.`);
            }
        }

        // Form submission handler for benefits
        const jobForm = document.querySelector('form');

        jobForm.addEventListener('submit', function(e) {
            const benefitsSelect = document.getElementById('benefits');
            const customBenefitsCheckboxes = document.querySelectorAll('input[name="custom_benefits[]"]:checked');

            if (benefitsSelect.value === 'custom') {
                // Collect selected custom benefits
                const selectedBenefits = Array.from(customBenefitsCheckboxes).map(cb => cb.value);
                if (selectedBenefits.length > 0) {
                    benefitsSelect.value = selectedBenefits.join(', ');
                } else {
                    alert('Please select at least one benefit for the custom package.');
                    e.preventDefault();
                    return;
                }
            }
        });

        window.onclick = function(event) {
            if (event.target.classList.contains('form-modal')) {
                event.target.classList.remove('active');
            }
        }

        function toggleCustomNote() {
            const select = document.getElementById('additional_notes');
            const customNote = document.getElementById('custom_note');

            if (select.value === 'custom') {
                customNote.style.display = 'block';
                customNote.required = true;
            } else {
                customNote.style.display = 'none';
                customNote.required = false;
            }
        }
    </script>
</body>

</html>

<?php
// Helper function to format salary display
function formatSalaryDisplay($salary)
{
    // Remove duplicate getSalaryRangeLabel() function and just return the range
    switch ($salary) {
        case 'below-10000':
            return 'Below ₱10,000';
        case '10000-15000':
            return '₱10,000 - ₱15,000';
        case '15000-20000':
            return '₱15,001 - ₱20,000';
        case '20000-25000':
            return '₱20,001 - ₱25,000';
        case '25000-30000':
            return '₱25,001 - ₱30,000';
        case '30000-40000':
            return '₱30,001 - ₱40,000';
        case '40000-50000':
            return '₱40,001 - ₱50,000';
        case '50000-75000':
            return '₱50,001 - ₱75,000';
        case '75000-100000':
            return '₱75,001 - ₱100,000';
        case '100000-150000':
            return '₱100,001 - ₱150,000';
        case '150000-200000':
            return '₱150,001 - ₱200,000';
        case '200000-300000':
            return '₱200,001 - ₱300,000';
        case '300000-above':
            return 'Above ₱300,000';
        default:
            return 'Not Specified';
    }
}
?>