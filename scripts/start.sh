#!/usr/bin/env bash
# Per-boot startup for the Bima / ClaimsPro app:
#   1. start MariaDB and wait until it accepts connections
#   2. serve the app on port 8000 (stays attached in the foreground)
set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

echo "[start] Starting MariaDB..."
sudo service mariadb start >/dev/null 2>&1 || sudo service mariadb restart >/dev/null 2>&1 || true

for i in $(seq 1 30); do
    if sudo mariadb -e "SELECT 1;" >/dev/null 2>&1; then
        echo "[start] MariaDB is ready."
        break
    fi
    sleep 1
done

cd "$REPO_ROOT"
echo "[start] Serving on http://0.0.0.0:8000 (docroot: $REPO_ROOT)"
exec php -S 0.0.0.0:8000 -t .
