#!/usr/bin/env bash
# Memasang/memperbarui sistem kantin di server Linux (setelah file proyek disalin ke $APP_DIR).
# Pemakaian:  sudo APP_DIR=/var/www/kantin bash deploy/deploy.sh
set -euo pipefail
APP_DIR="${APP_DIR:-/var/www/kantin}"
WEB_USER="${WEB_USER:-www-data}"
cd "$APP_DIR"

echo "==> Backend"
if [ ! -f backend/artisan ]; then
  bash scripts/setup-backend.sh            # sekali: gabungkan kerangka Laravel + paket
fi
cd backend
if ! grep -q '^APP_ENV=production' .env; then
  echo "backend/.env belum mode produksi. Salin dari backend/.env.production.example lalu isi." >&2
  exit 1
fi
composer install --no-dev --optimize-autoloader --no-interaction
php artisan down --retry=30 || true
php artisan migrate --force
php artisan optimize
php artisan storage:link 2>/dev/null || true
chown -R "$WEB_USER":"$WEB_USER" storage bootstrap/cache
php artisan up
cd ..

echo "==> Web pelanggan"
cd customer-web
if [ ! -f .env.production ]; then
  echo "customer-web/.env.production belum ada. Salin dari .env.production.example." >&2
  exit 1
fi
npm ci
npm run build
cd ..

echo "==> Proses latar"
supervisorctl restart 'kantin-reverb' 'kantin-queue:*' 2>/dev/null || echo "(supervisor belum dipasang: lihat deploy/supervisor/kantin.conf)"
php backend/artisan queue:restart

echo "Selesai. Cek: https://<domain>/api/v1/health dan https://<domain>/api/v1/public/config"
