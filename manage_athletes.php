<?php
// Include database connection
require_once 'db.php';

// Initialize variables
$search = $_GET['search'] ?? '';
$status_filter = $_GET['status'] ?? '';
$message = '';
$athletes = [];
$stats = [];
$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 10; // Number of records per page
$offset = ($page - 1) * $limit;

try {
    // Get database connection
    $pdo = getDBConnection();
    
    // Build main query for athletes with user_plans join - FIXED
    $sql = "SELECT 
                u.*,
                up.plan_type,
                up.monthly_fee,
                up.registration_fee,
                up.start_date,
                up.end_date,
                up.status as plan_status
            FROM users u 
            LEFT JOIN user_plans up ON u.id = up.user_id 
            WHERE u.role = 'athlete'";
    
    $count_sql = "SELECT COUNT(*) as total 
                  FROM users u 
                  WHERE u.role = 'athlete'";
    
    $params = [];
    $count_params = [];
    
    // Apply filters
    if (!empty($search)) {
        $search_condition = " AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.ic_number LIKE ?)";
        $sql .= $search_condition;
        $count_sql .= $search_condition;
        $search_term = "%$search%";
        $params = array_merge($params, [$search_term, $search_term, $search_term, $search_term]);
        $count_params = array_merge($count_params, [$search_term, $search_term, $search_term, $search_term]);
    }
    
    if (!empty($status_filter)) {
        $sql .= " AND u.status = ?";
        $count_sql .= " AND u.status = ?";
        $params[] = $status_filter;
        $count_params[] = $status_filter;
    }
    
    // Add ordering and pagination
    $sql .= " ORDER BY u.full_name ASC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    
    // Prepare and execute main query
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $athletes = $stmt->fetchAll();
    
    // Get total count for pagination
    $count_stmt = $pdo->prepare($count_sql);
    $count_stmt->execute($count_params);
    $total_result = $count_stmt->fetch();
    $total_athletes = $total_result['total'];
    $total_pages = ceil($total_athletes / $limit);
    
    // Get statistics
    $stats = getAthleteStatistics($pdo, $search, $status_filter);
    
    // Handle Excel Export
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['export_excel'])) {
        exportAthletesToExcel($pdo, $search, $status_filter);
        exit;
    }
    
    // Handle Status Toggle
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_status'])) {
        $athlete_id = $_POST['athlete_id'] ?? '';
        $new_status = $_POST['new_status'] ?? '';
        
        if ($athlete_id && $new_status) {
            $message = toggleAthleteStatus($pdo, $athlete_id, $new_status);
            // Refresh the page to show updated status
            header("Location: manage_athletes.php?" . http_build_query($_GET));
            exit;
        }
    }
    
} catch (PDOException $e) {
    $message = "❌ Database error: " . $e->getMessage();
    error_log("Athlete Management Error: " . $e->getMessage());
}

/**
 * Get athlete statistics
 */
function getAthleteStatistics($pdo, $search = '', $status_filter = '') {
    $stats = [];
    
    try {
        // Base condition
        $condition = "WHERE u.role = 'athlete'";
        $params = [];
        
        // Apply filters if any
        if (!empty($search)) {
            $condition .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.ic_number LIKE ?)";
            $search_term = "%$search%";
            $params = [$search_term, $search_term, $search_term, $search_term];
        }
        
        if (!empty($status_filter)) {
            $condition .= " AND u.status = ?";
            $params[] = $status_filter;
        }
        
        // Total athletes
        $sql = "SELECT COUNT(*) as total FROM users u $condition";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $stats['total_athletes'] = $stmt->fetch()['total'];
        
        // Active athletes
        $sql = "SELECT COUNT(*) as count FROM users u $condition AND u.status = 'active'";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $stats['active_count'] = $stmt->fetch()['count'];
        
        // Male athletes
        $sql = "SELECT COUNT(*) as count FROM users u $condition AND u.gender = 'male'";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $stats['male_count'] = $stmt->fetch()['count'];
        
        // Female athletes
        $sql = "SELECT COUNT(*) as count FROM users u $condition AND u.gender = 'female'";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $stats['female_count'] = $stmt->fetch()['count'];
        
    } catch (PDOException $e) {
        error_log("Statistics Error: " . $e->getMessage());
        // Return default values
        return [
            'total_athletes' => 0,
            'active_count' => 0,
            'male_count' => 0,
            'female_count' => 0,
        ];
    }
    
    return $stats;
}

/**
 * Export athletes to Excel - FIXED
 */
function exportAthletesToExcel($pdo, $search = '', $status_filter = '') {
    try {
        // Build query with user_plans data - FIXED
        $sql = "SELECT 
                    u.full_name,
                    u.ic_number,
                    u.gender,
                    u.date_of_birth,
                    TIMESTAMPDIFF(YEAR, u.date_of_birth, CURDATE()) as age,
                    u.email,
                    u.phone,
                    u.address,
                    u.status,
                    u.created_at as registration_date,
                    up.plan_type,
                    up.monthly_fee,
                    up.registration_fee,
                    up.start_date,
                    up.end_date,
                    u.tshirt_size,
                    u.emergency_contact,
                    u.emergency_phone,
                    u.weight_category
                FROM users u 
                LEFT JOIN user_plans up ON u.id = up.user_id 
                WHERE u.role = 'athlete'";
        
        $params = [];
        
        if (!empty($search)) {
            $sql .= " AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.ic_number LIKE ?)";
            $search_term = "%$search%";
            $params = [$search_term, $search_term, $search_term, $search_term];
        }
        
        if (!empty($status_filter)) {
            $sql .= " AND u.status = ?";
            $params[] = $status_filter;
        }
        
        $sql .= " ORDER BY u.full_name ASC";
        
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $athletes = $stmt->fetchAll();
        
        // Set headers for Excel download
        header('Content-Type: application/vnd.ms-excel');
        header('Content-Disposition: attachment;filename="athletes_export_' . date('Y-m-d_H-i-s') . '.xls"');
        header('Cache-Control: max-age=0');
        
        // Excel content with all registration details - FIXED
        echo "No\tFull Name\tIC Number\tGender\tDate of Birth\tAge\tEmail\tPhone\tAddress\tStatus\tRegistration Date\t";
        echo "Plan Type\tMonthly Fee\tRegistration Fee\tStart Date\tEnd Date\tT-Shirt Size\tEmergency Contact\tEmergency Phone\tWeight Category\n";
        
        $counter = 1;
        foreach ($athletes as $athlete) {
            echo $counter . "\t";
            echo ($athlete['full_name'] ?? 'N/A') . "\t";
            echo ($athlete['ic_number'] ?? 'N/A') . "\t";
            echo ($athlete['gender'] ?? 'N/A') . "\t";
            echo ($athlete['date_of_birth'] ?? 'N/A') . "\t";
            echo ($athlete['age'] ?? 'N/A') . "\t";
            echo ($athlete['email'] ?? 'N/A') . "\t";
            echo ($athlete['phone'] ?? 'N/A') . "\t";
            echo ($athlete['address'] ?? 'N/A') . "\t";
            echo ($athlete['status'] ?? 'N/A') . "\t";
            echo ($athlete['registration_date'] ?? 'N/A') . "\t";
            echo ($athlete['plan_type'] ?? 'N/A') . "\t";
            echo ($athlete['monthly_fee'] ?? '0.00') . "\t";
            echo ($athlete['registration_fee'] ?? '0.00') . "\t";
            echo ($athlete['start_date'] ?? 'N/A') . "\t";
            echo ($athlete['end_date'] ?? 'N/A') . "\t";
            echo ($athlete['tshirt_size'] ?? 'N/A') . "\t";
            echo ($athlete['emergency_contact'] ?? 'N/A') . "\t";
            echo ($athlete['emergency_phone'] ?? 'N/A') . "\t";
            echo ($athlete['weight_category'] ?? 'N/A') . "\n";
            $counter++;
        }
        
        exit;
        
    } catch (PDOException $e) {
        error_log("Excel Export Error: " . $e->getMessage());
        return "❌ Error exporting to Excel: " . $e->getMessage();
    }
}

/**
 * Toggle athlete status
 */
function toggleAthleteStatus($pdo, $athlete_id, $new_status) {
    try {
        $sql = "UPDATE users SET status = ?, updated_at = NOW() WHERE id = ? AND role = 'athlete'";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$new_status, $athlete_id]);
        
        if ($stmt->rowCount() > 0) {
            return "✅ Athlete status updated successfully!";
        } else {
            return "❌ Failed to update athlete status.";
        }
        
    } catch (PDOException $e) {
        error_log("Status Toggle Error: " . $e->getMessage());
        return "❌ Error updating status: " . $e->getMessage();
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Athletes - PSSPGM GETAS</title>
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700&family=Open+Sans:wght@400;600&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Add these new styles for plan badges */
        .plan-badge {
            padding: 3px 8px;
            border-radius: 10px;
            font-size: 0.7rem;
            font-weight: 600;
            margin: 1px;
            display: inline-block;
        }
        
        .plan-basic {
            background: #e3f2fd;
            color: #1565c0;
            border: 1px solid #bbdefb;
        }
        
        .plan-olahraga {
            background: #e8f5e8;
            color: #2e7d32;
            border: 1px solid #c8e6c9;
        }
        
        .plan-seni {
            background: #f3e5f5;
            color: #7b1fa2;
            border: 1px solid #e1bee7;
        }
        
        .plan-complete {
            background: #fff3e0;
            color: #ef6c00;
            border: 1px solid #ffe0b2;
        }
        
:root {
    --primary: #4A90E2;
    --primary-dark: #357ABD;
    --secondary: #2C6AA0;
    --light: #F5F9FF;
    --border: #C5E1FF;
    --text: #2C3E50;
    --text-light: #6C7A89;
    --white: white;
    --shadow: 0 4px 6px -1px rgba(74, 144, 226, 0.1);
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
            background: #FFFFFF
            color: black;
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
            color: white;
            padding: 40px;
            border-radius: 12px;
            margin: 100px 0 30px;
            text-align: center;
            box-shadow: var(--shadow);
        }
        
        .page-title {
            font-size: 3rem;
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
            grid-template-columns: 2fr 1fr auto;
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
            color: white;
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
        
        .btn-excel {
            background: #1d6f42;
            color: white;
        }
        
        .btn-excel:hover {
            background: #165832;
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

        /* Athletes Table */
        .athletes-table {
            background: var(--white);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: var(--shadow);
            margin-bottom: 30px;
            border: 1px solid var(--border);
        }
        
        .table-header {
            background: var(--primary);
            color: var(--white);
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

        /* Number Column */
        .number-col {
            text-align: center;
            font-weight: bold;
            color: var(--primary);
            width: 60px;
        }

        /* Badges */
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
        
        .gender-badge {
            padding: 4px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
        }
        
        .gender-male {
            background: #e3f2fd;
            color: #1565c0;
            border: 1px solid #bbdefb;
        }
        
        .gender-female {
            background: #fce4ec;
            color: #c2185b;
            border: 1px solid #f8bbd0;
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
        
        /* Pagination */
        .pagination {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin-top: 20px;
            padding: 20px;
        }
        
        .pagination a, .pagination span {
            padding: 8px 12px;
            border-radius: 6px;
            text-decoration: none;
            border: 1px solid var(--border);
            color: var(--text);
            transition: all 0.3s ease;
            background: var(--white);
        }
        
        .pagination a:hover {
            background: var(--primary);
            color: var(--white);
            border-color: var(--primary);
        }
        
        .pagination .current {
            background: var(--primary);
            color: var(--white);
            border-color: var(--primary);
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
                <a href="manage_athletes.php" class="nav-link active">
                    <i class="fas fa-running"></i> Athletes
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
            <div class="page-title"><i class="fas fa-running"></i> Athlete Management</div>
            <div class="page-subtitle">Manage all athletes and their registration details</div>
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
                <div class="stat-number"><?php echo $stats['total_athletes'] ?? 0; ?></div>
                <div class="stat-label">Total Athletes</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-user-check"></i></div>
                <div class="stat-number"><?php echo $stats['active_count'] ?? 0; ?></div>
                <div class="stat-label">Active Athletes</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-male"></i></div>
                <div class="stat-number"><?php echo $stats['male_count'] ?? 0; ?></div>
                <div class="stat-label">Male Athletes</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-female"></i></div>
                <div class="stat-number"><?php echo $stats['female_count'] ?? 0; ?></div>
                <div class="stat-label">Female Athletes</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-money-bill-wave"></i></div>
                <div class="stat-number"><?php echo $stats['total_athletes'] ?? 0; ?></div>
                <div class="stat-label">Registered Athletes</div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="GET" class="filter-form">
                <div class="form-group">
                    <label for="search"><i class="fas fa-search"></i> Search Athletes</label>
                    <input type="text" id="search" name="search" value="<?php echo htmlspecialchars($search); ?>" 
                           placeholder="Search by name, email, phone, or IC number...">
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
                    <a href="manage_athletes.php" class="btn btn-outline" style="margin-left: 10px;"><i class="fas fa-undo"></i> Clear</a>
                </div>
            </form>
        </div>

        <!-- Athletes Table -->
        <div class="athletes-table">
            <div class="table-header">
                <div class="table-title">Athlete List (<?php echo $total_athletes; ?> total)</div>
                <div class="table-actions">
                    <form method="POST" style="display: inline;">
                        <button type="submit" name="export_excel" class="btn btn-excel">
                            <i class="fas fa-file-excel"></i> Export to Excel
                        </button>
                    </form>
                    <a href="register.php" class="btn btn-success"><i class="fas fa-plus"></i> Register New Athlete</a>
                </div>
            </div>

            <?php if (empty($athletes)): ?>
                <div class="empty-state">
                    <div class="empty-state-icon"><i class="fas fa-users-slash"></i></div>
                    <h3>No athletes found</h3>
                    <p>Try adjusting your search filters or register new athletes.</p>
                    <a href="register.php" class="btn btn-success"><i class="fas fa-user-plus"></i> Register First Athlete</a>
                </div>
            <?php else: ?>
                <table>
                    <thead>
                        <tr>
                            <th class="number-col">No</th>
                            <th>Athlete Details</th>
                            <th>Contact & Emergency</th>
                            <th>Registration Details</th>
                            <th>Status & Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $counter = ($page - 1) * $limit + 1;
                        foreach ($athletes as $athlete): 
                        ?>
                        <tr>
                            <td class="number-col"><?php echo $counter++; ?></td>
                            <td>
                                <strong><?php echo htmlspecialchars($athlete['full_name']); ?></strong>
                                <?php if($athlete['ic_number']): ?>
                                    <br><small><i class="fas fa-id-card"></i> IC: <?php echo htmlspecialchars($athlete['ic_number']); ?></small>
                                <?php endif; ?>
                                <?php if($athlete['gender']): ?>
                                    <br><small><span class="gender-badge gender-<?php echo $athlete['gender']; ?>">
                                        <i class="fas fa-<?php echo $athlete['gender'] === 'male' ? 'male' : 'female'; ?>"></i>
                                        <?php echo ucfirst($athlete['gender']); ?>
                                    </span></small>
                                <?php endif; ?>
                                <?php if($athlete['date_of_birth']): ?>
                                    <br><small><i class="fas fa-birthday-cake"></i> <?php echo date('M j, Y', strtotime($athlete['date_of_birth'])); ?> (<?php echo date_diff(date_create($athlete['date_of_birth']), date_create('today'))->y; ?> yrs)</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <i class="fas fa-envelope"></i> <?php echo htmlspecialchars($athlete['email']); ?>
                                <?php if($athlete['phone']): ?>
                                    <br><i class="fas fa-phone"></i> <?php echo htmlspecialchars($athlete['phone']); ?>
                                <?php endif; ?>
                                <?php if($athlete['emergency_contact']): ?>
                                    <br><i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($athlete['emergency_contact']); ?>
                                    <?php if($athlete['emergency_phone']): ?>
                                        (<?php echo htmlspecialchars($athlete['emergency_phone']); ?>)
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <!-- Plan Types - FIXED -->
                                <div style="margin-bottom: 8px;">
                                    <?php if($athlete['plan_type']): ?>
                                        <?php 
                                        $planType = $athlete['plan_type'];
                                        $planClass = '';
                                        $planLabel = '';
                                        
                                        if ($planType === 'basic') {
                                            $planClass = 'plan-basic';
                                            $planLabel = 'Basic';
                                        } elseif ($planType === 'olahraga_seni') {
                                            $planClass = 'plan-olahraga';
                                            $planLabel = 'Sports & Arts';
                                        } elseif ($planType === 'basic_olahraga_seni') {
                                            $planClass = 'plan-complete';
                                            $planLabel = 'Complete';
                                        }
                                        ?>
                                        <span class="plan-badge <?php echo $planClass; ?>"><?php echo $planLabel; ?></span>
                                    <?php endif; ?>
                                </div>
                                
                                <!-- Fees -->
                                <?php if($athlete['monthly_fee']): ?>
                                    <i class="fas fa-money-bill-wave"></i> RM <?php echo number_format($athlete['monthly_fee'], 2); ?>/month
                                <?php endif; ?>
                                <?php if($athlete['registration_fee']): ?>
                                    <br><i class="fas fa-receipt"></i> Reg: RM <?php echo number_format($athlete['registration_fee'], 2); ?>
                                <?php endif; ?>
                                
                                <!-- Additional Details -->
                                <?php if($athlete['tshirt_size']): ?>
                                    <br><i class="fas fa-tshirt"></i> Size: <?php echo htmlspecialchars($athlete['tshirt_size']); ?>
                                <?php endif; ?>
                                <?php if($athlete['weight_category']): ?>
                                    <br><i class="fas fa-weight"></i> Category: <?php echo htmlspecialchars($athlete['weight_category']); ?>
                                <?php endif; ?>
                                
                                <br><small><i class="fas fa-calendar-plus"></i> Registered: <?php echo date('M j, Y', strtotime($athlete['created_at'])); ?></small>
                            </td>
                            <td>
                                <span class="status-badge status-<?php echo $athlete['status']; ?>">
                                    <i class="fas fa-<?php echo $athlete['status'] === 'active' ? 'check' : 'times'; ?>-circle"></i>
                                    <?php echo ucfirst($athlete['status']); ?>
                                </span>
                                <form method="POST" style="margin-top: 5px;">
                                    <input type="hidden" name="athlete_id" value="<?php echo $athlete['id']; ?>">
                                    <input type="hidden" name="new_status" value="<?php echo $athlete['status'] === 'active' ? 'inactive' : 'active'; ?>">
                                    <button type="submit" name="toggle_status" class="btn btn-sm" style="font-size: 10px; padding: 4px 8px; background: <?php echo $athlete['status'] === 'active' ? 'var(--danger)' : 'var(--success)'; ?>; color: white;">
                                        <i class="fas fa-<?php echo $athlete['status'] === 'active' ? 'ban' : 'check'; ?>"></i>
                                        <?php echo $athlete['status'] === 'active' ? 'Deactivate' : 'Activate'; ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php if ($page > 1): ?>
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page - 1])); ?>"><i class="fas fa-chevron-left"></i> Previous</a>
                    <?php endif; ?>
                    
                    <?php for ($i = 1; $i <= $total_pages; $i++): ?>
                        <?php if ($i == $page): ?>
                            <span class="current"><?php echo $i; ?></span>
                        <?php else: ?>
                            <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $i])); ?>"><?php echo $i; ?></a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if ($page < $total_pages): ?>
                        <a href="?<?php echo http_build_query(array_merge($_GET, ['page' => $page + 1])); ?>">Next <i class="fas fa-chevron-right"></i></a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <p>&copy; <?php echo date('Y'); ?> PSSPGM GETAS Management System. All rights reserved.</p>
        </div>
    </footer>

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
            const statusSelect = document.getElementById('status');
            
            function applyFilters() {
                document.querySelector('.filter-form').submit();
            }
            
            statusSelect.addEventListener('change', applyFilters);
        });
    </script>
</body>
</html>