<div class="header">
  <div class="header-left">
    <h1>
      <i class="fa fa-chart-line"></i>
      Performance Management
      <i class="fa fa-bars toggle-btn" onclick="toggleSidebar()"></i>
    </h1>
  </div>
  <div class="header-right">
    <img src="https://cdn-icons-png.flaticon.com/512/149/149071.png" alt="User">
    <span>
      <?= htmlspecialchars($full_name ?? 'User') ?>
      <small style="display:block; font-size:12px; color:#b0b0c2;">
        <?= htmlspecialchars($user_role ?? 'Employee') ?> 
        <?= !empty($department) ? ' — ' . htmlspecialchars($department) : '' ?>
      </small>
    </span>
  </div>
</div>



<style>
:root {
  --bg-header: #1a1a2e;
  --bg-hover: #252545;
  --accent: #00d9ff;
  --text-primary: #ffffff;
  --text-muted: #b0b0c2;
  --shadow: rgba(0, 0, 0, 0.4);
}

/* Header */
.header {
  background-color: var(--bg-header);
  color: var(--text-primary);
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 10px 20px;
  position: fixed;
  top: 0; left: 0; right: 0;
  z-index: 1000;
  height: 55px;
  box-shadow: 0 2px 8px var(--shadow);
  border-bottom: 1px solid rgba(255, 255, 255, 0.1);
}

.header-left h1 {
  font-size: 18px;
  display: flex;
  align-items: center;
  gap: 10px;
  color: var(--accent);
  letter-spacing: 0.5px;
  margin: 0;
}

.header-left i.fa-chart-line {
  color: var(--accent);
  font-size: 18px;
}

/* Toggle button next to title */
.toggle-btn {
  font-size: 20px;
  color: var(--text-primary);
  cursor: pointer;
  margin-left: 12px;
  transition: color 0.3s ease, transform 0.2s ease;
}

.toggle-btn:hover {
  color: var(--accent);
  transform: scale(1.1);
}

.header-right {
  display: flex;
  align-items: center;
  gap: 10px;
}

.header-right img {
  width: 38px;
  height: 38px;
  border-radius: 50%;
  border: 2px solid var(--accent);
}

.header-right span {
  font-size: 14px;
  color: var(--text-primary);
  font-weight: 500;
}

/* Responsive Header */
@media (max-width: 768px) {
  .header {
    padding: 8px 15px;
  }
  .header h1 {
    font-size: 16px;
  }
  .header-right img {
    width: 32px;
    height: 32px;
  }
}
</style>

<script>
function toggleSidebar() {
  const sidebar = document.querySelector('.sidebar');
  const main = document.querySelector('.main');
  sidebar.classList.toggle('collapsed');
  main.classList.toggle('expanded');
}
</script>
