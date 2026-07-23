<?php
// fire_brigade/dashboard.php

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Authentication and Role Check
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || 
    !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'fire_brigade') {
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// User Information
$current_user = [
    'id'        => $_SESSION['user']['id'],
    'full_name' => $_SESSION['user']['full_name'] ?? $_SESSION['user']['username'] ?? 'Officer',
    'username'  => $_SESSION['user']['username'] ?? 'fire_user',
    'role'      => $_SESSION['user']['role'],
    'avatar'    => $_SESSION['user']['avatar'] ?? '../assets/images/avatars/default.png'
];
$user_role = $current_user['role'];
$full_name = $current_user['full_name'];
$fire_officer_id = $current_user['id'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fire Brigade Dashboard - <?= htmlspecialchars($full_name) ?> | ClaimsPro</title>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* --- Oxford Interface Theme --- */
        :root {
            /* Primary Colors */
            --oxford-blue: #002147;
            --oxford-light-blue: #6fa8dc;
            --oxford-gold: #ffd700;
            --oxford-white: #f8f8f8;
            --oxford-gray: #e6e6e6;
            --oxford-dark: #333;
            
            /* Status Colors */
            --info-blue: #2196F3;
            --success: #28a745;
            --warning: #ffc107;
            --danger: #dc3545;
            
            /* Spacing */
            --spacing-xs: 0.25rem;
            --spacing-sm: 0.5rem;
            --spacing-md: 1rem;
            --spacing-lg: 1.5rem;
            --spacing-xl: 2rem;
            
            /* Border Radius */
            --radius-sm: 4px;
            --radius-md: 8px;
            --radius-lg: 12px;
            
            /* Shadows */
            --shadow-sm: 0 1px 3px rgba(0, 0, 0, 0.12);
            --shadow-md: 0 4px 6px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 15px rgba(0, 0, 0, 0.1);
            
            /* Transitions */
            --transition-fast: 0.15s ease;
            --transition-normal: 0.3s ease;
            --transition-slow: 0.5s ease;
        }

        /* --- Base Styles --- */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: var(--oxford-dark);
            background-color: var(--oxford-white);
            display: flex;
            min-height: 100vh;
            transition: margin-left var(--transition-normal);
        }

        /* --- Typography --- */
        h1, h2, h3, h4, h5, h6 {
            color: var(--oxford-blue);
            margin-bottom: var(--spacing-md);
            font-weight: 600;
        }

        h1 {
            font-size: 2rem;
        }

        h2 {
            font-size: 1.75rem;
        }

        p {
            margin-bottom: var(--spacing-md);
        }

        /* --- Layout Components --- */
        .sidebar {
            width: 280px;
            background-color: var(--oxford-blue);
            color: white;
            height: 100vh;
            position: fixed;
            left: 0;
            top: 0;
            display: flex;
            flex-direction: column;
            z-index: 1000;
            box-shadow: var(--shadow-md);
            transition: width var(--transition-normal);
        }

        .sidebar-header {
            padding: var(--spacing-lg);
            text-align: center;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        }

        .sidebar-header img {
            max-width: 80%;
            height: auto;
            margin-bottom: var(--spacing-sm);
        }

        .sidebar-header h2 {
            color: white;
            margin: 0;
            font-size: 1.25rem;
        }

        .sidebar-menu {
            list-style: none;
            flex-grow: 1;
            overflow-y: auto;
            padding: var(--spacing-md) 0;
        }

        .sidebar-menu li {
            margin-bottom: var(--spacing-xs);
        }

        .sidebar-menu a {
            display: flex;
            align-items: center;
            padding: var(--spacing-sm) var(--spacing-lg);
            color: rgba(255, 255, 255, 0.8);
            transition: all var(--transition-fast);
        }

        .sidebar-menu a:hover {
            background-color: rgba(255, 255, 255, 0.1);
            color: white;
        }

        .sidebar-menu a.active {
            background-color: rgba(255, 255, 255, 0.2);
            border-left: 4px solid var(--oxford-gold);
            font-weight: 600;
            color: white;
        }

        .sidebar-menu i {
            width: 24px;
            margin-right: var(--spacing-sm);
            text-align: center;
        }

        .menu-divider {
            height: 1px;
            background-color: rgba(255, 255, 255, 0.1);
            margin: var(--spacing-md) 0;
        }

        .sidebar-footer {
            padding: var(--spacing-md);
            text-align: center;
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.6);
            border-top: 1px solid rgba(255, 255, 255, 0.1);
        }

        .main-content {
            margin-left: 280px;
            width: calc(100% - 280px);
            padding: var(--spacing-xl);
            transition: margin-left var(--transition-normal), width var(--transition-normal);
        }

        .header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: var(--spacing-xl);
            padding-bottom: var(--spacing-md);
            border-bottom: 1px solid var(--oxford-gray);
        }

        .header h1 {
            margin: 0;
            font-size: 1.8rem;
        }

        .sidebar-toggle-btn {
            background: none;
            border: none;
            color: var(--oxford-blue);
            font-size: 1.25rem;
            cursor: pointer;
            padding: var(--spacing-sm);
            border-radius: var(--radius-sm);
            transition: background-color var(--transition-fast);
        }

        .sidebar-toggle-btn:hover {
            background-color: var(--oxford-gray);
        }

        .user-info {
            display: flex;
            align-items: center;
            gap: var(--spacing-sm);
        }

        .user-info img {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            object-fit: cover;
            border: 2px solid var(--oxford-gray);
        }

        .user-details {
            display: flex;
            flex-direction: column;
        }

        .user-name {
            font-weight: 600;
        }

        .user-role {
            font-size: 0.8rem;
            color: var(--oxford-dark);
            text-transform: capitalize;
        }

        /* Collapsed Sidebar State */
        body.sidebar-collapsed .sidebar {
            width: 80px;
        }

        body.sidebar-collapsed .sidebar-header h2,
        body.sidebar-collapsed .sidebar-menu span,
        body.sidebar-collapsed .sidebar-footer {
            display: none;
        }

        body.sidebar-collapsed .sidebar-menu a {
            justify-content: center;
            padding: var(--spacing-md) 0;
        }

        body.sidebar-collapsed .sidebar-menu i {
            margin-right: 0;
            font-size: 1.2rem;
        }

        body.sidebar-collapsed .main-content {
            margin-left: 80px;
            width: calc(100% - 80px);
        }

        /* --- Content Styles --- */
        .content-wrapper {
            background-color: white;
            padding: var(--spacing-xl);
            border-radius: var(--radius-md);
            box-shadow: var(--shadow-sm);
            margin-bottom: var(--spacing-xl);
        }

        .page-header {
            margin-bottom: var(--spacing-lg);
            border-bottom: 1px solid var(--oxford-gray);
            padding-bottom: var(--spacing-md);
        }

        .page-header h2 {
            margin: 0;
            font-size: 1.5rem;
        }

        .welcome-message {
            margin-bottom: var(--spacing-lg);
            font-size: 1.1rem;
            color: var(--oxford-dark);
        }

        /* --- Dashboard Links --- */
        .dashboard-links ul {
            list-style: none;
            padding: 0;
        }

        .dashboard-links li {
            margin-bottom: var(--spacing-lg);
        }

        .dashboard-links a {
            display: inline-flex;
            align-items: center;
            background-color: var(--oxford-blue);
            color: white;
            padding: var(--spacing-md) var(--spacing-lg);
            border-radius: var(--radius-md);
            text-decoration: none;
            transition: all var(--transition-fast);
            font-size: 1rem;
            box-shadow: var(--shadow-sm);
        }

        .dashboard-links a:hover {
            background-color: var(--oxford-light-blue);
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .dashboard-links i {
            margin-right: var(--spacing-md);
            font-size: 1.2rem;
        }

        .dashboard-links p {
            margin-left: calc(24px + var(--spacing-md) + var(--spacing-lg));
            font-size: 0.9rem;
            color: #555;
            margin-top: var(--spacing-xs);
        }

        /* --- Time Display --- */
        .current-time {
            font-size: 0.9rem;
            color: #666;
            margin-bottom: var(--spacing-lg);
            font-style: italic;
        }

        /* --- Responsive Adjustments --- */
        @media (max-width: 992px) {
            .main-content {
                padding: var(--spacing-lg);
            }
            
            .content-wrapper {
                padding: var(--spacing-lg);
            }
        }

        @media (max-width: 768px) {
            body {
                flex-direction: column;
            }
            
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            
            .main-content {
                margin-left: 0;
                width: 100%;
            }
            
            body.sidebar-collapsed .sidebar {
                width: 100%;
            }
            
            body.sidebar-collapsed .main-content {
                margin-left: 0;
                width: 100%;
            }
            
            .header {
                flex-direction: column;
                align-items: flex-start;
                gap: var(--spacing-md);
            }
            
            .user-info {
                align-self: flex-end;
            }
            
            .dashboard-links p {
                margin-left: 0;
                margin-top: var(--spacing-sm);
            }
        }

        @media (max-width: 576px) {
            .dashboard-links a {
                width: 100%;
                justify-content: center;
                padding: var(--spacing-md);
            }
        }
    </style>
</head>
<body class="">
    <div class="sidebar">
        <div class="sidebar-header">
            <img src="../assets/images/logo.png" alt="ClaimsPro Logo" onerror="this.style.display='none'">
            <h2>ClaimsPro</h2>
        </div>
        <ul class="sidebar-menu">
            <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
            <li><a href="dashboard.php" class="active">
                <i class="fas fa-tachometer-alt"></i> <span>Dashboard</span>
            </a></li>
            <li><a href="../official/submit_report.php">
                <i class="fas fa-fire"></i> <span>Submit Fire Incident</span>
            </a></li>
            <li><a href="view_my_reports.php">
                <i class="fas fa-list-alt"></i> <span>View My Reports</span>
            </a></li>
            <li class="menu-divider"></li>
            <li><a href="../profile.php">
                <i class="fas fa-user-edit"></i> <span>My Profile</span>
            </a></li>
            <li><a href="../help.php">
                <i class="fas fa-question-circle"></i> <span>Help Center</span>
            </a></li>
            <li><a href="../logout.php">
                <i class="fas fa-sign-out-alt"></i> <span>Logout</span>
            </a></li>
        </ul>
        <div class="sidebar-footer">&copy; <?= date('Y') ?> ClaimsPro Inc.</div>
    </div>

    <div class="main-content">
        <div class="header">
            <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h1>Fire Brigade Dashboard</h1>
            <div class="user-info">
                <img src="<?= htmlspecialchars($current_user['avatar']) ?>" 
                     alt="Fire Officer Avatar" 
                     onerror="this.src='../assets/images/avatars/default.png'">
                <div class="user-details">
                    <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                    <span class="user-role"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $user_role))) ?></span>
                </div>
            </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>Welcome, <?= htmlspecialchars($full_name) ?>!</h2>
            </div>
            <p class="welcome-message">Manage fire incident reports and related tasks.</p>
            <p class="current-time">Current Time: <?= date('l, F j, Y, g:i:s A T', time()) ?></p>
            
            <div class="dashboard-links">
                <ul>
                    <li>
                        <a href="../official/submit_report.php">
                            <i class="fas fa-fire"></i> Submit a New Fire Incident Report
                        </a>
                        <p>File a report detailing a fire incident involving a member.</p>
                    </li>
                    <li>
                        <a href="view_my_reports.php">
                            <i class="fas fa-list-alt"></i> View Reports You Submitted
                        </a>
                        <p>Track the status of fire incident reports you have filed.</p>
                    </li>
                </ul>
            </div>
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