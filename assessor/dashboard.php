<?php
// assessor/dashboard.php - FINAL VERSION with full internal CSS and toggle JS

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and SPECIFIC Role Check ---
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'assessor') {
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed

// --- User Information (Assessor) ---
$current_user = $_SESSION['user'];
$assessor_id = $current_user['id'];
$user_role = $current_user['role'];
$full_name = $current_user['full_name'] ?? $current_user['username'] ?? 'Assessor';
$avatar = $current_user['avatar'] ?? '../assets/images/avatars/default.png';

// --- Fetch Reports Assigned to this Assessor (Under Review or Assessed) ---
$assigned_reports = [];
$fetch_error = '';
try {
    $sql = "SELECT
                ir.id, ir.incident_type, ir.status, ir.submitted_at, ir.updated_at,
                u_member.username AS member_username,
                u_submitter.username AS submitter_username,
                u_submitter.role AS submitter_role,
                ic.name AS insurance_company_name
            FROM
                incident_reports ir
            JOIN users u_member ON ir.member_id = u_member.id
            JOIN users u_submitter ON ir.submitted_by_user_id = u_submitter.id
            LEFT JOIN insurance_companies ic ON ir.insurance_company_id = ic.id
            WHERE
                ir.assigned_assessor_id = :assessor_id
                AND ir.status IN ('under_review', 'assessed') -- Show reports needing or having assessment
            ORDER BY
                CASE ir.status
                    WHEN 'under_review' THEN 1
                    WHEN 'assessed' THEN 2
                    ELSE 3
                END ASC,
                ir.updated_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':assessor_id', $assessor_id, PDO::PARAM_INT);
    $stmt->execute();
    $assigned_reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $fetch_error = "Database error fetching assigned reports.";
    error_log("Assessor Dashboard Fetch Error (Assessor ID: $assessor_id): " . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assessor Dashboard - <?= htmlspecialchars($full_name) ?> | ClaimsPro</title>
    <style>
        /* === Internal CSS - Oxford Interface Theme - Organized & Complete === */

        /* 1. Variables & Base Reset */
        :root {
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
             --form-container-bg: #fdfdff;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { font-family: var(--font-family); display: flex; min-height: 100vh; background-color: var(--oxford-white); color: var(--text-color); line-height: 1.6; font-size: 16px; transition: margin-left 0.3s ease-in-out; }
        a { color: var(--oxford-blue); text-decoration: none; }
        a:hover { text-decoration: underline; color: var(--oxford-light-blue); }
        h1, h2, h3 { color: var(--oxford-blue); margin-bottom: 0.75em; font-weight: 600; }

        /* 2. Layout Structure */
        .sidebar { width: 280px; background-color: var(--oxford-blue); color: var(--oxford-white); padding: 0; height: 100vh; position: fixed; top: 0; left: 0; transition: width 0.3s ease-in-out; box-shadow: 3px 0px 15px rgba(0, 0, 0, 0.15); z-index: 1000; display: flex; flex-direction: column; }
        .main-content { margin-left: 280px; width: calc(100% - 280px); padding: 30px; transition: margin-left 0.3s ease-in-out, width 0.3s ease-in-out; flex-grow: 1; }
        .header { display: flex; align-items: center; padding: 15px 25px; background-color: var(--white-color); box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); margin-bottom: 30px; border-radius: 8px; flex-wrap: wrap; }
        .content-wrapper { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); }

        /* 3. Sidebar Components */
        .sidebar-header { padding: 20px 25px; display: flex; align-items: center; gap: 12px; border-bottom: 1px solid rgba(255, 255, 255, 0.1); flex-shrink: 0; background-color: rgba(0, 0, 0, 0.1); }
        .sidebar-header img { width: 38px; height: 38px; object-fit: contain; border-radius: 4px; }
        .sidebar-header h2 { color: var(--oxford-gold); font-size: 1.4rem; margin: 0; white-space: nowrap; overflow: hidden; transition: opacity 0.2s ease-in-out; }
        .sidebar-menu { list-style: none; flex-grow: 1; overflow-y: auto; padding: 15px 0; margin: 0;}
        .sidebar-menu::-webkit-scrollbar { width: 6px; } .sidebar-menu::-webkit-scrollbar-track { background: rgba(0,0,0,0.1); } .sidebar-menu::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.2); border-radius: 3px;} .sidebar-menu::-webkit-scrollbar-thumb:hover { background: rgba(255,255,255,0.3); }
        .sidebar-menu li { list-style: none; margin: 3px 0; }
        .sidebar-menu a { display: flex; align-items: center; padding: 12px 25px; color: rgba(255, 255, 255, 0.85); text-decoration: none; border-left: 5px solid transparent; transition: all 0.25s ease-in-out; white-space: nowrap; overflow: hidden; gap: 15px; font-size: 0.95rem; }
        .sidebar-menu a i { width: 22px; min-width: 22px; text-align: center; font-size: 1.05rem; transition: margin 0.3s ease-in-out; color: var(--oxford-light-blue); flex-shrink: 0; }
        .sidebar-menu a span { flex-grow: 1; transition: opacity 0.2s ease-in-out; }
        .sidebar-menu a:hover { background-color: rgba(255, 255, 255, 0.1); color: #ffffff; border-left-color: var(--oxford-gold); padding-left: 30px; }
        .sidebar-menu a:hover i { color: var(--oxford-gold); }
        .sidebar-menu a.active { background-color: rgba(255, 255, 255, 0.15); color: #ffffff; border-left-color: var(--oxford-gold); font-weight: 600; box-shadow: inset 5px 0px 10px -5px rgba(0,0,0,0.2); }
        .sidebar-menu a.active i { color: var(--oxford-gold); }
        .menu-divider { height: 1px; background-color: rgba(255, 255, 255, 0.1); margin: 15px 25px; border: none; }
        .sidebar-footer { padding: 20px 15px; font-size: 0.8rem; color: rgba(255, 255, 255, 0.6); text-align: center; border-top: 1px solid rgba(255, 255, 255, 0.1); flex-shrink: 0; white-space: nowrap; overflow: hidden; transition: opacity 0.2s ease-in-out; }

        /* 4. Header Components */
        .sidebar-toggle-btn { background: none; border: none; color: var(--oxford-blue); font-size: 1.5rem; cursor: pointer; padding: 5px 10px; margin-right: 15px; line-height: 1; display: block; /* Show by default, hide in media query */ }
        .sidebar-toggle-btn:hover { color: var(--oxford-light-blue); }
        .header h1 { color: var(--oxford-blue); font-size: 1.8rem; flex-grow: 1; margin: 0 15px 0 0; }
        .user-info { display: flex; align-items: center; margin-left: auto; }
        .user-info img { width: 40px; height: 40px; border-radius: 50%; margin-right: 12px; border: 2px solid var(--oxford-light-blue); object-fit: cover; background-color: var(--oxford-gray); }
        .user-details { display: flex; flex-direction: column; text-align: right; }
        .user-name { font-weight: 600; color: var(--text-color); }
        .user-role { font-size: 0.8rem; color: var(--oxford-light-blue); margin-top: 2px; text-transform: capitalize; }

        /* 5. Page Header */
        .page-header { margin-bottom: 30px; border-bottom: 1px solid var(--medium-gray); padding-bottom: 15px; }
        .page-header h2 { margin: 0; font-size: 1.7rem; }

        /* 6. Data Table Styling */
        .table-container { overflow-x: auto; width: 100%; margin-top: 20px;}
        .data-table { width: 100%; border-collapse: separate; border-spacing: 0; background-color: var(--white-color); box-shadow: 0 2px 5px rgba(0,0,0,0.05); border-radius: 8px; border: 1px solid var(--medium-gray); overflow: hidden; }
        .data-table th, .data-table td { border-bottom: 1px solid var(--medium-gray); padding: 12px 15px; text-align: left; vertical-align: middle; font-size: 0.95rem; border-right: 1px solid var(--medium-gray);}
        .data-table th:last-child, .data-table td:last-child { border-right: none; }
        .data-table thead { background-color: var(--oxford-blue); color: var(--oxford-white); }
        .data-table thead th { font-weight: 600; text-transform: uppercase; font-size: 0.9rem; white-space: nowrap; border-color: var(--oxford-blue); }
        .data-table tbody tr:last-child td { border-bottom: none; }
        .data-table tbody tr:nth-child(even) { background-color: var(--light-gray); }
        .data-table tbody tr:hover { background-color: #e9ecef; }
        .data-table td.actions-cell { white-space: nowrap; text-align: center; }
        .action-btn { display: inline-flex; align-items: center; padding: 7px 14px; border-radius: 5px; text-decoration: none; font-size: 0.9rem; border: none; cursor: pointer; transition: all 0.2s ease; font-weight: 500; color: var(--button-text-color); }
        .action-btn i { margin-right: 6px; }
        .assess-btn { background-color: var(--success-green); }
        .assess-btn:hover { background-color: #3d8b40; transform: translateY(-1px); box-shadow: 0 1px 3px rgba(0,0,0,0.1);}
        .view-btn { background-color: var(--info-blue); } /* Added for consistency if needed */
        .view-btn:hover { background-color: #138496; transform: translateY(-1px); box-shadow: 0 1px 3px rgba(0,0,0,0.1);}
        .no-reports { text-align: center; padding: 40px 20px; color: var(--dark-gray); font-style: italic; background-color: var(--light-gray); border: 1px dashed var(--medium-gray); border-radius: 8px; margin-top: 20px; }

        /* 7. Status Badges */
        .status-badge { display: inline-block; padding: 5px 12px; border-radius: 15px; font-size: 0.8rem; font-weight: 600; text-transform: capitalize; white-space: nowrap; border: 1px solid transparent; }
        .status-pending { background-color: var(--pending-bg); color: var(--pending-text); border-color: var(--pending-text); }
        .status-under_review { background-color: var(--review-bg); color: var(--review-text); border-color: var(--review-text); }
        .status-assessed { background-color: var(--assessed-bg); color: var(--assessed-text); border-color: var(--assessed-text); }
        .status-approved { background-color: var(--approved-bg); color: var(--approved-text); border-color: var(--approved-text); }
        .status-rejected { background-color: var(--rejected-bg); color: var(--rejected-text); border-color: var(--rejected-text); }

        /* 8. Messages */
        .message { padding: 15px 20px; border-radius: 6px; margin-bottom: 25px; font-size: 0.95rem; border: 1px solid transparent; display: flex; align-items: flex-start; }
        .message i { margin-right: 10px; font-size: 1.2em; line-height: 1.4; flex-shrink: 0; }
        .message-error { color: var(--error-text); background-color: var(--error-bg); border-color: var(--error-border); }
        .message-success { color: var(--success-text); background-color: var(--success-bg); border-color: var(--success-border); }
        .message-warning { color: var(--warning-text); background-color: var(--warning-bg); border-color: var(--warning-border); }
        .message-info { color: var(--info-text); background-color: var(--info-bg); border-color: var(--info-border); }

        /* 9. Sidebar Collapsed State */
         body.sidebar-collapsed .sidebar { width: 80px; }
         body.sidebar-collapsed .sidebar .sidebar-header { padding: 20px 0; justify-content: center; }
         body.sidebar-collapsed .sidebar .sidebar-header img { margin-right: 0; }
         body.sidebar-collapsed .sidebar .sidebar-header h2 { opacity: 0; width: 0; }
         body.sidebar-collapsed .sidebar-menu { padding: 15px 0; }
         body.sidebar-collapsed .sidebar-menu a { justify-content: center; padding: 15px 0; }
         body.sidebar-collapsed .sidebar-menu a i { margin-right: 0; font-size: 1.2rem;}
         body.sidebar-collapsed .sidebar-menu a span { opacity: 0; width: 0; display: none; }
         body.sidebar-collapsed .menu-divider { margin: 15px 10px; }
         body.sidebar-collapsed .sidebar-footer { opacity: 0; padding: 0; height: 0; border: none;}
         body.sidebar-collapsed .main-content { margin-left: 80px; width: calc(100% - 80px); }

        /* 10. Responsive */
        @media (max-width: 992px) {
            .main-content { padding: 20px; }
            .header h1 { font-size: 1.6rem; }
            .sidebar-toggle-btn { display: block; } /* Show toggle button only below 992px */
        }
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); transition: transform 0.3s ease-in-out; width: 280px; /* Ensure width for overlay */ }
            .sidebar.active { transform: translateX(0); } /* Mobile active state */
            .main-content { margin-left: 0; width: 100%; }
            body.sidebar-collapsed .sidebar { width: 280px; transform: translateX(-100%); } /* Ignore desktop collapse on mobile */
            body.sidebar-collapsed .main-content { margin-left: 0; width: 100%; }
            .header { padding: 10px 15px; }
            .user-info { margin-left: 0; margin-top: 10px; width: 100%; justify-content: flex-end; }
            .data-table td.actions-cell { text-align: left;}
        }
        @media (max-width: 576px) {
             body { flex-direction: column; }
             .sidebar { width: 100%; height: auto; position: relative; flex-direction: row; align-items: center; padding: 5px 10px; transform: translateX(0); box-shadow: 0 2px 5px rgba(0,0,0,0.1);}
             .sidebar.active {transform: translateX(0);} /* No change needed */
             .sidebar-header { display: none; }
             .sidebar-menu { display: flex; flex-direction: row; overflow-x: auto; flex-grow: 0; height: auto; max-height: none; border: none; padding-left: 0;}
             .sidebar-menu li { margin-bottom: 0; margin-right: 5px; }
             .sidebar-menu a { padding: 8px 12px; border-left: none; border-bottom: 3px solid transparent; white-space: nowrap; }
             .sidebar-menu a:hover, .sidebar-menu a.active { border-left: none; border-bottom-color: var(--oxford-gold); background: none; box-shadow: none; padding-left: 12px;}
             .sidebar-menu i { margin-right: 5px; font-size: 1rem; }
             .sidebar-menu span { opacity: 1; width: auto; display: inline; font-size: 0.9rem; }
             .sidebar-footer, .menu-divider { display: none; }
             .main-content { margin-left: 0; width: 100%; padding: 15px; }
             .header { flex-direction: column; align-items: flex-start; }
             .sidebar-toggle-btn { display: none; } /* Hide desktop toggle on mobile */
             .user-info { width: 100%; justify-content: flex-start; margin-top: 10px; }
             .content-wrapper { padding: 20px; }
             .action-btn { width: auto; justify-content: center; margin-bottom: 0;} /* Reset button width */
        }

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
             <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>" title="Dashboard"><i class="fas fa-clipboard-check"></i> <span>Dashboard</span></a></li>
             <li><a href="my_assessments.php" class="<?= ($currentPage == 'my_assessments.php') ? 'active' : '' ?>" title="My Completed Assessments"><i class="fas fa-history"></i> <span>Completed Assessments</span></a></li>
             <li class="menu-divider"></li>
             <li><a href="../profile.php" class="<?= ($currentPage == 'profile.php') ? 'active' : '' ?>" title="My Profile"><i class="fas fa-user-edit"></i> <span>My Profile</span></a></li>
             <li><a href="../help.php" class="<?= ($currentPage == 'help.php') ? 'active' : '' ?>" title="Help Center"><i class="fas fa-question-circle"></i> <span>Help Center</span></a></li>
             <li><a href="../logout.php" title="Logout"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
         </ul>
          <div class="sidebar-footer"> &copy; <?= date('Y') ?> ClaimsPro Inc. </div>
    </div>

    <div class="main-content">
        <div class="header">
             <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
             <h1>Assessor Dashboard</h1>
             <div class="user-info">
                  <img src="<?= htmlspecialchars($avatar) ?>" alt="Assessor Avatar" onerror="this.src='../assets/images/avatars/default.png'; this.onerror=null;">
                 <div class="user-details">
                     <span class="user-name"><?php echo htmlspecialchars($full_name); ?></span>
                     <span class="user-role"><?php echo htmlspecialchars(ucfirst($user_role)); ?></span>
                 </div>
             </div>
         </div>

        <div class="content-wrapper">
             <div class="page-header">
                 <h2>Reports Assigned For Your Assessment</h2>
             </div>

             <?php if ($fetch_error): ?>
                 <p class="message message-error"><i class="fas fa-exclamation-triangle"></i> <?php echo htmlspecialchars($fetch_error); ?></p>
             <?php elseif (empty($assigned_reports)): ?>
                 <p class="no-reports">You do not have any reports currently assigned with status 'Under Review'.</p>
             <?php else: ?>
                 <div class="table-container">
                     <table class="data-table">
                         <thead>
                             <tr>
                                 <th>Report ID</th>
                                 <th>Type / Subject</th>
                                 <th>Member</th>
                                 <th>Company</th>
                                 <th>Submitted By</th>
                                 <th>Assigned/Updated</th>
                                 <th>Status</th>
                                 <th>Action</th>
                             </tr>
                         </thead>
                         <tbody>
                             <?php foreach ($assigned_reports as $report): ?>
                                 <tr>
                                     <td>#<?php echo htmlspecialchars($report['id']); ?></td>
                                     <td><?php echo htmlspecialchars($report['incident_type'] ?? 'N/A'); ?></td>
                                     <td><?php echo htmlspecialchars($report['member_username'] ?? 'N/A'); ?></td>
                                     <td><?php echo htmlspecialchars($report['insurance_company_name'] ?? 'N/A'); ?></td>
                                     <td>
                                         <?php echo htmlspecialchars($report['submitter_username'] ?? 'N/A'); ?>
                                         <small>(<?php echo htmlspecialchars(ucwords(str_replace('_',' ', $report['submitter_role'] ?? ''))); ?>)</small>
                                     </td>
                                     <td><?php echo htmlspecialchars(date('M d, Y H:i', strtotime($report['updated_at']))); ?></td>
                                     <td>
                                         <?php
                                            $status_class = htmlspecialchars(str_replace(' ', '_', strtolower($report['status'] ?? '')));
                                            $status_text = htmlspecialchars(ucwords(str_replace('_', ' ', $report['status'] ?? 'Unknown')));
                                         ?>
                                         <span class="status-badge status-<?php echo $status_class; ?>">
                                             <?php echo $status_text; ?>
                                         </span>
                                     </td>
                                     <td class="actions-cell">
                                         <?php
                                            $button_text = "Assess Report";
                                            $button_title = "View Details and Perform Assessment";
                                            $button_class = "assess-btn"; // Green for action needed
                                            $button_icon = "fa-edit";

                                            // Example: If status was 'assessed', change button to 'View'
                                            // if (strtolower($report['status'] ?? '') === 'assessed') {
                                            //    $button_text = "View Assessment";
                                            //    $button_title = "View Details and Previously Submitted Assessment";
                                            //    $button_class = "view-btn"; // Blue for view/info
                                            //    $button_icon = "fa-eye";
                                            // }
                                         ?>
                                         <a href="assess_report.php?id=<?php echo htmlspecialchars($report['id']); ?>" class="action-btn <?php echo $button_class; ?>" title="<?php echo $button_title; ?>">
                                             <i class="fas <?php echo $button_icon; ?>"></i> <?php echo $button_text; ?>
                                         </a>
                                     </td>
                                 </tr>
                             <?php endforeach; ?>
                         </tbody>
                     </table>
                 </div>
             <?php endif; ?>

         </div> </div> <script>
         // Full sidebar toggle JavaScript (Handles desktop collapse + mobile state)
         document.addEventListener('DOMContentLoaded', function() {
             const sidebarToggle = document.getElementById('sidebarToggle');
             const body = document.body;
             const sidebar = document.querySelector('.sidebar'); // Used for mobile overlay logic if needed

             const applySidebarState = (state) => {
                 if (window.innerWidth > 768) { // Apply only on desktop
                     if (state === 'collapsed') {
                         body.classList.add('sidebar-collapsed');
                     } else {
                         body.classList.remove('sidebar-collapsed');
                     }
                 } else {
                     // On mobile, ensure collapsed class is removed
                     body.classList.remove('sidebar-collapsed');
                 }
             };

             const toggleSidebar = () => {
                 if (window.innerWidth > 768) { // Desktop toggle logic
                     body.classList.toggle('sidebar-collapsed');
                     localStorage.setItem('sidebarState', body.classList.contains('sidebar-collapsed') ? 'collapsed' : 'expanded');
                 } else {
                     // Mobile toggle logic (if you have a separate mobile menu button)
                     // e.g., sidebar.classList.toggle('active');
                     // For this example, we only handle desktop collapse via the button
                 }
             };

             // Add click listener only if the button exists
             if (sidebarToggle) {
                  sidebarToggle.addEventListener('click', toggleSidebar);
             }

             // Apply initial state on load
             const savedState = localStorage.getItem('sidebarState');
             applySidebarState(savedState); // Apply based on saved state and screen size

             // Adjust state on resize
             window.addEventListener('resize', () => {
                 applySidebarState(localStorage.getItem('sidebarState')); // Re-apply based on new size
                 // Hide/show desktop toggle button based on size
                 if (sidebarToggle) {
                     sidebarToggle.style.display = (window.innerWidth > 768) ? 'block' : 'none';
                 }
             });

              // Initial check to hide toggle button on mobile if needed
             if (sidebarToggle && window.innerWidth <= 768) {
                 sidebarToggle.style.display = 'none';
             }
         });
    </script>
</body>
</html>