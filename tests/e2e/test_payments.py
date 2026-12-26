"""CheckMate Payments in a browser: settings, an activity's payment choice,
paying with every provider (their APIs answered by fake-providers.php), the
giving buttons and the staff Paid tick."""
import hashlib
import hmac
import json
import re
import time
import urllib.request

import pytest

from conftest import sql, mail_log

PROVIDERS = {
    'stripe': {'stripe_secret': 'sk_test_fake'},
    'paypal': {'paypal_id': 'fake-client', 'paypal_secret': 'fake-secret'},
    'square': {'square_token': 'EAAAfake', 'square_location': 'LFAKE1'},
    'authorizenet': {'authorizenet_login': 'fakelogin', 'authorizenet_key': 'fakekey'},
    'braintree': {'braintree_public': 'fakepublic', 'braintree_private': 'fakeprivate'},
    'mollie': {'mollie_key': 'test_fake'},
    'razorpay': {'razorpay_key_id': 'rzp_test_fake', 'razorpay_secret': 'fakesecret'},
}

FAKE_DROPIN = """window.braintree={dropin:{create:function(o,cb){var d=document.querySelector(o.container);
d.textContent='Card fields';cb(null,{requestPaymentMethod:function(c){c(null,{nonce:'fake-valid-nonce'})}})}}};"""


def open_option(page, key):
    """Open a payment option's box, and the box of unused options around it."""
    page.locator('#chkm-pay-option-%s' % key).evaluate(
        "d => { for (let e = d; e; e = e.parentElement.closest('details')) e.open = true }")


def save_settings(admin, values):
    page = admin.go('/wp-admin/admin.php?page=chkm-settings#chkm-payments')
    form = page.locator('form.chkm-payment-settings')
    for name, value in values.items():
        open_option(page, name.split('_')[0])
        form.locator('[name="%s"]' % name).fill(value)
    admin.submit(form.get_by_role('button', name='Save payment settings'))
    assert 'Payment settings saved.' in page.content()
    return page


def set_activity(admin, fx, method, price):
    page = admin.go('/wp-admin/admin.php?page=chkm-events&action=edit&event=%d' % fx['dinner'])
    page.locator('input[name=chkm_pay_method][value=%s]' % method).check()
    page.fill('#chkm-price', price)
    admin.submit(page.get_by_role('button', name='Save activity'))
    row = sql("SELECT method, price_cents FROM wp_chkm_pay_activities WHERE event_id = %d" % fx['dinner'])[0]
    assert row['method'] == method, row


def register(visitor, fx, name):
    guest = visitor('phone')
    page = guest.go('/checkmate/register/%s/' % fx['dinner_reg_key'])
    form = page.locator('form#chkm-register')
    form.locator('input[name="people[0][first_name]"]').fill(name)
    form.locator('input[name="people[0][last_name]"]').fill('Payer')
    form.locator('input[name=contact_name]').fill(name + ' Payer')
    form.locator('input[name=email]').fill(name.lower() + '@example.com')
    guest.submit(form.locator('button[type=submit]').last)
    return guest, page


@pytest.fixture
def clean(fx):
    yield
    sql("DELETE FROM wp_chkm_pay_activities")
    sql("DELETE FROM wp_chkm_pay_registrations")
    # Free the activity's places and the sign-up rate limit for the next test.
    sql("DELETE p FROM wp_chkm_registration_people p JOIN wp_chkm_registrations r ON r.id = p.registration_id WHERE r.email LIKE '%%@example.com' AND r.contact_name LIKE '% Payer'")
    sql("DELETE FROM wp_chkm_registrations WHERE contact_name LIKE '% Payer'")
    sql("DELETE FROM wp_options WHERE option_name IN ('chkm_pay_settings', 'chkm_fake_pay', 'chkm_fake_refund')")
    sql("DELETE FROM wp_options WHERE option_name LIKE '%chkm_rl_%'")


def test_settings_show_every_provider_and_keep_secrets(visitor, fx, clean):
    admin = visitor('desktop', user='admin')
    values = {}
    for v in PROVIDERS.values():
        values.update(v)
    page = save_settings(admin, values)
    assert page.locator('.chkm-pay-connected').count() == 7
    assert 'sk_test_fake' not in page.content(), 'secret keys are never shown again'
    assert page.locator('.chkm-pay-more #chkm-pay-option-tithely').count() == 1, 'only the unused options are left to add'
    assert page.locator('.chkm-pay-more .chkm-pay-box').count() == 2
    page = admin.go('/wp-admin/admin.php?page=chkm-settings#chkm-addons')
    assert page.locator('#chkm-addons').count() == 1
    assert 'Active (version' in page.locator('table.chkm-addons').inner_text()


def test_settings_fold_payment_options_away(visitor, fx, clean):
    """Only the options in use show; the others wait in one closed box, and
    saving with every box closed keeps what was saved."""
    admin = visitor('desktop', user='admin')
    page = admin.go('/wp-admin/admin.php?page=chkm-settings#chkm-payments')
    more = page.locator('.chkm-pay-more')
    assert more.evaluate('d => d.open'), 'nothing is set up yet: the choices show'
    assert more.locator('.chkm-pay-box').count() == 9
    assert not page.locator('[name=stripe_secret]').is_visible()
    more.locator('summary', has_text='Stripe').last.click()
    assert page.locator('[name=stripe_secret]').is_visible()

    save_settings(admin, {'stripe_secret': 'sk_test_fake', 'tithely_url': 'https://give.example/c', 'tithely_label': 'Give now'})
    assert page.locator('.chkm-payment-settings > details.chkm-pay-box summary').first.is_visible()
    assert page.locator('.chkm-payment-settings > .chkm-pay-box:not(.chkm-pay-more)').count() == 2
    assert not more.evaluate('d => d.open')
    assert not page.locator('#chkm-pay-option-paypal').is_visible()
    assert not page.locator('[name=stripe_secret]').is_visible(), 'a finished option stays closed'
    assert 'Connected' in page.locator('#chkm-pay-option-stripe summary').inner_text()

    before = sql("SELECT option_value FROM wp_options WHERE option_name = 'chkm_pay_settings'")
    admin.submit(page.get_by_role('button', name='Save payment settings'))
    assert sql("SELECT option_value FROM wp_options WHERE option_name = 'chkm_pay_settings'") == before

    # Half set up: shown with the ones in use, open, and marked.
    page = save_settings(admin, {'paypal_id': 'fake-client'})
    paypal = page.locator('.chkm-payment-settings > #chkm-pay-option-paypal')
    assert 'Not finished' in paypal.locator('summary').inner_text()
    assert page.locator('[name=paypal_secret]').is_visible()

    # Removing the key puts the option back with the unused ones.
    open_option(page, 'stripe')
    page.locator('[name=forget_stripe_secret]').check()
    admin.submit(page.get_by_role('button', name='Save payment settings'))
    assert page.locator('.chkm-pay-more #chkm-pay-option-stripe').count() == 1


@pytest.mark.parametrize('kind', ['desktop', 'phone'])
def test_price_box_shows_the_whole_price(visitor, fx, kind):
    admin = visitor(kind, user='admin')
    page = admin.go('/wp-admin/admin.php?page=chkm-events&action=edit&event=%d' % fx['dinner'])
    page.fill('#chkm-price', '1000000.00')
    assert page.locator('#chkm-price').evaluate('e => e.scrollWidth <= e.clientWidth')


def pay_online(visitor, fx, provider, name, settings=None):
    """Set up a provider, register and pay $12.50 online with it."""
    admin = visitor('desktop', user='admin')
    save_settings(admin, settings or PROVIDERS[provider])
    set_activity(admin, fx, provider, '12.50')

    guest, page = register(visitor, fx, name)
    box = page.locator('#chkm-payment')
    assert '$12.50' in box.inner_text()
    assert 'Pay %s online' % '$12.50' in mail_log()

    if provider == 'braintree':
        page.route('https://js.braintreegateway.com/**', lambda r: r.fulfill(status=200, body=FAKE_DROPIN, content_type='text/javascript'))
    if provider == 'authorizenet':
        def to_back(route):
            back = sql("SELECT option_value FROM wp_options WHERE option_name = 'chkm_fake_pay'")[0]['option_value']
            url = re.search(r'"back";s:\d+:"([^"]+)"', back).group(1)
            route.fulfill(status=302, headers={'Location': url})
        page.route('https://test.authorize.net/**', to_back)
        page.route('https://accept.authorize.net/**', to_back)

    guest.submit(box.locator('button.chkm-pay'))
    if provider == 'braintree':
        assert 'Card fields' in page.locator('#chkm-dropin').inner_text()
        guest.submit(page.locator('#chkm-pay-submit'))
    page.wait_for_load_state('networkidle')
    assert 'Payment received' in page.locator('#chkm-payment').inner_text(), page.locator('#chkm-payment').inner_text()
    paid = sql("SELECT p.paid_via, p.paid_amount FROM wp_chkm_pay_registrations p JOIN wp_chkm_registrations r ON r.id = p.registration_id WHERE r.contact_name = '%s Payer'" % name)
    assert paid and paid[0]['paid_via'] == provider and int(paid[0]['paid_amount']) == 1250, paid
    return admin, guest, page


@pytest.mark.parametrize('provider', list(PROVIDERS))
def test_pay_online_with_each_provider(visitor, fx, clean, provider):
    name = 'Pat' + provider.capitalize()
    admin, guest, page = pay_online(visitor, fx, provider, name)

    page = admin.go('/wp-admin/admin.php?page=chkm-events&action=edit&event=%d' % fx['dinner'])
    row = page.locator('table.chkm-registrations tr', has_text=name + ' Payer')
    assert '$12.50' in row.inner_text()


@pytest.mark.parametrize('giving', ['tithely', 'pushpay'])
def test_giving_button_and_paid_tick(visitor, fx, clean, giving):
    admin = visitor('desktop', user='admin')
    save_settings(admin, {giving + '_url': 'https://give.example/church?amount={amount}&memo={code}', giving + '_label': 'Give now'})
    set_activity(admin, fx, giving, '10')

    name = 'Gia' + giving.capitalize()
    guest, page = register(visitor, fx, name)
    link = page.locator('#chkm-payment a.chkm-pay')
    assert link.inner_text().strip() == 'Give now'
    code = sql("SELECT confirmation_code FROM wp_chkm_registrations WHERE contact_name = '%s Payer'" % name)[0]['confirmation_code']
    assert link.get_attribute('href') == 'https://give.example/church?amount=10.00&memo=%s' % code
    sent = mail_log().replace('&amp;', '&')
    assert 'https://give.example/church?amount=10.00&memo=%s' % code in sent

    page = admin.go('/wp-admin/admin.php?page=chkm-events&action=edit&event=%d' % fx['dinner'])
    unpaid = int(sql("SELECT COUNT(*) c FROM wp_chkm_registrations WHERE event_id = %d AND status = 'confirmed'" % fx['dinner'])[0]['c'])
    assert ('Not paid yet: %d registration' % unpaid) in page.content()
    row = page.locator('table.chkm-registrations tr', has_text=name + ' Payer')
    with page.expect_navigation():
        row.locator('.chkm-paid-form input[type=checkbox]').check()
    page.wait_for_load_state('networkidle')
    assert 'Marked paid.' in page.content()

    page = guest.page
    page.reload()
    page.wait_for_load_state('networkidle')
    assert 'Payment received' in page.locator('#chkm-payment').inner_text()


def test_link_payment_page(visitor, fx, clean):
    admin = visitor('desktop', user='admin')
    page = admin.go('/wp-admin/admin.php?page=chkm-events&action=edit&event=%d' % fx['dinner'])
    page.locator('input[name=chkm_pay_method][value=link]').check()
    page.fill('#chkm-payment-url', 'kindrid.example/give/dinner')
    page.fill('#chkm-payment-note', 'Choose the Dinner fund.')
    admin.submit(page.get_by_role('button', name='Save activity'))
    guest, page = register(visitor, fx, 'Lin')
    box = page.locator('#chkm-payment')
    assert box.locator('a.chkm-pay').get_attribute('href') == 'https://kindrid.example/give/dinner'
    assert 'Choose the Dinner fund.' in box.inner_text()


def refund_row(name):
    row = sql("SELECT p.refund_state, p.refunded_amount FROM wp_chkm_pay_registrations p JOIN wp_chkm_registrations r ON r.id = p.registration_id WHERE r.contact_name = '%s Payer'" % name)[0]
    return (row['refund_state'], int(row['refunded_amount']))


def logged(action):
    return int(sql("SELECT COUNT(*) c FROM wp_chkm_audit_log WHERE action = '%s'" % action)[0]['c'])


def set_fake_refund(cents):
    sql("DELETE FROM wp_options WHERE option_name = 'chkm_fake_refund'")
    sql("INSERT INTO wp_options (option_name, option_value, autoload) VALUES ('chkm_fake_refund', '%d', 'no')" % cents)


def get(fx, path, data=None, headers=None):
    req = urllib.request.Request(fx['url'] + path, data=data, headers=headers or {})
    with urllib.request.urlopen(req) as r:
        return r.read().decode()


@pytest.mark.parametrize('provider', ['stripe', 'paypal', 'square', 'mollie', 'razorpay'])
def test_daily_check_finds_a_full_refund(visitor, fx, clean, provider):
    name = 'Ref' + provider.capitalize()
    admin, guest, page = pay_online(visitor, fx, provider, name)
    assert get(fx, '/?chkm_fake_refund_check=1').strip() == '{"changed":0}'

    set_fake_refund(1250)
    sql("UPDATE wp_chkm_pay_registrations SET refund_checked_at = NULL")
    assert '"changed":1' in get(fx, '/?chkm_fake_refund_check=1')
    assert refund_row(name) == ('refunded', 1250)

    page.reload()
    page.wait_for_load_state('networkidle')
    box = page.locator('#chkm-payment').inner_text()
    assert 'This payment was refunded' in box and '$12.50' in box, box
    assert page.locator('#chkm-payment button.chkm-pay').count() == 0, 'no Pay button after a refund'
    assert refund_row(name) == ('refunded', 1250), 'the old checkout must not mark it paid again'

    page = admin.go('/wp-admin/admin.php?page=chkm-events&action=edit&event=%d' % fx['dinner'])
    row = page.locator('table.chkm-registrations tr', has_text=name + ' Payer')
    assert not row.locator('.chkm-paid-form input[type=checkbox]').is_checked()
    assert 'This payment was refunded' in row.inner_text()
    assert logged('registration_refunded') >= 1


def stripe_event(fx, event_type, obj):
    payload = json.dumps({'type': event_type, 'data': {'object': obj}}).encode()
    now = str(int(time.time()))
    sig = hmac.new(b'whsec_fake', (now + '.').encode() + payload, hashlib.sha256).hexdigest()
    get(fx, '/?rest_route=/checkmate-payments/v1/stripe', payload, {'Content-Type': 'application/json', 'Stripe-Signature': 't=%s,v1=%s' % (now, sig)})


def test_stripe_webhook_part_refund_and_dispute(visitor, fx, clean):
    name = 'Hook'
    settings = dict(PROVIDERS['stripe'], stripe_webhook='whsec_fake')
    admin, guest, page = pay_online(visitor, fx, 'stripe', name, settings)

    stripe_event(fx, 'charge.refunded', {'id': 'ch_test_1', 'payment_intent': 'pi_test_1', 'amount_refunded': 500})
    assert refund_row(name) == ('partial', 500)
    page.reload()
    box = page.locator('#chkm-payment').inner_text()
    assert 'Payment received' in box and 'Refunded: $5.00' in box, box

    stripe_event(fx, 'charge.dispute.created', {'id': 'dp_1', 'payment_intent': 'pi_test_1', 'status': 'needs_response'})
    assert refund_row(name) == ('disputed', 500)
    page.reload()
    assert 'This payment is disputed' in page.locator('#chkm-payment').inner_text()

    stripe_event(fx, 'charge.dispute.closed', {'id': 'dp_1', 'payment_intent': 'pi_test_1', 'status': 'won'})
    assert refund_row(name) == ('partial', 500)
    assert logged('registration_disputed') >= 1 and logged('registration_dispute_won') >= 1


def test_staff_tick_after_a_refund_marks_paid_again(visitor, fx, clean):
    name = 'Tick'
    admin, guest, page = pay_online(visitor, fx, 'stripe', name)
    set_fake_refund(1250)
    get(fx, '/?chkm_fake_refund_check=1')
    assert refund_row(name) == ('refunded', 1250)

    page = admin.go('/wp-admin/admin.php?page=chkm-events&action=edit&event=%d' % fx['dinner'])
    row = page.locator('table.chkm-registrations tr', has_text=name + ' Payer')
    with page.expect_navigation():
        row.locator('.chkm-paid-form input[type=checkbox]').check()
    page.wait_for_load_state('networkidle')
    assert 'Marked paid.' in page.content()
    assert refund_row(name) == ('', 0)
