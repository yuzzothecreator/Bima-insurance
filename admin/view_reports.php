<?php
// admin/view_reports.php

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

// --- Fetch All Incident Reports ---
$reports = [];
$fetch_error = '';
try {
    // Select all reports, joining users for submitter, member, and current assessor names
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
                    LEFT JOIN users u_assessor ON ir.assigned_assessor_id = u_assessor.id -- Left join for assessor
                    ORDER BY
                        CASE ir.status           -- Order by status priority
                            WHEN 'pending' THEN 1
                            WHEN 'under_review' THEN 2
                            WHEN 'assessed' THEN 3
                            WHEN 'approved' THEN 4
                            WHEN 'rejected' THEN 5
                            ELSE 6
                        END ASC,
                        ir.submitted_at DESC"; // Then newest first within status group

    $stmt_reports = $pdo->query($sql_reports);
    $reports = $stmt_reports->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $fetch_error = "Error fetching incident reports: " . $e->getMessage();
    error_log("Admin View Reports Fetch Error: " . $e->getMessage());
    $fetch_error = "Could not retrieve reports at this time. Please try again later.";
}

// --- Fetch Available Assessors ---
$assessors = [];
try {
    $sql_assessors = "SELECT id, full_name, username FROM users WHERE role = 'assessor' ORDER BY full_name ASC";
    $stmt_assessors = $pdo->query($sql_assessors);
    $assessors = $stmt_assessors->fetchAll(PDO::FETCH_ASSOC);
    if(empty($assessors)) {
        $fetch_error .= (empty($fetch_error) ? '' : ' ') . "Warning: No users with the 'assessor' role found.";
    }
} catch (PDOException $e) {
    $fetch_error .= (empty($fetch_error) ? '' : ' ') . "Error fetching assessors: " . $e->getMessage(); // Append error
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
unset($_SESSION['message'], $_SESSION['message_type']); // Clear after retrieving

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Incident Reports - Admin | ClaimsPro</title>
    <style>
        /* --- Internal CSS - Oxford Interface Theme --- */
        /* (Same FULL CSS block as used in admin/dashboard.php) */
        :root {
             --oxford-blue: #002147; --oxford-light-blue: #6fa8dc; --oxford-gold: #ffd700;
             --oxford-white: #f8f8f8; --oxford-gray: #e6e6e6; --info-blue: #2196F3;
             --pending-bg: #fff3cd; --pending-text: #856404; --review-bg: #cfe2ff;
             --review-text: #0a58ca; --approved-bg: #d1e7dd; --approved-text: #0f5132;
             --rejected-bg: #f8d7da; --rejected-text: #842029; --assessed-bg: #e2e3e5;
             --assessed-text: #41464b;
             --success-green: #4CAF50; --error-red: #F44336;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { display: flex; min-height: 100vh; background-color: var(--oxford-white); color: #333; transition: margin-left 0.3s ease; }

        /* --- Include ALL Sidebar, Header, Toggle, Content, Table, Badge, Button, etc. CSS Here --- */
        /* ... (Full CSS block copied from admin/dashboard.php) ... */
        .sidebar { width: 280px; background-color: var(--oxford-blue); /* ... */ height: 100vh; position: fixed; /* ... */ display: flex; flex-direction: column; }
        .main-content { margin-left: 280px; width: calc(100% - 280px); padding: 30px; /* ... */ }
        .header { /* ... */ }
        .content-wrapper { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); }
        .page-header { margin-bottom: 25px; border-bottom: 1px solid var(--oxford-gray); padding-bottom: 15px;}
        .page-header h2 { color: var(--oxford-blue); margin: 0; }
        .reports-table { width: 100%; border-collapse: collapse; margin-top: 20px; font-size: 0.9rem; }
        .reports-table th, .reports-table td { border: 1px solid var(--oxford-gray); padding: 8px 10px; text-align: left; vertical-align: middle; }
        .reports-table thead { background-color: var(--oxford-blue); color: white; }
        .reports-table thead th { font-weight: 600; text-transform: uppercase; font-size: 0.85rem; }
        .reports-table tbody tr:nth-child(even) { background-color: #f8f9fa; }
        .reports-table tbody tr:hover { background-color: #e9ecef; }
        .table-container { overflow-x: auto; }
        .status-badge { display: inline-block; padding: 4px 10px; border-radius: 12px; font-size: 0.75rem; font-weight: 600; text-transform: capitalize; white-space: nowrap; border: 1px solid transparent; }
        /* Add all status badge color styles */
        .status-pending { background-color: var(--pending-bg); color: var(--pending-text); border-color: var(--pending-text); }
        .status-under_review { background-color: var(--review-bg); color: var(--review-text); border-color: var(--review-text); }
        .status-assessed { background-color: var(--assessed-bg); color: var(--assessed-text); border-color: var(--assessed-text); }
        .status-approved { background-color: var(--approved-bg); color: var(--approved-text); border-color: var(--approved-text); }
        .status-rejected { background-color: var(--rejected-bg); color: var(--rejected-text); border-color: var(--rejected-text); }
        /* Assign form styling */
        .assign-form { display: flex; gap: 5px; align-items: center; min-width: 250px; }
        .assign-form select { padding: 4px 6px; border: 1px solid #ccc; border-radius: 4px; font-size: 0.85rem; flex-grow: 1; max-width: 180px; /* Limit width */ }
        .assign-form button { padding: 5px 10px; font-size: 0.8rem; background-color: var(--info-blue); color: white; border: none; border-radius: 4px; cursor: pointer; white-space: nowrap; }
        .assign-form button:hover { background-color: #1a8ae0; }
        .assign-form button i { margin-right: 4px; }
        .action-btn { display: inline-block; padding: 4px 8px; margin-right: 3px; border-radius: 4px; text-decoration: none; font-size: 0.8rem; border: none; cursor: pointer; transition: opacity 0.3s ease; }
        .action-btn-view { background-color: var(--success-green); color: white; }
        .action-btn-view:hover { opacity: 0.8; }
        .action-btn i { margin-right: 3px; }
         /* Messages */
        .message { padding: 15px; border-radius: 6px; margin-bottom: 20px; font-size: 0.95rem; }
        .message-error { color: #721c24; background-color: #f8d7da; border: 1px solid #f5c6cb; }
        .message-success { color: #0f5132; background-color: #d1e7dd; border: 1px solid #badbcc; }
        .no-reports { text-align: center; padding: 30px; color: #6c757d; font-style: italic; background-color: #f8f9fa; border: 1px dashed var(--oxford-gray); border-radius: 8px; margin-top: 20px;}
        /* Ensure other styles (sidebar, header, etc.) are included */
        body.sidebar-collapsed .main-content { margin-left: 80px; width: calc(100% - 80px); }
        /* Add other styles */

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
             <li><a href="view_reports.php" class="active"><i class="fas fa-folder-open"></i> <span>View All Reports</span></a></li>
             <li><a href="review_claims.php" class="<?= ($currentPage == 'review_claims.php') ? 'active' : '' ?>"><i class="fas fa-check-circle"></i> <span>Review Claims</span></a></li>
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
             <h1>Manage Incident Reports</h1>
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
                 <h2>All Submitted Reports</h2>
                 </div>

            <?php if ($message): ?>
                 <div class="message message-<?= htmlspecialchars($message_type) ?>">
                     <?= htmlspecialchars($message) ?>
                 </div>
             <?php endif; ?>

             <?php if ($fetch_error && empty($reports)): // Show main fetch error only if no reports displayed ?>
                 <p class="message message-error"><?= htmlspecialchars($fetch_error) ?></p>
             <?php elseif (empty($reports)): ?>
                 <p class="no-reports">No incident reports have been submitted yet.</p>
             <?php else: ?>
                 <div class="table-container">
                     <table class="reports-table">
                         <thead>
                             <tr>
                                 <th>ID</th>
                                 <th>Type</th>
                                 <th>Member</th>
                                 <th>Submitter</th>
                                 <th>Submitted On</th>
                                 <th>Status</th>
                                 <th>Assigned To</th>
                                 <th style="min-width: 300px;">Assign Assessor / Action</th> </tr>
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
                                     <td>
                                         <a href="view_report_details.php?id=<?= $report['id'] ?>" class="action-btn action-btn-view" title="View Full Details"><i class="fas fa-eye"></i> View</a>

                                         <?php if (($report['status'] === 'pending' || $report['status'] === 'under_review') && !empty($assessors)): ?>
                                             <form action="assign_assessor_action.php" method="POST" class="assign-form" style="display: inline-block; margin-left: 5px; vertical-align: middle;">
                                                 <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token); ?>">
                                                 <input type="hidden" name="report_id" value="<?= htmlspecialchars($report['id']); ?>">
                                                 <label for="assessor_id_<?= $report['id'] ?>" class="sr-only">Assign Assessor</label> <select name="assessor_id" id="assessor_id_<?= $report['id'] ?>" required title="Select Assessor to Assign">
                                                     <option value="">-- Select Assessor --</option>
                                                     <?php foreach ($assessors as $assessor): ?>
                                                         <option value="<?= htmlspecialchars($assessor['id']); ?>"
                                                             <?= ($report['assigned_assessor_id'] == $assessor['id']) ? 'selected' : '' ?>>
                                                             <?= htmlspecialchars($assessor['full_name'] ?? $assessor['username']); ?>
                                                         </option>
                                                     <?php endforeach; ?>
                                                      <?php if ($report['assigned_assessor_id']): // Option to unassign ?>
                                                          <option value="">-- Unassign --</option>
                                                      <?php endif; ?>
                                                 </select>
                                                 <button type="submit" title="<?= $report['assigned_assessor_id'] ? 'Update Assignment' : 'Assign Assessor' ?>">
                                                     <i class="fas fa-user-check"></i> <?= $report['assigned_assessor_id'] ? 'Update' : 'Assign' ?>
                                                 </button>
                                             </form>
                                        <?php elseif (empty($assessors) && ($report['status'] === 'pending' || $report['status'] === 'under_review')): ?>
                                            <span style="font-size: 0.8em; color: var(--error-red); margin-left: 5px;">(No assessors available)</span>
                                        <?php else: ?>
                                             <?php endif; ?>
                                     </td>
                                 </tr>
                             <?php endforeach; ?>
                         </tbody>
                     </table>
                 </div>
             <?php endif; ?>

         </div> </div> <script>
         // Copy the full sidebar toggle JavaScript from your previous examples here
         document.addEventListener('DOMContentLoaded', function() {
             const sidebarToggle = document.getElementById('sidebarToggle');
             // ... (Rest of the toggle and localStorage script) ...
             if (sidebarToggle) { /* ... Attach event listener ... */ }
         });
    </script>
</body>
</html>