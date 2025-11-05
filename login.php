<?php
session_start();
require_once 'db.php';

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!$email || !$password) {
        $message = "❌ Please enter both email and password.";
    } else {
        try {
            // Check user credentials - only for athletes
            $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role = 'athlete' AND status = 'active'");
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                // Login successful
                $_SESSION['user'] = [
                    'id' => $user['id'],
                    'full_name' => $user['full_name'],
                    'email' => $user['email'],
                    'role' => $user['role'],
                    'phone' => $user['phone'],
                    'address' => $user['address']
                ];

                // Get user plans
                $stmt = $pdo->prepare("SELECT * FROM user_plans WHERE user_id = ?");
                $stmt->execute([$user['id']]);
                $_SESSION['user']['plans'] = $stmt->fetch();

                // Redirect to athlete dashboard
                header("Location: athlete_dashboard.php");
                exit;
            } else {
                $message = "❌ Invalid email or password.";
            }
        } catch (Exception $e) {
            $message = "❌ Login failed: " . htmlspecialchars($e->getMessage());
        }
    }
}

// Check for success message from registration
if (isset($_SESSION['success_message'])) {
    $message = "✅ " . $_SESSION['success_message'];
    unset($_SESSION['success_message']);
}

// Check if user already logged in
if (!empty($_SESSION['user'])) {
    header("Location: athlete_dashboard.php");
    exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login - PSSPGM GETAS</title>
  <link rel="stylesheet" href="assets/styles.css">
  <style>
    /* Navigation Styles */
    .nav {
      background: #2c3e50;
      padding: 1rem 0;
      box-shadow: 0 2px 10px rgba(0,0,0,0.1);
    }
    
    .nav-container {
      max-width: 1200px;
      margin: 0 auto;
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 0 20px;
    }
    
    .logo {
      color: white;
      font-size: 1.5rem;
      font-weight: bold;
    }
    
    .nav-menu {
      display: flex;
      gap: 15px;
      align-items: center;
    }
    
    .nav-link {
      color: white;
      text-decoration: none;
      padding: 8px 16px;
      border-radius: 4px;
      transition: background-color 0.3s;
      font-size: 0.9rem;
    }
    
    .nav-link:hover {
      background-color: rgba(255,255,255,0.1);
    }
    
    .nav-link.signup {
      background-color: #3498db;
    }
    
    .nav-link.logout {
      background-color: #95a5a6;
    }

    /* Login Form Styles */
    .container {
      max-width: 500px;
      margin: 60px auto;
      padding: 0 20px;
    }

    .login-container {
      background: white;
      border-radius: 12px;
      padding: 40px;
      box-shadow: 0 4px 6px rgba(0,0,0,0.1);
      border: 1px solid #e2e8f0;
    }

    h2 {
      text-align: center;
      color: #2c3e50;
      margin-bottom: 30px;
      font-size: 2rem;
    }

    .form-group {
      margin-bottom: 20px;
    }

    .form-group label { 
      display: block; 
      font-weight: 600; 
      margin-bottom: 8px;
      color: #2c3e50;
    }

    .form-group input { 
      width: 100%; 
      padding: 12px; 
      border: 1px solid #e2e8f0; 
      border-radius: 8px; 
      font-size: 16px;
      transition: border-color 0.3s;
    }

    .form-group input:focus {
      outline: none;
      border-color: #3498db;
      box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
    }

    .btn { 
      display: inline-block; 
      padding: 14px 30px; 
      text-decoration: none; 
      border-radius: 8px; 
      font-weight: bold; 
      transition: all 0.3s ease;
      border: none;
      cursor: pointer;
      font-size: 16px;
      width: 100%;
      margin-top: 10px;
    }

    .btn-primary { 
      background-color: #3498db; 
      color: white; 
    }

    .btn-primary:hover { 
      background-color: #2980b9; 
      transform: translateY(-2px); 
    }

    .message {
      padding: 15px;
      border-radius: 8px;
      margin-bottom: 20px;
      text-align: center;
      font-weight: 600;
    }

    .message.error {
      background-color: #fee;
      color: #c0392b;
      border: 1px solid #e74c3c;
    }

    .message.success {
      background-color: #efe;
      color: #27ae60;
      border: 1px solid #2ecc71;
    }

    .register-link {
      text-align: center;
      margin-top: 25px;
      color: #64748b;
    }

    .register-link a {
      color: #3498db;
      text-decoration: none;
      font-weight: 600;
    }

    .register-link a:hover {
      text-decoration: underline;
    }

    .role-info {
      background: #e8f4fd;
      padding: 15px;
      border-radius: 8px;
      margin: 20px 0;
      text-align: center;
      font-size: 14px;
      color: #3498db;
      border-left: 4px solid #3498db;
    }

    @media (max-width: 768px) { 
      .nav-container {
        flex-direction: column;
        gap: 15px;
      }
      
      .nav-menu {
        flex-wrap: wrap;
        justify-content: center;
      }
      
      .nav-link {
        font-size: 0.8rem;
        padding: 6px 12px;
      }

      .login-container {
        padding: 20px;
      }
    }
  </style>
</head>
<body>
  <!-- Navigation Bar -->
  <header class="nav">
    <div class="nav-container">
      <h1 class="logo">PSSPGM GETAS</h1>
      <nav class="nav-menu">
        <a href="index.php" class="nav-link">Home</a>
        <a href="index.php#about" class="nav-link">About Us</a>
        <a href="index.php#achievements" class="nav-link">Our Achievement</a>
        <a href="index.php#contact" class="nav-link">Contact Us</a>
        
        <?php if(!empty($_SESSION['user'])): ?>
          <a href="athlete_dashboard.php" class="nav-link">My Dashboard</a>
          <a href="logout.php" class="nav-link logout">Logout</a>
        <?php else: ?>
          <!-- Public Navigation -->
          <a href="register.php" class="nav-link signup">New Register</a>
          <a href="login.php" class="nav-link">Athlete Login</a>
        <?php endif; ?>
      </nav>
    </div>
  </header>

  <!-- Main Content -->
  <div class="container">
    <div class="login-container">
      <h2>Athlete Login - PSSPGM GETAS</h2>
      
      <?php if(!empty($message)): ?>
        <div class="message <?php echo strpos($message, '❌') !== false ? 'error' : 'success'; ?>">
          <?php echo htmlspecialchars($message); ?>
        </div>
      <?php endif; ?>

      <form method="post" id="loginForm">
        <div class="form-group">
          <label for="email">Email *</label>
          <input type="email" id="email" name="email" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
        </div>
        
        <div class="form-group">
          <label for="password">Password *</label>
          <input type="password" id="password" name="password" required>
        </div>

        <div class="role-info">
          💡 <strong>Athlete Login</strong><br>
          Enter your registered email and password to access your athlete dashboard.
        </div>

        <button type="submit" class="btn btn-primary">Login to Account</button>
      </form>
      
      <div class="register-link">
        Don't have an account? <a href="register.php">Register as Athlete</a>
      </div>
    </div>
  </div>

  <script>
    // Simple form enhancement
    document.addEventListener('DOMContentLoaded', function() {
      const loginForm = document.getElementById('loginForm');
      
      loginForm.addEventListener('submit', function(e) {
        const email = document.getElementById('email').value;
        const password = document.getElementById('password').value;
        
        if (!email || !password) {
          e.preventDefault();
          alert('Please fill in all required fields.');
        }
      });
    });
  </script>
</body>
</html>