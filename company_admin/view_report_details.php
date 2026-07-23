<?php
// company_admin/view_report_details.php - Details view & actions for Company Admins

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
// Must be logged in, be 'company_admin', and have a 'company_id' associated
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) ||
    !isset($_SESSION['user']['role']) || $_SESSION['user']['role'] !== 'company_admin' ||
    empty($_SESSION['user']['company_id']))
{
    // Set a message for the login page
    $_SESSION['login_error'] = "Access denied. Please log in as a Company Administrator.";
    // Unset potentially incomplete session data if role is wrong but user exists
    if (isset($_SESSION['user']) && $_SESSION['user']['role'] !== 'company_admin'){
        unset($_SESSION['user']);
    }
    header("Location: ../login.php"); // Redirect to main login
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed
if (!isset($pdo)) {
    error_log("FATAL ERROR in company_admin/view_report_details.php: Database connection object (\$pdo) not established from db.php!");
    // Avoid showing detailed errors to users in production
    die("A critical database connection error occurred. Please contact support or try again later.");
}

// --- Get Current User Info ---
$current_user = $_SESSION['user'];
$company_admin_id = $current_user['id'];
$user_role = $current_user['role']; // Should be 'company_admin'
$company_admin_company_id = $current_user['company_id']; // Essential for filtering
$full_name = htmlspecialchars($current_user['full_name'] ?? $current_user['username'] ?? 'Company Admin');
$avatar = htmlspecialchars($current_user['avatar'] ?? '../assets/images/avatars/default.png');
// Validate avatar path
if (!filter_var($avatar, FILTER_VALIDATE_URL) && !file_exists(realpath(__DIR__ . '/..') . '/' . trim($avatar,'./'))) {
    $avatar = '../assets/images/avatars/default.png';
}


// --- Get Report ID from URL ---
$report_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$redirect_page = 'dashboard.php'; // Default back link

if (!$report_id || $report_id <= 0) {
    $_SESSION['message'] = "Invalid Report ID specified.";
    $_SESSION['message_type'] = "error";
    header("Location: $redirect_page");
    exit();
}

// --- Fetch Report Details, Associated Data, and Company Info ---
$report = null;
$documents = [];
$assessors = []; // For assignment form
$company_name = 'Your Company'; // Default
$fetch_error = '';

try {
    // Fetch Company Name first for display
    $stmt_comp_name = $pdo->prepare("SELECT name FROM insurance_companies WHERE id = :company_id");
    $stmt_comp_name->bindParam(':company_id', $company_admin_company_id, PDO::PARAM_INT);
    $stmt_comp_name->execute();
    $company_name_result = $stmt_comp_name->fetchColumn();
    if ($company_name_result) {
        $company_name = htmlspecialchars($company_name_result); // Sanitize company name
    }

    // Fetch Report Details - CRITICAL: Filter by report ID AND company ID for authorization
    // Selecting specific columns is generally better practice
     $sql_report = "SELECT
                        ir.id, ir.member_id, ir.submitted_by_user_id, ir.customer_cover_note,
                        ir.customer_email, ir.incident_type, ir.location, ir.description,
                        ir.care_cost_type, ir.care_cost_explanation, ir.status,
                        ir.assigned_assessor_id, ir.submitted_at, ir.updated_at,
                        ir.insurance_company_id, -- Verify this matches admin's company ID
                        u_member.username AS member_username, u_member.full_name AS member_full_name,
                        u_submitter.username AS submitter_username, u_submitter.full_name AS submitter_full_name, u_submitter.role AS submitter_role,
                        u_assigned.full_name AS assigned_assessor_name, -- Name of initially assigned assessor
                        da.assessment_notes, da.estimated_cost, da.assessed_at, da.assessor_id AS actual_assessor_id,
                        u_actual_assessor.full_name AS actual_assessor_name, -- Name of assessor who performed assessment
                        ca.decision, ca.remarks AS approval_remarks, ca.decision_at, ca.approved_by, -- Include approver ID
                        u_approver.full_name AS approver_name -- Name of user who made the decision
                    FROM
                        incident_reports ir
                    JOIN users u_member ON ir.member_id = u_member.id
                    JOIN users u_submitter ON ir.submitted_by_user_id = u_submitter.id
                    LEFT JOIN users u_assigned ON ir.assigned_assessor_id = u_assigned.id
                    LEFT JOIN damage_assessments da ON ir.id = da.report_id
                    LEFT JOIN users u_actual_assessor ON da.assessor_id = u_actual_assessor.id
                    LEFT JOIN claim_approvals ca ON ir.id = ca.report_id
                    LEFT JOIN users u_approver ON ca.approved_by = u_approver.id
                    WHERE ir.id = :report_id AND ir.insurance_company_id = :company_id -- Authorization check
                    LIMIT 1";

    $stmt_report = $pdo->prepare($sql_report);
    $stmt_report->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_report->bindParam(':company_id', $company_admin_company_id, PDO::PARAM_INT);
    $stmt_report->execute();
    $report = $stmt_report->fetch(PDO::FETCH_ASSOC);

    // Add company name to report array if needed elsewhere, though we already have $company_name
     if($report) { $report['insurance_company_name'] = $company_name; }


    if (!$report) {
        $fetch_error = "Report #{$report_id} not found or does not belong to {$company_name}.";
        error_log("Company Admin Access Denied/Not Found: Admin ID {$company_admin_id}, Company ID {$company_admin_company_id}, Report ID {$report_id}");
    } else {
        // Fetch Associated Documents
        $sql_docs = "SELECT sd.id, sd.file_path, sd.file_type, sd.uploaded_at, sd.uploaded_by, u.username as uploader_username
                     FROM supporting_documents sd
                     LEFT JOIN users u ON sd.uploaded_by = u.id
                     WHERE sd.report_id = :report_id
                     ORDER BY sd.uploaded_at DESC";
        $stmt_docs = $pdo->prepare($sql_docs);
        $stmt_docs->bindParam(':report_id', $report_id, PDO::PARAM_INT);
        $stmt_docs->execute();
        $documents = $stmt_docs->fetchAll(PDO::FETCH_ASSOC);

        // Fetch Assessors FROM THIS COMPANY (Only if needed for assignment form)
        // Check if status allows assignment
        if (isset($report['status']) && ($report['status'] === 'pending' || $report['status'] === 'submitted' || $report['status'] === 'under_review')) {
            $sql_assessors = "SELECT id, full_name, username FROM users
                              WHERE role = 'assessor' AND company_id = :company_id
                              ORDER BY full_name ASC";
            $stmt_assessors = $pdo->prepare($sql_assessors);
            $stmt_assessors->bindParam(':company_id', $company_admin_company_id, PDO::PARAM_INT);
            $stmt_assessors->execute();
            $assessors = $stmt_assessors->fetchAll(PDO::FETCH_ASSOC);
             if (empty($assessors)) {
                  // Optionally set a non-fatal message if no assessors exist
                  // Example: $_SESSION['temp_warning'] = "Note: No assessors found in your company to assign.";
             }
        }
    }

} catch (PDOException $e) {
    $fetch_error = "Database error retrieving details. Please check logs or contact support.";
    error_log("Company Admin View Report Details PDO Error (Report ID: $report_id, Company ID: $company_admin_company_id): " . $e->getMessage());
} catch (Exception $ex) {
     $fetch_error = "An unexpected error occurred. Please contact support.";
     error_log("Company Admin View Report Details General Error (Report ID: $report_id, Company ID: $company_admin_company_id): " . $ex->getMessage());
}


// --- CSRF Token ---
// Generate CSRF token if it doesn't exist in the session
if (empty($_SESSION['csrf_token'])) {
    try {
       $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    } catch (Exception $e) {
       // Handle error if random_bytes fails
       error_log("CSRF Token generation failed: " . $e->getMessage());
       // You might want to prevent form submissions if token generation fails
       $csrf_token = null; // Indicate failure
       // Optionally set an error message for the user
       // $fetch_error .= " Security token generation failed.";
    }
}
$csrf_token = $_SESSION['csrf_token'] ?? null; // Assign or keep as null if generation failed

// --- Retrieve Flash Message ---
$message = $_SESSION['message'] ?? null;
$message_type = $_SESSION['message_type'] ?? 'info';
unset($_SESSION['message'], $_SESSION['message_type']);

// --- Helper Functions --- (Include the same functions as in admin view)
/**
 * Helper function to format dates or return 'N/A'
 */
function formatDateTime($dateString, $format = 'M d, Y H:i A') { // Allow format override
    if (empty($dateString) || $dateString === '0000-00-00 00:00:00' || $dateString === null) {
        return 'N/A';
    }
    try {
        // Check if it's just a date without time
        if (strpos($dateString, ' ') === false && strlen($dateString) === 10) {
            $format = 'M d, Y'; // Adjust format for date only
        }
        $date = new DateTime($dateString);
        return $date->format($format);
    } catch (Exception $e) {
         error_log("Date formatting error for value: " . $dateString . " - " . $e->getMessage()); // Log error
        return 'Invalid Date';
    }
}

/**
 * Helper function to format currency
 */
function formatCurrency($amount, $currency = 'TZS') {
     if (!is_numeric($amount)) {
          return 'N/A';
     }
     return $currency . ' ' . number_format($amount, 2);
}

/**
 * Helper function to generate status badges
 */
function getStatusBadge($status) {
     if (empty($status)) return 'N/A'; // Return N/A if status is empty
     $status_lower = strtolower(str_replace('_', ' ', $status)); // Convert underscore to space first
     $status_class = str_replace(' ', '_', $status_lower); // Then convert space to underscore for class
     $status_display = ucwords($status_lower); // Capitalize words for display
     return '<span class="status-badge status-' . htmlspecialchars($status_class) . '">' . htmlspecialchars($status_display) . '</span>';
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report #<?= htmlspecialchars($report_id) ?> - <?= $company_name ?> | ClaimsPro</title>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* === Internal CSS - Oxford Interface Theme - Copied & Verified === */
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
            --input-bg: #ffffff;
             --focus-ring-color: rgba(0, 164, 228, 0.25); /* Light blue focus ring */
            --font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            --sidebar-width: 280px;
            --sidebar-collapsed-width: 80px;
            --header-height: 70px;
             /* Status Colors */
             --status-pending-bg: #fff3cd; --status-pending-text: #856404; --status-pending-border: #ffeeba;
             --status-submitted-bg: #fff3cd; --status-submitted-text: #856404; --status-submitted-border: #ffeeba; /* Same as pending */
             --status-under_review-bg: var(--status-pending-bg); --status-under_review-text: var(--status-pending-text); --status-under_review-border: var(--status-pending-border); /* Often same as pending */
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
            font-family: var(--font-family); display: flex; min-height: 100vh; background-color: var(--oxford-off-white);
            color: var(--text-color); line-height: 1.6; font-size: 16px; transition: margin-left 0.3s ease;
        }
        a { color: var(--oxford-blue); text-decoration: none; transition: color 0.2s ease; }
        a:hover { text-decoration: underline; color: var(--oxford-accent); }
        h1, h2, h3, h4 { color: var(--oxford-blue); margin-bottom: 0.75em; font-weight: 600; line-height: 1.3; }

        /* --- Sidebar --- (Identical to admin view) */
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

        /* --- Main Content Area --- (Identical to admin view) */
        .main-content { margin-left: var(--sidebar-width); width: calc(100% - var(--sidebar-width)); padding: 30px; transition: margin-left 0.3s ease-in-out, width 0.3s ease-in-out; flex-grow: 1; }
        .header { display: flex; align-items: center; justify-content: space-between; padding: 15px 25px; background-color: var(--oxford-white); box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); margin-bottom: 30px; border-radius: 8px; flex-wrap: wrap; min-height: var(--header-height); }
        .header h1 { margin: 0; font-size: 1.8rem; color: var(--oxford-blue); flex-grow: 1; margin-left: 15px; }
        .sidebar-toggle-btn { background: none; border: none; color: var(--oxford-blue); font-size: 1.5rem; cursor: pointer; padding: 5px; line-height: 1; }
        .user-info { display: flex; align-items: center; margin-left: auto; }
        .user-info img { width: 45px; height: 45px; border-radius: 50%; margin-right: 15px; border: 2px solid var(--medium-gray); object-fit: cover; }
        .user-details { display: flex; flex-direction: column; align-items: flex-end; }
        .user-name { font-weight: 600; color: var(--text-color); }
        .user-role { font-size: 0.85em; color: var(--text-muted); text-transform: capitalize; }
        /* Company name style in header */
        .user-role.company-name-header { font-size: 0.9em; color: var(--oxford-blue); font-weight: 500; margin-top: 2px; }

        .content-wrapper { background-color: var(--oxford-white); padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); }

        /* --- Page Header --- (Identical to admin view) */
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; border-bottom: 1px solid var(--medium-gray); padding-bottom: 15px; gap: 15px; }
        .page-header h2 { margin: 0; font-size: 1.7rem; }
        .back-link { color: var(--oxford-blue); text-decoration: none; font-weight: 500; display: inline-flex; align-items: center; padding: 8px 15px; border-radius: 5px; border: 1px solid var(--medium-gray); background-color: var(--light-gray); transition: background-color 0.2s ease, border-color 0.2s ease; }
        .back-link:hover { background-color: var(--medium-gray); border-color: var(--dark-gray); color: var(--oxford-blue); text-decoration: none; }
        .back-link i { margin-right: 8px; }

        /* --- Details Sections & Grid --- (Identical to admin view) */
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

        /* --- Status Badges --- (Identical to admin view) */
        .status-badge { display: inline-block; padding: 6px 14px; border-radius: 15px; font-size: 0.85rem; font-weight: 600; text-transform: capitalize; white-space: nowrap; border: 1px solid transparent; line-height: 1; }
        .status-pending, .status-submitted, .status-under_review { background-color: var(--status-pending-bg); color: var(--status-pending-text); border-color: var(--status-pending-border); }
        .status-assigned { background-color: var(--status-assigned-bg); color: var(--status-assigned-text); border-color: var(--status-assigned-border); }
        .status-assessing { background-color: var(--status-assessing-bg); color: var(--status-assessing-text); border-color: var(--status-assessing-border); }
        .status-assessed, .status-pending_approval { background-color: var(--status-assessed-bg); color: var(--status-assessed-text); border-color: var(--status-assessed-border); }
        .status-approved { background-color: var(--status-approved-bg); color: var(--status-approved-text); border-color: var(--status-approved-border); }
        .status-rejected { background-color: var(--status-rejected-bg); color: var(--status-rejected-text); border-color: var(--status-rejected-border); }
        .status-closed { background-color: var(--status-closed-bg); color: var(--status-closed-text); border-color: var(--status-closed-border); }

        /* --- Document List --- (Identical to admin view) */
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

        /* --- Flash Messages & Errors --- (Identical to admin view) */
        .message { padding: 15px 20px; border-radius: 6px; margin-bottom: 25px; font-size: 0.95rem; border: 1px solid transparent; display: flex; align-items: flex-start; }
        .message i { margin-right: 10px; font-size: 1.2em; line-height: 1.4; flex-shrink: 0; }
        .message-error { color: var(--error-text); background-color: var(--error-bg); border-color: var(--error-border); }
        .message-success { color: #155724; background-color: var(--success-bg); border-color: var(--success-border); }
        .message-info { color: #0c5460; background-color: var(--info-bg); border-color: var(--info-border); }
        .message-warning { color: #856404; background-color: var(--warning-bg); border-color: var(--warning-border); }
        .error-message-page { text-align: center; padding: 40px 20px; font-size: 1.1em; }

        /* --- Admin Actions Section --- (Adjusted for company admin) */
        .admin-actions-section { margin-top: 30px; padding: 25px; background-color: var(--oxford-off-white); border: 1px solid var(--border-color); border-radius: 8px; }
        .admin-actions-section h3, .admin-actions-section h4 { margin-top: 0; border-bottom: none; font-size: 1.4em; margin-bottom: 15px; color: var(--oxford-blue); }
        .admin-actions-section h4 { font-size: 1.2em; color: var(--oxford-light-blue); margin-bottom: 10px; padding-bottom: 5px; border-bottom: 1px solid var(--border-color);}
        .admin-actions-section hr { margin: 25px 0; border: 0; border-top: 1px solid var(--medium-gray); } /* Divider style */
        .admin-actions-section p { color: var(--text-muted); font-size: 0.95em; margin-bottom: 15px;}

        /* --- Form Styles --- */
        .assign-form { display: flex; gap: 15px; align-items: center; flex-wrap: wrap; max-width: 600px; margin-bottom: 20px; }
        .assign-form label.sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border-width: 0; }
        .assign-form select {
            padding: 8px 12px; border: 1px solid var(--border-color); border-radius: 5px; font-size: 0.95rem;
            flex-grow: 1; min-width: 200px; background-color: var(--input-bg);
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .assign-form select:focus { border-color: var(--oxford-light-blue); outline: none; box-shadow: 0 0 0 3px var(--focus-ring-color); }
        .assign-form button {
            padding: 9px 18px; font-size: 0.95rem; background-color: var(--info-blue); color: var(--button-text-color);
            border: none; border-radius: 5px; cursor: pointer; white-space: nowrap; transition: background-color 0.3s ease;
            display: inline-flex; align-items: center;
        }
        .assign-form button:hover { background-color: #138496; }
        .assign-form button i { margin-right: 6px; }

        .data-form .form-group { margin-bottom: 20px; }
        .data-form label { display: block; margin-bottom: 8px; font-weight: 600; color: var(--text-color); }
        .data-form textarea {
            width: 100%; padding: 10px 12px; border: 1px solid var(--border-color); border-radius: 5px; font-size: 1rem;
            background-color: var(--input-bg); transition: border-color 0.2s ease, box-shadow 0.2s ease;
            min-height: 100px; resize: vertical;
        }
        .data-form textarea:focus { border-color: var(--oxford-light-blue); outline: none; box-shadow: 0 0 0 3px var(--focus-ring-color); }

        .approval-actions { margin-top: 20px; display: flex; gap: 15px; flex-wrap: wrap;}
        .approve-btn, .reject-btn {
            padding: 10px 20px; font-size: 1rem; font-weight: 500; border-radius: 5px; border: none;
            color: white; cursor: pointer; transition: background-color 0.3s ease, box-shadow 0.2s ease;
            display: inline-flex; align-items: center;
        }
        .approve-btn:hover, .reject-btn:hover { box-shadow: 0 2px 5px rgba(0,0,0,0.15); }
        .approve-btn { background-color: var(--success-green); }
        .approve-btn:hover { background-color: #218838; } /* Darker green */
        .reject-btn { background-color: var(--error-red); }
        .reject-btn:hover { background-color: #c82333; } /* Darker red */
        .approve-btn i, .reject-btn i { margin-right: 8px; }

        /* --- Sidebar Collapsed State & Responsive Design --- (Identical to admin view) */
        body.sidebar-collapsed .sidebar { width: var(--sidebar-collapsed-width); }
        body.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); width: calc(100% - var(--sidebar-collapsed-width)); }
        body.sidebar-collapsed .sidebar-header h2 { display: none; }
        body.sidebar-collapsed .sidebar-header img { margin-right: 0; }
        body.sidebar-collapsed .sidebar-menu li a span { opacity: 0; width: 0; display: inline-block; overflow: hidden; }
        body.sidebar-collapsed .sidebar-menu li a { justify-content: center; }
        body.sidebar-collapsed .sidebar-menu li a i { margin-right: 0; }
        body.sidebar-collapsed .menu-divider { margin: 15px 10px; }
        body.sidebar-collapsed .sidebar-footer { display: none; }

        @media (max-width: 992px) {
            .detail-grid { grid-template-columns: repeat(auto-fit, minmax(min(100%, 250px), 1fr)); gap: 15px 25px; }
            .header h1 { font-size: 1.6rem; }
        }
        @media (max-width: 768px) {
            body:not(.sidebar-collapsed) .sidebar { width: var(--sidebar-collapsed-width); }
            body:not(.sidebar-collapsed) .main-content { margin-left: var(--sidebar-collapsed-width); width: calc(100% - var(--sidebar-collapsed-width)); }
            body:not(.sidebar-collapsed) .sidebar-header h2 { display: none; }
            body:not(.sidebar-collapsed) .sidebar-header img { margin-right: 0; }
            body:not(.sidebar-collapsed) .sidebar-menu li a span { opacity: 0; width: 0; }
            body:not(.sidebar-collapsed) .sidebar-menu li a { justify-content: center; }
            body:not(.sidebar-collapsed) .sidebar-menu li a i { margin-right: 0; }
            body:not(.sidebar-collapsed) .menu-divider { margin: 15px 10px; }
            body:not(.sidebar-collapsed) .sidebar-footer { display: none; }
             .header { padding: 10px 15px; min-height: 60px; } .header h1 { font-size: 1.4rem; margin-left: 10px; }
             .user-info img { width: 40px; height: 40px; margin-right: 10px; } .user-details { display: none; }
            .main-content { padding: 15px; } .content-wrapper { padding: 20px; }
            .page-header { margin-bottom: 20px; padding-bottom: 10px; } .page-header h2 { font-size: 1.5rem; }
            .back-link { padding: 6px 10px; font-size: 0.9em;}
            .details-section h3 { font-size: 1.2em; margin-bottom: 15px; padding-bottom: 8px; }
            .detail-grid { gap: 10px 20px; }
            .document-list .file-info i { font-size: 1.5em; margin-right: 12px; }
            .document-list .download-btn { padding: 6px 10px; font-size: 0.8em; }
        }
        @media (max-width: 576px) {
             .detail-grid { grid-template-columns: 1fr; gap: 15px 0; }
             .document-list li { flex-direction: column; align-items: flex-start;}
             .document-list .download-btn { margin-left: 0; margin-top: 10px; align-self: flex-start;}
             .approval-actions { flex-direction: column; align-items: flex-start; gap: 10px;}
             .assign-form { flex-direction: column; align-items: stretch; gap: 10px;}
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
             <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php' || $currentPage == 'view_report_details.php') ? 'active' : '' ?>" title="Dashboard & Claims"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
             <li><a href="manage_assessors.php" class="<?= ($currentPage == 'manage_assessors.php') ? 'active' : '' ?>" title="Manage Assessors"><i class="fas fa-user-shield"></i> <span>Manage Assessors</span></a></li>
             <li><a href="company_reports.php" class="<?= ($currentPage == 'company_reports.php') ? 'active' : '' ?>" title="Company Reports"><i class="fas fa-chart-line"></i> <span>Reports</span></a></li>
             <li class="menu-divider"></li>
             <li><a href="profile.php" class="<?= ($currentPage == 'profile.php') ? 'active' : '' ?>" title="My Profile"><i class="fas fa-user-edit"></i> <span>My Profile</span></a></li>
             <li><a href="../help.php" class="<?= ($currentPage == 'help.php') ? 'active' : '' ?>" title="Help Center"><i class="fas fa-question-circle"></i> <span>Help Center</span></a></li>
             <li><a href="../logout.php" title="Logout"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
         </ul>
         <div class="sidebar-footer">
             &copy; <?= date('Y') ?> <?= $company_name ?>
         </div>
    </div>

    <div class="main-content">
        <div class="header">
             <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
             <h1>Report Details</h1>
             <div class="user-info">
                 <img src="<?= $avatar ?>" alt="Admin Avatar" onerror="this.src='../assets/images/avatars/default.png';">
                 <div class="user-details">
                     <span class="user-name"><?= $full_name ?></span>
                     <span class="user-role"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $user_role))) ?></span>
                     <span class="user-role company-name-header"><?= $company_name ?></span>
                 </div>
             </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>Incident Report #<?= htmlspecialchars($report_id) ?></h2>
                <a href="<?= htmlspecialchars($redirect_page) ?>" class="back-link"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
            </div>

            <?php if ($message): ?>
                <div class="message message-<?= htmlspecialchars($message_type) ?>">
                    <i class="fas <?= ($message_type == 'error' ? 'fa-exclamation-circle' : ($message_type == 'success' ? 'fa-check-circle' : 'fa-info-circle')) ?>"></i>
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <?php if ($fetch_error): ?>
                <p class="message message-error error-message-page"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($fetch_error) ?></p>
            <?php elseif (!$report): ?>
                 <p class="message message-error error-message-page"><i class="fas fa-exclamation-triangle"></i> Report details could not be loaded or does not belong to <?= $company_name ?>.</p>
            <?php else: // Report loaded successfully - Display Details ?>

                <section class="details-section">
                    <h3><i class="fas fa-file-invoice"></i> Report Summary</h3>
                    <div class="detail-grid">
                        <div class="detail-item"> <dt>Report ID</dt> <dd>#<?= htmlspecialchars($report['id']) ?></dd> </div>
                        <div class="detail-item"> <dt>Status</dt> <dd><?= getStatusBadge($report['status']) ?></dd> </div>
                        <div class="detail-item"> <dt>Incident Type</dt> <dd><?= htmlspecialchars($report['incident_type'] ?? 'N/A') ?></dd> </div>
                         <div class="detail-item"> <dt>Insurance Company</dt> <dd><?= $company_name ?></dd> </div>
                        <div class="detail-item"> <dt>Submitted On</dt> <dd><?= formatDateTime($report['submitted_at']) ?></dd> </div>
                        <div class="detail-item"> <dt>Last Updated</dt> <dd><?= formatDateTime($report['updated_at']) ?></dd> </div>
                         <div class="detail-item full-width"> <dt>Incident Location</dt> <dd><?= nl2br(htmlspecialchars($report['location'] ?? 'N/A')) ?></dd> </div>
                         <div class="detail-item full-width"> <dt>Incident Description</dt> <dd><?= nl2br(htmlspecialchars($report['description'] ?? 'N/A')) ?></dd> </div>
                         <?php if(!empty($report['care_cost_type']) || !empty($report['care_cost_explanation'])): ?>
                         <div class="detail-item"> <dt>Care Cost Type</dt> <dd><?= htmlspecialchars(ucfirst(str_replace('_', ' ', $report['care_cost_type'] ?? 'N/A'))) ?></dd> </div>
                         <div class="detail-item full-width"> <dt>Care Cost Explanation</dt> <dd><?= nl2br(htmlspecialchars($report['care_cost_explanation'] ?? 'N/A')) ?></dd> </div>
                         <?php endif; ?>
                    </div>
                </section>

                <section class="details-section">
                    <h3><i class="fas fa-users"></i> Parties Involved</h3>
                    <div class="detail-grid">
                         <div class="detail-item"> <dt>Member Name</dt> <dd><?= htmlspecialchars($report['member_full_name'] ?? 'N/A') ?></dd> </div>
                         <div class="detail-item"> <dt>Member Username</dt> <dd><?= htmlspecialchars($report['member_username'] ?? 'N/A') ?></dd> </div>
                         <div class="detail-item"> <dt>Member Cover Note</dt> <dd><?= htmlspecialchars($report['customer_cover_note'] ?? 'N/A') ?></dd> </div>
                         <div class="detail-item"> <dt>Member Email</dt> <dd><?= htmlspecialchars($report['customer_email'] ?? 'N/A') ?></dd> </div>
                         <div class="detail-item"> <dt>Report Submitted By</dt> <dd><?= htmlspecialchars($report['submitter_full_name'] ?? 'N/A') ?> (<?= htmlspecialchars($report['submitter_username'] ?? 'N/A') ?>)</dd> </div>
                         <div class="detail-item"> <dt>Submitter Role</dt> <dd><?= htmlspecialchars(ucfirst($report['submitter_role'] ?? 'N/A')) ?></dd> </div>
                    </div>
                </section>

                 <section class="details-section">
                      <h3><i class="fas fa-clipboard-check"></i> Assessment</h3>
                      <?php if (!empty($report['assessed_at']) || !empty($report['actual_assessor_name'])): // Show if assessment done ?>
                          <div class="detail-grid">
                               <div class="detail-item"> <dt>Initially Assigned To</dt> <dd><?= htmlspecialchars($report['assigned_assessor_name'] ?? 'Not Initially Assigned') ?></dd> </div>
                               <div class="detail-item"> <dt>Assessment Performed By</dt> <dd><?= htmlspecialchars($report['actual_assessor_name'] ?? 'N/A') ?></dd> </div>
                               <div class="detail-item"> <dt>Assessment Date</dt> <dd><?= formatDateTime($report['assessed_at']) ?></dd> </div>
                               <div class="detail-item"> <dt>Estimated Cost</dt> <dd><?= formatCurrency($report['estimated_cost']) ?></dd> </div>
                               <div class="detail-item full-width"> <dt>Assessor Notes</dt> <dd><?= nl2br(htmlspecialchars($report['assessment_notes'] ?? 'No notes provided.')) ?></dd> </div>
                          </div>
                      <?php elseif (!empty($report['assigned_assessor_id'])): // Show if assigned but not done ?>
                           <div class="detail-grid">
                                <div class="detail-item"> <dt>Currently Assigned To</dt> <dd><?= htmlspecialchars($report['assigned_assessor_name'] ?? 'Unknown Assessor') ?> (ID: <?= htmlspecialchars($report['assigned_assessor_id']) ?>)</dd> </div>
                                <div class="detail-item full-width"> <dt>Status</dt> <dd>Assessment Pending</dd> </div>
                           </div>
                      <?php else: // Not assigned yet ?>
                          <p style="text-align: center; color: var(--text-muted);">No assessor has been assigned yet.</p>
                      <?php endif; ?>
                 </section>

                 <section class="details-section">
                      <h3><i class="fas fa-gavel"></i> Approval Status</h3>
                      <?php if (!empty($report['decision'])): ?>
                          <div class="detail-grid">
                               <div class="detail-item"> <dt>Decision</dt> <dd><?= getStatusBadge($report['decision']) ?></dd> </div>
                               <div class="detail-item"> <dt>Processed By</dt>
                                    <dd>
                                        <?= htmlspecialchars($report['approver_name'] ?? 'N/A') ?>
                                        <?php if (isset($report['approved_by']) && $report['approved_by'] == $company_admin_id): ?>
                                             <span style="font-size: 0.9em; color: var(--text-muted);">(You)</span>
                                        <?php elseif(isset($report['approved_by'])): ?>
                                              (ID: <?= htmlspecialchars($report['approved_by']) ?>)
                                        <?php endif; ?>
                                    </dd>
                               </div>
                               <div class="detail-item"> <dt>Decision Date</dt> <dd><?= formatDateTime($report['decision_at']) ?></dd> </div>
                               <div class="detail-item full-width"> <dt>Admin Remarks</dt> <dd><?= nl2br(htmlspecialchars($report['approval_remarks'] ?? 'No remarks provided.')) ?></dd> </div>
                          </div>
                      <?php else: ?>
                          <p style="text-align: center; color: var(--text-muted);">Awaiting final claim decision.</p>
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
                                     if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'])) { $file_icon = 'fa-file-image'; }
                                     elseif ($file_ext === 'pdf') { $file_icon = 'fa-file-pdf'; }
                                     elseif (in_array($file_ext, ['doc', 'docx'])) { $file_icon = 'fa-file-word'; }
                                     elseif (in_array($file_ext, ['xls', 'xlsx'])) { $file_icon = 'fa-file-excel'; }
                                     elseif (in_array($file_ext, ['zip', 'rar', '7z'])) { $file_icon = 'fa-file-archive'; }

                                     // Construct correct relative path from *this file's* location
                                     $uploads_dir = realpath(__DIR__ . '/../uploads'); // Go up one level, then into uploads
                                     $file_on_disk = $uploads_dir . '/' . basename($doc['file_path']);
                                     $web_accessible_path = '';
                                     if ($uploads_dir && file_exists($file_on_disk)) {
                                         $web_accessible_path = '../uploads/' . rawurlencode(basename($doc['file_path']));
                                     } else {
                                          error_log("Document path error: {$file_on_disk} not found or inaccessible.");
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

                 <section class="details-section admin-actions-section">
                      <h3><i class="fas fa-tasks"></i> Actions</h3>

                      <?php // --- Assign Assessor Form --- ?>
                      <?php if (isset($report['status']) && ($report['status'] === 'pending' || $report['status'] === 'submitted' || $report['status'] === 'under_review')): ?>
                           <h4><?= $report['assigned_assessor_id'] ? 'Update Assessor Assignment' : 'Assign Assessor' ?></h4>
                           <?php if (!empty($assessors)): ?>
                               <form action="assign_assessor_action.php" method="POST" class="assign-form">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? ''); ?>">
                                    <input type="hidden" name="report_id" value="<?= htmlspecialchars($report['id']); ?>">
                                    <label for="assessor_id" class="sr-only">Select Assessor</label>
                                    <select name="assessor_id" id="assessor_id" required title="Select Assessor from <?= $company_name ?>">
                                        <option value="">-- Select Assessor --</option>
                                        <?php foreach ($assessors as $assessor): ?>
                                             <option value="<?= htmlspecialchars($assessor['id']); ?>" <?= (isset($report['assigned_assessor_id']) && $report['assigned_assessor_id'] == $assessor['id']) ? 'selected' : '' ?>>
                                                  <?= htmlspecialchars($assessor['full_name'] ?? $assessor['username']); ?> (ID: <?= htmlspecialchars($assessor['id']); ?>)
                                             </option>
                                        <?php endforeach; ?>
                                        <?php if (isset($report['assigned_assessor_id']) && $report['assigned_assessor_id']): ?>
                                             <option value="">-- Unassign --</option> <?php endif; ?>
                                    </select>
                                    <button type="submit" title="<?= $report['assigned_assessor_id'] ? 'Update Assignment' : 'Assign Assessor' ?>">
                                        <i class="fas fa-user-check"></i> <?= $report['assigned_assessor_id'] ? 'Update' : 'Assign' ?>
                                    </button>
                               </form>
                           <?php else: ?>
                                <p class="message message-warning"><i class="fas fa-exclamation-circle"></i> No assessors found in <?= $company_name ?> to assign.</p>
                           <?php endif; ?>
                           <hr> <?php endif; // End Assign Assessor block ?>


                      <?php // --- Approve/Reject Form --- ?>
                      <?php if (isset($report['status']) && strtolower($report['status']) === 'assessed'): ?>
                           <h4>Final Claim Decision</h4>
                           <p>Review the assessment details above before making a final decision.</p>
                           <form action="approve_reject_action.php" method="POST" class="data-form">
                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? ''); ?>">
                                <input type="hidden" name="report_id" value="<?= htmlspecialchars($report['id']); ?>">

                                <div class="form-group">
                                    <label for="admin_remarks">Decision Remarks (Optional but Recommended)</label>
                                    <textarea id="admin_remarks" name="admin_remarks" rows="4" placeholder="Provide justification for approval or rejection..."></textarea>
                                </div>

                                <div class="approval-actions">
                                    <button type="submit" name="decision" value="approved" class="approve-btn">
                                        <i class="fas fa-check-circle"></i> Approve Claim
                                    </button>
                                    <button type="submit" name="decision" value="rejected" class="reject-btn" onclick="return confirm('Are you absolutely sure you want to REJECT this claim? This action is final.');">
                                        <i class="fas fa-times-circle"></i> Reject Claim
                                    </button>
                                </div>
                           </form>
                      <?php elseif (isset($report['status']) && (strtolower($report['status']) === 'approved' || strtolower($report['status']) === 'rejected')): // Decision already made ?>
                           <h4>Final Decision Recorded</h4>
                            <p style="font-weight: bold;">
                                 This claim has already been processed: <?= getStatusBadge($report['status']) ?>
                            </p>
                      <?php elseif(isset($report['status']) && ($report['status'] === 'pending' || $report['status'] === 'submitted' || $report['status'] === 'under_review')): // Waiting for assessment ?>
                           <p style="color: var(--dark-gray);">Report must be assessed before a final decision can be made.</p>
                      <?php else: // Other statuses ?>
                            <p class="message message-info"><i class="fas fa-info-circle"></i> No actions available for the current report status: <?= getStatusBadge($report['status']) ?></p>
                      <?php endif; // End Approve/Reject status check ?>

                 </section>

            <?php endif; // End if report exists ?>

        </div> </div> <script>
        // Full sidebar toggle JavaScript (Identical to admin view)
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