<?php
session_start();

// Optional security enhancements
if (isset($_SESSION['user'])) {
    // Log the logout event
    error_log("Logout: User " . $_SESSION['user']['email']);
}

// Completely destroy session
$_SESSION = array(); // Clear session data

// Destroy session cookie
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}

session_destroy();

// Redirect to home with success message
header("Location: index.php?message=logged_out");
exit;
?>