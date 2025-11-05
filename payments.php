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
$message = "";

// Check for competition payment redirect
$competitionPayment = null;
if (isset($_SESSION['competition_payment'])) {
    $competitionPayment = $_SESSION['competition_payment'];
    unset($_SESSION['competition_payment']); // Clear after use
}

// Get athlete's plan information
try {
    $stmt = $pdo->prepare("
        SELECT up.*, u.full_name, u.created_at as registration_date
        FROM user_plans up 
        JOIN users u ON up.user_id = u.id 
        WHERE up.user_id = ?
    ");
    $stmt->execute([$userId]);
    $athleteInfo = $stmt->fetch();
    
    // Get competition registrations for the athlete
    $competitionRegistrations = [];
    $stmt = $pdo->prepare("
        SELECT cr.*, s.title as competition_name, s.competition_fee 
        FROM competition_registrations cr 
        JOIN schedules s ON cr.competition_id = s.id 
        WHERE cr.athlete_id = ? AND cr.status = 'approved'
    ");
    $stmt->execute([$userId]);
    $competitionRegistrations = $stmt->fetchAll();
    
    // Get payment history
    $stmt = $pdo->prepare("
        SELECT * FROM payments 
        WHERE user_id = ? 
        ORDER BY 
            CASE 
                WHEN payment_type = 'registration' THEN 1
                WHEN payment_type = 'monthly' THEN 2
                WHEN payment_type = 'competition' THEN 3
                ELSE 4
            END,
            created_at DESC
    ");
    $stmt->execute([$userId]);
    $payments = $stmt->fetchAll();
    
    // Get current date for payment
    $currentDate = date('Y-m-d');
    
} catch (Exception $e) {
    error_log("Payment page error: " . $e->getMessage());
    $athleteInfo = [];
    $competitionRegistrations = [];
    $payments = [];
}

// Process payment form
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST['make_payment'])) {
        $amount = floatval($_POST['amount'] ?? 0);
        $paymentMethod = trim($_POST['payment_method'] ?? '');
        $paymentType = trim($_POST['payment_type'] ?? 'monthly');
        $description = trim($_POST['description'] ?? '');
        $paymentDate = trim($_POST['payment_date'] ?? date('Y-m-d'));
        $competitionId = $_POST['competition_id'] ?? null;
        
        // Map payment methods to match ENUM
        $paymentMethod = mapPaymentMethod($paymentMethod);
        
        if ($amount <= 0) {
            $message = "❌ Please enter a valid amount.";
        } elseif (!$paymentMethod) {
            $message = "❌ Please select payment method.";
        } elseif (!$paymentDate) {
            $message = "❌ Please select payment date.";
        } else {
            try {
                // For competition payments, check if already paid
                if ($paymentType === 'competition' && $competitionId) {
                    $stmt = $pdo->prepare("
                        SELECT id FROM payments 
                        WHERE user_id = ? AND payment_type = 'competition' 
                        AND competition_id = ?
                    ");
                    $stmt->execute([$userId, $competitionId]);
                    
                    if ($stmt->fetch()) {
                        $message = "❌ Competition payment already submitted.";
                    } else {
                        createPayment($paymentDate, $competitionId);
                    }
                }
                // For monthly payments, check if already exists for this month
                elseif ($paymentType === 'monthly') {
                    $paymentMonth = date('Y-m', strtotime($paymentDate));
                    $stmt = $pdo->prepare("
                        SELECT id FROM payments 
                        WHERE user_id = ? AND payment_type = 'monthly' 
                        AND MONTH(created_at) = MONTH(?) 
                        AND YEAR(created_at) = YEAR(?)
                    ");
                    $stmt->execute([$userId, $paymentDate, $paymentDate]);
                    
                    if ($stmt->fetch()) {
                        $message = "❌ Monthly payment for " . date('F Y', strtotime($paymentDate)) . " already exists.";
                    } else {
                        createPayment($paymentDate);
                    }
                } else {
                    createPayment($paymentDate);
                }
            } catch (Exception $e) {
                $message = "❌ Payment failed: " . htmlspecialchars($e->getMessage());
            }
        }
    }
}

// Map payment methods to match ENUM values
function mapPaymentMethod($method) {
    $mapping = [
        'online_banking' => 'online',
        'touch_n_go' => 'online',
        'qr_pay' => 'online',
        'cash' => 'cash',
        'bank_transfer' => 'bank_transfer',
        'other' => 'card'
    ];
    return $mapping[$method] ?? 'cash';
}

function createPayment($paymentDate, $competitionId = null) {
    global $pdo, $userId, $amount, $paymentMethod, $paymentType, $description, $message;
    
    $stmt = $pdo->prepare("
        INSERT INTO payments (user_id, amount, payment_method, payment_type, description, payment_date, competition_id, status) 
        VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')
    ");
    $stmt->execute([$userId, $amount, $paymentMethod, $paymentType, $description, $paymentDate, $competitionId]);
    
    $message = "✅ Payment submitted successfully! Status: Pending Approval";
    $_POST = [];
}

// Bank account information
$bankAccounts = [
    'bank_transfer' => [
        'bank_name' => 'Maybank Berhad',
        'account_name' => 'PSSPGM GETAS SPORTS CLUB',
        'account_number' => '1234 5678 9012 3456',
        'instructions' => 'Please include your name and member ID in the transaction reference.'
    ],
    'online' => [
        'bank_name' => 'Maybank2u / CIMB Clicks',
        'account_name' => 'PSSPGM GETAS SPORTS CLUB',
        'account_number' => '1234 5678 9012 3456',
        'instructions' => 'Use Online Banking transfer and include your name in the reference.'
    ]
];
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payments - PSSPGM GETAS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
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
            background: #FFFFFF;
            min-height: 100vh;
            color: var(--dark);
            line-height: 1.6;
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

        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            padding: 3rem 2.5rem;
            border-radius: var(--border-radius);
            margin-bottom: 2rem;
            position: relative;
            overflow: hidden;
        }

        .page-header::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1000 100" fill="%23ffffff" opacity="0.1"><polygon points="1000,100 1000,0 0,100"></polygon></svg>');
        }

        .page-title {
            font-size: 2.5rem;
            font-weight: 800;
            margin-bottom: 0.5rem;
            background: linear-gradient(135deg, #fff, #E0E7FF);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .page-subtitle {
            font-size: 1.1rem;
            opacity: 0.9;
            font-weight: 500;
        }

        /* Stats Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
            margin-bottom: 2rem;
        }

        .stat-card {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            padding: 1.5rem;
            box-shadow: var(--shadow-lg);
            border: 1px solid #E5E7EB;
            transition: var(--transition);
            text-align: center;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-xl);
        }

        .stat-number {
            font-size: 2rem;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 0.5rem;
        }

        .stat-label {
            color: var(--gray);
            font-weight: 600;
            font-size: 0.9rem;
        }

        /* Payment Grid */
        .payment-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 2rem;
            margin-bottom: 2rem;
        }

        @media (max-width: 1024px) {
            .payment-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Payment Cards */
        .payment-card {
            background: var(--card-bg);
            border-radius: var(--border-radius);
            padding: 0;
            box-shadow: var(--shadow-lg);
            border: 1px solid #E5E7EB;
            transition: var(--transition);
            overflow: hidden;
            height: 100%;
        }

        .payment-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-xl);
        }

        .payment-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--primary);
        }

        .card-header {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            padding: 1.5rem;
            position: relative;
        }

        .card-title {
            font-size: 1.25rem;
            font-weight: 700;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .card-body {
            padding: 1.5rem;
        }

        /* Payment Type Buttons */
        .payment-type-buttons {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1.5rem;
        }

        .payment-type-btn {
            background: white;
            border: 2px solid #E5E7EB;
            border-radius: var(--border-radius-sm);
            padding: 1.25rem 1rem;
            cursor: pointer;
            text-align: center;
            transition: var(--transition);
            position: relative;
            overflow: hidden;
        }

        .payment-type-btn:hover {
            border-color: var(--primary);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .payment-type-btn.active {
            border-color: var(--primary);
            background: linear-gradient(135deg, #f0f4ff, #e0e7ff);
            box-shadow: 0 8px 20px rgba(99, 102, 241, 0.2);
        }

        .payment-type-btn .amount {
            font-size: 1.4rem;
            font-weight: bold;
            color: var(--primary);
            margin-bottom: 0.5rem;
        }

        .payment-type-btn .label {
            font-size: 0.9rem;
            color: var(--gray);
            font-weight: 500;
        }

        .payment-type-btn.competition {
            border-color: var(--warning);
        }

        .payment-type-btn.competition.active {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            border-color: var(--warning);
        }

        .payment-type-btn.competition .amount {
            color: var(--warning);
        }

        /* Amount Display */
        .amount-display {
            background: linear-gradient(135deg, #f0f4ff, #e0e7ff);
            padding: 1.5rem;
            border-radius: var(--border-radius-sm);
            text-align: center;
            margin-bottom: 1.5rem;
            border: 2px dashed var(--primary);
        }

        .amount-display.competition {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            border-color: var(--warning);
        }

        .amount-value {
            font-size: 2.5rem;
            font-weight: bold;
            color: var(--primary);
            margin-bottom: 0.5rem;
        }

        .amount-label {
            color: var(--gray);
            font-size: 0.95rem;
            font-weight: 500;
        }

        /* Form Styles */
        .form-group {
            margin-bottom: 1.25rem;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 0.5rem;
            color: var(--dark);
            font-size: 0.95rem;
        }

        .form-group input,
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1px solid #E5E7EB;
            border-radius: var(--border-radius-sm);
            font-size: 1rem;
            transition: var(--transition);
            background: white;
        }

        .form-group input:focus,
        .form-group select:focus,
        .form-group textarea:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
            transform: translateY(-1px);
        }

        /* Payment Method Display */
        .payment-method-display {
            background: linear-gradient(135deg, #f0fdf4, #dcfce7);
            padding: 1.25rem;
            border-radius: var(--border-radius-sm);
            margin-bottom: 1.25rem;
            border: 2px solid var(--success);
            display: none;
        }

        .payment-method-display.active {
            display: block;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from { opacity: 0; transform: translateY(-10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .method-title {
            font-weight: 700;
            color: var(--success);
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            font-size: 1.1rem;
        }

        .bank-details {
            background: white;
            padding: 1rem;
            border-radius: var(--border-radius-sm);
            margin-bottom: 1rem;
            border: 1px solid #E5E7EB;
        }

        .bank-info {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .bank-item {
            display: flex;
            flex-direction: column;
        }

        .bank-label {
            font-size: 0.8rem;
            color: var(--gray);
            font-weight: 600;
            margin-bottom: 0.25rem;
        }

        .bank-value {
            font-weight: 700;
            color: var(--dark);
            font-size: 0.95rem;
        }

        .instructions {
            background: #fff3cd;
            padding: 0.75rem;
            border-radius: var(--border-radius-sm);
            border-left: 4px solid var(--warning);
            font-size: 0.9rem;
            color: #856404;
        }

        .qr-code {
            text-align: center;
            padding: 1.25rem;
            background: white;
            border-radius: var(--border-radius-sm);
            margin-bottom: 1rem;
        }

        .qr-placeholder {
            width: 200px;
            height: 200px;
            background: #f8f9fa;
            border: 2px dashed #dee2e6;
            border-radius: var(--border-radius-sm);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1rem;
            color: var(--gray);
            font-size: 0.9rem;
        }

        /* Button Styles */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border: none;
            border-radius: var(--border-radius-sm);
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

        .btn-success {
            background: var(--success);
            color: white;
        }

        .btn-success:hover {
            background: #0da271;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.3);
        }

        .btn-block {
            width: 100%;
            justify-content: center;
        }

        /* Payment Items */
        .payment-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.25rem;
            background: #f8fafc;
            border-radius: var(--border-radius-sm);
            margin-bottom: 1rem;
            border-left: 4px solid var(--primary);
            transition: var(--transition);
        }

        .payment-item:hover {
            transform: translateX(5px);
            box-shadow: var(--shadow-md);
        }

        .payment-item.registration {
            border-left-color: var(--danger);
        }

        .payment-item.monthly {
            border-left-color: var(--primary);
        }

        .payment-item.competition {
            border-left-color: var(--warning);
        }

        .payment-info {
            flex: 1;
        }

        .payment-type-badge {
            display: inline-block;
            padding: 0.4rem 0.75rem;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: bold;
            text-transform: uppercase;
            margin-bottom: 0.5rem;
        }

        .badge-registration {
            background: #fee2e2;
            color: var(--danger);
        }

        .badge-monthly {
            background: #e0e7ff;
            color: var(--primary);
        }

        .badge-competition {
            background: #fef3c7;
            color: var(--warning);
        }

        .payment-amount {
            font-size: 1.4rem;
            font-weight: bold;
            color: var(--dark);
            margin-bottom: 0.25rem;
        }

        .payment-details {
            color: var(--gray);
            font-size: 0.9rem;
            line-height: 1.4;
        }

        .payment-status {
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
            text-transform: uppercase;
            white-space: nowrap;
        }

        .status-completed {
            background: #d1fae5;
            color: var(--success);
        }

        .status-pending {
            background: #fef3c7;
            color: var(--warning);
        }

        .status-failed {
            background: #fee2e2;
            color: var(--danger);
        }

        /* Alert Styles */
        .alert {
            border-radius: var(--border-radius-sm);
            border: none;
            box-shadow: var(--shadow-sm);
            margin-bottom: 1.5rem;
        }

        /* Empty State */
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
        @media (max-width: 768px) {
            .nav-container {
                flex-direction: column;
                gap: 1rem;
                padding: 0 1rem;
            }
            
            .nav-menu {
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .page-header {
                padding: 2rem 1.5rem;
            }
            
            .page-title {
                font-size: 2rem;
            }
            
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }

            .payment-type-buttons {
                grid-template-columns: 1fr;
            }

            .payment-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.75rem;
            }

            .payment-status {
                align-self: flex-start;
            }

            .bank-info {
                grid-template-columns: 1fr;
            }
        }

        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .amount-value {
                font-size: 2rem;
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
                <a href="athlete_dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
                <a href="profile.php" class="nav-link"><i class="fas fa-user"></i> Profile</a>
                <a href="schedules.php" class="nav-link"><i class="fas fa-calendar-alt"></i> Training</a>
                <a href="tournaments.php" class="nav-link"><i class="fas fa-trophy"></i> Tournaments</a>
                <a href="payments.php" class="nav-link active"><i class="fas fa-credit-card"></i> Payments</a>
                <a href="logout.php" class="nav-link" style="background: var(--danger);"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </nav>
        </div>
    </header>

    <!-- Main Content -->
    <div class="container">
        <!-- Page Header -->
        <div class="page-header animate-fade-in">
            <div class="page-title">
                <i class="fas fa-credit-card me-3"></i>Payment Management
            </div>
            <div class="page-subtitle">Manage your training fees and payment history</div>
        </div>

        <!-- Quick Stats -->
        <div class="stats-grid animate-fade-in">
            <div class="stat-card">
                <div class="stat-number">RM <?php 
                    $completedAmount = 0;
                    foreach ($payments as $payment) {
                        if ($payment['status'] === 'completed') {
                            $completedAmount += $payment['amount'];
                        }
                    }
                    echo number_format($completedAmount, 2);
                ?></div>
                <div class="stat-label">Total Paid</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">RM <?php 
                    $pendingAmount = 0;
                    foreach ($payments as $payment) {
                        if ($payment['status'] === 'pending') {
                            $pendingAmount += $payment['amount'];
                        }
                    }
                    echo number_format($pendingAmount, 2);
                ?></div>
                <div class="stat-label">Pending Approval</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo count($payments); ?></div>
                <div class="stat-label">Total Transactions</div>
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

        <?php if(!empty($message)): ?>
            <div class="alert alert-<?php echo strpos($message, '❌') !== false ? 'danger' : 'success'; ?> alert-dismissible fade show animate-fade-in" role="alert">
                <i class="fas fa-<?php echo strpos($message, '❌') !== false ? 'exclamation-triangle' : 'check-circle'; ?> me-2"></i>
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <div class="payment-grid">
            <!-- Make Payment Card -->
            <div class="payment-card animate-fade-in">
                <div class="card-header">
                    <h5 class="card-title">
                        <i class="fas fa-credit-card"></i>Make Payment
                    </h5>
                </div>
                
                <div class="card-body">
                    <?php if ($athleteInfo): ?>
                        <!-- Payment Type Selection -->
                        <div class="payment-type-buttons">
                            <div class="payment-type-btn active" onclick="selectPaymentType('monthly', <?php echo $athleteInfo['monthly_fee']; ?>)">
                                <div class="amount">RM <?php echo number_format($athleteInfo['monthly_fee'], 2); ?></div>
                                <div class="label">Monthly Training Fee</div>
                            </div>
                            <div class="payment-type-btn" onclick="selectPaymentType('registration', <?php echo $athleteInfo['registration_fee']; ?>)">
                                <div class="amount">RM <?php echo number_format($athleteInfo['registration_fee'], 2); ?></div>
                                <div class="label">Registration Fee</div>
                            </div>
                            
                            <!-- Competition Payment Buttons -->
                            <?php foreach ($competitionRegistrations as $compReg): ?>
                                <?php 
                                // Check if competition payment already exists
                                $paymentCheck = $pdo->prepare("SELECT id FROM payments WHERE user_id = ? AND competition_id = ?");
                                $paymentCheck->execute([$userId, $compReg['competition_id']]);
                                $alreadyPaid = $paymentCheck->fetch();
                                
                                if (!$alreadyPaid): ?>
                                <div class="payment-type-btn competition" onclick="selectCompetitionPayment(<?php echo $compReg['competition_id']; ?>, <?php echo $compReg['competition_fee']; ?>, '<?php echo htmlspecialchars($compReg['competition_name']); ?>')">
                                    <div class="amount">RM <?php echo number_format($compReg['competition_fee'], 2); ?></div>
                                    <div class="label"><?php echo htmlspecialchars($compReg['competition_name']); ?></div>
                                </div>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>

                        <form method="post">
                            <input type="hidden" name="make_payment" value="1">
                            <input type="hidden" name="payment_type" id="payment_type" value="monthly">
                            <input type="hidden" name="competition_id" id="competition_id" value="">
                            
                            <!-- Auto-select competition payment if redirected from tournaments -->
                            <?php if ($competitionPayment): ?>
                            <script>
                                document.addEventListener('DOMContentLoaded', function() {
                                    selectCompetitionPayment(
                                        <?php echo $competitionPayment['competition_id']; ?>,
                                        <?php echo $competitionPayment['amount']; ?>,
                                        '<?php echo addslashes($competitionPayment['competition_name']); ?>'
                                    );
                                });
                            </script>
                            <?php endif; ?>
                            
                            <div class="amount-display" id="amount_display">
                                <div class="amount-value" id="display_amount">RM <?php echo number_format($athleteInfo['monthly_fee'], 2); ?></div>
                                <div class="amount-label" id="display_label">Monthly Training Fee</div>
                            </div>
                            
                            <div class="form-group">
                                <label for="amount"><i class="fas fa-money-bill-wave me-2"></i>Amount (RM)</label>
                                <input type="number" id="amount" name="amount" 
                                       value="<?php echo htmlspecialchars($athleteInfo['monthly_fee']); ?>" 
                                       step="0.01" min="1" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="payment_date"><i class="fas fa-calendar-alt me-2"></i>Payment Date</label>
                                <input type="date" id="payment_date" name="payment_date" 
                                       value="<?php echo date('Y-m-d'); ?>" 
                                       max="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            
                            <div class="form-group">
                                <label for="payment_method"><i class="fas fa-wallet me-2"></i>Payment Method</label>
                                <select id="payment_method" name="payment_method" required onchange="showPaymentDetails(this.value)">
                                    <option value="">Select Payment Method</option>
                                    <option value="online_banking">Online Banking</option>
                                    <option value="touch_n_go">Touch 'n Go</option>
                                    <option value="qr_pay">QR Pay</option>
                                    <option value="cash">Cash</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>

                            <!-- Payment Method Details -->
                            <div id="paymentMethodDisplay" class="payment-method-display">
                                <!-- Content will be dynamically filled by JavaScript -->
                            </div>
                            
                            <div class="form-group">
                                <label for="description"><i class="fas fa-file-alt me-2"></i>Payment Description (Optional)</label>
                                <textarea id="description" name="description" rows="3" placeholder="e.g., Bank transfer reference, cash payment note..."><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                            </div>

                            <button type="submit" class="btn btn-success btn-block">
                                <i class="fas fa-paper-plane me-2"></i>Submit Payment
                            </button>
                        </form>

                    <?php else: ?>
                        <div class="empty-state">
                            <div class="icon">
                                <i class="fas fa-exclamation-circle"></i>
                            </div>
                            <h3 class="text-muted">Membership Information Not Found</h3>
                            <p class="text-muted">Please contact administration for assistance.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Payment History Card -->
            <div class="payment-card animate-fade-in">
                <div class="card-header">
                    <h5 class="card-title">
                        <i class="fas fa-history"></i>Payment History & Status
                    </h5>
                </div>
                
                <div class="card-body">
                    <?php if (!empty($payments)): ?>
                        <?php foreach ($payments as $payment): ?>
                            <div class="payment-item <?php echo $payment['payment_type']; ?>">
                                <div class="payment-info">
                                    <div class="payment-type-badge badge-<?php echo $payment['payment_type']; ?>">
                                        <i class="fas fa-<?php 
                                            echo $payment['payment_type'] === 'registration' ? 'user-plus' : 
                                                 ($payment['payment_type'] === 'monthly' ? 'calendar' : 'trophy'); 
                                        ?>"></i>
                                        <?php echo ucfirst($payment['payment_type']); ?>
                                    </div>
                                    <div class="payment-amount">
                                        RM <?php echo number_format($payment['amount'], 2); ?>
                                    </div>
                                    <div class="payment-details">
                                        <i class="fas fa-calendar"></i> 
                                        <?php 
                                            if (isset($payment['payment_date']) && !empty($payment['payment_date'])) {
                                                echo date('F Y', strtotime($payment['payment_date']));
                                            } else {
                                                echo date('F Y', strtotime($payment['created_at']));
                                            }
                                        ?> • 
                                        <i class="fas fa-<?php echo $payment['payment_method'] === 'cash' ? 'money-bill' : 'credit-card'; ?>"></i>
                                        <?php echo ucfirst(str_replace('_', ' ', $payment['payment_method'])); ?>
                                    </div>
                                    <div class="payment-details">
                                        <i class="fas fa-clock"></i>
                                        Submitted: <?php echo date('M j, Y', strtotime($payment['created_at'])); ?>
                                        <?php if (!empty($payment['description'])): ?>
                                            • <?php echo htmlspecialchars($payment['description']); ?>
                                        <?php endif; ?>
                                        <?php if ($payment['payment_type'] === 'competition' && !empty($payment['competition_id'])): ?>
                                            <?php 
                                            $compQuery = $pdo->prepare("SELECT title FROM schedules WHERE id = ?");
                                            $compQuery->execute([$payment['competition_id']]);
                                            $compName = $compQuery->fetchColumn();
                                            if ($compName): ?>
                                                • Competition: <?php echo htmlspecialchars($compName); ?>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="payment-status status-<?php echo $payment['status']; ?>">
                                    <i class="fas fa-<?php echo $payment['status'] === 'completed' ? 'check' : ($payment['status'] === 'pending' ? 'clock' : 'times'); ?>"></i>
                                    <?php echo ucfirst($payment['status']); ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-state">
                            <div class="icon">
                                <i class="fas fa-receipt"></i>
                            </div>
                            <h3 class="text-muted">No Payment History</h3>
                            <p class="text-muted">Make your first payment using the form.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function selectPaymentType(type, amount) {
            // Update active button
            document.querySelectorAll('.payment-type-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            event.target.classList.add('active');
            
            // Update form values
            document.getElementById('payment_type').value = type;
            document.getElementById('competition_id').value = '';
            document.getElementById('amount').value = amount;
            
            // Update display
            document.getElementById('display_amount').textContent = 'RM ' + amount.toFixed(2);
            document.getElementById('amount_display').className = 'amount-display';
            
            if (type === 'registration') {
                document.getElementById('display_label').textContent = 'Registration Fee + GETAS T-shirt';
            } else {
                document.getElementById('display_label').textContent = 'Monthly Training Fee';
            }
        }

        function selectCompetitionPayment(competitionId, amount, competitionName) {
            // Update active button
            document.querySelectorAll('.payment-type-btn').forEach(btn => {
                btn.classList.remove('active');
            });
            event.target.classList.add('active');
            
            // Update form values
            document.getElementById('payment_type').value = 'competition';
            document.getElementById('competition_id').value = competitionId;
            document.getElementById('amount').value = amount;
            
            // Update display
            document.getElementById('display_amount').textContent = 'RM ' + amount.toFixed(2);
            document.getElementById('display_label').textContent = 'Competition: ' + competitionName;
            document.getElementById('amount_display').className = 'amount-display competition';
        }

        function showPaymentDetails(method) {
            const displayDiv = document.getElementById('paymentMethodDisplay');
            
            // Hide all first
            displayDiv.classList.remove('active');
            
            // Clear previous content
            displayDiv.innerHTML = '';
            
            if (!method) return;
            
            let content = '';
            
            switch(method) {
                case 'online_banking':
                    const bankInfo = <?php echo json_encode($bankAccounts); ?>;
                    const accountKey = method === 'bank_transfer' ? 'bank_transfer' : 'online';
                    const account = bankInfo[accountKey];
                    content = `
                        <div class="method-title">
                            <i class="fas fa-university"></i>
                            ${method === 'bank_transfer' ? 'Bank Transfer Details' : 'Online Banking Details'}
                        </div>
                        <div class="bank-details">
                            <div class="bank-info">
                                <div class="bank-item">
                                    <span class="bank-label">Bank Name</span>
                                    <span class="bank-value">${account.bank_name}</span>
                                </div>
                                <div class="bank-item">
                                    <span class="bank-label">Account Name</span>
                                    <span class="bank-value">${account.account_name}</span>
                                </div>
                                <div class="bank-item">
                                    <span class="bank-label">Account Number</span>
                                    <span class="bank-value">${account.account_number}</span>
                                </div>
                            </div>
                            <div class="instructions">
                                <i class="fas fa-info-circle"></i> ${account.instructions}
                            </div>
                        </div>
                    `;
                    break;
                    
                case 'touch_n_go':
                    content = `
                        <div class="method-title">
                            <i class="fas fa-mobile-alt"></i>
                            Touch 'n Go Payment
                        </div>
                        <div class="bank-details">
                            <div class="bank-info">
                                <div class="bank-item">
                                    <span class="bank-label">TNG ID</span>
                                    <span class="bank-value">012-345 6789</span>
                                </div>
                                <div class="bank-item">
                                    <span class="bank-label">Account Name</span>
                                    <span class="bank-value">PSSPGM GETAS</span>
                                </div>
                            </div>
                            <div class="qr-code">
                                <div class="qr-placeholder">
                                    <i class="fas fa-qrcode"></i><br>
                                    TNG QR Code
                                </div>
                                <p style="font-size: 0.9rem; color: var(--gray);">Scan to pay with Touch 'n Go eWallet</p>
                            </div>
                            <div class="instructions">
                                <i class="fas fa-info-circle"></i> Send payment to our Touch 'n Go eWallet or scan the QR code above.
                            </div>
                        </div>
                    `;
                    break;
                    
                case 'qr_pay':
                    content = `
                        <div class="method-title">
                            <i class="fas fa-qrcode"></i>
                            QR Pay Payment
                        </div>
                        <div class="qr-code">
                            <div class="qr-placeholder">
                                <i class="fas fa-qrcode"></i><br>
                                DuitNow QR Code
                            </div>
                            <p style="font-size: 0.9rem; color: var(--gray);">Scan this QR code with your banking app</p>
                        </div>
                        <div class="instructions">
                            <i class="fas fa-info-circle"></i> Scan the QR code with any Malaysian banking app that supports DuitNow QR.
                        </div>
                    `;
                    break;
                    
                case 'cash':
                    content = `
                        <div class="method-title">
                            <i class="fas fa-money-bill-wave"></i>
                            Cash Payment
                        </div>
                        <div class="instructions" style="background: #e3f2fd; border-left-color: #2196f3; color: #0d47a1;">
                            <i class="fas fa-info-circle"></i> Please make cash payment directly to our administration during training hours (9 PM - 11 PM, every Thursday and Friday).
                        </div>
                    `;
                    break;
                    
                case 'other':
                    content = `
                        <div class="method-title">
                            <i class="fas fa-question-circle"></i>
                            Other Payment Method
                        </div>
                        <div class="instructions">
                            <i class="fas fa-info-circle"></i> Please contact administration for alternative payment arrangements.
                        </div>
                    `;
                    break;
            }
            
            displayDiv.innerHTML = content;
            displayDiv.classList.add('active');
        }

        document.addEventListener('DOMContentLoaded', function() {
            const amountInput = document.getElementById('amount');
            
            // Validate amount
            amountInput.addEventListener('change', function() {
                const paymentType = document.getElementById('payment_type').value;
                const competitionId = document.getElementById('competition_id').value;
                
                if (paymentType === 'competition' && competitionId) {
                    // For competition payments, don't show warning as amount is fixed
                    return;
                }
                
                const expectedAmount = paymentType === 'registration' ? 
                    <?php echo $athleteInfo['registration_fee']; ?> : 
                    <?php echo $athleteInfo['monthly_fee']; ?>;
                
                if (this.value != expectedAmount) {
                    if (!confirm('Recommended amount: RM ' + expectedAmount.toFixed(2) + '. Continue with RM ' + this.value + '?')) {
                        this.value = expectedAmount;
                    }
                }
            });

            // Add hover effects to cards
            const cards = document.querySelectorAll('.payment-card, .stat-card');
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