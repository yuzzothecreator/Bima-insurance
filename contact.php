<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
$message = $_SESSION['contact_message'] ?? null;
$message_type = $_SESSION['contact_message_type'] ?? '';
unset($_SESSION['contact_message'], $_SESSION['contact_message_type']);

$pageTitle = 'Contact Us | ClaimsPro';
require_once __DIR__ . '/includes/public_header.php';
?>

<main class="page-shell">
    <div class="panel">
        <h1>Contact us</h1>
        <p class="lead">
            Questions about ClaimsPro, onboarding, or support — send a message and we will respond during business hours.
        </p>

        <?php if ($message): ?>
            <div class="message <?= $message_type === 'success' ? 'message-success' : 'message-error' ?>">
                <i class="fas <?= $message_type === 'success' ? 'fa-check-circle' : 'fa-triangle-exclamation' ?>"></i>
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <div class="grid-3" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:2rem;margin-top:1rem;">
            <div>
                <h2 style="margin:0 0 1rem;color:var(--navy);font-size:1.15rem;">Get in touch</h2>
                <ul style="list-style:none;padding:0;margin:0;color:var(--muted);">
                    <li style="display:flex;gap:0.75rem;margin-bottom:1rem;"><i class="fas fa-location-dot" style="color:var(--teal);width:1.2rem;"></i> Arusha, Tanzania</li>
                    <li style="display:flex;gap:0.75rem;margin-bottom:1rem;"><i class="fas fa-phone" style="color:var(--teal);width:1.2rem;"></i> +255 754 123 456</li>
                    <li style="display:flex;gap:0.75rem;margin-bottom:1rem;"><i class="fas fa-envelope" style="color:var(--teal);width:1.2rem;"></i> contact@claimspro.com</li>
                    <li style="display:flex;gap:0.75rem;"><i class="fas fa-clock" style="color:var(--teal);width:1.2rem;"></i> Mon–Fri, 09:00–17:00</li>
                </ul>
            </div>
            <div style="grid-column:span 1;">
                <form action="contact_action.php" method="POST">
                    <div class="form-group">
                        <label for="name">Your name</label>
                        <input type="text" id="name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="email">Email</label>
                        <input type="email" id="email" name="email" required>
                    </div>
                    <div class="form-group">
                        <label for="message">Message</label>
                        <textarea id="message" name="message" rows="6" required></textarea>
                    </div>
                    <button type="submit" class="btn btn-navy">Send message</button>
                </form>
            </div>
        </div>
    </div>
</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
