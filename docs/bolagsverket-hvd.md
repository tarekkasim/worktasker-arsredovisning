# Bolagsverket – Värdefulla datamängder

This draft prepares a server-only company name lookup. It is not enabled or deployed.

- Separate test/live client credentials, stored in the account home outside every webroot as `.worktasker-bolagsverket-test.json` or `.worktasker-bolagsverket-live.json`.
- JSON keys: `client_id`, `client_secret`. File permission 0600. Never commit actual credentials or copy them into front-end configuration, logs or public files. Decrypt the supplied ZIP locally or in a restricted environment.
- OAuth2 Client Credentials, scope `vardefulla-datamangder:read`; POST organisationer. Endpoints are fixed by environment in the adapter.
- Restrict public requests to same-origin, validated Swedish organisationsnummer, and a shared per-environment rate limit below the documented 60 requests/minute. Cache access tokens safely on the server before broader use; never expose tokens or upstream errors to clients.

## Activation checklist

1. Confirm which Bolagsverket key pair is supplied (test or production); obtain test keys separately if needed.
2. Confirm endpoints and sample response against current Bolagsverket OpenAPI documentation in its developer portal.
3. Add the adapter to the existing server-side lookup under the existing rate and input protections; return the authoritative source label, retain SCB fallback and manual entry. Preserve any user-entered company name until confirmed.
4. Test OAuth authentication and actual test organisation lookup on test hosting, plus error handling for unavailable data, malformed responses, timeouts, missing credentials and rate limits.
5. Review the customer interface in both lookup locations, run CI regression and formally approve production.
6. Deploy only the reviewed server files manually to test then production; the static deployment script does not copy PHP endpoints. Verify production with the intended real company number, check logs contain no secrets, and retain SCB/manual fallback.

Official documentation: https://bolagsverket.se/apierochoppnadata/hamtaforetagsinformation/vardefulladatamangder/apiforvardefulladatamangder.5513.html
Developer portal: https://portal.api.bolagsverket.se/devportal/apis/ff8f9a91-1fdd-4705-8836-c1906581162f

## First user-facing milestone

Grunduppgifter → Företagsinformation → Tidigare årsredovisningar. `scb-lookup/history.php` lists document IDs, period end dates and registration dates, and allows authenticated server-side retrieval of the selected ZIP. It does not extract/execute the archive, change the draft, or replace SCB. The endpoint requires the same origin and validates the organisation; it rechecks the document against the organisation list before download. Ten calls/minute per environment allow at most 30 upstream calls/minute. Deploy `bolagsverket.php`, `history-lib.php` and `history.php` alongside the existing SCB files, without replacing them. Do not merge until the actual schema, test credentials, and browser behavior are verified.

## Next milestone

Validate sample documents and their taxonomy, context/entity identifiers, accounting period, currency, scale, unit and sign. Reject ambiguous, malformed, group-only or unsupported reports. Present the historical values as suggestions with year/source and conflict indicators; apply selected fields only after explicit user approval, never overwrite current-year values. PDF-only and unsupported iXBRL must remain download-only. Compare reported prior-year balances with the SIE import without silently correcting bookkeeping.
