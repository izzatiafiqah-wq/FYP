<?php
session_start();
require_once 'db.php';

$message = "";

// Process form submission
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Collect and sanitize form data
    $full_name = trim($_POST['full_name'] ?? '');
    $ic_number = trim($_POST['ic_number'] ?? '');
    $gender = trim($_POST['gender'] ?? '');
    $date_of_birth = trim($_POST['date_of_birth'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $emergency_contact = trim($_POST['emergency_contact'] ?? '');
    $emergency_phone = trim($_POST['emergency_phone'] ?? '');
    $tshirt_size = trim($_POST['tshirt_size'] ?? '');
    $shirt_type = trim($_POST['shirt_type'] ?? '');
    $weight_category = trim($_POST['weight_category'] ?? '');
    $training_plan = trim($_POST['training_plan'] ?? '');
    
    // Validation
    $errors = [];
    
    // Required fields validation
    $required_fields = [
        'full_name', 'ic_number', 'gender', 'date_of_birth', 'address', 
        'email', 'password', 'emergency_contact', 'emergency_phone', 
        'tshirt_size', 'shirt_type', 'training_plan'
    ];
    
    foreach ($required_fields as $field) {
        if (empty($_POST[$field])) {
            $errors[] = ucfirst(str_replace('_', ' ', $field)) . " is required.";
        }
    }
    
    // Email validation
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address.";
    }
    
    // Password length
    if (strlen($password) < 6) {
        $errors[] = "Password must be at least 6 characters long.";
    }
    
    // IC number format (basic validation)
    if (!preg_match('/^\d{6}-\d{2}-\d{4}$/', $ic_number)) {
        $errors[] = "Please enter a valid IC number format (123456-12-1234).";
    }
    
    // Check if email already exists
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->fetch()) {
                $errors[] = "This email is already registered.";
            }
        } catch (Exception $e) {
            $errors[] = "Database error: " . $e->getMessage();
        }
    }
    
    // Check if IC number already exists
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE ic_number = ?");
            $stmt->execute([$ic_number]);
            if ($stmt->fetch()) {
                $errors[] = "This IC number is already registered.";
            }
        } catch (Exception $e) {
            $errors[] = "Database error: " . $e->getMessage();
        }
    }
    
    // If no errors, insert into database
    if (empty($errors)) {
        try {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Insert user with correct column names matching your table
            $stmt = $pdo->prepare("
                INSERT INTO users 
                (full_name, email, password_hash, phone, address, role, ic_number, gender, date_of_birth, status, emergency_contact, emergency_phone, tshirt_size, shirt_type, weight_category) 
                VALUES (?, ?, ?, ?, ?, 'athlete', ?, ?, ?, 'active', ?, ?, ?, ?, ?)
            ");
            
            $stmt->execute([
                $full_name, 
                $email, 
                $hashed_password, 
                $phone, 
                $address, 
                $ic_number, 
                $gender, 
                $date_of_birth,
                $emergency_contact,
                $emergency_phone,
                $tshirt_size,
                $shirt_type,
                $weight_category
            ]);
            
            $user_id = $pdo->lastInsertId();
            
            // Insert user plan
            $monthly_fee = 0;
            switch($training_plan) {
                case 'basic':
                    $monthly_fee = 25.0;
                    break;
                case 'olahraga_seni':
                    $monthly_fee = 30.0;
                    break;
                case 'basic_olahraga_seni':
                    $monthly_fee = 40.0;
                    break;
            }
            
            $registration_fee = 40.00;
            $total_first_payment = $monthly_fee + $registration_fee;
            
            $stmt = $pdo->prepare("
                INSERT INTO user_plans 
                (user_id, plan_type, monthly_fee, registration_fee, total_first_payment, start_date, status) 
                VALUES (?, ?, ?, ?, ?, CURDATE(), 'active')
            ");
            
            $stmt->execute([
                $user_id,
                $training_plan,
                $monthly_fee,
                $registration_fee,
                $total_first_payment
            ]);
            
            $message = "success:Registration successful! You can now login.";
            
            // Clear form
            $_POST = [];
            
        } catch (Exception $e) {
            $errors[] = "Registration failed: " . $e->getMessage();
            // For debugging - remove in production
            error_log("Database Error: " . $e->getMessage());
        }
    }
    
    // If there are errors, show them
    if (!empty($errors)) {
        $message = "error:" . implode("<br>", $errors);
    }
}

// Split message into type and content
$message_type = '';
$message_content = '';
if (!empty($message)) {
    $message_parts = explode(':', $message, 2);
    $message_type = $message_parts[0];
    $message_content = $message_parts[1] ?? '';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Athlete Registration - PSSPGM GETAS</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <style>
    :root {
      --primary: #1a365d;
      --primary-light: #2d4a7c;
      --secondary: #d4af37;
      --accent: #dc2626;
      --success: #059669;
      --light: #f8fafc;
      --light-gray: #f1f5f9;
      --border: #e2e8f0;
      --text: #1e293b;
      --text-light: #64748b;
      --text-muted: #94a3b8;
      --white: #ffffff;
      --shadow: 0 1px 3px rgba(0,0,0,0.1);
      --shadow-lg: 0 4px 6px -1px rgba(0,0,0,0.1);
      --transition: all 0.2s ease;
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
      background: linear-gradient(135deg, var(--light) 0%, var(--light-gray) 100%);
      min-height: 100vh;
    }
    
    h1, h2, h3, h4, h5, h6 {
      font-weight: 600;
      line-height: 1.3;
      margin-bottom: 0.5rem;
    }
    
    .container {
      max-width: 1000px;
      margin: 0 auto;
      padding: 0 20px;
    }

    /* === MINIMALIST NAVIGATION === */
    .navbar {
      background: var(--white);
      border-bottom: 1px solid var(--border);
      position: fixed;
      width: 100%;
      top: 0;
      z-index: 1000;
      padding: 1rem 0;
    }
    
    .nav-container {
      display: flex;
      justify-content: space-between;
      align-items: center;
      max-width: 1200px;
      margin: 0 auto;
      padding: 0 20px;
    }
    
    .logo {
      font-size: 1.5rem;
      font-weight: 700;
      color: var(--primary);
      text-decoration: none;
      display: flex;
      align-items: center;
      gap: 10px;
    }
    
    .nav-menu {
      display: flex;
      gap: 8px;
      align-items: center;
    }
    
    .nav-link {
      color: var(--text-light);
      text-decoration: none;
      font-weight: 500;
      padding: 8px 16px;
      border-radius: 6px;
      transition: var(--transition);
      font-size: 0.9rem;
    }
    
    .nav-link:hover {
      color: var(--primary);
      background: var(--light-gray);
    }
    
    .nav-link.active {
      color: var(--primary);
      background: var(--light-gray);
      font-weight: 600;
    }

    /* === MINIMALIST FORM LAYOUT === */
    .form-wrapper {
      padding: 120px 0 60px;
    }

    .form-container {
      background: var(--white);
      border-radius: 12px;
      padding: 40px;
      box-shadow: var(--shadow-lg);
      border: 1px solid var(--border);
    }

    .form-header {
      text-align: center;
      margin-bottom: 40px;
      padding-bottom: 30px;
      border-bottom: 1px solid var(--border);
    }

    .form-title {
      font-size: 2rem;
      color: var(--primary);
      margin-bottom: 8px;
    }

    .form-subtitle {
      color: var(--text-light);
      font-size: 1.1rem;
    }

    /* Form Sections */
    .form-section {
      margin-bottom: 40px;
    }

    .section-title {
      font-size: 1.25rem;
      color: var(--primary);
      margin-bottom: 20px;
      display: flex;
      align-items: center;
      gap: 10px;
      font-weight: 600;
    }

    .section-title i {
      color: var(--secondary);
      font-size: 1.1rem;
    }

    .form-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      gap: 20px;
    }

    .form-group {
      margin-bottom: 20px;
    }

    .form-group label {
      display: block;
      font-weight: 500;
      margin-bottom: 6px;
      color: var(--text);
      font-size: 0.9rem;
    }

    .form-group.required label:after {
      content: ' *';
      color: var(--accent);
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
      width: 100%;
      padding: 12px 14px;
      border: 1px solid var(--border);
      border-radius: 8px;
      font-size: 14px;
      transition: var(--transition);
      font-family: 'Inter', sans-serif;
      background: var(--white);
      color: var(--text);
    }

    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(26, 54, 93, 0.1);
    }

    .help-text {
      color: var(--text-muted);
      font-size: 0.8rem;
      margin-top: 4px;
    }

    /* Plan Selection - HORIZONTAL LAYOUT */
    .plans-container {
      display: flex;
      justify-content: center;
      gap: 20px;
      margin: 25px 0;
      flex-wrap: wrap;
    }

    .plan-item {
      background: var(--white);
      border: 1px solid var(--border);
      border-radius: 10px;
      padding: 25px 20px;
      cursor: pointer;
      transition: var(--transition);
      text-align: center;
      position: relative;
      flex: 1;
      min-width: 250px;
      max-width: 300px;
    }

    .plan-item:hover {
      border-color: var(--primary);
      transform: translateY(-3px);
      box-shadow: var(--shadow-lg);
    }

    .plan-item.selected {
      border-color: var(--primary);
      background: var(--light);
      transform: translateY(-3px);
    }

    .plan-item input[type="radio"] {
      display: none;
    }

    .plan-name {
      font-weight: 600;
      color: var(--primary);
      margin-bottom: 10px;
      font-size: 1.2rem;
    }

    .plan-price {
      color: var(--success);
      font-weight: bold;
      font-size: 1.4rem;
      margin-bottom: 12px;
    }

    .plan-description {
      color: var(--text-light);
      font-size: 0.9rem;
      line-height: 1.4;
      margin-bottom: 15px;
      min-height: 40px;
    }

    .plan-features {
      text-align: left;
      margin-top: 15px;
      font-size: 0.85rem;
    }

    .plan-feature {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 8px;
      color: var(--text);
    }

    .plan-feature i {
      color: var(--success);
      font-size: 0.75rem;
    }

    .popular-badge {
      position: absolute;
      top: -10px;
      right: 20px;
      background: var(--secondary);
      color: var(--white);
      padding: 5px 12px;
      border-radius: 12px;
      font-size: 0.75rem;
      font-weight: 600;
    }

    /* T-shirt Size Selection */
    .tshirt-sizes {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(70px, 1fr));
      gap: 8px;
      margin: 15px 0;
    }

    .tshirt-size-item {
      background: var(--white);
      border: 1px solid var(--border);
      border-radius: 6px;
      padding: 12px 8px;
      text-align: center;
      cursor: pointer;
      transition: var(--transition);
      font-weight: 500;
      color: var(--text);
      font-size: 0.9rem;
    }

    .tshirt-size-item:hover {
      border-color: var(--primary);
    }

    .tshirt-size-item.selected {
      border-color: var(--primary);
      background: var(--primary);
      color: white;
    }

    .tshirt-size-item input[type="radio"] {
      display: none;
    }

    /* Shirt Type Selection - UPDATED DESIGN */
    .shirt-types {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 12px;
      margin: 15px 0;
    }

    .shirt-type-item {
      background: var(--white);
      border: 1px solid var(--border);
      border-radius: 8px;
      padding: 15px 10px;
      text-align: center;
      cursor: pointer;
      transition: var(--transition);
      font-weight: 600;
      color: var(--text);
      min-height: 100px;
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: center;
    }

    .shirt-type-item:hover {
      border-color: var(--primary);
      transform: translateY(-2px);
    }

    .shirt-type-item.selected {
      border-color: var(--primary);
      background: var(--light);
    }

    .shirt-type-item input[type="radio"] {
      display: none;
    }

    .shirt-type-icon {
      font-size: 1.5rem;
      margin-bottom: 8px;
      color: var(--primary);
    }

    .shirt-type-name {
      font-size: 0.9rem;
      margin-bottom: 4px;
    }

    .shirt-type-desc {
      font-size: 0.75rem;
      color: var(--text-light);
      font-weight: normal;
    }

    /* Fee Summary */
    .fee-summary {
      background: var(--light);
      padding: 25px;
      border-radius: 10px;
      margin: 25px 0;
      border: 1px solid var(--border);
      max-width: 400px;
      margin-left: auto;
      margin-right: auto;
    }

    .fee-item {
      display: flex;
      justify-content: space-between;
      margin-bottom: 10px;
      padding: 8px 0;
      border-bottom: 1px solid var(--border);
    }

    .fee-item:last-child {
      border-bottom: none;
      font-weight: bold;
      font-size: 1.2rem;
      color: var(--primary);
    }

    .fee-label {
      color: var(--text-light);
    }

    .fee-amount {
      font-weight: bold;
      color: var(--success);
    }

    /* Buttons */
    .btn {
      display: inline-flex;
      align-items: center;
      gap: 0.6rem;
      padding: 14px 32px;
      background: var(--primary);
      color: var(--white);
      text-decoration: none;
      border-radius: 8px;
      font-weight: 600;
      transition: var(--transition);
      border: none;
      cursor: pointer;
      font-size: 1rem;
      text-align: center;
      width: 100%;
      margin-top: 20px;
      justify-content: center;
    }

    .btn:hover {
      background: var(--primary-light);
      transform: translateY(-1px);
    }

    /* Message */
    .message {
      padding: 16px 20px;
      border-radius: 8px;
      margin-bottom: 25px;
      text-align: center;
      font-weight: 500;
      font-size: 0.9rem;
    }

    .message.error {
      background-color: #fef2f2;
      color: var(--accent);
      border: 1px solid #fecaca;
    }

    .message.success {
      background-color: #f0fdf4;
      color: var(--success);
      border: 1px solid #bbf7d0;
    }

    /* Login Link */
    .login-link {
      text-align: center;
      margin-top: 25px;
      color: var(--text-light);
      font-size: 0.9rem;
    }

    .login-link a {
      color: var(--primary);
      text-decoration: none;
      font-weight: 500;
    }

    .login-link a:hover {
      text-decoration: underline;
    }

    /* Responsive */
    @media (max-width: 1024px) {
      .plans-container {
        gap: 15px;
      }
      
      .plan-item {
        min-width: 220px;
      }
      
      .shirt-types {
        grid-template-columns: repeat(3, 1fr);
      }
    }

    @media (max-width: 768px) {
      .form-container {
        padding: 30px 20px;
      }
      
      .form-wrapper {
        padding: 100px 0 40px;
      }
      
      .form-title {
        font-size: 1.75rem;
      }
      
      .form-grid {
        grid-template-columns: 1fr;
      }
      
      .plans-container {
        flex-direction: column;
        align-items: center;
      }
      
      .plan-item {
        min-width: 100%;
        max-width: 350px;
      }
      
      .tshirt-sizes {
        grid-template-columns: repeat(4, 1fr);
      }
      
      .shirt-types {
        grid-template-columns: repeat(3, 1fr);
        gap: 10px;
      }
      
      .shirt-type-item {
        padding: 12px 8px;
        min-height: 90px;
      }
      
      .nav-container {
        flex-direction: column;
        gap: 15px;
      }
      
      .nav-menu {
        flex-wrap: wrap;
        justify-content: center;
      }
    }

    @media (max-width: 480px) {
      .tshirt-sizes {
        grid-template-columns: repeat(3, 1fr);
      }
      
      .form-section {
        margin-bottom: 30px;
      }
      
      .form-title {
        font-size: 1.5rem;
      }
      
      .plan-item {
        padding: 20px 15px;
      }
      
      .shirt-types {
        grid-template-columns: repeat(3, 1fr);
        gap: 8px;
      }
      
      .shirt-type-item {
        padding: 10px 6px;
        min-height: 85px;
      }
      
      .shirt-type-icon {
        font-size: 1.3rem;
      }
      
      .shirt-type-name {
        font-size: 0.85rem;
      }
      
      .shirt-type-desc {
        font-size: 0.7rem;
      }
    }
  </style>
</head>
<body>
  <!-- Minimalist Navigation Bar -->
  <header class="navbar">
    <div class="nav-container">
      <a href="index.php" class="logo">
        <img src="img/getas.jpg" alt="Getas Logo" style="width: 80px; height: auto;">
        <span>PSSPGM GETAS</span>
      </a>
      <nav class="nav-menu">
        <a href="index.php" class="nav-link">Home</a>
        <a href="login.php" class="nav-link">Login</a>
        <a href="register.php" class="nav-link active">Register</a>
      </nav>
    </div>
  </header>

  <!-- Main Content -->
  <div class="form-wrapper">
    <div class="container">
      <div class="form-container">
        <div class="form-header">
          <h1 class="form-title">Athlete Registration</h1>
          <p class="form-subtitle">Join PSSPGM GETAS and start your silat journey</p>
        </div>
        
        <?php if(!empty($message_content)): ?>
          <div class="message <?php echo $message_type === 'success' ? 'success' : 'error'; ?>">
            <?php echo $message_content; ?>
          </div>
        <?php endif; ?>

        <form method="post" id="registerForm">
          <!-- Personal Information Section -->
          <div class="form-section">
            <h3 class="section-title"><i class="fas fa-user"></i> Personal Information</h3>
            <div class="form-grid">
              <div class="form-group required">
                <label for="full_name">Full Name</label>
                <input type="text" id="full_name" name="full_name" required value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
              </div>
              
              <div class="form-group required">
                <label for="ic_number">IC Number</label>
                <input type="text" id="ic_number" name="ic_number" placeholder="123456-12-1234" required value="<?php echo htmlspecialchars($_POST['ic_number'] ?? ''); ?>">
                <div class="help-text">Format: 123456-12-1234</div>
              </div>
              
              <div class="form-group required">
                <label for="gender">Gender</label>
                <select id="gender" name="gender" required>
                  <option value="">Select Gender</option>
                  <option value="male" <?php echo ($_POST['gender'] ?? '') === 'male' ? 'selected' : ''; ?>>Male</option>
                  <option value="female" <?php echo ($_POST['gender'] ?? '') === 'female' ? 'selected' : ''; ?>>Female</option>
                </select>
              </div>
              
              <div class="form-group required">
                <label for="date_of_birth">Date of Birth</label>
                <input type="date" id="date_of_birth" name="date_of_birth" required value="<?php echo htmlspecialchars($_POST['date_of_birth'] ?? ''); ?>">
              </div>
              
              <div class="form-group required" style="grid-column: 1 / -1;">
                <label for="address">Full Address</label>
                <textarea id="address" name="address" rows="2" placeholder="House No, Street, City, State, Postcode" required><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
              </div>
              
              <div class="form-group">
                <label for="phone">Contact Number</label>
                <input type="tel" id="phone" name="phone" placeholder="012-3456789" value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
              </div>
              
              <div class="form-group required">
                <label for="email">Email Address</label>
                <input type="email" id="email" name="email" required value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
              </div>
              
              <div class="form-group required">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required minlength="6">
                <div class="help-text">Minimum 6 characters</div>
              </div>
            </div>
          </div>

          <!-- Emergency Contact Section -->
          <div class="form-section">
            <h3 class="section-title"><i class="fas fa-phone"></i> Emergency Contact</h3>
            <div class="form-grid">
              <div class="form-group required">
                <label for="emergency_contact">Emergency Contact Name</label>
                <input type="text" id="emergency_contact" name="emergency_contact" required value="<?php echo htmlspecialchars($_POST['emergency_contact'] ?? ''); ?>">
              </div>
              
              <div class="form-group required">
                <label for="emergency_phone">Emergency Contact Phone</label>
                <input type="tel" id="emergency_phone" name="emergency_phone" required value="<?php echo htmlspecialchars($_POST['emergency_phone'] ?? ''); ?>">
              </div>
            </div>
          </div>

          <!-- Sports Information Section -->
          <div class="form-section">
            <h3 class="section-title"><i class="fas fa-dumbbell"></i> Sports Information</h3>
            <div class="form-grid">
              <div class="form-group required">
                <label>T-shirt Size</label>
                <div class="tshirt-sizes">
                  <?php 
                  $sizes = ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'];
                  foreach ($sizes as $size): 
                  ?>
                    <div class="tshirt-size-item" data-size="<?php echo $size; ?>">
                      <input type="radio" id="size_<?php echo strtolower($size); ?>" name="tshirt_size" value="<?php echo $size; ?>" <?php echo ($_POST['tshirt_size'] ?? '') === $size ? 'checked' : ''; ?> required>
                      <label for="size_<?php echo strtolower($size); ?>"><?php echo $size; ?></label>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
              
              <div class="form-group required">
                <label>Shirt Type</label>
                <div class="shirt-types">
                  <div class="shirt-type-item" data-type="short_sleeve">
                    <input type="radio" id="shirt_lengan_pendek" name="shirt_type" value="short_sleeve" <?php echo ($_POST['shirt_type'] ?? '') === 'short_sleeve' ? 'checked' : ''; ?> required>
                    <div class="shirt-type-icon"><i class="fas fa-tshirt"></i></div>
                    <div class="shirt-type-name">Short Sleeve</div>
                  </div>
                  
                  <div class="shirt-type-item" data-type="Long Sleeve">
                    <input type="radio" id="long_sleeve_shirt" name="shirt_type" value="long_sleeve" <?php echo ($_POST['shirt_type'] ?? '') === 'long_sleeve' ? 'checked' : ''; ?> required>
                    <div class="shirt-type-icon"><i class="fas fa-tshirt"></i></div>
                    <div class="shirt-type-name">Long Sleeve</div>
                  </div>
                  
                  <div class="shirt-type-item" data-type="muslimah">
                    <input type="radio" id="shirt_muslimah" name="shirt_type" value="muslimah" <?php echo ($_POST['shirt_type'] ?? '') === 'muslimah' ? 'checked' : ''; ?> required>
                    <div class="shirt-type-icon"><i class="fas fa-female"></i></div>
                    <div class="shirt-type-name">Muslimah</div>
                    <div class="shirt-type-desc">For female athletes</div>
                  </div>
                </div>
              </div>
              
              <div class="form-group">
                <label for="weight_category">Weight Category (Optional)</label>
                <select id="weight_category" name="weight_category">
                  <option value="">Select Weight Category</option>
                  <option value="below_29" <?php echo ($_POST['weight_category'] ?? '') === 'below_29' ? 'selected' : ''; ?>>Below 29kg</option>
                  <option value="below_39" <?php echo ($_POST['weight_category'] ?? '') === 'below_39' ? 'selected' : ''; ?>>Below 39kg</option>
                  <option value="below_45" <?php echo ($_POST['weight_category'] ?? '') === 'below_45' ? 'selected' : ''; ?>>Below 45kg</option>
                  <option value="45_50" <?php echo ($_POST['weight_category'] ?? '') === '45_50' ? 'selected' : ''; ?>>45-50kg</option>
                  <option value="51_55" <?php echo ($_POST['weight_category'] ?? '') === '51_55' ? 'selected' : ''; ?>>51-55kg</option>
                  <option value="56_60" <?php echo ($_POST['weight_category'] ?? '') === '56_60' ? 'selected' : ''; ?>>56-60kg</option>
                  <option value="61_65" <?php echo ($_POST['weight_category'] ?? '') === '61_65' ? 'selected' : ''; ?>>61-65kg</option>
                  <option value="66_70" <?php echo ($_POST['weight_category'] ?? '') === '66_70' ? 'selected' : ''; ?>>66-70kg</option>
                  <option value="above_70" <?php echo ($_POST['weight_category'] ?? '') === 'above_70' ? 'selected' : ''; ?>>Above 70kg</option>
                </select>
              </div>
            </div>
          </div>

          <!-- Training Plans Section - HORIZONTAL LAYOUT -->
          <div class="form-section">
            <h3 class="section-title"><i class="fas fa-clipboard-list"></i> Training Plans</h3>
            <p class="help-text" style="margin-bottom: 20px; text-align: center;">Select one training plan:</p>
            
            <!-- Horizontal Plans Container -->
            <div class="plans-container">
              <!-- Basic Plan -->
              <div class="plan-item" data-plan="basic">
                <input type="radio" id="plan_basic" name="training_plan" value="basic" <?php echo ($_POST['training_plan'] ?? '') === 'basic' ? 'checked' : ''; ?> required>
                <div class="plan-name">Basic Training</div>
                <div class="plan-price">RM25/month</div>
                <div class="plan-description">Fundamental techniques for beginners</div>
                <div class="plan-features">
                  <div class="plan-feature"><i class="fas fa-check"></i> Basic techniques</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> Self-defense</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> 2 sessions/week</div>
                </div>
              </div>
              
              <!-- Olahraga & Seni Plan -->
              <div class="plan-item" data-plan="olahraga_seni">
                <input type="radio" id="plan_olahraga_seni" name="training_plan" value="olahraga_seni" <?php echo ($_POST['training_plan'] ?? '') === 'olahraga_seni' ? 'checked' : ''; ?> required>
                <div class="plan-name">Olahraga & Seni</div>
                <div class="plan-price">RM30/month</div>
                <div class="plan-description">Sports & competition training</div>
                <div class="plan-features">
                  <div class="plan-feature"><i class="fas fa-check"></i> Sports techniques</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> Competition prep</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> 3 sessions/week</div>
                </div>
              </div>
              
              <!-- Complete Plan -->
              <div class="plan-item" data-plan="basic_olahraga_seni">
                <div class="popular-badge">POPULAR</div>
                <input type="radio" id="plan_complete" name="training_plan" value="basic_olahraga_seni" <?php echo ($_POST['training_plan'] ?? '') === 'basic_olahraga_seni' ? 'checked' : ''; ?> required>
                <div class="plan-name">Complete Training</div>
                <div class="plan-price">RM40/month</div>
                <div class="plan-description">Full access to all programs</div>
                <div class="plan-features">
                  <div class="plan-feature"><i class="fas fa-check"></i> All techniques</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> Full training</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> Unlimited sessions</div>
                </div>
              </div>
            </div>

            <!-- Fee Summary -->
            <div id="feeSummary" class="fee-summary">
              <h4 style="margin-top: 0; text-align: center; color: var(--primary); font-size: 1.1rem;">Fee Summary</h4>
              <div class="fee-item">
                <span class="fee-label">Registration Fee:</span>
                <span class="fee-amount">RM<span id="registrationAmount">40.00</span></span>
              </div>
              <div class="fee-item">
                <span class="fee-label">Monthly Training Fee:</span>
                <span class="fee-amount">RM<span id="monthlyAmount">0.00</span></span>
              </div>
              <div class="fee-item">
                <span class="fee-label">Total First Payment:</span>
                <span class="fee-amount">RM<span id="totalAmount">40.00</span></span>
              </div>
              <div style="text-align: center; margin-top: 10px; color: var(--text-light); font-size: 0.8rem;">
                Includes GETAS Uniform • Payment instructions sent after registration
              </div>
            </div>
          </div>

          <button type="submit" class="btn"><i class="fas fa-user-plus"></i> Complete Registration</button>
        </form>
        
        <div class="login-link">
          Already have an account? <a href="login.php">Login here</a>
        </div>
      </div>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      // Plan selection
      const planItems = document.querySelectorAll('.plan-item');
      const tshirtSizeItems = document.querySelectorAll('.tshirt-size-item');
      const shirtTypeItems = document.querySelectorAll('.shirt-type-item');
      const monthlyAmount = document.getElementById('monthlyAmount');
      const totalAmount = document.getElementById('totalAmount');
      const registrationFee = 40.00;
      
      // Update plan selection and calculate fees
      function updatePlanSelection() {
        const selectedPlan = document.querySelector('input[name="training_plan"]:checked');
        
        let monthlyFee = 0;
        
        // Calculate monthly fee based on selection
        if (selectedPlan) {
          switch(selectedPlan.value) {
            case 'basic':
              monthlyFee = 25.0;
              break;
            case 'olahraga_seni':
              monthlyFee = 30.0;
              break;
            case 'basic_olahraga_seni':
              monthlyFee = 40.0;
              break;
          }
        }
        
        // Update visual selection
        planItems.forEach(item => {
          const radio = item.querySelector('input[type="radio"]');
          if (radio.checked) {
            item.classList.add('selected');
          } else {
            item.classList.remove('selected');
          }
        });
        
        // Update fee display
        monthlyAmount.textContent = monthlyFee.toFixed(2);
        totalAmount.textContent = (registrationFee + monthlyFee).toFixed(2);
      }
      
      // T-shirt size selection
      function updateTshirtSizeSelection() {
        tshirtSizeItems.forEach(item => {
          const radio = item.querySelector('input[type="radio"]');
          if (radio.checked) {
            item.classList.add('selected');
          } else {
            item.classList.remove('selected');
          }
        });
      }
      
      // Shirt type selection
      function updateShirtTypeSelection() {
        shirtTypeItems.forEach(item => {
          const radio = item.querySelector('input[type="radio"]');
          if (radio.checked) {
            item.classList.add('selected');
          } else {
            item.classList.remove('selected');
          }
        });
      }
      
      // Plan item click handlers
      planItems.forEach(item => {
        item.addEventListener('click', function(e) {
          if (e.target.type !== 'radio') {
            const radio = this.querySelector('input[type="radio"]');
            radio.checked = true;
            updatePlanSelection();
          }
        });
      });
      
      // T-shirt size click handlers
      tshirtSizeItems.forEach(item => {
        item.addEventListener('click', function(e) {
          if (e.target.type !== 'radio') {
            const radio = this.querySelector('input[type="radio"]');
            radio.checked = true;
            updateTshirtSizeSelection();
          }
        });
      });
      
      // Shirt type click handlers
      shirtTypeItems.forEach(item => {
        item.addEventListener('click', function(e) {
          if (e.target.type !== 'radio') {
            const radio = this.querySelector('input[type="radio"]');
            radio.checked = true;
            updateShirtTypeSelection();
          }
        });
      });
      
      // Initialize
      updatePlanSelection();
      updateTshirtSizeSelection();
      updateShirtTypeSelection();
      
      // IC Number formatting
      const icInput = document.getElementById('ic_number');
      icInput.addEventListener('input', function(e) {
        let value = e.target.value.replace(/\D/g, '');
        if (value.length > 6) {
          value = value.substring(0, 6) + '-' + value.substring(6);
        }
        if (value.length > 9) {
          value = value.substring(0, 9) + '-' + value.substring(9);
        }
        e.target.value = value.substring(0, 14);
      });
    });
  </script>
</body>
</html>