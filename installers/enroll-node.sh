#!/usr/bin/env bash
# Install Nodexa on a NEW node using an expiring, single-use enrollment code.
# sudo bash enroll-node.sh https://panel.example.com/api/nodexa/nodes/1/enroll
set -Eeuo pipefail
umask 077

die() { printf 'Nodexa: %s\n' "$*" >&2; exit 1; }
[[ $EUID -eq 0 ]] || die 'Run with sudo/root.'
[[ $# -eq 1 && "$1" =~ ^https://[^[:space:]]+/api/nodexa/nodes/[0-9]+/enroll$ ]] || die 'Expected an HTTPS enrollment endpoint.'
command -v curl >/dev/null || die 'Install curl first.'
command -v flock >/dev/null || die 'Install util-linux first.'
exec 9>/run/lock/nodexa-node-enrollment.lock
flock -n 9 || die 'Another enrollment is running.'

# Do not replace any existing configuration or take over a running node.
[[ ! -e /etc/nodexa/config.yml && ! -L /etc/nodexa/config.yml && ! -e /etc/pterodactyl/config.yml && ! -L /etc/pterodactyl/config.yml ]] || die 'Existing node configuration found; use manual configuration.'
if systemctl is-active --quiet nodexa-engine.service || systemctl is-active --quiet wings.service || systemctl is-enabled --quiet wings.service; then
    die 'Existing node service found; use the standard migration/upgrade installer.'
fi
work="$(mktemp -d)"
trap 'rm -rf -- "$work"' EXIT
read -rsp 'Paste the 15-minute Nodexa enrollment code: ' token
printf '\n'
[[ "$token" =~ ^[0-9a-f]{64}$ ]] || die 'Invalid enrollment code.'
# Read the header from stdin; credentials never become command arguments.
printf 'header = "Authorization: Bearer %s"\n' "$token" |
    curl --config - --proto '=https' --fail --silent --show-error --max-time 40 --request POST "$1" --output "$work/config.yml"
unset token
[[ -s "$work/config.yml" ]] && grep -q '^token:' "$work/config.yml" || die 'The panel did not return a node configuration.'
curl --proto '=https' -fsSL https://raw.githubusercontent.com/yupthatpandadk/Nodexa/main/installers/wings.sh -o "$work/wings.sh"
bash "$work/wings.sh"
[[ ! -e /etc/nodexa/config.yml && ! -L /etc/nodexa/config.yml ]] || die 'The node was configured during installation; refusing overwrite.'
install -d -m 0750 /etc/nodexa
install -m 0600 "$work/config.yml" /etc/nodexa/config.yml
systemctl enable --now nodexa-engine.service
systemctl is-active --quiet nodexa-engine.service || die 'Engine failed to start. Inspect journalctl -u nodexa-engine.'
echo 'Nodexa Engine started. Verify node connectivity in the admin panel.'
