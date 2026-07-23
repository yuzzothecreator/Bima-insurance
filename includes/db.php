<?php
// Database configuration
$db_host = 'localhost'; // Or your database host (e.g., 127.0.0.1)
$db_name = 'baraka';    // Your database name
$db_user = 'root';      // Your database username (replace with your actual username)
$db_pass = '';          // Your database password (replace with your actual password)
$charset = 'utf8mb4';

// Set up DSN (Data Source Name)
$dsn = "mysql:host=$db_host;dbname=$db_name;charset=$charset";

// Set PDO options
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Throw exceptions on errors
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Fetch associative arrays by default
    PDO::ATTR_EMULATE_PREPARES   => false,                  // Use native prepared statements
];

try {
    // Create a PDO instance (connect to the database)
    $pdo = new PDO($dsn, $db_user, $db_pass, $options);
} catch (\PDOException $e) {
    // Handle connection error gracefully
    // In a production environment, log the error instead of displaying it directly
    error_log("Database Connection Error: " . $e->getMessage());
    // Display a generic error message to the user
    die("Database connection failed. Please try again later or contact support.");
}

// Note: It's generally recommended NOT to call session_start() in this file
// if it's already called in the main scripts (like login.php, register.php, index.php).
// Call session_start() once at the beginning of the script that requires session access.

?>
