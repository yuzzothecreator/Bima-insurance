<?php
// company_admin/assign_assessor_action.php - Processes assessor assignment from Company Admin

// 1. Start Session FIRST
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. Database Connection
require_once '../includes/db.php'; // Adjust path as needed

// 3. Authentication and Role Check (Must be Company Admin with a Company ID)
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'company_admin' || empty($_SESSION['user']['company_id']) ) {
    $_SESSION['message'] = "Error: Unauthorized access. Please login as a Company Admin.";
    $_SESSION['message_type'] = "error";
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// Get Company Admin Info
$current_user = $_SESSION['user'];
$company_admin_id = $current_user['id'];
$company_admin_company_id = $current_user['company_id']; // The Company this Admin belongs to

// 4. Verify Request Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['message'] = "Invalid request method.";
    $_SESSION['message_type'] = "error";
    header("Location: dashboard.php"); // Redirect back to company admin dashboard
    exit();
}

// 5. CSRF Token Validation
if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
     $_SESSION['message'] = "Invalid security token. Please try submitting the form again.";
     $_SESSION['message_type'] = "error";
     header("Location: dashboard.php");
     exit();
}

// 6. Retrieve and Validate POST Data
$report_id = filter_input(INPUT_POST, 'report_id', FILTER_VALIDATE_INT);
$assessor_id_input = $_POST['assessor_id'] ?? null; // Allow unassign
$assessor_id = null; // Default to null

$errors = [];

// Basic validation
if (!$report_id || $report_id <= 0) {
    $errors[] = "Invalid Report ID provided.";
}

// Validate Assessor ID if provided
if ($assessor_id_input !== null && $assessor_id_input !== '') {
    $assessor_id_validated = filter_var($assessor_id_input, FILTER_VALIDATE_INT);
    if ($assessor_id_validated === false || $assessor_id_validated <= 0) {
         $errors[] = "Invalid Assessor ID format.";
    } else {
        $assessor_id = $assessor_id_validated;
    }
}


// 7. Authorization & Existence Checks (Crucial for Company Admin)
if (empty($errors)) {
    try {
        // Check 1: Does the report exist AND belong to this Admin's company?
        $stmt_check_report = $pdo->prepare("SELECT id, status, customer_email FROM incident_reports WHERE id = :report_id AND insurance_company_id = :company_id");
        $stmt_check_report->execute([':report_id' => $report_id, ':company_id' => $company_admin_company_id]);
        $report_data = $stmt_check_report->fetch(PDO::FETCH_ASSOC);

        if (!$report_data) {
            $errors[] = "Report #{$report_id} not found or does not belong to your company.";
        } else {
            $customer_email = $report_data['customer_email']; // Fetch customer email for notification

            // Check 2: If assigning an assessor, does that assessor exist, have 'assessor' role, AND belong to this Admin's company?
            if ($assessor_id !== null) {
                $stmt_check_assessor = $pdo->prepare("SELECT id FROM users WHERE id = :assessor_id AND role = 'assessor' AND company_id = :company_id");
                $stmt_check_assessor->execute([':assessor_id' => $assessor_id, ':company_id' => $company_admin_company_id]);
                if ($stmt_check_assessor->rowCount() === 0) {
                    $errors[] = "Selected Assessor (ID: {$assessor_id}) not found, is not an assessor, or does not belong to your company.";
                }
            }
            // Check 3: Is the report status valid for assignment/update? (e.g., not already approved/rejected)
            if (!in_array($report_data['status'], ['pending', 'under_review', 'assessed'])) {
                 $errors[] = "Cannot assign assessor; report status is currently '{$report_data['status']}'.";
            }
        }

    } catch (PDOException $e) {
        $errors[] = "Database error during verification.";
        error_log("Company Admin Assign Action - Verification Error: " . $e->getMessage());
    }
}


// 8. Handle Validation/Authorization Errors
if (!empty($errors)) {
    $_SESSION['message'] = "Assignment failed: " . implode(" ", $errors);
    $_SESSION['message_type'] = "error";
    header("Location: dashboard.php"); // Redirect back to the dashboard
    exit();
}

// 9. Validation & Authorization Passed - Perform Database Update
try {
    // Determine the new status based on assignment/unassignment
    $new_status = ($assessor_id !== null) ? 'under_review' : 'pending'; // Assign -> under_review, Unassign -> pending

    $sql_update = "UPDATE incident_reports
                   SET assigned_assessor_id = :assessor_id,
                       status = :status,
                       updated_at = NOW()
                   WHERE id = :report_id
                   AND insurance_company_id = :company_id"; // Extra check for safety

    $stmt_update = $pdo->prepare($sql_update);

    // Bind parameters carefully
    $stmt_update->bindParam(':assessor_id', $assessor_id, ($assessor_id === null) ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmt_update->bindParam(':status', $new_status, PDO::PARAM_STR);
    $stmt_update->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_update->bindParam(':company_id', $company_admin_company_id, PDO::PARAM_INT); // Ensure we only update company's report

    if ($stmt_update->execute()) {
        if ($stmt_update->rowCount() > 0) {
            // Set success message based on action
            if ($assessor_id !== null) {
                $_SESSION['message'] = "Assessor successfully assigned to Report #{$report_id}.";

                // --- Send Notification (AFTER successful update) ---
                require_once '../includes/notification_helper.php'; // Add this line
                sendClaimNotificationEmail($pdo, (int)$report_id, 'assigned');

            } else {
                 $_SESSION['message'] = "Assessor successfully unassigned from Report #{$report_id}.";
            }
            $_SESSION['message_type'] = "success";
        } else {
             $_SESSION['message'] = "No changes made to assignment for Report #{$report_id} (already in desired state?).";
             $_SESSION['message_type'] = "info";
        }
    } else {
        // Execution failed
        $_SESSION['message'] = "Database error occurred during assignment update.";
        $_SESSION['message_type'] = "error";
    }

} catch (PDOException $e) {
    error_log("Company Admin Assign Action - Update Error: " . $e->getMessage());
    $_SESSION['message'] = "A database error occurred. Please try again.";
    $_SESSION['message_type'] = "error";
}

// 10. Regenerate CSRF token & Redirect
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
header("Location: dashboard.php"); // Redirect back to company admin dashboard
exit();