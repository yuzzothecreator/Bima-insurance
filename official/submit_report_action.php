<?php
// official/submit_report_action.php - Processes report submissions from official entities

// Start session
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Clear old error messages to ensure only current ones are shown
unset($_SESSION['error_message']);

// --- Database & Notification Helpers ---
require_once '../includes/db.php';
require_once '../includes/notification_helper.php'; // Include the notification helper

// --- Authentication and Role Check ---
$allowed_roles = ['police', 'fire_brigade', 'local_gov', 'doctor'];
if (!isset($_SESSION['user']) || !in_array($_SESSION['user']['role'] ?? '', $allowed_roles)) {
    $_SESSION['login_error'] = "Access denied. Please log in with appropriate credentials.";
    header("Location: ../login.php?error=Unauthorized");
    exit();
}

$current_user = $_SESSION['user'];
$submitter_id = $current_user['id'];
$submitter_role = $current_user['role'];

// --- Configuration for File Uploads ---
define('UPLOAD_DIR_PHYSICAL', __DIR__ . '/../uploads/documents/');
define('MAX_FILE_SIZE', 5 * 1024 * 1024); // 5 MB
$allowed_mime_types = [
    'image/jpeg', 'image/png', 'application/pdf',
    'application/msword', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
];

// Ensure upload directory exists
if (!is_dir(UPLOAD_DIR_PHYSICAL)) {
    mkdir(UPLOAD_DIR_PHYSICAL, 0755, true);
}

// --- Process Form Submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // --- CSRF Token Validation ---
    if (!isset($_POST['csrf_token']) || !hash_equals($_SESSION['csrf_token'] ?? '', $_POST['csrf_token'])) {
        $_SESSION['error_message'] = "Invalid security token. Please try again.";
        $_SESSION['form_data'] = $_POST;
        header("Location: submit_report.php");
        exit();
    }

    // --- Retrieve and Sanitize Data ---
    $customer_email = filter_input(INPUT_POST, 'customer_email', FILTER_VALIDATE_EMAIL);
    $insurance_company_id = filter_input(INPUT_POST, 'insurance_company_id', FILTER_VALIDATE_INT);
    // Sanitize other fields
    $customer_cover_note = filter_input(INPUT_POST, 'customer_cover_note', FILTER_SANITIZE_STRING);
    $incident_type = filter_input(INPUT_POST, 'incident_type', FILTER_SANITIZE_STRING);
    $location = filter_input(INPUT_POST, 'location', FILTER_SANITIZE_STRING);
    $description = null; $care_cost_type = null; $care_cost_explanation = null;

    if ($submitter_role !== 'doctor') {
        $description = filter_input(INPUT_POST, 'description', FILTER_SANITIZE_STRING);
    } else {
        $care_cost_type = filter_input(INPUT_POST, 'care_cost_type', FILTER_SANITIZE_STRING);
        $care_cost_explanation = filter_input(INPUT_POST, 'care_cost_explanation', FILTER_SANITIZE_STRING);
    }

    // --- Validation ---
    $errors = [];
    if (empty($customer_email)) {
        $errors['customer_email'] = "Customer Email is required.";
    }
    if (empty($insurance_company_id)) {
        $errors['insurance_company_id'] = "Insurance Company is required.";
    }
    // Add other role-specific validations as needed

    // --- Look Up Member ID ---
    $found_member_id = null;
    if (empty($errors)) {
        try {
            $stmt_find = $pdo->prepare("SELECT id FROM users WHERE email = :email AND role = 'member'");
            $stmt_find->execute([':email' => $customer_email]);
            $found_member_id = $stmt_find->fetchColumn();
            if (!$found_member_id) {
                $errors['member_lookup'] = "No registered member found with email: " . htmlspecialchars($customer_email);
            }
        } catch (PDOException $e) {
            $errors['database'] = "DB error looking up member.";
            error_log("Submit Report Member Lookup Error: " . $e->getMessage());
        }
    }
    
    // --- File Upload Validation ---
    // (Your existing file validation logic here)

    // --- Redirect on Error ---
    if (!empty($errors)) {
        $_SESSION['error_message'] = $errors;
        $_SESSION['form_data'] = $_POST;
        header("Location: submit_report.php");
        exit();
    }

    // --- Database Transaction ---
    $report_id_inserted = null;
    try {
        $pdo->beginTransaction();

        // 1. Insert into incident_reports
        $sql_report = "INSERT INTO incident_reports (member_id, submitted_by_user_id, insurance_company_id, customer_cover_note, customer_email, incident_type, location, description, care_cost_type, care_cost_explanation, status, submitted_at) VALUES (:member_id, :submitter, :company_id, :cover_note, :email, :incident, :location, :description, :cost_type, :cost_explanation, 'pending', NOW())";
        $stmt_report = $pdo->prepare($sql_report);
        $stmt_report->execute([
            ':member_id' => $found_member_id,
            ':submitter' => $submitter_id,
            ':company_id' => $insurance_company_id,
            ':cover_note' => $customer_cover_note,
            ':email' => $customer_email,
            ':incident' => $incident_type,
            ':location' => $location,
            ':description' => $description,
            ':cost_type' => $care_cost_type,
            ':cost_explanation' => $care_cost_explanation
        ]);
        $report_id_inserted = $pdo->lastInsertId();

        // 2. Process and save uploaded files
        // (Your existing file saving logic here)

        // 3. Commit Transaction
        $pdo->commit();

        // --- SEND NOTIFICATION TO COMPANY ADMIN (AFTER successful commit) ---
        try {
            // Correctly call the sendNotification function for the 'submitted' stage
            sendNotification($pdo, (int)$report_id_inserted, 'submitted');
        } catch (Exception $e) {
            // Log email errors but don't stop the success flow
            error_log("Email Notification Failed for new report #{$report_id_inserted}: " . $e->getMessage());
            $_SESSION['email_error'] = "Report submitted, but the notification to the company admin failed to send.";
        }

        // --- Success ---
        unset($_SESSION['form_data']);
        $_SESSION['success_message'] = "Report (ID: $report_id_inserted) submitted successfully.";
        $dashboard_path = "../" . htmlspecialchars($submitter_role) . "/dashboard.php";
        header("Location: " . $dashboard_path);
        exit();

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log("Report Submission DB Error: " . $e->getMessage());
        $_SESSION['error_message'] = "A database error occurred during submission. The operation was cancelled.";
        $_SESSION['form_data'] = $_POST;
        header("Location: submit_report.php");
        exit();
    }

} else {
    // Redirect if not a POST request
    header("Location: submit_report.php");
    exit();
}