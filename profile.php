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

$message = "";

// Get COMPLETE user details - UPDATED TO MATCH ACTUAL DATABASE STRUCTURE
try {
    $stmt = $pdo->prepare("
        SELECT u.*, up.plan_type, up.monthly_fee, up.registration_fee, 
               up.total_first_payment, up.start_date, up.end_date, up.status as plan_status
        FROM users u 
        LEFT JOIN user_plans up ON u.id = up.user_id 
        WHERE u.id = ?
    ");
    $stmt->execute([$userId]);
    $userDetails = $stmt->fetch();
    
    if (!$userDetails) {
        $message = "❌ User profile not found. Please complete your registration.";
        
        // Try to get basic user data even if plans don't exist
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$userId]);
        $userDetails = $stmt->fetch();
    }
    
} catch (Exception $e) {
    error_log("Profile query error: " . $e->getMessage());
    $userDetails = [];
    $message = "❌ Error loading profile: " . htmlspecialchars($e->getMessage());
}

// Process profile updates
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (isset($_POST['update_profile'])) {
        $fullName = trim($_POST['full_name'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $currentPassword = $_POST['current_password'] ?? '';
        $newPassword = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        
        // Basic validation
        if (!$fullName) {
            $message = "❌ Full name is required.";
        } else {
            try {
                $pdo->beginTransaction();
                
                // Update basic profile information
                $stmt = $pdo->prepare("UPDATE users SET full_name = ?, phone = ?, address = ? WHERE id = ?");
                $stmt->execute([$fullName, $phone, $address, $userId]);
                
                // Update password if provided
                if ($newPassword) {
                    if (!$currentPassword) {
                        $message = "❌ Current password is required to set a new password.";
                        $pdo->rollBack();
                    } elseif ($newPassword !== $confirmPassword) {
                        $message = "❌ New passwords do not match.";
                        $pdo->rollBack();
                    } elseif (strlen($newPassword) < 6) {
                        $message = "❌ New password must be at least 6 characters.";
                        $pdo->rollBack();
                    } else {
                        // Verify current password
                        $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
                        $stmt->execute([$userId]);
                        $currentUser = $stmt->fetch();
                        
                        if ($currentUser && password_verify($currentPassword, $currentUser['password_hash'])) {
                            $newHash = password_hash($newPassword, PASSWORD_BCRYPT);
                            $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                            $stmt->execute([$newHash, $userId]);
                        } else {
                            $message = "❌ Current password is incorrect.";
                            $pdo->rollBack();
                        }
                    }
                }
                
                if (empty($message)) {
                    $pdo->commit();
                    
                    // Update session data
                    $_SESSION['user']['full_name'] = $fullName;
                    $_SESSION['user']['phone'] = $phone;
                    $_SESSION['user']['address'] = $address;
                    
                    $message = "✅ Profile updated successfully!";
                    $user = $_SESSION['user']; // Refresh local user data
                    
                    // Refresh page to show updated data
                    header("Location: profile.php?message=" . urlencode($message));
                    exit;
                }
                
            } catch (Exception $e) {
                $pdo->rollBack();
                $message = "❌ Failed to update profile: " . htmlspecialchars($e->getMessage());
            }
        }
    }
    
    // Update plan for athletes - UPDATED TO MATCH ACTUAL DATABASE STRUCTURE
    if ($isAthlete && isset($_POST['update_plan'])) {
        $selectedPlan = $_POST['training_plan'] ?? '';
        $tshirtSize = trim($_POST['tshirt_size'] ?? '');
        $shirtType = trim($_POST['shirt_type'] ?? '');
        $weightCategory = trim($_POST['weight_category'] ?? '');
        $emergencyContact = trim($_POST['emergency_contact'] ?? '');
        $emergencyPhone = trim($_POST['emergency_phone'] ?? '');
        
        // Set monthly fee based on selection - UPDATED TO MATCH ACTUAL PLANS
        $monthlyFee = 0.0;
        $registrationFee = 40.00;
        
        switch($selectedPlan) {
            case 'basic':
                $monthlyFee = 25.0;
                break;
            case 'olahraga_seni':
                $monthlyFee = 30.0;
                break;
            case 'basic_olahraga_seni':
                $monthlyFee = 40.0;
                break;
        }
        
        $totalFirstPayment = $monthlyFee + $registrationFee;
        
        if (!$tshirtSize) {
            $message = "❌ Please select your T-shirt size.";
        } elseif (!$shirtType) {
            $message = "❌ Please select your shirt type.";
        } elseif (!$emergencyContact) {
            $message = "❌ Emergency contact name is required.";
        } elseif (!$emergencyPhone) {
            $message = "❌ Emergency contact phone is required.";
        } elseif (!$selectedPlan) {
            $message = "❌ Please select a training plan.";
        } else {
            try {
                // Update user table with emergency contact and tshirt size
                $stmt = $pdo->prepare("UPDATE users SET emergency_contact = ?, emergency_phone = ?, tshirt_size = ?, shirt_type = ?, weight_category = ? WHERE id = ?");
                $stmt->execute([$emergencyContact, $emergencyPhone, $tshirtSize, $shirtType, $weightCategory, $userId]);
                
                // Check if user_plans record exists
                $stmt = $pdo->prepare("SELECT id FROM user_plans WHERE user_id = ?");
                $stmt->execute([$userId]);
                $existingPlan = $stmt->fetch();
                
                if ($existingPlan) {
                    // Update existing plan
                    $stmt = $pdo->prepare("
                        UPDATE user_plans 
                        SET plan_type = ?, monthly_fee = ?, registration_fee = ?, 
                            total_first_payment = ?, start_date = CURDATE(), 
                            status = 'active', updated_at = NOW() 
                        WHERE user_id = ?
                    ");
                    $stmt->execute([
                        $selectedPlan, $monthlyFee, $registrationFee, 
                        $totalFirstPayment, $userId
                    ]);
                } else {
                    // Insert new plan record
                    $stmt = $pdo->prepare("
                        INSERT INTO user_plans (user_id, plan_type, monthly_fee, registration_fee, 
                                              total_first_payment, start_date, status) 
                        VALUES (?, ?, ?, ?, ?, CURDATE(), 'active')
                    ");
                    $stmt->execute([
                        $userId, $selectedPlan, $monthlyFee, $registrationFee, 
                        $totalFirstPayment
                    ]);
                }
                
                $message = "✅ Training plan updated successfully!";
                
                // Refresh page
                header("Location: profile.php?message=" . urlencode($message));
                exit;
                
            } catch (Exception $e) {
                $message = "❌ Failed to update training plan: " . htmlspecialchars($e->getMessage());
            }
        }
    }
}

// Check for message from redirect
if (isset($_GET['message'])) {
    $message = urldecode($_GET['message']);
}

// Determine current plan for display - UPDATED FOR NEW STRUCTURE
$currentPlan = $userDetails['plan_type'] ?? '';
$currentMonthlyFee = $userDetails['monthly_fee'] ?? 0;

// Format training plan for display
function formatTrainingPlan($plan) {
    if (!$plan) return 'Not selected';
    
    $planMap = [
        'basic' => 'Basic Training',
        'olahraga_seni' => 'Olahraga & Seni', 
        'basic_olahraga_seni' => 'Complete Training'
    ];
    
    return $planMap[$plan] ?? $plan;
}

// Format weight category for display
function formatWeightCategory($category) {
    if (!$category) return 'Not specified';
    
    $weightMap = [
        'below_29' => 'Below 29kg',
        'below_39' => 'Below 39kg', 
        'below_45' => 'Below 45kg',
        '45_50' => '45-50kg',
        '51_55' => '51-55kg',
        '56_60' => '56-60kg',
        '61_65' => '61-65kg',
        '66_70' => '66-70kg',
        'above_70' => 'Above 70kg'
    ];
    
    return $weightMap[$category] ?? $category;
}

// Format shirt type for display
function formatShirtType($type) {
    if (!$type) return 'Not specified';
    
    $typeMap = [
        'lengan_pendek' => 'Lengan Pendek',
        'lengan_panjang' => 'Lengan Panjang',
        'muslimah' => 'Muslimah'
    ];
    
    return $typeMap[$type] ?? $type;
}

// Calculate age from date of birth
function calculateAge($dateOfBirth) {
    if (!$dateOfBirth) return 'N/A';
    
    $birthDate = new DateTime($dateOfBirth);
    $today = new DateTime();
    $age = $today->diff($birthDate)->y;
    
    return $age . ' years';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>My Profile - PSSPGM GETAS</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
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

    /* Current Information Section */
    .current-info-section {
      background: var(--card-bg);
      border-radius: var(--border-radius);
      padding: 2rem;
      box-shadow: var(--shadow-lg);
      margin-bottom: 2rem;
      border: 1px solid #E5E7EB;
      position: relative;
    }

    .current-info-section::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 4px;
      background: var(--gradient-primary);
    }

    .info-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
      gap: 1.5rem;
      margin-top: 1.5rem;
    }

    .info-card {
      background: var(--card-bg);
      padding: 1.5rem;
      border-radius: 12px;
      border-left: 4px solid var(--primary);
      box-shadow: var(--shadow-md);
      border: 1px solid #E5E7EB;
    }

    .info-card h4 {
      color: var(--primary);
      margin-bottom: 1rem;
      display: flex;
      align-items: center;
      gap: 10px;
      font-size: 1.1rem;
    }

    .info-item {
      display: flex;
      justify-content: space-between;
      padding: 8px 0;
      border-bottom: 1px solid #E5E7EB;
    }

    .info-item:last-child {
      border-bottom: none;
    }

    .info-label {
      color: var(--gray);
      font-weight: 500;
    }

    .info-value {
      color: var(--dark);
      font-weight: 600;
    }

    .info-badge {
      background: var(--primary);
      color: white;
      padding: 4px 12px;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 600;
    }

    /* Edit Button */
    .edit-btn {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding: 10px 20px;
      background: var(--primary);
      color: white;
      border: none;
      border-radius: 10px;
      font-weight: 600;
      cursor: pointer;
      transition: var(--transition);
      margin: 1rem 0;
    }

    .edit-btn:hover {
      background: var(--primary-dark);
      transform: translateY(-2px);
      box-shadow: 0 6px 20px rgba(99, 102, 241, 0.3);
    }

    /* Form Container - Initially Hidden */
    .form-container {
      background: var(--card-bg);
      border-radius: var(--border-radius);
      padding: 2rem;
      box-shadow: var(--shadow-lg);
      margin-bottom: 2rem;
      border: 1px solid #E5E7EB;
      position: relative;
      display: none;
    }

    .form-container.active {
      display: block;
      animation: slideDown 0.3s ease-out;
    }

    @keyframes slideDown {
      from {
        opacity: 0;
        transform: translateY(-10px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    .form-container::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      width: 100%;
      height: 4px;
      background: var(--gradient-primary);
    }

    .page-header {
      text-align: center;
      margin-bottom: 2.5rem;
    }

    .page-title {
      font-size: 2.2rem;
      margin-bottom: 0.5rem;
      background: var(--gradient-primary);
      -webkit-background-clip: text;
      -webkit-text-fill-color: transparent;
      background-clip: text;
    }

    .page-subtitle {
      color: var(--gray);
      font-size: 1.1rem;
    }

    /* Form Sections */
    .form-section {
      margin-bottom: 2.5rem;
      padding: 2rem;
      background: var(--card-bg);
      border-radius: 16px;
      border-left: 4px solid var(--primary);
      box-shadow: var(--shadow-md);
      transition: var(--transition);
      border: 1px solid #E5E7EB;
    }

    .form-section:hover {
      transform: translateY(-2px);
      box-shadow: var(--shadow-lg);
    }

    .section-title {
      font-size: 1.4rem;
      color: var(--dark);
      margin-bottom: 1.5rem;
      display: flex;
      align-items: center;
      gap: 12px;
      padding-bottom: 12px;
      border-bottom: 2px solid #E5E7EB;
    }

    .section-title i {
      font-size: 1.3rem;
      color: var(--primary);
      background: rgba(99, 102, 241, 0.1);
      padding: 10px;
      border-radius: 10px;
    }

    .form-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      gap: 1.5rem;
    }

    .form-group {
      margin-bottom: 1.5rem;
    }

    .form-group label {
      display: block;
      font-weight: 500;
      margin-bottom: 8px;
      color: var(--dark);
      font-size: 0.95rem;
    }

    .form-group.required label:after {
      content: ' *';
      color: var(--danger);
    }

    .form-group input,
    .form-group select,
    .form-group textarea {
      width: 100%;
      padding: 14px 16px;
      border: 2px solid #E5E7EB;
      border-radius: 12px;
      font-size: 16px;
      transition: var(--transition);
      font-family: 'Inter', sans-serif;
      background: var(--card-bg);
      color: var(--dark);
    }

    .form-group input:focus,
    .form-group select:focus,
    .form-group textarea:focus {
      outline: none;
      border-color: var(--primary);
      box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
      transform: translateY(-1px);
    }

    .form-group input::placeholder,
    .form-group textarea::placeholder {
      color: var(--gray);
    }

    .help-text {
      color: var(--gray);
      font-size: 0.85rem;
      margin-top: 6px;
    }

    /* Plan Selection */
    .plans-container {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      gap: 1.5rem;
      margin: 1.5rem 0;
    }

    .plan-item {
      background: var(--card-bg);
      border: 2px solid #E5E7EB;
      border-radius: 16px;
      padding: 2rem 1.5rem;
      cursor: pointer;
      transition: var(--transition);
      text-align: center;
      box-shadow: var(--shadow-md);
      position: relative;
      overflow: hidden;
    }

    .plan-item::before {
      content: '';
      position: absolute;
      top: 0;
      left: 0;
      right: 0;
      height: 4px;
      background: var(--gradient-primary);
      transform: scaleX(0);
      transition: var(--transition);
    }

    .plan-item:hover {
      border-color: var(--primary);
      transform: translateY(-4px);
      box-shadow: var(--shadow-lg);
    }

    .plan-item:hover::before {
      transform: scaleX(1);
    }

    .plan-item.selected {
      border-color: var(--primary);
      background: linear-gradient(135deg, rgba(99, 102, 241, 0.05), rgba(139, 92, 246, 0.05));
    }

    .plan-item.selected::before {
      transform: scaleX(1);
    }

    .plan-item input[type="radio"] {
      display: none;
    }

    .plan-name {
      font-weight: 600;
      color: var(--dark);
      margin-bottom: 12px;
      font-size: 1.3rem;
    }

    .plan-price {
      color: var(--success);
      font-weight: bold;
      font-size: 1.5rem;
      margin-bottom: 12px;
    }

    .plan-description {
      color: var(--gray);
      font-size: 0.95rem;
      line-height: 1.5;
      margin-bottom: 1rem;
    }

    .plan-features {
      text-align: left;
      margin-top: 1.5rem;
    }

    .plan-feature {
      display: flex;
      align-items: center;
      gap: 10px;
      margin-bottom: 10px;
      color: var(--gray);
      font-size: 0.9rem;
    }

    .plan-feature i {
      color: var(--success);
      font-size: 0.8rem;
    }

    .popular-badge {
      position: absolute;
      top: 16px;
      right: -30px;
      background: var(--primary);
      color: white;
      padding: 6px 40px;
      border-radius: 20px;
      font-size: 0.8rem;
      font-weight: 600;
      transform: rotate(45deg);
    }

    /* T-shirt Size Selection */
    .tshirt-sizes {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(70px, 1fr));
      gap: 10px;
      margin: 1rem 0;
    }

    .tshirt-size-item {
      background: var(--card-bg);
      border: 2px solid #E5E7EB;
      border-radius: 12px;
      padding: 16px 8px;
      text-align: center;
      cursor: pointer;
      transition: var(--transition);
      font-weight: 600;
      color: var(--dark);
    }

    .tshirt-size-item:hover {
      border-color: var(--primary);
      transform: scale(1.05);
    }

    .tshirt-size-item.selected {
      border-color: var(--primary);
      background: var(--primary);
      color: white;
      box-shadow: var(--shadow-md);
    }

    .tshirt-size-item input[type="radio"] {
      display: none;
    }

    /* Shirt Type Selection */
    .shirt-types {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
      gap: 1rem;
      margin: 1rem 0;
    }

    .shirt-type-item {
      background: var(--card-bg);
      border: 2px solid #E5E7EB;
      border-radius: 16px;
      padding: 1.5rem 1rem;
      text-align: center;
      cursor: pointer;
      transition: var(--transition);
      font-weight: 600;
      color: var(--dark);
    }

    .shirt-type-item:hover {
      border-color: var(--primary);
      transform: translateY(-2px);
      box-shadow: var(--shadow-md);
    }

    .shirt-type-item.selected {
      border-color: var(--primary);
      background: linear-gradient(135deg, rgba(99, 102, 241, 0.05), rgba(139, 92, 246, 0.05));
    }

    .shirt-type-item input[type="radio"] {
      display: none;
    }

    .shirt-type-icon {
      font-size: 2.5rem;
      margin-bottom: 12px;
      color: var(--primary);
    }

    .shirt-type-name {
      font-size: 1.1rem;
      margin-bottom: 6px;
    }

    .shirt-type-desc {
      font-size: 0.85rem;
      color: var(--gray);
      font-weight: normal;
    }

    /* Fee Summary */
    .fee-summary {
      background: linear-gradient(135deg, rgba(99, 102, 241, 0.05), rgba(139, 92, 246, 0.05));
      padding: 2rem;
      border-radius: 16px;
      margin: 1.5rem 0;
      border: 2px dashed var(--primary);
    }

    .fee-item {
      display: flex;
      justify-content: space-between;
      margin-bottom: 12px;
      padding: 10px 0;
      border-bottom: 1px solid #E5E7EB;
    }

    .fee-item:last-child {
      border-bottom: none;
      font-weight: bold;
      font-size: 1.3rem;
      color: var(--dark);
    }

    .fee-label {
      color: var(--gray);
    }

    .fee-amount {
      font-weight: bold;
      color: var(--success);
    }

    /* Buttons */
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

    /* Message */
    .message {
      padding: 1rem 1.5rem;
      border-radius: 12px;
      margin-bottom: 1.5rem;
      text-align: center;
      font-weight: 600;
      box-shadow: var(--shadow-md);
      border-left: 4px solid;
    }

    .message.error {
      background-color: #fef2f2;
      color: #dc2626;
      border-left-color: var(--danger);
    }

    .message.success {
      background-color: #f0fdf4;
      color: #16a34a;
      border-left-color: var(--success);
    }

    /* Password Section */
    .password-section {
      background: rgba(99, 102, 241, 0.05);
      padding: 1.5rem;
      border-radius: 12px;
      margin-top: 1.5rem;
      border: 1px solid rgba(99, 102, 241, 0.2);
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
      
      .info-grid {
        grid-template-columns: 1fr;
      }

      .current-info-section,
      .form-container {
        padding: 1.5rem;
        margin-bottom: 1rem;
      }

      .form-section {
        padding: 1.5rem;
      }

      .form-grid {
        grid-template-columns: 1fr;
        gap: 1rem;
      }

      .plans-container {
        grid-template-columns: 1fr;
        gap: 1rem;
      }

      .tshirt-sizes {
        grid-template-columns: repeat(4, 1fr);
      }

      .shirt-types {
        grid-template-columns: 1fr;
      }

      .profile-header {
        padding: 1.5rem;
      }

      .profile-name {
        font-size: 1.5rem;
      }

      .page-title {
        font-size: 1.8rem;
      }

      .plan-item {
        padding: 1.5rem 1rem;
      }
    }

    @media (max-width: 480px) {
      .tshirt-sizes {
        grid-template-columns: repeat(3, 1fr);
      }

      .form-section,
      .info-card {
        padding: 1rem;
      }

      .shirt-type-item {
        padding: 1rem 0.5rem;
      }

      .profile-avatar {
        width: 80px;
        height: 80px;
        font-size: 2rem;
      }

      .btn {
        padding: 14px 24px;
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

    .current-info-section {
      animation: fadeIn 0.6s ease-out;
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
          <a href="profile.php" class="nav-link active"><i class="fas fa-user"></i> Profile</a>
        <?php endif; ?>
        <a href="schedules.php" class="nav-link"><i class="fas fa-calendar-alt"></i> Training</a>
        <a href="tournaments.php" class="nav-link"><i class="fas fa-trophy"></i> Competitions</a>
        <a href="payments.php" class="nav-link"><i class="fas fa-credit-card"></i> Payments</a>
        <a href="logout.php" class="nav-link" style="background: var(--danger);"><i class="fas fa-sign-out-alt"></i> Logout</a>
      </nav>
    </div>
  </header>

  <!-- Main Content -->
  <div class="container">
    <div class="main-content">
      <!-- Dashboard Header -->
      <div class="dashboard-header glass animate-fade-in">
        <div class="welcome-section">
          <div class="welcome-text">
            <h1>My Profile</h1>
            <p>Manage your personal information and training preferences</p>
          </div>
        </div>
      </div>

      <!-- Current Information Section (Read-only) -->
      <?php if ($isAthlete && $userDetails): ?>
      <div class="current-info-section">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
          <h2 class="section-title" style="margin: 0; border: none; padding: 0;"><i class="fas fa-info-circle"></i> Current Information</h2>
          <button class="edit-btn" id="editProfileBtn">
            <i class="fas fa-edit"></i> Edit Profile
          </button>
        </div>
        <p class="page-subtitle" style="text-align: center; margin-bottom: 1.5rem;">Your current profile and training details</p>
        
        <div class="info-grid">
          <!-- Personal Information -->
          <div class="info-card">
            <h4><i class="fas fa-user"></i> Personal Details</h4>
            <div class="info-item">
              <span class="info-label">Full Name:</span>
              <span class="info-value"><?php echo htmlspecialchars($userDetails['full_name'] ?? 'Not set'); ?></span>
            </div>
            <div class="info-item">
              <span class="info-label">Email:</span>
              <span class="info-value"><?php echo htmlspecialchars($userDetails['email'] ?? 'Not set'); ?></span>
            </div>
            <div class="info-item">
              <span class="info-label">Phone:</span>
              <span class="info-value"><?php echo htmlspecialchars($userDetails['phone'] ?? 'Not set'); ?></span>
            </div>
            <div class="info-item">
              <span class="info-label">IC Number:</span>
              <span class="info-value"><?php echo htmlspecialchars($userDetails['ic_number'] ?? 'Not provided'); ?></span>
            </div>
            <div class="info-item">
              <span class="info-label">Address:</span>
              <span class="info-value"><?php echo htmlspecialchars($userDetails['address'] ?? 'Not set'); ?></span>
            </div>
          </div>

          <!-- Training Plan -->
          <div class="info-card">
            <h4><i class="fas fa-dumbbell"></i> Training Plan</h4>
            <div class="info-item">
              <span class="info-label">Current Plan:</span>
              <span class="info-value"><?php echo formatTrainingPlan($currentPlan); ?></span>
            </div>
            <div class="info-item">
              <span class="info-label">Monthly Fee:</span>
              <span class="info-value">RM<?php echo number_format($currentMonthlyFee, 2); ?></span>
            </div>
            <div class="info-item">
              <span class="info-label">Plan Status:</span>
              <span class="info-badge"><?php echo ucfirst($userDetails['plan_status'] ?? 'Not active'); ?></span>
            </div>
          </div>

          <!-- Uniform Details -->
          <div class="info-card">
            <h4><i class="fas fa-tshirt"></i> Uniform Details</h4>
            <div class="info-item">
              <span class="info-label">T-shirt Size:</span>
              <span class="info-value"><?php echo htmlspecialchars($userDetails['tshirt_size'] ?? 'Not selected'); ?></span>
            </div>
            <div class="info-item">
              <span class="info-label">Shirt Type:</span>
              <span class="info-value"><?php echo formatShirtType($userDetails['shirt_type'] ?? ''); ?></span>
            </div>
            <div class="info-item">
              <span class="info-label">Weight Category:</span>
              <span class="info-value"><?php echo formatWeightCategory($userDetails['weight_category'] ?? ''); ?></span>
            </div>
          </div>

          <!-- Emergency Contact -->
          <div class="info-card">
            <h4><i class="fas fa-phone-alt"></i> Emergency Contact</h4>
            <div class="info-item">
              <span class="info-label">Contact Name:</span>
              <span class="info-value"><?php echo htmlspecialchars($userDetails['emergency_contact'] ?? 'Not set'); ?></span>
            </div>
            <div class="info-item">
              <span class="info-label">Contact Phone:</span>
              <span class="info-value"><?php echo htmlspecialchars($userDetails['emergency_phone'] ?? 'Not set'); ?></span>
            </div>
          </div>
        </div>
      </div>
      <?php endif; ?>

      <!-- Edit Form Section (Hidden by default) -->
      <div class="form-container" id="editFormContainer">
        <div class="page-header">
          <h1 class="page-title"><i class="fas fa-edit"></i> Update Profile</h1>
          <p class="page-subtitle">Edit your personal information and training preferences below</p>
        </div>
        
        <?php if(!empty($message)): ?>
          <div class="message <?php echo strpos($message, '❌') !== false ? 'error' : 'success'; ?>">
            <?php echo htmlspecialchars($message); ?>
          </div>
        <?php endif; ?>

        <form method="post" id="profileForm">
          <!-- Personal Information Section -->
          <div class="form-section">
            <h3 class="section-title"><i class="fas fa-user-circle"></i> Personal Information</h3>
            <div class="form-grid">
              <div class="form-group required">
                <label for="full_name">Full Name</label>
                <input type="text" id="full_name" name="full_name" required 
                       value="<?php echo htmlspecialchars($userDetails['full_name'] ?? ''); ?>"
                       placeholder="Enter your full name in capital letters">
              </div>
              
              <div class="form-group">
                <label for="email">Email Address</label>
                <input type="email" id="email" 
                       value="<?php echo htmlspecialchars($userDetails['email'] ?? ''); ?>" disabled>
                <div class="help-text">Email cannot be changed</div>
              </div>
              
              <div class="form-group">
                <label for="phone">Contact Number</label>
                <input type="tel" id="phone" name="phone" 
                       placeholder="e.g. 012-3456789" 
                       value="<?php echo htmlspecialchars($userDetails['phone'] ?? ''); ?>">
              </div>
              
              <div class="form-group" style="grid-column: 1 / -1;">
                <label for="address">Full Address</label>
                <textarea id="address" name="address" rows="3" 
                          placeholder="House No, Street, City, State, Postcode"><?php echo htmlspecialchars($userDetails['address'] ?? ''); ?></textarea>
              </div>
            </div>

            <!-- Password Change Section -->
            <div class="password-section">
              <h4 style="margin-bottom: 1rem; color: var(--dark); display: flex; align-items: center; gap: 10px;">
                <i class="fas fa-lock"></i> Change Password
              </h4>
              <div class="help-text" style="margin-bottom: 1rem;">Leave blank to keep your current password</div>
              
              <div class="form-grid">
                <div class="form-group">
                  <label for="current_password">Current Password</label>
                  <input type="password" id="current_password" name="current_password" 
                         placeholder="Enter current password">
                </div>
                
                <div class="form-group">
                  <label for="new_password">New Password</label>
                  <input type="password" id="new_password" name="new_password" minlength="6" 
                         placeholder="At least 6 characters">
                </div>
                
                <div class="form-group">
                  <label for="confirm_password">Confirm New Password</label>
                  <input type="password" id="confirm_password" name="confirm_password" 
                         placeholder="Re-enter new password">
                </div>
              </div>
            </div>

            <input type="hidden" name="update_profile" value="1">
            <button type="submit" class="btn btn-primary" style="width: 100%;">
              <i class="fas fa-save"></i> Update Personal Information
            </button>
            <button type="button" class="btn btn-outline" id="cancelEditBtn" style="width: 100%; margin-top: 0.5rem;">
              <i class="fas fa-times"></i> Cancel
            </button>
          </div>

          <!-- Training Plan Section (Athletes only) -->
          <?php if ($isAthlete && $userDetails): ?>
          <div class="form-section">
            <h3 class="section-title"><i class="fas fa-dumbbell"></i> Training Plan & Uniform</h3>
            <p class="help-text" style="margin-bottom: 1.5rem; text-align: center;">
              Update your training plan and uniform preferences
            </p>
            
            <div class="plans-container">
              <!-- Basic Plan -->
              <div class="plan-item <?php echo $currentPlan === 'basic' ? 'selected' : ''; ?>" data-plan="basic">
                <input type="radio" id="plan_basic" name="training_plan" value="basic" 
                       <?php echo $currentPlan === 'basic' ? 'checked' : ''; ?>>
                <div class="plan-name">Basic Training</div>
                <div class="plan-price">RM25/month</div>
                <div class="plan-description">Perfect for beginners learning fundamental techniques</div>
                <div class="plan-features">
                  <div class="plan-feature"><i class="fas fa-check"></i> Fundamental techniques</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> Basic self-defense</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> Fitness foundation</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> 2 sessions per week</div>
                </div>
              </div>
              
              <!-- Olahraga & Seni Plan -->
              <div class="plan-item <?php echo $currentPlan === 'olahraga_seni' ? 'selected' : ''; ?>" data-plan="olahraga_seni">
                <input type="radio" id="plan_olahraga_seni" name="training_plan" value="olahraga_seni" 
                       <?php echo $currentPlan === 'olahraga_seni' ? 'checked' : ''; ?>>
                <div class="plan-name">Olahraga & Seni</div>
                <div class="plan-price">RM30/month</div>
                <div class="plan-description">For athletes focused on sports & competition training</div>
                <div class="plan-features">
                  <div class="plan-feature"><i class="fas fa-check"></i> Sports techniques</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> Competition preparation</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> Advanced movements</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> 3 sessions per week</div>
                </div>
              </div>
              
              <!-- Complete Plan -->
              <div class="plan-item <?php echo $currentPlan === 'basic_olahraga_seni' ? 'selected' : ''; ?>" data-plan="basic_olahraga_seni">
                <div class="popular-badge">POPULAR</div>
                <input type="radio" id="plan_complete" name="training_plan" value="basic_olahraga_seni" 
                       <?php echo $currentPlan === 'basic_olahraga_seni' ? 'checked' : ''; ?>>
                <div class="plan-name">Complete Training</div>
                <div class="plan-price">RM40/month</div>
                <div class="plan-description">Full access to all training programs (Best Value)</div>
                <div class="plan-features">
                  <div class="plan-feature"><i class="fas fa-check"></i> All basic techniques</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> Full sports training</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> Competition focus</div>
                  <div class="plan-feature"><i class="fas fa-check"></i> Unlimited sessions</div>
                </div>
              </div>
            </div>

            <!-- Uniform Information -->
            <h4 style="margin: 2rem 0 1rem; color: var(--dark); display: flex; align-items: center; gap: 10px;">
              <i class="fas fa-tshirt"></i> Uniform Selection
            </h4>
            
            <div class="form-grid">
              <div class="form-group required">
                <label>T-shirt Size</label>
                <div class="tshirt-sizes">
                  <?php 
                  $sizes = ['XS', 'S', 'M', 'L', 'XL', 'XXL', 'XXXL'];
                  foreach ($sizes as $size): 
                  ?>
                    <div class="tshirt-size-item <?php echo ($userDetails['tshirt_size'] ?? '') === $size ? 'selected' : ''; ?>" 
                         data-size="<?php echo $size; ?>">
                      <input type="radio" id="size_<?php echo strtolower($size); ?>" name="tshirt_size" 
                             value="<?php echo $size; ?>" 
                             <?php echo ($userDetails['tshirt_size'] ?? '') === $size ? 'checked' : ''; ?> required>
                      <label for="size_<?php echo strtolower($size); ?>"><?php echo $size; ?></label>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
              
              <div class="form-group required">
                <label>Shirt Type</label>
                <div class="shirt-types">
                  <div class="shirt-type-item <?php echo ($userDetails['shirt_type'] ?? '') === 'lengan_pendek' ? 'selected' : ''; ?>" 
                       data-type="lengan_pendek">
                    <input type="radio" id="shirt_lengan_pendek" name="shirt_type" value="lengan_pendek" 
                           <?php echo ($userDetails['shirt_type'] ?? '') === 'lengan_pendek' ? 'checked' : ''; ?> required>
                    <div class="shirt-type-icon"><i class="fas fa-tshirt"></i></div>
                    <div class="shirt-type-name">Lengan Pendek</div>
                    <div class="shirt-type-desc">Short Sleeve</div>
                  </div>
                  
                  <div class="shirt-type-item <?php echo ($userDetails['shirt_type'] ?? '') === 'lengan_panjang' ? 'selected' : ''; ?>" 
                       data-type="lengan_panjang">
                    <input type="radio" id="shirt_lengan_panjang" name="shirt_type" value="lengan_panjang" 
                           <?php echo ($userDetails['shirt_type'] ?? '') === 'lengan_panjang' ? 'checked' : ''; ?> required>
                    <div class="shirt-type-icon"><i class="fas fa-tshirt"></i></div>
                    <div class="shirt-type-name">Lengan Panjang</div>
                    <div class="shirt-type-desc">Long Sleeve</div>
                  </div>
                  
                  <div class="shirt-type-item <?php echo ($userDetails['shirt_type'] ?? '') === 'muslimah' ? 'selected' : ''; ?>" 
                       data-type="muslimah">
                    <input type="radio" id="shirt_muslimah" name="shirt_type" value="muslimah" 
                           <?php echo ($userDetails['shirt_type'] ?? '') === 'muslimah' ? 'checked' : ''; ?> required>
                    <div class="shirt-type-icon"><i class="fas fa-female"></i></div>
                    <div class="shirt-type-name">Muslimah</div>
                    <div class="shirt-type-desc">For female athletes</div>
                  </div>
                </div>
              </div>
            </div>

            <div class="form-group">
              <label for="weight_category">Weight Category (Optional)</label>
              <select id="weight_category" name="weight_category">
                <option value="">Select Weight Category</option>
                <option value="below_29" <?php echo ($userDetails['weight_category'] ?? '') === 'below_29' ? 'selected' : ''; ?>>Below 29kg</option>
                <option value="below_39" <?php echo ($userDetails['weight_category'] ?? '') === 'below_39' ? 'selected' : ''; ?>>Below 39kg</option>
                <option value="below_45" <?php echo ($userDetails['weight_category'] ?? '') === 'below_45' ? 'selected' : ''; ?>>Below 45kg</option>
                <option value="45_50" <?php echo ($userDetails['weight_category'] ?? '') === '45_50' ? 'selected' : ''; ?>>45-50kg</option>
                <option value="51_55" <?php echo ($userDetails['weight_category'] ?? '') === '51_55' ? 'selected' : ''; ?>>51-55kg</option>
                <option value="56_60" <?php echo ($userDetails['weight_category'] ?? '') === '56_60' ? 'selected' : ''; ?>>56-60kg</option>
                <option value="61_65" <?php echo ($userDetails['weight_category'] ?? '') === '61_65' ? 'selected' : ''; ?>>61-65kg</option>
                <option value="66_70" <?php echo ($userDetails['weight_category'] ?? '') === '66_70' ? 'selected' : ''; ?>>66-70kg</option>
                <option value="above_70" <?php echo ($userDetails['weight_category'] ?? '') === 'above_70' ? 'selected' : ''; ?>>Above 70kg</option>
              </select>
            </div>

            <!-- Emergency Contact -->
            <div class="form-grid">
              <div class="form-group required">
                <label for="emergency_contact">Emergency Contact Name</label>
                <input type="text" id="emergency_contact" name="emergency_contact" required 
                       value="<?php echo htmlspecialchars($userDetails['emergency_contact'] ?? ''); ?>"
                       placeholder="Full name of emergency contact">
              </div>
              
              <div class="form-group required">
                <label for="emergency_phone">Emergency Contact Phone</label>
                <input type="tel" id="emergency_phone" name="emergency_phone" required 
                       value="<?php echo htmlspecialchars($userDetails['emergency_phone'] ?? ''); ?>"
                       placeholder="Emergency contact phone number">
              </div>
            </div>

            <!-- Fee Summary -->
            <div class="fee-summary">
              <h4 style="margin-top: 0; text-align: center; color: var(--primary); display: flex; align-items: center; justify-content: center; gap: 10px;">
                <i class="fas fa-receipt"></i> Fee Summary
              </h4>
              <div class="fee-item">
                <span class="fee-label">Monthly Training Fee:</span>
                <span class="fee-amount">RM<span id="monthlyAmount"><?php echo number_format($currentMonthlyFee, 2); ?></span></span>
              </div>
              <div class="fee-item">
                <span class="fee-label">Registration Fee:</span>
                <span class="fee-amount">RM40.00</span>
              </div>
              <div class="fee-item">
                <span class="fee-label">Total First Payment:</span>
                <span class="fee-amount">RM<span id="totalAmount"><?php echo number_format($currentMonthlyFee + 40.00, 2); ?></span></span>
              </div>
              <div style="text-align: center; margin-top: 12px; color: var(--primary); font-size: 0.9rem; display: flex; align-items: center; justify-content: center; gap: 15px; flex-wrap: wrap;">
                <span><i class="fas fa-tshirt"></i> Includes GETAS Uniform</span>
                <span><i class="fas fa-credit-card"></i> Payment instructions after update</span>
              </div>
            </div>

            <input type="hidden" name="update_plan" value="1">
            <button type="submit" class="btn btn-primary" style="width: 100%;">
              <i class="fas fa-sync-alt"></i> Update Training Plan & Uniform
            </button>
            <button type="button" class="btn btn-outline" id="cancelPlanBtn" style="width: 100%; margin-top: 0.5rem;">
              <i class="fas fa-times"></i> Cancel
            </button>
          </div>
          <?php endif; ?>
        </form>
      </div>
    </div>
  </div>

  <script>
    document.addEventListener('DOMContentLoaded', function() {
      // Edit profile functionality
      const editProfileBtn = document.getElementById('editProfileBtn');
      const editFormContainer = document.getElementById('editFormContainer');
      const cancelEditBtn = document.getElementById('cancelEditBtn');
      const cancelPlanBtn = document.getElementById('cancelPlanBtn');

      if (editProfileBtn && editFormContainer) {
        editProfileBtn.addEventListener('click', function() {
          editFormContainer.classList.add('active');
          // Scroll to the form
          editFormContainer.scrollIntoView({ behavior: 'smooth' });
        });

        // Cancel buttons
        if (cancelEditBtn) {
          cancelEditBtn.addEventListener('click', function() {
            editFormContainer.classList.remove('active');
          });
        }

        if (cancelPlanBtn) {
          cancelPlanBtn.addEventListener('click', function() {
            editFormContainer.classList.remove('active');
          });
        }
      }

      // Plan selection
      const planItems = document.querySelectorAll('.plan-item');
      const tshirtSizeItems = document.querySelectorAll('.tshirt-size-item');
      const shirtTypeItems = document.querySelectorAll('.shirt-type-item');
      const monthlyAmount = document.getElementById('monthlyAmount');
      const totalAmount = document.getElementById('totalAmount');
      
      // Update plan selection and calculate fees
      function updatePlanSelection() {
        const selectedPlan = document.querySelector('input[name="training_plan"]:checked');
        
        let monthlyFee = 0;
        
        // Calculate monthly fee based on selection
        if (selectedPlan) {
          switch(selectedPlan.value) {
            case 'basic':
              monthlyFee = 25.0;
              break;
            case 'olahraga_seni':
              monthlyFee = 30.0;
              break;
            case 'basic_olahraga_seni':
              monthlyFee = 40.0;
              break;
          }
        }
        
        // Update visual selection
        planItems.forEach(item => {
          const radio = item.querySelector('input[type="radio"]');
          if (radio && radio.checked) {
            item.classList.add('selected');
          } else {
            item.classList.remove('selected');
          }
        });
        
        // Update fee display
        if (monthlyAmount && totalAmount) {
          monthlyAmount.textContent = monthlyFee.toFixed(2);
          totalAmount.textContent = (monthlyFee + 40.00).toFixed(2);
        }
      }
      
      // Plan item click handlers
      planItems.forEach(item => {
        item.addEventListener('click', function(e) {
          if (e.target.type !== 'radio') {
            const radio = this.querySelector('input[type="radio"]');
            if (radio) {
              radio.checked = true;
              updatePlanSelection();
            }
          }
        });
      });
      
      // T-shirt size click handlers
      tshirtSizeItems.forEach(item => {
        item.addEventListener('click', function(e) {
          if (e.target.type !== 'radio') {
            const radio = this.querySelector('input[type="radio"]');
            if (radio) {
              radio.checked = true;
              tshirtSizeItems.forEach(opt => opt.classList.remove('selected'));
              this.classList.add('selected');
            }
          }
        });
      });
      
      // Shirt type click handlers
      shirtTypeItems.forEach(item => {
        item.addEventListener('click', function(e) {
          if (e.target.type !== 'radio') {
            const radio = this.querySelector('input[type="radio"]');
            if (radio) {
              radio.checked = true;
              shirtTypeItems.forEach(opt => opt.classList.remove('selected'));
              this.classList.add('selected');
            }
          }
        });
      });
      
      // Initialize
      updatePlanSelection();
      
      // Password confirmation validation
      const newPassword = document.getElementById('new_password');
      const confirmPassword = document.getElementById('confirm_password');
      
      function validatePassword() {
        if (newPassword && confirmPassword) {
          if (newPassword.value !== confirmPassword.value && confirmPassword.value !== '') {
            confirmPassword.style.borderColor = 'var(--danger)';
          } else {
            confirmPassword.style.borderColor = newPassword.value ? 'var(--success)' : '#E5E7EB';
          }
        }
      }
      
      if (newPassword) newPassword.addEventListener('input', validatePassword);
      if (confirmPassword) confirmPassword.addEventListener('input', validatePassword);
    });
  </script>
</body>
</html>