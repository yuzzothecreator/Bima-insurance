<?php
// police/view_report_details.php - Police view of submitted report

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and SPECIFIC Role Check ---
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) ||
    !isset($_SESSION['user']['id']) || !isset($_SESSION['user']['role']) ||
    $_SESSION['user']['role'] !== 'police') {
    // Redirect if not logged in as police
    $_SESSION['login_error'] = "Access denied. Please log in as a Police Officer.";
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Ensure this path is correct
if (!isset($pdo)) {
     error_log("Police View Report Details Error: \$pdo database connection variable not set after including db.php.");
     die("Database connection failed. Please contact administrator.");
}

// --- Initialize Variables ---
// Use null coalescing for safer defaults
$current_user = $_SESSION['user'];
$police_officer_id = $current_user['id'] ?? 0;
$user_role = $current_user['role'] ?? 'police'; // Should be police
$full_name = htmlspecialchars($current_user['full_name'] ?? $current_user['username'] ?? 'Officer');
$avatar = htmlspecialchars($current_user['avatar'] ?? '../assets/images/avatars/default.png');
// Basic validation/fallback for avatar path
if (!filter_var($avatar, FILTER_VALIDATE_URL) && !file_exists(realpath(__DIR__ . '/..') . '/' . trim($avatar,'./'))) {
    $avatar = '../assets/images/avatars/default.png';
}

$report_id = 0;
$report = null;
$documents = [];
$fetch_error = '';

// --- Get Report ID from URL ---
$report_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$report_id || $report_id <= 0) {
    $_SESSION['message'] = "Invalid Report ID specified."; // Use regular message session var
    $_SESSION['message_type'] = "error";
    header("Location: view_my_reports.php"); // Redirect back to the list
    exit();
}

// --- Fetch Report Details ---
// Note: This query currently fetches reports SUBMITTED BY this police officer.
// Adjust WHERE clause if police should see reports based on location, type, etc. instead.
try {
    // Corrected SQL with JOINs before WHERE
    $sql_report = "SELECT
                       ir.id, ir.member_id, ir.submitted_by_user_id, ir.customer_cover_note,
                       ir.customer_email, ir.incident_type, ir.location, ir.description,
                       ir.care_cost_type, ir.care_cost_explanation, ir.status,
                       ir.assigned_assessor_id, ir.submitted_at, ir.updated_at,
                       ir.insurance_company_id,
                       u_member.username AS member_username,
                       u_member.full_name AS member_full_name,
                       u_assessor.full_name AS assessor_full_name, -- Assigned assessor
                       da.assessment_notes,
                       da.estimated_cost,
                       da.assessed_at,
                       ca.decision,
                       ca.remarks AS approval_remarks,
                       ca.decision_at,
                       u_approver.full_name AS approver_full_name,
                       ic.name AS insurance_company_name
                   FROM
                       incident_reports ir
                   JOIN users u_member ON ir.member_id = u_member.id             -- JOIN 1 (Member)
                   LEFT JOIN users u_assessor ON ir.assigned_assessor_id = u_assessor.id -- JOIN 2 (Assessor)
                   LEFT JOIN damage_assessments da ON ir.id = da.report_id          -- JOIN 3 (Assessment)
                   LEFT JOIN claim_approvals ca ON ir.id = ca.report_id             -- JOIN 4 (Approval)
                   LEFT JOIN users u_approver ON ca.approved_by = u_approver.id       -- JOIN 5 (Approver)
                   LEFT JOIN insurance_companies ic ON ir.insurance_company_id = ic.id -- JOIN 6 (Insurance Co.)
                   WHERE ir.id = :report_id AND ir.submitted_by_user_id = :police_officer_id -- Ensures officer can only see reports they submitted
                   LIMIT 1";

    $stmt_report = $pdo->prepare($sql_report);
    $stmt_report->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_report->bindParam(':police_officer_id', $police_officer_id, PDO::PARAM_INT);
    $stmt_report->execute();
    $report = $stmt_report->fetch(PDO::FETCH_ASSOC);

    if (!$report) {
        $fetch_error = "Report #{$report_id} not found or you do not have permission to view it (e.g., you didn't submit it).";
        error_log("Police Access Denied/Not Found: Officer ID {$police_officer_id} attempting to view report ID {$report_id}");
    } else {
        // Fetch Associated Documents
        $sql_docs = "SELECT sd.id, sd.file_path, sd.file_type, sd.uploaded_at, sd.uploaded_by, u_uploader.username AS uploader_username
                     FROM supporting_documents sd
                     LEFT JOIN users u_uploader ON sd.uploaded_by = u_uploader.id
                     WHERE sd.report_id = :report_id
                     ORDER BY sd.uploaded_at DESC";
        $stmt_docs = $pdo->prepare($sql_docs);
        $stmt_docs->bindParam(':report_id', $report_id, PDO::PARAM_INT);
        $stmt_docs->execute();
        $documents = $stmt_docs->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    // Database error occurred during query execution
    $fetch_error = "Database error retrieving report details. Please try again later."; // Generic message for user
    error_log("Police View Report Details PDO Error (Report ID: $report_id, Officer ID: $police_officer_id): " . $e->getMessage());
} catch (Exception $ex) {
     // Catch any other unexpected errors
     $fetch_error = "An unexpected error occurred. Please try again later.";
     error_log("Police View Report Details General Error (Report ID: $report_id, Officer ID: $police_officer_id): " . $ex->getMessage());
}

// --- Helper Functions --- (Needed for display)
function formatDateTime($dateString, $format = 'M d, Y H:i A') { if (empty($dateString) || $dateString === '0000-00-00 00:00:00' || $dateString === null) { return 'N/A'; } try { if (strpos($dateString, ' ') === false && strlen($dateString) === 10) { $format = 'M d, Y'; } $date = new DateTime($dateString); return $date->format($format); } catch (Exception $e) { error_log("Date formatting error for value: " . $dateString . " - " . $e->getMessage()); return 'Invalid Date'; } }
function getStatusBadge($status) { if (empty($status)) return 'N/A'; $status_lower = strtolower(str_replace('_', ' ', $status)); $status_class = str_replace(' ', '_', $status_lower); $status_display = ucwords($status_lower); return '<span class="status-badge status-' . htmlspecialchars($status_class) . '">' . htmlspecialchars($status_display) . '</span>'; }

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
    <title>Report Details #<?= htmlspecialchars($report_id) ?> | ClaimsPro</title>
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

        /* --- Page Header --- */
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; border-bottom: 1px solid var(--medium-gray); padding-bottom: 15px; gap: 15px; }
        .page-header h2 { margin: 0; font-size: 1.7rem; }
        .back-link { color: var(--oxford-blue); text-decoration: none; font-weight: 500; display: inline-flex; align-items: center; padding: 8px 15px; border-radius: 5px; border: 1px solid var(--medium-gray); background-color: var(--light-gray); transition: background-color 0.2s ease, border-color 0.2s ease; }
        .back-link:hover { background-color: var(--medium-gray); border-color: var(--dark-gray); color: var(--oxford-blue); text-decoration: none; }
        .back-link i { margin-right: 8px; }

        /* --- Details Sections & Grid --- */
        .details-section { margin-bottom: 35px; padding-bottom: 25px; border-bottom: 1px solid var(--border-color); }
        .details-section:last-of-type { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
        .details-section h3 { color: var(--oxford-blue); border-bottom: 2px solid var(--oxford-light-blue); padding-bottom: 10px; margin-bottom: 25px; font-size: 1.4em; display: flex; align-items: center; }
        .details-section h3 i { margin-right: 12px; color: var(--oxford-light-blue); width: 22px; text-align: center; font-size: 1.1em; }
        .detail-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: 20px 35px; }
        .detail-item { margin-bottom: 10px; }
        .detail-item.full-width { grid-column: 1 / -1; }
        .detail-item dt { font-weight: 600; color: var(--text-muted); margin-bottom: 5px; font-size: 0.9em; text-transform: uppercase; letter-spacing: 0.5px; }
        .detail-item dd { margin-left: 0; font-size: 1rem; color: var(--text-color); white-space: pre-wrap; word-wrap: break-word; padding: 5px 0; }
        .detail-item dd.status-badge { display: inline-block; padding: 5px 12px; }

        /* --- Status Badges --- */
        .status-badge { display: inline-block; padding: 6px 14px; border-radius: 15px; font-size: 0.85rem; font-weight: 600; text-transform: capitalize; white-space: nowrap; border: 1px solid transparent; line-height: 1; }
        .status-pending, .status-submitted, .status-under_review { background-color: var(--status-pending-bg); color: var(--status-pending-text); border-color: var(--status-pending-border); }
        .status-assigned { background-color: var(--status-assigned-bg); color: var(--status-assigned-text); border-color: var(--status-assigned-border); }
        .status-assessing { background-color: var(--status-assessing-bg); color: var(--status-assessing-text); border-color: var(--status-assessing-border); }
        .status-assessed, .status-pending_approval { background-color: var(--status-assessed-bg); color: var(--status-assessed-text); border-color: var(--status-assessed-border); }
        .status-approved { background-color: var(--status-approved-bg); color: var(--status-approved-text); border-color: var(--status-approved-border); }
        .status-rejected { background-color: var(--status-rejected-bg); color: var(--status-rejected-text); border-color: var(--status-rejected-border); }
        .status-closed { background-color: var(--status-closed-bg); color: var(--status-closed-text); border-color: var(--status-closed-border); }

        /* --- Document List --- */
        .document-list ul { list-style: none; padding: 0; margin-top: 10px;}
        .document-list li { background-color: var(--oxford-white); border: 1px solid var(--border-color); border-radius: 6px; padding: 15px 20px; margin-bottom: 12px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 15px; transition: box-shadow 0.2s ease; }
        .document-list li:hover { box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08); }
        .document-list .file-info { display: flex; align-items: center; flex-grow: 1; margin-right: 15px; min-width: 250px; }
        .document-list .file-info i { font-size: 1.8em; margin-right: 18px; color: var(--oxford-light-blue); flex-shrink: 0; }
        .document-list .file-details { display: flex; flex-direction: column; }
        .document-list .file-link { color: var(--oxford-blue); text-decoration: none; font-weight: 500; word-break: break-all; font-size: 1.05em; }
        .document-list .file-link:hover { text-decoration: underline; }
        .document-list .file-meta { font-size: 0.85em; color: var(--text-muted); margin-top: 4px; display: block; }
        .document-list .download-btn { margin-left: 15px; padding: 8px 16px; font-size: 0.9em; background-color: var(--info-blue); color: var(--button-text-color); border-radius: 5px; text-decoration: none; white-space: nowrap; flex-shrink: 0; transition: background-color 0.2s ease, box-shadow 0.2s ease; }
        .document-list .download-btn:hover { background-color: #138496; color: var(--button-text-color); text-decoration: none; box-shadow: 0 2px 5px rgba(0,0,0,0.1); }
        .document-list .no-documents { color: var(--text-muted); padding: 15px; text-align: center; font-style: italic; }

        /* --- Flash Messages & Errors --- */
        .message { padding: 15px 20px; border-radius: 6px; margin-bottom: 25px; font-size: 0.95rem; border: 1px solid transparent; display: flex; align-items: flex-start; }
        .message i { margin-right: 10px; font-size: 1.2em; line-height: 1.4; flex-shrink: 0; }
        .message-error { color: var(--error-text); background-color: var(--error-bg); border-color: var(--error-border); }
        .message-success { color: var(--success-text); background-color: var(--success-bg); border-color: var(--success-border); }
        .message-info { color: var(--info-text); background-color: var(--info-bg); border-color: var(--info-border); }
        .message-warning { color: var(--warning-text); background-color: var(--warning-bg); border-color: var(--warning-border); }
        .error-message-page { text-align: center; padding: 40px 20px; font-size: 1.1em; color: var(--error-text);} /* Specific style for page-level error */

        /* --- Sidebar Collapsed State & Responsive --- */
        body.sidebar-collapsed .sidebar { width: var(--sidebar-collapsed-width); }
        body.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); width: calc(100% - var(--sidebar-collapsed-width)); }
        body.sidebar-collapsed .sidebar-header h2 { display: none; } body.sidebar-collapsed .sidebar-header img { margin-right: 0; }
        body.sidebar-collapsed .sidebar-menu li a span { opacity: 0; width: 0; display: inline-block; overflow: hidden; }
        body.sidebar-collapsed .sidebar-menu li a { justify-content: center; } body.sidebar-collapsed .sidebar-menu li a i { margin-right: 0; }
        body.sidebar-collapsed .menu-divider { margin: 15px 10px; } body.sidebar-collapsed .sidebar-footer { display: none; }
        @media (max-width: 992px) { .detail-grid { grid-template-columns: repeat(auto-fit, minmax(min(100%, 250px), 1fr)); gap: 15px 25px; } .header h1 { font-size: 1.6rem; } }
        @media (max-width: 768px) {
             body:not(.sidebar-collapsed) .sidebar { width: var(--sidebar-collapsed-width); } body:not(.sidebar-collapsed) .main-content { margin-left: var(--sidebar-collapsed-width); width: calc(100% - var(--sidebar-collapsed-width)); }
             body:not(.sidebar-collapsed) .sidebar-header h2 { display: none; } body:not(.sidebar-collapsed) .sidebar-header img { margin-right: 0; }
             body:not(.sidebar-collapsed) .sidebar-menu li a span { opacity: 0; width: 0; } body:not(.sidebar-collapsed) .sidebar-menu li a { justify-content: center; }
             body:not(.sidebar-collapsed) .sidebar-menu li a i { margin-right: 0; } body:not(.sidebar-collapsed) .menu-divider { margin: 15px 10px; }
             body:not(.sidebar-collapsed) .sidebar-footer { display: none; }
             .header { padding: 10px 15px; min-height: 60px; } .header h1 { font-size: 1.4rem; margin-left: 10px; }
             .user-info img { width: 40px; height: 40px; margin-right: 10px; } .user-details { display: none; }
             .main-content { padding: 15px; } .content-wrapper { padding: 20px; } .page-header h2 { font-size: 1.5rem; }
             .back-link { padding: 6px 10px; font-size: 0.9em;}
             .details-section h3 { font-size: 1.2em; margin-bottom: 15px; padding-bottom: 8px; }
             .detail-grid { gap: 10px 20px; }
             .document-list .file-info i { font-size: 1.5em; margin-right: 12px; }
             .document-list .download-btn { padding: 6px 10px; font-size: 0.8em; }
        }
        @media (max-width: 576px) { .detail-grid { grid-template-columns: 1fr; gap: 15px 0; } .document-list li { flex-direction: column; align-items: flex-start;} .document-list .download-btn { margin-left: 0; margin-top: 10px; align-self: flex-start;} }

    </style>
</head>
<body class=""> <div class="sidebar">
        <div class="sidebar-header">
            <img src="../assets/images/logo.png" alt="ClaimsPro Logo" onerror="this.style.display='none';">
            <h2>ClaimsPro</h2>
        </div>
        <ul class="sidebar-menu">
            <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
            <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>" title="Dashboard"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="submit_report.php" class="<?= ($currentPage == 'submit_report.php') ? 'active' : '' ?>" title="Submit New Report"><i class="fas fa-file-medical-alt"></i> <span>Submit Report</span></a></li>
            <li><a href="view_my_reports.php" class="<?= ($currentPage == 'view_my_reports.php' || $currentPage == 'view_report_details.php') ? 'active' : '' ?>" title="View My Reports"><i class="fas fa-history"></i> <span>My Reports</span></a></li>
             <li class="menu-divider"></li>
             <li><a href="profile.php" class="<?= ($currentPage == 'profile.php') ? 'active' : '' ?>" title="My Profile"><i class="fas fa-user-edit"></i> <span>My Profile</span></a></li>
             <li><a href="../help.php" class="<?= ($currentPage == 'help.php') ? 'active' : '' ?>" title="Help Center"><i class="fas fa-question-circle"></i> <span>Help Center</span></a></li>
             <li><a href="../logout.php" title="Logout"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
         <div class="sidebar-footer"> &copy; <?= date('Y') ?> ClaimsPro Inc. </div>
    </div>

    <div class="main-content">
        <div class="header">
            <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
            <h1>Report Details</h1>
             <div class="user-info">
                 <img src="<?= $avatar ?>" alt="Police Avatar" onerror="this.src='../assets/images/avatars/default.png';">
                 <div class="user-details">
                     <span class="user-name"><?= $full_name ?></span>
                     <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                 </div>
             </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>Incident Report #<?= htmlspecialchars($report_id) ?></h2>
                <a href="view_my_reports.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to My Reports</a>
            </div>

             <?php if ($message): ?>
                <div class="message message-<?= htmlspecialchars($message_type) ?>">
                    <i class="fas <?= ($message_type == 'error' ? 'fa-exclamation-circle' : ($message_type == 'success' ? 'fa-check-circle' : 'fa-info-circle')) ?>"></i>
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>


            <?php if ($fetch_error): ?>
                <p class="message message-error error-message-page"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($fetch_error) ?></p>
            <?php elseif ($report): ?>
                <section class="details-section">
                    <h3><i class="fas fa-file-alt"></i> Incident Report Summary</h3>
                    <div class="detail-grid">
                        <div class="detail-item"> <dt>Report ID</dt> <dd>#<?= htmlspecialchars($report['id']) ?></dd> </div>
                        <div class="detail-item"> <dt>Current Status</dt> <dd><?= getStatusBadge($report['status']) ?></dd> </div>
                        <div class="detail-item"> <dt>Incident Type</dt> <dd><?= htmlspecialchars($report['incident_type'] ?? 'N/A') ?></dd> </div>
                        <div class="detail-item"> <dt>Submitted On</dt> <dd><?= formatDateTime($report['submitted_at']) ?></dd> </div>
                        <div class="detail-item"> <dt>Last Updated</dt> <dd><?= formatDateTime($report['updated_at']) ?></dd> </div>
                        <div class="detail-item"> <dt>Insurance Company</dt> <dd><?= htmlspecialchars($report['insurance_company_name'] ?? 'N/A') ?></dd> </div>
                        <div class="detail-item full-width"> <dt>Incident Location</dt> <dd><?= nl2br(htmlspecialchars($report['location'] ?? 'N/A')) ?></dd> </div>
                        <div class="detail-item full-width"> <dt>Incident Description</dt> <dd><?= nl2br(htmlspecialchars($report['description'] ?? 'N/A')) ?></dd> </div>
                    </div>
                </section>

                <section class="details-section">
                     <h3><i class="fas fa-users"></i> Parties Involved</h3>
                     <div class="detail-grid">
                          <div class="detail-item"> <dt>Member Name</dt> <dd><?= htmlspecialchars($report['member_full_name'] ?? 'N/A') ?></dd> </div>
                          <div class="detail-item"> <dt>Member Username</dt> <dd><?= htmlspecialchars($report['member_username'] ?? 'N/A') ?></dd> </div>
                          <div class="detail-item"> <dt>Member Cover Note</dt> <dd><?= htmlspecialchars($report['customer_cover_note'] ?? 'N/A') ?></dd> </div>
                          <div class="detail-item"> <dt>Member Email</dt> <dd><?= htmlspecialchars($report['customer_email'] ?? 'N/A') ?></dd> </div>
                           <div class="detail-item"> <dt>Report Submitted By</dt> <dd><?= $full_name ?> (You)</dd> </div>
                           <div class="detail-item"> <dt>Your Role</dt> <dd><?= htmlspecialchars(ucfirst($user_role)) ?></dd> </div>
                     </div>
                 </section>

                 <section class="details-section">
                       <h3><i class="fas fa-tasks"></i> Claim Processing Status</h3>
                       <div class="detail-grid">
                            <div class="detail-item">
                                 <dt>Assigned Assessor</dt>
                                 <dd><?= htmlspecialchars($report['assessor_full_name'] ?? 'Pending Assignment') ?></dd>
                            </div>
                            <div class="detail-item">
                                <dt>Assessment Date</dt>
                                <dd><?= formatDateTime($report['assessed_at']) ?></dd>
                           </div>
                           <div class="detail-item">
                                <dt>Final Decision</dt>
                                <dd><?= !empty($report['decision']) ? getStatusBadge($report['decision']) : 'Pending Decision' ?></dd>
                           </div>
                           <div class="detail-item">
                                <dt>Decision Date</dt>
                                <dd><?= formatDateTime($report['decision_at']) ?></dd>
                           </div>
                            <div class="detail-item full-width">
                                <dt>Assessment Notes Summary</dt>
                                <dd><?= !empty($report['assessment_notes']) ? nl2br(htmlspecialchars(substr($report['assessment_notes'], 0, 150))) . (strlen($report['assessment_notes']) > 150 ? '...' : '') : 'N/A' ?></dd>
                           </div>
                            <div class="detail-item full-width">
                                <dt>Approval Remarks Summary</dt>
                                <dd><?= !empty($report['approval_remarks']) ? nl2br(htmlspecialchars(substr($report['approval_remarks'], 0, 150))) . (strlen($report['approval_remarks']) > 150 ? '...' : '') : 'N/A' ?></dd>
                           </div>
                       </div>
                  </section>

                <section class="details-section document-list">
                    <h3><i class="fas fa-folder-open"></i> Supporting Documents</h3>
                    <?php if (!empty($documents)): ?>
                        <ul>
                            <?php foreach ($documents as $doc):
                                // Determine file icon
                                $file_icon = 'fa-file-alt'; // Default
                                $file_ext = strtolower(pathinfo($doc['file_path'], PATHINFO_EXTENSION));
                                if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'])) { $file_icon = 'fa-file-image'; }
                                elseif ($file_ext === 'pdf') { $file_icon = 'fa-file-pdf'; }
                                elseif (in_array($file_ext, ['doc', 'docx'])) { $file_icon = 'fa-file-word'; }
                                elseif (in_array($file_ext, ['xls', 'xlsx'])) { $file_icon = 'fa-file-excel'; }
                                elseif (in_array($file_ext, ['zip', 'rar', '7z'])) { $file_icon = 'fa-file-archive'; }

                                // Construct correct relative path from *this file's* location
                                $uploads_dir = realpath(__DIR__ . '/../uploads');
                                $file_on_disk = $uploads_dir . '/' . basename($doc['file_path']);
                                $web_accessible_path = '';
                                if ($uploads_dir && file_exists($file_on_disk)) {
                                    $web_accessible_path = '../uploads/' . rawurlencode(basename($doc['file_path']));
                                } else {
                                     error_log("Police View Doc Path Error: {$file_on_disk} not found or inaccessible.");
                                }
                            ?>
                                <li>
                                     <div class="file-info">
                                          <i class="fas <?= $file_icon ?>"></i>
                                          <div class="file-details">
                                               <?php if ($web_accessible_path): ?>
                                                    <a href="<?= htmlspecialchars($web_accessible_path) ?>" target="_blank" class="file-link" title="View File"><?= htmlspecialchars(basename($doc['file_path'])) ?></a>
                                               <?php else: ?>
                                                    <span class="file-link" style="color: var(--error-red); text-decoration: line-through;" title="File not accessible"><?= htmlspecialchars(basename($doc['file_path'])) ?></span>
                                               <?php endif; ?>
                                               <span class="file-meta">
                                                    Uploaded by <?= htmlspecialchars($doc['uploader_username'] ?? 'System') ?> on <?= formatDateTime($doc['uploaded_at']) ?>
                                               </span>
                                          </div>
                                     </div>
                                      <?php if ($web_accessible_path): ?>
                                          <a href="<?= htmlspecialchars($web_accessible_path) ?>" download class="download-btn"><i class="fas fa-download"></i> Download</a>
                                      <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p class="no-documents">No supporting documents were uploaded for this report.</p>
                    <?php endif; ?>
                </section>

            <?php else: // Fallback if report data couldn't be loaded but no specific fetch_error was set ?>
                 <p class="message message-error error-message-page">Report data could not be loaded.</p>
            <?php endif; ?>

        </div> </div> <script>
        // Full sidebar toggle JavaScript
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggle = document.getElementById('sidebarToggle');
            const body = document.body;
            const SIDEBAR_COLLAPSED_KEY = 'sidebarCollapsed';

            const toggleSidebar = () => {
                body.classList.toggle('sidebar-collapsed');
                localStorage.setItem(SIDEBAR_COLLAPSED_KEY, body.classList.contains('sidebar-collapsed') ? 'true' : 'false');
            };

             // Apply initial state based on localStorage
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