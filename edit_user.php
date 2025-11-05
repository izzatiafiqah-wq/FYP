<?php
session_start();
require_once 'db.php';

// Check if user is admin
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit;
}

$message = "";
$user_id = $_GET['id'] ?? 0;

// Get user data
try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user_data = $stmt->fetch();
    
    if (!$user_data) {
        $message = "❌ User not found.";
    }
} catch (Exception $e) {
    $message = "❌ Error loading user: " . $e->getMessage();
}

if ($_SERVER["REQUEST_METHOD"] === "POST" && $user_data) {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $role = $_POST['role'] ?? 'athlete';
    $status = $_POST['status'] ?? 'active';
    $password = $_POST['password'] ?? '';

    // Validation
    if (!$fullName || !$email) {
        $message = "❌ Name and email are required.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "❌ Invalid email format.";
    } elseif ($password && strlen($password) < 6) {
        $message = "❌ Password must be at least 6 characters.";
    } else {
        try {
            // Check if email exists (excluding current user)
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $stmt->execute([$email, $user_id]);
            
            if ($stmt->fetch()) {
                $message = "❌ Email already exists.";
            } else {
                // Update user
                if ($password) {
                    $hash = password_hash($password, PASSWORD_BCRYPT);
                    $stmt = $pdo->prepare("
                        UPDATE users SET full_name = ?, email = ?, phone = ?, address = ?, 
                        role = ?, status = ?, password_hash = ? WHERE id = ?
                    ");
                    $stmt->execute([$fullName, $email, $phone, $address, $role, $status, $hash, $user_id]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE users SET full_name = ?, email = ?, phone = ?, address = ?, 
                        role = ?, status = ? WHERE id = ?
                    ");
                    $stmt->execute([$fullName, $email, $phone, $address, $role, $status, $user_id]);
                }
                
                $message = "✅ User updated successfully!";
                // Refresh user data
                $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
                $stmt->execute([$user_id]);
                $user_data = $stmt->fetch();
            }
        } catch (Exception $e) {
            $message = "❌ Failed to update user: " . $e->getMessage();
        }
    }
}
?>

<!-- Similar HTML structure as add_user.php but for editing -->