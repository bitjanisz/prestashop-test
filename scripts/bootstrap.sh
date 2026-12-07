#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT_DIR"

if [[ ! -f .env ]]; then
  cp .env.example .env
  echo "Utworzono .env z .env.example"
fi

# shellcheck disable=SC1091
set -a
source .env
set +a

PS_PORT="${PS_PORT:-8080}"
PS_FOLDER_ADMIN="${PS_FOLDER_ADMIN:-admin-dev}"
PS_DOMAIN="${PS_DOMAIN:-localhost:8080}"
DB_SERVER="${DB_SERVER:-host.docker.internal}"
DB_NAME="${DB_NAME:-prestashop}"
MYSQL_ROOT_PASSWORD="${MYSQL_ROOT_PASSWORD:-prestashop}"
ADMIN_MAIL="${ADMIN_MAIL:-admin@example.com}"
ADMIN_PASSWD="${ADMIN_PASSWD:-PrestaShop1!}"

echo "==> Pobieranie paczek językowych (na hoście)..."
./scripts/fetch-language-packs.sh

echo "==> Start stacku PrestaShop..."
docker compose up -d

echo "==> Czekam na pliki PrestaShop w kontenerze..."
for i in $(seq 1 60); do
  if docker compose exec -T prestashop test -f /var/www/html/index.php 2>/dev/null; then
    break
  fi
  sleep 3
  echo "  ...próba ${i}/60"
done

if ! docker compose exec -T prestashop test -f /var/www/html/index.php 2>/dev/null; then
  echo "Kontener PrestaShop nie udostępnił plików." >&2
  docker compose logs --tail=80 prestashop >&2 || true
  exit 1
fi

# Ensure install folder name matches PS_FOLDER_INSTALL
if docker compose exec -T prestashop test -d /var/www/html/install \
  && ! docker compose exec -T prestashop test -d /var/www/html/install-dev; then
  docker compose exec -T prestashop mv /var/www/html/install /var/www/html/install-dev
fi
if docker compose exec -T prestashop test -d /var/www/html/admin \
  && ! docker compose exec -T prestashop test -d "/var/www/html/${PS_FOLDER_ADMIN}"; then
  docker compose exec -T prestashop mv /var/www/html/admin "/var/www/html/${PS_FOLDER_ADMIN}"
fi

echo "==> Kopiowanie lokalnych paczek językowych do translations/..."
docker compose exec -T prestashop bash -c '
  set -e
  mkdir -p /var/www/html/translations
  if [[ -f /opt/language-packs/sf-en-US.zip ]]; then
    cp /opt/language-packs/sf-en-US.zip /var/www/html/translations/sf-en-US.zip
    # Skip network downloadLanguagePack() when this legacy marker exists.
    : > /var/www/html/translations/en.gzip
  fi
  if [[ -f /opt/language-packs/sf-pl-PL.zip ]]; then
    cp /opt/language-packs/sf-pl-PL.zip /var/www/html/translations/sf-pl-PL.zip
    : > /var/www/html/translations/pl.gzip
  fi
  chown -R www-data:www-data /var/www/html/translations
'

if ! docker compose exec -T prestashop test -f /var/www/html/app/config/parameters.php 2>/dev/null; then
  echo "==> Instalacja PrestaShop (CLI, fixtures=0, language=en, country=pl)..."
  docker compose exec -T prestashop bash -c "
    set -e
    runuser -g www-data -u www-data -- php /var/www/html/install-dev/index_cli.php \
      --domain='${PS_DOMAIN}' \
      --db_server='${DB_SERVER}:3306' \
      --db_name='${DB_NAME}' \
      --db_user='root' \
      --db_password='${MYSQL_ROOT_PASSWORD}' \
      --prefix='ps_' \
      --firstname='Admin' \
      --lastname='Shop' \
      --password='${ADMIN_PASSWD}' \
      --email='${ADMIN_MAIL}' \
      --language='en' \
      --country='pl' \
      --all_languages=0 \
      --newsletter=0 \
      --send_email=0 \
      --ssl=0 \
      --fixtures=0
  "
else
  echo "==> PrestaShop już zainstalowany (parameters.php istnieje)."
fi

echo "==> Czekam na FO..."
ready=0
for i in $(seq 1 40); do
  code=$(curl -s -o /dev/null -w "%{http_code}" "http://127.0.0.1:${PS_PORT}/" || true)
  if [[ "$code" == "200" || "$code" == "302" ]]; then
    ready=1
    break
  fi
  sleep 3
  echo "  ...HTTP ${code} (${i}/40)"
done

if [[ "$ready" -ne 1 ]]; then
  echo "Front office nie odpowiada." >&2
  docker compose logs --tail=80 prestashop >&2 || true
  exit 1
fi

echo "==> Stabilizacja URL sklepu (localhost, bez pętli przekierowań)..."
docker compose exec -T prestashop php /opt/seed/fix-shop-url.php "${PS_DOMAIN}"
# Ensure Apache DirectoryIndex is not pointing at the Docker domain updater.
docker compose exec -T prestashop bash -c '
  conf="$APACHE_CONFDIR/conf-available/docker-php.conf"
  if [[ -f "$conf" ]]; then
    sed -i "s/DirectoryIndex docker_updt_ps_domains.php index.php index.html/DirectoryIndex index.php index.html/g" "$conf"
  fi
  if [[ -f /var/www/html/docker_updt_ps_domains.php ]]; then
    mv -f /var/www/html/docker_updt_ps_domains.php /var/www/html/docker_updt_ps_domains.php.disabled
  fi
  apache2ctl -k graceful 2>/dev/null || true
'

echo "==> Seed produktów-kolorów..."
docker compose exec -T prestashop php /opt/seed/seed-colors.php

echo
echo "Sklep gotowy:"
echo "  Front office:  http://localhost:${PS_PORT}/"
echo "  Back office:   http://localhost:${PS_PORT}/${PS_FOLDER_ADMIN}/"
echo "  Kolory:        http://localhost:${PS_PORT}/3-kolory"
echo "  Admin email:   ${ADMIN_MAIL}"
echo "  Hasło admina:  (wartość ADMIN_PASSWD z pliku .env)"
