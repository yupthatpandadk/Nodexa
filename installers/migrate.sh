#!/usr/bin/env bash
# Migrate a standard Pterodactyl Panel installation to Nodexa.
#
#   bash migrate.sh             Migrate the panel in /var/www/pterodactyl.
#   bash migrate.sh --check     Only run the pre-flight checks.
#   bash migrate.sh --rollback  Restore the panel and database from the last
#                               migration backup.
#
# What happens:
#   1. Pre-flight checks (Pterodactyl version, PHP, database, free disk space,
#      database migrations Nodexa does not know).
#   2. Full backup of the database and the panel folder.
#   3. Nodexa is checked out next to the old panel; .env and storage/ are
#      copied over, so users, servers, nodes, eggs and settings are kept.
#   4. Database migrations, frontend build, then the folders are swapped.
#
# Wings nodes keep running unchanged: Nodexa speaks the same Wings API.
# Users stay logged in, API keys and node tokens keep working.
set -Eeuo pipefail

REPO="${NODEXA_REPOSITORY:-yupthatpandadk/Nodexa}"
BRANCH="${NODEXA_BRANCH:-main}"
PANEL_DIR="${NODEXA_PANEL_DIR:-/var/www/pterodactyl}"
BACKUP_ROOT="${NODEXA_BACKUP_DIR:-/var/backups/nodexa-migration}"
STAMP="$(date +%Y%m%d-%H%M%S)"

green='\033[0;32m'; red='\033[0;31m'; yellow='\033[1;33m'; nc='\033[0m'
info(){ echo -e "${green}[Migrate]${nc} $*"; }
warn(){ echo -e "${yellow}[Migrate]${nc} $*"; }
fail(){ echo -e "${red}[Migrate]${nc} $*" >&2; exit 1; }

[[ ${EUID} -eq 0 ]] || fail "Kør migreringen som root."
export COMPOSER_ALLOW_SUPERUSER=1

env_value() { # env_value KEY  (reads the panel's .env without sourcing it)
  grep -E "^$1=" "$PANEL_DIR/.env" | tail -n1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//' -e "s/^'//" -e "s/'$//"
}

mysql_args() { # host/port/user from .env; the password goes in MYSQL_PWD, never argv
  local host port user
  host="$(env_value DB_HOST)"; port="$(env_value DB_PORT)"; user="$(env_value DB_USERNAME)"
  printf '%s\n' "--host=${host:-127.0.0.1}" "--port=${port:-3306}" "--user=${user}"
}

db_name() { env_value DB_DATABASE; }

with_db() { # with_db mysql|mysqldump args...
  local tool="$1"; shift
  local args; mapfile -t args < <(mysql_args)
  MYSQL_PWD="$(env_value DB_PASSWORD)" "$tool" "${args[@]}" "$@"
}

# ---------------------------------------------------------------- rollback
rollback() {
  local last
  last="$(ls -1d "$BACKUP_ROOT"/*/ 2>/dev/null | sort | tail -n1)"
  [[ -n "$last" ]] || fail "Der er ingen migrerings-backup i $BACKUP_ROOT."
  last="${last%/}"
  [[ -f "$last/panel-dir" && -f "$last/database.sql.gz" && -d "$last/panel" ]] || fail "Backuppen i $last er ufuldstændig."
  PANEL_DIR="$(cat "$last/panel-dir")"

  warn "Gendanner Pterodactyl fra $last"
  warn "Ændringer lavet i Nodexa efter migreringen går tabt."
  if [[ "${NODEXA_YES:-0}" != 1 ]]; then
    read -r -p "Skriv GENDAN for at fortsætte: " confirm
    [[ "$confirm" == GENDAN ]] || fail "Afbrudt."
  fi

  if [[ -d "$PANEL_DIR" ]]; then
    mv "$PANEL_DIR" "$PANEL_DIR.nodexa-$STAMP"
  fi
  cp -a "$last/panel" "$PANEL_DIR"
  gunzip -c "$last/database.sql.gz" | with_db mysql "$(db_name)"
  chown -R www-data:www-data "$PANEL_DIR/storage" "$PANEL_DIR/bootstrap/cache"
  (cd "$PANEL_DIR" && php artisan optimize:clear && php artisan up) || true
  restart_services
  info "Pterodactyl er gendannet. Nodexa-mappen ligger i $PANEL_DIR.nodexa-$STAMP."
}

restart_services() {
  for fpm in php8.1-fpm php8.2-fpm php8.3-fpm php8.4-fpm; do
    systemctl is-active --quiet "$fpm" && systemctl reload-or-restart "$fpm" || true
  done
  systemctl restart pteroq 2>/dev/null || true
  systemctl restart nodexa-queue 2>/dev/null || true
  systemctl reload nginx 2>/dev/null || true
}

[[ "${1:-}" == "--rollback" ]] && { rollback; exit 0; }

# ---------------------------------------------------------------- pre-flight
info "Kontrollerer $PANEL_DIR..."
[[ -f "$PANEL_DIR/artisan" && -f "$PANEL_DIR/.env" ]] || fail "Fandt intet panel i $PANEL_DIR (sæt NODEXA_PANEL_DIR=/sti/til/panel)."
[[ ! -f "$PANEL_DIR/NODEXA_VERSION" ]] || fail "$PANEL_DIR kører allerede Nodexa. Brug 'Update Nodexa Panel'."

upstream="$(php -r '$c = @file_get_contents($argv[1]); if (preg_match("/[\x27\"]version[\x27\"]\s*=>\s*[\x27\"]([^\x27\"]+)/", (string) $c, $m)) echo $m[1];' "$PANEL_DIR/config/app.php")"
info "Fandt Pterodactyl Panel ${upstream:-ukendt version}."
case "$upstream" in
  1.11.*|1.10.*) ;;
  canary|develop) warn "Udviklingsversion – fortsæt kun, hvis du har en backup." ;;
  *) fail "Pterodactyl ${upstream:-?} understøttes ikke. Opdatér først til 1.11.x (Nodexa bygger på 1.11)." ;;
esac

php_version="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;')"
php -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' || fail "Nodexa kræver PHP 8.2 eller nyere (fundet $php_version)."
for ext in bcmath curl gd intl mbstring pdo_mysql xml zip; do
  php -m | grep -qi "^$ext$" || fail "PHP-udvidelsen $ext mangler (apt install php${php_version}-${ext/pdo_mysql/mysql})."
done
command -v composer >/dev/null || fail "Composer mangler."
command -v git >/dev/null || fail "git mangler (apt install git)."
command -v node >/dev/null || fail "Node.js mangler (Nodexa kræver Node 18 eller nyere til frontenden)."
node -e 'process.exit(parseInt(process.versions.node) >= 18 ? 0 : 1)' || fail "Node.js 18 eller nyere kræves (fundet $(node -v))."
command -v yarn >/dev/null || corepack enable >/dev/null 2>&1 || fail "Yarn mangler (npm install -g yarn)."
command -v mysqldump >/dev/null || fail "mysqldump mangler."

with_db mysql -e "SELECT 1" "$(db_name)" >/dev/null || fail "Kan ikke forbinde til databasen med oplysningerne i .env."

need_kb=$(( $(du -sk --exclude=node_modules "$PANEL_DIR" | cut -f1) * 3 + 2*1024*1024 ))
free_kb=$(df -Pk "$(dirname "$PANEL_DIR")" | awk 'NR==2{print $4}')
(( free_kb > need_kb )) || fail "For lidt diskplads: der skal bruges ca. $((need_kb/1024)) MB, der er $((free_kb/1024)) MB fri."

# Fetch Nodexa now: the migration check below needs its migration list.
WORK="$(mktemp -d "$(dirname "$PANEL_DIR")/.nodexa-migrate.XXXXXX")"
trap 'rm -rf "$WORK"' EXIT
info "Henter Nodexa ($REPO@$BRANCH)..."
git clone --quiet --depth 1 --branch "$BRANCH" "https://github.com/$REPO.git" "$WORK/nodexa"

# Migrations from add-ons or newer upstream versions that Nodexa does not
# contain would mean the database schema is not one Nodexa understands.
unknown="$(with_db mysql -N -e "SELECT migration FROM migrations" "$(db_name)" | while read -r m; do
  [[ -f "$WORK/nodexa/database/migrations/$m.php" ]] || echo "$m"
done)"
if [[ -n "$unknown" ]]; then
  warn "Databasen indeholder migrationer, som Nodexa ikke kender (typisk fra tilføjelser som Blueprint):"
  echo "$unknown" | sed 's/^/    /'
  [[ "${NODEXA_ALLOW_UNKNOWN_MIGRATIONS:-0}" == 1 ]] || fail "Stopper for at beskytte dine data. Sæt NODEXA_ALLOW_UNKNOWN_MIGRATIONS=1 for at fortsætte alligevel."
fi

info "Alle tjek er bestået."
[[ "${1:-}" == "--check" ]] && exit 0

if [[ "${NODEXA_YES:-0}" != 1 ]]; then
  echo
  warn "Panelet sættes kort i vedligeholdelse. Servere på dine Wings-noder kører videre imens."
  read -r -p "Skriv MIGRÉR for at flytte $PANEL_DIR til Nodexa: " confirm
  [[ "$confirm" == "MIGRÉR" || "$confirm" == "MIGRER" ]] || fail "Afbrudt."
fi

# ---------------------------------------------------------------- backup
BACKUP="$BACKUP_ROOT/$STAMP"
mkdir -p "$BACKUP"
chmod 0700 "$BACKUP_ROOT" "$BACKUP"
echo "$PANEL_DIR" > "$BACKUP/panel-dir"
info "Tager backup af databasen..."
with_db mysqldump --single-transaction --routines --triggers "$(db_name)" | gzip > "$BACKUP/database.sql.gz"
info "Tager backup af panel-mappen..."
cp -a "$PANEL_DIR" "$BACKUP/panel"
rm -rf "$BACKUP/panel/node_modules"
info "Backup gemt i $BACKUP"

# ---------------------------------------------------------------- migrate
cd "$PANEL_DIR"
php artisan down || true
restore_on_error() {
  local rc=$?
  trap - ERR
  warn "Migreringen fejlede (kode $rc). Det gamle panel kører stadig fra $PANEL_DIR."
  (cd "$PANEL_DIR" && php artisan up) || true
  warn "Databasen kan være delvist migreret. Kør 'bash migrate.sh --rollback' for at gendanne den fra backuppen."
  exit "$rc"
}
trap restore_on_error ERR

NEW="$WORK/nodexa"
info "Kopierer .env og filer fra det gamle panel..."
cp -a "$PANEL_DIR/.env" "$NEW/.env"
rsync -a "$PANEL_DIR/storage/" "$NEW/storage/" 2>/dev/null || cp -a "$PANEL_DIR/storage/." "$NEW/storage/"
# Keep any custom public files (logos, favicons) that are not part of Nodexa.
for f in "$PANEL_DIR"/public/favicons "$PANEL_DIR"/public/themes/custom; do
  [[ -e "$f" ]] && cp -an "$f" "$NEW/public/" || true
done
grep -q '^APP_NAME=Pterodactyl$' "$NEW/.env" && sed -i 's/^APP_NAME=Pterodactyl$/APP_NAME=Nodexa/' "$NEW/.env"
sed -i '/^PTERODACTYL_TELEMETRY_ENABLED=/d' "$NEW/.env"

cd "$NEW"
info "Installerer PHP-afhængigheder..."
composer install --no-dev --optimize-autoloader --no-interaction
php artisan optimize:clear
info "Opdaterer databasen til Nodexa..."
php artisan migrate --force
info "Bygger frontend..."
yarn install --frozen-lockfile || yarn install
yarn build:production

info "Skifter til Nodexa..."
trap - ERR
mv "$PANEL_DIR" "$PANEL_DIR.pterodactyl-$STAMP"
mv "$NEW" "$PANEL_DIR"
cd "$PANEL_DIR"
chown -R www-data:www-data "$PANEL_DIR"
php artisan optimize:clear
php artisan config:cache || true
php artisan up || true

mkdir -p /etc/nodexa
echo "$PANEL_DIR" > /etc/nodexa/panel-dir
if [[ -d /run/systemd/system && -f installers/setup_update_service.sh ]]; then
  NODEXA_PANEL_DIR="$PANEL_DIR" bash installers/setup_update_service.sh || warn "Update Center-tjenesten kunne ikke sættes op."
fi
restart_services

echo
info "Færdig: $PANEL_DIR kører nu Nodexa $(cat NODEXA_VERSION)."
info "Det gamle panel ligger i $PANEL_DIR.pterodactyl-$STAMP og backuppen i $BACKUP."
info "Dine Wings-noder skal ikke ændres. Fortryd med: bash migrate.sh --rollback"
