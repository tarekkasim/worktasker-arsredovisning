# GDPR: tekniska gallringsrutiner och leverantörer

Föreslagen rutin, 2026-12-18. Ändra inte produktion förrän ägaren har bekräftat gallringen och syntetiskt test samt dry-run har godkänts.

| Data | Tid och åtgärd |
|---|---|
| Pseudonyma förfrågningsbegränsningar | Gallras efter 7 dagar. |
| Webhook-ID och mottagningstid | Gallras efter 90 dagar (utanför Stripes normala återförsöks- och manuella omsändningsfönster). |
| Betalda, återkallade och obetalda order | Raderas inte av skriptet. Separat bedömning av behov för leverans, återbetalning, bedrägeriskydd, anspråk och bokföring. |
| Rapporter och SIE | Lokala i användarens webbläsare; kunden kontrollerar sina egna filer. |
| Backuper | Ordinarie sju dagliga lokala kopior; MissHosting-kopior enligt deras egen bekräftade rutin. Gamla säkerhetskopior kan innehålla ännu ej utfasade uppgifter. |
| Support och allmänna webbserverloggar | Inventera perioder, begränsa åtkomst och fastställ gallring med leverantören. |

## Drift
Installera `gdpr-retention.php` utanför webbroten med åtkomst endast för kontot. Kör först `php gdpr-retention.php --self-test` och `php gdpr-retention.php test --dry-run` samt `php gdpr-retention.php live --dry-run`. Kontrollera endast antal, inte innehåll. Efter uttryckligt godkännande, schemalägg test och live separat med `--apply` dagligen. Spara logg med antal, utan identifierare. Verifiera dry-run och efterföljande körningar, kontrollera även backupcykler och loggretention. Ingen gallring av tabellen orders, inget anrop till Stripe, inga nycklar eller kortdata. SQL-transaktion och secure_delete; ingen garanti om fysisk radering ur lagringsmedia, WAL eller säkerhetskopior.

## Biträdesavtal och mottagare
- Stripe: DPA ingår enligt [Stripe FAQ](https://stripe.com/se/legal/dpa/faqs) i Stripe Services Agreement. Granska aktuell [DPA](https://stripe.com/legal/dpa), rollfördelning och internationella överföringar; dokumentera aktuell avtalsversion och användarens avtal.
- MissHosting: [supporten behöver lämna ett separat biträdesavtal](https://misshosting.help/sv/articles/267684-gdpr). Begär avtalet, underbiträden och överföringsvillkor, granska före undertecknande. Avtal ej verifierat som undertecknat.
- SCB: frivilligt företagsuppslag; kontrollera roll och API-villkor. TellusTalk: extern separat signeringsleverantör; granska ansvarsfördelningen enligt verkligt flöde. Inget biträdesavtal antas automatiskt gälla när en leverantör är självständigt personuppgiftsansvarig.
- Övrigt: e-post, externa illustrationer och serverloggar inventeras. Se [IMY om biträdesavtal](https://www.imy.se/verksamhet/dataskydd/det-har-galler-enligt-gdpr/personuppgiftsansvariga-och-personuppgiftsbitraden/personuppgiftsbitradesavtal/).

Bevara räkenskapsinformation enligt tillämpliga krav och bedöm separat vilka ordermetadata som behövs. Dokumentera rättsliga grunder, bevarandetider, säkerhetskopior och registrerades rättigheter. Den här rutinen är en teknisk delåtgärd, inte en fullständig GDPR-certifiering.
