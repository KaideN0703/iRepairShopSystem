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

# The scheduler runs the nightly off-site backup; it stops when the web server stops.
php artisan schedule:work >> storage/logs/scheduler.log 2>&1 &
SCHEDULER_PID=$!
trap 'kill "$SCHEDULER_PID" 2>/dev/null || true' EXIT

echo "Starting iRepair Service Center (RepairDesk) on http://127.0.0.1:${PORT:-8000} ..."
php artisan serve --host=127.0.0.1 --port="${PORT:-8000}"
