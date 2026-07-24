# U.CASH Pay for CS-Cart

Accept crypto and card payments in your CS-Cart (or CS-Cart Multi-Vendor) store through
[U.CASH Pay](https://pay.u.cash). Buyers pay at the hosted U.CASH Pay checkout; paid orders
are confirmed automatically with no manual reconciliation.

## Set up your pay.u.cash account

You need a free U.CASH Pay account and a store before this plugin can accept payments. Settlement is non-custodial: crypto goes straight to addresses you control.

1. **Sign up** at [pay.u.cash](https://pay.u.cash) with your email and password, then click the verification link in the email U.CASH Pay sends you.
2. **Set your receive addresses.** Go to **Settings → Addresses** and enter a wallet address for each coin you want to accept. You can also use ENS, Unstoppable Domains, or FIO names instead of raw addresses. This is where crypto payments settle.
3. **Create a store.** Go to **Account → Stores**, click **+ Add Store**, name it (for example, after this platform), and create it.
4. **Copy the store credentials.** In that store's row, copy the **Store Cloud Token** and the **Store Webhook Secret**. Use the store-level token, not the account-wide one.
5. **Set the webhook URL.** Paste this plugin's webhook callback URL (shown in the plugin settings below) into the store's **Store Webhook URL** field, save, then click **Test Webhook** to confirm U.CASH Pay can reach your store.

Then paste the **Store Cloud Token** and **Store Webhook Secret** into the plugin configuration fields described below.

> To also accept fiat cards, connect your own Stripe account under **Settings → Payment processors**. Cards run non-custodially through Stripe.

## How it works

1. Buyer places an order and selects **U.CASH Pay**.
2. CS-Cart calls the addon controller (`mode=redirect`), which uses the SDK to create a
   U.CASH Pay transaction and redirect the buyer to the hosted checkout.
3. After paying, the buyer is sent back to the store receipt (`mode=return`).
4. U.CASH Pay sends an HMAC-signed settlement webhook to `mode=webhook`. The plugin verifies
   the signature, reconciles amount and currency, and flips the order to **Complete**.

## Requirements

- CS-Cart 4.x (or Multi-Vendor) running on **HTTPS**.
- PHP 7.2+ with the `curl` extension.
- A free [U.CASH Pay](https://pay.u.cash) account.

## Install

1. Copy the `app/addons/ucashpay/` directory into your CS-Cart install at `app/addons/ucashpay/`, or zip the folder and upload it via **Add-ons → Manage add-ons → Upload add-on**.
2. In the CS-Cart admin, go to **Add-ons -> Manage add-ons** and click **Install** on
   **U.CASH Pay**.
3. Go to **Administration -> Payment methods**, add a new payment method, and set its
   processor to **U.CASH Pay**.

## Configure

1. In U.CASH Pay -> **Account -> Stores**, create a store for this CS-Cart install and copy its
   **Cloud token** and **Webhook secret**.
2. In CS-Cart -> **Add-ons -> U.CASH Pay**, paste them into **Cloud token** and
   **Webhook secret**, then set the **U.CASH Pay URL** (default `https://pay.u.cash`).
3. Set the store's **Webhook URL** (from U.CASH Pay -> **Account -> Stores -> [your store] -> Edit**)
   to:

   ```
   https://YOUR-STORE/index.php?dispatch=payment_notification.webhook&payment=ucashpay
   ```

   (Some CS-Cart installs use the SEO-friendly equivalent
   `https://YOUR-STORE/ucashpay/webhook`; both routes hit the same controller `mode=webhook`.)
4. Save, then place a test order.

## Files

- `app/addons/ucashpay/addon.xml` addon metadata + settings.
- `app/addons/ucashpay/controllers/frontend/ucashpay.php` the payment flow controller
  (redirect, return, webhook).
- `app/addons/ucashpay/schema/payments/ucashpay.php` registers the payment processor.
- `app/addons/ucashpay/PayUCashIntegration.php` the shared SDK.

## Multi-store

One U.CASH Pay store per CS-Cart install. Running several integrations? Create one store each
in U.CASH Pay -> **Account -> Stores**; each gets its own Cloud token, Webhook secret, and
Webhook URL.

## Support

[https://u.cash](https://u.cash)

(c) 2015-2026 U.CASH. All rights reserved.
