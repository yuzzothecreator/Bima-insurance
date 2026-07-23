<?php
// police/view_my_reports.php

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and SPECIFIC Role Check ---
// Ensure only logged-in users with 'police' role can access
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'police') {
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed

// --- User Information (Police Officer) ---
$current_user = [
    'id'        => $_SESSION['user']['id'],
    'full_name' => $_SESSION['user']['full_name'] ?? $_SESSION['user']['username'] ?? 'Officer',
    'username'  => $_SESSION['user']['username'] ?? 'police_user',
    'role'      => $_SESSION['user']['role'],
    'avatar'    => $_SESSION['user']['avatar'] ?? '../assets/images/avatars/default.png' // Adjust path
];
$user_role = $current_user['role'];
$full_name = $current_user['full_name'];
$police_officer_id = $current_user['id']; // Submitter ID for the query

// --- Fetch Reports Submitted by this Officer ---
$reports = [];
$fetch_error = '';
try {
    // Select reports submitted by the logged-in police officer
    // Added u_member.username to show who the report is about
    $sql = "SELECT
                ir.id,
                ir.incident_type,
                ir.status,
                ir.submitted_at,
                u_member.username AS member_username,
                u_member.id AS member_id
            FROM
                incident_reports ir
            JOIN
                users u_member ON ir.member_id = u_member.id
            WHERE
                ir.submitted_by_user_id = :submitter_id
            ORDER BY
                ir.submitted_at DESC"; // Show newest reports first

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':submitter_id', $police_officer_id, PDO::PARAM_INT);
    $stmt->execute();
    $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $fetch_error = "Error fetching your submitted reports: " . $e->getMessage();
    error_log("Police View My Reports Error (Officer ID: $police_officer_id): " . $e->getMessage());
    // Set a user-friendly message
    $fetch_error = "Could not retrieve your submitted reports at this time. Please try again later.";
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Submitted Reports - <?= htmlspecialchars($full_name) ?> | ClaimsPro</title>
    <style>
        /* --- Re-use the CSS from your Member/Police Dashboard --- */
        /* Copy the entire <style> block from the police dashboard PHP file here, */
        /* OR link to a central CSS file e.g.: */
        /* <link rel="stylesheet" href="../assets/css/dashboard-styles.css"> */

        /* --- TEMP STYLES (Replace with your actual CSS link/block) --- */
         :root { /* Theme variables */
             --oxford-blue: #002147; --oxford-light-blue: #6fa8dc; --oxford-gold: #ffd700;
             --oxford-white: #f8f8f8; --oxford-gray: #e6e6e6; --info-blue: #2196F3;
             --pending-bg: #fff3cd; --pending-text: #856404; --review-bg: #cfe2ff;
             --review-text: #0a58ca; --approved-bg: #d1e7dd; --approved-text: #0f5132;
             --rejected-bg: #f8d7da; --rejected-text: #842029; --assessed-bg: #e2e3e5;
             --assessed-text: #41464b;
             /* Add other variables as needed */
         }
         * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
         body { display: flex; min-height: 100vh; background-color: var(--oxford-white); color: #333; transition: margin-left 0.3s ease; }
         /* --- Include ALL Sidebar, Header, Toggle, Content, Table, Status Badge, etc. CSS Here --- */
         /* For brevity, I am omitting the full CSS block, but you MUST include it */
         .sidebar { width: 280px; background-color: var(--oxford-blue); color: white; padding: 20px 0; height: 100vh; position: fixed; top: 0; left: 0; /* ... more styles */ display: flex; flex-direction: column; }
         .sidebar-header { padding: 0 20px 20px; border-bottom: 1px solid var(--oxford-light-blue); margin-bottom: 20px; /* ... more styles */ }
         .sidebar-menu { list-style: none; flex-grow: 1; overflow-y: auto; }
         .sidebar-menu li { margin-bottom: 5px; }
         .sidebar-menu a { display: flex; align-items: center; color: white; padding: 12px 20px; text-decoration: none; transition: background-color 0.3s, border-left 0.3s; border-left: 4px solid transparent; white-space: nowrap; overflow: hidden; }
         .sidebar-menu a:hover { background-color: rgba(255, 255, 255, 0.1); border-left-color: var(--oxford-gold); }
         .sidebar-menu a.active { background-color: rgba(255, 255, 255, 0.2); border-left-color: var(--oxford-gold); font-weight: 600; }
         .sidebar-menu i { width: 24px; min-width: 24px; text-align: center; margin-right: 12px; font-size: 1.1rem; }
         .menu-divider { height: 1px; background-color: rgba(255, 255, 255, 0.1); margin: 15px 20px; }
         .sidebar-footer { padding: 15px 20px; margin-top: auto; border-top: 1px solid var(--oxford-light-blue); font-size: 0.8rem; color: rgba(255, 255, 255, 0.7); }
         .main-content { margin-left: 280px; width: calc(100% - 280px); padding: 30px; transition: margin-left 0.3s ease, width 0.3s ease; }
         .header { display: flex; align-items: center; padding: 15px 25px; background-color: white; box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); margin-bottom: 30px; border-radius: 8px; flex-wrap: wrap; }
         .sidebar-toggle-btn { background: none; border: none; color: var(--oxford-blue); font-size: 1.5rem; cursor: pointer; padding: 5px 10px; margin-right: 15px; }
         .header h1 { color: var(--oxford-blue); font-size: 1.8rem; flex-grow: 1; }
         .user-info { display: flex; align-items: center; margin-left: auto; }
         .user-info img { width: 40px; height: 40px; border-radius: 50%; margin-right: 12px; border: 2px solid var(--oxford-light-blue); object-fit: cover; }
         .user-details { display: flex; flex-direction: column; text-align: right; }
         .user-name { font-weight: 600; }
         .user-role { font-size: 0.8rem; color: var(--oxford-light-blue); margin-top: 2px; text-transform: capitalize; }
         body.sidebar-collapsed .sidebar { width: 80px; }
         body.sidebar-collapsed .main-content { margin-left: 80px; width: calc(100% - 80px); }
         /* Page specific */
        .content-wrapper { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); }
        .page-header { margin-bottom: 25px; border-bottom: 1px solid var(--oxford-gray); padding-bottom: 15px;}
        .page-header h2 { color: var(--oxford-blue); margin: 0; }
         /* Table styles */
        .reports-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .reports-table th, .reports-table td { border: 1px solid var(--oxford-gray); padding: 12px 15px; text-align: left; vertical-align: middle; }
        .reports-table thead { background-color: var(--oxford-blue); color: white; }
        .reports-table thead th { font-weight: 600; text-transform: uppercase; font-size: 0.9rem; }
        .reports-table tbody tr:nth-child(even) { background-color: #f8f9fa; }
        .reports-table tbody tr:hover { background-color: #e9ecef; }
        .reports-table td { font-size: 0.95rem; }
        /* Status Badges */
        .status-badge { display: inline-block; padding: 5px 12px; border-radius: 15px; font-size: 0.8rem; font-weight: 600; text-transform: capitalize; white-space: nowrap; border: 1px solid transparent; }
        .status-pending { background-color: var(--pending-bg); color: var(--pending-text); border-color: var(--pending-text); }
        .status-under_review { background-color: var(--review-bg); color: var(--review-text); border-color: var(--review-text); }
        .status-assessed { background-color: var(--assessed-bg); color: var(--assessed-text); border-color: var(--assessed-text); }
        .status-approved { background-color: var(--approved-bg); color: var(--approved-text); border-color: var(--approved-text); }
        .status-rejected { background-color: var(--rejected-bg); color: var(--rejected-text); border-color: var(--rejected-text); }
        /* Action buttons */
        .action-btn { display: inline-block; padding: 6px 12px; margin-right: 5px; border-radius: 4px; text-decoration: none; font-size: 0.9rem; border: none; cursor: pointer; transition: background-color 0.3s ease; background-color: var(--info-blue); color: white; }
        .action-btn:hover { background-color: #1a8ae0; }
        .action-btn i { margin-right: 5px; }
        /* Other styles */
        .error-message { color: #721c24; background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 15px; border-radius: 6px; margin-bottom: 20px; }
        .no-reports { text-align: center; padding: 30px; color: #6c757d; font-style: italic; background-color: #f8f9fa; border: 1px dashed var(--oxford-gray); border-radius: 8px; margin-top: 20px;}
        .table-container { overflow-x: auto; } /* For responsiveness */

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
            <li><a href="../official/submit_report.php"><i class="fas fa-file-pen"></i> <span>Submit New Report</span></a></li>
            <li><a href="view_my_reports.php" class="active"><i class="fas fa-list-ul"></i> <span>View My Reports</span></a></li>

            <li class="menu-divider"></li>
            <li><a href="../profile.php" class="<?= ($currentPage == 'profile.php') ? 'active' : '' ?>"><i class="fas fa-user-edit"></i> <span>My Profile</span></a></li>
            <li><a href="../help.php" class="<?= ($currentPage == 'help.php') ? 'active' : '' ?>"><i class="fas fa-question-circle"></i> <span>Help Center</span></a></li>
            <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
         <div class="sidebar-footer"> &copy; <?= date('Y') ?> ClaimsPro Inc. </div>
    </div>

    <div class="main-content">
        <div class="header">
            <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
            <h1>My Submitted Reports</h1>
            <div class="user-info">
                 <img src="<?= htmlspecialchars($current_user['avatar']) ?>" alt="Officer Avatar" onerror="this.src='../assets/images/avatars/default.png'; this.onerror=null;"> <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                    <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                </div>
            </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>Reports Filed By You</h2>
            </div>

            <?php if ($fetch_error): ?>
                <p class="error-message"><?= htmlspecialchars($fetch_error) ?></p>
            <?php else: ?>
                <?php if (empty($reports)): ?>
                    <p class="no-reports">You have not submitted any incident reports yet.</p>
                <?php else: ?>
                    <div class="table-container">
                        <table class="reports-table">
                            <thead>
                                <tr>
                                    <th>Report ID</th>
                                    <th>Incident Type</th>
                                    <th>Member Involved</th> <th>Date Submitted</th>
                                    <th>Current Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($reports as $report): ?>
                                    <tr>
                                        <td>#<?= htmlspecialchars($report['id']) ?></td>
                                        <td><?= htmlspecialchars($report['incident_type'] ?? 'N/A') ?></td>
                                        <td><?= htmlspecialchars($report['member_username'] ?? 'N/A') ?> (ID: <?= htmlspecialchars($report['member_id']) ?>)</td> <td><?= htmlspecialchars(date('M d, Y H:i', strtotime($report['submitted_at']))) ?></td>
                                        <td>
                                            <span class="status-badge status-<?= htmlspecialchars(str_replace(' ', '_', strtolower($report['status']))) ?>">
                                                <?= htmlspecialchars(ucwords(str_replace('_', ' ', $report['status']))) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="view_report_details.php?id=<?= htmlspecialchars($report['id']) ?>" class="action-btn" title="View Details">
                                                <i class="fas fa-eye"></i> Details
                                            </a>
                                            </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div> <?php endif; ?>
            <?php endif; ?>

        </div> </div> <script>
         // Copy the sidebar toggle JavaScript here
          document.addEventListener('DOMContentLoaded', function() {
             const sidebarToggle = document.getElementById('sidebarToggle');
             const body = document.body;
             const toggleSidebar = () => { /* ... */ }; // Full toggle logic
             if (sidebarToggle) sidebarToggle.addEventListener('click', toggleSidebar);
             // Apply saved state etc.
             // ... (Rest of the toggle and localStorage script) ...
               const savedState = localStorage.getItem('sidebarState');
               // ... rest of the JS ...
         });
    </script>
</body>
</html>