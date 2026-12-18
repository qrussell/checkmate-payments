"""Runs last (file name): no PHP error, warning, notice or deprecation from
CheckMate Payments or CheckMate in the site's debug.log during the tests."""
import os

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.realpath(os.path.join(HERE, '..', '..'))
E2E_DIR = os.environ.get('E2E_DIR', '/tmp/chkm-e2e')
SITE = os.path.realpath(os.path.join(E2E_DIR, 'site'))


def from_plugins(line):
    """A log line about CheckMate's or the add-on's code, not WordPress core's
    (in CI the test site sits inside this checkout)."""
    if '/wp-content/plugins/checkmate-' in line or 'chkm_' in line:
        return True
    return (ROOT + '/') in line and (SITE + '/') not in line


def test_no_php_errors():
    with open(os.path.join(E2E_DIR, 'debug.log'), errors='replace') as f:
        lines = [line.rstrip() for line in f if from_plugins(line)]
    assert not lines, 'PHP log:\n' + '\n'.join(lines[:30])
