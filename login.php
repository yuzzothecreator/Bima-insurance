<?php
// login.php - Handles user login and role-based redirection
// REWRITTEN - Adjusted session handling timing

// Force Error Reporting during debugging (REMOVE FOR PRODUCTION)
error_reporting(E_ALL);
ini_set('display_errors', 1);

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
        'doctor' => 'doctor/dashboard.php'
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
                $redirect_map = [ /* Same map as before */ 'admin' => 'admin/dashboard.php', 'company_admin' => 'company_admin/dashboard.php', 'assessor' => 'assessor/dashboard.php', 'member' => 'member/dashboard.php', 'police' => 'police/dashboard.php', 'fire_brigade' => 'fire_brigade/dashboard.php', 'local_gov' => 'local_gov/dashboard.php', 'doctor' => 'doctor/dashboard.php' ];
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


// --- Handle potential error/success messages passed via GET ---
if (isset($_GET['error'])) { /* ... handle errors ... */ }
if (isset($_GET['logout'])) { /* ... handle logout ... */ }
if (isset($_GET['registered'])) { /* ... handle registration ... */ }

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - ClaimsPro</title>
    <style>
        /* === Internal CSS for Login Page === */
        :root {
            /* Theme variables */
            --oxford-blue: #002147;
            --oxford-light-blue: #1a4b8c;
            --oxford-dark: #001021;
            --oxford-white: #f8f9fa;
            --oxford-gray: #6c757d;
            --dark-gray: #495057;
            --light-gray: #e9ecef;
            --border-color: #ced4da;
            --text-color: #212529;
            --error-text: #721c24;
            --error-bg: #f8d7da;
            --error-border: #f5c6cb;
            --success-text: #155724;
            --success-bg: #d4edda;
            --success-border: #c3e6cb;
            --focus-ring-color: rgba(0, 33, 71, 0.25);
            --font-family: 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html, body {
            height: 100%;
        }

        body {
            font-family: var(--font-family);
            background-color: var(--oxford-white);
            display: flex;
            justify-content: center;
            align-items: center;
            line-height: 1.6;
            color: var(--text-color);
        }

        .login-container {
            background-color: #fff;
            padding: 40px 50px;
            border-radius: 10px;
            box-shadow: 0 5px 25px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 450px;
            text-align: center;
        }

        .login-logo img {
            max-width: 150px;
            margin-bottom: 25px;
        }

        .login-container h1 {
            color: var(--oxford-blue);
            margin-bottom: 10px;
            font-size: 1.8rem;
            font-weight: 600;
        }

        .login-container p {
            color: var(--dark-gray);
            margin-bottom: 30px;
            font-size: 1rem;
        }

        .form-group {
            margin-bottom: 20px;
            text-align: left;
        }

        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--text-color);
            font-size: 0.95rem;
        }

        .form-group input[type="text"],
        .form-group input[type="email"],
        .form-group input[type="password"] {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--border-color);
            border-radius: 6px;
            font-size: 1rem;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }

        .form-group input:focus {
            border-color: var(--oxford-light-blue);
            outline: none;
            box-shadow: 0 0 0 3px var(--focus-ring-color);
        }

        .login-button {
            background-color: var(--oxford-blue);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 6px;
            cursor: pointer;
            font-size: 1.1rem;
            font-weight: 500;
            transition: background-color 0.3s ease;
            width: 100%;
            margin-top: 10px;
            display: inline-flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
        }

        .login-button:hover {
            background-color: var(--oxford-dark);
        }

        .login-links {
            margin-top: 25px;
            font-size: 0.9rem;
        }

        .login-links a {
            color: var(--oxford-blue);
            text-decoration: none;
            margin: 0 10px;
        }

        .login-links a:hover {
            text-decoration: underline;
            color: var(--oxford-light-blue);
        }

        .message {
            padding: 12px 15px;
            margin-bottom: 20px;
            border-radius: 6px;
            font-size: 0.9rem;
            border: 1px solid transparent;
            text-align: left;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .message i {
            font-size: 1.1em;
            flex-shrink: 0;
        }

        .message-error {
            color: var(--error-text);
            background-color: var(--error-bg);
            border-color: var(--error-border);
        }

        .message-success {
            color: var(--success-text);
            background-color: var(--success-bg);
            border-color: var(--success-border);
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="login-container">
        <div class="login-logo">
            <img src="assets/images/logo.png" alt="ClaimsPro Logo" onerror="this.style.display='none'; this.onerror=null;">
        </div>
        <h1>Welcome Back!</h1>
        <p>Please sign in to continue</p>

        <?php if (!empty($error_message)): ?>
            <div class="message message-error"> <i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($error_message) ?> </div>
        <?php endif; ?>
        <?php if (!empty($success_message)): ?>
            <div class="message message-success"> <i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_message) ?> </div>
        <?php endif; ?>

        <form action="login.php" method="POST" novalidate>
            <div class="form-group">
                <label for="username">Username or Email</label>
                <input type="text" id="username" name="username" value="<?= htmlspecialchars($input_username) ?>" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password" required>
            </div>
            <button type="submit" class="login-button"> <i class="fas fa-sign-in-alt"></i> Sign In </button>
        </form>

        <div class="login-links">
            <a href="register.php">Create an Account</a> | <a href="forgot_password.php">Forgot Password?</a>
        </div>
    </div>
</body>
</html>