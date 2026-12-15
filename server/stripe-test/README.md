# WorkTasker Stripe – intern testkassa

Isolerad Stripe Checkout-sandbox, inte ett produktionsbetalflöde. Den aktuella årsredovisningen lämnas oförändrad. Ingen riktig betalning eller PDF-upplåsning kan ske här.

## Installationskrav
- PHP 8.1+ med cURL, JSON och sessioner, HTTPS.
- Stripe-sandbox för WorkTasker AB. Använd endast en servernyckel med testprefix och minsta erforderliga behörigheter.
- Placera index.php och payment.php i domänens /betalning-test/ (inte testfilen).
- Skapa den privata filen .worktasker-stripe-test.json i kontots hemkatalog utanför webbroten, med filrättigheter 0600. Fyll i test_key och access_hash (password_hash för en unik stark testkod). Inga nycklar eller testkoder i GitHub, chatt eller frontend.
- Testa med Stripes dokumenterade testkort. Använd aldrig riktiga betalningsuppgifter.
- Avstängd utan korrekt konfiguration. Servern verifierar belopp, valuta, status, testläge och referens direkt hos Stripe.

## Innan produktion
- Beständig orderdatabas och identifiering av köpare samt rättighet per organisationsnummer och räkenskapsår; idempotent fulfillment från signaturverifierade webhooks, hantering av återbetalningar och misslyckade betalningar.
- Säker serverside-export eller uttryckligt accepterad begränsning av klientbaserad utskrift (nuvarande webbapp kan inte garantera ett tekniskt fullständigt exportlås).
- Fastställ köpvillkor, integritetsinformation och kvitto/faktura med korrekt moms.
- Testa hela export-, betalnings-, återgångs- och återställningsflödet, kontrollera behörigheter, skydd mot upprepade sessioner och missbruk.
- Aktivera aldrig riktiga betalningar innan ägaren har bekräftat och testflödet godkänts.
