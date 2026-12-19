#!/usr/bin/env bash
# Fjerner phpMyAdmin, som installers/phpmyadmin.sh satte op. Panelets database røres ikke.
set -Eeuo pipefail

log(){ echo -e "\033[0;32m[Nodexa]\033[0m $*"; }
warn(){ echo -e "\033[1;33m[Nodexa]\033[0m $*"; }
die(){ echo -e "\033[0;31m[Nodexa]\033[0m $*" >&2; exit 1; }

[[ ${EUID} -eq 0 ]] || die "Kør som root."

PMA_DIR="/var/www/phpmyadmin"
CONF="/etc/nginx/sites-available/nodexa-phpmyadmin.conf"

if [[ ! -d "$PMA_DIR" && ! -e "$CONF" ]]; then
    warn "phpMyAdmin ser ikke ud til at være installeret."
    exit 0
fi

FQDN="$(grep -m1 -oP 'server_name\s+\K[^ ;]+' "$CONF" 2>/dev/null || true)"
echo "Dette fjerner phpMyAdmin${FQDN:+ på $FQDN}. Panelets database og data røres ikke."
read -rp "Fortsæt? [y/N]: " ok
[[ "$ok" =~ ^[Yy]$ ]] || die "Afbrudt."

log "Fjerner Nginx-opsætning..."
rm -f /etc/nginx/sites-enabled/nodexa-phpmyadmin.conf "$CONF" \
      /etc/nginx/sites-enabled/phpmyadmin.conf /etc/nginx/sites-available/phpmyadmin.conf
if nginx -t 2>/dev/null; then systemctl reload nginx; else warn "nginx -t fejlede; tjek Nginx-opsætningen."; fi

log "Fjerner $PMA_DIR..."
rm -rf "$PMA_DIR"

if [[ -n "$FQDN" ]] && command -v certbot >/dev/null 2>&1 && [[ -d "/etc/letsencrypt/live/$FQDN" ]]; then
    read -rp "Slet også SSL-certifikatet for $FQDN? [y/N]: " cert
    [[ "$cert" =~ ^[Yy]$ ]] && certbot delete --cert-name "$FQDN" --non-interactive || true
fi

read -rp "SQL admin-bruger der blev oprettet til phpMyAdmin (tom = behold): " SQL_USER
if [[ -n "$SQL_USER" ]]; then
    [[ "$SQL_USER" =~ ^[A-Za-z0-9_]{1,32}$ ]] || die "Ugyldigt brugernavn."
    [[ "$SQL_USER" != "root" && "$SQL_USER" != "nodexa" && "$SQL_USER" != "pterodactyl" ]] \
        || die "Panelets egen databasebruger må ikke slettes her."
    mariadb --protocol=socket -u root -e "DROP USER IF EXISTS '${SQL_USER}'@'localhost'; FLUSH PRIVILEGES;"
    log "SQL-brugeren $SQL_USER er slettet."
fi

log "phpMyAdmin er fjernet."
