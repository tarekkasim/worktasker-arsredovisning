# Omtest i Opera – 15 december 2026

Miljö: https://arsredovisning.worktasker.se/betalning-preview/#/ (Betaltest). Befintligt lokalt utkast från cypress/fixtures/worktasker-qa-2025.se användes vid omtestet. Ingen skarp transaktion.

## Testunderlag
Syntetisk Testkund AB, 556000-0001, kalenderår 2025, jämförelseår 2024. IT-konsultverksamhet i Uppsala, Test Exempel, styrelseledamot, 2026-12-15. Noll anställda båda åren. Ingen utdelning, 80 000 kr balanseras. Endast tekniskt test. Inga verkliga underskrifter.
Kontrollerat: intäkter 120 000, kostnader 40 000, resultat 80 000. Båda balanssidor 105 000 (föregående år 25 000).

## Observationer
- Dokumentgenerering. Öppna Färdigställ inför årsstämma, välj Nästa. Tidigare CSS sanity check failed, data-v- missing. Efter korrigering av relativa sökvägar och omladdning passerar steg 2 utan anmärkning. Steg 3 visas.
- Ofullständiga uppgifter. Före komplettering kunde förkontrollerna godkännas trots [...] i verksamhetstext och tom fördelningsrad. Fyll i verksamhet, vinstdisposition och personalnot manuellt. Förkontroller är inte en fullständighetsgaranti. Sju checklistpunkter visades.
- Otydlig export. Steg 3 säger Ladda ner WorkTasker-filen. Förklara att .gredorfardig kan återöppnas i verktyget, och att PDF skapas separat i steg 4. Behåll läsbarheten för tidigare filer.
- Betalningsstopp. Klicka på nedladdningsknappen och bekräfta. Varningsruta, ingen verifierad Stripe-kassa, Nästa fortsatt spärrad. Privat konfiguration har samma storlek och ändringstid som när platshållarna fanns kvar. Kontrollera testnyckel, webhook och intern åtkomst. Gör sedan om med Stripe-testkort, kontrollera kvitto, nedladdning, PDF, steg 5 och återbetalning. Dessa steg är inte verifierade mot Stripe i denna körning.
