#!/usr/bin/env bash
# Cadangan database harian (gzip), menyimpan 30 hari terakhir.
# Kredensial dibaca dari backend/.env. Uji pulih: gunzip -c file.sql.gz | mysql kantin_multitenant
set -euo pipefail
APP_DIR="${APP_DIR:-/var/www/kantin}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/kantin}"
KEEP_DAYS="${KEEP_DAYS:-30}"

env_value() { grep -E "^$1=" "$APP_DIR/backend/.env" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

DB_HOST="$(env_value DB_HOST)"; DB_PORT="$(env_value DB_PORT)"
DB_NAME="$(env_value DB_DATABASE)"; DB_USER="$(env_value DB_USERNAME)"; DB_PASS="$(env_value DB_PASSWORD)"

mkdir -p "$BACKUP_DIR"; chmod 700 "$BACKUP_DIR"
FILE="$BACKUP_DIR/kantin-$(date +%Y%m%d-%H%M).sql.gz"
MYSQL_PWD="$DB_PASS" mysqldump --single-transaction --routines --no-tablespaces \
  -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "$DB_USER" "$DB_NAME" | gzip > "$FILE"
chmod 600 "$FILE"
find "$BACKUP_DIR" -name 'kantin-*.sql.gz' -mtime +"$KEEP_DAYS" -delete
echo "$(date '+%F %T') cadangan dibuat: $FILE"
