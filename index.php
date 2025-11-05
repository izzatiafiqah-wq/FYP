<?php
// index.php
session_start();
require_once 'db.php';

// set timezone
date_default_timezone_set('Asia/Kuala_Lumpur');

// Get statistics for the homepage - AUTO COUNT FROM DATABASE
try {
    // Get total athletes count from users table with role 'athlete'
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE role = 'athlete'");
    $totalAthletes = $stmt->fetch()['total'];
    
    // Get total coaches count from users table with role 'coach' 
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM users WHERE role = 'coach'");
    $totalCoaches = $stmt->fetch()['total'];
    
    // Get total achievements count from athlete_achievements table
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM athlete_achievements");
    $totalAchievements = $stmt->fetch()['total'];
    
    // Get recent achievements with athlete names and tournament info
    $stmt = $pdo->query('
        SELECT 
            aa.title, 
            aa.description, 
            aa.achievement_date,
            aa.achievement_type,
            u.full_name,
            t.name as tournament_name
        FROM athlete_achievements aa
        LEFT JOIN users u ON aa.athlete_id = u.id
        LEFT JOIN tournaments t ON aa.tournament_id = t.id
        WHERE u.role = "athlete"
        ORDER BY aa.achievement_date DESC, aa.created_at DESC
        LIMIT 6
    ');
    $achievements = $stmt->fetchAll();
    
} catch (Exception $e) {
    error_log("Statistics query error: " . $e->getMessage());
    $totalAthletes = 0;
    $totalCoaches = 0;
    $totalAchievements = 0;
    $achievements = [];
}

// Check user role for navigation
$userRole = $_SESSION['user']['role'] ?? '';
$isAdmin = $userRole === 'admin';
$isAthlete = $userRole === 'athlete';

// Define page title and description
$page_title = "CLAT-GETAS — Silat Management System";
$page_description = "Silat Gelanggang Taman Selasih (GETAS) - Modern management system for athletes, coaches, and competitions.";
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo htmlspecialchars($page_title); ?></title>
  <meta name="description" content="<?php echo htmlspecialchars($page_description); ?>">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    :root {
      --primary: #1a365d;
      --secondary: #d4af37;
      --accent: #c53030;
      --success: #38a169;
      --warning: #dd6b20;
      --light: #f7fafc;
      --dark: #2d3748;
      --text: #2d3748;
      --text-light: #718096;
      --white: #ffffff;
      --shadow: 0 10px 30px rgba(0,0,0,0.1);
      --transition: all 0.3s ease;
      --gradient: linear-gradient(135deg, #1a365d 0%, #2d3748 100%);
    }
    
    * {
      margin: 0;
      padding: 0;
      box-sizing: border-box;
    }
    
    body {
      font-family: 'Inter', sans-serif;
      line-height: 1.6;
      color: var(--text);
      background-color: var(--white);
      overflow-x: hidden;
    }
    
    h1, h2, h3, h4, h5, h6 {
      font-weight: 700;
      line-height: 1.3;
      margin-bottom: 1rem;
    }
    
    .container {
      max-width: 1200px;
      margin: 0 auto;
      padding: 0 20px;
    }
    
    .section {
      padding: 80px 0;
    }
    
    .section-title {
      text-align: center;
      margin-bottom: 50px;
      position: relative;
    }
    
    .section-title h2 {
      font-size: 2.5rem;
      color: var(--primary);
      margin-bottom: 1rem;
    }
    
    .section-title p {
      font-size: 1.2rem;
      color: var(--text-light);
    }
    
    .section-title:after {
      content: '';
      display: block;
      width: 80px;
      height: 4px;
      background: var(--secondary);
      margin: 15px auto 0;
      border-radius: 2px;
    }
    
    /* === MODERN NAVIGATION - JUSTIFIED === */
    .navbar {
      background: rgba(255, 255, 255, 0.95);
      backdrop-filter: blur(10px);
      position: fixed;
      width: 100%;
      top: 0;
      z-index: 1000;
      padding: 1rem 0;
      transition: var(--transition);
      box-shadow: 0 2px 20px rgba(0,0,0,0.1);
    }
    
    .nav-container {
      display: flex;
      justify-content: space-between;
      align-items: center;
    }
    
    .logo-section {
      display: flex;
      align-items: center;
      gap: 15px;
    }
    
    .logo {
      font-size: 1.8rem;
      font-weight: 700;
      color: var(--primary);
      text-decoration: none;
      display: flex;
      align-items: center;
      gap: 12px;
    }
    
    .nav-menu {
      display: flex;
      gap: 10px;
      align-items: center;
      flex: 1;
      justify-content: center;
      margin: 0 20px;
    }
    
    .nav-link {
      color: var(--dark);
      text-decoration: none;
      font-weight: 500;
      padding: 8px 16px;
      border-radius: 6px;
      transition: var(--transition);
      font-size: 0.95rem;
      position: relative;
      white-space: nowrap;
    }
    
    .nav-link:after {
      content: '';
      position: absolute;
      width: 0;
      height: 2px;
      bottom: 0;
      left: 50%;
      background-color: var(--secondary);
      transition: var(--transition);
    }
    
    .nav-link:hover:after {
      width: 80%;
      left: 10%;
    }
    
    .nav-link:hover {
      color: var(--primary);
    }
    
    .nav-link.signup {
      background: linear-gradient(135deg, var(--secondary), #b8941f);
      color: var(--white);
      box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);
    }
    
    .nav-link.signup:hover {
      transform: translateY(-2px);
      box-shadow: 0 6px 20px rgba(212, 175, 55, 0.4);
    }
    
    .nav-link.admin {
      background: linear-gradient(135deg, var(--accent), #9c2c1c);
      color: var(--white);
    }
    
    .nav-link.coach {
      background: linear-gradient(135deg, var(--warning), #b3650f);
      color: var(--white);
    }
    
    .nav-link.athlete {
      background: linear-gradient(135deg, var(--success), #2d7a52);
      color: var(--white);
    }
    
    .nav-link.logout {
      background: var(--text-light);
      color: var(--white);
    }
    
    .nav-link.manual {
      background: linear-gradient(135deg, #4c51bf, #667eea);
      color: var(--white);
    }
    
    .nav-auth {
      display: flex;
      gap: 10px;
      align-items: center;
    }
    
    .mobile-toggle {
      display: none;
      background: none;
      border: none;
      font-size: 1.5rem;
      cursor: pointer;
      color: var(--primary);
    }
    
    /* === MODERN HERO SECTION === */
    .hero {
      background: var(--gradient);
      color: var(--white);
      padding: 160px 0 100px;
      text-align: center;
      position: relative;
      overflow: hidden;
    }
    
    .hero:before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 1000"><polygon fill="rgba(255,255,255,0.05)" points="0,1000 1000,0 1000,1000"/></svg>');
    }
    
    .hero-content {
      max-width: 800px;
      margin: 0 auto;
      padding: 0 20px;
      position: relative;
      z-index: 2;
    }
    
    .hero h2 {
      font-size: 3.2rem;
      margin-bottom: 20px;
      line-height: 1.2;
    }
    
    .hero-badge {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      background: rgba(255, 255, 255, 0.1);
      padding: 0.5rem 1.5rem;
      border-radius: 50px;
      font-size: 0.9rem;
      margin-bottom: 2rem;
      backdrop-filter: blur(10px);
    }
    
    .lead {
      font-size: 1.3rem;
      margin-bottom: 30px;
      opacity: 0.9;
      line-height: 1.6;
    }
    
    .cta-buttons, .welcome-message {
      margin-top: 40px;
    }
    
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 0.5rem;
      padding: 14px 32px;
      margin: 0 10px;
      text-decoration: none;
      border-radius: 50px;
      font-weight: 600;
      transition: var(--transition);
      border: none;
      cursor: pointer;
      font-size: 1rem;
      text-align: center;
    }
    
    .btn-primary {
      background: linear-gradient(135deg, var(--secondary), #b8941f);
      color: var(--primary);
      box-shadow: 0 4px 15px rgba(212, 175, 55, 0.3);
    }
    
    .btn-primary:hover {
      transform: translateY(-3px);
      box-shadow: 0 8px 25px rgba(212, 175, 55, 0.4);
    }
    
    .btn-secondary {
      background: transparent;
      color: var(--white);
      border: 2px solid rgba(255, 255, 255, 0.3);
    }
    
    .btn-secondary:hover {
      background: var(--white);
      color: var(--primary);
      transform: translateY(-3px);
    }
    
    .btn-admin {
      background: linear-gradient(135deg, var(--accent), #9c2c1c);
      color: var(--white);
      box-shadow: 0 4px 15px rgba(231, 76, 60, 0.3);
    }
    
    .btn-admin:hover {
      transform: translateY(-3px);
      box-shadow: 0 8px 25px rgba(231, 76, 60, 0.4);
    }
    
    /* === MODERN STATS SECTION === */
    .stats-section {
      background-color: var(--light);
      padding: 80px 0;
    }
    
    .stats-container {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
      gap: 30px;
      margin-top: 30px;
    }
    
    .stat-card {
      background: var(--white);
      border-radius: 15px;
      padding: 40px 30px;
      box-shadow: var(--shadow);
      transition: var(--transition);
      text-align: center;
      position: relative;
      overflow: hidden;
    }
    
    .stat-card:before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 5px;
      background: linear-gradient(90deg, var(--secondary), var(--accent));
    }
    
    .stat-card:hover {
      transform: translateY(-10px);
      box-shadow: 0 20px 40px rgba(0,0,0,0.15);
    }
    
    .stat-number {
      font-size: 3rem;
      font-weight: 700;
      color: var(--primary);
      display: block;
      line-height: 1;
      margin-bottom: 10px;
    }
    
    .stat-label {
      font-size: 1.1rem;
      color: var(--text-light);
      font-weight: 500;
    }
    
    /* === MODERN ABOUT SECTION === */
    .about-section {
      padding: 100px 0;
      background: var(--white);
    }
    
    .about-content {
      max-width: 800px;
      margin: 0 auto;
      text-align: center;
    }
    
    .about-content p {
      font-size: 1.1rem;
      margin-bottom: 25px;
      color: var(--text-light);
      line-height: 1.7;
    }
    
    /* === MODERN GALLERY SECTION === */
    .gallery-section {
      padding: 100px 0;
      background-color: var(--light);
    }
    
    .gallery-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
      gap: 25px;
      margin-top: 30px;
    }
    
    .gallery-item {
      position: relative;
      border-radius: 15px;
      overflow: hidden;
      box-shadow: var(--shadow);
      transition: var(--transition);
      aspect-ratio: 4/3;
    }
    
    .gallery-item:hover {
      transform: translateY(-10px);
      box-shadow: 0 20px 40px rgba(0,0,0,0.15);
    }
    
    .gallery-img {
      width: 100%;
      height: 100%;
      object-fit: cover;
      transition: var(--transition);
    }
    
    .gallery-item:hover .gallery-img {
      transform: scale(1.05);
    }
    
    .gallery-caption {
      position: absolute;
      bottom: 0;
      left: 0;
      right: 0;
      background: linear-gradient(transparent, rgba(0,0,0,0.8));
      color: var(--white);
      padding: 20px;
      transform: translateY(100%);
      transition: var(--transition);
    }
    
    .gallery-item:hover .gallery-caption {
      transform: translateY(0);
    }
    
    /* === MODERN ACHIEVEMENTS SECTION === */
    .achievements-section {
      padding: 100px 0;
      background-color: var(--white);
    }
    
    .achievements-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
      gap: 30px;
      margin-top: 30px;
    }
    
    .achievement-card {
      background: var(--white);
      border-radius: 15px;
      padding: 30px;
      box-shadow: var(--shadow);
      transition: var(--transition);
      position: relative;
      overflow: hidden;
      border-left: 4px solid var(--secondary);
    }
    
    .achievement-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 15px 30px rgba(0,0,0,0.1);
    }
    
    .achievement-card h4 {
      color: var(--primary);
      margin-bottom: 15px;
      font-size: 1.3rem;
    }
    
    .achievement-card p {
      color: var(--text-light);
      margin-bottom: 15px;
      line-height: 1.6;
    }
    
    .achievement-athlete {
      font-weight: 600;
      color: var(--primary);
      margin-top: 15px;
      font-size: 0.95rem;
    }
    
    .achievement-date {
      color: var(--text-light);
      font-size: 0.9rem;
      margin-top: 10px;
      display: flex;
      align-items: center;
      gap: 5px;
    }

    /* Medal Styles */
    .medal-gold { color: #FFD700; }
    .medal-silver { color: #C0C0C0; }
    .medal-bronze { color: #CD7F32; }
    .medal-participation { color: #6c757d; }
    
    /* === MODERN CONTACT SECTION === */
    .contact-section {
      padding: 80px 0;
      background: var(--white);
    }
    
    .contact-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      gap: 30px;
      margin-top: 30px;
    }
    
    .contact-card {
      background: var(--light);
      border-radius: 15px;
      padding: 30px;
      text-align: center;
      transition: var(--transition);
      border: 1px solid rgba(0,0,0,0.05);
    }
    
    .contact-card:hover {
      transform: translateY(-5px);
      box-shadow: var(--shadow);
    }
    
    .contact-card h4 {
      color: var(--secondary);
      margin-bottom: 15px;
      font-size: 1.2rem;
    }
    
    .contact-card p {
      color: var(--text-light);
      line-height: 1.6;
    }
    
    /* === MODERN USER WELCOME BOXES === */
    .admin-box {
      background: linear-gradient(135deg, var(--accent), #9c2c1c);
      color: var(--white);
      padding: 40px;
      border-radius: 20px;
      margin: 30px 0;
      text-align: center;
      box-shadow: var(--shadow);
      position: relative;
      overflow: hidden;
    }
    
    .admin-box:before {
      content: '';
      position: absolute;
      top: -50%;
      right: -50%;
      width: 100%;
      height: 200%;
      background: rgba(255,255,255,0.1);
      transform: rotate(45deg);
    }
    
    .user-welcome {
      background: var(--white);
      padding: 30px;
      border-radius: 15px;
      margin: 20px 0;
      text-align: center;
      box-shadow: var(--shadow);
      border-left: 5px solid var(--secondary);
    }
    
    /* === MODERN FOOTER === */
    .footer {
      background: var(--dark);
      color: var(--white);
      text-align: center;
      padding: 50px 0;
    }
    
    .footer p {
      opacity: 0.8;
    }
    
    /* === RESPONSIVE DESIGN === */
    @media (max-width: 1024px) {
      .nav-menu {
        gap: 8px;
      }
      
      .nav-link {
        padding: 8px 12px;
        font-size: 0.9rem;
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
        background: var(--white);
        flex-direction: column;
        align-items: flex-start;
        padding: 30px;
        transition: var(--transition);
        box-shadow: 5px 0 15px rgba(0,0,0,0.1);
        justify-content: flex-start;
        margin: 0;
      }
      
      .nav-menu.active {
        left: 0;
      }
      
      .nav-link {
        padding: 12px 0;
        width: 100%;
        border-bottom: 1px solid #eee;
      }
      
      .nav-link:after {
        display: none;
      }
      
      .nav-auth {
        flex-direction: column;
        width: 100%;
        gap: 10px;
        margin-top: 20px;
      }
      
      .hero {
        padding: 140px 0 80px;
      }
      
      .hero h2 {
        font-size: 2.2rem;
      }
      
      .lead {
        font-size: 1.1rem;
      }
      
      .btn {
        display: block;
        margin: 10px auto;
        max-width: 250px;
      }
      
      .stats-container {
        grid-template-columns: 1fr;
      }
      
      .achievements-grid, .contact-grid, .gallery-grid {
        grid-template-columns: 1fr;
      }
      
      .section {
        padding: 60px 0;
      }
      
      .section-title h2 {
        font-size: 2rem;
      }
    }
    
    @media (max-width: 576px) {
      .hero h2 {
        font-size: 1.8rem;
      }
      
      .section-title h2 {
        font-size: 1.8rem;
      }
      
      .stat-card {
        padding: 30px 20px;
      }
    }
  </style>
</head>
<body>
  <!-- Modern Navigation Bar - JUSTIFIED -->
  <header class="navbar">
    <div class="container nav-container">
      <div class="logo-section">
        <a href="#" class="logo">
        <img src="img/getas.jpg" alt="Getas Logo" style="width: 100px; height: auto;">
          <span class="logo-text">PSSPGM GETAS</span>
        </a>
      </div>
      
      <button class="mobile-toggle" id="mobileToggle">
        <i class="fas fa-bars"></i>
      </button>
      
      <nav class="nav-menu" id="navMenu">
        <a href="#home" class="nav-link">Home</a>
        <a href="#about" class="nav-link">About Us</a>
        <a href="#gallery" class="nav-link">Gallery Team</a>
        <a href="#achievements" class="nav-link">Achievements</a>
        <a href="#contact" class="nav-link">Contact</a>
        <a href="user_manual.php" class="nav-link manual">
          <i class="fas fa-book"></i>User Manual
        </a>
        
        <div class="nav-auth">
          <?php if(!empty($_SESSION['user'])): ?>
            <!-- Admin Navigation -->
            <?php if($isAdmin): ?>
              <a href="admin_dashboard.php" class="nav-link admin">
                <i class="fas fa-tachometer-alt"></i>Admin
              </a>
            <?php else: ?>
              <!-- Athlete Navigation -->
              <a href="athlete_dashboard.php" class="nav-link athlete">
                <i class="fas fa-user"></i>Dashboard
              </a>
            <?php endif; ?>
            
            <a href="logout.php" class="nav-link logout">
              <i class="fas fa-sign-out-alt"></i>Logout
            </a>
            
          <?php else: ?>
            <!-- Public Navigation -->
            <a href="admin_login.php" class="nav-link admin">
              <i class="fas fa-lock"></i>Admin
            </a>
            <a href="register.php" class="nav-link signup">
              <i class="fas fa-user-plus"></i>Register
            </a>
          <?php endif; ?>
        </div>
      </nav>
    </div>
  </header>

  <!-- Main Content -->
  <main>
    <!-- Modern Hero Section -->
    <section class="hero" id="home">
      <div class="hero-content">
        <div class="hero-badge">
           <img src="img/pusaka.jpeg" alt="Getas Logo" style="width: 100px; height: auto;">
          <span>PERTUBUHAN SENI SILAT PUSAKA GAYONG (PSSPGM)</span>
        </div>
        <h2>Welcome to<br>PSSPGM GETAS FIGHTER</h2>
        <p class="lead">CLUB SILAT PUSAKA GAYONG TAMAN SELASIH(GETAS)</p>

        <?php if(!empty($_SESSION['user'])): ?>
          <?php
          $displayName = htmlspecialchars(
            $_SESSION['user']['full_name'] ?? 
            $_SESSION['user']['name'] ?? 
            $_SESSION['user']['email'] ?? 
            'User'
          );
          ?>
          
          <div class="welcome-message">
            <?php if($isAdmin): ?>
              <div class="admin-box">
                <h3><i class="fas fa-crown"></i> Welcome, Administrator <?php echo $displayName; ?>!</h3>
                <p>You have full access to manage the entire system including users, schedules, payments, and reports.</p>
                <div class="cta-buttons">
                  <a class="btn btn-admin" href="admin_dashboard.php">
                    <i class="fas fa-tachometer-alt"></i>Admin Dashboard
                  </a>
                </div>
              </div>
            <?php else: ?>
              <div class="user-welcome">
                <h3><i class="fas fa-user"></i> Welcome back, <?php echo $displayName; ?>!</h3>
                <p>Access your training schedules, achievements, and profile information.</p>
                <a class="btn btn-primary" href="athlete_dashboard.php">
                  <i class="fas fa-tachometer-alt"></i>My Dashboard
                </a>
              </div>
            <?php endif; ?>
          </div>
          
        <?php else: ?>
          <div class="cta-buttons">
            <a class="btn btn-primary" href="register.php">
              <i class="fas fa-user-plus"></i>New Register
            </a>
            <a class="btn btn-secondary" href="login.php">
              <i class="fas fa-sign-in-alt"></i>Athlete Login
            </a>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <!-- Statistics Section -->
    <section class="stats-section">
      <div class="container">
        <div class="section-title">
          <h2>Our Community</h2>
          <p>Growing stronger together</p>
        </div>
        <div class="stats-container">
          <div class="stat-card">
            <span class="stat-number"><?php echo $totalAthletes; ?></span>
            <div class="stat-label">Active Athletes</div>
          </div>
          <div class="stat-card">
            <span class="stat-number"><?php echo $totalAchievements; ?></span>
            <div class="stat-label">Total Achievements</div>
          </div>
        </div>
      </div>
    </section>

    <!-- Modern About Us Section -->
    <section class="about-section" id="about">
      <div class="container">
        <div class="section-title">
          <h2>About PSSPGM GETAS</h2>
          <p>Modern Silat Management System</p>
        </div>
        <div class="about-content">
          <p>PSSPGM GETAS (Pertubuhan Seni Silat Pusaka Gayong Malaysia Gelanggang Taman Selasih) is a comprehensive management system designed to streamline the administration of our silat training center.</p>
          <p>Our platform integrates athlete management, payment tracking, training schedules, and achievement records into one seamless digital experience.</p>
          <p>Built with modern technology to preserve traditional martial arts values while embracing digital innovation.</p>
        </div>
      </div>
    </section>

    <!-- Modern Gallery Team Section -->
    <section class="gallery-section" id="gallery">
      <div class="container">
        <div class="section-title">
          <h2>Gallery Team</h2>
          <p>Meet our dedicated team and training sessions</p>
        </div>
        <div class="gallery-grid">
          <div class="gallery-item">
            <img src="img/game.jpg" alt="Team Training Session" class="gallery-img">
            <div class="gallery-caption">
              <h4>Supporter team</h4>
              <p>Our team during tournament</p>
            </div>
          </div>
          <div class="gallery-item">
            <img src="img/coach.jpg" alt="Coaching Team" class="gallery-img">
            <div class="gallery-caption">
              <h4>Coaching Team</h4>
              <p>Our experienced coaching staff</p>
            </div>
          </div>
          <div class="gallery-item">
            <img src="img/tournament.jpg" alt="Competition Preparation" class="gallery-img">
            <div class="gallery-caption">
              <h4>Competition Preparation</h4>
              <p>Getting ready for seni tournaments</p>
            </div>
          </div>
          <div class="gallery-item">
            <img src="img/our team.jpg" alt="Team Building" class="gallery-img">
            <div class="gallery-caption">
              <h4>Team Building</h4>
              <p>Building strong bonds between members</p>
            </div>
          </div>
          <div class="gallery-item">
            <img src="img/bigwin.jpg" alt="Traditional Techniques" class="gallery-img">
            <div class="gallery-caption">
              <h4>Competition winner</h4>
              <p>Team archievement</p>
            </div>
          </div>
          <div class="gallery-item">
            <img src="img/win.jpg" alt="Achievement Celebration" class="gallery-img">
            <div class="gallery-caption">
              <h4>Achievement Celebration</h4>
              <p>Celebrating our athletes' success</p>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Modern Achievements Section -->
    <section class="achievements-section" id="achievements">
      <div class="container">
        <div class="section-title">
          <h2>Recent Achievements</h2>
          <p>Celebrating our athletes' success</p>
        </div>
        <?php if(!empty($achievements)): ?>
          <div class="achievements-grid">
            <?php foreach($achievements as $achievement): 
              $date = strtotime($achievement['achievement_date']);
              $formattedDate = $date ? date('M j, Y', $date) : htmlspecialchars($achievement['achievement_date']);
              
              // Medal icon based on achievement type
              $medal_icon = '';
              $medal_class = '';
              switch($achievement['achievement_type']) {
                  case 'gold': 
                      $medal_icon = '🥇'; 
                      $medal_class = 'medal-gold';
                      break;
                  case 'silver': 
                      $medal_icon = '🥈'; 
                      $medal_class = 'medal-silver';
                      break;
                  case 'bronze': 
                      $medal_icon = '🥉'; 
                      $medal_class = 'medal-bronze';
                      break;
                  case 'participation': 
                      $medal_icon = '🎖️'; 
                      $medal_class = 'medal-participation';
                      break;
                  default: 
                      $medal_icon = '🎖️'; 
                      $medal_class = 'medal-participation';
              }
            ?>
              <div class="achievement-card">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 15px;">
                  <h4 style="margin: 0; flex: 1;"><?php echo htmlspecialchars($achievement['title']); ?></h4>
                  <span style="font-size: 1.5rem; margin-left: 10px;"><?php echo $medal_icon; ?></span>
                </div>
                
                <?php if (!empty($achievement['description'])): ?>
                  <p><?php echo htmlspecialchars($achievement['description']); ?></p>
                <?php endif; ?>
                
                <?php if (!empty($achievement['tournament_name'])): ?>
                  <div style="font-size: 0.9rem; color: var(--primary); margin-bottom: 10px;">
                    <i class="fas fa-trophy"></i> <?php echo htmlspecialchars($achievement['tournament_name']); ?>
                  </div>
                <?php endif; ?>
                
                <div class="achievement-athlete">
                  <i class="fas fa-user"></i> <?php echo htmlspecialchars($achievement['full_name']); ?>
                </div>
                <div class="achievement-date">
                  <i class="fas fa-calendar"></i> <?php echo $formattedDate; ?>
                  <span style="margin-left: 10px; padding: 2px 8px; background: var(--light); border-radius: 12px; font-size: 0.8rem; text-transform: capitalize;">
                    <?php echo htmlspecialchars($achievement['achievement_type']); ?>
                  </span>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <div style="text-align: center; padding: 40px 20px; color: var(--text-light);">
            <i class="fas fa-trophy" style="font-size: 3rem; margin-bottom: 15px; opacity: 0.5;"></i>
            <h3>No Achievements Yet</h3>
            <p>Our athletes are training hard for upcoming competitions!</p>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <!-- Modern Contact Section -->
    <section class="contact-section" id="contact">
      <div class="container">
        <div class="section-title">
          <h2>Contact & Location</h2>
          <p>Get in touch with us</p>
        </div>
        <div class="contact-grid">
          <div class="contact-card">
            <h4><i class="fas fa-map-marker-alt"></i> ADDRESS</h4>
            <p>PERTUBUHAN SENI SILAT PUSAKA GAYONG MALAYSIA<br>LORONG SELASIH 9E/3<br>GELANGGANG TAMAN SELASIH(PSSPGM GETAS)<br>09000, KULIM, KEDAH</p>
          </div>
          <div class="contact-card">
            <h4><i class="fas fa-phone"></i> CONTACT</h4>
            <p>Email: psspgmgetas@gmail.com<br>Phone: +60 12-345 6789</p>
          </div>
          <div class="contact-card">
            <h4><i class="fas fa-clock"></i> TRAINING HOURS</h4>
            <p>Thursday: 9:00 PM – 11:00 PM<br>Friday: 9:00 PM – 11:00 PM</p>
          </div>
        </div>
      </div>
    </section>
  </main>

  <!-- Modern Footer -->
  <footer class="footer">
    <div class="container">
      <p>&copy; <?php echo date('Y'); ?> PSSPGM GETAS Management System. All rights reserved.</p>
    </div>
  </footer>

  <script>
    // Mobile Navigation Toggle
    document.getElementById('mobileToggle').addEventListener('click', function() {
      document.getElementById('navMenu').classList.toggle('active');
    });
    
    // Close mobile menu when clicking outside
    document.addEventListener('click', function(event) {
      const navMenu = document.getElementById('navMenu');
      const mobileToggle = document.getElementById('mobileToggle');
      
      if (!navMenu.contains(event.target) && !mobileToggle.contains(event.target)) {
        navMenu.classList.remove('active');
      }
    });
    
    // Smooth scrolling for anchor links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
      anchor.addEventListener('click', function (e) {
        e.preventDefault();
        
        const targetId = this.getAttribute('href');
        if (targetId === '#') return;
        
        const targetElement = document.querySelector(targetId);
        if (targetElement) {
          window.scrollTo({
            top: targetElement.offsetTop - 80,
            behavior: 'smooth'
          });
          
          // Close mobile menu if open
          document.getElementById('navMenu').classList.remove('active');
        }
      });
    });
  </script>
</body>
</html>