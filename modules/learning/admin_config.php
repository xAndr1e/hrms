<?php
/**
 * CENTRALIZED ADMIN CONFIGURATION
 * Include this file in ALL Learning & Development pages
 * 
 * Usage: include_once "admin_config.php";
 */

// Ensure session is started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Get employee information from session
$employeeId = $_SESSION['employee_id'] ?? $_SESSION['user_id'] ?? null;
$employeeName = $_SESSION['full_name'] ?? $_SESSION['username'] ?? 'Employee';
$position = $_SESSION['position'] ?? $_SESSION['role'] ?? 'Staff Member';
$department = $_SESSION['department'] ?? 'General';
$employeeStatus = $_SESSION['status'] ?? 'Regular';
$email = $_SESSION['email'] ?? '';

// Handle guest users
if (!$employeeId) {
    $employeeId = 'guest';
    $employeeName = 'Guest User';
    $position = 'Visitor';
    $department = 'General';
    $employeeStatus = 'Guest';
}

// ============================================================
// ADMIN CONFIGURATION - MARIA SANTOS (ID: 1001) ONLY
// ============================================================
// ⚠️ TEMPORARY SETUP: Maria Santos is the only admin
// To add more admins, update the array below:
// $adminEmployeeIds = [1001, 1002, 1003];
// ============================================================

$isAdmin = false;

if ($employeeId && $employeeId !== 'guest' && is_numeric($employeeId)) {
    // Maria Santos Employee ID: 1001 (TEMPORARY ADMIN)
    $mariaEmployeeId = 1001;
    
    // Check if current user is Maria Santos
    $isAdmin = ((int)$employeeId === $mariaEmployeeId);
    
    // Backup check by name
    if (!$isAdmin && strtolower(trim($employeeName)) === 'maria santos') {
        $isAdmin = true;
    }
}

// Determine user status
$isNewEmployee = (strtolower($employeeStatus) === 'new');
$isRegularEmployee = (strtolower($employeeStatus) === 'regular');

// ============================================================
// LOGGING (Remove in production)
// ============================================================
if (defined('ENABLE_ADMIN_LOGS') && ENABLE_ADMIN_LOGS) {
    error_log("=== ADMIN CONFIG CHECK ===");
    error_log("File: " . basename($_SERVER['PHP_SELF']));
    error_log("Employee ID: $employeeId");
    error_log("Employee Name: $employeeName");
    error_log("Is Admin: " . ($isAdmin ? 'TRUE' : 'FALSE'));
    error_log("Expected Admin ID: 1001");
    error_log("========================");
}

// ============================================================
// HELPER FUNCTIONS
// ============================================================

/**
 * Check if current page should show admin view
 */
function isAdminView() {
    global $isAdmin;
    return $isAdmin;
}

/**
 * Check if current page should show employee view
 */
function isEmployeeView() {
    global $isAdmin;
    return !$isAdmin;
}

/**
 * Get admin employee IDs (for future expansion)
 */
function getAdminEmployeeIds() {
    return [1001]; // Maria Santos only for now
}

/**
 * Check if user can access admin features
 */
function canAccessAdminFeatures() {
    global $isAdmin, $employeeId;
    return $isAdmin && $employeeId && $employeeId !== 'guest';
}

/**
 * Redirect to dashboard if not admin
 */
function requireAdmin() {
    global $isAdmin;
    if (!$isAdmin) {
        header("Location: dashboard.php");
        exit;
    }
}

/**
 * Get user display name with admin badge
 */
function getUserDisplayName() {
    global $employeeName, $isAdmin;
    return $employeeName . ($isAdmin ? ' (Admin)' : '');
}

/**
 * Get page title based on user role
 */
function getPageTitle($baseTitle) {
    global $isAdmin;
    return $isAdmin ? "$baseTitle - Admin" : $baseTitle;
}
?>