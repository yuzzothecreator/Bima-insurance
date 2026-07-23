<?php
// local_gov/view_report_details.php

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and SPECIFIC Role Check ---
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'local_gov') {
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed

// --- Get Current User Info ---
$current_user = $_SESSION['user'];
$lg_leader_id = $current_user['id']; // Local Government Leader's ID
$full_name = $current_user['full_name'] ?? $current_user['username'] ?? 'Leader';
$user_role = $current_user['role'] ?? 'local_gov'; // Added this line to fix the undefined variable error
$avatar = $current_user['avatar'] ?? '../assets/images/avatars/default.png'; // Use this

// --- Get Report ID from URL ---
$report_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$report_id || $report_id <= 0) {
    $_SESSION['error_message_details'] = "Invalid Report ID specified.";
    header("Location: view_my_reports.php"); // Redirect back to the list in local_gov/ folder
    exit();
}

// --- Fetch Report Details ---
$report = null;
$documents = [];
$fetch_error = '';

try {
    // ** Fetch Main Report Data - Verify this LG Leader submitted this report & JOIN Company **
    $sql_report = "SELECT
                       ir.*, -- Select all columns from incident_reports
                       u_member.username AS member_username,
                       u_member.full_name AS member_full_name,
                       u_assessor.full_name AS assessor_full_name,
                       da.assessment_notes,
                       da.estimated_cost,
                       da.assessed_at,
                       ca.decision,
                       ca.remarks AS approval_remarks,
                       ca.decision_at,
                       u_approver.full_name AS approver_full_name,
                       ic.name AS insurance_company_name -- Get Company Name directly from report link
                   FROM
                       incident_reports ir
                   JOIN users u_member ON ir.member_id = u_member.id
                   -- Ensure the report belongs to THIS LG Leader
                   WHERE ir.id = :report_id AND ir.submitted_by_user_id = :lg_leader_id
                   -- LEFT JOINs for optional related data
                   LEFT JOIN users u_assessor ON ir.assigned_assessor_id = u_assessor.id
                   LEFT JOIN damage_assessments da ON ir.id = da.report_id
                   LEFT JOIN claim_approvals ca ON ir.id = ca.report_id
                   LEFT JOIN users u_approver ON ca.approved_by = u_approver.id
                   LEFT JOIN insurance_companies ic ON ir.insurance_company_id = ic.id -- Join Insurance Company
                   LIMIT 1";

    $stmt_report = $pdo->prepare($sql_report);
    $stmt_report->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_report->bindParam(':lg_leader_id', $lg_leader_id, PDO::PARAM_INT); // Security Check!
    $stmt_report->execute();
    $report = $stmt_report->fetch(PDO::FETCH_ASSOC);

    // If report not found or doesn't belong to this leader
    if (!$report) {
        $fetch_error = "Report not found or you do not have permission to view it.";
        error_log("Access Denied/Not Found: LG Leader ID {$lg_leader_id} attempting to view report ID {$report_id}");
    } else {
        // ** Fetch Associated Documents **
        $sql_docs = "SELECT sd.id, sd.file_path, sd.file_type, sd.uploaded_at, u_uploader.username AS uploader_username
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
    $fetch_error = "Database error retrieving report details.";
    error_log("Local Gov View Report Details Error (Report ID: $report_id, Leader ID: $lg_leader_id): " . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Details #<?= htmlspecialchars($report_id) ?> | ClaimsPro</title>
    <style>
        /* --- Internal CSS - Oxford Interface Theme --- */
        :root {
            --oxford-blue: #002147; --oxford-light-blue: #6fa8dc; --oxford-gold: #ffd700;
            --oxford-white: #f8f8f8; --oxford-gray: #e6e6e6; --info-blue: #2196F3;
            --pending-bg: #fff3cd; --pending-text: #856404; --review-bg: #cfe2ff;
            --review-text: #0a58ca; --approved-bg: #d1e7dd; --approved-text: #0f5132;
            --rejected-bg: #f8d7da; --rejected-text: #842029; --assessed-bg: #e2e3e5;
            --assessed-text: #41464b; --error-red: #F44336; --success-green: #4CAF50;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { display: flex; min-height: 100vh; background-color: var(--oxford-white); color: #333; transition: margin-left 0.3s ease; }
        
        /* Sidebar Styles */
        .sidebar { width: 280px; background-color: var(--oxford-blue); height: 100vh; position: fixed; left: 0; top: 0; overflow-y: auto; display: flex; flex-direction: column; z-index: 1000; }
        .sidebar-header { padding: 20px; background-color: rgba(0, 0, 0, 0.1); display: flex; align-items: center; }
        .sidebar-header img { width: 40px; height: 40px; margin-right: 10px; }
        .sidebar-header h2 { color: white; font-size: 1.2rem; margin: 0; }
        .sidebar-menu { flex: 1; padding: 15px 0; }
        .sidebar-menu li { list-style: none; }
        .sidebar-menu a { display: flex; align-items: center; padding: 12px 20px; color: rgba(255, 255, 255, 0.8); text-decoration: none; transition: all 0.3s; }
        .sidebar-menu a:hover, .sidebar-menu a.active { background-color: rgba(255, 255, 255, 0.1); color: white; }
        .sidebar-menu a i { margin-right: 10px; width: 20px; text-align: center; }
        .sidebar-menu .menu-divider { height: 1px; background-color: rgba(255, 255, 255, 0.1); margin: 15px 0; }
        .sidebar-footer { padding: 15px 20px; color: rgba(255, 255, 255, 0.6); font-size: 0.8rem; text-align: center; }
        
        /* Main Content Styles */
        .main-content { margin-left: 280px; width: calc(100% - 280px); padding: 30px; transition: margin-left 0.3s ease; }
        body.sidebar-collapsed .sidebar { width: 80px; }
        body.sidebar-collapsed .sidebar-header h2, 
        body.sidebar-collapsed .sidebar-menu span { display: none; }
        body.sidebar-collapsed .sidebar-menu a { justify-content: center; }
        body.sidebar-collapsed .sidebar-menu i { margin-right: 0; font-size: 1.2rem; }
        body.sidebar-collapsed .main-content { margin-left: 80px; width: calc(100% - 80px); }
        
        /* Header Styles */
        .header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; padding-bottom: 15px; border-bottom: 1px solid var(--oxford-gray); }
        .header h1 { font-size: 1.8rem; color: var(--oxford-blue); margin: 0; }
        .sidebar-toggle-btn { background: none; border: none; font-size: 1.2rem; cursor: pointer; color: var(--oxford-blue); padding: 5px 10px; }
        .user-info { display: flex; align-items: center; }
        .user-info img { width: 40px; height: 40px; border-radius: 50%; margin-right: 10px; object-fit: cover; }
        .user-details { display: flex; flex-direction: column; }
        .user-name { font-weight: 600; }
        .user-role { font-size: 0.8rem; color: #666; }
        
        /* Content Wrapper */
        .content-wrapper { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); }
        .page-header { margin-bottom: 25px; border-bottom: 1px solid var(--oxford-gray); padding-bottom: 15px; display: flex; justify-content: space-between; align-items: center; }
        .page-header h2 { color: var(--oxford-blue); margin: 0; font-size: 1.6em; }
        .back-link { display: inline-block; color: var(--info-blue); text-decoration: none; font-weight: 500; }
        .back-link:hover { text-decoration: underline; }
        .back-link i { margin-right: 5px; }
        
        /* Details Sections */
        .details-section { margin-bottom: 30px; }
        .details-section h3 { color: var(--oxford-blue); border-bottom: 2px solid var(--oxford-light-blue); padding-bottom: 8px; margin-bottom: 15px; font-size: 1.3em; display: flex; align-items: center; }
        .details-section h3 i { margin-right: 10px; color: var(--oxford-light-blue); }
        .detail-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px 30px; }
        .detail-item { margin-bottom: 10px; }
        .detail-item dt { font-weight: 600; color: #555; margin-bottom: 3px; font-size: 0.9em; text-transform: uppercase; }
        .detail-item dd { margin-left: 0; font-size: 1rem; color: #333; white-space: pre-wrap; word-wrap: break-word; }
        .detail-item dd.status-badge { display: inline-block; }
        
        /* Document List */
        .document-list ul { list-style: none; padding: 0; }
        .document-list li { background-color: #f9f9f9; border: 1px solid var(--oxford-gray); border-radius: 4px; padding: 10px 15px; margin-bottom: 10px; display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; }
        .document-list .file-info { display: flex; align-items: center; }
        .document-list .file-info i { font-size: 1.5em; margin-right: 15px; color: var(--oxford-light-blue); }
        .document-list .file-link { color: var(--oxford-blue); text-decoration: none; font-weight: 500; }
        .document-list .file-link:hover { text-decoration: underline; }
        .document-list .file-meta { font-size: 0.85em; color: #666; margin-top: 3px; }
        .document-list .download-btn { margin-left: 15px; padding: 5px 10px; font-size: 0.85em; background-color: var(--info-blue); color: white; border-radius: 4px; text-decoration: none; }
        .document-list .download-btn:hover { background-color: #0d8bf2; }
        
        /* Status Badges */
        .status-badge { display: inline-block; padding: 5px 12px; border-radius: 15px; font-size: 0.8rem; font-weight: 600; text-transform: capitalize; white-space: nowrap; border: 1px solid transparent; }
        .status-pending { background-color: var(--pending-bg); color: var(--pending-text); border-color: var(--pending-text); }
        .status-under_review { background-color: var(--review-bg); color: var(--review-text); border-color: var(--review-text); }
        .status-assessed { background-color: var(--assessed-bg); color: var(--assessed-text); border-color: var(--assessed-text); }
        .status-approved { background-color: var(--approved-bg); color: var(--approved-text); border-color: var(--approved-text); }
        .status-rejected { background-color: var(--rejected-bg); color: var(--rejected-text); border-color: var(--rejected-text); }
        
        /* Error Message */
        .error-message-page { color: var(--error-red); text-align: center; padding: 30px; font-size: 1.1em; }
        
        /* Responsive Adjustments */
        @media (max-width: 768px) {
            .sidebar { width: 80px; }
            .sidebar-header h2, .sidebar-menu span { display: none; }
            .sidebar-menu a { justify-content: center; }
            .sidebar-menu i { margin-right: 0; font-size: 1.2rem; }
            .main-content { margin-left: 80px; width: calc(100% - 80px); padding: 15px; }
            .header { flex-direction: column; align-items: flex-start; }
            .user-info { margin-top: 10px; }
            .detail-grid { grid-template-columns: 1fr; }
        }
    </style>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body class="">
    <div class="sidebar">
        <div class="sidebar-header">
            <img src="../assets/images/logo.png" alt="ClaimsPro Logo" onerror="this.style.display='none'; this.onerror=null;">
            <h2>ClaimsPro</h2>
        </div>
        <ul class="sidebar-menu">
            <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
            <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="../official/submit_report.php"><i class="fas fa-landmark"></i> <span>Submit New Report</span></a></li>
            <li><a href="view_my_reports.php" class="<?= ($currentPage == 'view_my_reports.php' || $currentPage == 'view_report_details.php') ? 'active' : '' ?>"><i class="fas fa-folder-open"></i> <span>View My Reports</span></a></li>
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
            <h1>Report Details</h1>
            <div class="user-info">
                <img src="<?= htmlspecialchars($avatar) ?>" alt="LG Leader Avatar" onerror="this.src='../assets/images/avatars/default.png'; this.onerror=null;">
                <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                    <span class="user-role"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $user_role))) ?></span>
                </div>
            </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>Incident Report #<?= htmlspecialchars($report_id) ?></h2>
                <a href="view_my_reports.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to My Reports List</a>
            </div>

            <?php if ($fetch_error): ?>
                <p class="error-message-page"><?= htmlspecialchars($fetch_error) ?></p>

            <?php elseif ($report): // Display details only if report found and belongs to this leader ?>

                <section class="details-section">
                    <h3><i class="fas fa-file-alt"></i> Incident Report Summary</h3>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <dt>Report ID</dt>
                            <dd>#<?= htmlspecialchars($report['id']) ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Current Status</dt>
                            <dd><span class="status-badge status-<?= htmlspecialchars(str_replace(' ', '_', strtolower($report['status']))) ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $report['status']))) ?></span></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Incident Type</dt>
                            <dd><?= htmlspecialchars($report['incident_type'] ?? 'N/A') ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Submitted On</dt>
                            <dd><?= htmlspecialchars(date('M d, Y H:i A', strtotime($report['submitted_at']))) ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Last Updated</dt>
                            <dd><?= htmlspecialchars(date('M d, Y H:i A', strtotime($report['updated_at']))) ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Associated Insurance Co.</dt>
                            <dd><?= htmlspecialchars($report['insurance_company_name'] ?? 'N/A') ?></dd>
                        </div>
                        <div class="detail-item" style="grid-column: span 2;">
                            <dt>Incident Location</dt>
                            <dd><?= nl2br(htmlspecialchars($report['location'] ?? 'N/A')) ?></dd>
                        </div>
                        <div class="detail-item" style="grid-column: span 2;">
                            <dt>Incident Description</dt>
                            <dd><?= nl2br(htmlspecialchars($report['description'] ?? 'N/A')) // Local Gov description ?></dd>
                        </div>
                    </div>
                </section>

                <section class="details-section">
                    <h3><i class="fas fa-user"></i> Member Involved</h3>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <dt>Member ID</dt>
                            <dd><?= htmlspecialchars($report['member_id']) ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Member Username</dt>
                            <dd><?= htmlspecialchars($report['member_username'] ?? 'N/A') ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Member Full Name</dt>
                            <dd><?= htmlspecialchars($report['member_full_name'] ?? 'N/A') ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Submitted Cover Note</dt>
                            <dd><?= htmlspecialchars($report['customer_cover_note'] ?? 'N/A') ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Submitted Contact Email</dt>
                            <dd><?= htmlspecialchars($report['customer_email'] ?? 'N/A') ?></dd>
                        </div>
                    </div>
                </section>

                <?php if ($report['assessor_full_name'] || $report['assessment_notes'] || $report['estimated_cost']): ?>
                <section class="details-section">
                    <h3><i class="fas fa-clipboard-check"></i> Assessment Details</h3>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <dt>Assigned Assessor</dt>
                            <dd><?= htmlspecialchars($report['assessor_full_name'] ?? 'N/A') ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Assessment Date</dt>
                            <dd><?= $report['assessed_at'] ? htmlspecialchars(date('M d, Y H:i A', strtotime($report['assessed_at']))) : 'Pending' ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Estimated Cost</dt>
                            <dd><?= $report['estimated_cost'] !== null ? '$' . htmlspecialchars(number_format($report['estimated_cost'], 2)) : 'N/A' ?></dd>
                        </div>
                        <div class="detail-item" style="grid-column: span 2;">
                            <dt>Assessor Notes</dt>
                            <dd><?= nl2br(htmlspecialchars($report['assessment_notes'] ?? 'No notes available.')) ?></dd>
                        </div>
                    </div>
                </section>
                <?php endif; ?>

                <?php if ($report['decision']): ?>
                <section class="details-section">
                    <h3><i class="fas fa-gavel"></i> Final Decision</h3>
                    <div class="detail-grid">
                        <div class="detail-item">
                            <dt>Decision</dt>
                            <dd><span class="status-badge status-<?= htmlspecialchars(strtolower($report['decision'])) ?>"><?= htmlspecialchars(ucfirst($report['decision'])) ?></span></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Processed By</dt>
                            <dd><?= htmlspecialchars($report['approver_full_name'] ?? 'N/A') ?></dd>
                        </div>
                        <div class="detail-item">
                            <dt>Decision Date</dt>
                            <dd><?= $report['decision_at'] ? htmlspecialchars(date('M d, Y H:i A', strtotime($report['decision_at']))) : 'N/A' ?></dd>
                        </div>
                        <div class="detail-item" style="grid-column: span 2;">
                            <dt>Admin Remarks</dt>
                            <dd><?= nl2br(htmlspecialchars($report['approval_remarks'] ?? 'No remarks provided.')) ?></dd>
                        </div>
                    </div>
                </section>
                <?php endif; ?>

                <section class="details-section document-list">
                    <h3><i class="fas fa-folder-open"></i> Supporting Documents</h3>
                    <?php if (!empty($documents)): ?>
                        <ul>
                            <?php foreach ($documents as $doc):
                                // *** IMPORTANT: Adjust path construction as needed ***
                                $file_url = '../uploads/' . htmlspecialchars($doc['file_path']);

                                $icon_class = 'fa-solid fa-file'; // Default icon logic...
                                if (strpos($doc['file_type'], 'image') === 0) $icon_class = 'fa-solid fa-file-image';
                                if (strpos($doc['file_type'], 'pdf') !== false) $icon_class = 'fa-solid fa-file-pdf';
                                if (strpos($doc['file_type'], 'word') !== false) $icon_class = 'fa-solid fa-file-word';
                            ?>
                            <li>
                                <div class="file-info">
                                    <i class="<?= $icon_class ?>"></i>
                                    <div>
                                        <a href="<?= $file_url ?>" target="_blank" class="file-link"><?= htmlspecialchars(basename($doc['file_path'])) ?></a>
                                        <div class="file-meta">
                                            Uploaded: <?= htmlspecialchars(date('M d, Y H:i', strtotime($doc['uploaded_at']))) ?>
                                            <?php if(!empty($doc['uploader_username'])): ?>
                                                by <?= htmlspecialchars($doc['uploader_username']) ?>
                                            <?php endif; ?>
                                            (<?= htmlspecialchars($doc['file_type']) ?>)
                                        </div>
                                    </div>
                                </div>
                                <a href="<?= $file_url ?>" target="_blank" class="download-btn" download><i class="fas fa-download"></i> View/Download</a>
                            </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <p>No supporting documents were uploaded for this report.</p>
                    <?php endif; ?>
                </section>

            <?php endif; // End if report exists and belongs to leader ?>

        </div>
    </div>
    
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Sidebar toggle functionality
            const sidebarToggle = document.getElementById('sidebarToggle');
            const body = document.body;
            
            sidebarToggle.addEventListener('click', function() {
                body.classList.toggle('sidebar-collapsed');
                
                // Save preference in localStorage
                const isCollapsed = body.classList.contains('sidebar-collapsed');
                localStorage.setItem('sidebarCollapsed', isCollapsed);
            });
            
            // Check for saved preference
            if (localStorage.getItem('sidebarCollapsed') === 'true') {
                body.classList.add('sidebar-collapsed');
            }
        });
    </script>
</body>
</html>