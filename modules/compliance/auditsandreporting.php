<?php
include 'db_config.php';

$tableName = "calm_auditsandreporting";

$search = $_GET['search'] ?? '';
$sql = "SELECT employee_id, employee_name, date, time 
        FROM calm_incidentreports 
        WHERE employee_id LIKE '%$search%' OR employee_name LIKE '%$search%' 
        ORDER BY date DESC";
$result = $conn->query($sql);

function renderRows($result) {
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            echo "<tr>
                    <td>" . htmlspecialchars($row['employee_id']) . "</td>
                    <td>" . htmlspecialchars($row['employee_name']) . "</td>
                    <td>" . date("M d, Y", strtotime($row['date'])) . "</td>
                    <td>" . date("h:i A", strtotime($row['time'])) . "</td>
                    <td><span class='status submitted'>Submitted</span></td>
                    <td><span class='module incident'>Incident Reporting</span></td>
                  </tr>";
        }
    } else {
        echo "<tr><td colspan='6' class='no-records'>No records found</td></tr>";
    }
}

if (isset($_GET['ajax'])) {
    renderRows($result);
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Audits and Reporting</title>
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
    }

    body {
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        background: var(--bg-primary);
        color: var(--text-primary);
        line-height: 1.6;
        min-height: 100vh;
        padding: 20px;
    }

    .container {
        max-width: 1200px;
        margin: 0 auto;
    }

    h2 {
        text-align: center;
        color: var(--accent);
        margin-bottom: 30px;
        font-size: 28px;
        font-weight: 600;
        text-shadow: 0 0 10px rgba(0, 217, 255, 0.3);
    }

    .search-container {
        display: flex;
        justify-content: center;
        margin-bottom: 30px;
    }

    .search-wrapper {
        position: relative;
        width: 100%;
        max-width: 400px;
    }

    input[type="text"] {
        width: 100%;
        padding: 12px 20px;
        background: var(--bg-secondary);
        border: 2px solid var(--border);
        border-radius: 25px;
        color: var(--text-primary);
        font-size: 16px;
        transition: all 0.3s ease;
        outline: none;
    }

    input[type="text"]:focus {
        border-color: var(--accent);
        box-shadow: 0 0 0 3px rgba(0, 217, 255, 0.1);
        background: var(--bg-tertiary);
    }

    input[type="text"]::placeholder {
        color: var(--text-muted);
    }

    .table-container {
        background: var(--bg-secondary);
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 8px 32px var(--shadow);
        border: 1px solid var(--border);
    }

    table {
        width: 100%;
        border-collapse: collapse;
        font-size: 14px;
    }

    th {
        background: var(--bg-card);
        color: var(--accent);
        padding: 16px 20px;
        text-align: left;
        font-weight: 600;
        font-size: 13px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-bottom: 2px solid var(--border);
    }

    td {
        padding: 16px 20px;
        border-bottom: 1px solid var(--border);
        color: var(--text-secondary);
        transition: all 0.2s ease;
    }

    tr:hover {
        background: rgba(0, 217, 255, 0.05);
    }

    tr:last-child td {
        border-bottom: none;
    }

    .status {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        display: inline-block;
    }

    .submitted {
        background: rgba(0, 255, 136, 0.15);
        color: var(--success);
        border: 1px solid rgba(0, 255, 136, 0.3);
    }

    .module {
        padding: 6px 12px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        display: inline-block;
    }

    .incident {
        background: rgba(0, 217, 255, 0.15);
        color: var(--accent);
        border: 1px solid rgba(0, 217, 255, 0.3);
    }

    .risk {
        background: rgba(255, 165, 2, 0.15);
        color: var(--warning);
        border: 1px solid rgba(255, 165, 2, 0.3);
    }

    .compliance {
        background: rgba(0, 255, 136, 0.15);
        color: var(--success);
        border: 1px solid rgba(0, 255, 136, 0.3);
    }

    .no-records {
        text-align: center;
        color: var(--text-muted);
        font-style: italic;
        padding: 40px 20px;
    }

    /* Responsive Design */
    @media (max-width: 768px) {
        body {
            padding: 15px;
        }

        h2 {
            font-size: 24px;
            margin-bottom: 20px;
        }

        table {
            font-size: 12px;
        }

        th, td {
            padding: 12px 15px;
        }

        .search-wrapper {
            max-width: 100%;
        }
    }

    @media (max-width: 480px) {
        th, td {
            padding: 10px 8px;
        }

        th {
            font-size: 11px;
        }

        .status, .module {
            padding: 4px 8px;
            font-size: 10px;
        }
    }

    /* Loading animation */
    .loading {
        opacity: 0.6;
        pointer-events: none;
    }

    /* Smooth transitions */
    tbody {
        transition: opacity 0.3s ease;
    }
  </style>
  <script>
    let searchTimeout;

    function liveSearch() {
      const search = document.getElementById('search').value;
      const tbody = document.getElementById('table-body');
      
      // Clear previous timeout
      clearTimeout(searchTimeout);
      
      // Add loading state
      tbody.classList.add('loading');
      
      // Debounce the search
      searchTimeout = setTimeout(() => {
        const xhr = new XMLHttpRequest();
        xhr.open('GET', 'auditsandreporting.php?search=' + encodeURIComponent(search) + '&ajax=1', true);
        xhr.onload = function() {
          if(this.status === 200) {
            tbody.innerHTML = this.responseText;
            tbody.classList.remove('loading');
          }
        };
        xhr.onerror = function() {
          tbody.classList.remove('loading');
        };
        xhr.send();
      }, 300); 
    }

    // Add enter key support
    document.addEventListener('DOMContentLoaded', function() {
      const searchInput = document.getElementById('search');
      searchInput.addEventListener('keypress', function(e) {
        if (e.key === 'Enter') {
          e.preventDefault();
          liveSearch();
        }
      });
    });
  </script>
</head>
<body>
  <?php include 'sidebar.php'; ?>
  <div class="main-content">
    
  <div class="container">
    <h2>Audits and Reporting</h2>

    <div class="search-container">
      <div class="search-wrapper">
        <input type="text" id="search" placeholder="Search Employee ID or Name" onkeyup="liveSearch()" value="<?= htmlspecialchars($search) ?>">
      </div>
    </div>

    <div class="table-container">
      <table>
        <thead>
          <tr>
            <th>Employee ID</th>
            <th>Employee Name</th>
            <th>Date</th>
            <th>Time</th>
            <th>Status</th>
            <th>Module</th>
          </tr>
        </thead>
        <tbody id="table-body">
          <?php renderRows($result); ?>
        </tbody>
      </table>
    </div>
  </div>
  </div>
</body>
</html>

<?php $conn->close(); ?>