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
    width: 250px;
    height: 100vh;
    background: var(--bg-secondary);
    box-shadow: 2px 0 10px var(--shadow);
    display: flex;
    flex-direction: column;
    position: fixed;
    left: 0;
    top: 0;
    transition: all 0.3s ease;
  }

  .sidebar-header {
    text-align: center;
    padding: 20px;
    background: var(--gradient);
   
    font-weight: 700;
    font-size: 1.2rem;
    letter-spacing: 1px;
    border-bottom: 1px solid var(--border);
  }

  .sidebar-menu {
    flex-grow: 1;
    display: flex;
    flex-direction: column;
    padding: 15px 0;
  }

  .sidebar-menu a {
    text-decoration: none;
    color: var(--text-secondary);
    padding: 12px 25px;
    font-size: 0.95rem;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 10px;
    transition: all 0.2s ease;
  }

  .sidebar-menu a:hover {
    background: var(--bg-tertiary);
    color: var(--accent);
    padding-left: 30px;
  }

  .sidebar-menu a.active {
    background: var(--gradient);
    color: white;
    border-radius: 0 var(--radius) var(--radius) 0;
  }

  .sidebar-footer {
    padding: 15px;
    text-align: center;
    color: var(--text-muted);
    font-size: 0.8rem;
    border-top: 1px solid var(--border);
  }
  .main-content {
    margin-left: 250px;
    
  }
</style>

<div class="sidebar">
  <div class="sidebar-header">
    "Compliance And Legal Management"
  </div>

  <div class="sidebar-menu">
    <a href="laborlawcompliance.php">Labor Law Compliance</a>
    <a href="policy_documents.php"> Policy Documents</a>
    <a href="incidentreporting.php">Incident Reporting</a>
    <a href="riskassesment.php"> Risk Assessment</a>
    <a href="auditsandreporting.php"> Audits & Reporting</a>
  </div>

  <div class="sidebar-footer">
    © 2025 HR Compliance
  </div>
</div>