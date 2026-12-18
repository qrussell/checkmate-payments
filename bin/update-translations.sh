#!/usr/bin/env bash
# Regenerate languages/checkmate-payments.pot, merge it into every .po and
# compile the .mo files. Needs WP-CLI (wp i18n) and gettext (msgmerge, msgfmt).
#
#   bin/update-translations.sh
set -euo pipefail

cd "$(dirname "$0")/.."
DOMAIN="checkmate-payments"
POT="languages/$DOMAIN.pot"

wp i18n make-pot . "$POT" \
    --slug="$DOMAIN" --domain="$DOMAIN" \
    --exclude=plugin-update-checker,tests,docs,bin,vendor,dist,languages \
    --headers='{"Report-Msgid-Bugs-To":"https://github.com/qrussell/checkmate-payments/issues"}'

for po in languages/"$DOMAIN"-*.po; do
    [ -e "$po" ] || continue
    msgmerge --quiet --update --backup=none --no-fuzzy-matching "$po" "$POT"
    msgfmt --check --output-file="${po%.po}.mo" "$po"
    left="$(msgattrib --untranslated --no-obsolete "$po" | grep -c '^msgid ' || true)"
    # msgattrib prints the header entry too.
    echo "$po: $(( left > 0 ? left - 1 : 0 )) strings to translate"
done
