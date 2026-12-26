# CheckMate Payments

An add-on for [CheckMate](https://checkmate.cielocloud.org/) that takes payment when people register for an activity.

Website: **[payments.checkmate.cielocloud.org](https://payments.checkmate.cielocloud.org/)**

- **Online providers** that mark registrations paid by themselves: Stripe, PayPal, Square, Authorize.net, Braintree, Mollie and Razorpay.
- **Tithe.ly and Pushpay giving buttons**: a configurable link and button text, set once in Settings.
- **Payment links** to any other page, with `{amount}` and `{code}` filled in.
- **Refunds and chargebacks** noticed by themselves for Stripe, Mollie, PayPal, Square and Razorpay.
- A **Paid** tick, a Not paid yet count, Pay links in confirmation emails, Paid and Amount paid columns in the CSV.

People always pay on the provider's own page or secure fields: card numbers never reach the site.

## Setting up

The full walk-through, with every setting and the CheckMate settings it depends on, is **[Taking payments with CheckMate Payments](https://github.com/qrussell/checkmate-checkin/blob/main/docs/guide/payments.md)** in the CheckMate help guide.

1. Install and activate CheckMate (0.1.0-beta.22 or later), then this add-on.
2. **CheckMate → Settings → Payments**: pick the currency, add your Tithe.ly or Pushpay giving page, and connect any providers.
3. Edit an activity, turn on registration, set **Price per person** and choose how people pay.

| Provider | Where to find the keys | Paid is confirmed by |
|---|---|---|
| Stripe | Dashboard → Developers → API keys; webhook signing secret for `…/wp-json/checkmate-payments/v1/stripe` (events `checkout.session.completed`, `charge.refunded`, `charge.dispute.created` and `charge.dispute.closed`) | Webhook, and a check when the person comes back |
| PayPal | developer.paypal.com → Apps & Credentials (client ID and secret) | Capture when the person comes back |
| Square | Developer Console → Credentials (access token) and Locations (location ID) | The order's payments when the person comes back |
| Authorize.net | Merchant Interface → Account → Settings → API Credentials & Keys; turn on Transaction Details API | Its unsettled transactions list, by invoice number |
| Braintree | Control Panel → Settings → API → API Keys (merchant ID, public and private key) | The charge itself (Drop-in on a page of the site) |
| Mollie | Dashboard → Developers → API keys | Webhook (public https sites) and a check on return |
| Razorpay | Dashboard → Account & Settings → API keys | The payment link's status on return |

Tithe.ly and Pushpay have no public payments API, so their registrations are ticked Paid by staff.

## Updates and the license

The add-on works fully without a license. A license from Cielo Cloud (**CheckMate → Settings → Payments**) brings updates; without one, the Plugins screen still says when a new version exists. What is sent is listed under External services in [readme.txt](readme.txt).

## How it plugs into CheckMate

Only through CheckMate's add-on API (`docs/ADDON-API.md` in CheckMate): it registers on `chkm_loaded`, adds its fields with `chkm_activity_registration_fields`, saves them on `chkm_activity_saved`, adds the Pay box with `chkm_registration_status_extras`, and so on. Its data lives in its own tables, `wp_chkm_pay_activities` and `wp_chkm_pay_registrations`, removed when the add-on is deleted.

Add another provider by subclassing `Chkm_Pay_Gateway` (`includes/class-chkm-pay-gateway.php`) and returning an instance from the `chkm_pay_gateways` filter.

## Development

```bash
composer install
composer test        # unit tests
composer lint        # blocking PHPCS rules
composer lint:wpcs   # full WordPress Coding Standards report
```

Browser tests: [tests/e2e/README.md](tests/e2e/README.md). Releases: [docs/RELEASING.md](docs/RELEASING.md).

## License

GPL-2.0-or-later. By [Cielo Cloud Plugins](https://cielocloud.org/).
