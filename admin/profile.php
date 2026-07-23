<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
// Ensure only logged-in users with 'admin' role can access
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../login.php"); // Redirect to login if not admin
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path relative to admin folder

// --- User Information (Admin) ---
$current_user_session = $_SESSION['user']; // Keep session data separate initially
$admin_id = $current_user_session['id']; // Use specific variable name

// --- Variables ---
$errors = []; // Array for validation errors
$success_message = '';
$user_data = null; // Data fetched from DB

// --- Fetch Current User Data (including password hash for verification) ---
try {
    $sql_fetch = "SELECT username, full_name, role, password FROM users WHERE id = :id";
    $stmt_fetch = $pdo->prepare($sql_fetch);
    $stmt_fetch->execute([':id' => $admin_id]);
    $user_data = $stmt_fetch->fetch(PDO::FETCH_ASSOC);

    if (!$user_data) {
        throw new Exception("Unable to fetch admin user data.");
    }
} catch (Exception $e) {
    $errors['fetch'] = "Error fetching profile data: " . $e->getMessage();
    error_log("Admin Profile Fetch Error (ID: $admin_id): " . $e->getMessage());
    // Set defaults to avoid errors in form display
    $user_data = [
        'username' => $current_user_session['username'] ?? 'N/A',
        'full_name' => $current_user_session['full_name'] ?? 'N/A',
        'role' => $current_user_session['role'] ?? 'N/A',
        'password' => '' // Cannot verify password if fetch fails
    ];
}

// --- Handle Form Submission ---
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Validate CSRF token
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $errors['csrf'] = "Invalid request. Please try again.";
    } else {
        // --- Process Profile Update ---
        if (isset($_POST['update_profile'])) {
            $input_full_name = trim($_POST['full_name'] ?? '');

            // Validate Full Name
            if (empty($input_full_name)) {
                $errors['full_name'] = 'Full name is required.';
            } elseif (strlen($input_full_name) > 100) {
                $errors['full_name'] = 'Full name cannot exceed 100 characters.';
            }

            if (empty($errors)) {
                // Update only if name changed
                if ($input_full_name !== $user_data['full_name']) {
                    try {
                        $sql_update_profile = "UPDATE users SET full_name = :full_name WHERE id = :id";
                        $stmt_update_profile = $pdo->prepare($sql_update_profile);
                        if ($stmt_update_profile->execute([':full_name' => $input_full_name, ':id' => $admin_id])) {
                            $success_message .= "Full name updated successfully. ";
                            // Update session
                            $_SESSION['user']['full_name'] = $input_full_name;
                            $user_data['full_name'] = $input_full_name; // Update local variable for display
                        } else {
                            $errors['database'] = "Failed to update full name.";
                        }
                    } catch (PDOException $e) {
                        $errors['database'] = "Database error updating profile.";
                        error_log("Admin Profile Update Error (ID: $admin_id): " . $e->getMessage());
                    }
                } else {
                     $success_message .= "No changes detected for full name. ";
                }
            }
        }

        // --- Process Password Change ---
        if (isset($_POST['change_password'])) {
            $current_password = $_POST['current_password'] ?? '';
            $new_password = $_POST['new_password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';

            if (!empty($current_password) || !empty($new_password) || !empty($confirm_password)) {
                // Validate Current Password
                if (empty($current_password)) {
                    $errors['current_password'] = 'Please enter your current password to change it.';
                } elseif (empty($user_data['password']) || !password_verify($current_password, $user_data['password'])) {
                     $errors['current_password'] = 'Incorrect current password.';
                }
                // Validate New Password
                if (empty($new_password)) { $errors['new_password'] = 'New password cannot be empty.'; }
                elseif (strlen($new_password) < 8) { $errors['new_password'] = 'New password must be at least 8 characters long.'; }
                // Validate Confirmation
                if (empty($confirm_password)) { $errors['confirm_password'] = 'Please confirm the new password.'; }
                elseif ($new_password !== $confirm_password && !empty($new_password)) { $errors['confirm_password'] = 'New passwords do not match.'; }

                // Proceed if no password errors
                if (empty($errors['current_password']) && empty($errors['new_password']) && empty($errors['confirm_password'])) {
                    $new_password_hash = password_hash($new_password, PASSWORD_DEFAULT);
                    if ($new_password_hash === false) {
                        $errors['password_hash'] = 'Failed to process new password.';
                        error_log("Password hashing failed for admin ID: " . $admin_id);
                    } else {
                        try {
                            $sql_update_pass = "UPDATE users SET password = :password_hash WHERE id = :id";
                            $stmt_update_pass = $pdo->prepare($sql_update_pass);
                            if ($stmt_update_pass->execute([':password_hash' => $new_password_hash, ':id' => $admin_id])) {
                                $success_message .= "Password updated successfully. ";
                                session_regenerate_id(true); // Regenerate session ID
                                $_SESSION['last_activity'] = time(); // Update activity time
                                // Re-fetch user data to get new hash for potential immediate re-validation if needed
                                $stmt_fetch->execute([':id' => $admin_id]);
                                $user_data = $stmt_fetch->fetch(PDO::FETCH_ASSOC);
                            } else {
                                $errors['database'] = ($errors['database'] ?? '') . " Failed to update password.";
                            }
                        } catch (PDOException $e) {
                             $errors['database'] = ($errors['database'] ?? '') . " Database error updating password.";
                            error_log("Admin Password Update Error (ID: $admin_id): " . $e->getMessage());
                        }
                    }
                }
            } // end check if password fields were filled
        } // end change_password check
    } // end CSRF check else

    // Regenerate CSRF token after processing POST request
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $csrf_token = $_SESSION['csrf_token']; // Update for immediate display

} // End POST handling

// Ensure CSRF token exists for initial load
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    $csrf_token = $_SESSION['csrf_token'];
}

// Use current session data for display in header, potentially updated data for form
$display_full_name = $errors ? ($input_full_name ?? $user_data['full_name']) : $user_data['full_name']; // Show submitted value on error, else current DB value
$header_full_name = $_SESSION['user']['full_name'] ?? $user_data['username']; // Show updated name in header if session was updated

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile - Admin | ClaimsPro</title>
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

        /* --- Page Specific Styles (Similar to Assessor Profile) --- */
        .content-wrapper { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); max-width: 700px; margin: 0 auto; }
        .page-header { margin-bottom: 25px; border-bottom: 1px solid var(--oxford-gray); padding-bottom: 15px;}
        .page-header h2 { color: var(--oxford-blue); margin: 0; text-align: center; }
        .profile-form .form-section { margin-bottom: 30px; padding-bottom: 20px; border-bottom: 1px dashed var(--oxford-gray); }
        .profile-form .form-section:last-of-type { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
        .profile-form .form-section h3 { font-size: 1.2rem; color: var(--oxford-blue); margin-bottom: 20px; }
        .profile-form .form-group { margin-bottom: 20px; }
        .profile-form label { display: block; margin-bottom: 8px; font-weight: 600; color: #333; }
        .profile-form input[type="text"], .profile-form input[type="email"], .profile-form input[type="password"], .profile-form select { width: 100%; padding: 10px 12px; border: 1px solid #ced4da; border-radius: 4px; font-size: 1rem; background-color: #fff; }
        .profile-form input[readonly] { background-color: #e9ecef; cursor: not-allowed; }
        .profile-form input:focus, .profile-form select:focus { border-color: var(--oxford-light-blue); outline: none; box-shadow: 0 0 0 2px rgba(111, 168, 220, 0.25); }
        .profile-form .password-rules { font-size: 0.85rem; color: #6c757d; margin-top: 5px; }
        .profile-form .submit-btn { background-color: var(--success-green); color: white; padding: 12px 25px; border: none; border-radius: 6px; font-weight: 500; cursor: pointer; transition: background-color 0.3s; display: inline-flex; align-items: center; font-size: 1rem; }
        .profile-form .submit-btn i { margin-right: 8px; }
        .profile-form .submit-btn:hover { background-color: #45a049; }
        .message { padding: 15px; border-radius: 6px; margin-bottom: 20px; font-size: 0.95rem; text-align: center;}
        .message-error { color: #721c24; background-color: #f8d7da; border: 1px solid #f5c6cb; }
        .message-error ul { padding-left: 20px; margin-top: 10px; margin-bottom: 0; text-align: left; }
        .message-success { color: #0f5132; background-color: #d1e7dd; border: 1px solid #badbcc; }
        .field-error { color: var(--error-red); font-size: 0.85rem; margin-top: 4px; display: block; }

        /* Responsive */
        @media (max-width: 768px) { /* ... */ }
        @media (max-width: 576px) { /* ... */ }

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
            <li><a href="manage_users.php"><i class="fas fa-users-cog"></i> <span>Manage Users</span></a></li>
            <li><a href="review_claims.php"><i class="fas fa-check-circle"></i> <span>Review Claims</span></a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
            <li><a href="view_logs.php"><i class="fas fa-clipboard-list"></i> <span>System Logs</span></a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> <span>Settings</span></a></li>
            <li class="menu-divider"></li>
            <li><a href="profile.php" class="active"><i class="fas fa-user"></i> <span>My Profile</span></a></li>
            <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
         <div class="sidebar-footer"> &copy; <?= date('Y') ?> ClaimsPro Inc. </div>
    </div>

    <div class="main-content">
         <div class="header">
            <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
            <h1>Admin Panel</h1>
            <div class="user-info">
                <img src="<?= htmlspecialchars($current_user['avatar']) ?>" alt="Admin Avatar" onerror="this.src='../assets/images/avatars/default.png'; this.onerror=null;">
                <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($header_full_name) ?></span>
                    <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                </div>
            </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>My Profile</h2>
            </div>

             <?php if (!empty($errors)): ?>
                <div class="message message-error">
                    <strong>Please fix the following issues:</strong>
                    <ul>
                        <?php foreach (array_unique($errors) as $error_msg): ?>
                            <li><?= htmlspecialchars($error_msg); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <?php if ($success_message): ?>
                <div class="message message-success"><?= htmlspecialchars($success_message); ?></div>
            <?php endif; ?>

            <?php if ($user_data): // Only show form if user data was fetched ?>
             <form action="profile.php" method="POST" class="profile-form" novalidate>
                 <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token); ?>">

                 <fieldset class="form-section">
                     <h3><i class="fas fa-user-circle"></i> Profile Information</h3>
                     <div class="form-group">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username_display" value="<?= htmlspecialchars($user_data['username']) ?>" readonly>
                        <p class="setting-description">Username cannot be changed.</p>
                    </div>
                     <div class="form-group">
                        <label for="full_name">Full Name</label>
                        <input type="text" id="full_name" name="full_name" required value="<?= htmlspecialchars($display_full_name) ?>">
                        <?php if (!empty($errors['full_name'])): ?><span class="field-error"><?= htmlspecialchars($errors['full_name']) ?></span><?php endif; ?>
                    </div>
                     <div class="form-group">
                        <label for="role">Role</label>
                        <input type="text" id="role" name="role_display" value="<?= htmlspecialchars(ucfirst($user_data['role'])) ?>" readonly>
                    </div>
                     <div class="form-actions">
                         <button type="submit" name="update_profile" class="submit-btn" style="background-color: var(--info-blue); width: auto;">
                             <i class="fas fa-save"></i> Update Profile Info
                         </button>
                     </div>
                 </fieldset>

                 <fieldset class="form-section">
                     <h3><i class="fas fa-key"></i> Change Password</h3>
                     <div class="form-group">
                        <label for="current_password">Current Password</label>
                        <input type="password" id="current_password" name="current_password">
                        <?php if (!empty($errors['current_password'])): ?><span class="field-error"><?= htmlspecialchars($errors['current_password']) ?></span><?php endif; ?>
                         <p class="setting-description">Required only if changing password.</p>
                    </div>
                     <div class="form-group">
                        <label for="new_password">New Password</label>
                        <input type="password" id="new_password" name="new_password">
                        <?php if (!empty($errors['new_password'])): ?><span class="field-error"><?= htmlspecialchars($errors['new_password']) ?></span><?php endif; ?>
                        <div class="password-rules">Leave blank to keep current password. Minimum 8 characters.</div>
                    </div>
                    <div class="form-group">
                        <label for="confirm_password">Confirm New Password</label>
                        <input type="password" id="confirm_password" name="confirm_password">
                         <?php if (!empty($errors['confirm_password'])): ?><span class="field-error"><?= htmlspecialchars($errors['confirm_password']) ?></span><?php endif; ?>
                    </div>
                     <div class="form-actions">
                         <button type="submit" name="change_password" class="submit-btn" style="width: auto;">
                             <i class="fas fa-lock"></i> Change Password
                         </button>
                     </div>
                 </fieldset>
            </form>
             <?php else: ?>
                <p class="message message-error">Could not load profile data.</p>
             <?php endif; ?>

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
