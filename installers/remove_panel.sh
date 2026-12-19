#!/usr/bin/env bash
# Fjerner Nodexa-panelet fra serveren. Tager altid en backup af database og .env først.
# Game-servere på noderne røres ikke.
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
[[ -f "$PANEL_DIR/artisan" ]] || die "Fandt intet panel. Sæt NODEXA_PANEL_DIR=/sti/til/panel."
case "$PANEL_DIR" in /|/var|/var/www|/root|/home|/etc|/usr) die "Afviser at slette $PANEL_DIR." ;; esac

env_get() { grep -E "^$1=" "$PANEL_DIR/.env" 2>/dev/null | tail -n1 | cut -d= -f2- | sed -E 's/^"(.*)"$/\1/; s/^'"'"'(.*)'"'"'$/\1/'; }
DB_HOST="$(env_get DB_HOST)"; DB_PORT="$(env_get DB_PORT)"; DB_NAME="$(env_get DB_DATABASE)"
DB_USER="$(env_get DB_USERNAME)"; DB_PASS="$(env_get DB_PASSWORD)"
APP_URL="$(env_get APP_URL)"

echo
warn "Dette fjerner panelet i $PANEL_DIR (${APP_URL:-ukendt adresse})."
warn "Kunder, servere, betalinger og indstillinger forsvinder fra panelet."
echo "Game-servere på noderne bliver liggende og kan kobles på igen med en backup."
echo
read -rp "Skriv FJERN for at fortsætte: " confirm
[[ "$confirm" == "FJERN" ]] || die "Afbrudt."

STAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP="/var/backups/nodexa-removed/${STAMP}"
mkdir -p "$BACKUP"; chmod 700 "$BACKUP"
cp -a "$PANEL_DIR/.env" "$BACKUP/.env"
if [[ -n "$DB_NAME" ]] && command -v mysqldump >/dev/null 2>&1; then
    log "Tager backup af databasen $DB_NAME..."
    MYSQL_PWD="$DB_PASS" mysqldump -h "${DB_HOST:-127.0.0.1}" -P "${DB_PORT:-3306}" -u "$DB_USER" \
        --single-transaction --routines --triggers "$DB_NAME" | gzip > "$BACKUP/database.sql.gz" \
        || die "Database-backup fejlede. Intet er slettet."
fi
log "Backup gemt i $BACKUP"

log "Stopper tjenester..."
for unit in nodexa-queue pteroq nodexa-update.path nodexa-update nodexa-discord; do
    systemctl disable --now "$unit" 2>/dev/null || true
done
rm -f /etc/systemd/system/nodexa-queue.service /etc/systemd/system/pteroq.service \
      /etc/systemd/system/nodexa-update.service /etc/systemd/system/nodexa-update.path \
      /etc/sudoers.d/nodexa-update
systemctl daemon-reload
rm -f /etc/cron.d/nodexa
if crontab -l -u www-data >/dev/null 2>&1; then
    crontab -l -u www-data | grep -v "$PANEL_DIR/artisan" | crontab -u www-data - || true
fi
if crontab -l >/dev/null 2>&1; then
    crontab -l | grep -v "$PANEL_DIR/artisan" | crontab - || true
fi

log "Fjerner Nginx-opsætning..."
for f in /etc/nginx/sites-available/*; do
    [[ -f "$f" ]] && grep -q "root ${PANEL_DIR}/public" "$f" || continue
    cp -a "$f" "$BACKUP/"
    rm -f "/etc/nginx/sites-enabled/$(basename "$f")" "$f"
done
if nginx -t 2>/dev/null; then systemctl reload nginx; else warn "nginx -t fejlede; tjek Nginx-opsætningen."; fi

log "Sletter $PANEL_DIR..."
rm -rf "$PANEL_DIR"
rm -f /etc/nodexa/panel-dir

if [[ -n "$DB_NAME" ]]; then
    read -rp "Slet også databasen '$DB_NAME' og brugeren '$DB_USER'? (backup er taget) [y/N]: " dropdb
    if [[ "$dropdb" =~ ^[Yy]$ ]]; then
        [[ "$DB_NAME" =~ ^[A-Za-z0-9_]+$ && "$DB_USER" =~ ^[A-Za-z0-9_]+$ ]] || die "Uventet database-/brugernavn; slet dem manuelt."
        mariadb --protocol=socket -u root -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`; DROP USER IF EXISTS '${DB_USER}'@'127.0.0.1'; DROP USER IF EXISTS '${DB_USER}'@'localhost'; FLUSH PRIVILEGES;" \
            || warn "Kunne ikke slette databasen automatisk."
    fi
fi

log "Panelet er fjernet. Backup: $BACKUP"
echo "PHP, MariaDB, Redis og Nginx er ikke afinstalleret, da andre ting kan bruge dem."
