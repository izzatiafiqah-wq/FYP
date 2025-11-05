<?php
session_start();
require_once 'db.php';

// Check if user is admin
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit;
}

$user = $_SESSION['user'];
$message = $_GET['message'] ?? '';

// Create users table if it doesn't exist
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
            id INT AUTO_INCREMENT PRIMARY KEY,
            full_name VARCHAR(100) NOT NULL,
            email VARCHAR(100) UNIQUE NOT NULL,
            password VARCHAR(255) NOT NULL,
            role ENUM('admin', 'athlete') DEFAULT 'athlete',
            phone VARCHAR(20),
            address TEXT,
            date_of_birth DATE,
            emergency_contact VARCHAR(100),
            medical_notes TEXT,
            status ENUM('active', 'inactive') DEFAULT 'active',
            profile_image VARCHAR(255),
            last_login DATETIME,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");
} catch (Exception $e) {
    $message = "❌ Database setup error: " . $e->getMessage();
}

// Search and filter parameters
$search = $_GET['search'] ?? '';
$role_filter = $_GET['role'] ?? '';
$status_filter = $_GET['status'] ?? '';

// Build query with filters
$query = "SELECT * FROM users WHERE 1=1";
$params = [];

if (!empty($search)) {
    $query .= " AND (full_name LIKE ? OR email LIKE ? OR phone LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

if (!empty($role_filter)) {
    $query .= " AND role = ?";
    $params[] = $role_filter;
}

if (!empty($status_filter)) {
    $query .= " AND status = ?";
    $params[] = $status_filter;
}

$query .= " ORDER BY created_at DESC";

// Get users
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $users = $stmt->fetchAll();
} catch (Exception $e) {
    $message = "❌ Error loading users: " . $e->getMessage();
    $users = [];
}

// User statistics
try {
    $stats_stmt = $pdo->query("
        SELECT 
            COUNT(*) as total_users,
            COUNT(CASE WHEN role = 'admin' THEN 1 END) as admin_count,
            COUNT(CASE WHEN role = 'athlete' THEN 1 END) as athlete_count,
            COUNT(CASE WHEN status = 'active' THEN 1 END) as active_count,
            COUNT(CASE WHEN status = 'inactive' THEN 1 END) as inactive_count
        FROM users
    ");
    $stats = $stats_stmt->fetch();
} catch (Exception $e) {
    $stats = [];
}

// Handle user actions
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Add new user
    if (isset($_POST['add_user'])) {
        $full_name = trim($_POST['full_name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? 'athlete';
        $phone = trim($_POST['phone'] ?? '');
        $date_of_birth = $_POST['date_of_birth'] ?? '';
        $status = $_POST['status'] ?? 'active';
        
        if (empty($full_name) || empty($email) || empty($password)) {
            $message = "❌ Name, email, and password are required.";
        } else {
            try {
                // Check if email already exists
                $check_stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
                $check_stmt->execute([$email]);
                if ($check_stmt->fetch()) {
                    $message = "❌ Email already exists!";
                } else {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    
                    $stmt = $pdo->prepare("
                        INSERT INTO users (full_name, email, password, role, phone, date_of_birth, status) 
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmt->execute([$full_name, $email, $hashed_password, $role, $phone, $date_of_birth, $status]);
                    $message = "🎉 User added successfully!";
                    
                    // Refresh page
                    header("Location: manage_users.php");
                    exit;
                }
            } catch (Exception $e) {
                $message = "❌ Failed to add user: " . $e->getMessage();
            }
        }
    }
    
    // Update user status
    if (isset($_POST['update_status'])) {
        $user_id = intval($_POST['user_id'] ?? 0);
        $new_status = $_POST['new_status'] ?? '';
        
        if ($user_id && in_array($new_status, ['active', 'inactive'])) {
            try {
                $stmt = $pdo->prepare("UPDATE users SET status = ?, updated_at = NOW() WHERE id = ?");
                $stmt->execute([$new_status, $user_id]);
                $message = "✅ User status updated successfully!";
                
                // Refresh page
                header("Location: manage_users.php");
                exit;
            } catch (Exception $e) {
                $message = "❌ Failed to update user status: " . $e->getMessage();
            }
        }
    }
    
    // Update user role
    if (isset($_POST['update_role'])) {
        $user_id = intval($_POST['user_id'] ?? 0);
        $new_role = $_POST['new_role'] ?? '';
        
        if ($user_id && in_array($new_role, ['admin', 'athlete'])) {
            try {
                // Prevent admin from removing their own admin role
                if ($user_id == $_SESSION['user']['id'] && $new_role != 'admin') {
                    $message = "❌ You cannot remove your own admin role!";
                } else {
                    $stmt = $pdo->prepare("UPDATE users SET role = ?, updated_at = NOW() WHERE id = ?");
                    $stmt->execute([$new_role, $user_id]);
                    $message = "✅ User role updated successfully!";
                    
                    // Refresh page
                    header("Location: manage_users.php");
                    exit;
                }
            } catch (Exception $e) {
                $message = "❌ Failed to update user role: " . $e->getMessage();
            }
        }
    }
    
    // Delete user
    if (isset($_POST['delete_user'])) {
        $user_id = intval($_POST['user_id'] ?? 0);
        
        if ($user_id) {
            try {
                // Prevent user from deleting themselves
                if ($user_id == $_SESSION['user']['id']) {
                    $message = "❌ You cannot delete your own account!";
                } else {
                    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
                    $stmt->execute([$user_id]);
                    $message = "✅ User deleted successfully!";
                    
                    // Refresh page
                    header("Location: manage_users.php");
                    exit;
                }
            } catch (Exception $e) {
                $message = "❌ Failed to delete user: " . $e->getMessage();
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
    <title>Manage Users - PSSPGM GETAS</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&family=Open+Sans:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
       :root {
    --primary: #BC8F5B;
    --primary-dark: #A0784F;
    --secondary: #8B6B47;
    --light: #FEF9F0;
    --border: #E8D5C4;
    --text: #5D4037;
    --text-light: #8D6E63;
    --white: #FFFFFF;
    --shadow: 0 4px 6px -1px rgba(188, 143, 91, 0.1);
    --success: #27ae60;
    --success-dark: #219a52;
    --danger: #e74c3c;
    --danger-dark: #c0392b;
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

        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: var(--white);
            padding: 40px;
            border-radius: 12px;
            margin: 100px 0 30px;
            text-align: center;
            box-shadow: var(--shadow);
        }
        
        .page-title {
            font-size: 2rem;
            margin-bottom: 10px;
        }
        
        .page-subtitle {
            font-size: 1rem;
            opacity: 0.9;
        }

        /* Statistics Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 24px;
            margin-bottom: 40px;
        }
        
        .stat-card {
            background: var(--white);
            border-radius: 12px;
            padding: 30px 25px;
            box-shadow: var(--shadow);
            border: 1px solid var(--border);
            text-align: center;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card:before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: linear-gradient(90deg, var(--primary), var(--secondary));
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 15px 30px rgba(135, 206, 235, 0.2);
        }
        
        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 16px;
            color: var(--primary);
            opacity: 0.8;
        }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: bold;
            color: var(--text);
            margin-bottom: 8px;
            line-height: 1;
        }
        
        .stat-label {
            color: var(--text-light);
            font-size: 1rem;
            font-weight: 500;
        }

        /* Filter Section */
        .filter-section {
            background: var(--white);
            padding: 25px;
            border-radius: 12px;
            box-shadow: var(--shadow);
            margin-bottom: 25px;
            border: 1px solid var(--border);
        }
        
        .filter-form {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr auto;
            gap: 15px;
            align-items: end;
        }
        
        @media (max-width: 768px) {
            .filter-form {
                grid-template-columns: 1fr;
            }
        }
        
        .form-group {
            margin-bottom: 0;
        }
        
        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--text);
            font-size: 0.9rem;
        }
        
        .form-group input, .form-group select {
            width: 100%;
            padding: 10px 15px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s ease;
            font-family: 'Open Sans', sans-serif;
            background: var(--light);
            color: var(--text);
        }
        
        .form-group input:focus, .form-group select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(135, 206, 235, 0.2);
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
            text-align: center;
        }
        
        .btn-primary {
            background: var(--primary);
        }
        
        .btn-primary:hover {
            background: var(--primary-dark);
            transform: translateY(-2px);
        }
        
        .btn-success {
            background: var(--success);
            color: white;
        }
        
        .btn-success:hover {
            background: var(--success-dark);
            transform: translateY(-2px);
        }
        
        .btn-danger {
            background: var(--danger);
            color: white;
        }
        
        .btn-danger:hover {
            background: var(--danger-dark);
            transform: translateY(-2px);
        }
        
        .btn-outline {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
        }
        
        .btn-outline:hover {
            background: var(--primary);
            color: var(--white);
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 12px;
        }

        /* Users Table */
        .users-table {
            background: var(--white);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: var(--shadow);
            margin-bottom: 30px;
            border: 1px solid var(--border);
        }
        
        .table-header {
            background: var(--primary);
            color: var(--text);
            padding: 20px 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .table-title {
            font-size: 1.2rem;
            font-weight: bold;
        }
        
        .table-actions {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
        }
        
        th, td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid var(--border);
        }
        
        th {
            background: var(--light);
            font-weight: 600;
            color: var(--text);
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        tr {
            transition: all 0.3s ease;
        }
        
        tr:hover {
            background: var(--light);
        }

        /* Badges */
        .role-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .role-admin {
            background: rgba(231, 76, 60, 0.1);
            color: var(--danger);
        }
        
        .role-athlete {
            background: rgba(39, 174, 96, 0.1);
            color: var(--success);
        }
        
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: bold;
            text-transform: uppercase;
        }
        
        .status-active {
            background: #e8f5e8;
            color: #2e7d32;
            border: 1px solid #c8e6c9;
        }
        
        .status-inactive {
            background: #ffebee;
            color: #c62828;
            border: 1px solid #ffcdd2;
        }
        
        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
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
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-light);
        }
        
        .empty-state-icon {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.5;
            color: var(--primary);
        }
        
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: var(--primary);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 10px;
        }
        
        .user-info {
            display: flex;
            align-items: center;
        }
        
        .user-details {
            display: flex;
            flex-direction: column;
        }
        
        .user-name {
            font-weight: 600;
            color: var(--text);
        }
        
        .user-phone {
            font-size: 0.8rem;
            color: var(--text-light);
        }

        /* Modal Styles */
        .modal {
            display: none;
            position: fixed;
            z-index: 2000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }

        .modal-content {
            background-color: var(--white);
            margin: 5% auto;
            padding: 0;
            border-radius: 12px;
            width: 90%;
            max-width: 500px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            animation: modalSlideIn 0.3s ease-out;
        }

        @keyframes modalSlideIn {
            from { transform: translateY(-50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        .modal-header {
            background: var(--primary);
            color: var(--text);
            padding: 20px;
            border-radius: 12px 12px 0 0;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .modal-title {
            font-size: 1.3rem;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .close {
            color: var(--text);
            float: right;
            font-size: 1.5rem;
            font-weight: bold;
            cursor: pointer;
            background: none;
            border: none;
        }

        .close:hover {
            opacity: 0.8;
        }

        .modal-body {
            padding: 25px;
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
        
        /* Responsive Design */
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
            
            .table-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .table-actions {
                width: 100%;
                justify-content: space-between;
            }
            
            .page-header {
                padding: 30px 20px;
                margin: 80px 0 20px;
            }
            
            .page-title {
                font-size: 1.5rem;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            table {
                display: block;
                overflow-x: auto;
            }
        }
        
        @media (max-width: 576px) {
            .page-header {
                padding: 25px 15px;
            }
            
            .filter-form {
                grid-template-columns: 1fr;
            }
            
            .table-actions {
                flex-direction: column;
                gap: 10px;
                width: 100%;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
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
                    <i class="fas fa-running"></i> Athletes
                </a>
                <a href="manage_users.php" class="nav-link active">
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
        <!-- Page Header -->
        <div class="page-header">
            <div class="page-title"><i class="fas fa-user-cog"></i> User Management</div>
            <div class="page-subtitle">Manage all users and administrators in the system</div>
        </div>

        <?php if(!empty($message)): ?>
            <div class="message <?php echo strpos($message, '❌') !== false ? 'error' : 'success'; ?>">
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-users"></i></div>
                <div class="stat-number"><?php echo $stats['total_users'] ?? 0; ?></div>
                <div class="stat-label">Total Users</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-user-shield"></i></div>
                <div class="stat-number"><?php echo $stats['admin_count'] ?? 0; ?></div>
                <div class="stat-label">Administrators</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-running"></i></div>
                <div class="stat-number"><?php echo $stats['athlete_count'] ?? 0; ?></div>
                <div class="stat-label">Athletes</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-user-check"></i></div>
                <div class="stat-number"><?php echo $stats['active_count'] ?? 0; ?></div>
                <div class="stat-label">Active Users</div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="GET" class="filter-form">
                <div class="form-group">
                    <label for="search"><i class="fas fa-search"></i> Search Users</label>
                    <input type="text" id="search" name="search" 
                           value="<?php echo htmlspecialchars($search); ?>" 
                           placeholder="Search by name, email, or phone...">
                </div>
                
                <div class="form-group">
                    <label for="role"><i class="fas fa-user-tag"></i> Role</label>
                    <select id="role" name="role">
                        <option value="">All Roles</option>
                        <option value="admin" <?php echo $role_filter === 'admin' ? 'selected' : ''; ?>>Admin</option>
                        <option value="athlete" <?php echo $role_filter === 'athlete' ? 'selected' : ''; ?>>Athlete</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="status"><i class="fas fa-filter"></i> Status</label>
                    <select id="status" name="status">
                        <option value="">All Status</option>
                        <option value="active" <?php echo $status_filter === 'active' ? 'selected' : ''; ?>>Active</option>
                        <option value="inactive" <?php echo $status_filter === 'inactive' ? 'selected' : ''; ?>>Inactive</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> Apply Filters</button>
                    <a href="manage_users.php" class="btn btn-outline" style="margin-left: 10px;"><i class="fas fa-undo"></i> Clear</a>
                </div>
            </form>
        </div>

        <!-- Users Table -->
        <div class="users-table">
            <div class="table-header">
                <div class="table-title">User List (<?php echo $stats['total_users'] ?? 0; ?> total)</div>
                <div class="table-actions">
                    <button class="btn btn-success" onclick="openAddUserModal()"><i class="fas fa-plus"></i> Add New User</button>
                </div>
            </div>

            <?php if (empty($users)): ?>
                <div class="empty-state">
                    <div class="empty-state-icon"><i class="fas fa-users-slash"></i></div>
                    <h3>No users found</h3>
                    <p>Try adjusting your search filters or add new users to the system.</p>
                    <button class="btn btn-success" onclick="openAddUserModal()"><i class="fas fa-plus"></i> Add First User</button>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Joined</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user_row): 
                            $initials = "";
                            $name_parts = explode(" ", $user_row['full_name']);
                            if (count($name_parts) > 1) {
                                $initials = strtoupper(substr($name_parts[0], 0, 1) . substr(end($name_parts), 0, 1));
                            } else {
                                $initials = strtoupper(substr($user_row['full_name'], 0, 2));
                            }
                        ?>
                        <tr>
                            <td>
                                <div class="user-info">
                                    <div class="user-avatar"><?php echo $initials; ?></div>
                                    <div class="user-details">
                                        <div class="user-name"><?php echo htmlspecialchars($user_row['full_name']); ?></div>
                                        <?php if($user_row['phone']): ?>
                                            <div class="user-phone"><i class="fas fa-phone"></i> <?php echo htmlspecialchars($user_row['phone']); ?></div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($user_row['email']); ?></td>
                            <td>
                                <span class="role-badge role-<?php echo $user_row['role']; ?>">
                                    <i class="fas fa-<?php echo $user_row['role'] === 'admin' ? 'user-shield' : 'running'; ?>"></i>
                                    <?php echo ucfirst($user_row['role']); ?>
                                </span>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $user_row['status']; ?>">
                                    <i class="fas fa-<?php echo $user_row['status'] === 'active' ? 'check-circle' : 'times-circle'; ?>"></i>
                                    <?php echo ucfirst($user_row['status']); ?>
                                </span>
                            </td>
                            <td><?php echo date('M j, Y', strtotime($user_row['created_at'])); ?></td>
                            <td>
                                <div class="action-buttons">
                                    <?php if($user_row['id'] != $_SESSION['user']['id']): ?>
                                        <button class="btn btn-sm btn-primary" onclick="openEditModal(<?php echo $user_row['id']; ?>, '<?php echo $user_row['role']; ?>', '<?php echo $user_row['status']; ?>')">
                                            <i class="fas fa-edit"></i> Edit
                                        </button>
                                        <form method="POST" style="display: inline;" onsubmit="return confirm('Are you sure you want to delete this user?')">
                                            <input type="hidden" name="user_id" value="<?php echo $user_row['id']; ?>">
                                            <button type="submit" name="delete_user" class="btn btn-sm btn-danger">
                                                <i class="fas fa-trash"></i> Delete
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="btn btn-sm btn-outline" style="cursor: not-allowed;"><i class="fas fa-user"></i> Current</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> PSSPGM GETAS Management System. All rights reserved.</p>
        </div>
    </footer>

    <!-- Add User Modal -->
    <div id="addUserModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-user-plus"></i> Add New User</h3>
                <button class="close" onclick="closeAddUserModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" id="addUserForm">
                    <div class="form-group">
                        <label for="full_name">Full Name *</label>
                        <input type="text" id="full_name" name="full_name" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email Address *</label>
                        <input type="email" id="email" name="email" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="password">Password *</label>
                        <input type="password" id="password" name="password" class="form-control" required>
                    </div>
                    
                    <div class="form-group">
                        <label for="role">Role *</label>
                        <select id="role" name="role" class="form-control" required>
                            <option value="athlete">Athlete</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="phone">Phone Number</label>
                        <input type="tel" id="phone" name="phone" class="form-control">
                    </div>
                    
                    <div class="form-group">
                        <label for="date_of_birth">Date of Birth</label>
                        <input type="date" id="date_of_birth" name="date_of_birth" class="form-control">
                    </div>
                    
                    <div class="form-group">
                        <label for="status">Status *</label>
                        <select id="status" name="status" class="form-control" required>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                    
                    <div class="form-group" style="display: flex; gap: 10px; margin-top: 20px;">
                        <button type="submit" name="add_user" class="btn btn-success" style="flex: 1;">
                            <i class="fas fa-save"></i> Save User
                        </button>
                        <button type="button" class="btn btn-outline" onclick="closeAddUserModal()" style="flex: 1;">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div id="editUserModal" class="modal">
        <div class="modal-content">
            <div class="modal-header">
                <h3 class="modal-title"><i class="fas fa-user-edit"></i> Edit User</h3>
                <button class="close" onclick="closeEditModal()">&times;</button>
            </div>
            <div class="modal-body">
                <form method="POST" id="editUserForm">
                    <input type="hidden" id="edit_user_id" name="user_id">
                    
                    <div class="form-group">
                        <label for="new_role">Change Role</label>
                        <select id="new_role" name="new_role" class="form-control" required>
                            <option value="athlete">Athlete</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="new_status">Change Status</label>
                        <select id="new_status" name="new_status" class="form-control" required>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                    
                    <div class="form-group" style="display: flex; gap: 10px; margin-top: 20px;">
                        <button type="submit" name="update_role" class="btn btn-success" style="flex: 1;">
                            <i class="fas fa-sync-alt"></i> Update Role
                        </button>
                        <button type="submit" name="update_status" class="btn btn-primary" style="flex: 1;">
                            <i class="fas fa-toggle-on"></i> Update Status
                        </button>
                        <button type="button" class="btn btn-outline" onclick="closeEditModal()" style="flex: 1;">
                            <i class="fas fa-times"></i> Cancel
                        </button>
                    </div>
                </form>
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

            // Auto-submit form when filters change
            const roleSelect = document.getElementById('role');
            const statusSelect = document.getElementById('status');
            
            function applyFilters() {
                document.querySelector('.filter-form').submit();
            }
            
            roleSelect.addEventListener('change', applyFilters);
            statusSelect.addEventListener('change', applyFilters);
        });

        // Modal Functions
        function openAddUserModal() {
            document.getElementById('addUserModal').style.display = 'block';
        }

        function closeAddUserModal() {
            document.getElementById('addUserModal').style.display = 'none';
        }

        function openEditModal(userId, currentRole, currentStatus) {
            document.getElementById('edit_user_id').value = userId;
            document.getElementById('new_role').value = currentRole;
            document.getElementById('new_status').value = currentStatus;
            document.getElementById('editUserModal').style.display = 'block';
        }

        function closeEditModal() {
            document.getElementById('editUserModal').style.display = 'none';
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const addModal = document.getElementById('addUserModal');
            const editModal = document.getElementById('editUserModal');
            
            if (event.target === addModal) {
                closeAddUserModal();
            }
            if (event.target === editModal) {
                closeEditModal();
            }
        }
    </script>
</body>
</html>