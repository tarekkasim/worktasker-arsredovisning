# WorkTasker Årsredovisning

En kostnadsfri webbläsarversion av [Gredor Frontend](https://github.com/GredorTools/gredor-frontend) med WorkTaskers eget gränssnitt. Originalets AGPLv3-licens, tilläggsklausul och NOTICE bevaras. Den här repon är den modifierade källkoden.

## Omfattning
- K2, mindre aktiebolag utan revisor. Kontrollera alltid innehållet själv.
- SIE-import, redigering, lokal lagring, förhandsgranskning och fil/PDF/iXBRL-export.
- Ingen BankID-inloggning, digital inlämning eller myndighetsvalidering. Företagsnamn kan hämtas från SCB om serverintegrationen är konfigurerad.

## Bygg
Node.js 24 och npm: `npm ci`, `npm run build`. Publicera den statiska katalogen `dist`. Ingen betalserver krävs för frontenden. Se LICENSE, LICENSE-ADDITIONAL och NOTICE.

## SCB:s allmänna företagsregister (valfri integration)

- Dokumentation: https://apiafr.scb.se/ (uppslag via `/v1/juridiskaenheter/{peOrgNr}/full` och `X-API-Key`).
- Server: PHP med cURL och TLS på WorkTaskers cPanel. Publicera `dist/api/scb-company.php` som PHP, aldrig som nedladdningsbar källkod på en statisk server. Installera inte funktionen på nginx utan PHP-backend.
- Lägg API-nyckeln som ren text i katalogen `.worktasker-scb/api-key` **utanför dokumentroten**, direkt i dess överordnade katalog. Katalogen ska ha behörighet 0700, filen 0600 och vara åtkomlig för sajtens PHP-process. Spara inte nyckeln i repository, VITE-variabler, JavaScript, zip-arkiv eller offentliga loggar.
- Katalogen måste vara skrivbar av PHP för en gemensam spärrfil `lookup.lock`. Uppslaget använder högst ett SCB-anrop per sekund och tillåter endast uppslag av juridiska enheter med kontrollsiffergiltigt organisationsnummer via same-origin POST. Det returnerar bara organisationsnummer och företagsnamn, inte SCB:s hela svar. Vid verklig publik trafik bör även webbhotellets per-klientbegränsning aktiveras för endpointen.
- SCB ersätter inte Bolagsverkets inlämnings-API och verifierar inte räkenskapsperioder, K2-behörighet eller undertecknare. Användaren kontrollerar namnet och kan alltid fylla i det manuellt.

### Verifiering före produktionssättning

1. Bygg med `npm ci` och `npm run build` och kör befintliga Cypress-tester.
2. Kontrollera PHP-syntax med `php -l dist/api/scb-company.php`.
3. Installera först på testdomänen med fungerande HTTPS. Konfigurera den privata nyckelfilen.
4. Skapa ny årsredovisning, hoppa över SIE, ange ett giltigt organisationsnummer och klicka Hämta från SCB. Bekräfta att korrekt företagsnamn visas och sparas i årsredovisningen.
5. Testa även SIE-import med förifyllt organisationsnummer: befintligt namn får inte ersättas utan bekräftelse. Testa ogiltigt nummer, uteblivet svar, saknad nyckel, felaktig nyckel och upprepade klick. Namn och årsredovisning ska fortfarande kunna fyllas i manuellt vid fel.
6. Inspektera webbläsarens nätverkstrafik: bara organisationsnummer skickas till WorkTaskers server; inget SCB-token eller rått SCB-svar syns. Säkerställ att nyckelfilen inte kan hämtas över HTTP och att PHP-fel inte läcker information.
