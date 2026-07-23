<?php
// doctor/view_my_reports.php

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

// Initialize variables with defaults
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
$fetch_error = '';
$reports = [];

// --- Fetch Reports ---
try {
    $sql = "SELECT ir.id, ir.incident_type, ir.status, ir.submitted_at,
                   u_member.username AS member_username, u_member.id AS member_id
            FROM incident_reports ir
            JOIN users u_member ON ir.member_id = u_member.id
            WHERE ir.submitted_by_user_id = :submitter_id
            ORDER BY ir.submitted_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->bindParam(':submitter_id', $doctor_id, PDO::PARAM_INT);
    $stmt->execute();
    $reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

} catch (PDOException $e) {
    error_log("Doctor View Reports Error (ID: $doctor_id): " . $e->getMessage());
    $fetch_error = "Could not retrieve reports. Please try again later.";
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Submitted Reports - Dr. <?= htmlspecialchars($full_name) ?> | ClaimsPro</title>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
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
            border-bottom: 1px solid var(--oxford-gray);
        }
        .page-header h2 { margin: 0; color: var(--oxford-blue); }

        /* --- Table --- */
        .table-container { overflow-x: auto; margin-top: var(--spacing-lg); }
        .reports-table {
            width: 100%; border-collapse: collapse; font-size: 0.95rem;
        }
        .reports-table th, .reports-table td {
            border: 1px solid var(--oxford-gray); padding: var(--spacing-md);
            text-align: left; vertical-align: middle;
        }
        .reports-table thead { background: var(--oxford-blue); color: white; }
        .reports-table tbody tr:nth-child(even) { background: var(--oxford-white); }
        .reports-table tbody tr:hover { background: var(--oxford-gray); }

        /* --- Status Badges --- */
        .status-badge {
            display: inline-block; padding: var(--spacing-xs) var(--spacing-sm);
            border-radius: 15px; font-size: 0.8rem; font-weight: 600;
            text-transform: capitalize; white-space: nowrap;
        }
        .status-pending { background: var(--pending-bg); color: var(--pending-text); }
        .status-under_review { background: var(--review-bg); color: var(--review-text); }
        .status-approved { background: var(--approved-bg); color: var(--approved-text); }
        .status-rejected { background: var(--rejected-bg); color: var(--rejected-text); }

        /* --- Buttons --- */
        .action-btn {
            display: inline-flex; align-items: center; padding: var(--spacing-xs) var(--spacing-sm);
            margin-right: var(--spacing-xs); border-radius: var(--radius-sm); text-decoration: none;
            background: var(--info-blue); color: white; font-size: 0.85rem;
            transition: all 0.2s ease;
        }
        .action-btn:hover { background: #1a8ae0; transform: translateY(-1px); }

        /* --- Messages --- */
        .error-message {
            color: var(--rejected-text); background: var(--rejected-bg);
            padding: var(--spacing-md); border-radius: var(--radius-md);
            margin-bottom: var(--spacing-lg);
        }
        .no-reports {
            text-align: center; padding: var(--spacing-lg); color: #6c757d;
            background: var(--oxford-white); border: 1px dashed var(--oxford-gray);
            border-radius: var(--radius-md); margin-top: var(--spacing-lg);
        }

        /* --- Responsive --- */
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-content { margin-left: 0; width: 100%; }
            body.sidebar-collapsed .sidebar { width: 100%; }
            .header { flex-direction: column; align-items: flex-start; gap: var(--spacing-md); }
            .user-info { align-self: flex-end; }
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
            <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>">
                <i class="fas fa-tachometer-alt"></i> <span>Dashboard</span>
            </a></li>
            <li><a href="../official/submit_report.php">
                <i class="fas fa-file-medical"></i> <span>Submit Report</span>
            </a></li>
            <li><a href="view_my_reports.php" class="active">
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
            <h1>My Submitted Reports</h1>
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
                <h2>Care Cost Reports Filed By You</h2>
            </div>

            <?php if (!empty($fetch_error)): ?>
                <div class="error-message"><?= htmlspecialchars($fetch_error) ?></div>
            <?php elseif (empty($reports)): ?>
                <div class="no-reports">You haven't submitted any reports yet.</div>
            <?php else: ?>
                <div class="table-container">
                    <table class="reports-table">
                        <thead>
                            <tr>
                                <th>Report ID</th>
                                <th>Subject</th>
                                <th>Member</th>
                                <th>Date Submitted</th>
                                <th>Status</th>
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