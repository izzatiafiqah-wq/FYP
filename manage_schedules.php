<?php
session_start();
require_once 'db.php';

// Check if user is admin
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: login.php");
    exit;
}

$user = $_SESSION['user'];
$message = "";

try {
    // Get database connection
    $pdo = getDBConnection();
    
    // Handle form submissions
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (isset($_POST['add_schedule'])) {
            $title = trim($_POST['title']);
            $schedule_type = $_POST['schedule_type'];
            $schedule_date = $_POST['schedule_date'];
            $end_date = $_POST['end_date'] ?: null;
            $location = trim($_POST['location']);
            $max_participants = $_POST['max_participants'] ?: null;
            $competition_fee = $schedule_type === 'competition' ? ($_POST['competition_fee'] ?: 0) : 0;
            $description = trim($_POST['description']);
            $status = $_POST['status'] ?? 'active';

            if (empty($title) || empty($schedule_date)) {
                $message = "❌ Please fill in all required fields";
            } else {
                $stmt = $pdo->prepare("INSERT INTO schedules (title, schedule_type, schedule_date, end_date, location, max_participants, competition_fee, description, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$title, $schedule_type, $schedule_date, $end_date, $location, $max_participants, $competition_fee, $description, $status]);
                $message = "✅ Schedule added successfully!";
                
                if ($schedule_type === 'competition') {
                    $message .= " This competition will appear on the Tournaments page.";
                } else {
                    $message .= " This schedule will appear on the Training Schedules page.";
                }
            }
        }

        if (isset($_POST['delete_schedule'])) {
            $schedule_id = $_POST['id'];
            $stmt = $pdo->prepare("DELETE FROM schedules WHERE id = ?");
            $stmt->execute([$schedule_id]);
            $message = "✅ Schedule deleted successfully!";
        }

        if (isset($_POST['update_schedule'])) {
            $schedule_id = $_POST['id'];
            $title = trim($_POST['title']);
            $schedule_type = $_POST['schedule_type'];
            $schedule_date = $_POST['schedule_date'];
            $end_date = $_POST['end_date'] ?: null;
            $location = trim($_POST['location']);
            $max_participants = $_POST['max_participants'] ?: null;
            $competition_fee = $schedule_type === 'competition' ? ($_POST['competition_fee'] ?: 0) : 0;
            $description = trim($_POST['description']);
            $status = $_POST['status'] ?? 'active';

            $stmt = $pdo->prepare("UPDATE schedules SET title = ?, schedule_type = ?, schedule_date = ?, end_date = ?, location = ?, max_participants = ?, competition_fee = ?, description = ?, status = ?, updated_at = NOW() WHERE id = ?");
            $stmt->execute([$title, $schedule_type, $schedule_date, $end_date, $location, $max_participants, $competition_fee, $description, $status, $schedule_id]);
            $message = "✅ Schedule updated successfully!";
        }

        // Handle registration status updates
        if (isset($_POST['update_registration_status'])) {
            $registration_id = $_POST['registration_id'];
            $status = $_POST['status'];
            
            $stmt = $pdo->prepare("UPDATE competition_registrations SET status = ? WHERE id = ?");
            $stmt->execute([$status, $registration_id]);
            $message = "✅ Registration status updated successfully!";
        }
    }

    // Get filter parameters
    $search = $_GET['search'] ?? '';
    $status = $_GET['status'] ?? '';
    $date_from = $_GET['date_from'] ?? '';
    $date_to = $_GET['date_to'] ?? '';
    $type = $_GET['type'] ?? '';

    // Build query with filters
    $query = "SELECT * FROM schedules WHERE 1=1";
    $params = [];

    if (!empty($search)) {
        $query .= " AND (title LIKE ? OR location LIKE ? OR description LIKE ?)";
        $searchTerm = "%$search%";
        $params = array_merge($params, [$searchTerm, $searchTerm, $searchTerm]);
    }

    if (!empty($type)) {
        $query .= " AND schedule_type = ?";
        $params[] = $type;
    }

    if (!empty($date_from)) {
        $query .= " AND DATE(schedule_date) >= ?";
        $params[] = $date_from;
    }

    if (!empty($date_to)) {
        $query .= " AND DATE(schedule_date) <= ?";
        $params[] = $date_to;
    }

    // Add status filter
    $current_time = date('Y-m-d H:i:s');
    if ($status === 'upcoming') {
        $query .= " AND schedule_date > ?";
        $params[] = $current_time;
    } elseif ($status === 'ongoing') {
        $query .= " AND schedule_date <= ? AND (end_date IS NULL OR end_date >= ?)";
        $params = array_merge($params, [$current_time, $current_time]);
    } elseif ($status === 'past') {
        $query .= " AND (end_date < ? OR (end_date IS NULL AND schedule_date < ?))";
        $params = array_merge($params, [$current_time, $current_time]);
    }

    $query .= " ORDER BY schedule_date ASC";
    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $schedules = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get competition registrations for each competition
    $competitionRegistrations = [];
    foreach ($schedules as $schedule) {
        if ($schedule['schedule_type'] === 'competition') {
            $regStmt = $pdo->prepare("
                SELECT 
                    cr.*,
                    u.full_name,
                    u.ic_number,
                    u.phone,
                    u.email,
                    (SELECT COUNT(*) FROM payments p WHERE p.user_id = u.id AND p.competition_id = cr.competition_id AND p.status = 'completed') as payment_completed
                FROM competition_registrations cr
                JOIN users u ON cr.athlete_id = u.id
                WHERE cr.competition_id = ?
                ORDER BY cr.registration_date DESC
            ");
            $regStmt->execute([$schedule['id']]);
            $competitionRegistrations[$schedule['id']] = $regStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }

    // Get statistics
    try {
        $stats_stmt = $pdo->query("
            SELECT 
                COUNT(*) as total,
                SUM(schedule_type = 'training') as training_count,
                SUM(schedule_type = 'competition') as competition_count,
                SUM(schedule_type = 'event') as event_count,
                SUM(schedule_type = 'other') as other_count,
                SUM(schedule_date > NOW()) as upcoming_count
            FROM schedules
        ");
        $stats = $stats_stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$stats) {
            $stats = [
                'total' => 0, 
                'training_count' => 0, 
                'competition_count' => 0, 
                'event_count' => 0,
                'other_count' => 0,
                'upcoming_count' => 0
            ];
        } else {
            $stats['total'] = $stats['total'] ?? 0;
            $stats['training_count'] = $stats['training_count'] ?? 0;
            $stats['competition_count'] = $stats['competition_count'] ?? 0;
            $stats['event_count'] = $stats['event_count'] ?? 0;
            $stats['other_count'] = $stats['other_count'] ?? 0;
            $stats['upcoming_count'] = $stats['upcoming_count'] ?? 0;
        }
    } catch (PDOException $e) {
        error_log("Statistics query error: " . $e->getMessage());
        $stats = [
            'total' => 0, 
            'training_count' => 0, 
            'competition_count' => 0, 
            'event_count' => 0,
            'other_count' => 0,
            'upcoming_count' => 0
        ];
    }

} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    $message = "❌ Database error occurred";
    $schedules = [];
    $stats = [
        'total' => 0, 
        'training_count' => 0, 
        'competition_count' => 0, 
        'event_count' => 0,
        'other_count' => 0,
        'upcoming_count' => 0
    ];
}

// Get schedule for editing if provided
$edit_schedule = null;
if (isset($_GET['edit'])) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM schedules WHERE id = ?");
        $stmt->execute([$_GET['edit']]);
        $edit_schedule = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Edit schedule error: " . $e->getMessage());
        $message = "❌ Error loading schedule for editing";
    }
}

// Get registration details if provided
$view_registrations = null;
if (isset($_GET['view_registrations'])) {
    $view_registrations = $_GET['view_registrations'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Management - PSSPGM GETAS</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --primary: #E74C3C;
            --primary-dark: #C0392B;
            --secondary: #2C3E50;
            --light: #F8F9FA;
            --border: #DEE2E6;
            --text: #2C3E50;
            --text-light: #6C757D;
            --white: #FFFFFF;
            --shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            --success: #28A745;
            --success-dark: #218838;
            --danger: #DC3545;
            --danger-dark: #C82333;
            --warning: #FFC107;
            --info: #17A2B8;
            
            --training-primary: #28A745;
            --training-light: #E8F5E8;
            --training-border: #C8E6C9;
            
            --competition-primary: #E74C3C;
            --competition-light: #FDEDEC;
            --competition-border: #F5B7B1;
            
            --event-primary: #17A2B8;
            --event-light: #E3F2FD;
            --event-border: #B3E5FC;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
        }

        body {
            background: var(--light);
            color: var(--text);
            line-height: 1.6;
            min-height: 100vh;
        }

        /* Navigation */
        .nav {
            background: var(--secondary);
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
            color: var(--primary);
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
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.3);
        }

        .nav-link.logout {
            background: #6C757D;
            color: white;
        }

        .nav-link.logout:hover {
            background: #5A6268;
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

        /* Main Container */
        .container {
            max-width: 1400px;
            margin: 100px auto 40px;
            padding: 0 25px;
        }

        /* Page Header */
        .page-header {
            background: linear-gradient(135deg, var(--primary) 0%, var(--secondary) 100%);
            color: var(--white);
            padding: 40px;
            border-radius: 12px;
            margin-bottom: 30px;
            text-align: center;
            box-shadow: var(--shadow);
        }
        
        .page-title {
            font-size: 2rem;
            margin-bottom: 10px;
            font-weight: 700;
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
            border: 2px solid var(--border);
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
            box-shadow: 0 15px 30px rgba(0, 0, 0, 0.15);
            border-color: var(--primary);
        }
        
        .stat-icon {
            font-size: 2.5rem;
            margin-bottom: 16px;
            color: var(--primary);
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
            font-weight: 600;
        }

        /* Filter Section */
        .filter-section {
            background: var(--white);
            padding: 25px;
            border-radius: 12px;
            box-shadow: var(--shadow);
            margin-bottom: 25px;
            border: 2px solid var(--border);
        }
        
        .filter-form {
            display: grid;
            grid-template-columns: 2fr 1fr 1fr 1fr auto;
            gap: 15px;
            align-items: end;
        }
        
        @media (max-width: 1200px) {
            .filter-form {
                grid-template-columns: 1fr 1fr 1fr;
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
            color: var(--text);
            font-size: 0.9rem;
        }
        
        .form-group input, .form-group select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s ease;
            font-family: 'Inter', sans-serif;
            background: var(--white);
            color: var(--text);
        }
        
        .form-group input:focus, .form-group select:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(231, 76, 60, 0.1);
        }

        /* Buttons */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 20px;
            color: var(--text);
            text-decoration: none;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
            font-size: 14px;
            text-align: center;
        }
        
        .btn-primary {
            background: var(--primary);
            color: white;
            border: 2px solid var(--primary);
        }
        
        .btn-primary:hover {
            background: var(--primary-dark);
            border-color: var(--primary-dark);
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(231, 76, 60, 0.3);
        }
        
        .btn-success {
            background: var(--success);
            color: white;
            border: 2px solid var(--success);
        }
        
        .btn-success:hover {
            background: var(--success-dark);
            border-color: var(--success-dark);
            transform: translateY(-2px);
        }
        
        .btn-danger {
            background: var(--danger);
            color: white;
            border: 2px solid var(--danger);
        }
        
        .btn-danger:hover {
            background: var(--danger-dark);
            border-color: var(--danger-dark);
            transform: translateY(-2px);
        }
        
        .btn-warning {
            background: var(--warning);
            color: var(--text);
            border: 2px solid var(--warning);
        }
        
        .btn-warning:hover {
            background: #E0A800;
            border-color: #E0A800;
            transform: translateY(-2px);
        }
        
        .btn-info {
            background: var(--info);
            color: white;
            border: 2px solid var(--info);
        }
        
        .btn-info:hover {
            background: #138496;
            border-color: #138496;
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
            padding: 8px 16px;
            font-size: 12px;
        }

        .btn-xs {
            padding: 6px 12px;
            font-size: 0.7rem;
        }

        /* Content Cards */
        .content-card {
            background: var(--white);
            border-radius: 12px;
            padding: 30px;
            box-shadow: var(--shadow);
            margin-bottom: 30px;
            border: 2px solid var(--border);
        }

        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
            padding-bottom: 20px;
            border-bottom: 2px solid var(--border);
        }

        .card-title {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--text);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        /* Schedules Grid */
        .schedules-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
            gap: 25px;
            margin-bottom: 30px;
        }

        .schedule-card {
            background: var(--white);
            border-radius: 12px;
            padding: 25px;
            box-shadow: var(--shadow);
            border: 2px solid var(--border);
            transition: all 0.3s ease;
            position: relative;
        }

        /* Training schedule styling */
        .schedule-card.training:before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 6px;
            height: 100%;
            background: linear-gradient(135deg, var(--training-primary), #34C759);
        }

        .schedule-card.training:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(40, 167, 69, 0.2);
            border-color: var(--training-primary);
        }

        /* Competition schedule styling */
        .schedule-card.competition:before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 6px;
            height: 100%;
            background: linear-gradient(135deg, var(--competition-primary), #EB4D4B);
        }

        .schedule-card.competition:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(231, 76, 60, 0.2);
            border-color: var(--competition-primary);
        }

        /* Event schedule styling */
        .schedule-card.event:before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 6px;
            height: 100%;
            background: linear-gradient(135deg, var(--event-primary), #1E90FF);
        }

        .schedule-card.event:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(23, 162, 184, 0.2);
            border-color: var(--event-primary);
        }

        /* Other schedule types */
        .schedule-card:not(.training):not(.competition):not(.event):before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 6px;
            height: 100%;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
        }

        .schedule-card:not(.training):not(.competition):not(.event):hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px rgba(44, 62, 80, 0.2);
            border-color: var(--primary);
        }

        .schedule-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }

        .schedule-title {
            font-size: 1.3rem;
            font-weight: bold;
            color: var(--text);
            margin-bottom: 10px;
        }

        /* Training type badge */
        .schedule-type.training {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            background: rgba(40, 167, 69, 0.15);
            color: var(--training-primary);
            border: 2px solid var(--training-primary);
        }

        /* Competition type badge */
        .schedule-type.competition {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            background: rgba(231, 76, 60, 0.15);
            color: var(--competition-primary);
            border: 2px solid var(--competition-primary);
        }

        /* Event type badge */
        .schedule-type.event {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            background: rgba(23, 162, 184, 0.15);
            color: var(--event-primary);
            border: 2px solid var(--event-primary);
        }

        /* Other type badges */
        .schedule-type:not(.training):not(.competition):not(.event) {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            background: rgba(44, 62, 80, 0.15);
            color: var(--secondary);
            border: 2px solid var(--secondary);
        }

        .schedule-date-range {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
            color: var(--text);
            font-size: 0.9rem;
            font-weight: 500;
        }

        .schedule-location {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 15px;
            color: var(--text);
            font-weight: 500;
        }

        .schedule-participants {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
            color: var(--text);
            font-size: 0.9rem;
            font-weight: 500;
        }

        .schedule-fee {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
            color: #000000;
            font-size: 0.9rem;
            font-weight: 600;
        }

        .schedule-description {
            color: var(--text);
            line-height: 1.6;
            margin-bottom: 20px;
            font-size: 0.9rem;
            background: var(--light);
            padding: 15px;
            border-radius: 8px;
            border-left: 4px solid var(--border);
        }

        .schedule-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 700;
            border: 2px solid;
        }

        .status-upcoming { 
            background: #E8F5E8;
            color: #1B5E20;
            border-color: #4CAF50;
        }

        .status-ongoing { 
            background: #FFF3CD;
            color: #856404;
            border-color: #FFC107;
        }

        .status-completed { 
            background: #F8D7DA;
            color: #721C24;
            border-color: #DC3545;
        }

        .schedule-actions {
         display: flex;
         gap: 8px;
         margin-top: 15px;
         flex-wrap: wrap;
         justify-content: flex-end;
         margin-left: auto;
         width: 100%; /* Ensure it takes full available width */
}
        /* Forms */
        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        @media (max-width: 768px) {
            .form-row {
                grid-template-columns: 1fr;
            }
        }

        .form-group {
            margin-bottom: 20px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
            color: var(--text);
            font-size: 0.9rem;
        }

        .form-control {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid var(--border);
            border-radius: 8px;
            font-size: 14px;
            transition: all 0.3s ease;
            background: var(--white);
            color: var(--text);
        }

        .form-control:focus {
            outline: none;
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(231, 76, 60, 0.1);
        }

        /* Messages */
        .message {
            padding: 15px 20px;
            border-radius: 10px;
            margin-bottom: 25px;
            text-align: center;
            font-weight: 600;
            border: 2px solid;
        }
        
        .message.error {
            background-color: #F8D7DA;
            color: #721C24;
            border-color: #F5C6CB;
        }
        
        .message.success {
            background-color: #D4EDDA;
            color: #155724;
            border-color: #C3E6CB;
        }

        /* Fee Badge */
        .fee-badge {
            background: #FFD700;
            color: #000000;
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border: 2px solid #D4AC0D;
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

        .empty-state h3 {
            font-size: 1.5rem;
            margin-bottom: 10px;
            color: var(--text);
            font-weight: 600;
        }

        .empty-state p {
            margin-bottom: 20px;
            max-width: 400px;
            margin-left: auto;
            margin-right: auto;
        }

        /* Quick Actions */
        .quick-actions {
            display: flex;
            gap: 15px;
            flex-wrap: wrap;
            margin-bottom: 25px;
        }

        .form-actions {
            display: flex;
            gap: 15px;
            justify-content: flex-end;
            margin-top: 25px;
        }

        /* Registration Modal Styles */
        .registrations-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.8);
            z-index: 2000;
            overflow-y: auto;
        }

        .registrations-content {
            background: var(--white);
            margin: 50px auto;
            padding: 30px;
            border-radius: 12px;
            max-width: 1000px;
            max-height: 90vh;
            overflow-y: auto;
            position: relative;
            border: 2px solid var(--border);
        }

        .close-modal {
            position: absolute;
            top: 15px;
            right: 20px;
            font-size: 1.5rem;
            cursor: pointer;
            color: var(--text-light);
            background: var(--light);
            width: 30px;
            height: 30px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid var(--border);
        }

        .close-modal:hover {
            color: var(--danger);
            background: var(--danger);
            color: white;
            border-color: var(--danger);
        }

        .registration-item {
            background: var(--white);
            border-radius: 8px;
            padding: 20px;
            margin-bottom: 15px;
            border-left: 4px solid var(--primary);
            border: 2px solid var(--border);
            box-shadow: var(--shadow);
        }

        .registration-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--border);
        }

        .athlete-info {
            flex: 1;
        }

        .athlete-name {
            font-size: 1.2rem;
            font-weight: bold;
            color: var(--text);
            margin-bottom: 5px;
        }

        .athlete-details {
            color: var(--text-light);
            font-size: 0.9rem;
            font-weight: 500;
        }

        .registration-status {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: bold;
            text-transform: uppercase;
            border: 2px solid;
        }

        .status-registered { 
            background: #FFF3CD; 
            color: #856404; 
            border-color: #FFC107;
        }
        .status-approved { 
            background: #D4EDDA; 
            color: #155724; 
            border-color: #28A745;
        }
        .status-rejected { 
            background: #F8D7DA; 
            color: #721C24; 
            border-color: #DC3545;
        }

        .payment-status {
            padding: 6px 12px;
            border-radius: 15px;
            font-size: 0.75rem;
            font-weight: bold;
            margin-left: 10px;
            border: 2px solid;
        }

        .payment-completed { 
            background: #D4EDDA; 
            color: #155724; 
            border-color: #28A745;
        }
        .payment-pending { 
            background: #FFF3CD; 
            color: #856404; 
            border-color: #FFC107;
        }
        .payment-none { 
            background: #E9ECEF; 
            color: #6C757D; 
            border-color: #6C757D;
        }

        .registration-details {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
            margin-bottom: 15px;
        }

        .detail-item {
            display: flex;
            flex-direction: column;
        }

        .detail-label {
            font-size: 0.8rem;
            color: var(--text-light);
            margin-bottom: 5px;
            font-weight: 600;
        }

        .detail-value {
            font-weight: 600;
            color: var(--text);
        }

        .registration-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
            flex-wrap: wrap;
        }

        .registrations-count {
            background: var(--primary);
            color: white;
            border-radius: 50%;
            width: 24px;
            height: 24px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            font-weight: bold;
            margin-left: 5px;
            border: 2px solid white;
        }

        .no-registrations {
            text-align: center;
            padding: 40px;
            color: var(--text-light);
        }

        .no-registrations i {
            font-size: 3rem;
            margin-bottom: 15px;
            opacity: 0.5;
        }

        /* Registration Statistics */
        .registration-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .stat-badge {
            background: var(--light);
            padding: 15px;
            border-radius: 8px;
            text-align: center;
            border: 2px solid var(--border);
        }

        .stat-badge .count {
            font-size: 1.5rem;
            font-weight: bold;
            color: var(--primary);
            display: block;
        }

        .stat-badge .label {
            font-size: 0.8rem;
            color: var(--text-light);
            font-weight: 600;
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
                background: var(--secondary);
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
            
            .schedules-grid {
                grid-template-columns: 1fr;
            }
            
            .stats-grid {
                grid-template-columns: 1fr;
            }
            
            .card-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }
            
            .page-header {
                padding: 30px 20px;
                margin: 80px 0 20px;
            }
            
            .page-title {
                font-size: 1.5rem;
            }
            
            .container {
                padding: 0 20px;
                margin: 90px auto 30px;
            }

            .registrations-content {
                margin: 20px;
                padding: 20px;
            }

            .registration-details {
                grid-template-columns: 1fr;
            }

            .registration-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .registration-actions {
                justify-content: flex-start;
                width: 100%;
            }

            .registration-stats {
                grid-template-columns: 1fr 1fr;
            }
        }

        @media (max-width: 480px) {
            .page-header {
                padding: 25px 15px;
            }
            
            .content-card {
                padding: 20px;
            }
            
            .schedule-card {
                padding: 20px;
            }
            
            .quick-actions {
                flex-direction: column;
            }
            
            .btn {
                width: 100%;
                justify-content: center;
            }

            .registration-stats {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <!-- Navigation -->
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
                <a href="manage_schedules.php" class="nav-link active">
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
            <div class="page-title"><i class="fas fa-calendar-alt"></i> Schedule Management</div>
            <div class="page-subtitle">Organize and manage training sessions, competitions, and events</div>
        </div>

        <?php if(!empty($message)): ?>
            <div class="message <?php echo strpos($message, '❌') !== false ? 'error' : 'success'; ?>">
                <i class="fas <?php echo strpos($message, '❌') !== false ? 'fa-exclamation-circle' : 'fa-check-circle'; ?>"></i>
                <?php echo htmlspecialchars($message); ?>
            </div>
        <?php endif; ?>

        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-calendar"></i></div>
                <div class="stat-number"><?php echo $stats['total'] ?? 0; ?></div>
                <div class="stat-label">Total Schedules</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-running"></i></div>
                <div class="stat-number"><?php echo $stats['upcoming_count'] ?? 0; ?></div>
                <div class="stat-label">Upcoming Events</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-dumbbell"></i></div>
                <div class="stat-number"><?php echo $stats['training_count'] ?? 0; ?></div>
                <div class="stat-label">Training Sessions</div>
            </div>
            <div class="stat-card">
                <div class="stat-icon"><i class="fas fa-trophy"></i></div>
                <div class="stat-number"><?php echo $stats['competition_count'] ?? 0; ?></div>
                <div class="stat-label">Competitions</div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="quick-actions">
            <button class="btn btn-success" onclick="toggleForm()">
                <i class="fas fa-plus"></i> Add New Schedule
            </button>
            <button class="btn btn-outline" onclick="clearFilters()">
                <i class="fas fa-filter"></i> Clear Filters
            </button>
        </div>

        <!-- Add/Edit Schedule Form -->
        <div class="content-card" id="scheduleForm" style="display: none;">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fas <?php echo $edit_schedule ? 'fa-edit' : 'fa-plus-circle'; ?>"></i>
                    <?php echo $edit_schedule ? 'Edit Schedule' : 'Add New Schedule'; ?>
                </h3>
                <button class="btn btn-outline" onclick="toggleForm()">
                    <i class="fas fa-times"></i> Cancel
                </button>
            </div>
            
            <form method="post" id="scheduleFormElement">
                <?php if ($edit_schedule): ?>
                    <input type="hidden" name="id" value="<?php echo $edit_schedule['id']; ?>">
                    <input type="hidden" name="update_schedule" value="1">
                <?php else: ?>
                    <input type="hidden" name="add_schedule" value="1">
                <?php endif; ?>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="title">Schedule Title *</label>
                        <input type="text" id="title" name="title" class="form-control" required 
                               value="<?php echo htmlspecialchars($edit_schedule['title'] ?? ''); ?>"
                               placeholder="e.g., Morning Training Session">
                    </div>
                    
                    <div class="form-group">
                        <label for="schedule_type">Schedule Type</label>
                        <select id="schedule_type" name="schedule_type" class="form-control" onchange="toggleCompetitionFields()">
                            <option value="training" <?php echo ($edit_schedule['schedule_type'] ?? '') === 'training' ? 'selected' : ''; ?>>Training</option>
                            <option value="competition" <?php echo ($edit_schedule['schedule_type'] ?? '') === 'competition' ? 'selected' : ''; ?>>Competition</option>
                            <option value="event" <?php echo ($edit_schedule['schedule_type'] ?? '') === 'event' ? 'selected' : ''; ?>>Event</option>
                            <option value="other" <?php echo ($edit_schedule['schedule_type'] ?? '') === 'other' ? 'selected' : ''; ?>>Other</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="schedule_date">Start Date & Time *</label>
                        <input type="datetime-local" id="schedule_date" name="schedule_date" class="form-control" required 
                               value="<?php echo htmlspecialchars($edit_schedule['schedule_date'] ?? ''); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="end_date">End Date & Time (Optional)</label>
                        <input type="datetime-local" id="end_date" name="end_date" class="form-control" 
                               value="<?php echo htmlspecialchars($edit_schedule['end_date'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="location">Location</label>
                        <input type="text" id="location" name="location" class="form-control" 
                               value="<?php echo htmlspecialchars($edit_schedule['location'] ?? ''); ?>"
                               placeholder="e.g., Main Sports Hall">
                    </div>
                    
                    <div class="form-group">
                        <label for="max_participants">Max Participants (Optional)</label>
                        <input type="number" id="max_participants" name="max_participants" class="form-control" 
                               min="1" placeholder="Leave empty for unlimited"
                               value="<?php echo htmlspecialchars($edit_schedule['max_participants'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-group" id="competition_fee_group" style="display: none;">
                    <label for="competition_fee">Competition Fee (RM)</label>
                    <input type="number" id="competition_fee" name="competition_fee" class="form-control" 
                           min="0" step="0.01" placeholder="0.00" 
                           value="<?php echo htmlspecialchars($edit_schedule['competition_fee'] ?? '0.00'); ?>">
                </div>
                
                <div class="form-group">
                    <label for="description">Description</label>
                    <textarea id="description" name="description" class="form-control" rows="4" 
                              placeholder="Describe the schedule details, requirements, or notes..."><?php echo htmlspecialchars($edit_schedule['description'] ?? ''); ?></textarea>
                </div>

                <div class="form-actions">
                    <button type="button" class="btn btn-outline" onclick="toggleForm()">Cancel</button>
                    <button type="submit" class="btn btn-success">
                        <i class="fas <?php echo $edit_schedule ? 'fa-save' : 'fa-plus'; ?>"></i>
                        <?php echo $edit_schedule ? 'Update Schedule' : 'Add Schedule'; ?>
                    </button>
                </div>
            </form>
        </div>

        <!-- Filter Section -->
        <div class="filter-section">
            <form method="get" class="filter-form">
                <div class="form-group">
                    <label for="search">Search</label>
                    <input type="text" id="search" name="search" class="form-control"
                           value="<?php echo htmlspecialchars($search); ?>"
                           placeholder="Search schedules...">
                </div>
                
                <div class="form-group">
                    <label for="type">Type</label>
                    <select id="type" name="type" class="form-control">
                        <option value="">All Types</option>
                        <option value="training" <?php echo $type === 'training' ? 'selected' : ''; ?>>Training</option>
                        <option value="competition" <?php echo $type === 'competition' ? 'selected' : ''; ?>>Competition</option>
                        <option value="event" <?php echo $type === 'event' ? 'selected' : ''; ?>>Event</option>
                        <option value="other" <?php echo $type === 'other' ? 'selected' : ''; ?>>Other</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="status">Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="">All Schedules</option>
                        <option value="upcoming" <?php echo $status === 'upcoming' ? 'selected' : ''; ?>>Upcoming</option>
                        <option value="ongoing" <?php echo $status === 'ongoing' ? 'selected' : ''; ?>>Ongoing</option>
                        <option value="past" <?php echo $status === 'past' ? 'selected' : ''; ?>>Past</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="date_from">From Date</label>
                    <input type="date" id="date_from" name="date_from" class="form-control"
                           value="<?php echo htmlspecialchars($date_from); ?>">
                </div>
                
                <div class="form-group">
                    <label for="date_to">To Date</label>
                    <input type="date" id="date_to" name="date_to" class="form-control"
                           value="<?php echo htmlspecialchars($date_to); ?>">
                </div>
                
                <div class="form-group">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-filter"></i> Apply Filters
                    </button>
                </div>
            </form>
        </div>

        <!-- Schedules List -->
        <div class="content-card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="fas fa-list"></i> All Schedules
                    <span style="font-size: 1rem; color: var(--text-light); margin-left: 10px;">
                        (<?php echo count($schedules); ?> schedules)
                    </span>
                </h3>
                <div>
                    <a href="admin_dashboard.php" class="btn btn-outline">
                        <i class="fas fa-arrow-left"></i> Back to Dashboard
                    </a>
                </div>
            </div>

            <?php if (!empty($schedules)): ?>
                <div class="schedules-grid">
                    <?php foreach ($schedules as $schedule): ?>
                        <?php
                        $scheduleTime = strtotime($schedule['schedule_date']);
                        $endTime = $schedule['end_date'] ? strtotime($schedule['end_date']) : null;
                        $currentTime = time();
                        
                        if ($currentTime < $scheduleTime) {
                            $statusClass = 'status-upcoming';
                            $statusText = 'Upcoming';
                            $statusIcon = 'fa-clock';
                        } elseif ($endTime && $currentTime <= $endTime) {
                            $statusClass = 'status-ongoing';
                            $statusText = 'Ongoing';
                            $statusIcon = 'fa-play-circle';
                        } else {
                            $statusClass = 'status-completed';
                            $statusText = 'Completed';
                            $statusIcon = 'fa-check-circle';
                        }
                        
                        $typeIcons = [
                            'training' => 'fa-dumbbell',
                            'competition' => 'fa-trophy',
                            'event' => 'fa-calendar-star',
                            'other' => 'fa-calendar'
                        ];
                        $typeIcon = $typeIcons[$schedule['schedule_type']] ?? 'fa-calendar';
                        
                        // Determine card and badge classes based on schedule type
                        $cardClass = $schedule['schedule_type'];
                        $badgeClass = $schedule['schedule_type'];
                        
                        // Get registration count for competitions
                        $registrationCount = 0;
                        if ($schedule['schedule_type'] === 'competition' && isset($competitionRegistrations[$schedule['id']])) {
                            $registrationCount = count($competitionRegistrations[$schedule['id']]);
                        }
                        ?>
                        
                        <div class="schedule-card <?php echo $cardClass; ?>">
                            <div class="schedule-header">
                                <div style="flex: 1;">
                                    <h3 class="schedule-title">
                                        <i class="fas <?php echo $typeIcon; ?>"></i> <?php echo htmlspecialchars($schedule['title']); ?>
                                    </h3>
                                </div>
                                <span class="schedule-type <?php echo $badgeClass; ?>">
                                    <?php echo ucfirst($schedule['schedule_type']); ?>
                                </span>
                            </div>
                            
                            <div class="schedule-date-range">
                                <i class="fas fa-calendar-alt"></i>
                                <span>
                                    <?php echo date('F j, Y g:i A', $scheduleTime); ?>
                                    <?php if ($endTime): ?>
                                        <br><i class="fas fa-arrow-right" style="margin: 0 5px;"></i>
                                        <?php echo date('F j, Y g:i A', $endTime); ?>
                                    <?php endif; ?>
                                </span>
                            </div>
                            
                            <?php if (!empty($schedule['location'])): ?>
                                <div class="schedule-location">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <span><?php echo htmlspecialchars($schedule['location']); ?></span>
                                </div>
                            <?php endif; ?>

                            <?php if ($schedule['max_participants']): ?>
                                <div class="schedule-participants">
                                    <i class="fas fa-users"></i>
                                    <span>
                                        Max Participants: <?php echo $schedule['max_participants']; ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                            
                            <?php if ($schedule['schedule_type'] === 'competition' && $schedule['competition_fee'] > 0): ?>
                                <div class="schedule-fee">
                                    <i class="fas fa-money-bill-wave"></i>
                                    <span class="fee-badge">
                                        RM <?php echo number_format($schedule['competition_fee'], 2); ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($schedule['description'])): ?>
                                <div class="schedule-description">
                                    <?php echo htmlspecialchars($schedule['description']); ?>
                                </div>
                            <?php endif; ?>
                            
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <span class="schedule-status <?php echo $statusClass; ?>">
                                    <i class="fas <?php echo $statusIcon; ?>"></i>
                                    <?php echo $statusText; ?>
                                </span>
                                
                                <div class="schedule-actions">
                                    <?php if ($schedule['schedule_type'] === 'competition'): ?>
                                        <button class="btn btn-info btn-sm" onclick="viewRegistrations(<?php echo $schedule['id']; ?>)">
                                            <i class="fas fa-users"></i> Registrations
                                            <?php if ($registrationCount > 0): ?>
                                                <span class="registrations-count"><?php echo $registrationCount; ?></span>
                                            <?php endif; ?>
                                        </button>
                                    <?php endif; ?>
                                    
                                    <a href="?edit=<?php echo $schedule['id']; ?>" class="btn btn-warning btn-sm">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                    <form method="post" onsubmit="return confirm('Are you sure you want to delete this schedule?')" style="display: inline;">
                                        <input type="hidden" name="id" value="<?php echo $schedule['id']; ?>">
                                        <button type="submit" name="delete_schedule" class="btn btn-danger btn-sm">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-state-icon"><i class="fas fa-calendar-times"></i></div>
                    <h3>No schedules found</h3>
                    <p>
                        <?php if ($search || $status || $date_from || $date_to): ?>
                            No schedules match your search criteria. Try adjusting your filters.
                        <?php else: ?>
                            Start by adding the first schedule to organize your team's activities!
                        <?php endif; ?>
                    </p>
                    <button class="btn btn-success" onclick="toggleForm()"><i class="fas fa-plus"></i> Add First Schedule</button>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Registrations Modal -->
    <div id="registrationsModal" class="registrations-modal">
        <div class="registrations-content">
            <span class="close-modal" onclick="closeRegistrationsModal()">&times;</span>
            <div id="registrationsContent">
                <!-- Content will be loaded via JavaScript -->
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Setup mobile navigation
            const mobileToggle = document.getElementById('mobileToggle');
            const navMenu = document.getElementById('navMenu');

            if (mobileToggle && navMenu) {
                mobileToggle.addEventListener('click', function() {
                    navMenu.classList.toggle('active');
                });

                document.addEventListener('click', function(event) {
                    if (!navMenu.contains(event.target) && !mobileToggle.contains(event.target) && navMenu.classList.contains('active')) {
                        navMenu.classList.remove('active');
                    }
                });
            }

            // Auto-show form if editing
            <?php if ($edit_schedule): ?>
                toggleForm();
            <?php endif; ?>

            // Auto-show registrations if requested
            <?php if ($view_registrations): ?>
                viewRegistrations(<?php echo $view_registrations; ?>);
            <?php endif; ?>

            // Initialize competition fee field
            toggleCompetitionFields();
        });

        function toggleForm() {
            const form = document.getElementById('scheduleForm');
            if (form.style.display === 'none') {
                form.style.display = 'block';
                form.scrollIntoView({ behavior: 'smooth', block: 'start' });
            } else {
                form.style.display = 'none';
                // Clear edit mode when hiding form
                if (window.location.search.includes('edit=')) {
                    window.location.href = window.location.pathname;
                }
            }
        }

        function toggleCompetitionFields() {
            const scheduleType = document.getElementById('schedule_type');
            const feeGroup = document.getElementById('competition_fee_group');
            
            if (scheduleType && feeGroup) {
                if (scheduleType.value === 'competition') {
                    feeGroup.style.display = 'block';
                } else {
                    feeGroup.style.display = 'none';
                }
            }
        }

        function clearFilters() {
            window.location.href = window.location.pathname;
        }

        function viewRegistrations(competitionId) {
            // Show loading
            document.getElementById('registrationsContent').innerHTML = `
                <div style="text-align: center; padding: 40px;">
                    <i class="fas fa-spinner fa-spin" style="font-size: 2rem; color: var(--primary);"></i>
                    <p>Loading registrations...</p>
                </div>
            `;
            
            // Show modal
            document.getElementById('registrationsModal').style.display = 'block';
            
            // Fetch registration data
            fetch(`get_competition_registrations.php?competition_id=${competitionId}`)
                .then(response => response.text())
                .then(data => {
                    document.getElementById('registrationsContent').innerHTML = data;
                })
                .catch(error => {
                    document.getElementById('registrationsContent').innerHTML = `
                        <div class="message error">
                            <i class="fas fa-exclamation-circle"></i>
                            Error loading registrations: ${error}
                        </div>
                    `;
                });
        }

        function closeRegistrationsModal() {
            document.getElementById('registrationsModal').style.display = 'none';
        }

        function updateRegistrationStatus(registrationId, status) {
            if (confirm('Are you sure you want to update this registration status?')) {
                const formData = new FormData();
                formData.append('registration_id', registrationId);
                formData.append('status', status);
                formData.append('update_registration_status', '1');
                
                fetch('manage_schedules.php', {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.text())
                .then(() => {
                    // Reload the page to show updated status
                    window.location.reload();
                })
                .catch(error => {
                    alert('Error updating status: ' + error);
                });
            }
        }

        // Close modal when clicking outside
        window.onclick = function(event) {
            const modal = document.getElementById('registrationsModal');
            if (event.target === modal) {
                closeRegistrationsModal();
            }
        }
    </script>
</body>
</html>