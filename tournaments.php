<?php
session_start();
// Database connection - using PDO
require_once 'db.php';

// Check if user is logged in
if (empty($_SESSION['user'])) {
    header("Location: login.php");
    exit;
}

$user = $_SESSION['user'];
$userId = $user['id'];
$userRole = $user['role'];
$isAdmin = $userRole === 'admin';
$isAthlete = $userRole === 'athlete';

// Calculate age from IC number
function calculateAgeFromIC($ic_number) {
    if (empty($ic_number) || strlen($ic_number) < 6) {
        return null;
    }
    
    // Extract birth date from IC (first 6 digits: YYMMDD)
    $birth_year = substr($ic_number, 0, 2);
    $birth_month = substr($ic_number, 2, 2);
    $birth_day = substr($ic_number, 4, 2);
    
    // Determine century (00-21: 2000s, 22-99: 1900s)
    $current_year = date('Y');
    $century = ($birth_year <= ($current_year % 100)) ? 2000 : 1900;
    $full_birth_year = $century + $birth_year;
    
    // Validate date
    if (!checkdate($birth_month, $birth_day, $full_birth_year)) {
        return null;
    }
    
    $birth_date = $full_birth_year . '-' . $birth_month . '-' . $birth_day;
    
    $today = new DateTime();
    $birth_date_obj = new DateTime($birth_date);
    $age = $today->diff($birth_date_obj)->y;
    
    return $age;
}

// Determine class category based on age
function getClassCategory($age) {
    if ($age === null) return 'N/A';
    
    if ($age >= 5 && $age <= 6) return 'PRA TUNAS';
    if ($age >= 7 && $age <= 8) return 'TUNAS';
    if ($age >= 9 && $age <= 10) return 'PRA DINI';
    if ($age >= 11 && $age <= 12) return 'DINI';
    if ($age >= 13 && $age <= 15) return 'PRA REMAJA';
    if ($age >= 16 && $age <= 17) return 'REMAJA';
    if ($age >= 18) return 'OPEN';
    
    return 'UNDERAGE'; // For ages below 5
}

// Get user's age and class category
$userAge = null;
$userClassCategory = 'N/A';
if (!empty($user['ic_number'])) {
    $userAge = calculateAgeFromIC($user['ic_number']);
    $userClassCategory = getClassCategory($userAge);
}

try {
    // CORRECTED: Fetch active tournaments/competitions from schedules table
    // Changed 'status = 'upcoming'' to 'status = 'active''
    $query = "SELECT * FROM schedules WHERE schedule_type = 'competition' AND status = 'active' AND schedule_date >= CURDATE() ORDER BY schedule_date ASC";
    $stmt = $pdo->query($query);
    $tournaments = $stmt->fetchAll();
    
    // Get user registration status for payment display
    $user_registrations = [];
    $registration_details = [];
    
    if ($userId) {
        // Get registration status from competition_registrations table
        $reg_query = "SELECT competition_id, status, payment_status, registration_date 
                     FROM competition_registrations 
                     WHERE athlete_id = ?";
        $reg_stmt = $pdo->prepare($reg_query);
        $reg_stmt->execute([$userId]);
        $user_registrations = $reg_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        
        // Get detailed registration info
        $detail_query = "SELECT r.competition_id, r.status, r.payment_status, r.registration_date, 
                                s.competition_fee as amount
                         FROM competition_registrations r 
                         LEFT JOIN schedules s ON r.competition_id = s.id 
                         WHERE r.athlete_id = ?";
        $detail_stmt = $pdo->prepare($detail_query);
        $detail_stmt->execute([$userId]);
        $registration_details = $detail_stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    
} catch (PDOException $e) {
    error_log("Tournament query error: " . $e->getMessage());
    $tournaments = [];
    $user_registrations = [];
    echo "<div class='alert alert-danger'>Error loading tournaments. Please try again later.</div>";
}

// Handle registration form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['register_competition'])) {
    try {
        $competition_id = $_POST['competition_id'];
        $weight_category = $_POST['weight_category'];
        $class_category = $_POST['class_category'];
        $notes = $_POST['notes'] ?? '';
        
        // Check if already registered
        $check_query = "SELECT id FROM competition_registrations WHERE athlete_id = ? AND competition_id = ?";
        $check_stmt = $pdo->prepare($check_query);
        $check_stmt->execute([$userId, $competition_id]);
        
        if ($check_stmt->fetch()) {
            $_SESSION['error'] = "You are already registered for this competition!";
        } else {
            // Insert registration
            $insert_query = "INSERT INTO competition_registrations 
                            (competition_id, athlete_id, weight_category, class_category, notes, status) 
                            VALUES (?, ?, ?, ?, ?, 'registered')";
            $insert_stmt = $pdo->prepare($insert_query);
            $insert_stmt->execute([$competition_id, $userId, $weight_category, $class_category, $notes]);
            
            $_SESSION['success'] = "Successfully registered for the competition! Waiting for approval.";
        }
        
        header("Location: tournaments.php");
        exit;
        
    } catch (PDOException $e) {
        $_SESSION['error'] = "Registration failed. Please try again.";
        header("Location: tournaments.php");
        exit;
    }
}

// Handle competition payment redirection
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_competition'])) {
    try {
        $competition_id = $_POST['competition_id'];
        $amount = $_POST['amount'];
        
        // Store competition payment info in session for payments.php
        $_SESSION['competition_payment'] = [
            'competition_id' => $competition_id,
            'amount' => $amount,
            'type' => 'competition',
            'competition_name' => $_POST['competition_name']
        ];
        
        header("Location: payments.php");
        exit;
        
    } catch (PDOException $e) {
        $_SESSION['error'] = "Payment setup failed. Please try again.";
        header("Location: tournaments.php");
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Competitions - PSSPGM GETAS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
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

        /* Tournament Cards */
        .tournament-card {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            padding: 0;
            box-shadow: var(--shadow-md);
            border: 1px solid #E5E7EB;
            transition: var(--transition);
            overflow: hidden;
            height: 100%;
            position: relative;
        }

        .tournament-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-xl);
        }

        .tournament-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 4px;
            background: var(--gradient-primary);
        }

        .card-header {
            background: var(--gradient-primary);
            color: white;
            padding: 25px;
            position: relative;
            overflow: hidden;
        }

        .card-header::after {
            content: '';
            position: absolute;
            top: -50%;
            right: -10%;
            width: 120px;
            height: 120px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
        }

        .card-title {
            font-size: 1.4rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 12px;
            position: relative;
            z-index: 2;
        }

        .status-badge {
            position: absolute;
            top: 20px;
            right: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            padding: 8px 16px;
            border-radius: 20px;
            backdrop-filter: blur(10px);
            z-index: 2;
        }

        .card-body {
            padding: 30px;
        }

        .price-tag {
            background: var(--warning);
            color: white;
            padding: 10px 20px;
            border-radius: 25px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 20px;
            font-size: 0.9rem;
            box-shadow: var(--shadow-sm);
        }

        .tournament-feature {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
            color: var(--gray);
            font-size: 0.95rem;
        }

        .tournament-feature i {
            color: var(--primary);
            width: 20px;
            text-align: center;
            font-size: 1.1rem;
        }

        .tournament-feature strong {
            color: var(--dark);
            font-weight: 600;
        }

        /* Button Styles */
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

        .btn-warning {
            background: var(--warning);
            color: white;
        }

        .btn-danger {
            background: var(--danger);
            color: white;
        }

        /* Alert Styles */
        .alert {
            border-radius: var(--border-radius);
            border: none;
            box-shadow: var(--shadow-md);
            border-left: 4px solid;
            padding: 20px;
        }

        /* Table Styles */
        .table-card {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            box-shadow: var(--shadow-md);
            border: 1px solid #E5E7EB;
            overflow: hidden;
            margin-bottom: 40px;
        }

        .table-card .card-header {
            background: var(--gradient-primary);
            color: white;
            padding: 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .table {
            margin: 0;
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
        }

        .table th {
            background: var(--light);
            border-bottom: 2px solid var(--gray-light);
            font-weight: 700;
            color: var(--dark);
            padding: 18px;
            text-transform: uppercase;
            font-size: 0.85rem;
            letter-spacing: 0.5px;
        }

        .table td {
            border-color: var(--gray-light);
            vertical-align: middle;
            padding: 18px;
            transition: var(--transition);
        }

        .table tbody tr:hover td {
            background: rgba(99, 102, 241, 0.05);
        }

        /* Badge Styles */
        .badge {
            font-size: 0.75rem;
            font-weight: 700;
            padding: 8px 16px;
            border-radius: 20px;
            letter-spacing: 0.3px;
        }

        /* Class Category Badges */
        .badge-pra-tunas { background: #FF6B6B; color: white; }
        .badge-tunas { background: #4ECDC4; color: white; }
        .badge-pra-dini { background: #45B7D1; color: white; }
        .badge-dini { background: #96CEB4; color: #1e293b; }
        .badge-pra-remaja { background: #FFEAA7; color: #654321; }
        .badge-remaja { background: #DDA0DD; color: white; }
        .badge-open { background: #778899; color: white; }
        .badge-underage { background: #FFA500; color: white; }

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 80px 30px;
            color: var(--gray);
        }

        .empty-state-icon {
            font-size: 5rem;
            margin-bottom: 30px;
            opacity: 0.7;
            color: var(--primary);
        }

        .empty-state h3 {
            font-size: 1.8rem;
            margin-bottom: 15px;
            color: var(--dark);
            font-weight: 700;
        }

        .empty-state p {
            font-size: 1.1rem;
            margin-bottom: 30px;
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

        /* Responsive Design */
        @media (max-width: 1024px) {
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
        }

        @media (max-width: 480px) {
            .tournament-actions {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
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
                <?php if($isAdmin): ?>
                    <a href="admin_dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <?php else: ?>
                    <a href="athlete_dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                    <a href="profile.php" class="nav-link"><i class="fas fa-user"></i> Profile</a>
                <?php endif; ?>
                
                <a href="schedules.php" class="nav-link"><i class="fas fa-calendar-alt"></i> Training</a>
                <a href="tournaments.php" class="nav-link active"><i class="fas fa-trophy"></i> Competitions</a>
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
                    <h1>Available Competitions</h1>
                    <p>Join exciting competitions and showcase your skills!</p>
                </div>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="stats-grid animate-fade-in">
            <div class="stat-card">
                <div class="stat-content">
                    <div class="stat-icon">
                        <i class="fas fa-trophy"></i>
                    </div>
                    <div class="stat-info">
                        <div class="stat-number"><?php echo count($tournaments); ?></div>
                        <div class="stat-label">Active Competitions</div>
                    </div>
                </div>
            </div>

            <div class="stat-card success">
                <div class="stat-content">
                    <div class="stat-icon success">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div class="stat-info">
                        <div class="stat-number"><?php echo count($user_registrations); ?></div>
                        <div class="stat-label">Your Registrations</div>
                    </div>
                </div>
            </div>

            <div class="stat-card warning">
                <div class="stat-content">
                    <div class="stat-icon warning">
                        <i class="fas fa-users"></i>
                    </div>
                    <div class="stat-info">
                        <div class="stat-number">
                            <?php 
                            $participants_query = "SELECT COUNT(DISTINCT athlete_id) FROM competition_registrations WHERE status = 'approved'";
                            echo $pdo->query($participants_query)->fetchColumn(); 
                            ?>
                        </div>
                        <div class="stat-label">Total Participants</div>
                    </div>
                </div>
            </div>

            <div class="stat-card danger">
                <div class="stat-content">
                    <div class="stat-icon danger">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-info">
                        <div class="stat-number">
                            <?php 
                            $pending_query = "SELECT COUNT(*) FROM competition_registrations WHERE status = 'registered'";
                            echo $pdo->query($pending_query)->fetchColumn(); 
                            ?>
                        </div>
                        <div class="stat-label">Pending Approvals</div>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Alert Messages -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show animate-fade-in" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <?php echo $_SESSION['success']; unset($_SESSION['success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show animate-fade-in" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo $_SESSION['error']; unset($_SESSION['error']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Competitions Grid -->
        <div class="row">
            <?php if (!empty($tournaments)): ?>
                <?php foreach ($tournaments as $tournament): 
                    $competition_id = $tournament['id'];
                    $is_registered = isset($user_registrations[$competition_id]);
                    $registration_status = $is_registered ? $user_registrations[$competition_id] : null;
                ?>
                <div class="col-lg-6 col-xl-4 mb-4">
                    <div class="tournament-card glass animate-fade-in">
                        <div class="card-header">
                            <h5 class="card-title">
                                <i class="fas fa-trophy"></i><?php echo htmlspecialchars($tournament['title']); ?>
                            </h5>
                            <?php if($is_registered): ?>
                                <span class="status-badge badge bg-<?php 
                                    echo $registration_status == 'approved' ? 'success' : 
                                         ($registration_status == 'registered' ? 'warning' : 'danger'); ?>">
                                    <?php echo ucfirst($registration_status); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="card-body">
                            <div class="price-tag">
                                <i class="fas fa-money-bill-wave me-2"></i>
                                RM <?php echo number_format($tournament['competition_fee'], 2); ?>
                            </div>
                            
                            <div class="tournament-feature">
                                <i class="fas fa-calendar-alt"></i>
                                <strong>Date:</strong> <?php echo date('M j, Y g:i A', strtotime($tournament['schedule_date'])); ?>
                            </div>
                            
                            <?php if ($tournament['end_date']): ?>
                            <div class="tournament-feature">
                                <i class="fas fa-calendar-times"></i>
                                <strong>End Date:</strong> <?php echo date('M j, Y g:i A', strtotime($tournament['end_date'])); ?>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($tournament['location'])): ?>
                            <div class="tournament-feature">
                                <i class="fas fa-map-marker-alt"></i>
                                <strong>Location:</strong> <?php echo htmlspecialchars($tournament['location']); ?>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($tournament['max_participants']): ?>
                            <div class="tournament-feature">
                                <i class="fas fa-users"></i>
                                <strong>Max Participants:</strong> <?php echo $tournament['max_participants']; ?>
                            </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($tournament['description'])): ?>
                            <p class="card-text mt-3 mb-4"><?php echo htmlspecialchars($tournament['description']); ?></p>
                            <?php endif; ?>
                            
                            <!-- Action Buttons -->
                            <div class="d-grid gap-2">
                                <?php if ($is_registered): ?>
                                    <?php if ($registration_status == 'approved'): ?>
                                        <button class="btn btn-success" disabled>
                                            <i class="fas fa-check me-2"></i>Approved & Registered
                                        </button>
                                        
                                        <!-- Updated Make Payment button -->
                                        <form action="tournaments.php" method="POST" style="display: inline;">
                                            <input type="hidden" name="competition_id" value="<?php echo $competition_id; ?>">
                                            <input type="hidden" name="amount" value="<?php echo $tournament['competition_fee']; ?>">
                                            <input type="hidden" name="competition_name" value="<?php echo htmlspecialchars($tournament['title']); ?>">
                                            <input type="hidden" name="pay_competition" value="1">
                                            <button type="submit" class="btn btn-primary">
                                                <i class="fas fa-credit-card me-2"></i>Make Payment
                                            </button>
                                        </form>
                                        
                                        <a href="training_plan.php?competition=<?php echo $competition_id; ?>" class="btn btn-outline">
                                            <i class="fas fa-dumbbell me-2"></i>Training Plan
                                        </a>
                                    <?php elseif ($registration_status == 'registered'): ?>
                                        <button class="btn btn-warning" disabled>
                                            <i class="fas fa-clock me-2"></i>Pending Approval
                                        </button>
                                        <button class="btn btn-outline cancel-registration-btn" 
                                                data-competition-id="<?php echo $competition_id; ?>"
                                                data-competition-name="<?php echo htmlspecialchars($tournament['title']); ?>">
                                            <i class="fas fa-times me-2"></i>Cancel Registration
                                        </button>
                                    <?php else: ?>
                                        <button class="btn btn-danger" disabled>
                                            <i class="fas fa-times me-2"></i>Registration <?php echo ucfirst($registration_status); ?>
                                        </button>
                                        <button class="btn btn-outline join-btn" 
                                                data-competition-id="<?php echo $competition_id; ?>"
                                                data-competition-name="<?php echo htmlspecialchars($tournament['title']); ?>"
                                                data-competition-fee="<?php echo $tournament['competition_fee']; ?>">
                                            <i class="fas fa-redo me-2"></i>Try Again
                                        </button>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <button class="btn btn-primary join-btn" 
                                            data-competition-id="<?php echo $competition_id; ?>"
                                            data-competition-name="<?php echo htmlspecialchars($tournament['title']); ?>"
                                            data-competition-fee="<?php echo $tournament['competition_fee']; ?>">
                                        <i class="fas fa-user-plus me-2"></i>Join Competition
                                    </button>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-12">
                    <div class="empty-state animate-fade-in">
                        <div class="empty-state-icon">
                            <i class="fas fa-calendar-times"></i>
                        </div>
                        <h3>No Active Competitions</h3>
                        <p>Check back later for new competition announcements.</p>
                        <?php if($isAdmin): ?>
                            <a href="manage_schedules.php" class="btn btn-primary mt-3">
                                <i class="fas fa-plus me-2"></i>Create Competition
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Join Competition Modal -->
    <div class="modal fade" id="joinModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content glass" style="border-radius: var(--border-radius); overflow: hidden;">
                <div class="modal-header" style="background: var(--gradient-primary); color: white;">
                    <h5 class="modal-title">
                        <i class="fas fa-user-plus me-2"></i>Join Competition
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form action="tournaments.php" method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="competition_id" id="modal_competition_id">
                        <input type="hidden" name="register_competition" value="1">
                        
                        <div class="alert alert-info glass">
                            <h6 class="alert-heading">Registration Details</h6>
                            <p class="mb-1">Competition: <strong id="modal_competition_name"></strong></p>
                            <p class="mb-0">Registration Fee: <strong>RM <span id="modal_competition_fee"></span></strong></p>
                        </div>
                        
                        <!-- Athlete Information (pre-filled if available) -->
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-user me-2"></i>Full Name
                                    </label>
                                    <input type="text" class="form-control glass" style="border: 1px solid #E5E7EB;" value="<?php echo htmlspecialchars($user['full_name']); ?>" disabled>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-id-card me-2"></i>IC Number
                                    </label>
                                    <input type="text" class="form-control glass" style="border: 1px solid #E5E7EB;" value="<?php echo htmlspecialchars($user['ic_number'] ?? 'N/A'); ?>" disabled>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-birthday-cake me-2"></i>Age (Calculated from IC)
                                    </label>
                                    <input type="text" class="form-control glass" style="border: 1px solid #E5E7EB;" value="<?php echo $userAge !== null ? $userAge . ' years' : 'N/A'; ?>" disabled>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">
                                        <i class="fas fa-users me-2"></i>Class Category (Auto-determined)
                                    </label>
                                    <input type="text" class="form-control glass" style="border: 1px solid #E5E7EB;" value="<?php echo $userClassCategory; ?>" disabled>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label for="class_category" class="form-label">
                                        <i class="fas fa-user-graduate me-2"></i>Class Category *
                                    </label>
                                    <select class="form-control glass" style="border: 1px solid #E5E7EB;" name="class_category" required>
                                        <option value="">Select Class Category</option>
                                        <option value="PRA TUNAS" <?php echo $userClassCategory === 'PRA TUNAS' ? 'selected' : ''; ?>>PRA TUNAS (5-6 years)</option>
                                        <option value="TUNAS" <?php echo $userClassCategory === 'TUNAS' ? 'selected' : ''; ?>>TUNAS (7-8 years)</option>
                                        <option value="PRA DINI" <?php echo $userClassCategory === 'PRA DINI' ? 'selected' : ''; ?>>PRA DINI (9-10 years)</option>
                                        <option value="DINI" <?php echo $userClassCategory === 'DINI' ? 'selected' : ''; ?>>DINI (11-12 years)</option>
                                        <option value="PRA REMAJA" <?php echo $userClassCategory === 'PRA REMAJA' ? 'selected' : ''; ?>>PRA REMAJA (13-15 years)</option>
                                        <option value="REMAJA" <?php echo $userClassCategory === 'REMAJA' ? 'selected' : ''; ?>>REMAJA (16-17 years)</option>
                                        <option value="OPEN" <?php echo $userClassCategory === 'OPEN' ? 'selected' : ''; ?>>OPEN (18 and above)</option>
                                    </select>
                                    <div class="form-text">Based on your age, we recommend: <strong><?php echo $userClassCategory; ?></strong></div>
                                </div>
                            </div>
                        </div>
                        
                        <div class="row">
                            <div class="col-md-12">
                                <div class="mb-3">
                                    <label for="weight_category" class="form-label">
                                        <i class="fas fa-weight me-2"></i>Weight Category *
                                    </label>
                                    <select class="form-control glass" style="border: 1px solid #E5E7EB;" name="weight_category" required>
                                        <option value="">Select Weight Category</option>
                                        <option value="Under 45kg">Under 29kg</option>
                                        <option value="Under 45kg">Under 39kg</option>
                                        <option value="Under 45kg">Under 45kg</option>
                                        <option value="45-50kg">45-50kg</option>
                                        <option value="50-55kg">50-55kg</option>
                                        <option value="55-60kg">55-60kg</option>
                                        <option value="60-65kg">60-65kg</option>
                                        <option value="65-70kg">65-70kg</option>
                                        <option value="70-75kg">70-75kg</option>
                                        <option value="75-80kg">75-80kg</option>
                                        <option value="80kg+">80kg+</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                        
                        <div class="mb-3">
                            <label for="notes" class="form-label">
                                <i class="fas fa-sticky-note me-2"></i>Additional Notes
                            </label>
                            <textarea class="form-control glass" style="border: 1px solid #E5E7EB;" name="notes" rows="3" 
                                      placeholder="Any additional information or special requests..."></textarea>
                        </div>
                        
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="terms_agreed" id="terms_agreed" required>
                            <label class="form-check-label" for="terms_agreed">
                                I agree to the <a href="terms.php" target="_blank">competition terms and conditions</a>
                            </label>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline" data-bs-dismiss="modal">
                            <i class="fas fa-times me-2"></i>Cancel
                        </button>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-paper-plane me-2"></i>Submit Registration
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Join competition modal
        document.querySelectorAll('.join-btn').forEach(button => {
            button.addEventListener('click', function() {
                document.getElementById('modal_competition_id').value = this.dataset.competitionId;
                document.getElementById('modal_competition_name').textContent = this.dataset.competitionName;
                document.getElementById('modal_competition_fee').textContent = this.dataset.competitionFee;
                
                var modal = new bootstrap.Modal(document.getElementById('joinModal'));
                modal.show();
            });
        });

        // Cancel registration functionality
        document.querySelectorAll('.cancel-registration-btn').forEach(button => {
            button.addEventListener('click', function() {
                const competitionName = this.dataset.competitionName;
                const competitionId = this.dataset.competitionId;
                
                if (confirm(`Are you sure you want to cancel your registration for "${competitionName}"?`)) {
                    window.location.href = `cancel_registration.php?competition_id=${competitionId}`;
                }
            });
        });

        // Add hover effects to cards
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.querySelectorAll('.tournament-card, .stat-card');
            cards.forEach(card => {
                card.addEventListener('mouseenter', function() {
                    this.style.transform = 'translateY(-8px)';
                });
                card.addEventListener('mouseleave', function() {
                    this.style.transform = 'translateY(0)';
                });
            });
        });
    </script>
</body>
</html>