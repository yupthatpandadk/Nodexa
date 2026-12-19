#!/usr/bin/env bash
# Fjerner Nodexa Engine (og evt. Pterodactyl Wings) fra noden.
# Server-data og konfiguration bliver liggende, medmindre du selv vælger at slette dem.
set -Eeuo pipefail

log(){ echo -e "\033[0;32m[Nodexa]\033[0m $*"; }
warn(){ echo -e "\033[1;33m[Nodexa]\033[0m $*"; }
die(){ echo -e "\033[0;31m[Nodexa]\033[0m $*" >&2; exit 1; }

[[ ${EUID} -eq 0 ]] || die "Kør som root."

HAS_ENGINE=0; HAS_WINGS=0
[[ -x /usr/local/bin/nodexa-engine || -f /etc/systemd/system/nodexa-engine.service ]] && HAS_ENGINE=1
[[ -x /usr/local/bin/wings || -f /etc/systemd/system/wings.service ]] && HAS_WINGS=1
[[ "$HAS_ENGINE" == "1" || "$HAS_WINGS" == "1" ]] || { warn "Hverken Nodexa Engine eller Wings er installeret."; exit 0; }

echo "Dette stopper noden. Kundernes servere går offline, indtil en daemon kører igen."
[[ "$HAS_ENGINE" == "1" ]] && echo " - Nodexa Engine fjernes."
[[ "$HAS_WINGS" == "1" ]] && echo " - Pterodactyl Wings fjernes."
read -rp "Skriv FJERN for at fortsætte: " confirm
[[ "$confirm" == "FJERN" ]] || die "Afbrudt."

if [[ "$HAS_ENGINE" == "1" ]]; then
    log "Fjerner Nodexa Engine..."
    systemctl disable --now nodexa-engine >/dev/null 2>&1 || true
    rm -f /etc/systemd/system/nodexa-engine.service /usr/local/bin/nodexa-engine \
          /usr/local/sbin/nodexa-engine-update /var/log/nodexa-engine-update.log
    rm -rf /opt/nodexa-engine
fi
if [[ "$HAS_WINGS" == "1" ]]; then
    log "Fjerner Wings..."
    systemctl disable --now wings >/dev/null 2>&1 || true
    rm -f /etc/systemd/system/wings.service /usr/local/bin/wings
fi
systemctl daemon-reload

echo
read -rp "Stop og slet også alle server-containere på noden? [y/N]: " containers
if [[ "$containers" =~ ^[Yy]$ ]] && command -v docker >/dev/null 2>&1; then
    ids="$(docker ps -aq --filter 'label=Service=Pterodactyl')"
    [[ -n "$ids" ]] && docker rm -f $ids >/dev/null
    docker network rm pterodactyl_nw >/dev/null 2>&1 || true
    log "Server-containere er fjernet."
fi

echo
warn "Server-filerne i /var/lib/pterodactyl er IKKE slettet."
read -rp "Slet ALLE server-filer, backups og konfiguration permanent? Skriv SLET ALT for at bekræfte: " wipe
if [[ "$wipe" == "SLET ALT" ]]; then
    rm -rf /var/lib/pterodactyl /etc/nodexa /etc/pterodactyl /var/log/pterodactyl /tmp/pterodactyl
    log "Alle data på noden er slettet."
else
    log "Data og konfiguration er bevaret (/var/lib/pterodactyl, /etc/nodexa, /etc/pterodactyl)."
fi
