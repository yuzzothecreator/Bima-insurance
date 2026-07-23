<?php
// login.php - Handles user login and role-based redirection
// REWRITTEN - Adjusted session handling timing

// Quiet errors in the browser; keep them in the log
error_reporting(E_ALL);
ini_set('display_errors', 0);

// Start session if not already started
// NOTE: It's crucial session_start() is called BEFORE any output or session access
// Ensure no whitespace or HTML before this line in your actual file.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Redirect if already logged in ---
if (isset($_SESSION['user']) && isset($_SESSION['user']['id']) && isset($_SESSION['user']['role'])) {
    $role = $_SESSION['user']['role'];
    $redirect_map = [
        'admin' => 'admin/dashboard.php',
        'company_admin' => 'company_admin/dashboard.php',
        'assessor' => 'assessor/dashboard.php',
        'member' => 'member/dashboard.php',
        'police' => 'police/dashboard.php',
        'fire_brigade' => 'fire_brigade/dashboard.php',
        'local_gov' => 'local_gov/dashboard.php',
        'doctor' => 'Doctor/dashboard.php'
    ];
    $destination = $redirect_map[$role] ?? 'login.php?error=InvalidRoleRedirect'; // Specific error if role fails mapping
    // Prevent redirecting to login page if already on login page
    if (basename($_SERVER['PHP_SELF']) !== 'login.php' || $destination !== 'login.php') {
       header("Location: " . $destination);
       exit();
    }
}

// --- Variables ---
$error_message = '';
$success_message = '';
$input_username = ''; // For repopulating form
$db_connection_ok = false;
$pdo = null;

// --- Database Connection ---
try {
    require_once 'includes/db.php'; // Provides $pdo
    if (isset($pdo) && $pdo instanceof PDO) {
        $db_connection_ok = true;
        // Ensure error mode is set
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    } else {
        $error_message = "Database connection object failed. Check includes/db.php.";
        error_log("Login Error: Failed to instantiate PDO object from db.php");
    }
} catch (Throwable $e) { // Catch broader errors like file not found
    $error_message = "Error loading database configuration or file missing.";
    error_log("Login Error: Failed to include/connect DB - " . $e->getMessage());
}

// --- Handle Login Form Submission ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && $db_connection_ok) {
    $input_username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($input_username) || empty($password)) {
        $error_message = "Please enter both username/email and password.";
    } else {
        try {
            // Fetch user by username OR email using UNIQUE placeholders
            $sql = "SELECT id, username, password, full_name, email, role, avatar, company_id
                    FROM users
                    WHERE username = :login_user OR email = :login_email
                    LIMIT 1";
            $stmt = $pdo->prepare($sql);
            if (!$stmt) { throw new PDOException("Failed to prepare user selection query."); }

            $params = [
                ':login_user' => $input_username,
                ':login_email' => $input_username
            ];

            if (!$stmt->execute($params)) {
                 $errorInfo = $stmt->errorInfo();
                 throw new PDOException("Failed to execute user selection query: " . ($errorInfo[2] ?? 'Unknown error'));
            }

            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            // Verify user exists and password is correct
            if ($user && password_verify($password, $user['password'])) {
                // Password is correct

                // ** 1. Regenerate session ID BEFORE setting new data **
                session_regenerate_id(true); // Prevent session fixation

                // ** 2. Store user data in session **
                $_SESSION['user'] = [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'full_name' => $user['full_name'],
                    'email' => $user['email'],
                    'role' => $user['role'],
                    'avatar' => $user['avatar'] ?? 'assets/images/avatars/default.png',
                    'company_id' => $user['company_id']
                ];

                // ** 3. Role-based redirection **
                $role = $user['role'];
                $redirect_map = [
                    'admin' => 'admin/dashboard.php',
                    'company_admin' => 'company_admin/dashboard.php',
                    'assessor' => 'assessor/dashboard.php',
                    'member' => 'member/dashboard.php',
                    'police' => 'police/dashboard.php',
                    'fire_brigade' => 'fire_brigade/dashboard.php',
                    'local_gov' => 'local_gov/dashboard.php',
                    'doctor' => 'Doctor/dashboard.php',
                ];
                $destination = $redirect_map[$role] ?? 'login.php?error=InvalidRole';

                // ** 4. Explicitly close session write before redirect **
                session_write_close();

                header("Location: " . $destination);
                exit();

            } else {
                // Invalid credentials
                $error_message = "Invalid username, email, or password.";
                error_log("Failed login attempt for user: " . $input_username);
            }

        } catch (PDOException $e) {
            $error_message = "Database error during login. Please check logs (Code: PDO-" . $e->getCode() . ").";
            error_log("Login PDOException [Code: {$e->getCode()}]: " . $e->getMessage());
        } catch (Exception $e) {
             $error_message = "An unexpected error occurred.";
             error_log("Login Exception: " . $e->getMessage());
        }
    }
} elseif ($_SERVER["REQUEST_METHOD"] == "POST" && !$db_connection_ok) { /* Error msg already set */ }



// --- Handle potential error/success messages passed via GET / session ---
if (isset($_GET['error'])) {
    $code = $_GET['error'];
    $map = [
        'AccessDenied' => 'Please sign in with an authorized account.',
        'InvalidRole' => 'Your account role is not recognized. Contact support.',
        'InvalidRoleRedirect' => 'Unable to route your role. Contact support.',
    ];
    $error_message = $map[$code] ?? 'Sign-in required.';
}
if (isset($_GET['logout'])) {
    $success_message = 'You have been signed out successfully.';
}
if (isset($_GET['registered']) || !empty($_SESSION['register_success'])) {
    $success_message = $_SESSION['register_success'] ?? 'Registration successful. You can now sign in.';
    unset($_SESSION['register_success']);
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - ClaimsPro</title>
    <link rel="stylesheet" href="assets/css/app.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body class="auth-page">
    <div class="auth-card">
        <div class="brand-row">
            <span class="brand-mark">CP</span>
            <strong style="color:var(--navy);">ClaimsPro</strong>
        </div>
        <h1>Welcome back</h1>
        <p class="subtitle">Sign in to manage claims for your role.</p>

        <?php if (!empty($error_message)): ?>
            <div class="message message-error"><i class="fas fa-triangle-exclamation"></i> <?= htmlspecialchars($error_message) ?></div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="message message-success"><i class="fas fa-circle-check"></i> <?= htmlspecialchars($success_message) ?></div>
        <?php endif; ?>

        <form action="login.php" method="POST" novalidate>
            <div class="form-group">
                <label for="username">Username or email</label>
                <input type="text" id="username" name="username" value="<?= htmlspecialchars($input_username) ?>" required autocomplete="username">
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required autocomplete="current-password">
            </div>
            <button type="submit" class="btn btn-navy btn-block"><i class="fas fa-right-to-bracket"></i> Sign in</button>
        </form>

        <div class="auth-links">
            <a href="register.php">Create an account</a>
            ·
            <a href="index.php">Back to home</a>
        </div>
    </div>
</body>
</html>
