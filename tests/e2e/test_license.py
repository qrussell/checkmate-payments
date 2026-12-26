"""CheckMate Payments' license for updates, through Cielo Cloud's license server.

Drives the add-on's license client with CheckMate's e2e helpers
(site/license-drive.php with "addon": "pay") against CheckMate's pretend
server and pretend GitHub (site/license-mock.php). Nothing here reaches the
network. CheckMate's own tests/e2e/test_license.py covers the client in depth;
these check the add-on's settings: its product, paid-only updates and its box.
"""
import json
import os
import subprocess

import pytest

from conftest import E2E_DIR, SITE


def drive(steps, mode=None, domain=''):
    out = subprocess.run(['php', os.path.join(SITE, 'license-drive.php'),
                          json.dumps({'domain': domain, 'mode': mode or {}, 'do': steps, 'addon': 'pay'})],
                         capture_output=True, text=True, check=True, cwd=SITE)
    return {name: result for name, result in json.loads(out.stdout)}


def calls():
    path = os.path.join(E2E_DIR, 'license.log')
    with open(path) as f:
        rows = [json.loads(line) for line in f if line.strip()]
    open(path, 'w').close()
    return rows


@pytest.fixture(autouse=True)
def clean():
    drive([['deactivate']])
    calls()
    yield
    drive([['deactivate']])
    calls()


def test_without_a_license_new_versions_show_but_do_not_install():
    r = drive([['check'], ['update'], ['download'], ['active']])
    assert r['check']['status'] == 'no_license'
    assert r['update']['new_version'] == '9.9.9' and r['update']['package'] == ''
    assert r['download'] == 'license_package'
    assert r['active']['active'] is False
    body = [c['body'] for c in calls() if c['host'] != 'github'][0]
    assert body['plugin'] == 'checkmate-payments' and body['license_key'] == '' and body['email'] == ''


def test_a_license_brings_updates():
    r = drive([['activate', 'pat@example.com', 'PAY-GOOD'], ['active'], ['update'], ['download']])
    assert r['activate'] is True and r['active'] == {'active': True, 'updates': True}
    assert r['update']['package'].startswith('https://github.com/qrussell/checkmate-payments/releases/download/')
    assert r['download'] == 'pretend-zip'
    sent = [c['body'] for c in calls() if c['host'] != 'github']
    assert all(b['plugin'] == 'checkmate-payments' for b in sent)
    # The license, this site's domain, the plugin and its version, the license
    # SDK's version and a system report with the update check.
    assert all(sorted(b) in (['domain', 'email', 'license_key', 'plugin', 'report', 'sdk', 'version'],
                             ['domain', 'email', 'license_key', 'plugin', 'version']) for b in sent)


def test_an_outage_does_not_stop_a_licensed_update():
    # The license SDK (1.2.6 and later) goes by the store's last signed answer
    # while the store doesn't answer, so the update it allowed still installs.
    first = [['activate', 'pat@example.com', 'PAY-GOOD'], ['update']]
    r = drive(first + [['mode', {'down_all': 1}], ['download']])
    assert r['download'] == 'pretend-zip'
    # Without a license nothing was allowed, and nothing is given.
    r = drive([['deactivate'], ['update'], ['mode', {'down_all': 1}], ['download']])
    assert r['download'] == 'license_package'


def test_a_checkmate_key_does_not_work_for_payments():
    r = drive([['activate', 'pat@example.com', 'CHKM-GOOD-1']])
    assert r['activate'] == 'license_wrong_plugin'


def test_license_box_and_plugins_link(visitor):
    v = visitor('desktop', user='admin')
    v.go('/wp-admin/admin.php?page=chkm-settings#chkm-pay-license')
    box = v.page.locator('#chkm_pay_license')
    assert box.is_visible()
    assert 'The add-on keeps working without one.' in v.text()
    row = v.page.locator('.chkm-pay-license-row > summary')
    assert 'CheckMate Payments license' in row.inner_text() and 'Not active' in row.inner_text()
    assert box.get_by_role('button', name='Get license').count() == 0  # Paid licenses only.
    assert box.get_by_role('button', name='Activate').is_visible()
    v.go('/wp-admin/plugins.php')
    row = 'tr[data-plugin="checkmate-payments/checkmate-payments.php"] a'
    assert v.page.locator(row, has_text='Add license for updates').count() == 1
    drive([['activate', 'pat@example.com', 'PAY-GOOD']])
    v.go('/wp-admin/plugins.php')
    assert v.page.locator(row, has_text='Add license for updates').count() == 0
    v.go('/wp-admin/admin.php?page=chkm-settings#chkm-payments')
    assert not box.is_visible(), 'the license stays folded until opened'
    assert 'Active' in v.page.locator('.chkm-pay-license-row > summary').inner_text()


def test_check_for_updates_link(visitor):
    v = visitor('desktop', user='admin')
    v.go('/wp-admin/plugins.php')
    link = v.page.locator('tr[data-plugin="checkmate-payments/checkmate-payments.php"] a', has_text='Check for updates')
    assert link.count() == 1
    # Without a license the new version shows, with why it can't be installed.
    link.click()
    v.page.wait_for_load_state()
    assert 'cls_updates=chkm_pay_license%3Alocked' in v.page.url
    assert 'CheckMate Payments 9.9.9 is available, but this site needs a license' in v.text()
    # With a license that brings updates, it can be installed.
    drive([['activate', 'pat@example.com', 'PAY-GOOD']])
    v.go('/wp-admin/plugins.php')
    v.page.locator('tr[data-plugin="checkmate-payments/checkmate-payments.php"] a', has_text='Check for updates').click()
    v.page.wait_for_load_state()
    assert 'cls_updates=chkm_pay_license%3Anew' in v.page.url


def test_check_for_updates_needs_update_rights(visitor):
    v = visitor('desktop', user='jordan')
    v.go('/wp-admin/admin-post.php?action=chkm_pay_license_updates')
    assert 'not allowed' in v.text()
