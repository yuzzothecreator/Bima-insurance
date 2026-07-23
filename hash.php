<?php

// --- Database Connection ---
// UPDATED with your specific details
$db_host = 'localhost'; // Assuming default XAMPP/installation host
$db_name = 'baraka';     // Your database name
$db_user = 'root';       // Your database username
$db_pass = '';           // Your database password (empty string)
$charset = 'utf8mb4';

$dsn = "mysql:host=$db_host;dbname=$db_name;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Trigger exceptions on errors
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Fetch results as associative arrays
    PDO::ATTR_EMULATE_PREPARES   => false,                  // Use native prepared statements
];

try {
     // Create the PDO connection object
     $pdo = new PDO($dsn, $db_user, $db_pass, $options);
} catch (\PDOException $e) {
     // Log the error or display a user-friendly message in production
     error_log("Database Connection Error: " . $e->getMessage());
     // Stop script execution if connection fails - improved error message
     die("Database connection failed. Please check if the database '{$db_name}' exists and the credentials (user '{$db_user}' with the specified password) are correct.");
}

// --- User Data and Hashing ---
$plain_password = 'admin123';
// Hash the password using PHP's recommended method (bcrypt)
$hashed_password = password_hash($plain_password, PASSWORD_DEFAULT);

$username_to_insert = 'admin';
$role_to_insert = 'admin'; // <<< IMPORTANT: Verify 'admin' is a valid option in your 'role' ENUM definition in the 'users' table!

// --- SQL Insertion ---
// Adjusted SQL based on your previously provided table structure:
// - Uses the 'password' column (not 'password_hash')
// - Inserts 'username', 'password', 'role'
$sql = "INSERT INTO users (username, password, role) VALUES (?, ?, ?)";

try {
    $stmt = $pdo->prepare($sql);
    // Execute with the values in the correct order: username, hashed password, role
    $stmt->execute([$username_to_insert, $hashed_password, $role_to_insert]);

    echo "User '{$username_to_insert}' inserted successfully into the 'users' table in the '{$db_name}' database.";

} catch (\PDOException $e) {
    error_log("Database Insertion Error: " . $e->getMessage());

    // Provide more specific feedback
    if ($e->getCode() == '23000') { // Integrity constraint violation (usually duplicate key)
         echo "Error: Username '{$username_to_insert}' likely already exists in the 'users' table within the '{$db_name}' database.";
    } elseif (strpos($e->getMessage(), 'Data truncated for column \'role\'') !== false) {
         // Check specifically if the error message indicates an invalid ENUM value
         echo "Error: The role '{$role_to_insert}' is not a valid value for the 'role' column in your 'users' table. Please check the ENUM definition.";
    } else {
         // General error
         echo "An error occurred while inserting the user into the '{$db_name}' database: " . $e->getMessage();
    }
}

?>