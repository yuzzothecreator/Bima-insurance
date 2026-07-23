<?php
// company_admin/assign_assessor_action.php - Processes assessor assignment from Company Admin

// Enable error reporting for debugging - REMOVE FOR PRODUCTION
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 1. Start Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. Database Connection
require_once '../includes/db.php';
// 3. Notification Helper
require_once '../includes/notification_helper.php'; // Included early for access

// 4. Authentication and Role Check
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'company_admin' || empty($_SESSION['user']['company_id'])) {
    $_SESSION['message'] = "Error: Unauthorized access.";
    $_SESSION['message_type'] = "error";
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// Get Company Admin Info
$current_user = $_SESSION['user'];
$company_admin_company_id = $current_user['company_id'];

// 5. Verify Request Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['message'] = "Invalid request method.";
    $_SESSION['message_type'] = "error";
    header("Location: dashboard.php");
    exit();
}

// 6. CSRF Token Validation
if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    $_SESSION['message'] = "Invalid security token. Please try again.";
    $_SESSION['message_type'] = "error";
    header("Location: dashboard.php");
    exit();
}

// 7. Retrieve and Validate POST Data
$report_id = filter_input(INPUT_POST, 'report_id', FILTER_VALIDATE_INT);
$assessor_id_input = $_POST['assessor_id'] ?? null;
$assessor_id = null; // Default to null (unassign)

$errors = [];

if (!$report_id) {
    $errors[] = "Invalid Report ID provided.";
}

// Validate Assessor ID if a value is actually submitted
if ($assessor_id_input !== null && $assessor_id_input !== '') {
    $assessor_id_validated = filter_var($assessor_id_input, FILTER_VALIDATE_INT);
    if (!$assessor_id_validated) {
        $errors[] = "Invalid Assessor ID format.";
    } else {
        $assessor_id = $assessor_id_validated;
    }
}

// 8. Authorization & Existence Checks
if (empty($errors)) {
    try {
        // Check 1: Does the report exist AND belong to this Admin's company?
        $stmt_check_report = $pdo->prepare(
            "SELECT id, status FROM incident_reports WHERE id = :report_id AND insurance_company_id = :company_id"
        );
        $stmt_check_report->execute([':report_id' => $report_id, ':company_id' => $company_admin_company_id]);
        $report_data = $stmt_check_report->fetch(PDO::FETCH_ASSOC);

        if (!$report_data) {
            $errors[] = "Report #{$report_id} not found or does not belong to your company.";
        } else {
            // Check 2: If assigning, does the assessor exist and belong to the same company?
            if ($assessor_id !== null) {
                $stmt_check_assessor = $pdo->prepare(
                    "SELECT id FROM users WHERE id = :assessor_id AND role = 'assessor' AND company_id = :company_id"
                );
                $stmt_check_assessor->execute([':assessor_id' => $assessor_id, ':company_id' => $company_admin_company_id]);
                if ($stmt_check_assessor->rowCount() === 0) {
                    $errors[] = "Selected Assessor not found or does not belong to your company.";
                }
            }
            // Check 3: Is the report status valid for assignment?
            if (!in_array($report_data['status'], ['pending', 'under_review', 'assessed'])) {
                $errors[] = "Cannot assign assessor; report status is '{$report_data['status']}'.";
            }
        }
    } catch (PDOException $e) {
        $errors[] = "Database error during verification.";
        error_log("Assign Assessor - Verification Error: " . $e->getMessage());
    }
}

// 9. Handle Validation Errors
if (!empty($errors)) {
    $_SESSION['message'] = "Assignment failed: " . implode(" ", $errors);
    $_SESSION['message_type'] = "error";
    header("Location: dashboard.php");
    exit();
}

// 10. Perform Database Update
try {
    $new_status = ($assessor_id !== null) ? 'under_review' : 'pending';

    $sql_update = "UPDATE incident_reports
                   SET assigned_assessor_id = :assessor_id,
                       status = :status,
                       updated_at = NOW()
                   WHERE id = :report_id AND insurance_company_id = :company_id";

    $stmt_update = $pdo->prepare($sql_update);

    $stmt_update->bindParam(':assessor_id', $assessor_id, ($assessor_id === null) ? PDO::PARAM_NULL : PDO::PARAM_INT);
    $stmt_update->bindParam(':status', $new_status, PDO::PARAM_STR);
    $stmt_update->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_update->bindParam(':company_id', $company_admin_company_id, PDO::PARAM_INT);

    if ($stmt_update->execute()) {
        if ($stmt_update->rowCount() > 0) {
            if ($assessor_id !== null) {
                $_SESSION['message'] = "Assessor successfully assigned to Report #{$report_id}.";

                // --- SEND NOTIFICATION TO ASSESSOR ---
                // This is placed in a separate try-catch to prevent email failures
                // from breaking the main assignment process.
                try {
                    // Call the notification function for the 'assigned' stage
                    sendNotification($pdo, (int)$report_id, 'assigned');
                } catch (Exception $e) {
                    // Log the email error but don't stop the user flow
                    error_log("Email Notification Failed for assigned report #{$report_id}: " . $e->getMessage());
                    // Optionally, set a non-critical session message about the email failure
                    $_SESSION['email_error'] = "Assignment was successful, but the notification email to the assessor could not be sent.";
                }

            } else {
                $_SESSION['message'] = "Assessor successfully unassigned from Report #{$report_id}.";
            }
            $_SESSION['message_type'] = "success";
        } else {
            $_SESSION['message'] = "No changes were made. The report might already be in the desired state.";
            $_SESSION['message_type'] = "info";
        }
    } else {
        $_SESSION['message'] = "Database error during assignment update.";
        $_SESSION['message_type'] = "error";
    }

} catch (PDOException $e) {
    error_log("Assign Assessor - Update Error: " . $e->getMessage());
    $_SESSION['message'] = "A critical database error occurred. Please try again.";
    $_SESSION['message_type'] = "error";
}

// 11. Regenerate CSRF token & Redirect
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
header("Location: dashboard.php");
exit();