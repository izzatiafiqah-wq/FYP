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

// Search and filter parameters
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$type_filter = $_GET['type'] ?? '';
$month_filter = $_GET['month'] ?? '';

// Build query with filters
$query = "
    SELECT p.*, u.full_name, u.email, u.role 
    FROM payments p 
    LEFT JOIN users u ON p.user_id = u.id 
    WHERE 1=1
";
$params = [];

if (!empty($search)) {
    $query .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR p.receipt_number LIKE ?)";
    $search_term = "%$search%";
    $params[] = $search_term;
    $params[] = $search_term;
    $params[] = $search_term;
}

if (!empty($status_filter)) {
    $query .= " AND p.status = ?";
    $params[] = $status_filter;
}

if (!empty($type_filter)) {
    $query .= " AND p.payment_type = ?";
    $params[] = $type_filter;
}

if (!empty($month_filter)) {
    $query .= " AND MONTH(p.payment_date) = ? AND YEAR(p.payment_date) = YEAR(CURDATE())";
    $params[] = $month_filter;
}

$query .= " ORDER BY p.created_at DESC";

// Get payments
try {
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $payments = $stmt->fetchAll();
} catch (Exception $e) {
    $message = "❌ Error loading payments: " . $e->getMessage();
    $payments = [];
}

// Payment statistics
try {
    $stats_stmt = $pdo->query("
        SELECT 
            COUNT(*) as total_payments,
            SUM(amount) as total_amount,
            COUNT(CASE WHEN status = 'completed' THEN 1 END) as completed_count,
            COUNT(CASE WHEN status = 'pending' THEN 1 END) as pending_count,
            COUNT(CASE WHEN status = 'failed' THEN 1 END) as failed_count,
            SUM(CASE WHEN status = 'completed' THEN amount ELSE 0 END) as completed_amount
        FROM payments
        WHERE YEAR(created_at) = YEAR(CURDATE())
    ");
    $stats = $stats_stmt->fetch();
} catch (Exception $e) {
    $stats = [];
}

// Quick financial stats
try {
    $financial_stmt = $pdo->query("
        SELECT 
            SUM(amount) as total_revenue,
            SUM(CASE WHEN status='completed' THEN amount ELSE 0 END) as completed_revenue,
            SUM(CASE WHEN status='pending' THEN amount ELSE 0 END) as pending_revenue
        FROM payments 
        WHERE YEAR(created_at) = YEAR(CURDATE())
    ");
    $financial_stats = $financial_stmt->fetch();
} catch (Exception $e) {
    $financial_stats = [];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Management - PSSPGM GETAS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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
            max-width: 1400px;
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
            max-width: 1400px;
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
            max-width: 1400px;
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
            background: linear-gradient(135deg, #27ae6022, #3498db22);
            border-radius: 50%;
            transform: translate(50px, -50px);
        }

        .page-title {
            font-size: 2.5rem;
            margin-bottom: 10px;
            font-weight: 700;
            background: linear-gradient(135deg, #27ae60, #3498db);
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

        /* Statistics Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            text-align: center;
            transition: transform 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .stat-card:hover {
            transform: translateY(-5px);
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
        }

        .stat-card.total::before { background: linear-gradient(135deg, #3498db, #2980b9); }
        .stat-card.completed::before { background: linear-gradient(135deg, #27ae60, #219a52); }
        .stat-card.pending::before { background: linear-gradient(135deg, #f39c12, #e67e22); }
        .stat-card.failed::before { background: linear-gradient(135deg, #e74c3c, #c0392b); }

        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 1.5rem;
            color: white;
        }

        .stat-card.total .stat-icon { background: linear-gradient(135deg, #3498db, #2980b9); }
        .stat-card.completed .stat-icon { background: linear-gradient(135deg, #27ae60, #219a52); }
        .stat-card.pending .stat-icon { background: linear-gradient(135deg, #f39c12, #e67e22); }
        .stat-card.failed .stat-icon { background: linear-gradient(135deg, #e74c3c, #c0392b); }

        .stat-number {
            font-size: 2.2rem;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .stat-card .stat-number.amount {
            color: #27ae60;
        }

        .stat-label {
            color: #7f8c8d;
            font-size: 0.95rem;
            font-weight: 500;
        }

        /* Quick Financial Summary */
        .financial-summary {
            background: rgba(255, 255, 255, 0.95);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            margin-bottom: 25px;
        }

        .financial-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin: 15px 0;
        }

        .financial-card {
            text-align: center;
            padding: 20px;
            border-radius: 10px;
            transition: transform 0.3s ease;
        }

        .financial-card:hover {
            transform: translateY(-3px);
        }

        .financial-card.total { background: #e8f6f3; }
        .financial-card.completed { background: #e8f4fd; }
        .financial-card.pending { background: #fef9e7; }

        .financial-icon {
            font-size: 2rem;
            margin-bottom: 10px;
        }

        .financial-card.total .financial-icon { color: #27ae60; }
        .financial-card.completed .financial-icon { color: #3498db; }
        .financial-card.pending .financial-icon { color: #f39c12; }

        .financial-amount {
            font-weight: bold;
            font-size: 1.3rem;
            margin: 5px 0;
        }

        .financial-label {
            color: #7f8c8d;
            font-size: 0.9rem;
        }

        /* Quick Actions */
        .quick-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            margin: 15px 0;
        }

        .action-btn {
            padding: 12px 20px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            font-size: 0.9rem;
        }

        .action-btn.print { background: #3498db; color: white; }
        .action-btn.email { background: #9b59b6; color: white; }
        .action-btn.copy { background: #e67e22; color: white; }
        .action-btn.save { background: #27ae60; color: white; }

        .action-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }

        /* Filter Section */
        .filter-section {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            margin-bottom: 25px;
        }

        .filter-form {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr auto;
            gap: 15px;
            align-items: end;
        }

        @media (max-width: 1024px) {
            .filter-form {
                grid-template-columns: 1fr 1fr;
            }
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
            color: #2c3e50;
            font-size: 0.9rem;
        }

        .form-group input, .form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e2e8f0;
            border-radius: 10px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: white;
        }

        .form-group input:focus, .form-group select:focus {
            outline: none;
            border-color: #3498db;
            box-shadow: 0 0 0 3px rgba(52, 152, 219, 0.1);
        }

        /* Payments Table */
        .payments-table {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.1);
            border: 1px solid rgba(255, 255, 255, 0.2);
            margin-bottom: 30px;
        }

        .table-header {
            background: linear-gradient(135deg, #34495e, #2c3e50);
            color: white;
            padding: 20px 30px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .table-title {
            font-size: 1.3rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        th, td {
            padding: 15px 20px;
            text-align: left;
            border-bottom: 1px solid rgba(236, 240, 241, 0.5);
        }

        th {
            background: rgba(248, 249, 250, 0.8);
            font-weight: 600;
            color: #2c3e50;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        tr:hover {
            background: rgba(248, 249, 250, 0.6);
        }

        /* Status Badges */
        .status-badge {
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .status-completed {
            background: linear-gradient(135deg, #d4edda, #c3e6cb);
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .status-pending {
            background: linear-gradient(135deg, #fff3cd, #ffeaa7);
            color: #856404;
            border: 1px solid #ffeaa7;
        }

        .status-failed {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Type Badges */
        .type-badge {
            padding: 6px 12px;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: 600;
            background: #e8f4fd;
            color: #3498db;
            border: 1px solid #3498db;
        }

        .amount {
            font-weight: 700;
            color: #27ae60;
            font-size: 1.1rem;
        }

        .user-info {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            color: #2c3e50;
        }

        .user-email {
            font-size: 0.85rem;
            color: #7f8c8d;
        }

        .user-role {
            font-size: 0.75rem;
            padding: 3px 8px;
            border-radius: 10px;
            background: #f8f9fa;
            color: #6c757d;
            margin-top: 2px;
            align-self: flex-start;
        }

        .action-buttons {
            display: flex;
            gap: 8px;
        }

        .btn {
            padding: 8px 15px;
            border: none;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            text-decoration: none;
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 0.8rem;
        }

        .btn-primary {
            background: linear-gradient(135deg, #3498db, #2980b9);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(52, 152, 219, 0.3);
        }

        .btn-success {
            background: linear-gradient(135deg, #27ae60, #219a52);
            color: white;
        }

        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(39, 174, 96, 0.3);
        }

        .btn-warning {
            background: linear-gradient(135deg, #f39c12, #e67e22);
            color: white;
        }

        .btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(243, 156, 18, 0.3);
        }

        .btn-danger {
            background: linear-gradient(135deg, #e74c3c, #c0392b);
            color: white;
        }

        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.3);
        }

        .btn-secondary {
            background: #95a5a6;
            color: white;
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

        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #7f8c8d;
        }

        .empty-state-icon {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            color: #2c3e50;
        }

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
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            table {
                display: block;
                overflow-x: auto;
            }
            
            .action-buttons {
                flex-direction: column;
            }
        }

        /* Email Form */
        .email-form {
            background: rgba(255, 255, 255, 0.95);
            padding: 20px;
            border-radius: 15px;
            margin: 20px 0;
            display: none;
        }

        .email-form.active {
            display: block;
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
                    <a href="manage_users.php" class="nav-link">
                        <i class="fas fa-users"></i>Manage Users
                    </a>
                    <a href="manage_payments.php" class="nav-link active">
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
                    <i class="fas fa-credit-card"></i>
                    Payment Management
                </div>
                <div class="page-subtitle">Manage and monitor all payment transactions in the system</div>
            </div>

            <?php if(!empty($message)): ?>
                <div class="message success">
                    <i class="fas fa-check-circle"></i>
                    <?php echo htmlspecialchars($message); ?>
                </div>
            <?php endif; ?>

            <!-- Statistics -->
            <div class="stats-grid">
                <div class="stat-card total">
                    <div class="stat-icon">
                        <i class="fas fa-receipt"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['total_payments'] ?? 0; ?></div>
                    <div class="stat-label">Total Payments</div>
                </div>
                
                <div class="stat-card completed">
                    <div class="stat-icon">
                        <i class="fas fa-check-circle"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['completed_count'] ?? 0; ?></div>
                    <div class="stat-label">Completed</div>
                </div>
                
                <div class="stat-card pending">
                    <div class="stat-icon">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['pending_count'] ?? 0; ?></div>
                    <div class="stat-label">Pending</div>
                </div>
                
                <div class="stat-card failed">
                    <div class="stat-icon">
                        <i class="fas fa-times-circle"></i>
                    </div>
                    <div class="stat-number"><?php echo $stats['failed_count'] ?? 0; ?></div>
                    <div class="stat-label">Failed</div>
                </div>
                
                <div class="stat-card completed">
                    <div class="stat-icon">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                    <div class="stat-number amount">RM <?php echo number_format($stats['completed_amount'] ?? 0, 2); ?></div>
                    <div class="stat-label">Total Revenue</div>
                </div>
            </div>

            <!-- Quick Financial Summary -->
            <div class="financial-summary">
                <h3 style="color: #2c3e50; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-chart-line"></i>Quick Financial Summary
                </h3>
                
                <div class="financial-grid">
                    <div class="financial-card total">
                        <div class="financial-icon">📈</div>
                        <div class="financial-amount">RM <?php echo number_format($financial_stats['total_revenue'] ?? 0, 2); ?></div>
                        <div class="financial-label">Total Revenue</div>
                    </div>
                    
                    <div class="financial-card completed">
                        <div class="financial-icon">✅</div>
                        <div class="financial-amount">RM <?php echo number_format($financial_stats['completed_revenue'] ?? 0, 2); ?></div>
                        <div class="financial-label">Completed Revenue</div>
                    </div>
                    
                    <div class="financial-card pending">
                        <div class="financial-icon">⏳</div>
                        <div class="financial-amount">RM <?php echo number_format($financial_stats['pending_revenue'] ?? 0, 2); ?></div>
                        <div class="financial-label">Pending Revenue</div>
                    </div>
                </div>

                <!-- Quick Actions -->
                <div class="quick-actions">
                    <button onclick="window.open('print_payments.php?<?php echo http_build_query($_GET); ?>', '_blank')" 
                            class="action-btn print">
                        <i class="fas fa-print"></i>Print Report
                    </button>
                    
                    <button onclick="toggleEmailForm()" class="action-btn email">
                        <i class="fas fa-envelope"></i>Email Report
                    </button>
                    
                    <button onclick="copySummaryToClipboard()" class="action-btn copy">
                        <i class="fas fa-copy"></i>Copy Summary
                    </button>
                    
                    <button onclick="saveQuickReport()" class="action-btn save">
                        <i class="fas fa-save"></i>Save Quick Report
                    </button>
                </div>

                <!-- Email Form -->
                <div id="emailForm" class="email-form">
                    <form method="POST" action="email_report.php">
                        <h4 style="margin-bottom: 15px; color: #2c3e50;">
                            <i class="fas fa-paper-plane"></i> Email Report
                        </h4>
                        <div style="display: flex; gap: 10px; align-items: end;">
                            <div style="flex: 1;">
                                <label>Email Address</label>
                                <input type="email" name="email" placeholder="recipient@example.com" required 
                                       style="width: 100%; padding: 10px; border: 1px solid #ddd; border-radius: 5px;">
                            </div>
                            <button type="submit" class="btn btn-success">
                                <i class="fas fa-paper-plane"></i> Send
                            </button>
                            <button type="button" onclick="toggleEmailForm()" class="btn btn-secondary">
                                <i class="fas fa-times"></i> Cancel
                            </button>
                        </div>
                        <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
                        <input type="hidden" name="status" value="<?php echo htmlspecialchars($status_filter); ?>">
                        <input type="hidden" name="type" value="<?php echo htmlspecialchars($type_filter); ?>">
                        <input type="hidden" name="month" value="<?php echo htmlspecialchars($month_filter); ?>">
                    </form>
                </div>
            </div>

            <!-- Filter Section -->
            <div class="filter-section">
                <form method="GET" class="filter-form">
                    <div class="form-group">
                        <label for="search"><i class="fas fa-search"></i> Search Payments</label>
                        <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                               placeholder="Search by name, email, or receipt number...">
                    </div>
                    
                    <div class="form-group">
                        <label for="status"><i class="fas fa-filter"></i> Payment Status</label>
                        <select id="status" name="status">
                            <option value="">All Status</option>
                            <option value="completed" <?php echo $status_filter === 'completed' ? 'selected' : ''; ?>>Completed</option>
                            <option value="pending" <?php echo $status_filter === 'pending' ? 'selected' : ''; ?>>Pending</option>
                            <option value="failed" <?php echo $status_filter === 'failed' ? 'selected' : ''; ?>>Failed</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="type"><i class="fas fa-money-bill"></i> Payment Type</label>
                        <select id="type" name="type">
                            <option value="">All Types</option>
                            <option value="registration" <?php echo $type_filter === 'registration' ? 'selected' : ''; ?>>Registration</option>
                            <option value="monthly" <?php echo $type_filter === 'monthly' ? 'selected' : ''; ?>>Monthly Fee</option>
                            <option value="training" <?php echo $type_filter === 'training' ? 'selected' : ''; ?>>Training</option>
                            <option value="other" <?php echo $type_filter === 'other' ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label for="month"><i class="fas fa-calendar"></i> Month</label>
                        <select id="month" name="month">
                            <option value="">All Months</option>
                            <?php for($i = 1; $i <= 12; $i++): ?>
                                <option value="<?php echo $i; ?>" <?php echo $month_filter == $i ? 'selected' : ''; ?>>
                                    <?php echo date('F', mktime(0, 0, 0, $i, 1)); ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-filter"></i> Apply Filters
                        </button>
                        <a href="manage_payments.php" class="btn btn-secondary" style="margin-top: 8px; display: block;">
                            <i class="fas fa-refresh"></i> Clear
                        </a>
                    </div>
                </form>
            </div>

            <!-- Payments Table -->
            <div class="payments-table">
                <div class="table-header">
                    <div class="table-title">
                        <i class="fas fa-list"></i>
                        Payment Transactions
                    </div>
                    <div class="action-buttons">
                        <a href="add_payment.php" class="btn btn-success">
                            <i class="fas fa-plus"></i> Add Payment
                        </a>
                    </div>
                </div>

                <?php if (empty($payments)): ?>
                    <div class="empty-state">
                        <div class="empty-state-icon">💳</div>
                        <h3>No payments found</h3>
                        <p>Try adjusting your search filters or add new payments.</p>
                        <a href="add_payment.php" class="btn btn-success" style="margin-top: 15px;">
                            <i class="fas fa-plus"></i> Add First Payment
                        </a>
                    </div>
                <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Receipt No</th>
                                <th>User</th>
                                <th>Amount</th>
                                <th>Type</th>
                                <th>Status</th>
                                <th>Date</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($payments as $payment): ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($payment['receipt_number'] ?? 'N/A'); ?></strong>
                                </td>
                                <td>
                                    <div class="user-info">
                                        <span class="user-name"><?php echo htmlspecialchars($payment['full_name']); ?></span>
                                        <span class="user-email"><?php echo htmlspecialchars($payment['email']); ?></span>
                                        <span class="user-role"><?php echo ucfirst($payment['role']); ?></span>
                                    </div>
                                </td>
                                <td class="amount">RM <?php echo number_format($payment['amount'], 2); ?></td>
                                <td>
                                    <span class="type-badge">
                                        <?php echo ucfirst($payment['payment_type']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="status-badge status-<?php echo $payment['status']; ?>">
                                        <i class="fas fa-<?php 
                                            echo $payment['status'] === 'completed' ? 'check-circle' : 
                                                 ($payment['status'] === 'pending' ? 'clock' : 'times-circle'); 
                                        ?>"></i>
                                        <?php echo ucfirst($payment['status']); ?>
                                    </span>
                                </td>
                                <td><?php echo date('M j, Y', strtotime($payment['payment_date'])); ?></td>
                                <td>
                                    <div class="action-buttons">
                                        <a href="view_payment.php?id=<?php echo $payment['id']; ?>" class="btn btn-primary btn-sm">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                        <a href="edit_payment.php?id=<?php echo $payment['id']; ?>" class="btn btn-warning btn-sm">
                                            <i class="fas fa-edit"></i> Edit
                                        </a>
                                        <?php if($payment['status'] === 'pending'): ?>
                                            <a href="update_payment_status.php?id=<?php echo $payment['id']; ?>&status=completed" 
                                               class="btn btn-success btn-sm"
                                               onclick="return confirm('Mark this payment as completed?')">
                                                <i class="fas fa-check"></i> Approve
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>

            <!-- Export Section -->
            <div class="financial-summary">
                <h3 style="color: #2c3e50; margin-bottom: 15px; display: flex; align-items: center; gap: 10px;">
                    <i class="fas fa-download"></i>Export Options
                </h3>
                <div class="quick-actions">
                    <a href="export_payments.php?format=csv&<?php echo http_build_query($_GET); ?>" class="action-btn" style="background: #27ae60;">
                        <i class="fas fa-file-csv"></i>Export CSV
                    </a>
                    <a href="export_payments.php?format=excel&<?php echo http_build_query($_GET); ?>" class="action-btn" style="background: #219a52;">
                        <i class="fas fa-file-excel"></i>Export Excel
                    </a>
                    <a href="print_payments.php?<?php echo http_build_query($_GET); ?>" target="_blank" class="action-btn" style="background: #3498db;">
                        <i class="fas fa-print"></i>Print View
                    </a>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Toggle Email Form
        function toggleEmailForm() {
            const form = document.getElementById('emailForm');
            form.classList.toggle('active');
        }

        // Copy Summary to Clipboard
        function copySummaryToClipboard() {
            const summary = `💰 PAYMENTS SUMMARY\n` +
                          `Generated: ${new Date().toLocaleDateString()}\n` +
                          `Total Payments: <?php echo $stats['total_payments'] ?? 0; ?>\n` +
                          `Completed: <?php echo $stats['completed_count'] ?? 0; ?>\n` +
                          `Pending: <?php echo $stats['pending_count'] ?? 0; ?>\n` +
                          `Total Revenue: RM <?php echo number_format($stats['completed_amount'] ?? 0, 2); ?>`;
            
            navigator.clipboard.writeText(summary).then(() => {
                alert('📋 Summary copied to clipboard!');
            });
        }

        // Save Quick Report
        function saveQuickReport() {
            const reportData = {
                timestamp: new Date().toISOString(),
                summary: {
                    totalPayments: <?php echo $stats['total_payments'] ?? 0; ?>,
                    completed: <?php echo $stats['completed_count'] ?? 0; ?>,
                    pending: <?php echo $stats['pending_count'] ?? 0; ?>,
                    revenue: <?php echo $stats['completed_amount'] ?? 0; ?>
                },
                filters: {
                    search: "<?php echo $search; ?>",
                    status: "<?php echo $status_filter; ?>",
                    type: "<?php echo $type_filter; ?>",
                    month: "<?php echo $month_filter; ?>"
                }
            };
            
            // Create and download JSON file
            const dataStr = "data:text/json;charset=utf-8," + encodeURIComponent(JSON.stringify(reportData, null, 2));
            const downloadAnchor = document.createElement('a');
            downloadAnchor.setAttribute("href", dataStr);
            downloadAnchor.setAttribute("download", "quick_report_<?php echo date('Y-m-d'); ?>.json");
            document.body.appendChild(downloadAnchor);
            downloadAnchor.click();
            downloadAnchor.remove();
            
            alert('💾 Quick report saved!');
        }

        // Auto-apply filters when dropdowns change
        document.addEventListener('DOMContentLoaded', function() {
            const filters = ['status', 'type', 'month'];
            filters.forEach(filter => {
                const element = document.getElementById(filter);
                if (element) {
                    element.addEventListener('change', function() {
                        document.querySelector('.filter-form').submit();
                    });
                }
            });
        });

        // Quick print function
        function quickPrint() {
            window.print();
        }
    </script>
</body>
</html>