#!/usr/bin/env bash
# Nodexa Panel – standalone installer.
#
# Installs everything Nodexa needs on a clean Ubuntu 22.04/24.04 or Debian 12
# server: PHP 8.3, MariaDB, Redis, Nginx, Composer, Node.js, the Nodexa panel
# from GitHub, the queue worker, the scheduler, HTTPS and the Update Center
# service. Nothing is downloaded from upstream Pterodactyl.
#
# Non-interactive use: set NODEXA_DOMAIN, NODEXA_ADMIN_EMAIL,
# NODEXA_ADMIN_USERNAME, NODEXA_ADMIN_PASSWORD (and optionally NODEXA_SSL=0,
# NODEXA_TIMEZONE, NODEXA_PANEL_DIR) and run with NODEXA_YES=1.
set -Eeuo pipefail

REPO="${NODEXA_REPOSITORY:-yupthatpandadk/Nodexa}"
BRANCH="${NODEXA_BRANCH:-main}"
PANEL_DIR="${NODEXA_PANEL_DIR:-/var/www/nodexa}"
PHP_VERSION="8.3"
NODE_MAJOR="22"

green='\033[0;32m'; red='\033[0;31m'; yellow='\033[1;33m'; nc='\033[0m'
info(){ echo -e "${green}[Nodexa]${nc} $*"; }
warn(){ echo -e "${yellow}[Nodexa]${nc} $*"; }
fail(){ echo -e "${red}[Nodexa]${nc} $*" >&2; exit 1; }

[[ ${EUID} -eq 0 ]] || fail "Kør installeren som root."
export DEBIAN_FRONTEND=noninteractive COMPOSER_ALLOW_SUPERUSER=1

# ---------------------------------------------------------------- checks
. /etc/os-release
case "${ID}:${VERSION_ID}" in
  ubuntu:22.04|ubuntu:24.04|debian:12) ;;
  *) fail "Understøttede systemer: Ubuntu 22.04/24.04 og Debian 12 (fundet: ${PRETTY_NAME})." ;;
esac

if [[ -f "$PANEL_DIR/artisan" ]]; then
  fail "Der er allerede et panel i $PANEL_DIR. Brug 'Update Nodexa Panel' eller 'Migrate from Pterodactyl' i stedet."
fi
if [[ -f /var/www/pterodactyl/artisan && "$PANEL_DIR" != /var/www/pterodactyl ]]; then
  warn "Der ligger allerede et panel i /var/www/pterodactyl."
  warn "Vil du flytte en eksisterende Pterodactyl-installation til Nodexa, så brug 'Migrate from Pterodactyl' i menuen."
fi

ask() { # ask VAR "Prompt" [default] [secret]
  local var="$1" prompt="$2" def="${3:-}" secret="${4:-}" value="${!1:-}"
  [[ -n "$value" ]] && return
  if [[ "${NODEXA_YES:-0}" == 1 ]]; then
    [[ -n "$def" ]] || fail "$var skal sættes, når NODEXA_YES=1."
    printf -v "$var" '%s' "$def"; return
  fi
  while [[ -z "$value" ]]; do
    if [[ -n "$secret" ]]; then read -r -s -p "$prompt: " value; echo; else read -r -p "$prompt${def:+ [$def]}: " value; fi
    value="${value:-$def}"
  done
  printf -v "$var" '%s' "$value"
}

ask NODEXA_DOMAIN "Domæne til panelet (fx panel.example.com)"
ask NODEXA_ADMIN_EMAIL "Admin e-mail"
ask NODEXA_ADMIN_USERNAME "Admin brugernavn" "admin"
ask NODEXA_ADMIN_PASSWORD "Admin adgangskode (mindst 8 tegn)" "" secret
ask NODEXA_TIMEZONE "Tidszone" "Europe/Copenhagen"
ask NODEXA_SSL "Opsæt HTTPS med Let's Encrypt? (1/0)" "1"

[[ "$NODEXA_DOMAIN" =~ ^[A-Za-z0-9.-]+$ ]] || fail "Ugyldigt domæne."
[[ ${#NODEXA_ADMIN_PASSWORD} -ge 8 ]] || fail "Adgangskoden skal være mindst 8 tegn."

DB_PASSWORD="$(head -c 32 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 32)"
SCHEME=$([[ "$NODEXA_SSL" == 1 ]] && echo https || echo http)

# ---------------------------------------------------------------- packages
info "Installerer systempakker..."
apt-get update -y
apt-get install -y ca-certificates curl gnupg lsb-release apt-transport-https software-properties-common \
  tar unzip git cron nginx mariadb-server redis-server

if [[ "$ID" == ubuntu ]]; then
  LC_ALL=C.UTF-8 add-apt-repository -y ppa:ondrej/php
else
  curl -fsSL https://packages.sury.org/php/apt.gpg -o /usr/share/keyrings/sury-php.gpg
  echo "deb [signed-by=/usr/share/keyrings/sury-php.gpg] https://packages.sury.org/php/ ${VERSION_CODENAME} main" > /etc/apt/sources.list.d/sury-php.list
fi

mkdir -p /etc/apt/keyrings
curl -fsSL https://deb.nodesource.com/gpgkey/nodesource-repo.gpg.key | gpg --dearmor --yes -o /etc/apt/keyrings/nodesource.gpg
echo "deb [signed-by=/etc/apt/keyrings/nodesource.gpg] https://deb.nodesource.com/node_${NODE_MAJOR}.x nodistro main" > /etc/apt/sources.list.d/nodesource.list

apt-get update -y
apt-get install -y "php${PHP_VERSION}"-{cli,fpm,common,gd,mysql,mbstring,bcmath,xml,curl,zip,intl,sqlite3,redis} nodejs

if ! command -v composer >/dev/null; then
  info "Installerer Composer..."
  curl -fsSL https://getcomposer.org/installer -o /tmp/composer-setup.php
  php /tmp/composer-setup.php --install-dir=/usr/local/bin --filename=composer
  rm -f /tmp/composer-setup.php
fi
corepack enable >/dev/null 2>&1 || npm install -g yarn

systemctl enable --now mariadb redis-server "php${PHP_VERSION}-fpm" nginx cron

# ---------------------------------------------------------------- database
info "Opretter database..."
mariadb <<SQL
CREATE DATABASE IF NOT EXISTS nodexa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'nodexa'@'127.0.0.1' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER 'nodexa'@'127.0.0.1' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON nodexa.* TO 'nodexa'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

# ---------------------------------------------------------------- code
info "Henter Nodexa fra GitHub ($REPO@$BRANCH)..."
mkdir -p "$(dirname "$PANEL_DIR")"
git clone --branch "$BRANCH" "https://github.com/$REPO.git" "$PANEL_DIR"
cd "$PANEL_DIR"

cat > .env <<ENV
APP_ENV=production
APP_DEBUG=false
APP_KEY=
APP_NAME=Nodexa
APP_URL=${SCHEME}://${NODEXA_DOMAIN}
APP_TIMEZONE=${NODEXA_TIMEZONE}
APP_ENVIRONMENT_ONLY=false
APP_LOCALE=en

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=nodexa
DB_USERNAME=nodexa
DB_PASSWORD=${DB_PASSWORD}

REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

CACHE_DRIVER=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis
SESSION_SECURE_COOKIE=$([[ "$SCHEME" == https ]] && echo true || echo false)

MAIL_MAILER=log
MAIL_FROM_ADDRESS=no-reply@${NODEXA_DOMAIN}
MAIL_FROM_NAME=Nodexa

HASHIDS_SALT=$(head -c 24 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 20)
HASHIDS_LENGTH=8
ENV
chmod 0640 .env

info "Installerer PHP-afhængigheder..."
composer install --no-dev --optimize-autoloader --no-interaction
php artisan key:generate --force

info "Opretter tabeller og standard-eggs..."
php artisan migrate --seed --force

info "Opretter admin-bruger..."
php artisan nodexa:user:make --email="$NODEXA_ADMIN_EMAIL" --username="$NODEXA_ADMIN_USERNAME" \
  --name-first="Admin" --name-last="Nodexa" --password="$NODEXA_ADMIN_PASSWORD" --admin=1

info "Bygger frontend (det kan tage et par minutter)..."
yarn install --frozen-lockfile || yarn install
yarn build:production

chown -R www-data:www-data "$PANEL_DIR"
php artisan optimize:clear
php artisan config:cache

# ---------------------------------------------------------------- services
info "Opsætter kø-worker og scheduler..."
cat > /etc/systemd/system/nodexa-queue.service <<UNIT
[Unit]
Description=Nodexa queue worker
After=redis-server.service mariadb.service

[Service]
User=www-data
Group=www-data
Restart=always
ExecStart=/usr/bin/php ${PANEL_DIR}/artisan queue:work --queue=high,standard,low --sleep=3 --tries=3
StartLimitInterval=180
StartLimitBurst=30
RestartSec=5s

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable --now nodexa-queue.service

echo "* * * * * www-data php ${PANEL_DIR}/artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/nodexa
chmod 0644 /etc/cron.d/nodexa

# ---------------------------------------------------------------- nginx
info "Opsætter Nginx..."
cat > /etc/nginx/sites-available/nodexa.conf <<NGINX
server {
    listen 80;
    server_name ${NODEXA_DOMAIN};
    root ${PANEL_DIR}/public;
    index index.php;

    client_max_body_size 100m;
    client_body_timeout 120s;
    sendfile off;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        fastcgi_split_path_info ^(.+\.php)(/.+)\$;
        fastcgi_pass unix:/run/php/php${PHP_VERSION}-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param PHP_VALUE "upload_max_filesize = 100M \n post_max_size=100M";
        fastcgi_param SCRIPT_FILENAME \$document_root\$fastcgi_script_name;
        fastcgi_param HTTP_PROXY "";
        fastcgi_intercept_errors off;
        fastcgi_buffer_size 16k;
        fastcgi_buffers 4 16k;
        fastcgi_connect_timeout 300;
        fastcgi_send_timeout 300;
        fastcgi_read_timeout 300;
    }

    location ~ /\.ht {
        deny all;
    }
}
NGINX
rm -f /etc/nginx/sites-enabled/default
ln -sf /etc/nginx/sites-available/nodexa.conf /etc/nginx/sites-enabled/nodexa.conf
nginx -t
systemctl reload nginx

if [[ "$NODEXA_SSL" == 1 ]]; then
  info "Opsætter HTTPS..."
  apt-get install -y certbot python3-certbot-nginx
  if ! certbot --nginx --non-interactive --agree-tos --redirect -m "$NODEXA_ADMIN_EMAIL" -d "$NODEXA_DOMAIN"; then
    warn "HTTPS kunne ikke sættes op. Tjek at $NODEXA_DOMAIN peger på denne server, og kør: certbot --nginx -d $NODEXA_DOMAIN"
  fi
fi

# ---------------------------------------------------------------- update center
mkdir -p /etc/nodexa
echo "$PANEL_DIR" > /etc/nodexa/panel-dir
if [[ -f installers/setup_update_service.sh ]]; then
  NODEXA_PANEL_DIR="$PANEL_DIR" bash installers/setup_update_service.sh || warn "Update Center-tjenesten kunne ikke sættes op."
fi

echo
info "Nodexa $(cat NODEXA_VERSION) er installeret."
info "Panel:  ${SCHEME}://${NODEXA_DOMAIN}"
info "Login:  ${NODEXA_ADMIN_EMAIL}"
info "Næste trin: tilføj en node under Admin → Nodes, og installer Nodexa Engine på den."
