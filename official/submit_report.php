<?php
// official/submit_report.php - Ensure CSRF token is generated and included

// Start session FIRST
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
$allowed_roles = ['police', 'fire_brigade', 'local_gov', 'doctor'];
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || !in_array($_SESSION['user']['role'], $allowed_roles)) {
    $_SESSION['login_error'] = "Access denied. Please log in with appropriate credentials."; // Set login error specifically
    header("Location: ../login.php?error=Unauthorized");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed
if (!isset($pdo)) {
     error_log("Official Submit Report Error: \$pdo database connection variable not set after including db.php.");
     die("Database connection failed. Please contact administrator.");
}

// --- User Information (Submitter) ---
$current_user = $_SESSION['user'];
$submitter_role = $current_user['role'];
$submitter_id = $current_user['id'];

// --- CSRF Token Generation ---
// Generate token if it doesn't exist in the session
if (empty($_SESSION['csrf_token'])) {
     try {
         $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
     } catch (Exception $e) {
          error_log("CSRF Token generation failed: " . $e->getMessage());
          // Handle error appropriately - maybe prevent form display
          die("A critical security error occurred. Please try again later.");
     }
}
$csrf_token = $_SESSION['csrf_token']; // Get token for the form

// --- Determine correct dashboard path ---
// Ensure role name doesn't contain unexpected characters before using in path
$safe_role_dir = preg_replace('/[^a-zA-Z0-9_]/', '', $submitter_role); // Basic sanitization
if (empty($safe_role_dir)) {
     $dashboard_path = "../login.php"; // Fallback if role is weird
} else {
     $dashboard_path = "../" . $safe_role_dir . "/dashboard.php";
     // More robust check: Check if the directory actually exists relative to this script's dir
     if (!is_dir(realpath(__DIR__ . '/../' . $safe_role_dir))) {
          error_log("Dashboard directory not found for role '{$submitter_role}' at expected path.");
          $dashboard_path = "../login.php"; // Fallback if directory doesn't exist
     }
}


// --- Fetch Insurance Companies ---
$companies = [];
$fetch_comp_error = '';
try {
    $stmt_comp = $pdo->query("SELECT id, name FROM insurance_companies ORDER BY name ASC");
    $companies = $stmt_comp->fetchAll(PDO::FETCH_ASSOC);
    if(empty($companies)) {
        $fetch_comp_error = "No insurance companies are currently configured in the system."; // More specific message
    }
}
catch (PDOException $e) {
    $fetch_comp_error = "Error loading companies list. Cannot submit report."; // Critical error
    error_log("Submit Report Fetch Companies Error: " . $e->getMessage());
}

// --- Handle feedback messages & Repopulate Form ---
// These come from the action script redirecting back on error
$success_message = $_SESSION['success_message'] ?? null;
$error_message = $_SESSION['error_message'] ?? null; // Could be a string or an array
$form_data = $_SESSION['form_data'] ?? []; // Repopulation data
// Clear session variables after reading them
unset($_SESSION['success_message'], $_SESSION['error_message'], $_SESSION['form_data']);

// Use the error message variable directly for display logic
$errors = $error_message;

// --- Define Accident Types for Dropdown ---
$accident_types = [
    "Vehicle Accident",
    "Fire Damage",
    "Burglary/Theft",
    "Natural Disaster (Flood, Earthquake, Storm)",
    "Personal Injury",
    "Property Damage",
    "Medical Emergency",
    "Other"
];

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit Incident Report - ClaimsPro</title>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* === Internal CSS - Oxford Interface Theme === */
        :root {
            --oxford-blue: #002147; --oxford-light-blue: #00366c; --oxford-accent: #00a4e4;
            --oxford-white: #ffffff; --oxford-off-white: #f8f9fa; --medium-gray: #dee2e6;
            --light-gray: #f1f3f5; --dark-gray: #6c757d; --text-color: #212529;
            --text-muted: #6c757d; --border-color: #ced4da; /* Slightly darker border */
            --success-green: #28a745; --success-bg: #d4edda; --success-border: #c3e6cb; --success-text: #155724;
            --info-blue: #17a2b8; --info-bg: #d1ecf1; --info-border: #bee5eb; --info-text: #0c5460;
            --warning-yellow: #ffc107; --warning-bg: #fff3cd; --warning-border: #ffeeba; --warning-text: #856404;
            --error-red: #dc3545; --error-bg: #f8d7da; --error-border: #f5c6cb; --error-text: #721c24;
            --button-bg: var(--oxford-blue); --button-hover-bg: var(--oxford-light-blue); --button-text-color: #ffffff;
            --input-bg: #ffffff; --focus-ring-color: rgba(0, 164, 228, 0.25);
            --required-color: var(--error-red); --label-color: var(--text-color); --small-text-color: var(--text-muted);
            --heading-color: var(--oxford-blue); --subheading-color: var(--oxford-light-blue);
            --section-border: var(--medium-gray); --secondary-color: var(--oxford-off-white); /* Body background */
            --font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
             /* No sidebar needed for this specific form page based on user's HTML structure */
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }
        html { scroll-behavior: smooth; }
        body {
             font-family: var(--font-family);
             padding: 20px; /* Add padding around the form */
             background-color: var(--secondary-color);
             color: var(--text-color);
             line-height: 1.6;
             font-size: 16px;
        }
        a { color: var(--oxford-blue); text-decoration: none; transition: color 0.2s ease; }
        a:hover { text-decoration: underline; color: var(--oxford-accent); }
        h1, h2, h3, h4 { color: var(--heading-color); margin-bottom: 0.75em; font-weight: 600; line-height: 1.3; }

        /* --- Form Container & Structure --- */
        .form-container {
            background-color: var(--oxford-white);
            padding: 30px 40px;
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08);
            max-width: 850px; /* Max width of the form */
            margin: 20px auto; /* Center the form with margin */
        }
        .form-container h1 {
            text-align: center;
            color: var(--heading-color);
            margin-bottom: 30px;
            font-size: 1.8em;
            font-weight: 600;
        }
        .form-container h1 i {
            margin-right: 10px;
            color: var(--oxford-light-blue);
        }
        .form-section {
            margin-bottom: 30px;
            border-bottom: 1px solid var(--section-border);
            padding-bottom: 30px;
        }
        .form-section:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 10px; /* Less padding after last section */
        }
        .form-section h2 {
            color: var(--subheading-color);
            margin-bottom: 20px;
            font-size: 1.4em;
            border-left: 4px solid var(--subheading-color);
            padding-left: 12px;
            font-weight: 600;
        }
        .form-section h2 i { margin-right: 8px; }

        /* --- Form Elements --- */
        .form-group { margin-bottom: 20px; }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: var(--label-color);
            font-size: 1rem;
        }
        .form-group input[type="text"],
        .form-group input[type="email"],
        .form-group input[type="number"], /* Added number for potential future use */
        .form-group select,
        .form-group textarea {
            width: 100%;
            padding: 12px 15px;
            border: 1px solid var(--border-color);
            border-radius: 5px;
            box-sizing: border-box;
            font-size: 1rem;
            background-color: var(--input-bg);
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
            color: var(--text-color); /* Ensure text is visible */
        }
         /* Style placeholder text */
         .form-group input::placeholder,
         .form-group textarea::placeholder {
             color: var(--text-muted);
             opacity: 0.8;
         }

        .form-group select {
            appearance: none; /* Remove default arrow */
            background-image: url('data:image/svg+xml;charset=US-ASCII,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22292.4%22%20height%3D%22292.4%22%3E%3Cpath%20fill%3D%22%2300366C%22%20d%3D%22M287%2069.4a17.6%2017.6%200%200%200-13-5.4H18.4c-5%200-9.3%201.8-12.9%205.4A17.6%2017.6%200%200%200%200%2082.2c0%205%201.8%209.3%205.4%2012.9l128%20127.9c3.6%203.6%207.8%205.4%2012.8%205.4s9.2-1.8%2012.8-5.4L287%2095c3.5-3.5%205.4-7.8%205.4-12.8%200-5-1.9-9.2-5.5-12.8z%22%2F%3E%3C%2Fsvg%3E'); /* Custom arrow */
            background-repeat: no-repeat;
            background-position: right .9em top 50%; /* Position arrow */
            background-size: .75em auto; /* Arrow size */
            padding-right: 2.5em; /* Make space for arrow */
             cursor: pointer;
        }
         /* Remove arrow in IE */
         .form-group select::-ms-expand { display: none; }

        .form-group textarea { min-height: 100px; resize: vertical; }
        .form-group input:focus,
        .form-group textarea:focus,
        .form-group select:focus {
            border-color: var(--oxford-light-blue);
            outline: none;
            box-shadow: 0 0 0 3px var(--focus-ring-color);
        }
        .form-group input[type="file"] {
            padding: 8px 12px;
            border: 1px solid var(--border-color);
            border-radius: 5px;
            display: block;
            width: 100%;
            font-size: 0.95rem;
            background-color: var(--input-bg);
            line-height: 1.5; /* Adjust line height */
        }
         /* Style the button inside file input */
        .form-group input[type="file"]::file-selector-button {
            margin-right: 10px;
            padding: 8px 12px; /* Match input padding */
            background: var(--light-gray);
            border: 1px solid var(--border-color);
            border-radius: 4px;
            cursor: pointer;
            transition: background-color 0.2s;
            font-weight: 500;
            color: var(--text-color);
        }
        .form-group input[type="file"]::file-selector-button:hover { background-color: var(--medium-gray); }

        .form-group input[type="radio"] {
             margin-right: 6px;
             vertical-align: middle;
             transform: scale(1.1); /* Slightly larger radio */
             accent-color: var(--oxford-blue); /* Modern way to color radios */
             cursor: pointer;
        }
        .radio-group label {
             margin-right: 20px;
             font-weight: normal; /* Labels are normal weight */
             display: inline-flex; /* Align items nicely */
             align-items: center;
             cursor: pointer;
             color: var(--text-color);
        }

        /* --- Helpers & Submit Button --- */
        .required-indicator { color: var(--required-color); margin-left: 4px; font-weight: bold; }
        .submit-btn {
            background-color: var(--button-bg);
            color: var(--white-color);
            padding: 14px 30px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 1.15rem;
            font-weight: 600;
            transition: background-color 0.3s ease, transform 0.1s ease;
            display: block; /* Make button full width */
            width: 100%;
            margin-top: 20px;
            letter-spacing: 0.5px;
        }
        .submit-btn:hover { background-color: var(--button-hover-bg); }
        .submit-btn:active { transform: scale(0.99); } /* Slight press effect */
        .submit-btn:disabled { background-color: var(--dark-gray); cursor: not-allowed; }
        .submit-btn i { margin-right: 8px; }

        /* --- Messages & Validation Errors --- */
        .message {
            padding: 15px 20px;
            margin-bottom: 25px;
            border-radius: 5px;
            font-weight: 500;
            border: 1px solid transparent;
            display: flex;
            align-items: flex-start; /* Align icon better */
            font-size: 1rem;
        }
        .message i { margin-right: 10px; font-size: 1.2em; line-height: 1.5; }
        .success-message { background-color: var(--success-bg); color: var(--success-text); border-color: var(--success-border); }
        .error-message { background-color: var(--error-bg); color: var(--error-text); border-color: var(--error-border); }
        .warning-message { background-color: var(--warning-bg); color: var(--warning-text); border-color: var(--warning-border);}
        .info-message { background-color: var(--info-bg); color: var(--info-text); border-color: var(--info-border); }

        /* Specific styling for error list within error message */
        .error-message div { flex-grow: 1; } /* Allow text block to grow */
        .error-list { list-style-type: disc; margin-left: 20px; margin-top: 10px; padding-left: 5px; }
        .error-list li { margin-bottom: 5px; font-weight: normal; } /* Normal weight for list items */

         /* Style for individual field errors */
        .field-error {
            color: var(--error-red);
            font-size: 0.85rem;
            margin-top: 5px;
            display: block;
            font-weight: 500;
        }
         /* Input border highlighting on error */
         .form-group input.is-invalid,
         .form-group textarea.is-invalid,
         .form-group select.is-invalid {
             border-color: var(--error-red);
         }
         .form-group input.is-invalid:focus,
         .form-group textarea.is-invalid:focus,
         .form-group select.is-invalid:focus {
             border-color: var(--error-red);
             box-shadow: 0 0 0 3px rgba(220, 53, 69, 0.25); /* Red focus ring */
         }


        .form-group small { /* Help text */
            font-size: 0.9em;
            color: var(--small-text-color);
            margin-top: 6px;
            display: block;
        }

        /* --- Utility & Links --- */
        .back-link {
            display: inline-block;
            margin-bottom: 25px;
            color: var(--oxford-light-blue); /* Make it stand out slightly */
            text-decoration: none;
            font-weight: 500;
            font-size: 1rem;
        }
        .back-link:hover { text-decoration: underline; color: var(--oxford-accent);}
        .back-link i { margin-right: 6px; }

        .sr-only { /* Screen reader only */
             position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px;
             overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border-width: 0;
        }

         /* --- Responsive --- */
         @media (max-width: 900px) {
             .form-container { max-width: 95%; padding: 25px 30px;}
         }
         @media (max-width: 600px) {
              body { padding: 10px; }
              .form-container { padding: 20px 25px; margin: 10px auto;}
              .form-container h1 { font-size: 1.5em; margin-bottom: 20px;}
              .form-section h2 { font-size: 1.2em; margin-bottom: 15px;}
              .form-group input[type="text"], .form-group input[type="email"], .form-group input[type="number"], .form-group select, .form-group textarea { padding: 10px 12px; font-size: 0.95rem;}
              .submit-btn { padding: 12px 25px; font-size: 1.05rem;}
              .message { font-size: 0.9rem; padding: 12px 15px;}
         }

    </style>
</head>
<body>
    <div class="form-container">
        <a href="<?= htmlspecialchars($dashboard_path) ?>" class="back-link"><i class="fas fa-arrow-left"></i> Back to Dashboard</a>
        <h1><i class="fas fa-file-pen"></i> Submit New Incident Report</h1>

        <?php if ($success_message): ?>
            <p class="message success-message"><i class="fas fa-check-circle"></i> <?= htmlspecialchars($success_message) ?></p>
        <?php endif; ?>
        <?php if ($errors): // Display general or validation errors ?>
            <div class="message error-message">
                <i class="fas fa-exclamation-triangle"></i>
                <div>
                    <strong>Error<?php echo (is_array($errors) && count($errors) > 1) ? 's' : ''; ?>:</strong>
                    <?php if (is_array($errors)): ?>
                        Please correct the issues below.
                        <ul class="error-list">
                            <?php foreach (array_unique($errors) as $field => $error): // Use array_unique to avoid duplicate generic messages ?>
                                <li><?= htmlspecialchars($error) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    <?php else: ?>
                        <?= htmlspecialchars($errors) // Display single string error ?>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <form action="submit_report_action.php" method="POST" enctype="multipart/form-data" id="reportForm" novalidate>
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? ''); // Ensure token is outputted ?>">

            <section class="form-section">
                <h2><i class="fas fa-user-tie"></i> Customer & Company Identification</h2>
                <div class="form-group">
                    <label for="customer_full_name">Customer Full Name</label>
                    <input type="text" id="customer_full_name" name="customer_full_name"
                           value="<?= htmlspecialchars($form_data['customer_full_name'] ?? '') ?>"
                           maxlength="100" placeholder="Enter customer's full name (optional)">
                    <small>Provide the full name if known, helps in identification.</small>
                </div>

                <div class="form-group">
                    <label for="customer_email">Customer Email <span class="required-indicator">*</span></label>
                    <input type="email" id="customer_email" name="customer_email" required
                           value="<?= htmlspecialchars($form_data['customer_email'] ?? '') ?>"
                           maxlength="100" placeholder="customer.email@example.com"
                           class="<?= isset($errors['customer_email']) || isset($errors['member_lookup']) ? 'is-invalid' : '' ?>"
                           aria-describedby="email_error">
                    <small>The associated member must be registered with this email.</small>
                    <?php if (isset($errors['customer_email'])): ?><span id="email_error" class="field-error"><?= htmlspecialchars($errors['customer_email']) ?></span><?php endif; ?>
                    <?php if (isset($errors['member_lookup'])): ?><span class="field-error"><?= htmlspecialchars($errors['member_lookup']) ?></span><?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="customer_cover_note">Customer Cover Note / Policy Number</label>
                    <input type="text" id="customer_cover_note" name="customer_cover_note"
                           maxlength="100" value="<?= htmlspecialchars($form_data['customer_cover_note'] ?? '') ?>"
                           placeholder="Optional policy identifier">
                </div>

                <div class="form-group">
                    <label for="insurance_company_id">Target Insurance Company <span class="required-indicator">*</span></label>
                     <select id="insurance_company_id" name="insurance_company_id" required
                             class="<?= isset($errors['insurance_company_id']) ? 'is-invalid' : '' ?>"
                             aria-describedby="company_error">
                        <option value="">-- Select Company --</option>
                        <?php if (!empty($companies)): ?>
                            <?php foreach ($companies as $company): ?>
                                <option value="<?= htmlspecialchars($company['id']); ?>"
                                        <?= (isset($form_data['insurance_company_id']) && $form_data['insurance_company_id'] == $company['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($company['name']); ?> (ID: <?= htmlspecialchars($company['id']); ?>)
                                </option>
                            <?php endforeach; ?>
                        <?php elseif(!$fetch_comp_error): ?>
                             <option value="" disabled>No companies available</option>
                        <?php endif; ?>
                    </select>
                    <?php if ($fetch_comp_error): ?><span id="company_error" class="field-error"><?= htmlspecialchars($fetch_comp_error) ?></span><?php endif; ?>
                    <?php if (isset($errors['insurance_company_id'])): ?><span id="company_error" class="field-error"><?= htmlspecialchars($errors['insurance_company_id']) ?></span><?php endif; ?>
                    <small>Select the insurance company this claim relates to.</small>
                </div>
            </section>

            <section class="form-section">
                <h2><i class="fas fa-clipboard-list"></i> <?= $submitter_role === 'doctor' ? 'Care & Cost Details' : 'Incident Details' ?></h2>

                <div class="form-group">
                    <label for="incident_type">Subject / Incident Type</label>
                    <select id="incident_type" name="incident_type"
                            class="<?= isset($errors['incident_type']) ? 'is-invalid' : '' ?>">
                        <option value="">-- Select Type --</option>
                        <?php foreach ($accident_types as $type): ?>
                            <option value="<?= htmlspecialchars($type) ?>"
                                    <?= (isset($form_data['incident_type']) && $form_data['incident_type'] == $type) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($type) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <small>Select the type of incident or care.</small>
                     <?php if (isset($errors['incident_type'])): ?><span class="field-error"><?= htmlspecialchars($errors['incident_type']) ?></span><?php endif; ?>
                </div>

                <?php if ($submitter_role !== 'doctor'): // Fields for Police, Fire, Local Gov ?>
                    <div class="form-group">
                        <label for="location">Incident Location <span class="required-indicator">*</span></label>
                        <textarea id="location" name="location" required rows="3" placeholder="Provide specific address or location details..."
                                  class="<?= isset($errors['location']) ? 'is-invalid' : '' ?>"><?= htmlspecialchars($form_data['location'] ?? '') ?></textarea>
                         <?php if (isset($errors['location'])): ?><span class="field-error"><?= htmlspecialchars($errors['location']) ?></span><?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label for="description">Incident Description <span class="required-indicator">*</span></label>
                        <textarea id="description" name="description" required rows="5" placeholder="Describe the incident in detail..."
                                  class="<?= isset($errors['description']) ? 'is-invalid' : '' ?>"><?= htmlspecialchars($form_data['description'] ?? '') ?></textarea>
                         <?php if (isset($errors['description'])): ?><span class="field-error"><?= htmlspecialchars($errors['description']) ?></span><?php endif; ?>
                    </div>
                     <?php /* Add hidden inputs for doctor fields if needed for consistent POST structure, though action script handles nulls */ ?>
                     <input type="hidden" name="care_cost_type" value="">
                     <input type="hidden" name="care_cost_explanation" value="">
                <?php else: // Fields for Doctor ?>
                    <div class="form-group">
                        <label for="location">Location of Care / Facility Name</label>
                        <textarea id="location" name="location" rows="2" placeholder="e.g., General Hospital Room 10, Clinic Name"
                                  class="<?= isset($errors['location']) ? 'is-invalid' : '' ?>"><?= htmlspecialchars($form_data['location'] ?? '') ?></textarea>
                         <?php if (isset($errors['location'])): ?><span class="field-error"><?= htmlspecialchars($errors['location']) ?></span><?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label>Cost Type <span class="required-indicator">*</span></label>
                        <div class="radio-group">
                            <label><input type="radio" name="care_cost_type" value="cash" required
                                <?= (isset($form_data['care_cost_type']) && $form_data['care_cost_type'] === 'cash') ? 'checked' : '' ?>> Cash Payment</label>
                            <label><input type="radio" name="care_cost_type" value="non-cash" required
                                <?= (isset($form_data['care_cost_type']) && $form_data['care_cost_type'] === 'non-cash') ? 'checked' : '' ?>> Non-Cash / Service</label>
                        </div>
                        <?php if (isset($errors['care_cost_type'])): ?><span class="field-error"><?= htmlspecialchars($errors['care_cost_type']) ?></span><?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label for="care_cost_explanation">Care Provided & Cost Explanation <span class="required-indicator">*</span></label>
                        <textarea id="care_cost_explanation" name="care_cost_explanation" required rows="5"
                                  placeholder="Describe the medical care provided and justify the cost type selected..."
                                  class="<?= isset($errors['care_cost_explanation']) ? 'is-invalid' : '' ?>"><?= htmlspecialchars($form_data['care_cost_explanation'] ?? '') ?></textarea>
                         <?php if (isset($errors['care_cost_explanation'])): ?><span class="field-error"><?= htmlspecialchars($errors['care_cost_explanation']) ?></span><?php endif; ?>
                    </div>
                     <?php /* Add hidden inputs for non-doctor fields if needed */ ?>
                     <input type="hidden" name="description" value="">
                <?php endif; ?>
            </section>

            <section class="form-section">
                <h2><i class="fas fa-folder-open"></i> Supporting Documents</h2>
                <div class="form-group">
                    <label for="documents">Upload Files</label>
                    <input type="file" id="documents" name="documents[]" multiple aria-describedby="fileHelp file_error">
                    <small id="fileHelp">Optional. Attach reports, photos, invoices, etc. (Allowed: JPG, PNG, PDF, DOC, DOCX. Max ~5MB recommended per file).</small>
                    <?php if (isset($errors['documents'])): ?><span id="file_error" class="field-error"><?= htmlspecialchars($errors['documents']) ?></span><?php endif; ?>
                    <?php // Add specific file errors if action script provides them (e.g., 'file_size', 'file_type') ?>
                    <?php if (isset($errors['file_size'])): ?><span class="field-error"><?= htmlspecialchars($errors['file_size']) ?></span><?php endif; ?>
                    <?php if (isset($errors['file_type'])): ?><span class="field-error"><?= htmlspecialchars($errors['file_type']) ?></span><?php endif; ?>
                    <?php if (isset($errors['file_upload'])): ?><span class="field-error"><?= htmlspecialchars($errors['file_upload']) ?></span><?php endif; ?>
                </div>
            </section>

            <button type="submit" class="submit-btn" name="submit_report" <?= $fetch_comp_error ? 'disabled' : '' // Disable submit if companies failed to load ?>>
                <i class="fas fa-paper-plane"></i> Submit Report
            </button>

        </form>
    </div>

    <script>
        // Basic double submit prevention
        const reportForm = document.getElementById('reportForm');
        if (reportForm) {
            reportForm.addEventListener('submit', function(e) {
                const submitButton = reportForm.querySelector('.submit-btn');
                // Check if button exists and is not already disabled
                if (submitButton && !submitButton.hasAttribute('disabled')) {
                    submitButton.disabled = true;
                    submitButton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Submitting...';
                } else {
                     // If already disabled, prevent submission
                     // This can happen if user clicks rapidly or if there was a validation error client-side (if added)
                     e.preventDefault();
                     console.log("Submission blocked: Already submitting or button disabled.");
                }
            }, false); // Use capture phase false (default)
        }
    </script>
</body>
</html>