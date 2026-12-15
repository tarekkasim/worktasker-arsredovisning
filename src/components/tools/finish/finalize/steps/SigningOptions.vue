<template>
  <section class="signing my-3" aria-label="Elektronisk underskrift">
    <h5 class="fw-bold">Signera PDF med BankID</h5>
    <p>Kontrollera den sparade PDF-filen först. Välj sedan hur många som ska skriva under.</p>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-primary" href="https://elektronisksignering.se/signera-direkt/" target="_blank" rel="noopener noreferrer">Signera själv ↗</a>
      <a class="btn btn-outline-primary" href="https://min.ebox.nu/v2.htm" target="_blank" rel="noopener noreferrer">Bjud in fler ↗</a>
    </div>
    <p class="small mt-2">TellusTalks kostnadsfria tjänst öppnas i en ny flik. Du laddar själv upp PDF-filen där. WorkTasker skickar inga filer automatiskt.</p>
    <details>
      <summary class="fw-bold">Så här gör du</summary>
      <ol class="small mt-2 mb-1">
        <li><strong>En underskrift</strong> – välj Signera själv. Ladda upp din PDF (högst 10 MB). Du kan välja att dölja ditt personnummer i signaturen. Bekräfta med svenskt BankID.</li>
        <li><strong>Flera underskrifter</strong> – välj Bjud in fler. Logga in med BankID på Min eBox, skapa ett meddelande med PDF-filen och dela länken enbart med dem som ska skriva under.</li>
        <li>Kontrollera att alla har skrivit under. Ladda ner och spara den signerade originalfilen. En utskrift bevarar inte den elektroniska signaturen.</li>
      </ol>
      <a class="small" href="https://elektronisksignering.se/signera-flera/" target="_blank" rel="noopener noreferrer">Guide och frågor om signering ↗</a>
    </details>
  </section>
</template>

<style scoped>
.signing {
  padding: 1rem;
  background: #f4f8fc;
  color: #00102e;
  border: 1px solid #d5e2ef;
  border-radius: 0.875rem;
}
.signing .btn { flex: 1 1 9rem; }
</style>
