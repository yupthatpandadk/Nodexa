#!/usr/bin/env bash
# Flytter panelet til et nyt domæne: APP_URL, Nginx server_name, SSL og en påmindelse om noderne.
# (installers/single_domain.sh er den særlige NordicNode-variant med Storefront på samme domæne.)
set -Eeuo pipefail

log(){ echo -e "\033[0;32m[Nodexa]\033[0m $*"; }
warn(){ echo -e "\033[1;33m[Nodexa]\033[0m $*"; }
die(){ echo -e "\033[0;31m[Nodexa]\033[0m $*" >&2; exit 1; }

[[ ${EUID} -eq 0 ]] || die "Kør som root."

PANEL_DIR="${NODEXA_PANEL_DIR:-}"
if [[ -z "$PANEL_DIR" ]]; then
    for d in "$(head -n1 /etc/nodexa/panel-dir 2>/dev/null || true)" /var/www/nodexa /var/www/pterodactyl; do
        [[ -n "$d" && -f "$d/artisan" ]] && { PANEL_DIR="$d"; break; }
    done
fi
[[ -f "$PANEL_DIR/.env" ]] || die "Fandt ikke panelet. Sæt NODEXA_PANEL_DIR=/sti/til/panel."
cd "$PANEL_DIR"

CURRENT_URL="$(grep -E '^APP_URL=' .env | tail -n1 | cut -d= -f2- | tr -d "\"'")"
CURRENT_HOST="$(printf '%s' "$CURRENT_URL" | sed -E 's#^https?://##; s#/.*$##')"
echo "Nuværende panel-adresse: ${CURRENT_URL:-ukendt}"

read -rp "Nyt domæne (fx panel.example.com): " NEW_HOST
NEW_HOST="$(printf '%s' "$NEW_HOST" | tr '[:upper:]' '[:lower:]' | sed -E 's#^https?://##; s#/.*$##')"
[[ "$NEW_HOST" =~ ^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$ ]] || die "Ugyldigt domæne."
[[ "$NEW_HOST" != "$CURRENT_HOST" ]] || die "Panelet bruger allerede $NEW_HOST."

read -rp "Brug HTTPS/Let's Encrypt? [Y/n]: " USE_SSL
USE_SSL="${USE_SSL:-Y}"
LE_EMAIL=""
if [[ "$USE_SSL" =~ ^[Yy]$ ]]; then
    read -rp "E-mail til Let's Encrypt: " LE_EMAIL
    [[ "$LE_EMAIL" == *@*.* ]] || die "Ugyldig e-mail."
    SCHEME="https"
else
    SCHEME="http"
fi
NEW_URL="${SCHEME}://${NEW_HOST}"

echo
echo "Panelet flyttes fra ${CURRENT_URL:-?} til ${NEW_URL}."
echo "DNS for ${NEW_HOST} skal allerede pege på denne server."
read -rp "Fortsæt? [y/N]: " ok
[[ "$ok" =~ ^[Yy]$ ]] || die "Afbrudt."

STAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP="/root/nodexa-switch-domain-${STAMP}"
mkdir -p "$BACKUP"; chmod 700 "$BACKUP"
cp -a .env "$BACKUP/.env"

# Find the panel's vhost: the one that serves this panel's public folder.
VHOST=""
for f in /etc/nginx/sites-available/nodexa.conf /etc/nginx/sites-available/pterodactyl.conf /etc/nginx/sites-available/*; do
    [[ -f "$f" ]] && grep -q "root ${PANEL_DIR}/public" "$f" && { VHOST="$f"; break; }
done
[[ -n "$VHOST" ]] && cp -a "$VHOST" "$BACKUP/$(basename "$VHOST")"
log "Backup gemt i $BACKUP"

log "Opdaterer APP_URL..."
sed -i -E "s#^APP_URL=.*#APP_URL=${NEW_URL}#" .env
if grep -qE '^SESSION_DOMAIN=' .env && [[ -n "$CURRENT_HOST" ]]; then
    sed -i -E "s#^SESSION_DOMAIN=.*${CURRENT_HOST//./\\.}.*#SESSION_DOMAIN=${NEW_HOST}#" .env
fi

if [[ -n "$VHOST" ]]; then
    log "Opdaterer Nginx ($VHOST)..."
    if [[ -n "$CURRENT_HOST" ]]; then
        sed -i "s/\b${CURRENT_HOST//./\\.}\b/${NEW_HOST}/g" "$VHOST"
    fi
    if [[ "$SCHEME" == "https" ]]; then
        # Point at the new certificate, which certbot creates below.
        sed -i -E "s#/etc/letsencrypt/live/[^/]+/#/etc/letsencrypt/live/${NEW_HOST}/#g" "$VHOST"
    fi
else
    warn "Fandt ingen Nginx-fil med root ${PANEL_DIR}/public. Ret server_name manuelt."
fi

if [[ "$SCHEME" == "https" ]]; then
    command -v certbot >/dev/null 2>&1 || apt-get install -y certbot python3-certbot-nginx
    systemctl stop nginx
    certbot certonly --standalone --non-interactive --agree-tos --no-eff-email \
        --email "$LE_EMAIL" -d "$NEW_HOST" || { systemctl start nginx; die "Certbot fejlede. Backup ligger i $BACKUP."; }
    systemctl start nginx
fi

if ! nginx -t; then
    [[ -n "$VHOST" ]] && cp -a "$BACKUP/$(basename "$VHOST")" "$VHOST"
    cp -a "$BACKUP/.env" .env
    die "Nginx-opsætningen var ugyldig, ændringerne er rullet tilbage."
fi
systemctl reload nginx

log "Rydder cache..."
php artisan optimize:clear >/dev/null
php artisan config:cache >/dev/null
chown -R www-data:www-data "$PANEL_DIR/bootstrap/cache" "$PANEL_DIR/storage" 2>/dev/null || true

for cfg in /etc/nodexa/config.yml /etc/pterodactyl/config.yml; do
    if [[ -f "$cfg" ]]; then
        cp -a "$cfg" "$BACKUP/$(basename "$(dirname "$cfg")")-config.yml"
        sed -i -E "s#^remote: .*#remote: ${NEW_URL}#" "$cfg"
        if [[ -n "$CURRENT_URL" ]]; then sed -i "s#${CURRENT_URL}#${NEW_URL}#g" "$cfg"; fi
        log "Opdaterede $cfg på denne server."
        systemctl restart nodexa-engine 2>/dev/null || systemctl restart wings 2>/dev/null || true
    fi
done

log "Færdig. Panelet kører nu på ${NEW_URL}"
warn "Har du noder på andre servere, så sæt 'remote: ${NEW_URL}' i deres config.yml og genstart Engine/Wings."
