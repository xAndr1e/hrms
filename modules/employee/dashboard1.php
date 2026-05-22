<?php
// Database connection
include 'db.php';
$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

// Count queries safely using the single em_employee table
$total_employees = $connection->query("SELECT COUNT(*) as total FROM em_employee")->fetch_assoc()['total'] ?? 0;

// Count by department - using your actual department values
$admin_count = $connection->query("SELECT COUNT(*) as total FROM em_employee WHERE department = 'HR/STAFF'")->fetch_assoc()['total'] ?? 0;
$faculty_count = $connection->query("SELECT COUNT(*) as total FROM em_employee WHERE department = 'FACULTY'")->fetch_assoc()['total'] ?? 0;
$support_count = $connection->query("SELECT COUNT(*) as total FROM em_employee WHERE department = 'LIABILITIES'")->fetch_assoc()['total'] ?? 0;

// Other counts
$personal_info_count = $connection->query("SELECT COUNT(*) as total FROM em_personal_info")->fetch_assoc()['total'] ?? 0;
$document_count = $connection->query("SELECT COUNT(*) as total FROM em_document_management")->fetch_assoc()['total'] ?? 0;
$history_count = $connection->query("SELECT COUNT(*) as total FROM em_employee_history")->fetch_assoc()['total'] ?? 0;

// NEW: Get compliance notifications count
$compliance_count = $connection->query("SELECT COUNT(*) as total FROM compliance_notifications")->fetch_assoc()['total'] ?? 0;

$connection->close();

$base_url = '/hrms/';            
$active   = $active ?? '';       
function url($path) { return '/hrms/' . ltrim($path, '/'); }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="/hrms/public/styles/header.css">
    <link rel="stylesheet" href="/hrms/public/styles/sidebar.css">
    <link rel="stylesheet" href="<?php echo $base; ?>/styles/dashboard.css">
    <link rel="icon" href="/hrms/public/img/k.png" type="image/png">
    <link href='https://unpkg.com/boxicons@2.1.4/css/boxicons.min.css' rel='stylesheet'>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <title>Kupal University Admin Dashboard</title>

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
            --compliance: #9333ea;
        }

        body {
            background: var(--bg-primary);
            color: var(--text-primary);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            margin: 0;
        }

        .main-content {
            margin-left: 250px;
            padding: 30px;
            min-height: 100vh;
            background: var(--bg-primary);
        }

        .dashboard-header {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 30px;
            margin-bottom: 30px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 32px var(--shadow);
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 700;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 10px;
        }

        .page-subtitle {
            color: var(--text-secondary);
            font-size: 1.1rem;
            margin-bottom: 0;
        }

        .card-link {
            text-decoration: none !important;
            color: inherit;
            display: block;
            height: 100%;
        }

        .card-link:hover {
            text-decoration: none !important;
        }

        .dashboard-card {
            background: var(--bg-card);
            border: 1px solid var(--border);
            border-radius: 15px;
            padding: 25px;
            height: 100%;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            box-shadow: 0 8px 25px var(--shadow);
            position: relative;
            overflow: hidden;
        }

        .dashboard-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 3px;
            background: var(--gradient);
        }

        .dashboard-card:hover {
            transform: translateY(-8px);
            border-color: var(--accent);
            box-shadow: 0 15px 35px rgba(0, 217, 255, 0.2);
        }

        .card-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
            background: var(--gradient);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            transition: all 0.3s ease;
        }

        .dashboard-card:hover .card-icon {
            transform: scale(1.1);
        }

        .card-title {
            font-size: 1.1rem;
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 10px;
        }

        .card-count {
            font-size: 2.2rem;
            font-weight: 800;
            color: var(--text-primary);
            margin-bottom: 5px;
            text-shadow: 0 2px 10px rgba(0, 217, 255, 0.3);
        }

        .card-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 500;
        }

        .card-badge {
            position: absolute;
            top: 15px;
            right: 15px;
            background: var(--accent);
            color: var(--bg-primary);
            padding: 4px 12px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* Specific card styles */
        .card-total { border-left: 4px solid var(--accent); }
        .card-staff { border-left: 4px solid var(--success); }
        .card-faculty { border-left: 4px solid var(--warning); }
        .card-liabilities { border-left: 4px solid var(--danger); }
        .card-personal { border-left: 4px solid #9b59b6; }
        .card-documents { border-left: 4px solid var(--text-secondary); }
        .card-history { border-left: 4px solid #00ff88; }
        .card-compliance { border-left: 4px solid var(--compliance); }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 25px;
            margin-top: 20px;
        }

        .quick-stats {
            background: var(--bg-tertiary);
            border-radius: 12px;
            padding: 20px;
            margin-top: 20px;
            border: 1px solid var(--border);
        }

        .stat-item {
            text-align: center;
            padding: 15px;
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 5px;
        }

        .stat-total { color: var(--accent); }
        .stat-personal { color: var(--success); }
        .stat-documents { color: var(--warning); }
        .stat-history { color: #00ff88; }
        .stat-compliance { color: var(--compliance); }

        .stat-label {
            color: var(--text-secondary);
            font-size: 0.9rem;
            font-weight: 500;
        }

        /* NEW: Simple Inbox Button Section */
        .inbox-section {
            background: var(--bg-secondary);
            border-radius: 15px;
            padding: 25px;
            margin-bottom: 30px;
            border: 1px solid var(--border);
            box-shadow: 0 8px 32px var(--shadow);
            text-align: center;
        }

        .inbox-content {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 15px;
        }

        .inbox-icon {
            font-size: 3rem;
            color: var(--compliance);
            margin-bottom: 10px;
        }

        .inbox-title {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--text-primary);
            margin: 0;
        }

        .inbox-description {
            color: var(--text-secondary);
            font-size: 1rem;
            margin: 0 0 20px 0;
        }

        .btn-view-messages {
            background: linear-gradient(135deg, var(--compliance), #7c3aed);
            color: white;
            border: none;
            padding: 12px 30px;
            border-radius: 10px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .btn-view-messages:hover {
            background: linear-gradient(135deg, #7c3aed, #6d28d9);
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(147, 51, 234, 0.3);
            color: white;
            text-decoration: none;
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 20px;
            }
            
            .dashboard-header {
                padding: 20px;
                margin-bottom: 20px;
            }
            
            .page-title {
                font-size: 2rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
                gap: 15px;
            }
        }

        /* Animation for cards */
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .dashboard-card {
            animation: fadeInUp 0.6s ease-out;
        }

        .dashboard-card:nth-child(1) { animation-delay: 0.1s; }
        .dashboard-card:nth-child(2) { animation-delay: 0.2s; }
        .dashboard-card:nth-child(3) { animation-delay: 0.3s; }
        .dashboard-card:nth-child(4) { animation-delay: 0.4s; }
        .dashboard-card:nth-child(5) { animation-delay: 0.5s; }
        .dashboard-card:nth-child(6) { animation-delay: 0.6s; }
        .dashboard-card:nth-child(7) { animation-delay: 0.7s; }
        .dashboard-card:nth-child(8) { animation-delay: 0.8s; }

        /* Glow effects */
        .dashboard-card:hover .card-count {
            text-shadow: 0 0 20px rgba(0, 217, 255, 0.5);
        }
    </style>
</head>
<body>   

    <div class="main-content">
        <!-- Dashboard Header -->
        <div class="dashboard-header">
            <h1 class="page-title">Employee Dashboard</h1>
            <p class="page-subtitle">Comprehensive overview of university employee management system</p>
            
            <!-- Quick Stats -->
            <div class="quick-stats">
                <div class="row">
                    <div class="col-md-3">
                        <div class="stat-item">
                            <div class="stat-number stat-total"><?= $total_employees ?></div>
                            <div class="stat-label">Total Employees</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-item">
                            <div class="stat-number stat-personal"><?= $personal_info_count ?></div>
                            <div class="stat-label">Personal Records</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-item">
                            <div class="stat-number stat-documents"><?= $document_count ?></div>
                            <div class="stat-label">Documents</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-item">
                            <div class="stat-number stat-history"><?= $history_count ?></div>
                            <div class="stat-label">History Records</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- NEW: Simple Inbox Button Section -->
        <div class="inbox-section">
            <div class="inbox-content">
                <div class="inbox-icon">
                    <i class="fas fa-inbox"></i>
                </div>
                <h2 class="inbox-title">Compliance Messages</h2>
                <p class="inbox-description">
                    View and manage all compliance notifications sent to employees
                </p>
                <a href="<?php echo url('modules/employee/inbox.php'); ?>" class="btn-view-messages">
                    <i class="fas fa-eye"></i> View Messages
                </a>
            </div>
        </div>

        <!-- Dashboard Cards Grid -->
        <div class="stats-grid">
            <!-- Total Employees -->
            <a href="<?php echo url('modules/employee/total_employees.php'); ?>" class="card-link">
                <div class="dashboard-card card-total">
                    <div class="card-badge">Overview</div>
                    <i class="fas fa-users card-icon"></i>
                    <div class="card-count"><?= $total_employees ?></div>
                    <div class="card-title">Total Employees</div>
                    <div class="card-label">All departments combined</div>
                </div>
            </a>

            <!-- HR/Staff -->
            <a href="<?php echo url('modules/employee/index.php'); ?>" class="card-link">
                <div class="dashboard-card card-staff">
                    <div class="card-badge" style="background: var(--success); color: var(--bg-primary);">HR</div>
                    <i class="fas fa-user-tie card-icon"></i>
                    <div class="card-count"><?= $admin_count ?></div>
                    <div class="card-title">HR/Staff</div>
                    <div class="card-label">Administrative personnel</div>
                </div>
            </a>

            <!-- Faculty -->
            <a href="<?php echo url('modules/employee/faculty.php'); ?>" class="card-link">
                <div class="dashboard-card card-faculty">
                    <div class="card-badge" style="background: var(--warning); color: var(--bg-primary);">Academic</div>
                    <i class="fas fa-chalkboard-teacher card-icon"></i>
                    <div class="card-count"><?= $faculty_count ?></div>
                    <div class="card-title">Faculty</div>
                    <div class="card-label">Teaching staff</div>
                </div>
            </a>

            <!-- Liabilities Staff -->
            <a href="<?php echo url('modules/employee/support_operation.php'); ?>" class="card-link">
                <div class="dashboard-card card-liabilities">
                    <div class="card-badge" style="background: var(--danger); color: var(--bg-primary);">Support</div>
                    <i class="fas fa-tools card-icon"></i>
                    <div class="card-count"><?= $support_count ?></div>
                    <div class="card-title">Liabilities Staff</div>
                    <div class="card-label">Operations & maintenance</div>
                </div>
            </a>

            <!-- NEW: Compliance Inbox -->
            <a href="<?php echo url('modules/employee/inbox.php'); ?>" class="card-link">
                <div class="dashboard-card card-compliance">
                    <div class="card-badge" style="background: var(--compliance); color: var(--bg-primary);">Messages</div>
                    <i class="fas fa-inbox card-icon"></i>
                    <div class="card-count"><?= $compliance_count ?></div>
                    <div class="card-title">Compliance Inbox</div>
                    <div class="card-label">Messages & notifications</div>
                </div>
            </a>

            <!-- Personal Info -->
            <a href="<?php echo url('modules/employee/personal_info.php'); ?>" class="card-link">
                <div class="dashboard-card card-personal">
                    <div class="card-badge" style="background: #9b59b6; color: var(--bg-primary);">Records</div>
                    <i class="fas fa-id-card card-icon"></i>
                    <div class="card-count"><?= $personal_info_count ?></div>
                    <div class="card-title">Personal Info</div>
                    <div class="card-label">Employee personal records</div>
                </div>
            </a>

            <!-- Documents -->
            <a href="<?php echo url('modules/employee/document.php'); ?>" class="card-link">
                <div class="dashboard-card card-documents">
                    <div class="card-badge" style="background: var(--text-secondary); color: var(--bg-primary);">Files</div>
                    <i class="fas fa-file-alt card-icon"></i>
                    <div class="card-count"><?= $document_count ?></div>
                    <div class="card-title">Documents</div>
                    <div class="card-label">Certificates & credentials</div>
                </div>
            </a>

            <!-- Employee History -->
            <a href="<?php echo url('modules/employee/history.php'); ?>" class="card-link">
                <div class="dashboard-card card-history">
                    <div class="card-badge" style="background: #00ff88; color: var(--bg-primary);">Timeline</div>
                    <i class="fas fa-history card-icon"></i>
                    <div class="card-count"><?= $history_count ?></div>
                    <div class="card-title">Work History</div>
                    <div class="card-label">Employment background</div>
                </div>
            </a>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add interactive effects
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.dashboard-card');
            
            cards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-8px)';
                });
                
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });
    </script>
</body>
</html>