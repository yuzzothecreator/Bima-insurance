<?php
// fire_brigade/view_my_reports.php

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

// Database Connection
require_once '../includes/db.php';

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
$reports = [];
$fetch_error = '';

// Fetch Reports
try {
    $sql = "SELECT
                ir.id,
                ir.incident_type,
                ir.status,
                ir.submitted_at,
                u_member.username AS member_username,
                u_member.id AS member_id
            FROM
                incident_reports ir
            JOIN
                users u_member ON ir.member_id = u_member.id
            WHERE
                ir.submitted_by_user_id = :submitter_id
            ORDER BY
                ir.submitted_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':submitter_id', $fire_officer_id, PDO::PARAM_INT);
    $stmt->execute();
    $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Fire Brigade View Reports Error (Officer ID: $fire_officer_id): " . $e->getMessage());
    $fetch_error = "Could not retrieve your submitted reports at this time. Please try again later.";
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Submitted Reports - <?= htmlspecialchars($full_name) ?> | ClaimsPro</title>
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
            --pending-bg: #fff3cd;
            --pending-text: #856404;
            --review-bg: #cfe2ff;
            --review-text: #0a58ca;
            --approved-bg: #d1e7dd;
            --approved-text: #0f5132;
            --rejected-bg: #f8d7da;
            --rejected-text: #842029;
            --assessed-bg: #e2e3e5;
            --assessed-text: #41464b;
            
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

        /* --- Table Styles --- */
        .table-container {
            overflow-x: auto;
            margin-top: var(--spacing-lg);
            border-radius: var(--radius-md);
            box-shadow: var(--shadow-sm);
        }

        .reports-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.95rem;
        }

        .reports-table th,
        .reports-table td {
            border: 1px solid var(--oxford-gray);
            padding: var(--spacing-md) var(--spacing-lg);
            text-align: left;
            vertical-align: middle;
        }

        .reports-table thead {
            background-color: var(--oxford-blue);
            color: white;
        }

        .reports-table thead th {
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.85rem;
            letter-spacing: 0.5px;
        }

        .reports-table tbody tr:nth-child(even) {
            background-color: var(--oxford-white);
        }

        .reports-table tbody tr:hover {
            background-color: var(--oxford-gray);
        }

        /* --- Status Badges --- */
        .status-badge {
            display: inline-block;
            padding: var(--spacing-xs) var(--spacing-sm);
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: capitalize;
            white-space: nowrap;
            border: 1px solid transparent;
        }

        .status-pending {
            background-color: var(--pending-bg);
            color: var(--pending-text);
            border-color: var(--pending-text);
        }

        .status-under_review {
            background-color: var(--review-bg);
            color: var(--review-text);
            border-color: var(--review-text);
        }

        .status-assessed {
            background-color: var(--assessed-bg);
            color: var(--assessed-text);
            border-color: var(--assessed-text);
        }

        .status-approved {
            background-color: var(--approved-bg);
            color: var(--approved-text);
            border-color: var(--approved-text);
        }

        .status-rejected {
            background-color: var(--rejected-bg);
            color: var(--rejected-text);
            border-color: var(--rejected-text);
        }

        /* --- Action Buttons --- */
        .action-btn {
            display: inline-flex;
            align-items: center;
            padding: var(--spacing-xs) var(--spacing-sm);
            margin-right: var(--spacing-xs);
            border-radius: var(--radius-sm);
            text-decoration: none;
            font-size: 0.85rem;
            border: none;
            cursor: pointer;
            transition: all var(--transition-fast);
            background-color: var(--info-blue);
            color: white;
        }

        .action-btn:hover {
            background-color: #1a8ae0;
            transform: translateY(-1px);
            box-shadow: var(--shadow-sm);
        }

        .action-btn i {
            margin-right: var(--spacing-xs);
        }

        /* --- Messages --- */
        .error-message {
            color: var(--rejected-text);
            background-color: var(--rejected-bg);
            border: 1px solid #f5c6cb;
            padding: var(--spacing-md);
            border-radius: var(--radius-md);
            margin-bottom: var(--spacing-lg);
        }

        .no-reports {
            text-align: center;
            padding: var(--spacing-xl);
            color: #6c757d;
            font-style: italic;
            background-color: var(--oxford-white);
            border: 1px dashed var(--oxford-gray);
            border-radius: var(--radius-md);
            margin-top: var(--spacing-lg);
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
        }

        @media (max-width: 576px) {
            .reports-table th,
            .reports-table td {
                padding: var(--spacing-sm);
                font-size: 0.85rem;
            }
            
            .action-btn {
                display: block;
                margin-bottom: var(--spacing-xs);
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
            <li><a href="dashboard.php">
                <i class="fas fa-tachometer-alt"></i> <span>Dashboard</span>
            </a></li>
            <li><a href="../official/submit_report.php">
                <i class="fas fa-fire"></i> <span>Submit Fire Incident</span>
            </a></li>
            <li><a href="view_my_reports.php" class="active">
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
            <h1>My Submitted Reports</h1>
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
                <h2>Fire Incident Reports Filed By You</h2>
            </div>

            <?php if (!empty($fetch_error)): ?>
                <p class="error-message"><?= htmlspecialchars($fetch_error) ?></p>
            <?php elseif (empty($reports)): ?>
                <p class="no-reports">You have not submitted any fire incident reports yet.</p>
            <?php else: ?>
                <div class="table-container">
                    <table class="reports-table">
                        <thead>
                            <tr>
                                <th>Report ID</th>
                                <th>Incident Type</th>
                                <th>Member Involved</th>
                                <th>Date Submitted</th>
                                <th>Current Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($reports as $report): ?>
                                <tr>
                                    <td>#<?= htmlspecialchars($report['id']) ?></td>
                                    <td><?= htmlspecialchars($report['incident_type'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars($report['member_username'] ?? 'N/A') ?></td>
                                    <td><?= htmlspecialchars(date('M d, Y H:i', strtotime($report['submitted_at']))) ?></td>
                                    <td>
                                        <span class="status-badge status-<?= htmlspecialchars(str_replace(' ', '_', strtolower($report['status']))) ?>">
                                            <?= htmlspecialchars(ucwords(str_replace('_', ' ', $report['status']))) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <a href="view_report_details.php?id=<?= htmlspecialchars($report['id']) ?>" 
                                           class="action-btn" title="View Details">
                                            <i class="fas fa-eye"></i> Details
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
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