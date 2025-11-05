<?php
session_start();
require_once 'db.php';

// Check if user is admin
if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit;
}

$user_id = $_GET['id'] ?? 0;

if ($user_id) {
    try {
        // Prevent self-deletion
        if ($user_id == $_SESSION['user']['id']) {
            $_SESSION['message'] = "❌ You cannot delete your own account.";
        } else {
            // Soft delete (update status to inactive) or hard delete
            $stmt = $pdo->prepare("UPDATE users SET status = 'inactive' WHERE id = ?");
            $stmt->execute([$user_id]);
            
            // Or hard delete:
            // $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
            // $stmt->execute([$user_id]);
            
            $_SESSION['message'] = "✅ User deleted successfully!";
        }
    } catch (Exception $e) {
        $_SESSION['message'] = "❌ Failed to delete user: " . $e->getMessage();
    }
}

header("Location: manage_users.php");
exit;