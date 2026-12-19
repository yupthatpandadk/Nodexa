#!/usr/bin/env bash
# Opdaterer Nodexa Engine på noden (bygger nyeste version fra GitHub).
set -Eeuo pipefail

REPO="${NODEXA_REPOSITORY:-yupthatpandadk/Nodexa}"
BRANCH="${NODEXA_BRANCH:-main}"

[[ ${EUID} -eq 0 ]] || { echo "Kør som root." >&2; exit 1; }

tmp="$(mktemp)"
trap 'rm -f "$tmp"' EXIT
curl -fsSL "https://raw.githubusercontent.com/${REPO}/${BRANCH}/installers/wings.sh" -o "$tmp"
bash "$tmp" --update
