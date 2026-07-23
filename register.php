<?php
// register.php

// Start session if not already started (for feedback messages)
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Include the database connection file
require_once 'includes/db.php'; // Provides the $pdo object

// --- Fetch Insurance Companies for the Dropdown ---
$companies = [];
$fetch_comp_error = '';
try {
    $stmt_comp = $pdo->query("SELECT id, name FROM insurance_companies ORDER BY name ASC");
    $companies = $stmt_comp->fetchAll(PDO::FETCH_ASSOC);
    if(empty($companies)) {
        $fetch_comp_error = "No insurance companies are currently configured in the system. Registration may be limited.";
    }
} catch (PDOException $e) {
    $fetch_comp_error = "Error loading companies list. Please try again later.";
    error_log("Register Fetch Companies Error: " . $e->getMessage());
}

// --- Registration Logic ---
$errors = []; // Array to hold registration errors
$success_message = ''; // Variable for success message (though usually we redirect)

// Variables to repopulate form on error (except passwords)
$input_username = '';
$input_full_name = '';
$input_email = ''; // New: Email
$input_company_id = ''; // New: Company ID

// Check if the form has been submitted
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    // Retrieve and sanitize inputs
    $input_username = trim(filter_input(INPUT_POST, 'username', FILTER_SANITIZE_STRING));
    $input_full_name = trim(filter_input(INPUT_POST, 'full_name', FILTER_SANITIZE_STRING));
    $input_email = trim(filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL)); // New: Email
    $input_company_id = filter_input(INPUT_POST, 'company_id', FILTER_VALIDATE_INT); // New: Company ID
    $password = $_POST['password'] ?? ''; // Get raw password
    $password_confirm = $_POST['password_confirm'] ?? '';

    // --- Validation ---
    if (empty($input_username)) {
        $errors[] = 'Username is required.';
    } elseif (strlen($input_username) > 100) {
         $errors[] = 'Username cannot exceed 100 characters.';
    } elseif (!preg_match('/^[a-zA-Z0-9_]+$/', $input_username)) {
         $errors[] = 'Username can only contain letters, numbers, and underscores.';
    } else {
        // Check if username already exists
        try {
            $sql_check = "SELECT id FROM users WHERE username = :username LIMIT 1";
            $stmt_check = $pdo->prepare($sql_check);
            $stmt_check->execute([':username' => $input_username]);
            if ($stmt_check->fetch()) {
                $errors[] = 'Username already taken. Please choose another.';
            }
        } catch (PDOException $e) {
            $errors[] = 'Error checking username availability.';
            error_log("Register Username Check Error: " . $e->getMessage());
        }
    }

    // New: Email Validation
    if (empty($input_email)) {
        $errors[] = 'Email address is required.';
    } elseif (!filter_var($input_email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Invalid email address format.';
    } elseif (strlen($input_email) > 255) {
        $errors[] = 'Email address cannot exceed 255 characters.';
    } else {
        // Check if email already exists
        try {
            $sql_check_email = "SELECT id FROM users WHERE email = :email LIMIT 1";
            $stmt_check_email = $pdo->prepare($sql_check_email);
            $stmt_check_email->execute([':email' => $input_email]);
            if ($stmt_check_email->fetch()) {
                $errors[] = 'Email address is already registered. Please use a different email or login.';
            }
        } catch (PDOException $e) {
            $errors[] = 'Error checking email availability.';
            error_log("Register Email Check Error: " . $e->getMessage());
        }
    }

    if (empty($password)) {
        $errors[] = 'Password is required.';
    } elseif (strlen($password) < 8) { // Example minimum length
         $errors[] = 'Password must be at least 8 characters long.';
         // Add more complexity checks if desired (uppercase, number, symbol)
    }

    if ($password !== $password_confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (strlen($input_full_name) > 100) {
        $errors[] = 'Full Name cannot exceed 100 characters.';
    }

    // New: Company ID Validation
    if (empty($input_company_id)) {
        $errors[] = 'Please select your insurance company.';
    } else {
        // Optionally, verify that the company_id actually exists in the database
        $company_exists = false;
        foreach ($companies as $company) {
            if ($company['id'] == $input_company_id) {
                $company_exists = true;
                break;
            }
        }
        if (!$company_exists && !$fetch_comp_error) { // Only error if companies were loaded but ID not found
            $errors[] = 'Invalid company selected. Please choose from the list.';
        }
    }


    // --- If No Errors, Proceed with Registration ---
    if (empty($errors)) {
        // Hash the password
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        // Assign default role (assuming self-registration is for members)
        $default_role = 'member'; // *** KEY ASSUMPTION ***

        // Prepare SQL to insert new user
        try {
            // Updated SQL to include email and company_id
            $sql_insert = "INSERT INTO users (username, password, full_name, email, company_id, role, created_at)
                           VALUES (:username, :password, :full_name, :email, :company_id, :role, NOW())";
            $stmt_insert = $pdo->prepare($sql_insert);

            $stmt_insert->execute([
                ':username' => $input_username,
                ':password' => $hashed_password,
                ':full_name' => $input_full_name ?: null, // Store null if empty
                ':email' => $input_email, // New
                ':company_id' => $input_company_id, // New
                ':role' => $default_role
            ]);

            // Registration successful
            // Set a success message for the login page
            $_SESSION['register_success'] = "Registration successful! You can now log in.";

            // Redirect to login page
            header("Location: login.php");
            exit();

        } catch (PDOException $e) {
            $errors[] = 'Database error during registration. Please try again.';
            error_log("Register User Insert Error: " . $e->getMessage());
        }
    }
    // If errors occurred, the script continues and displays the form with errors below
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - ClaimsPro</title>
    <link rel="stylesheet" href="assets/css/app.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body class="auth-page">
    <div class="auth-card" style="max-width:460px;">
        <div class="brand-row">
            <span class="brand-mark">CP</span>
            <strong style="color:var(--navy);">ClaimsPro</strong>
        </div>
        <h1>Create account</h1>
        <p class="subtitle">Register as a member to submit and track claims.</p>

        <?php if (!empty($errors)): ?>
            <div class="message message-error">
                <i class="fas fa-triangle-exclamation"></i>
                <div>
                    <strong>Please fix the following:</strong>
                    <ul style="margin:0.4rem 0 0 1rem;padding:0;">
                        <?php foreach ($errors as $error): ?>
                            <li><?= htmlspecialchars($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <form action="register.php" method="POST" novalidate>
            <div class="form-group">
                <label for="username">Username *</label>
                <input type="text" id="username" name="username" required value="<?= htmlspecialchars($input_username) ?>" maxlength="100">
            </div>
            <div class="form-group">
                <label for="full_name">Full name</label>
                <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($input_full_name) ?>" maxlength="100">
            </div>
            <div class="form-group">
                <label for="email">Email *</label>
                <input type="email" id="email" name="email" required value="<?= htmlspecialchars($input_email) ?>" maxlength="255">
            </div>
            <div class="form-group">
                <label for="company_id">Insurance company *</label>
                <select id="company_id" name="company_id" required>
                    <option value="">-- Select your company --</option>
                    <?php if (!empty($companies)): ?>
                        <?php foreach ($companies as $company): ?>
                            <option value="<?= htmlspecialchars($company['id']) ?>" <?= ($input_company_id == $company['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($company['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="" disabled><?= htmlspecialchars($fetch_comp_error) ?></option>
                    <?php endif; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="password">Password *</label>
                <input type="password" id="password" name="password" required minlength="8">
            </div>
            <div class="form-group">
                <label for="password_confirm">Confirm password *</label>
                <input type="password" id="password_confirm" name="password_confirm" required minlength="8">
            </div>
            <button type="submit" class="btn btn-navy btn-block" <?= !empty($fetch_comp_error) ? 'disabled' : '' ?>>Create account</button>
        </form>

        <div class="auth-links">
            Already have an account? <a href="login.php">Sign in</a>
        </div>
    </div>
</body>
</html>
