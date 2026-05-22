

<!-- sidebar.php -->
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
    --accent-hover: #0f96daff;
    --success: #00ff88;
    --danger: #ff4757;
    --warning: #ffa502;
    --border: #3a3a5c;
    --shadow: rgba(0, 0, 0, 0.5);
    --gradient: linear-gradient(135deg, var(--accent), #6c5ce7);
    --bg: var(--bg-primary);
    --card: var(--bg-card);
    --primary: var(--accent);
    --primary-hover: var(--accent-hover);
    --radius: 12px;
  }

  /* SIDEBAR BASE */
  .sidebar {
    width: 280px;
    background: var(--bg-secondary);
    padding: 2rem 1.5rem;
    border-right: 1px solid var(--border);
    position: fixed;
    height: 100vh;
    overflow-y: auto;
  }

  .sidebar-header {
    text-align: center;
    margin-bottom: 2rem;
    padding-bottom: 1.5rem;
    border-bottom: 1px solid var(--border);
  }

  .user-avatar {
    width: 80px;
    height: 80px;
    background: var(--gradient);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    margin: 0 auto 1rem;
    font-size: 2rem;
    color: white;
  }

  .sidebar-header h1 {
    font-size: 1.3rem;
    margin-bottom: 0.5rem;
    color: var(--text-primary);
  }

  .welcome-text {
    color: var(--text-muted);
    font-size: 0.9rem;
  }

  .sidebar h2 {
    color: var(--text-secondary);
    font-size: 1rem;
    text-transform: uppercase;
    letter-spacing: 1px;
    margin-bottom: 1rem;
    padding-left: 0.5rem;
  }

  .sidebar ul {
    list-style: none;
    padding: 0;
    margin: 0;
  }

  .sidebar .menu-link {
    display: flex;
    align-items: center;
    padding: 0.8rem 1rem;
    color: var(--text-secondary);
    text-decoration: none;
    border-radius: 8px;
    margin-bottom: 0.5rem;
    transition: all 0.3s ease;
  }

  .sidebar .menu-link:hover {
    background: var(--bg-tertiary);
    color: var(--text-primary);
    transform: translateX(5px);
  }

  .sidebar .menu-link.active {
    background: var(--gradient);
    color: var(--text-primary);
    box-shadow: 0 4px 15px var(--shadow);
  }

  .sidebar .menu-link i {
    margin-right: 0.8rem;
    width: 20px;
    text-align: center;
    color: var(--accent);
  }

  .sidebar-footer {
    padding: 15px;
    text-align: center;
    color: var(--text-muted);
    font-size: 0.8rem;
    border-top: 1px solid var(--border);
    margin-top: auto;
  }
  
  .main-content {
    margin-left: 280px;
  }
</style>

<div class="sidebar">
  <div class="sidebar-header">
    <div class="user-avatar">
      <i class="fas fa-user"></i>
    </div>
    <h1>Time & Attendance Management</h1>
    <div class="welcome-text">Welcome, Faculty Member</div>
  </div>

  <h2>Navigation</h2>
  <ul class="sidebar-menu">
    <li><a href="faculty.php" class="menu-link"><i class="fas fa-calendar-alt"></i> Shift Schedule</a></li>
    <li><a href="attendancetracking.php" class="menu-link"><i class="fas fa-clipboard-check"></i> Attendance Tracking</a></li>
    <li><a href="leave_approval.php" class="menu-link"><i class="fas fa-file-signature"></i> Leave Approval</a></li>
    <li><a href="overtimerequest.php" class="menu-link"><i class="fas fa-clock"></i> Overtime Request</a></li>
    <li><a href="calendar2.php" class="menu-link"><i class="fas fa-calendar-day"></i> Holiday Management</a></li>
    <li><a href="/hrms/index.php" class="menu-link"><i class="fas fa-home"></i> Back to Home</a></li>
  </ul>

  <div class="sidebar-footer">
    Time and Attendance Management System
  </div>
</div>