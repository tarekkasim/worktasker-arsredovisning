# SCB företagsuppslagning – gemensam serverkod

API: https://apiafr.scb.se/scalar/ — GET /v1/juridiskaenheter/{peOrgNr},
header X-API-Key. Juridiska personer anges med 16 före det tiosiffriga
organisationsnumret. Endast aktiebolagsnummer (556/559 som i appen) med
giltig kontrollsiffra godtas. Endast företagsnamnet returneras till klienten.

Installera samma `index.php` och `lib.php` i `scb-lookup/` i både produktions- och testdomänens dokumentrot (även `betalning-preview/scb-lookup/` stöds). Layouten anger tillåten origin och privat sökväg; ingen manuell PHP-patch behövs. Lägg nyckeln i en privat fil
i cPanel-kontots hemkatalog (utanför samtliga webbrotkataloger):
`$HOME/.worktasker-scb-api-key`. Filen ska innehålla endast
nyckeln, behörighet 0600. Den får inte finnas i Git, frontend, ZIP,
loggar eller offentlig konfiguration. PHP måste ha curl och åtkomst till
den privata filen. Den delade anropsbegränsningen skrivs i hemkatalogen.
Verifiera privat sökväg och origin i respektive miljö innan publicering. Ingen verklig SCB-nyckel används i CI.

Kunden väljer själv Hämta företagsnamn från SCB. Om tjänsten inte svarar
kan användaren fortfarande ange företagsnamnet manuellt. SCB-uppgifter är
inte bevis på behörig företrädare eller en garanti för att K2 får användas.
