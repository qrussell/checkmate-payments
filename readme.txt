=== CheckMate Payments ===
Contributors: qrussell
Tags: checkmate, payments, stripe, paypal, registration
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: checkmate-checkin
Stable tag: 0.1.0-beta.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Take payment when people register for a CheckMate activity: seven online payment providers, Tithe.ly or Pushpay giving buttons, or any payment link.

== Description ==

An add-on for [CheckMate](https://checkmate.cielocloud.org/). It adds a price and a Pay button to CheckMate's activity registration, and a Paid column to each activity's registrations.

Each paid activity chooses one way to pay:

* **A link to any payment page** (Kindrid, a church giving page, a bank's pay page). `{amount}` and `{code}` in the link are filled in with the amount due and the registration's confirmation code. Staff tick **Paid** once the payment comes in.
* **Your Tithe.ly or Pushpay giving page**, set once in Settings with its own button text. Neither offers a public payments API, so staff tick **Paid**.
* **An online provider**, which marks the registration paid by itself:
  * Stripe (card, Apple Pay, Google Pay, Link)
  * PayPal (PayPal, Venmo, Pay Later, card)
  * Square (card, Apple Pay, Google Pay, Cash App Pay)
  * Authorize.net (card, eCheck)
  * Braintree (card, PayPal, Venmo)
  * Mollie (iDEAL, Bancontact, card and other European methods)
  * Razorpay (UPI, card, netbanking, wallets)

People always pay on the provider's own secure page or fields, so card numbers never reach your site. The price is per person: a family of four registering pays four times the price. Confirmation emails carry the Pay link, the registrations CSV gets Paid and Amount paid columns, and each payment is written to the workspace log.

Set it up in **CheckMate → Settings → Payments**: the currency, your giving pages and each provider's keys (each has a Sandbox or test mode). Then edit an activity, turn on registration, set a price and pick how people pay.

Needs CheckMate 0.1.0-beta.22 or later (the add-on API).

== External services ==

**Updates and the license: Cielo Cloud's license server.** CheckMate Payments gets its updates through Cielo Cloud's license server at https://cielocloud.org/ (cielocloud.org). It contacts the server when an administrator uses Activate, Check now or Deactivate in the License box under CheckMate → Settings → Add-ons and license, or Check for updates on the Plugins screen, when the add-on is turned off or deleted (to free the license), and about twice a day with WordPress's update check. It sends this site's domain (and, on a multisite network where the add-on is turned on for the whole network, the main site's domain), the plugin's slug (checkmate-payments) and its version, and, once a license is saved, the license email and key. With the update check it also sends whether the add-on is active and licensed, the WordPress and PHP versions, and, unless an administrator chooses "Send only the minimum" in the License box, a system report to help reproduce problems: web server, database, memory limits, language, multisite, theme and parent theme, the version of the license code, and the other active plugins with their versions. Answers are accepted only when signed with Cielo Cloud's key. Nothing about your site's people, registrations or payments, and no names, email addresses or user accounts, are sent (apart from the license email you type). The add-on works the same without a license; a license brings updates. "Lifetime updates" means updates for as long as Cielo Cloud offers them; Cielo Cloud may stop support or updates for CheckMate Payments at its sole discretion, after giving license holders at least one year's notice. Cielo Cloud terms and privacy: https://cielocloud.org/.

**Downloading updates: GitHub.** With a license, the new version's zip is downloaded from the GitHub releases of https://github.com/qrussell/checkmate-payments, as the license server points, and installed only when its SHA-256 matches GitHub's checksum. GitHub receives a plain request with nothing about your site or license. GitHub terms: https://docs.github.com/site-policy/github-terms/github-terms-of-service, privacy: https://docs.github.com/site-policy/privacy-policies/github-general-privacy-statement.

== Installation ==

1. Install and activate CheckMate.
2. Upload `checkmate-payments.zip` in Plugins → Add New → Upload Plugin, then activate it.
3. Go to CheckMate → Settings → Payments.

Updates come through Cielo Cloud's license server from the GitHub releases, and need a license. Without one, everything keeps working and you see when a new version exists.

== Frequently Asked Questions ==

= Do I need an online provider? =

No. A payment link or a Tithe.ly or Pushpay giving page works with no provider keys; staff tick Paid on each registration.

= How do refunds work? =

You refund in the provider's own dashboard; CheckMate never sends money back. The add-on notices refunds and chargebacks by itself: Stripe (through its webhook) and Mollie at once, PayPal, Square and Razorpay within a day. A full refund or a chargeback marks the registration not paid and logs it; a part refund stays paid and shows the amount. With Authorize.net, Braintree, giving buttons and payment links, staff untick Paid.

= What happens if I deactivate the add-on? =

Registration keeps working without prices or Pay buttons. Your payment settings and paid records stay until you delete the add-on, which removes them.

== Changelog ==

= 0.1.0-beta.3 =
* Fix: "update now" no longer stops with "The license server did not answer". When the license server or GitHub can't be reached, a licensed site installs the update it was already offered, still checked against its SHA-256.

= 0.1.0-beta.2 =
* Feature: refunds and chargebacks show up by themselves. A full refund or a chargeback marks the registration not paid and logs it; a part refund stays paid and shows the amount. Stripe and Mollie at once, PayPal, Square and Razorpay within a day.
* Fix: Check for updates link on the Plugins screen.

= 0.1.0-beta.1 =
* Feature: first preview. Prices and Pay buttons for CheckMate registration (moved out of CheckMate), with Stripe, PayPal, Square, Authorize.net, Braintree, Mollie and Razorpay, Tithe.ly and Pushpay giving buttons, and payment links.
