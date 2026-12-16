# WorkTasker report orders — staging only until acceptance

The existing isolated Stripe test checkout passed on 15 December 2026. This is a separate order and entitlement layer; it is **not deployed, verified in a real Stripe account, or ready to charge customers**.

* Actual financial report data stays in the customer's browser. The service receives a report fingerprint and browser-generated random order token; only the token hash is stored. The fingerprint is random and mapped locally to organisation number/fiscal year. New drafts or corrections in the same browser for the same company/year reuse the purchase; a different fiscal year is a different purchase. Save the private recovery reference to reuse the payment in another browser.
* The draft remains free. In the hosted UI, print/final-file/iXBRL export will ask the API to verify the payment before proceeding. This is not a DRM mechanism: the AGPL client renders locally and can be modified by users. Do not promise tamper-proof export or charge for the freedom to use the open source.
* Test and live records and keys are separate. Client gating defaults OFF. Deploy the backend to a test/staging location accessible as /betalning/ before turning on the frontend flag. Never activate the public paid UI until account approval, user-facing terms, refund/recovery flow, retention, privacy notice and end-to-end testing are complete.
* Server: PHP 8.4 with cURL, PDO SQLite and HTTPS. Deploy only index.php and lib.php to /home/ACCOUNT/arsredovisning.worktasker.se/betalning/. Keep the configuration and databases outside the web root, 0600, with parent directory accessible only to the account. Do not commit credentials.
* Create the private file /home/ACCOUNT/.worktasker-stripe-orders.json with fields:
  - enabled: false until correctly provisioned
  - mode: test
  - key: a newly rotated restricted Stripe test key (Checkout Sessions write/read, Payment Intents read, Charges read required; verify exact permissions)
  - webhook_secret: test webhook signing secret; **not** API key
  - test_access_hash: SHA-256 hash of a newly generated 256-bit hex internal test code (never a human password)
  - live_review_complete: false
* Configure a Stripe test webhook at https://arsredovisning.worktasker.se/betalning/ with checkout.session.completed, checkout.session.async_payment_succeeded, checkout.session.expired, charge.refunded and charge.dispute.created. It verifies the raw signed body, timestamp and event mode; completion is independently fetched via Stripe, including expanded payment_intent.latest_charge. Paid access is revoked on a refund/dispute and checked again before each final export.
* Test the correct and incorrect amounts, expired/abandoned session, duplicate clicks, invalid signature, replay, refund/dispute, browser reopening, different report ID, same report edits, lost browser storage, and a real Stripe sandbox event. A customer can save a private recovery-reference file and restore it with the same report. Test backup/restore and establish a support recovery process if both browser storage and backup are lost.
* On production, create a **distinct** restricted live key and live webhook secret. Keep live_review_complete false until Stripe approves the business, the public pricing/consumer terms are confirmed, actual payment receipt/customer email settings are reviewed, and the staging acceptance checks pass. No automatic test receipt emails are expected; use Stripe's sandbox dashboard to verify the receipt link.
* Enable a production rate limit/WAF ahead of the endpoint and monitor error rates. Database backups must be private and retained according to the agreed accounting/privacy retention policy. The rate-limiter database contains a hashed address, not the raw IP. Establish periodic pruning before launch. The API exposes only a customer's own order when the matching token and report fingerprint are presented.
* Export UI flags in config.js: VITE_WORKTASKER_PAID_EXPORT=true and VITE_WORKTASKER_ORDER_MODE=test for a private staging build; production mode must be live. Do not set these on the existing public free beta yet.

The private admin CLI history.php may be run from a non-public directory: php history.php test (or live). It exports order identifiers, status, UTC timestamps, amount and mode; it does not print payment tokens, report fingerprints, card data or receipt URLs.

## Pricing (16 December 2026)
New orders cost SEK 999 excluding 25% VAT (SEK 1,248.75 inclusive; 124875 öre). The database stores the amount per order. Existing orders migrate to their original SEK 248.75 inclusive; a pending legacy checkout must be replaced with a fresh order. Historical payments remain verifiable at their agreed amount. Deploy frontend and API together in staging; do not activate live payments yet.
