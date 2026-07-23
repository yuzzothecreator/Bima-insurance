<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); } // Safer start
$_SESSION = array(); // Clear session array
// --->>> Cookie Deletion Block <<<---
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000,
        $params["path"], $params["domain"],
        $params["secure"], $params["httponly"]
    );
}
// --->>> End Cookie Deletion <<<---
session_destroy(); // Destroy server-side data
header("Location: login.php?logout=success"); // Redirect WITH success message
exit();
?>