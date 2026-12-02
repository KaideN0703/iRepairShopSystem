#!/usr/bin/env bash
set -euo pipefail

export PATH="$HOME/.config/herd-lite/bin:$HOME/.nvm/versions/node/v20.20.2/bin:$PATH"
export PHP_INI_SCAN_DIR="$HOME/.config/herd-lite/bin"

cd "$(dirname "$0")"

DB_CONN=$(grep -E "^DB_CONNECTION=" .env 2>/dev/null | cut -d '=' -f2 || echo "mysql")

if [ "$DB_CONN" = "sqlite" ]; then
    if [ ! -f database/database.sqlite ]; then
        touch database/database.sqlite
        php artisan migrate --seed --force
    fi
fi

echo "Starting iRepair Service Center (RepairDesk) on http://127.0.0.1:8000 ..."
exec php artisan serve --host=127.0.0.1 --port="${PORT:-8000}"
