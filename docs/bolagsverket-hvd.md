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

## Reviewed historical comparison preview

The second milestone adds **Förvaltningsberättelse → Flerårsöversikt → Jämförelsetal från Bolagsverket**. Read-only inspection of actual registered K2 filings verified the 2017-09-30 taxonomies, organisation scheme, duration/instant contexts and SEK/pure units. The repository's 2021-10-31 taxonomy definitions also specify these three concepts. The allowlist is intentionally limited to the supported 2017 and 2021 K2 namespaces. Newer taxonomy variants, K3, multiple XHTML documents, PDF, ambiguous facts and unsupported transformations remain manual until verified.

The compare action rechecks the filing ID and its registered period. It parses bounded XHTML without rendering or external network access; validates entity, period, currency, unit, dimensions, allowed taxonomy and duplicate consistency; and normalizes decimal scale and sign without float rounding. Only three named metrics are returned. The UI provides source/registration date and a conflict warning against existing values, requires explicit individual selection, and fills empty previous-year cells only. It never creates a year, changes current-period values or silently replaces SIE-derived values. No source archive is persisted beyond the private temporary ZIP during parsing.

Deploy the additional comparison-lib.php alongside the reviewed server history.php; do not activate the new build before positive real-data and negative security tests, synthetic browser tests and test-environment verification. Older real documents can provide only the years actually present; no missing-year estimation, no inference from approximate periods. 
