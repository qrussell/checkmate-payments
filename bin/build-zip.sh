#!/usr/bin/env bash
# Build the installable plugin zip: dist/checkmate-payments.zip
#
#   bin/build-zip.sh
#
# Also writes dist/release-notes.md (bin/release-notes.sh: this version's
# section of CHANGELOG.md). GitLab and GitHub both publish that file, so their
# release notes are identical. If RELEASE_TAG (e.g. v0.1.0) is set, the script
# fails unless it matches the Version: header in checkmate-payments.php.
# The plugin has no JavaScript build step, so there is no npm stage.
set -euo pipefail

cd "$(dirname "$0")/.."
SLUG="checkmate-payments"

VERSION="$(sed -n 's/^[ *]*Version:[[:space:]]*\([0-9][^[:space:]]*\).*/\1/p' "$SLUG.php" | head -n1)"
if [ -z "$VERSION" ]; then
    echo "Could not read Version: from $SLUG.php" >&2
    exit 1
fi

if [ -n "${RELEASE_TAG:-}" ] && [ "${RELEASE_TAG#v}" != "$VERSION" ]; then
    echo "Tag $RELEASE_TAG does not match plugin version $VERSION in $SLUG.php" >&2
    exit 1
fi

# The other places that state the version must agree with the header.
CONSTANT="$(sed -n "s/.*define([[:space:]]*'CHKM_PAY_VERSION',[[:space:]]*'\([^']*\)'.*/\1/p" "$SLUG.php" | head -n1)"
STABLE="$(sed -n 's/^Stable tag:[[:space:]]*\([^[:space:]]*\).*/\1/p' readme.txt | head -n1)"
if [ "$CONSTANT" != "$VERSION" ] || [ "$STABLE" != "$VERSION" ]; then
    echo "Version mismatch: header $VERSION, CHKM_PAY_VERSION '$CONSTANT', readme.txt Stable tag '$STABLE'" >&2
    exit 1
fi

rm -rf dist
STAGE="dist/stage/$SLUG"
mkdir -p "$STAGE"

# Everything WordPress needs at runtime, and nothing else (no tests/, docs/, vendor/).
# cielo-license/ (the license SDK) and cielo-license.json (the store's settings
# for it) go in too: without them the add-on gets no updates.
cp "$SLUG.php" uninstall.php readme.txt LICENSE cielo-license.json "$STAGE/"
cp -R includes cielo-license "$STAGE/"
[ -d languages ] && cp -R languages "$STAGE/"

# Every release keeps the Plugins row's "Check for updates" link, which the
# license SDK draws. Without PHP (GitLab's build job) the files are checked;
# with it, the link is drawn.
if ! grep -q "cielo_license_register" "$STAGE/$SLUG.php" \
    || ! grep -q "'plugin_row_meta'" "$STAGE/cielo-license/class-cielo-license-client.php" 2>/dev/null \
    || ! grep -q "Check for updates" "$STAGE/cielo-license/class-cielo-license-client.php"; then
    echo "The zip would ship without the Plugins row's Check for updates link (cielo-license/)" >&2
    exit 1
fi
if command -v php > /dev/null; then
    if ! php tests/release/check-for-updates-link.php "$STAGE" | grep -qF '>Check for updates<'; then
        echo "The built plugin does not draw the Check for updates link" >&2
        exit 1
    fi
fi

( cd dist/stage && zip -qr "../$SLUG.zip" "$SLUG" )
rm -rf dist/stage

# Release notes for this version (see bin/release-notes.sh).
bin/release-notes.sh "$VERSION" > dist/release-notes.md

echo "Built dist/$SLUG.zip (version $VERSION)"
