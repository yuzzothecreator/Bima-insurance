<?php
// company_admin/approve_reject_action.php - Processes Approve/Reject decision from Company Admin

// 1. Start Session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. Database Connection and Notification Helper
require_once '../includes/db.php';
require_once '../includes/notification_helper.php'; // Included for use later

// 3. Authentication and Role Check
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'company_admin' || empty($_SESSION['user']['company_id'])) {
    $_SESSION['message'] = "Error: Unauthorized access.";
    $_SESSION['message_type'] = "error";
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// Get Company Admin Info
$current_user = $_SESSION['user'];
$company_admin_id = $current_user['id'];
$company_admin_company_id = $current_user['company_id'];

// 4. Verify Request Method
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $_SESSION['message'] = "Invalid request method.";
    $_SESSION['message_type'] = "error";
    header("Location: dashboard.php");
    exit();
}

// 5. CSRF Token Validation
if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
    $_SESSION['message'] = "Error: Invalid security token. Please try again.";
    $_SESSION['message_type'] = "error";
    header("Location: dashboard.php");
    exit();
}

// 6. Retrieve and Validate POST Data
$report_id = filter_input(INPUT_POST, 'report_id', FILTER_VALIDATE_INT);
$decision = filter_input(INPUT_POST, 'decision', FILTER_SANITIZE_STRING); // 'approved' or 'rejected'
$admin_remarks = trim(filter_input(INPUT_POST, 'admin_remarks', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES));

$errors = [];

if (!$report_id) {
    $errors[] = "Invalid Report ID.";
}
if (!in_array($decision, ['approved', 'rejected'])) {
    $errors[] = "Invalid decision provided.";
}
if ($decision === 'rejected' && empty($admin_remarks)) {
    $errors[] = "Remarks are mandatory when rejecting a claim.";
}

// 7. Authorization & Workflow Validation
if (empty($errors)) {
    try {
        // Check if the report exists, belongs to the company, and is in the correct state
        $stmt_check = $pdo->prepare(
            "SELECT status FROM incident_reports WHERE id = :report_id AND insurance_company_id = :company_id"
        );
        $stmt_check->execute([':report_id' => $report_id, ':company_id' => $company_admin_company_id]);
        $report_data = $stmt_check->fetch(PDO::FETCH_ASSOC);

        if (!$report_data) {
            $errors[] = "Report #{$report_id} not found or not part of your company.";
        } elseif ($report_data['status'] !== 'assessed') {
            $errors[] = "This action cannot be performed. The report's current status is '{$report_data['status']}', but it must be 'assessed'.";
        }

    } catch (PDOException $e) {
        $errors[] = "Database error during validation.";
        error_log("Approve/Reject - Validation Error: " . $e->getMessage());
    }
}

// 8. Handle Validation Errors
if (!empty($errors)) {
    $_SESSION['message'] = "Action failed: " . implode(" ", $errors);
    $_SESSION['message_type'] = "error";
    header("Location: view_report_details.php?id=" . $report_id);
    exit();
}

// 9. Perform Database Operations within a Transaction
try {
    $pdo->beginTransaction();

    // 1. Insert the decision record into claim_approvals
    $sql_approval = "INSERT INTO claim_approvals (report_id, approved_by, decision, remarks, decision_at)
                     VALUES (:report_id, :approved_by, :decision, :remarks, NOW())";
    $stmt_approval = $pdo->prepare($sql_approval);
    $stmt_approval->execute([
        ':report_id' => $report_id,
        ':approved_by' => $company_admin_id,
        ':decision' => $decision,
        ':remarks' => $admin_remarks
    ]);

    // 2. Update the main incident report's status
    $sql_update_report = "UPDATE incident_reports SET status = :new_status, updated_at = NOW()
                          WHERE id = :report_id AND insurance_company_id = :company_id AND status = 'assessed'";
    $stmt_update_report = $pdo->prepare($sql_update_report);
    $stmt_update_report->execute([
        ':new_status' => $decision, // The new status is the decision itself
        ':report_id' => $report_id,
        ':company_id' => $company_admin_company_id
    ]);

    // Check if the update was successful
    if ($stmt_update_report->rowCount() === 0) {
        throw new Exception("Report status was not updated. It may have been changed by another user.");
    }

    // 3. Commit the transaction
    $pdo->commit();

    // --- Success ---
    $_SESSION['message'] = "Report #{$report_id} has been successfully {$decision}.";
    $_SESSION['message_type'] = "success";

    // --- SEND NOTIFICATION TO MEMBER (AFTER successful commit) ---
    try {
        // Correctly call the universal sendNotification function.
        // The $decision variable will be either 'approved' or 'rejected'.
        sendNotification($pdo, (int)$report_id, $decision);
    } catch (Exception $e) {
        // Log the email error, but don't fail the entire operation
        error_log("Email Notification Failed for decision on report #{$report_id}: " . $e->getMessage());
        // Optionally set a non-critical error message for the user
        $_SESSION['email_error'] = "The decision was recorded, but the notification email to the member failed to send.";
    }

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Approve/Reject Action DB Error (Report #$report_id): " . $e->getMessage());
    $_SESSION['message'] = "A critical error occurred while processing the decision for Report #{$report_id}. The action was reversed.";
    $_SESSION['message_type'] = "error";
    // Redirect back to details page to show the error
    header("Location: view_report_details.php?id=" . $report_id);
    exit();
}

// 10. Regenerate CSRF token and Redirect on Success
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
header("Location: dashboard.php");
exit();