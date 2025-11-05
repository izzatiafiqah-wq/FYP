<?php
session_start();
require_once 'db.php';

// Check if user is admin
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit;
}

$user = $_SESSION['user'];
$message = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['update_settings'])) {
        // Update system settings
        try {
            $settings = [
                'system_name' => $_POST['system_name'],
                'system_email' => $_POST['system_email'],
                'currency' => $_POST['currency'],
                'monthly_fee' => $_POST['monthly_fee'],
                'registration_fee' => $_POST['registration_fee'],
                'training_fee' => $_POST['training_fee'],
                'admin_email' => $_POST['admin_email'],
                'payment_deadline' => $_POST['payment_deadline'],
                'late_fee' => $_POST['late_fee']
            ];
            
            foreach ($settings as $key => $value) {
                $stmt = $pdo->prepare("INSERT INTO system_settings (setting_key, setting_value) 
                                     VALUES (?, ?) 
                                     ON DUPLICATE KEY UPDATE setting_value = ?");
                $stmt->execute([$key, $value, $value]);
            }
            
            $message = "✅ System settings updated successfully!";
        } catch (Exception $e) {
            $message = "❌ Error updating settings: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['backup_database'])) {
        // Backup database
        try {
            $backup_file = backupDatabase();
            $message = "✅ Database backed up successfully! File: " . $backup_file;
        } catch (Exception $e) {
            $message = "❌ Error backing up database: " . $e->getMessage();
        }
    }
    
    if (isset($_POST['clear_cache'])) {
        // Clear cache
        clearCache();
        $message = "✅ System cache cleared successfully!";
    }
    
    if (isset($_POST['update_admin_profile'])) {
        // Update admin profile
        try {
            $stmt = $pdo->prepare("UPDATE users SET full_name = ?, email = ?, phone = ? WHERE id = ?");
            $stmt->execute([
                $_POST['full_name'],
                $_POST['email'],
                $_POST['phone'],
                $user['id']
            ]);
            
            // Update session
            $_SESSION['user']['full_name'] = $_POST['full_name'];
            $_SESSION['user']['email'] = $_POST['email'];
            
            $message = "✅ Admin profile updated successfully!";
        } catch (Exception $e) {
            $message = "❌ Error updating profile: " . $e->getMessage();
        }
    }
}

// Get current settings
$settings = [];
try {
    $stmt = $pdo->query("SELECT setting_key, setting_value FROM system_settings");
    $settings_data = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $settings = $settings_data;
} catch (Exception $e) {
    // If table doesn't exist, use defaults
    $settings = [
        'system_name' => 'PSSPGM GETAS',
        'system_email' => 'noreply@getas.com',
        'currency' => 'RM',
        'monthly_fee' => '50.00',
        'registration_fee' => '40.00',
        'training_fee' => '30.00',
        'admin_email' => 'admin@getas.com',
        'payment_deadline' => '5',
        'late_fee' => '10.00'
    ];
}

// Get system statistics
try {
    $stats_stmt = $pdo->query("
        SELECT 
            (SELECT COUNT(*) FROM users) as total_users,
            (SELECT COUNT(*) FROM users WHERE role = 'athlete') as total_athletes,
            (SELECT COUNT(*) FROM users WHERE role = 'coach') as total_coaches,
            (SELECT COUNT(*) FROM payments WHERE status = 'completed') as total_payments,
            (SELECT SUM(amount) FROM payments WHERE status = 'completed') as total_revenue,
            (SELECT COUNT(*) FROM payments WHERE status = 'pending') as pending_payments
    ");
    $system_stats = $stats_stmt->fetch();
} catch (Exception $e) {
    $system_stats = [];
}

// Database backup function
function backupDatabase() {
    global $pdo;
    
    $backup_dir = 'backups/';
    if (!is_dir($backup_dir)) {
        mkdir($backup_dir, 0755, true);
    }
    
    $backup_file = $backup_dir . 'backup_' . date('Y-m-d_H-i-s') . '.sql';
    
    // Get all tables
    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
    
    $output = "-- PSSPGM GETAS Database Backup\n";
    $output .= "-- Generated: " . date('Y-m-d H:i:s') . "\n\n";
    
    foreach ($tables as $table) {
        // Table structure
        $output .= "--\n-- Table structure for table `$table`\n--\n";
        $output .= "DROP TABLE IF EXISTS `$table`;\n";
        $create_table = $pdo->query("SHOW CREATE TABLE `$table`")->fetch();
        $output .= $create_table['Create Table'] . ";\n\n";
        
        // Table data
        $output .= "--\n-- Dumping data for table `$table`\n--\n";
        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        
        if (count($rows) > 0) {
            $output .= "INSERT INTO `$table` VALUES ";
            $values = [];
            foreach ($rows as $row) {
                $row_values = array_map(function($value) use ($pdo) {
                    if ($value === null) return 'NULL';
                    return $pdo->quote($value);
                }, $row);
                $values[] = "(" . implode(', ', $row_values) . ")";
            }
            $output .= implode(",\n", $values) . ";\n\n";
        }
    }
    
    file_put_contents($backup_file, $output);
    return $backup_file;
}

// Clear cache function
function clearCache() {
    $cache_dirs = ['cache/', 'temp/'];
    foreach ($cache_dirs as $dir) {
        if (is_dir($dir)) {
            $files = glob($dir . '*');
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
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
    <title>Admin Settings - PSSPGM GETAS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --primary: #FFD700;
            --primary-dark: #FFC400;
            --secondary: #FFA000;
            --success: #4CAF50;
            --warning: #FF9800;
            --info: #2196F3;
            --light: #FFFDE7;
            --dark: #5D4037;
            --gray: #9E9E9E;
            --white: #FFFFFF;
            --shadow: 0 4px 6px rgba(255, 215, 0, 0.1);
            --radius: 12px;
            --transition: all 0.3s ease;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--light);
            min-height: 100vh;
        }

        .container {
            max-width: 1400px;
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
            transition: var(--transition);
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

        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            color: var(--dark);
            padding: 40px;
            border-radius: var(--radius);
            margin: 100px 0 30px;
            text-align: center;
            box-shadow: var(--shadow);
        }
        
        .page-title {
            font-size: 2.5rem;
            margin-bottom: 10px;
            font-weight: 700;
        }

        .page-subtitle {
            font-size: 1.1rem;
            color: var(--dark);
            opacity: 0.9;
        }

        /* Settings Grid */
        .settings-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 30px;
            margin-bottom: 30px;
        }

        @media (max-width: 1024px) {
            .settings-grid {
                grid-template-columns: 1fr;
            }
        }

        .settings-card {
            background: var(--white);
            padding: 30px;
            border-radius: var(--radius);
            box-shadow: var(--shadow);
            border: 1px solid var(--primary);
        }

        .card-title {
            font-size: 1.5rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 25px;
            display: flex;
            align-items: center;
            gap: 10px;
            padding-bottom: 15px;
            border-bottom: 2px solid var(--primary);
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--dark);
            font-size: 0.95rem;
        }

        .form-group input, .form-group select, .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid var(--primary);
            border-radius: 8px;
            font-size: 14px;
            transition: var(--transition);
            background: var(--light);
        }

        .form-group input:focus, .form-group select:focus, .form-group textarea:focus {
            outline: none;
            border-color: var(--secondary);
            box-shadow: 0 0 0 3px rgba(255, 160, 0, 0.1);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        /* System Stats */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }

        .stat-item {
            text-align: center;
            padding: 20px;
            border-radius: 8px;
            background: var(--light);
            border: 1px solid var(--primary);
        }

        .stat-number {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 5px;
        }

        .stat-label {
            color: var(--gray);
            font-size: 0.9rem;
        }

        /* Buttons */
        .btn {
            padding: 12px 25px;
            border: none;
            border-radius: 8px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            transition: var(--transition);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }

        .btn-primary {
            background: var(--primary);
            color: var(--dark);
        }

        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 215, 0, 0.3);
        }

        .btn-success {
            background: var(--success);
            color: var(--white);
        }

        .btn-success:hover {
            background: #45a049;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(76, 175, 80, 0.3);
        }

        .btn-warning {
            background: var(--warning);
            color: var(--white);
        }

        .btn-warning:hover {
            background: #e68900;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(255, 152, 0, 0.3);
        }

        .btn-danger {
            background: #e74c3c;
            color: var(--white);
        }

        .btn-danger:hover {
            background: #c0392b;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.3);
        }

        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--dark);
        }

        .btn-outline:hover {
            background: var(--primary);
            color: var(--dark);
        }

        .action-buttons {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 20px;
        }

        /* Message Styles */
        .message {
            padding: 20px;
            border-radius: var(--radius);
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

        .message.success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .message.error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* System Info */
        .system-info {
            background: var(--light);
            padding: 20px;
            border-radius: 8px;
            margin-top: 20px;
            border: 1px solid var(--primary);
        }

        .info-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid var(--primary);
        }

        .info-label {
            font-weight: 600;
            color: var(--dark);
        }

        .info-value {
            color: var(--gray);
        }

        /* Responsive */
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
            
            .page-header {
                padding: 30px 20px;
                margin: 80px 0 20px;
            }
            
            .page-title {
                font-size: 2rem;
            }
            
            .form-row {
                grid-template-columns: 1fr;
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
                <a href="manage_achievements.php" class="nav-link">
                    <i class="fas fa-trophy"></i> Achievements
                </a>
                <a href="admin_settings.php" class="nav-link active">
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
        <!-- Page Header -->
        <div class="page-header">
            <div class="page-title">
                <i class="fas fa-cog"></i>
                Admin Settings
            </div>
            <div class="page-subtitle">Manage system configuration and administrator settings</div>
        </div>

        <?php if(!empty($message)): ?>
            <div class="message <?php echo strpos($message, '❌') !== false ? 'error' : 'success'; ?>">
                <i class="fas fa-<?php echo strpos($message, '❌') !== false ? 'exclamation-circle' : 'check-circle'; ?>"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <div class="settings-grid">
            <!-- System Settings -->
            <div class="settings-card">
                <div class="card-title">
                    <i class="fas fa-sliders-h"></i>
                    System Configuration
                </div>
                
                <form method="POST">
                    <div class="form-row">
                        <div class="form-group">
                            <label for="system_name">System Name</label>
                            <input type="text" id="system_name" name="system_name" 
                                   value="<?php echo htmlspecialchars($settings['system_name'] ?? 'PSSPGM GETAS'); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="currency">Currency</label>
                            <select id="currency" name="currency" required>
                                <option value="RM" <?php echo ($settings['currency'] ?? 'RM') === 'RM' ? 'selected' : ''; ?>>RM (Malaysia)</option>
                                <option value="USD" <?php echo ($settings['currency'] ?? 'RM') === 'USD' ? 'selected' : ''; ?>>USD</option>
                                <option value="SGD" <?php echo ($settings['currency'] ?? 'RM') === 'SGD' ? 'selected' : ''; ?>>SGD</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="monthly_fee">Monthly Fee (<?php echo $settings['currency'] ?? 'RM'; ?>)</label>
                            <input type="number" step="0.01" id="monthly_fee" name="monthly_fee" 
                                   value="<?php echo htmlspecialchars($settings['monthly_fee'] ?? '50.00'); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="registration_fee">Registration Fee (<?php echo $settings['currency'] ?? 'RM'; ?>)</label>
                            <input type="number" step="0.01" id="registration_fee" name="registration_fee" 
                                   value="<?php echo htmlspecialchars($settings['registration_fee'] ?? '40.00'); ?>" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="training_fee">Training Fee (<?php echo $settings['currency'] ?? 'RM'; ?>)</label>
                            <input type="number" step="0.01" id="training_fee" name="training_fee" 
                                   value="<?php echo htmlspecialchars($settings['training_fee'] ?? '30.00'); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="late_fee">Late Payment Fee (<?php echo $settings['currency'] ?? 'RM'; ?>)</label>
                            <input type="number" step="0.01" id="late_fee" name="late_fee" 
                                   value="<?php echo htmlspecialchars($settings['late_fee'] ?? '10.00'); ?>" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label for="payment_deadline">Payment Deadline (Day of Month)</label>
                            <input type="number" min="1" max="31" id="payment_deadline" name="payment_deadline" 
                                   value="<?php echo htmlspecialchars($settings['payment_deadline'] ?? '5'); ?>" required>
                        </div>
                        
                        <div class="form-group">
                            <label for="system_email">System Email</label>
                            <input type="email" id="system_email" name="system_email" 
                                   value="<?php echo htmlspecialchars($settings['system_email'] ?? 'noreply@getas.com'); ?>" required>
                        </div>
                    </div>

                    <div class="form-group">
                        <label for="admin_email">Admin Email</label>
                        <input type="email" id="admin_email" name="admin_email" 
                               value="<?php echo htmlspecialchars($settings['admin_email'] ?? 'admin@getas.com'); ?>" required>
                    </div>

                    <button type="submit" name="update_settings" class="btn btn-success">
                        <i class="fas fa-save"></i> Save System Settings
                    </button>
                </form>
            </div>

            <!-- Admin Profile & System Tools -->
            <div class="settings-card">
                <!-- Admin Profile -->
                <div class="card-title">
                    <i class="fas fa-user-cog"></i>
                    Admin Profile
                </div>
                
                <form method="POST">
                    <div class="form-group">
                        <label for="full_name">Full Name</label>
                        <input type="text" id="full_name" name="full_name" 
                               value="<?php echo htmlspecialchars($user['full_name']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email Address</label>
                        <input type="email" id="email" name="email" 
                               value="<?php echo htmlspecialchars($user['email']); ?>" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" 
                               value="<?php echo htmlspecialchars($user['phone'] ?? ''); ?>">
                    </div>

                    <button type="submit" name="update_admin_profile" class="btn btn-primary">
                        <i class="fas fa-user-edit"></i> Update Profile
                    </button>
                </form>

                <!-- System Statistics -->
                <div class="card-title" style="margin-top: 40px;">
                    <i class="fas fa-chart-bar"></i>
                    System Overview
                </div>
                
                <div class="stats-grid">
                    <div class="stat-item">
                        <div class="stat-number"><?php echo $system_stats['total_users'] ?? 0; ?></div>
                        <div class="stat-label">Total Users</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number"><?php echo $system_stats['total_athletes'] ?? 0; ?></div>
                        <div class="stat-label">Athletes</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number"><?php echo $system_stats['total_coaches'] ?? 0; ?></div>
                        <div class="stat-label">Coaches</div>
                    </div>
                    <div class="stat-item">
                        <div class="stat-number"><?php echo $system_stats['total_payments'] ?? 0; ?></div>
                        <div class="stat-label">Payments</div>
                    </div>
                </div>

                <!-- System Tools -->
                <div class="card-title" style="margin-top: 40px;">
                    <i class="fas fa-tools"></i>
                    System Tools
                </div>
                
                <div class="action-buttons">
                    <form method="POST" style="display: inline;">
                        <button type="submit" name="backup_database" class="btn btn-warning" 
                                onclick="return confirm('Backup database now?')">
                            <i class="fas fa-database"></i> Backup Database
                        </button>
                    </form>
                    
                    <form method="POST" style="display: inline;">
                        <button type="submit" name="clear_cache" class="btn btn-primary"
                                onclick="return confirm('Clear system cache?')">
                            <i class="fas fa-broom"></i> Clear Cache
                        </button>
                    </form>
                    
                    <a href="system_logs.php" class="btn btn-outline">
                        <i class="fas fa-clipboard-list"></i> View Logs
                    </a>
                </div>

                <!-- System Information -->
                <div class="system-info">
                    <div class="info-item">
                        <span class="info-label">PHP Version:</span>
                        <span class="info-value"><?php echo phpversion(); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Server Time:</span>
                        <span class="info-value"><?php echo date('Y-m-d H:i:s'); ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Database:</span>
                        <span class="info-value">MySQL</span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">System Status:</span>
                        <span class="info-value" style="color: var(--success);">● Online</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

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
        });

        // Real-time validation
        document.addEventListener('DOMContentLoaded', function() {
            const forms = document.querySelectorAll('form');
            forms.forEach(form => {
                form.addEventListener('submit', function(e) {
                    const inputs = form.querySelectorAll('input[required]');
                    let valid = true;
                    
                    inputs.forEach(input => {
                        if (!input.value.trim()) {
                            valid = false;
                            input.style.borderColor = '#e74c3c';
                        } else {
                            input.style.borderColor = 'var(--primary)';
                        }
                    });
                    
                    if (!valid) {
                        e.preventDefault();
                        alert('Please fill in all required fields.');
                    }
                });
            });
        });

        // Auto-format currency inputs
        const currencyInputs = document.querySelectorAll('input[type="number"]');
        currencyInputs.forEach(input => {
            input.addEventListener('blur', function() {
                if (this.value && !isNaN(this.value)) {
                    this.value = parseFloat(this.value).toFixed(2);
                }
            });
        });
    </script>
</body>
</html>