<?php
// db.php - Updated PDO Connection

// Database configuration
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'clat_getas'); // Changed to your actual database name
define('DB_USER', 'root');
define('DB_PASS', '');

// PDO options
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES => false,
    PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    PDO::ATTR_PERSISTENT => false,
];

try {
    // Create PDO connection
    $pdo = new PDO(
        "mysql:host=" . DB_HOST . ";port=" . DB_PORT . ";dbname=" . DB_NAME . ";charset=utf8mb4",
        DB_USER,
        DB_PASS,
        $options
    );
    
    // Connection successful - uncomment for debugging
    // error_log("✅ Database connected successfully to: " . DB_NAME);
    
} catch (PDOException $e) {
    // More specific exception handling
    error_log("Database Connection Error: " . $e->getMessage());
    
    // Display user-friendly message
    if (ini_get('display_errors')) {
        die("Database connection failed: " . $e->getMessage());
    } else {
        die("Service temporarily unavailable. Please try again later.");
    }
}

// Function to get connection (useful for reuse)
function getDBConnection() {
    global $pdo;
    return $pdo;
}

// For backward compatibility with your existing mysqli code
function getMysqliConnection() {
    $mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    if ($mysqli->connect_error) {
        die("MySQLi connection failed: " . $mysqli->connect_error);
    }
    return $mysqli;
}
?>