<?php
// assessor/assess_report.php - Processes and displays assessment details with full internal styling.

// Start session if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'assessor') {
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

// --- Database & Notification Helpers ---
require_once '../includes/db.php';
require_once '../includes/notification_helper.php';

// --- Get Current User Info ---
$current_user = $_SESSION['user'];
$assessor_id = $current_user['id'];
$full_name = $current_user['full_name'] ?? 'Assessor';
$avatar = $current_user['avatar'] ?? '../assets/images/avatars/default.png';

// --- Get Report ID from URL ---
$report_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (!$report_id) {
    $_SESSION['message'] = "Invalid Report ID specified.";
    $_SESSION['message_type'] = "error";
    header("Location: dashboard.php");
    exit();
}

// --- Initialize Variables ---
$report = null; $documents = []; $existing_assessment = null; $fetch_error = ''; $errors = [];
$message = $_SESSION['message'] ?? null; $message_type = $_SESSION['message_type'] ?? 'info';
unset($_SESSION['message'], $_SESSION['message_type']);
$input_notes = ''; $input_cost = '';

// --- CSRF Token Handling ---
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrf_token = $_SESSION['csrf_token'];

// =========================================================================
// --- HANDLE POST REQUEST (Submit Assessment) ---
// =========================================================================
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    if (isset($_POST['submit_assessment']) && hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        // Validation
        $input_notes = trim(filter_input(INPUT_POST, 'assessment_notes', FILTER_SANITIZE_STRING));
        $input_cost_raw = filter_input(INPUT_POST, 'estimated_cost', FILTER_SANITIZE_STRING);

        if (empty($input_notes)) { $errors['notes'] = "Assessment notes are required."; }
        if ($input_cost_raw === '' || !is_numeric($input_cost_raw) || $input_cost_raw < 0) {
            $errors['cost'] = "A valid, non-negative estimated cost is required.";
        } else {
            $input_cost = filter_var($input_cost_raw, FILTER_VALIDATE_FLOAT);
        }

        // --- Process if no validation errors ---
        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                $stmt_check = $pdo->prepare("SELECT id FROM damage_assessments WHERE report_id = :report_id");
                $stmt_check->execute([':report_id' => $report_id]);
                $existing_assessment_id = $stmt_check->fetchColumn();

                if ($existing_assessment_id) {
                    $sql_assess = "UPDATE damage_assessments SET assessor_id = :assessor_id, assessment_notes = :notes, estimated_cost = :cost, assessed_at = NOW() WHERE id = :assessment_id";
                    $stmt_assess = $pdo->prepare($sql_assess);
                    $stmt_assess->bindParam(':assessment_id', $existing_assessment_id, PDO::PARAM_INT);
                } else {
                    $sql_assess = "INSERT INTO damage_assessments (report_id, assessor_id, assessment_notes, estimated_cost, assessed_at) VALUES (:report_id, :assessor_id, :notes, :cost, NOW())";
                    $stmt_assess = $pdo->prepare($sql_assess);
                    $stmt_assess->bindParam(':report_id', $report_id, PDO::PARAM_INT);
                }
                $stmt_assess->bindParam(':assessor_id', $assessor_id, PDO::PARAM_INT);
                $stmt_assess->bindParam(':notes', $input_notes, PDO::PARAM_STR);
                $stmt_assess->bindParam(':cost', $input_cost);
                $stmt_assess->execute();

                $stmt_update_report = $pdo->prepare("UPDATE incident_reports SET status = 'assessed', updated_at = NOW() WHERE id = :report_id AND assigned_assessor_id = :assessor_id");
                $stmt_update_report->execute([':report_id' => $report_id, ':assessor_id' => $assessor_id]);

                $pdo->commit();

                $_SESSION['message'] = "Assessment for Report #{$report_id} submitted successfully.";
                $_SESSION['message_type'] = "success";
                
                sendNotification($pdo, (int)$report_id, 'assessed');

                header("Location: dashboard.php");
                exit();

            } catch (Exception $e) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $errors['database'] = "Database error: " . $e->getMessage();
            }
        }
    } else {
        $errors['csrf'] = "Invalid form submission. Please try again.";
    }
}

// =========================================================================
// --- FETCH DATA FOR DISPLAY (GET Request or after POST errors) ---
// =========================================================================
try {
    $sql_report = "SELECT ir.*, u_member.full_name AS member_full_name, ic.name AS insurance_company_name
                   FROM incident_reports ir
                   JOIN users u_member ON ir.member_id = u_member.id
                   LEFT JOIN insurance_companies ic ON ir.insurance_company_id = ic.id
                   WHERE ir.id = :report_id AND ir.assigned_assessor_id = :assessor_id LIMIT 1";
    $stmt_report = $pdo->prepare($sql_report);
    $stmt_report->execute([':report_id' => $report_id, ':assessor_id' => $assessor_id]);
    $report = $stmt_report->fetch(PDO::FETCH_ASSOC);

    if (!$report) {
        $fetch_error = "Report #{$report_id} not found or is not assigned to you.";
    } else {
        $sql_docs = "SELECT * FROM supporting_documents WHERE report_id = :report_id ORDER BY uploaded_at DESC";
        $stmt_docs = $pdo->prepare($sql_docs);
        $stmt_docs->execute([':report_id' => $report_id]);
        $documents = $stmt_docs->fetchAll(PDO::FETCH_ASSOC);

        if (empty($errors)) {
            $sql_assessment = "SELECT assessment_notes, estimated_cost FROM damage_assessments WHERE report_id = :report_id LIMIT 1";
            $stmt_assessment = $pdo->prepare($sql_assessment);
            $stmt_assessment->execute([':report_id' => $report_id]);
            $existing_assessment = $stmt_assessment->fetch(PDO::FETCH_ASSOC);
            if ($existing_assessment) {
                $input_notes = $existing_assessment['assessment_notes'];
                $input_cost = $existing_assessment['estimated_cost'];
            }
        }
    }
} catch (PDOException $e) {
    $fetch_error = "Database error retrieving report details.";
    error_log("Assessor Fetch Report Error: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Assess Report #<?= htmlspecialchars($report_id) ?> | ClaimsPro</title>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
    <style>
        :root {
            --primary-color: #0d47a1; /* Deep Blue */
            --secondary-color: #1565c0; /* Lighter Blue */
            --accent-color: #ffc107; /* Amber/Gold */
            --background-color: #f4f7f9; /* Light Gray */
            --text-color: #333;
            --heading-color: #1a237e; /* Indigo */
            --white-color: #fff;
            --border-color: #e0e0e0;
            --success-color: #4CAF50;
            --error-color: #f44336;
            --font-family: 'Roboto', 'Segoe UI', Arial, sans-serif;
            --box-shadow: 0 4px 20px rgba(0, 0, 0, 0.08);
            --border-radius: 8px;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: var(--font-family);
            background-color: var(--background-color);
            color: var(--text-color);
            display: flex;
            line-height: 1.6;
        }
        .main-content {
            width: 100%;
            padding: 2rem;
            margin: 0 auto;
            max-width: 1200px;
        }
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }
        .page-header h1 {
            color: var(--heading-color);
            font-size: 2.5rem;
            font-weight: 700;
        }
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: var(--secondary-color);
            text-decoration: none;
            font-weight: 500;
            transition: color 0.3s;
        }
        .back-link:hover { color: var(--primary-color); }

        .report-layout {
            display: grid;
            grid-template-columns: 1fr;
            gap: 2rem;
        }
        @media (min-width: 992px) {
            .report-layout { grid-template-columns: 1fr 450px; }
        }

        .card {
            background-color: var(--white-color);
            border-radius: var(--border-radius);
            box-shadow: var(--box-shadow);
            padding: 2rem;
            border-top: 4px solid var(--primary-color);
        }
        .card-header {
            display: flex;
            align-items: center;
            gap: 1rem;
            color: var(--heading-color);
            border-bottom: 1px solid var(--border-color);
            padding-bottom: 1rem;
            margin-bottom: 1.5rem;
        }
        .card-header i { font-size: 1.5rem; color: var(--secondary-color); }
        .card-header h2 { font-size: 1.5rem; margin: 0; }

        .details-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1.5rem;
        }
        .detail-item { font-size: 1rem; }
        .detail-item dt {
            font-weight: 700;
            color: #555;
            margin-bottom: 0.25rem;
            font-size: 0.85rem;
            text-transform: uppercase;
        }
        .detail-item dd { margin-left: 0; word-wrap: break-word; }

        .status-badge {
            padding: 0.3em 0.8em;
            border-radius: 20px;
            font-weight: 700;
            font-size: 0.8rem;
            text-transform: uppercase;
        }
        .status-under_review { background-color: #e3f2fd; color: #0d47a1; }
        .status-assessed { background-color: #e8f5e9; color: #1b5e20; }
        
        .document-list { list-style: none; }
        .document-list li {
            display: flex;
            align-items: center;
            padding: 1rem;
            border: 1px solid var(--border-color);
            border-radius: var(--border-radius);
            transition: background-color 0.3s;
        }
        .document-list li:not(:last-child) { margin-bottom: 1rem; }
        .document-list li:hover { background-color: #f9f9f9; }
        .document-list .file-icon { font-size: 2rem; color: var(--secondary-color); margin-right: 1rem; }
        .file-info { flex-grow: 1; }
        .file-info a { color: var(--primary-color); font-weight: 500; text-decoration: none; }
        .file-info .file-meta { font-size: 0.85rem; color: #777; }
        .download-btn { padding: 0.5rem 1rem; background-color: var(--secondary-color); color: var(--white-color); text-decoration: none; border-radius: 5px; transition: background-color 0.3s; }
        .download-btn:hover { background-color: var(--primary-color); }

        .assessment-form-container {
            position: sticky;
            top: 2rem;
            border-top-color: var(--accent-color);
        }
        .form-group { margin-bottom: 1.5rem; }
        .form-group label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 700;
            color: var(--heading-color);
        }
        .form-group textarea, .form-group input {
            width: 100%;
            padding: 0.8rem 1rem;
            border-radius: var(--border-radius);
            border: 1px solid var(--border-color);
            font-family: var(--font-family);
            font-size: 1rem;
            transition: border-color 0.3s, box-shadow 0.3s;
        }
        .form-group textarea:focus, .form-group input:focus {
            outline: none;
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 3px rgba(21, 101, 192, 0.2);
        }
        .form-group textarea {
            min-height: 150px;
            resize: vertical;
        }
        
        .submit-btn {
            width: 100%;
            padding: 1rem;
            background-color: var(--accent-color);
            color: #111;
            border: none;
            border-radius: var(--border-radius);
            font-size: 1.1rem;
            font-weight: 700;
            cursor: pointer;
            transition: background-color 0.3s, transform 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
        }
        .submit-btn:hover { background-color: #ffb300; transform: translateY(-2px); }

        .message { padding: 1rem; border-radius: var(--border-radius); margin-bottom: 1.5rem; }
        .message-error { background-color: #ffebee; color: var(--error-color); border: 1px solid var(--error-color); }
        .field-error { color: var(--error-color); font-size: 0.9rem; margin-top: 0.25rem; }
    </style>
</head>
<body>
    <div class="main-content">
        <?php if ($fetch_error): ?>
            <div class="message message-error"><?= htmlspecialchars($fetch_error) ?></div>
        <?php elseif (!$report): ?>
             <div class="message message-error">Report details could not be loaded. <a href="dashboard.php">Go Back</a></div>
        <?php else: ?>
            <div class="page-header">
                <h1>Assess Report #<?= htmlspecialchars($report['id']) ?></h1>
                <a href="dashboard.php" class="back-link"><i class="fas fa-chevron-left"></i> Back to Dashboard</a>
            </div>

            <div class="report-layout">
                <div class="report-details-main">
                    <div class="card">
                        <div class="card-header">
                            <i class="fas fa-file-invoice"></i>
                            <h2>Claim Details</h2>
                        </div>
                        <dl class="details-grid">
                            <div class="detail-item">
                                <dt>Status</dt>
                                <dd><span class="status-badge status-<?= str_replace(' ', '_', strtolower($report['status'])) ?>"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $report['status']))) ?></span></dd>
                            </div>
                            <div class="detail-item">
                                <dt>Incident Type</dt>
                                <dd><?= htmlspecialchars($report['incident_type']) ?></dd>
                            </div>
                            <div class="detail-item">
                                <dt>Member Name</dt>
                                <dd><?= htmlspecialchars($report['member_full_name']) ?></dd>
                            </div>
                             <div class="detail-item">
                                <dt>Insurance Co.</dt>
                                <dd><?= htmlspecialchars($report['insurance_company_name']) ?></dd>
                            </div>
                            <div class="detail-item" style="grid-column: 1 / -1;">
                                <dt>Description</dt>
                                <dd><?= nl2br(htmlspecialchars($report['description'])) ?></dd>
                            </div>
                        </dl>
                    </div>

                    <div class="card" style="margin-top: 2rem;">
                        <div class="card-header">
                            <i class="fas fa-folder-open"></i>
                            <h2>Supporting Documents</h2>
                        </div>
                        <?php if (!empty($documents)): ?>
                            <ul class="document-list">
                                <?php foreach ($documents as $doc): ?>
                                <li>
                                    <i class="fas fa-file-alt file-icon"></i>
                                    <div class="file-info">
                                        <a href="../uploads/<?= htmlspecialchars($doc['file_path']) ?>" target="_blank"><?= htmlspecialchars(basename($doc['file_path'])) ?></a>
                                        <div class="file-meta">Uploaded on <?= date('F j, Y', strtotime($doc['uploaded_at'])) ?></div>
                                    </div>
                                    <a href="../uploads/<?= htmlspecialchars($doc['file_path']) ?>" class="download-btn" download><i class="fas fa-download"></i></a>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p>No documents were uploaded for this report.</p>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="assessment-form-sidebar">
                    <div class="card assessment-form-container">
                        <div class="card-header">
                            <i class="fas fa-edit"></i>
                            <h2>Your Assessment</h2>
                        </div>
                        <form action="assess_report.php?id=<?= htmlspecialchars($report_id) ?>" method="POST" novalidate>
                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf_token); ?>">
                            
                            <?php if (!empty($errors)): ?>
                                <div class="message message-error">
                                    <?php foreach ($errors as $error): ?>
                                        <p><?= htmlspecialchars($error) ?></p>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>

                            <div class="form-group">
                                <label for="assessment_notes">Assessment Notes & Justification <span style="color:red;">*</span></label>
                                <textarea id="assessment_notes" name="assessment_notes" required placeholder="Provide a detailed analysis of the incident, justification for costs, and professional observations..."><?= htmlspecialchars($input_notes) ?></textarea>
                            </div>
                            <div class="form-group">
                                <label for="estimated_cost">Estimated Damage Cost ($) <span style="color:red;">*</span></label>
                                <input type="number" id="estimated_cost" name="estimated_cost" required step="0.01" min="0" value="<?= htmlspecialchars($input_cost) ?>" placeholder="e.g., 2500.00">
                            </div>
                            <button type="submit" name="submit_assessment" class="submit-btn">
                                <i class="fas fa-paper-plane"></i>
                                <?= !empty($existing_assessment) ? 'Update Assessment' : 'Submit Assessment' ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>