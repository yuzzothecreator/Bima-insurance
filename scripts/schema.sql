-- Bima / ClaimsPro database schema
-- Reverse-engineered from the application's SQL queries (no schema file was
-- committed to the repository). Loaded by scripts/setup-db.sh into the `baraka`
-- database. All statements are idempotent so the script can run repeatedly.
--
-- Column notes:
--   * users.password        -> matches login.php / register.php (NOT password_hash)
--   * supporting_documents  -> member/submit_claim.php INSERTs `claim_id`, while
--                              every read path uses `report_id`. `report_id` is a
--                              STORED generated column mirroring `claim_id` so both
--                              the write and read paths work without code changes.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------------
-- Core tables
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS insurance_companies (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    name          VARCHAR(150) NOT NULL,
    contact_email VARCHAR(150) NULL,
    contact_phone VARCHAR(50)  NULL,
    address       TEXT         NULL,
    created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_company_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS users (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    username   VARCHAR(100) NOT NULL,
    password   VARCHAR(255) NOT NULL,
    full_name  VARCHAR(150) NULL,
    email      VARCHAR(150) NULL,
    company_id INT          NULL,
    role       ENUM('member','police','fire_brigade','local_gov','doctor','assessor','company_admin','admin')
                 NOT NULL DEFAULT 'member',
    avatar     VARCHAR(255) NULL,
    created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_users_username (username),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_company (company_id),
    KEY idx_users_role (role),
    CONSTRAINT fk_users_company FOREIGN KEY (company_id)
        REFERENCES insurance_companies (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS incident_reports (
    id                    INT AUTO_INCREMENT PRIMARY KEY,
    member_id             INT NOT NULL,
    submitted_by_user_id  INT NOT NULL,
    source_role           VARCHAR(50)  NULL,
    insurance_company_id  INT          NULL,
    customer_cover_note   VARCHAR(150) NULL,
    customer_email        VARCHAR(150) NULL,
    incident_type         VARCHAR(150) NULL,
    location              VARCHAR(255) NULL,
    description           TEXT         NULL,
    care_cost_type        ENUM('cash','non-cash') NULL,
    care_cost_explanation TEXT         NULL,
    status                ENUM('pending','submitted','under_review','assessed','pending_approval','approved','rejected')
                            NOT NULL DEFAULT 'pending',
    assigned_assessor_id  INT      NULL,
    submitted_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            DATETIME NULL,
    KEY idx_reports_member (member_id),
    KEY idx_reports_submitter (submitted_by_user_id),
    KEY idx_reports_company (insurance_company_id),
    KEY idx_reports_assessor (assigned_assessor_id),
    KEY idx_reports_status (status),
    CONSTRAINT fk_reports_member FOREIGN KEY (member_id)
        REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_reports_submitter FOREIGN KEY (submitted_by_user_id)
        REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_reports_company FOREIGN KEY (insurance_company_id)
        REFERENCES insurance_companies (id) ON DELETE SET NULL,
    CONSTRAINT fk_reports_assessor FOREIGN KEY (assigned_assessor_id)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- member/submit_claim.php writes `claim_id`; all read paths use `report_id`.
-- `report_id` is generated from `claim_id` so both work without touching the app.
CREATE TABLE IF NOT EXISTS supporting_documents (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    claim_id    INT NOT NULL,
    report_id   INT GENERATED ALWAYS AS (claim_id) STORED,
    uploaded_by INT NOT NULL,
    file_path   VARCHAR(255) NOT NULL,
    file_type   VARCHAR(100) NULL,
    uploaded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_docs_report (report_id),
    KEY idx_docs_uploader (uploaded_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS damage_assessments (
    id               INT AUTO_INCREMENT PRIMARY KEY,
    report_id        INT NOT NULL,
    assessor_id      INT NOT NULL,
    assessment_notes TEXT NOT NULL,
    estimated_cost   DECIMAL(12,2) NULL,
    assessed_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_assessment_report (report_id),
    KEY idx_assessment_assessor (assessor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS claim_approvals (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    report_id   INT NOT NULL,
    approved_by INT NOT NULL,
    decision    ENUM('approved','rejected') NOT NULL,
    remarks     TEXT NULL,
    decision_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_approval_report (report_id),
    KEY idx_approval_approver (approved_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS system_settings (
    setting_key   VARCHAR(100) PRIMARY KEY,
    setting_value TEXT NULL,
    description   VARCHAR(255) NULL,
    updated_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS system_logs (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    user_id   INT NULL,
    action    VARCHAR(150) NULL,
    details   TEXT NULL,
    logged_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_logs_user (user_id),
    KEY idx_logs_time (logged_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------------
-- Baseline configuration
-- ---------------------------------------------------------------------------

INSERT INTO system_settings (setting_key, setting_value, description) VALUES
    ('site_name',        'ClaimsPro', 'Public site name'),
    ('admin_email',      'admin@claimspro.local', 'System administrator contact email'),
    ('maintenance_mode', 'off', 'When on, restricts access to admins')
ON DUPLICATE KEY UPDATE description = VALUES(description);

-- ---------------------------------------------------------------------------
-- Development seed data (safe to keep for local/Cloud Agent use).
-- All demo accounts below use the password: Password123!
-- The `admin` account uses the password: admin123 (seeded by hash.php too).
-- ---------------------------------------------------------------------------

INSERT INTO insurance_companies (id, name, contact_email, contact_phone, address) VALUES
    (1, 'Baraka Insurance', 'contact@baraka.example', '+254700000001', 'Nairobi, Kenya'),
    (2, 'Sanlam Assurance',  'hello@sanlam.example',   '+254700000002', 'Mombasa, Kenya')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO users (username, password, full_name, email, company_id, role) VALUES
    ('admin',        '$2y$10$69TAWsEI75FUHmDtSInwHut3QU1tUVlld4Rz2./ZtAETRWt.Pv47W', 'System Administrator', 'admin@claimspro.local',       NULL, 'admin'),
    ('companyadmin', '$2y$10$WrQ8.QuP6t2El3m9vIpow.7.QomxKJXXdXJlmMl/jNoyStBqI8ZY2', 'Baraka Company Admin', 'companyadmin@baraka.example', 1, 'company_admin'),
    ('assessor',     '$2y$10$WrQ8.QuP6t2El3m9vIpow.7.QomxKJXXdXJlmMl/jNoyStBqI8ZY2', 'Alex Assessor',        'assessor@baraka.example',     1, 'assessor'),
    ('member',       '$2y$10$WrQ8.QuP6t2El3m9vIpow.7.QomxKJXXdXJlmMl/jNoyStBqI8ZY2', 'Maria Member',         'member@example.com',          NULL, 'member')
ON DUPLICATE KEY UPDATE full_name = VALUES(full_name);
