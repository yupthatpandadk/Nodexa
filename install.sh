#!/usr/bin/env bash
set -Eeuo pipefail

REPO="yupthatpandadk/Nodexa"
BRANCH="main"
RAW="https://raw.githubusercontent.com/${REPO}/${BRANCH}"
# Panel folder: env > /etc/nodexa/panel-dir > /var/www/nodexa > /var/www/pterodactyl (older installs).
detect_panel_dir() {
  if [[ -n "${NODEXA_PANEL_DIR:-}" ]]; then echo "$NODEXA_PANEL_DIR"; return; fi
  if [[ -s /etc/nodexa/panel-dir ]]; then head -n1 /etc/nodexa/panel-dir; return; fi
  if [[ -f /var/www/nodexa/artisan ]]; then echo /var/www/nodexa; return; fi
  if [[ -f /var/www/pterodactyl/artisan ]]; then echo /var/www/pterodactyl; return; fi
  echo /var/www/nodexa
}
PANEL_DIR="$(detect_panel_dir)"
export NODEXA_PANEL_DIR="$PANEL_DIR"

green='\033[0;32m'; red='\033[0;31m'; yellow='\033[1;33m'; cyan='\033[0;36m'; nc='\033[0m'
info(){ echo -e "${green}[Nodexa]${nc} $*"; }
warn(){ echo -e "${yellow}[Nodexa]${nc} $*"; }
fail(){ echo -e "${red}[Nodexa]${nc} $*" >&2; exit 1; }
pause(){ echo; read -r -p "Tryk Enter for at fortsætte..." _; }

[[ ${EUID} -eq 0 ]] || fail "Kør installeren som root."

run_remote() {
  local script="$1"; shift || true
  local url="$RAW/installers/$script"
  info "Henter $script..."
  local tmp
  tmp="$(mktemp)"
  if ! curl -fsSL "$url" -o "$tmp"; then
    rm -f "$tmp"
    fail "Kunne ikke hente $url. Installer-modulet er muligvis ikke lagt på GitHub endnu."
  fi
  local rc=0
  bash "$tmp" "$@" || rc=$?
  rm -f "$tmp"
  return "$rc"
}

update_panel() {
  [[ -d "$PANEL_DIR" ]] || fail "Panel-mappen findes ikke: $PANEL_DIR"
  cd "$PANEL_DIR"
  command -v git >/dev/null || fail "git er ikke installeret."
  [[ -d .git ]] || fail "$PANEL_DIR er ikke et Git repository."

  info "Opretter lokal backup..."
  mkdir -p storage/nodexa-backups
  tar --exclude='./storage/nodexa-backups' --exclude='./.git' -czf "storage/nodexa-backups/update-$(date +%Y%m%d-%H%M%S).tar.gz" . || true

  # Never leave Nodexa stuck in Laravel maintenance mode if a later update
  # step fails. set -e aborts on errors, so an EXIT fallback is required after
  # artisan down.
  local panel_was_put_down=0
  restore_panel_on_exit() {
    local rc=$?
    trap - EXIT
    if [[ "${panel_was_put_down:-0}" -eq 1 ]]; then
      cd "$PANEL_DIR" 2>/dev/null || true
      php artisan up 2>/dev/null || true
    fi
    exit "$rc"
  }

  php artisan down 2>/dev/null || true
  panel_was_put_down=1
  trap restore_panel_on_exit EXIT

  # The panel may be owned by www-data but this recovery script runs as root.
  # Trust this exact checkout only, without changing global Git config.
  if git -c "safe.directory=$PANEL_DIR" remote get-url origin >/dev/null 2>&1; then
    git -c "safe.directory=$PANEL_DIR" remote set-url origin "https://github.com/$REPO.git"
  else
    git -c "safe.directory=$PANEL_DIR" remote add origin "https://github.com/$REPO.git"
  fi

  info "Henter Nodexa main..."
  git -c "safe.directory=$PANEL_DIR" fetch origin "$BRANCH"
  git -c "safe.directory=$PANEL_DIR" reset --hard "origin/$BRANCH"

  if command -v composer >/dev/null && [[ -f composer.json ]]; then
    composer install --no-dev --optimize-autoloader --no-interaction
  fi

  # New routes/views must never run against stale Laravel caches, even if a
  # later migration or frontend build fails and the EXIT trap brings the panel
  # back online.
  php artisan optimize:clear || true

  # Migrate the database before running the potentially long frontend build.
  # Otherwise a failed Node/Yarn build can leave new PHP routes using tables
  # that do not exist yet, resulting in HTTP 500 (for example /cart).
  info "Opdaterer Nodexa database..."
  php artisan migrate --force

  # Frontend source changes are not visible until the production bundle is rebuilt.
  if [[ -f package.json ]]; then
    info "Bygger Nodexa frontend..."
    if command -v corepack >/dev/null 2>&1; then
      corepack enable >/dev/null 2>&1 || true
    fi
    if command -v yarn >/dev/null 2>&1; then
      yarn install --frozen-lockfile || yarn install
      if ! yarn build:production; then
        if ! yarn production; then
          yarn build
        fi
      fi
    elif command -v npm >/dev/null 2>&1; then
      if [[ -f package-lock.json ]]; then npm ci; else npm install; fi
      if ! npm run build:production; then
        if ! npm run production; then
          npm run build
        fi
      fi
    else
      fail "Node/Yarn/NPM mangler. Frontend kan derfor ikke bygges."
    fi
  fi

  # NordicNode uses one public domain for Storefront, Client Area and the
  # Pterodactyl UI. This system-level migration also updates Wings origins,
  # which requires the root privileges this installer already runs with.
  if [[ -f installers/single_domain.sh ]]; then
    NODEXA_PANEL_DIR="$PANEL_DIR" bash installers/single_domain.sh
  fi

  php artisan optimize:clear || true
  chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

  # Install the fixed, least-privilege systemd launch path during the required
  # first root CLI update. Later web updates only trigger this one unit.
  if [[ -d /run/systemd/system && -f installers/setup_update_service.sh ]]; then
    info "Konfigurerer sikker opdatering via Update Center..."
    NODEXA_PANEL_DIR="$PANEL_DIR" bash installers/setup_update_service.sh
  else
    warn "Systemd ikke tilgængelig: fremtidige opdateringer skal køres via SSH."
  fi

  php artisan up 2>/dev/null || true
  panel_was_put_down=0
  trap - EXIT

  # Refresh PHP OPcache as well as Nginx. Otherwise an old controller may
  # continue to launch updates using www-data after the new files are installed.
  for fpm in php8.2-fpm php8.3-fpm php8.4-fpm php8.5-fpm; do
    if systemctl is-active --quiet "${fpm}.service"; then
      info "Genindlæser ${fpm} for at aktivere ny PHP-kode..."
      systemctl reload-or-restart "${fpm}.service"
    fi
  done
  systemctl restart pteroq 2>/dev/null || true
  systemctl restart nginx 2>/dev/null || true
  info "Nodexa Panel er opdateret."
}

banner() {
  clear
  echo -e "${cyan}"
  echo "  _   _           _                 "
  echo " | \ | | ___   __| | _____  ____ _ "
  echo " |  \| |/ _ \ / _\` |/ _ \ \/ / _\` |"
  echo " | |\  | (_) | (_| |  __/>  < (_| |"
  echo " |_| \_|\___/ \__,_|\___/_/\_\__,_|"
  echo -e "${nc}"
  echo "        Nodexa Installer"
  echo "======================================"
}

menu() {
  while true; do
    banner
    echo "  1) Install Nodexa Panel"
    echo "  2) Install Nodexa Engine (node)"
    echo "  3) Install PHPMyAdmin"
    echo "  4) Update Nodexa Panel"
    echo "  5) Update Nodexa Engine"
    echo "  6) Repair Nodexa Panel"
    echo "  7) Switch Domain"
    echo "  8) Remove PHPMyAdmin"
    echo "  9) Remove Nodexa Engine / Wings"
    echo " 10) Remove Nodexa Panel"
    echo " 11) Fix www/Storefront domain"
    echo " 12) Use nordicnode.org only"
    echo " 13) Install push server (app notifications)"
    echo " 14) Migrate from Pterodactyl"
    echo "  0) Exit"
    echo
    read -r -p "Vælg [0-14]: " choice
    echo
    case "$choice" in
      1) run_remote panel.sh; pause ;;
      2) run_remote wings.sh; pause ;;
      3) run_remote phpmyadmin.sh; pause ;;
      4) update_panel; pause ;;
      5) run_remote updatewings.sh; pause ;;
      6) run_remote repair.sh; pause ;;
      7) run_remote switch_domains.sh; pause ;;
      8) run_remote remove_phpmyadmin.sh; pause ;;
      9) run_remote remove_wings.sh; pause ;;
      10) run_remote remove_panel.sh; pause ;;
      11) run_remote fix_storefront_domain.sh; pause ;;
      12) run_remote single_domain.sh; pause ;;
      13) run_remote ntfy.sh; pause ;;
      14) run_remote migrate.sh; pause ;;
      0) exit 0 ;;
      *) warn "Ugyldigt valg."; sleep 1 ;;
    esac
  done
}

case "${1:-}" in
  update|--update) update_panel ;;
  panel|install|--install) run_remote panel.sh ;;
  wings|engine) run_remote wings.sh ;;
  phpmyadmin) run_remote phpmyadmin.sh ;;
  update-wings|update-engine) run_remote updatewings.sh ;;
  repair) run_remote repair.sh ;;
  switch-domain) run_remote switch_domains.sh ;;
  remove-panel) run_remote remove_panel.sh ;;
  remove-wings|remove-engine) run_remote remove_wings.sh ;;
  remove-phpmyadmin) run_remote remove_phpmyadmin.sh ;;
  single-domain) run_remote single_domain.sh ;;
  push) run_remote ntfy.sh ;;
  migrate) shift; run_remote migrate.sh "$@" ;;
  "") menu ;;
  *) fail "Ukendt kommando: $1" ;;
esac
