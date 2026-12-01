#!/usr/bin/env bash
set -Eeuo pipefail

# Nodexa: self-hosted ntfy push server for instant NordicNode app notifications.
# Installs ntfy, a dedicated Nginx vhost (+ Let's Encrypt), a publishing token,
# and writes NODEXA_PUSH_URL / NODEXA_PUSH_TOKEN to the panel's .env.
# Re-running is safe: existing config, user and token are reused.

log(){ printf '\033[1;32m[Nodexa Push]\033[0m %s\n' "$*"; }
warn(){ printf '\033[1;33m[Nodexa Push]\033[0m %s\n' "$*"; }
die(){ printf '\033[1;31m[Nodexa Push]\033[0m %s\n' "$*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || die "Kør som root."
export DEBIAN_FRONTEND=noninteractive
PANEL_DIR="${NODEXA_PANEL_DIR:-/var/www/pterodactyl}"
[[ -f "$PANEL_DIR/.env" ]] || die "Fandt ikke $PANEL_DIR/.env. Sæt NODEXA_PANEL_DIR, hvis panelet ligger et andet sted."
command -v nginx >/dev/null || die "Nginx er ikke installeret."

FQDN="${NODEXA_PUSH_DOMAIN:-}"
if [[ -z "$FQDN" ]]; then
    read -rp "Domæne til push-serveren [push.nordicnode.org]: " FQDN
    FQDN="${FQDN:-push.nordicnode.org}"
fi
FQDN="$(printf '%s' "$FQDN" | tr '[:upper:]' '[:lower:]')"
[[ "$FQDN" =~ ^[a-z0-9.-]+\.[a-z]{2,}$ ]] || die "Ugyldigt domæne."
case "$FQDN" in nordicnode.org|www.nordicnode.org|panel.nordicnode.org) die "Push-serveren skal have sit eget subdomæne, fx push.nordicnode.org." ;; esac

LE_EMAIL="${NODEXA_PUSH_EMAIL:-}"
if [[ -z "$LE_EMAIL" ]]; then
    read -rp "E-mail til Let's Encrypt: " LE_EMAIL
fi
[[ "$LE_EMAIL" == *@*.* ]] || die "Ugyldig e-mail."

log "Tjekker at $FQDN peger på denne server..."
SERVER_IP="$(curl -4 -fsS --max-time 5 https://api.ipify.org 2>/dev/null || true)"
DNS_IP="$(getent ahostsv4 "$FQDN" 2>/dev/null | awk 'NR==1{print $1}')"
if [[ -z "$DNS_IP" ]]; then
    die "$FQDN findes ikke i DNS endnu. Opret en A-record til ${SERVER_IP:-serverens IP} og kør igen."
elif [[ -n "$SERVER_IP" && "$DNS_IP" != "$SERVER_IP" ]]; then
    warn "$FQDN peger på $DNS_IP, men serveren ser ud til at være $SERVER_IP (fint hvis du bruger en proxy)."
fi

log "Installerer ntfy fra den officielle pakke-kilde (archive.ntfy.sh)..."
apt-get install -y curl ca-certificates >/dev/null
ARCH="$(dpkg --print-architecture)"
# The old archive.heckel.io repository has been retired; remove any leftovers.
rm -f /etc/apt/sources.list.d/archive.heckel.io.list /etc/apt/keyrings/archive.heckel.io.gpg
install -d -m 0755 /etc/apt/keyrings
if curl -fsSL -o /etc/apt/keyrings/ntfy.gpg https://archive.ntfy.sh/apt/keyring.gpg; then
    echo "deb [arch=$ARCH signed-by=/etc/apt/keyrings/ntfy.gpg] https://archive.ntfy.sh/apt stable main" > /etc/apt/sources.list.d/ntfy.list
    apt-get update -y >/dev/null || true
    apt-get install -y ntfy >/dev/null || warn "Installation fra pakke-kilden fejlede, prøver GitHub..."
else
    warn "Kunne ikke hente nøglen fra archive.ntfy.sh, prøver GitHub..."
    rm -f /etc/apt/keyrings/ntfy.gpg /etc/apt/sources.list.d/ntfy.list
fi
if ! command -v ntfy >/dev/null; then
    DEB_URL="$(curl -fsSL https://api.github.com/repos/binwiederhier/ntfy/releases/latest \
        | grep -oE "https://[^\"]+_linux_${ARCH}\.deb" | head -1 || true)"
    [[ -n "$DEB_URL" ]] || die "Kunne ikke finde ntfy til $ARCH. Tjek serverens internet/DNS (fx: ping github.com)."
    TMP_DEB="$(mktemp --suffix=.deb)"
    curl -fsSL -o "$TMP_DEB" "$DEB_URL" || die "Kunne ikke hente $DEB_URL"
    apt-get install -y "$TMP_DEB" >/dev/null || die "ntfy-pakken kunne ikke installeres."
    rm -f "$TMP_DEB"
fi
command -v ntfy >/dev/null || die "ntfy blev ikke installeret."

log "Skriver /etc/ntfy/server.yml..."
install -d -o ntfy -g ntfy /var/lib/ntfy /var/cache/ntfy 2>/dev/null || install -d /var/lib/ntfy /var/cache/ntfy
[[ -f /etc/ntfy/server.yml && ! -f /etc/ntfy/server.yml.nodexa-orig ]] && cp /etc/ntfy/server.yml /etc/ntfy/server.yml.nodexa-orig
cat > /etc/ntfy/server.yml <<YAML
# Managed by Nodexa (installers/ntfy.sh)
base-url: "https://$FQDN"
listen-http: "127.0.0.1:2586"
behind-proxy: true
cache-file: "/var/cache/ntfy/cache.db"
cache-duration: "12h"
auth-file: "/var/lib/ntfy/user.db"
# Only Nodexa may publish. Phones may only read their own secret nn-* topic.
auth-default-access: "deny-all"
keepalive-interval: "45s"
visitor-subscription-limit: 30
YAML
chown -R ntfy:ntfy /var/lib/ntfy /var/cache/ntfy 2>/dev/null || true
systemctl enable ntfy >/dev/null 2>&1 || true
systemctl restart ntfy
sleep 2
systemctl is-active --quiet ntfy || die "ntfy kunne ikke starte. Se: journalctl -u ntfy"

log "Opretter publicerings-bruger og adgang..."
if ! ntfy user list 2>/dev/null | grep -q "user nodexa"; then
    NTFY_PASSWORD="$(head -c 48 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 32)" ntfy user add --role=admin nodexa >/dev/null
fi
ntfy access everyone 'nn-*' read-only >/dev/null
chown ntfy:ntfy /var/lib/ntfy/user.db 2>/dev/null || true

ENV="$PANEL_DIR/.env"
TOKEN="$(grep -E '^NODEXA_PUSH_TOKEN=' "$ENV" | tail -1 | cut -d= -f2- | tr -d '"' || true)"
if [[ -z "$TOKEN" ]] || ! ntfy token list nodexa 2>/dev/null | grep -q "$TOKEN"; then
    TOKEN="$(ntfy token add --label=nodexa-panel nodexa 2>&1 | grep -oE 'tk_[A-Za-z0-9]+' | head -1)"
fi
[[ "$TOKEN" == tk_* ]] || die "Kunne ikke oprette ntfy-token."

log "Opsætter Nginx for $FQDN..."
CONF=/etc/nginx/sites-available/nodexa-push.conf
cat > "$CONF" <<NGINX
server {
    listen 80;
    listen [::]:80;
    server_name $FQDN;

    location / {
        proxy_pass http://127.0.0.1:2586;
        proxy_http_version 1.1;
        proxy_buffering off;
        proxy_request_buffering off;
        proxy_redirect off;
        proxy_set_header Host \$http_host;
        proxy_set_header X-Real-IP \$remote_addr;
        proxy_set_header X-Forwarded-For \$proxy_add_x_forwarded_for;
        proxy_set_header X-Forwarded-Proto \$scheme;
        proxy_set_header Upgrade \$http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_connect_timeout 3m;
        proxy_send_timeout 3m;
        proxy_read_timeout 3m;
        client_max_body_size 1m;
    }
}
NGINX
ln -sfn "$CONF" /etc/nginx/sites-enabled/nodexa-push.conf
if ! nginx -t >/dev/null 2>&1; then
    rm -f /etc/nginx/sites-enabled/nodexa-push.conf
    die "Nginx-konfigurationen fejlede. Push-vhost blev fjernet igen."
fi
systemctl reload nginx

log "Opretter SSL-certifikat..."
apt-get install -y certbot python3-certbot-nginx >/dev/null
certbot --nginx --redirect --non-interactive --agree-tos --no-eff-email --email "$LE_EMAIL" -d "$FQDN" \
    || die "SSL kunne ikke oprettes. Tjek at $FQDN peger på serveren, og at port 80/443 er åbne."
nginx -t >/dev/null && systemctl reload nginx

log "Gemmer indstillinger i panelets .env..."
set_env() {
    if grep -qE "^$1=" "$ENV"; then sed -i "s|^$1=.*|$1=$2|" "$ENV"; else printf '\n%s=%s\n' "$1" "$2" >> "$ENV"; fi
}
set_env NODEXA_PUSH_URL "https://$FQDN"
set_env NODEXA_PUSH_TOKEN "$TOKEN"
cd "$PANEL_DIR"
php artisan config:clear >/dev/null 2>&1 || true
for fpm in php8.2-fpm php8.3-fpm php8.4-fpm; do systemctl is-active --quiet "$fpm" && systemctl reload "$fpm" || true; done

log "Tester push..."
CODE="$(curl -s -o /dev/null -w '%{http_code}' -H "Authorization: Bearer $TOKEN" -d test "https://$FQDN/nn-selftest")"
[[ "$CODE" == "200" ]] && log "Push-serveren virker: https://$FQDN" || warn "Testbesked gav HTTP $CODE. Se: journalctl -u ntfy"
log "Færdig. Log ud og ind i NordicNode-appen for at få øjeblikkelige notifikationer."
