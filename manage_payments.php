<?php
session_start();
require_once 'db.php';

// Redirect if not admin
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

$message = "";

// Get payment statistics
try {
    // Total payments count
    $stmt = $pdo->prepare("SELECT COUNT(*) as total FROM payments");
    $stmt->execute();
    $total_payments = $stmt->fetch()['total'];
    
    // Completed payments count and amount
    $stmt = $pdo->prepare("SELECT COUNT(*) as count, COALESCE(SUM(amount), 0) as amount FROM payments WHERE status = 'completed'");
    $stmt->execute();
    $completed = $stmt->fetch();
    $completed_count = $completed['count'];
    $completed_amount = $completed['amount'];
    
    // Pending payments count
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM payments WHERE status = 'pending'");
    $stmt->execute();
    $pending_count = $stmt->fetch()['count'];
    
    // Cancelled payments count
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM payments WHERE status = 'cancelled'");
    $stmt->execute();
    $cancelled_count = $stmt->fetch()['count'];
    
    $stats = [
        'total_payments' => $total_payments,
        'completed_count' => $completed_count,
        'pending_count' => $pending_count,
        'cancelled_count' => $cancelled_count,
        'completed_amount' => $completed_amount
    ];
    
} catch (Exception $e) {
    error_log("Payment stats error: " . $e->getMessage());
    $stats = [
        'total_payments' => 0,
        'completed_count' => 0,
        'pending_count' => 0,
        'cancelled_count' => 0,
        'completed_amount' => 0
    ];
}

// Get all payments with user information
try {
    $stmt = $pdo->prepare("
        SELECT p.*, u.full_name, u.email 
        FROM payments p 
        JOIN users u ON p.user_id = u.id 
        ORDER BY p.created_at DESC
    ");
    $stmt->execute();
    $payments = $stmt->fetchAll();
} catch (Exception $e) {
    error_log("Payments fetch error: " . $e->getMessage());
    $payments = [];
}

// Handle status updates
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST['update_status'])) {
        $payment_id = intval($_POST['payment_id'] ?? 0);
        $new_status = trim($_POST['new_status'] ?? '');
        
        if ($payment_id > 0 && in_array($new_status, ['completed', 'pending', 'cancelled'])) {
            try {
                $stmt = $pdo->prepare("UPDATE payments SET status = ? WHERE id = ?");
                $stmt->execute([$new_status, $payment_id]);
                
                $message = "✅ Payment status updated successfully!";
                
                // Refresh payments data
                $stmt = $pdo->prepare("
                    SELECT p.*, u.full_name, u.email 
                    FROM payments p 
                    JOIN users u ON p.user_id = u.id 
                    ORDER BY p.created_at DESC
                ");
                $stmt->execute();
                $payments = $stmt->fetchAll();
                
            } catch (Exception $e) {
                $message = "❌ Error updating payment status: " . $e->getMessage();
            }
        } else {
            $message = "❌ Invalid payment data!";
        }
    }
    
    // Handle payment removal
    if (isset($_POST['remove_payment'])) {
        $payment_id = intval($_POST['payment_id'] ?? 0);
        
        if ($payment_id > 0) {
            try {
                $stmt = $pdo->prepare("DELETE FROM payments WHERE id = ?");
                $stmt->execute([$payment_id]);
                
                $message = "✅ Payment record deleted successfully!";
                
                // Refresh payments data
                $stmt = $pdo->prepare("
                    SELECT p.*, u.full_name, u.email 
                    FROM payments p 
                    JOIN users u ON p.user_id = u.id 
                    ORDER BY p.created_at DESC
                ");
                $stmt->execute();
                $payments = $stmt->fetchAll();
                
            } catch (Exception $e) {
                $message = "❌ Error deleting payment: " . $e->getMessage();
            }
        } else {
            $message = "❌ Invalid payment ID!";
        }
    }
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
        :root {
            --dark-bg: #f0fdf4;
            --dark-surface: #ffffff;
            --dark-card: #dcfce7;
            --dark-border: #bbf7d0;
            --text: #14532d;
            --text-light: #15803d;
            --text-muted: #16a34a;
            --primary: #15803d;
            --secondary: #22c55e;
            --accent: #dc2626;
            --success: #16a34a;
            --warning: #eab308;
            --danger: #dc2626;
            --info: #3b82f6;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            background-color: #f8f9fa;
            color: #333;
            line-height: 1.6;
        }

        /* Payment Style Navigation */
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

        /* Main Content */
        .container {
            max-width: 1400px;
            margin: 30px auto;
            padding: 0 20px;
        }

        .page-header {
            background: linear-gradient(135deg, var(--secondary), #c0392b);
            color: white;
            padding: 30px;
            border-radius: 15px;
            margin: 100px 0 30px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            position: relative;
            overflow: hidden;
        }

        .page-header::before {
            content: "";
            position: absolute;
            top: 0;
            right: 0;
            width: 150px;
            height: 150px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            transform: translate(30%, -30%);
        }

        .page-title {
            font-size: 2.2rem;
            margin-bottom: 8px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-subtitle {
            font-size: 1rem;
            opacity: 0.9;
        }

        /* Statistics Grid */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            text-align: center;
            border-left: 5px solid var(--secondary);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
        }

        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 15px;
            color: var(--secondary);
            opacity: 0.8;
        }

        .stat-number {
            font-size: 2.2rem;
            font-weight: 700;
            color: #2c3e50;
            margin-bottom: 5px;
        }

        .stat-label {
            color: #7f8c8d;
            font-size: 0.95rem;
            font-weight: 600;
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

        .status-cancelled {
            background: linear-gradient(135deg, #f8d7da, #f5c6cb);
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        /* Type Badges */
        .type-badge {
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .type-monthly {
            background: linear-gradient(135deg, #e3f2fd, #bbdefb);
            color: #1565c0;
            border: 1px solid #bbdefb;
        }

        .type-registration {
            background: linear-gradient(135deg, #ffebee, #ffcdd2);
            color: #c62828;
            border: 1px solid #ffcdd2;
        }

        .type-training {
            background: linear-gradient(135deg, #f3e5f5, #e1bee7);
            color: #7b1fa2;
            border: 1px solid #e1bee7;
        }

        .type-other {
            background: linear-gradient(135deg, #e8f5e8, #c8e6c9);
            color: #2e7d32;
            border: 1px solid #c8e6c9;
        }

        /* Action Buttons */
        .action-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .btn {
            padding: 8px 15px;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
            font-size: 0.85rem;
            text-decoration: none;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0, 0, 0, 0.15);
        }

        .btn-remove {
            background: var(--danger);
            color: white;
        }

        .btn-remove:hover {
            background: #c53030;
        }

        .btn-approve {
            background: var(--success);
            color: white;
        }

        .btn-approve:hover {
            background: #15803d;
        }

        .btn-cancel {
            background: var(--warning);
            color: white;
        }

        .btn-cancel:hover {
            background: #ca8a04;
        }

        .btn-add {
            background: var(--primary);
            color: white;
        }

        .btn-add:hover {
            background: #0f6b2f;
        }

        /* Payments Table */
        .payments-table {
            background: white;
            border-radius: 15px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
            margin-bottom: 40px;
        }

        .table-header {
            background: var(--primary);
            color: white;
            padding: 20px;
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
            padding: 15px;
            text-align: left;
            border-bottom: 1px solid #ecf0f1;
        }

        th {
            background: #f8f9fa;
            font-weight: 700;
            color: #2c3e50;
            font-size: 0.9rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        tr:hover {
            background: #f8f9fa;
        }

        /* Number Column */
        .number-col {
            text-align: center;
            font-weight: bold;
            color: var(--primary);
            width: 60px;
        }

        /* Amount Column */
        .amount-col {
            text-align: right;
            font-weight: 600;
        }

        .amount-value {
            background: linear-gradient(135deg, #e8f5e8, #c8e6c9);
            padding: 8px 12px;
            border-radius: 8px;
            font-weight: 700;
            color: #2e7d32;
            border: 1px solid #c8e6c9;
        }

        /* Remove Forms */
        .action-form {
            display: inline;
        }

        .user-info {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
            color: #2c3e50;
        }

        /* Message Styles */
        .message {
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            text-align: center;
            font-weight: 600;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .message.success {
            background-color: rgba(39, 174, 96, 0.1);
            color: var(--success);
            border-left: 4px solid var(--success);
        }

        .message.error {
            background-color: rgba(231, 76, 60, 0.1);
            color: var(--danger);
            border-left: 4px solid var(--danger);
        }

        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: #7f8c8d;
        }

        .empty-state-icon {
            font-size: 4rem;
            margin-bottom: 20px;
            opacity: 0.5;
            color: var(--secondary);
        }

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            color: #2c3e50;
        }

        .empty-state p {
            margin-bottom: 25px;
            max-width: 400px;
            margin-left: auto;
            margin-right: auto;
        }

        /* Responsive adjustments */
        @media (max-width: 768px) {
            .action-buttons {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }
            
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
                box-shadow: 0 10px 30px rgba(0, 0, 0, 0.1);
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
        }

        /* Animation for cards */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .stat-card, .payments-table {
            animation: fadeIn 0.5s ease-out;
        }
    </style>
</head>
<body>
    <!-- Payment Style Navigation -->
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
                <a href="manage_payments.php" class="nav-link active">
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
            <div class="page-title"><i class="fas fa-credit-card"></i> Payment Management</div>
            <div class="page-subtitle">Manage and monitor all payment transactions in the system</div>
        </div>

        <?php if(!empty($message)): ?>
            <div class="message <?php echo strpos($message, '❌') !== false ? 'error' : 'success'; ?>">
                <i class="fas fa-<?php echo strpos($message, '❌') !== false ? 'exclamation-circle' : 'check-circle'; ?>"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-receipt"></i></div>
                <div class="stat-number"><?php echo $stats['total_payments'] ?? 0; ?></div>
                <div class="stat-label">Total Payments</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
                <div class="stat-number"><?php echo $stats['completed_count'] ?? 0; ?></div>
                <div class="stat-label">Completed</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-clock"></i></div>
                <div class="stat-number"><?php echo $stats['pending_count'] ?? 0; ?></div>
                <div class="stat-label">Pending</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-times-circle"></i></div>
                <div class="stat-number"><?php echo $stats['cancelled_count'] ?? 0; ?></div>
                <div class="stat-label">Cancelled</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-money-bill-wave"></i></div>
                <div class="stat-number">RM <?php echo number_format($stats['completed_amount'] ?? 0, 2); ?></div>
                <div class="stat-label">Total Revenue</div>
            </div>
        </div>

        <!-- Payments Table -->
        <div class="payments-table">
            <div class="table-header">
                <div class="table-title"><i class="fas fa-list"></i> Payment Transactions</div>
                <a href="add_payment.php" class="btn btn-add"><i class="fas fa-plus"></i> Add Payment</a>
            </div>

            <?php if (empty($payments)): ?>
                <div class="empty-state">
                    <div class="empty-state-icon">💳</div>
                    <h3>No payments found</h3>
                    <p>Try adjusting your search filters or add new payments.</p>
                    <a href="add_payment.php" class="btn btn-add"><i class="fas fa-plus"></i> Add First Payment</a>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th class="number-col">No</th>
                            <th>Name</th>
                            <th>Month</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $counter = 1;
                        foreach ($payments as $payment): 
                        ?>
                        <tr>
                            <td class="number-col"><?php echo $counter++; ?></td>
                            <td>
                                <div class="user-info">
                                    <span class="user-name"><?php echo htmlspecialchars($payment['full_name']); ?></span>
                                    <span style="font-size: 0.8rem; color: #7f8c8d;"><?php echo htmlspecialchars($payment['email']); ?></span>
                                </div>
                            </td>
                            <td>
                                <?php 
                                // Check if payment_date exists and is valid
                                if (!empty($payment['payment_date']) && $payment['payment_date'] != '0000-00-00') {
                                    echo date('F Y', strtotime($payment['payment_date']));
                                } else {
                                    echo 'Date not set';
                                }
                                ?>
                            </td>
                            <td>
                                <span class="type-badge type-<?php echo $payment['payment_type']; ?>">
                                    <i class="fas fa-<?php 
                                        echo $payment['payment_type'] === 'monthly' ? 'calendar-check' : 
                                             ($payment['payment_type'] === 'registration' ? 'user-plus' : 
                                             ($payment['payment_type'] === 'training' ? 'dumbbell' : 'receipt')); 
                                    ?>"></i>
                                    <?php echo ucfirst($payment['payment_type']); ?>
                                </span>
                            </td>
                            <td class="amount-col">
                                <span class="amount-value">
                                    RM <?php echo number_format($payment['amount'], 2); ?>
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
                            <td>
                                <div class="action-buttons">
                                    <?php if($payment['status'] === 'pending'): ?>
                                        <form method="POST" class="action-form" onsubmit="return confirm('Are you sure you want to approve this payment?')">
                                            <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                                            <input type="hidden" name="new_status" value="completed">
                                            <button type="submit" name="update_status" class="btn btn-approve">
                                                <i class="fas fa-check"></i> Approve
                                            </button>
                                        </form>
                                        
                                        <form method="POST" class="action-form" onsubmit="return confirm('Are you sure you want to cancel this payment?')">
                                            <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                                            <input type="hidden" name="new_status" value="cancelled">
                                            <button type="submit" name="update_status" class="btn btn-cancel">
                                                <i class="fas fa-times"></i> Cancel
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                    
                                    <form method="POST" class="action-form" onsubmit="return confirm('⚠️ WARNING: This will permanently delete this payment record. Continue?')">
                                        <input type="hidden" name="payment_id" value="<?php echo $payment['id']; ?>">
                                        <button type="submit" name="remove_payment" class="btn btn-remove">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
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
    </script>
</body>
</html>