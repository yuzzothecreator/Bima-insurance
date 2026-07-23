<?php
// member/view_claim_details.php

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
// Ensure only logged-in users with 'member' role can access
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'member') {
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed

// --- Get Current User Info (Member) ---
$current_user = $_SESSION['user'];
$member_id = $current_user['id']; // Member's own user ID for security check
$full_name = $current_user['full_name'] ?? $current_user['username'] ?? 'Member';
$avatar = $current_user['avatar'] ?? '../assets/images/avatars/default.png'; // Path relative to member/

// --- Get Report ID from URL ---
$report_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$report_id || $report_id <= 0) {
    $_SESSION['message'] = "Invalid Report ID specified.";
    $_SESSION['message_type'] = "error";
    header("Location: dashboard.php"); // Redirect back to member dashboard
    exit();
}

// --- Fetch Report Details (with Security Check) ---
$report = null;
$documents = [];
$fetch_error = '';

try {
    // Fetch Report Details - CRITICAL: Filter by both report ID and logged-in member ID
    $sql_report = "SELECT
                       ir.id, ir.incident_type, ir.status, ir.submitted_at, ir.updated_at, ir.location, ir.description,
                       ir.care_cost_type, ir.care_cost_explanation, -- Doctor specific fields
                       u_submitter.role AS submitter_role, u_submitter.full_name AS submitter_name, -- Submitter Info
                       ic.name AS insurance_company_name, -- Company linked via report
                       da.assessment_notes, da.estimated_cost, da.assessed_at, -- Assessment details
                       u_assessor.full_name AS assessor_name, -- Assessor who did the assessment
                       ca.decision, ca.remarks AS approval_remarks, ca.decision_at, -- Approval details
                       u_approver.full_name AS approver_name -- Admin who approved/rejected
                   FROM
                       incident_reports ir
                   -- Join submitter info
                   JOIN users u_submitter ON ir.submitted_by_user_id = u_submitter.id
                   -- Join company directly linked to report (Option 2)
                   LEFT JOIN insurance_companies ic ON ir.insurance_company_id = ic.id
                   -- Join assessment details and the assessor who performed it
                   LEFT JOIN damage_assessments da ON ir.id = da.report_id
                   LEFT JOIN users u_assessor ON da.assessor_id = u_assessor.id -- Join based on assessment record
                   -- Join approval details and the admin who decided
                   LEFT JOIN claim_approvals ca ON ir.id = ca.report_id
                   LEFT JOIN users u_approver ON ca.approved_by = u_approver.id
                   WHERE
                       ir.id = :report_id
                       AND ir.member_id = :member_id -- *** Ensures member can only see their own reports ***
                   LIMIT 1";

    $stmt_report = $pdo->prepare($sql_report);
    $stmt_report->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_report->bindParam(':member_id', $member_id, PDO::PARAM_INT); // Security Check!
    $stmt_report->execute();
    $report = $stmt_report->fetch(PDO::FETCH_ASSOC);

    // If report not found OR doesn't belong to this member
    if (!$report) {
        $fetch_error = "Claim details not found or you do not have permission to view this record.";
        // Don't log potentially sensitive info like member ID trying to access other reports
    } else {
        // Fetch Associated Documents
        $sql_docs = "SELECT sd.id, sd.file_path, sd.file_type, sd.uploaded_at, u_uploader.username AS uploader_username
                     FROM supporting_documents sd
                     LEFT JOIN users u_uploader ON sd.uploaded_by = u_uploader.id
                     WHERE sd.report_id = :report_id ORDER BY sd.uploaded_at DESC";
        $stmt_docs = $pdo->prepare($sql_docs);
        $stmt_docs->bindParam(':report_id', $report_id, PDO::PARAM_INT);
        $stmt_docs->execute();
        $documents = $stmt_docs->fetchAll(PDO::FETCH_ASSOC);
    }

} catch (PDOException $e) {
    $fetch_error = "Database error retrieving claim details.";
    error_log("Member View Claim Details Error (Report ID: $report_id, Member ID: $member_id): " . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Claim Details #<?= htmlspecialchars($report_id) ?> | ClaimsPro</title>
    <style>
        /* === Internal CSS - Oxford Interface Theme - Organized === */
        /* (Include the FULL CSS block from admin/manage_companies.php or other recent pages) */
        :root { /* Theme variables */
             --oxford-blue: #002147; --oxford-light-blue: #6fa8dc; --oxford-gold: #ffd700;
             --oxford-white: #f8f8f8; --oxford-gray: #e6e6e6; --success-green: #4CAF50;
             --warning-orange: #FF9800; --error-red: #dc3545; --info-blue: #17a2b8;
             --text-color: #343a40; --border-color: #ced4da; --input-bg: #fff;
             --light-gray: #f8f9fa; --medium-gray: #dee2e6; --dark-gray: #6c757d;
             --success-bg: #d4edda; --success-border: #c3e6cb; --success-text: #155724;
             --error-bg: #f8d7da; --error-border: #f5c6cb; --error-text: #721c24;
             --warning-bg: #fff3cd; --warning-border: #ffeeba; --warning-text: #856404;
             --info-bg: #d1ecf1; --info-border: #bee5eb; --info-text: #0c5460;
             --pending-bg: #fff3cd; --pending-text: #856404; --review-bg: #cfe2ff;
             --review-text: #0a58ca; --approved-bg: #d1e7dd; --approved-text: #0f5132;
             --rejected-bg: #f8d7da; --rejected-text: #842029; --assessed-bg: #e2e3e5;
             --assessed-text: #41464b;
             --button-text-color: #fff;
             --font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
             --focus-ring-color: rgba(111, 168, 220, 0.35);
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { font-family: var(--font-family); display: flex; min-height: 100vh; background-color: var(--oxford-white); color: var(--text-color); line-height: 1.6; font-size: 16px; transition: margin-left 0.3s ease; }
        a { color: var(--oxford-blue); text-decoration: none; }
        a:hover { text-decoration: underline; color: var(--oxford-light-blue); }
        h1, h2, h3 { color: var(--oxford-blue); margin-bottom: 0.75em; font-weight: 600; }

        /* --- Include FULL Organized CSS: Layout, Sidebar, Header, Content, Page Header, Messages, --- */
        /* --- Details Sections, Grids, Items, Document List, Status Badges, Responsive --- */
        /* ... (Paste the full CSS block from response #34 or #36 here) ... */
         .sidebar { width: 280px; background-color: var(--oxford-blue); /* ... */ height: 100vh; position: fixed; /* ... */ display: flex; flex-direction: column; }
         .main-content { margin-left: 280px; width: calc(100% - 280px); padding: 30px; /* ... */ }
         .header { /* ... */ }
         .content-wrapper { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); }
         .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; border-bottom: 1px solid var(--medium-gray); padding-bottom: 15px; gap: 15px; }
         .page-header h2 { margin: 0; font-size: 1.7rem; }
         .back-link { color: var(--oxford-blue); text-decoration: none; font-weight: 500; display: inline-flex; align-items: center; }
         .back-link:hover { text-decoration: underline; color: var(--oxford-light-blue); }
         .back-link i { margin-right: 5px; }
         .details-section { margin-bottom: 30px; padding-bottom: 20px; border-bottom: 1px solid var(--medium-gray); }
         .details-section:last-of-type { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
         .details-section h3 { color: var(--oxford-blue); border-bottom: 2px solid var(--oxford-light-blue); padding-bottom: 8px; margin-bottom: 20px; font-size: 1.4em; display: flex; align-items: center; }
         .details-section h3 i { margin-right: 10px; color: var(--oxford-light-blue); width: 20px; text-align: center;}
         .detail-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 15px 30px; }
         .detail-item { margin-bottom: 12px; }
         .detail-item dt { font-weight: 600; color: #555; margin-bottom: 4px; font-size: 0.9em; text-transform: uppercase; }
         .detail-item dd { margin-left: 0; font-size: 1rem; color: var(--text-color); white-space: pre-wrap; word-wrap: break-word; }
         .detail-item dd.status-badge { display: inline-block; }
         .document-list ul { list-style: none; padding: 0; margin-top: 10px;}
         .document-list li { background-color: var(--light-gray); border: 1px solid var(--medium-gray); border-radius: 4px; padding: 10px 15px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; }
         .document-list .file-info { display: flex; align-items: center; }
         .document-list .file-info i { font-size: 1.5em; margin-right: 15px; color: var(--oxford-light-blue); }
         .document-list .file-link { color: var(--oxford-blue); text-decoration: none; font-weight: 500; }
         .document-list .file-link:hover { text-decoration: underline; }
         .document-list .file-meta { font-size: 0.85em; color: var(--dark-gray); margin-top: 3px; }
         .document-list .download-btn { margin-left: 15px; padding: 5px 10px; font-size: 0.85em; background-color: var(--info-blue); color: var(--button-text-color); border-radius: 4px; text-decoration: none; white-space: nowrap; }
         /* Status Badges */
         .status-badge { display: inline-block; padding: 5px 12px; border-radius: 15px; font-size: 0.8rem; font-weight: 600; text-transform: capitalize; white-space: nowrap; border: 1px solid transparent; }
         .status-pending { background-color: var(--pending-bg); color: var(--pending-text); border-color: var(--pending-text); }
         .status-under_review { background-color: var(--review-bg); color: var(--review-text); border-color: var(--review-text); }
         .status-assessed { background-color: var(--assessed-bg); color: var(--assessed-text); border-color: var(--assessed-text); }
         .status-approved { background-color: var(--approved-bg); color: var(--approved-text); border-color: var(--approved-text); }
         .status-rejected { background-color: var(--rejected-bg); color: var(--rejected-text); border-color: var(--rejected-text); }
         .message { padding: 15px 20px; border-radius: 6px; margin-bottom: 25px; font-size: 0.95rem; border: 1px solid transparent; display: flex; align-items: flex-start; }
         .message i { margin-right: 10px; font-size: 1.2em; line-height: 1.4; }
         .message-error { color: var(--error-text); background-color: var(--error-bg); border-color: var(--error-border); }
         .message-success { color: var(--success-text); background-color: var(--success-bg); border-color: var(--success-border); }
         .error-message-page { text-align: center; padding: 30px; }
          /* Include Full Sidebar, Header, Collapsed, Responsive Styles */
          /* ... (Paste from previous approved admin CSS) ... */
         body.sidebar-collapsed .main-content { margin-left: 80px; width: calc(100% - 80px); }
         /* Add other necessary styles */

    </style>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body class=""> 
        
    <div class="main-content">
        <div class="header">
            
             <h1>Claim Details</h1>
             <div class="user-info">
                  <img src="<?= htmlspecialchars($avatar) ?>" alt="Member Avatar" onerror="this.src='../assets/images/avatars/default.png'; this.onerror=null;">
                 <div class="user-details">
                     <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                    
                 </div>
             </div>
         </div>

        <div class="content-wrapper">
            <div class="page-header">
                 <h2>Details for Claim Report #<?= htmlspecialchars($report_id) ?></h2>
                 <a href="dashboard.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
            </div>

            <?php if ($fetch_error): ?>
                <p class="message message-error error-message-page"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($fetch_error) ?></p>

            <?php elseif ($report): ?>

                <section class="details-section">
                    <h3><i class="fas fa-file-alt"></i> Report Summary</h3>
                    <div class="detail-grid">
                         <div class="detail-item"> <dt>Report ID</dt> <dd>#<?= htmlspecialchars($report['id']) ?></dd> </div>
                         <div class="detail-item"> <dt>Status</dt> <dd><span class="status-badge status-<?= htmlspecialchars(str_replace(' ', '_', strtolower($report['status']))) ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $report['status']))) ?></span></dd> </div>
                         <div class="detail-item"> <dt>Type</dt> <dd><?= htmlspecialchars($report['incident_type'] ?? 'N/A') ?></dd> </div>
                         <div class="detail-item"> <dt>Submitted</dt> <dd><?= htmlspecialchars(date('M d, Y H:i A', strtotime($report['submitted_at']))) ?></dd> </div>
                         <div class="detail-item"> <dt>Filed By</dt> <dd><?= htmlspecialchars(ucwords(str_replace('_',' ',$report['submitter_role'] ?? 'N/A')))?></dd> </div>
                         <div class="detail-item"> <dt>Insurance Co.</dt> <dd><?= htmlspecialchars($report['insurance_company_name'] ?? 'N/A') ?></dd> </div>
                         <?php if($report['submitter_role'] !== 'doctor'): // Incident Details ?>
                             <div class="detail-item" style="grid-column: span 3;"> <dt>Incident Location</dt> <dd><?= nl2br(htmlspecialchars($report['location'] ?? 'N/A')) ?></dd> </div>
                             <div class="detail-item" style="grid-column: span 3;"> <dt>Incident Description</dt> <dd><?= nl2br(htmlspecialchars($report['description'] ?? 'N/A')) ?></dd> </div>
                         <?php else: // Doctor Details ?>
                             <div class="detail-item"> <dt>Location of Care</dt> <dd><?= htmlspecialchars($report['location'] ?? 'N/A') ?></dd> </div>
                             <div class="detail-item"> <dt>Cost Type</dt> <dd><?= htmlspecialchars(ucfirst($report['care_cost_type'] ?? 'N/A')) ?></dd> </div>
                             <div class="detail-item" style="grid-column: span 3;"> <dt>Care & Cost Explanation</dt> <dd><?= nl2br(htmlspecialchars($report['care_cost_explanation'] ?? 'N/A')) ?></dd> </div>
                         <?php endif; ?>
                    </div>
                </section>

                <?php if ($report['status'] !== 'pending' && $report['status'] !== 'under_review'): ?>
                    <section class="details-section">
                        <h3><i class="fas fa-clipboard-check"></i> Assessment Details</h3>
                         <div class="detail-grid">
                            <div class="detail-item"> <dt>Assessed By</dt> <dd><?= htmlspecialchars($report['assessor_name'] ?? 'N/A') ?></dd> </div>
                            <div class="detail-item"> <dt>Assessment Date</dt> <dd><?= $report['assessed_at'] ? htmlspecialchars(date('M d, Y H:i A', strtotime($report['assessed_at']))) : 'Pending' ?></dd> </div>
                            <?php /*
                            <div class="detail-item"> <dt>Estimated Cost ($)</dt> <dd><?= $report['estimated_cost'] !== null ? htmlspecialchars(number_format($report['estimated_cost'], 2)) : 'N/A' ?></dd> </div>
                            */ ?>
                            <div class="detail-item" style="grid-column: span 3;"> <dt>Assessor Notes</dt> <dd><?= nl2br(htmlspecialchars($report['assessment_notes'] ?? 'No notes available.')) ?></dd> </div>
                        </div>
                    </section>
                <?php else: ?>
                    <section class="details-section">
                         <h3><i class="fas fa-clipboard-check"></i> Assessment Details</h3>
                         <p style="color: var(--dark-gray);">Assessment is pending or under review.</p>
                     </section>
                <?php endif; ?>

                <?php if ($report['status'] === 'approved' || $report['status'] === 'rejected'): ?>
                 <section class="details-section">
                    <h3><i class="fas fa-gavel"></i> Final Decision</h3>
                    <div class="detail-grid">
                         <div class="detail-item"> <dt>Decision</dt> <dd><span class="status-badge status-<?= htmlspecialchars(strtolower($report['decision'])) ?>"><?= htmlspecialchars(ucfirst($report['decision'])) ?></span></dd> </div>
                         <div class="detail-item"> <dt>Processed By</dt> <dd>System Administrator</dd> </div>
                         <div class="detail-item"> <dt>Decision Date</dt> <dd><?= $report['decision_at'] ? htmlspecialchars(date('M d, Y H:i A', strtotime($report['decision_at']))) : 'N/A' ?></dd> </div>
                          <?php /*
                         <div class="detail-item" style="grid-column: span 3;"> <dt>Remarks</dt> <dd><?= nl2br(htmlspecialchars($report['approval_remarks'] ?? 'No remarks provided.')) ?></dd> </div>
                         */ ?>
                    </div>
                </section>
                <?php endif; ?>


                <section class="details-section document-list">
                    <h3><i class="fas fa-folder-open"></i> Supporting Documents</h3>
                     <?php if (!empty($documents)): ?> <ul> <?php foreach ($documents as $doc): $file_url = '../uploads/' . htmlspecialchars($doc['file_path']); $icon_class = 'fa-solid fa-file'; if (strpos($doc['file_type'], 'image') === 0) $icon_class = 'fa-solid fa-file-image'; if (strpos($doc['file_type'], 'pdf') !== false) $icon_class = 'fa-solid fa-file-pdf'; if (strpos($doc['file_type'], 'word') !== false) $icon_class = 'fa-solid fa-file-word'; ?> <li> <div class="file-info"> <i class="<?= $icon_class ?>"></i> <div> <a href="<?= $file_url ?>" target="_blank" class="file-link"><?= htmlspecialchars(basename($doc['file_path'])) ?></a> <div class="file-meta"> Uploaded: <?= date('M d, Y H:i', strtotime($doc['uploaded_at'])) ?> by <?= htmlspecialchars($doc['uploader_username'] ?? 'System') ?></div> </div> </div> <a href="<?= $file_url ?>" target="_blank" class="download-btn" download><i class="fas fa-download"></i> View</a> </li> <?php endforeach; ?> </ul> <?php else: ?> <p>No supporting documents found for this report.</p> <?php endif; ?>
                </section>

            <?php endif; // End if report exists and belongs to member ?>

        </div> </div> <script>
         // Full sidebar toggle JavaScript
         document.addEventListener('DOMContentLoaded', function() {
             const sidebarToggle = document.getElementById('sidebarToggle');
             // ... (Rest of the toggle and localStorage script) ...
         });
    </script>
</body>
</html>