=== CheckMate Payments ===
Contributors: qrussell
Tags: checkmate, payments, stripe, paypal, registration
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: checkmate-checkin
Stable tag: 0.1.0-beta.1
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

== Installation ==

1. Install and activate CheckMate.
2. Upload `checkmate-payments.zip` in Plugins → Add New → Upload Plugin, then activate it.
3. Go to CheckMate → Settings → Payments.

Updates come from the GitHub releases, like CheckMate's.

== Frequently Asked Questions ==

= Do I need an online provider? =

No. A payment link or a Tithe.ly or Pushpay giving page works with no provider keys; staff tick Paid on each registration.

= How do refunds work? =

In the provider's own dashboard. Staff can untick Paid if needed.

= What happens if I deactivate the add-on? =

Registration keeps working without prices or Pay buttons. Your payment settings and paid records stay until you delete the add-on, which removes them.

== Changelog ==

= 0.1.0-beta.1 =
* Feature: first preview. Prices and Pay buttons for CheckMate registration (moved out of CheckMate), with Stripe, PayPal, Square, Authorize.net, Braintree, Mollie and Razorpay, Tithe.ly and Pushpay giving buttons, and payment links.
