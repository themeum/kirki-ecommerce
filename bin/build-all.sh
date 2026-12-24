#!/usr/bin/env bash
# Builds Kirki (free), Kirki Pro and Kirki eCommerce, in that order, into one folder.
#
# Usage: bash bin/build-all.sh [make-package.sh arguments, for example --version 1.0.4]
#
# Env:
#   KIRKI_DIR  Kirki repo (default: ../kirki, next to this plugin)
#   DIST_DIR   output folder (default: dist/ in this plugin, gitignored)
#
# Output: DIST_DIR holds the three zips and an unzipped copy of each.
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
KIRKI_DIR="$(cd "${KIRKI_DIR:-$ROOT_DIR/../kirki}" && pwd)"
DIST_DIR="${DIST_DIR:-$ROOT_DIR/dist}"

# Kirki builder module files that must not ship: sources, docs, and old bundles that
# kirki/core/Asset.php no longer loads (the module builds into the plugin's assets/).
MODULE_SOURCE_PATTERNS=(
  "kirki-ecommerce/kirki/src/*"
  "kirki-ecommerce/kirki/docs/*"
  "kirki-ecommerce/kirki/conf.js"
  "kirki-ecommerce/kirki/README.md"
  "kirki-ecommerce/kirki/assets/js/*"
  "kirki-ecommerce/kirki/assets/css/*"
)

rm -rf "$DIST_DIR"
mkdir -p "$DIST_DIR"

# Kirki's gulp `clean` task empties kirki/build before each plan, so move each zip out right away.
build_kirki() {
  local script="$1" zip_glob="$2"
  echo "==> Kirki: npm run $script"
  (cd "$KIRKI_DIR" && npm run "$script")
  local zip
  zip=$(ls "$KIRKI_DIR"/build/$zip_glob 2>/dev/null | head -1 || true)
  if [ -z "$zip" ]; then
    echo "Error: npm run $script made no zip in $KIRKI_DIR/build." >&2
    exit 1
  fi
  mv "$zip" "$DIST_DIR/"
}

build_kirki build:free "kirki-[0-9]*.zip"
build_kirki build:pro "kirki-pro-[0-9]*.zip"

echo "==> Kirki eCommerce: bin/make-package.sh $*"
bash "$ROOT_DIR/bin/make-package.sh" "$@"
ECOM_ZIP=$(ls "$ROOT_DIR"/build/kirki-ecommerce-*.zip | head -1)
cp "$ECOM_ZIP" "$DIST_DIR/"
ECOM_ZIP="$DIST_DIR/$(basename "$ECOM_ZIP")"

echo "==> Removing Kirki builder module sources from $(basename "$ECOM_ZIP")"
for pattern in "${MODULE_SOURCE_PATTERNS[@]}"; do
  # Exit 12 = nothing matched (already removed by make-package.sh). Not an error.
  zip -dq "$ECOM_ZIP" "$pattern" 2>/dev/null || [ $? -eq 12 ]
done

if unzip -Z1 "$ECOM_ZIP" | grep -E '^kirki-ecommerce/kirki/(src|docs|assets/js|assets/css)/|^kirki-ecommerce/kirki/conf\.js$'; then
  echo "Error: module sources are still in $ECOM_ZIP (listed above)." >&2
  exit 1
fi

echo "==> Unzipping"
for zip in "$DIST_DIR"/*.zip; do
  unzip -q "$zip" -d "$DIST_DIR"
done

echo "==> Done: $DIST_DIR"
ls -1 "$DIST_DIR"
