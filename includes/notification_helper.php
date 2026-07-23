<?php
// Bima/includes/notification_helper.php - REVISED Helper for sending notifications

require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

/**
 * Sends a context-aware email notification for a claim status change.
 *
 * @param PDO $pdo The PDO database connection object.
 * @param int $reportId The ID of the incident report.
 * @param string $stage The stage of the claim (e.g., 'submitted', 'assigned', 'assessed', 'approved', 'rejected').
 * @return bool True if the email was sent successfully, false otherwise.
 */
function sendNotification(PDO $pdo, int $reportId, string $stage): bool
{
    // --- SMTP Configuration ---
    $mail = new PHPMailer(true);
    try {
        //Server settings
        $mail->SMTPDebug = SMTP::DEBUG_OFF; // Production: DEBUG_OFF, Development: DEBUG_SERVER
        $mail->isSMTP();
        $mail->Host       = 'smtp.gmail.com';
        $mail->SMTPAuth   = true;
        $mail->Username   = 'musajihale@gmail.com';
        $mail->Password   = 'ftfp lyob jvbe tupv'; // Use App Password for Gmail
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Port       = 587;

        // Set a default "from" address
        $mail->setFrom('noreply@claimspro.com', 'ClaimsPro Notifications');

        // --- Fetch Base Report and Member Info ---
        $stmt_base = $pdo->prepare(
            "SELECT ir.id, ir.incident_type, ir.status, ir.insurance_company_id,
                    m.full_name AS member_name, m.email AS member_email,
                    a.id AS assessor_id, a.full_name AS assessor_name, a.email AS assessor_email,
                    ic.name AS company_name
             FROM incident_reports ir
             JOIN users m ON ir.member_id = m.id
             LEFT JOIN users a ON ir.assigned_assessor_id = a.id
             LEFT JOIN insurance_companies ic ON ir.insurance_company_id = ic.id
             WHERE ir.id = :report_id LIMIT 1"
        );
        $stmt_base->execute([':report_id' => $reportId]);
        $data = $stmt_base->fetch(PDO::FETCH_ASSOC);

        if (!$data) {
            error_log("Notification Error: Report #{$reportId} not found.");
            return false;
        }

        $report_link = "http://your-domain.com/login.php"; // Generic link
        $customer_name = htmlspecialchars($data['member_name'] ?? 'Customer');

        // --- Determine Recipient, Subject, and Body based on Stage ---
        switch ($stage) {
            case 'submitted': // Notify Company Admin
                $company_admins = getCompanyAdmins($pdo, $data['insurance_company_id']);
                if (empty($company_admins)) {
                    error_log("Notification Warning: No company admin found for company ID {$data['insurance_company_id']} for new claim #{$reportId}.");
                    return true; // No one to notify, but not a fatal error.
                }

                foreach ($company_admins as $admin) {
                    $mail->addAddress($admin['email'], htmlspecialchars($admin['full_name'] ?? 'Admin'));
                }

                $mail->Subject = "New Claim Submitted: Report #{$reportId}";
                $mail->Body = "
                    <html><body>
                    <p>Hello Company Admin,</p>
                    <p>A new claim report (#<strong>{$reportId}</strong> - {$data['incident_type']}) has been submitted for your company, '{$data['company_name']}'.</p>
                    <p>The claim was submitted for member: {$customer_name}.</p>
                    <p>Please log in to your dashboard to review and assign an assessor.</p>
                    <p><a href='{$report_link}'>Go to Dashboard</a></p>
                    <p>Thank you,<br>ClaimsPro System</p>
                    </body></html>";
                break;

            case 'assigned': // Notify Assessor
                if (empty($data['assessor_email'])) {
                    error_log("Notification Error: No assessor email for assigned claim #{$reportId}.");
                    return false;
                }
                $mail->addAddress($data['assessor_email'], htmlspecialchars($data['assessor_name'] ?? 'Assessor'));
                $mail->Subject = "New Assignment: Claim Report #{$reportId}";
                $mail->Body = "
                    <html><body>
                    <p>Hello ".htmlspecialchars($data['assessor_name'] ?? 'Assessor').",</p>
                    <p>You have been assigned to assess a new claim report: #<strong>{$reportId}</strong> ('{$data['incident_type']}').</p>
                    <p>The claim is for member {$customer_name} of insurance company '{$data['company_name']}'.</p>
                    <p>Please log in to your dashboard to view details and submit your assessment.</p>
                    <p><a href='{$report_link}'>Go to Your Dashboard</a></p>
                    <p>Thank you,<br>ClaimsPro System</p>
                    </body></html>";
                break;

            case 'assessed': // Notify Company Admin
                 $company_admins = getCompanyAdmins($pdo, $data['insurance_company_id']);
                 if (empty($company_admins)) {
                     error_log("Notification Warning: No company admin found for company ID {$data['insurance_company_id']} for assessed claim #{$reportId}.");
                     return true;
                 }
                foreach ($company_admins as $admin) {
                    $mail->addAddress($admin['email'], htmlspecialchars($admin['full_name'] ?? 'Admin'));
                }
                $mail->Subject = "Assessment Completed: Claim Report #{$reportId}";
                $mail->Body = "
                     <html><body>
                     <p>Hello Company Admin,</p>
                     <p>The assessment for claim report #<strong>{$reportId}</strong> ('{$data['incident_type']}') has been completed by the assessor.</p>
                     <p>The report is now ready for your final review and decision (Approve/Reject).</p>
                     <p><a href='{$report_link}'>Go to Dashboard to Review</a></p>
                     <p>Thank you,<br>ClaimsPro System</p>
                     </body></html>";
                break;

            case 'approved':
            case 'rejected': // Notify Member
                if (empty($data['member_email'])) {
                    error_log("Notification Error: No member email for claim #{$reportId}.");
                    return false;
                }
                $mail->addAddress($data['member_email'], $customer_name);
                $decision_upper = strtoupper($stage);
                $mail->Subject = "Claim Update: Your Claim #{$reportId} has been {$decision_upper}";
                $mail->Body = "
                    <html><body>
                    <p>Dear {$customer_name},</p>
                    <p>There is an update on your claim report #<strong>{$reportId}</strong> ('{$data['incident_type']}').</p>
                    <p>Your claim has been <strong>{$decision_upper}</strong>.</p>
                    <p>Please log in to your account to view the details and any remarks from the administrator.</p>
                     <p><a href='{$report_link}'>View Your Claim</a></p>
                    <p>Thank you,<br>ClaimsPro System</p>
                    </body></html>";
                break;

            default:
                error_log("Notification Error: Unknown stage '{$stage}' for report #{$reportId}.");
                return false;
        }

        $mail->isHTML(true);
        $mail->AltBody = strip_tags($mail->Body);
        $mail->send();
        error_log("Notification sent successfully for report #{$reportId}, stage '{$stage}'.");
        return true;

    } catch (Exception $e) {
        error_log("Notification FAILED for report #{$reportId}, stage '{$stage}'. Mailer Error: {$mail->ErrorInfo}");
        return false;
    }
}

/**
 * Fetches all company admins for a given company.
 *
 * @param PDO $pdo
 * @param int $companyId
 * @return array
 */
function getCompanyAdmins(PDO $pdo, int $companyId): array
{
    $stmt = $pdo->prepare("SELECT email, full_name FROM users WHERE role = 'company_admin' AND company_id = :company_id");
    $stmt->execute([':company_id' => $companyId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}