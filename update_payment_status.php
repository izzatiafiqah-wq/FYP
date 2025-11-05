<?php
session_start();
require_once 'db.php';

if (empty($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: admin_login.php");
    exit;
}

$id = $_GET['id'] ?? null;
$status = $_GET['status'] ?? null;

if ($id && $status) {
    try {
        $stmt = $pdo->prepare("UPDATE payments SET status = ? WHERE id = ?");
        $stmt->execute([$status, $id]);
        
        header("Location: manage_payments.php?message=Payment status updated successfully");
        exit;
    } catch (Exception $e) {
        header("Location: manage_payments.php?message=Error updating payment status");
        exit;
    }
}

header("Location: manage_payments.php");
exit;
?>