# Changelog

## Unreleased

### Improved

- **A shorter Payments settings page.** Only the payment options you use show, each on its own line with **Connected**, **Link saved** or **Not finished**; click one to open its fields. The others wait under **Add a payment option**. Saved keys and links stay as they are.
- **The license is easy to find.** It is now the first row of the Payments section, named **CheckMate Payments license**, and says whether it is active.

### Changed

- **Updates and the license now use Cielo Cloud's license SDK.** The add-on's own copy of the license code is replaced by the SDK that Cielo Cloud's license server hands out, the same one CheckMate and Cielo Cloud's other plugins use. A license you already activated stays active, and updates still come from GitHub, checked against their SHA-256. The store can now change the License box's buttons and wording, and later require signed release zips, without a release of the add-on, and when an update is held back the Plugins screen says why. An update the store allowed still installs when the license server can't be reached (for up to 30 days), and updating on the site that runs the license server keeps working. If GitHub itself can't be reached, the update waits until it can. With the update check the add-on now also sends a short system report (WordPress, PHP, server and the active plugins and theme with their versions, no names or emails); choose **Send only the minimum** in the License box to send only the WordPress and PHP versions. The License box's own text is in English for now. **Check for updates** only says the add-on is up to date when the license server actually knows that; otherwise it says why it can't tell.

### Fixed

- **The whole price shows.** The **Price per person** box on an activity is wide enough for prices like 25.00, which used to be cut off.

## 0.1.0-beta.3 (2026-12-23)

Updates install even when the license server doesn't answer.

### Fixed

- **Updates no longer stop with "The license server did not answer".** When Cielo Cloud's license server or GitHub can't be reached at the moment you click **update now**, a licensed site installs the update it was already offered (up to a week old), still checked against its SHA-256. A license that was refused still gets no update. This also fixes updating on the site that runs the license server. A site on beta.2 with this problem needs the `checkmate-payments.zip` below uploaded once under Plugins → Add New Plugin → Upload Plugin.

## 0.1.0-beta.2 (2026-12-22)

Payments now notices refunds and chargebacks by itself, and the Plugins screen gets its Check for updates link.

### New

- **Refunds and chargebacks show up by themselves.** When a payment is refunded in full, or the card holder disputes it with their bank, the registration goes back to not paid, its page says the payment was refunded or disputed instead of offering to pay again, and the workspace Log says so. A part refund stays paid and shows the amount refunded. A won dispute makes it paid again. Stripe tells the site at once through its webhook (add the events `charge.refunded`, `charge.dispute.created` and `charge.dispute.closed` to your Stripe endpoint) and Mollie through its own; PayPal, Square and Razorpay are checked once a day for payments from the last four months. Authorize.net, Braintree, giving buttons and payment links stay with the staff **Paid** tick. The registrations CSV has a Refunded column. You still refund in the provider's own dashboard.

### Fixed

- **Check for updates on the Plugins screen.** The add-on's row has a **Check for updates** link that asks Cielo Cloud's license server right away instead of waiting up to 12 hours, then says whether a new version is available (and, without a license, why it can't be installed) or the add-on is up to date.

### Under the hood

- Releases can't go out without the Plugins row's **Check for updates** link: the zip build, a unit test and the browser tests all check for it.

### Upgrading

- The add-on's table gets four refund columns on its own after the update (database version 2); nothing to do. Stripe users: add the events `charge.refunded`, `charge.dispute.created` and `charge.dispute.closed` to your Stripe webhook endpoint.
- No provider has been tried against its real service yet, for payments or refunds: the tests use simulated answers that follow each provider's API documentation. Before taking real payments, make one test payment and one test refund in that provider's sandbox or test mode.

## 0.1.0-beta.1 (2026-12-19)

First preview of CheckMate Payments, the add-on that takes payment for CheckMate activity registrations. Online payment used to be part of CheckMate; it now lives here, so sites that don't take payments keep a smaller CheckMate.

### New

- **Seven online payment providers**: Stripe, PayPal, Square, Authorize.net, Braintree, Mollie and Razorpay. Each paid activity picks one; the registration is marked paid by itself once the provider confirms. People pay on the provider's own secure page or fields, so card numbers never reach your site. Every provider has a Sandbox or test mode.
- **Tithe.ly and Pushpay giving buttons.** Set your giving page link and button text once in Settings; activities can then show a Pay button that opens it. Add `{amount}` and `{code}` to the link to fill in the amount due and the confirmation code. Staff tick **Paid** once the gift comes in.
- **Payment links** to any other page (Kindrid, a bank's pay page), with the same `{amount}` and `{code}` placeholders and the staff **Paid** tick.
- **Price per person**, a Not paid yet count and a Paid column on each activity's registrations, the Pay link in confirmation emails, Paid and Amount paid columns in the registrations CSV, and payments in the workspace log.
- **License for updates.** CheckMate → Settings → Payments ends with a License box: enter the email and key from your license email. A license from Cielo Cloud brings updates; the add-on works fully without one, and sites without one still see that a new version exists. Updates come through Cielo Cloud's license server from the GitHub releases (no separate updater); what is sent is listed under External services in readme.txt. Deleting the add-on frees the license.
- **Spanish** (Spain and Mexico).
- `cielo-license.json` describes the add-on's product for Cielo Cloud's license server (paid licenses, lifetime updates, one site; sites without a license see new versions). Not part of the plugin zip.

### Upgrading

- Needs CheckMate 0.1.0-beta.22 or later, which adds the add-on API. There are no live sites using CheckMate's old built-in payments, so nothing is carried over.
- Each provider was tested only against sample answers, not live accounts: before taking real payments, make one test payment in that provider's sandbox or test mode.
