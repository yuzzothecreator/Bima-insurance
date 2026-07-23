<?php
$pageTitle = 'ClaimsPro — Insurance Claims Management';
require_once __DIR__ . '/includes/public_header.php';
$isLoggedIn = isset($_SESSION['user']['id']);
?>

<section class="hero">
    <div class="hero-inner">
        <span class="eyebrow">Insurance claims, digitized</span>
        <h1>Fast, transparent claims from report to settlement</h1>
        <p>
            ClaimsPro connects members, insurers, assessors, and official bodies
            in one secure workflow — so every claim moves with clarity.
        </p>
        <div class="hero-actions">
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
                <a class="btn btn-primary" href="<?= htmlspecialchars($dash) ?>"><i class="fas fa-gauge-high"></i> Go to dashboard</a>
            <?php else: ?>
                <a class="btn btn-primary" href="register.php"><i class="fas fa-user-plus"></i> Get started</a>
                <a class="btn btn-secondary" href="login.php"><i class="fas fa-right-to-bracket"></i> Sign in</a>
            <?php endif; ?>
            <a class="btn btn-secondary" href="services.php">View services</a>
        </div>
    </div>
</section>

<section class="section">
    <div class="section-inner">
        <div class="section-head">
            <h2>Built for every party in the claim</h2>
            <p>One platform for members, companies, assessors, and public authorities.</p>
        </div>
        <div class="grid-3">
            <article class="card">
                <div class="icon"><i class="fas fa-file-circle-plus"></i></div>
                <h3>Submit digitally</h3>
                <p>File claims and evidence online — photos, documents, and official reports in one place.</p>
            </article>
            <article class="card">
                <div class="icon"><i class="fas fa-clipboard-check"></i></div>
                <h3>Assess with clarity</h3>
                <p>Assessors and admins review cases with full context and status tracking.</p>
            </article>
            <article class="card">
                <div class="icon"><i class="fas fa-bell"></i></div>
                <h3>Stay informed</h3>
                <p>Notifications keep members and teams updated as each stage completes.</p>
            </article>
        </div>
    </div>
</section>

<section class="section" style="padding-top:0;">
    <div class="section-inner panel" style="display:flex;flex-wrap:wrap;gap:1.5rem;align-items:center;justify-content:space-between;">
        <div style="max-width:520px;">
            <h2 style="margin:0 0 0.5rem;color:var(--navy);letter-spacing:-0.02em;">Ready to process claims professionally?</h2>
            <p style="margin:0;color:var(--muted);">Register as a member or sign in to your role dashboard.</p>
        </div>
        <div style="display:flex;gap:0.75rem;flex-wrap:wrap;">
            <a class="btn btn-navy" href="register.php">Create account</a>
            <a class="btn btn-outline" href="about.php">About ClaimsPro</a>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
