# Kostnadsfri BankID-signering

Endast de publika kostnadsfria sidorna används: https://elektronisksignering.se/signera-direkt/ för en undertecknare och https://min.ebox.nu/v2.htm för flera. Integrera inte avgiftsbelagt Websign/EBOX, automatisera inte interna gränssnitt och aktivera inte abonnemang. Se produktägarens beslut i PR #2.

1. Spara och granska årsredovisningen (befintliga betalnings- och exportkontroller oförändrade).
2. Steg 5: öppna rätt gratistjänst i en ny flik. Vid flera: skapa delningslänk och skicka den till rätt undertecknare. WorkTasker skickar inte mejl automatiskt.
3. Ladda ner signerad original-PDF från tjänsten när alla har skrivit under. Vid flera kräver Min eBox att skaparen själv signerat för att kunna ladda ner andras signaturer.
4. Gå tillbaka till WorkTasker. Välj eller dra in PDF-filen. Filen stannar i webbläsarens minne. Steg 5 kan återupptas i samma flik för exakt samma rapportversion; filen och inbjudningsuppgifter sparas inte vid stängning.
5. Kontrollera rätt bolag, räkenskapsår, innehåll och alla signaturer i en PDF-läsare med signaturkontroll. Efter mottagning körs en kryptografisk integritetskontroll lokalt i webbläsaren om referensoriginalets SHA-256 finns. En PDF som passerar enbart formatkontroll kan vara osignerad. Manuell kryssruta är inte kryptografisk verifiering. Spara originalet, som laddas ner byte för byte utan konvertering.

## Acceptanstest
- Desktop och mobil: kontrollera att WorkTasker-fliken stannar kvar och att både gratislänkarna fungerar. Ingen automatisk retur eller leverantörscallback finns dokumenterad för gratisversionen.
- Testa samma rapport efter stängning av guiden och efter omladdning i samma flik. En ändrad rapport ska börja från början.
- Testa ogiltig PDF, osignerad PDF, verklig signerad PDF, flera signatärer, dra-och-släpp, lokal förnyad nedladdning samt borttagning. Kontrollera att mottagen fil aldrig visas som verifierad av WorkTasker.
- Kontrollera att inga dokument eller kontaktuppgifter skickas till WorkTasker eller lagras automatiskt; originalfilen måste sparas på kundens egen enhet.
- Genomför verklig BankID-signering i testmiljön före release; automatiserade tester får inte kontakta signeringstjänsten.

## Lokal kryptografisk kontroll och återgång
- Automatiskt vid filval: PDF.js-alternativet pdf-lib och PKIjs körs i en isolerad Web Worker. Inga HTTP-anrop innehåller PDF, hash eller personuppgifter. Välj exakt osignerad PDF manuellt om lokal referens inte finns från exporten. Enbart hash lagras per rapportversion i sessionStorage. Filen och bevisen förblir på enheten.
- Kontroll: CMS-signaturen i den faktiska signerade PDF-revisionen, originalbilagans SHA-256 samt avslutande RFC3161-token och dess fingeravtryck. Det räcker inte för juridisk eller full eIDAS-validering: certifikatens tillit och återkallelse, sena tillåtna PDF-ändringar och varje BankID-identitet kontrolleras inte. En självutfärdad certifikatsignatur kan passera integritetskontrollen; UI får aldrig benämna detta fullständig verifiering.
- Vid återkomst till vår flik reagerar focus/visibilitychange och visar PDF-returpanelen. Ingen callback från gratisleverantören finns; varken automatiserad omdirigering från leverantörens sida eller automatisk hämtning av dess fil är möjlig utan dokumenterat stöd.
- TellusTalks validering är en separat frivillig åtgärd för kontroll av certifikat mot EU:s tillitslista. Kunden väljer själv om filen ska skickas till TellusTalk från den externa valideringssidan. WorkTasker gör inte sådan överföring. För automatisk fullständig tillitsvalidering behövs ytterligare verifierad EU Trust List/OCSP/CRL-lösning. Använd inte EU:s offentliga DSS-demo i produktion.
- server/signing-verify innehåller endast en offline Python-referens och syntetiska tester; ingen publikt anropbar endpoint. Den är inte en produktionsserverfunktion och får inte aktiveras för överföring utan särskilt beslut. npm-beroendena är låsta. Den lokala verifieraren är testad mot den verkliga provfilen, fel original, osignerad fil och manipulerade revisioner; ingen sådan kundfil är incheckad.
