const fs = require("fs");
const path = "c:/xampp/htdocs/Bima/Bima/register.php";
const raw = fs.readFileSync(path, "utf8");
const idx = raw.indexOf("?>");
if (idx < 0) throw new Error("no php close");
// Find the HTML start after first closing of main PHP block (after registration logic)
// There may be only one ?> before DOCTYPE
const htmlStart = raw.indexOf("<!DOCTYPE html>");
if (htmlStart < 0) throw new Error("no doctype");
const logic = raw.slice(0, htmlStart).trimEnd();
const html = `<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - ClaimsPro</title>
    <link rel="stylesheet" href="assets/css/app.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>
<body class="auth-page">
    <div class="auth-card" style="max-width:460px;">
        <div class="brand-row">
            <span class="brand-mark">CP</span>
            <strong style="color:var(--navy);">ClaimsPro</strong>
        </div>
        <h1>Create account</h1>
        <p class="subtitle">Register as a member to submit and track claims.</p>

        <?php if (!empty($errors)): ?>
            <div class="message message-error">
                <i class="fas fa-triangle-exclamation"></i>
                <div>
                    <strong>Please fix the following:</strong>
                    <ul style="margin:0.4rem 0 0 1rem;padding:0;">
                        <?php foreach ($errors as $error): ?>
                            <li><?= htmlspecialchars($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        <?php endif; ?>

        <form action="register.php" method="POST" novalidate>
            <div class="form-group">
                <label for="username">Username *</label>
                <input type="text" id="username" name="username" required value="<?= htmlspecialchars($input_username) ?>" maxlength="100">
            </div>
            <div class="form-group">
                <label for="full_name">Full name</label>
                <input type="text" id="full_name" name="full_name" value="<?= htmlspecialchars($input_full_name) ?>" maxlength="100">
            </div>
            <div class="form-group">
                <label for="email">Email *</label>
                <input type="email" id="email" name="email" required value="<?= htmlspecialchars($input_email) ?>" maxlength="255">
            </div>
            <div class="form-group">
                <label for="company_id">Insurance company *</label>
                <select id="company_id" name="company_id" required>
                    <option value="">-- Select your company --</option>
                    <?php if (!empty($companies)): ?>
                        <?php foreach ($companies as $company): ?>
                            <option value="<?= htmlspecialchars($company['id']) ?>" <?= ($input_company_id == $company['id']) ? 'selected' : '' ?>>
                                <?= htmlspecialchars($company['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <option value="" disabled><?= htmlspecialchars($fetch_comp_error) ?></option>
                    <?php endif; ?>
                </select>
            </div>
            <div class="form-group">
                <label for="password">Password *</label>
                <input type="password" id="password" name="password" required minlength="8">
            </div>
            <div class="form-group">
                <label for="password_confirm">Confirm password *</label>
                <input type="password" id="password_confirm" name="password_confirm" required minlength="8">
            </div>
            <button type="submit" class="btn btn-navy btn-block" <?= !empty($fetch_comp_error) ? 'disabled' : '' ?>>Create account</button>
        </form>

        <div class="auth-links">
            Already have an account? <a href="login.php">Sign in</a>
        </div>
    </div>
</body>
</html>
`;
fs.writeFileSync(path, logic + "\n" + html);
console.log("register updated");
