<?php
session_start();
$message = $_SESSION['contact_message'] ?? null;
$message_type = $_SESSION['contact_message_type'] ?? '';
unset($_SESSION['contact_message'], $_SESSION['contact_message_type']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Contact Us | ClaimsPro</title>
    <style>
        /* Basic Internal CSS */
        body { font-family: 'Segoe UI', Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background-color: #f4f7f9; }
        .navbar { background-color: #002147; color: white; padding: 1rem 2rem; display: flex; justify-content: space-between; align-items: center; }
        .navbar .logo { font-size: 1.5rem; font-weight: bold; }
        .navbar nav a { color: white; text-decoration: none; margin-left: 1.5rem; }
        .navbar nav a:hover { text-decoration: underline; }
        .main-container { max-width: 1100px; margin: 2rem auto; padding: 2rem; background-color: #fff; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); }
        h1 { color: #002147; margin-bottom: 1.5rem; border-bottom: 2px solid #e0e0e0; padding-bottom: 1rem; }
        
        .contact-layout { display: grid; grid-template-columns: 1fr; gap: 3rem; }
        @media (min-width: 768px) { .contact-layout { grid-template-columns: 1fr 1fr; } }

        .contact-info ul { list-style: none; padding: 0; }
        .contact-info li { display: flex; align-items: center; margin-bottom: 1.5rem; font-size: 1.1rem; }
        .contact-info i { font-size: 1.5rem; color: #002147; margin-right: 1.5rem; width: 30px; text-align: center; }
        
        .contact-form .form-group { margin-bottom: 1.5rem; }
        .contact-form label { display: block; margin-bottom: .5rem; font-weight: bold; }
        .contact-form input, .contact-form textarea { width: 100%; padding: .8rem; border: 1px solid #ccc; border-radius: 5px; }
        .contact-form button { background-color: #002147; color: white; padding: .8rem 1.5rem; border: none; border-radius: 5px; cursor: pointer; font-size: 1rem; transition: background-color 0.3s; }
        .contact-form button:hover { background-color: #1a4b8c; }

        .message-feedback { padding: 1rem; margin-bottom: 1.5rem; border-radius: 5px; }
        .message-feedback.success { background-color: #d4edda; color: #155724; border: 1px solid #c3e6cb; }

        .footer { text-align: center; padding: 1.5rem; margin-top: 2rem; background-color: #343a40; color: white; }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body>

    <header class="navbar">
        <div class="logo">ClaimsPro</div>
        <nav>
            <a href="index.php">Home</a>
            <a href="about.php">About Us</a>
            <a href="services.php">Services</a>
            <a href="contact.php">Contact</a>
            <a href="login.php">Login</a>
        </nav>
    </header>

    <main class="main-container">
        <h1>Contact Us</h1>
        <p>We're here to help. Whether you have a question about our services, need assistance, or want to give feedback, please don't hesitate to reach out.</p>

        <div class="contact-layout">
            <div class="contact-info">
                <h2>Get in Touch</h2>
                <ul>
                    <li><i class="fas fa-map-marker-alt"></i> 123 Innovation Drive, Arusha, Tanzania</li>
                    <li><i class="fas fa-phone"></i> +255 754 123 456</li>
                    <li><i class="fas fa-envelope"></i> contact@claimspro.com</li>
                    <li><i class="fas fa-clock"></i> Mon - Fri: 9:00 AM - 5:00 PM</li>
                </ul>
            </div>
            <div class="contact-form">
                <h2>Send us a Message</h2>
                <?php if ($message): ?>
                    <div class="message-feedback <?= htmlspecialchars($message_type) ?>"><?= htmlspecialchars($message) ?></div>
                <?php endif; ?>
                <form action="contact_action.php" method="POST">
                    <div class="form-group">
                        <label for="name">Your Name</label>
                        <input type="text" id="name" name="name" required>
                    </div>
                    <div class="form-group">
                        <label for="email">Your Email</label>
                        <input type="email" id="email" name="email" required>
                    </div>
                    <div class="form-group">
                        <label for="message">Message</label>
                        <textarea id="message" name="message" rows="6" required></textarea>
                    </div>
                    <button type="submit">Send Message</button>
                </form>
            </div>
        </div>
    </main>

    <footer class="footer">
        <p>&copy; <?= date('Y') ?> ClaimsPro Inc. All Rights Reserved.</p>
    </footer>

</body>
</html>