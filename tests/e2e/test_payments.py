"""CheckMate Payments in a browser: settings, an activity's payment choice,
paying with every provider (their APIs answered by fake-providers.php), the
giving buttons and the staff Paid tick."""
import re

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


def save_settings(admin, values):
    page = admin.go('/wp-admin/admin.php?page=chkm-settings')
    form = page.locator('form.chkm-payment-settings')
    for name, value in values.items():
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
    sql("DELETE FROM wp_options WHERE option_name IN ('chkm_pay_settings', 'chkm_fake_pay')")
    sql("DELETE FROM wp_options WHERE option_name LIKE '%chkm_rl_%'")


def test_settings_show_every_provider_and_keep_secrets(visitor, fx, clean):
    admin = visitor('desktop', user='admin')
    values = {}
    for v in PROVIDERS.values():
        values.update(v)
    page = save_settings(admin, values)
    assert page.locator('.chkm-pay-connected').count() == 7
    assert 'sk_test_fake' not in page.content(), 'secret keys are never shown again'
    page = admin.go('/wp-admin/admin.php?page=chkm-settings')
    assert page.locator('#chkm-addons').count() == 1
    assert 'Active (version' in page.locator('table.chkm-addons').inner_text()


@pytest.mark.parametrize('provider', list(PROVIDERS))
def test_pay_online_with_each_provider(visitor, fx, clean, provider):
    admin = visitor('desktop', user='admin')
    save_settings(admin, PROVIDERS[provider])
    set_activity(admin, fx, provider, '12.50')

    name = 'Pat' + provider.capitalize()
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
