<?php
// admin/view_report_details.php - Displays full report details for Super Admin

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'admin') {
     // Redirect to login page with an error message if not logged in or not an admin
    $_SESSION['login_error'] = "Access denied. Please log in as an administrator."; // Set a more specific message for login
    header("Location: ../login.php"); // Redirect to the main login page
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Ensure this path is correct and $pdo is created
if (!isset($pdo)) { // Double-check PDO connection
    error_log("FATAL ERROR in admin/view_report_details.php: Database connection object (\$pdo) not established from db.php!");
    die("A critical database connection error occurred. Please contact support."); // User-friendly message
}


// --- Get Current User Info ---
// Provides default values if session data is somehow incomplete
$current_user = $_SESSION['user'];
$admin_id = $current_user['id'] ?? 0; // Use null coalescing for safety
$user_role = $current_user['role'] ?? 'unknown';
$full_name = htmlspecialchars($current_user['full_name'] ?? $current_user['username'] ?? 'Admin');
$avatar = htmlspecialchars($current_user['avatar'] ?? '../assets/images/avatars/default.png');
// Ensure avatar path is valid, fallback if needed
if (!filter_var($avatar, FILTER_VALIDATE_URL) && !file_exists($avatar)) {
     $avatar = '../assets/images/avatars/default.png'; // Fallback to default if path is invalid
}


// --- Get Report ID from URL ---
$report_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$redirect_page = 'review_claims.php'; // Default redirect page

// Validate Report ID
if (!$report_id || $report_id <= 0) {
    $_SESSION['message'] = "Invalid Report ID specified.";
    $_SESSION['message_type'] = "error";
    header("Location: $redirect_page");
    exit();
}

// --- Fetch Report Details & Related Data ---
$report = null;
$documents = [];
$fetch_error = '';

try {
    // Fetch Report Details with all relevant joins
    // Using specific columns for clarity and potentially better performance than ir.*
    $sql_report = "SELECT
                       ir.id, ir.member_id, ir.submitted_by_user_id, ir.customer_cover_note,
                       ir.customer_email, ir.incident_type, ir.location, ir.description,
                       ir.care_cost_type, ir.care_cost_explanation, ir.status,
                       ir.assigned_assessor_id, ir.submitted_at, ir.updated_at,
                       ir.insurance_company_id,
                       u_member.username AS member_username,
                       u_member.full_name AS member_full_name,
                       u_submitter.username AS submitter_username,
                       u_submitter.full_name AS submitter_full_name,
                       u_submitter.role AS submitter_role,
                       ic.name AS insurance_company_name,
                       u_assigned.full_name AS assigned_assessor_name,
                       da.assessment_notes, da.estimated_cost, da.assessed_at,
                       da.assessor_id AS actual_assessor_id,
                       u_actual_assessor.full_name AS actual_assessor_name,
                       ca.decision, ca.remarks AS approval_remarks, ca.decision_at,
                       ca.approved_by AS approver_id, -- Added approver ID
                       u_approver.full_name AS approver_name
                   FROM
                       incident_reports ir
                   JOIN users u_member ON ir.member_id = u_member.id -- Member who experienced the incident
                   JOIN users u_submitter ON ir.submitted_by_user_id = u_submitter.id -- User who submitted (could be police, member, etc.)
                   LEFT JOIN insurance_companies ic ON ir.insurance_company_id = ic.id
                   LEFT JOIN users u_assigned ON ir.assigned_assessor_id = u_assigned.id -- Initially assigned assessor
                   LEFT JOIN damage_assessments da ON ir.id = da.report_id
                   LEFT JOIN users u_actual_assessor ON da.assessor_id = u_actual_assessor.id -- Assessor who actually did it
                   LEFT JOIN claim_approvals ca ON ir.id = ca.report_id
                   LEFT JOIN users u_approver ON ca.approved_by = u_approver.id -- User who approved/rejected
                   WHERE ir.id = :report_id
                   LIMIT 1"; // Ensure only one report is fetched

    $stmt_report = $pdo->prepare($sql_report);
    $stmt_report->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_report->execute();
    $report = $stmt_report->fetch(PDO::FETCH_ASSOC);

    if (!$report) {
        $fetch_error = "Report #{$report_id} not found.";
        // Optionally log this specific event
         error_log("Admin View Report: Report ID {$report_id} not found for Admin ID {$admin_id}.");
    } else {
        // Fetch Associated Documents only if report exists
        $sql_docs = "SELECT sd.id, sd.file_path, sd.file_type, sd.uploaded_at, sd.uploaded_by, u.username as uploader_username
                     FROM supporting_documents sd
                     LEFT JOIN users u ON sd.uploaded_by = u.id
                     WHERE sd.report_id = :report_id
                     ORDER BY sd.uploaded_at DESC";
        $stmt_docs = $pdo->prepare($sql_docs);
        $stmt_docs->bindParam(':report_id', $report_id, PDO::PARAM_INT);
        $stmt_docs->execute();
        $documents = $stmt_docs->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    $fetch_error = "Database error retrieving report details. Please check logs or contact support."; // More user-friendly
    error_log("Admin View Report Details PDO Error (Report ID: $report_id, Admin ID: $admin_id): " . $e->getMessage());
} catch (Exception $ex) {
     // Catch any other unexpected errors
     $fetch_error = "An unexpected error occurred. Please contact support.";
     error_log("Admin View Report Details General Error (Report ID: $report_id, Admin ID: $admin_id): " . $ex->getMessage());
}


// --- Retrieve Flash Message ---
$message = $_SESSION['message'] ?? null;
$message_type = $_SESSION['message_type'] ?? 'info';
unset($_SESSION['message'], $_SESSION['message_type']);

/**
 * Helper function to format dates or return 'N/A'
 */
function formatDateTime($dateString) {
    if (empty($dateString) || $dateString === '0000-00-00 00:00:00') {
        return 'N/A';
    }
    try {
        $date = new DateTime($dateString);
        return $date->format('M d, Y H:i A'); // e.g., May 02, 2025 20:30 PM
    } catch (Exception $e) {
        return 'Invalid Date'; // Handle potential date parsing errors
    }
}

/**
 * Helper function to format currency
 */
function formatCurrency($amount) {
     if (!is_numeric($amount)) {
          return 'N/A';
     }
     // Basic formatting, adjust currency symbol and decimals as needed
     return 'TZS ' . number_format($amount, 2); // Example: TZS 150,000.00
}

/**
 * Helper function to generate status badges
 */
function getStatusBadge($status) {
     if (empty($status)) return '';
     $status_lower = strtolower(str_replace('_', ' ', $status));
     $status_class = str_replace(' ', '_', $status_lower); // e.g., pending_assessment
     $status_display = ucwords($status_lower);
     return '<span class="status-badge status-' . htmlspecialchars($status_class) . '">' . htmlspecialchars($status_display) . '</span>';
}


?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Details #<?= htmlspecialchars($report_id) ?> - Admin | ClaimsPro</title>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* === Internal CSS - Oxford Interface Theme === */
        :root {
            --oxford-blue: #002147;
            --oxford-light-blue: #00366c;
            --oxford-accent: #00a4e4; /* Lighter accent blue */
            --oxford-white: #ffffff;
            --oxford-off-white: #f8f9fa;
            --medium-gray: #dee2e6;
            --light-gray: #f1f3f5;
            --dark-gray: #6c757d;
            --text-color: #212529;
            --text-muted: #6c757d;
            --border-color: #e9ecef;
            --success-green: #28a745;
            --success-bg: #d4edda;
            --success-border: #c3e6cb;
            --info-blue: #17a2b8;
            --info-bg: #d1ecf1;
            --info-border: #bee5eb;
            --warning-yellow: #ffc107;
            --warning-bg: #fff3cd;
            --warning-border: #ffeeba;
            --error-red: #dc3545;
            --error-bg: #f8d7da;
            --error-border: #f5c6cb;
            --error-text: #721c24;
            --button-text-color: #ffffff;
            --font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            --sidebar-width: 280px;
            --sidebar-collapsed-width: 80px;
            --header-height: 70px; /* Adjust as needed */
             /* Status Colors */
             --status-pending-bg: #fff3cd; --status-pending-text: #856404; --status-pending-border: #ffeeba;
             --status-submitted-bg: #fff3cd; --status-submitted-text: #856404; --status-submitted-border: #ffeeba; /* Same as pending */
             --status-assigned-bg: #d1ecf1; --status-assigned-text: #0c5460; --status-assigned-border: #bee5eb; /* Info blue */
             --status-assessing-bg: #cfe2ff; --status-assessing-text: #0a58ca; --status-assessing-border: #b6d4fe; /* Primary blue */
             --status-assessed-bg: #e2e3e5; --status-assessed-text: #41464b; --status-assessed-border: #d3d6d8; /* Secondary Gray */
             --status-pending_approval-bg: var(--status-assessed-bg); --status-pending_approval-text: var(--status-assessed-text); --status-pending_approval-border: var(--status-assessed-border); /* Same as assessed */
             --status-approved-bg: #d4edda; --status-approved-text: #155724; --status-approved-border: #c3e6cb; /* Success green */
             --status-rejected-bg: #f8d7da; --status-rejected-text: #721c24; --status-rejected-border: #f5c6cb; /* Error red */
             --status-closed-bg: #f8f9fa; --status-closed-text: #6c757d; --status-closed-border: #dee2e6; /* Light gray */
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body {
            font-family: var(--font-family);
            display: flex;
            min-height: 100vh;
            background-color: var(--oxford-off-white);
            color: var(--text-color);
            line-height: 1.6;
            font-size: 16px;
            transition: margin-left 0.3s ease; /* Transition for main content shift */
        }
        a { color: var(--oxford-blue); text-decoration: none; transition: color 0.2s ease; }
        a:hover { text-decoration: underline; color: var(--oxford-accent); }
        h1, h2, h3, h4 { color: var(--oxford-blue); margin-bottom: 0.75em; font-weight: 600; line-height: 1.3; }

        /* --- Sidebar --- */
        .sidebar {
            width: var(--sidebar-width);
            background-color: var(--oxford-blue);
            color: var(--oxford-white);
            padding: 0;
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            transition: width 0.3s ease-in-out;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            z-index: 1000;
            display: flex;
            flex-direction: column;
            overflow-y: auto; /* Allow scrolling if content overflows */
            overflow-x: hidden;
        }
        .sidebar-header {
            padding: 20px 25px;
            display: flex;
            align-items: center;
            border-bottom: 1px solid var(--oxford-light-blue);
            flex-shrink: 0; /* Prevent header from shrinking */
        }
        .sidebar-header img { height: 40px; margin-right: 15px; }
        .sidebar-header h2 { color: var(--oxford-white); font-size: 1.4rem; margin: 0; font-weight: 600; }
        .sidebar-menu { list-style: none; padding: 20px 0; flex-grow: 1; /* Allow menu to fill space */}
        .sidebar-menu li { margin: 0; }
        .sidebar-menu li a {
            color: var(--oxford-white);
            padding: 14px 25px;
            display: flex;
            align-items: center;
            text-decoration: none;
            transition: background-color 0.2s ease, color 0.2s ease;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .sidebar-menu li a:hover { background-color: var(--oxford-light-blue); }
        .sidebar-menu li a.active { background-color: var(--oxford-accent); font-weight: 500; }
        .sidebar-menu li a i { font-size: 1.1em; margin-right: 15px; width: 20px; text-align: center; transition: margin-right 0.3s ease; }
        .sidebar-menu li a span { transition: opacity 0.2s ease; opacity: 1;}
        .menu-divider { height: 1px; background-color: var(--oxford-light-blue); margin: 15px 25px; }
        .sidebar-footer {
            padding: 15px 25px;
            font-size: 0.8em;
            text-align: center;
            border-top: 1px solid var(--oxford-light-blue);
            color: rgba(255, 255, 255, 0.7);
            flex-shrink: 0; /* Prevent footer from shrinking */
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        /* --- Main Content Area --- */
        .main-content {
            margin-left: var(--sidebar-width);
            width: calc(100% - var(--sidebar-width));
            padding: 30px;
            transition: margin-left 0.3s ease-in-out, width 0.3s ease-in-out;
            flex-grow: 1; /* Ensure it takes remaining space */
        }
        .header {
            display: flex;
            align-items: center;
            justify-content: space-between; /* Pushes user info to the right */
            padding: 15px 25px;
            background-color: var(--oxford-white);
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
            margin-bottom: 30px;
            border-radius: 8px;
            flex-wrap: wrap; /* Allow wrapping on small screens */
            min-height: var(--header-height); /* Set a minimum height */
        }
         .header h1 {
             margin: 0;
             font-size: 1.8rem;
             color: var(--oxford-blue);
             flex-grow: 1; /* Allow title to take space */
             margin-left: 15px; /* Space after toggle button */
         }
         .sidebar-toggle-btn {
             background: none;
             border: none;
             color: var(--oxford-blue);
             font-size: 1.5rem;
             cursor: pointer;
             padding: 5px;
             line-height: 1;
         }
         .user-info {
             display: flex;
             align-items: center;
             margin-left: auto; /* Push to the far right */
         }
         .user-info img {
             width: 45px;
             height: 45px;
             border-radius: 50%;
             margin-right: 15px;
             border: 2px solid var(--medium-gray);
             object-fit: cover; /* Ensure image covers space */
         }
         .user-details {
             display: flex;
             flex-direction: column;
             align-items: flex-end; /* Align text to right */
         }
         .user-name { font-weight: 600; color: var(--text-color); }
         .user-role { font-size: 0.85em; color: var(--text-muted); text-transform: capitalize; }

        .content-wrapper {
            background-color: var(--oxford-white);
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
        }

        /* --- Page Header --- */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            flex-wrap: wrap;
            border-bottom: 1px solid var(--medium-gray);
            padding-bottom: 15px;
            gap: 15px; /* Space between items if they wrap */
        }
        .page-header h2 { margin: 0; font-size: 1.7rem; }
        .back-link {
            color: var(--oxford-blue);
            text-decoration: none;
            font-weight: 500;
            display: inline-flex;
            align-items: center;
            padding: 8px 15px;
            border-radius: 5px;
            border: 1px solid var(--medium-gray);
            background-color: var(--light-gray);
            transition: background-color 0.2s ease, border-color 0.2s ease;
        }
        .back-link:hover {
            background-color: var(--medium-gray);
            border-color: var(--dark-gray);
            color: var(--oxford-blue);
            text-decoration: none;
        }
        .back-link i { margin-right: 8px; }

        /* --- Details Sections & Grid --- */
        .details-section {
            margin-bottom: 35px;
            padding-bottom: 25px;
            border-bottom: 1px solid var(--border-color);
        }
        .details-section:last-of-type {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }
        .details-section h3 {
            color: var(--oxford-blue);
            border-bottom: 2px solid var(--oxford-light-blue);
            padding-bottom: 10px;
            margin-bottom: 25px;
            font-size: 1.4em;
            display: flex;
            align-items: center;
        }
        .details-section h3 i {
            margin-right: 12px;
            color: var(--oxford-light-blue);
            width: 22px; /* Ensure consistent icon alignment */
            text-align: center;
            font-size: 1.1em; /* Slightly larger icon */
        }
        .detail-grid {
            display: grid;
            /* Responsive grid: 1 column on small, 2 on medium, potentially 3 on large */
            grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr));
            gap: 20px 35px; /* Row gap, Column gap */
        }
        .detail-item { margin-bottom: 10px; } /* Less margin, handled by grid gap */
         .detail-item.full-width { grid-column: 1 / -1; } /* Span full width */

        .detail-item dt { /* Definition Term (Label) */
            font-weight: 600;
            color: var(--text-muted);
            margin-bottom: 5px;
            font-size: 0.9em;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .detail-item dd { /* Definition Description (Value) */
            margin-left: 0;
            font-size: 1rem;
            color: var(--text-color);
            white-space: pre-wrap; /* Preserve line breaks in description/location */
            word-wrap: break-word; /* Break long words */
            padding: 5px 0; /* Add some padding for readability */
        }
        .detail-item dd.status-badge { display: inline-block; padding: 5px 12px; } /* Ensure padding applies */


        /* --- Status Badges --- */
        .status-badge {
            display: inline-block;
            padding: 6px 14px; /* Slightly larger padding */
            border-radius: 15px;
            font-size: 0.85rem; /* Slightly larger font */
            font-weight: 600;
            text-transform: capitalize;
            white-space: nowrap;
            border: 1px solid transparent;
            line-height: 1; /* Ensure consistent height */
        }
        .status-pending, .status-submitted { background-color: var(--status-pending-bg); color: var(--status-pending-text); border-color: var(--status-pending-border); }
        .status-assigned { background-color: var(--status-assigned-bg); color: var(--status-assigned-text); border-color: var(--status-assigned-border); }
        .status-assessing { background-color: var(--status-assessing-bg); color: var(--status-assessing-text); border-color: var(--status-assessing-border); }
        .status-assessed, .status-pending_approval { background-color: var(--status-assessed-bg); color: var(--status-assessed-text); border-color: var(--status-assessed-border); }
        .status-approved { background-color: var(--status-approved-bg); color: var(--status-approved-text); border-color: var(--status-approved-border); }
        .status-rejected { background-color: var(--status-rejected-bg); color: var(--status-rejected-text); border-color: var(--status-rejected-border); }
        .status-closed { background-color: var(--status-closed-bg); color: var(--status-closed-text); border-color: var(--status-closed-border); }

        /* --- Document List --- */
        .document-list ul { list-style: none; padding: 0; margin-top: 10px;}
        .document-list li {
            background-color: var(--oxford-white);
            border: 1px solid var(--border-color);
            border-radius: 6px;
            padding: 15px 20px;
            margin-bottom: 12px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap; /* Allow wrapping on small screens */
            gap: 15px;
             transition: box-shadow 0.2s ease;
        }
         .document-list li:hover {
             box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
         }
        .document-list .file-info {
            display: flex;
            align-items: center;
            flex-grow: 1; /* Take available space */
            margin-right: 15px;
            min-width: 250px; /* Ensure minimum width */
        }
        .document-list .file-info i { /* File icon */
            font-size: 1.8em; /* Larger icon */
            margin-right: 18px;
            color: var(--oxford-light-blue);
            flex-shrink: 0;
        }
         .document-list .file-details {
             display: flex;
             flex-direction: column;
         }
        .document-list .file-link {
            color: var(--oxford-blue);
            text-decoration: none;
            font-weight: 500;
            word-break: break-all; /* Break long filenames */
            font-size: 1.05em;
        }
        .document-list .file-link:hover { text-decoration: underline; }
        .document-list .file-meta { /* Uploader and Date */
            font-size: 0.85em;
            color: var(--text-muted);
            margin-top: 4px;
            display: block;
        }
        .document-list .download-btn {
            margin-left: 15px; /* Space from file info */
            padding: 8px 16px;
            font-size: 0.9em;
            background-color: var(--info-blue);
            color: var(--button-text-color);
            border-radius: 5px;
            text-decoration: none;
            white-space: nowrap; /* Prevent button text wrapping */
            flex-shrink: 0; /* Don't shrink button */
            transition: background-color 0.2s ease, box-shadow 0.2s ease;
        }
        .document-list .download-btn:hover {
            background-color: #138496; /* Darker info blue */
            color: var(--button-text-color);
            text-decoration: none;
             box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
         .document-list .no-documents {
             color: var(--text-muted);
             padding: 15px;
             text-align: center;
             font-style: italic;
         }

        /* --- Flash Messages & Errors --- */
        .message {
            padding: 15px 20px;
            border-radius: 6px;
            margin-bottom: 25px;
            font-size: 0.95rem;
            border: 1px solid transparent;
            display: flex;
            align-items: flex-start; /* Align icon with first line of text */
        }
        .message i {
            margin-right: 10px;
            font-size: 1.2em;
            line-height: 1.4; /* Align icon better vertically */
            flex-shrink: 0; /* Prevent icon shrinking */
        }
        .message-error { color: var(--error-text); background-color: var(--error-bg); border-color: var(--error-border); }
        .message-success { color: #155724; background-color: var(--success-bg); border-color: var(--success-border); }
        .message-info { color: #0c5460; background-color: var(--info-bg); border-color: var(--info-border); }
        .message-warning { color: #856404; background-color: var(--warning-bg); border-color: var(--warning-border); }
        .error-message-page { /* For centered errors when no data loads */
             text-align: center;
             padding: 40px 20px;
             font-size: 1.1em;
        }

        /* --- Admin Actions Section --- */
        .admin-actions-section {
            margin-top: 30px;
            padding: 25px;
            background-color: var(--light-gray);
            border: 1px solid var(--medium-gray);
            border-radius: 8px;
        }
        .admin-actions-section h3 {
            margin-top: 0;
            border-bottom: none; /* Remove double border */
            font-size: 1.4em;
            margin-bottom: 15px;
        }
        .admin-actions-section p {
             margin-bottom: 20px;
        }

        /* --- Sidebar Collapsed State --- */
        body.sidebar-collapsed .sidebar { width: var(--sidebar-collapsed-width); }
        body.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); width: calc(100% - var(--sidebar-collapsed-width)); }
        body.sidebar-collapsed .sidebar-header h2 { display: none; }
        body.sidebar-collapsed .sidebar-header img { margin-right: 0; } /* Center logo */
        body.sidebar-collapsed .sidebar-menu li a span { opacity: 0; width: 0; display: inline-block; overflow: hidden; /* Smooth hide */ }
        body.sidebar-collapsed .sidebar-menu li a { justify-content: center; }
        body.sidebar-collapsed .sidebar-menu li a i { margin-right: 0; }
        body.sidebar-collapsed .menu-divider { margin: 15px 10px; }
        body.sidebar-collapsed .sidebar-footer { display: none; } /* Hide footer text */

        /* --- Responsive Design --- */
        @media (max-width: 992px) {
            .detail-grid { grid-template-columns: repeat(auto-fit, minmax(min(100%, 250px), 1fr)); gap: 15px 25px; }
            .header h1 { font-size: 1.6rem; }
        }

        @media (max-width: 768px) {
            /* Force sidebar collapsed on smaller screens */
            body:not(.sidebar-collapsed) .sidebar { width: var(--sidebar-collapsed-width); }
            body:not(.sidebar-collapsed) .main-content { margin-left: var(--sidebar-collapsed-width); width: calc(100% - var(--sidebar-collapsed-width)); }
            body:not(.sidebar-collapsed) .sidebar-header h2 { display: none; }
            body:not(.sidebar-collapsed) .sidebar-header img { margin-right: 0; }
            body:not(.sidebar-collapsed) .sidebar-menu li a span { opacity: 0; width: 0; }
            body:not(.sidebar-collapsed) .sidebar-menu li a { justify-content: center; }
            body:not(.sidebar-collapsed) .sidebar-menu li a i { margin-right: 0; }
            body:not(.sidebar-collapsed) .menu-divider { margin: 15px 10px; }
            body:not(.sidebar-collapsed) .sidebar-footer { display: none; }

             /* Adjust header for small screens */
             .header { padding: 10px 15px; min-height: 60px; }
             .header h1 { font-size: 1.4rem; margin-left: 10px; }
             .user-info img { width: 40px; height: 40px; margin-right: 10px; }
             .user-details { display: none; } /* Hide details on very small screens */

            .main-content { padding: 15px; }
            .content-wrapper { padding: 20px; }
            .page-header { margin-bottom: 20px; padding-bottom: 10px; }
            .page-header h2 { font-size: 1.5rem; }
            .back-link { padding: 6px 10px; font-size: 0.9em;}
            .details-section h3 { font-size: 1.2em; margin-bottom: 15px; padding-bottom: 8px; }
            .detail-grid { gap: 10px 20px; }
            .document-list .file-info i { font-size: 1.5em; margin-right: 12px; }
            .document-list .download-btn { padding: 6px 10px; font-size: 0.8em; }
        }
         @media (max-width: 576px) {
             .detail-grid { grid-template-columns: 1fr; /* Single column */ gap: 15px 0; }
             .document-list li { flex-direction: column; align-items: flex-start;}
             .document-list .download-btn { margin-left: 0; margin-top: 10px; align-self: flex-start;}
         }

    </style>
</head>
<body class=""> <div class="sidebar">
        <div class="sidebar-header">
            <img src="../assets/images/logo.png" alt="ClaimsPro Logo">
            <h2>ClaimsPro</h2>
        </div>
        <ul class="sidebar-menu">
             <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
             <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
             <li><a href="manage_users.php" class="<?= ($currentPage == 'manage_users.php') ? 'active' : '' ?>"><i class="fas fa-users-cog"></i> <span>Manage Users</span></a></li>
             <li><a href="manage_companies.php" class="<?= ($currentPage == 'manage_companies.php') ? 'active' : '' ?>"><i class="fas fa-building"></i> <span>Manage Companies</span></a></li>
             <li><a href="review_claims.php" class="<?= ($currentPage == 'review_claims.php' || $currentPage == 'view_report_details.php') ? 'active' : '' ?>"><i class="fas fa-check-circle"></i> <span>Review Claims</span></a></li>
             <li><a href="reports.php" class="<?= ($currentPage == 'reports.php') ? 'active' : '' ?>"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
             <li><a href="view_logs.php" class="<?= ($currentPage == 'view_logs.php') ? 'active' : '' ?>"><i class="fas fa-clipboard-list"></i> <span>System Logs</span></a></li>
             <li><a href="settings.php" class="<?= ($currentPage == 'settings.php') ? 'active' : '' ?>"><i class="fas fa-cog"></i> <span>Settings</span></a></li>
             <li class="menu-divider"></li>
             <li><a href="profile.php" class="<?= ($currentPage == 'profile.php') ? 'active' : '' ?>"><i class="fas fa-user"></i> <span>My Profile</span></a></li>
             <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
        <div class="sidebar-footer">
            &copy; <?= date('Y') ?> ClaimsPro Inc.
        </div>
    </div>

    <div class="main-content">
        <div class="header">
             <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
             <h1>Report Details</h1>
             <div class="user-info">
                 <img src="<?= $avatar ?>" alt="Admin Avatar" onerror="this.src='../assets/images/avatars/default.png';"> <div class="user-details">
                     <span class="user-name"><?= $full_name ?></span>
                     <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                 </div>
             </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>Incident Report #<?= htmlspecialchars($report_id) ?></h2>
                <a href="<?= htmlspecialchars($redirect_page) ?>" class="back-link"><i class="fas fa-arrow-left"></i> Back to Report List</a>
            </div>

            <?php if ($message): ?>
                <div class="message message-<?= htmlspecialchars($message_type) ?>">
                    <i class="fas fa-info-circle"></i> <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <?php if ($fetch_error): ?>
                <p class="message message-error error-message-page"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($fetch_error) ?></p>
            <?php elseif (!$report): ?>
                 <p class="message message-error error-message-page"><i class="fas fa-exclamation-triangle"></i> Report #<?= htmlspecialchars($report_id) ?> could not be loaded or found.</p>
            <?php else: // Report loaded successfully - Display Details ?>

                <section class="details-section">
                    <h3><i class="fas fa-file-invoice"></i> Report Summary</h3>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <dt>Report ID</dt>
                            <dd>#<?= htmlspecialchars($report['id']) ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Current Status</dt>
                            <dd><?= getStatusBadge($report['status']) ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Incident Type</dt>
                            <dd><?= htmlspecialchars($report['incident_type'] ?? 'N/A') ?></dd>
                        </div>
                         <div class="detail-item">
                              <dt>Insurance Company</dt>
                              <dd><?= htmlspecialchars($report['insurance_company_name'] ?? 'N/A') ?></dd>
                         </div>
                        <div class="detail-item">
                            <dt>Submitted On</dt>
                            <dd><?= formatDateTime($report['submitted_at']) ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Last Updated</dt>
                            <dd><?= formatDateTime($report['updated_at']) ?></dd>
                        </div>
                         <div class="detail-item full-width">
                              <dt>Incident Location</dt>
                              <dd><?= nl2br(htmlspecialchars($report['location'] ?? 'N/A')) ?></dd>
                         </div>
                         <div class="detail-item full-width">
                              <dt>Incident Description</dt>
                              <dd><?= nl2br(htmlspecialchars($report['description'] ?? 'N/A')) ?></dd>
                         </div>
                         <?php if(!empty($report['care_cost_type']) || !empty($report['care_cost_explanation'])): // Only show if relevant ?>
                         <div class="detail-item">
                            <dt>Care Cost Type</dt>
                            <dd><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $report['care_cost_type'] ?? 'N/A'))) ?></dd>
                         </div>
                         <div class="detail-item full-width">
                            <dt>Care Cost Explanation</dt>
                            <dd><?= nl2br(htmlspecialchars($report['care_cost_explanation'] ?? 'N/A')) ?></dd>
                         </div>
                         <?php endif; ?>
                    </div>
                </section>

                <section class="details-section">
                    <h3><i class="fas fa-users"></i> Parties Involved</h3>
                    <div class="detail-grid">
                         <div class="detail-item">
                              <dt>Member Name</dt>
                              <dd><?= htmlspecialchars($report['member_full_name'] ?? 'N/A') ?></dd>
                         </div>
                         <div class="detail-item">
                              <dt>Member Username</dt>
                              <dd><?= htmlspecialchars($report['member_username'] ?? 'N/A') ?></dd>
                         </div>
                         <div class="detail-item">
                              <dt>Member Cover Note</dt>
                              <dd><?= htmlspecialchars($report['customer_cover_note'] ?? 'N/A') ?></dd>
                         </div>
                         <div class="detail-item">
                              <dt>Member Email</dt>
                              <dd><?= htmlspecialchars($report['customer_email'] ?? 'N/A') ?></dd>
                         </div>
                         <div class="detail-item">
                              <dt>Report Submitted By</dt>
                              <dd><?= htmlspecialchars($report['submitter_full_name'] ?? 'N/A') ?> (<?= htmlspecialchars($report['submitter_username'] ?? 'N/A') ?>)</dd>
                         </div>
                          <div class="detail-item">
                              <dt>Submitter Role</dt>
                              <dd><?= htmlspecialchars(ucfirst($report['submitter_role'] ?? 'N/A')) ?></dd>
                         </div>
                    </div>
                </section>

                 <section class="details-section">
                      <h3><i class="fas fa-clipboard-check"></i> Assessment</h3>
                      <?php if (!empty($report['assessed_at']) || !empty($report['assigned_assessor_name'])): ?>
                          <div class="detail-grid">
                               <div class="detail-item">
                                    <dt>Assigned Assessor</dt>
                                    <dd><?= htmlspecialchars($report['assigned_assessor_name'] ?? 'Not Assigned') ?></dd>
                               </div>
                               <div class="detail-item">
                                    <dt>Actual Assessor</dt>
                                    <dd><?= htmlspecialchars($report['actual_assessor_name'] ?? 'N/A') ?></dd>
                               </div>
                               <div class="detail-item">
                                    <dt>Assessment Date</dt>
                                    <dd><?= formatDateTime($report['assessed_at']) ?></dd>
                               </div>
                               <div class="detail-item">
                                    <dt>Estimated Cost</dt>
                                    <dd><?= formatCurrency($report['estimated_cost']) ?></dd>
                               </div>
                               <div class="detail-item full-width">
                                    <dt>Assessment Notes</dt>
                                    <dd><?= nl2br(htmlspecialchars($report['assessment_notes'] ?? 'No notes provided.')) ?></dd>
                               </div>
                          </div>
                      <?php else: ?>
                          <p style="text-align: center; color: var(--text-muted);">Assessment has not been completed or assigned yet.</p>
                      <?php endif; ?>
                 </section>

                 <section class="details-section">
                      <h3><i class="fas fa-gavel"></i> Approval Status</h3>
                      <?php if (!empty($report['decision'])): ?>
                          <div class="detail-grid">
                               <div class="detail-item">
                                    <dt>Decision</dt>
                                    <dd><?= getStatusBadge($report['decision']) ?></dd>
                               </div>
                               <div class="detail-item">
                                    <dt>Decided By</dt>
                                    <dd><?= htmlspecialchars($report['approver_name'] ?? 'N/A') ?> (ID: <?= htmlspecialchars($report['approver_id'] ?? '?') ?>)</dd>
                               </div>
                               <div class="detail-item">
                                    <dt>Decision Date</dt>
                                    <dd><?= formatDateTime($report['decision_at']) ?></dd>
                               </div>
                               <div class="detail-item full-width">
                                    <dt>Approval Remarks</dt>
                                    <dd><?= nl2br(htmlspecialchars($report['approval_remarks'] ?? 'No remarks provided.')) ?></dd>
                               </div>
                          </div>
                      <?php else: ?>
                          <p style="text-align: center; color: var(--text-muted);">Claim approval decision is pending.</p>
                      <?php endif; ?>
                 </section>

                 <section class="details-section document-list">
                      <h3><i class="fas fa-folder-open"></i> Supporting Documents</h3>
                      <?php if (!empty($documents)): ?>
                           <ul>
                                <?php foreach ($documents as $doc):
                                     // Determine file icon
                                     $file_icon = 'fa-file-alt'; // Default
                                     $file_ext = strtolower(pathinfo($doc['file_path'], PATHINFO_EXTENSION));
                                     if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp'])) {
                                         $file_icon = 'fa-file-image';
                                     } elseif ($file_ext === 'pdf') {
                                         $file_icon = 'fa-file-pdf';
                                     } elseif (in_array($file_ext, ['doc', 'docx'])) {
                                         $file_icon = 'fa-file-word';
                                     } elseif (in_array($file_ext, ['xls', 'xlsx'])) {
                                         $file_icon = 'fa-file-excel';
                                     }
                                     // Construct correct relative path for download/view link assuming 'uploads' is accessible from web root
                                     // IMPORTANT: Adjust '../uploads/' if your file structure is different
                                     $web_accessible_path = '../uploads/' . basename($doc['file_path']);
                                 ?>
                                    <li>
                                         <div class="file-info">
                                              <i class="fas <?= $file_icon ?>"></i>
                                              <div class="file-details">
                                                   <a href="<?= htmlspecialchars($web_accessible_path) ?>" target="_blank" class="file-link" title="View File"><?= htmlspecialchars(basename($doc['file_path'])) ?></a>
                                                   <span class="file-meta">
                                                        Uploaded by <?= htmlspecialchars($doc['uploader_username'] ?? 'Unknown User') ?> on <?= formatDateTime($doc['uploaded_at']) ?>
                                                   </span>
                                              </div>
                                         </div>
                                         <a href="<?= htmlspecialchars($web_accessible_path) ?>" download class="download-btn"><i class="fas fa-download"></i> Download</a>
                                    </li>
                                <?php endforeach; ?>
                           </ul>
                      <?php else: ?>
                           <p class="no-documents">No supporting documents were uploaded for this report.</p>
                      <?php endif; ?>
                 </section>

                 <section class="details-section admin-actions-section">
                      <h3><i class="fas fa-user-shield"></i> Admin Overview</h3>
                      <p style="color: var(--dark-gray); font-style: italic;">
                            This section provides a summary for the Super Admin. Assignment and final decisions for specific claims are typically handled by Company Admins or designated roles based on workflow.
                      </p>
                      <div class="detail-grid" style="margin-top: 15px;">
                          <div class="detail-item">
                               <dt>Assigned Assessor (Initial)</dt>
                               <dd><?= htmlspecialchars($report['assigned_assessor_name'] ?? 'Not Assigned') ?></dd>
                          </div>
                          <div class="detail-item">
                               <dt>Final Claim Decision</dt>
                               <dd>
                                    <?php if (!empty($report['decision'])): ?>
                                         <?= getStatusBadge($report['decision']) ?>
                                         <span style="font-size: 0.9em; color: var(--text-muted); margin-left: 5px;">
                                              by <?= htmlspecialchars($report['approver_name'] ?? 'N/A') ?>
                                         </span>
                                    <?php else: ?>
                                         Awaiting Decision
                                    <?php endif; ?>
                               </dd>
                          </div>
                           <div class="detail-item">
                                <dt>Current Report Status</dt>
                                <dd><?= getStatusBadge($report['status']) ?></dd>
                           </div>
                            <div class="detail-item">
                                <dt>Report Internal ID</dt>
                                <dd>#<?= htmlspecialchars($report['id']) ?></dd>
                           </div>
                      </div>
                 </section>

            <?php endif; // End if report exists ?>

        </div> </div> <script>
        // Full sidebar toggle JavaScript
        document.addEventListener('DOMContentLoaded', function() {
            const sidebar = document.querySelector('.sidebar');
            const mainContent = document.querySelector('.main-content');
            const sidebarToggle = document.getElementById('sidebarToggle');
            const body = document.body;
            const SIDEBAR_COLLAPSED_KEY = 'sidebarCollapsed';

            // Function to toggle sidebar
            function toggleSidebar() {
                body.classList.toggle('sidebar-collapsed');
                // Save state to localStorage
                if (body.classList.contains('sidebar-collapsed')) {
                    localStorage.setItem(SIDEBAR_COLLAPSED_KEY, 'true');
                } else {
                    localStorage.removeItem(SIDEBAR_COLLAPSED_KEY);
                }
            }

            // Apply initial state from localStorage
            if (localStorage.getItem(SIDEBAR_COLLAPSED_KEY) === 'true') {
                body.classList.add('sidebar-collapsed');
            }

            // Add event listener to the toggle button
            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', toggleSidebar);
            }

             // Optional: Close sidebar on small screens if clicking main content
             if (window.innerWidth < 768 && mainContent) {
                  mainContent.addEventListener('click', () => {
                      if (!body.classList.contains('sidebar-collapsed')) {
                           // Uncomment below if you want click on content to collapse on mobile
                           // body.classList.add('sidebar-collapsed');
                           // localStorage.setItem(SIDEBAR_COLLAPSED_KEY, 'true');
                      }
                  });
             }
        });
    </script>
</body>
</html>