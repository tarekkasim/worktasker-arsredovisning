# WorkTasker Årsredovisning

En kostnadsfri webbläsarversion av [Gredor Frontend](https://github.com/GredorTools/gredor-frontend) med WorkTaskers eget gränssnitt. Originalets AGPLv3-licens, tilläggsklausul och NOTICE bevaras. Den här repon är den modifierade källkoden.

## Omfattning
- K2, mindre aktiebolag utan revisor. Kontrollera alltid innehållet själv.
- SIE-import, redigering, lokal lagring, förhandsgranskning och fil/PDF/iXBRL-export.
- Ingen BankID-inloggning, automatisk företagshämtning, digital inlämning eller myndighetsvalidering i denna version.

## Bygg
Node.js 24 och npm: `npm ci`, `npm run build`. Publicera den statiska katalogen `dist`. Ingen betalserver krävs för frontenden. Se LICENSE, LICENSE-ADDITIONAL och NOTICE.
