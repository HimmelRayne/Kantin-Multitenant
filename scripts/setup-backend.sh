#!/usr/bin/env bash
# ============================================================================
#  Setup backend Laravel (Linux/macOS/Git Bash)
#  Menggabungkan kode aplikasi di folder backend/ dengan kerangka Laravel 13 resmi.
#  Jalankan dari folder root proyek:  bash scripts/setup-backend.sh
#  Aman dijalankan ulang: file milik proyek tidak pernah ditimpa.
# ============================================================================
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
BACKEND="$ROOT/backend"
TMP="$ROOT/.laravel-skeleton"

command -v php >/dev/null || { echo "PHP 8.3+ belum terpasang."; exit 1; }
command -v composer >/dev/null || { echo "Composer belum terpasang (https://getcomposer.org)."; exit 1; }
php -r 'exit(version_compare(PHP_VERSION, "8.3.0", ">=") ? 0 : 1);' || { echo "Laravel 13 membutuhkan PHP 8.3+."; exit 1; }

if [ ! -d "$BACKEND/vendor" ]; then
  rm -rf "$TMP"
  echo "==> Mengunduh kerangka Laravel 13..."
  composer create-project "laravel/laravel:^13.0" "$TMP" --no-interaction --prefer-dist

  # Migration users bawaan diganti oleh versi proyek; buang dari kerangka bila namanya berbeda.
  for f in "$TMP"/database/migrations/*create_users_table.php; do
    [ -e "$f" ] || continue
    [ -e "$BACKEND/database/migrations/$(basename "$f")" ] || rm -f "$f"
  done

  echo "==> Menyalin kerangka tanpa menimpa file proyek..."
  mv "$TMP/vendor" "$BACKEND/vendor"
  (
    cd "$TMP"
    find . -type d -print0 | while IFS= read -r -d '' d; do mkdir -p "$BACKEND/$d"; done
    find . \( -type f -o -type l \) -print0 | while IFS= read -r -d '' f; do
      [ -e "$BACKEND/$f" ] || cp -P "$f" "$BACKEND/$f"
    done
  )
  rm -rf "$TMP"
fi

cd "$BACKEND"
echo "==> Memasang Sanctum, Reverb (WebSocket), dan Web Push..."
composer require laravel/sanctum laravel/reverb minishlink/web-push --no-interaction

# .env dari kerangka Laravel (SQLite) diganti .env proyek (MySQL) sekali saja.
if ! grep -q '^KANTIN_TIMEZONE=' .env 2>/dev/null; then
  cp .env.example .env
  php artisan key:generate --force
fi

# Reverb: menambah REVERB_* acak ke .env dan mengaktifkan BROADCAST_CONNECTION=reverb.
if ! grep -qE '^REVERB_APP_KEY=.+' .env; then
  echo "==> Menyiapkan Laravel Reverb..."
  php artisan reverb:install --no-interaction || echo "PERINGATAN: reverb:install gagal; isi REVERB_* manual (lihat README)."
fi

echo "==> Membuat kunci VAPID untuk Web Push..."
php artisan kantin:vapid || echo "PERINGATAN: kunci VAPID belum dibuat (lihat README)."

cat <<'MSG'

Selesai. Langkah berikutnya:
  1. Buat database MySQL:  CREATE DATABASE kantin_multitenant CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  2. Sesuaikan DB_USERNAME / DB_PASSWORD di backend/.env
  3. cd backend && php artisan migrate --seed
  4. php artisan test
  5. Jalankan semua proses backend:  bash scripts/run-backend.sh
MSG
