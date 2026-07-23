<?php
// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
if (!isset($_SESSION['user']) || !isset($_SESSION['user']['role']) || $_SESSION['user']['role'] !== 'admin') {
    header("Location: ../login.php");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed

// --- Get Report ID from URL ---
$report_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$report_id) {
    // Redirect if ID is missing or invalid
    $_SESSION['error_message'] = "Invalid Report ID specified.";
    header("Location: review_claims.php"); // Redirect back to the list
    exit();
}

// --- User Information (for header/sidebar) ---
$current_user = [
    'id'        => $_SESSION['user']['id'] ?? null,
    'full_name' => $_SESSION['user']['full_name'] ?? $_SESSION['user']['username'] ?? 'Admin',
    'username'  => $_SESSION['user']['username'] ?? 'admin_user',
    'role'      => $_SESSION['user']['role'],
    'avatar'    => $_SESSION['user']['avatar'] ?? '../assets/images/avatars/default.png'
];
$admin_id = $current_user['id']; // Get admin ID for logging actions

// --- Variables for Fetched Data ---
$report = null;
$member = null;
$documents = [];
$assessment = null;
$approval = null;
$fetch_error = '';
$post_error = '';
$post_success = '';

// --- Handle Decision Form Submission (POST Request) ---
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_decision'])) {
    $decision = trim($_POST['decision'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');

    // Validate decision
    if (empty($decision) || !in_array($decision, ['approved', 'rejected'])) {
        $post_error = "Please select a valid decision (Approve/Reject).";
    } else {
        // Validate remarks (optional, maybe require for rejection)
        if ($decision === 'rejected' && empty($remarks)) {
            $post_error = "Remarks are required when rejecting a claim.";
        } else {
            // Proceed with database updates within a transaction
            $pdo->beginTransaction();
            try {
                // 1. Insert into claim_approvals
                $sql_insert_approval = "INSERT INTO claim_approvals (report_id, approved_by, decision, remarks, decision_at)
                                        VALUES (:report_id, :approved_by, :decision, :remarks, NOW())";
                $stmt_insert = $pdo->prepare($sql_insert_approval);
                $stmt_insert->execute([
                    ':report_id' => $report_id,
                    ':approved_by' => $admin_id,
                    ':decision' => $decision,
                    ':remarks' => $remarks
                ]);

                // 2. Update status in incident_reports
                $new_status = $decision; // Status matches decision ('approved' or 'rejected')
                $sql_update_report = "UPDATE incident_reports SET status = :new_status WHERE id = :report_id";
                $stmt_update = $pdo->prepare($sql_update_report);
                $stmt_update->execute([
                    ':new_status' => $new_status,
                    ':report_id' => $report_id
                ]);

                // Commit the transaction
                $pdo->commit();
                $post_success = "Claim decision recorded successfully!";

                // Optional: Log action
                // log_system_event($pdo, $admin_id, 'Claim Decision', "Claim ID $report_id decision: $decision");

                // Refresh data after update (or redirect)
                // For simplicity, we'll let the GET request below fetch the updated status

            } catch (PDOException $e) {
                $pdo->rollBack(); // Roll back changes on error
                $post_error = "Database error recording decision: " . $e->getMessage();
                error_log("Claim Decision Error (Report ID: $report_id): " . $e->getMessage());
            }
        }
    }
}


// --- Fetch Data for Display (GET Request or after POST) ---
try {
    // 1. Fetch Incident Report and Member Details
    $sql_report = "SELECT ir.*, u.username as member_username, u.full_name as member_fullname
                   FROM incident_reports ir
                   JOIN users u ON ir.member_id = u.id
                   WHERE ir.id = :report_id";
    $stmt_report = $pdo->prepare($sql_report);
    $stmt_report->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_report->execute();
    $report = $stmt_report->fetch(PDO::FETCH_ASSOC);

    if (!$report) {
        // Report not found, redirect back
        $_SESSION['error_message'] = "Report with ID $report_id not found.";
        header("Location: review_claims.php");
        exit();
    }
    // Store member details separately for clarity
    $member = [
        'id' => $report['member_id'],
        'username' => $report['member_username'],
        'full_name' => $report['member_fullname']
    ];

    // 2. Fetch Supporting Documents
    $sql_docs = "SELECT sd.*, u.username as uploader_username
                 FROM supporting_documents sd
                 JOIN users u ON sd.uploaded_by = u.id
                 WHERE sd.report_id = :report_id
                 ORDER BY sd.uploaded_at DESC";
    $stmt_docs = $pdo->prepare($sql_docs);
    $stmt_docs->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_docs->execute();
    $documents = $stmt_docs->fetchAll(PDO::FETCH_ASSOC);

    // 3. Fetch Latest Damage Assessment (if any)
    $sql_assess = "SELECT da.*, u.full_name as assessor_fullname
                   FROM damage_assessments da
                   JOIN users u ON da.assessor_id = u.id
                   WHERE da.report_id = :report_id
                   ORDER BY da.assessed_at DESC LIMIT 1";
    $stmt_assess = $pdo->prepare($sql_assess);
    $stmt_assess->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_assess->execute();
    $assessment = $stmt_assess->fetch(PDO::FETCH_ASSOC);

    // 4. Fetch Latest Claim Approval/Rejection (if any)
    $sql_approval = "SELECT ca.*, u.full_name as approver_fullname
                     FROM claim_approvals ca
                     JOIN users u ON ca.approved_by = u.id
                     WHERE ca.report_id = :report_id
                     ORDER BY ca.decision_at DESC LIMIT 1";
    $stmt_approval = $pdo->prepare($sql_approval);
    $stmt_approval->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_approval->execute();
    $approval = $stmt_approval->fetch(PDO::FETCH_ASSOC);

    // Update report status based on fetched approval if form wasn't just submitted
     if ($_SERVER["REQUEST_METHOD"] != "POST" && $approval) {
         $report['status'] = $approval['decision'];
     } elseif ($_SERVER["REQUEST_METHOD"] == "POST" && $post_success) {
         // If form submitted successfully, update status directly
         $report['status'] = $decision;
     }


} catch (PDOException $e) {
    $fetch_error = "Error fetching claim details: " . $e->getMessage();
    error_log("View Claim Details Fetch Error (Report ID: $report_id): " . $e->getMessage());
    // Avoid showing partial data, maybe redirect or show only error
}

// Determine if the decision form should be shown
$can_decide = !$approval && in_array($report['status'], ['pending', 'under_review']);

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Claim Details #<?= htmlspecialchars($report_id) ?> - Admin | ClaimsPro</title>
    <style>
        /* --- Base CSS & Layout CSS (Same as review_claims.php) --- */
        :root {
            --oxford-blue: #002147; --oxford-light-blue: #6fa8dc; --oxford-gold: #ffd700;
            --oxford-white: #f8f8f8; --oxford-gray: #e6e6e6; --success-green: #4CAF50;
            --warning-orange: #FF9800; --error-red: #F44336; --info-blue: #2196F3;
            --pending-bg: #fff3cd; --pending-text: #856404; --review-bg: #cfe2ff;
            --review-text: #0a58ca; --approved-bg: #d1e7dd; --approved-text: #0f5132;
            --rejected-bg: #f8d7da; --rejected-text: #842029;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { display: flex; min-height: 100vh; background-color: var(--oxford-white); color: #333; transition: margin-left 0.3s ease; }
        /* --- Sidebar, Header, Toggle CSS (Include from previous files) --- */
        .sidebar { width: 280px; background-color: var(--oxford-blue); color: white; padding: 20px 0; height: 100vh; position: fixed; top: 0; left: 0; transition: width 0.3s ease; box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1); z-index: 1000; display: flex; flex-direction: column; }
        .sidebar-header { padding: 0 20px 20px; border-bottom: 1px solid var(--oxford-light-blue); margin-bottom: 20px; display: flex; align-items: center; flex-shrink: 0; }
        .sidebar-header img { width: 40px; height: 40px; margin-right: 10px; object-fit: cover; background-color: var(--oxford-light-blue); border-radius: 4px; transition: margin 0.3s ease; }
        .sidebar-header h2 { color: var(--oxford-gold); font-size: 1.5rem; white-space: nowrap; overflow: hidden; transition: opacity 0.3s ease; }
        .sidebar-menu { list-style: none; flex-grow: 1; overflow-y: auto; }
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
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 25px; flex-wrap: wrap; border-bottom: 1px solid var(--oxford-gray); padding-bottom: 15px; }
        .page-header h2 { color: var(--oxford-blue); margin: 0; margin-bottom: 10px; }
        .back-link { color: var(--oxford-blue); text-decoration: none; font-weight: 500; }
        .back-link:hover { text-decoration: underline; }
        .back-link i { margin-right: 5px; }

        .detail-section { margin-bottom: 30px; padding-bottom: 20px; border-bottom: 1px dashed var(--oxford-gray); }
        .detail-section:last-child { border-bottom: none; margin-bottom: 0; padding-bottom: 0; }
        .detail-section h3 { color: var(--oxford-blue); margin-bottom: 15px; border-left: 4px solid var(--oxford-gold); padding-left: 10px; font-size: 1.3rem; }
        .detail-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 15px 30px; } /* Grid layout for details */
        .detail-item strong { display: block; color: #555; margin-bottom: 4px; font-size: 0.9rem; }
        .detail-item span, .detail-item p { display: block; color: #333; font-size: 1rem; line-height: 1.5; }
        .detail-item p { white-space: pre-wrap; } /* Preserve line breaks in description/notes */

        /* Document List */
        .document-list { list-style: none; padding: 0; }
        .document-list li { margin-bottom: 10px; padding: 10px; border: 1px solid var(--oxford-gray); border-radius: 4px; background-color: #f8f9fa; display: flex; justify-content: space-between; align-items: center; }
        .document-list a { color: var(--info-blue); text-decoration: none; font-weight: 500; }
        .document-list a:hover { text-decoration: underline; }
        .document-list .doc-icon { margin-right: 10px; font-size: 1.2rem; color: #6c757d; }
        .document-list .doc-meta { font-size: 0.8rem; color: #6c757d; text-align: right; }

        /* Status Badges */
        .status-badge { display: inline-block; padding: 5px 12px; border-radius: 15px; font-size: 0.9rem; font-weight: 600; text-transform: capitalize; white-space: nowrap; }
        .status-pending { background-color: var(--pending-bg); color: var(--pending-text); border: 1px solid var(--pending-text); }
        .status-under_review { background-color: var(--review-bg); color: var(--review-text); border: 1px solid var(--review-text); }
        .status-approved { background-color: var(--approved-bg); color: var(--approved-text); border: 1px solid var(--approved-text); }
        .status-rejected { background-color: var(--rejected-bg); color: var(--rejected-text); border: 1px solid var(--rejected-text); }

        /* Decision Form */
        .decision-form fieldset { border: none; padding: 0; margin: 0; }
        .decision-form legend { font-weight: 600; margin-bottom: 10px; font-size: 1.1rem; color: #333; }
        .decision-form .form-group { margin-bottom: 15px; }
        .decision-form label { display: block; margin-bottom: 5px; font-weight: 500; }
        .decision-form .radio-group label { display: inline-block; margin-right: 20px; font-weight: normal; cursor: pointer; }
        .decision-form .radio-group input[type="radio"] { margin-right: 5px; }
        .decision-form textarea { width: 100%; padding: 10px; border: 1px solid var(--oxford-gray); border-radius: 4px; min-height: 100px; font-size: 1rem; }
        .decision-form .submit-btn { background-color: var(--oxford-blue); color: white; border: none; padding: 12px 25px; border-radius: 6px; font-size: 1rem; font-weight: 500; cursor: pointer; transition: background-color 0.3s ease; }
        .decision-form .submit-btn:hover { background-color: #011a38; }
        .decision-form .submit-btn i { margin-right: 8px; }

        .message { padding: 15px; border-radius: 6px; margin-bottom: 20px; font-size: 0.95rem; }
        .message-error { color: #721c24; background-color: #f8d7da; border: 1px solid #f5c6cb; }
        .message-success { color: #0f5132; background-color: #d1e7dd; border: 1px solid #badbcc; }
        .no-data { color: #6c757d; font-style: italic; }

        /* Responsive */
        /* Add responsive adjustments as needed, similar to previous files */
        @media (max-width: 768px) {
             .main-content { margin-left: 0; width: 100%; } /* Adjust if sidebar is hidden by default */
             body.sidebar-collapsed .main-content { margin-left: 0; width: 100%; }
             .detail-grid { grid-template-columns: 1fr; } /* Stack details */
        }

    </style>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="sidebar">
        <div class="sidebar-header">
            <img src="../assets/images/logo.png" alt="ClaimsPro Logo" onerror="this.style.display='none'; this.onerror=null;">
            <h2>ClaimsPro</h2>
        </div>
        <ul class="sidebar-menu">
            <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
            <li><a href="dashboard.php"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="manage_users.php"><i class="fas fa-users-cog"></i> <span>Manage Users</span></a></li>
            <li><a href="manage_companies.php" class="<?= ($currentPage == 'manage_companies.php') ? 'active' : '' ?>"><i class="fas fa-building"></i> <span>Manage Companies</span></a></li>
            <li><a href="review_claims.php" class="active"><i class="fas fa-check-circle"></i> <span>Review Claims</span></a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
            <li><a href="view_logs.php"><i class="fas fa-clipboard-list"></i> <span>System Logs</span></a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i> <span>Settings</span></a></li>
            <li class="menu-divider"></li>
            <li><a href="profile.php"><i class="fas fa-user"></i> <span>My Profile</span></a></li>
            <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
         <div class="sidebar-footer"> &copy; <?= date('Y') ?> ClaimsPro Inc. </div>
    </div>

    <div class="main-content">
        <div class="header">
            <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
            <h1>Admin Panel</h1>
            <div class="user-info">
                <img src="<?= htmlspecialchars($current_user['avatar']) ?>" alt="Admin Avatar" onerror="this.src='../assets/images/avatars/default.png'; this.onerror=null;">
                <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($current_user['full_name']) ?></span>
                    <span class="user-role"><?= htmlspecialchars(ucfirst($current_user['role'])) ?></span>
                </div>
            </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>Claim Details #<?= htmlspecialchars($report_id) ?></h2>
                <a href="review_claims.php" class="back-link"><i class="fas fa-arrow-left"></i> Back to Claims List</a>
            </div>

            <?php if ($fetch_error): ?>
                <p class="message message-error"><?= htmlspecialchars($fetch_error) ?></p>
            <?php elseif (!$report): ?>
                 <p class="message message-error">Claim details could not be loaded.</p>
            <?php else: ?>
                 <?php if ($post_error): ?>
                    <p class="message message-error"><?= htmlspecialchars($post_error) ?></p>
                 <?php endif; ?>
                 <?php if ($post_success): ?>
                    <p class="message message-success"><?= htmlspecialchars($post_success) ?></p>
                 <?php endif; ?>

                <section class="detail-section">
                    <h3><i class="fas fa-file-alt"></i> Incident Report Details</h3>
                    <div class="detail-grid">
                        <div class="detail-item"><strong>Report ID:</strong> <span>#<?= htmlspecialchars($report['id']) ?></span></div>
                        <div class="detail-item"><strong>Status:</strong>
                            <span class="status-badge status-<?= htmlspecialchars(str_replace(' ', '_', strtolower($report['status']))) ?>">
                                <?= htmlspecialchars(ucwords(str_replace('_', ' ', $report['status']))) ?>
                            </span>
                        </div>
                        <div class="detail-item"><strong>Incident Type:</strong> <span><?= htmlspecialchars($report['incident_type']) ?></span></div>
                        <div class="detail-item"><strong>Submitted At:</strong> <span><?= htmlspecialchars(date('M d, Y H:i', strtotime($report['submitted_at']))) ?></span></div>
                        <div class="detail-item" style="grid-column: 1 / -1;"><strong>Location:</strong> <span><?= htmlspecialchars($report['location']) ?></span></div>
                        <div class="detail-item" style="grid-column: 1 / -1;"><strong>Description:</strong> <p><?= nl2br(htmlspecialchars($report['description'])) ?></p></div>
                    </div>
                </section>

                <section class="detail-section">
                    <h3><i class="fas fa-user"></i> Member Information</h3>
                     <div class="detail-grid">
                        <div class="detail-item"><strong>Member ID:</strong> <span><?= htmlspecialchars($member['id']) ?></span></div>
                        <div class="detail-item"><strong>Full Name:</strong> <span><?= htmlspecialchars($member['full_name']) ?></span></div>
                        <div class="detail-item"><strong>Username:</strong> <span><?= htmlspecialchars($member['username']) ?></span></div>
                        </div>
                </section>

                <section class="detail-section">
                    <h3><i class="fas fa-folder-open"></i> Supporting Documents</h3>
                    <?php if (empty($documents)): ?>
                        <p class="no-data">No supporting documents uploaded for this report.</p>
                    <?php else: ?>
                        <ul class="document-list">
                            <?php foreach ($documents as $doc): ?>
                                <li>
                                    <div>
                                        <i class="fas fa-file-alt doc-icon"></i>
                                        <a href="../<?= htmlspecialchars($doc['file_path']) ?>" target="_blank">
                                            <?= htmlspecialchars(basename($doc['file_path'])) ?>
                                        </a>
                                        (<?= htmlspecialchars($doc['file_type']) ?>)
                                    </div>
                                    <span class="doc-meta">
                                        Uploaded by <?= htmlspecialchars($doc['uploader_username']) ?> on <?= htmlspecialchars(date('M d, Y H:i', strtotime($doc['uploaded_at']))) ?>
                                    </span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section class="detail-section">
                    <h3><i class="fas fa-clipboard-check"></i> Damage Assessment</h3>
                    <?php if (!$assessment): ?>
                        <p class="no-data">No damage assessment has been submitted for this report yet.</p>
                    <?php else: ?>
                         <div class="detail-grid">
                            <div class="detail-item"><strong>Assessed By:</strong> <span><?= htmlspecialchars($assessment['assessor_fullname']) ?></span></div>
                            <div class="detail-item"><strong>Assessed At:</strong> <span><?= htmlspecialchars(date('M d, Y H:i', strtotime($assessment['assessed_at']))) ?></span></div>
                            <div class="detail-item"><strong>Estimated Cost:</strong> <span>$<?= htmlspecialchars(number_format($assessment['estimated_cost'], 2)) ?></span></div>
                             <div class="detail-item" style="grid-column: 1 / -1;"><strong>Assessment Notes:</strong> <p><?= nl2br(htmlspecialchars($assessment['assessment_notes'])) ?></p></div>
                        </div>
                    <?php endif; ?>
                </section>

                 <section class="detail-section">
                    <h3><i class="fas fa-gavel"></i> Claim Decision</h3>
                    <?php if ($approval): // Decision already made ?>
                        <div class="detail-grid">
                             <div class="detail-item"><strong>Decision:</strong>
                                <span class="status-badge status-<?= htmlspecialchars($approval['decision']) ?>">
                                    <?= htmlspecialchars(ucfirst($approval['decision'])) ?>
                                </span>
                            </div>
                            <div class="detail-item"><strong>Decided By:</strong> <span><?= htmlspecialchars($approval['approver_fullname']) ?></span></div>
                            <div class="detail-item"><strong>Decision Date:</strong> <span><?= htmlspecialchars(date('M d, Y H:i', strtotime($approval['decision_at']))) ?></span></div>
                             <div class="detail-item" style="grid-column: 1 / -1;"><strong>Remarks:</strong> <p><?= nl2br(htmlspecialchars($approval['remarks'])) ?></p></div>
                        </div>
                    <?php elseif ($can_decide): // No decision yet, show form ?>
                        <form action="view_claim_details.php?id=<?= htmlspecialchars($report_id) ?>" method="POST" class="decision-form">
                            <fieldset>
                                <legend>Make a Decision</legend>
                                <div class="form-group radio-group">
                                    <label>
                                        <input type="radio" name="decision" value="approved" required> Approve
                                    </label>
                                    <label>
                                        <input type="radio" name="decision" value="rejected" required> Reject
                                    </label>
                                </div>
                                <div class="form-group">
                                    <label for="remarks">Remarks (Required if rejecting):</label>
                                    <textarea id="remarks" name="remarks" rows="4"></textarea>
                                </div>
                                <button type="submit" name="submit_decision" class="submit-btn">
                                    <i class="fas fa-check"></i> Submit Decision
                                </button>
                            </fieldset>
                        </form>
                     <?php else: // Cannot decide (e.g., status already approved/rejected but no approval record somehow) ?>
                         <p class="no-data">A decision cannot be made at this time (Status: <?= htmlspecialchars($report['status']) ?>).</p>
                    <?php endif; ?>
                </section>

            <?php endif; // End check for $report ?>

        </div> </div> <script>
        // Same toggle script as before
        document.addEventListener('DOMContentLoaded', function() { /* ... */ });
        // Add the full toggle script here from previous examples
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
