<?php
// admin/review_claims.php - REVISED WITH FULL CSS

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed

// --- User Information (Admin) ---
$current_user = $_SESSION['user'];
$admin_id = $current_user['id'];
$user_role = $current_user['role'];
$full_name = $current_user['full_name'] ?? $current_user['username'] ?? 'Admin';
$avatar = $current_user['avatar'] ?? '../assets/images/avatars/default.png'; // Get avatar path

// --- Fetch All Incident Reports ---
$reports = [];
$fetch_error = '';
try {
    $sql_reports = "SELECT
                        ir.id, ir.incident_type, ir.status, ir.submitted_at, ir.assigned_assessor_id,
                        u_member.username AS member_username,
                        u_submitter.username AS submitter_username,
                        u_submitter.role AS submitter_role,
                        u_assessor.full_name AS current_assessor_name
                    FROM
                        incident_reports ir
                    JOIN users u_member ON ir.member_id = u_member.id
                    JOIN users u_submitter ON ir.submitted_by_user_id = u_submitter.id
                    LEFT JOIN users u_assessor ON ir.assigned_assessor_id = u_assessor.id
                    ORDER BY
                        CASE ir.status
                            WHEN 'pending' THEN 1 WHEN 'under_review' THEN 2 WHEN 'assessed' THEN 3 ELSE 4
                        END ASC, ir.submitted_at DESC";
    $stmt_reports = $pdo->query($sql_reports);
    $reports = $stmt_reports->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $fetch_error = "Error fetching incident reports: " . $e->getMessage();
    error_log("Admin Review Claims Fetch Error: " . $e->getMessage());
    $fetch_error = "Could not retrieve reports.";
}

// --- Fetch Available Assessors ---
$assessors = [];
try {
    $sql_assessors = "SELECT id, full_name, username FROM users WHERE role = 'assessor' ORDER BY full_name ASC";
    $stmt_assessors = $pdo->query($sql_assessors);
    $assessors = $stmt_assessors->fetchAll(PDO::FETCH_ASSOC);
    if(empty($assessors) && empty($fetch_error)) {
        $fetch_error .= (empty($fetch_error) ? '' : ' ') . "Warning: No users with 'assessor' role found.";
    }
} catch (PDOException $e) {
    $fetch_error .= (empty($fetch_error) ? '' : ' ') . "Error fetching assessors: " . $e->getMessage();
    error_log("Admin Fetch Assessors Error: " . $e->getMessage());
}

// --- CSRF Token Handling ---
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// --- Retrieve Flash Message from Session ---
$message = $_SESSION['message'] ?? null;
$message_type = $_SESSION['message_type'] ?? 'info';
unset($_SESSION['message'], $_SESSION['message_type']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Review Claims - Admin | ClaimsPro</title>
    <style>
        /* --- Internal CSS - Oxford Interface Theme --- */
        /* Copied FULL block from your admin dashboard example + added table/form styles */
         :root {
             --oxford-blue: #002147; --oxford-light-blue: #6fa8dc; --oxford-gold: #ffd700;
             --oxford-white: #f8f8f8; --oxford-gray: #e6e6e6; --success-green: #4CAF50;
             --warning-orange: #FF9800; --error-red: #F44336; --info-blue: #2196F3;
             --pending-bg: #fff3cd; --pending-text: #856404; --review-bg: #cfe2ff;
             --review-text: #0a58ca; --approved-bg: #d1e7dd; --approved-text: #0f5132;
             --rejected-bg: #f8d7da; --rejected-text: #842029; --assessed-bg: #e2e3e5;
             --assessed-text: #41464b;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { display: flex; min-height: 100vh; background-color: var(--oxford-white); color: #333; transition: margin-left 0.3s ease; }

        /* --- Sidebar, Header, Toggle CSS (Based on your Admin Dashboard CSS) --- */
         .sidebar { width: 280px; background-color: var(--oxford-blue); color: white; padding: 20px 0; height: 100vh; position: fixed; top: 0; left: 0; transition: width 0.3s ease; box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1); z-index: 1000; display: flex; flex-direction: column; }
         .sidebar-header { padding: 0 20px 20px; border-bottom: 1px solid var(--oxford-light-blue); margin-bottom: 20px; display: flex; align-items: center; flex-shrink: 0; }
         .sidebar-header img { width: 40px; height: 40px; margin-right: 10px; object-fit: cover; background-color: var(--oxford-light-blue); border-radius: 4px; transition: margin 0.3s ease; }
         .sidebar-header h2 { color: var(--oxford-gold); font-size: 1.5rem; white-space: nowrap; overflow: hidden; transition: opacity 0.3s ease; }
         .sidebar-menu { list-style: none; flex-grow: 1; overflow-y: auto; padding-left: 0; }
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
        .content-wrapper { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); }
        .page-header { margin-bottom: 25px; border-bottom: 1px solid var(--oxford-gray); padding-bottom: 15px;}
        .page-header h2 { color: var(--oxford-blue); margin: 0; font-size: 1.6em;}

        /* Table Styling */
        .reports-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9rem; }
        .reports-table th, .reports-table td { border: 1px solid var(--oxford-gray); padding: 10px 12px; /* Adjusted padding */ text-align: left; vertical-align: middle; }
        .reports-table thead { background-color: var(--oxford-blue); color: white; }
        .reports-table thead th { font-weight: 600; text-transform: uppercase; font-size: 0.85rem; white-space: nowrap;}
        .reports-table tbody tr:nth-child(even) { background-color: #f8f9fa; }
        .reports-table tbody tr:hover { background-color: #e9ecef; }
        .table-container { overflow-x: auto; }

        /* Status Badges */
        .status-badge { display: inline-block; padding: 5px 12px; border-radius: 15px; font-size: 0.8rem; font-weight: 600; text-transform: capitalize; white-space: nowrap; border: 1px solid transparent; }
        .status-pending { background-color: var(--pending-bg); color: var(--pending-text); border-color: var(--pending-text); }
        .status-under_review { background-color: var(--review-bg); color: var(--review-text); border-color: var(--review-text); }
        .status-assessed { background-color: var(--assessed-bg); color: var(--assessed-text); border-color: var(--assessed-text); }
        .status-approved { background-color: var(--approved-bg); color: var(--approved-text); border-color: var(--approved-text); }
        .status-rejected { background-color: var(--rejected-bg); color: var(--rejected-text); border-color: var(--rejected-text); }

        /* Assign form styling */
        .assign-form { display: flex; gap: 5px; align-items: center; min-width: 250px; }
        .assign-form select { padding: 6px 8px; /* Slightly more padding */ border: 1px solid var(--oxford-gray); border-radius: 4px; font-size: 0.85rem; flex-grow: 1; max-width: 180px; background-color: #fff; }
        .assign-form button { padding: 6px 12px; font-size: 0.85rem; background-color: var(--info-blue); color: white; border: none; border-radius: 4px; cursor: pointer; white-space: nowrap; transition: background-color 0.3s ease; }
        .assign-form button:hover { background-color: #1a8ae0; }
        .assign-form button i { margin-right: 4px; }

        /* Action Buttons in Table */
        .action-buttons .action-btn { display: inline-flex; align-items: center; padding: 6px 10px; margin-right: 5px; border-radius: 4px; text-decoration: none; font-size: 0.85rem; border: none; cursor: pointer; transition: all 0.3s ease; }
        .action-buttons .action-btn:hover { opacity: 0.85; transform: translateY(-1px); }
        .action-buttons .action-btn i { margin-right: 5px; }
        .action-buttons .action-btn-view { background-color: var(--success-green); color: white; }
        /* Add other specific action button styles if needed */

         /* Messages */
        .message { padding: 15px; border-radius: 6px; margin-bottom: 20px; font-size: 0.95rem; border: 1px solid transparent; }
        .message-error { color: #721c24; background-color: #f8d7da; border-color: #f5c6cb; }
        .message-success { color: #0f5132; background-color: #d1e7dd; border-color: #badbcc; }
        .message-warning { color: #856404; background-color: #fff3cd; border-color: #ffeeba; } /* Added for warning */
        .no-reports { text-align: center; padding: 30px; color: #6c757d; font-style: italic; background-color: #f8f9fa; border: 1px dashed var(--oxford-gray); border-radius: 8px; margin-top: 20px;}

        /* Responsive */
        @media (max-width: 992px) { /* ... */ }
        @media (max-width: 768px) { /* ... */ }
        @media (max-width: 576px) { /* ... */ }
         /* Ensure all responsive styles from admin dashboard are included */

    </style>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body class=""> <div class="sidebar">
         <div class="sidebar-header">
             <img src="../assets/images/logo.png" alt="ClaimsPro Logo" onerror="this.style.display='none'; this.onerror=null;">
             <h2>ClaimsPro</h2>
         </div>
         <ul class="sidebar-menu">
             <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
             <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
             <li><a href="manage_users.php" class="<?= ($currentPage == 'manage_users.php') ? 'active' : '' ?>"><i class="fas fa-users-cog"></i> <span>Manage Users</span></a></li>
              <li><a href="manage_companies.php" class="<?= ($currentPage == 'manage_companies.php') ? 'active' : '' ?>"><i class="fas fa-building"></i> <span>Manage Companies</span></a></li>
             <li><a href="view_reports.php" class="<?= ($currentPage == 'view_reports.php') ? 'active' : '' ?>"><i class="fas fa-folder-open"></i> <span>View All Reports</span></a></li>
             <li><a href="review_claims.php" class="active"><i class="fas fa-check-circle"></i> <span>Review Claims</span></a></li>
             <li><a href="reports.php" class="<?= ($currentPage == 'reports.php') ? 'active' : '' ?>"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
             <li><a href="view_logs.php" class="<?= ($currentPage == 'view_logs.php') ? 'active' : '' ?>"><i class="fas fa-clipboard-list"></i> <span>System Logs</span></a></li>
             <li><a href="settings.php" class="<?= ($currentPage == 'settings.php') ? 'active' : '' ?>"><i class="fas fa-cog"></i> <span>Settings</span></a></li>
             <li class="menu-divider"></li>
             <li><a href="profile.php" class="<?= ($currentPage == 'profile.php') ? 'active' : '' ?>"><i class="fas fa-user"></i> <span>My Profile</span></a></li>
             <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
         </ul>
          <div class="sidebar-footer"> &copy; <?= date('Y') ?> ClaimsPro Inc. </div>
    </div>

    <div class="main-content">
        <div class="header">
             <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
             <h1>Review Claims & Assign Assessors</h1> <div class="user-info">
                 <img src="<?= htmlspecialchars($avatar) ?>" alt="Admin Avatar" onerror="this.src='../assets/images/avatars/default.png'; this.onerror=null;">
                 <div class="user-details">
                     <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                     <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                 </div>
             </div>
         </div>

        <div class="content-wrapper">
             <div class="page-header">
                 <h2>Incident Reports Requiring Action</h2>
                 </div>

            <?php if ($message): ?>
                 <div class="message message-<?= htmlspecialchars($message_type) ?>">
                     <?= htmlspecialchars($message) ?>
                 </div>
             <?php endif; ?>

             <?php if ($fetch_error && empty($reports)): // Show main fetch error only if no reports displayed ?>
                 <p class="message message-error"><?= htmlspecialchars($fetch_error) ?></p>
             <?php elseif (empty($reports)): ?>
                 <p class="no-reports">No incident reports require review or assignment at this time.</p>
             <?php else: ?>
                  <?php if ($fetch_error): // Display assessor warning even if reports exist ?>
                     <p class="message message-warning"><?= htmlspecialchars($fetch_error) ?></p>
                 <?php endif; ?>
                 <div class="table-container">
                     <table class="reports-table">
                         <thead>
                             <tr>
                                 <th>ID</th>
                                 <th>Type</th>
                                 <th>Member</th>
                                 <th>Submitter</th>
                                 <th>Submitted</th>
                                 <th>Status</th>
                                 <th>Assigned To</th>
                                 <th style="min-width: 300px;">Actions / Assign</th>
                             </tr>
                         </thead>
                         <tbody>
                             <?php foreach ($reports as $report): ?>
                                 <tr>
                                     <td>#<?= htmlspecialchars($report['id']) ?></td>
                                     <td><?= htmlspecialchars($report['incident_type'] ?? 'N/A') ?></td>
                                     <td><?= htmlspecialchars($report['member_username'] ?? 'N/A') ?></td>
                                     <td><?= htmlspecialchars($report['submitter_username'] ?? 'N/A') ?> <br> <small>(<?= htmlspecialchars(ucwords(str_replace('_',' ',$report['submitter_role'] ?? '')))?>)</small></td>
                                     <td><?= htmlspecialchars(date('M d, Y H:i', strtotime($report['submitted_at']))) ?></td>
                                     <td>
                                         <span class="status-badge status-<?= htmlspecialchars(str_replace(' ', '_', strtolower($report['status']))) ?>">
                                             <?= htmlspecialchars(ucwords(str_replace('_', ' ', $report['status']))) ?>
                                         </span>
                                     </td>
                                      <td><?= htmlspecialchars($report['current_assessor_name'] ?? '-- Unassigned --') ?></td>
                                     <td class="action-buttons">
                                         <a href="view_report_details.php?id=<?= $report['id'] ?>" class="action-btn action-btn-view" title="View Full Details"><i class="fas fa-eye"></i> View</a>

                                         <?php if (($report['status'] === 'pending' || $report['status'] === 'under_review') && !empty($assessors)): ?>
                                             <form action="assign_assessor_action.php" method="POST" class="assign-form" style="display: inline-block; margin-left: 5px; vertical-align: middle;">
                                                 <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token); ?>">
                                                 <input type="hidden" name="report_id" value="<?= htmlspecialchars($report['id']); ?>">
                                                 <label for="assessor_id_<?= $report['id'] ?>" class="sr-only">Assign Assessor</label>
                                                 <select name="assessor_id" id="assessor_id_<?= $report['id'] ?>" required title="Select Assessor to Assign">
                                                     <option value="">-- Select --</option>
                                                     <?php foreach ($assessors as $assessor): ?>
                                                         <option value="<?= htmlspecialchars($assessor['id']); ?>"
                                                             <?= ($report['assigned_assessor_id'] == $assessor['id']) ? 'selected' : '' ?>>
                                                             <?= htmlspecialchars($assessor['full_name'] ?? $assessor['username']); ?>
                                                         </option>
                                                     <?php endforeach; ?>
                                                      <?php if ($report['assigned_assessor_id']): ?>
                                                          <option value="">-- Unassign --</option>
                                                      <?php endif; ?>
                                                 </select>
                                                 <button type="submit" title="<?= $report['assigned_assessor_id'] ? 'Update Assignment' : 'Assign Assessor' ?>">
                                                     <i class="fas fa-user-check"></i> <?= $report['assigned_assessor_id'] ? 'Update' : 'Assign' ?>
                                                 </button>
                                             </form>
                                        <?php elseif (empty($assessors) && ($report['status'] === 'pending' || $report['status'] === 'under_review')): ?>
                                            <span style="font-size: 0.8em; color: var(--error-red); margin-left: 5px;">(No assessors available)</span>
                                        <?php endif; ?>
                                        </td>
                                 </tr>
                             <?php endforeach; ?>
                         </tbody>
                     </table>
                 </div>
             <?php endif; ?>

         </div> </div> <script>
         // Full sidebar toggle JavaScript from your admin dashboard example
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