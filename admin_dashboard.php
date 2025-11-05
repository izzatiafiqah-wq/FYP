<?php
// Include database connection
require_once 'db.php';

// Initialize variables
$search = $_GET['search'] ?? '';
$message = '';
$athletes = [];
$totalAthletes = 0;

try {
    // Get database connection
    $pdo = getDBConnection();
    
    // Build query for users table where role is 'athlete'
    $sql = "SELECT 
                id,
                full_name,
                email,
                phone,
                address,
                role,
                ic_number,
                gender,
                date_of_birth,
                status,
                created_at,
                updated_at,
                TIMESTAMPDIFF(YEAR, date_of_birth, CURDATE()) as age
            FROM users 
            WHERE role = 'athlete'";
    $params = [];
    
    if (!empty($search)) {
        $sql .= " AND (full_name LIKE ? OR ic_number LIKE ? OR phone LIKE ? OR email LIKE ?)";
        $searchTerm = "%$search%";
        $params = [$searchTerm, $searchTerm, $searchTerm, $searchTerm];
    }
    
    $sql .= " ORDER BY full_name ASC";
    
    // Prepare and execute query
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $athletes = $stmt->fetchAll();
    
    // Get total count
    $countSql = "SELECT COUNT(*) as total FROM users WHERE role = 'athlete'";
    if (!empty($search)) {
        $countSql .= " AND (full_name LIKE ? OR ic_number LIKE ? OR phone LIKE ? OR email LIKE ?)";
    }
    
    $countStmt = $pdo->prepare($countSql);
    if (!empty($search)) {
        $countStmt->execute([$searchTerm, $searchTerm, $searchTerm, $searchTerm]);
    } else {
        $countStmt->execute();
    }
    
    $totalResult = $countStmt->fetch();
    $totalAthletes = $totalResult['total'];
    
    // Handle Excel Export
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_excel'])) {
        exportToExcel($pdo, $search);
        exit;
    }
    
} catch (PDOException $e) {
    $message = "❌ Database error: " . $e->getMessage();
    error_log("Athlete List Error: " . $e->getMessage());
}

// Function to export to Excel
function exportToExcel($pdo, $search = '') {
    try {
        // Build query for export
        $sql = "SELECT 
                    full_name,
                    email,
                    phone,
                    ic_number,
                    gender,
                    date_of_birth,
                    TIMESTAMPDIFF(YEAR, date_of_birth, CURDATE()) as age,
                    address,
                    status,
                    created_at
                FROM users 
                WHERE role = 'athlete'";
        
        $params = [];
        if (!empty($search)) {
            $sql .= " AND (full_name LIKE ? OR ic_number LIKE ? OR phone LIKE ? OR email LIKE ?)";
            $searchTerm = "%$search%";
            $params = [$searchTerm, $searchTerm, $searchTerm, $searchTerm];
        }
        
        $sql .= " ORDER BY full_name ASC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $athletes = $stmt->fetchAll();
        
        // Set headers for Excel download
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="athletes_list_' . date('Y-m-d') . '.xls"');
        header('Cache-Control: max-age=0');
        
        // Excel content
        echo "No\tFull Name\tIC Number\tGender\tDate of Birth\tAge\tEmail\tPhone\tAddress\tStatus\tRegistration Date\n";
        
        $counter = 1;
        foreach ($athletes as $athlete) {
            echo $counter . "\t";
            echo ($athlete['full_name'] ?? 'N/A') . "\t";
            echo ($athlete['ic_number'] ?? 'N/A') . "\t";
            echo ($athlete['gender'] ?? 'N/A') . "\t";
            echo ($athlete['date_of_birth'] ?? 'N/A') . "\t";
            echo ($athlete['age'] ?? 'N/A') . "\t";
            echo ($athlete['email'] ?? 'N/A') . "\t";
            echo ($athlete['phone'] ?? 'N/A') . "\t";
            echo ($athlete['address'] ?? 'N/A') . "\t";
            echo ($athlete['status'] ?? 'N/A') . "\t";
            echo ($athlete['created_at'] ?? 'N/A') . "\n";
            $counter++;
        }
        
    } catch (PDOException $e) {
        error_log("Excel Export Error: " . $e->getMessage());
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Athlete List - PSSPGM GETAS</title>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&family=Open+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    :root {
      --primary: #87CEEB;
      --primary-dark: #5DADE2;
      --secondary: #3498DB;
      --light: #F0F8FF;
      --border: #B3E5FC;
      --text: #2C3E50;
      --text-light: #7F8C8D;
      --white: #FFFFFF;
      --shadow: 0 4px 6px -1px rgba(135, 206, 235, 0.1);
      --success: #27ae60;
      --success-dark: #219a52;
      --warning: #f39c12;
      --danger: #e74c3c;
    }
    
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }
    
    body {
      font-family: 'Open Sans', sans-serif;
      background: var(--light);
      color: var(--text);
      min-height: 100vh;
    }
    
    .container {
      max-width: 1200px;
      margin: 0 auto;
      padding: 0 20px;
    }

    /* Navigation - Payment Style */
    .nav {
      background: #2c3e50;
      padding: 1rem 0;
      box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
      margin-bottom: 30px;
      position: fixed;
      width: 100%;
      top: 0;
      z-index: 1000;
    }
    
    .nav-container {
      max-width: 1400px;
      margin: 0 auto;
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 0 30px;
    }
    
    .logo {
      color: white;
      font-size: 1.5rem;
      font-weight: bold;
      display: flex;
      align-items: center;
      gap: 10px;
      text-decoration: none;
    }
    
    .logo i {
      color: #e74c3c;
    }
    
    .nav-menu {
      display: flex;
      gap: 10px;
      align-items: center;
    }
    
    .nav-link {
      color: white;
      text-decoration: none;
      padding: 10px 20px;
      border-radius: 25px;
      transition: all 0.3s ease;
      font-size: 0.9rem;
      font-weight: 500;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    
    .nav-link:hover, .nav-link.active {
      background: linear-gradient(135deg, #e74c3c, #c0392b);
      color: white;
      transform: translateY(-2px);
      box-shadow: 0 5px 15px rgba(231, 76, 60, 0.3);
    }

    .nav-link.logout {
      background: #95a5a6;
      color: white;
    }

    .nav-link.logout:hover {
      background: #7f8c8d;
      transform: translateY(-2px);
    }

    .mobile-toggle {
      display: none;
      background: none;
      border: none;
      color: white;
      font-size: 1.5rem;
      cursor: pointer;
    }

    /* Header */
    .dashboard-header {
      background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
      color: var(--white);
      padding: 40px;
      border-radius: 12px;
      margin: 100px 0 30px;
      text-align: center;
    }
    
    .welcome-message {
      font-size: 2rem;
      margin-bottom: 10px;
    }

    /* Athlete List */
    .athlete-list-container {
      background: var(--white);
      border-radius: 12px;
      padding: 30px;
      box-shadow: var(--shadow);
      border: 1px solid var(--border);
      margin-bottom: 40px;
    }

    .list-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 25px;
      padding-bottom: 20px;
      border-bottom: 2px solid var(--border);
    }

    .list-title {
      font-size: 1.5rem;
      font-weight: bold;
      color: var(--text);
    }

    .list-actions {
      display: flex;
      gap: 15px;
      align-items: center;
    }

    .search-box {
      position: relative;
      width: 300px;
    }

    .search-box input {
      width: 100%;
      padding: 10px 16px 10px 40px;
      border: 1px solid var(--border);
      border-radius: 8px;
      font-size: 14px;
      background: var(--light);
    }

    .search-icon {
      position: absolute;
      left: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: var(--text-light);
    }

    /* Buttons */
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 10px 20px;
      color: var(--text);
      text-decoration: none;
      border-radius: 8px;
      font-weight: 500;
      transition: all 0.3s ease;
      border: none;
      cursor: pointer;
      font-size: 14px;
    }
    
    .btn-primary {
      background: var(--primary);
    }
    
    .btn-primary:hover {
      background: var(--primary-dark);
      transform: translateY(-1px);
    }
    
    .btn-success {
      background: var(--success);
      color: white;
    }
    
    .btn-success:hover {
      background: var(--success-dark);
      transform: translateY(-1px);
    }

    /* Status Badges */
    .status-badge {
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 600;
      text-transform: capitalize;
    }
    
    .status-active {
      background: #d4edda;
      color: #155724;
    }
    
    .status-inactive {
      background: #fff3cd;
      color: #856404;
    }
    
    .status-suspended {
      background: #f8d7da;
      color: #721c24;
    }

    /* Athlete Table */
    .athlete-table {
      width: 100%;
      border-collapse: collapse;
      background: var(--white);
      border-radius: 8px;
      overflow: hidden;
    }

    .athlete-table thead {
      background: var(--primary);
    }

    .athlete-table th {
      padding: 16px 20px;
      text-align: left;
      color: var(--text);
      font-weight: 600;
      font-size: 0.9rem;
    }

    .athlete-table tbody tr {
      border-bottom: 1px solid var(--border);
    }

    .athlete-table tbody tr:hover {
      background: var(--light);
    }

    .athlete-table td {
      padding: 16px 20px;
      color: var(--text);
    }

    .athlete-name {
      font-weight: 600;
    }

    /* Footer */
    .footer {
      background: var(--white);
      color: var(--text-light);
      text-align: center;
      padding: 30px 0;
      margin-top: 40px;
      border-top: 1px solid var(--border);
    }

    /* Message Styles */
    .message {
      padding: 15px 20px;
      border-radius: 10px;
      margin-bottom: 25px;
      text-align: center;
      font-weight: 600;
    }
    
    .message.error {
      background-color: #FFEBEE;
      color: #C62828;
      border: 1px solid #FFCDD2;
    }
    
    .message.success {
      background-color: #E8F5E8;
      color: #2E7D32;
      border: 1px solid #C8E6C9;
    }

    /* Responsive */
    @media (max-width: 1024px) {
      .nav-menu {
        gap: 5px;
      }
      
      .nav-link {
        padding: 8px 15px;
        font-size: 0.85rem;
      }
    }

    @media (max-width: 768px) {
      .mobile-toggle {
        display: block;
      }
      
      .nav-menu {
        position: fixed;
        top: 80px;
        left: -100%;
        width: 80%;
        height: calc(100vh - 80px);
        background: #2c3e50;
        flex-direction: column;
        align-items: flex-start;
        padding: 20px;
        transition: all 0.3s ease;
        box-shadow: var(--shadow);
        z-index: 1000;
        gap: 0;
      }
      
      .nav-menu.active {
        left: 0;
      }
      
      .nav-link {
        padding: 12px 0;
        width: 100%;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: 0;
      }
      
      .list-header {
        flex-direction: column;
        gap: 15px;
        align-items: flex-start;
      }
      
      .list-actions {
        width: 100%;
        justify-content: space-between;
      }
      
      .search-box {
        width: 100%;
      }
      
      .athlete-table {
        display: block;
        overflow-x: auto;
      }
      
      .dashboard-header {
        padding: 30px 20px;
        margin: 80px 0 20px;
      }
      
      .welcome-message {
        font-size: 1.5rem;
      }
    }
  </style>
</head>
<body>
  <!-- Navigation - Payment Style -->
  <header class="nav">
    <div class="nav-container">
      <a href="index.php" class="logo">
        <i class="fas fa-shield-alt"></i>
        PSSPGM GETAS
      </a>
      
      <button class="mobile-toggle" id="mobileToggle">
        <i class="fas fa-bars"></i>
      </button>
      
      <nav class="nav-menu" id="navMenu">
        <a href="admin_dashboard.php" class="nav-link active">
          <i class="fas fa-tachometer-alt"></i> Dashboard
        </a>
        <a href="manage_athletes.php" class="nav-link">
          <i class="fas fa-users"></i> Athletes
        </a>
        <a href="manage_users.php" class="nav-link">
          <i class="fas fa-user-cog"></i> Users
        </a>
        <a href="manage_payments.php" class="nav-link">
          <i class="fas fa-credit-card"></i> Payments
        </a>
        <a href="manage_schedules.php" class="nav-link">
          <i class="fas fa-calendar-alt"></i> Schedules
        </a>
        <a href="manage_achievements.php" class="nav-link">
          <i class="fas fa-trophy"></i> Achievements
        </a>
        <a href="admin_settings.php" class="nav-link">
          <i class="fas fa-cogs"></i> Settings
        </a>
        <a href="logout.php" class="nav-link logout">
          <i class="fas fa-sign-out-alt"></i> Logout
        </a>
      </nav>
    </div>
  </header>

  <!-- Main Content -->
  <div class="container">
    <!-- Header -->
    <div class="dashboard-header">
      <div class="welcome-message">
        Athlete List - PSSPGM GETAS
      </div>
      <div>Total Athletes: <?php echo $totalAthletes; ?></div>
    </div>

    <?php if(!empty($message)): ?>
      <div class="message <?php echo strpos($message, '❌') !== false ? 'error' : 'success'; ?>">
        <?php echo htmlspecialchars($message); ?>
      </div>
    <?php endif; ?>

    <!-- Athlete List -->
    <div class="athlete-list-container">
      <div class="list-header">
        <h2 class="list-title">Athlete List</h2>
        <div class="list-actions">
          <form method="GET" class="search-box">
            <i class="fas fa-search search-icon"></i>
            <input type="text" name="search" value="<?php echo htmlspecialchars($search); ?>" placeholder="Search athletes...">
          </form>
          <form method="POST">
            <button type="submit" name="export_excel" class="btn btn-success">
              <i class="fas fa-file-excel"></i> Export to Excel
            </button>
          </form>
        </div>
      </div>

      <?php if (!empty($athletes)): ?>
        <table class="athlete-table" id="athleteTable">
          <thead>
            <tr>
              <th>No</th>
              <th>Name</th>
              <th>IC Number</th>
              <th>Gender</th>
              <th>Age</th>
              <th>Contact Number</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            <?php $counter = 1; ?>
            <?php foreach ($athletes as $athlete): ?>
              <tr>
                <td><?php echo $counter; ?></td>
                <td class="athlete-name"><?php echo htmlspecialchars($athlete['full_name']); ?></td>
                <td><?php echo htmlspecialchars($athlete['ic_number'] ?: 'N/A'); ?></td>
                <td><?php echo ucfirst($athlete['gender'] ?? 'N/A'); ?></td>
                <td><?php echo $athlete['age'] ?? 'N/A'; ?> years</td>
                <td><?php echo htmlspecialchars($athlete['phone'] ?: 'N/A'); ?></td>
                <td>
                  <span class="status-badge status-<?php echo $athlete['status'] ?? 'inactive'; ?>">
                    <?php echo ucfirst($athlete['status'] ?? 'inactive'); ?>
                  </span>
                </td>
              </tr>
              <?php $counter++; ?>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php else: ?>
        <div style="text-align: center; padding: 60px 20px; color: var(--text-light);">
          <i class="fas fa-users-slash" style="font-size: 3rem; margin-bottom: 15px; opacity: 0.5;"></i>
          <h3>No Athletes Found</h3>
          <p><?php echo !empty($search) ? 'No athletes match your search criteria.' : 'There are no registered athletes in the system yet.'; ?></p>
          <?php if (empty($search)): ?>
            <a href="register.php" class="btn btn-primary" style="margin-top: 15px; display: inline-block;">
              <i class="fas fa-user-plus"></i> Register First Athlete
            </a>
          <?php else: ?>
            <a href="?" class="btn btn-primary" style="margin-top: 15px; display: inline-block;">
              <i class="fas fa-times"></i> Clear Search
            </a>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Footer -->
  <footer class="footer">
    <div class="container">
      <p>&copy; <?php echo date('Y'); ?> PSSPGM GETAS Management System</p>
      <p style="margin-top: 10px; font-size: 0.9rem;">
        Total Athletes: <?php echo $totalAthletes; ?> | 
        Last Updated: <?php echo date('F j, Y'); ?>
      </p>
    </div>
  </footer>

  <script>
    // Mobile Navigation Toggle
    document.addEventListener('DOMContentLoaded', function() {
      const mobileToggle = document.getElementById('mobileToggle');
      const navMenu = document.getElementById('navMenu');

      mobileToggle.addEventListener('click', function() {
        navMenu.classList.toggle('active');
      });

      // Close mobile menu when clicking outside
      document.addEventListener('click', function(event) {
        if (!navMenu.contains(event.target) && !mobileToggle.contains(event.target) && navMenu.classList.contains('active')) {
          navMenu.classList.remove('active');
        }
      });

      // Auto-submit search form on input
      const searchInput = document.querySelector('input[name="search"]');
      
      if (searchInput) {
        searchInput.addEventListener('input', function() {
          this.form.submit();
        });
      }
    });
  </script>
</body>
</html>