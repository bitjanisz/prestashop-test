#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PACK_DIR="${ROOT_DIR}/language-packs"
PS_VERSION="${PS_VERSION:-9.2.1}"
BASE="https://i18n.prestashop-project.org/translations/${PS_VERSION}"

mkdir -p "$PACK_DIR"

fetch() {
  local locale="$1"
  local dest="${PACK_DIR}/sf-${locale}.zip"
  if [[ -f "$dest" ]]; then
    echo "Already present: ${dest}"
    return 0
  fi
  echo "Downloading ${locale} language pack..."
  curl -fsSL --max-time 120 -o "$dest" "${BASE}/${locale}/${locale}.zip"
  echo "Saved ${dest}"
}

fetch "en-US"
fetch "pl-PL"
