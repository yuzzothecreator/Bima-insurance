<?php
// member/submit_claim.php
// Lets a logged-in member submit their own claim directly.
// Place this file in: Bima/Bima/member/submit_claim.php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// --- Authentication and Role Check ---
if (!isset($_SESSION['user']) || !is_array($_SESSION['user']) || !isset($_SESSION['user']['id'])) {
    header("Location: ../login.php?error=AccessDenied");
    exit();
}

require_once '../includes/db.php'; // Adjust path as needed

$current_user = $_SESSION['user'];
$member_id    = $current_user['id'];
$user_role    = $current_user['role'] ?? 'member';
$full_name    = $current_user['full_name'] ?? $current_user['username'] ?? 'Member';
$avatar       = $current_user['avatar'] ?? '../assets/images/avatars/default.png';

$errors = [];
$success = false;

// --- Fetch insurance companies for dropdown ---
$companies = [];
try {
    $stmt = $pdo->query("SELECT id, name FROM insurance_companies ORDER BY name ASC");
    $companies = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    error_log("Failed to fetch companies: " . $e->getMessage());
}

// --- Handle form submission ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // CSRF check
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== ($_SESSION['csrf_token'] ?? '')) {
        $errors[] = "Invalid form submission. Please refresh and try again.";
    }

    $incident_type = trim($_POST['incident_type'] ?? '');
    $company_id    = trim($_POST['company_id'] ?? '');
    $location      = trim($_POST['location'] ?? '');
    $description   = trim($_POST['description'] ?? '');

    if ($incident_type === '') $errors[] = "Please select an incident type.";
    if ($company_id === '')    $errors[] = "Please select your insurance company.";
    if ($description === '')   $errors[] = "Please describe what happened.";

    // --- Handle optional file upload ---
    $uploaded_path = null;
    if (!empty($_FILES['supporting_document']['name'])) {
        $allowed_ext = ['pdf', 'jpg', 'jpeg', 'png', 'docx'];
        $max_size    = 5 * 1024 * 1024; // 5MB
        $file        = $_FILES['supporting_document'];
        $ext         = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

        if ($file['size'] > $max_size) {
            $errors[] = "File is too large (max 5MB).";
        } elseif (!in_array($ext, $allowed_ext)) {
            $errors[] = "Unsupported file type.";
        } else {
            $upload_dir = 'uploads/documents/';
            if (!is_dir($upload_dir)) {
                mkdir($upload_dir, 0755, true);
            }
            $safe_name = uniqid('claim_') . '.' . $ext;
            $target    = $upload_dir . $safe_name;
            if (move_uploaded_file($file['tmp_name'], $target)) {
                $uploaded_path = $target;
            } else {
                $errors[] = "Failed to upload document.";
            }
        }
    }

    // --- Insert claim if no errors ---
    if (empty($errors)) {
        try {
            $sql = "INSERT INTO incident_reports
                        (member_id, submitted_by_user_id, source_role, incident_type, insurance_company_id, location, description, status, submitted_at)
                    VALUES
                        (:member_id, :member_id2, 'member', :incident_type, :company_id, :location, :description, 'pending', NOW())";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                ':member_id'     => $member_id,
                ':member_id2'    => $member_id,
                ':incident_type' => $incident_type,
                ':company_id'    => $company_id,
                ':location'      => $location,
                ':description'   => $description,
            ]);

            $claim_id = $pdo->lastInsertId();

            // Save supporting document reference, if uploaded
            if ($uploaded_path) {
                $docStmt = $pdo->prepare(
                    "INSERT INTO supporting_documents (claim_id, uploaded_by, file_path, uploaded_at)
                     VALUES (:claim_id, :uploaded_by, :file_path, NOW())"
                );
                $docStmt->execute([
                    ':claim_id'    => $claim_id,
                    ':uploaded_by' => $member_id,
                    ':file_path'   => $uploaded_path,
                ]);
            }

            $success = true;
        } catch (PDOException $e) {
            error_log("Claim submission failed: " . $e->getMessage());
            $errors[] = "Something went wrong while submitting your claim. Please try again.";
        }
    }
}

// Generate CSRF token for the form
if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Submit a Claim - <?= htmlspecialchars($full_name) ?> | ClaimsPro</title>
    <style>
        /* === Internal CSS - Oxford Interface Theme - Organized & Complete === */
        /* Copied directly from member/dashboard.php so both pages match */

        /* 1. Variables & Base Reset */
        :root {
             --oxford-blue: #002147; --oxford-light-blue: #6fa8dc; --oxford-gold: #ffd700;
             --oxford-white: #f8f8f8; --oxford-gray: #e6e6e6; --success-green: #4CAF50;
             --warning-orange: #FF9800; --error-red: #dc3545; --info-blue: #17a2b8;
             --text-color: #343a40; --border-color: #ced4da; --input-bg: #fff;
             --light-gray: #f8f9fa; --medium-gray: #dee2e6; --dark-gray: #6c757d;
             --success-bg: #d4edda; --success-border: #c3e6cb; --success-text: #155724;
             --error-bg: #f8d7da; --error-border: #f5c6cb; --error-text: #721c24;
             --warning-bg: #fff3cd; --warning-border: #ffeeba; --warning-text: #856404;
             --info-bg: #d1ecf1; --info-border: #bee5eb; --info-text: #0c5460;
             --pending-bg: #fff3cd; --pending-text: #856404; --review-bg: #cfe2ff;
             --review-text: #0a58ca; --approved-bg: #d1e7dd; --approved-text: #0f5132;
             --rejected-bg: #f8d7da; --rejected-text: #842029; --assessed-bg: #e2e3e5;
             --assessed-text: #41464b;
             --button-text-color: #fff;
             --font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
             --focus-ring-color: rgba(111, 168, 220, 0.35);
             --form-container-bg: #fdfdff;
        }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { font-family: var(--font-family); display: flex; min-height: 100vh; background-color: var(--oxford-white); color: var(--text-color); line-height: 1.6; font-size: 16px; transition: margin-left 0.3s ease; }
        a { color: var(--oxford-blue); text-decoration: none; }
        a:hover { text-decoration: underline; color: var(--oxford-light-blue); }
        h1, h2, h3 { color: var(--oxford-blue); margin-bottom: 0.75em; font-weight: 600; }

        /* 2. Layout Structure */
        .sidebar { width: 280px; background-color: var(--oxford-blue); color: var(--oxford-white); padding: 0; height: 100vh; position: fixed; top: 0; left: 0; transition: width 0.3s ease-in-out; box-shadow: 2px 0 10px rgba(0, 0, 0, 0.1); z-index: 1000; display: flex; flex-direction: column; }
        .main-content { margin-left: 280px; width: calc(100% - 280px); padding: 30px; transition: margin-left 0.3s ease-in-out, width 0.3s ease-in-out; flex-grow: 1; }
        .header { display: flex; align-items: center; padding: 15px 25px; background-color: var(--white-color); box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05); margin-bottom: 30px; border-radius: 8px; flex-wrap: wrap; }
        .content-wrapper { background-color: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0, 0, 0, 0.08); }

        /* 3. Sidebar Components */
        .sidebar-header { padding: 20px 25px; display: flex; align-items: center; gap: 12px; border-bottom: 1px solid rgba(255, 255, 255, 0.1); flex-shrink: 0; background-color: rgba(0, 0, 0, 0.1); }
        .sidebar-header img { width: 38px; height: 38px; object-fit: contain; border-radius: 4px; }
        .sidebar-header h2 { color: var(--oxford-gold); font-size: 1.4rem; margin: 0; white-space: nowrap; overflow: hidden; transition: opacity 0.2s ease-in-out; }
        .sidebar-menu { list-style: none; flex-grow: 1; overflow-y: auto; padding: 15px 0; margin: 0;}
        .sidebar-menu::-webkit-scrollbar { width: 6px; } .sidebar-menu::-webkit-scrollbar-track { background: rgba(0,0,0,0.1); } .sidebar-menu::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.2); border-radius: 3px;} .sidebar-menu::-webkit-scrollbar-thumb:hover { background: rgba(255,255,255,0.3); }
        .sidebar-menu li { list-style: none; margin: 3px 0; }
        .sidebar-menu a { display: flex; align-items: center; padding: 12px 25px; color: rgba(255, 255, 255, 0.85); text-decoration: none; border-left: 5px solid transparent; transition: all 0.25s ease-in-out; white-space: nowrap; overflow: hidden; gap: 15px; font-size: 0.95rem; }
        .sidebar-menu a i { width: 22px; min-width: 22px; text-align: center; font-size: 1.05rem; transition: margin 0.3s ease-in-out; color: var(--oxford-light-blue); flex-shrink: 0; }
        .sidebar-menu a span { flex-grow: 1; transition: opacity 0.2s ease-in-out; }
        .sidebar-menu a:hover { background-color: rgba(255, 255, 255, 0.1); color: #ffffff; border-left-color: var(--oxford-gold); padding-left: 30px; }
        .sidebar-menu a:hover i { color: var(--oxford-gold); }
        .sidebar-menu a.active { background-color: rgba(255, 255, 255, 0.15); color: #ffffff; border-left-color: var(--oxford-gold); font-weight: 600; box-shadow: inset 5px 0px 10px -5px rgba(0,0,0,0.2); }
        .sidebar-menu a.active i { color: var(--oxford-gold); }
        .menu-divider { height: 1px; background-color: rgba(255, 255, 255, 0.1); margin: 15px 25px; border: none; }
        .sidebar-footer { padding: 20px 15px; font-size: 0.8rem; color: rgba(255, 255, 255, 0.6); text-align: center; border-top: 1px solid rgba(255, 255, 255, 0.1); flex-shrink: 0; white-space: nowrap; overflow: hidden; transition: opacity 0.2s ease-in-out; }

        /* 4. Header Components */
        .sidebar-toggle-btn { background: none; border: none; color: var(--oxford-blue); font-size: 1.5rem; cursor: pointer; padding: 5px 10px; margin-right: 15px; line-height: 1; display: block; }
        .sidebar-toggle-btn:hover { color: var(--oxford-light-blue); }
        .header h1 { color: var(--oxford-blue); font-size: 1.8rem; flex-grow: 1; margin: 0 15px 0 0; }
        .user-info { display: flex; align-items: center; margin-left: auto; }
        .user-info img { width: 40px; height: 40px; border-radius: 50%; margin-right: 12px; border: 2px solid var(--oxford-light-blue); object-fit: cover; background-color: var(--oxford-gray); }
        .user-details { display: flex; flex-direction: column; text-align: right; }
        .user-name { font-weight: 600; color: var(--text-color); }
        .user-role { font-size: 0.8rem; color: var(--oxford-light-blue); margin-top: 2px; text-transform: capitalize; }

        /* 5. Page Header */
        .page-header { margin-bottom: 30px; border-bottom: 1px solid var(--medium-gray); padding-bottom: 15px; }
        .page-header h2 { margin: 0; font-size: 1.7rem; }
        .page-header p { color: var(--dark-gray); margin-top: 6px; }

        /* 6. Messages */
        .message { padding: 15px 20px; border-radius: 6px; margin-bottom: 25px; font-size: 0.95rem; border: 1px solid transparent; display: flex; align-items: flex-start; }
        .message i { margin-right: 10px; font-size: 1.2em; line-height: 1.4; flex-shrink: 0; }
        .message-error { color: var(--error-text); background-color: var(--error-bg); border-color: var(--error-border); }
        .message-success { color: var(--success-text); background-color: var(--success-bg); border-color: var(--success-border); }
        .message ul { margin-left: 20px; }

        /* 7. Claim Form Styling (matches theme) */
        .claim-form { max-width: 640px; background-color: var(--form-container-bg); padding: 25px; border-radius: 8px; border: 1px solid var(--medium-gray); }
        .claim-form label { display: block; margin-top: 18px; margin-bottom: 6px; font-weight: 600; color: var(--oxford-blue); font-size: 0.95rem; }
        .claim-form label:first-of-type { margin-top: 0; }
        .claim-form input[type="text"],
        .claim-form select,
        .claim-form textarea,
        .claim-form input[type="file"] {
            width: 100%; padding: 10px 12px; border: 1px solid var(--border-color);
            border-radius: 5px; background-color: var(--input-bg); font-family: var(--font-family);
            font-size: 0.95rem; color: var(--text-color); transition: border-color 0.2s, box-shadow 0.2s;
        }
        .claim-form input:focus, .claim-form select:focus, .claim-form textarea:focus {
            outline: none; border-color: var(--oxford-light-blue); box-shadow: 0 0 0 3px var(--focus-ring-color);
        }
        .claim-form textarea { resize: vertical; }
        .claim-form .action-btn.submit-btn {
            display: inline-flex; align-items: center; gap: 8px; margin-top: 24px; padding: 12px 24px;
            background-color: var(--oxford-blue); color: var(--button-text-color); border: none;
            border-radius: 5px; font-size: 1rem; font-weight: 600; cursor: pointer; transition: background-color 0.2s, transform 0.2s;
        }
        .claim-form .action-btn.submit-btn:hover { background-color: var(--oxford-light-blue); transform: translateY(-1px); }

        /* 8. Sidebar Collapsed State */
         body.sidebar-collapsed .sidebar { width: 80px; }
         body.sidebar-collapsed .sidebar .sidebar-header { padding: 20px 0; justify-content: center; }
         body.sidebar-collapsed .sidebar .sidebar-header img { margin-right: 0; }
         body.sidebar-collapsed .sidebar .sidebar-header h2 { opacity: 0; width: 0; }
         body.sidebar-collapsed .sidebar-menu { padding: 15px 0; }
         body.sidebar-collapsed .sidebar-menu a { justify-content: center; padding: 15px 0; }
         body.sidebar-collapsed .sidebar-menu a i { margin-right: 0; font-size: 1.2rem;}
         body.sidebar-collapsed .sidebar-menu a span { opacity: 0; width: 0; display: none; }
         body.sidebar-collapsed .menu-divider { margin: 15px 10px; }
         body.sidebar-collapsed .sidebar-footer { opacity: 0; padding: 0; height: 0; border: none;}
         body.sidebar-collapsed .main-content { margin-left: 80px; width: calc(100% - 80px); }

        /* 9. Responsive */
        @media (max-width: 992px) { .main-content { padding: 20px; } .header h1 { font-size: 1.6rem; } .sidebar-toggle-btn { display: block; } }
        @media (max-width: 768px) { .sidebar { transform: translateX(-100%); transition: transform 0.3s ease-in-out; width: 280px; } .sidebar.active { transform: translateX(0); } .main-content { margin-left: 0; width: 100%; } body.sidebar-collapsed .sidebar { width: 280px; transform: translateX(-100%); } body.sidebar-collapsed .main-content { margin-left: 0; width: 100%; } .header { padding: 10px 15px; } .user-info { margin-left: 0; margin-top: 10px; width: 100%; justify-content: flex-end; } }
        @media (max-width: 576px) { body { flex-direction: column; } .sidebar { width: 100%; height: auto; position: relative; flex-direction: row; align-items: center; padding: 5px 10px; transform: translateX(0); box-shadow: 0 2px 5px rgba(0,0,0,0.1);} .sidebar.active {transform: translateX(0);} .sidebar-header { display: none; } .sidebar-menu { display: flex; flex-direction: row; overflow-x: auto; flex-grow: 0; height: auto; max-height: none; border: none; padding-left: 0;} .sidebar-menu li { margin-bottom: 0; margin-right: 5px; } .sidebar-menu a { padding: 8px 12px; border-left: none; border-bottom: 3px solid transparent; white-space: nowrap; } .sidebar-menu a:hover, .sidebar-menu a.active { border-left: none; border-bottom-color: var(--oxford-gold); background: none; box-shadow: none; padding-left: 12px;} .sidebar-menu i { margin-right: 5px; font-size: 1rem; } .sidebar-menu span { opacity: 1; width: auto; display: inline; font-size: 0.9rem; } .sidebar-footer, .menu-divider { display: none; } .main-content { margin-left: 0; width: 100%; padding: 15px; } .header { flex-direction: column; align-items: flex-start; } .sidebar-toggle-btn { display: none; } .user-info { width: 100%; justify-content: flex-start; margin-top: 10px; } .content-wrapper { padding: 20px; } .claim-form { max-width: 100%; } }

    </style>
        <link rel="stylesheet" href="../assets/css/dashboard.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
</head>
<body class="">
    <div class="sidebar">
         <div class="sidebar-header">
             <img src="../assets/images/logo.png" alt="ClaimsPro Logo" onerror="this.style.display='none'; this.onerror=null;">
             <h2>ClaimsPro</h2>
         </div>
         <ul class="sidebar-menu">
             <?php $currentPage = basename($_SERVER['SCRIPT_NAME']); ?>
             <li><a href="dashboard.php" class="<?= ($currentPage == 'dashboard.php') ? 'active' : '' ?>" title="Dashboard"><i class="fas fa-tachometer-alt"></i> <span>Dashboard</span></a></li>
             <li><a href="submit_claim.php" class="active" title="Submit New Claim"><i class="fas fa-file-circle-plus"></i> <span>Submit New Claim</span></a></li>
             <li class="menu-divider"></li>
             <li><a href="../profile.php" class="<?= ($currentPage == 'profile.php') ? 'active' : '' ?>" title="My Profile"><i class="fas fa-user-edit"></i> <span>My Profile</span></a></li>
             <li><a href="../change_password.php" class="<?= ($currentPage == 'change_password.php') ? 'active' : '' ?>" title="Change Password"><i class="fas fa-key"></i> <span>Change Password</span></a></li>
             <li><a href="../help.php" class="<?= ($currentPage == 'help.php') ? 'active' : '' ?>" title="Help Center"><i class="fas fa-question-circle"></i> <span>Help Center</span></a></li>
             <li><a href="../logout.php" title="Logout"><i class="fas fa-sign-out-alt"></i> <span>Logout</span></a></li>
         </ul>
          <div class="sidebar-footer"> &copy; <?= date('Y') ?> ClaimsPro Inc. </div>
    </div>

    <div class="main-content">
        <div class="header">
             <button id="sidebarToggle" class="sidebar-toggle-btn" title="Toggle Sidebar"><i class="fas fa-bars"></i></button>
             <h1>Submit New Claim</h1>
             <div class="user-info">
                  <img src="<?= htmlspecialchars($avatar) ?>" alt="Member Avatar" onerror="this.src='../assets/images/avatars/default.png'; this.onerror=null;">
                 <div class="user-details">
                     <span class="user-name"><?php echo htmlspecialchars($full_name); ?></span>
                     <span class="user-role"><?php echo htmlspecialchars(ucfirst($user_role)); ?></span>
                 </div>
             </div>
         </div>

        <div class="content-wrapper">
             <div class="page-header">
                 <h2>Submit a New Claim</h2>
                 <p>Fill in the details below to submit your claim.</p>
             </div>

             <?php if ($success): ?>
                 <div class="message message-success">
                     <i class="fas fa-check-circle"></i>
                     Your claim has been submitted successfully and is now pending review.
                     &nbsp;<a href="dashboard.php">Return to dashboard</a>
                 </div>
             <?php else: ?>

                 <?php if (!empty($errors)): ?>
                     <div class="message message-error">
                         <i class="fas fa-exclamation-triangle"></i>
                         <ul>
                             <?php foreach ($errors as $err): ?>
                                 <li><?= htmlspecialchars($err) ?></li>
                             <?php endforeach; ?>
                         </ul>
                     </div>
                 <?php endif; ?>

                 <form class="claim-form" method="POST" enctype="multipart/form-data">
                     <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                     <label for="incident_type">Incident Type *</label>
                     <select name="incident_type" id="incident_type" required>
                         <option value="">-- Select Type --</option>
                         <option value="Medical Emergency">Medical Emergency</option>
                         <option value="Burglary/Theft">Burglary/Theft</option>
                         <option value="Fire">Fire</option>
                         <option value="Natural Disaster (Flood, Earthquake, Storm)">Natural Disaster</option>
                         <option value="Road Accident">Road Accident</option>
                         <option value="Other">Other</option>
                     </select>

                     <label for="company_id">Insurance Company *</label>
                     <select name="company_id" id="company_id" required>
                         <option value="">-- Select Company --</option>
                         <?php foreach ($companies as $company): ?>
                             <option value="<?= (int)$company['id'] ?>"><?= htmlspecialchars($company['name']) ?></option>
                         <?php endforeach; ?>
                     </select>

                     <label for="location">Location</label>
                     <input type="text" name="location" id="location" placeholder="Where did this happen?">

                     <label for="description">Description *</label>
                     <textarea name="description" id="description" rows="5" placeholder="Describe what happened" required></textarea>

                     <label for="supporting_document">Supporting Document (optional)</label>
                     <input type="file" name="supporting_document" id="supporting_document">

                     <button type="submit" class="action-btn submit-btn"><i class="fas fa-paper-plane"></i> Submit Claim</button>
                 </form>

             <?php endif; ?>

        </div>
    </div>

    <script>
        // Full sidebar toggle JavaScript (same as dashboard.php)
        document.addEventListener('DOMContentLoaded', function() {
            const sidebarToggle = document.getElementById('sidebarToggle');
            const body = document.body;

            const applySidebarState = (state) => {
                if (window.innerWidth > 992) {
                    if (state === 'collapsed') {
                        body.classList.add('sidebar-collapsed');
                    } else {
                        body.classList.remove('sidebar-collapsed');
                    }
                } else {
                    body.classList.remove('sidebar-collapsed');
                }
            };

            const toggleSidebar = () => {
                if (window.innerWidth > 992) {
                    body.classList.toggle('sidebar-collapsed');
                    localStorage.setItem('sidebarState', body.classList.contains('sidebar-collapsed') ? 'collapsed' : 'expanded');
                }
            };

            if (sidebarToggle) {
                sidebarToggle.addEventListener('click', toggleSidebar);
            }

            const savedState = localStorage.getItem('sidebarState');
            applySidebarState(savedState);

            const handleToggleButtonVisibility = () => {
                if (sidebarToggle) {
                    sidebarToggle.style.display = (window.innerWidth > 992) ? 'block' : 'none';
                }
            };

            window.addEventListener('resize', () => {
                applySidebarState(localStorage.getItem('sidebarState'));
                handleToggleButtonVisibility();
            });

            handleToggleButtonVisibility();
        });
    </script>
</body>
</html>