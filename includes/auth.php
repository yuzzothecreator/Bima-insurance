<?php
/**
 * Authentication Functions
 *
 * This file contains functions related to user authentication and session management.
 * NOTE: session_start() should be called *before* including this file in your main script (like index.php).
 */

// Do NOT call session_start() here if it's already called in the main script (e.g., index.php)
// If you are unsure, it's generally safer to have it only in the main entry point script.
// // session_start(); // <-- Usually commented out or removed here

require_once 'db.php'; // Include database connection if needed for user lookup

/**
 * Authenticates the current user based on session data.
 *
 * Checks if user information is stored in the session. If found,
 * it retrieves the user details. Otherwise, it returns default
 * 'guest' user information.
 *
 * In a real application, you might add extra checks here, like:
 * - Verifying the session against a database record.
 * - Checking session expiration.
 * - Validating user status (e.g., is the account active?).
 *
 * @return array An array containing the user's details (id, full_name, role, avatar)
 * or default guest information if not logged in.
 */
function authenticateUser(): array
{
    // Check if user data exists in the session
    if (isset($_SESSION['user_id']) && isset($_SESSION['user_role'])) {
        // User is logged in - return their data from the session
        // You might want to fetch fresh data from the DB here instead
        // based on $_SESSION['user_id'] for security or up-to-date info.
        return [
            'id'        => $_SESSION['user_id'],
            'full_name' => $_SESSION['user_full_name'] ?? 'Logged In User', // Provide default if name isn't set
            'role'      => $_SESSION['user_role'],
            'avatar'    => $_SESSION['user_avatar'] ?? 'default.png' // Provide default avatar
        ];
    } else {
        // User is not logged in - return guest data
        // Optionally, you could redirect to a login page here:
        // header('Location: login.php');
        // exit;
        return [
            'id'        => null,
            'full_name' => 'Guest User',
            'role'      => 'guest',
            'avatar'    => 'default.png'
        ];
    }
}

/**
 * Logs a user in by setting session variables.
 *
 * !! SECURITY WARNING !!
 * This is a VERY basic example. A real login function MUST:
 * 1. Sanitize input (username/email, password).
 * 2. Fetch user data from the database based on username/email.
 * 3. Use password_verify() to compare the submitted password against a hashed password stored in the database.
 * 4. Regenerate the session ID upon successful login using session_regenerate_id(true) to prevent session fixation.
 * 5. Set appropriate session variables.
 *
 * @param string $username The username provided by the user.
 * @param string $password The password provided by the user.
 * @param PDO $pdo The database connection object.
 * @return bool True on successful login, false otherwise.
 */
function loginUser(string $username, string $password, PDO $pdo): bool
{
    // !! Basic Example - Replace with secure database lookup and password verification !!
    try {
        $stmt = $pdo->prepare("SELECT id, full_name, role, password_hash, avatar FROM users WHERE username = :username LIMIT 1");
        $stmt->bindParam(':username', $username);
        $stmt->execute();
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password_hash'])) {
            // Password is correct - Regenerate session ID for security
            session_regenerate_id(true);

            // Store user info in session
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['user_full_name'] = $user['full_name'];
            $_SESSION['user_role'] = $user['role'];
            $_SESSION['user_avatar'] = $user['avatar'] ?? 'default.png';
            $_SESSION['logged_in_time'] = time(); // Optional: track login time

            return true; // Login successful
        } else {
            // Invalid username or password
            return false;
        }
    } catch (PDOException $e) {
        // Log error properly in a real application
        // error_log("Login database error: " . $e->getMessage());
        return false; // Database error during login
    }
}

/**
 * Logs the current user out.
 *
 * Destroys the session data and redirects to the login page.
 */
function logoutUser(): void
{
    // Unset all session variables
    $_SESSION = [];

    // If using session cookies, delete the cookie
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }

    // Finally, destroy the session.
    session_destroy();

    // Redirect to login page (or home page)
    header('Location: login.php'); // Adjust the redirection target as needed
    exit; // Ensure script stops execution after redirection
}

?>
