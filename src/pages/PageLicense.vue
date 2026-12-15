<script setup lang="ts">
import AppHeader from "@/components/AppHeader.vue";
import AppPage from "@/components/AppPage.vue";
</script>

<template>
  <AppPage
    :show-messages="false"
    use-standard-content-padding
    use-fully-scrollable-content
  >
    <template #header>
      <AppHeader page-title="Licens och källkod" />
    </template>
    <section class="license-page card p-4 mx-auto">
      <h2 class="h4">Programvarulicens</h2>
      <p>WorkTasker Årsredovisning är en modifierad version av Gredor Frontend, copyright 2025 Potatron Tech AB. Anpassningar av WorkTasker AB, december 2026.</p>
      <p>Programmet distribueras under GNU Affero General Public License, version 3 eller senare, med tilläggsklausulen för sammansättning. Programmet tillhandahålls utan garanti enligt licensens villkor. Du får använda, ändra och vidareförmedla programmet enligt licensen.</p>
      <h3 class="h5 mt-3">Källkod och villkor</h3>
      <p><a href="https://github.com/tarekkasim/worktasker-arsredovisning" target="_blank" rel="noopener">Fullständig källkod för WorkTasker-versionen</a></p>
      <ul>
        <li><a href="./LICENSE">Licens (AGPLv3)</a></li>
        <li><a href="./LICENSE-ADDITIONAL">Tilläggsklausul</a></li>
        <li><a href="./NOTICE">Upphovsrätt och licensmeddelande</a></li>
      </ul>
      <RouterLink to="/" class="mt-3">Tillbaka till årsredovisningen</RouterLink>
    </section>
  </AppPage>
</template>

<style scoped>
.license-page { max-width: 760px; }
</style>
