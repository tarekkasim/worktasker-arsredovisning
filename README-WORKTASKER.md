# WorkTasker Årsredovisning

En kostnadsfri webbläsarversion av [Gredor Frontend](https://github.com/GredorTools/gredor-frontend) med WorkTaskers eget gränssnitt. Originalets AGPLv3-licens, tilläggsklausul och NOTICE bevaras. Den här repon är den modifierade källkoden.

## Omfattning
- K2, mindre aktiebolag utan revisor. Kontrollera alltid innehållet själv.
- SIE-import, redigering, lokal lagring, förhandsgranskning och fil/PDF/iXBRL-export.
- Ingen BankID-inloggning, automatisk företagshämtning, digital inlämning eller myndighetsvalidering i denna version.

## Bygg
Node.js 24 och npm: `npm ci`, `npm run build`. Publicera den statiska katalogen `dist`. Ingen betalserver krävs för frontenden. Se LICENSE, LICENSE-ADDITIONAL och NOTICE.

## Säker publicering
- Använd den bygggenererade `dist/index.html` som mall. Ändra aldrig URL:en till den hashade ES-modulen (`assets/index-*.js`) med t.ex. `?v=...`: andra byggda moduler importerar exakt samma URL utan frågesträng. Olika URL:er laddar appen två gånger och kan riva ned Vue-gränssnittet vid lazy imports (QA #3). Cachebrytning sker redan med filnamnets hash. Sätt vid behov cachekontroll på HTML, inte frågesträng på modulfilen.
- Behåll testmiljöns särskilda konfiguration och märkning; kontrollera efter publicering i riktig webbläsare: exempelrapport → färdigställ → redigerbar kopia → PDF → steg 5 → stäng/öppna igen. Publicera inte produktion förrän verklig stagingkontroll passerat.
