v <?php
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>HR Dashboard</title>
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

        .menu-icon {
            width: 24px;
            height: 24px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 6px;
            background: rgba(0, 217, 255, 0.1);
            transition: all 0.3s ease;
        }

        .menu-item.active .menu-icon,
        .menu-item:hover .menu-icon {
            background: var(--accent);
            color: var(--bg-secondary);
        }

        .sub-menu {
            list-style: none;
            background: var(--bg-tertiary);
            margin-left: 20px;
            border-radius: 8px;
            overflow: hidden;
            max-height: 0;
            transition: max-height 0.3s ease;
        }

        .sub-menu.active {
            max-height: 500px;
        }

        .sub-menu li a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 10px 20px;
            color: var(--text-secondary);
            text-decoration: none;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }

        .sub-menu li a:hover {
            background: rgba(255, 255, 255, 0.05);
            color: var(--text-primary);
            padding-left: 25px;
        }

        .sub-menu-icon {
            width: 18px;
            height: 18px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 4px;
            background: rgba(0, 217, 255, 0.08);
            font-size: 0.8rem;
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
            position: relative;
            overflow: hidden;
        }

        .card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 16px var(--shadow);
        }

        .card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: var(--gradient);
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

        /* Charts Section */
        .charts-section {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 20px;
            margin-bottom: 30px;
        }

        .chart-container {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px var(--shadow);
            position: relative;
        }

        .chart-title {
            font-size: 1.2rem;
            margin-bottom: 15px;
            color: var(--text-primary);
        }

        .chart-placeholder {
            height: 300px;
            background: var(--bg-secondary);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--text-muted);
            position: relative;
            overflow: hidden;
        }

        .chart-placeholder::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(90deg, transparent, rgba(255,255,255,0.05), transparent);
            animation: shimmer 2s infinite;
        }

        @keyframes shimmer {
            0% { transform: translateX(-100%); }
            100% { transform: translateX(100%); }
        }

        /* Recent Activity */
        .activity-section {
            background: var(--bg-card);
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 4px 12px var(--shadow);
        }

        .activity-title {
            font-size: 1.2rem;
            margin-bottom: 15px;
            color: var(--text-primary);
        }

        .activity-list {
            list-style: none;
        }

        .activity-item {
            padding: 15px 0;
            border-bottom: 1px solid var(--border);
            display: flex;
            gap: 15px;
            transition: background-color 0.2s ease;
        }

        .activity-item:hover {
            background-color: rgba(255, 255, 255, 0.05);
            border-radius: 8px;
            padding-left: 10px;
            padding-right: 10px;
        }

        .activity-item:last-child {
            border-bottom: none;
        }

        .activity-icon {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--bg-secondary);
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .activity-content {
            flex: 1;
        }

        .activity-text {
            margin-bottom: 5px;
        }

        .activity-time {
            font-size: 0.8rem;
            color: var(--text-muted);
        }

        /* Quick Actions */
        .quick-actions {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 30px;
        }

        .action-btn {
            background: var(--bg-card);
            border: none;
            border-radius: 10px;
            padding: 15px;
            color: var(--text-primary);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 10px;
            cursor: pointer;
            transition: all 0.3s ease;
            box-shadow: 0 4px 8px var(--shadow);
        }

        .action-btn:hover {
            background: var(--accent);
            transform: translateY(-3px);
            box-shadow: 0 6px 12px var(--shadow);
        }

        .action-icon {
            font-size: 1.5rem;
        }

        .action-text {
            font-size: 0.9rem;
            text-align: center;
        }

        /* Toggle Button for Mobile */
        .menu-toggle {
            display: none;
            background: none;
            border: none;
            color: var(--text-primary);
            font-size: 1.5rem;
            cursor: pointer;
            padding: 5px;
            border-radius: 5px;
            transition: background-color 0.3s ease;
        }

        .menu-toggle:hover {
            background-color: rgba(255, 255, 255, 0.1);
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
            
            .menu-toggle {
                display: block;
            }
            
            .charts-section {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 768px) {
            .dashboard-cards {
                grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            }
            
            .quick-actions {
                grid-template-columns: repeat(2, 1fr);
            }
        }

        @media (max-width: 576px) {
            .dashboard-cards {
                grid-template-columns: 1fr;
            }
            
            .quick-actions {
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
            <div class="logo">
                <i>HR</i>
            </div>
            <div class="logo-text">HR Portal</div>
        </div>
        
        <div class="sidebar-menu">
            <a href="#" class="menu-item active">
                <div class="menu-icon">📊</div>
                Dashboard
            </a>
            <a href="#" class="menu-item menu-toggle-sub">
                <div class="menu-icon">⚙️</div>
                HR Processes <span style="margin-left: auto;">▼</span>
            </a>
            <ul class="sub-menu active">
                <li><a href="talent_management.php">
                    <div class="sub-menu-icon">👥</div>
                    Talent Management
                </a></li> 
                <li><a href="job_posting.php">
                    <div class="sub-menu-icon">📋</div>
                    Job Posting
                </a></li>              
                <li><a href="interview_scheduling.php">
                    <div class="sub-menu-icon">📅</div>
                    Interview Scheduling
                </a></li>
                 <li><a href="resume_parsing.php">
                    <div class="sub-menu-icon">📄</div>
                    Resume Parsing and Screening
                </a></li>
                <li><a href="job_test.php">
                    <div class="sub-menu-icon">🧪</div>
                    Job Test
                </a></li>
                <li><a href="offer_management.php">
                    <div class="sub-menu-icon">💼</div>
                    Offer Management
                </a></li>
                <li><a href="onboarding.php">
                    <div class="sub-menu-icon">🚀</div>
                    New Hire Onboarding
                </a></li>
                <li><a href="newly_hire.php">
                    <div class="sub-menu-icon">🌟</div>
                    Newly Hired
                </a></li>
            </ul>
        </div>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="header">
            <button class="menu-toggle">☰</button>
            <h1 class="page-title">Dashboard</h1>
            <div class="user-info">
                <div class="user-avatar">A</div>
                <div>
                    <div>Admin</div>
                    <div style="font-size: 0.8rem; color: var(--text-muted);">HR Manager</div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <button class="action-btn">
                <div class="action-icon">➕</div>
                <div class="action-text">Add Employee</div>
            </button>
            <button class="action-btn">
                <div class="action-icon">📋</div>
                <div class="action-text">Create Job Post</div>
            </button>
            <button class="action-btn">
                <div class="action-icon">📊</div>
                <div class="action-text">Generate Report</div>
            </button>
            <button class="action-btn">
                <div class="action-icon">📅</div>
                <div class="action-text">Schedule Interview</div>
            </button>
        </div>

        <!-- Dashboard Cards -->
        <div class="dashboard-cards">
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Total Employees</div>
                    <div class="card-icon">👥</div>
                </div>
                <div class="card-value">1,247</div>
                <div class="card-footer">
                    <span class="trend-up">↑ 5.2%</span> from last month
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Open Positions</div>
                    <div class="card-icon">📋</div>
                </div>
                <div class="card-value">24</div>
                <div class="card-footer">
                    <span class="trend-down">↓ 2.1%</span> from last month
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Interviews This Week</div>
                    <div class="card-icon">📅</div>
                </div>
                <div class="card-value">18</div>
                <div class="card-footer">
                    <span class="trend-up">↑ 12.5%</span> from last week
                </div>
            </div>
            
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Onboarding</div>
                    <div class="card-icon">🚀</div>
                </div>
                <div class="card-value">12</div>
                <div class="card-footer">
                    <span class="trend-up">↑ 8.3%</span> from last month
                </div>
            </div>
        </div>

        <!-- Charts Section -->
        <div class="charts-section">
            <div class="chart-container">
                <h3 class="chart-title">Hiring Trends</h3>
                <div class="chart-placeholder">
                    Hiring Trends Chart Area
                </div>
            </div>
            
            <div class="chart-container">
                <h3 class="chart-title">Department Distribution</h3>
                <div class="chart-placeholder">
                    Department Distribution Chart
                </div>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="activity-section">
            <h3 class="activity-title">Recent Activity</h3>
            <ul class="activity-list">
                <li class="activity-item">
                    <div class="activity-icon">📝</div>
                    <div class="activity-content">
                        <div class="activity-text">New job posting for Senior Developer created</div>
                        <div class="activity-time">2 hours ago</div>
                    </div>
                </li>
                <li class="activity-item">
                    <div class="activity-icon">✅</div>
                    <div class="activity-content">
                        <div class="activity-text">Offer accepted by Sarah Johnson for Marketing Manager</div>
                        <div class="activity-time">5 hours ago</div>
                    </div>
                </li>
                <li class="activity-item">
                    <div class="activity-icon">📊</div>
                    <div class="activity-content">
                        <div class="activity-text">Monthly HR report generated and sent to management</div>
                        <div class="activity-time">Yesterday</div>
                    </div>
                </li>
                <li class="activity-item">
                    <div class="activity-icon">👤</div>
                    <div class="activity-content">
                        <div class="activity-text">New employee onboarding session completed</div>
                        <div class="activity-time">2 days ago</div>
                    </div>
                </li>
            </ul>
        </div>
    </div>

    <script>
        // Toggle sidebar on mobile
        document.querySelector('.menu-toggle').addEventListener('click', function() {
            document.querySelector('.sidebar').classList.toggle('active');
        });

        // Toggle sub-menus
        document.querySelectorAll('.menu-toggle-sub').forEach(item => {
            item.addEventListener('click', function(e) {
                e.preventDefault();
                const subMenu = this.nextElementSibling;
                subMenu.classList.toggle('active');
                
                // Rotate arrow
                const arrow = this.querySelector('span');
                if (subMenu.classList.contains('active')) {
                    arrow.textContent = '▼';
                } else {
                    arrow.textContent = '▶';
                }
            });
        });

        // Set active menu item
        document.querySelectorAll('.menu-item').forEach(item => {
            item.addEventListener('click', function() {
                if (!this.classList.contains('menu-toggle-sub')) {
                    document.querySelectorAll('.menu-item').forEach(i => {
                        i.classList.remove('active');
                    });
                    this.classList.add('active');
                }
            });
        });

        // Quick action buttons functionality
        document.querySelectorAll('.action-btn').forEach(button => {
            button.addEventListener('click', function() {
                const actionText = this.querySelector('.action-text').textContent;
                alert(`Action triggered: ${actionText}`);
            });
        });

        // Add hover effect to activity items
        document.querySelectorAll('.activity-item').forEach(item => {
            item.addEventListener('mouseenter', function() {
                this.style.backgroundColor = 'rgba(255, 255, 255, 0.05)';
            });
            
            item.addEventListener('mouseleave', function() {
                this.style.backgroundColor = 'transparent';
            });
        });
    </script>
</body>
</html>