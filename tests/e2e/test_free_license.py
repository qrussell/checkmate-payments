"""A free CheckMate Payments license, without anyone typing a key.

Runs the real license server (a checkout named by CLS_DIR, tag v1.4.9 or
later) on the e2e site, sets the store's checkmate-payments product to give
free licenses (Free from: today), points the add-on's license SDK at it as
the store's cielo-license.json does, and checks the whole Get license path:
the store's signed answer turns the Get license button on (the plugin's own
cielo-license.json has it off), the confirm email arrives, and once the link
is confirmed the license turns on by itself and brings updates. Then the
store stops giving free licenses and the button goes away again, with no
change to the plugin.

Skipped without CLS_DIR. CI clones the server from GitHub for it.
"""
import datetime
import json
import os
import re
import subprocess
import urllib.parse
import urllib.request

import pytest

from conftest import E2E_DIR, SITE

CLS_DIR = os.environ.get('CLS_DIR', '')
pytestmark = pytest.mark.skipif(not CLS_DIR, reason='CLS_DIR (a Cielo License Server checkout) is not set')

HOST = '127.0.0.1:8080'
SERVER_PLUGIN = 'cielo-license-server/cielo_license_server.php'
EMAIL = 'free-pay@example.com'

# WordPress as a request to this site, and the add-on's SDK client set up the
# way the store's Licenses > Integrate sets it up: this store's address and keys.
PRELUDE = r"""<?php
$_SERVER['HTTP_HOST'] = '%(host)s'; $_SERVER['REQUEST_URI'] = '/';
require '%(site)s/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
add_filter( 'chkm_pay_license_servers', function () { return array( rest_url( 'cielo-licenses/v1/' ) ); }, 99 );
$c = cielo_license( 'checkmate-payments' );
$args = new ReflectionProperty( get_class( $c ), 'args' );
if ( PHP_VERSION_ID < 80100 ) { $args->setAccessible( true ); }
$value = $args->getValue( $c );
$value['public_keys'] = CLS_Signing::keys();
$args->setValue( $c, $value );
wp_set_current_user( 1 );
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '%%transient%%cls\\_client%%'" );
function box( $c ) { ob_start(); $c->render_box(); return ob_get_clean(); }
"""


def php(code, prelude=True):
    path = os.path.join(SITE, 'free-license-step.php')
    head = PRELUDE % {'host': HOST, 'site': SITE} if prelude else "<?php $_SERVER['HTTP_HOST'] = '%s'; $_SERVER['REQUEST_URI'] = '/'; require '%s/wp-load.php'; require_once ABSPATH . 'wp-admin/includes/admin.php';\n" % (HOST, SITE)
    with open(path, 'w') as f:
        f.write(head + code)
    try:
        r = subprocess.run(['php', path], capture_output=True, text=True, cwd=SITE)
    finally:
        os.remove(path)
    try:
        return json.loads(r.stdout.strip().splitlines()[-1])
    except (ValueError, IndexError):
        raise AssertionError((r.stdout + r.stderr)[-2000:])


def store(**product):
    """Saves the add-on's product on the test store: free licenses from today, as for the beta."""
    row = dict({'name': 'CheckMate Payments', 'repo': 'qrussell/checkmate-payments', 'updates_from': 'github',
                'unlicensed': 'notify', 'betas': 'beta_sites', 'addon_of': 'checkmate-checkin',
                'free_from': datetime.date.today().isoformat()}, **product)
    php("$p = (array) get_option( 'cls_products', array() ); $p['checkmate-payments'] = json_decode( '%s', true ); update_option( 'cls_products', $p ); echo 1;" % json.dumps(row), prelude=False)


@pytest.fixture(scope='module', autouse=True)
def license_server():
    link = os.path.join(SITE, 'wp-content', 'plugins', 'cielo-license-server')
    if not os.path.exists(link):
        os.symlink(os.path.join(CLS_DIR, 'cielo-license-server'), link)
    php("$r = activate_plugin( '%s' ); update_option( 't_free_products', get_option( 'cls_products', array() ) ); delete_option( 'chkm_pay_license' ); delete_option( 'chkm_pay_license_offers' ); echo wp_json_encode( is_wp_error( $r ) ? $r->get_error_message() : 1 );" % SERVER_PLUGIN, prelude=False)
    yield
    php("delete_option( 'chkm_pay_license' ); delete_option( 'chkm_pay_license_offers' ); update_option( 'cls_products', get_option( 't_free_products' ) ); delete_option( 't_free_products' ); foreach ( get_posts( array( 'post_type' => 'cielo_license', 'numberposts' => -1, 'post_status' => 'any' ) ) as $x ) { wp_delete_post( $x->ID, true ); } deactivate_plugins( '%s' ); echo 1;" % SERVER_PLUGIN, prelude=False)
    os.remove(link)


def test_free_during_the_beta_needs_no_typed_key():
    store()
    # Before the store has answered, the plugin's own setting holds: no Get license.
    r = php("echo wp_json_encode( array( 'free' => $c->offers()['free'], 'button' => false !== strpos( box( $c ), 'value=\"get_free\"' ) ) );")
    assert r == {'free': False, 'button': False}
    # The store's signed answer turns the button on.
    r = php("$c->check( true ); $b = box( $c ); echo wp_json_encode( array( 'free' => $c->offers()['free'], 'button' => false !== strpos( $b, 'value=\"get_free\"' ), 'active' => $c->is_active(), 'email' => (bool) preg_match( '/name=\"claim_email\"[^>]*value=\"' . preg_quote( esc_attr( get_option( 'admin_email' ) ), '/' ) . '\"/', $b ), 'key' => false !== strpos( $b, 'name=\"license_key\"' ) ) );")
    # The email is filled in with the site's email and can be changed; a key can still be typed.
    assert r == {'free': True, 'button': True, 'active': False, 'email': True, 'key': True}
    # Get license: the store emails a confirm link.
    mail = os.path.join(E2E_DIR, 'mail.log')
    open(mail, 'w').close()
    r = php("$x = $c->claim( 'free', '%s' ); echo wp_json_encode( is_wp_error( $x ) ? $x->get_error_code() : 'pending' );" % EMAIL)
    assert r == 'pending'
    with open(mail) as f:
        found = re.search(r'claim/verify[^\s]*[?&]c=([A-Za-z0-9]+)&(?:amp;)?t=([A-Za-z0-9]+)', f.read())
    assert found, 'no confirm link was emailed'
    # The owner confirms the link (the page's Confirm button posts it).
    body = urllib.parse.urlencode({'c': found.group(1), 't': found.group(2)}).encode()
    with urllib.request.urlopen('http://%s/?rest_route=/cielo-licenses/v1/claim/verify' % HOST, data=body) as page:
        assert 'Email confirmed' in page.read().decode()
    # The plugin notices and turns the license on by itself.
    r = php("$p = $c->poll_claim(); $l = $c->get(); echo wp_json_encode( array( 'poll' => is_wp_error( $p ) ? $p->get_error_code() . ': ' . $p->get_error_message() : $p, 'status' => $l['status'], 'active' => $c->is_active(), 'updates' => $c->includes( 'updates' ), 'email' => $l['email']  ) );")
    assert r['active'] is True and r['updates'] is True and r['email'] == EMAIL, r


def test_the_store_can_stop_free_licenses_without_a_release():
    store(free_from='')
    r = php("$c->check( true ); echo wp_json_encode( array( 'free' => $c->offers()['free'], 'button' => false !== strpos( box( $c ), 'value=\"get_free\"' ) ) );")
    assert r == {'free': False, 'button': False}
