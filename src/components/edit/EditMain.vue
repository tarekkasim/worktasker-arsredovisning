<script lang="ts" setup>
/**
 * Huvudkomponenten för redigering av årsredovisningen.
 * Hanterar navigering mellan olika delar av årsredovisningen samt import och export av data.
 */

import { type Arsredovisning, reportIdentityProblem, normalizedReportOrganisation } from "@/model/arsredovisning/Arsredovisning.ts";
import { isBeloppradString } from "@/model/arsredovisning/beloppradtyper/BeloppradString.ts";
import { verifiedCompany } from "@/util/companyLookup.ts";
import { reportChecks } from "@/util/reportChecks.ts";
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
const report = computed(() => arsredovisning.value);
const identityWarning = computed(() => reportIdentityProblem(report.value, true));
const company = computed(() => !identityWarning.value
  ? verifiedCompany(report.value.companyLookup, normalizedReportOrganisation(report.value.foretagsinformation.organisationsnummer))
  : null);
const previousEnd = computed(() => report.value.verksamhetsarTidigare[0]?.slutdatum);
const previousFiling = computed(() => company.value?.documents?.some(document => document.periodEnd === previousEnd.value));
const activityRow = computed(() => report.value.forvaltningsberattelse.find(row =>
  row.taxonomyItemName === "se-gen-base:AllmantVerksamheten" && isBeloppradString(row)));
const missingActivity = computed(() => {
  const row = activityRow.value;
  return !!row && isBeloppradString(row) && !row.text?.trim();
});
const activity = ref("");
const municipality = ref("");
const activityPreview = computed(() => {
  const a = activity.value.trim().replace(/[.]+$/, "");
  const m = municipality.value.trim().replace(/[.]+$/, "");
  if (!a || !m || Array.from("<>[]{}").some(char => (a + m).includes(char))) return "";
  return "Bolaget bedriver " + a + " med säte i " + m + ".";
});
function applyActivity() {
  const row = activityRow.value;
  if (!identityWarning.value && missingActivity.value && row && isBeloppradString(row) && activityPreview.value)
    row.text = activityPreview.value;
}
const currentIssues = computed(() => {
  const prefixes: Partial<Record<Mode, string[]>> = {
    resultatrakning: ["Resultaträkningen"],
    balansrakning: ["Balansräkningen"],
    forvaltningsberattelse: ["Resultatdisposition:"],
  };
  return reportChecks(report.value).filter(issue => prefixes[currentMode.value]?.some(prefix => issue.startsWith(prefix)));
});
const missingSigners = computed(() => !report.value.redovisningsinformation.underskrifter.length ||
  report.value.redovisningsinformation.underskrifter.some(person => !person.tilltalsnamn?.trim() || !person.efternamn?.trim()));
const notesQuestion = ref<"idle" | "changed" | "unchanged" | "unsure">("idle");
watch(() => [report.value.id, report.value.foretagsinformation.organisationsnummer], () => {
  activity.value = "";
  municipality.value = "";
  notesQuestion.value = "idle";
});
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
        <div class="guide-context" data-testid="guide-context">
          <p v-if="identityWarning" role="status"><strong>Kontrollera företagsidentiteten först.</strong> {{ identityWarning }}</p>
          <template v-else-if="currentMode === 'grunduppgifter'">
            <p v-if="!report.foretagsinformation.foretagsnamn.trim()"><strong>Vad heter ditt företag?</strong> Ange organisationsnumret under Företagsinformation och hämta företagsuppgifter, eller fyll i namnet själv.</p>
            <p v-else><strong>Är det här rätt företag?</strong> {{ report.foretagsinformation.foretagsnamn }}. Kontrollera perioden {{ report.verksamhetsarNuvarande.startdatum }} – {{ report.verksamhetsarNuvarande.slutdatum }}.</p>
            <p v-if="previousFiling">En digital rapport för närmast föregående räkenskapsår finns i den hämtade historiken. Granska den innan du återanvänder uppgifter.</p>
            <p v-else-if="company?.documents != null && previousEnd">Ingen digital rapport med slutdatum {{ previousEnd }} hittades i den hämtade historiken. Använd tidigare års egna underlag om rapporten saknas.</p>
          </template>
          <template v-else-if="currentMode === 'forvaltningsberattelse'">
            <template v-if="missingActivity">
              <p><strong>Vad gjorde företaget under räkenskapsåret?</strong> Svara med egna ord så får du en grundtext att kontrollera och komplettera.</p>
              <p v-if="company?.activity">Det finns en registrerad verksamhetsbeskrivning från Bolagsverket under Verksamheten. Använd den bara om den beskriver årets faktiska verksamhet.</p>
              <label for="guide-activity" class="form-label">Vad bedriver bolaget för verksamhet?</label>
              <input id="guide-activity" v-model="activity" maxlength="400" class="form-control mb-2" placeholder="Exempel: konsultverksamhet inom IT" />
              <label for="guide-municipality" class="form-label">I vilken kommun har bolaget sitt registrerade säte?</label>
              <input id="guide-municipality" v-model="municipality" maxlength="100" class="form-control mb-2" placeholder="Kommunens namn" />
              <div v-if="activityPreview" class="guide-draft">
                <p data-testid="guide-activity-preview">{{ activityPreview }}</p>
                <button type="button" class="btn btn-outline-primary btn-sm" data-testid="guide-apply-activity" @click="applyActivity">Använd min beskrivning</button>
              </div>
            </template>
            <p v-else><strong>Granska verksamhetstexten.</strong> Beskriver den fortfarande vad bolaget gjorde under året, och innehåller den rätt säte? Uppdatera i Verksamheten vid behov. Inget skrivs över av guiden.</p>
          </template>
          <template v-else-if="currentMode === 'resultatrakning' || currentMode === 'balansrakning'">
            <p v-if="currentIssues.length"><strong>Vad behöver kontrolleras?</strong> Vi har hittat uppgifter som behöver granskas mot dina bokslutsunderlag.</p>
            <p v-else><strong>Stämmer beloppen mot bokslutet?</strong> Jämför både årets och föregående års siffror. Inga avvikelser i dessa delkontroller är inte ett fullständigt godkännande.</p>
          </template>
          <template v-else-if="currentMode === 'noter'">
            <fieldset>
              <legend class="guide-question">Har något förändrats sedan förra årsredovisningen?</legend>
              <div class="guide-choice">
                <button v-for="choice in (['changed', 'unchanged', 'unsure'] as const)" :key="choice" type="button" :aria-pressed="notesQuestion === choice" :class="['btn btn-sm', notesQuestion === choice ? 'btn-primary' : 'btn-outline-primary']" @click="notesQuestion = choice">{{ choice === 'changed' ? 'Ja' : choice === 'unchanged' ? 'Nej' : 'Jag vet inte' }}</button>
              </div>
              <p v-if="notesQuestion === 'changed'" class="mt-2">Kontrollera nya eller förändrade poster, exempelvis inventarier, lån och redovisningsprinciper. Justera motsvarande noter.</p>
              <p v-else-if="notesQuestion === 'unchanged'" class="mt-2">Granska ändå varje relevant not, årets belopp och jämförelsetal. Tidigare text får inte återanvändas okritiskt.</p>
              <p v-else-if="notesQuestion === 'unsure'" class="mt-2">Jämför balansräkningen och tidigare noter, om de finns, med årets bokslut. Kontrollera oklarheter med en redovisningskunnig person.</p>
              <small>Svaren här är endast vägledning. Inga noter läggs till eller tas bort automatiskt.</small>
            </fieldset>
          </template>
          <template v-else-if="currentMode === 'underskrifter'">
            <p v-if="missingSigners"><strong>Vilka ska skriva under?</strong> Minst en namnuppgift saknas. Kontrollera vilka som faktiskt ska underteckna för företaget och fyll i dem under Underskrifter.</p>
            <p v-else><strong>Kontrollera personerna och datumen.</strong> Namn finns ifyllda, men det betyder inte att personernas behörighet har verifierats.</p>
          </template>
          <ul v-if="currentIssues.length && !identityWarning" class="guide-issues"><li v-for="issue in currentIssues" :key="issue">{{ issue }}</li></ul>
        </div>
        <details :key="currentMode" class="guide-help">
          <summary>Jag är osäker – visa exempel och hjälp</summary>
          <ul><li v-for="tip in guidance[currentMode].help" :key="tip">{{ tip }}</li></ul>
        </details>
        <div class="guide-actions">
          <button type="button" class="btn btn-outline-primary" data-testid="guide-previous" :disabled="stepIndex === 0" @click="moveStep(-1)">Föregående rapportdel</button>
          <button v-if="stepIndex < steps.length - 1" type="button" class="btn btn-primary" data-testid="guide-next" @click="moveStep(1)">Fortsätt i guiden</button>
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
.guide-context { background:white; border:1px solid #d5e2ef; border-radius:8px; padding:.75rem; margin-bottom:.65rem; }
.guide-context p:last-child { margin-bottom:0; }
.guide-question { font-size:.94rem; font-weight:600; }
.guide-choice { display:flex; flex-wrap:wrap; gap:.35rem; }
.guide-draft { border-left:3px solid #185ac4; padding:.65rem; background:#f4f8fc; }
.guide-issues { font-size:.85rem; margin:.5rem 0 0; padding-left:1.2rem; }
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
