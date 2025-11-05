<?php
session_start();
require_once 'db.php';

// Redirect jika belum login
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'athlete') {
    header("Location: login.php");
    exit;
}

$user = $_SESSION['user'];
$userId = $user['id'];

// Handle tournament registration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_tournament'])) {
    $tournamentId = $_POST['tournament_id'];
    
    try {
        // Check if already registered
        $stmt = $pdo->prepare("SELECT id FROM tournament_registrations WHERE tournament_id = ? AND athlete_id = ?");
        $stmt->execute([$tournamentId, $userId]);
        
        if (!$stmt->fetch()) {
            // Register the athlete
            $stmt = $pdo->prepare("INSERT INTO tournament_registrations (tournament_id, athlete_id, registration_date) VALUES (?, ?, NOW())");
            $stmt->execute([$tournamentId, $userId]);
            
            $_SESSION['success_message'] = "Successfully registered for the tournament!";
        } else {
            $_SESSION['error_message'] = "You are already registered for this tournament.";
        }
        
        header("Location: athlete_dashboard.php");
        exit;
    } catch (Exception $e) {
        error_log("Tournament registration error: " . $e->getMessage());
        $_SESSION['error_message'] = "Registration failed. Please try again.";
        header("Location: athlete_dashboard.php");
        exit;
    }
}

// Get athlete's comprehensive information
try {
    // Athlete profile and plans
    $stmt = $pdo->prepare("
        SELECT up.*, u.full_name, u.email, u.phone, u.address, u.profile_image,
               u.created_at as join_date
        FROM user_plans up 
        JOIN users u ON up.user_id = u.id 
        WHERE up.user_id = ?
    ");
    $stmt->execute([$userId]);
    $athleteInfo = $stmt->fetch();
    
    // Upcoming training schedules
    $stmt = $pdo->prepare("
        SELECT * FROM schedules 
        WHERE schedule_date >= CURDATE() 
        AND status = 'active'
        ORDER BY schedule_date ASC 
        LIMIT 4
    ");
    $stmt->execute();
    $upcomingSchedules = $stmt->fetchAll();
    
    // Recent achievements
    $stmt = $pdo->prepare("
        SELECT * FROM athlete_achievements 
        WHERE athlete_id = ? 
        ORDER BY date_achieved DESC 
        LIMIT 3
    ");
    $stmt->execute([$userId]);
    $achievements = $stmt->fetchAll();
    
    // Payment status
    $stmt = $pdo->prepare("
        SELECT status, COUNT(*) as count 
        FROM payments 
        WHERE user_id = ? 
        GROUP BY status
    ");
    $stmt->execute([$userId]);
    $paymentStats = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    
    // Available tournaments with registration status
    $stmt = $pdo->prepare("
        SELECT t.*, 
               CASE WHEN tr.id IS NOT NULL THEN 'registered' 
                    ELSE 'available' 
               END as registration_status,
               DATEDIFF(t.registration_deadline, CURDATE()) as days_remaining
        FROM tournaments t
        LEFT JOIN tournament_registrations tr ON t.id = tr.tournament_id AND tr.athlete_id = ?
        WHERE t.status = 'active' AND t.registration_deadline >= CURDATE()
        ORDER BY t.start_date ASC 
        LIMIT 3
    ");
    $stmt->execute([$userId]);
    $tournaments = $stmt->fetchAll();
    
    // Training progress (mock data - you can replace with actual data)
    $trainingProgress = [
        'attendance' => 85,
        'workouts_completed' => 12,
        'goals_achieved' => 8,
        'consistency' => 78
    ];
    
    // Get workout stats for the month
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count 
        FROM workout_logs 
        WHERE user_id = ? 
        AND MONTH(workout_date) = MONTH(CURDATE()) 
        AND YEAR(workout_date) = YEAR(CURDATE())
    ");
    $stmt->execute([$userId]);
    $workoutResult = $stmt->fetch();
    $trainingProgress['workouts_completed'] = $workoutResult ? $workoutResult['count'] : 0;
    
} catch (Exception $e) {
    error_log("Dashboard query error: " . $e->getMessage());
    $athleteInfo = [];
    $upcomingSchedules = [];
    $achievements = [];
    $paymentStats = [];
    $tournaments = [];
    $trainingProgress = ['attendance' => 0, 'workouts_completed' => 0, 'goals_achieved' => 0, 'consistency' => 0];
}

// Determine active plans
$activePlans = [];
if ($athleteInfo) {
    if ($athleteInfo['plan_basic']) $activePlans[] = ['name' => 'Basic Training', 'color' => '#3B82F6'];
    if ($athleteInfo['plan_olahraga']) $activePlans[] = ['name' => 'Olahraga', 'color' => '#10B981'];
    if ($athleteInfo['plan_seni']) $activePlans[] = ['name' => 'Seni', 'color' => '#8B5CF6'];
}

// Calculate member duration
$joinDate = $athleteInfo['join_date'] ?? date('Y-m-d');
$memberDuration = date_diff(date_create($joinDate), date_create())->format('%y years, %m months');
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Athlete Dashboard - PSSPGM GETAS</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <style>
    :root {
      --primary: #6366F1;
      --primary-dark: #4F46E5;
      --primary-light: #818CF8;
      --secondary: #F59E0B;
      --success: #10B981;
      --warning: #F59E0B;
      --danger: #EF4444;
      --dark: #1F2937;
      --darker: #111827;
      --light: #F8FAFC;
      --gray: #6B7280;
      --gray-light: #9CA3AF;
      --gray-dark: #374151;
      --sidebar: #1E293B;
      --card-bg: #FFFFFF;
      --gradient-primary: linear-gradient(135deg, #667EEA 0%, #764BA2 100%);
      --gradient-white: linear-gradient(135deg, #FFFFFF 0%, #F8FAFC 100%);
      --shadow-sm: 0 2px 4px rgba(0,0,0,0.05);
      --shadow-md: 0 4px 6px rgba(0,0,0,0.07);
      --shadow-lg: 0 10px 25px rgba(0,0,0,0.1);
      --shadow-xl: 0 20px 50px rgba(0,0,0,0.15);
      --border-radius: 16px;
      --border-radius-sm: 8px;
      --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }

    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
      font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
    }

    body {
      background: #F8FAFC;
      min-height: 100vh;
      color: var(--dark);
      line-height: 1.6;
    }

    /* Clean White Design */
    .glass {
      background: #FFFFFF;
      backdrop-filter: blur(20px);
      border: 1px solid #E5E7EB;
      box-shadow: var(--shadow-lg);
    }

    /* Modern Navigation */
    .navbar {
      background: var(--sidebar);
      padding: 1rem 0;
      position: sticky;
      top: 0;
      z-index: 1000;
      border-bottom: 1px solid rgba(255,255,255,0.1);
    }
    
    .nav-container {
      max-width: 1400px;
      margin: 0 auto;
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 0 2rem;
    }
    
    .logo {
      color: white;
      font-size: 1.5rem;
      font-weight: 700;
      display: flex;
      align-items: center;
      gap: 0.75rem;
    }
    
    .logo-icon {
      background: var(--secondary);
      width: 40px;
      height: 40px;
      border-radius: 10px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.2rem;
    }
    
    .nav-menu {
      display: flex;
      gap: 0.5rem;
      align-items: center;
    }
    
    .nav-link {
      color: rgba(255,255,255,0.8);
      text-decoration: none;
      padding: 0.75rem 1.25rem;
      border-radius: 12px;
      transition: var(--transition);
      font-weight: 500;
      font-size: 0.9rem;
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }
    
    .nav-link:hover {
      background: rgba(255,255,255,0.1);
      color: white;
      transform: translateY(-1px);
    }
    
    .nav-link.active {
      background: var(--primary);
      color: white;
      box-shadow: 0 4px 12px rgba(99, 102, 241, 0.3);
    }

    /* Main Container */
    .container {
      max-width: 1400px;
      margin: 2rem auto;
      padding: 0 2rem;
    }

    /* Dashboard Header */
    .dashboard-header {
      background: var(--gradient-primary);
      color: white;
      padding: 3rem 2.5rem;
      border-radius: var(--border-radius);
      margin-bottom: 2rem;
      position: relative;
      overflow: hidden;
    }

    .dashboard-header::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 100" fill="%23ffffff" opacity="0.1"><polygon points="1000,100 1000,0 0,100"></polygon></svg>');
    }

    .welcome-section {
      display: flex;
      justify-content: space-between;
      align-items: center;
      position: relative;
    }

    .welcome-text h1 {
      font-size: 2.5rem;
      font-weight: 800;
      margin-bottom: 0.5rem;
      background: linear-gradient(135deg, #fff, #E0E7FF);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }

    .welcome-text p {
      font-size: 1.1rem;
      opacity: 0.9;
      font-weight: 500;
    }

    .profile-badge {
      background: rgba(255,255,255,0.2);
      padding: 1rem 1.5rem;
      border-radius: 16px;
      backdrop-filter: blur(10px);
      border: 1px solid rgba(255,255,255,0.3);
    }

    /* Stats Grid */
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      gap: 1.5rem;
      margin-bottom: 2rem;
    }

    .stat-card {
      background: var(--card-bg);
      border-radius: var(--border-radius);
      padding: 1.5rem;
      box-shadow: var(--shadow-lg);
      transition: var(--transition);
      position: relative;
      overflow: hidden;
      border: 1px solid #E5E7EB;
    }

    .stat-card::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 4px;
      background: var(--primary);
    }

    .stat-card:hover {
      transform: translateY(-8px);
      box-shadow: var(--shadow-xl);
    }

    .stat-card.success::before { background: var(--success); }
    .stat-card.warning::before { background: var(--warning); }
    .stat-card.danger::before { background: var(--danger); }

    .stat-content {
      display: flex;
      align-items: center;
      gap: 1rem;
    }

    .stat-icon {
      width: 60px;
      height: 60px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.5rem;
      background: var(--primary);
      color: white;
    }

    .stat-icon.success { background: var(--success); }
    .stat-icon.warning { background: var(--warning); }
    .stat-icon.danger { background: var(--danger); }

    .stat-info {
      flex: 1;
    }

    .stat-number {
      font-size: 2rem;
      font-weight: 800;
      color: var(--dark);
      line-height: 1;
      margin-bottom: 0.25rem;
    }

    .stat-label {
      color: var(--gray);
      font-weight: 600;
      font-size: 0.9rem;
    }

    /* Main Content Grid */
    .main-grid {
      display: grid;
      grid-template-columns: 2fr 1fr;
      gap: 2rem;
      margin-bottom: 2rem;
    }

    .dashboard-card {
      background: var(--card-bg);
      border-radius: var(--border-radius);
      padding: 2rem;
      box-shadow: var(--shadow-lg);
      border: 1px solid #E5E7EB;
      transition: var(--transition);
    }

    .dashboard-card:hover {
      transform: translateY(-5px);
      box-shadow: var(--shadow-xl);
    }

    .card-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
    }

    .card-title {
      font-size: 1.25rem;
      font-weight: 700;
      color: var(--dark);
      display: flex;
      align-items: center;
      gap: 0.75rem;
    }

    .card-title i {
      color: var(--primary);
    }

    /* Progress Bars */
    .progress-container {
      margin: 1.5rem 0;
    }

    .progress-item {
      margin-bottom: 1rem;
    }

    .progress-label {
      display: flex;
      justify-content: space-between;
      margin-bottom: 0.5rem;
      font-weight: 600;
      color: var(--dark);
    }

    .progress-bar {
      height: 8px;
      background: #F3F4F6;
      border-radius: 10px;
      overflow: hidden;
    }

    .progress-fill {
      height: 100%;
      border-radius: 10px;
      transition: width 1s ease-in-out;
    }

    /* Tournament Cards */
    .tournament-grid {
      display: grid;
      gap: 1rem;
    }

    .tournament-card {
      background: white;
      border-radius: 12px;
      padding: 1.5rem;
      border: 1px solid #E5E7EB;
      transition: var(--transition);
      position: relative;
    }

    .tournament-card:hover {
      border-color: var(--primary);
      transform: translateY(-3px);
      box-shadow: var(--shadow-md);
    }

    .tournament-header {
      display: flex;
      justify-content: space-between;
      align-items: flex-start;
      margin-bottom: 1rem;
    }

    .tournament-title {
      font-weight: 700;
      color: var(--dark);
      font-size: 1.1rem;
      margin-bottom: 0.5rem;
    }

    .tournament-badge {
      padding: 0.5rem 1rem;
      border-radius: 20px;
      font-size: 0.75rem;
      font-weight: 700;
      white-space: nowrap;
    }

    .badge-open { background: #D1FAE5; color: var(--success); }
    .badge-registered { background: #DBEAFE; color: var(--primary); }
    .badge-closing { background: #FEF3C7; color: var(--warning); }

    .tournament-meta {
      display: flex;
      gap: 1rem;
      color: var(--gray);
      font-size: 0.9rem;
      margin-bottom: 1rem;
      flex-wrap: wrap;
    }

    .tournament-actions {
      display: flex;
      gap: 0.75rem;
      margin-top: 1rem;
    }

    /* Schedule Items */
    .schedule-item {
      background: #F8FAFC;
      padding: 1.25rem;
      border-radius: 12px;
      margin-bottom: 1rem;
      border-left: 4px solid var(--primary);
      transition: var(--transition);
    }

    .schedule-item:hover {
      transform: translateX(5px);
      box-shadow: var(--shadow-md);
    }

    .schedule-title {
      font-weight: 700;
      color: var(--dark);
      margin-bottom: 0.5rem;
    }

    .schedule-time {
      color: var(--primary);
      font-weight: 600;
      margin-bottom: 0.25rem;
    }

    .schedule-location {
      color: var(--gray);
      font-size: 0.9rem;
    }

    /* Quick Actions */
    .quick-actions {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
      gap: 1rem;
      margin-top: 1.5rem;
    }

    .action-btn {
      background: white;
      border: 2px solid #E5E7EB;
      border-radius: 12px;
      padding: 1.25rem 1rem;
      text-align: center;
      text-decoration: none;
      color: var(--dark);
      transition: var(--transition);
      display: flex;
      flex-direction: column;
      align-items: center;
      gap: 0.75rem;
    }

    .action-btn:hover {
      border-color: var(--primary);
      transform: translateY(-3px);
      box-shadow: var(--shadow-md);
    }

    .action-icon {
      width: 50px;
      height: 50px;
      border-radius: 12px;
      background: var(--primary);
      color: white;
      display: flex;
      align-items: center;
      justify-content: center;
      font-size: 1.25rem;
    }

    .action-label {
      font-weight: 600;
      font-size: 0.9rem;
    }

    /* Buttons */
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      padding: 0.75rem 1.5rem;
      border: none;
      border-radius: 10px;
      font-weight: 600;
      text-decoration: none;
      cursor: pointer;
      transition: var(--transition);
      font-size: 0.9rem;
    }

    .btn-primary {
      background: var(--primary);
      color: white;
    }

    .btn-primary:hover {
      background: var(--primary-dark);
      transform: translateY(-2px);
      box-shadow: 0 6px 20px rgba(99, 102, 241, 0.3);
    }

    .btn-outline {
      background: transparent;
      border: 2px solid var(--primary);
      color: var(--primary);
    }

    .btn-outline:hover {
      background: var(--primary);
      color: white;
    }

    .btn-sm {
      padding: 0.5rem 1rem;
      font-size: 0.85rem;
    }

    .btn-success {
      background: var(--success);
      color: white;
    }

    .btn-success:hover {
      background: #0D9669;
    }

    /* Plan Badges */
    .plan-badge {
      display: inline-block;
      background: #EFF6FF;
      color: var(--primary);
      padding: 0.5rem 1rem;
      border-radius: 20px;
      font-size: 0.85rem;
      font-weight: 600;
      margin: 0.25rem;
      border: 1px solid rgba(99, 102, 241, 0.2);
    }

    /* Empty States */
    .empty-state {
      text-align: center;
      padding: 3rem 2rem;
      color: var(--gray);
    }

    .empty-state .icon {
      font-size: 3rem;
      margin-bottom: 1rem;
      opacity: 0.5;
    }

    /* Notification Messages */
    .notification {
      position: fixed;
      top: 20px;
      right: 20px;
      padding: 1rem 1.5rem;
      border-radius: 10px;
      color: white;
      font-weight: 600;
      z-index: 1100;
      box-shadow: var(--shadow-lg);
      display: flex;
      align-items: center;
      gap: 0.75rem;
      transform: translateX(120%);
      transition: transform 0.4s ease;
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

    /* Modal */
    .modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.6);
      z-index: 1200;
      align-items: center;
      justify-content: center;
    }

    .modal.show {
      display: flex;
    }

    .modal-content {
      background: white;
      border-radius: var(--border-radius);
      padding: 2rem;
      max-width: 500px;
      width: 90%;
      box-shadow: var(--shadow-xl);
      transform: scale(0.9);
      opacity: 0;
      transition: all 0.3s ease;
    }

    .modal.show .modal-content {
      transform: scale(1);
      opacity: 1;
    }

    .modal-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
    }

    .modal-title {
      font-size: 1.5rem;
      font-weight: 700;
      color: var(--dark);
    }

    .modal-close {
      background: none;
      border: none;
      font-size: 1.5rem;
      cursor: pointer;
      color: var(--gray);
    }

    .modal-close:hover {
      color: var(--dark);
    }

    /* Responsive Design */
    @media (max-width: 1024px) {
      .main-grid {
        grid-template-columns: 1fr;
      }
      
      .welcome-section {
        flex-direction: column;
        gap: 1.5rem;
        text-align: center;
      }
    }

    @media (max-width: 768px) {
      .container {
        padding: 0 1rem;
      }
      
      .nav-container {
        flex-direction: column;
        gap: 1rem;
        padding: 0 1rem;
      }
      
      .nav-menu {
        flex-wrap: wrap;
        justify-content: center;
      }
      
      .dashboard-header {
        padding: 2rem 1.5rem;
      }
      
      .welcome-text h1 {
        font-size: 2rem;
      }
      
      .stats-grid {
        grid-template-columns: 1fr;
      }
      
      .quick-actions {
        grid-template-columns: repeat(2, 1fr);
      }
    }

    @media (max-width: 480px) {
      .tournament-actions {
        flex-direction: column;
      }
      
      .quick-actions {
        grid-template-columns: 1fr;
      }
    }

    /* Animation Keyframes */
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

    .animate-fade-in {
      animation: fadeInUp 0.6s ease-out;
    }
  </style>
</head>
<body>
  <!-- Notification Messages -->
  <?php if (isset($_SESSION['success_message'])): ?>
    <div class="notification success" id="success-notification">
      <i class="fas fa-check-circle"></i>
      <span><?php echo $_SESSION['success_message']; ?></span>
    </div>
    <?php unset($_SESSION['success_message']); ?>
  <?php endif; ?>

  <?php if (isset($_SESSION['error_message'])): ?>
    <div class="notification error" id="error-notification">
      <i class="fas fa-exclamation-circle"></i>
      <span><?php echo $_SESSION['error_message']; ?></span>
    </div>
    <?php unset($_SESSION['error_message']); ?>
  <?php endif; ?>

  <!-- Tournament Registration Modal -->
  <div class="modal" id="tournament-modal">
    <div class="modal-content">
      <div class="modal-header">
        <h3 class="modal-title">Tournament Registration</h3>
        <button class="modal-close" id="modal-close">&times;</button>
      </div>
      <div id="modal-body">
        <!-- Content will be loaded here -->
      </div>
    </div>
  </div>

  <!-- Modern Navigation -->
  <header class="navbar">
    <div class="nav-container">
      <div class="logo">
        <div class="logo-icon">
          <i class="fas fa-dumbbell"></i>
        </div>
        PSSPGM GETAS
      </div>
      <nav class="nav-menu">
        <a href="athlete_dashboard.php" class="nav-link active"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
        <a href="profile.php" class="nav-link"><i class="fas fa-user"></i> Profile</a>
        <a href="schedules.php" class="nav-link"><i class="fas fa-calendar-alt"></i> Training</a>
        <a href="tournaments.php" class="nav-link"><i class="fas fa-trophy"></i> Tournaments</a>
        <a href="payments.php" class="nav-link"><i class="fas fa-credit-card"></i> Payments</a>
        <a href="logout.php" class="nav-link" style="background: var(--danger);"><i class="fas fa-sign-out-alt"></i> Logout</a>
      </nav>
    </div>
  </header>

  <!-- Main Content -->
  <div class="container">
    <!-- Dashboard Header -->
    <div class="dashboard-header glass animate-fade-in">
      <div class="welcome-section">
        <div class="welcome-text">
          <h1>Welcome back, <?php echo htmlspecialchars($user['full_name']); ?>! </h1>
          <p>Keep pushing your limits and achieving greatness!</p>
        </div>
        <div class="profile-badge">
          <div style="font-size: 0.9rem; opacity: 0.9;">Member since</div>
          <div style="font-weight: 700;"><?php echo date('F Y', strtotime($joinDate)); ?></div>
        </div>
      </div>
    </div>

    <!-- Stats Overview -->
    <div class="stats-grid">
      <div class="stat-card animate-fade-in" style="animation-delay: 0.1s;">
        <div class="stat-content">
          <div class="stat-icon">
            <i class="fas fa-dumbbell"></i>
          </div>
          <div class="stat-info">
            <div class="stat-number"><?php echo $trainingProgress['workouts_completed']; ?>/15</div>
            <div class="stat-label">Workouts This Month</div>
          </div>
        </div>
      </div>

      <div class="stat-card success animate-fade-in" style="animation-delay: 0.2s;">
        <div class="stat-content">
          <div class="stat-icon success">
            <i class="fas fa-trophy"></i>
          </div>
          <div class="stat-info">
            <div class="stat-number"><?php echo count($achievements); ?></div>
            <div class="stat-label">Achievements Earned</div>
          </div>
        </div>
      </div>

      <div class="stat-card warning animate-fade-in" style="animation-delay: 0.3s;">
        <div class="stat-content">
          <div class="stat-icon warning">
            <i class="fas fa-calendar-check"></i>
          </div>
          <div class="stat-info">
            <div class="stat-number"><?php echo count($upcomingSchedules); ?></div>
            <div class="stat-label">Upcoming Sessions</div>
          </div>
        </div>
      </div>

      <div class="stat-card danger animate-fade-in" style="animation-delay: 0.4s;">
        <div class="stat-content">
          <div class="stat-icon danger">
            <i class="fas fa-trophy"></i>
          </div>
          <div class="stat-info">
            <div class="stat-number"><?php echo count($tournaments); ?></div>
            <div class="stat-label">Open Tournaments</div>
          </div>
        </div>
      </div>
    </div>

    <!-- Main Content Grid -->
    <div class="main-grid">
      <!-- Left Column -->
      <div class="left-column">
        <!-- Training Progress -->
        <div class="dashboard-card animate-fade-in">
          <div class="card-header">
            <h3 class="card-title"><i class="fas fa-chart-line"></i> Training Progress</h3>
          </div>
          
          <div class="progress-container">
            <div class="progress-item">
              <div class="progress-label">
                <span>Attendance Rate</span>
                <span><?php echo $trainingProgress['attendance']; ?>%</span>
              </div>
              <div class="progress-bar">
                <div class="progress-fill" style="width: <?php echo $trainingProgress['attendance']; ?>%; background: var(--success);"></div>
              </div>
            </div>
            
            <div class="progress-item">
              <div class="progress-label">
                <span>Workout Consistency</span>
                <span><?php echo $trainingProgress['consistency']; ?>%</span>
              </div>
              <div class="progress-bar">
                <div class="progress-fill" style="width: <?php echo $trainingProgress['consistency']; ?>%; background: var(--primary);"></div>
              </div>
            </div>
            
            <div class="progress-item">
              <div class="progress-label">
                <span>Goals Achieved</span>
                <span><?php echo $trainingProgress['goals_achieved']; ?>/10</span>
              </div>
              <div class="progress-bar">
                <div class="progress-fill" style="width: <?php echo ($trainingProgress['goals_achieved'] / 10) * 100; ?>%; background: var(--warning);"></div>
              </div>
            </div>
          </div>
        </div>

        <!-- Available Tournaments -->
        <div class="dashboard-card animate-fade-in">
          <div class="card-header">
            <h3 class="card-title"><i class="fas fa-trophy"></i> Available Tournaments</h3>
            <a href="tournaments.php" class="btn btn-outline btn-sm">View All</a>
          </div>
          
          <?php if (!empty($tournaments)): ?>
            <div class="tournament-grid">
              <?php foreach ($tournaments as $tournament): ?>
                <div class="tournament-card">
                  <div class="tournament-header">
                    <div style="flex: 1;">
                      <div class="tournament-title"><?php echo htmlspecialchars($tournament['name']); ?></div>
                      <div class="tournament-meta">
                        <span><i class="fas fa-calendar"></i> <?php echo date('M j, Y', strtotime($tournament['start_date'])); ?></span>
                        <span><i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($tournament['venue']); ?></span>
                        <?php if ($tournament['days_remaining'] <= 7): ?>
                          <span style="color: var(--warning);"><i class="fas fa-clock"></i> <?php echo $tournament['days_remaining']; ?> days left</span>
                        <?php endif; ?>
                      </div>
                    </div>
                    <span class="tournament-badge <?php 
                      echo $tournament['registration_status'] === 'registered' ? 'badge-registered' : 
                          ($tournament['days_remaining'] <= 3 ? 'badge-closing' : 'badge-open'); 
                    ?>">
                      <?php echo $tournament['registration_status'] === 'registered' ? 'Registered' : 'Register Now'; ?>
                    </span>
                  </div>
                  
                  <p style="color: var(--gray); margin-bottom: 1rem; line-height: 1.5; font-size: 0.9rem;">
                    <?php echo htmlspecialchars($tournament['description'] ?: 'Join this exciting tournament and showcase your skills!'); ?>
                  </p>
                  
                  <div class="tournament-actions">
                    <?php if ($tournament['registration_status'] === 'registered'): ?>
                      <button class="btn btn-success btn-sm" disabled>
                        <i class="fas fa-check"></i> Registered
                      </button>
                    <?php else: ?>
                      <form method="POST" style="display: inline;">
                        <input type="hidden" name="register_tournament" value="1">
                        <input type="hidden" name="tournament_id" value="<?php echo $tournament['id']; ?>">
                        <button type="submit" class="btn btn-primary btn-sm">
                          <i class="fas fa-user-plus"></i> Register Now
                        </button>
                      </form>
                    <?php endif; ?>
                    <button class="btn btn-outline btn-sm" onclick="viewTournamentDetails(<?php echo $tournament['id']; ?>)">
                      <i class="fas fa-info-circle"></i> Details
                    </button>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php else: ?>
            <div class="empty-state">
              <div class="icon">🏆</div>
              <p>No tournaments available at the moment</p>
              <p style="font-size: 0.9rem; margin-top: 0.5rem;">Check back later for new tournaments!</p>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Right Column -->
      <div class="right-column">
        <!-- Upcoming Training -->
        <div class="dashboard-card animate-fade-in">
          <div class="card-header">
            <h3 class="card-title"><i class="fas fa-dumbbell"></i> Upcoming Training</h3>
            <a href="schedules.php" class="btn btn-outline btn-sm">View All</a>
          </div>
          
          <?php if (!empty($upcomingSchedules)): ?>
            <?php foreach ($upcomingSchedules as $schedule): ?>
              <div class="schedule-item">
                <div class="schedule-title"><?php echo htmlspecialchars($schedule['title']); ?></div>
                <div class="schedule-time">
                  <i class="fas fa-calendar"></i> <?php echo date('M j, Y • g:i A', strtotime($schedule['schedule_date'])); ?>
                </div>
                <?php if (!empty($schedule['location'])): ?>
                  <div class="schedule-location">
                    <i class="fas fa-map-marker-alt"></i> <?php echo htmlspecialchars($schedule['location']); ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div class="empty-state">
              <div class="icon">📅</div>
              <p>No upcoming schedules</p>
              <a href="schedules.php" class="btn btn-primary btn-sm" style="margin-top: 1rem;">Check Schedule</a>
            </div>
          <?php endif; ?>
        </div>

        <!-- Quick Actions -->
        <div class="dashboard-card animate-fade-in">
          <div class="card-header">
            <h3 class="card-title"><i class="fas fa-bolt"></i> Quick Actions</h3>
          </div>
          <div class="quick-actions">
            <a href="profile.php" class="action-btn">
              <div class="action-icon" style="background: var(--primary);">
                <i class="fas fa-user-edit"></i>
              </div>
              <div class="action-label">Update Profile</div>
            </a>
            <a href="schedules.php" class="action-btn">
              <div class="action-icon" style="background: var(--success);">
                <i class="fas fa-calendar-plus"></i>
              </div>
              <div class="action-label">View Schedule</div>
            </a>
            <a href="payments.php" class="action-btn">
              <div class="action-icon" style="background: var(--warning);">
                <i class="fas fa-credit-card"></i>
              </div>
              <div class="action-label">Make Payment</div>
            </a>
            <a href="tournaments.php" class="action-btn">
              <div class="action-icon" style="background: var(--danger);">
                <i class="fas fa-trophy"></i>
              </div>
              <div class="action-label">Tournaments</div>
            </a>
          </div>
        </div>

  <script>
    // Show notifications
    document.addEventListener('DOMContentLoaded', function() {
      // Show notifications if they exist
      const successNotification = document.getElementById('success-notification');
      const errorNotification = document.getElementById('error-notification');
      
      if (successNotification) {
        setTimeout(() => {
          successNotification.classList.add('show');
          setTimeout(() => {
            successNotification.classList.remove('show');
          }, 5000);
        }, 500);
      }
      
      if (errorNotification) {
        setTimeout(() => {
          errorNotification.classList.add('show');
          setTimeout(() => {
            errorNotification.classList.remove('show');
          }, 5000);
        }, 500);
      }

      // Animate progress bars
      const progressBars = document.querySelectorAll('.progress-fill');
      progressBars.forEach(bar => {
        const width = bar.style.width;
        bar.style.width = '0';
        setTimeout(() => {
          bar.style.width = width;
        }, 500);
      });

      // Add hover effects to all interactive elements
      const interactiveElements = document.querySelectorAll('.stat-card, .dashboard-card, .tournament-card, .action-btn');
      interactiveElements.forEach(element => {
        element.addEventListener('mouseenter', function() {
          this.style.transform = 'translateY(-8px)';
        });
        element.addEventListener('mouseleave', function() {
          this.style.transform = 'translateY(0)';
        });
      });

      // Modal functionality
      const modal = document.getElementById('tournament-modal');
      const modalClose = document.getElementById('modal-close');
      
      modalClose.addEventListener('click', function() {
        modal.classList.remove('show');
      });
      
      window.addEventListener('click', function(event) {
        if (event.target === modal) {
          modal.classList.remove('show');
        }
      });
    });

    function viewTournamentDetails(tournamentId) {
      // In a real application, this would fetch tournament details via AJAX
      const modal = document.getElementById('tournament-modal');
      const modalBody = document.getElementById('modal-body');
      
      // For demo purposes, we'll just show static content
      modalBody.innerHTML = `
        <p>Loading tournament details...</p>
        <p>In a real implementation, this would fetch data from the server.</p>
        <div style="margin-top: 1.5rem; text-align: right;">
          <button class="btn btn-primary" onclick="registerForTournament(${tournamentId})">
            <i class="fas fa-user-plus"></i> Register Now
          </button>
        </div>
      `;
      
      modal.classList.add('show');
    }

    // Add some dynamic data updates
    setInterval(() => {
      const statNumbers = document.querySelectorAll('.stat-number');
      statNumbers.forEach(stat => {
        if (Math.random() > 0.7) {
          stat.style.transform = 'scale(1.1)';
          setTimeout(() => {
            stat.style.transform = 'scale(1)';
          }, 300);
        }
      });
    }, 5000);
  </script>
</body>
</html>