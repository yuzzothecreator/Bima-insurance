#!/usr/bin/env bash
# Idempotent database bootstrap for the Bima / ClaimsPro app.
# - starts MariaDB
# - configures root@localhost for empty-password access (matches includes/db.php)
# - creates the `baraka` database and loads scripts/schema.sql (+ dev seed data)
# - seeds the default admin account via hash.php
#
# Safe to run repeatedly.
set -euo pipefail

DB_NAME="baraka"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "$SCRIPT_DIR/.." && pwd)"

echo "[setup-db] Starting MariaDB..."
sudo service mariadb start >/dev/null 2>&1 || sudo service mariadb restart >/dev/null 2>&1 || true

# Wait for the server socket to accept connections.
for i in $(seq 1 30); do
    if sudo mariadb -e "SELECT 1;" >/dev/null 2>&1; then
        break
    fi
    sleep 1
done

echo "[setup-db] Ensuring database '$DB_NAME' and root credentials..."
sudo mariadb <<SQL
CREATE DATABASE IF NOT EXISTS ${DB_NAME} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER USER 'root'@'localhost' IDENTIFIED VIA mysql_native_password USING '';
FLUSH PRIVILEGES;
SQL

echo "[setup-db] Loading schema and seed data..."
mysql -h localhost -u root "${DB_NAME}" < "${SCRIPT_DIR}/schema.sql"

echo "[setup-db] Seeding default admin account (admin / admin123)..."
# hash.php inserts the admin user; it exits cleanly (and prints a notice) if the
# account already exists, so it is safe to run every time.
php "${REPO_ROOT}/hash.php" || true
echo

echo "[setup-db] Done."
