# Browser tests

The add-on's browser tests run on CheckMate's own throwaway test site, with
CheckMate Payments activated and `fake-providers.php` as a must-use plugin that
answers every payment provider's API, so nothing is ever charged and no
provider is called.

Needs: a CheckMate checkout with `composer install` done (or this
repository's `vendor/` linked into it), PHP with mysqli, an empty
MySQL/MariaDB database, Python 3 and Chrome.

```bash
export CHKM_CORE_DIR=../checkmate-checkin   # default
pip install -r tests/e2e/requirements.txt
tests/e2e/setup-site.sh                       # wipes E2E_DB_NAME
python3 -m pytest tests/e2e -q                # E2E_CHROME=/usr/bin/google-chrome to use Chrome
```

`setup-site.sh` takes the same `E2E_DB_*`, `E2E_DIR` and `E2E_URL` settings as
CheckMate's. Screenshots of failures land in `$E2E_DIR/failures/`.

The fake answers follow each provider's API documentation; they were not
recorded from live sandboxes. Before relying on a provider, take one sandbox
payment with it.
