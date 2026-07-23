<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$currentPage = basename($_SERVER['SCRIPT_NAME']);
$isLoggedIn = isset($_SESSION['user']['id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle ?? 'ClaimsPro') ?></title>
    <link rel="stylesheet" href="assets/css/app.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body>
<header class="site-nav">
    <a class="brand" href="index.php">
        <span class="brand-mark">CP</span>
        ClaimsPro
    </a>
    <nav>
        <a href="index.php" class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">Home</a>
        <a href="about.php" class="<?= $currentPage === 'about.php' ? 'active' : '' ?>">About</a>
        <a href="services.php" class="<?= $currentPage === 'services.php' ? 'active' : '' ?>">Services</a>
        <a href="contact.php" class="<?= $currentPage === 'contact.php' ? 'active' : '' ?>">Contact</a>
        <?php if ($isLoggedIn): ?>
            <?php
            $role = $_SESSION['user']['role'] ?? 'member';
            $dashMap = [
                'admin' => 'admin/dashboard.php',
                'company_admin' => 'company_admin/dashboard.php',
                'assessor' => 'assessor/dashboard.php',
                'member' => 'member/dashboard.php',
                'police' => 'police/dashboard.php',
                'fire_brigade' => 'fire_brigade/dashboard.php',
                'local_gov' => 'local_gov/dashboard.php',
                'doctor' => 'Doctor/dashboard.php',
            ];
            $dash = $dashMap[$role] ?? 'member/dashboard.php';
            ?>
            <a href="<?= htmlspecialchars($dash) ?>">Dashboard</a>
            <a href="logout.php">Logout</a>
        <?php else: ?>
            <a href="login.php">Login</a>
            <a class="nav-cta" href="register.php">Register</a>
        <?php endif; ?>
    </nav>
</header>
