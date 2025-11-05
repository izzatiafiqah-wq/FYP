<?php
session_start();
require_once 'db.php';

// Redirect if not logged in
if (empty($_SESSION['user'])) {
    header("Location: login.php");
    exit;
}

$user = $_SESSION['user'];
$userId = $user['id'];
$userRole = $user['role'];
$isAdmin = $userRole === 'admin';
$isAthlete = $userRole === 'athlete';

// Redirect if user is coach (removed role)
if ($userRole === 'coach') {
    header("Location: login.php");
    exit;
}

$message = "";
$filterMonth = $_GET['month'] ?? date('Y-m');
$view = $_GET['view'] ?? 'list';

// Get schedules based on filter - EXCLUDE COMPETITIONS
try {
    // Only show training, event, and other schedules (exclude competitions)
    $whereClause = "WHERE schedule_type != 'competition' AND schedule_date >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)";
    $params = [];
    
    if ($filterMonth && $filterMonth !== 'all') {
        $whereClause = "WHERE schedule_type != 'competition' AND DATE_FORMAT(schedule_date, '%Y-%m') = ?";
        $params[] = $filterMonth;
    }
    
    $orderClause = "ORDER BY schedule_date ASC";
    
    $stmt = $pdo->prepare("
        SELECT * FROM schedules 
        $whereClause 
        $orderClause
    ");
    $stmt->execute($params);
    $schedules = $stmt->fetchAll();
    
    // Get distinct months for filter - EXCLUDE COMPETITIONS
    $stmt = $pdo->query("
        SELECT DISTINCT DATE_FORMAT(schedule_date, '%Y-%m') as month 
        FROM schedules 
        WHERE schedule_type != 'competition' AND schedule_date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
        ORDER BY month DESC
    ");
    $availableMonths = $stmt->fetchAll();
    
    // Get today's schedules - EXCLUDE COMPETITIONS
    $stmt = $pdo->prepare("
        SELECT * FROM schedules 
        WHERE schedule_type != 'competition' AND DATE(schedule_date) = CURDATE() 
        ORDER BY schedule_date ASC
    ");
    $stmt->execute();
    $todaySchedules = $stmt->fetchAll();
    
    // Get upcoming schedules (next 7 days) - EXCLUDE COMPETITIONS
    $stmt = $pdo->prepare("
        SELECT * FROM schedules 
        WHERE schedule_type != 'competition' AND schedule_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
        ORDER BY schedule_date ASC
    ");
    $stmt->execute();
    $upcomingSchedules = $stmt->fetchAll();
    
    // Get competition registrations for athletes
    $userRegistrations = [];
    if ($isAthlete) {
        $stmt = $pdo->prepare("
            SELECT competition_id, status 
            FROM competition_registrations 
            WHERE athlete_id = ?
        ");
        $stmt->execute([$userId]);
        $userRegistrations = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    
} catch (Exception $e) {
    error_log("Schedules query error: " . $e->getMessage());
    $schedules = [];
    $availableMonths = [];
    $todaySchedules = [];
    $upcomingSchedules = [];
    $userRegistrations = [];
}

// Process form submissions
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Add new schedule (Admin only)
    if ($isAdmin && isset($_POST['add_schedule'])) {
        $title = trim($_POST['title'] ?? '');
        $scheduleDate = trim($_POST['schedule_date'] ?? '');
        $endDate = !empty($_POST['end_date']) ? trim($_POST['end_date']) : NULL;
        $location = trim($_POST['location'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $scheduleType = trim($_POST['schedule_type'] ?? 'training');
        $maxParticipants = !empty($_POST['max_participants']) ? intval($_POST['max_participants']) : NULL;
        $competitionFee = ($scheduleType === 'competition' && !empty($_POST['competition_fee'])) ? floatval($_POST['competition_fee']) : 0.00;
        
        if (!$title || !$scheduleDate) {
            $message = "❌ Title and start date are required.";
        } else if ($endDate && strtotime($endDate) < strtotime($scheduleDate)) {
            $message = "❌ End date cannot be before start date.";
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO schedules (title, schedule_date, end_date, location, description, schedule_type, max_participants, competition_fee, created_by) 
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([$title, $scheduleDate, $endDate, $location, $description, $scheduleType, $maxParticipants, $competitionFee, $userId]);
                $message = "✅ Schedule added successfully!";
                
                // Show appropriate message based on schedule type
                if ($scheduleType === 'competition') {
                    $message .= " This competition will appear on the Tournaments page.";
                } else {
                    $message .= " This schedule will appear on the Training Schedules page.";
                }
                
                header("Location: schedules.php?message=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "❌ Failed to add schedule: " . htmlspecialchars($e->getMessage());
            }
        }
    }
    
    // Delete schedule (Admin only)
    if ($isAdmin && isset($_POST['delete_schedule'])) {
        $scheduleId = intval($_POST['schedule_id'] ?? 0);
        
        if ($scheduleId) {
            try {
                $stmt = $pdo->prepare("DELETE FROM schedules WHERE id = ?");
                $stmt->execute([$scheduleId]);
                $message = "✅ Schedule deleted successfully!";
                
                header("Location: schedules.php?message=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "❌ Failed to delete schedule: " . htmlspecialchars($e->getMessage());
            }
        }
    }
    
    // Update schedule (Admin only)
    if ($isAdmin && isset($_POST['update_schedule'])) {
        $scheduleId = intval($_POST['schedule_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $scheduleDate = trim($_POST['schedule_date'] ?? '');
        $endDate = !empty($_POST['end_date']) ? trim($_POST['end_date']) : NULL;
        $location = trim($_POST['location'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $scheduleType = trim($_POST['schedule_type'] ?? 'training');
        $maxParticipants = !empty($_POST['max_participants']) ? intval($_POST['max_participants']) : NULL;
        $competitionFee = ($scheduleType === 'competition' && !empty($_POST['competition_fee'])) ? floatval($_POST['competition_fee']) : 0.00;
        
        if (!$scheduleId || !$title || !$scheduleDate) {
            $message = "❌ Required fields are missing.";
        } else if ($endDate && strtotime($endDate) < strtotime($scheduleDate)) {
            $message = "❌ End date cannot be before start date.";
        } else {
            try {
                $stmt = $pdo->prepare("
                    UPDATE schedules 
                    SET title = ?, schedule_date = ?, end_date = ?, location = ?, description = ?, 
                        schedule_type = ?, max_participants = ?, competition_fee = ?, updated_at = NOW() 
                    WHERE id = ?
                ");
                $stmt->execute([$title, $scheduleDate, $endDate, $location, $description, $scheduleType, $maxParticipants, $competitionFee, $scheduleId]);
                $message = "✅ Schedule updated successfully!";
                
                header("Location: schedules.php?message=" . urlencode($message));
                exit;
            } catch (Exception $e) {
                $message = "❌ Failed to update schedule: " . htmlspecialchars($e->getMessage());
            }
        }
    }
    
    // Competition registration for athletes
    if ($isAthlete && isset($_POST['register_competition'])) {
        $competitionId = intval($_POST['competition_id'] ?? 0);
        
        if ($competitionId) {
            try {
                // Check if already registered
                $stmt = $pdo->prepare("SELECT id FROM competition_registrations WHERE competition_id = ? AND athlete_id = ?");
                $stmt->execute([$competitionId, $userId]);
                
                if ($stmt->rowCount() > 0) {
                    $message = "❌ You are already registered for this competition!";
                } else {
                    // Get competition fee
                    $feeStmt = $pdo->prepare("SELECT competition_fee FROM schedules WHERE id = ?");
                    $feeStmt->execute([$competitionId]);
                    $competition = $feeStmt->fetch();
                    $fee = $competition['competition_fee'] ?? 0;
                    
                    // Register for competition
                    $stmt = $pdo->prepare("
                        INSERT INTO competition_registrations (competition_id, athlete_id, status, payment_amount) 
                        VALUES (?, ?, 'registered', ?)
                    ");
                    $stmt->execute([$competitionId, $userId, $fee]);
                    $message = "✅ Competition registration submitted! Awaiting admin approval.";
                    
                    header("Location: schedules.php?message=" . urlencode($message));
                    exit;
                }
            } catch (Exception $e) {
                $message = "❌ Failed to register for competition: " . htmlspecialchars($e->getMessage());
            }
        }
    }
}

// Check for message from redirect
if (isset($_GET['message'])) {
    $message = urldecode($_GET['message']);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Training Schedules - PSSPGM GETAS</title>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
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
      background: var(--gradient-primary);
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

    /* Controls Row */
    .controls-row {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 2rem;
      flex-wrap: wrap;
      gap: 1rem;
    }

    .view-toggle {
      display: flex;
      background: #F1F5F9;
      border-radius: var(--border-radius);
      padding: 0.5rem;
      box-shadow: var(--shadow-sm);
    }

    .view-btn {
      padding: 0.75rem 1.5rem;
      border: none;
      background: none;
      border-radius: var(--border-radius-sm);
      cursor: pointer;
      font-weight: 600;
      transition: var(--transition);
      display: flex;
      align-items: center;
      gap: 0.5rem;
      font-size: 0.9rem;
    }

    .view-btn.active {
      background: var(--primary);
      color: white;
      box-shadow: var(--shadow-sm);
    }

    .filter-group {
      display: flex;
      gap: 1rem;
      align-items: center;
      flex-wrap: wrap;
    }

    /* Buttons */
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
      background: #0D9669;
      transform: translateY(-2px);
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

    .btn-danger {
      background: var(--danger);
      color: white;
    }

    .btn-danger:hover {
      background: #DC2626;
      transform: translateY(-2px);
    }

    /* Form Elements */
    select, input[type="month"] {
      padding: 0.75rem 1rem;
      border: 2px solid #E5E7EB;
      border-radius: var(--border-radius-sm);
      font-size: 0.9rem;
      background: white;
      transition: var(--transition);
    }

    select:focus, input[type="month"]:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
    }

    /* Main Grid */
    .schedules-grid {
      display: grid;
      grid-template-columns: 2fr 1fr;
      gap: 2rem;
      margin-bottom: 2rem;
    }

    @media (max-width: 1024px) {
      .schedules-grid {
        grid-template-columns: 1fr;
      }
    }

    /* Cards */
    .card {
      background: var(--card-bg);
      border-radius: var(--border-radius);
      padding: 2rem;
      box-shadow: var(--shadow-lg);
      border: 1px solid #E5E7EB;
      transition: var(--transition);
      position: relative;
      overflow: hidden;
    }

    .card:hover {
      transform: translateY(-5px);
      box-shadow: var(--shadow-xl);
    }

    .card::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 4px;
      background: var(--primary);
    }

    .card-header {
      display: flex;
      align-items: center;
      margin-bottom: 1.5rem;
      padding-bottom: 1rem;
      border-bottom: 2px solid #F1F5F9;
    }

    .card-icon {
      width: 50px;
      height: 50px;
      border-radius: 12px;
      display: flex;
      align-items: center;
      justify-content: center;
      margin-right: 1rem;
      font-size: 1.3rem;
      background: var(--primary);
      color: white;
    }

    .card-icon.success { background: var(--success); }
    .card-icon.warning { background: var(--warning); }
    .card-icon.secondary { background: var(--secondary); }
    .card-icon.danger { background: var(--danger); }

    .card-title {
      font-size: 1.25rem;
      font-weight: 700;
      color: var(--dark);
      margin: 0;
    }

    /* Schedule Items */
    .schedule-item {
      background: #F8FAFC;
      padding: 1.5rem;
      border-radius: var(--border-radius);
      margin-bottom: 1rem;
      border-left: 4px solid var(--primary);
      transition: var(--transition);
      position: relative;
    }

    .schedule-item:hover {
      transform: translateY(-3px);
      box-shadow: var(--shadow-md);
    }

    .schedule-item.today {
      border-left-color: var(--success);
      background: linear-gradient(135deg, #F0FFF4, #DCFCE7);
    }

    .schedule-item.past {
      opacity: 0.7;
      border-left-color: var(--gray);
    }

    .schedule-item.competition {
      border-left-color: var(--warning);
      background: linear-gradient(135deg, #FFF7ED, #FED7AA);
    }

    .schedule-date {
      font-weight: bold;
      color: var(--dark);
      margin-bottom: 0.5rem;
      display: flex;
      justify-content: space-between;
      align-items: center;
    }

    .schedule-title {
      font-weight: 600;
      font-size: 1.1rem;
      margin-bottom: 0.5rem;
      color: var(--dark);
    }

    .schedule-location {
      color: var(--gray);
      margin-bottom: 0.5rem;
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }

    .schedule-description {
      color: var(--gray-dark);
      font-size: 0.9rem;
      line-height: 1.5;
    }

    .schedule-actions {
      display: flex;
      gap: 0.5rem;
      margin-top: 1rem;
      opacity: 0;
      transition: opacity 0.3s;
    }

    .schedule-item:hover .schedule-actions {
      opacity: 1;
    }

    /* Badges */
    .type-badge {
      display: inline-block;
      padding: 0.5rem 1rem;
      border-radius: 20px;
      font-size: 0.75rem;
      font-weight: bold;
      text-transform: uppercase;
      margin-left: 0.5rem;
    }

    .type-training { background: #E0E7FF; color: var(--primary); }
    .type-competition { background: #FEE2E2; color: var(--danger); }
    .type-meeting { background: #FEF3C7; color: var(--warning); }
    .type-event { background: #D1FAE5; color: var(--success); }

    .registration-badge {
      display: inline-block;
      padding: 0.5rem 1rem;
      border-radius: 20px;
      font-size: 0.75rem;
      font-weight: bold;
      margin-left: 0.5rem;
    }

    .badge-registered { background: #DBEAFE; color: var(--primary); }
    .badge-approved { background: #D1FAE5; color: var(--success); }
    .badge-pending { background: #FEF3C7; color: var(--warning); }

    .fee-badge {
      background: linear-gradient(135deg, #FFD700, #FFA500);
      color: #000;
      padding: 0.5rem 1rem;
      border-radius: 20px;
      font-size: 0.75rem;
      font-weight: bold;
      display: inline-flex;
      align-items: center;
      gap: 0.25rem;
      margin-left: 0.5rem;
    }

    /* Empty States */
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

    /* Form Styles */
    .form-group {
      margin-bottom: 1.25rem;
    }

    .form-group label {
      display: block;
      font-weight: 600;
      margin-bottom: 0.5rem;
      color: var(--dark);
      font-size: 0.9rem;
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
      width: 100%;
      padding: 0.75rem 1rem;
      border: 2px solid #E5E7EB;
      border-radius: var(--border-radius-sm);
      font-size: 0.9rem;
      transition: var(--transition);
      background: white;
    }

    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
    }

    /* Competition Fields */
    .competition-fields {
      display: none;
      background: #F8FAFC;
      padding: 1rem;
      border-radius: var(--border-radius-sm);
      margin-top: 0.5rem;
      border-left: 4px solid var(--warning);
    }

    /* View Toggles */
    .calendar-view {
      display: none;
    }

    .calendar-view.active {
      display: block;
    }

    .list-view.active {
      display: block;
    }

    /* Message Styles */
    .message {
      padding: 1rem 1.5rem;
      border-radius: var(--border-radius);
      margin-bottom: 1.5rem;
      font-weight: 500;
      box-shadow: var(--shadow-sm);
      border-left: 4px solid;
    }

    .message.error {
      background: #FEF2F2;
      color: #DC2626;
      border-left-color: #DC2626;
    }

    .message.success {
      background: #F0FDF4;
      color: #059669;
      border-left-color: #059669;
    }

    /* Stats Styles */
    .stats-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
      gap: 1rem;
      margin-top: 1.5rem;
    }

    .stat-card {
      background: linear-gradient(135deg, #F8FAFC, #F1F5F9);
      padding: 1.5rem;
      border-radius: var(--border-radius);
      text-align: center;
      border: 1px solid #E5E7EB;
      transition: var(--transition);
    }

    .stat-card:hover {
      transform: translateY(-3px);
      box-shadow: var(--shadow-md);
    }

    .stat-number {
      font-size: 1.5rem;
      font-weight: bold;
      color: var(--primary);
      margin-bottom: 0.25rem;
    }

    .stat-label {
      color: var(--gray);
      font-size: 0.8rem;
      font-weight: 500;
    }

    /* Modal Styles */
    .modal {
      display: none;
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      height: 100%;
      background: rgba(0, 0, 0, 0.6);
      z-index: 1200;
      align-items: center;
      justify-content: center;
    }

    .modal.show {
      display: flex;
    }

    .modal-content {
      background: white;
      border-radius: var(--border-radius);
      padding: 2rem;
      max-width: 500px;
      width: 90%;
      box-shadow: var(--shadow-xl);
      transform: scale(0.9);
      opacity: 0;
      transition: all 0.3s ease;
    }

    .modal.show .modal-content {
      transform: scale(1);
      opacity: 1;
    }

    .modal-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 1.5rem;
    }

    .modal-title {
      font-size: 1.5rem;
      font-weight: 700;
      color: var(--dark);
      display: flex;
      align-items: center;
      gap: 0.5rem;
    }

    .modal-close {
      background: none;
      border: none;
      font-size: 1.5rem;
      cursor: pointer;
      color: var(--gray);
      transition: var(--transition);
    }

    .modal-close:hover {
      color: var(--dark);
    }

    /* Responsive Design */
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
      
      .page-header {
        padding: 2rem 1.5rem;
      }
      
      .page-title {
        font-size: 2rem;
      }
      
      .controls-row {
        flex-direction: column;
        align-items: stretch;
      }

      .filter-group {
        justify-content: center;
      }

      .schedule-actions {
        opacity: 1;
      }
      
      .stats-grid {
        grid-template-columns: repeat(2, 1fr);
      }
    }

    @media (max-width: 480px) {
      .stats-grid {
        grid-template-columns: 1fr;
      }
    }

    /* Animation */
    @keyframes fadeIn {
      from {
        opacity: 0;
        transform: translateY(20px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    .fade-in {
      animation: fadeIn 0.5s ease-out;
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
          <a href="manage_users.php" class="nav-link"><i class="fas fa-users"></i> Users</a>
        <?php else: ?>
          <a href="athlete_dashboard.php" class="nav-link"><i class="fas fa-tachometer-alt"></i> Dashboard</a>
          <a href="profile.php" class="nav-link"><i class="fas fa-user"></i> Profile</a>
        <?php endif; ?>
        
        <a href="schedules.php" class="nav-link active"><i class="fas fa-calendar-alt"></i> Training</a>
        <a href="tournaments.php" class="nav-link"><i class="fas fa-trophy"></i> Tournaments</a>
        <a href="payments.php" class="nav-link"><i class="fas fa-credit-card"></i> Payments</a>
        <a href="logout.php" class="nav-link" style="background: var(--danger);"><i class="fas fa-sign-out-alt"></i> Logout</a>
      </nav>
    </div>
  </header>

  <!-- Main Content -->
  <div class="container">
    <!-- Page Header -->
    <div class="page-header fade-in">
      <div class="page-title">
        <?php if($isAthlete): ?>
          🏋️ My Training Schedule
        <?php else: ?>
          📅 Training & Event Management
        <?php endif; ?>
      </div>
      <div class="page-subtitle">
        <?php if($isAdmin): ?>
          Manage training sessions and events
        <?php else: ?>
          View your training schedule and events
        <?php endif; ?>
      </div>
    </div>

    <?php if(!empty($message)): ?>
      <div class="message <?php echo strpos($message, '❌') !== false ? 'error' : 'success'; ?> fade-in">
        <?php echo htmlspecialchars($message); ?>
      </div>
    <?php endif; ?>

    <!-- Controls Row -->
    <div class="controls-row fade-in">
      <div class="view-toggle">
        <button class="view-btn <?php echo $view === 'list' ? 'active' : ''; ?>" onclick="changeView('list')">
          <i class="fas fa-list"></i> List View
        </button>
        <button class="view-btn <?php echo $view === 'calendar' ? 'active' : ''; ?>" onclick="changeView('calendar')">
          <i class="fas fa-calendar"></i> Calendar View
        </button>
      </div>

      <div class="filter-group">
        <select onchange="changeMonth(this.value)">
          <option value="all">All Months</option>
          <?php foreach($availableMonths as $month): ?>
            <option value="<?php echo $month['month']; ?>" <?php echo $filterMonth === $month['month'] ? 'selected' : ''; ?>>
              <?php echo date('F Y', strtotime($month['month'] . '-01')); ?>
            </option>
          <?php endforeach; ?>
        </select>

        <?php if($isAdmin): ?>
          <button class="btn btn-success" onclick="openAddScheduleModal()">
            <i class="fas fa-plus"></i> Add Schedule
          </button>
        <?php endif; ?>
      </div>
    </div>

    <div class="schedules-grid">
      <!-- Main Content -->
      <div class="main-content">
        <!-- List View -->
        <div class="list-view <?php echo $view === 'list' ? 'active' : ''; ?>">
          <div class="card fade-in">
            <div class="card-header">
              <div class="card-icon">
                <i class="fas fa-dumbbell"></i>
              </div>
              <h3 class="card-title">
                <?php if($isAthlete): ?>
                  My Training Schedule
                <?php else: ?>
                  Training & Events
                <?php endif; ?>
                <?php if($filterMonth !== 'all'): ?>
                  - <?php echo date('F Y', strtotime($filterMonth . '-01')); ?>
                <?php endif; ?>
              </h3>
            </div>

            <?php if (!empty($schedules)): ?>
              <?php foreach ($schedules as $schedule): 
                $scheduleDate = strtotime($schedule['schedule_date']);
                $endDate = $schedule['end_date'] ? strtotime($schedule['end_date']) : null;
                $isToday = date('Y-m-d') === date('Y-m-d', $scheduleDate);
                $isPast = $scheduleDate < time();
                $itemClass = $isToday ? 'today' : ($isPast ? 'past' : '');
                if ($schedule['schedule_type'] === 'competition') {
                  $itemClass .= ' competition';
                }
              ?>
                <div class="schedule-item <?php echo $itemClass; ?>">
                  <div class="schedule-date">
                    <span>
                      <i class="fas fa-calendar"></i> 
                      <?php echo date('D, M j, Y • g:i A', $scheduleDate); ?>
                      <?php if ($endDate): ?>
                        <br><i class="fas fa-arrow-right" style="margin: 0 5px;"></i>
                        <?php echo date('D, M j, Y • g:i A', $endDate); ?>
                      <?php endif; ?>
                      <span class="type-badge type-<?php echo $schedule['schedule_type'] ?? 'training'; ?>">
                        <?php echo ucfirst($schedule['schedule_type'] ?? 'training'); ?>
                      </span>
                    </span>
                    <?php if($isToday): ?>
                      <span style="color: var(--success); font-weight: bold;">
                        <i class="fas fa-star"></i> TODAY
                      </span>
                    <?php endif; ?>
                  </div>
                  
                  <div class="schedule-title">
                    <?php echo htmlspecialchars($schedule['title']); ?>
                  </div>
                  
                  <?php if (!empty($schedule['location'])): ?>
                    <div class="schedule-location">
                      <i class="fas fa-map-marker-alt"></i> 
                      <?php echo htmlspecialchars($schedule['location']); ?>
                    </div>
                  <?php endif; ?>
                  
                  <?php if (!empty($schedule['description'])): ?>
                    <div class="schedule-description">
                      <?php echo htmlspecialchars($schedule['description']); ?>
                    </div>
                  <?php endif; ?>

                  <div class="schedule-actions">
                    <?php if($isAdmin): ?>
                      <button class="btn btn-sm btn-outline" onclick="openEditScheduleModal(<?php echo htmlspecialchars(json_encode($schedule)); ?>)">
                        <i class="fas fa-edit"></i> Edit
                      </button>
                      <form method="post" style="display: inline;">
                        <input type="hidden" name="schedule_id" value="<?php echo $schedule['id']; ?>">
                        <button type="submit" name="delete_schedule" class="btn btn-sm btn-danger" 
                                onclick="return confirm('Are you sure you want to delete this schedule?')">
                          <i class="fas fa-trash"></i> Delete
                        </button>
                      </form>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            <?php else: ?>
              <div class="empty-state">
                <div class="icon">
                  <i class="fas fa-calendar-times"></i>
                </div>
                <p>No schedules found</p>
                <p>
                  <?php if($filterMonth !== 'all'): ?>
                    No schedules for <?php echo date('F Y', strtotime($filterMonth . '-01')); ?>
                  <?php else: ?>
                    No schedules available
                  <?php endif; ?>
                </p>
                <?php if($isAdmin): ?>
                  <button class="btn btn-primary" onclick="openAddScheduleModal()">
                    <i class="fas fa-plus"></i> Add First Schedule
                  </button>
                <?php endif; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>

        <!-- Calendar View -->
        <div class="calendar-view <?php echo $view === 'calendar' ? 'active' : ''; ?>">
          <div class="card fade-in">
            <div class="card-header">
              <div class="card-icon">
                <i class="fas fa-calendar-alt"></i>
              </div>
              <h3 class="card-title">Calendar View</h3>
            </div>
            <div id="calendar-container">
              <div class="empty-state">
                <div class="icon">
                  <i class="fas fa-calendar"></i>
                </div>
                <p>Calendar view coming soon</p>
                <p>Use list view for now to see all schedules</p>
              </div>
            </div>
          </div>
        </div>
      </div>

      <!-- Sidebar -->
      <div class="sidebar">
        <!-- Today's Schedules -->
        <div class="card fade-in" style="animation-delay: 0.1s;">
          <div class="card-header">
            <div class="card-icon success">
              <i class="fas fa-star"></i>
            </div>
            <h3 class="card-title">Today's Schedules</h3>
          </div>
          
          <?php if (!empty($todaySchedules)): ?>
            <?php foreach ($todaySchedules as $schedule): ?>
              <div class="schedule-item today">
                <div class="schedule-date">
                  <i class="fas fa-clock"></i>
                  <?php echo date('g:i A', strtotime($schedule['schedule_date'])); ?>
                </div>
                <div class="schedule-title">
                  <?php echo htmlspecialchars($schedule['title']); ?>
                </div>
                <?php if (!empty($schedule['location'])): ?>
                  <div class="schedule-location">
                    <i class="fas fa-map-marker-alt"></i>
                    <?php echo htmlspecialchars($schedule['location']); ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          <?php else: ?>
            <div style="text-align: center; padding: 2rem 1rem; color: var(--gray);">
              <div style="font-size: 2.5rem; margin-bottom: 1rem; opacity: 0.5;">
                <i class="fas fa-check-circle"></i>
              </div>
              <p>No schedules today</p>
              <p style="font-size: 0.9rem; margin-top: 0.5rem;">Enjoy your rest day!</p>
            </div>
          <?php endif; ?>
        </div>

        <!-- Quick Stats for Admin -->
        <?php if($isAdmin): ?>
          <div class="card fade-in" style="animation-delay: 0.3s;">
            <div class="card-header">
              <div class="card-icon">
                <i class="fas fa-chart-bar"></i>
              </div>
              <h3 class="card-title">Schedule Stats</h3>
            </div>
            <div class="stats-grid">
              <div class="stat-card">
                <div class="stat-number"><?php echo count($schedules); ?></div>
                <div class="stat-label">Total Schedules</div>
              </div>
              <div class="stat-card">
                <div class="stat-number">
                  <?php 
                    $training = array_filter($schedules, function($s) {
                      return $s['schedule_type'] === 'training';
                    });
                    echo count($training);
                  ?>
                </div>
                <div class="stat-label">Training</div>
              </div>
              <div class="stat-card">
                <div class="stat-number">
                  <?php 
                    $upcoming = array_filter($schedules, function($s) {
                      return strtotime($s['schedule_date']) > time();
                    });
                    echo count($upcoming);
                  ?>
                </div>
                <div class="stat-label">Upcoming</div>
              </div>
            </div>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- Add Schedule Modal (Admin Only) -->
  <?php if($isAdmin): ?>
    <div class="modal" id="addScheduleModal">
      <div class="modal-content">
        <div class="modal-header">
          <h3 class="modal-title">
            <i class="fas fa-plus-circle" style="color: var(--success);"></i>
            Add New Schedule
          </h3>
          <button class="modal-close" onclick="closeAddScheduleModal()">&times;</button>
        </div>
        <form method="post">
          <input type="hidden" name="add_schedule" value="1">
          
          <div class="form-group">
            <label for="modal_title"><i class="fas fa-heading"></i> Title *</label>
            <input type="text" id="modal_title" name="title" required placeholder="Enter schedule title">
          </div>
          
          <div class="form-group">
            <label for="modal_schedule_date"><i class="fas fa-calendar-alt"></i> Start Date & Time *</label>
            <input type="datetime-local" id="modal_schedule_date" name="schedule_date" required>
          </div>
          
          <div class="form-group">
            <label for="modal_end_date"><i class="fas fa-calendar-times"></i> End Date & Time (Optional)</label>
            <input type="datetime-local" id="modal_end_date" name="end_date" placeholder="Optional end date">
          </div>
          
          <div class="form-group">
            <label for="modal_schedule_type"><i class="fas fa-tag"></i> Schedule Type</label>
            <select id="modal_schedule_type" name="schedule_type" onchange="toggleCompetitionFields()">
              <option value="training">Training Session</option>
              <option value="competition">Competition</option>
              <option value="meeting">Meeting</option>
              <option value="event">Special Event</option>
            </select>
          </div>
          
          <div class="form-group">
            <label for="modal_location"><i class="fas fa-map-marker-alt"></i> Location</label>
            <input type="text" id="modal_location" name="location" placeholder="Enter location">
          </div>

          <!-- Competition Specific Fields -->
          <div id="competitionFields" class="competition-fields">
            <div class="form-group">
              <label for="modal_max_participants"><i class="fas fa-users"></i> Max Participants (Optional)</label>
              <input type="number" id="modal_max_participants" name="max_participants" min="1" placeholder="Leave empty for unlimited">
            </div>
            
            <div class="form-group">
              <label for="modal_competition_fee"><i class="fas fa-money-bill-wave"></i> Competition Fee (RM)</label>
              <input type="number" id="modal_competition_fee" name="competition_fee" min="0" step="0.01" placeholder="0.00" value="0.00">
            </div>
          </div>
          
          <div class="form-group">
            <label for="modal_description"><i class="fas fa-file-alt"></i> Description</label>
            <textarea id="modal_description" name="description" rows="3" placeholder="Enter schedule description"></textarea>
          </div>

          <div style="display: flex; gap: 0.75rem; justify-content: flex-end; margin-top: 1.5rem;">
            <button type="button" class="btn btn-outline" onclick="closeAddScheduleModal()">
              <i class="fas fa-times"></i> Cancel
            </button>
            <button type="submit" class="btn btn-success">
              <i class="fas fa-save"></i> Add Schedule
            </button>
          </div>
        </form>
      </div>
    </div>

    <!-- Edit Schedule Modal -->
    <div class="modal" id="editScheduleModal">
      <div class="modal-content">
        <div class="modal-header">
          <h3 class="modal-title">
            <i class="fas fa-edit" style="color: var(--primary);"></i>
            Edit Schedule
          </h3>
          <button class="modal-close" onclick="closeEditScheduleModal()">&times;</button>
        </div>
        <form method="post">
          <input type="hidden" name="update_schedule" value="1">
          <input type="hidden" id="edit_schedule_id" name="schedule_id">
          
          <div class="form-group">
            <label for="edit_modal_title"><i class="fas fa-heading"></i> Title *</label>
            <input type="text" id="edit_modal_title" name="title" required>
          </div>
          
          <div class="form-group">
            <label for="edit_modal_schedule_date"><i class="fas fa-calendar-alt"></i> Start Date & Time *</label>
            <input type="datetime-local" id="edit_modal_schedule_date" name="schedule_date" required>
          </div>
          
          <div class="form-group">
            <label for="edit_modal_end_date"><i class="fas fa-calendar-times"></i> End Date & Time (Optional)</label>
            <input type="datetime-local" id="edit_modal_end_date" name="end_date">
          </div>
          
          <div class="form-group">
            <label for="edit_modal_schedule_type"><i class="fas fa-tag"></i> Schedule Type</label>
            <select id="edit_modal_schedule_type" name="schedule_type" onchange="toggleEditCompetitionFields()">
              <option value="training">Training Session</option>
              <option value="competition">Competition</option>
              <option value="meeting">Meeting</option>
              <option value="event">Special Event</option>
            </select>
          </div>
          
          <div class="form-group">
            <label for="edit_modal_location"><i class="fas fa-map-marker-alt"></i> Location</label>
            <input type="text" id="edit_modal_location" name="location">
          </div>

          <!-- Competition Specific Fields -->
          <div id="editCompetitionFields" class="competition-fields">
            <div class="form-group">
              <label for="edit_modal_max_participants"><i class="fas fa-users"></i> Max Participants (Optional)</label>
              <input type="number" id="edit_modal_max_participants" name="max_participants" min="1" placeholder="Leave empty for unlimited">
            </div>
            
            <div class="form-group">
              <label for="edit_modal_competition_fee"><i class="fas fa-money-bill-wave"></i> Competition Fee (RM)</label>
              <input type="number" id="edit_modal_competition_fee" name="competition_fee" min="0" step="0.01" placeholder="0.00">
            </div>
          </div>
          
          <div class="form-group">
            <label for="edit_modal_description"><i class="fas fa-file-alt"></i> Description</label>
            <textarea id="edit_modal_description" name="description" rows="3"></textarea>
          </div>

          <div style="display: flex; gap: 0.75rem; justify-content: flex-end; margin-top: 1.5rem;">
            <button type="button" class="btn btn-outline" onclick="closeEditScheduleModal()">
              <i class="fas fa-times"></i> Cancel
            </button>
            <button type="submit" class="btn btn-success">
              <i class="fas fa-save"></i> Update Schedule
            </button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>

  <script>
    function changeView(view) {
      const url = new URL(window.location);
      url.searchParams.set('view', view);
      window.history.replaceState({}, '', url);
      
      document.querySelectorAll('.list-view, .calendar-view').forEach(el => {
        el.classList.remove('active');
      });
      document.querySelector(`.${view}-view`).classList.add('active');
      
      document.querySelectorAll('.view-btn').forEach(btn => {
        btn.classList.remove('active');
      });
      event.target.classList.add('active');
    }
    
    function changeMonth(month) {
      window.location.href = `schedules.php?month=${month}&view=<?php echo $view; ?>`;
    }
    
    function openAddScheduleModal() {
      document.getElementById('addScheduleModal').classList.add('show');
      const now = new Date();
      now.setMinutes(now.getMinutes() - now.getTimezoneOffset());
      document.getElementById('modal_schedule_date').value = now.toISOString().slice(0, 16);
      toggleCompetitionFields();
    }
    
    function closeAddScheduleModal() {
      document.getElementById('addScheduleModal').classList.remove('show');
    }
    
    function openEditScheduleModal(schedule) {
      document.getElementById('edit_schedule_id').value = schedule.id;
      document.getElementById('edit_modal_title').value = schedule.title;
      
      const scheduleDate = new Date(schedule.schedule_date);
      scheduleDate.setMinutes(scheduleDate.getMinutes() - scheduleDate.getTimezoneOffset());
      document.getElementById('edit_modal_schedule_date').value = scheduleDate.toISOString().slice(0, 16);
      
      if (schedule.end_date) {
        const endDate = new Date(schedule.end_date);
        endDate.setMinutes(endDate.getMinutes() - endDate.getTimezoneOffset());
        document.getElementById('edit_modal_end_date').value = endDate.toISOString().slice(0, 16);
      }
      
      document.getElementById('edit_modal_schedule_type').value = schedule.schedule_type || 'training';
      document.getElementById('edit_modal_location').value = schedule.location || '';
      document.getElementById('edit_modal_description').value = schedule.description || '';
      document.getElementById('edit_modal_max_participants').value = schedule.max_participants || '';
      document.getElementById('edit_modal_competition_fee').value = schedule.competition_fee || '0.00';
      
      toggleEditCompetitionFields();
      document.getElementById('editScheduleModal').classList.add('show');
    }
    
    function closeEditScheduleModal() {
      document.getElementById('editScheduleModal').classList.remove('show');
    }
    
    function toggleCompetitionFields() {
      const scheduleType = document.getElementById('modal_schedule_type').value;
      const competitionFields = document.getElementById('competitionFields');
      competitionFields.style.display = scheduleType === 'competition' ? 'block' : 'none';
    }
    
    function toggleEditCompetitionFields() {
      const scheduleType = document.getElementById('edit_modal_schedule_type').value;
      const competitionFields = document.getElementById('editCompetitionFields');
      competitionFields.style.display = scheduleType === 'competition' ? 'block' : 'none';
    }

    // Close modals when clicking outside
    window.onclick = function(event) {
      const addModal = document.getElementById('addScheduleModal');
      const editModal = document.getElementById('editScheduleModal');
      
      if (event.target === addModal) {
        closeAddScheduleModal();
      }
      if (event.target === editModal) {
        closeEditScheduleModal();
      }
    }

    // Add interactive effects
    document.addEventListener('DOMContentLoaded', function() {
      const cards = document.querySelectorAll('.card');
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