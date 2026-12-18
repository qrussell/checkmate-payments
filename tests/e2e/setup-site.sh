#!/usr/bin/env bash
# Build CheckMate's throwaway e2e site (its tests/e2e/setup-site.sh) and add
# CheckMate Payments to it, with tests/e2e/fake-providers.php as a must-use
# plugin so no payment provider is ever called for real.
#
#   CHKM_CORE_DIR=../checkmate-checkin tests/e2e/setup-site.sh
#
# CheckMate's checkout needs `composer install` done (WordPress core comes from
# its vendor/johnpbloch/wordpress-core). The database is wiped: never point it
# at a real site's database.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
CORE="${CHKM_CORE_DIR:-$ROOT/../checkmate-checkin}"
CORE="$(cd "$CORE" && pwd)"
export E2E_DIR="${E2E_DIR:-/tmp/chkm-e2e}"
SITE="$E2E_DIR/site"

"$CORE/tests/e2e/setup-site.sh"
rm -rf "$SITE/wp-content/plugins/checkmate-payments"
ln -s "$ROOT" "$SITE/wp-content/plugins/checkmate-payments"
cp "$ROOT/tests/e2e/fake-providers.php" "$SITE/wp-content/mu-plugins/"
(cd "$SITE" && php "$ROOT/tests/e2e/activate.php")
