<?php
// user_manual.php
session_start();
require_once 'db.php';

// set timezone
date_default_timezone_set('Asia/Kuala_Lumpur');

// Check user role for navigation
$userRole = $_SESSION['user']['role'] ?? '';
$isAdmin = $userRole === 'admin';
$isAthlete = $userRole === 'athlete';
$isCoach = $userRole === 'coach';

// Define page title and description
$page_title = "User Manual - PSSPGM GETAS";
$page_description = "Complete user manual for PSSPGM GETAS Silat Management System";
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
    
    /* === USER MANUAL CONTENT === */
    .manual-hero {
      background: var(--gradient);
      color: var(--white);
      padding: 160px 0 100px;
      text-align: center;
      position: relative;
      overflow: hidden;
    }
    
    .manual-hero:before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      bottom: 0;
      background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 1000"><polygon fill="rgba(255,255,255,0.05)" points="0,1000 1000,0 1000,1000"/></svg>');
    }
    
    .manual-hero-content {
      max-width: 800px;
      margin: 0 auto;
      padding: 0 20px;
      position: relative;
      z-index: 2;
    }
    
    .manual-hero h1 {
      font-size: 3.2rem;
      margin-bottom: 20px;
      line-height: 1.2;
    }
    
    .manual-hero-badge {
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
    
    .manual-lead {
      font-size: 1.3rem;
      margin-bottom: 30px;
      opacity: 0.9;
      line-height: 1.6;
    }
    
    /* Manual Content Styles */
    .manual-content {
      padding: 80px 0;
      background: var(--white);
    }
    
    .manual-section {
      margin-bottom: 60px;
    }
    
    .manual-section h2 {
      color: var(--primary);
      border-bottom: 3px solid var(--secondary);
      padding-bottom: 10px;
      margin-bottom: 30px;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    
    .manual-card {
      background: var(--light);
      border-radius: 15px;
      padding: 30px;
      margin-bottom: 25px;
      box-shadow: var(--shadow);
      transition: var(--transition);
      border-left: 4px solid var(--secondary);
    }
    
    .manual-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 15px 30px rgba(0,0,0,0.1);
    }
    
    .manual-card h3 {
      color: var(--primary);
      margin-bottom: 15px;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    
    .manual-card p {
      color: var(--text-light);
      margin-bottom: 15px;
      line-height: 1.6;
    }
    
    .manual-card ul, .manual-card ol {
      margin-left: 20px;
      margin-bottom: 15px;
      color: var(--text-light);
    }
    
    .manual-card li {
      margin-bottom: 8px;
      line-height: 1.5;
    }
    
    .step-number {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      width: 30px;
      height: 30px;
      background: var(--secondary);
      color: var(--white);
      border-radius: 50%;
      font-weight: bold;
      margin-right: 10px;
    }
    
    .role-badge {
      display: inline-block;
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 600;
      margin-left: 10px;
    }
    
    .badge-admin {
      background: var(--accent);
      color: white;
    }
    
    .badge-athlete {
      background: var(--success);
      color: white;
    }
    
    .manual-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
      gap: 25px;
      margin-top: 30px;
    }
    
    .feature-card {
      background: var(--white);
      border-radius: 15px;
      padding: 25px;
      box-shadow: var(--shadow);
      transition: var(--transition);
      text-align: center;
      border-top: 4px solid var(--secondary);
    }
    
    .feature-card:hover {
      transform: translateY(-5px);
      box-shadow: 0 15px 30px rgba(0,0,0,0.15);
    }
    
    .feature-icon {
      font-size: 2.5rem;
      color: var(--secondary);
      margin-bottom: 15px;
    }
    
    .feature-card h4 {
      color: var(--primary);
      margin-bottom: 15px;
    }
    
    .feature-card p {
      color: var(--text-light);
      line-height: 1.6;
    }
    
    .contact-support {
      background: var(--light);
      border-radius: 15px;
      padding: 40px;
      text-align: center;
      margin-top: 50px;
    }
    
    .contact-support h3 {
      color: var(--primary);
      margin-bottom: 20px;
    }
    
    .contact-support p {
      color: var(--text-light);
      margin-bottom: 20px;
      max-width: 600px;
      margin-left: auto;
      margin-right: auto;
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
      
      .manual-hero {
        padding: 140px 0 80px;
      }
      
      .manual-hero h1 {
        font-size: 2.2rem;
      }
      
      .manual-lead {
        font-size: 1.1rem;
      }
      
      .btn {
        display: block;
        margin: 10px auto;
        max-width: 250px;
      }
      
      .manual-grid {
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
      .manual-hero h1 {
        font-size: 1.8rem;
      }
      
      .section-title h2 {
        font-size: 1.8rem;
      }
      
      .manual-card {
        padding: 20px;
      }
      
      .contact-support {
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
        <a href="index.php" class="logo">
          <img src="img/getas.jpg" alt="Getas Logo" style="width: 100px; height: auto;">
          <span class="logo-text">PSSPGM GETAS</span>
        </a>
      </div>
      
      <button class="mobile-toggle" id="mobileToggle">
        <i class="fas fa-bars"></i>
      </button>
      
      <nav class="nav-menu" id="navMenu">
        <a href="index.php" class="nav-link">Home</a>
        <a href="index.php#about" class="nav-link">About Us</a>
        <a href="index.php#gallery" class="nav-link">Gallery Team</a>
        <a href="index.php#achievements" class="nav-link">Achievements</a>
        <a href="index.php#contact" class="nav-link">Contact</a>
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
            <?php elseif($isCoach): ?>
              <!-- Coach Navigation -->
              <a href="coach_dashboard.php" class="nav-link">
                <i class="fas fa-user-tie"></i>Coach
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
    <!-- Manual Hero Section -->
    <section class="manual-hero">
      <div class="manual-hero-content">
        <div class="manual-hero-badge">
          <i class="fas fa-book-open"></i>
          <span>COMPLETE USER GUIDE</span>
        </div>
        <h1>PSSPGM GETAS User Manual</h1>
        <p class="manual-lead">Learn how to use our Silat Management System effectively</p>
      </div>
    </section>

    <!-- Manual Content Section -->
    <section class="manual-content">
      <div class="container">
        <!-- Introduction Section -->
        <div class="manual-section">
          <h2><i class="fas fa-info-circle"></i> Introduction</h2>
          <div class="manual-card">
            <h3>Welcome to PSSPGM GETAS</h3>
            <p>The PSSPGM GETAS Silat Management System is designed to streamline the administration of our silat training center. This comprehensive platform integrates athlete management, payment tracking, training schedules, and achievement records into one seamless digital experience.</p>
            <p>This user manual will guide you through all the features and functionalities available in the system based on your user role.</p>
          </div>
        </div>

        <!-- Getting Started Section -->
        <div class="manual-section">
          <h2><i class="fas fa-play-circle"></i> Getting Started</h2>
          
          <div class="manual-card">
            <h3><span class="step-number">1</span> Account Registration</h3>
            <p>To get started with the system:</p>
            <ol>
              <li>Click on the "Register" button on the homepage</li>
              <li>Fill in your personal details including full name, email, and contact information</li>
              <li>Select your role (Athlete or request Admin access)</li>
              <li>Create a secure password</li>
              <li>Submit the registration form</li>
              <li>Check your email for verification (if required)</li>
            </ol>
          </div>

          <div class="manual-card">
            <h3><span class="step-number">2</span> Login Process</h3>
            <p>To access your account:</p>
            <ol>
              <li>Click on the appropriate login button based on your role</li>
              <li>Enter your registered email and password</li>
              <li>Click the "Login" button</li>
              <li>You will be redirected to your personalized dashboard</li>
            </ol>
          </div>

          <div class="manual-card">
            <h3><span class="step-number">3</span> Password Recovery</h3>
            <p>If you forget your password:</p>
            <ol>
              <li>Click on the "Forgot Password" link on the login page</li>
              <li>Enter your registered email address</li>
              <li>Check your email for password reset instructions</li>
              <li>Follow the link to create a new password</li>
            </ol>
          </div>
        </div>

        <!-- Role-Based Features Section -->
        <div class="manual-section">
          <h2><i class="fas fa-users"></i> Role-Based Features</h2>
          
          <div class="manual-grid">
            <!-- Athlete Features -->
            <div class="feature-card">
              <div class="feature-icon">
                <i class="fas fa-user"></i>
              </div>
              <h4>Athlete Features <span class="role-badge badge-athlete">ATHLETE</span></h4>
              <p>View training schedules, track progress, submit achievements, make payments, and update personal profile information.</p>
            </div>

            <!-- Admin Features -->
            <div class="feature-card">
              <div class="feature-icon">
                <i class="fas fa-crown"></i>
              </div>
              <h4>Administrator Features <span class="role-badge badge-admin">ADMIN</span></h4>
              <p>Full system access including user management, payment tracking, system configuration, and comprehensive reporting.</p>
            </div>
          </div>
        </div>

        <!-- Detailed Feature Guides -->
        <div class="manual-section">
          <h2><i class="fas fa-cogs"></i> Feature Guides</h2>
          
          <div class="manual-card">
            <h3><i class="fas fa-calendar-alt"></i> Training Schedule Management</h3>
            <p><strong>For Athletes:</strong> View your training schedule, check session times, and mark attendance.</p>
            <p><strong>For Admins:</strong> Manage all training schedules, set recurring sessions, generate attendance reports.</p>
          </div>

          <div class="manual-card">
            <h3><i class="fas fa-trophy"></i> Achievement Tracking</h3>
            <p><strong>For Athletes:</strong> Submit achievement requests, view your achievement history, track progress.</p>
            <p><strong>For Admins:</strong> Manage all achievements, generate performance reports, set achievement criteria.</p>
          </div>

          <div class="manual-card">
            <h3><i class="fas fa-money-bill-wave"></i> Payment Management</h3>
            <p><strong>For Athletes:</strong> View payment history, make online payments, download receipts.</p>
            <p><strong>For Admins:</strong> Manage all payments, generate financial reports, set payment plans.</p>
          </div>

          <div class="manual-card">
            <h3><i class="fas fa-chart-line"></i> Progress Tracking</h3>
            <p><strong>For Athletes:</strong> View your progress charts, track skill development, set personal goals.</p>
            <p><strong>For Admins:</strong> View overall system analytics, track performance metrics, generate comprehensive reports.</p>
          </div>
        </div>

        <!-- Troubleshooting Section -->
        <div class="manual-section">
          <h2><i class="fas fa-tools"></i> Troubleshooting</h2>
          
          <div class="manual-card">
            <h3>Common Issues and Solutions</h3>
            
            <h4>Login Problems</h4>
            <ul>
              <li><strong>Forgotten Password:</strong> Use the "Forgot Password" feature to reset your password</li>
              <li><strong>Account Locked:</strong> Contact system administrator to unlock your account</li>
              <li><strong>Wrong Credentials:</strong> Double-check your email and password combination</li>
            </ul>
            
            <h4>Technical Issues</h4>
            <ul>
              <li><strong>Page Not Loading:</strong> Clear your browser cache and try again</li>
              <li><strong>Slow Performance:</strong> Check your internet connection and try during off-peak hours</li>
              <li><strong>Feature Not Working:</strong> Ensure you have the necessary permissions for the feature</li>
            </ul>
            
            <h4>Browser Compatibility</h4>
            <p>The system works best with modern browsers like Chrome, Firefox, Safari, or Edge. Ensure your browser is updated to the latest version.</p>
          </div>
        </div>

        <!-- Contact Support Section -->
        <div class="contact-support">
          <h3>Need Additional Help?</h3>
          <p>If you encounter any issues not covered in this manual or need personalized assistance, our support team is here to help you.</p>
          <p><strong>Email:</strong> psspgmgetas@gmail.com</p>
          <p><strong>Phone:</strong> +60 12-345 6789</p>
          <p><strong>Training Hours:</strong> Thursday & Friday, 9:00 PM – 11:00 PM</p>
          <a href="index.php#contact" class="btn btn-primary">
            <i class="fas fa-envelope"></i>Contact Support
          </a>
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