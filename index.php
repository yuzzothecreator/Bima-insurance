<?php
// index.php - Landing Page for ClaimsPro
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
$currentPage = basename($_SERVER['SCRIPT_NAME']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Welcome to ClaimsPro - Insurance Claims Management</title>
    <style>
        /* --- Base CSS --- */
        :root {
            --oxford-blue: #002147;
            --oxford-light-blue: #6fa8dc;
            --oxford-gold: #ffd700;
            --oxford-white: #f8f8f8;
            --oxford-gray: #e6e6e6;
            --text-dark: #333;
            --text-light: #f8f8f8;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* --- BODY WITH CORRECTED BACKGROUND IMAGE --- */
        body {
            min-height: 100vh;
            color: var(--text-dark);
            transition: margin-left 0.3s ease;

            background-image: url('assets/img/baraka.jpeg');
            background-size: cover;
            /* This is the key change to center the image properly */
            background-position: center center;
            background-repeat: no-repeat;
            background-attachment: fixed;
        }

        /* --- Sidebar Styling --- */
        .sidebar {
            width: 280px;
            background-color: var(--oxford-blue);
            color: var(--text-light);
            padding: 20px 0;
            height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            transition: width 0.3s ease, padding 0.3s ease;
            box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1);
            z-index: 1000;
            display: flex;
            flex-direction: column;
            overflow: hidden;
        }
        
        /* --- Main Content Styling --- */
        .main-content {
            margin-left: 280px;
            width: calc(100% - 280px);
            padding: 30px;
            transition: margin-left 0.3s ease, width 0.3s ease;
            flex-grow: 1;
        }

        /* --- Header is now semi-transparent --- */
        .header {
            background-color: rgba(255, 255, 255, 0.9); /* 90% opaque white */
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            display: flex;
            align-items: center;
            padding: 15px 25px;
            margin-bottom: 30px;
        }
        
        /* The welcome-section is now GONE */
        .welcome-section {
            display: none;
        }

        /* --- All other original styles --- */
        .sidebar-header { padding: 0 20px 20px; border-bottom: 1px solid rgba(111, 168, 220, 0.3); margin-bottom: 20px; display: flex; align-items: center; flex-shrink: 0; transition: padding 0.3s ease, justify-content 0.3s ease; }
        .sidebar-header img { width: 40px; height: 40px; margin-right: 10px; object-fit: cover; background-color: var(--oxford-light-blue); border-radius: 4px; transition: margin 0.3s ease; display: inline-block; vertical-align: middle; }
        .sidebar-header h2 { color: var(--oxford-gold); font-size: 1.5rem; white-space: nowrap; overflow: hidden; transition: opacity 0.2s ease, width 0.3s ease; opacity: 1; width: auto; margin: 0; }
        .sidebar-menu { list-style: none; flex-grow: 1; overflow-y: auto; scrollbar-width: thin; scrollbar-color: var(--oxford-light-blue) transparent; }
        .sidebar-menu::-webkit-scrollbar { width: 6px; }
        .sidebar-menu::-webkit-scrollbar-track { background: transparent; }
        .sidebar-menu::-webkit-scrollbar-thumb { background-color: var(--oxford-light-blue); border-radius: 3px; }
        .sidebar-menu li { margin-bottom: 5px; }
        .sidebar-menu a { display: flex; align-items: center; color: var(--text-light); padding: 12px 20px; text-decoration: none; transition: background-color 0.2s, border-left-color 0.2s, padding 0.3s ease; border-left: 4px solid transparent; white-space: nowrap; overflow: hidden; }
        .sidebar-menu a:hover { background-color: rgba(255, 255, 255, 0.1); border-left-color: var(--oxford-gold); }
        .sidebar-menu a.active { background-color: rgba(255, 255, 255, 0.15); border-left-color: var(--oxford-gold); font-weight: 600; }
        .sidebar-menu i { width: 24px; min-width: 24px; text-align: center; margin-right: 12px; font-size: 1.1rem; transition: margin 0.3s ease; flex-shrink: 0; }
        .sidebar-menu span { transition: opacity 0.2s ease; opacity: 1; display: inline-block; }
        .menu-divider { height: 1px; background-color: rgba(111, 168, 220, 0.3); margin: 15px 20px; transition: opacity 0.3s ease; opacity: 1; }
        .sidebar-footer { padding: 15px 20px; margin-top: auto; border-top: 1px solid rgba(111, 168, 220, 0.3); font-size: 0.8rem; color: rgba(255, 255, 255, 0.7); white-space: nowrap; overflow: hidden; transition: opacity 0.2s ease; opacity: 1; flex-shrink: 0; }
        .sidebar-toggle-btn { background: none; border: none; color: var(--oxford-blue); font-size: 1.5rem; cursor: pointer; padding: 5px 10px; margin-right: 15px; line-height: 1; transition: color 0.2s ease; }
        .sidebar-toggle-btn:hover { color: var(--oxford-light-blue); }
        .header h1 { color: var(--oxford-blue); font-size: 1.8rem; margin: 0; }
        body.sidebar-collapsed .sidebar { width: 80px; padding-left: 0; padding-right: 0; }
        body.sidebar-collapsed .sidebar .sidebar-header { padding-left: 0; padding-right: 0; justify-content: center; }
        body.sidebar-collapsed .sidebar .sidebar-header img { margin-right: 0; }
        body.sidebar-collapsed .sidebar .sidebar-header h2 { opacity: 0; width: 0; }
        body.sidebar-collapsed .sidebar .sidebar-menu a { justify-content: center; padding-left: 5px; padding-right: 5px; }
        body.sidebar-collapsed .sidebar .sidebar-menu i { margin-right: 0; }
        body.sidebar-collapsed .sidebar .sidebar-menu span { opacity: 0; width: 0; position: absolute; pointer-events: none; }
        body.sidebar-collapsed .sidebar .menu-divider { opacity: 0; }
        body.sidebar-collapsed .sidebar .sidebar-footer { opacity: 0; }
        body.sidebar-collapsed .main-content { margin-left: 80px; width: calc(100% - 80px); }
        @media (max-width: 768px) { .sidebar-toggle-btn { display: none; } .main-content { margin-left: 0; width: 100%; } body.sidebar-collapsed .main-content { margin-left: 0; width: 100%; } }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>
    <div class="sidebar">
        <div class="sidebar-header">
            <img src="assets/images/logo.png" alt="ClaimsPro Logo" onerror="this.style.backgroundColor='var(--oxford-light-blue)'; this.alt='CP';">
            <h2>ClaimsPro</h2>
        </div>
        <ul class="sidebar-menu">
            <li><a href="index.php" class="<?= ($currentPage == 'index.php') ? 'active' : '' ?>"><i class="fas fa-home"></i> <span>Home</span></a></li>
            <li><a href="about.php" class="<?= ($currentPage == 'about.php') ? 'active' : '' ?>"><i class="fas fa-info-circle"></i> <span>About Us</span></a></li>
            <li><a href="services.php" class="<?= ($currentPage == 'services.php') ? 'active' : '' ?>"><i class="fas fa-concierge-bell"></i> <span>Services</span></a></li>
            <li><a href="contact.php" class="<?= ($currentPage == 'contact.php') ? 'active' : '' ?>"><i class="fas fa-envelope"></i> <span>Contact</span></a></li>
            <li class="menu-divider"></li>
            <?php if (isset($_SESSION['user_id'])): ?>
                <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
                <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
            <?php else: ?>
                <li><a href="login.php" class="<?= ($currentPage == 'login.php') ? 'active' : '' ?>"><i class="fas fa-sign-in-alt"></i> <span>Login</span></a></li>
                <li><a href="register.php" class="<?= ($currentPage == 'register.php') ? 'active' : '' ?>"><i class="fas fa-user-plus"></i> <span>Register</span></a></li>
            <?php endif; ?>
        </ul>
        <div class="sidebar-footer">
            &copy; <?= date('Y') ?> ClaimsPro Inc.
        </div>
    </div>

    <div class="main-content">
        <div class="header">
            <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar">
                <i class="fas fa-bars"></i>
            </button>
            <h1>Welcome to ClaimsPro</h1>
        </div>
        
        <div class="welcome-section">
            <h2>Streamline Your Insurance Claims</h2>
            <p>
                Welcome to ClaimsPro, your reliable partner for efficient and transparent
                insurance claims management. Whether you need to submit a new claim,
                track its progress, or access important documents, our platform makes it simple.
            </p>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggle = document.getElementById('sidebarToggle');
            const body = document.body;

            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', () => {
                    if (window.innerWidth > 768) {
                        body.classList.toggle('sidebar-collapsed');
                    }
                });
            }
        });
    </script>
</body>
</html>