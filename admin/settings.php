<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
if (!isset($_SESSION['user']) || !isset($_SESSION['user']['role']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed

// --- User Information (for header/sidebar) ---
$current_user = [
    'id'        => $_SESSION['user']['id'] ?? null,
    'full_name' => $_SESSION['user']['full_name'] ?? $_SESSION['user']['username'] ?? 'Admin',
    'username'  => $_SESSION['user']['username'] ?? 'admin_user',
    'role'      => $_SESSION['user']['role'],
    'avatar'    => $_SESSION['user']['avatar'] ?? '../assets/images/avatars/default.png'
];
$user_role = $current_user['role'];
$full_name = $current_user['full_name'];
$admin_id = $current_user['id'];

// --- Settings Handling ---
$settings = [];
$update_error = '';
$update_success = '';

/*
    Assume a database table like this exists:
    CREATE TABLE system_settings (
        setting_key VARCHAR(100) PRIMARY KEY,
        setting_value TEXT,
        description VARCHAR(255) NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    );
    -- Example initial data:
    -- INSERT INTO system_settings (setting_key, setting_value, description) VALUES
    -- ('site_name', 'ClaimsPro', 'The public name of the application'),
    -- ('admin_email', 'admin@example.com', 'Email address for system notifications'),
    -- ('maintenance_mode', 'off', 'Enable/disable maintenance mode (on/off)');
*/

// --- Handle Form Submission (POST Request) ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['save_settings'])) {
    // Get submitted settings
    $submitted_settings = [
        'site_name'        => trim($_POST['setting_site_name'] ?? ''),
        'admin_email'      => trim($_POST['setting_admin_email'] ?? ''),
        'maintenance_mode' => trim($_POST['setting_maintenance_mode'] ?? 'off') // Default to 'off'
    ];

    // Basic Validation (add more as needed)
    if (empty($submitted_settings['site_name'])) {
        $update_error = "Site Name cannot be empty.";
    } elseif (!filter_var($submitted_settings['admin_email'], FILTER_VALIDATE_EMAIL)) {
        $update_error = "Invalid Admin Email format.";
    } elseif (!in_array($submitted_settings['maintenance_mode'], ['on', 'off'])) {
         $update_error = "Invalid Maintenance Mode value.";
    } else {
        // Proceed with saving settings
        $pdo->beginTransaction();
        try {
            $sql = "INSERT INTO system_settings (setting_key, setting_value)
                    VALUES (:key, :value)
                    ON DUPLICATE KEY UPDATE setting_value = :value";
            $stmt = $pdo->prepare($sql);

            foreach ($submitted_settings as $key => $value) {
                $stmt->execute([':key' => $key, ':value' => $value]);
            }

            $pdo->commit();
            $update_success = "Settings updated successfully!";

            // Optional: Log action
            // log_system_event($pdo, $admin_id, 'Settings Update', 'System settings updated.');

        } catch (PDOException $e) {
            $pdo->rollBack();
            $update_error = "Database error saving settings: " . $e->getMessage();
            error_log("Settings Update Error: " . $e->getMessage());
        }
    }
}

// --- Fetch Current Settings (GET Request or after POST) ---
try {
    $sql_fetch = "SELECT setting_key, setting_value FROM system_settings";
    $stmt_fetch = $pdo->query($sql_fetch);
    $all_settings = $stmt_fetch->fetchAll(PDO::FETCH_KEY_PAIR); // Fetch as key=>value pairs

    // Assign fetched values or defaults
    $settings['site_name'] = $all_settings['site_name'] ?? 'ClaimsPro'; // Default value
    $settings['admin_email'] = $all_settings['admin_email'] ?? '';
    $settings['maintenance_mode'] = $all_settings['maintenance_mode'] ?? 'off'; // Default value

} catch (PDOException $e) {
    $update_error = "Error fetching settings: " . $e->getMessage();
    error_log("Settings Fetch Error: " . $e->getMessage());
    // Set default values if fetch fails
    $settings['site_name'] = $settings['site_name'] ?? 'ClaimsPro';
    $settings['admin_email'] = $settings['admin_email'] ?? '';
    $settings['maintenance_mode'] = $settings['maintenance_mode'] ?? 'off';
}


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Settings - Admin | ClaimsPro</title>
    <style>
        /* --- Base CSS & Layout CSS (Same as other admin pages) --- */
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
        .content-wrapper { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); max-width: 800px; /* Limit width for settings form */ margin: 0 auto; }
        .page-header { margin-bottom: 25px; border-bottom: 1px solid var(--oxford-gray); padding-bottom: 15px;}
        .page-header h2 { color: var(--oxford-blue); margin: 0; }

        /* Settings Form Styling */
        .settings-form .form-group {
            margin-bottom: 25px; /* More space between settings */
            padding-bottom: 20px;
            border-bottom: 1px dashed var(--oxford-gray);
        }
         .settings-form .form-group:last-of-type {
             border-bottom: none;
             margin-bottom: 0;
             padding-bottom: 0;
         }

        .settings-form label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--oxford-blue);
            font-size: 1.05rem;
        }
        .settings-form input[type="text"],
        .settings-form input[type="email"],
        .settings-form select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-size: 1rem;
        }
         .settings-form input:focus, .settings-form select:focus {
             border-color: var(--oxford-light-blue);
             outline: none;
             box-shadow: 0 0 0 2px rgba(111, 168, 220, 0.25);
         }

        .settings-form .setting-description {
            font-size: 0.85rem;
            color: #6c757d;
            margin-top: 6px;
        }

        /* Radio button styling for maintenance mode */
        .radio-group label { display: inline-block; margin-right: 20px; font-weight: normal; cursor: pointer; font-size: 1rem; color: #333; }
        .radio-group input[type="radio"] { margin-right: 5px; vertical-align: middle; }

        .form-actions { margin-top: 30px; text-align: right; }
        .save-btn {
            background-color: var(--success-green);
            color: white; padding: 12px 25px; border: none; border-radius: 6px;
            font-weight: 500; cursor: pointer; transition: background-color 0.3s;
            display: inline-flex; align-items: center; font-size: 1rem;
        }
        .save-btn i { margin-right: 8px; }
        .save-btn:hover { background-color: #45a049; }

        .message { padding: 15px; border-radius: 6px; margin-bottom: 20px; font-size: 0.95rem; }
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
            .settings-form label { font-size: 1rem; }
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
            <li><a href="manage_users.php"><i class="fas fa-users-cog"></i> <span>Manage Users</span></a></li>
            <li><a href="review_claims.php"><i class="fas fa-check-circle"></i> <span>Review Claims</span></a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
            <li><a href="view_logs.php"><i class="fas fa-clipboard-list"></i> <span>System Logs</span></a></li>
            <li><a href="settings.php" class="active"><i class="fas fa-cog"></i> <span>Settings</span></a></li>
            <li class="menu-divider"></li>
            <li><a href="profile.php"><i class="fas fa-user"></i> <span>My Profile</span></a></li>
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
                    <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                    <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                </div>
            </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>System Settings</h2>
            </div>

            <?php if ($update_error): ?>
                <p class="message message-error"><?= htmlspecialchars($update_error) ?></p>
            <?php endif; ?>
            <?php if ($update_success): ?>
                <p class="message message-success"><?= htmlspecialchars($update_success) ?></p>
            <?php endif; ?>

            <form action="settings.php" method="POST" class="settings-form">
                <div class="form-group">
                    <label for="setting_site_name">Site Name</label>
                    <input type="text" id="setting_site_name" name="setting_site_name" value="<?= htmlspecialchars($settings['site_name'] ?? '') ?>" required>
                    <p class="setting-description">The public name of the application displayed in titles and headers.</p>
                </div>

                <div class="form-group">
                    <label for="setting_admin_email">Admin Email</label>
                    <input type="email" id="setting_admin_email" name="setting_admin_email" value="<?= htmlspecialchars($settings['admin_email'] ?? '') ?>" required>
                     <p class="setting-description">The email address used for sending system notifications or receiving admin alerts.</p>
                </div>

                <div class="form-group">
                    <label>Maintenance Mode</label>
                    <div class="radio-group">
                        <label>
                            <input type="radio" name="setting_maintenance_mode" value="off" <?= (($settings['maintenance_mode'] ?? 'off') === 'off') ? 'checked' : '' ?>> Off
                        </label>
                        <label>
                            <input type="radio" name="setting_maintenance_mode" value="on" <?= (($settings['maintenance_mode'] ?? 'off') === 'on') ? 'checked' : '' ?>> On
                        </label>
                    </div>
                    <p class="setting-description">When 'On', non-admin users may see a maintenance page instead of the application.</p>
                </div>

                <div class="form-actions">
                    <button type="submit" name="save_settings" class="save-btn">
                        <i class="fas fa-save"></i> Save Settings
                    </button>
                </div>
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
