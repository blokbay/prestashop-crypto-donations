# Blokbay Crypto Donations – Decentralized USDT & USDC Payments for PrestaShop

> **Decentralized crypto payment gateway** by [Blokbay](https://blokbay.com/crypto-payment-gateway): non-custodial, each payment is settled on the blockchain and goes straight to your own wallet, never to a Blokbay wallet. The 1% fee is withheld in the same transaction.

**All Blokbay crypto payment plugins and guides: https://blokbay.com/crypto-payment-gateway#plugins**

A "Donate in crypto" block and page for any PrestaShop shop: suggested amounts, a custom amount between a minimum and a maximum, an optional purpose and email, then a thank-you message. Donors pay in USDT, USDC, ETH, BTC or SOL from a wallet or an exchange; each donation goes straight to your wallet. Blokbay never holds the funds and withholds a fixed 1% per donation. No monthly cost, no documents to send.

## Safe amounts
The form only sends which suggested amount the donor chose, or the custom amount; the module takes the amount, the currency and the purposes from its settings, checks the custom amount against the minimum and the maximum, and protects the form with a token. A light limit stops more than 5 new donations from the same address in 10 minutes. Webhooks are signed (HMAC SHA-256, 5 minute tolerance) and the amount and currency are checked before a donation is marked paid.

## Install
1. Back office > Modules > Module Manager > **Upload a module** > `blokbay-crypto-donations-prestashop.zip` (folder `blokbaydonations`).
2. **Configure**: click **Connect with Blokbay** (or start with just a wallet and an email): keys and webhook are set up for you; with the Blokbay crypto payments module or another Blokbay module already connected this page shows the status of that account and the keys are shared (API keys by hand under Advanced settings). Then currency, suggested amounts, custom amount, minimum and maximum, purposes, texts (per language), email field, block on the home page.
3. Webhook: one URL per Blokbay account. With the `blokbay` module keep its URL; otherwise set the URL shown on the module page.
4. Show the block: on the home page (option), on the donation page `/module/blokbaydonations/donate`, or anywhere with `{widget name='blokbaydonations'}` or the hook `displayBlokbayDonate`.

## In the back office
The module page lists the donations with date, amount, purpose, optional email, status (waiting for payment, paid, not paid in time, to check) and blockchain transaction, with the paid total per currency. No order and no customer account are created.

Amounts in USD, EUR, GBP, CHF, JPY, CAD, AUD, SGD, HKD or AED; the donor pays in crypto at the current exchange rate. Bitcoin is offered from the equivalent of 100 USD.

License: MIT (see LICENSE).

## Test mode

In the Blokbay dashboard ([Payments on your site](https://blokbay.com/dashboard/gateway)) turn on Test mode. It is off by default and turns off on its own after 24 hours. While it is on, the payments your site creates are test payments: the payment page says TEST, shows no address or QR code and has a "Simulate payment" button, which sends your site the usual payment.paid webhook with "test": true. No money moves and no fee is charged.

Warning: while test mode is on, real donations on your site can also be completed without any payment. Turn it off before you go back to real sales.

A real payment of 1 USD with USDC on Polygon or Base also stays available, for a few cents of network fee.
