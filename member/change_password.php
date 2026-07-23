<?php
// Start session at the very beginning
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
// Correctly check the session array structure set during login
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'member') {
    // Redirect if not logged in or not a member
    header("Location: ../login.php");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed

// --- User Information (Member) ---
$current_user = [
    'id'        => $_SESSION['user']['id'], // Get ID from the correct session variable
    'full_name' => $_SESSION['user']['full_name'] ?? $_SESSION['user']['username'] ?? 'Member',
    'username'  => $_SESSION['user']['username'] ?? 'member_user',
    'role'      => $_SESSION['user']['role'],
    'avatar'    => $_SESSION['user']['avatar'] ?? '../assets/images/avatars/default.png' // Adjust path
];
$user_role = $current_user['role'];
$full_name = $current_user['full_name'];
$member_id = $current_user['id']; // Use the correctly fetched ID

// Initialize variables
$error = '';
$success = '';

// --- Handle Form Submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['new_password'])) {
    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) { // Use hash_equals for timing attack resistance
        $error = "Invalid request. Please try again.";
    } else {
        // Get passwords from POST data
        $new_password = $_POST['new_password'];
        $confirm_password = $_POST['confirm_password'];

        // --- Validate Password ---
        if (empty($new_password)) {
            $error = "New password cannot be empty.";
        } elseif (strlen($new_password) < 8) {
            $error = "Password must be at least 8 characters long.";
        } elseif ($new_password !== $confirm_password) {
            $error = "Passwords do not match.";
        } else {
            // --- Update Password in Database ---
            // Hash the new password securely
            $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

            if ($hashed_password === false) {
                 $error = "Failed to process password. Please try again.";
                 error_log("Password hashing failed for user ID: " . $member_id);
            } else {
                try {
                    // ** FIX: Use correct column name 'password' based on schema **
                    $stmt = $pdo->prepare("UPDATE users SET password = :hashed_password WHERE id = :user_id");
                    $stmt->bindParam(':hashed_password', $hashed_password, PDO::PARAM_STR);
                    $stmt->bindParam(':user_id', $member_id, PDO::PARAM_INT);

                    if ($stmt->execute()) {
                        $success = "Password changed successfully!";

                        // Regenerate session ID for security after password change
                        session_regenerate_id(true);

                        // Update session timestamp or any other relevant session data if needed
                        $_SESSION['last_activity'] = time();

                        // Unset old CSRF token and generate a new one after successful action
                        unset($_SESSION['csrf_token']);

                    } else {
                        $error = "Failed to change the password. Please try again.";
                    }
                } catch (PDOException $e) {
                    error_log("Password change error for user ID $member_id: " . $e->getMessage());
                    $error = "A database error occurred. Please try again later.";
                }
            }
        }
    }
     // Regenerate CSRF token even if there was an error, or on initial load
     if (!isset($_SESSION['csrf_token']) || !empty($error) || !empty($success)) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
     }
} elseif (!isset($_SESSION['csrf_token'])) {
     // Generate CSRF token on initial page load
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Change Password - Member | ClaimsPro</title>
    <style>
        /* --- Base CSS & Layout CSS (Same theme as other dashboards) --- */
        :root { /* Theme variables */
             --oxford-blue: #002147; --oxford-light-blue: #6fa8dc; --oxford-gold: #ffd700;
            --oxford-white: #f8f8f8; --oxford-gray: #e6e6e6; --success-green: #4CAF50;
            --warning-orange: #FF9800; --error-red: #F44336; --info-blue: #2196F3;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { display: flex; min-height: 100vh; background-color: var(--oxford-white); color: #333; transition: margin-left 0.3s ease; }
        /* --- Sidebar, Header, Toggle CSS (Include from previous files) --- */
        .sidebar { width: 280px; background-color: var(--oxford-blue); color: white; padding: 20px 0; height: 100vh; position: fixed; top: 0; left: 0; transition: width 0.3s ease; box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1); z-index: 1000; display: flex; flex-direction: column; }
        .sidebar-header { padding: 0 20px 20px; border-bottom: 1px solid var(--oxford-light-blue); margin-bottom: 20px; display: flex; align-items: center; flex-shrink: 0; }
        .sidebar-header img { width: 40px; height: 40px; margin-right: 10px; object-fit: cover; background-color: var(--oxford-light-blue); border-radius: 4px; transition: margin 0.3s ease; }
        .sidebar-header h2 { color: var(--oxford-gold); font-size: 1.5rem; white-space: nowrap; overflow: hidden; transition: opacity 0.3s ease; }
        .sidebar-menu { list-style: none; flex-grow: 1; overflow-y: auto; }
        .sidebar-menu li { margin-bottom: 5px; }
        .sidebar-menu a { display: flex; align-items: center; color: white; padding: 12px 20px; text-decoration: none; transition: background-color 0.3s, border-left 0.3s; border-left: 4px solid transparent; white-space: nowrap; overflow: hidden; }
        .sidebar-menu a:hover { background-color: rgba(255, 255, 255, 0.1); border-left-color: var(--oxford-gold); }
        .sidebar-menu a.active { background-color: rgba(255, 255, 255, 0.2); border-left-color: var(--oxford-gold); font-weight: 600; }
        .sidebar-menu i { width: 24px; min-width: 24px; text-align: center; margin-right: 12px; font-size: 1.1rem; transition: margin 0.3s ease; }
        .sidebar-menu span { transition: opacity 0.3s ease; }
        .menu-divider { height: 1px; background-color: rgba(255, 255, 255, 0.1); margin: 15px 20px; }
        .sidebar-footer { padding: 15px 20px; margin-top: auto; border-top: 1px solid var(--oxford-light-blue); font-size: 0.8rem; color: rgba(255, 255, 255, 0.7); white-space: nowrap; overflow: hidden; transition: opacity 0.3s ease; }
        .main-content { margin-left: 280px; width: calc(100% - 280px); padding: 30px; transition: margin-left 0.3s ease, width 0.3s ease; }
        .header { display: flex; align-items: center; padding: 15px 25px; background-color: white; box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); margin-bottom: 30px; border-radius: 8px; flex-wrap: wrap; }
        .sidebar-toggle-btn { background: none; border: none; color: var(--oxford-blue); font-size: 1.5rem; cursor: pointer; padding: 5px 10px; margin-right: 15px; line-height: 1; }
        .sidebar-toggle-btn:hover { color: var(--oxford-light-blue); }
        .header h1 { color: var(--oxford-blue); font-size: 1.8rem; flex-grow: 1; margin-right: 15px; margin-bottom: 5px; }
        .user-info { display: flex; align-items: center; margin-left: auto; }
        .user-info img { width: 40px; height: 40px; border-radius: 50%; margin-right: 12px; border: 2px solid var(--oxford-light-blue); object-fit: cover; background-color: var(--oxford-gray); }
        .user-details { display: flex; flex-direction: column; text-align: right; }
        .user-name { font-weight: 600; color: #333; }
        .user-role { font-size: 0.8rem; color: var(--oxford-light-blue); margin-top: 2px; text-transform: capitalize; }
        body.sidebar-collapsed .sidebar { width: 80px; }
        body.sidebar-collapsed .sidebar .sidebar-header { padding-left: 0; padding-right: 0; justify-content: center; }
        body.sidebar-collapsed .sidebar .sidebar-header img { margin-right: 0; }
        body.sidebar-collapsed .sidebar .sidebar-header h2 { opacity: 0; width: 0; }
        body.sidebar-collapsed .sidebar .sidebar-menu a { justify-content: center; padding-left: 5px; padding-right: 5px; }
        body.sidebar-collapsed .sidebar .sidebar-menu i { margin-right: 0; }
        body.sidebar-collapsed .sidebar .sidebar-menu span { opacity: 0; width: 0; display: none; }
        body.sidebar-collapsed .sidebar .sidebar-footer { opacity: 0; }
        body.sidebar-collapsed .main-content { margin-left: 80px; width: calc(100% - 80px); }

        /* --- Page Specific Styles --- */
        .content-wrapper { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); max-width: 600px; margin: 0 auto; }
        .page-header { margin-bottom: 25px; border-bottom: 1px solid var(--oxford-gray); padding-bottom: 15px;}
        .page-header h2 { color: var(--oxford-blue); margin: 0; text-align: center; }

        /* Form Styling */
        .password-form .form-group { margin-bottom: 20px; }
        .password-form label { display: block; margin-bottom: 8px; font-weight: 600; color: #333; }
        .password-form input[type="password"] {
            width: 100%; padding: 12px; border: 1px solid #ced4da;
            border-radius: 6px; font-size: 1rem; transition: border-color 0.3s;
        }
        .password-form input[type="password"]:focus {
             border-color: var(--oxford-light-blue); outline: none;
             box-shadow: 0 0 0 2px rgba(111, 168, 220, 0.25);
        }
        .password-form .password-rules { font-size: 0.85rem; color: #6c757d; margin-top: 5px; }

        .password-form .submit-btn {
            background-color: var(--oxford-blue); color: white; border: none;
            padding: 12px 25px; border-radius: 6px; font-size: 1rem; width: 100%;
            cursor: pointer; transition: background-color 0.3s; font-weight: 600;
            display: inline-flex; align-items: center; justify-content: center;
        }
        .password-form .submit-btn i { margin-right: 8px; }
        .password-form .submit-btn:hover { background-color: #011a38; }

        .message { padding: 15px; border-radius: 6px; margin-bottom: 20px; font-size: 0.95rem; text-align: center; }
        .message-error { color: #721c24; background-color: #f8d7da; border: 1px solid #f5c6cb; }
        .message-success { color: #0f5132; background-color: #d1e7dd; border: 1px solid #badbcc; }

         /* Responsive */
        @media (max-width: 768px) {
             .main-content { margin-left: 0; width: 100%; }
             body.sidebar-collapsed .main-content { margin-left: 0; width: 100%; }
             .content-wrapper { max-width: 100%; }
        }
         @media (max-width: 576px) {
            body { flex-direction: column; }
            .sidebar { width: 100%; height: auto; position: relative; flex-direction: row; align-items: center; padding: 5px 10px; }
            /* ... other mobile sidebar styles ... */
            .main-content { margin-left: 0; width: 100%; padding: 15px; }
            .header { flex-direction: column; align-items: flex-start; }
            .sidebar-toggle-btn { display: none; }
            .user-info { width: 100%; justify-content: flex-start; margin-top: 10px; }
            .content-wrapper { padding: 20px; }
            .page-header h2 { font-size: 1.4rem; }
        }

    </style>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="sidebar">
        <div class="sidebar-header">
            <img src="../assets/images/logo.png" alt="ClaimsPro Logo" onerror="this.style.display='none'; this.onerror=null;">
            <h2>ClaimsPro</h2>
        </div>
        <ul class="sidebar-menu">
            <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
            <li><a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="submit_claim.php"><i class="fas fa-file-alt"></i> <span>Submit Claim</span></a></li>
            <li><a href="view_claims.php"><i class="fas fa-list-check"></i> <span>View Claims</span></a></li>
            <li><a href="upload_document.php"><i class="fas fa-upload"></i> <span>Upload Documents</span></a></li>
            <li class="menu-divider"></li>
            <li><a href="profile.php"><i class="fas fa-user-edit"></i> <span>Update Profile</span></a></li>
             <li><a href="change_password.php" class="active"><i class="fas fa-key"></i> <span>Change Password</span></a></li>
            <li><a href="../help.php"><i class="fas fa-question-circle"></i> <span>Help Center</span></a></li>
            <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
         <div class="sidebar-footer"> &copy; <?= date('Y') ?> ClaimsPro Inc. </div>
    </div>

    <div class="main-content">
        <div class="header">
            <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
            <h1>Member Area</h1>
            <div class="user-info">
                <img src="<?= htmlspecialchars($current_user['avatar']) ?>" alt="Member Avatar" onerror="this.src='../assets/images/avatars/default.png'; this.onerror=null;">
                <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                    <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                </div>
            </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>Change Your Password</h2>
            </div>

             <?php if ($error): ?>
                <div class="message message-error"><?= htmlspecialchars($error); ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="message message-success"><?= htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <form method="POST" action="change_password.php" class="password-form">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']); ?>">

                <div class="form-group">
                    <label for="new_password">New Password</label>
                    <input type="password" name="new_password" id="new_password" required>
                    <div class="password-rules">Must be at least 8 characters long.</div>
                </div>

                <div class="form-group">
                    <label for="confirm_password">Confirm New Password</label>
                    <input type="password" name="confirm_password" id="confirm_password" required>
                </div>

                <button type="submit" class="submit-btn">
                    <i class="fas fa-save"></i> Change Password
                </button>
            </form>

        </div> </div> <script>
        // Same toggle script as before
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggle = document.getElementById('sidebarToggle');
            const body = document.body;
            const toggleSidebar = () => {
                body.classList.toggle('sidebar-collapsed');
                localStorage.setItem('sidebarState', body.classList.contains('sidebar-collapsed') ? 'collapsed' : 'expanded');
            };
            if (sidebarToggle) sidebarToggle.addEventListener('click', toggleSidebar);
            const savedState = localStorage.getItem('sidebarState');
            if (window.innerWidth > 768 && savedState === 'collapsed' && !body.classList.contains('sidebar-collapsed')) {
                 body.classList.add('sidebar-collapsed');
            } else if (window.innerWidth > 768 && savedState === 'expanded' && body.classList.contains('sidebar-collapsed')) {
                 body.classList.remove('sidebar-collapsed');
            }
             window.addEventListener('resize', () => { /* Handle resize if needed */ });
        });
    </script>
</body>
</html>
