# Kostnadsfri BankID-signering

Endast de publika kostnadsfria sidorna används: https://elektronisksignering.se/signera-direkt/ för en undertecknare och https://min.ebox.nu/v2.htm för flera. Integrera inte avgiftsbelagt Websign/EBOX, automatisera inte interna gränssnitt och aktivera inte abonnemang. Se produktägarens beslut i PR #2.

1. Spara och granska årsredovisningen (befintliga betalnings- och exportkontroller oförändrade).
2. Steg 5: öppna rätt gratistjänst i en ny flik. Vid flera: skapa delningslänk och skicka den till rätt undertecknare. WorkTasker skickar inte mejl automatiskt.
3. Ladda ner signerad original-PDF från tjänsten när alla har skrivit under. Vid flera kräver Min eBox att skaparen själv signerat för att kunna ladda ner andras signaturer.
4. Gå tillbaka till WorkTasker. Välj eller dra in PDF-filen. Filen stannar i webbläsarens minne. Steg 5 kan återupptas i samma flik för exakt samma rapportversion; filen och inbjudningsuppgifter sparas inte vid stängning.
5. Kontrollera rätt bolag, räkenskapsår, innehåll och alla signaturer i en PDF-läsare med signaturkontroll. WorkTasker gör endast en grundläggande PDF-formatkontroll (storlek, header, slutmarkör). En PDF som passerar kontrollen kan vara osignerad. Manuell kryssruta är inte kryptografisk verifiering. Spara originalet, som laddas ner byte för byte utan konvertering.

## Acceptanstest
- Desktop och mobil: kontrollera att WorkTasker-fliken stannar kvar och att både gratislänkarna fungerar. Ingen automatisk retur eller leverantörscallback finns dokumenterad för gratisversionen.
- Testa samma rapport efter stängning av guiden och efter omladdning i samma flik. En ändrad rapport ska börja från början.
- Testa ogiltig PDF, osignerad PDF, verklig signerad PDF, flera signatärer, dra-och-släpp, lokal förnyad nedladdning samt borttagning. Kontrollera att mottagen fil aldrig visas som verifierad av WorkTasker.
- Kontrollera att inga dokument eller kontaktuppgifter skickas till WorkTasker eller lagras automatiskt; originalfilen måste sparas på kundens egen enhet.
- Genomför verklig BankID-signering i testmiljön före release; automatiserade tester får inte kontakta signeringstjänsten.
