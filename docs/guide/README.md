# Taking payments with CheckMate Payments

For site administrators, CheckMate Managers, workspace admins and coordinators. CheckMate Payments is an add-on: it does nothing on its own, and every part of it sits on a CheckMate screen you already know. This guide goes through those screens in the order you set things up, and says which CheckMate setting each step depends on.

**On this page:** [How it fits into CheckMate](#how-it-fits-into-checkmate) · [Before you start](#before-you-start) · [1. Install](#1-install-the-add-on) · [2. Choose how people pay](#2-choose-how-people-pay) · [3. Payment settings](#3-payment-settings) · [4. A paid activity](#4-set-up-a-paid-activity) · [5. What people see](#5-what-people-see) · [6. Keeping track](#6-keeping-track-of-who-has-paid) · [7. Try it first](#7-try-it-before-you-go-live) · [8. Refunds](#8-refunds-cancellations-and-mistakes) · [9. Moving or removing](#9-moving-the-site-or-removing-the-add-on) · [Troubleshooting](#troubleshooting)

CheckMate's own guide is referred to below as [the CheckMate admin guide](https://github.com/qrussell/checkmate-checkin/blob/main/docs/guide/admins.md).

## How it fits into CheckMate

Payment is part of **registration**. People pay for a place they signed up for, so the add-on only shows up on activities that take registrations. Check-in, pickup codes and everything else in CheckMate work the same with or without it.

| What | Where in CheckMate | Who can use it | What the add-on adds |
|---|---|---|---|
| Is the add-on running | **CheckMate → Settings → Add-ons** | WordPress Administrators, CheckMate Managers | The status reads **Active (version …)** |
| Currency, giving buttons, provider keys | **CheckMate → Settings → Payments** (at the end of Settings) | WordPress Administrators, CheckMate Managers | The whole **Payments** section |
| Registration in a workspace | The workspace's **Settings** tab → **Modules** → **Registration** | Workspace owner and workspace admins | Nothing: it must be on for payment to appear |
| How an activity takes payment | The activity's screen → **Registration** section (wp-admin, or **Edit and registrations** in the app) | Roles with **Manage activities** (Workspace admin and Coordinator by default) | **Payment**, **Price per person**, **Payment page**, payment note |
| Who has paid | The activity's **Registrations** section | Roles with **Manage registrations and waitlist** (Workspace admin and Coordinator by default) | **Not paid yet** count, **Paid** column with a tick |
| Paying | The person's registration page (the link in their confirmation) | Anyone with that link, signed in or not | The **Payment** box with a Pay button |
| Records | The workspace's **Log**, the registrations **CSV** | Roles with **View reports, export CSV** | Paid and not-paid entries, **Paid** and **Amount paid** columns |

The settings in **CheckMate → Settings → Payments** are site-wide: every workspace uses the same currency, giving buttons and provider accounts. Each activity then picks one of them.

## Before you start

Check these in CheckMate first. Each one is a CheckMate setting, not an add-on setting.

1. **CheckMate 0.1.0-beta.22 or later.** That version added the add-on API. With an older CheckMate the add-on stays switched off and **Settings → Add-ons** says to update CheckMate.
2. **HTTPS on the whole site.** Payment providers send people back to your site, and Stripe and Mollie send their webhooks to it. Most providers refuse a plain `http://` return address on a live account. CheckMate already needs HTTPS for phones (see [Installing CheckMate](https://github.com/qrussell/checkmate-checkin/blob/main/docs/INSTALL.md)).
3. **The Registration module is on** in the workspace (its **Settings** tab → **Modules**). Switching Registration off hides the activity's Registration section, and with it everything about payment. See [Workspace settings](https://github.com/qrussell/checkmate-checkin/blob/main/docs/guide/admins.md#workspace-settings).
4. **Who can use its links** in the same tab. Guests can only register, and so pay, when it is **Anyone with the link**. With **Signed-in site members** or **Invited people only**, people sign in first; paying works the same after that.
5. **Messages reach people.** The Pay link goes out in the confirmation message, by app notification, email or text, whichever CheckMate uses for that person. Make sure your site sends email (see [Settings](https://github.com/qrussell/checkmate-checkin/blob/main/docs/guide/admins.md#1-settings), App notifications and Text messages). People can always pay from the registration page right after they sign up, even when a message doesn't arrive.
6. **The right roles.** Whoever sets the price needs **Manage activities**; whoever ticks Paid needs **Manage registrations and waitlist**. Both are on for Workspace admin and Coordinator by default (see [Roles and what they allow](https://github.com/qrussell/checkmate-checkin/blob/main/docs/guide/admins.md#roles-and-what-they-allow)). Only WordPress Administrators and CheckMate Managers can see or change the payment settings and provider keys.

## 1. Install the add-on

1. Go to **CheckMate → Settings → Add-ons** and click **Download** next to CheckMate Payments, or download `checkmate-payments.zip` from the newest release on [GitHub](https://github.com/qrussell/checkmate-payments/releases). Use the asset named `checkmate-payments.zip`, not the "Source code" archives.
2. **Plugins → Add New Plugin → Upload Plugin**, choose the zip, **Install Now**, then **Activate**. WordPress only lets you activate it while CheckMate is active, because the add-on lists CheckMate as a required plugin.
3. Back in **CheckMate → Settings → Add-ons**, CheckMate Payments now reads **Active**, and a **Payments** section appears at the end of the Settings page.

Updates arrive in **Dashboard → Updates** like any other plugin.

## 2. Choose how people pay

There are three kinds of payment. Each activity uses one, and different activities can use different kinds.

| Kind | Good for | Marked paid by | What you need |
|---|---|---|---|
| **Link to a payment page** | A page you already use: Kindrid, a bank's pay page, a church management system's giving form | Staff, with the **Paid** tick | Only the link, typed on the activity |
| **Tithe.ly or Pushpay giving page** | Churches that already take gifts there | Staff, with the **Paid** tick | Your giving page link, set once in Settings |
| **Online provider**: Stripe, PayPal, Square, Authorize.net, Braintree, Mollie or Razorpay | Paying by card or wallet right after signing up | The provider, on its own | An account with the provider and its API keys in Settings |

Tithe.ly and Pushpay have no public payments API, so CheckMate can't hear back from them. They work like a payment link with a ready-made button.

With an online provider, people always pay on the provider's own page or in its own secure fields. Card numbers never reach your site, so the add-on adds nothing to your site's card-security (PCI) scope beyond what a link to the provider would.

Which provider? Use the one your organization already has an account with. If you have none:

| Provider | People can pay with | Where it works best |
|---|---|---|
| Stripe | Card, Apple Pay, Google Pay | Most countries; simplest to set up, and with its webhook it confirms payments even when people close the page too soon |
| PayPal | PayPal, Venmo (US), card | Families who prefer PayPal |
| Square | Card, Apple Pay, Google Pay, Cash App Pay | Churches that already use Square at a book table or café |
| Authorize.net | Card, eCheck | Organizations with an existing merchant account |
| Braintree | Card, PayPal, Venmo | Organizations with an existing Braintree account |
| Mollie | iDEAL, Bancontact, card and other European methods | Europe (EUR, GBP, CHF) |
| Razorpay | UPI, card, netbanking, wallets | India (INR) |

## 3. Payment settings

Go to **CheckMate → Settings** and scroll to **Payments** (the link **Connect payment providers or set up giving buttons in Settings** on any activity's Payment row goes straight there). Fill in what you need and click **Save payment settings**. Everything else on the page saves separately, with its own button.

### Currency

One currency for the whole site: US dollar (the default), Canadian dollar, Mexican peso, euro, British pound, Australian dollar, New Zealand dollar, Indian rupee, South African rand or Swiss franc. Prices on activities, the amount on the Pay box and amounts sent to providers all use it.

Pick a currency your provider account accepts. Razorpay takes mostly INR, Mollie mostly EUR, GBP and CHF, Square only the currency of your Square location's country, and Authorize.net and Braintree the currency of your merchant account. If a provider refuses the currency, the person sees **The payment page could not be opened** and the workspace Log records the provider's reason (see [Troubleshooting](#troubleshooting)).

### Tithe.ly and Pushpay giving buttons

For each one you use:

- **Giving page link**: your giving page, such as `https://tithe.ly/give?c=1234567` or `https://pushpay.com/g/yourchurch`. Where the page accepts an amount or a note in its address, add `{amount}` or `{code}`, and CheckMate fills in the amount due and the registration's confirmation code for each person.
- **Button text**: what the Pay button says, up to 40 characters. Left empty, it reads **Give with Tithe.ly** or **Give with Pushpay**.

Once a link is saved, activities can choose that giving page. Leave both empty if you don't use them.

### Online providers

Each provider has its own row. Paste its keys and save. A provider whose required keys are all filled in shows **Connected** under its name, and only connected providers are offered on activities.

How the key boxes behave:

- **Secret keys are never shown again** after saving. The box says **Saved. Type to replace it.** Leave it empty to keep the saved key, type a new one to replace it, or tick **Remove** to clear it.
- **Sandbox (test payments only)** sends payments to the provider's test system. Use it with the provider's sandbox or test keys first (see [Try it before you go live](#7-try-it-before-you-go-live)), then untick it and paste the live keys.
- Keys are kept in the site's database and are never copied when you move the site (see [Moving the site](#9-moving-the-site-or-removing-the-add-on)).

| Provider | Paste into CheckMate | Where to find it | Also do this |
|---|---|---|---|
| **Stripe** | **Secret key**; **Webhook signing secret** (recommended) | Stripe Dashboard → **Developers → API keys**. A restricted key works if it can write Checkout Sessions. Test keys start with `sk_test_` (Stripe has no Sandbox tick; the key decides) | **Developers → Webhooks → Add endpoint**: the address shown under the box (`https://<your site>/wp-json/checkmate-payments/v1/stripe`), event `checkout.session.completed`; then paste its signing secret |
| **PayPal** | **Client ID**, **Secret** | developer.paypal.com → **Apps & Credentials** → **Create App** (needs a PayPal Business account) | Tick **Sandbox** with sandbox app credentials |
| **Square** | **Access token**, **Location ID** | Square Developer Console → your application → **Credentials**, and **Locations**. Payments go to that location | Tick **Sandbox** with the Sandbox access token |
| **Authorize.net** | **API Login ID**, **Transaction key** | Merchant Interface → **Account → Settings → API Credentials & Keys** | Turn on **Account → Settings → Transaction Details API**, or payments can't be confirmed. Tick **Sandbox** for a sandbox account |
| **Braintree** | **Public key**, **Private key**, **Merchant account ID** (optional) | Braintree Control Panel → **Settings → API → API Keys** | Merchant account ID only if you have several (one per currency, say); empty uses the default one, which sets the currency |
| **Mollie** | **API key** | Mollie Dashboard → **Developers → API keys**. A `test_…` key takes test payments only | Nothing: CheckMate gives Mollie its webhook address with each payment (only on a public https site) |
| **Razorpay** | **Key ID**, **Key secret** | Razorpay Dashboard → **Account & Settings → API keys**. `rzp_test_…` keys take test payments only | Nothing |

## 4. Set up a paid activity

Open the activity (in wp-admin under **CheckMate → Activities**, or in the app under **Manage activities** or **Edit and registrations**). In its **Registration** section, tick **Sign-up** if it isn't already (see [Registration](https://github.com/qrussell/checkmate-checkin/blob/main/docs/guide/admins.md#6-registration) in the CheckMate admin guide for dates, waitlist and questions). The add-on adds these rows:

- **Payment**: how people pay. The choices are **Link to a payment page (staff tick Paid)**, then each giving page saved in Settings (**Tithe.ly giving page from Settings (staff tick Paid)**), then each connected provider (**Stripe: card, Apple Pay and Google Pay, marked paid automatically**, and so on). A choice that isn't set up in Settings doesn't appear.
- **Price per person**, in the site's currency, such as `25.00`. Each registration owes the price times the people on it: a family registering three children for a $25 camp owes $75. Leave it empty for a free activity.
  - With an online provider the price is **required**: without one, no Pay button shows.
  - With a link or giving page it is optional. It is shown to people and fills in `{amount}` in the link.
- **Payment page**: only for **Link to a payment page**. Paste the page's address; `{amount}` and `{code}` in it are replaced with the amount due and the confirmation code, for example `https://example.org/give?amount={amount}&memo={code}`.
- **Payment note** (the box under it, for every choice): up to 200 characters shown above the Pay button and in the confirmation message, such as "Choose the Camp fund" or "Scholarships available, ask Pastor Ann".

Click **Save activity** (or **Create activity**). The payment fields save with it.

Good to know:

- **An activity takes payment** when it has an online provider and a price, or a payment link, or a giving page. Otherwise it is free, and no Pay box, Paid column or Not paid count appears.
- **If a provider is later disconnected** (its keys removed in Settings), its activities fall back to **Link to a payment page**. If they have no link either, they stop asking for payment. Check your paid activities after changing provider keys.
- **Switching the workspace's Registration module off** keeps every activity's payment settings, ready for when you switch it on again.

## 5. What people see

People register as usual (see [Registering for an event](https://github.com/qrussell/checkmate-checkin/blob/main/docs/guide/families.md#registering-for-an-event) in the families guide). The add-on adds a **Payment** box to their confirmation page:

- The amount, such as **$75.00 (3 × $25.00)**, and your payment note.
- With an online provider: **Pay by card** (Stripe, Square, Authorize.net, Braintree), **Pay with PayPal**, or **Pay now** (Mollie, Razorpay), and "You pay on Stripe's secure page, then come back here." They pay there and come back to **Payment received. Thank you!**
- With a link or giving page: **Pay now** (or your giving button text), which opens the page in a new tab, and a reminder to add their confirmation code if the page asks for a note.

The confirmation message (app notification, email or text) carries the same thing: **Pay $75.00 online:** with a link back to their registration page, or **Pay here:** with your payment page link and their code.

- **Guests pay too.** The link in their confirmation is the registration's own secret link, which stands in for a sign-in.
- **Waitlisted people don't pay yet.** When a place opens and they move up, their "you're in" message carries the Pay link.
- **They can come back later.** The Pay box stays on the registration page until it is paid, so someone who didn't pay right away can open their confirmation link and pay then.
- If they leave the provider's page without paying, the box says **Payment was not finished. You can try again.** If the provider hasn't confirmed yet, it says it will show within a few minutes.

## 6. Keeping track of who has paid

On the activity's **Registrations** section (wp-admin, or the app's **Edit and registrations**):

- **Not paid yet: N registrations** after the counts: confirmed registrations not marked paid. Waitlisted and cancelled ones aren't counted.
- The **Paid** column. For online payments it fills in by itself with the date, the provider and the amount, such as "Dec 18, 2026, Stripe $75.00". For links and giving pages, tick **Paid** once the payment shows up in your giving system; it records the date. Untick it to mark it not paid. People with **Manage registrations and waitlist** can tick; others see the text only.
- **Download CSV** adds **Paid** (date and time) and **Amount paid** columns.
- The workspace's **Log** records every change: "Registration V2K4G6 was paid online with Stripe: $75.00.", "Marked registration V2K4G6 paid." (with who did it) and "Marked registration V2K4G6 not paid." (see [The log](https://github.com/qrussell/checkmate-checkin/blob/main/docs/guide/admins.md#10-the-log)).
- To remind people who haven't paid, use **New group message** to everyone registered for the activity (see [Messages](https://github.com/qrussell/checkmate-checkin/blob/main/docs/guide/staff.md#messages) in the staff guide), and point them to the link in their confirmation.

A registration is marked paid online only when the provider confirms **the full amount due**.

## 7. Try it before you go live

1. In **CheckMate → Settings → Payments**, paste the provider's **test or sandbox** keys and tick **Sandbox** where there is one. Save; the provider shows **Connected**.
2. Make a test activity in a practice or test workspace with Sign-up on, the provider chosen and a small price.
3. Open its sign-up link in a private browser window, register yourself as a guest, and click the Pay button.
4. Pay with the provider's test card or sandbox buyer account (each provider's developer documentation lists them; Stripe's is `4242 4242 4242 4242` with any future date).
5. Check that you come back to **Payment received**, that the Registrations section shows the date and amount under **Paid**, and that the Log has the entry. With Stripe, also close the payment tab once after paying and check the webhook still marks it paid.
6. Swap in the live keys, untick **Sandbox**, save, and delete the test activity.

## 8. Refunds, cancellations and mistakes

- **Refunds are made in the provider's dashboard** (or in your giving system). CheckMate doesn't send money back. After a refund, untick **Paid** if the person no longer has a paid place.
- **Cancelling a registration doesn't refund it.** Refund in the provider's dashboard first, then cancel.
- **A wrong tick** can be unticked; both are in the Log with who did it.
- **Someone paid on the provider's page but shows Not paid**: see [Troubleshooting](#troubleshooting). If the provider shows the payment, tick **Paid** yourself.

## 9. Moving the site or removing the add-on

- **Moving to a new website** with CheckMate's site transfer (see [Move CheckMate to a new website](https://github.com/qrussell/checkmate-checkin/blob/main/docs/guide/admins.md#move-checkmate-to-a-new-website)) carries each activity's payment choice, price, link and note, the currency and the giving buttons. Provider keys never move: paste them again on the new site, and change the Stripe webhook address to the new site. Who has paid stays on the old site with the registrations; download the registrations CSV first.
- **Deactivating** the add-on hides everything about payment; nothing is lost, and activating it again brings it all back.
- **Deleting** the add-on (Plugins → Delete) removes its tables and settings for good: every activity's payment choice and every Paid record, and the provider keys. Download the registrations CSVs you want to keep first. CheckMate's own registrations are not touched.

## Troubleshooting

| What you see | Why, and what to do |
|---|---|
| No **Payment** row on an activity | The workspace's **Registration** module is off, or the add-on isn't active (**Settings → Add-ons**) |
| A provider isn't offered on the activity | It isn't **Connected**: a required key is missing in **Settings → Payments** |
| No Pay button for people | With a provider: the activity has no **Price per person**. With a link: **Payment page** is empty. Or the registration is on the waitlist |
| People see **The payment page could not be opened** | The provider refused to start the payment. The workspace **Log** has "*Provider* checkout for registration … could not start:" with the provider's reason. Usually a wrong or test key on a live site (or the reverse), the currency, or Sandbox ticked with live keys |
| Someone paid but it still says Not paid | Stripe (with the webhook) and Mollie confirm by themselves, and Braintree as it charges. Square, PayPal, Authorize.net and Razorpay confirm when the person comes back to the registration page, or the next time they open their confirmation link. **PayPal** only takes the money at that point, so if they closed the tab after approving, ask them to open their confirmation link soon: that finishes the payment. **Authorize.net** looks for the payment among the day's unsettled transactions, so ask them to come back the same day, and turn on the Transaction Details API. If the provider shows the payment, tick **Paid** yourself |
| Stripe payments are only marked when people come back | The webhook isn't set up, or its signing secret is wrong. Check the endpoint address and event in Stripe, and paste its signing secret again |
| Coming back from the provider shows a sign-in page or an old page | A caching plugin or Cloudflare is caching CheckMate pages. Exclude `/checkmate/` from the cache |
| Mollie payments are not marked on a test site | Mollie can't reach a local or `http://` site for its webhook. Payments are still checked when the person comes back |
| The amount doesn't match what you expected | The amount is **Price per person** times the people on the registration. Change the price before people register: a change doesn't alter what someone already paid |
