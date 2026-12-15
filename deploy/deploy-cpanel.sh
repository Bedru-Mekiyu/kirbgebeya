#!/usr/bin/env bash
set -euo pipefail

# Production deployment script for Kirb Gebeya cPanel (kirbgebeya-cpanel).
# Syncs local public_html/ application code without overwriting server .env,
# storage/, public/uploads/, or co-hosted directories (alfaruk/, old/, addons/).

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
LOCAL_APP_DIR="${ROOT_DIR}/public_html"
REMOTE_HOST="${CPANEL_SSH_HOST:-kirbgebeya-cpanel}"
REMOTE_APP_DIR="${CPANEL_APP_DIR:-/home/kirbgebeyacom/public_html}"
LIVE_URL="${LIVE_URL:-https://kirbgebeya.com}"

DRY_RUN=0
WITH_HALAL_MIGRATION=0

usage() {
  cat <<EOF
Usage: $(basename "$0") [OPTIONS]

Options:
  --dry-run            Check SSH, Composer dry-run, and file sync preview without modifying production
  --with-halal         Also run 2026_11_23_201000_create_halal_products_categories.php
  -h, --help           Show this help message
EOF
}

while [[ $# -gt 0 ]]; do
  case "$1" in
    --dry-run)
      DRY_RUN=1
      ;;
    --with-halal)
      WITH_HALAL_MIGRATION=1
      ;;
    -h|--help)
      usage
      exit 0
      ;;
    *)
      echo "Unknown option: $1" >&2
      usage >&2
      exit 1
      ;;
  esac
  shift
done

SYNC_DIRS=(
  "app"
  "config"
  "resources"
  "routes"
  "database/migrations"
)

SYNC_FILES=(
  ".htaccess"
  "composer.json"
  "composer.lock"
  "public/robots.txt"
  "public/assets/css/custom-style.css"
  "public/uploads/.htaccess"
)

if [[ "$DRY_RUN" -eq 1 ]]; then
  echo "[DRY-RUN] Testing SSH connectivity to ${REMOTE_HOST}..."
  ssh -o BatchMode=yes -o ConnectTimeout=10 "$REMOTE_HOST" "hostname && php -v | head -n 1 && ls -ld ${REMOTE_APP_DIR}"

  for dir in "${SYNC_DIRS[@]}"; do
    echo "[DRY-RUN] Previewing rsync for ${dir}/"
    rsync -rlpt --dry-run --itemize-changes --no-owner --no-group \
      "${LOCAL_APP_DIR}/${dir}/" \
      "${REMOTE_HOST}:${REMOTE_APP_DIR}/${dir}/"
  done

  for file in "${SYNC_FILES[@]}"; do
    echo "[DRY-RUN] Previewing rsync for ${file}"
    rsync -lpt --dry-run --itemize-changes --no-owner --no-group \
      "${LOCAL_APP_DIR}/${file}" \
      "${REMOTE_HOST}:${REMOTE_APP_DIR}/${file}"
  done

  echo "[DRY-RUN] Previewing composer install --no-dev..."
  ssh -o BatchMode=yes -o ConnectTimeout=10 "$REMOTE_HOST" \
    "cd '${REMOTE_APP_DIR}' && COMPOSER_FLAGS=''; php -m | grep -qi '^sodium\$' || COMPOSER_FLAGS='--ignore-platform-req=ext-sodium'; composer install --no-dev --optimize-autoloader --no-interaction \$COMPOSER_FLAGS --dry-run"
  exit 0
fi

TIMESTAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP_PATH="~/tmp/kirbgebeya-predeploy-${TIMESTAMP}.tar.gz"

echo "1. Creating pre-deploy backup on ${REMOTE_HOST}: ${BACKUP_PATH}"
ssh -o BatchMode=yes -o ConnectTimeout=10 "$REMOTE_HOST" "
  set -euo pipefail
  mkdir -p ~/tmp
  cd '${REMOTE_APP_DIR}'
  tar -czf ${BACKUP_PATH} \
    app config database/migrations resources routes .htaccess composer.json composer.lock \
    \$( [ -f public/robots.txt ] && echo public/robots.txt ) \
    \$( [ -f public/assets/css/custom-style.css ] && echo public/assets/css/custom-style.css )
  ls -lh ${BACKUP_PATH}
"

echo "2. Syncing application directories and files..."
for dir in "${SYNC_DIRS[@]}"; do
  rsync -rlpt --chmod=Du=rwx,Dgo=rx,Fu=rw,Fgo=r --no-owner --no-group \
    "${LOCAL_APP_DIR}/${dir}/" \
    "${REMOTE_HOST}:${REMOTE_APP_DIR}/${dir}/"
done

for file in "${SYNC_FILES[@]}"; do
  rsync -lpt --chmod=Fu=rw,Fgo=r --no-owner --no-group \
    "${LOCAL_APP_DIR}/${file}" \
    "${REMOTE_HOST}:${REMOTE_APP_DIR}/${file}"
done

echo "3. Installing production dependencies, running migrations, and refreshing caches..."
ssh -o BatchMode=yes -o ConnectTimeout=15 "$REMOTE_HOST" "
  set -euo pipefail
  cd '${REMOTE_APP_DIR}'

  # Remove stale 0-byte static sitemap.xml if present so Laravel serves /sitemap.xml dynamically
  if [ -f sitemap.xml ] && [ ! -s sitemap.xml ]; then
    rm -f sitemap.xml
  fi

  COMPOSER_FLAGS=''
  if ! php -m | grep -qi '^sodium\$'; then
    COMPOSER_FLAGS='--ignore-platform-req=ext-sodium'
  fi
  # No --classmap-authoritative: PHP-FPM opcache can keep the old class map for some minutes, and
  # without the PSR-4 fallback every newly added class is "not found" until it expires.
  composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction \${COMPOSER_FLAGS}

  php artisan migrate --path=database/migrations/2026_12_04_000001_add_high_concurrency_indexes.php --force
  php artisan migrate --path=database/migrations/2026_12_04_000002_create_jobs_and_failed_jobs_tables.php --force
  php artisan migrate --path=database/migrations/2026_12_04_000003_add_chapa_tx_ref_index_to_orders_table.php --force
  php artisan migrate --path=database/migrations/2026_12_07_000001_add_manual_payment_data_to_orders_table.php --force
  php artisan migrate --path=database/migrations/2026_12_08_000001_add_catalog_and_relation_indexes.php --force
  php artisan migrate --path=database/migrations/2026_12_09_000001_add_auth_cart_checkout_concurrency_indexes.php --force
  php artisan migrate --path=database/migrations/2026_12_14_000001_create_delivery_staff_tables.php --force
  php artisan migrate --path=database/migrations/2026_12_15_000001_add_frequently_bought_selection_type_to_products.php --force
  if [ '${WITH_HALAL_MIGRATION}' -eq 1 ]; then
    php artisan migrate --path=database/migrations/2026_11_23_201000_create_halal_products_categories.php --force
  fi

  php artisan optimize:clear
  php artisan config:cache
  php artisan route:cache
  php artisan view:cache
"

echo "4. Smoke-checking live endpoints on ${LIVE_URL}..."
for path in "/health" "/" "/categories" "/brands" "/sitemap.xml" "/robots.txt"; do
  code="$(curl -sS -o /dev/null -w "%{http_code}" "${LIVE_URL}${path}")"
  echo "  ${LIVE_URL}${path} -> HTTP ${code}"
  if [[ "$code" != "200" ]]; then
    echo "ERROR: ${LIVE_URL}${path} returned HTTP ${code}" >&2
    exit 1
  fi
done

echo "Deployment complete."
