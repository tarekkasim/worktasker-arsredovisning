<script setup lang="ts">
import { isPaidExportEnabled } from "@/util/worktaskerPayment.ts";
const paidExport = isPaidExportEnabled();
</script>

<template>
  <div id="about" class="row g-3">
    <div class="col-12 col-sm-6">
      <div class="card p-4 h-100">
        <h3 class="h5">Om WorkTasker Årsredovisning</h3>
        <p>Skapa din årsredovisning på ett enkelt och strukturerat sätt. Verktyget är avsett för K2-aktiebolag utan revisor. Importera SIE, komplettera uppgifterna och exportera en PDF eller en redigerbar fil.</p>
        <p v-if="paidExport">Du kan skapa och granska kostnadsfritt. Färdigställande kostar 999 kr exkl. moms (1 248,75 kr inkl. moms) per bolag och räkenskapsår.</p>
        <p v-else>Just nu är även PDF-export kostnadsfri. Planerat pris är 999 kr exkl. moms per bolag och räkenskapsår.</p>
        <p>BankID-signering görs separat. Du lämnar själv in årsredovisningen till Bolagsverket.</p>
        <a href="https://www.worktasker.se/" target="_blank" rel="noopener">WorkTasker AB</a>
      </div>
    </div>
    <div class="col-12 col-sm-6">
      <div class="card p-4 h-100">
        <h3 class="h5">Kontroll och integritet</h3>
        <p>Uppgifterna sparas lokalt i din webbläsare. Ladda även ner en egen kopia. Använd inte en delad dator för känsliga företagsuppgifter utan att rensa dem efteråt.</p>
        <p>Du ansvarar för riktigheten i årsredovisningen. Granska den och kontrollera att K2 är rätt regelverk innan den undertecknas.</p>
        <p>Se <a href="https://www.bfn.se/">Bokföringsnämnden</a> och <a href="https://bolagsverket.se/">Bolagsverket</a> för vägledning.</p>
      </div>
    </div>
    <div v-if="paidExport" class="col-12">
      <div class="card p-4">
        <h3 class="h5">Betalning och hjälp</h3>
        <p>Betalningen är en engångsbetalning via Stripe. WorkTasker tar inte emot dina kortuppgifter. Själva rapportinnehållet stannar i webbläsaren; betaltjänsten använder en slumpmässig orderreferens för verifiering.</p>
        <p>Du hittar kvittot och kan spara en privat betalningsreferens under Betalning och kvitto. Spara referensen säkert tillsammans med ditt utkast för att kunna återställa betalningen på en annan enhet.</p>
        <p class="mb-0">Vid problem med betalningen eller frågor om återbetalning, kontakta <a href="mailto:info@worktasker.se">info@worktasker.se</a> och ange ordernumret. Skicka inte din privata betalningsreferens, kortuppgifter eller bokföringsfiler med e-post.</p>
      </div>
    </div>
    <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-3">
      <RouterLink to="/">Tillbaka till årsredovisningen</RouterLink>
      <a href="./assets/kopvillkor.html">Köpvillkor</a>
      <a href="./assets/integritetspolicy.html">Integritetspolicy</a>
    </div>
  </div>
</template>
<style lang="scss" scoped>
#about { max-width: 1050px; margin: auto; padding: 1rem 1rem 3rem; }
</style>
