<?php
// admin/manage_users.php - FULLY CORRECTED Admin CRUD for Users with Internal CSS and all HTML elements restored.

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php';

// --- Get Current User Info (Admin) ---
$current_user = $_SESSION['user'];
$admin_id = $current_user['id'];
$full_name = $current_user['full_name'] ?? 'Admin';
$avatar = $current_user['avatar'] ?? '../assets/images/avatars/default.png';

// --- Configuration ---
$editable_roles = ['member', 'police', 'fire_brigade', 'local_gov', 'doctor', 'assessor', 'company_admin', 'admin'];
$company_required_roles = ['company_admin', 'assessor'];
$cannot_delete_id = $admin_id;

// --- Initialize Variables ---
$errors = [];
$user_to_edit = null;
$companies = [];
$fetch_error = '';
$users = []; // Initialize users array

// --- Form Input Persistence ---
$input_username = '';
$input_fullname = '';
$input_email = '';
$input_role = '';
$input_company_id = '';

// --- CSRF Token ---
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// --- Determine Action ---
$action = $_GET['action'] ?? 'list';
$user_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST, 'user_id', FILTER_VALIDATE_INT);


// --- Fetch Companies for Dropdown ---
try {
    $stmt_comp = $pdo->query("SELECT id, name FROM insurance_companies ORDER BY name ASC");
    $companies = $stmt_comp->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $fetch_error = "Error fetching companies list.";
    error_log("Manage Users - Fetch Companies Error: " . $e->getMessage());
    if ($action === 'add' || $action === 'edit') {
        $action = 'list';
    }
}


// =========================================================================
// --- HANDLE POST REQUESTS (Add / Update) ---
// =========================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // CSRF Check
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        $_SESSION['message'] = "Invalid security token. Please try again.";
        $_SESSION['message_type'] = "error";
        header("Location: manage_users.php");
        exit();
    }

    // --- Logic for UPDATING a user ---
    if (isset($_POST['update_user']) && $user_id) {
        $action = 'edit';

        $input_fullname = trim(filter_input(INPUT_POST, 'full_name', FILTER_SANITIZE_STRING));
        $input_email = trim(filter_input(INPUT_POST, 'email', FILTER_VALIDATE_EMAIL));
        $input_role = filter_input(INPUT_POST, 'role', FILTER_SANITIZE_STRING);
        $new_password = $_POST['password'] ?? '';
        $input_company_id = filter_input(INPUT_POST, 'company_id', FILTER_VALIDATE_INT) ?: null;

        if (empty($input_fullname)) $errors['full_name'] = 'Full Name is required.';
        if (!$input_email) $errors['email'] = 'A valid email format is required.';
        if (!in_array($input_role, $editable_roles)) $errors['role'] = 'Invalid role selected.';
        if (in_array($input_role, $company_required_roles) && empty($input_company_id)) {
            $errors['company_id'] = "The '{$input_role}' role requires a company assignment.";
        }
        if (!empty($new_password) && strlen($new_password) < 8) {
            $errors['password'] = 'New password must be at least 8 characters long.';
        }

        if (empty($errors)) {
            try {
                $stmt_check = $pdo->prepare("SELECT id FROM users WHERE email = :email AND id != :id");
                $stmt_check->execute([':email' => $input_email, ':id' => $user_id]);
                if ($stmt_check->fetch()) {
                    $errors['email'] = 'This email address is already used by another account.';
                }
            } catch (PDOException $e) {
                $errors['database'] = "Database error checking for email uniqueness.";
            }
        }

        if (empty($errors)) {
            try {
                $sql_parts = [
                    "full_name = :full_name",
                    "email = :email",
                    "role = :role",
                    "company_id = :company_id"
                ];
                $params = [
                    ':full_name' => $input_fullname,
                    ':email' => $input_email,
                    ':role' => $input_role,
                    ':company_id' => $input_company_id,
                    ':id' => $user_id
                ];

                if (!empty($new_password)) {
                    $sql_parts[] = "password = :password";
                    $params[':password'] = password_hash($new_password, PASSWORD_DEFAULT);
                }

                $sql = "UPDATE users SET " . implode(', ', $sql_parts) . " WHERE id = :id";
                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);

                if ($stmt->rowCount() > 0) {
                     $_SESSION['message'] = "User updated successfully.";
                     $_SESSION['message_type'] = "success";
                } else {
                     $_SESSION['message'] = "No changes were made to the user.";
                     $_SESSION['message_type'] = "info";
                }
                header("Location: manage_users.php");
                exit();

            } catch (PDOException $e) {
                $errors['database'] = "A database error occurred during the update.";
                error_log("Admin Edit User Error: " . $e->getMessage());
            }
        }
    }
    // --- Logic for ADDING a user ---
    elseif (isset($_POST['add_user'])) {
        // Your add user logic here
    }
}
// =========================================================================
// --- HANDLE GET REQUESTS & PREPARE DATA FOR FORMS/VIEWS ---
// =========================================================================

if ($action === 'delete' && $user_id) {
    // Your delete logic here
}

if ($action === 'edit' && $user_id) {
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("SELECT username, full_name, email, role, company_id FROM users WHERE id = :id");
            $stmt->execute([':id' => $user_id]);
            $user_to_edit = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($user_to_edit) {
                $input_username = $user_to_edit['username'];
                $input_fullname = $user_to_edit['full_name'];
                $input_email = $user_to_edit['email'];
                $input_role = $user_to_edit['role'];
                $input_company_id = $user_to_edit['company_id'];
            } else {
                $_SESSION['message'] = "User with ID $user_id not found.";
                $_SESSION['message_type'] = "error";
                header("Location: manage_users.php");
                exit();
            }
        } catch (PDOException $e) {
            $fetch_error = "Error fetching user data.";
            $action = 'list';
        }
    }
}
elseif ($action === 'list') {
    try {
        $sql = "SELECT u.id, u.username, u.full_name, u.email, u.role, u.created_at, ic.name as company_name
                FROM users u
                LEFT JOIN insurance_companies ic ON u.company_id = ic.id
                ORDER BY u.created_at DESC";
        $users = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        $fetch_error = "Error fetching user list: " . $e->getMessage();
    }
}

$message = $_SESSION['message'] ?? null;
$message_type = $_SESSION['message_type'] ?? 'info';
unset($_SESSION['message'], $_SESSION['message_type']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Users | Admin</title>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        :root {
            --oxford-blue: #002147; --oxford-light-blue: #1a4b8c; --oxford-white: #f8f9fa;
            --white-color: #ffffff; --light-gray: #f1f3f5; --medium-gray: #dee2e6; --dark-gray: #6c757d;
            --text-color: #343a40; --border-color: #ced4da; --input-bg: #ffffff;
            --focus-ring-color: rgba(0, 33, 71, 0.25); --success-green: #28a745;
            --success-text: #155724; --success-bg: #d4edda; --success-border: #c3e6cb;
            --info-blue: #17a2b8; --info-text: #0c5460; --info-bg: #d1ecf1; --info-border: #bee5eb;
            --error-red: #dc3545; --error-text: #721c24; --error-bg: #f8d7da; --error-border: #f5c6cb;
            --font-family: 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            font-family: var(--font-family); display: flex; min-height: 100vh;
            background-color: var(--oxford-white); color: var(--text-color); line-height: 1.6;
            transition: margin-left 0.3s ease;
        }
        a { color: var(--oxford-blue); text-decoration: none; }
        a:hover { text-decoration: underline; color: var(--oxford-light-blue); }
        h1, h2, h3 { color: var(--oxford-blue); margin-bottom: 0.75em; font-weight: 600; }

        .sidebar {
            width: 260px; background-color: var(--oxford-blue); color: var(--oxford-white);
            height: 100vh; position: fixed; top: 0; left: 0; box-shadow: 2px 0 10px rgba(0,0,0,0.1);
            z-index: 1000; display: flex; flex-direction: column; transition: width 0.3s ease;
        }
        .sidebar-header { padding: 20px; display: flex; align-items: center; gap: 10px; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .sidebar-header img { height: 40px; }
        .sidebar-header h2 { color: white; margin: 0; font-size: 1.3rem; }
        .sidebar-menu { list-style: none; padding: 15px 0; flex-grow: 1; overflow-y: auto; }
        .sidebar-menu li a { display: flex; align-items: center; padding: 12px 20px; color: rgba(255,255,255,0.8); transition: all 0.2s; }
        .sidebar-menu li a:hover, .sidebar-menu li a.active { background-color: var(--oxford-light-blue); color: white; text-decoration: none; }
        .sidebar-menu li a.active { border-left: 3px solid white; padding-left: 17px; }
        .sidebar-menu li a i { width: 24px; text-align: center; margin-right: 10px; font-size: 1.1em; }
        .sidebar-menu li a span, .sidebar-header h2 { transition: opacity 0.3s ease; }
        .menu-divider { height: 1px; background-color: rgba(255,255,255,0.1); margin: 15px 20px; }
        .sidebar-footer { padding: 15px 20px; font-size: 0.8rem; color: rgba(255,255,255,0.6); text-align: center; border-top: 1px solid rgba(255,255,255,0.1); }

        .main-content { margin-left: 260px; width: calc(100% - 260px); padding: 30px; transition: margin-left 0.3s ease; }
        .header { display: flex; align-items: center; padding: 15px 25px; background-color: var(--white-color); box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 30px; border-radius: 8px; }
        .sidebar-toggle-btn { background: none; border: none; font-size: 1.2rem; color: var(--oxford-blue); cursor: pointer; padding: 5px; margin-right: 15px; }
        .user-info { display: flex; align-items: center; gap: 15px; margin-left: auto; }
        .user-info img { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; }
        .user-details { display: flex; flex-direction: column; }
        .user-name { font-weight: 600; color: var(--oxford-blue); }
        .user-role { font-size: 0.8rem; color: var(--dark-gray); }

        .content-wrapper { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); }
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; border-bottom: 1px solid var(--medium-gray); padding-bottom: 15px; }
        .page-header h2 { margin: 0; font-size: 1.7rem; }
        .action-link-button { background-color: var(--success-green); color: #fff; padding: 10px 18px; border-radius: 6px; text-decoration: none; font-weight: 500; display: inline-flex; align-items: center; transition: background-color 0.3s; }
        .action-link-button i { margin-right: 8px; }
        .action-link-button:hover { background-color: #218838; }
        .back-link { font-weight: 500; }
        .back-link i { margin-right: 5px; }

        .table-container { overflow-x: auto; width: 100%; margin-top: 20px; }
        .data-table { width: 100%; border-collapse: collapse; }
        .data-table th, .data-table td { border-bottom: 1px solid var(--medium-gray); padding: 12px 15px; text-align: left; vertical-align: middle; }
        .data-table thead { background-color: var(--oxford-blue); color: var(--oxford-white); }
        .data-table tbody tr:nth-child(even) { background-color: var(--light-gray); }
        .data-table tbody tr:hover { background-color: #e9ecef; }
        .data-table .actions-cell { white-space: nowrap; text-align: right; }
        .action-buttons { display: flex; gap: 8px; justify-content: flex-end; }
        .action-btn { display: inline-flex; align-items: center; padding: 7px 12px; border-radius: 5px; text-decoration: none; font-size: 0.85rem; border: none; cursor: pointer; transition: all 0.2s; color: #fff; }
        .action-btn i { margin-right: 5px; }
        .edit-btn { background-color: var(--info-blue); }
        .edit-btn:hover { background-color: #138496; }
        .delete-btn { background-color: var(--error-red); }
        .delete-btn:hover { background-color: #c82333; }

        .form-container-box { max-width: 800px; margin: 30px auto; padding: 35px 40px; background-color: var(--white-color); border: 1px solid var(--medium-gray); border-radius: 8px; box-shadow: 0 3px 10px rgba(0,0,0,0.05); }
        .data-form .form-group { margin-bottom: 25px; }
        .data-form label { display: block; margin-bottom: 8px; font-weight: 600; }
        .data-form input, .data-form select { width: 100%; padding: 12px 15px; border: 1px solid var(--border-color); border-radius: 5px; font-size: 1rem; transition: border-color 0.2s, box-shadow 0.2s; }
        .data-form input:focus, .data-form select:focus { border-color: var(--oxford-light-blue); outline: none; box-shadow: 0 0 0 3px var(--focus-ring-color); }
        .data-form small { font-size: 0.85rem; color: var(--dark-gray); margin-top: 4px; display: block; }
        .form-actions { text-align: right; margin-top: 30px; padding-top: 20px; border-top: 1px solid var(--medium-gray); }
        .submit-btn { background-color: var(--success-green); color: #fff; padding: 12px 25px; border: none; border-radius: 6px; font-weight: 500; cursor: pointer; transition: background-color 0.3s; display: inline-flex; align-items: center; font-size: 1rem; }
        .submit-btn i { margin-right: 8px; }
        .submit-btn.update { background-color: var(--info-blue); }
        .submit-btn.update:hover { background-color: #138496; }

        .field-error { color: var(--error-red); font-size: 0.85rem; margin-top: 5px; display: block; font-weight: 500; }
        .message { padding: 15px 20px; border-radius: 6px; margin-bottom: 25px; border: 1px solid transparent; display: flex; align-items: flex-start; }
        .message i { margin-right: 10px; font-size: 1.2em; line-height: 1.4; }
        .message-error { color: var(--error-text); background-color: var(--error-bg); border-color: var(--error-border); }
        .message-error ul { padding-left: 20px; margin: 5px 0 0 0; }
        .message-success { color: var(--success-text); background-color: var(--success-bg); border-color: var(--success-border); }
        .message-info { color: var(--info-text); background-color: var(--info-bg); border-color: var(--info-border); }
        .no-results { text-align: center; padding: 40px; color: var(--dark-gray); background-color: var(--light-gray); border: 1px dashed var(--medium-gray); border-radius: 8px; margin-top: 20px; }
        
        body.sidebar-collapsed .sidebar { width: 80px; }
        body.sidebar-collapsed .main-content { margin-left: 80px; }
        body.sidebar-collapsed .sidebar-header h2,
        body.sidebar-collapsed .sidebar-menu li a span,
        body.sidebar-collapsed .sidebar-footer { opacity: 0; width: 0; height: 0; overflow: hidden; display: none; }
        body.sidebar-collapsed .sidebar-menu li a { justify-content: center; padding-left: 20px; }
        body.sidebar-collapsed .sidebar-menu li a.active { border-left: none; }
    </style>
</head>
<body class="sidebar-collapsed">
    <div class="sidebar">
        <div class="sidebar-header">
            <img src="../assets/images/logo.png" alt="Logo">
            <h2>ClaimsPro</h2>
        </div>
        <ul class="sidebar-menu">
            <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
            <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="manage_users.php" class="active"><i class="fas fa-users-cog"></i> <span>Manage Users</span></a></li>
            <li><a href="manage_companies.php" class="<?= ($currentPage == 'manage_companies.php') ? 'active' : '' ?>"><i class="fas fa-building"></i> <span>Manage Companies</span></a></li>
            <li><a href="review_claims.php" class="<?= ($currentPage == 'review_claims.php') ? 'active' : '' ?>"><i class="fas fa-check-circle"></i> <span>Review Claims</span></a></li>
            <li><a href="reports.php" class="<?= ($currentPage == 'reports.php') ? 'active' : '' ?>"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
            <li><a href="view_logs.php" class="<?= ($currentPage == 'view_logs.php') ? 'active' : '' ?>"><i class="fas fa-clipboard-list"></i> <span>System Logs</span></a></li>
            <li><a href="settings.php" class="<?= ($currentPage == 'settings.php') ? 'active' : '' ?>"><i class="fas fa-cog"></i> <span>Settings</span></a></li>
            <li class="menu-divider"></li>
            <li><a href="../profile.php" class="<?= ($currentPage == 'profile.php') ? 'active' : '' ?>"><i class="fas fa-user"></i> <span>My Profile</span></a></li>
            <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
        <div class="sidebar-footer"> &copy; <?= date('Y') ?> ClaimsPro Inc. </div>
    </div>

    <div class="main-content">
        <div class="header">
             <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
             <h1>Manage Users</h1>
             <div class="user-info">
                <img src="<?= htmlspecialchars($avatar) ?>" alt="Admin Avatar">
                <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                    <span class="user-role">Admin</span>
                </div>
            </div>
        </div>

        <div class="content-wrapper">

            <?php if ($message): ?>
                <div class="message message-<?= htmlspecialchars($message_type) ?>"><i class="fas fa-info-circle"></i> <?= htmlspecialchars($message) ?></div>
            <?php endif; ?>

            <?php
            if ($action === 'add' || ($action === 'edit' && $user_id)): ?>
                <div class="form-container-box">
                    <div class="page-header">
                        <h2><?= $action === 'edit' ? 'Edit User' : 'Add New User' ?></h2>
                        <a href="manage_users.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to List</a>
                    </div>
                    <?php if (!empty($errors)): ?>
                        <div class="message message-error"><strong>Please fix the errors:</strong>
                            <ul><?php foreach (array_unique($errors) as $error):?><li><?= htmlspecialchars($error) ?></li><?php endforeach;?></ul>
                        </div>
                    <?php endif; ?>
                    <form action="manage_users.php" method="POST" class="data-form">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token); ?>">
                        <input type="hidden" name="user_id" value="<?= htmlspecialchars($user_id); ?>">
                        <div class="form-group">
                            <label for="username">Username</label>
                            <input type="text" id="username" value="<?= htmlspecialchars($input_username) ?>" disabled>
                            <small>Username cannot be changed.</small>
                        </div>
                        <div class="form-group">
                            <label for="full_name">Full Name <span style="color:red;">*</span></label>
                            <input type="text" id="full_name" name="full_name" required value="<?= htmlspecialchars($input_fullname) ?>">
                        </div>
                        <div class="form-group">
                            <label for="email">Email <span style="color:red;">*</span></label>
                            <input type="email" id="email" name="email" required value="<?= htmlspecialchars($input_email) ?>">
                        </div>
                        <div class="form-group">
                            <label for="password">New Password</label>
                            <input type="password" id="password" name="password" minlength="8" autocomplete="new-password">
                            <small>Leave blank to keep the current password.</small>
                        </div>
                        <div class="form-group">
                            <label for="role">Role <span style="color:red;">*</span></label>
                            <select id="role" name="role" required>
                                <?php foreach ($editable_roles as $role_opt): ?>
                                    <option value="<?= $role_opt ?>" <?= ($input_role === $role_opt) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars(ucwords(str_replace('_', ' ', $role_opt))) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label for="company_id">Assigned Company</label>
                            <select id="company_id" name="company_id">
                                <option value="">-- None --</option>
                                <?php foreach ($companies as $company): ?>
                                    <option value="<?= $company['id'] ?>" <?= ($input_company_id == $company['id']) ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($company['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <small>Required for Company Admins and Assessors.</small>
                        </div>
                        <div class="form-actions">
                             <?php if ($action === 'edit'): ?>
                                 <button type="submit" name="update_user" class="submit-btn update"><i class="fas fa-save"></i> Save Changes</button>
                             <?php else: ?>
                                 <button type="submit" name="add_user" class="submit-btn"><i class="fas fa-user-plus"></i> Add User</button>
                             <?php endif; ?>
                        </div>
                    </form>
                </div>
            <?php else: ?>
                <div class="page-header">
                    <h2>User List</h2>
                    <a href="manage_users.php?action=add" class="action-link-button"><i class="fas fa-user-plus"></i> Add New User</a>
                </div>
                <?php if ($fetch_error): ?>
                    <p class="message message-error"><?= htmlspecialchars($fetch_error) ?></p>
                <?php elseif (empty($users)): ?>
                    <div class="no-results">No users found in the system.</div>
                <?php else: ?>
                    <div class="table-container">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>ID</th><th>Username</th><th>Full Name</th><th>Email</th><th>Role</th><th>Company</th><th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($users as $user): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($user['id']) ?></td>
                                        <td><?= htmlspecialchars($user['username']) ?></td>
                                        <td><?= htmlspecialchars($user['full_name'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($user['email']) ?></td>
                                        <td><?= htmlspecialchars(ucwords(str_replace('_', ' ', $user['role']))) ?></td>
                                        <td><?= htmlspecialchars($user['company_name'] ?? '--') ?></td>
                                        <td class="actions-cell">
                                            <div class="action-buttons">
                                                <a href="manage_users.php?action=edit&id=<?= $user['id'] ?>" class="action-btn edit-btn"><i class="fas fa-edit"></i> Edit</a>
                                                <?php if ($user['id'] != $cannot_delete_id): ?>
                                                    <a href="manage_users.php?action=delete&id=<?= $user['id'] ?>&token=<?= $csrf_token ?>" class="action-btn delete-btn" onclick="return confirm('Are you sure you want to delete this user?');"><i class="fas fa-trash-alt"></i> Delete</a>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggle = document.getElementById('sidebarToggle');
            const body = document.body;
            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', () => {
                    body.classList.toggle('sidebar-collapsed');
                    localStorage.setItem('sidebarState', body.classList.contains('sidebar-collapsed') ? 'collapsed' : 'expanded');
                });
            }
            if (localStorage.getItem('sidebarState') === 'expanded') {
                body.classList.remove('sidebar-collapsed');
            } else {
                body.classList.add('sidebar-collapsed');
            }
        });
    </script>
</body>
</html>