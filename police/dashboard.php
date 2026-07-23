<?php
// police/dashboard.php

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and SPECIFIC Role Check ---
// Ensure only logged-in users with 'police' role can access
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'police') {
    // If not logged in as police, redirect to login
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// --- User Information (Police Officer) ---
$current_user = [
    'id'        => $_SESSION['user']['id'],
    'full_name' => $_SESSION['user']['full_name'] ?? $_SESSION['user']['username'] ?? 'Officer',
    'username'  => $_SESSION['user']['username'] ?? 'police_user',
    'role'      => $_SESSION['user']['role'],
    'avatar'    => $_SESSION['user']['avatar'] ?? '../assets/images/avatars/default.png' // Adjust path
];
$user_role = $current_user['role'];
$full_name = $current_user['full_name'];
$police_officer_id = $current_user['id'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Police Dashboard - <?= htmlspecialchars($full_name) ?> | ClaimsPro</title>
    <style>
        /* ===== Police Dashboard Styles ===== */
        :root {
            /* Primary Colors */
            --police-blue: #004d99;
            --police-dark-blue: #003366;
            --police-light-blue: #4da6ff;
            --police-badge-gold: #ffcc00;
            --police-red: #cc0000;
            
            /* Theme Colors */
            --oxford-blue: #002147;
            --oxford-light-blue: #6fa8dc;
            --oxford-gold: #ffd700;
            --oxford-white: #f8f8f8;
            --oxford-gray: #e6e6e6;
            
            /* Utility Colors */
            --success-green: #28a745;
            --warning-orange: #ffc107;
            --danger-red: #dc3545;
            --info-blue: #17a2b8;
            
            /* Text Colors */
            --text-dark: #333;
            --text-light: #f8f8f8;
            --text-muted: #6c757d;
            
            /* Shadows */
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.12);
            --shadow-md: 0 4px 6px rgba(0,0,0,0.1);
            --shadow-lg: 0 10px 15px rgba(0,0,0,0.1);
            
            /* Border Radius */
            --radius-sm: 4px;
            --radius-md: 8px;
            --radius-lg: 12px;
            
            /* Spacing */
            --space-xs: 4px;
            --space-sm: 8px;
            --space-md: 16px;
            --space-lg: 24px;
            --space-xl: 32px;
        }

        /* ===== Base Styles ===== */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        body {
            display: flex;
            min-height: 100vh;
            background-color: var(--oxford-white);
            color: var(--text-dark);
            transition: margin-left 0.3s ease;
        }

        a {
            text-decoration: none;
            color: inherit;
        }

        /* ===== Sidebar Styles ===== */
        .sidebar {
            width: 280px;
            background-color: var(--police-blue);
            color: var(--text-light);
            padding: 20px 0;
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            transition: width 0.3s ease, padding 0.3s ease;
            box-shadow: var(--shadow-md);
            z-index: 1000;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }

        .sidebar-header {
            padding: 0 20px 20px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.2);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            flex-shrink: 0;
            transition: padding 0.3s ease, justify-content 0.3s ease;
        }

        .sidebar-header img {
            width: 40px;
            height: 40px;
            margin-right: 10px;
            object-fit: cover;
            background-color: var(--police-light-blue);
            border-radius: var(--radius-sm);
            transition: margin 0.3s ease;
            display: inline-block;
            vertical-align: middle;
        }

        .sidebar-header h2 {
            color: var(--police-badge-gold);
            font-size: 1.5rem;
            white-space: nowrap;
            overflow: hidden;
            transition: opacity 0.2s ease, width 0.3s ease;
            opacity: 1;
            width: auto;
            margin: 0;
        }

        .sidebar-menu {
            list-style: none;
            flex-grow: 1;
            overflow-y: auto;
            scrollbar-width: thin;
            scrollbar-color: var(--police-light-blue) transparent;
        }

        .sidebar-menu::-webkit-scrollbar { width: 6px; }
        .sidebar-menu::-webkit-scrollbar-track { background: transparent; }
        .sidebar-menu::-webkit-scrollbar-thumb { 
            background-color: var(--police-light-blue); 
            border-radius: 3px; 
        }

        .sidebar-menu li {
            margin-bottom: var(--space-xs);
        }

        .sidebar-menu a {
            display: flex;
            align-items: center;
            color: var(--text-light);
            padding: 12px 20px;
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 4px solid transparent;
            white-space: nowrap;
            overflow: hidden;
        }

        .sidebar-menu a:hover {
            background-color: rgba(255, 255, 255, 0.1);
            border-left-color: var(--police-badge-gold);
        }

        .sidebar-menu a.active {
            background-color: rgba(255, 255, 255, 0.15);
            border-left-color: var(--police-badge-gold);
            font-weight: 600;
        }

        .sidebar-menu i {
            width: 24px;
            min-width: 24px;
            text-align: center;
            margin-right: 12px;
            font-size: 1.1rem;
            transition: margin 0.3s ease;
            flex-shrink: 0;
        }

        .sidebar-menu span {
            transition: opacity 0.2s ease;
            opacity: 1;
            display: inline-block;
        }

        .menu-divider {
            height: 1px;
            background-color: rgba(255, 255, 255, 0.2);
            margin: var(--space-md) var(--space-lg);
            transition: opacity 0.3s ease;
            opacity: 1;
        }

        .sidebar-footer {
            padding: var(--space-md);
            margin-top: auto;
            border-top: 1px solid rgba(255, 255, 255, 0.2);
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.7);
            white-space: nowrap;
            overflow: hidden;
            transition: opacity 0.2s ease;
            opacity: 1;
            flex-shrink: 0;
        }

        /* ===== Main Content Styles ===== */
        .main-content {
            margin-left: 280px;
            width: calc(100% - 280px);
            padding: var(--space-xl);
            transition: margin-left 0.3s ease, width 0.3s ease;
            flex-grow: 1;
        }

        .header {
            display: flex;
            align-items: center;
            padding: var(--space-md) var(--space-lg);
            background-color: white;
            box-shadow: var(--shadow-sm);
            margin-bottom: var(--space-xl);
            border-radius: var(--radius-md);
            flex-wrap: wrap;
        }

        .sidebar-toggle-btn {
            background: none;
            border: none;
            color: var(--police-blue);
            font-size: 1.5rem;
            cursor: pointer;
            padding: var(--space-xs) var(--space-sm);
            margin-right: var(--space-md);
            line-height: 1;
            transition: color 0.2s ease;
        }

        .sidebar-toggle-btn:hover {
            color: var(--police-light-blue);
        }

        .header h1 {
            color: var(--police-blue);
            font-size: 1.8rem;
            flex-grow: 1;
            margin: 0;
        }

        .user-info {
            display: flex;
            align-items: center;
            margin-left: auto;
        }

        .user-info img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            margin-right: var(--space-md);
            border: 2px solid var(--police-light-blue);
            object-fit: cover;
        }

        .user-details {
            display: flex;
            flex-direction: column;
            text-align: right;
        }

        .user-name {
            font-weight: 600;
        }

        .user-role {
            font-size: 0.8rem;
            color: var(--police-light-blue);
            margin-top: var(--space-xs);
            text-transform: capitalize;
        }

        /* ===== Content Wrapper ===== */
        .content-wrapper {
            background-color: white;
            padding: var(--space-xl);
            border-radius: var(--radius-md);
            box-shadow: var(--shadow-sm);
            margin-bottom: var(--space-xl);
        }

        .content-wrapper h2 {
            color: var(--police-blue);
            margin-bottom: var(--space-md);
            font-size: 1.8rem;
        }

        .content-wrapper p {
            color: var(--text-muted);
            margin-bottom: var(--space-lg);
            line-height: 1.6;
        }

        /* ===== Dashboard Links ===== */
        .dashboard-links ul {
            list-style: none;
            padding: 0;
        }

        .dashboard-links li {
            margin-bottom: var(--space-md);
        }

        .dashboard-links a {
            display: inline-flex;
            align-items: center;
            background-color: var(--police-blue);
            color: white;
            padding: var(--space-md) var(--space-lg);
            border-radius: var(--radius-sm);
            transition: all 0.3s ease;
            box-shadow: var(--shadow-sm);
        }

        .dashboard-links a:hover {
            background-color: var(--police-dark-blue);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .dashboard-links i {
            margin-right: var(--space-sm);
            font-size: 1.2rem;
        }

        .dashboard-links p {
            margin-left: calc(24px + var(--space-sm) + var(--space-lg));
            font-size: 0.9rem;
            color: var(--text-muted);
            margin-top: var(--space-xs);
        }

        /* ===== Collapsed Sidebar State ===== */
        body.sidebar-collapsed .sidebar {
            width: 80px;
            padding-left: 0;
            padding-right: 0;
        }

        body.sidebar-collapsed .sidebar .sidebar-header {
            padding-left: 0;
            padding-right: 0;
            justify-content: center;
        }

        body.sidebar-collapsed .sidebar .sidebar-header img {
            margin-right: 0;
        }

        body.sidebar-collapsed .sidebar .sidebar-header h2 {
            opacity: 0;
            width: 0;
        }

        body.sidebar-collapsed .sidebar .sidebar-menu a {
            justify-content: center;
            padding-left: 5px;
            padding-right: 5px;
        }

        body.sidebar-collapsed .sidebar .sidebar-menu i {
            margin-right: 0;
        }

        body.sidebar-collapsed .sidebar .sidebar-menu span {
            opacity: 0;
            width: 0;
            position: absolute;
            pointer-events: none;
        }

        body.sidebar-collapsed .sidebar .menu-divider {
            opacity: 0;
        }

        body.sidebar-collapsed .sidebar .sidebar-footer {
            opacity: 0;
        }

        body.sidebar-collapsed .main-content {
            margin-left: 80px;
            width: calc(100% - 80px);
        }

        /* ===== Responsive Adjustments ===== */
        @media (max-width: 992px) {
            .sidebar {
                width: 250px;
            }
            .main-content {
                margin-left: 250px;
                width: calc(100% - 250px);
            }
            body.sidebar-collapsed .sidebar {
                width: 80px;
            }
            body.sidebar-collapsed .main-content {
                margin-left: 80px;
                width: calc(100% - 80px);
            }
        }

        @media (max-width: 768px) {
            body {
                margin-left: 0 !important;
            }
            
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
                flex-direction: row;
                align-items: center;
                padding: var(--space-sm);
                overflow: visible;
            }
            
            .sidebar-header {
                display: none;
            }
            
            .sidebar-menu {
                display: flex;
                flex-direction: row;
                overflow-x: auto;
                flex-grow: 1;
                height: auto;
                max-height: none;
                border: none;
                scrollbar-width: none;
            }
            
            .sidebar-menu::-webkit-scrollbar {
                display: none;
            }
            
            .sidebar-menu li {
                margin-bottom: 0;
                margin-right: var(--space-sm);
                flex-shrink: 0;
            }
            
            .sidebar-menu a {
                padding: var(--space-sm) var(--space-md);
                border-left: none;
                border-bottom: 3px solid transparent;
            }
            
            .sidebar-menu a:hover,
            .sidebar-menu a.active {
                border-left: none;
                border-bottom-color: var(--police-badge-gold);
            }
            
            .sidebar-menu i {
                margin-right: var(--space-sm);
                font-size: 1rem;
            }
            
            .sidebar-menu span {
                opacity: 1;
                width: auto;
                position: static;
                display: inline;
                font-size: 0.9rem;
                pointer-events: auto;
            }
            
            .menu-divider,
            .sidebar-footer {
                display: none;
            }
            
            .sidebar-toggle-btn {
                display: none;
            }
            
            .main-content {
                margin-left: 0;
                width: 100%;
                padding: var(--space-md);
            }
            
            .header {
                padding: var(--space-sm) var(--space-md);
            }
            
            .header h1 {
                font-size: 1.5rem;
            }
            
            .content-wrapper {
                padding: var(--space-md);
            }
            
            .content-wrapper h2 {
                font-size: 1.5rem;
            }
            
            .dashboard-links a {
                padding: var(--space-sm) var(--space-md);
                display: block;
                margin: var(--space-sm) auto;
                max-width: 300px;
            }
            
            /* Remove collapsed state effects when horizontal */
            body.sidebar-collapsed .sidebar {
                width: 100%;
                height: auto;
                padding: var(--space-sm);
            }
            
            body.sidebar-collapsed .main-content {
                margin-left: 0;
                width: 100%;
            }
            
            body.sidebar-collapsed .sidebar .sidebar-menu span {
                opacity: 1;
                width: auto;
                position: static;
                display: inline;
            }
            
            body.sidebar-collapsed .sidebar .sidebar-menu i {
                margin-right: var(--space-sm);
            }
            
            body.sidebar-collapsed .sidebar .sidebar-menu a {
                justify-content: flex-start;
            }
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
            <li><a href="dashboard.php" class="active"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
            <li><a href="../official/submit_report.php"><i class="fas fa-file-pen"></i> <span>Submit New Report</span></a></li>
            <li><a href="view_my_reports.php" class="<?= ($currentPage == 'view_my_reports.php') ? 'active' : '' ?>"><i class="fas fa-list-ul"></i> <span>View My Reports</span></a></li>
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
            <h1>Police Dashboard</h1>
            <div class="user-info">
                <img src="<?= htmlspecialchars($current_user['avatar']) ?>" alt="Officer Avatar" onerror="this.src='../assets/images/avatars/default.png'; this.onerror=null;">
                <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                    <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                </div>
            </div>
        </div>

        <div class="content-wrapper">
            <h2>Welcome, Officer <?= htmlspecialchars($full_name) ?>!</h2>
            <p>Select an action from the sidebar or use the links below.</p>

            <div class="dashboard-links">
                <ul>
                    <li>
                        <a href="../official/submit_report.php">
                            <i class="fas fa-file-pen"></i> Submit a New Incident Report
                        </a>
                    </li>
                    <li>
                        <a href="view_my_reports.php">
                            <i class="fas fa-list-ul"></i> View Reports You Submitted
                        </a>
                        <p>Track the status of reports you have filed.</p>
                    </li>
                </ul>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggle = document.getElementById('sidebarToggle');
            const body = document.body;
            const sidebar = document.querySelector('.sidebar');

            // Function to toggle sidebar
            const toggleSidebar = () => {
                // Only toggle if sidebar is present and screen is wide enough
                if (sidebar && window.innerWidth > 768) {
                    body.classList.toggle('sidebar-collapsed');
                    // Store preference in localStorage
                    localStorage.setItem('sidebarState', body.classList.contains('sidebar-collapsed') ? 'collapsed' : 'expanded');
                } else if (sidebar && window.innerWidth <= 768) {
                    console.log("Toggle disabled on smaller screens where layout changes.");
                }
            };

            // Event listener for the toggle button
            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', toggleSidebar);
            }

            // Function to apply initial state based on screen size and localStorage
            const applyInitialSidebarState = () => {
                const savedState = localStorage.getItem('sidebarState');
                if (window.innerWidth > 768) {
                    // Apply saved state only on wider screens
                    if (savedState === 'collapsed' && !body.classList.contains('sidebar-collapsed')) {
                        body.classList.add('sidebar-collapsed');
                    } else if (savedState === 'expanded' && body.classList.contains('sidebar-collapsed')) {
                        body.classList.remove('sidebar-collapsed');
                    }
                    // Ensure toggle button is visible
                    if(sidebarToggle) sidebarToggle.style.display = 'inline-block';
                } else {
                    // On smaller screens, ensure sidebar is expanded (remove collapsed class)
                    // and hide the toggle button
                    body.classList.remove('sidebar-collapsed');
                    if(sidebarToggle) sidebarToggle.style.display = 'none';
                }
            };

            // Apply initial state on load
            applyInitialSidebarState();

            // Re-apply state on resize
            window.addEventListener('resize', applyInitialSidebarState);
        });
    </script>
</body>
</html>