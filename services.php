<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Our Services | ClaimsPro</title>
    <style>
        /* Basic Internal CSS */
        body { font-family: 'Segoe UI', Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background-color: #f4f7f9; }
        .navbar { background-color: #002147; color: white; padding: 1rem 2rem; display: flex; justify-content: space-between; align-items: center; }
        .navbar .logo { font-size: 1.5rem; font-weight: bold; }
        .navbar nav a { color: white; text-decoration: none; margin-left: 1.5rem; }
        .navbar nav a:hover { text-decoration: underline; }
        .main-container { max-width: 1100px; margin: 2rem auto; padding: 2rem; background-color: #fff; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); }
        h1 { color: #002147; margin-bottom: 1.5rem; border-bottom: 2px solid #e0e0e0; padding-bottom: 1rem; }
        .services-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 2rem; margin-top: 2rem; }
        .service-card { border: 1px solid #e0e0e0; border-radius: 8px; padding: 1.5rem; text-align: center; transition: transform 0.3s, box-shadow 0.3s; }
        .service-card:hover { transform: translateY(-5px); box-shadow: 0 8px 20px rgba(0,0,0,0.1); }
        .service-card i { font-size: 3rem; color: #002147; margin-bottom: 1rem; }
        .service-card h3 { color: #1a4b8c; margin-bottom: 0.5rem; }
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
        <h1>Our Services</h1>
        <p>We provide a comprehensive suite of services designed to streamline the insurance claims lifecycle for everyone involved.</p>

        <div class="services-grid">
            <div class="service-card">
                <i class="fas fa-file-alt"></i>
                <h3>Digital Claim Submission</h3>
                <p>Members and official bodies can submit claims and supporting documents entirely online, eliminating paperwork and delays.</p>
            </div>
            <div class="service-card">
                <i class="fas fa-tasks"></i>
                <h3>Centralized Case Management</h3>
                <p>Insurance companies get a powerful dashboard to view, manage, and assign claims to assessors with full visibility.</p>
            </div>
            <div class="service-card">
                <i class="fas fa-user-shield"></i>
                <h3>Expert Damage Assessment</h3>
                <p>Our platform enables independent assessors to review evidence and submit detailed assessment reports quickly and efficiently.</p>
            </div>
            <div class="service-card">
                <i class="fas fa-bell"></i>
                <h3>Real-Time Notifications</h3>
                <p>Automated email notifications keep all parties (members, admins, assessors) informed at every stage of the claim process.</p>
            </div>
            <div class="service-card">
                <i class="fas fa-shield-alt"></i>
                <h3>Secure & Transparent</h3>
                <p>We prioritize data security and provide a transparent audit trail for every action taken on a claim.</p>
            </div>
            <div class="service-card">
                <i class="fas fa-chart-line"></i>
                <h3>Reporting & Analytics</h3>
                <p>Admins can generate reports to gain insights into claim volumes, processing times, and other key metrics.</p>
            </div>
        </div>
    </main>

    <footer class="footer">
        <p>&copy; <?= date('Y') ?> ClaimsPro Inc. All Rights Reserved.</p>
    </footer>

</body>
</html>