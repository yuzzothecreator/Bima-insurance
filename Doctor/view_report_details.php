<?php
// doctor/view_report_details.php

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || 
    !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'doctor') {
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php';

// Initialize all variables with defaults
$current_user = [
    'id'        => $_SESSION['user']['id'] ?? 0,
    'full_name' => $_SESSION['user']['full_name'] ?? $_SESSION['user']['username'] ?? 'Doctor',
    'username'  => $_SESSION['user']['username'] ?? 'doctor_user',
    'role'      => $_SESSION['user']['role'] ?? 'doctor',
    'avatar'    => $_SESSION['user']['avatar'] ?? '../assets/images/avatars/default.png'
];

$user_role = $current_user['role'];
$full_name = $current_user['full_name'];
$doctor_id = $current_user['id'];
$report_id = 0;
$report = null;
$documents = [];
$fetch_error = '';

// --- Get Report ID from URL ---
$report_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$report_id || $report_id <= 0) {
    $_SESSION['error_message_details'] = "Invalid Report ID specified.";
    header("Location: view_my_reports.php");
    exit();
}

// --- Fetch Report Details ---
try {
    $sql_report = "SELECT
                   ir.*,
                   u_member.username AS member_username,
                   u_member.full_name AS member_full_name,
                   u_assessor.full_name AS assessor_full_name,
                   da.assessment_notes,
                   da.estimated_cost,
                   da.assessed_at,
                   ca.decision,
                   ca.remarks AS approval_remarks,
                   ca.decision_at,
                   u_approver.full_name AS approver_full_name
               FROM
                   incident_reports ir
               JOIN users u_member ON ir.member_id = u_member.id
               LEFT JOIN users u_assessor ON ir.assigned_assessor_id = u_assessor.id
               LEFT JOIN damage_assessments da ON ir.id = da.report_id
               LEFT JOIN claim_approvals ca ON ir.id = ca.report_id
               LEFT JOIN users u_approver ON ca.approved_by = u_approver.id
               WHERE ir.id = :report_id AND ir.submitted_by_user_id = :doctor_id
               LIMIT 1";

    $stmt_report = $pdo->prepare($sql_report);
    $stmt_report->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_report->bindParam(':doctor_id', $doctor_id, PDO::PARAM_INT);
    $stmt_report->execute();
    $report = $stmt_report->fetch(PDO::FETCH_ASSOC);

    if (!$report) {
        $fetch_error = "Report not found or you do not have permission to view it.";
        error_log("Access Denied: Doctor ID {$doctor_id} attempting to view report ID {$report_id}");
    } else {
        // Fetch Associated Documents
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
    error_log("Doctor View Report Error (Report ID: $report_id, Doctor ID: $doctor_id): " . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Report Details #<?= htmlspecialchars($report_id) ?> | ClaimsPro</title>
    <style>
        /* --- Oxford Interface Theme --- */
        :root {
            --oxford-blue: #002147; --oxford-light-blue: #6fa8dc; --oxford-gold: #ffd700;
            --oxford-white: #f8f8f8; --oxford-gray: #e6e6e6; --oxford-dark: #333;
            --info-blue: #2196F3; --success: #28a745; --danger: #dc3545;
            --pending-bg: #fff3cd; --pending-text: #856404; --review-bg: #cfe2ff;
            --review-text: #0a58ca; --approved-bg: #d1e7dd; --approved-text: #0f5132;
            --rejected-bg: #f8d7da; --rejected-text: #842029;
            --spacing-sm: 0.5rem; --spacing-md: 1rem; --spacing-lg: 1.5rem;
            --radius-sm: 4px; --radius-md: 8px; --radius-lg: 12px;
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.12); --shadow-md: 0 4px 6px rgba(0,0,0,0.1);
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { 
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--oxford-white); color: var(--oxford-dark);
            display: flex; min-height: 100vh; 
        }

        /* --- Sidebar --- */
        .sidebar {
            width: 280px; background: var(--oxford-blue); color: white;
            height: 100vh; position: fixed; display: flex; flex-direction: column;
            box-shadow: var(--shadow-md); transition: width 0.3s ease;
        }
        .sidebar-header { 
            padding: var(--spacing-lg); text-align: center; 
            border-bottom: 1px solid rgba(255,255,255,0.1); 
        }
        .sidebar-header img { max-width: 80%; margin-bottom: var(--spacing-sm); }
        .sidebar-menu { 
            list-style: none; flex-grow: 1; overflow-y: auto; padding: var(--spacing-md) 0; 
        }
        .sidebar-menu a {
            display: flex; align-items: center; padding: var(--spacing-sm) var(--spacing-lg);
            color: rgba(255,255,255,0.8); transition: all 0.2s ease;
        }
        .sidebar-menu a:hover { background: rgba(255,255,255,0.1); color: white; }
        .sidebar-menu a.active {
            background: rgba(255,255,255,0.2); border-left: 4px solid var(--oxford-gold);
            font-weight: 600; color: white;
        }
        .sidebar-menu i { width: 24px; margin-right: var(--spacing-sm); text-align: center; }
        .sidebar-footer { 
            padding: var(--spacing-md); text-align: center; font-size: 0.8rem;
            color: rgba(255,255,255,0.6); border-top: 1px solid rgba(255,255,255,0.1);
        }

        /* --- Main Content --- */
        .main-content {
            margin-left: 280px; width: calc(100% - 280px); padding: var(--spacing-lg);
            transition: margin-left 0.3s ease, width 0.3s ease;
        }
        .header {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: var(--spacing-lg); padding-bottom: var(--spacing-md);
            border-bottom: 1px solid var(--oxford-gray);
        }
        .header h1 { margin: 0; color: var(--oxford-blue); }
        .sidebar-toggle-btn {
            background: none; border: none; color: var(--oxford-blue); font-size: 1.25rem;
            cursor: pointer; padding: var(--spacing-sm); border-radius: var(--radius-sm);
        }
        .user-info { display: flex; align-items: center; gap: var(--spacing-sm); }
        .user-info img { 
            width: 40px; height: 40px; border-radius: 50%; 
            object-fit: cover; border: 2px solid var(--oxford-gray);
        }
        .user-name { font-weight: 600; }
        .user-role { font-size: 0.8rem; color: var(--oxford-dark); }

        /* --- Content --- */
        .content-wrapper {
            background: white; padding: var(--spacing-lg); border-radius: var(--radius-md);
            box-shadow: var(--shadow-sm); margin-bottom: var(--spacing-lg);
        }
        .page-header { 
            margin-bottom: var(--spacing-lg); padding-bottom: var(--spacing-sm);
            border-bottom: 1px solid var(--oxford-gray); display: flex;
            justify-content: space-between; align-items: center;
        }
        .page-header h2 { margin: 0; color: var(--oxford-blue); }
        .back-link { 
            color: var(--info-blue); text-decoration: none; font-weight: 500;
            display: inline-flex; align-items: center;
        }
        .back-link:hover { text-decoration: underline; }
        .back-link i { margin-right: 5px; }

        /* --- Details Sections --- */
        .details-section { margin-bottom: 30px; }
        .details-section h3 { 
            color: var(--oxford-blue); border-bottom: 2px solid var(--oxford-light-blue);
            padding-bottom: 8px; margin-bottom: 15px; font-size: 1.3em;
            display: flex; align-items: center;
        }
        .details-section h3 i { margin-right: 10px; color: var(--oxford-light-blue); }

        .detail-grid { 
            display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 15px 30px;
        }
        .detail-item { margin-bottom: 10px; }
        .detail-item dt { 
            font-weight: 600; color: #555; margin-bottom: 3px; 
            font-size: 0.9em; text-transform: uppercase;
        }
        .detail-item dd { 
            margin-left: 0; font-size: 1rem; color: #333; 
            white-space: pre-wrap; word-wrap: break-word;
        }

        /* --- Status Badges --- */
        .status-badge {
            display: inline-block; padding: 5px 12px; border-radius: 15px;
            font-size: 0.8rem; font-weight: 600; text-transform: capitalize;
            white-space: nowrap; border: 1px solid transparent;
        }
        .status-pending { background: var(--pending-bg); color: var(--pending-text); }
        .status-under_review { background: var(--review-bg); color: var(--review-text); }
        .status-approved { background: var(--approved-bg); color: var(--approved-text); }
        .status-rejected { background: var(--rejected-bg); color: var(--rejected-text); }

        /* --- Documents --- */
        .document-list ul { list-style: none; padding: 0; }
        .document-list li { 
            background: #f9f9f9; border: 1px solid var(--oxford-gray);
            border-radius: 4px; padding: 10px 15px; margin-bottom: 10px;
            display: flex; justify-content: space-between; align-items: center;
            flex-wrap: wrap;
        }
        .document-list .file-info { display: flex; align-items: center; }
        .document-list .file-info i { 
            font-size: 1.5em; margin-right: 15px; color: var(--oxford-light-blue);
        }
        .document-list .file-link { 
            color: var(--oxford-blue); text-decoration: none; font-weight: 500;
        }
        .document-list .file-link:hover { text-decoration: underline; }
        .document-list .file-meta { 
            font-size: 0.85em; color: #666; margin-top: 3px;
        }
        .document-list .download-btn { 
            margin-left: 15px; padding: 5px 10px; font-size: 0.85em;
            background: var(--info-blue); color: white; border-radius: 4px;
            text-decoration: none;
        }

        /* --- Messages --- */
        .error-message-page { 
            color: var(--danger); text-align: center; padding: 30px; 
            font-size: 1.1em;
        }

        /* --- Responsive --- */
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; width: 100%; }
            .header { flex-direction: column; align-items: flex-start; gap: var(--spacing-md); }
            .user-info { align-self: flex-end; }
            .page-header { flex-direction: column; align-items: flex-start; }
            .back-link { margin-top: 10px; }
        }
    </style>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body class="">
    <div class="sidebar">
        <div class="sidebar-header">
            <img src="../assets/images/logo.png" alt="ClaimsPro Logo" onerror="this.style.display='none'">
            <h2>ClaimsPro</h2>
        </div>
        <ul class="sidebar-menu">
            <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
            <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>">
                <i class="fas fa-tachometer-alt"></i> <span>Dashboard</span>
            </a></li>
            <li><a href="../official/submit_report.php">
                <i class="fas fa-file-medical"></i> <span>Submit Report</span>
            </a></li>
            <li><a href="view_my_reports.php" class="<?= ($currentPage == 'view_my_reports.php') ? 'active' : '' ?>">
                <i class="fas fa-notes-medical"></i> <span>My Reports</span>
            </a></li>
            <li class="menu-divider"></li>
            <li><a href="../profile.php">
                <i class="fas fa-user-edit"></i> <span>Profile</span>
            </a></li>
            <li><a href="../help.php">
                <i class="fas fa-question-circle"></i> <span>Help</span>
            </a></li>
            <li><a href="../logout.php">
                <i class="fas fa-sign-out-alt"></i> <span>Logout</span>
            </a></li>
        </ul>
        <div class="sidebar-footer">&copy; <?= date('Y') ?> ClaimsPro</div>
    </div>

    <div class="main-content">
        <div class="header">
            <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h1>Report Details</h1>
            <div class="user-info">
                <img src="<?= htmlspecialchars($current_user['avatar']) ?>" 
                     alt="Doctor Avatar" 
                     onerror="this.src='../assets/images/avatars/default.png'">
                <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                    <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                </div>
            </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>Report #<?= htmlspecialchars($report_id) ?></h2>
                <a href="view_my_reports.php" class="back-link">
                    <i class="fas fa-arrow-left"></i> Back to My Reports
                </a>
            </div>

            <?php if (!empty($fetch_error)): ?>
                <p class="error-message-page"><?= htmlspecialchars($fetch_error) ?></p>
            <?php elseif ($report): ?>
                <!-- Report content sections remain the same as before -->
                <section class="details-section">
                    <h3><i class="fas fa-file-invoice-dollar"></i> Care Cost Report Summary</h3>
                    <div class="detail-grid">
                        <!-- Detail items remain the same -->
                    </div>
                </section>
                <!-- Other sections (Member, Assessment, Decision, Documents) -->
            <?php endif; ?>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggle = document.getElementById('sidebarToggle');
            const body = document.body;
            
            const toggleSidebar = () => {
                body.classList.toggle('sidebar-collapsed');
                localStorage.setItem('sidebarState', 
                    body.classList.contains('sidebar-collapsed') ? 'collapsed' : 'expanded');
            };
            
            if (sidebarToggle) sidebarToggle.addEventListener('click', toggleSidebar);
            
            // Apply saved state
            const savedState = localStorage.getItem('sidebarState');
            const isMobile = window.innerWidth <= 768;
            
            if (!isMobile && savedState === 'collapsed') {
                body.classList.add('sidebar-collapsed');
            }
        });
    </script>
</body>
</html>