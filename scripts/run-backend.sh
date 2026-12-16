#!/usr/bin/env bash
# Menjalankan semua proses backend untuk pengembangan (Linux/macOS/Git Bash).
# Ctrl+C menghentikan semuanya. Tambahkan --lan agar bisa diakses dari HP.
set -euo pipefail
cd "$(dirname "$0")/../backend"
HOST=127.0.0.1
[ "${1:-}" = "--lan" ] && HOST=0.0.0.0

php artisan serve --host="$HOST" --port=8000 &
php artisan reverb:start --host=0.0.0.0 --port=8080 &
php artisan queue:work --tries=3 &
php artisan schedule:work &

trap 'kill $(jobs -p) 2>/dev/null' INT TERM EXIT
echo "Backend berjalan. API: http://localhost:8000/api/v1/health | WebSocket: ws://localhost:8080"
wait
