<?php
// company_admin/dashboard.php - Includes ACTIVE DEBUG BLOCK for session state

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}




// --- Authentication and Role Check ---
// Ensure user is logged in, is a company_admin, AND has a company ID assigned
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || !isset($_SESSION['user']['role']) || $_SESSION['user']['role'] !== 'company_admin' || empty($_SESSION['user']['company_id'])) {
    // NOTE: This is the most likely place causing a redirect loop if the condition fails
    // and login.php redirects back here. Check the session debug output above carefully.
    $_SESSION['message'] = "Access Denied. Please login as a Company Admin with an assigned company."; // More specific message
    $_SESSION['message_type'] = "error";
    // Unset potentially incomplete user session data if role is wrong but user exists
    if (isset($_SESSION['user']) && $_SESSION['user']['role'] !== 'company_admin'){ unset($_SESSION['user']); }
    header("Location: ../login.php?error=AccessDeniedOrNoCompany"); // Specific error code
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed
// Basic check if $pdo was created in db.php
if (!isset($pdo)) {
     error_log("Company Admin Dashboard Error: \$pdo database connection variable not set after including db.php.");
     // Display a generic error and stop execution
     die("Database connection failed. Please contact administrator.");
}


// --- Get Current User Info (Only run if Auth passed) ---
$current_user = $_SESSION['user'];
$company_admin_id = $current_user['id'];
$user_role = $current_user['role'];
$company_admin_company_id = $current_user['company_id']; // Already checked it's not empty
$full_name = $current_user['full_name'] ?? $current_user['username'] ?? 'Company Admin';
$avatar = $current_user['avatar'] ?? '../assets/images/avatars/default.png';
// Basic validation/fallback for avatar path
if (!filter_var($avatar, FILTER_VALIDATE_URL) && !file_exists(realpath(__DIR__ . '/..') . '/' . trim($avatar,'./'))) {
    $avatar = '../assets/images/avatars/default.png';
}

// --- Variables ---
$company_name = 'Your Company'; // Default
$reports = [];
$assessors = [];
$fetch_error = '';
$dashboard_stats = ['pending' => 0, 'under_review' => 0, 'assessed' => 0, 'total_active' => 0]; // Stats array


// --- Fetch Company Name ---
try {
    $stmt_comp_name = $pdo->prepare("SELECT name FROM insurance_companies WHERE id = :company_id");
    $stmt_comp_name->bindParam(':company_id', $company_admin_company_id, PDO::PARAM_INT);
    $stmt_comp_name->execute();
    $company_name_result = $stmt_comp_name->fetchColumn();
    if ($company_name_result) {
        $company_name = $company_name_result; // Keep raw for potential use, escape on output
    } else {
        // This is a critical error - the company ID in session doesn't match a company
        $fetch_error .= " Critical Error: Your assigned Company ID ({$company_admin_company_id}) is invalid. Please contact support.";
        error_log("Company Admin Dashboard Error: Company ID {$company_admin_company_id} not found for Admin ID {$company_admin_id}.");
    }
} catch (PDOException $e) {
    $fetch_error .= " Database error fetching company name.";
    error_log("Company Admin Dashboard Fetch Company Name PDO Error (Company ID: {$company_admin_company_id}): " . $e->getMessage());
}


// --- Fetch Reports for THIS Company Admin's Company ---
// Only proceed if company name was fetched ok (implies company ID is valid)
if (empty($fetch_error)) {
    try {
        $sql = "SELECT
                    ir.id, ir.incident_type, ir.status, ir.submitted_at, ir.updated_at, ir.assigned_assessor_id,
                    u_member.username AS member_username,
                    u_submitter.username AS submitter_username,
                    u_submitter.role AS submitter_role,
                    u_assigned.full_name AS assigned_assessor_name
                FROM
                    incident_reports ir
                JOIN users u_member ON ir.member_id = u_member.id
                JOIN users u_submitter ON ir.submitted_by_user_id = u_submitter.id
                LEFT JOIN users u_assigned ON ir.assigned_assessor_id = u_assigned.id
                WHERE
                    ir.insurance_company_id = :company_id
                    AND ir.status IN ('pending', 'submitted', 'under_review', 'assessed', 'pending_approval') -- Statuses needing action
                ORDER BY
                    CASE ir.status
                        WHEN 'pending' THEN 1
                        WHEN 'submitted' THEN 2
                        WHEN 'under_review' THEN 3
                        WHEN 'assessed' THEN 4
                        WHEN 'pending_approval' THEN 5
                        ELSE 6
                    END ASC,
                    ir.updated_at DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->bindParam(':company_id', $company_admin_company_id, PDO::PARAM_INT);
        $stmt->execute();
        $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

         // Calculate stats from the fetched reports
         foreach ($reports as $r) {
              if (isset($r['status'])) {
                  $status_key = strtolower($r['status']);
                  if (array_key_exists($status_key, $dashboard_stats)) {
                      $dashboard_stats[$status_key]++;
                  } elseif ($status_key === 'submitted') { $dashboard_stats['pending']++; // Group submitted with pending
                  } elseif ($status_key === 'pending_approval') { $dashboard_stats['assessed']++; // Group pending approval with assessed
                  }
              }
         }
          $dashboard_stats['total_active'] = count($reports);


    } catch (PDOException $e) {
        $fetch_error .= " Error fetching reports for your company.";
        error_log("Company Admin Dashboard Fetch Reports Error (Company ID: $company_admin_company_id): " . $e->getMessage());
    }
}

// --- Fetch Assessors belonging to THIS Company ---
if (empty($fetch_error)) {
    try {
        $sql_assessors = "SELECT id, full_name, username FROM users
                          WHERE role = 'assessor' AND company_id = :company_id
                          ORDER BY full_name ASC";
        $stmt_assessors = $pdo->prepare($sql_assessors);
        $stmt_assessors->bindParam(':company_id', $company_admin_company_id, PDO::PARAM_INT);
        $stmt_assessors->execute();
        $assessors = $stmt_assessors->fetchAll(PDO::FETCH_ASSOC);
        // Warning moved to HTML display logic below

    } catch (PDOException $e) {
         $fetch_error .= " Error fetching assessors for your company.";
         error_log("Company Admin Dashboard Fetch Assessors Error (Company ID: $company_admin_company_id): " . $e->getMessage());
    }
}


// --- CSRF Token ---
// Generate CSRF token if it doesn't exist in the session
if (empty($_SESSION['csrf_token'])) {
     try {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
     } catch (Exception $e) {
        error_log("CSRF Token generation failed: " . $e->getMessage());
        $csrf_token = null;
        $fetch_error .= " Security token generation failed.";
     }
}
$csrf_token = $_SESSION['csrf_token'] ?? null; // Assign or keep as null if generation failed


// --- Retrieve Flash Message ---
$message = $_SESSION['message'] ?? null;
$message_type = $_SESSION['message_type'] ?? 'info';
unset($_SESSION['message'], $_SESSION['message_type']);

// --- Helper Functions --- (Needed for display)
function formatDateTime($dateString, $format = 'M d, Y H:i A') { if (empty($dateString) || $dateString === '0000-00-00 00:00:00' || $dateString === null) { return 'N/A'; } try { if (strpos($dateString, ' ') === false && strlen($dateString) === 10) { $format = 'M d, Y'; } $date = new DateTime($dateString); return $date->format($format); } catch (Exception $e) { error_log("Date formatting error for value: " . $dateString . " - " . $e->getMessage()); return 'Invalid Date'; } }
function getStatusBadge($status) { if (empty($status)) return 'N/A'; $status_lower = strtolower(str_replace('_', ' ', $status)); $status_class = str_replace(' ', '_', $status_lower); $status_display = ucwords($status_lower); return '<span class="status-badge status-' . htmlspecialchars($status_class) . '">' . htmlspecialchars($status_display) . '</span>'; }

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Company Admin Dashboard - <?= htmlspecialchars($company_name) ?> | ClaimsPro</title>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* === Internal CSS - Oxford Interface Theme === */
        :root {
            --oxford-blue: #002147; --oxford-light-blue: #00366c; --oxford-accent: #00a4e4;
            --oxford-white: #ffffff; --oxford-off-white: #f8f9fa; --medium-gray: #dee2e6;
            --light-gray: #f1f3f5; --dark-gray: #6c757d; --text-color: #212529;
            --text-muted: #6c757d; --border-color: #e9ecef; --success-green: #28a745;
            --success-bg: #d4edda; --success-border: #c3e6cb; --info-blue: #17a2b8;
            --info-bg: #d1ecf1; --info-border: #bee5eb; --warning-yellow: #ffc107;
            --warning-bg: #fff3cd; --warning-border: #ffeeba; --warning-text: #856404;
            --error-red: #dc3545; --error-bg: #f8d7da; --error-border: #f5c6cb;
            --error-text: #721c24; --button-text-color: #ffffff; --input-bg: #ffffff;
            --focus-ring-color: rgba(0, 164, 228, 0.25); --font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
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

        /* --- Sidebar --- */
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

        /* --- Main Content Area --- */
        .main-content { margin-left: var(--sidebar-width); width: calc(100% - var(--sidebar-width)); padding: 30px; transition: margin-left 0.3s ease-in-out, width 0.3s ease-in-out; flex-grow: 1; }
        .header { display: flex; align-items: center; justify-content: space-between; padding: 15px 25px; background-color: var(--oxford-white); box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); margin-bottom: 30px; border-radius: 8px; flex-wrap: wrap; min-height: var(--header-height); }
        .header h1 { margin: 0; font-size: 1.8rem; color: var(--oxford-blue); flex-grow: 1; margin-left: 15px; }
        .sidebar-toggle-btn { background: none; border: none; color: var(--oxford-blue); font-size: 1.5rem; cursor: pointer; padding: 5px; line-height: 1; }
        .user-info { display: flex; align-items: center; margin-left: auto; }
        .user-info img { width: 45px; height: 45px; border-radius: 50%; margin-right: 15px; border: 2px solid var(--medium-gray); object-fit: cover; }
        .user-details { display: flex; flex-direction: column; align-items: flex-end; }
        .user-name { font-weight: 600; color: var(--text-color); }
        .user-role { font-size: 0.85em; color: var(--text-muted); text-transform: capitalize; }
        .user-role.company-name-header { font-size: 0.9em; color: var(--oxford-blue); font-weight: 500; margin-top: 2px; }

        .content-wrapper { background-color: var(--oxford-white); padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); }

        /* --- Page Header --- */
        .page-header { margin-bottom: 30px; border-bottom: 1px solid var(--medium-gray); padding-bottom: 15px; }
        .page-header h2 { margin: 0; font-size: 1.7rem; }
        .page-header .company-name-header { font-size: 1rem; color: var(--dark-gray); margin-top: -0.2em; display: block; font-weight: 500;}

         /* --- Dashboard Stats --- */
         .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 20px; margin-bottom: 30px; }
         .stat-card { background-color: var(--light-gray); padding: 20px; border-radius: 8px; text-align: center; border: 1px solid var(--border-color); transition: transform 0.2s ease, box-shadow 0.2s ease; }
         .stat-card:hover { transform: translateY(-3px); box-shadow: 0 4px 10px rgba(0,0,0,0.07); }
         .stat-card i { font-size: 2em; color: var(--oxford-light-blue); margin-bottom: 10px; display: block; }
         .stat-card .stat-number { font-size: 2.2em; font-weight: 600; color: var(--oxford-blue); display: block; margin-bottom: 5px; }
         .stat-card .stat-label { font-size: 0.95em; color: var(--text-muted); font-weight: 500; }

        /* --- Table Styles --- */
        .table-container { overflow-x: auto; width: 100%; margin-top: 20px; border: 1px solid var(--border-color); border-radius: 8px; }
        .data-table { width: 100%; border-collapse: collapse; background-color: var(--oxford-white); }
        .data-table th, .data-table td { border-bottom: 1px solid var(--border-color); padding: 14px 18px; text-align: left; vertical-align: middle; font-size: 0.95rem; }
        .data-table th { background-color: var(--oxford-off-white); color: var(--oxford-blue); font-weight: 600; text-transform: uppercase; font-size: 0.85rem; white-space: nowrap; border-bottom-width: 2px; }
        .data-table tbody tr:last-child td { border-bottom: none; }
        .data-table tbody tr:nth-child(even) { background-color: var(--oxford-off-white); }
        .data-table tbody tr:hover { background-color: var(--light-gray); }
        .data-table td.actions-cell { white-space: normal; text-align: left; vertical-align: top; min-width: 250px; padding-top: 10px; padding-bottom: 10px;}

        /* --- Action Buttons & Badges --- */
        .action-btn { display: inline-flex; align-items: center; padding: 7px 14px; border-radius: 5px; text-decoration: none; font-size: 0.9rem; border: none; cursor: pointer; transition: all 0.2s ease; font-weight: 500; color: var(--button-text-color); }
        .action-btn i { margin-right: 6px; }
        .view-btn { background-color: var(--info-blue); margin-bottom: 8px; display: block; width: fit-content;}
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

        /* --- Inline Assign Form in Table --- */
        .actions-cell .assign-form { display: flex; gap: 8px; align-items: center; width: 100%; margin-top: 5px; flex-wrap: wrap;}
        .actions-cell .assign-form select { padding: 5px 8px; border: 1px solid var(--border-color); border-radius: 4px; font-size: 0.85rem; flex-grow: 1; max-width: 160px; min-width: 120px; background-color: var(--input-bg); }
        .actions-cell .assign-form button { padding: 6px 12px; font-size: 0.8rem; background-color: var(--oxford-light-blue); color: var(--button-text-color); border: none; border-radius: 4px; cursor: pointer; white-space: nowrap; transition: background-color 0.3s ease; display: inline-flex; align-items: center; }
        .actions-cell .assign-form button:hover { background-color: var(--oxford-accent); }
        .actions-cell .assign-form button i { margin-right: 4px; font-size: 0.9em; }
        .actions-cell .no-assessor-warning { font-size: 0.8em; color: var(--warning-text); display: block; margin-top: 5px; font-style: italic;}
        .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border-width: 0; }

        /* --- Flash Messages & Errors --- */
        .message { padding: 15px 20px; border-radius: 6px; margin-bottom: 25px; font-size: 0.95rem; border: 1px solid transparent; display: flex; align-items: flex-start; }
        .message i { margin-right: 10px; font-size: 1.2em; line-height: 1.4; flex-shrink: 0; }
        .message-error { color: var(--error-text); background-color: var(--error-bg); border-color: var(--error-border); }
        .message-success { color: #155724; background-color: var(--success-bg); border-color: var(--success-border); }
        .message-info { color: #0c5460; background-color: var(--info-bg); border-color: var(--info-border); }
        .message-warning { color: var(--warning-text); background-color: var(--warning-bg); border-color: var(--warning-border); }

        /* --- No Reports Message --- */
        .no-reports { text-align: center; padding: 40px 20px; color: var(--dark-gray); font-style: italic; background-color: var(--light-gray); border: 1px dashed var(--medium-gray); border-radius: 8px; margin-top: 20px; }
        .no-reports i { display: block; font-size: 2.5em; margin-bottom: 15px; color: var(--medium-gray);}

        /* --- Sidebar Collapsed State & Responsive --- */
        body.sidebar-collapsed .sidebar { width: var(--sidebar-collapsed-width); }
        body.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); width: calc(100% - var(--sidebar-collapsed-width)); }
        body.sidebar-collapsed .sidebar-header h2 { display: none; } body.sidebar-collapsed .sidebar-header img { margin-right: 0; }
        body.sidebar-collapsed .sidebar-menu li a span { opacity: 0; width: 0; display: inline-block; overflow: hidden; }
        body.sidebar-collapsed .sidebar-menu li a { justify-content: center; } body.sidebar-collapsed .sidebar-menu li a i { margin-right: 0; }
        body.sidebar-collapsed .menu-divider { margin: 15px 10px; } body.sidebar-collapsed .sidebar-footer { display: none; }
        @media (max-width: 992px) { .stats-grid { grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); } .header h1 { font-size: 1.6rem; } }
        @media (max-width: 768px) {
            body:not(.sidebar-collapsed) .sidebar { width: var(--sidebar-collapsed-width); } body:not(.sidebar-collapsed) .main-content { margin-left: var(--sidebar-collapsed-width); width: calc(100% - var(--sidebar-collapsed-width)); }
            body:not(.sidebar-collapsed) .sidebar-header h2 { display: none; } body:not(.sidebar-collapsed) .sidebar-header img { margin-right: 0; }
            body:not(.sidebar-collapsed) .sidebar-menu li a span { opacity: 0; width: 0; } body:not(.sidebar-collapsed) .sidebar-menu li a { justify-content: center; }
            body:not(.sidebar-collapsed) .sidebar-menu li a i { margin-right: 0; } body:not(.sidebar-collapsed) .menu-divider { margin: 15px 10px; }
            body:not(.sidebar-collapsed) .sidebar-footer { display: none; }
            .header { padding: 10px 15px; min-height: 60px; } .header h1 { font-size: 1.4rem; margin-left: 10px; }
            .user-info img { width: 40px; height: 40px; margin-right: 10px; } .user-details { display: none; }
            .main-content { padding: 15px; } .content-wrapper { padding: 20px; } .page-header h2 { font-size: 1.5rem; }
            .stats-grid { grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 15px;}
            .stat-card { padding: 15px;} .stat-card .stat-number { font-size: 1.8em;} .stat-card .stat-label { font-size: 0.9em;}
            .data-table th, .data-table td { padding: 10px 12px; font-size: 0.9rem; }
            .data-table td.actions-cell { min-width: 220px; }
            .actions-cell .assign-form select { max-width: 140px;}
            .actions-cell .assign-form button { padding: 5px 10px; font-size: 0.8rem;}
        }
        @media (max-width: 576px) { .stats-grid { grid-template-columns: 1fr 1fr; /* Two columns */ } }
    </style>
</head>
<body class=""> <div class="sidebar">
          <div class="sidebar-header">
              <img src="../assets/images/logo.png" alt="ClaimsPro Logo">
              <h2>ClaimsPro</h2>
          </div>
          <ul class="sidebar-menu">
              <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
              <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>" title="Dashboard & Claims"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
              <li><a href="manage_assessors.php" class="<?= ($currentPage == 'manage_assessors.php') ? 'active' : '' ?>" title="Manage Assessors"><i class="fas fa-user-shield"></i> <span>Manage Assessors</span></a></li>
              <li><a href="company_reports.php" class="<?= ($currentPage == 'company_reports.php') ? 'active' : '' ?>" title="Company Reports"><i class="fas fa-chart-line"></i> <span>Reports</span></a></li>
              <li class="menu-divider"></li>
              <li><a href="profile.php" class="<?= ($currentPage == 'profile.php') ? 'active' : '' ?>" title="My Profile"><i class="fas fa-user-edit"></i> <span>My Profile</span></a></li>
              <li><a href="../help.php" class="<?= ($currentPage == 'help.php') ? 'active' : '' ?>" title="Help Center"><i class="fas fa-question-circle"></i> <span>Help Center</span></a></li>
              <li><a href="../logout.php" title="Logout"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
          </ul>
          <div class="sidebar-footer">
              &copy; <?= date('Y') ?> <?= htmlspecialchars($company_name) ?>
          </div>
    </div>

    <div class="main-content">
        <div class="header">
             <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
             <h1>Company Admin Dashboard</h1>
             <div class="user-info">
                 <img src="<?= htmlspecialchars($avatar) ?>" alt="Admin Avatar" onerror="this.src='../assets/images/avatars/default.png';">
                 <div class="user-details">
                     <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                     <span class="user-role"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $user_role))) ?></span>
                     <span class="user-role company-name-header"><?= htmlspecialchars($company_name) ?></span>
                 </div>
             </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>Dashboard Overview</h2>
                <span class="company-name-header"><?= htmlspecialchars($company_name) ?></span>
            </div>

            <?php if ($message): ?>
                <div class="message message-<?= htmlspecialchars($message_type) ?>">
                    <i class="fas <?= ($message_type == 'error' ? 'fa-exclamation-circle' : ($message_type == 'success' ? 'fa-check-circle' : 'fa-info-circle')) ?>"></i>
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

             <?php if ($fetch_error): ?>
                 <p class="message message-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($fetch_error); ?></p>
                 <?php // If fetch error occurred, usually stop here, don't show stats/table ?>
            <?php else: // Only show stats and table if no critical fetch errors ?>

                 <div class="stats-grid">
                      <div class="stat-card">
                           <i class="fas fa-file-import"></i>
                           <span class="stat-number"><?= $dashboard_stats['pending'] ?></span>
                           <span class="stat-label">Pending / Submitted</span>
                      </div>
                       <div class="stat-card">
                            <i class="fas fa-user-clock"></i>
                            <span class="stat-number"><?= $dashboard_stats['under_review'] ?></span>
                            <span class="stat-label">Under Review / Assigned</span>
                       </div>
                       <div class="stat-card">
                             <i class="fas fa-clipboard-check"></i>
                             <span class="stat-number"><?= $dashboard_stats['assessed'] ?></span>
                             <span class="stat-label">Assessed / Pending Decision</span>
                       </div>
                      <div class="stat-card">
                           <i class="fas fa-tasks"></i>
                           <span class="stat-number"><?= $dashboard_stats['total_active'] ?></span>
                           <span class="stat-label">Total Active Reports</span>
                      </div>
                 </div>

                 <h3>Reports Requiring Action</h3>
                 <?php if (empty($reports)): ?>
                      <p class="no-reports">
                           <i class="fas fa-folder-open"></i>
                           No reports currently require action (Pending, Submitted, Under Review, Assessed, Pending Approval) for <?= htmlspecialchars($company_name) ?>.
                      </p>
                 <?php else: ?>
                      <div class="table-container">
                           <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Type</th>
                                        <th>Member</th>
                                        <th>Submitter</th>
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
                                            <td><?= htmlspecialchars($report['submitter_username'] ?? 'N/A'); ?> <small style="color: var(--text-muted);">(<?= htmlspecialchars(ucwords(str_replace('_',' ', $report['submitter_role'] ?? ''))); ?>)</small></td>
                                            <td><?= formatDateTime($report['submitted_at'], 'M d, Y'); ?></td>
                                            <td><?= getStatusBadge($report['status']); ?></td>
                                            <td><?= htmlspecialchars($report['assigned_assessor_name'] ?? '--'); ?></td>
                                            <td class="actions-cell">
                                                 <a href="view_report_details.php?id=<?= htmlspecialchars($report['id']); ?>" class="action-btn view-btn" title="View Full Report Details"><i class="fas fa-eye"></i> View/Process</a>

                                                 <?php // Show assign form only if status allows it
                                                     $allow_assign = isset($report['status']) && in_array($report['status'], ['pending', 'submitted', 'under_review']);
                                                 ?>
                                                 <?php if ($allow_assign): ?>
                                                     <?php if (!empty($assessors)): ?>
                                                          <form action="assign_assessor_action.php" method="POST" class="assign-form">
                                                               <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? ''); ?>">
                                                               <input type="hidden" name="report_id" value="<?= htmlspecialchars($report['id']); ?>">
                                                               <label for="assessor_id_<?= $report['id'] ?>" class="sr-only">Assign Assessor</label>
                                                               <select name="assessor_id" id="assessor_id_<?= $report['id'] ?>" required title="Assign or update assessor for report #<?= $report['id'] ?>">
                                                                    <option value="">-- Assign/Update --</option>
                                                                    <?php foreach ($assessors as $assessor): ?>
                                                                        <option value="<?= htmlspecialchars($assessor['id']); ?>" <?= (isset($report['assigned_assessor_id']) && $report['assigned_assessor_id'] == $assessor['id']) ? 'selected' : '' ?>>
                                                                            <?= htmlspecialchars($assessor['full_name'] ?? $assessor['username']); ?>
                                                                        </option>
                                                                    <?php endforeach; ?>
                                                                    <?php if (isset($report['assigned_assessor_id']) && $report['assigned_assessor_id']): ?>
                                                                         <option value="">-- Unassign --</option>
                                                                    <?php endif; ?>
                                                               </select>
                                                               <button type="submit" title="<?= $report['assigned_assessor_id'] ? 'Update Assignment' : 'Assign Assessor' ?>">
                                                                    <i class="fas fa-user-check"></i> <?= $report['assigned_assessor_id'] ? 'Update' : 'Assign' ?>
                                                               </button>
                                                          </form>
                                                     <?php elseif (empty($report['assigned_assessor_id'])) : // Only show warning if UNASSIGNED and NO assessors exist ?>
                                                          <span class="no-assessor-warning"><i class="fas fa-exclamation-triangle"></i> No assessors in company.</span>
                                                     <?php endif; ?>
                                                 <?php endif; // End check for assign/update form ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                           </table>
                      </div>
                 <?php endif; ?>

            <?php endif; // End check for fetch_error ?>

        </div> </div> <script>
        // Full sidebar toggle JavaScript
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.querySelector('.sidebar');
            const mainContent = document.querySelector('.main-content');
            const sidebarToggle = document.getElementById('sidebarToggle');
            const body = document.body;
            const SIDEBAR_COLLAPSED_KEY = 'sidebarCollapsed';

            function toggleSidebar() {
                body.classList.toggle('sidebar-collapsed');
                localStorage.setItem(SIDEBAR_COLLAPSED_KEY, body.classList.contains('sidebar-collapsed') ? 'true' : 'false');
            }

            if (localStorage.getItem(SIDEBAR_COLLAPSED_KEY) === 'true') {
                body.classList.add('sidebar-collapsed');
            }

            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', toggleSidebar);
            }
        });
    </script>
</body>
</html>