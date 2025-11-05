<?php
session_start();
require_once 'db.php';

// If already logged in, redirect to appropriate dashboard
if (!empty($_SESSION['user'])) {
    $userRole = $_SESSION['user']['role'];
    if ($userRole === 'admin') {
        header("Location: admin_dashboard.php");
    } else {
        header("Location: athlete_dashboard.php");
    }
    exit;
}

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Check if it's login or registration
    if (isset($_POST['register'])) {
        // ADMIN REGISTRATION
        $fullName = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $secretKey = trim($_POST['secret_key'] ?? '');

        // Validation
        if (!$fullName || !$email || !$password || !$confirmPassword || !$secretKey) {
            $message = "❌ All fields are required.";
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = "❌ Invalid email format.";
        } elseif (strlen($password) < 8) {
            $message = "❌ Password must be at least 8 characters.";
        } elseif ($password !== $confirmPassword) {
            $message = "❌ Passwords do not match.";
        } elseif ($secretKey !== 'GETASADMIN123') { // Change this secret key as needed
            $message = "❌ Invalid secret key.";
        } else {
            try {
                // Check if email already exists
                $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $stmt->execute([$email]);
                
                if ($stmt->fetch()) {
                    $message = "❌ Email already registered.";
                } else {
                    // Create admin user
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare("INSERT INTO users (full_name, email, password_hash, role) VALUES (?,?,?,?)");
                    $stmt->execute([$fullName, $email, $hash, 'admin']);
                    
                    $message = "✅ Admin account created successfully! You can now login.";
                    $_POST = []; // Clear form
                }
            } catch (Exception $e) {
                $message = "❌ Registration failed: " . htmlspecialchars($e->getMessage());
            }
        }
    } else {
        // ADMIN LOGIN
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';

        if (!$email || !$password) {
            $message = "❌ Please enter both email and password.";
        } else {
            try {
                // Check admin credentials specifically
                $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role = 'admin'");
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

                    header("Location: admin_dashboard.php");
                    exit;
                } else {
                    $message = "❌ Invalid admin credentials or account not found.";
                }
            } catch (Exception $e) {
                $message = "❌ Login failed: " . htmlspecialchars($e->getMessage());
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Access - PSSPGM GETAS</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
  <style>
    :root {
      --primary: #b8860b;
      --primary-light: #d4af37;
      --primary-dark: #8b6914;
      --secondary: #daa520;
      --accent: #cd853f;
      --success: #22c55e;
      --warning: #f59e0b;
      --error: #ef4444;
      --background: #fefefe;
      --surface: #ffffff;
      --card: #f8fafc;
      --border: #e2e8f0;
      --border-light: #f1f5f9;
      --text: #1e293b;
      --text-light: #64748b;
      --text-muted: #94a3b8;
      --shadow: 0 10px 30px rgba(0,0,0,0.08);
      --shadow-sm: 0 2px 10px rgba(0,0,0,0.04);
      --transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
      --radius: 16px;
      --radius-sm: 12px;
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
      background: linear-gradient(135deg, #fefefe 0%, #f8fafc 100%);
      min-height: 100vh;
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
    }
    
    h1, h2, h3, h4, h5, h6 {
      font-family: 'Plus Jakarta Sans', sans-serif;
      font-weight: 700;
      line-height: 1.3;
    }

    /* Admin Container */
    .admin-container {
      background: var(--surface);
      border-radius: var(--radius);
      padding: 48px 40px;
      box-shadow: var(--shadow);
      width: 100%;
      max-width: 480px;
      position: relative;
      overflow: hidden;
      border: 1px solid var(--border-light);
      backdrop-filter: blur(10px);
    }

    .admin-container::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 6px;
      background: linear-gradient(90deg, var(--primary), var(--primary-light));
    }

    .page-header {
      text-align: center;
      margin-bottom: 36px;
    }

    .page-title {
      font-size: 2.4rem;
      margin-bottom: 12px;
      background: linear-gradient(135deg, var(--primary-dark), var(--primary));
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
      letter-spacing: -0.5px;
    }

    .page-subtitle {
      color: var(--text-light);
      font-size: 1.05rem;
      font-weight: 500;
    }

    /* Tab Container */
    .tab-container {
      display: flex;
      margin-bottom: 32px;
      background: var(--card);
      border-radius: var(--radius-sm);
      padding: 6px;
      border: 1px solid var(--border);
      box-shadow: var(--shadow-sm);
    }
    
    .tab {
      flex: 1;
      padding: 16px;
      text-align: center;
      background: none;
      border: none;
      font-size: 15px;
      font-weight: 600;
      cursor: pointer;
      color: var(--text-light);
      transition: var(--transition);
      border-radius: 10px;
      font-family: 'Plus Jakarta Sans', sans-serif;
    }
    
    .tab.active {
      background: linear-gradient(135deg, var(--primary), var(--primary-light));
      color: white;
      box-shadow: 0 4px 12px rgba(184, 134, 11, 0.3);
    }

    /* Form Styles */
    .form-section {
      display: none;
    }
    
    .form-section.active {
      display: block;
      animation: fadeIn 0.5s ease;
    }

    @keyframes fadeIn {
      from { opacity: 0; transform: translateY(10px); }
      to { opacity: 1; transform: translateY(0); }
    }

    .form-group {
      margin-bottom: 24px;
    }

    .form-group label {
      display: block;
      font-weight: 600;
      margin-bottom: 10px;
      color: var(--text);
      font-size: 0.95rem;
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .form-group input {
      width: 100%;
      padding: 16px 18px;
      border: 2px solid var(--border);
      border-radius: var(--radius-sm);
      font-size: 15px;
      transition: var(--transition);
      font-family: 'Inter', sans-serif;
      background: var(--surface);
      color: var(--text);
    }

    .form-group input:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 4px rgba(184, 134, 11, 0.1);
      background: white;
    }

    .form-group input::placeholder {
      color: var(--text-muted);
    }

    /* Buttons */
    .btn {
      width: 100%;
      padding: 18px;
      background: linear-gradient(135deg, var(--primary), var(--primary-light));
      color: white;
      border: none;
      border-radius: var(--radius-sm);
      font-size: 16px;
      font-weight: 600;
      cursor: pointer;
      margin-top: 12px;
      transition: var(--transition);
      font-family: 'Plus Jakarta Sans', sans-serif;
      box-shadow: 0 4px 15px rgba(184, 134, 11, 0.3);
      position: relative;
      overflow: hidden;
    }

    .btn::before {
      content: '';
      position: absolute;
      top: 0;
      left: -100%;
      width: 100%;
      height: 100%;
      background: linear-gradient(90deg, transparent, rgba(255,255,255,0.2), transparent);
      transition: left 0.7s;
    }

    .btn:hover {
      transform: translateY(-2px);
      box-shadow: 0 8px 25px rgba(184, 134, 11, 0.4);
    }

    .btn:hover::before {
      left: 100%;
    }

    /* Message */
    .message {
      padding: 18px 20px;
      border-radius: var(--radius-sm);
      margin-bottom: 28px;
      text-align: center;
      font-weight: 600;
      box-shadow: var(--shadow-sm);
      border-left: 4px solid;
    }

    .message.error {
      background-color: rgba(239, 68, 68, 0.05);
      color: var(--error);
      border-left-color: var(--error);
    }

    .message.success {
      background-color: rgba(34, 197, 94, 0.05);
      color: var(--success);
      border-left-color: var(--success);
    }

    /* Info Box */
    .info-box {
      background: linear-gradient(135deg, rgba(184, 134, 11, 0.05), rgba(212, 175, 55, 0.05));
      padding: 20px;
      border-radius: var(--radius-sm);
      margin: 24px 0;
      border: 1px solid var(--border);
      border-left: 4px solid var(--primary);
    }

    .info-box.warning {
      background: linear-gradient(135deg, rgba(245, 158, 11, 0.05), rgba(217, 119, 6, 0.05));
      border-left-color: var(--warning);
    }

    .info-box-title {
      font-size: 1rem;
      font-weight: 700;
      margin-bottom: 8px;
      color: var(--primary-dark);
      display: flex;
      align-items: center;
      gap: 8px;
    }

    .info-box.warning .info-box-title {
      color: var(--warning);
    }

    .info-box-content {
      color: var(--text-light);
      font-size: 0.9rem;
      line-height: 1.5;
    }

    /* Links */
    .back-link {
      text-align: center;
      margin-top: 28px;
      color: var(--text-light);
    }

    .back-link a {
      color: var(--primary);
      text-decoration: none;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: 8px;
      transition: var(--transition);
      padding: 8px 16px;
      border-radius: 8px;
    }

    .back-link a:hover {
      color: var(--primary-dark);
      background: rgba(184, 134, 11, 0.08);
      text-decoration: none;
    }

    /* Password Strength */
    .password-strength {
      height: 6px;
      background: var(--border);
      border-radius: 3px;
      margin-top: 10px;
      overflow: hidden;
    }

    .password-strength-fill {
      height: 100%;
      width: 0%;
      border-radius: 3px;
      transition: var(--transition);
    }

    .password-strength.weak .password-strength-fill {
      background: var(--error);
      width: 33%;
    }

    .password-strength.medium .password-strength-fill {
      background: var(--warning);
      width: 66%;
    }

    .password-strength.strong .password-strength-fill {
      background: var(--success);
      width: 100%;
    }

    /* Responsive */
    @media (max-width: 768px) {
      .admin-container {
        padding: 36px 28px;
        margin: 20px;
      }

      .page-title {
        font-size: 2rem;
      }

      .tab {
        padding: 14px;
        font-size: 14px;
      }
    }

    @media (max-width: 480px) {
      .admin-container {
        padding: 28px 20px;
      }

      .page-title {
        font-size: 1.8rem;
      }

      body {
        padding: 15px;
      }
    }
  </style>
</head>
<body>
  <div class="admin-container">
    <div class="page-header">
      <h1 class="page-title"><i class="fas fa-shield-alt"></i> Admin Access</h1>
      <p class="page-subtitle">PSSPGM GETAS Management System</p>
    </div>
    
    <?php if(!empty($message)): ?>
      <div class="message <?php echo strpos($message, '❌') !== false ? 'error' : 'success'; ?>">
        <?php echo htmlspecialchars($message); ?>
      </div>
    <?php endif; ?>

    <div class="tab-container">
      <button class="tab active" onclick="showForm('login')">
        <i class="fas fa-sign-in-alt"></i> Admin Login
      </button>
      <button class="tab" onclick="showForm('register')">
        <i class="fas fa-user-plus"></i> New Admin
      </button>
    </div>

    <!-- Login Form -->
    <div id="loginForm" class="form-section active">
      <form method="post">
        <div class="form-group">
          <label for="login_email"><i class="fas fa-envelope"></i> Admin Email</label>
          <input type="email" id="login_email" name="email" placeholder="Enter admin email" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
        </div>
        
        <div class="form-group">
          <label for="login_password"><i class="fas fa-lock"></i> Password</label>
          <input type="password" id="login_password" name="password" placeholder="Enter password" required>
        </div>

        <button type="submit" class="btn">
          <i class="fas fa-sign-in-alt"></i> Admin Login
        </button>
      </form>
    </div>

    <!-- Registration Form -->
    <div id="registerForm" class="form-section">
      <form method="post">
        <input type="hidden" name="register" value="1">
        
        <div class="form-group">
          <label for="full_name"><i class="fas fa-user"></i> Full Name</label>
          <input type="text" id="full_name" name="full_name" placeholder="Enter full name" required value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
        </div>
        
        <div class="form-group">
          <label for="register_email"><i class="fas fa-envelope"></i> Email Address</label>
          <input type="email" id="register_email" name="email" placeholder="Enter email address" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
        </div>
        
        <div class="form-group">
          <label for="register_password"><i class="fas fa-lock"></i> Password</label>
          <input type="password" id="register_password" name="password" placeholder="Minimum 8 characters" required minlength="8">
          <div class="password-strength" id="passwordStrength">
            <div class="password-strength-fill"></div>
          </div>
        </div>
        
        <div class="form-group">
          <label for="confirm_password"><i class="fas fa-lock"></i> Confirm Password</label>
          <input type="password" id="confirm_password" name="confirm_password" placeholder="Confirm your password" required>
        </div>
        
        <div class="form-group">
          <label for="secret_key"><i class="fas fa-key"></i> Secret Key</label>
          <input type="password" id="secret_key" name="secret_key" placeholder="Enter secret key" required>
        </div>

        <div class="info-box warning">
          <div class="info-box-title">
            <i class="fas fa-exclamation-triangle"></i> Security Notice
          </div>
          <div class="info-box-content">
            • Contact system administrator for the secret key<br>
            • Admin accounts have full system access<br>
            • Keep credentials secure and confidential
          </div>
        </div>

        <button type="submit" class="btn">
          <i class="fas fa-user-shield"></i> Create Admin Account
        </button>
      </form>
    </div>
    
    <div class="back-link">
      <a href="login.php"><i class="fas fa-arrow-left"></i> Back to Main Login</a>
    </div>
  </div>

  <script>
    function showForm(formType) {
      // Update tabs
      document.querySelectorAll('.tab').forEach(tab => {
        tab.classList.remove('active');
      });
      event.target.classList.add('active');
      
      // Show selected form
      document.getElementById('loginForm').classList.remove('active');
      document.getElementById('registerForm').classList.remove('active');
      document.getElementById(formType + 'Form').classList.add('active');
    }

    // Password strength indicator and confirmation validation
    document.addEventListener('DOMContentLoaded', function() {
      const password = document.getElementById('register_password');
      const confirmPassword = document.getElementById('confirm_password');
      const passwordStrength = document.getElementById('passwordStrength');
      
      function validatePassword() {
        // Password strength
        const strength = calculatePasswordStrength(password.value);
        passwordStrength.className = 'password-strength ' + strength;
        
        // Password confirmation
        if (confirmPassword.value) {
          if (password.value !== confirmPassword.value) {
            confirmPassword.style.borderColor = '#ef4444';
          } else {
            confirmPassword.style.borderColor = '#22c55e';
          }
        }
      }
      
      function calculatePasswordStrength(password) {
        if (password.length === 0) return '';
        if (password.length < 6) return 'weak';
        if (password.length < 10) return 'medium';
        
        const hasUpper = /[A-Z]/.test(password);
        const hasLower = /[a-z]/.test(password);
        const hasNumbers = /\d/.test(password);
        const hasSpecial = /[!@#$%^&*(),.?":{}|<>]/.test(password);
        
        const strength = [hasUpper, hasLower, hasNumbers, hasSpecial].filter(Boolean).length;
        
        if (strength < 2) return 'weak';
        if (strength < 4) return 'medium';
        return 'strong';
      }
      
      password.addEventListener('input', validatePassword);
      confirmPassword.addEventListener('input', validatePassword);
    });
  </script>
</body>
</html>