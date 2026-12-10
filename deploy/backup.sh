#!/usr/bin/env bash
# Kunlik zaxira: SQLite baza + yuklangan fayllar + .env. 30 kun saqlanadi.
set -euo pipefail
APP_DIR="/var/www/gurlanglobal-laravel"
BACKUP_DIR="/var/backups/gurlanglobal"
mkdir -p "$BACKUP_DIR"
STAMP=$(date +%Y-%m-%d_%H%M)
# SQLite'ni izchil holda nusxalash
sqlite3 "$APP_DIR/database/database.sqlite" ".backup '/tmp/ggt-db-$STAMP.sqlite'" 2>/dev/null \
  || cp "$APP_DIR/database/database.sqlite" "/tmp/ggt-db-$STAMP.sqlite"
tar -czf "$BACKUP_DIR/daily-$STAMP.tar.gz" \
  -C /tmp "ggt-db-$STAMP.sqlite" \
  -C "$APP_DIR" .env storage/app/public
rm -f "/tmp/ggt-db-$STAMP.sqlite"
find "$BACKUP_DIR" -name 'daily-*.tar.gz' -mtime +30 -delete
echo "$(date -Is) ok daily-$STAMP.tar.gz ($(du -h "$BACKUP_DIR/daily-$STAMP.tar.gz" | cut -f1))"
