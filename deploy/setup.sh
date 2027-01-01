#!/usr/bin/env bash
#
# Negahban test deployment — run on the server by the GitHub Actions workflow.
# Deliberately small and isolated so it can sit next to Kaarvia without risk:
#   - SQLite (no MySQL/Redis), sync queue
#   - bound to 127.0.0.1 only (reached via SSH tunnel, never public)
#   - passive modules only (no nuclei/ZAP installed)
#   - systemd service with hard CPU/memory caps so it can't starve Kaarvia
#
set -euo pipefail

APP_DIR=/opt/negahban
BIND=127.0.0.1
PORT="${NEGAHBAN_PORT:-8099}"

# We run as root on the server; let composer proceed and let git trust the
# scp'd working tree (files arrive owned by the runner's uid).
export COMPOSER_ALLOW_SUPERUSER=1
git config --global --add safe.directory "$APP_DIR" 2>/dev/null || true

cd "$APP_DIR"

echo "==> Negahban deploy starting in $APP_DIR (bind $BIND:$PORT)"

# --- sanity: PHP 8.2+ --------------------------------------------------------
if ! command -v php >/dev/null 2>&1; then
  echo "ERROR: PHP is not installed on this server. Negahban needs PHP 8.2+."
  exit 1
fi
PHP_BIN="$(command -v php)"
PHPID="$($PHP_BIN -r 'echo PHP_VERSION_ID;')"
if [ "$PHPID" -lt 80200 ]; then
  echo "ERROR: PHP $($PHP_BIN -r 'echo PHP_VERSION;') found; Negahban needs 8.2+."
  exit 1
fi
echo "==> PHP $($PHP_BIN -r 'echo PHP_VERSION;')"

# SQLite PDO driver — Kaarvia uses MySQL, so the server may lack it. Adding it
# is additive and does not affect Kaarvia.
if ! $PHP_BIN -m | grep -qi '^pdo_sqlite$'; then
  echo "==> installing SQLite PHP driver (pdo_sqlite missing)"
  PVER="$($PHP_BIN -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
  export DEBIAN_FRONTEND=noninteractive
  apt-get update -qq || true
  apt-get install -y -qq "php${PVER}-sqlite3" \
    || apt-get install -y -qq php-sqlite3 \
    || { echo "ERROR: install php${PVER}-sqlite3 manually and re-run."; exit 1; }
fi

# --- composer ----------------------------------------------------------------
if ! command -v composer >/dev/null 2>&1; then
  echo "==> Installing composer"
  $PHP_BIN -r "copy('https://getcomposer.org/installer','/tmp/composer-setup.php');"
  $PHP_BIN /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer
  rm -f /tmp/composer-setup.php
fi

echo "==> composer install"
# Install from the committed composer.lock (no re-resolution).
# --no-security-blocking stops this composer build from refusing the pinned
# Laravel 11 packages over EOL security advisories.
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-security-blocking

# --- .env (test-safe: sqlite + localhost) ------------------------------------
set_env () {  # set_env KEY VALUE  (idempotent)
  local k="$1" v="$2"
  if grep -q "^${k}=" .env 2>/dev/null; then
    sed -i "s|^${k}=.*|${k}=${v}|" .env
  else
    echo "${k}=${v}" >> .env
  fi
}

[ -f .env ] || cp .env.example .env

set_env APP_ENV               production
set_env APP_DEBUG             false
set_env APP_URL               "http://${BIND}:${PORT}"
set_env DB_CONNECTION         sqlite
set_env DB_DATABASE           "${APP_DIR}/database/database.sqlite"
set_env QUEUE_CONNECTION      database
set_env CACHE_STORE           file
set_env SESSION_DRIVER        file
set_env SESSION_SECURE_COOKIE false
# admin seed (passed through from the workflow secrets)
set_env NEGAHBAN_ADMIN_EMAIL    "${NEGAHBAN_ADMIN_EMAIL:-admin@negahban.local}"
set_env NEGAHBAN_ADMIN_PASSWORD "${NEGAHBAN_ADMIN_PASSWORD:-change-me-now}"

touch database/database.sqlite
mkdir -p storage/framework/{cache/data,sessions,views} storage/logs bootstrap/cache storage/app/workspace
chmod -R ug+rwX storage bootstrap/cache database

# Generate an app key only if one isn't set yet (keeps sessions stable on redeploy).
if ! grep -q "^APP_KEY=base64:" .env; then
  $PHP_BIN artisan key:generate --force
fi

$PHP_BIN artisan config:clear
$PHP_BIN artisan view:clear
echo "==> migrate --seed"
$PHP_BIN artisan migrate --force --seed

# --- systemd service with resource caps --------------------------------------
echo "==> (re)installing systemd service"
cat >/etc/systemd/system/negahban.service <<EOF
[Unit]
Description=Negahban test dashboard
After=network.target

[Service]
Type=simple
WorkingDirectory=${APP_DIR}
ExecStart=${PHP_BIN} artisan serve --host=${BIND} --port=${PORT}
Restart=on-failure
# Caps so Negahban can never starve Kaarvia:
CPUQuota=150%
MemoryMax=1536M

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable negahban >/dev/null 2>&1 || true
systemctl restart negahban

# Queue worker so scans run in the background (never inside a web request,
# which would time out on a real site and 500).
cat >/etc/systemd/system/negahban-worker.service <<EOF
[Unit]
Description=Negahban queue worker (scans)
After=network.target

[Service]
Type=simple
WorkingDirectory=${APP_DIR}
ExecStart=${PHP_BIN} artisan queue:work --queue=scans --sleep=3 --tries=1 --timeout=1200
Restart=on-failure
CPUQuota=200%
MemoryMax=1536M

[Install]
WantedBy=multi-user.target
EOF

systemctl daemon-reload
systemctl enable negahban-worker >/dev/null 2>&1 || true
systemctl restart negahban-worker
sleep 2
systemctl --no-pager --full status negahban | head -n 6 || true
systemctl --no-pager --full status negahban-worker | head -n 6 || true

echo ""
echo "============================================================"
echo " Negahban is running on the server at http://${BIND}:${PORT}"
echo " It is bound to localhost only (not public)."
echo " Reach it from your laptop with an SSH tunnel:"
echo "   ssh -L ${PORT}:127.0.0.1:${PORT} root@<server-ip>"
echo " then open http://127.0.0.1:${PORT}"
echo "============================================================"
