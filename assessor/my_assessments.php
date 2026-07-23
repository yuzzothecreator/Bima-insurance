<?php
// assessor/my_assessments.php - Shows history of assessments completed by this assessor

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
$avatar = $current_user['avatar'] ?? '../assets/images/avatars/default.png'; // Path relative to assessor/

// --- Fetch Assessments Completed by this Assessor ---
$completed_assessments = [];
$fetch_error = '';
try {
    // Select completed assessments linked to this assessor
    $sql = "SELECT
                da.id AS assessment_id,
                da.assessment_notes,
                da.estimated_cost,
                da.assessed_at,
                ir.id AS report_id,
                ir.incident_type,
                ir.status AS current_report_status, -- Get the report's current status
                u_member.username AS member_username,
                ic.name AS insurance_company_name
            FROM
                damage_assessments da
            JOIN
                incident_reports ir ON da.report_id = ir.id
            JOIN
                users u_member ON ir.member_id = u_member.id
            LEFT JOIN
                insurance_companies ic ON ir.insurance_company_id = ic.id
            WHERE
                da.assessor_id = :assessor_id -- Filter by the logged-in assessor's ID
            ORDER BY
                da.assessed_at DESC"; // Show most recent assessments first

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':assessor_id', $assessor_id, PDO::PARAM_INT);
    $stmt->execute();
    $completed_assessments = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    $fetch_error = "Error fetching your completed assessments.";
    error_log("Assessor My Assessments Fetch Error (Assessor ID: $assessor_id): " . $e->getMessage());
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Completed Assessments - <?= htmlspecialchars($full_name) ?> | ClaimsPro</title>
    <style>
        /* === Internal CSS - Oxford Interface Theme - Organized === */
        /* (Paste the full, confirmed working CSS block from response #40 or #51 here) */
        :root { /* Theme variables */
             --oxford-blue: #002147; /* ... other variables ... */
        }
        /* ... Paste FULL CSS Here ... */
         * { margin: 0; padding: 0; box-sizing: border-box; } html { scroll-behavior: smooth; } body { font-family: var(--font-family); display: flex; min-height: 100vh; background-color: var(--oxford-white); color: var(--text-color); line-height: 1.6; font-size: 16px; transition: margin-left 0.3s ease; } a { color: var(--oxford-blue); text-decoration: none; } a:hover { text-decoration: underline; color: var(--oxford-light-blue); } h1, h2, h3 { color: var(--oxford-blue); margin-bottom: 0.75em; font-weight: 600; }
         .sidebar { width: 280px; background-color: var(--oxford-blue); color: var(--oxford-white); padding: 20px 0; height: 100vh; position: fixed; top: 0; left: 0; transition: width 0.3s ease; box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1); z-index: 1000; display: flex; flex-direction: column; } .main-content { margin-left: 280px; width: calc(100% - 280px); padding: 30px; transition: margin-left 0.3s ease, width 0.3s ease; flex-grow: 1; } .header { display: flex; align-items: center; padding: 15px 25px; background-color: var(--white-color); box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); margin-bottom: 30px; border-radius: 8px; flex-wrap: wrap; } .content-wrapper { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); }
         .page-header { margin-bottom: 30px; border-bottom: 1px solid var(--medium-gray); padding-bottom: 15px; } .page-header h2 { margin: 0; font-size: 1.7rem; }
         .table-container { overflow-x: auto; width: 100%; margin-top: 20px;} .data-table { width: 100%; border-collapse: collapse; background-color: var(--white-color); box-shadow: 0 2px 5px rgba(0,0,0,0.05); border-radius: 6px; overflow: hidden; } .data-table th, .data-table td { border: 1px solid var(--medium-gray); padding: 12px 15px; text-align: left; vertical-align: middle; font-size: 0.95rem; } .data-table thead { background-color: var(--oxford-blue); color: var(--oxford-white); border-bottom: 2px solid var(--oxford-gold); } .data-table thead th { font-weight: 600; text-transform: uppercase; font-size: 0.9rem; white-space: nowrap; } .data-table tbody tr:nth-child(even) { background-color: var(--light-gray); } .data-table tbody tr:hover { background-color: #e9ecef; } .data-table td.actions-cell { white-space: nowrap; text-align: center; }
         .action-btn { display: inline-flex; align-items: center; padding: 7px 14px; border-radius: 5px; text-decoration: none; font-size: 0.9rem; border: none; cursor: pointer; transition: all 0.2s ease; font-weight: 500; color: var(--button-text-color); } .action-btn i { margin-right: 6px; } .view-btn { background-color: var(--info-blue); } .view-btn:hover { background-color: #138496; transform: translateY(-1px); box-shadow: 0 1px 3px rgba(0,0,0,0.1); } /* Style for view button */
         .status-badge { display: inline-block; padding: 5px 12px; border-radius: 15px; font-size: 0.8rem; font-weight: 600; text-transform: capitalize; white-space: nowrap; border: 1px solid transparent; } /* Add all status badge colors */ .status-pending { background-color: var(--pending-bg); color: var(--pending-text); border-color: var(--pending-text); } .status-under_review { background-color: var(--review-bg); color: var(--review-text); border-color: var(--review-text); } .status-assessed { background-color: var(--assessed-bg); color: var(--assessed-text); border-color: var(--assessed-text); } .status-approved { background-color: var(--approved-bg); color: var(--approved-text); border-color: var(--approved-text); } .status-rejected { background-color: var(--rejected-bg); color: var(--rejected-text); border-color: var(--rejected-text); }
         .message { padding: 15px 20px; border-radius: 6px; margin-bottom: 25px; font-size: 0.95rem; border: 1px solid transparent; display: flex; align-items: flex-start; } .message i { margin-right: 10px; font-size: 1.2em; line-height: 1.4; flex-shrink: 0; } .message-error { color: var(--error-text); background-color: var(--error-bg); border-color: var(--error-border); } .message-info { color: var(--info-text); background-color: var(--info-bg); border-color: var(--info-border); }
         .no-assessments { text-align: center; padding: 40px 20px; color: var(--dark-gray); font-style: italic; background-color: var(--light-gray); border: 1px dashed var(--medium-gray); border-radius: 8px; margin-top: 20px; }
         /* Include Full Sidebar, Header, Collapsed, Responsive Styles */
         body.sidebar-collapsed .main-content { margin-left: 80px; width: calc(100% - 80px); } /* ... etc */
         @media (max-width: 992px) { /* ... */ } @media (max-width: 768px) { /* ... */ } @media (max-width: 576px) { /* ... */ }

    </style>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body class="">
    <div class="sidebar">
         <div class="sidebar-header"> <img src="../assets/images/logo.png" alt="Logo"> <h2>ClaimsPro</h2> </div>
         <ul class="sidebar-menu">
             <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
             <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>"><i class="fas fa-clipboard-check"></i> <span>Dashboard</span></a></li>
             <li><a href="my_assessments.php" class="active"><i class="fas fa-history"></i> <span>My Completed Assessments</span></a></li>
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
             <h1>My Completed Assessments</h1> <div class="user-info"> <img src="<?= htmlspecialchars($avatar) ?>" alt="Assessor Avatar"> <div class="user-details"> <span class="user-name"><?= htmlspecialchars($full_name) ?></span> <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span> </div> </div>
         </div>

        <div class="content-wrapper">
             <div class="page-header">
                 <h2>Assessment History</h2>
             </div>

             <?php if ($fetch_error): ?>
                 <p class="message message-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($fetch_error) ?></p>
             <?php elseif (empty($completed_assessments)): ?>
                 <p class="no-assessments">You have not completed any assessments yet.</p> <?php else: ?>
                 <div class="table-container">
                     <table class="data-table">
                         <thead>
                             <tr>
                                 <th>Report ID</th>
                                 <th>Type / Subject</th>
                                 <th>Member</th>
                                 <th>Company</th>
                                 <th>Est. Cost</th>
                                 <th>Assessed On</th>
                                 <th>Current Report Status</th>
                                 <th>Action</th>
                             </tr>
                         </thead>
                         <tbody>
                             <?php foreach ($completed_assessments as $assessment): ?>
                                 <tr>
                                     <td>#<?= htmlspecialchars($assessment['report_id']) ?></td>
                                     <td><?= htmlspecialchars($assessment['incident_type'] ?? 'N/A') ?></td>
                                     <td><?= htmlspecialchars($assessment['member_username'] ?? 'N/A') ?></td>
                                     <td><?= htmlspecialchars($assessment['insurance_company_name'] ?? 'N/A') ?></td>
                                     <td><?= $assessment['estimated_cost'] !== null ? '$'.htmlspecialchars(number_format($assessment['estimated_cost'], 2)) : 'N/A' ?></td>
                                     <td><?= htmlspecialchars(date('M d, Y H:i', strtotime($assessment['assessed_at']))) ?></td>
                                     <td>
                                         <span class="status-badge status-<?= htmlspecialchars(str_replace(' ', '_', strtolower($assessment['current_report_status']))) ?>">
                                             <?= htmlspecialchars(ucwords(str_replace('_', ' ', $assessment['current_report_status']))) ?>
                                         </span>
                                     </td>
                                     <td class="actions-cell">
                                         <a href="assess_report.php?id=<?= htmlspecialchars($assessment['report_id']) ?>" class="action-btn view-btn" title="View Details & Assessment">
                                             <i class="fas fa-eye"></i> View
                                         </a>
                                     </td>
                                 </tr>
                             <?php endforeach; ?>
                         </tbody>
                     </table>
                 </div>
             <?php endif; ?>

         </div> </div> <script>
         // Full sidebar toggle JavaScript
         document.addEventListener('DOMContentLoaded', function() {
            /* ... Include full toggle script ... */
             const sidebarToggle = document.getElementById('sidebarToggle'); const body = document.body; const toggleSidebar = () => { body.classList.toggle('sidebar-collapsed'); localStorage.setItem('sidebarState', body.classList.contains('sidebar-collapsed') ? 'collapsed' : 'expanded'); }; if (sidebarToggle) sidebarToggle.addEventListener('click', toggleSidebar); const savedState = localStorage.getItem('sidebarState'); if (window.innerWidth > 768 && savedState === 'collapsed' && !body.classList.contains('sidebar-collapsed')) { body.classList.add('sidebar-collapsed'); } else if (window.innerWidth > 768 && savedState === 'expanded' && body.classList.contains('sidebar-collapsed')) { body.classList.remove('sidebar-collapsed'); } window.addEventListener('resize', () => { /* Optional resize handling */ });
         });
    </script>
</body>
</html>