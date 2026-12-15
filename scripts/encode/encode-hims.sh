#!/usr/bin/env bash
# Build an ionCube-encoded release of HIMS (Linux/macOS CLI).
# Requires: installed ionCube Encoder matching PHP 8.2 syntax.
#
# Usage:
#   chmod +x scripts/encode/encode-hims.sh
#   ./scripts/encode/encode-hims.sh /opt/ioncube/ioncube_encoder.sh
#   ./scripts/encode/encode-hims.sh /opt/ioncube/ioncube_encoder82
#
# Optional env:
#   SOURCE_ROOT, OUTPUT_ROOT, SKIP_COMPOSER=1, DRY_RUN=1

set -euo pipefail

ENCODER_PATH="${1:-}"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SOURCE_ROOT="${SOURCE_ROOT:-$(cd "$SCRIPT_DIR/../.." && pwd)}"
OUTPUT_ROOT="${OUTPUT_ROOT:-$SOURCE_ROOT/dist-encoded}"
CONFIG_JSON="$SCRIPT_DIR/encode-config.json"
STAMP="$(date +%Y%m%d-%H%M%S)"
PACKAGE_NAME="hims-encoded-$STAMP"
STAGING_ROOT="$OUTPUT_ROOT/_staging-$STAMP"
PACKAGE_ROOT="$OUTPUT_ROOT/$PACKAGE_NAME"

die() { echo "ERROR: $*" >&2; exit 1; }

[[ -n "$ENCODER_PATH" ]] || die "Pass ionCube encoder path as arg 1"
[[ -x "$ENCODER_PATH" || -f "$ENCODER_PATH" ]] || die "Encoder not found: $ENCODER_PATH"
[[ -f "$SOURCE_ROOT/artisan" ]] || die "Not a Laravel root: $SOURCE_ROOT"
[[ -f "$CONFIG_JSON" ]] || die "Missing $CONFIG_JSON"

if [[ "${DRY_RUN:-0}" == "1" ]]; then
  echo "DRY RUN"
  echo "Source : $SOURCE_ROOT"
  echo "Output : $PACKAGE_ROOT"
  echo "Encoder: $ENCODER_PATH"
  echo "Will encode: app/  (Blade copied plain; vendor plain)"
  exit 0
fi

mkdir -p "$OUTPUT_ROOT" "$STAGING_ROOT"

echo "==> Staging copy"
rsync -a \
  --exclude '.git' \
  --exclude '.cursor' \
  --exclude '.idea' \
  --exclude '.vscode' \
  --exclude 'node_modules' \
  --exclude 'vendor' \
  --exclude 'vendor_old' \
  --exclude 'tests' \
  --exclude 'dist-encoded' \
  --exclude '.env' \
  --exclude '.env.backup' \
  --exclude '.env.production' \
  --exclude 'storage/logs/' \
  --exclude 'storage/framework/cache/' \
  --exclude 'storage/framework/sessions/' \
  --exclude 'storage/framework/views/' \
  --exclude 'storage/pail/' \
  "$SOURCE_ROOT/" "$STAGING_ROOT/"

mkdir -p \
  "$STAGING_ROOT/storage/app/public" \
  "$STAGING_ROOT/storage/framework/cache" \
  "$STAGING_ROOT/storage/framework/sessions" \
  "$STAGING_ROOT/storage/framework/views" \
  "$STAGING_ROOT/storage/logs"

echo "==> Composer production deps"
if [[ "${SKIP_COMPOSER:-0}" != "1" ]]; then
  if command -v composer >/dev/null 2>&1; then
    (cd "$STAGING_ROOT" && composer install --no-dev --optimize-autoloader --no-interaction)
  elif [[ -d "$SOURCE_ROOT/vendor" ]]; then
    rsync -a "$SOURCE_ROOT/vendor/" "$STAGING_ROOT/vendor/"
  else
    die "composer not found and no vendor/ to copy"
  fi
else
  [[ -d "$SOURCE_ROOT/vendor" ]] || die "SKIP_COMPOSER=1 but source vendor/ missing"
  rsync -a "$SOURCE_ROOT/vendor/" "$STAGING_ROOT/vendor/"
fi

echo "==> ionCube encode app/"
# ionCube shell wrapper often wants PHP version flag, e.g. -82
ENCODE_CMD=("$ENCODER_PATH")
if [[ "$(basename "$ENCODER_PATH")" == "ioncube_encoder.sh" ]]; then
  ENCODE_CMD+=("-82")
fi

ENCODE_CMD+=(
  --allow-reflection-all
  --ignore "*.blade.php"
  --copy "@/*/"
  --encode "$STAGING_ROOT/app"
  "$STAGING_ROOT"
  -o "$PACKAGE_ROOT"
)

printf 'Command:'; printf ' %q' "${ENCODE_CMD[@]}"; echo
"${ENCODE_CMD[@]}"

rm -f "$PACKAGE_ROOT/.env"

cat > "$PACKAGE_ROOT/DEPLOY-ENCODED.txt" <<EOF
HIMS encoded release: $PACKAGE_NAME
Built: $(date '+%Y-%m-%d %H:%M:%S')
Encoded: app/
Not encoded: vendor/, Blade views, routes/, config/, database/, public/

Server needs matching PHP + ionCube Loader.
Create .env on server from .env.example. Never ship secrets.
EOF

rm -rf "$STAGING_ROOT"
echo "==> DONE: $PACKAGE_ROOT"
