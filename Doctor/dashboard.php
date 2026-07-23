<?php
// doctor/dashboard.php

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and SPECIFIC Role Check ---
// Ensure only logged-in users with 'doctor' role can access
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'doctor') {
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// --- Database Connection (Optional for dashboard itself unless showing stats) ---
// require_once '../includes/db.php';

// --- User Information (Doctor) ---
$current_user = [
    'id'        => $_SESSION['user']['id'],
    'full_name' => $_SESSION['user']['full_name'] ?? $_SESSION['user']['username'] ?? 'Doctor',
    'username'  => $_SESSION['user']['username'] ?? 'doctor_user',
    'role'      => $_SESSION['user']['role'],
    'avatar'    => $_SESSION['user']['avatar'] ?? '../assets/images/avatars/default.png' // Adjust path relative to doctor/
];
$user_role = $current_user['role'];
$full_name = $current_user['full_name'];
$doctor_id = $current_user['id'];

// (Optional) Fetch doctor-specific dashboard data later

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Doctor Dashboard - <?= htmlspecialchars($full_name) ?> | ClaimsPro</title>
    <style>
        /* --- Internal CSS - Oxford Interface Theme --- */
        :root { /* Theme variables from your previous example */
             --oxford-blue: #002147;
             --oxford-light-blue: #6fa8dc;
             --oxford-gold: #ffd700;
             --oxford-white: #f8f8f8;
             --oxford-gray: #e6e6e6;
             --success-green: #4CAF50;
             --warning-orange: #FF9800;
             --error-red: #F44336;
             --info-blue: #2196F3;
             /* Add status badge variables if needed here */
             --pending-bg: #fff3cd; --pending-text: #856404; --review-bg: #cfe2ff;
             --review-text: #0a58ca; --approved-bg: #d1e7dd; --approved-text: #0f5132;
             --rejected-bg: #f8d7da; --rejected-text: #842029; --assessed-bg: #e2e3e5;
             --assessed-text: #41464b;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body { display: flex; min-height: 100vh; background-color: var(--oxford-white); color: #333; transition: margin-left 0.3s ease; }

        /* --- Sidebar, Header, Toggle CSS (Based on your Member Dashboard CSS) --- */
         .sidebar { width: 280px; background-color: var(--oxford-blue); color: white; padding: 20px 0; height: 100vh; position: fixed; top: 0; left: 0; transition: width 0.3s ease; box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1); z-index: 1000; display: flex; flex-direction: column; }
         .sidebar-header { padding: 0 20px 20px; border-bottom: 1px solid var(--oxford-light-blue); margin-bottom: 20px; display: flex; align-items: center; flex-shrink: 0; }
         .sidebar-header img { width: 40px; height: 40px; margin-right: 10px; object-fit: cover; background-color: var(--oxford-light-blue); border-radius: 4px; transition: margin 0.3s ease; }
         .sidebar-header h2 { color: var(--oxford-gold); font-size: 1.5rem; white-space: nowrap; overflow: hidden; transition: opacity 0.3s ease; }
         .sidebar-menu { list-style: none; flex-grow: 1; overflow-y: auto; padding-left: 0; } /* Reset padding */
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
        .page-header { margin-bottom: 25px; border-bottom: 1px solid var(--oxford-gray); padding-bottom: 15px;}
        .page-header h2 { color: var(--oxford-blue); margin: 0; }
        .welcome-message { margin-bottom: 30px; font-size: 1.1rem; color: #333; }
         /* Action Links/Buttons */
        .dashboard-links ul { list-style: none; padding: 0; }
        .dashboard-links li { margin-bottom: 15px; }
        .dashboard-links a {
            display: inline-block; background-color: var(--info-blue); color: white;
            padding: 10px 20px; border-radius: 5px; text-decoration: none; transition: background-color 0.3s;
            font-size: 1rem;
        }
        .dashboard-links a:hover { background-color: #1a8ae0; }
        .dashboard-links i { margin-right: 8px; }
        .dashboard-links p { margin-left: 35px; font-size: 0.9em; color: #555; margin-top: 5px;}

         /* Responsive Adjustments (Copied from Member Dashboard) */
         @media (max-width: 768px) {
             .main-content { margin-left: 0; width: 100%; }
             body.sidebar-collapsed .main-content { margin-left: 0; width: 100%; }
             .header h1 { font-size: 1.5rem; }
         }
         @media (max-width: 576px) {
             .header { flex-direction: column; align-items: flex-start; }
             .user-info { margin-left: 0; margin-top: 10px; width: 100%; justify-content: flex-end; }
             .content-wrapper { padding: 20px; }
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
            <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); // For active link highlighting ?>
            <li><a href="dashboard.php" class="active"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="../official/submit_report.php"><i class="fas fa-file-medical"></i> <span>Submit Care Cost Report</span></a></li>
            <li><a href="view_my_reports.php" class="<?= ($currentPage == 'view_my_reports.php') ? 'active' : '' ?>"><i class="fas fa-notes-medical"></i> <span>View My Reports</span></a></li>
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
            <h1>Doctor Dashboard</h1>
            <div class="user-info">
                <img src="<?= htmlspecialchars($current_user['avatar']) ?>" alt="Doctor Avatar" onerror="this.src='../assets/images/avatars/default.png'; this.onerror=null;"> <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                    <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                </div>
            </div>
        </div>

        <div class="content-wrapper">
             <div class="page-header">
                 <h2>Welcome, Dr. <?= htmlspecialchars($full_name) ?>!</h2>
             </div>
            <p class="welcome-message">Use the links below or the sidebar to manage your reports.</p>
            <p>Current Time: <?= date('l, F j, Y, g:i:s A T') // Display current time ?></p>


            <div class="dashboard-links" style="margin-top: 30px;">
                <ul>
                     <li>
                        <a href="../official/submit_report.php">
                            <i class="fas fa-file-medical"></i> Submit Care Cost Report
                        </a>
                         <p>Submit details about the cost of care provided to a member.</p>
                    </li>
                     <li>
                        <a href="view_my_reports.php">
                            <i class="fas fa-notes-medical"></i> View Reports You Submitted
                        </a>
                        <p>Track the status of care cost reports you have filed.</p>
                    </li>
                    </ul>
            </div>

            </div> </div> <script>
         // Copy the full sidebar toggle JavaScript from your previous examples here
         // Ensure it correctly handles the 'sidebar-collapsed' class on the body
         document.addEventListener('DOMContentLoaded', function() {
             const sidebarToggle = document.getElementById('sidebarToggle');
             const body = document.body;
             const toggleSidebar = () => {
                 body.classList.toggle('sidebar-collapsed');
                 localStorage.setItem('sidebarState', body.classList.contains('sidebar-collapsed') ? 'collapsed' : 'expanded');
             };
             if (sidebarToggle) sidebarToggle.addEventListener('click', toggleSidebar);

             // Apply saved state on page load (considering screen size)
             const savedState = localStorage.getItem('sidebarState');
             const isMobile = window.innerWidth <= 768; // Example breakpoint

             if (!isMobile) { // Only apply saved state on larger screens
                if (savedState === 'collapsed' && !body.classList.contains('sidebar-collapsed')) {
                     body.classList.add('sidebar-collapsed');
                } else if (savedState === 'expanded' && body.classList.contains('sidebar-collapsed')) {
                     body.classList.remove('sidebar-collapsed');
                }
             } else if (body.classList.contains('sidebar-collapsed')) {
                 body.classList.remove('sidebar-collapsed');
             }
              // Optional: Resize handling
              window.addEventListener('resize', () => { /* ... resize logic if needed ... */ });
         });
    </script>
</body>
</html>