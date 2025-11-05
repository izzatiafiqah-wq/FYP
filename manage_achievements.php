<?php
session_start();
require_once 'db.php';

// Redirect if not logged in as admin
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

$user = $_SESSION['user'];
$message = "";

// Get all achievements with athlete names
try {
    $stmt = $pdo->query('
        SELECT 
            aa.*,
            u.full_name as athlete_name,
            u.id as athlete_user_id,
            t.name as tournament_name
        FROM athlete_achievements aa 
        LEFT JOIN users u ON aa.athlete_id = u.id
        LEFT JOIN tournaments t ON aa.tournament_id = t.id
        ORDER BY aa.achievement_date DESC, aa.created_at DESC
    ');
    $achievements = $stmt->fetchAll();
    
    $totalAchievements = count($achievements);
    
    // Get all athletes for dropdown
    $athletes_stmt = $pdo->query("
        SELECT id, full_name 
        FROM users 
        WHERE role = 'athlete' 
        ORDER BY full_name ASC
    ");
    $athletes = $athletes_stmt->fetchAll();
    
    // Get all tournaments for dropdown
    $tournaments_stmt = $pdo->query("
        SELECT id, name 
        FROM tournaments 
        ORDER BY name ASC
    ");
    $tournaments = $tournaments_stmt->fetchAll();
    
} catch (Exception $e) {
    error_log("Achievements query error: " . $e->getMessage());
    $achievements = [];
    $totalAchievements = 0;
    $athletes = [];
    $tournaments = [];
}

// Process form actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Add new achievement
    if (isset($_POST['add_achievement'])) {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $achievement_date = $_POST['achievement_date'] ?? date('Y-m-d');
        $athlete_id = intval($_POST['athlete_id'] ?? 0);
        $tournament_id = intval($_POST['tournament_id'] ?? 0);
        $achievement_type = trim($_POST['achievement_type'] ?? 'gold');
        $certificate_path = trim($_POST['certificate_path'] ?? '');
        
        if (!$title) {
            $message = "❌ Achievement title is required.";
        } else if (!$athlete_id) {
            $message = "❌ Please select an athlete.";
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO athlete_achievements 
                    (title, description, achievement_date, athlete_id, tournament_id, achievement_type, certificate_path) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $title, 
                    $description, 
                    $achievement_date, 
                    $athlete_id, 
                    $tournament_id ?: null, 
                    $achievement_type, 
                    $certificate_path
                ]);
                $message = "✅ Achievement added successfully!";
                
                // Refresh page
                header("Location: manage_achievements.php");
                exit;
            } catch (Exception $e) {
                $message = "❌ Failed to add achievement: " . htmlspecialchars($e->getMessage());
            }
        }
    }
    
    // Update achievement
    if (isset($_POST['update_achievement'])) {
        $id = intval($_POST['id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $achievement_date = $_POST['achievement_date'] ?? date('Y-m-d');
        $athlete_id = intval($_POST['athlete_id'] ?? 0);
        $tournament_id = intval($_POST['tournament_id'] ?? 0);
        $achievement_type = trim($_POST['achievement_type'] ?? 'gold');
        $certificate_path = trim($_POST['certificate_path'] ?? '');
        
        if (!$title) {
            $message = "❌ Achievement title is required.";
        } else if (!$id) {
            $message = "❌ Invalid achievement ID.";
        } else if (!$athlete_id) {
            $message = "❌ Please select an athlete.";
        } else {
            try {
                $stmt = $pdo->prepare("
                    UPDATE athlete_achievements 
                    SET title = ?, description = ?, achievement_date = ?, athlete_id = ?, 
                        tournament_id = ?, achievement_type = ?, certificate_path = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $title, 
                    $description, 
                    $achievement_date, 
                    $athlete_id, 
                    $tournament_id ?: null, 
                    $achievement_type, 
                    $certificate_path, 
                    $id
                ]);
                $message = "✅ Achievement updated successfully!";
                
                // Refresh page
                header("Location: manage_achievements.php");
                exit;
            } catch (Exception $e) {
                $message = "❌ Failed to update achievement: " . htmlspecialchars($e->getMessage());
            }
        }
    }
    
    // Delete achievement
    if (isset($_POST['delete_achievement'])) {
        $id = intval($_POST['id'] ?? 0);
        
        if ($id) {
            try {
                $stmt = $pdo->prepare("DELETE FROM athlete_achievements WHERE id = ?");
                $stmt->execute([$id]);
                $message = "✅ Achievement deleted successfully!";
                
                // Refresh page
                header("Location: manage_achievements.php");
                exit;
            } catch (Exception $e) {
                $message = "❌ Failed to delete achievement: " . htmlspecialchars($e->getMessage());
            }
        }
    }
}

// Get achievement for editing if provided
$edit_achievement = null;
if (isset($_GET['edit'])) {
    try {
        $stmt = $pdo->prepare("
            SELECT aa.*, u.full_name as athlete_name, t.name as tournament_name
            FROM athlete_achievements aa 
            LEFT JOIN users u ON aa.athlete_id = u.id 
            LEFT JOIN tournaments t ON aa.tournament_id = t.id
            WHERE aa.id = ?
        ");
        $stmt->execute([$_GET['edit']]);
        $edit_achievement = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        error_log("Edit achievement error: " . $e->getMessage());
        $message = "❌ Error loading achievement for editing.";
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Manage Achievements - PSSPGM GETAS</title>
  <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&family=Open+Sans:wght@400;500;600&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    :root {
      --primary: #8B4513;
      --primary-dark: #654321;
      --light: #f5f1e8;
      --border: #d6c7b4;
      --text: #5d4037;
      --text-light: #8d6e63;
      --white: #ffffff;
      --shadow: 0 4px 6px -1px rgba(139, 69, 19, 0.1);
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
      background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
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

    /* Content Cards */
    .content-card {
      background: var(--white);
      border-radius: 12px;
      padding: 30px;
      box-shadow: var(--shadow);
      border: 1px solid var(--border);
      margin-bottom: 30px;
    }

    .card-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 25px;
      padding-bottom: 20px;
      border-bottom: 2px solid var(--border);
    }

    .card-title {
      font-size: 1.5rem;
      font-weight: bold;
      color: var(--text);
    }

    /* Forms */
    .form-group {
      margin-bottom: 20px;
    }

    .form-group label {
      display: block;
      font-weight: 600;
      margin-bottom: 8px;
      color: var(--text);
    }

    .form-control {
      width: 100%;
      padding: 12px 16px;
      border: 1px solid var(--border);
      border-radius: 8px;
      font-size: 14px;
      box-sizing: border-box;
      background: var(--light);
      color: var(--text);
    }

    .form-control:focus {
      outline: none;
      border-color: var(--primary);
      background: var(--white);
    }

    .form-row {
      display: grid;
      grid-template-columns: 1fr 1fr;
      gap: 20px;
    }

    /* Buttons */
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 12px 24px;
      background: var(--primary);
      color: var(--white);
      text-decoration: none;
      border-radius: 8px;
      font-weight: 500;
      transition: all 0.3s ease;
      border: none;
      cursor: pointer;
      font-size: 14px;
    }
    
    .btn:hover {
      background: var(--primary-dark);
      transform: translateY(-1px);
    }
    
    .btn-success {
      background: #27ae60;
    }
    
    .btn-success:hover {
      background: #219a52;
    }
    
    .btn-danger {
      background: #e74c3c;
    }
    
    .btn-danger:hover {
      background: #c0392b;
    }
    
    .btn-warning {
      background: #f39c12;
    }
    
    .btn-warning:hover {
      background: #e67e22;
    }
    
    .btn-outline {
      background: transparent;
      border: 1px solid var(--primary);
      color: var(--primary);
    }
    
    .btn-outline:hover {
      background: var(--primary);
      color: var(--white);
    }

    .btn-sm {
      padding: 8px 16px;
      font-size: 12px;
    }

    /* Medal Badges */
    .medal-badge {
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: 4px;
    }

    .medal-gold {
      background: linear-gradient(135deg, #FFD700, #FFA500);
      color: #7c5800;
      border: 1px solid #FFA500;
    }

    .medal-silver {
      background: linear-gradient(135deg, #C0C0C0, #A0A0A0);
      color: #505050;
      border: 1px solid #A0A0A0;
    }

    .medal-bronze {
      background: linear-gradient(135deg, #CD7F32, #A66921);
      color: #5c3b10;
      border: 1px solid #A66921;
    }

    .medal-participation {
      background: linear-gradient(135deg, #6c757d, #495057);
      color: white;
      border: 1px solid #495057;
    }

    /* Table */
    .table-container {
      overflow-x: auto;
      margin-bottom: 20px;
      border-radius: 8px;
      box-shadow: var(--shadow);
    }

    .achievements-table {
      width: 100%;
      border-collapse: collapse;
      background: var(--white);
      border-radius: 8px;
    }

    .achievements-table thead {
      background: var(--primary);
    }

    .achievements-table th {
      padding: 16px 20px;
      text-align: left;
      color: var(--white);
      font-weight: 600;
      font-size: 0.9rem;
    }

    .achievements-table tbody tr {
      border-bottom: 1px solid var(--border);
    }

    .achievements-table tbody tr:hover {
      background: var(--light);
    }

    .achievements-table td {
      padding: 16px 20px;
      color: var(--text);
    }

    .achievement-title {
      font-weight: 600;
      color: var(--text);
    }

    .tournament-badge {
      padding: 4px 8px;
      background: var(--light);
      border-radius: 6px;
      font-size: 0.8rem;
      font-weight: 500;
      color: var(--text-light);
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
      background: #fef2f2;
      color: #dc2626;
      border: 1px solid #fecaca;
    }
    
    .message.success {
      background: #f0fdf4;
      color: #16a34a;
      border: 1px solid #bbf7d0;
    }

    /* Modal */
    .modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0,0,0,0.5);
      z-index: 2000;
      align-items: center;
      justify-content: center;
    }

    .modal.show {
      display: flex;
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
        padding: 30px;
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
      
      .dashboard-header {
        padding: 30px 20px;
        margin: 80px 0 20px;
      }
      
      .welcome-message {
        font-size: 1.5rem;
      }
      
      .form-row {
        grid-template-columns: 1fr;
      }
      
      .achievements-table {
        display: block;
        overflow-x: auto;
      }
      
      .card-header {
        flex-direction: column;
        gap: 15px;
        align-items: flex-start;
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
        <a href="admin_dashboard.php" class="nav-link">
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
        <a href="manage_achievements.php" class="nav-link active">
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
        <i class="fas fa-trophy"></i> Achievements Management
      </div>
      <div>Total Achievements: <?php echo $totalAchievements; ?></div>
    </div>

    <?php if(!empty($message)): ?>
      <div class="message <?php echo strpos($message, '❌') !== false ? 'error' : 'success'; ?>">
        <?php echo htmlspecialchars($message); ?>
      </div>
    <?php endif; ?>

    <!-- Add Achievement Form -->
    <div class="content-card">
      <div class="card-header">
        <h2 class="card-title"><i class="fas fa-plus"></i> Add New Achievement</h2>
      </div>
      
      <form method="post">
        <input type="hidden" name="add_achievement" value="1">
        
        <div class="form-row">
          <div class="form-group">
            <label for="title"><i class="fas fa-heading"></i> Achievement Title *</label>
            <input type="text" id="title" name="title" class="form-control" required 
                   value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>"
                   placeholder="e.g., National Championship Winner">
          </div>
          
          <div class="form-group">
            <label for="achievement_date"><i class="fas fa-calendar"></i> Achievement Date *</label>
            <input type="date" id="achievement_date" name="achievement_date" class="form-control" required 
                   value="<?php echo htmlspecialchars($_POST['achievement_date'] ?? date('Y-m-d')); ?>">
          </div>
        </div>

        <div class="form-row">
          <div class="form-group">
            <label for="athlete_id"><i class="fas fa-user"></i> Athlete *</label>
            <select id="athlete_id" name="athlete_id" class="form-control" required>
              <option value="">Select Athlete</option>
              <?php foreach ($athletes as $athlete): ?>
                <option value="<?php echo $athlete['id']; ?>" 
                  <?php echo ($_POST['athlete_id'] ?? '') == $athlete['id'] ? 'selected' : ''; ?>>
                  <?php echo htmlspecialchars($athlete['full_name']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          
          <div class="form-group">
            <label for="achievement_type"><i class="fas fa-medal"></i> Achievement Type *</label>
            <select id="achievement_type" name="achievement_type" class="form-control" required>
              <option value="gold" <?php echo ($_POST['achievement_type'] ?? '') == 'gold' ? 'selected' : ''; ?>>🥇 Gold</option>
              <option value="silver" <?php echo ($_POST['achievement_type'] ?? '') == 'silver' ? 'selected' : ''; ?>>🥈 Silver</option>
              <option value="bronze" <?php echo ($_POST['achievement_type'] ?? '') == 'bronze' ? 'selected' : ''; ?>>🥉 Bronze</option>
              <option value="participation" <?php echo ($_POST['achievement_type'] ?? '') == 'participation' ? 'selected' : ''; ?>>🎖️ Participation</option>
            </select>
          </div>
        </div>
        
        <div class="form-group">
          <label for="tournament_id"><i class="fas fa-flag"></i> Tournament</label>
          <select id="tournament_id" name="tournament_id" class="form-control">
            <option value="">Select Tournament (Optional)</option>
            <?php foreach ($tournaments as $tournament): ?>
              <option value="<?php echo $tournament['id']; ?>" 
                <?php echo ($_POST['tournament_id'] ?? '') == $tournament['id'] ? 'selected' : ''; ?>>
                <?php echo htmlspecialchars($tournament['name']); ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        
        <div class="form-group">
          <label for="description"><i class="fas fa-align-left"></i> Description</label>
          <textarea id="description" name="description" class="form-control" rows="3" 
                    placeholder="Brief description of the achievement"><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
        </div>
        
        <div class="form-group">
          <label for="certificate_path"><i class="fas fa-file-certificate"></i> Certificate Path (Optional)</label>
          <input type="text" id="certificate_path" name="certificate_path" class="form-control" 
                 value="<?php echo htmlspecialchars($_POST['certificate_path'] ?? ''); ?>"
                 placeholder="e.g., /certificates/john_doe_gold_2024.pdf">
        </div>

        <div class="form-group">
          <button type="submit" class="btn" style="width: 100%;">
            <i class="fas fa-plus"></i> Add Achievement
          </button>
        </div>
      </form>
    </div>

    <!-- Achievements List -->
    <div class="content-card">
      <div class="card-header">
        <h2 class="card-title"><i class="fas fa-trophy"></i> Achievements List</h2>
        <a href="admin_dashboard.php" class="btn btn-outline">
          <i class="fas fa-arrow-left"></i> Back to Dashboard
        </a>
      </div>

      <?php if (!empty($achievements)): ?>
        <div class="table-container">
          <table class="achievements-table">
            <thead>
              <tr>
                <th>Achievement Details</th>
                <th>Athlete</th>
                <th>Medal</th>
                <th>Date</th>
                <th>Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($achievements as $achievement): ?>
                <tr>
                  <td>
                    <div class="achievement-title"><?php echo htmlspecialchars($achievement['title']); ?></div>
                    <?php if (!empty($achievement['tournament_name'])): ?>
                      <div style="font-size: 0.9rem; color: var(--primary); margin-top: 5px;">
                        <i class="fas fa-flag"></i> <?php echo htmlspecialchars($achievement['tournament_name']); ?>
                      </div>
                    <?php endif; ?>
                    <?php if (!empty($achievement['description'])): ?>
                      <div style="font-size: 0.9rem; color: var(--text-light); margin-top: 5px;">
                        <?php echo htmlspecialchars($achievement['description']); ?>
                      </div>
                    <?php endif; ?>
                    <?php if (!empty($achievement['certificate_path'])): ?>
                      <div style="font-size: 0.8rem; color: var(--text-light); margin-top: 5px;">
                        <i class="fas fa-file-certificate"></i> Certificate: <?php echo htmlspecialchars($achievement['certificate_path']); ?>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php if (!empty($achievement['athlete_name'])): ?>
                      <div style="font-weight: 600; color: var(--primary);">
                        <i class="fas fa-user"></i> <?php echo htmlspecialchars($achievement['athlete_name']); ?>
                      </div>
                    <?php else: ?>
                      <span style="color: var(--text-light); font-style: italic;">No athlete assigned</span>
                    <?php endif; ?>
                  </td>
                  <td>
                    <?php 
                    $medal_class = 'medal-' . $achievement['achievement_type'];
                    $medal_icon = '';
                    switch($achievement['achievement_type']) {
                        case 'gold': $medal_icon = '🥇'; break;
                        case 'silver': $medal_icon = '🥈'; break;
                        case 'bronze': $medal_icon = '🥉'; break;
                        case 'participation': $medal_icon = '🎖️'; break;
                        default: $medal_icon = '🎖️';
                    }
                    ?>
                    <span class="medal-badge <?php echo $medal_class; ?>">
                      <?php echo $medal_icon . ' ' . ucfirst($achievement['achievement_type']); ?>
                    </span>
                  </td>
                  <td><?php echo date('M j, Y', strtotime($achievement['achievement_date'])); ?></td>
                  <td>
                    <div style="display: flex; gap: 8px;">
                      <a href="?edit=<?php echo $achievement['id']; ?>" class="btn btn-warning btn-sm">
                        <i class="fas fa-edit"></i> Edit
                      </a>
                      <form method="post" style="display: inline;">
                        <input type="hidden" name="id" value="<?php echo $achievement['id']; ?>">
                        <button type="submit" name="delete_achievement" class="btn btn-danger btn-sm" 
                                onclick="return confirm('Are you sure you want to delete this achievement?')">
                          <i class="fas fa-trash"></i> Delete
                        </button>
                      </form>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php else: ?>
        <div style="text-align: center; padding: 60px 20px; color: var(--text-light);">
          <i class="fas fa-trophy" style="font-size: 3rem; margin-bottom: 15px; opacity: 0.5;"></i>
          <h3>No Achievements Found</h3>
          <p>Start by adding the first achievement to showcase your team's accomplishments!</p>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Edit Achievement Form (shown when editing) -->
  <?php if ($edit_achievement): ?>
    <div class="modal show" id="editAchievementModal">
      <div class="content-card" style="width: 90%; max-width: 500px; max-height: 90vh; overflow-y: auto;">
        <div class="card-header">
          <h2 class="card-title">Edit Achievement</h2>
          <a href="manage_achievements.php" class="btn btn-outline btn-sm">
            <i class="fas fa-times"></i>
          </a>
        </div>
        <form method="post">
          <input type="hidden" name="update_achievement" value="1">
          <input type="hidden" name="id" value="<?php echo $edit_achievement['id']; ?>">
          
          <div class="form-group">
            <label for="edit_title">Achievement Title *</label>
            <input type="text" id="edit_title" name="title" class="form-control" required 
                   value="<?php echo htmlspecialchars($edit_achievement['title']); ?>">
          </div>
          
          <div class="form-group">
            <label for="edit_achievement_date">Achievement Date *</label>
            <input type="date" id="edit_achievement_date" name="achievement_date" class="form-control" required 
                   value="<?php echo $edit_achievement['achievement_date']; ?>">
          </div>

          <div class="form-group">
            <label for="edit_athlete_id">Athlete *</label>
            <select id="edit_athlete_id" name="athlete_id" class="form-control" required>
              <option value="">Select Athlete</option>
              <?php foreach ($athletes as $athlete): ?>
                <option value="<?php echo $athlete['id']; ?>" 
                  <?php echo $edit_achievement['athlete_id'] == $athlete['id'] ? 'selected' : ''; ?>>
                  <?php echo htmlspecialchars($athlete['full_name']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>

          <div class="form-group">
            <label for="edit_achievement_type">Achievement Type *</label>
            <select id="edit_achievement_type" name="achievement_type" class="form-control" required>
              <option value="gold" <?php echo $edit_achievement['achievement_type'] == 'gold' ? 'selected' : ''; ?>>🥇 Gold</option>
              <option value="silver" <?php echo $edit_achievement['achievement_type'] == 'silver' ? 'selected' : ''; ?>>🥈 Silver</option>
              <option value="bronze" <?php echo $edit_achievement['achievement_type'] == 'bronze' ? 'selected' : ''; ?>>🥉 Bronze</option>
              <option value="participation" <?php echo $edit_achievement['achievement_type'] == 'participation' ? 'selected' : ''; ?>>🎖️ Participation</option>
            </select>
          </div>

          <div class="form-group">
            <label for="edit_tournament_id">Tournament</label>
            <select id="edit_tournament_id" name="tournament_id" class="form-control">
              <option value="">Select Tournament (Optional)</option>
              <?php foreach ($tournaments as $tournament): ?>
                <option value="<?php echo $tournament['id']; ?>" 
                  <?php echo $edit_achievement['tournament_id'] == $tournament['id'] ? 'selected' : ''; ?>>
                  <?php echo htmlspecialchars($tournament['name']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          
          <div class="form-group">
            <label for="edit_description">Description</label>
            <textarea id="edit_description" name="description" class="form-control" rows="3"><?php echo htmlspecialchars($edit_achievement['description']); ?></textarea>
          </div>
          
          <div class="form-group">
            <label for="edit_certificate_path">Certificate Path</label>
            <input type="text" id="edit_certificate_path" name="certificate_path" class="form-control" 
                   value="<?php echo htmlspecialchars($edit_achievement['certificate_path'] ?? ''); ?>">
          </div>

          <div style="display: flex; gap: 10px; margin-top: 20px;">
            <a href="manage_achievements.php" class="btn btn-outline" style="flex: 1;">
              Cancel
            </a>
            <button type="submit" class="btn" style="flex: 1;">
              Update Achievement
            </button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <!-- Footer -->
  <footer class="footer">
    <div class="container">
      <p>&copy; <?php echo date('Y'); ?> PSSPGM GETAS Management System</p>
      <p style="margin-top: 10px; font-size: 0.9rem;">
        Total Achievements: <?php echo $totalAchievements; ?> | 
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

      // Auto-show edit modal if editing
      <?php if ($edit_achievement): ?>
        const editModal = document.getElementById('editAchievementModal');
        if (editModal) {
          editModal.classList.add('show');
        }
      <?php endif; ?>
    });
  </script>
</body>
</html>