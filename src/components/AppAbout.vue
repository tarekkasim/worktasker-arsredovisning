<script lang="ts" setup>
import { getAppFullVersion } from "@/util/configUtils.ts";
</script>
<template>
  <div id="about" class="row g-3">
    <div class="col-12 col-sm-6">
      <div class="card p-4 h-100">
        <h3 class="h5">Om WorkTasker Årsredovisning</h3>
        <p>En kostnadsfri, fristående version baserad på Gredor för K2-aktiebolag utan revisor. Importera SIE, komplettera uppgifterna och exportera en PDF eller en redigerbar fil.</p>
        <p>Detta är en webbläsarversion. BankID, externa kontroller och digital inlämning till Bolagsverket är inte anslutna.</p>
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
    <div class="col-12">
      <div class="card p-4">
        <h3 class="h5">Öppen källkod</h3>
        <p>Bygger på Gredor Frontend, copyright Potatron Tech AB, och distribueras under AGPLv3 med tilläggsklausulen för sammansättning. Programmet tillhandahålls utan garanti.</p>
        <p><a href="https://github.com/tarekkasim/worktasker-arsredovisning" target="_blank" rel="noopener">Källkod för WorkTasker-versionen och licens</a> · <a href="https://github.com/GredorTools/gredor-frontend" target="_blank" rel="noopener">Originalprojektet</a></p>
        <span class="small text-muted">Version: {{ getAppFullVersion() }}</span>
      </div>
    </div>
  </div>
</template>
<style lang="scss" scoped>
#about { max-width: 1050px; margin: auto; padding: 1rem 1rem 3rem; }
</style>
