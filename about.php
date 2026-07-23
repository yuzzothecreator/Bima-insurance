<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>About Us | ClaimsPro</title>
    <style>
        body { font-family: 'Segoe UI', Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; background-color: #f4f7f9; }
        .navbar { background-color: #002147; color: white; padding: 1rem 2rem; display: flex; justify-content: space-between; align-items: center; }
        .navbar .logo { font-size: 1.5rem; font-weight: bold; }
        .navbar nav a { color: white; text-decoration: none; margin-left: 1.5rem; }
        .navbar nav a:hover { text-decoration: underline; }
        .main-container { max-width: 1100px; margin: 2rem auto; padding: 2rem; background-color: #fff; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.08); }
        h1, h2 { color: #002147; }
        h1 { margin-bottom: 1.5rem; border-bottom: 2px solid #e0e0e0; padding-bottom: 1rem; }
        p { margin-bottom: 1rem; }
        .team-section { margin-top: 3rem; }
        .team-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 2rem; }
        .team-member { text-align: center; }
        .team-member img { width: 150px; height: 150px; border-radius: 50%; object-fit: cover; border: 3px solid #002147; }
        .team-member h3 { margin-top: 1rem; color: #1a4b8c; }
        .team-member p { font-size: 0.9rem; color: #6c757d; }
        .footer { text-align: center; padding: 1.5rem; margin-top: 2rem; background-color: #343a40; color: white; }
    </style>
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
        <h1>About ClaimsPro</h1>
        <p>Welcome to <strong>ClaimsPro</strong>, your trusted partner in revolutionizing the insurance claims process. Founded in 2024, our mission is to bring transparency, efficiency, and speed to an industry that has long been burdened by slow, manual processes.</p>
        <p>We believe that when the unexpected happens, getting help should be simple. Our platform connects members, insurance companies, and official bodies like the police and medical professionals into one seamless ecosystem. By digitizing evidence submission and facilitating real-time communication, we drastically reduce the time it takes to assess and settle a claim.</p>

        <section class="team-section">
            <h2>Meet Our Team</h2>
            <div class="team-grid">
                <div class="team-member">
                    <img src="https://via.placeholder.com/150/002147/FFFFFF?text=JD" alt="Team Member 1">
                    <h3>baraka buganda</h3>
                    <p>Founder & CEO</p>
                </div>
                <div class="team-member">
                    <img src="https://via.placeholder.com/150/002147/FFFFFF?text=JS" alt="Team Member 2">
                   <h3>Atmanywele.com</h3>
                    <p>Chief Technology Officer</p>
                </div>
                <div class="team-member">
                    <img src="https://via.placeholder.com/150/002147/FFFFFF?text=EW" alt="Team Member 3">
                    <h3>elia mboya</h3>
                    <p>Head of Operations</p>
                </div>
            </div>
        </section>
    </main>

    <footer class="footer">
        <p>&copy; <?= date('Y') ?> ClaimsPro Inc. All Rights Reserved.</p>
    </footer>

</body>
</html>