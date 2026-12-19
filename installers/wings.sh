#!/usr/bin/env bash
# Installerer eller opdaterer Nodexa Engine på en node.
#
#   bash wings.sh            installér (eller skift fra Wings til Nodexa Engine)
#   bash wings.sh --update   byg og installér nyeste version
#
# Engine bygges fra kildekoden i Nodexa-repoet på noden selv. Go hentes fra go.dev
# og kontrolleres mod den offentliggjorte SHA-256. Eksisterende servere og Wings'
# konfiguration bruges videre uden ændringer.
set -Eeuo pipefail

REPO="${NODEXA_REPOSITORY:-yupthatpandadk/Nodexa}"
BRANCH="${NODEXA_BRANCH:-main}"
SRC="/opt/nodexa-engine/src"
GO_ROOT="/opt/nodexa-engine/go"
BIN="/usr/local/bin/nodexa-engine"
UNIT="/etc/systemd/system/nodexa-engine.service"

log(){ echo -e "\033[0;32m[Nodexa]\033[0m $*"; }
warn(){ echo -e "\033[1;33m[Nodexa]\033[0m $*"; }
die(){ echo -e "\033[0;31m[Nodexa]\033[0m $*" >&2; exit 1; }

MODE="install"
[[ "${1:-}" == "--update" ]] && MODE="update"

[[ ${EUID} -eq 0 ]] || die "Kør som root."
. /etc/os-release
case "${ID}" in ubuntu|debian) ;; *) die "Understøttede systemer: Ubuntu og Debian (fundet: ${PRETTY_NAME})." ;; esac
case "$(uname -m)" in
    x86_64) ARCH=amd64 ;;
    aarch64|arm64) ARCH=arm64 ;;
    *) die "Nodexa Engine kører på amd64 og arm64 (fundet: $(uname -m))." ;;
esac
if [[ "$MODE" == "update" && ! -x "$BIN" ]]; then
    warn "Nodexa Engine er ikke installeret endnu, så den installeres nu."
    MODE="install"
fi

export DEBIAN_FRONTEND=noninteractive
apt-get update -y >/dev/null
apt-get install -y curl ca-certificates git make tar python3 >/dev/null

# ------------------------------------------------------------------ Docker
if ! command -v docker >/dev/null 2>&1; then
    log "Installerer Docker..."
    curl -fsSL https://get.docker.com -o /tmp/get-docker.sh
    CHANNEL=stable sh /tmp/get-docker.sh
    rm -f /tmp/get-docker.sh
fi
systemctl enable --now docker >/dev/null

# ------------------------------------------------------------------ Kildekode
log "Henter Nodexa Engine-kildekoden..."
if [[ -d "$SRC/.git" ]]; then
    git -C "$SRC" fetch -q --depth 1 origin "$BRANCH"
    git -C "$SRC" reset -q --hard FETCH_HEAD
else
    rm -rf "$SRC"
    mkdir -p "$(dirname "$SRC")"
    git clone -q --depth 1 --branch "$BRANCH" "https://github.com/${REPO}.git" "$SRC"
fi
ENGINE="$SRC/engine"
[[ -f "$ENGINE/go.mod" && -f "$ENGINE/VERSION" ]] || die "engine/ mangler i ${REPO}@${BRANCH}."
NEW_VERSION="$(tr -d '[:space:]' < "$ENGINE/VERSION")"

if [[ "$MODE" == "update" ]]; then
    CURRENT="$("$BIN" version 2>/dev/null | head -n1 | awk '{print $3}' | sed 's/^nodexa-//')"
    if [[ "$CURRENT" == "$NEW_VERSION" && "${NODEXA_FORCE:-0}" != "1" ]]; then
        log "Nodexa Engine $CURRENT er allerede nyeste version."
        exit 0
    fi
    log "Opdaterer Nodexa Engine ${CURRENT:-?} → $NEW_VERSION"
fi

# ------------------------------------------------------------------ Go
GO_VERSION="$(awk '/^toolchain go/{sub("toolchain go",""); print; exit}' "$ENGINE/go.mod")"
[[ -n "$GO_VERSION" ]] || GO_VERSION="$(awk '/^go [0-9]/{print $2; exit}' "$ENGINE/go.mod")"
if [[ ! -x "$GO_ROOT/bin/go" || "$("$GO_ROOT/bin/go" env GOVERSION 2>/dev/null)" != "go$GO_VERSION" ]]; then
    log "Henter Go $GO_VERSION ($ARCH)..."
    FILE="go${GO_VERSION}.linux-${ARCH}.tar.gz"
    SHA="$(curl -fsSL 'https://go.dev/dl/?mode=json&include=all' | python3 -c '
import json, sys
want = sys.argv[1]
for release in json.load(sys.stdin):
    for f in release["files"]:
        if f["filename"] == want:
            print(f["sha256"]); sys.exit(0)
' "$FILE")" || die "Fandt ikke $FILE på go.dev."
    curl -fsSL "https://go.dev/dl/$FILE" -o "/tmp/$FILE"
    echo "$SHA  /tmp/$FILE" | sha256sum -c --quiet - || { rm -f "/tmp/$FILE"; die "Go-download matchede ikke den forventede SHA-256."; }
    rm -rf "$GO_ROOT"
    mkdir -p "$GO_ROOT"
    tar -xzf "/tmp/$FILE" -C "$GO_ROOT" --strip-components=1
    rm -f "/tmp/$FILE"
fi

# ------------------------------------------------------------------ Byg
log "Bygger Nodexa Engine $NEW_VERSION (det tager et par minutter første gang)..."
export PATH="$GO_ROOT/bin:$PATH" GOTOOLCHAIN=local GOCACHE=/opt/nodexa-engine/cache GOMODCACHE=/opt/nodexa-engine/mod
make -C "$ENGINE" local >/dev/null
BUILT="$ENGINE/build/nodexa-engine"
"$BUILT" version | head -n1 | grep -q "nodexa-$NEW_VERSION" || die "Den byggede Engine rapporterer ikke version $NEW_VERSION."

# ------------------------------------------------------------------ Skift fra Wings
WINGS_ACTIVE=0
if systemctl list-unit-files wings.service >/dev/null 2>&1 && systemctl is-enabled --quiet wings 2>/dev/null; then
    WINGS_ACTIVE=1
fi
if [[ "$MODE" == "install" && "$WINGS_ACTIVE" == "1" ]]; then
    echo
    warn "Noden kører Pterodactyl Wings i dag."
    echo "Nodexa Engine overtager med samme konfiguration og samme servere."
    echo "Kørende servere fortsætter; konsollen er kort væk, mens der skiftes."
    if [[ "${NODEXA_YES:-0}" != "1" ]]; then
        read -rp "Skift til Nodexa Engine nu? [y/N]: " ok
        [[ "$ok" =~ ^[Yy]$ ]] || die "Afbrudt. Wings kører uændret."
    fi
fi

mkdir -p /etc/nodexa
install -m 0755 "$BUILT" "$BIN.new"
mv -f "$BIN.new" "$BIN"

cat > "$UNIT" <<'UNIT'
[Unit]
Description=Nodexa Engine
After=docker.service
Requires=docker.service
PartOf=docker.service

[Service]
User=root
WorkingDirectory=/etc/nodexa
LimitNOFILE=4096
PIDFile=/var/run/wings/daemon.pid
ExecStart=/usr/local/bin/nodexa-engine
Restart=on-failure
StartLimitInterval=180
StartLimitBurst=30
RestartSec=5s

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload

if [[ "$WINGS_ACTIVE" == "1" ]]; then
    log "Stopper Wings..."
    systemctl disable --now wings >/dev/null 2>&1 || true
fi
systemctl enable nodexa-engine >/dev/null

if [[ -f /etc/nodexa/config.yml || -f /etc/pterodactyl/config.yml ]]; then
    systemctl restart nodexa-engine
    sleep 3
    if systemctl is-active --quiet nodexa-engine; then
        log "Nodexa Engine $NEW_VERSION kører."
    else
        warn "Nodexa Engine startede ikke. Se: journalctl -u nodexa-engine -n 50"
        if [[ "$WINGS_ACTIVE" == "1" ]]; then
            warn "Starter Wings igen, så noden ikke er nede."
            systemctl disable --now nodexa-engine >/dev/null 2>&1 || true
            systemctl enable --now wings >/dev/null 2>&1 || true
        fi
        exit 1
    fi
else
    log "Nodexa Engine $NEW_VERSION er installeret."
    echo
    echo "Næste skridt:"
    echo "  1. Opret noden i panelet (Admin → Noder), eller åbn den eksisterende."
    echo "  2. Fanen Konfiguration: kør deploy-kommandoen her, eller læg config.yml i /etc/nodexa/config.yml."
    echo "  3. systemctl start nodexa-engine"
fi
