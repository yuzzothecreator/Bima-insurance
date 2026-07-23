<?php
// admin/dashboard.php - MODIFIED Super Admin view (no assignment actions)

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'admin') {
    $_SESSION['login_error'] = "Access denied. Please log in as an administrator.";
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed
if (!isset($pdo)) {
     error_log("Admin Dashboard Error: \$pdo database connection variable not set after including db.php.");
     die("Database connection failed. Please contact administrator.");
}

// --- User Information (Admin) ---
$current_user = $_SESSION['user'];
$admin_id = $current_user['id'];
$user_role = $current_user['role'];
$full_name = htmlspecialchars($current_user['full_name'] ?? $current_user['username'] ?? 'Admin');
$avatar = htmlspecialchars($current_user['avatar'] ?? '../assets/images/avatars/default.png');
// Basic validation/fallback for avatar path
if (!filter_var($avatar, FILTER_VALIDATE_URL) && !file_exists(realpath(__DIR__ . '/..') . '/' . trim($avatar,'./'))) {
    $avatar = '../assets/images/avatars/default.png';
}


// --- Fetch Data for Dashboard Cards ---
// Using try-catch for robustness, defaulting to 0 on error
$total_users = 0;
$pending_review_claims = 0;
$total_claims = 0;
$approved_claims = 0;
$fetch_stats_error = '';

try {
    $total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    // Count statuses that typically require admin/company admin review
    $pending_review_claims = $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status IN ('pending', 'submitted', 'under_review', 'assessed', 'pending_approval')")->fetchColumn();
    $total_claims = $pdo->query("SELECT COUNT(*) FROM incident_reports")->fetchColumn();
    $approved_claims = $pdo->query("SELECT COUNT(*) FROM incident_reports WHERE status = 'approved'")->fetchColumn();
} catch (PDOException $e) {
     $fetch_stats_error = "Error fetching dashboard statistics.";
     error_log("Admin Dashboard Stats Fetch Error: " . $e->getMessage());
     // Set stats to 0 or indicate error
     $total_users = $pending_review_claims = $total_claims = $approved_claims = 'N/A';
}


// --- Fetch All Incident Reports for the Table Overview ---
$reports = [];
$fetch_reports_error = '';
try {
    // Select all reports, joining necessary info including assigned assessor name and company name
    $sql_reports = "SELECT
                        ir.id, ir.incident_type, ir.status, ir.submitted_at, ir.updated_at,
                        ir.assigned_assessor_id, -- Keep the ID if needed for logic elsewhere
                        u_member.username AS member_username,
                        u_submitter.username AS submitter_username,
                        u_submitter.role AS submitter_role,
                        u_assessor.full_name AS current_assessor_name, -- Name of assigned assessor
                        ic.name AS insurance_company_name -- Name of associated company
                    FROM
                        incident_reports ir
                    JOIN users u_member ON ir.member_id = u_member.id
                    JOIN users u_submitter ON ir.submitted_by_user_id = u_submitter.id
                    LEFT JOIN users u_assessor ON ir.assigned_assessor_id = u_assessor.id -- Get assigned assessor name
                    LEFT JOIN insurance_companies ic ON ir.insurance_company_id = ic.id -- Get company name
                    ORDER BY
                        CASE ir.status       -- Order by status priority
                            WHEN 'pending' THEN 1
                            WHEN 'submitted' THEN 2
                            WHEN 'under_review' THEN 3
                            WHEN 'assessed' THEN 4
                            WHEN 'pending_approval' THEN 5
                            WHEN 'approved' THEN 6
                            WHEN 'rejected' THEN 7
                            WHEN 'closed' THEN 8
                            ELSE 9
                        END ASC,
                        ir.updated_at DESC"; // Then newest first within status group

    $stmt_reports = $pdo->query($sql_reports); // Simple query, no user input here
    $reports = $stmt_reports->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $fetch_reports_error = "Error fetching reports overview: " . $e->getMessage();
    error_log("Admin Dashboard Reports Fetch Error: " . $e->getMessage());
}

// --- CSRF Token Handling ---
// Still good practice even if no forms currently use it on this specific page
if (empty($_SESSION['csrf_token'])) {
     try {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
     } catch (Exception $e) {
        error_log("CSRF Token generation failed: " . $e->getMessage());
        $csrf_token = null;
     }
}
$csrf_token = $_SESSION['csrf_token'] ?? null;

// --- Retrieve Flash Message from Session ---
$message = $_SESSION['message'] ?? null;
$message_type = $_SESSION['message_type'] ?? 'info';
unset($_SESSION['message'], $_SESSION['message_type']);

// --- Helper Functions --- (Added for consistency)
function formatDateTime($dateString, $format = 'M d, Y H:i A') { if (empty($dateString) || $dateString === '0000-00-00 00:00:00' || $dateString === null) { return 'N/A'; } try { if (strpos($dateString, ' ') === false && strlen($dateString) === 10) { $format = 'M d, Y'; } $date = new DateTime($dateString); return $date->format($format); } catch (Exception $e) { error_log("Date formatting error for value: " . $dateString . " - " . $e->getMessage()); return 'Invalid Date'; } }
function getStatusBadge($status) { if (empty($status)) return 'N/A'; $status_lower = strtolower(str_replace('_', ' ', $status)); $status_class = str_replace(' ', '_', $status_lower); $status_display = ucwords($status_lower); return '<span class="status-badge status-' . htmlspecialchars($status_class) . '">' . htmlspecialchars($status_display) . '</span>'; }

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard | ClaimsPro</title>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* === Internal CSS - Oxford Interface Theme === */
        :root {
            --oxford-blue: #002147; --oxford-light-blue: #00366c; --oxford-accent: #00a4e4;
            --oxford-white: #ffffff; --oxford-off-white: #f8f9fa; --medium-gray: #dee2e6;
            --light-gray: #f1f3f5; --dark-gray: #6c757d; --text-color: #212529;
            --text-muted: #6c757d; --border-color: #e9ecef; --success-green: #28a745;
            --success-bg: #d4edda; --success-border: #c3e6cb; --success-text: #155724;
            --info-blue: #17a2b8; --info-bg: #d1ecf1; --info-border: #bee5eb; --info-text: #0c5460;
            --warning-yellow: #ffc107; --warning-bg: #fff3cd; --warning-border: #ffeeba; --warning-text: #856404;
            --error-red: #dc3545; --error-bg: #f8d7da; --error-border: #f5c6cb; --error-text: #721c24;
            --button-text-color: #ffffff; --input-bg: #ffffff; --focus-ring-color: rgba(0, 164, 228, 0.25);
            --font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            --sidebar-width: 280px; --sidebar-collapsed-width: 80px; --header-height: 70px;
             /* Status Colors */
            --status-pending-bg: #fff3cd; --status-pending-text: #856404; --status-pending-border: #ffeeba;
            --status-submitted-bg: #fff3cd; --status-submitted-text: #856404; --status-submitted-border: #ffeeba;
            --status-under_review-bg: var(--status-pending-bg); --status-under_review-text: var(--status-pending-text); --status-under_review-border: var(--status-pending-border);
            --status-assigned-bg: #d1ecf1; --status-assigned-text: #0c5460; --status-assigned-border: #bee5eb;
            --status-assessing-bg: #cfe2ff; --status-assessing-text: #0a58ca; --status-assessing-border: #b6d4fe;
            --status-assessed-bg: #e2e3e5; --status-assessed-text: #41464b; --status-assessed-border: #d3d6d8;
            --status-pending_approval-bg: var(--status-assessed-bg); --status-pending_approval-text: var(--status-assessed-text); --status-pending_approval-border: var(--status-assessed-border);
            --status-approved-bg: #d4edda; --status-approved-text: #155724; --status-approved-border: #c3e6cb;
            --status-rejected-bg: #f8d7da; --status-rejected-text: #721c24; --status-rejected-border: #f5c6cb;
            --status-closed-bg: #f8f9fa; --status-closed-text: #6c757d; --status-closed-border: #dee2e6;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { font-family: var(--font-family); display: flex; min-height: 100vh; background-color: var(--oxford-off-white); color: var(--text-color); line-height: 1.6; font-size: 16px; transition: margin-left 0.3s ease; }
        a { color: var(--oxford-blue); text-decoration: none; transition: color 0.2s ease; }
        a:hover { text-decoration: underline; color: var(--oxford-accent); }
        h1, h2, h3, h4 { color: var(--oxford-blue); margin-bottom: 0.75em; font-weight: 600; line-height: 1.3; }

        /* --- Layout & Sidebar --- */
        .sidebar { width: var(--sidebar-width); background-color: var(--oxford-blue); color: var(--oxford-white); padding: 0; height: 100vh; position: fixed; top: 0; left: 0; transition: width 0.3s ease-in-out; box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1); z-index: 1000; display: flex; flex-direction: column; overflow-y: auto; overflow-x: hidden; }
        .sidebar-header { padding: 20px 25px; display: flex; align-items: center; border-bottom: 1px solid var(--oxford-light-blue); flex-shrink: 0; }
        .sidebar-header img { height: 40px; margin-right: 15px; }
        .sidebar-header h2 { color: var(--oxford-white); font-size: 1.4rem; margin: 0; font-weight: 600; }
        .sidebar-menu { list-style: none; padding: 20px 0; flex-grow: 1; }
        .sidebar-menu li { margin: 0; }
        .sidebar-menu li a { color: var(--oxford-white); padding: 14px 25px; display: flex; align-items: center; text-decoration: none; transition: background-color 0.2s ease, color 0.2s ease; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sidebar-menu li a:hover { background-color: var(--oxford-light-blue); }
        .sidebar-menu li a.active { background-color: var(--oxford-accent); font-weight: 500; }
        .sidebar-menu li a i { font-size: 1.1em; margin-right: 15px; width: 20px; text-align: center; transition: margin-right 0.3s ease; }
        .sidebar-menu li a span { transition: opacity 0.2s ease; opacity: 1;}
        .menu-divider { height: 1px; background-color: var(--oxford-light-blue); margin: 15px 25px; }
        .sidebar-footer { padding: 15px 25px; font-size: 0.8em; text-align: center; border-top: 1px solid var(--oxford-light-blue); color: rgba(255, 255, 255, 0.7); flex-shrink: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        .main-content { margin-left: var(--sidebar-width); width: calc(100% - var(--sidebar-width)); padding: 30px; transition: margin-left 0.3s ease-in-out, width 0.3s ease-in-out; flex-grow: 1; }
        .header { display: flex; align-items: center; justify-content: space-between; padding: 15px 25px; background-color: var(--oxford-white); box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); margin-bottom: 30px; border-radius: 8px; flex-wrap: wrap; min-height: var(--header-height); }
        .header h1 { margin: 0; font-size: 1.8rem; color: var(--oxford-blue); flex-grow: 1; margin-left: 15px; }
        .sidebar-toggle-btn { background: none; border: none; color: var(--oxford-blue); font-size: 1.5rem; cursor: pointer; padding: 5px; line-height: 1; }
        .user-info { display: flex; align-items: center; margin-left: auto; }
        .user-info img { width: 45px; height: 45px; border-radius: 50%; margin-right: 15px; border: 2px solid var(--medium-gray); object-fit: cover; }
        .user-details { display: flex; flex-direction: column; align-items: flex-end; }
        .user-name { font-weight: 600; color: var(--text-color); }
        .user-role { font-size: 0.85em; color: var(--text-muted); text-transform: capitalize; }

        .content-wrapper { background-color: var(--oxford-white); padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); }
        .page-header { margin-bottom: 30px; border-bottom: 1px solid var(--medium-gray); padding-bottom: 15px; }
        .page-header h2 { margin: 0; font-size: 1.7rem; }

        /* --- Dashboard Specific Styles --- */
         .dashboard-cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); /* Adjust minmax */ gap: 25px; margin-bottom: 40px; }
         .card { background-color: white; border-radius: 10px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.06); padding: 25px; transition: all 0.3s ease; border-top: 4px solid var(--oxford-blue); display: flex; flex-direction: column; justify-content: space-between; min-height: 220px; /* Adjusted height */ }
         .card.card-users { border-top-color: var(--info-blue); } .card.card-claims { border-top-color: var(--warning-yellow); } .card.card-reports { border-top-color: var(--success-green); } .card.card-logs { border-top-color: var(--dark-gray); }
         .card:hover { transform: translateY(-5px); box-shadow: 0 6px 20px rgba(0, 0, 0, 0.1); }
         .card h3 { color: var(--oxford-blue); margin-bottom: 15px; font-size: 1.3rem; display: flex; align-items: center; }
         .card h3 i { margin-right: 12px; /* Increased space */ color: var(--oxford-light-blue); width: 24px; text-align: center; font-size: 1.1em;}
         .card.card-users h3 i { color: var(--info-blue); } .card.card-claims h3 i { color: var(--warning-yellow); } .card.card-reports h3 i { color: var(--success-green); } .card.card-logs h3 i { color: var(--dark-gray); }
         .card p { color: var(--text-muted); margin-bottom: 20px; line-height: 1.6; flex-grow: 1; font-size: 0.95em;}
         .card-actions { margin-top: auto; /* Pushes button/stats down */ }
         .btn { display: inline-flex; align-items: center; justify-content: center; padding: 10px 18px; background-color: var(--oxford-blue); color: white; border: none; border-radius: 6px; cursor: pointer; text-decoration: none; transition: all 0.3s; font-weight: 500; text-align: center; width: 100%; margin-top: 10px; font-size: 0.95em; }
         .btn i { margin-right: 8px; }
         .btn:hover { background-color: var(--oxford-light-blue); transform: translateY(-2px); box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
         .card.card-users .btn { background-color: var(--info-blue); } .card.card-claims .btn { background-color: var(--warning-yellow); color: #333; /* Better contrast */} .card.card-reports .btn { background-color: var(--success-green); } .card.card-logs .btn { background-color: var(--dark-gray); }
         .card.card-users .btn:hover { background-color: #138496; } .card.card-claims .btn:hover { background-color: #e0a800; } .card.card-reports .btn:hover { background-color: #218838; } .card.card-logs .btn:hover { background-color: #5a6268; }
         .card-stats { display: flex; justify-content: space-around; margin-top: 15px; padding-top: 15px; border-top: 1px solid var(--border-color); font-size: 0.9rem; text-align: center; }
         .stat { display: flex; flex-direction: column; align-items: center; padding: 0 5px;}
         .stat-value { font-weight: 600; font-size: 1.3rem; /* Slightly larger */ color: var(--oxford-blue); }
         .stat-label { color: var(--text-muted); font-size: 0.8rem; margin-top: 3px; text-transform: uppercase; letter-spacing: 0.5px;}

        .reports-section { margin-top: 40px; }
        .reports-section h2 { font-size: 1.6em; margin-bottom: 20px; padding-bottom: 10px; border-bottom: 1px solid var(--medium-gray);}

        /* --- Table Styles --- */
        .table-container { overflow-x: auto; width: 100%; margin-top: 20px; border: 1px solid var(--border-color); border-radius: 8px; }
        .data-table { width: 100%; border-collapse: collapse; background-color: var(--oxford-white); }
        .data-table th, .data-table td { border-bottom: 1px solid var(--border-color); padding: 14px 18px; text-align: left; vertical-align: middle; font-size: 0.95rem; }
        .data-table th { background-color: var(--oxford-off-white); color: var(--oxford-blue); font-weight: 600; text-transform: uppercase; font-size: 0.85rem; white-space: nowrap; border-bottom-width: 2px; }
        .data-table tbody tr:last-child td { border-bottom: none; }
        .data-table tbody tr:nth-child(even) { background-color: var(--oxford-off-white); }
        .data-table tbody tr:hover { background-color: var(--light-gray); }
        .data-table td.actions-cell { white-space: nowrap; text-align: center; } /* Center button */

        /* Action Buttons & Badges */
        .action-btn { display: inline-flex; align-items: center; padding: 7px 14px; border-radius: 5px; text-decoration: none; font-size: 0.9rem; border: none; cursor: pointer; transition: all 0.2s ease; font-weight: 500; color: var(--button-text-color); }
        .action-btn i { margin-right: 6px; }
        .view-btn { background-color: var(--info-blue); }
        .view-btn:hover { background-color: #138496; transform: translateY(-1px); box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
        .status-badge { display: inline-block; padding: 5px 12px; border-radius: 15px; font-size: 0.8rem; font-weight: 600; text-transform: capitalize; white-space: nowrap; border: 1px solid transparent; line-height: 1; }
         /* Status colors */
         .status-pending, .status-submitted, .status-under_review { background-color: var(--status-pending-bg); color: var(--status-pending-text); border-color: var(--status-pending-border); }
         .status-assigned { background-color: var(--status-assigned-bg); color: var(--status-assigned-text); border-color: var(--status-assigned-border); }
         .status-assessing { background-color: var(--status-assessing-bg); color: var(--status-assessing-text); border-color: var(--status-assessing-border); }
         .status-assessed, .status-pending_approval { background-color: var(--status-assessed-bg); color: var(--status-assessed-text); border-color: var(--status-assessed-border); }
         .status-approved { background-color: var(--status-approved-bg); color: var(--status-approved-text); border-color: var(--status-approved-border); }
         .status-rejected { background-color: var(--status-rejected-bg); color: var(--status-rejected-text); border-color: var(--status-rejected-border); }
         .status-closed { background-color: var(--status-closed-bg); color: var(--status-closed-text); border-color: var(--status-closed-border); }


        /* --- Messages --- */
        .message { padding: 15px 20px; border-radius: 6px; margin-bottom: 25px; font-size: 0.95rem; border: 1px solid transparent; display: flex; align-items: flex-start; }
        .message i { margin-right: 10px; font-size: 1.2em; line-height: 1.4; flex-shrink: 0; }
        .message-error { color: var(--error-text); background-color: var(--error-bg); border-color: var(--error-border); }
        .message-success { color: var(--success-text); background-color: var(--success-bg); border-color: var(--success-border); }
        .message-info { color: var(--info-text); background-color: var(--info-bg); border-color: var(--info-border); }
        .message-warning { color: var(--warning-text); background-color: var(--warning-bg); border-color: var(--warning-border); }
        .no-reports { text-align: center; padding: 40px 20px; color: var(--dark-gray); font-style: italic; background-color: var(--light-gray); border: 1px dashed var(--medium-gray); border-radius: 8px; margin-top: 20px; }
        .no-reports i { display: block; font-size: 2.5em; margin-bottom: 15px; color: var(--medium-gray);}

        /* --- Sidebar Collapsed State & Responsive --- */
        body.sidebar-collapsed .sidebar { width: var(--sidebar-collapsed-width); }
        body.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); width: calc(100% - var(--sidebar-collapsed-width)); }
        body.sidebar-collapsed .sidebar-header h2 { display: none; } body.sidebar-collapsed .sidebar-header img { margin-right: 0; }
        body.sidebar-collapsed .sidebar-menu li a span { opacity: 0; width: 0; display: inline-block; overflow: hidden; }
        body.sidebar-collapsed .sidebar-menu li a { justify-content: center; } body.sidebar-collapsed .sidebar-menu li a i { margin-right: 0; }
        body.sidebar-collapsed .menu-divider { margin: 15px 10px; } body.sidebar-collapsed .sidebar-footer { display: none; }
        @media (max-width: 1200px) { .dashboard-cards { grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); } }
        @media (max-width: 992px) { .header h1 { font-size: 1.6rem; } .dashboard-cards { grid-template-columns: 1fr 1fr; } }
        @media (max-width: 768px) {
             body:not(.sidebar-collapsed) .sidebar { width: var(--sidebar-collapsed-width); } body:not(.sidebar-collapsed) .main-content { margin-left: var(--sidebar-collapsed-width); width: calc(100% - var(--sidebar-collapsed-width)); }
             body:not(.sidebar-collapsed) .sidebar-header h2 { display: none; } body:not(.sidebar-collapsed) .sidebar-header img { margin-right: 0; }
             body:not(.sidebar-collapsed) .sidebar-menu li a span { opacity: 0; width: 0; } body:not(.sidebar-collapsed) .sidebar-menu li a { justify-content: center; }
             body:not(.sidebar-collapsed) .sidebar-menu li a i { margin-right: 0; } body:not(.sidebar-collapsed) .menu-divider { margin: 15px 10px; }
             body:not(.sidebar-collapsed) .sidebar-footer { display: none; }
             .header { padding: 10px 15px; min-height: 60px; } .header h1 { font-size: 1.4rem; margin-left: 10px; }
             .user-info img { width: 40px; height: 40px; margin-right: 10px; } .user-details { display: none; }
             .main-content { padding: 15px; } .content-wrapper { padding: 20px; } .page-header h2 { font-size: 1.5rem; }
             .data-table th, .data-table td { padding: 10px 12px; font-size: 0.9rem; }
        }
        @media (max-width: 576px) { .dashboard-cards { grid-template-columns: 1fr; } }

    </style>
</head>
<body class=""> <div class="sidebar">
        <div class="sidebar-header">
            <img src="../assets/images/logo.png" alt="ClaimsPro Logo" onerror="this.style.display='none';">
            <h2>ClaimsPro</h2>
        </div>
        <ul class="sidebar-menu">
             <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
             <li><a href="dashboard.php" class="active"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
             <li><a href="manage_users.php" class="<?= ($currentPage == 'manage_users.php') ? 'active' : '' ?>"><i class="fas fa-users-cog"></i> <span>Manage Users</span></a></li>
             <li><a href="manage_companies.php" class="<?= ($currentPage == 'manage_companies.php') ? 'active' : '' ?>"><i class="fas fa-building"></i> <span>Manage Companies</span></a></li>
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
             <h1>Admin Dashboard</h1>
             <div class="user-info">
                 <img src="<?= $avatar ?>" alt="Admin Avatar" onerror="this.src='../assets/images/avatars/default.png';">
                 <div class="user-details">
                     <span class="user-name"><?= $full_name ?></span>
                     <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                 </div>
             </div>
        </div>

        <div class="content-wrapper">
            <?php if ($message): ?>
                <div class="message message-<?= htmlspecialchars($message_type) ?>">
                    <i class="fas <?= ($message_type == 'error' ? 'fa-exclamation-circle' : ($message_type == 'success' ? 'fa-check-circle' : 'fa-info-circle')) ?>"></i>
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

             <?php if ($fetch_stats_error): ?>
                   <p class="message message-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($fetch_stats_error); ?></p>
             <?php endif; ?>

             <div class="dashboard-cards">
                 <div class="card card-users">
                     <div><h3><i class="fas fa-users"></i> Total Users</h3><p>Total registered users across all roles.</p></div>
                     <div class="card-actions">
                         <a href="manage_users.php" class="btn"><i class="fas fa-user-edit"></i> Manage Users</a>
                         <div class="card-stats"><div class="stat"><span class="stat-value"><?= htmlspecialchars($total_users) ?></span><span class="stat-label">Users</span></div></div>
                     </div>
                 </div>
                 <div class="card card-claims">
                     <div><h3><i class="fas fa-folder-open"></i> Claims Overview</h3><p>Summary of claim statuses needing attention.</p></div>
                     <div class="card-actions">
                         <a href="review_claims.php" class="btn"><i class="fas fa-search"></i> Review Claims</a>
                         <div class="card-stats">
                             <div class="stat"><span class="stat-value"><?= htmlspecialchars($pending_review_claims) ?></span><span class="stat-label">Pending/Review</span></div>
                             <div class="stat"><span class="stat-value"><?= htmlspecialchars($approved_claims) ?></span><span class="stat-label">Approved</span></div>
                             <div class="stat"><span class="stat-value"><?= htmlspecialchars($total_claims) ?></span><span class="stat-label">Total</span></div>
                         </div>
                     </div>
                 </div>
                 <div class="card card-reports">
                     <div><h3><i class="fas fa-building"></i> Companies</h3><p>Manage insurance company details.</p></div>
                     <div class="card-actions">
                         <a href="manage_companies.php" class="btn" style="background-color: var(--oxford-blue);"><i class="fas fa-edit"></i> Manage Companies</a>
                     </div>
                 </div>
                  <div class="card card-logs">
                     <div><h3><i class="fas fa-clipboard-list"></i> System Logs</h3><p>Monitor system activity and user actions.</p></div>
                     <div class="card-actions">
                         <a href="view_logs.php" class="btn"><i class="fas fa-search"></i> View Logs</a>
                     </div>
                 </div>
             </div>

             <div class="reports-section">
                 <h2>All Incident Reports Overview</h2>

                 <?php if ($fetch_reports_error): ?>
                     <p class="message message-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($fetch_reports_error); ?></p>
                 <?php elseif (empty($reports)): ?>
                     <p class="no-reports">
                         <i class="fas fa-folder-open"></i>
                         No incident reports found in the system yet.
                     </p>
                 <?php else: ?>
                     <div class="table-container">
                         <table class="data-table">
                             <thead>
                                 <tr>
                                     <th>ID</th>
                                     <th>Type</th>
                                     <th>Member</th>
                                     <th>Company</th>
                                     <th>Submitted By</th>
                                     <th>Submitted</th>
                                     <th>Status</th>
                                     <th>Assigned To</th>
                                     <th>Action</th>
                                 </tr>
                             </thead>
                             <tbody>
                                 <?php foreach ($reports as $report): ?>
                                     <tr>
                                         <td>#<?= htmlspecialchars($report['id']); ?></td>
                                         <td><?= htmlspecialchars($report['incident_type'] ?? 'N/A'); ?></td>
                                         <td><?= htmlspecialchars($report['member_username'] ?? 'N/A'); ?></td>
                                         <td><?= htmlspecialchars($report['insurance_company_name'] ?? 'N/A'); ?></td>
                                         <td><?= htmlspecialchars($report['submitter_username'] ?? 'N/A'); ?> <small style="color: var(--text-muted);">(<?= htmlspecialchars(ucwords(str_replace('_',' ', $report['submitter_role'] ?? ''))); ?>)</small></td>
                                         <td><?= formatDateTime($report['submitted_at'], 'M d, Y'); ?></td>
                                         <td><?= getStatusBadge($report['status']); ?></td>
                                         <td><?= htmlspecialchars($report['current_assessor_name'] ?? '--'); ?></td>
                                         <td class="actions-cell">
                                             <a href="view_report_details.php?id=<?= htmlspecialchars($report['id']); ?>" class="action-btn view-btn" title="View Full Details">
                                                 <i class="fas fa-eye"></i> View
                                             </a>
                                             <?php // No assign form here for admin dashboard overview ?>
                                         </td>
                                     </tr>
                                 <?php endforeach; ?>
                             </tbody>
                         </table>
                     </div>
                 <?php endif; ?>
             </div> </div> </div> <script>
        // Full sidebar toggle JavaScript
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggle = document.getElementById('sidebarToggle');
            const body = document.body;
            const SIDEBAR_COLLAPSED_KEY = 'sidebarCollapsed';

            const toggleSidebar = () => {
                body.classList.toggle('sidebar-collapsed');
                localStorage.setItem(SIDEBAR_COLLAPSED_KEY, body.classList.contains('sidebar-collapsed') ? 'true' : 'false');
            };

            if (localStorage.getItem(SIDEBAR_COLLAPSED_KEY) === 'true') {
                 body.classList.add('sidebar-collapsed');
            } else {
                 body.classList.remove('sidebar-collapsed');
            }

            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', toggleSidebar);
            }
        });
    </script>
</body>
</html>