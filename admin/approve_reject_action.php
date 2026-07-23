<?php
// company_admin/approve_reject_action.php - Processes Approve/Reject decision from Company Admin

// 1. Start Session FIRST
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 2. Database Connection
require_once '../includes/db.php'; // Adjust path as needed

// 3. Authentication and Role Check (Must be Company Admin with a Company ID)
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id']) || $_SESSION['user']['role'] !== 'company_admin' || empty($_SESSION['user']['company_id'])) {
    $_SESSION['message'] = "Error: Unauthorized access.";
    $_SESSION['message_type'] = "error";
    // Unset potentially incomplete user session data if role is wrong but user exists
    if (isset($_SESSION['user']) && $_SESSION['user']['role'] !== 'company_admin'){ unset($_SESSION['user']); }
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// Get Company Admin Info
$current_user = $_SESSION['user'];
$company_admin_id = $current_user['id']; // ID of the company admin making the decision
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
     $_SESSION['message'] = "Error: Invalid security token. Please try submitting the form again.";
     $_SESSION['message_type'] = "error";
     $redirect_page = isset($_SERVER['HTTP_REFERER']) ? $_SERVER['HTTP_REFERER'] : 'dashboard.php';
     header("Location: " . $redirect_page);
     exit();
}

// 6. Retrieve and Validate POST Data
$report_id = filter_input(INPUT_POST, 'report_id', FILTER_VALIDATE_INT);
$decision = filter_input(INPUT_POST, 'decision', FILTER_SANITIZE_STRING); // 'approved' or 'rejected'
$admin_remarks = filter_input(INPUT_POST, 'admin_remarks', FILTER_SANITIZE_STRING, FILTER_FLAG_NO_ENCODE_QUOTES);

$errors = [];

// Basic validation
if (!$report_id || $report_id <= 0) {
    $errors[] = "Invalid Report ID.";
}
if (empty($decision) || !in_array($decision, ['approved', 'rejected'])) {
     $errors[] = "Invalid decision value submitted.";
}
// Example: Make remarks mandatory for rejection
if ($decision === 'rejected' && empty($admin_remarks)) {
     $errors[] = "Remarks are required when rejecting a claim.";
}

// 7. Authorization & Workflow/State Validation
$current_status = null;
if (empty($errors)) {
    try {
        // Check if report exists, belongs to this company, AND is in 'assessed' state
        $stmt_check = $pdo->prepare("SELECT status FROM incident_reports WHERE id = :report_id AND insurance_company_id = :company_id");
        $stmt_check->execute([
            ':report_id' => $report_id,
            ':company_id' => $company_admin_company_id // Authorization check
            ]);
        $current_status = $stmt_check->fetchColumn();

        if (!$current_status) {
            $errors[] = "Report #{$report_id} not found or does not belong to your company.";
        } elseif ($current_status !== 'assessed') {
            $errors[] = "Report #{$report_id} cannot be processed. Current status is '{$current_status}', requires 'assessed'.";
        }

        // Check if a decision already exists (prevent duplicate processing)
        if (empty($errors)) {
            $stmt_check_approval = $pdo->prepare("SELECT id FROM claim_approvals WHERE report_id = :report_id");
            $stmt_check_approval->execute([':report_id' => $report_id]);
            if ($stmt_check_approval->fetchColumn()) {
                 $errors[] = "A final decision has already been recorded for Report #{$report_id}.";
            }
        }

    } catch (PDOException $e) {
        $errors[] = "Database error during validation checks.";
        error_log("Company Admin Approve/Reject Action - Validation Check Error: " . $e->getMessage());
    }
}


// 8. Handle Validation/Authorization Errors
if (!empty($errors)) {
    $_SESSION['message'] = "Action failed: " . implode(" ", $errors);
    $_SESSION['message_type'] = "error";
    // Redirect back to the specific report details page
    header("Location: view_report_details.php?id=" . $report_id);
    exit();
}

// 9. Validation & Authorization Passed - Perform Database Operations
try {
    $pdo->beginTransaction();

    // 1. Insert into claim_approvals table
    $sql_approval = "INSERT INTO claim_approvals
                        (report_id, approved_by, decision, remarks, decision_at)
                     VALUES
                        (:report_id, :approved_by, :decision, :remarks, NOW())";
    $stmt_approval = $pdo->prepare($sql_approval);
    $stmt_approval->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_approval->bindParam(':approved_by', $company_admin_id, PDO::PARAM_INT); // Use Company Admin's ID
    $stmt_approval->bindParam(':decision', $decision, PDO::PARAM_STR);
    $stmt_approval->bindParam(':remarks', $admin_remarks, empty($admin_remarks) ? PDO::PARAM_NULL : PDO::PARAM_STR);

    if (!$stmt_approval->execute()) {
         throw new Exception("Failed to record approval decision.");
    }

    // 2. Update incident_reports status
    $sql_update_report = "UPDATE incident_reports
                          SET status = :new_status, updated_at = NOW()
                          WHERE id = :report_id
                            AND insurance_company_id = :company_id -- Safety Check
                            AND status = 'assessed'"; // Only update if still assessed
    $stmt_update_report = $pdo->prepare($sql_update_report);
    $stmt_update_report->bindParam(':new_status', $decision, PDO::PARAM_STR);
    $stmt_update_report->bindParam(':report_id', $report_id, PDO::PARAM_INT);
    $stmt_update_report->bindParam(':company_id', $company_admin_company_id, PDO::PARAM_INT);

    if (!$stmt_update_report->execute()) {
        throw new Exception("Failed to update report status.");
    }
    // Check if the update actually affected a row
    if ($stmt_update_report->rowCount() === 0) {
         throw new Exception("Report status could not be updated (already processed or company mismatch?).");
    }

    // 3. Commit Transaction
    $pdo->commit();

    // --- Success ---
    $_SESSION['message'] = "Report #{$report_id} decision ('{$decision}') recorded successfully.";
    $_SESSION['message_type'] = "success";

    // **** TODO: Add Email Notification Logic Here ****
    // Fetch member details (email) based on $report_id
    // Send email to member notifying them of the decision ($decision)

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Company Admin Approve/Reject Action DB Error (Report ID: $report_id): " . $e->getMessage());
    $_SESSION['message'] = "Database error processing decision for Report #{$report_id}.";
    $_SESSION['message_type'] = "error";
    // Redirect back to details page on DB error to show context
    header("Location: view_report_details.php?id=" . $report_id);
    exit();
}

// 10. Regenerate CSRF token & Redirect on Success
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
header("Location: dashboard.php"); // Redirect back to company admin dashboard
exit();

?>