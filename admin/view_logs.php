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

// --- Pagination Configuration ---
$results_per_page = 25; // Number of logs per page
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['default' => 1, 'min_range' => 1]]);
$offset = ($page - 1) * $results_per_page;

// --- Filtering Logic ---
// Get filter parameters from GET request (for bookmarking/pagination)
// Use FILTER_DEFAULT for potentially empty strings, trim later
$filter_user = trim(filter_input(INPUT_GET, 'filter_user', FILTER_DEFAULT) ?? '');
$filter_action = trim(filter_input(INPUT_GET, 'filter_action', FILTER_DEFAULT) ?? '');
$filter_start_date = trim(filter_input(INPUT_GET, 'filter_start_date', FILTER_DEFAULT) ?? '');
$filter_end_date = trim(filter_input(INPUT_GET, 'filter_end_date', FILTER_DEFAULT) ?? '');


// --- Build SQL Query Dynamically ---
$sql_base = "FROM system_logs sl LEFT JOIN users u ON sl.user_id = u.id";
$where_clauses = [];
$params = [];

// Add date filters
$start_date_time = !empty($filter_start_date) ? $filter_start_date . ' 00:00:00' : null;
$end_date_time = !empty($filter_end_date) ? $filter_end_date . ' 23:59:59' : null;

if ($start_date_time) {
    $where_clauses[] = "sl.logged_at >= :start_date";
    $params[':start_date'] = $start_date_time;
}
if ($end_date_time) {
    $where_clauses[] = "sl.logged_at <= :end_date";
    $params[':end_date'] = $end_date_time;
}

// Add user filter (searches username or user_id if input is numeric)
if (!empty($filter_user)) {
    if (is_numeric($filter_user)) {
        $where_clauses[] = "(u.username LIKE :user_like OR sl.user_id = :user_id)";
        $params[':user_like'] = '%' . $filter_user . '%';
        $params[':user_id'] = (int)$filter_user;
    } else {
        $where_clauses[] = "u.username LIKE :user_like";
        $params[':user_like'] = '%' . $filter_user . '%';
    }
}

// Add action filter
if (!empty($filter_action)) {
    $where_clauses[] = "sl.action LIKE :action";
    $params[':action'] = '%' . $filter_action . '%';
}

// Construct WHERE clause
$sql_where = '';
if (!empty($where_clauses)) {
    $sql_where = " WHERE " . implode(" AND ", $where_clauses);
}

// --- Fetch Total Count for Pagination ---
$total_results = 0;
$total_pages = 1;
$count_error = '';
try {
    $sql_count = "SELECT COUNT(sl.id) " . $sql_base . $sql_where;
    $stmt_count = $pdo->prepare($sql_count);
    $stmt_count->execute($params);
    $total_results = (int)$stmt_count->fetchColumn();
    $total_pages = $results_per_page > 0 ? ceil($total_results / $results_per_page) : 1;
    if ($total_pages < 1) $total_pages = 1; // Ensure at least one page

    // Adjust page number if it's out of bounds
    if ($page > $total_pages && $total_pages > 0) {
        $page = $total_pages;
        $offset = ($page - 1) * $results_per_page;
    } elseif ($page < 1) {
        $page = 1;
        $offset = 0;
    }

} catch (PDOException $e) {
    $count_error = "Error counting log entries: " . $e->getMessage();
    error_log("View Logs Count Error: " . $e->getMessage());
}

// --- Fetch Logs for Current Page ---
$logs = [];
$fetch_error = '';
if (empty($count_error)) { // Only fetch if count succeeded
    try {
        $sql_select = "SELECT sl.id, sl.logged_at, sl.action, sl.details, sl.user_id, u.username "
                    . $sql_base . $sql_where
                    . " ORDER BY sl.logged_at DESC LIMIT :limit OFFSET :offset";

        $stmt_select = $pdo->prepare($sql_select);
        // Bind common params
        foreach ($params as $key => $val) {
            // Determine type (needed for user ID)
            $type = ($key === ':user_id') ? PDO::PARAM_INT : PDO::PARAM_STR;
            $stmt_select->bindValue($key, $val, $type);
        }
        // Bind LIMIT and OFFSET as integers
        $stmt_select->bindValue(':limit', $results_per_page, PDO::PARAM_INT);
        $stmt_select->bindValue(':offset', $offset, PDO::PARAM_INT);

        $stmt_select->execute();
        $logs = $stmt_select->fetchAll(PDO::FETCH_ASSOC);

    } catch (PDOException $e) {
        $fetch_error = "Error fetching log entries: " . $e->getMessage();
        error_log("View Logs Fetch Error: " . $e->getMessage());
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>System Logs - Admin | ClaimsPro</title>
    <style>
        /* --- Base CSS & Layout CSS (Same as other admin pages) --- */
        :root { /* Theme variables */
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

        /* Filter Form Styling */
        .filter-form { background-color: #f8f9fa; padding: 20px; border-radius: 6px; border: 1px solid var(--oxford-gray); margin-bottom: 30px; }
        .filter-form h3 { margin-top: 0; margin-bottom: 20px; color: var(--oxford-blue); font-size: 1.2rem; }
        .form-row { display: flex; flex-wrap: wrap; gap: 15px; margin-bottom: 15px; }
        .form-group { flex: 1; min-width: 180px; }
        .form-group label { display: block; margin-bottom: 5px; font-weight: 500; font-size: 0.85rem; color: #495057; }
        .form-group input[type="text"], .form-group input[type="date"] {
            width: 100%;
            padding: 8px 10px;
            border: 1px solid #ced4da;
            border-radius: 4px;
            font-size: 0.9rem;
        }
        .form-actions { margin-top: 15px; }
        .filter-btn {
            background-color: var(--info-blue);
            color: white; padding: 8px 15px; border: none; border-radius: 4px;
            font-weight: 500; cursor: pointer; transition: background-color 0.3s;
            display: inline-flex; align-items: center; font-size: 0.9rem;
        }
        .filter-btn i { margin-right: 6px; }
        .filter-btn:hover { background-color: #1a8ae0; }
        .reset-btn {
            background-color: #6c757d; /* Gray */
             color: white; padding: 8px 15px; border: none; border-radius: 4px;
            font-weight: 500; cursor: pointer; transition: background-color 0.3s;
            display: inline-flex; align-items: center; font-size: 0.9rem; margin-left: 10px; text-decoration: none;
        }
         .reset-btn i { margin-right: 6px; }
        .reset-btn:hover { background-color: #5a6268; }


        /* Log Table Styling */
        .logs-table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        .logs-table th, .logs-table td { border: 1px solid var(--oxford-gray); padding: 10px 12px; text-align: left; vertical-align: top; font-size: 0.9rem; }
        .logs-table thead { background-color: var(--oxford-blue); color: white; }
        .logs-table thead th { font-weight: 600; text-transform: uppercase; font-size: 0.85rem; white-space: nowrap; }
        .logs-table tbody tr:nth-child(even) { background-color: #f8f9fa; }
        .logs-table tbody tr:hover { background-color: #e9ecef; }
        .logs-table td.log-details { font-size: 0.85rem; color: #444; white-space: pre-wrap; word-break: break-word; max-width: 400px; } /* Limit details width */
        .logs-table td.log-time { white-space: nowrap; }
        .logs-table td.log-user { white-space: nowrap; font-weight: 500; }

        /* Pagination Styling */
        .pagination { margin-top: 25px; text-align: center; padding-bottom: 10px; }
        .pagination a, .pagination span {
            display: inline-block;
            padding: 8px 14px;
            margin: 0 3px;
            border: 1px solid var(--oxford-gray);
            border-radius: 4px;
            text-decoration: none;
            color: var(--oxford-blue);
            background-color: white;
            transition: background-color 0.3s, color 0.3s;
            font-size: 0.9rem;
        }
        .pagination a:hover { background-color: #e9ecef; }
        .pagination span.current-page { background-color: var(--oxford-blue); color: white; border-color: var(--oxford-blue); font-weight: 600; }
        .pagination span.disabled { color: #adb5bd; background-color: #f8f9fa; border-color: var(--oxford-gray); cursor: default; }

        .error-message { color: #721c24; background-color: #f8d7da; border: 1px solid #f5c6cb; padding: 15px; border-radius: 6px; margin-bottom: 20px; }
        .no-results { text-align: center; padding: 20px; color: #6c757d; }

         /* Responsive */
        @media (max-width: 768px) {
             .main-content { margin-left: 0; width: 100%; }
             body.sidebar-collapsed .main-content { margin-left: 0; width: 100%; }
             .table-container { overflow-x: auto; }
             .logs-table { min-width: 800px; }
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
            <li><a href="review_claims.php"><i class="fas fa-check-circle"></i> <span>Review Claims</span></a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
            <li><a href="view_logs.php" class="active"><i class="fas fa-clipboard-list"></i> <span>System Logs</span></a></li>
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
                <h2>System Activity Logs</h2>
            </div>

            <form action="view_logs.php" method="GET" class="filter-form">
                <h3>Filter Logs</h3>
                <div class="form-row">
                    <div class="form-group">
                        <label for="filter_user">User (Username or ID):</label>
                        <input type="text" id="filter_user" name="filter_user" value="<?= htmlspecialchars($filter_user) ?>">
                    </div>
                    <div class="form-group">
                        <label for="filter_action">Action:</label>
                        <input type="text" id="filter_action" name="filter_action" value="<?= htmlspecialchars($filter_action) ?>">
                    </div>
                </div>
                 <div class="form-row">
                     <div class="form-group">
                        <label for="filter_start_date">Start Date:</label>
                        <input type="date" id="filter_start_date" name="filter_start_date" value="<?= htmlspecialchars($filter_start_date) ?>">
                    </div>
                     <div class="form-group">
                        <label for="filter_end_date">End Date:</label>
                        <input type="date" id="filter_end_date" name="filter_end_date" value="<?= htmlspecialchars($filter_end_date) ?>">
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="filter-btn"><i class="fas fa-filter"></i> Apply Filters</button>
                    <a href="view_logs.php" class="reset-btn"><i class="fas fa-undo"></i> Reset Filters</a>
                </div>
            </form>

            <div class="log-display">
                 <h3>
                     Log Entries
                     <small style="font-weight: normal; font-size: 0.9rem; color: #555;">
                         (Showing page <?= $page ?> of <?= $total_pages ?>, Total: <?= $total_results ?>)
                     </small>
                 </h3>

                 <?php if ($count_error): ?>
                    <p class="error-message"><?= htmlspecialchars($count_error) ?></p>
                 <?php elseif ($fetch_error): ?>
                    <p class="error-message"><?= htmlspecialchars($fetch_error) ?></p>
                 <?php elseif (empty($logs)): ?>
                    <p class="no-results">No log entries found matching your criteria.</p>
                 <?php else: ?>
                    <div class="table-container">
                        <table class="logs-table">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Timestamp</th>
                                    <th>User</th>
                                    <th>Action</th>
                                    <th>Details</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($logs as $log): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($log['id']) ?></td>
                                        <td class="log-time"><?= htmlspecialchars(date('Y-m-d H:i:s', strtotime($log['logged_at']))) ?></td>
                                        <td class="log-user"><?= htmlspecialchars($log['username'] ?? ($log['user_id'] ? 'User #'.$log['user_id'] : 'System')) ?></td>
                                        <td><?= htmlspecialchars($log['action']) ?></td>
                                        <td class="log-details"><?= nl2br(htmlspecialchars($log['details'] ?? '')) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if ($total_pages > 1): ?>
                        <div class="pagination">
                            <?php
                            // Build base URL for pagination links, preserving filters
                            $query_params = http_build_query([
                                'filter_user' => $filter_user,
                                'filter_action' => $filter_action,
                                'filter_start_date' => $filter_start_date,
                                'filter_end_date' => $filter_end_date
                            ]);
                            $base_url = "view_logs.php?" . rtrim($query_params, '&'); // Remove trailing & if no params

                            // Previous Link
                            if ($page > 1) {
                                echo '<a href="' . $base_url . '&page=' . ($page - 1) . '">&laquo; Previous</a>';
                            } else {
                                echo '<span class="disabled">&laquo; Previous</span>';
                            }

                            // Page Number Links (simplified example: show few pages around current)
                            $range = 2; // Number of links before and after current page
                            $start_range = max(1, $page - $range);
                            $end_range = min($total_pages, $page + $range);

                            if ($start_range > 1) {
                                echo '<a href="' . $base_url . '&page=1">1</a>';
                                if ($start_range > 2) {
                                    echo '<span class="disabled">...</span>';
                                }
                            }

                            for ($i = $start_range; $i <= $end_range; $i++) {
                                if ($i == $page) {
                                    echo '<span class="current-page">' . $i . '</span>';
                                } else {
                                    echo '<a href="' . $base_url . '&page=' . $i . '">' . $i . '</a>';
                                }
                            }

                             if ($end_range < $total_pages) {
                                 if ($end_range < $total_pages - 1) {
                                     echo '<span class="disabled">...</span>';
                                 }
                                echo '<a href="' . $base_url . '&page=' . $total_pages . '">' . $total_pages . '</a>';
                            }

                            // Next Link
                            if ($page < $total_pages) {
                                echo '<a href="' . $base_url . '&page=' . ($page + 1) . '">Next &raquo;</a>';
                            } else {
                                echo '<span class="disabled">Next &raquo;</span>';
                            }
                            ?>
                        </div>
                     <?php endif; ?>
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
