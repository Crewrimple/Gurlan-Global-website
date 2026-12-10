#!/usr/bin/env bash
# Gurlan Global Teks — Laravel sayti deploy skripti.
# Birinchi o'rnatish ham, keyingi yangilanishlar ham shu skript bilan:
#   bash /var/www/gurlanglobal-laravel/deploy/deploy.sh
set -euo pipefail

APP_DIR="/var/www/gurlanglobal-laravel"
BACKUP_DIR="/var/backups/gurlanglobal"
PHP="php"
BRANCH="main"

cd "$APP_DIR"
echo "==> [$(date '+%F %T')] deploy boshlandi"

# 0. Zaxira: baza + yuklangan fayllar + .env (har deploydan oldin)
mkdir -p "$BACKUP_DIR"
STAMP=$(date +%Y-%m-%d_%H%M%S)
tar -czf "$BACKUP_DIR/pre-deploy-$STAMP.tar.gz" \
  --ignore-failed-read \
  -C "$APP_DIR" .env database/database.sqlite storage/app/public 2>/dev/null || true
find "$BACKUP_DIR" -name 'pre-deploy-*.tar.gz' -mtime +14 -delete
echo "==> zaxira: $BACKUP_DIR/pre-deploy-$STAMP.tar.gz"

# 1. Kod
OLD=$(git rev-parse --short HEAD)
git fetch --quiet origin "$BRANCH"
git reset --hard --quiet "origin/$BRANCH"
NEW=$(git rev-parse --short HEAD)
echo "==> kod: $OLD -> $NEW"
git log --oneline "$OLD..$NEW" 2>/dev/null | sed 's/^/     /' || true

# 2. PHP paketlar (faqat production)
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-progress --quiet

# 3. Texnik xizmat rejimi (bir necha soniya)
$PHP artisan down --retry=10 --quiet || true

# 4. Baza migratsiyalari
$PHP artisan migrate --force --no-interaction

# 5. storage link (admin'dan yuklangan rasmlar ko'rinishi uchun)
[ -L public/storage ] || $PHP artisan storage:link

# 6. Keshlarni yangilash
$PHP artisan optimize:clear --quiet
$PHP artisan config:cache --quiet
$PHP artisan route:cache --quiet
$PHP artisan view:cache --quiet
$PHP artisan event:cache --quiet 2>/dev/null || true

# 7. Huquqlar (nginx/php-fpm www-data sifatida yozishi kerak)
chgrp -R www-data storage bootstrap/cache database 2>/dev/null || true
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true
chmod ug+rw database database/database.sqlite 2>/dev/null || true

# 8. PHP-FPM opcache tozalash
sudo -n systemctl reload php8.4-fpm 2>/dev/null || true

$PHP artisan up --quiet
echo "==> [$(date '+%F %T')] tayyor: $NEW"

# 9. Tezkor tekshiruv
code=$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: gurlanglobal.com' --resolve gurlanglobal.com:443:127.0.0.1 https://gurlanglobal.com/ru)
echo "==> https://gurlanglobal.com/ru -> HTTP $code"
[ "$code" = "200" ] || { echo "!! Sayt 200 qaytarmadi, loglarni tekshiring: tail -50 storage/logs/laravel.log"; exit 1; }
