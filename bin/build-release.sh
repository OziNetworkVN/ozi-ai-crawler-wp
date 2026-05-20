#!/usr/bin/env bash
# Build release zip with vendor namespace scoping (Strauss) per §23.8.5.
set -euo pipefail

PROJECT_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$PROJECT_ROOT"

VERSION=$(grep -oP "Version:\s*\K[0-9.]+" ozicrawler.php | head -1 || echo "1.0.0")
SLUG="ozicrawler"
echo "Building OziCrawler v$VERSION..."

# 1. Install full deps (incl. Strauss dev-tool).
composer install --optimize-autoloader

# 2. Run Strauss to prefix vendor namespaces → vendor-scoped/.
if [ -f vendor/bin/strauss ]; then
    vendor/bin/strauss
else
    echo "WARN: Strauss not found — vendor will NOT be scoped (risk of class redeclare on multi-plugin sites)"
fi

# 3. Drop dev deps from vendor/.
composer install --no-dev --optimize-autoloader --classmap-authoritative

# 4. Stage release tree.
rm -rf build/
mkdir -p "build/$SLUG"
cp -r src ozicrawler.php uninstall.php composer.json "build/$SLUG/"
if [ -d "vendor-scoped" ]; then
    cp -r vendor-scoped "build/$SLUG/vendor"
    # Copy excluded-from-Strauss packages (e.g. Action Scheduler) verbatim.
    if [ -d "vendor/woocommerce/action-scheduler" ]; then
        mkdir -p "build/$SLUG/vendor/woocommerce"
        cp -r vendor/woocommerce/action-scheduler "build/$SLUG/vendor/woocommerce/"
    fi
    # Composer's main autoloader (loads classmap + AS).
    [ -f vendor/autoload.php ]  && cp vendor/autoload.php  "build/$SLUG/vendor/"
    [ -d vendor/composer ]      && cp -r vendor/composer    "build/$SLUG/vendor/"
else
    cp -r vendor "build/$SLUG/vendor"
fi
[ -d "languages" ] && cp -r languages "build/$SLUG/"
[ -d "assets" ]    && cp -r assets    "build/$SLUG/"

# 5. Zip — prefer `zip`, fallback to PowerShell on Windows.
cd build
ZIP_NAME="$SLUG-$VERSION.zip"
if command -v zip >/dev/null 2>&1; then
    zip -r "$ZIP_NAME" "$SLUG/" >/dev/null
elif command -v powershell.exe >/dev/null 2>&1; then
    powershell.exe -NoProfile -Command "Compress-Archive -Path '$SLUG' -DestinationPath '$ZIP_NAME' -Force"
else
    echo "ERROR: neither 'zip' nor 'powershell' available — cannot create zip"
    exit 1
fi
echo "✓ build/$ZIP_NAME"
