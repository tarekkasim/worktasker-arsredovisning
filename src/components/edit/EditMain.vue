<script lang="ts" setup>
/**
 * Huvudkomponenten för redigering av årsredovisningen.
 * Hanterar navigering mellan olika delar av årsredovisningen samt import och export av data.
 */

import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import SieOpeningReconciliation from "@/components/edit/sections/SieOpeningReconciliation.vue";
import EditResultatrakning from "@/components/edit/sections/EditResultatrakning.vue";
import EditBalansrakning from "@/components/edit/sections/EditBalansrakning.vue";
import { computed, type Ref, ref, watch } from "vue";
import EditNoter from "@/components/edit/sections/EditNoter.vue";
import EditForvaltningsberattelse from "@/components/edit/sections/EditForvaltningsberattelse.vue";
import EditGrunduppgifter from "@/components/edit/sections/EditGrunduppgifter.vue";
import EditUnderskrifter from "@/components/edit/sections/EditUnderskrifter.vue";

/** Årsredovisningen som redigeras i applikationen. */
const arsredovisning = defineModel<Arsredovisning>("arsredovisning", {
  required: true,
});

type Mode =
  | "grunduppgifter"
  | "forvaltningsberattelse"
  | "resultatrakning"
  | "balansrakning"
  | "noter"
  | "underskrifter";
const availableModes: { [mode in Mode]: string } = {
  grunduppgifter: "Grunduppgifter",
  forvaltningsberattelse: "Förvaltningsberättelse",
  resultatrakning: "Resultaträkning",
  balansrakning: "Balansräkning",
  noter: "Noter",
  underskrifter: "Underskrifter",
};
const currentMode: Ref<Mode> = ref("grunduppgifter");
const guided = ref(true);
const steps: Mode[] = ["grunduppgifter", "forvaltningsberattelse", "resultatrakning", "balansrakning", "noter", "underskrifter"];
const stepIndex = computed(() => steps.indexOf(currentMode.value));
const guidance: Record<Mode, { title: string; instruction: string; help: string[] }> = {
  grunduppgifter: {
    title: "Kontrollera vilket företag och år det gäller",
    instruction: "Kontrollera organisationsnummer och räkenskapsår. Hämta företagsuppgifter och granska tidigare årsredovisningar om de finns.",
    help: [
      "Räkenskapsåret är perioden som årsredovisningen avser, inte året då den lämnas in.",
      "Om tidigare digitala årsredovisningar saknas kan du använda dina egna underlag. Det betyder inte att företaget saknar tidigare årsredovisningar.",
      "Kontrollera att rätt företag och rätt period visas innan du återanvänder uppgifter.",
    ],
  },
  forvaltningsberattelse: {
    title: "Berätta om företaget och året som gått",
    instruction: "Börja med verksamheten. Granska förslag från Bolagsverket eller tidigare årsredovisningar och ändra det som inte längre stämmer.",
    help: [
      "Verksamhet: beskriv vad företaget faktiskt säljer eller gör och var det har sitt säte. Skriv exempelvis: Bolaget bedriver [verksamhet] med säte i [kommun]. Byt ut hakparenteserna mot era egna uppgifter.",
      "Väsentliga händelser: tänk på exempelvis större investeringar, förändringar i verksamheten eller andra viktiga händelser. Om inga sådana har inträffat, ange det endast om det stämmer.",
      "Kontrollera flerårsöversikten och förändringen i eget kapital mot dina underlag. Förslag till resultatdisposition ska motsvara styrelsens verkliga förslag; beloppen får inte uppskattas.",
    ],
  },
  resultatrakning: {
    title: "Kontrollera årets intäkter och kostnader",
    instruction: "Granska de importerade beloppen, eller fyll i dem från din färdiga resultatrapport. Kontrollera årets resultat och jämförelsetalen.",
    help: [
      "Nettoomsättning är normalt företagets försäljning efter avdrag för bland annat rabatter och moms.",
      "Årets resultat ska stämma med den avslutade bokföringen. Ändra inte siffrorna för att få rapporten att balansera.",
      "Saknar du resultatrapport eller är bokslutet inte klart? Ta fram de riktiga underlagen innan du färdigställer årsredovisningen.",
    ],
  },
  balansrakning: {
    title: "Kontrollera företagets tillgångar och skulder",
    instruction: "Jämför balansräkningen med bokslutet och föregående års belopp. Utred eventuella avvikelser i ingående balanser.",
    help: [
      "Tillgångar kan exempelvis vara bankmedel, kundfordringar eller inventarier. Skulder kan vara lån och obetalda leverantörsfakturor.",
      "Tillgångarna ska motsvara summan av eget kapital, avsättningar och skulder.",
      "Om en avstämning visar en skillnad, kontrollera bokföringen och föregående års underlag. Gissa inte ett korrigeringsbelopp.",
    ],
  },
  noter: {
    title: "Förklara siffrorna med rätt tilläggsupplysningar",
    instruction: "Gå igenom redovisningsprinciperna och de noter som behövs. Kontrollera att återanvända uppgifter fortfarande stämmer.",
    help: [
      "En not är en kompletterande förklaring till årsredovisningen, exempelvis om anläggningstillgångar eller redovisningsprinciper.",
      "Använd tidigare noter som utgångspunkt, men kontrollera att belopp, årtal och omständigheter gäller den aktuella perioden.",
      "Ta inte bort en upplysning bara för att du är osäker på den. Kontrollera underlaget eller ta hjälp av en redovisningskunnig person.",
    ],
  },
  underskrifter: {
    title: "Granska hela årsredovisningen innan du skriver under",
    instruction: "Kontrollera vilka som ska underteckna årsredovisningen och se över alla kvarstående kontroller innan du använder Färdigställ.",
    help: [
      "Utgå från vilka som faktiskt har behörighet att skriva under för företaget.",
      "Kontrollera att namn, datum, räkenskapsår och årsredovisningens innehåll stämmer.",
      "Att gå vidare i guiden betyder inte att årsredovisningen är godkänd. Använd de ordinarie kontrollerna och följ instruktionerna för underskrift och inlämning.",
    ],
  },
};
function moveStep(offset: number) {
  const target = steps[stepIndex.value + offset];
  if (target) navigate(target);
}
const reviewFilingId = ref<string>();
watch(()=>[arsredovisning.value.id,arsredovisning.value.foretagsinformation.organisationsnummer],()=>{reviewFilingId.value=undefined;});
function navigate(mode:Mode){reviewFilingId.value=undefined;currentMode.value=mode;}
function reviewHistory(id:string){reviewFilingId.value=id;currentMode.value="forvaltningsberattelse";}
</script>

<template>
  <div class="guide-switch">
    <span v-if="guided" class="guide-mode">Guidad årsredovisning</span>
    <button type="button" class="btn btn-sm btn-outline-primary" data-testid="guide-toggle" :aria-pressed="!guided" @click="guided = !guided">
      {{ guided ? "Detaljerat läge" : "Visa steg-för-steg-guide" }}
    </button>
  </div>
  <ul class="nav nav-tabs" aria-label="Årsredovisningens delar">
    <li
      v-for="[mode, modeName] in Object.entries(availableModes)"
      :key="mode"
      class="nav-item"
    >
      <a
        :class="{ active: currentMode === mode }"
        :aria-current="currentMode === mode ? 'step' : undefined"
        class="nav-link"
        href="#"
        @click.prevent="navigate(mode as Mode)"
        >{{ modeName }}</a
      >
    </li>
  </ul>

  <div
    :class="{ 'first-nav-active': currentMode === 'grunduppgifter' }"
    class="editor-container"
  >
    <div class="editor">
      <section v-if="guided" class="guided-step" data-testid="guided-step" aria-labelledby="guided-step-title">
        <div class="guide-progress">Steg {{ stepIndex + 1 }} av {{ steps.length }} <span aria-hidden="true">·</span> {{ availableModes[currentMode] }}</div>
        <progress :value="stepIndex + 1" :max="steps.length" aria-label="Aktuellt steg i guiden"></progress>
        <h2 id="guided-step-title">{{ guidance[currentMode].title }}</h2>
        <p>{{ guidance[currentMode].instruction }}</p>
        <details :key="currentMode" class="guide-help">
          <summary>Jag är osäker – visa exempel och hjälp</summary>
          <ul><li v-for="tip in guidance[currentMode].help" :key="tip">{{ tip }}</li></ul>
        </details>
        <div class="guide-actions">
          <button type="button" class="btn btn-outline-primary" data-testid="guide-previous" :disabled="stepIndex === 0" @click="moveStep(-1)">Föregående</button>
          <button v-if="stepIndex < steps.length - 1" type="button" class="btn btn-primary" data-testid="guide-next" @click="moveStep(1)">Nästa steg</button>
          <span v-else class="small">Granska kontrollerna och välj Färdigställ när allt är klart.</span>
        </div>
        <p class="guide-note">Du kan gå tillbaka när du vill. Nästa steg innebär inte att uppgifterna godkänts.</p>
      </section>
      <SieOpeningReconciliation :report="arsredovisning" />
      <Suspense v-if="currentMode === 'grunduppgifter'">
        <EditGrunduppgifter v-model:arsredovisning="arsredovisning" @review-history="reviewHistory($event.id)" />
      </Suspense>
      <Suspense v-if="currentMode === 'forvaltningsberattelse'">
        <EditForvaltningsberattelse v-model:arsredovisning="arsredovisning" :initial-filing-id="reviewFilingId" />
      </Suspense>
      <Suspense v-if="currentMode === 'resultatrakning'">
        <EditResultatrakning v-model:arsredovisning="arsredovisning" />
      </Suspense>
      <Suspense v-if="currentMode === 'balansrakning'">
        <EditBalansrakning v-model:arsredovisning="arsredovisning" />
      </Suspense>
      <Suspense v-if="currentMode === 'noter'">
        <EditNoter v-model:arsredovisning="arsredovisning" />
      </Suspense>
      <Suspense v-if="currentMode === 'underskrifter'">
        <EditUnderskrifter v-model:arsredovisning="arsredovisning" />
      </Suspense>
    </div>
  </div>
</template>

<style lang="scss" scoped>
@import "@/assets/_variables.scss";

.guide-switch { display:flex; align-items:center; justify-content:space-between; gap:.5rem; flex-wrap:wrap; margin-bottom:.5rem; flex-shrink:0; }
.guide-mode { color:$primary-color; font-weight:600; }
.guided-step { border:1px solid #c9dcee; background:#f4f8fc; border-radius:12px; padding:1rem; margin-bottom:1.25rem; color:#183b63; }
.guide-progress { font-size:.8rem; font-weight:600; }
.guided-step progress { display:block; width:100%; height:.45rem; margin:.45rem 0 .85rem; accent-color:#185ac4; }
.guided-step h2 { font-size:1.25rem; line-height:1.25; margin:0 0 .5rem; }
.guided-step p { font-size:.93rem; margin:0 0 .75rem; }
.guide-help { background:#fff; border:1px solid #d5e2ef; border-radius:8px; padding:.7rem; font-size:.9rem; }
.guide-help summary { color:#18478c; font-weight:600; cursor:pointer; }
.guide-help ul { margin:.6rem 0 0; padding-left:1.2rem; }
.guide-help li + li { margin-top:.4rem; }
.guide-actions { display:flex; gap:.6rem; align-items:center; justify-content:space-between; flex-wrap:wrap; margin-top:.85rem; }
.guided-step .guide-note { margin:.65rem 0 0; font-size:.78rem; color:#425a76; }
.nav-tabs {
  border: none;

  .nav-item {
    margin-bottom: -1px;
    border: none;

    .nav-link {
      color: $medium;
      border-width: 2px;
      border-top-left-radius: $border-radius;
      border-top-right-radius: $border-radius;
      font-weight: 500;
      isolation: isolate;
      transition: none;

      &:hover {
        color: $primary-color;
        background-color: rgba($primary-color, 0.2);
        height: calc(100% - 1px);
      }

      &:focus {
        outline: none;
      }

      &.active {
        color: $primary-color;
        background-color: $background-light;
        border-color: $primary-color $primary-color $background-light;
        border-bottom: none;
        height: calc(100% + 1px);
      }
    }
  }
}

.editor-container {
  height: 100%;
  overflow-y: scroll;
  border: 2px solid $primary-color;
  border-radius: $border-radius-lg;
  background-color: $background-light;
  padding: $spacing-md;
  box-shadow: $shadow-sm;

  &.first-nav-active {
    border-top-left-radius: 0;
  }
}

.editor {
  padding: $spacing-md $spacing-sm;
  background-color: $background-light;
}

:deep(table) {
  width: 100%;
  margin-top: $spacing-md;
  margin-bottom: $spacing-md;

  &:not(:first-of-type) {
    margin-top: $spacing-xxl;
  }

  th {
    vertical-align: bottom;
  }

  th,
  td {
    border-style: hidden;
    text-align: left;
    padding: $spacing-xs $spacing-sm;

    &:first-child {
      width: 99%;
    }

    &:not(:first-child) {
      white-space: nowrap;
    }

    &.not-container {
      min-width: 54px;
    }

    &.value-container {
      input,
      select {
        min-width: 120px;
      }

      &:not(.text-left) {
        text-align: right;

        input {
          text-align: right;
        }
      }
    }

    input,
    select {
      width: 100%;
    }
  }

  // Avstånd mellan belopprader
  tr.abstract.level-1:not(:first-child) td {
    padding-top: $spacing-xxl;
  }

  tr.abstract.level-2 td {
    padding-top: $spacing-xl;
  }

  tr.abstract.level-3 td {
    padding-top: $spacing-lg;
  }

  tr.abstract.level-4 td {
    padding-top: $spacing-md;
  }

  tr.abstract.level-1 + tr.abstract.level-2 td {
    padding-top: $spacing-md;
  }

  tr.abstract.level-2 + tr.abstract.level-3 td {
    padding-top: $spacing-sm;
  }

  tr.abstract.level-3 + tr.abstract.level-4 td {
    padding-top: $spacing-xs;
  }
}
</style>
