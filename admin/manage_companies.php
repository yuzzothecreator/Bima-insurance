<?php
// admin/manage_companies.php - CLEANED UP VERSION

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'admin') {
    // Redirect to login if not an authorized admin
    $_SESSION['login_error'] = "Access denied. Please log in as an administrator.";
    header("Location: ../login.php");
    exit();
}

// --- Database Connection ---
require_once '../includes/db.php'; // Adjust path as needed
if (!isset($pdo)) {
     error_log("Admin Manage Companies Error: \$pdo database connection variable not set after including db.php.");
     die("Database connection failed. Please contact administrator.");
}

// --- User Information (Admin) ---
// Using null coalescing operator for safer defaults
$current_user = [
    'id'        => $_SESSION['user']['id'],
    'full_name' => $_SESSION['user']['full_name'] ?? $_SESSION['user']['username'] ?? 'Admin',
    'username'  => $_SESSION['user']['username'] ?? 'admin_user',
    'role'      => $_SESSION['user']['role'], // Should be 'admin'
    'avatar'    => $_SESSION['user']['avatar'] ?? '../assets/images/avatars/default.png'
];
$admin_id = $current_user['id'];
$user_role = $current_user['role'];
$full_name = $current_user['full_name'];
$avatar = $current_user['avatar'];
// Basic validation/fallback for avatar path
if (!filter_var($avatar, FILTER_VALIDATE_URL) && !file_exists(realpath(__DIR__ . '/..') . '/' . trim($avatar,'./'))) {
    $avatar = '../assets/images/avatars/default.png';
}

// --- Configuration ---
// $allowed_roles = ['member', 'police', 'assessor', 'admin']; // Not needed here

// --- Variables ---
$errors = []; // Array for validation errors
$companies = []; // For list view
$company_to_edit = null; // Data for the company being edited
$fetch_error = ''; // Initialize fetch_error
// Variables for form repopulation (sticky form)
$input_name = '';
$input_email = '';
$input_phone = '';
$input_address = '';

// --- Determine Action ---
$action = $_GET['action'] ?? 'list'; // Default action is 'list'
$company_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT); // Get ID for edit/delete actions via GET

// --- CSRF Token Handling ---
// Ensure token exists, create if not
if (empty($_SESSION['csrf_token'])) {
     try {
       $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
     } catch (Exception $e) {
        error_log("CSRF Token generation failed: " . $e->getMessage());
        $csrf_token = null; // Indicate failure
        $errors['csrf'] = "Critical security token generation failed. Cannot process form.";
     }
}
$csrf_token = $_SESSION['csrf_token'] ?? null;


// =========================================================================
// --- HANDLE POST REQUESTS (Add / Edit Company) ---
// =========================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST") {

    // Check CSRF token first
    if (!isset($_POST['csrf_token']) || !$csrf_token || !hash_equals($csrf_token, $_POST['csrf_token'])) {
        $errors['csrf'] = "Invalid request token. Please refresh and try again.";
        // Determine action based on button presence to show correct form state on CSRF error
        if(isset($_POST['update_company'])) $action = 'edit';
        elseif(isset($_POST['add_company'])) $action = 'add';
        // Make sure company ID is available if it was an edit attempt
        if ($action === 'edit') {
            $company_id = filter_input(INPUT_POST, 'company_id', FILTER_VALIDATE_INT); // Use POST ID here
        }

    } else { // CSRF Token is valid
        // --- ADD COMPANY LOGIC ---
        if (isset($_POST['add_company'])) {
            $action = 'add'; // Keep track for form display on error
            $input_name = trim($_POST['name'] ?? '');
            $input_email = trim($_POST['contact_email'] ?? '');
            $input_phone = trim($_POST['contact_phone'] ?? '');
            $input_address = trim($_POST['address'] ?? '');

            // Validation
            if (empty($input_name)) $errors['name'] = 'Company name is required.';
            elseif (strlen($input_name) > 150) $errors['name'] = 'Company name is too long (max 150).';
            else { // Check uniqueness only if name is valid so far
                try {
                    $sql_check = "SELECT id FROM insurance_companies WHERE name = :name LIMIT 1";
                    $stmt_check = $pdo->prepare($sql_check);
                    $stmt_check->execute([':name' => $input_name]);
                    if ($stmt_check->fetch()) $errors['name'] = 'Company name already exists.';
                } catch (PDOException $e) {
                    $errors['database'] = 'Error checking company name uniqueness.';
                    error_log("Add Company Check Error: " . $e->getMessage());
                }
            }
            if (!empty($input_email) && !filter_var($input_email, FILTER_VALIDATE_EMAIL)) $errors['contact_email'] = 'Invalid email format.';
            elseif (strlen($input_email) > 100) $errors['contact_email'] = 'Email is too long (max 100).';

            if (!empty($input_phone) && !preg_match('/^[0-9\+\-\s\(\)]+$/', $input_phone)) $errors['contact_phone'] = 'Invalid characters in phone number.';
            elseif (strlen($input_phone) > 50) $errors['contact_phone'] = 'Phone number is too long (max 50).';
            // Add address validation if needed (e.g., length)
             if (strlen($input_address) > 500) $errors['address'] = 'Address is too long (max 500 chars).';


            if (empty($errors)) {
                try {
                    $sql_insert = "INSERT INTO insurance_companies (name, contact_email, contact_phone, address) VALUES (:name, :email, :phone, :address)";
                    $stmt_insert = $pdo->prepare($sql_insert);
                    $stmt_insert->execute([
                        ':name' => $input_name,
                        ':email' => $input_email ?: null, // Store NULL if empty
                        ':phone' => $input_phone ?: null,
                        ':address' => $input_address ?: null
                    ]);
                    $_SESSION['message'] = "Company '".htmlspecialchars($input_name)."' added successfully!";
                    $_SESSION['message_type'] = "success";
                    // Regenerate token after successful action
                     try { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); } catch (Exception $e) { /* Handle error */ }
                    header("Location: manage_companies.php"); // Redirect to list view
                    exit();
                } catch (PDOException $e) {
                    $errors['database'] = 'Database error adding company. Please try again.';
                    error_log("Add Company Insert Error: " . $e->getMessage());
                }
            }
        } // End Add Company

        // --- EDIT COMPANY LOGIC ---
        elseif (isset($_POST['update_company'])) {
            $action = 'edit'; // Keep track
            $company_id_to_edit = filter_input(INPUT_POST, 'company_id', FILTER_VALIDATE_INT);
            $company_id = $company_id_to_edit; // Ensure $company_id is set for later use if errors occur

            if (!$company_id_to_edit) {
                $errors['general'] = "Invalid Company ID for update.";
            } else {
                // Fetch original data again to compare name for uniqueness check
                $original_company_data = null;
                try {
                    $stmt_fetch_orig = $pdo->prepare("SELECT name FROM insurance_companies WHERE id = :id");
                    $stmt_fetch_orig->execute([':id' => $company_id_to_edit]);
                    $original_company_data = $stmt_fetch_orig->fetch(PDO::FETCH_ASSOC);
                    if (!$original_company_data) throw new Exception("Company not found for update check."); // Should not happen if ID was valid
                } catch (Exception $e) {
                     $errors['database'] = "Error fetching original company data for validation.";
                     error_log("Edit Company Fetch Orig Error (ID: $company_id_to_edit): " . $e->getMessage());
                }

                // Proceed only if fetching original data didn't cause critical error
                if(empty($errors['database']) && $original_company_data) {
                    $input_name = trim($_POST['name'] ?? '');
                    $input_email = trim($_POST['contact_email'] ?? '');
                    $input_phone = trim($_POST['contact_phone'] ?? '');
                    $input_address = trim($_POST['address'] ?? '');

                    // Validation (similar to add, but check uniqueness against others)
                    if (empty($input_name)) $errors['name'] = 'Company name is required.';
                    elseif (strlen($input_name) > 150) $errors['name'] = 'Company name too long.';
                    elseif ($input_name !== $original_company_data['name']) { // Check uniqueness only if name changed
                        try {
                            $sql_check = "SELECT id FROM insurance_companies WHERE name = :name AND id != :id LIMIT 1";
                            $stmt_check = $pdo->prepare($sql_check);
                            $stmt_check->execute([':name' => $input_name, ':id' => $company_id_to_edit]);
                            if ($stmt_check->fetch()) $errors['name'] = 'Another company with this name already exists.';
                        } catch (PDOException $e) {
                            $errors['database'] = 'Error checking company name uniqueness during update.';
                            error_log("Edit Company Check Error: " . $e->getMessage());
                        }
                    }
                    if (!empty($input_email) && !filter_var($input_email, FILTER_VALIDATE_EMAIL)) $errors['contact_email'] = 'Invalid email format.';
                    elseif (strlen($input_email) > 100) $errors['contact_email'] = 'Email too long.';

                    if (!empty($input_phone) && !preg_match('/^[0-9\+\-\s\(\)]+$/', $input_phone)) $errors['contact_phone'] = 'Invalid characters in phone number.';
                    elseif (strlen($input_phone) > 50) $errors['contact_phone'] = 'Phone too long.';
                    if (strlen($input_address) > 500) $errors['address'] = 'Address is too long (max 500 chars).';


                    if (empty($errors)) {
                        try {
                            $sql_update = "UPDATE insurance_companies SET name = :name, contact_email = :email, contact_phone = :phone, address = :address WHERE id = :id";
                            $stmt_update = $pdo->prepare($sql_update);
                            $success = $stmt_update->execute([ // Execute returns true on success
                                ':name' => $input_name,
                                ':email' => $input_email ?: null,
                                ':phone' => $input_phone ?: null,
                                ':address' => $input_address ?: null,
                                ':id' => $company_id_to_edit
                            ]);

                            if ($success) {
                                 // Check if any rows were actually affected - maybe no changes were made
                                 $rowCount = $stmt_update->rowCount();
                                 if ($rowCount > 0) {
                                    $_SESSION['message'] = "Company '".htmlspecialchars($input_name)."' updated successfully!";
                                    $_SESSION['message_type'] = "success";
                                 } else {
                                      $_SESSION['message'] = "No changes detected for company '".htmlspecialchars($input_name)."'.";
                                      $_SESSION['message_type'] = "info"; // Use info type for no changes
                                 }
                                // Regenerate token after successful action
                                 try { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); } catch (Exception $e) { /* Handle error */ }
                                header("Location: manage_companies.php"); // Redirect to list view
                                exit();
                            } else {
                                $errors['database'] = 'Failed to execute update statement.';
                            }
                        } catch (PDOException $e) {
                            $errors['database'] = 'Database error updating company: ' . $e->getMessage();
                            error_log("Edit Company Update Error (ID: $company_id_to_edit): " . $e->getMessage());
                        }
                    }
                }
            }
        } // End Edit Company
    } // End CSRF check else

    // If errors occurred during POST, ensure $csrf_token is still available for the form redisplay
     // $csrf_token is already assigned before the POST check, so it's available.

} // End POST handling

// =========================================================================
// --- HANDLE GET REQUESTS (List / Show Edit Form / Delete) ---
// =========================================================================
else { // Not a POST request, handle GET actions

    // --- DELETE COMPANY LOGIC ---
    if ($action === 'delete' && $company_id) {
        $token = filter_input(INPUT_GET, 'token', FILTER_SANITIZE_STRING);

        // Validate CSRF Token from GET parameter
        if (!$token || !$csrf_token || !hash_equals($csrf_token, $token)) {
             $_SESSION['message'] = "Invalid or missing security token. Deletion cancelled.";
             $_SESSION['message_type'] = "error";
        } else {
            // Proceed with Deletion Logic (CSRF is valid)
            try {
                // Check if company exists before attempting delete
                $sql_check_del = "SELECT id, name FROM insurance_companies WHERE id = :id";
                $stmt_check_del = $pdo->prepare($sql_check_del);
                $stmt_check_del->execute([':id' => $company_id]);
                $company_to_delete = $stmt_check_del->fetch(PDO::FETCH_ASSOC);

                if (!$company_to_delete) {
                     $_SESSION['message'] = "Error: Company with ID $company_id not found for deletion.";
                     $_SESSION['message_type'] = "error";
                } else {
                    // Optional: Add check here if company is linked to essential data that prevents deletion
                    // e.g., Check if users are linked to this company ID
                     $sql_check_users = "SELECT COUNT(*) FROM users WHERE company_id = :company_id";
                     $stmt_check_users = $pdo->prepare($sql_check_users);
                     $stmt_check_users->execute([':company_id' => $company_id]);
                     $user_count = $stmt_check_users->fetchColumn();

                     if ($user_count > 0) {
                          $_SESSION['message'] = "Cannot delete company '".htmlspecialchars($company_to_delete['name'])."' because {$user_count} user(s) are still assigned to it.";
                          $_SESSION['message_type'] = "error";
                     } else {
                         // Proceed with deletion if no blocking dependencies found
                         $sql_delete = "DELETE FROM insurance_companies WHERE id = :id";
                         $stmt_delete = $pdo->prepare($sql_delete);
                         $stmt_delete->bindParam(':id', $company_id, PDO::PARAM_INT);

                         if ($stmt_delete->execute()) {
                             if ($stmt_delete->rowCount() > 0) {
                                 $_SESSION['message'] = "Company '".htmlspecialchars($company_to_delete['name'])."' (ID: $company_id) deleted successfully.";
                                 $_SESSION['message_type'] = "success";
                             } else {
                                 $_SESSION['message'] = "Company (ID: $company_id) could not be deleted (already removed?).";
                                 $_SESSION['message_type'] = "warning";
                             }
                         } else {
                             $_SESSION['message'] = "Failed to delete company (ID: $company_id). Database error.";
                             $_SESSION['message_type'] = "error";
                         }
                     }
                }
            } catch (PDOException $e) {
                 // Catch potential database errors during delete or checks
                 $_SESSION['message'] = "Database error during deletion (ID: $company_id). Check logs.";
                 $_SESSION['message_type'] = "error";
                 error_log("Delete Company Error (ID: $company_id): " . $e->getMessage());
            }
        }
        // Regenerate token after action attempt (success or fail)
        try { $_SESSION['csrf_token'] = bin2hex(random_bytes(32)); } catch (Exception $e) { /* Handle error */ }
        header("Location: manage_companies.php"); // Redirect back to list view
        exit();
    }
    // --- Other GET actions are handled below ---

} // End GET handling


// =========================================================================
// --- PREPARE DATA FOR DISPLAY (Edit Form or List View) ---
// =========================================================================

// --- PREPARE EDIT FORM DATA ---
// If action is 'edit' and we have a valid ID, fetch data (unless errors occurred during POST, in which case $errors will be non-empty and $input_* vars hold submitted data)
if ($action === 'edit' && $company_id && empty($errors)) {
     try {
        $sql_fetch_edit = "SELECT * FROM insurance_companies WHERE id = :id";
        $stmt_fetch_edit = $pdo->prepare($sql_fetch_edit);
        $stmt_fetch_edit->execute([':id' => $company_id]);
        $company_to_edit = $stmt_fetch_edit->fetch(PDO::FETCH_ASSOC);

        if (!$company_to_edit) {
            $_SESSION['message'] = "Company with ID $company_id not found for editing.";
            $_SESSION['message_type'] = "error";
            header("Location: manage_companies.php");
            exit();
        }
        // Pre-populate form vars from DB *only if* they weren't already set by POST error handling
        if (empty($input_name)) $input_name = $company_to_edit['name'] ?? '';
        if (empty($input_email)) $input_email = $company_to_edit['contact_email'] ?? '';
        if (empty($input_phone)) $input_phone = $company_to_edit['contact_phone'] ?? '';
        if (empty($input_address)) $input_address = $company_to_edit['address'] ?? '';

     } catch (PDOException $e) {
        $fetch_error = "Database error fetching company data for editing (ID: $company_id).";
        error_log("Edit Company Fetch Error (ID: $company_id): " . $e->getMessage());
        $action = 'list'; // Fallback to list view on error
     }
}

// --- PREPARE LIST VIEW DATA ---
// We fetch list data *only* if we intend to show the list (action='list')
// This prevents unnecessary queries when showing add/edit forms.
if ($action === 'list') {
     try {
        $sql_list = "SELECT * FROM insurance_companies ORDER BY name ASC";
        $stmt_list = $pdo->query($sql_list); // Simple query, no user input
        $companies = $stmt_list->fetchAll(PDO::FETCH_ASSOC);
     } catch (PDOException $e) {
        $fetch_error = "Error fetching companies list: " . $e->getMessage();
        error_log("Manage Companies Fetch List Error: " . $e->getMessage());
        $companies = []; // Ensure companies is an empty array on error
     }
}

// --- Retrieve Flash Message from Session (Do this late so POST/GET handlers can set it) ---
// This ensures messages from redirects (like after delete) are captured
$message = $_SESSION['message'] ?? null;
$message_type = $_SESSION['message_type'] ?? 'info';
unset($_SESSION['message'], $_SESSION['message_type']); // Clear after retrieving

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Insurance Companies - Admin | ClaimsPro</title>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        /* === Internal CSS - Oxford Interface Theme === */
        :root {
            --oxford-blue: #002147; --oxford-light-blue: #00366c; --oxford-accent: #00a4e4;
            --oxford-white: #ffffff; --oxford-off-white: #f8f9fa; --medium-gray: #dee2e6;
            --light-gray: #f1f3f5; --dark-gray: #6c757d; --text-color: #212529;
            --text-muted: #6c757d; --border-color: #e9ecef; --success-green: #28a745;
            --success-bg: #d4edda; --success-border: #c3e6cb; --success-text: #155724;
            --info-blue: #17a2b8; --info-bg: #d1ecf1; --info-border: #bee5eb; --info-text: #0c5460;
            --warning-yellow: #ffc107; --warning-bg: #fff3cd; --warning-border: #ffeeba; --warning-text: #856404;
            --error-red: #dc3545; --error-bg: #f8d7da; --error-border: #f5c6cb; --error-text: #721c24;
            --button-text-color: #ffffff; --input-bg: #ffffff; --focus-ring-color: rgba(0, 164, 228, 0.25);
            --font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            --sidebar-width: 280px; --sidebar-collapsed-width: 80px; --header-height: 70px;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { font-family: var(--font-family); display: flex; min-height: 100vh; background-color: var(--oxford-off-white); color: var(--text-color); line-height: 1.6; font-size: 16px; transition: margin-left 0.3s ease; }
        a { color: var(--oxford-blue); text-decoration: none; transition: color 0.2s ease; }
        a:hover { text-decoration: underline; color: var(--oxford-accent); }
        h1, h2, h3, h4 { color: var(--oxford-blue); margin-bottom: 0.75em; font-weight: 600; line-height: 1.3; }

        /* --- Layout & Sidebar --- */
        .sidebar { width: var(--sidebar-width); background-color: var(--oxford-blue); color: var(--oxford-white); padding: 0; height: 100vh; position: fixed; top: 0; left: 0; transition: width 0.3s ease-in-out; box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1); z-index: 1000; display: flex; flex-direction: column; overflow-y: auto; overflow-x: hidden; }
        .sidebar-header { padding: 20px 25px; display: flex; align-items: center; border-bottom: 1px solid var(--oxford-light-blue); flex-shrink: 0; }
        .sidebar-header img { height: 40px; margin-right: 15px; }
        .sidebar-header h2 { color: var(--oxford-white); font-size: 1.4rem; margin: 0; font-weight: 600; }
        .sidebar-menu { list-style: none; padding: 20px 0; flex-grow: 1; }
        .sidebar-menu li { margin: 0; }
        .sidebar-menu li a { color: var(--oxford-white); padding: 14px 25px; display: flex; align-items: center; text-decoration: none; transition: background-color 0.2s ease, color 0.2s ease; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sidebar-menu li a:hover { background-color: var(--oxford-light-blue); }
        .sidebar-menu li a.active { background-color: var(--oxford-accent); font-weight: 500; }
        .sidebar-menu li a i { font-size: 1.1em; margin-right: 15px; width: 20px; text-align: center; transition: margin-right 0.3s ease; }
        .sidebar-menu li a span { transition: opacity 0.2s ease; opacity: 1;}
        .menu-divider { height: 1px; background-color: var(--oxford-light-blue); margin: 15px 25px; }
        .sidebar-footer { padding: 15px 25px; font-size: 0.8em; text-align: center; border-top: 1px solid var(--oxford-light-blue); color: rgba(255, 255, 255, 0.7); flex-shrink: 0; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

        .main-content { margin-left: var(--sidebar-width); width: calc(100% - var(--sidebar-width)); padding: 30px; transition: margin-left 0.3s ease-in-out, width 0.3s ease-in-out; flex-grow: 1; }
        .header { display: flex; align-items: center; justify-content: space-between; padding: 15px 25px; background-color: var(--oxford-white); box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); margin-bottom: 30px; border-radius: 8px; flex-wrap: wrap; min-height: var(--header-height); }
        .header h1 { margin: 0; font-size: 1.8rem; color: var(--oxford-blue); flex-grow: 1; margin-left: 15px; }
        .sidebar-toggle-btn { background: none; border: none; color: var(--oxford-blue); font-size: 1.5rem; cursor: pointer; padding: 5px; line-height: 1; }
        .user-info { display: flex; align-items: center; margin-left: auto; }
        .user-info img { width: 45px; height: 45px; border-radius: 50%; margin-right: 15px; border: 2px solid var(--medium-gray); object-fit: cover; }
        .user-details { display: flex; flex-direction: column; align-items: flex-end; }
        .user-name { font-weight: 600; color: var(--text-color); }
        .user-role { font-size: 0.85em; color: var(--text-muted); text-transform: capitalize; }

        .content-wrapper { background-color: var(--oxford-white); padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); }

        /* --- Page Specific: Manage Companies --- */
        .page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 30px; flex-wrap: wrap; border-bottom: 1px solid var(--medium-gray); padding-bottom: 15px; gap: 15px; }
        .page-header h2 { margin: 0; font-size: 1.7rem; }
        .action-link-button, .back-link { color: var(--button-text-color); background-color: var(--info-blue); padding: 8px 16px; border-radius: 5px; text-decoration: none; display: inline-flex; align-items: center; font-weight: 500; transition: background-color 0.2s ease; }
        .action-link-button:hover, .back-link:hover { background-color: #138496; color: var(--button-text-color); text-decoration: none; }
        .action-link-button i, .back-link i { margin-right: 8px; }
        .back-link { background-color: var(--dark-gray); }
        .back-link:hover { background-color: #5a6268; }

        /* --- Table Styles --- */
        .table-container { overflow-x: auto; width: 100%; margin-top: 20px; border: 1px solid var(--border-color); border-radius: 8px; }
        .data-table { width: 100%; border-collapse: collapse; background-color: var(--oxford-white); }
        .data-table th, .data-table td { border-bottom: 1px solid var(--border-color); padding: 14px 18px; text-align: left; vertical-align: middle; font-size: 0.95rem; }
        .data-table th { background-color: var(--oxford-off-white); color: var(--oxford-blue); font-weight: 600; text-transform: uppercase; font-size: 0.85rem; white-space: nowrap; border-bottom-width: 2px; }
        .data-table tbody tr:last-child td { border-bottom: none; }
        .data-table tbody tr:nth-child(even) { background-color: var(--oxford-off-white); }
        .data-table tbody tr:hover { background-color: var(--light-gray); }
        .data-table td.action-buttons { white-space: nowrap; text-align: right;}
        .action-buttons a, .action-buttons button { display: inline-flex; align-items: center; padding: 6px 12px; border-radius: 4px; text-decoration: none; font-size: 0.85rem; border: none; cursor: pointer; transition: all 0.2s ease; font-weight: 500; color: var(--button-text-color); margin-left: 8px; }
        .action-buttons a:first-child, .action-buttons button:first-child { margin-left: 0; }
        .action-buttons i { margin-right: 5px; }
        .edit-btn { background-color: var(--warning-yellow); color: #333; }
        .edit-btn:hover { background-color: #e0a800; }
        .delete-btn { background-color: var(--error-red); }
        .delete-btn:hover { background-color: #c82333; }
        .no-results { text-align: center; padding: 40px 20px; color: var(--dark-gray); font-style: italic; background-color: var(--light-gray); border: 1px dashed var(--medium-gray); border-radius: 8px; margin-top: 20px; }
        .no-results i { display: block; font-size: 2.5em; margin-bottom: 15px; color: var(--medium-gray);}


        /* --- Form Styles --- */
        .company-form-container { max-width: 700px; margin: 0 auto; }
        .company-form .form-group { margin-bottom: 20px; }
        .company-form label { display: block; margin-bottom: 8px; font-weight: 600; color: var(--text-color); font-size: 0.95em; }
        .company-form input[type="text"],
        .company-form input[type="email"],
        .company-form input[type="tel"],
        .company-form textarea {
            width: 100%; padding: 10px 14px; border: 1px solid var(--border-color); border-radius: 5px; font-size: 1rem;
            background-color: var(--input-bg); transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .company-form input:focus, .company-form textarea:focus { border-color: var(--oxford-light-blue); outline: none; box-shadow: 0 0 0 3px var(--focus-ring-color); }
        .company-form textarea { min-height: 100px; resize: vertical; }
        .company-form .submit-btn {
             padding: 12px 25px; font-size: 1rem; background-color: var(--success-green); color: var(--button-text-color);
             border: none; border-radius: 5px; cursor: pointer; transition: background-color 0.3s ease;
             display: inline-flex; align-items: center; font-weight: 500;
        }
        .company-form .submit-btn:hover { background-color: #218838; }
        .company-form .submit-btn.update { background-color: var(--info-blue); }
        .company-form .submit-btn.update:hover { background-color: #138496; }
        .company-form .submit-btn i { margin-right: 8px; }
        .field-error { color: var(--error-red); font-size: 0.85em; margin-top: 5px; display: block; }
        .form-actions { text-align: right; margin-top: 30px; }

        /* --- Messages --- */
        .message { padding: 15px 20px; border-radius: 6px; margin-bottom: 25px; font-size: 0.95rem; border: 1px solid transparent; display: flex; align-items: flex-start; }
        .message i { margin-right: 10px; font-size: 1.2em; line-height: 1.4; flex-shrink: 0; }
        .message-error { color: var(--error-text); background-color: var(--error-bg); border-color: var(--error-border); }
        .message-success { color: var(--success-text); background-color: var(--success-bg); border-color: var(--success-border); }
        .message-info { color: var(--info-text); background-color: var(--info-bg); border-color: var(--info-border); }
        .message-warning { color: var(--warning-text); background-color: var(--warning-bg); border-color: var(--warning-border); }

        /* --- Sidebar Collapsed State & Responsive --- */
        body.sidebar-collapsed .sidebar { width: var(--sidebar-collapsed-width); }
        body.sidebar-collapsed .main-content { margin-left: var(--sidebar-collapsed-width); width: calc(100% - var(--sidebar-collapsed-width)); }
        body.sidebar-collapsed .sidebar-header h2 { display: none; } body.sidebar-collapsed .sidebar-header img { margin-right: 0; }
        body.sidebar-collapsed .sidebar-menu li a span { opacity: 0; width: 0; display: inline-block; overflow: hidden; }
        body.sidebar-collapsed .sidebar-menu li a { justify-content: center; } body.sidebar-collapsed .sidebar-menu li a i { margin-right: 0; }
        body.sidebar-collapsed .menu-divider { margin: 15px 10px; } body.sidebar-collapsed .sidebar-footer { display: none; }
        @media (max-width: 992px) { .header h1 { font-size: 1.6rem; } }
        @media (max-width: 768px) {
            body:not(.sidebar-collapsed) .sidebar { width: var(--sidebar-collapsed-width); } body:not(.sidebar-collapsed) .main-content { margin-left: var(--sidebar-collapsed-width); width: calc(100% - var(--sidebar-collapsed-width)); }
            body:not(.sidebar-collapsed) .sidebar-header h2 { display: none; } body:not(.sidebar-collapsed) .sidebar-header img { margin-right: 0; }
            body:not(.sidebar-collapsed) .sidebar-menu li a span { opacity: 0; width: 0; } body:not(.sidebar-collapsed) .sidebar-menu li a { justify-content: center; }
            body:not(.sidebar-collapsed) .sidebar-menu li a i { margin-right: 0; } body:not(.sidebar-collapsed) .menu-divider { margin: 15px 10px; }
            body:not(.sidebar-collapsed) .sidebar-footer { display: none; }
            .header { padding: 10px 15px; min-height: 60px; } .header h1 { font-size: 1.4rem; margin-left: 10px; }
            .user-info img { width: 40px; height: 40px; margin-right: 10px; } .user-details { display: none; }
            .main-content { padding: 15px; } .content-wrapper { padding: 20px; } .page-header h2 { font-size: 1.5rem; }
            .action-link-button { padding: 6px 12px; font-size: 0.9em; }
            .data-table th, .data-table td { padding: 10px 12px; font-size: 0.9rem; }
            .action-buttons a, .action-buttons button { padding: 5px 10px; font-size: 0.8rem; margin-left: 5px;}
        }
        @media (max-width: 576px) { .company-form-container { max-width: 100%; } }

    </style>
</head>
<body class=""> <div class="sidebar">
        <div class="sidebar-header">
            <img src="../assets/images/logo.png" alt="ClaimsPro Logo" onerror="this.style.display='none'; this.onerror=null;">
            <h2>ClaimsPro</h2>
        </div>
        <ul class="sidebar-menu">
             <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
             <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
             <li><a href="manage_users.php" class="<?= ($currentPage == 'manage_users.php') ? 'active' : '' ?>"><i class="fas fa-users-cog"></i> <span>Manage Users</span></a></li>
             <li><a href="manage_companies.php" class="active"><i class="fas fa-building"></i> <span>Manage Companies</span></a></li>
             <li><a href="review_claims.php" class="<?= ($currentPage == 'review_claims.php') ? 'active' : '' ?>"><i class="fas fa-check-circle"></i> <span>Review Claims</span></a></li>
             <li><a href="reports.php" class="<?= ($currentPage == 'reports.php') ? 'active' : '' ?>"><i class="fas fa-chart-bar"></i> <span>Reports</span></a></li>
             <li><a href="view_logs.php" class="<?= ($currentPage == 'view_logs.php') ? 'active' : '' ?>"><i class="fas fa-clipboard-list"></i> <span>System Logs</span></a></li>
             <li><a href="settings.php" class="<?= ($currentPage == 'settings.php') ? 'active' : '' ?>"><i class="fas fa-cog"></i> <span>Settings</span></a></li>
             <li class="menu-divider"></li>
             <li><a href="profile.php" class="<?= ($currentPage == 'profile.php') ? 'active' : '' ?>"><i class="fas fa-user"></i> <span>My Profile</span></a></li>
             <li><a href="../logout.php"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
        </ul>
         <div class="sidebar-footer"> &copy; <?= date('Y') ?> ClaimsPro Inc. </div>
    </div>

    <div class="main-content">
        <div class="header">
             <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
             <h1>Manage Insurance Companies</h1>
             <div class="user-info">
                 <img src="<?= htmlspecialchars($current_user['avatar']) ?>" alt="Admin Avatar" onerror="this.src='../assets/images/avatars/default.png'; this.onerror=null;">
                 <div class="user-details">
                     <span class="user-name"><?= htmlspecialchars($full_name) ?></span>
                     <span class="user-role"><?= htmlspecialchars(ucfirst($user_role)) ?></span>
                 </div>
             </div>
        </div>

        <div class="content-wrapper">

            <?php if ($message): ?>
                <div class="message message-<?= htmlspecialchars($message_type) ?>">
                    <i class="fas <?= ($message_type == 'error' ? 'fa-exclamation-circle' : ($message_type == 'success' ? 'fa-check-circle' : 'fa-info-circle')) ?>"></i>
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <?php // --- Decide whether to show Form or List --- ?>
            <?php if ($action === 'add' || $action === 'edit'): ?>

                <?php // --- ADD/EDIT FORM --- ?>
                <div class="company-form-container">
                    <div class="page-header">
                         <h2><?= $action === 'edit' && $company_to_edit ? 'Edit Company: ' . htmlspecialchars($company_to_edit['name']) : 'Add New Insurance Company' ?></h2>
                         <a href="manage_companies.php" class="back-link"><i class="fas fa-arrow-left"></i> Cancel / Back to List</a>
                    </div>

                    <?php // Display validation errors ?>
                    <?php if (!empty($errors)): ?>
                        <div class="message message-error">
                             <strong>Please fix the following issues:</strong>
                             <ul>
                                 <?php foreach (array_unique($errors) as $error_msg): // Show each unique error once ?>
                                     <li><?= htmlspecialchars($error_msg); ?></li>
                                 <?php endforeach; ?>
                             </ul>
                        </div>
                    <?php endif; ?>

                    <?php // Display fetch error for edit form ?>
                    <?php if ($action === 'edit' && $fetch_error && !$company_to_edit): ?>
                         <p class="message message-error"><?= htmlspecialchars($fetch_error) ?></p>
                    <?php else: // Show form if no fatal fetch error for edit, or if adding ?>
                       <form action="manage_companies.php<?= $action === 'edit' && $company_id ? '?action=edit&id='.$company_id : '?action=add' ?>" method="POST" class="company-form" novalidate>
                           <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token ?? ''); // Ensure token exists ?>">
                           <?php if ($action === 'edit' && $company_id): ?>
                               <input type="hidden" name="company_id" value="<?= htmlspecialchars($company_id); ?>">
                           <?php endif; ?>

                           <div class="form-group">
                               <label for="name">Company Name <span style="color:var(--error-red); font-weight:bold;">*</span></label>
                               <input type="text" id="name" name="name" required value="<?= htmlspecialchars($input_name) ?>" maxlength="150" aria-describedby="name_error">
                               <?php if (!empty($errors['name'])): ?><span id="name_error" class="field-error"><?= htmlspecialchars($errors['name']) ?></span><?php endif; ?>
                           </div>
                           <div class="form-group">
                               <label for="contact_email">Contact Email</label>
                               <input type="email" id="contact_email" name="contact_email" value="<?= htmlspecialchars($input_email) ?>" maxlength="100" aria-describedby="email_error">
                                <?php if (!empty($errors['contact_email'])): ?><span id="email_error" class="field-error"><?= htmlspecialchars($errors['contact_email']) ?></span><?php endif; ?>
                           </div>
                            <div class="form-group">
                               <label for="contact_phone">Contact Phone</label>
                               <input type="tel" id="contact_phone" name="contact_phone" value="<?= htmlspecialchars($input_phone) ?>" maxlength="50" aria-describedby="phone_error">
                                <?php if (!empty($errors['contact_phone'])): ?><span id="phone_error" class="field-error"><?= htmlspecialchars($errors['contact_phone']) ?></span><?php endif; ?>
                           </div>
                            <div class="form-group">
                               <label for="address">Address</label>
                               <textarea id="address" name="address" rows="4" aria-describedby="address_error"><?= htmlspecialchars($input_address) ?></textarea>
                                <?php if (!empty($errors['address'])): ?><span id="address_error" class="field-error"><?= htmlspecialchars($errors['address']) ?></span><?php endif; ?>
                           </div>


                           <div class="form-actions">
                               <button type="submit" name="<?= $action === 'edit' ? 'update_company' : 'add_company' ?>" class="submit-btn <?= $action === 'edit' ? 'update' : '' ?>">
                                   <i class="fas <?= $action === 'edit' ? 'fa-save' : 'fa-plus-circle' ?>"></i> <?= $action === 'edit' ? 'Update Company' : 'Add Company' ?>
                               </button>
                           </div>
                       </form>
                     <?php endif; // End else for showing form ?>
                </div>

            <?php else: ?>

                <?php // --- LIST VIEW --- ?>
                <div class="page-header">
                     <h2>Insurance Companies</h2>
                     <a href="manage_companies.php?action=add" class="action-link-button"><i class="fas fa-plus-circle"></i> Add New Company</a>
                </div>

                <?php if ($fetch_error): ?>
                    <p class="message message-error"><i class="fas fa-exclamation-triangle"></i> <?= htmlspecialchars($fetch_error) ?></p>
                <?php elseif (empty($companies)): ?>
                     <p class="no-results">
                          <i class="fas fa-building"></i>
                          No insurance companies found. Add one to get started.
                     </p>
                <?php else: ?>
                    <div class="table-container">
                        <table class="data-table companies-table">
                             <thead>
                                 <tr>
                                     <th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Address</th><th>Actions</th>
                                 </tr>
                             </thead>
                             <tbody>
                                 <?php foreach ($companies as $company): ?>
                                     <tr>
                                         <td><?= htmlspecialchars($company['id']) ?></td>
                                         <td><?= htmlspecialchars($company['name']) ?></td>
                                         <td><?= htmlspecialchars($company['contact_email'] ?? 'N/A') ?></td>
                                         <td><?= htmlspecialchars($company['contact_phone'] ?? 'N/A') ?></td>
                                         <td><?= nl2br(htmlspecialchars(substr($company['address'] ?? 'N/A', 0, 50))) . (strlen($company['address'] ?? '') > 50 ? '...' : '') // Show snippet ?></td>
                                         <td class="action-buttons">
                                             <a href="manage_companies.php?action=edit&id=<?= htmlspecialchars($company['id']) ?>" class="edit-btn" title="Edit Company"><i class="fas fa-edit"></i> Edit</a>
                                             <a href="manage_companies.php?action=delete&id=<?= htmlspecialchars($company['id']) ?>&token=<?= htmlspecialchars($csrf_token ?? '') // Ensure token exists ?>"
                                                 class="delete-btn"
                                                 title="Delete Company"
                                                 onclick="return confirm('Are you sure you want to delete company \'<?= htmlspecialchars(addslashes($company['name'])) ?>\' (ID: <?= $company['id'] ?>)? This cannot be undone and might affect linked users/data.');">
                                                  <i class="fas fa-trash-alt"></i> Delete
                                             </a>
                                         </td>
                                     </tr>
                                 <?php endforeach; ?>
                             </tbody>
                        </table>
                    </div>
                <?php endif; ?>

            <?php endif; // End if/else for action view ?>

        </div> </div> <script>
        // Sidebar Toggle Script (Same as previous responses)
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggle = document.getElementById('sidebarToggle');
            const body = document.body;
            const SIDEBAR_COLLAPSED_KEY = 'sidebarCollapsed'; // Use a consistent key

            const toggleSidebar = () => {
                body.classList.toggle('sidebar-collapsed');
                localStorage.setItem(SIDEBAR_COLLAPSED_KEY, body.classList.contains('sidebar-collapsed') ? 'true' : 'false');
            };

            // Apply initial state based on localStorage
            if (localStorage.getItem(SIDEBAR_COLLAPSED_KEY) === 'true') {
                 // Check window width if you only want it collapsed on larger screens initially
                 // if (window.innerWidth > 768) {
                     body.classList.add('sidebar-collapsed');
                 // }
            } else {
                 body.classList.remove('sidebar-collapsed');
            }


            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', toggleSidebar);
            }

            // Optional: Add resize listener if you want different default states based on width
            // window.addEventListener('resize', () => { /* Add logic if needed */ });
        });
    </script>
</body>
</html>