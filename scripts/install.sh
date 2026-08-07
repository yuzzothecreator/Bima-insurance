#!/usr/bin/env bash
# Self-contained, idempotent environment bootstrap for the Bima / ClaimsPro app.
# Safe to run on a fresh Ubuntu/Debian base image or an already-provisioned VM.
#   1. install system packages (PHP + extensions, Composer, MariaDB) if missing
#   2. install PHP dependencies (Composer)
#   3. create and seed the database (scripts/setup-db.sh)
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo "[install] Ensuring system packages (PHP, Composer, MariaDB)..."
if ! command -v php >/dev/null 2>&1 || ! command -v mariadb >/dev/null 2>&1; then
    export DEBIAN_FRONTEND=noninteractive
    sudo apt-get update -y
    sudo apt-get install -y --no-install-recommends \
        php-cli php-mysql php-mbstring php-curl php-xml php-zip php-gd \
        mariadb-server mariadb-client \
        unzip curl ca-certificates
fi

if ! command -v composer >/dev/null 2>&1; then
    echo "[install] Installing Composer..."
    php -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');"
    sudo php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
    rm -f /tmp/composer-setup.php
fi

echo "[install] PHP:      $(php -r 'echo PHP_VERSION;')"
echo "[install] Composer: $(composer --version 2>/dev/null | head -1)"

echo "[install] Installing PHP dependencies..."
composer install --no-interaction --working-dir="$(cd "$SCRIPT_DIR/.." && pwd)"

echo "[install] Setting up the database..."
bash "$SCRIPT_DIR/setup-db.sh"

echo "[install] Done."
