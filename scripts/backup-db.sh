#!/usr/bin/env bash
# Backup database PostgreSQL environment ini sebelum deploy production.
# Dijalankan dari direktori deploy (yang berisi .env & docker-compose.server.yml).
# Hasil: backups/<db>-<timestamp>.sql.gz. Backup lebih tua dari BACKUP_RETENTION_DAYS (default 30) dihapus.
set -euo pipefail

COMPOSE=(docker compose --env-file .env -f docker-compose.server.yml)
RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-30}"
mkdir -p backups

DB_NAME="$(grep -E '^DB_DATABASE=' .env | head -n1 | cut -d= -f2- | tr -d ' "')"
DB_USER="$(grep -E '^DB_USERNAME=' .env | head -n1 | cut -d= -f2- | tr -d ' "')"

if ! "${COMPOSE[@]}" ps --status running --services 2>/dev/null | grep -qx db; then
    echo "Container db belum jalan (deploy pertama?). Lewati backup."
    exit 0
fi

OUT="backups/${DB_NAME}-$(date +%Y%m%d-%H%M%S).sql.gz"
"${COMPOSE[@]}" exec -T db pg_dump -U "$DB_USER" -d "$DB_NAME" --no-owner | gzip > "$OUT"
echo "Backup tersimpan: $OUT ($(du -h "$OUT" | cut -f1))"

find backups -maxdepth 1 -type f -name '*.sql.gz' -mtime +"$RETENTION_DAYS" -print -delete
