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
    <style>
        /* --- Internal CSS - Oxford Interface Theme (adapted from login) --- */
        :root { /* Theme variables */
             --oxford-blue: #002147;
             --oxford-light-blue: #6fa8dc;
             --oxford-gold: #ffd700;
             --oxford-white: #f8f8f8;
             --oxford-gray: #e6e6e6;
             --success-green: #4CAF50; /* Added */
             --error-red: #F44336; /* Added */
             --success-bg: #d4edda; /* Added */
             --success-text: #155724; /* Added */
             --success-border: #c3e6cb; /* Added */
             --error-bg: #f8d7da; /* Added */
             --error-text: #721c24; /* Added */
             --error-border: #f5c6cb; /* Added */
             --border-color: #ced4da; /* Slightly darker border */
             --text-color: #212529; /* Input text color */
        }
        * { margin: 0; padding: 0; box-sizing: border-box; font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: #f0f2f5; /* Light grey background */
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            padding: 20px 0; /* Add padding for scroll */
            margin: 0;
        }
        .register-container { /* Changed class name */
            background-color: #ffffff;
            padding: 30px 40px; /* Adjusted padding */
            border-radius: 10px;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            width: 100%;
            max-width: 450px; /* Slightly wider? */
            text-align: center;
        }
        .register-container h2 {
            color: var(--oxford-blue);
            margin-bottom: 25px;
        }
        .form-group {
            margin-bottom: 20px;
            text-align: left;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            color: #495057;
            font-weight: 500;
        }
        .form-group input,
        .form-group select { /* Added select */
            width: 100%;
            padding: 12px;
            border: 1px solid #ced4da;
            border-radius: 6px;
            font-size: 1rem;
            box-sizing: border-box;
            color: var(--text-color); /* Ensure text is visible */
        }
        .form-group input:focus,
        .form-group select:focus { /* Added select */
            border-color: var(--oxford-light-blue);
            outline: none;
            box-shadow: 0 0 0 2px rgba(111, 168, 220, 0.25);
        }
         .form-group select {
            appearance: none; /* Remove default arrow */
            background-image: url('data:image/svg+xml;charset=US-ASCII,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22292.4%22%20height%3D%22292.4%22%3E%3Cpath%20fill%3D%22%23002147%22%20d%3D%22M287%2069.4a17.6%2017.6%200%200%200-13-5.4H18.4c-5%200-9.3%201.8-12.9%205.4A17.6%2017.6%200%200%200%200%2082.2c0%205%201.8%209.3%205.4%2012.9l128%20127.9c3.6%203.6%207.8%205.4%2012.8%205.4s9.2-1.8%2012.8-5.4L287%2095c3.5-3.5%205.4-7.8%205.4-12.8%200-5-1.9-9.2-5.5-12.8z%22%2F%3E%3C%2Fsvg%3E'); /* Custom arrow */
            background-repeat: no-repeat;
            background-position: right .8em top 50%; /* Position arrow */
            background-size: .65em auto; /* Arrow size */
            padding-right: 2.5em; /* Make space for arrow */
             cursor: pointer;
        }
        .error-message-box { /* Changed class name */
            color: var(--error-text);
            background-color: var(--error-bg);
            border: 1px solid var(--error-border);
            padding: 12px; /* Adjusted padding */
            border-radius: 6px;
            margin-bottom: 20px;
            text-align: left; /* Changed alignment */
            font-size: 0.9rem;
        }
        .error-message-box ul { /* Style list */
            margin: 10px 0 0 20px; /* Add margin and indent */
            padding: 0;
        }
         .error-message-box li {
            margin-bottom: 5px;
        }
        .submit-btn {
            background-color: var(--oxford-blue);
            color: white;
            border: none;
            padding: 12px 20px;
            border-radius: 6px;
            font-size: 1rem;
            font-weight: 500;
            cursor: pointer;
            transition: background-color 0.3s ease;
            width: 100%;
            margin-top: 10px; /* Added margin */
        }
        .submit-btn:hover {
            background-color: #011a38; /* Darker shade */
        }
        .login-link { /* Changed class name */
            margin-top: 25px;
            font-size: 0.9rem;
            color: #6c757d;
        }
        .login-link a {
            color: var(--oxford-blue);
            text-decoration: none;
            font-weight: 500;
        }
        .login-link a:hover {
            text-decoration: underline;
        }
        .required-indicator { color: var(--error-red); margin-left: 4px; font-weight: bold; }
    </style>
</head>
<body>
    <div class="register-container">
        <h2>Create New Account</h2>

        <?php if (!empty($errors)): ?>
            <div class="error-message-box">
                <strong>Please fix the following issues:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form action="register.php" method="POST" novalidate>
            <div class="form-group">
                <label for="username">Username <span class="required-indicator">*</span></label>
                <input type="text" id="username" name="username" required value="<?= htmlspecialchars($input_username) ?>" maxlength="100" placeholder="Letters, numbers, underscore only">
            </div>
             <div class="form-group">
                <label for="full_name">Full Name (Optional)</label>
                <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($input_full_name) ?>" maxlength="100">
            </div>
            <div class="form-group">
                <label for="email">Email Address <span class="required-indicator">*</span></label>
                <input type="email" id="email" name="email" required value="<?= htmlspecialchars($input_email) ?>" maxlength="255" placeholder="your.email@example.com">
            </div>
            <div class="form-group">
                <label for="company_id">Select Company <span class="required-indicator">*</span></label>
                <select id="company_id" name="company_id" required>
                    <option value="">-- Select your company --</option>
                    <?php if (!empty($companies)): ?>
                        <?php foreach ($companies as $company): ?>
                            <option value="<?= htmlspecialchars($company['id']) ?>"
                                <?= ($input_company_id == $company['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($company['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="" disabled><?= htmlspecialchars($fetch_comp_error) ?></option>
                    <?php endif; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="password">Password <span class="required-indicator">*</span></label>
                <input type="password" id="password" name="password" required minlength="8" placeholder="Minimum 8 characters">
            </div>
             <div class="form-group">
                <label for="password_confirm">Confirm Password <span class="required-indicator">*</span></label>
                <input type="password" id="password_confirm" name="password_confirm" required minlength="8">
            </div>
            <button type="submit" class="submit-btn" <?= !empty($fetch_comp_error) ? 'disabled' : '' ?>>Register</button>
        </form>

        <div class="login-link">
            Already have an account? <a href="login.php">Login here</a>
        </div>
    </div>
</body>
</html>