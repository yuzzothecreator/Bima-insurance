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

// --- User Information (for header/sidebar) ---
$current_user = [
    'id'        => $_SESSION['user']['id'] ?? null,
    'full_name' => $_SESSION['user']['full_name'] ?? $_SESSION['user']['username'] ?? 'Admin',
    'username'  => $_SESSION['user']['username'] ?? 'admin_user',
    'role'      => $_SESSION['user']['role'],
    'avatar'    => $_SESSION['user']['avatar'] ?? '../assets/images/avatars/default.png'
];
$user_role = $current_user['role'];
$full_name = $current_user['full_name'];

// --- Report Generation Logic ---
$report_type = $_POST['report_type'] ?? null; // Get selected report type from POST
$filter_status = $_POST['filter_status'] ?? ''; // Optional filter
$filter_start_date = $_POST['filter_start_date'] ?? '';
$filter_end_date = $_POST['filter_end_date'] ?? '';

$report_data = [];
$report_title = '';
$report_error = '';

if ($_SERVER["REQUEST_METHOD"] == "POST" && $report_type) {

    // Basic Date Validation (add more robust validation if needed)
    $start_date = !empty($filter_start_date) ? $filter_start_date . ' 00:00:00' : '1970-01-01 00:00:00';
    $end_date = !empty($filter_end_date) ? $filter_end_date . ' 23:59:59' : date('Y-m-d H:i:s'); // Default to now

    try {
        // --- Generate Report Based on Type ---
        if ($report_type === 'claims_summary') {
            $report_title = "Claims Summary Report";
            if ($filter_status) $report_title .= " (Status: " . ucfirst($filter_status) . ")";
            if ($filter_start_date || $filter_end_date) $report_title .= " (From: $filter_start_date To: $filter_end_date)";

            $sql = "SELECT
                        ir.id, ir.incident_type, ir.status, ir.submitted_at,
                        u.full_name AS member_name,
                        ca.decision, ca.decision_at, ca.remarks, appr.full_name as approver_name,
                        da.estimated_cost, assess.full_name as assessor_name
                    FROM incident_reports ir
                    JOIN users u ON ir.member_id = u.id
                    LEFT JOIN claim_approvals ca ON ir.id = ca.report_id
                    LEFT JOIN users appr ON ca.approved_by = appr.id
                    LEFT JOIN damage_assessments da ON ir.id = da.report_id
                    LEFT JOIN users assess ON da.assessor_id = assess.id
                    WHERE ir.submitted_at BETWEEN :start_date AND :end_date";

            $params = [':start_date' => $start_date, ':end_date' => $end_date];

            if (!empty($filter_status)) {
                $sql .= " AND ir.status = :status";
                $params[':status'] = $filter_status;
            }
            // Note: This might fetch multiple approval/assessment records per claim if not handled carefully.
            // For a simple summary, consider fetching only latest or aggregate data.
            $sql .= " ORDER BY ir.submitted_at DESC";

            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        } elseif ($report_type === 'user_activity') {
            $report_title = "User Activity Report";
             if ($filter_start_date || $filter_end_date) $report_title .= " (Registered: $filter_start_date To: $filter_end_date)";

            // Example: Count submitted claims per member
            // More complex queries needed for assessor/admin activity counts
             $sql = "SELECT
                        u.id, u.username, u.full_name, u.role, u.created_at,
                        COUNT(DISTINCT ir.id) AS submitted_claims_count
                    FROM users u
                    LEFT JOIN incident_reports ir ON u.id = ir.member_id AND u.role = 'member'
                    WHERE u.created_at BETWEEN :start_date AND :end_date
                    GROUP BY u.id, u.username, u.full_name, u.role, u.created_at
                    ORDER BY u.id ASC";

             $stmt = $pdo->prepare($sql);
             $stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
             $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

        } elseif ($report_type === 'system_logs') {
             $report_title = "System Log Report";
             if ($filter_start_date || $filter_end_date) $report_title .= " (From: $filter_start_date To: $filter_end_date)";

             $sql = "SELECT sl.id, sl.action, sl.details, sl.logged_at, u.username
                    FROM system_logs sl
                    LEFT JOIN users u ON sl.user_id = u.id
                    WHERE sl.logged_at BETWEEN :start_date AND :end_date
                    ORDER BY sl.logged_at DESC
                    LIMIT 500"; // Add a limit for performance

             $stmt = $pdo->prepare($sql);
             $stmt->execute([':start_date' => $start_date, ':end_date' => $end_date]);
             $report_data = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
        // Add more report types here...

    } catch (PDOException $e) {
        $report_error = "Error generating report: " . $e->getMessage();
        error_log("Report Generation Error ($report_type): " . $e->getMessage());
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports - Admin | ClaimsPro</title>
    <style>
        /* --- Base CSS & Layout CSS (Same as other admin pages) --- */
        :root { /* Add theme variables */
             --oxford-blue: #002147; --oxford-light-blue: #6fa8dc; --oxford-gold: #ffd700;
            --oxford-white: #f8f8f8; --oxford-gray: #e6e6e6; --success-green: #4CAF50;
            --warning-orange: #FF9800; --error-red: #F44336; --info-blue: #2196F3;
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
        .page-header { margin-bottom: 25px; border-bottom: 1px solid var(--oxford-gray); padding-bottom: 15px;}
        .page-header h2 { color: var(--oxford-blue); margin: 0; }

        /* Form Styling */
        .report-form { background-color: #f8f9fa; padding: 20px; border-radius: 6px; border: 1px solid var(--oxford-gray); margin-bottom: 30px; }
        .report-form h3 { margin-top: 0; margin-bottom: 20px; color: var(--oxford-blue); }
        .form-row { display: flex; flex-wrap: wrap; gap: 20px; margin-bottom: 15px; }
        .form-group { flex: 1; min-width: 200px; } /* Allow fields to grow and wrap */
        .form-group label { display: block; margin-bottom: 6px; font-weight: 500; font-size: 0.9rem; }
        .form-group select, .form-group input[type="date"] {
            width: 100%;
            padding: 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-size: 0.95rem;
        }
        .form-actions { margin-top: 20px; }
        .submit-btn {
            background-color: var(--success-green);
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            font-weight: 500;
            cursor: pointer;
            transition: background-color 0.3s;
            display: inline-flex;
            align-items: center;
        }
        .submit-btn i { margin-right: 8px; }
        .submit-btn:hover { background-color: #45a049; }

        /* Report Display Area */
        .report-display { margin-top: 30px; }
        .report-display h3 { margin-bottom: 15px; color: var(--oxford-blue); }
        .report-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .report-table th, .report-table td { border: 1px solid var(--oxford-gray); padding: 10px 12px; text-align: left; vertical-align: middle; font-size: 0.9rem; }
        .report-table thead { background-color: var(--oxford-blue); color: white; }
        .report-table thead th { font-weight: 600; text-transform: uppercase; font-size: 0.85rem; }
        .report-table tbody tr:nth-child(even) { background-color: #f8f9fa; }
        .report-table tbody tr:hover { background-color: #e9ecef; }
        .report-table td.numeric { text-align: right; }
        .report-table td.capitalize { text-transform: capitalize; }
        .no-results { text-align: center; padding: 20px; color: #6c757d; }
        .error-message { color: #721c24; background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 15px; border-radius: 6px; margin-bottom: 20px; }

        /* Responsive */
        @media (max-width: 768px) {
             .main-content { margin-left: 0; width: 100%; }
             body.sidebar-collapsed .main-content { margin-left: 0; width: 100%; }
             .table-container { overflow-x: auto; }
             .report-table { min-width: 800px; } /* Adjust as needed */
        }
        @media (max-width: 576px) {
            body { flex-direction: column; }
            .sidebar { width: 100%; height: auto; position: relative; flex-direction: row; align-items: center; padding: 5px 10px; }
            /* ... other mobile sidebar styles ... */
            .main-content { margin-left: 0; width: 100%; padding: 15px; }
            .header { flex-direction: column; align-items: flex-start; }
            .sidebar-toggle-btn { display: none; }
            .user-info { width: 100%; justify-content: flex-start; margin-top: 10px; }
            .form-row { flex-direction: column; gap: 15px; }
            .form-group { min-width: 100%; }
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
            <li><a href="review_claims.php"><i class="fas fa-check-circle"></i> <span>Review Claims</span></a></li>
            <li><a href="reports.php" class="active"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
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
                    <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                    <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                </div>
            </div>
        </div>

        <div class="content-wrapper">
            <div class="page-header">
                <h2>Generate Reports</h2>
            </div>

            <form action="reports.php" method="POST" class="report-form">
                <h3>Select Report Criteria</h3>
                <div class="form-row">
                    <div class="form-group">
                        <label for="report_type">Report Type:</label>
                        <select id="report_type" name="report_type" required>
                            <option value="">-- Select Report --</option>
                            <option value="claims_summary" <?= ($report_type === 'claims_summary') ? 'selected' : '' ?>>Claims Summary</option>
                            <option value="user_activity" <?= ($report_type === 'user_activity') ? 'selected' : '' ?>>User Activity</option>
                            <option value="system_logs" <?= ($report_type === 'system_logs') ? 'selected' : '' ?>>System Logs</option>
                            </select>
                    </div>
                     <div class="form-group">
                        <label for="filter_status">Claim Status (Optional):</label>
                        <select id="filter_status" name="filter_status">
                            <option value="">-- All Statuses --</option>
                            <option value="pending" <?= ($filter_status === 'pending') ? 'selected' : '' ?>>Pending</option>
                            <option value="under_review" <?= ($filter_status === 'under_review') ? 'selected' : '' ?>>Under Review</option>
                            <option value="approved" <?= ($filter_status === 'approved') ? 'selected' : '' ?>>Approved</option>
                            <option value="rejected" <?= ($filter_status === 'rejected') ? 'selected' : '' ?>>Rejected</option>
                        </select>
                    </div>
                </div>
                 <div class="form-row">
                     <div class="form-group">
                        <label for="filter_start_date">Start Date (Optional):</label>
                        <input type="date" id="filter_start_date" name="filter_start_date" value="<?= htmlspecialchars($filter_start_date) ?>">
                    </div>
                     <div class="form-group">
                        <label for="filter_end_date">End Date (Optional):</label>
                        <input type="date" id="filter_end_date" name="filter_end_date" value="<?= htmlspecialchars($filter_end_date) ?>">
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="submit-btn"><i class="fas fa-play"></i> Generate Report</button>
                </div>
            </form>

            <div class="report-display">
                <?php if ($report_error): ?>
                    <p class="error-message"><?= htmlspecialchars($report_error) ?></p>
                <?php elseif ($_SERVER["REQUEST_METHOD"] == "POST" && $report_type): ?>
                    <h3><?= htmlspecialchars($report_title) ?></h3>
                    <?php if (empty($report_data)): ?>
                        <p class="no-results">No data found matching your criteria.</p>
                    <?php else: ?>
                        <div class="table-container">
                            <table class="report-table">
                                <thead>
                                    <?php if ($report_type === 'claims_summary' && !empty($report_data)): ?>
                                        <tr>
                                            <th>ID</th><th>Member</th><th>Type</th><th>Status</th><th>Submitted</th><th>Decision</th><th>Decided At</th><th>Est. Cost</th><th>Assessor</th><th>Approver</th>
                                        </tr>
                                    <?php elseif ($report_type === 'user_activity' && !empty($report_data)): ?>
                                         <tr>
                                            <th>ID</th><th>Username</th><th>Full Name</th><th>Role</th><th>Registered</th><th>Submitted Claims</th>
                                        </tr>
                                    <?php elseif ($report_type === 'system_logs' && !empty($report_data)): ?>
                                         <tr>
                                            <th>ID</th><th>Timestamp</th><th>User</th><th>Action</th><th>Details</th>
                                        </tr>
                                    <?php endif; ?>
                                </thead>
                                <tbody>
                                    <?php if ($report_type === 'claims_summary'): ?>
                                        <?php foreach ($report_data as $row): ?>
                                            <tr>
                                                <td>#<?= htmlspecialchars($row['id']) ?></td>
                                                <td><?= htmlspecialchars($row['member_name']) ?></td>
                                                <td><?= htmlspecialchars($row['incident_type']) ?></td>
                                                <td class="capitalize"><?= htmlspecialchars($row['status']) ?></td>
                                                <td><?= htmlspecialchars(date('Y-m-d H:i', strtotime($row['submitted_at']))) ?></td>
                                                <td class="capitalize"><?= htmlspecialchars($row['decision'] ?? 'N/A') ?></td>
                                                <td><?= $row['decision_at'] ? htmlspecialchars(date('Y-m-d H:i', strtotime($row['decision_at']))) : 'N/A' ?></td>
                                                <td class="numeric"><?= $row['estimated_cost'] ? '$'.htmlspecialchars(number_format($row['estimated_cost'], 2)) : 'N/A' ?></td>
                                                <td><?= htmlspecialchars($row['assessor_name'] ?? 'N/A') ?></td>
                                                <td><?= htmlspecialchars($row['approver_name'] ?? 'N/A') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php elseif ($report_type === 'user_activity'): ?>
                                         <?php foreach ($report_data as $row): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($row['id']) ?></td>
                                                <td><?= htmlspecialchars($row['username']) ?></td>
                                                <td><?= htmlspecialchars($row['full_name']) ?></td>
                                                <td class="capitalize"><?= htmlspecialchars($row['role']) ?></td>
                                                <td><?= htmlspecialchars(date('Y-m-d', strtotime($row['created_at']))) ?></td>
                                                <td class="numeric"><?= htmlspecialchars($row['submitted_claims_count']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php elseif ($report_type === 'system_logs'): ?>
                                         <?php foreach ($report_data as $row): ?>
                                            <tr>
                                                 <td><?= htmlspecialchars($row['id']) ?></td>
                                                <td><?= htmlspecialchars(date('Y-m-d H:i:s', strtotime($row['logged_at']))) ?></td>
                                                <td><?= htmlspecialchars($row['username'] ?? 'System') ?></td>
                                                <td><?= htmlspecialchars($row['action']) ?></td>
                                                <td><?= nl2br(htmlspecialchars(substr($row['details'] ?? '', 0, 150))) . (strlen($row['details'] ?? '') > 150 ? '...' : '') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                <?php elseif ($_SERVER["REQUEST_METHOD"] != "POST"):?>
                     <p class="no-results">Please select report criteria and click "Generate Report".</p>
                <?php endif; ?>
            </div> </div> </div> <script>
        // Same toggle script as before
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
