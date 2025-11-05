<?php
session_start();
require_once 'db.php';

// Check if user is admin
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit;
}

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $role = $_POST['role'] ?? 'athlete';
    $status = $_POST['status'] ?? 'active';
    $password = $_POST['password'] ?? '';

    // Validation
    if (!$fullName || !$email || !$password) {
        $message = "❌ Name, email, and password are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "❌ Invalid email format.";
    } elseif (strlen($password) < 6) {
        $message = "❌ Password must be at least 6 characters.";
    } else {
        try {
            // Check if email exists
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            
            if ($stmt->fetch()) {
                $message = "❌ Email already exists.";
            } else {
                // Create user
                $hash = password_hash($password, PASSWORD_BCRYPT);
                $stmt = $pdo->prepare("
                    INSERT INTO users (full_name, email, phone, address, password_hash, role, status) 
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$fullName, $email, $phone, $address, $hash, $role, $status]);
                
                $message = "✅ User created successfully!";
                header("Location: manage_users.php?message=" . urlencode($message));
                exit;
            }
        } catch (Exception $e) {
            $message = "❌ Failed to create user: " . $e->getMessage();
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Add New User - PSSPGM GETAS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .admin-container {
            max-width: 1200px;
            margin: 0 auto;
        }

        /* Navigation Styles */
        .nav {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 1rem 0;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
        }
        
        .nav-container {
            max-width: 1200px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 30px;
        }
        
        .logo {
            color: #2c3e50;
            font-size: 1.5rem;
            font-weight: bold;
            display: flex;
            align-items: center;
            gap: 10px;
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
            color: #2c3e50;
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

        /* Main Content */
        .container {
            max-width: 1000px;
            margin: 0 auto;
        }

        .page-header {
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.95), rgba(255, 255, 255, 0.85));
            backdrop-filter: blur(10px);
            color: #2c3e50;
            padding: 30px 40px;
            border-radius: 20px;
            margin-bottom: 30px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            position: relative;
            overflow: hidden;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            width: 200px;
            height: 200px;
            background: linear-gradient(135deg, #e74c3c22, #3498db22);
            border-radius: 50%;
            transform: translate(50px, -50px);
        }

        .page-title {
            font-size: 2.5rem;
            margin-bottom: 10px;
            font-weight: 700;
            background: linear-gradient(135deg, #e74c3c, #3498db);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            display: flex;
            align-items: center;
            gap: 15px;
        }

        .page-subtitle {
            font-size: 1.1rem;
            color: #7f8c8d;
            font-weight: 500;
        }

        /* Form Styles */
        .form-container {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            padding: 40px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            margin-bottom: 30px;
        }

        .form-header {
            display: flex;
            align-items: center;
            gap: 15px;
            margin-bottom: 30px;
            padding-bottom: 20px;
            border-bottom: 2px solid #f8f9fa;
        }

        .form-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #e74c3c, #c0392b);
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.5rem;
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.3);
        }

        .form-title {
            font-size: 1.8rem;
            font-weight: 700;
            color: #2c3e50;
        }

        .form-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 25px;
            margin-bottom: 30px;
        }

        @media (max-width: 768px) {
            .form-grid {
                grid-template-columns: 1fr;
            }
        }

        .form-group {
            position: relative;
        }

        .form-group.full-width {
            grid-column: 1 / -1;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: #2c3e50;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .form-group label i {
            color: #e74c3c;
            width: 16px;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 15px 20px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 16px;
            transition: all 0.3s ease;
            background: white;
            font-family: inherit;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: #e74c3c;
            box-shadow: 0 0 0 3px rgba(231, 76, 60, 0.1);
            transform: translateY(-2px);
        }

        .form-group textarea {
            resize: vertical;
            min-height: 100px;
        }

        .help-text {
            color: #64748b;
            font-size: 0.85rem;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
        }

        /* Role Cards */
        .role-cards {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 15px;
            margin-top: 10px;
        }

        .role-card {
            background: white;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
        }

        .role-card:hover {
            border-color: #3498db;
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(52, 152, 219, 0.2);
        }

        .role-card.selected {
            border-color: #e74c3c;
            background: linear-gradient(135deg, #fff5f5, #fff);
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.2);
        }

        .role-card input[type="radio"] {
            display: none;
        }

        .role-icon {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #3498db, #2980b9);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.2rem;
            margin: 0 auto 10px;
        }

        .role-card[data-role="admin"] .role-icon {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
        }

        .role-card[data-role="coach"] .role-icon {
            background: linear-gradient(135deg, #f39c12, #e67e22);
        }

        .role-card[data-role="athlete"] .role-icon {
            background: linear-gradient(135deg, #27ae60, #219a52);
        }

        .role-name {
            font-weight: 600;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .role-desc {
            font-size: 0.8rem;
            color: #7f8c8d;
        }

        /* Buttons */
        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 2px solid #f8f9fa;
        }

        .btn {
            padding: 15px 30px;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }

        .btn-primary {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
            color: white;
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.3);
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(231, 76, 60, 0.4);
        }

        .btn-secondary {
            background: white;
            color: #2c3e50;
            border: 2px solid #e2e8f0;
        }

        .btn-secondary:hover {
            border-color: #3498db;
            color: #3498db;
            transform: translateY(-2px);
        }

        /* Message Styles */
        .message {
            padding: 20px;
            border-radius: 12px;
            margin-bottom: 25px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: slideIn 0.5s ease;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .message.error {
            background: linear-gradient(135deg, #fee, #fdd);
            color: #c0392b;
            border: 1px solid #e74c3c;
        }

        .message.success {
            background: linear-gradient(135deg, #efe, #dfd);
            color: #27ae60;
            border: 1px solid #2ecc71;
        }

        /* Password Strength */
        .password-strength {
            margin-top: 8px;
            height: 4px;
            border-radius: 2px;
            background: #e2e8f0;
            overflow: hidden;
        }

        .strength-bar {
            height: 100%;
            width: 0%;
            transition: all 0.3s ease;
            border-radius: 2px;
        }

        .strength-weak { width: 33%; background: #e74c3c; }
        .strength-medium { width: 66%; background: #f39c12; }
        .strength-strong { width: 100%; background: #27ae60; }

        /* Responsive Design */
        @media (max-width: 768px) {
            .nav-container {
                flex-direction: column;
                gap: 15px;
            }
            
            .nav-menu {
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .page-header {
                padding: 25px;
            }
            
            .page-title {
                font-size: 2rem;
            }
            
            .form-container {
                padding: 25px;
            }
            
            .role-cards {
                grid-template-columns: 1fr;
            }
            
            .form-actions {
                flex-direction: column;
            }
            
            .btn {
                justify-content: center;
            }
        }

        /* Floating Animation */
        @keyframes float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-10px); }
        }

        .floating {
            animation: float 3s ease-in-out infinite;
        }
    </style>
</head>
<body>
    <div class="admin-container">
        <!-- Navigation -->
        <header class="nav">
            <div class="nav-container">
                <div class="logo">
                    <i class="fas fa-shield-alt"></i>
                    PSSPGM GETAS
                </div>
                <nav class="nav-menu">
                    <a href="admin_dashboard.php" class="nav-link">
                        <i class="fas fa-tachometer-alt"></i>Dashboard
                    </a>
                    <a href="manage_users.php" class="nav-link active">
                        <i class="fas fa-users"></i>Manage Users
                    </a>
                    <a href="manage_payments.php" class="nav-link">
                        <i class="fas fa-credit-card"></i>Payments
                    </a>
                    <a href="reports.php" class="nav-link">
                        <i class="fas fa-chart-bar"></i>Reports
                    </a>
                    <a href="logout.php" class="nav-link logout">
                        <i class="fas fa-sign-out-alt"></i>Logout
                    </a>
                </nav>
            </div>
        </header>

        <!-- Main Content -->
        <div class="container">
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <i class="fas fa-user-plus floating"></i>
                    Add New User
                </div>
                <div class="page-subtitle">Create a new user account in the system</div>
            </div>

            <?php if(!empty($message)): ?>
                <div class="message <?php echo strpos($message, '❌') !== false ? 'error' : 'success'; ?>">
                    <i class="fas <?php echo strpos($message, '❌') !== false ? 'fa-exclamation-triangle' : 'fa-check-circle'; ?>"></i>
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <!-- Form Container -->
            <div class="form-container">
                <div class="form-header">
                    <div class="form-icon">
                        <i class="fas fa-user-cog"></i>
                    </div>
                    <div>
                        <div class="form-title">User Information</div>
                        <div style="color: #7f8c8d; font-size: 0.95rem;">Fill in the details to create a new user account</div>
                    </div>
                </div>

                <form method="post">
                    <div class="form-grid">
                        <!-- Personal Information -->
                        <div class="form-group">
                            <label for="full_name">
                                <i class="fas fa-user"></i>Full Name *
                            </label>
                            <input type="text" id="full_name" name="full_name" required 
                                   value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>"
                                   placeholder="Enter full name">
                        </div>
                        
                        <div class="form-group">
                            <label for="email">
                                <i class="fas fa-envelope"></i>Email Address *
                            </label>
                            <input type="email" id="email" name="email" required 
                                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                                   placeholder="user@example.com">
                        </div>
                        
                        <div class="form-group">
                            <label for="phone">
                                <i class="fas fa-phone"></i>Phone Number
                            </label>
                            <input type="text" id="phone" name="phone" 
                                   value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                                   placeholder="+60 12-345 6789">
                        </div>
                        
                        <div class="form-group">
                            <label for="password">
                                <i class="fas fa-lock"></i>Password *
                            </label>
                            <input type="password" id="password" name="password" required minlength="6"
                                   placeholder="Enter password" onkeyup="checkPasswordStrength(this.value)">
                            <div class="password-strength">
                                <div class="strength-bar" id="passwordStrength"></div>
                            </div>
                            <div class="help-text">
                                <i class="fas fa-info-circle"></i>Minimum 6 characters
                            </div>
                        </div>

                        <!-- Role Selection -->
                        <div class="form-group full-width">
                            <label>
                                <i class="fas fa-user-tag"></i>User Role *
                            </label>
                            <div class="role-cards">
                                <div class="role-card <?php echo ($_POST['role'] ?? 'athlete') === 'athlete' ? 'selected' : ''; ?>" 
                                     data-role="athlete" onclick="selectRole(this)">
                                    <input type="radio" id="role_athlete" name="role" value="athlete" 
                                           <?php echo ($_POST['role'] ?? 'athlete') === 'athlete' ? 'checked' : ''; ?> required>
                                    <div class="role-icon">
                                        <i class="fas fa-running"></i>
                                    </div>
                                    <div class="role-name">Athlete</div>
                                    <div class="role-desc">Sports trainee</div>
                                </div>
                                
                                <div class="role-card <?php echo ($_POST['role'] ?? '') === 'coach' ? 'selected' : ''; ?>" 
                                     data-role="coach" onclick="selectRole(this)">
                                    <input type="radio" id="role_coach" name="role" value="coach" 
                                           <?php echo ($_POST['role'] ?? '') === 'coach' ? 'checked' : ''; ?>>
                                    <div class="role-icon">
                                        <i class="fas fa-whistle"></i>
                                    </div>
                                    <div class="role-name">Coach</div>
                                    <div class="role-desc">Training instructor</div>
                                </div>
                                
                                <div class="role-card <?php echo ($_POST['role'] ?? '') === 'admin' ? 'selected' : ''; ?>" 
                                     data-role="admin" onclick="selectRole(this)">
                                    <input type="radio" id="role_admin" name="role" value="admin" 
                                           <?php echo ($_POST['role'] ?? '') === 'admin' ? 'checked' : ''; ?>>
                                    <div class="role-icon">
                                        <i class="fas fa-shield-alt"></i>
                                    </div>
                                    <div class="role-name">Admin</div>
                                    <div class="role-desc">System administrator</div>
                                </div>
                            </div>
                        </div>

                        <!-- Status and Address -->
                        <div class="form-group">
                            <label for="status">
                                <i class="fas fa-circle"></i>Account Status *
                            </label>
                            <select id="status" name="status" required>
                                <option value="active" <?php echo ($_POST['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>Active</option>
                                <option value="inactive" <?php echo ($_POST['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                            </select>
                        </div>
                        
                        <div class="form-group full-width">
                            <label for="address">
                                <i class="fas fa-map-marker-alt"></i>Address
                            </label>
                            <textarea id="address" name="address" rows="3" 
                                      placeholder="Enter full address"><?php echo htmlspecialchars($_POST['address'] ?? ''); ?></textarea>
                        </div>
                    </div>

                    <!-- Form Actions -->
                    <div class="form-actions">
                        <a href="manage_users.php" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i>Back to Users
                        </a>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-user-plus"></i>Create User Account
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Role selection
        function selectRole(card) {
            document.querySelectorAll('.role-card').forEach(c => c.classList.remove('selected'));
            card.classList.add('selected');
            const radio = card.querySelector('input[type="radio"]');
            radio.checked = true;
        }

        // Password strength indicator
        function checkPasswordStrength(password) {
            const strengthBar = document.getElementById('passwordStrength');
            let strength = 0;
            
            if (password.length >= 6) strength++;
            if (password.length >= 8) strength++;
            if (/[A-Z]/.test(password)) strength++;
            if (/[0-9]/.test(password)) strength++;
            if (/[^A-Za-z0-9]/.test(password)) strength++;
            
            strengthBar.className = 'strength-bar';
            if (password.length === 0) {
                strengthBar.style.width = '0%';
            } else if (strength <= 2) {
                strengthBar.classList.add('strength-weak');
            } else if (strength <= 4) {
                strengthBar.classList.add('strength-medium');
            } else {
                strengthBar.classList.add('strength-strong');
            }
        }

        // Form validation enhancement
        document.addEventListener('DOMContentLoaded', function() {
            const form = document.querySelector('form');
            const inputs = form.querySelectorAll('input[required], select[required]');
            
            inputs.forEach(input => {
                input.addEventListener('blur', function() {
                    if (!this.value) {
                        this.style.borderColor = '#e74c3c';
                    } else {
                        this.style.borderColor = '#27ae60';
                    }
                });
            });
        });
    </script>
</body>
</html>