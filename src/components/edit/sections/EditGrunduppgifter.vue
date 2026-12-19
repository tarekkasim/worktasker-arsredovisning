<script lang="ts" setup>
/**
 * En komponent för att redigera grunduppgifter i årsredovisningen.
 * Hanterar information som företagsnamn, organisationsnummer, författare, redovisningsvaluta och räkenskapsår.
 */

import { type Arsredovisning, type Verksamhetsar, reportIdentityProblem } from "@/model/arsredovisning/Arsredovisning.ts";
import { REDOVISNINGSVALUTOR } from "@/data/redovisningsvalutor.ts";
import { AVGIVANDE_TYPER } from "@/data/avgivande.ts";
import BolagsverketHistory from "@/components/edit/sections/BolagsverketHistory.vue";
import CommonFileInput from "@/components/common/CommonFileInput.vue";
import CommonDeleteButton from "@/components/common/CommonDeleteButton.vue";
import CommonAccordion from "@/components/common/CommonAccordion.vue";
import CommonAccordionItem from "@/components/common/CommonAccordionItem.vue";
import { computed, ref, watch } from "vue";
import { fetchCompany, verifiedCompany, type Filing } from "@/util/companyLookup.ts";
import CommonOrgnrInput, {
  type OrgnrValidationStatus,
} from "@/components/common/CommonOrgnrInput.vue";

/** Årsredovisningen som innehåller grunduppgifterna. */
const arsredovisning = defineModel<Arsredovisning>("arsredovisning", {
  required: true,
});

const emit = defineEmits<{ reviewHistory: [filing: Filing] }>();
const comparisonEnds = computed(()=>arsredovisning.value.verksamhetsarTidigare.slice(0,3)
  .filter(p=>/^\d{4}-\d{2}-\d{2}$/.test(p.startdatum)&&/^\d{4}-\d{2}-\d{2}$/.test(p.slutdatum)&&p.startdatum<=p.slutdatum&&p.slutdatum<arsredovisning.value.verksamhetsarNuvarande.startdatum)
  .map(p=>p.slutdatum));
const maxLogoSizeKB = 512;

// Suggest contiguous periods of twelve months, never replace an existing period.
// A company may have shortened/extended financial years; the dates remain editable.
function utcDate(value: string): Date | null {
  if (!/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
  const date = new Date(value + "T00:00:00Z");
  return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 10) === value
    ? date : null;
}

function previousPeriod(nextStart: string): Verksamhetsar | null {
  const next = utcDate(nextStart);
  if (!next || next.getUTCFullYear() < 1901) return null;
  const year = next.getUTCFullYear() - 1;
  const month = next.getUTCMonth();
  const day = Math.min(next.getUTCDate(), new Date(Date.UTC(year, month + 1, 0)).getUTCDate());
  const start = new Date(Date.UTC(year, month, day));
  const end = new Date(next.getTime() - 86400000);
  return { startdatum: start.toISOString().slice(0, 10), slutdatum: end.toISOString().slice(0, 10) };
}

function suggestedPeriod(i: number): Verksamhetsar | null {
  let nextStart = arsredovisning.value.verksamhetsarNuvarande.startdatum;
  for (let j = 0; j < i; j++) {
    const existing = arsredovisning.value.verksamhetsarTidigare[j];
    const period = existing ?? previousPeriod(nextStart);
    if (!period || !utcDate(period.startdatum) || !utcDate(period.slutdatum) ||
        period.startdatum > period.slutdatum || period.slutdatum >= nextStart) return null;
    if (j === i - 1) return period;
    nextStart = period.startdatum;
  }
  return null;
}

function isLegacyPlaceholder(period: Verksamhetsar | undefined): boolean {
  return period?.startdatum === "2000-01-01" && period.slutdatum === "2000-12-31";
}

function placeholderSuggestion(i: number): Verksamhetsar | null {
  const periods = arsredovisning.value.verksamhetsarTidigare;
  if (!isLegacyPlaceholder(periods[i - 1])) return null;
  const next = i === 1 ? arsredovisning.value.verksamhetsarNuvarande : suggestedPeriod(i - 1);
  if (!next || isLegacyPlaceholder(next)) return null;
  const proposal = previousPeriod(next.startdatum);
  const older = periods[i];
  if (!proposal || (older && !isLegacyPlaceholder(older) && older.slutdatum >= proposal.startdatum)) return null;
  return proposal;
}

function repairPlaceholder(i: number) {
  const proposal = placeholderSuggestion(i);
  if (proposal) arsredovisning.value.verksamhetsarTidigare[i - 1] = proposal;
}

function periodLabel(i: number): string {
  if (isLegacyPlaceholder(arsredovisning.value.verksamhetsarTidigare[i - 1])) return "datum behöver kontrolleras";
  const period = suggestedPeriod(i);
  if (!period) return "";
  const start = period.startdatum.slice(0, 4), end = period.slutdatum.slice(0, 4);
  return start === end ? start : start + "–" + end;
}

function togglePrevious(i: number, event: Event) {
  const input = event.target as HTMLInputElement | null;
  if (!input) return;
  const periods = arsredovisning.value.verksamhetsarTidigare;
  if (!input.checked) {
    periods.length = Math.min(periods.length, i - 1);
    return;
  }
  const additions: Verksamhetsar[] = [];
  for (let j = periods.length + 1; j <= i; j++) {
    const period = suggestedPeriod(j);
    if (!period) { input.checked = false; return; }
    additions.push(period);
  }
  periods.push(...additions);
}

const orgnrValidationStatus = ref<OrgnrValidationStatus>("awaiting_input");
const lookupBusy = ref(false);
const lookupMessage = ref("");
const lookupName = ref("");
const company = computed(() => verifiedCompany(arsredovisning.value.companyLookup, normalizedOrg()));
const normalizedOrg = () =>
  arsredovisning.value.foretagsinformation.organisationsnummer.replace(/-/g, "");
let lookupRevision = 0;

watch(normalizedOrg, () => {
  lookupRevision++;
  lookupMessage.value = "";
  lookupName.value = "";
  if (arsredovisning.value.companyLookup?.orgnr !== normalizedOrg()) delete arsredovisning.value.companyLookup;
});

async function lookupCompany() {
  if (lookupBusy.value || orgnrValidationStatus.value !== "ok") return;
  const number = normalizedOrg();
  const revision = ++lookupRevision;
  lookupBusy.value = true;
  lookupMessage.value = "";
  lookupName.value = "";
  try {
    const result = await fetchCompany(number);
    if (revision !== lookupRevision || number !== normalizedOrg()) return;
    lookupMessage.value = result.message;
    if (!result.company) return;
    if (result.company.source === 'bolagsverket' || company.value?.source !== 'bolagsverket')
      arsredovisning.value.companyLookup = result.company;
    lookupName.value = result.company.name;
    if (!arsredovisning.value.foretagsinformation.foretagsnamn && lookupName.value)
      arsredovisning.value.foretagsinformation.foretagsnamn = lookupName.value;
  } finally { lookupBusy.value = false; }
}

function applyCompanyName() {
  if (lookupName.value && orgnrValidationStatus.value === "ok")
    arsredovisning.value.foretagsinformation.foretagsnamn = lookupName.value;
}

function onLogoFilePicked(file: File) {
  const fileReader = new FileReader();
  fileReader.addEventListener("load", () => {
    if (typeof fileReader.result !== "string") {
      throw new Error("Unexpected file reader result type");
    }
    arsredovisning.value.foretagsinformation.logotyp.base64 = fileReader.result;
  });
  fileReader.readAsDataURL(file);
}
</script>

<template>
  <CommonAccordion>
    <CommonAccordionItem
      id="grunduppgifter-accordion-foretagsinformation"
      title="Företagsinformation"
      :initially-open="true"
    >
      <p class="mb-3">Ange organisationsnumret och välj Hämta företagsuppgifter, så hjälper vi dig fylla i företagsnamnet och hitta tidigare årsredovisningar.</p>
      <div class="input-section">
        <label class="form-label" for="foretagsnamn">Företagsnamn:</label>
        <input
          id="foretagsnamn"
          v-model.trim="arsredovisning.foretagsinformation.foretagsnamn"
          class="form-control"
          type="text"
        />
      </div>
      <div class="input-section">
        <label class="form-label" for="organisationsnummer"
          >Organisationsnummer:</label
        >
        <CommonOrgnrInput
          id="organisationsnummer"
          v-model.trim="arsredovisning.foretagsinformation.organisationsnummer"
          class="form-control"
          @validation-status-change="orgnrValidationStatus = $event"
        />
        <button
          type="button"
          class="btn btn-outline-primary mt-3"
          data-testid="edit-scb-lookup"
          :disabled="lookupBusy || orgnrValidationStatus !== 'ok'"
          @click="lookupCompany"
        >
          {{ lookupBusy ? "Hämtar företagsuppgifter…" : "Hämta företagsuppgifter" }}
        </button>
        <p v-if="lookupMessage" role="status" class="small mt-2 mb-1">{{ lookupMessage }}</p>
        <p v-if="lookupName" class="fw-semibold mt-2 mb-1">{{ lookupName }}</p>
        <button
          v-if="lookupName && lookupName !== arsredovisning.foretagsinformation.foretagsnamn"
          type="button"
          class="btn btn-outline-primary mt-2"
          @click="applyCompanyName"
        >
          Använd företagsnamnet från {{ lookupMessage.startsWith("Företagsuppgifter hämtade från Bolagsverket") ? "Bolagsverket" : "SCB" }}
        </button>
        <div v-if="company?.source === 'bolagsverket'" class="small mt-3" data-testid="bv-company-details">
          <p v-if="company.form" class="mb-1">Bolagsform: {{ company.form }}</p>
          <p v-if="company.registered" class="mb-1">Registrerad: {{ company.registered }}</p>
          <p v-if="company.active" class="mb-1">Verksam enligt registret: {{ company.active === "JA" ? "Ja" : "Nej" }}</p>
          <p v-for="(industry, i) in company.sni" :key="i" class="mb-1">SNI {{ industry.code }} – {{ industry.label }}</p>
          <p v-if="company.activity" class="mb-1">Registrerad verksamhet: {{ company.activity }}</p>
        </div>
      </div>

      <BolagsverketHistory :orgnr="arsredovisning.foretagsinformation.organisationsnummer" :valid="orgnrValidationStatus === 'ok' && !reportIdentityProblem(arsredovisning)" :company="company" :comparison-ends="comparisonEnds" @review="emit('reviewHistory', $event)" />
      <hr />

      <div class="input-section" data-testid="edit-grunduppgifter-logotyp">
        <label class="form-label"
          >Logotyp (valfri; max {{ maxLogoSizeKB }} kB):</label
        >
        <CommonFileInput
          v-if="arsredovisning.foretagsinformation.logotyp.base64 == null"
          :allowed-data-types="['image/png', 'image/jpeg', 'image/gif']"
          :allowed-file-extensions="['.png', '.jpg', '.jpeg', '.gif']"
          :max-file-size-kilobytes="maxLogoSizeKB"
          hide-selected-file-name
          @file-picked="onLogoFilePicked"
        />
        <div v-else class="d-flex justify-content-between">
          <div class="logo-container">
            <img
              :src="arsredovisning.foretagsinformation.logotyp.base64"
              alt="Logotyp"
              class="logo"
            />
          </div>
          <CommonDeleteButton
            description="Ta bort logotyp"
            @delete="
              () => {
                arsredovisning.foretagsinformation.logotyp.base64 = null;
              }
            "
          />
        </div>
      </div>
      <div
        v-if="arsredovisning.foretagsinformation.logotyp.base64"
        class="input-section"
      >
        <label class="form-label" for="logotyp-placering"
          >Placering av logotyp:</label
        >
        <select
          id="logotyp-placering"
          v-model="arsredovisning.foretagsinformation.logotyp.placering"
          class="form-select"
        >
          <option value="topp">Topp</option>
          <option value="vänster">Vänster</option>
          <option value="höger">Höger</option>
        </select>
      </div>
    </CommonAccordionItem>

    <CommonAccordionItem
      id="grunduppgifter-accordion-redovisningsinformation"
      title="Redovisningsinformation"
    >
      <div class="input-section">
        <label class="form-label" for="avgivande"
          >Vem som avger årsredovisningen:</label
        >
        <select
          id="avgivande"
          v-model="arsredovisning.redovisningsinformation.avgivande"
          class="form-select"
        >
          <option
            v-for="avgivande in AVGIVANDE_TYPER"
            :key="avgivande.xbrlId"
            :value="avgivande"
          >
            {{ avgivande.namn }}
          </option>
        </select>
      </div>

      <div class="input-section">
        <label class="form-label" for="valutakod">Redovisningsvaluta:</label>
        <select
          id="valutakod"
          v-model="arsredovisning.redovisningsinformation.redovisningsvaluta"
          class="form-select"
        >
          <option
            v-for="redovisningsvaluta in REDOVISNINGSVALUTOR"
            :key="redovisningsvaluta.xbrlId"
            :value="redovisningsvaluta"
          >
            {{ redovisningsvaluta.kod }} – {{ redovisningsvaluta.namn }}
          </option>
        </select>
      </div>
    </CommonAccordionItem>

    <CommonAccordionItem
      id="grunduppgifter-accordion-rakenskapsar"
      title="Räkenskapsår"
    >
      <p class="mb-3">Välj perioden som årsredovisningen ska gälla. För ett företag med kalenderår är det 1 januari till 31 december. Ändra datumen om företaget har brutet eller förlängt räkenskapsår.</p>
      <div data-testid="edit-grunduppgifter-rakenskapsar-nuvarande">
        <div class="input-section">
          <label class="form-label" for="startdatumNuvarande">
            Från och med (aktuellt räkenskapsår):
          </label>
          <input
            id="startdatumNuvarande"
            v-model.trim="arsredovisning.verksamhetsarNuvarande.startdatum"
            class="form-control"
            min="2024-07-01"
            type="date"
          />
        </div>
        <div class="input-section">
          <label class="form-label" for="slutdatumNuvarande"
            >Till och med (aktuellt räkenskapsår):</label
          >
          <input
            id="slutdatumNuvarande"
            v-model.trim="arsredovisning.verksamhetsarNuvarande.slutdatum"
            class="form-control"
            type="date"
          />
        </div>
      </div>

      <hr />
      <h3 class="h5">Tidigare räkenskapsår</h3>
      <p class="mb-2">Ta med de tidigare räkenskapsår företaget har haft (upp till tre). Om du väljer ett äldre år tas även åren däremellan med. Datumen föreslås automatiskt och kan ändras. Kontrollera dem mot företagets tidigare årsredovisningar.</p>
      <p class="small text-muted mb-3">Digitala årsredovisningar kan användas som underlag för nyckeltal under Förvaltningsberättelse. Saknas en digital rapport kan du fylla i uppgifterna där själv. Första räkenskapsåret? Då behöver du inte välja några tidigare år.</p>
      <div
        v-for="i in 3"
        :key="`rakenskapsar-${i}`"
        :data-testid="`edit-grunduppgifter-rakenskapsar-nuvarande-${i}`"
        class="input-section"
      >
        <div class="form-check input-section">
          <input
            :id="`verksamhetsarTidigareAktivt${i}`"
            :checked="arsredovisning.verksamhetsarTidigare[i - 1] != null"
            :disabled="arsredovisning.verksamhetsarTidigare[i - 1] == null && !suggestedPeriod(i)"
            class="form-check-input"
            type="checkbox"
            @change="togglePrevious(i, $event)"
          />
          <label
            :for="`verksamhetsarTidigareAktivt${i}`"
            class="form-check-label fw-semibold"
          >
            {{ i === 1 ? "Föregående räkenskapsår" : i === 2 ? "Räkenskapsåret två år tillbaka" : "Räkenskapsåret tre år tillbaka" }}<span v-if="periodLabel(i)"> ({{ periodLabel(i) }})</span>
          </label>
          <p v-if="i === 1 && !suggestedPeriod(i) && !arsredovisning.verksamhetsarTidigare.length" class="small text-muted mb-0">Ange startdatum för aktuellt räkenskapsår först.</p>
        </div>
        <template v-if="arsredovisning.verksamhetsarTidigare.length > i - 1">
          <div v-if="isLegacyPlaceholder(arsredovisning.verksamhetsarTidigare[i - 1])" class="alert alert-warning py-2 small" role="status">
            Tidigare standarddatum (år 2000). Rätta datumen så att rätt jämförelseår visas.
            <button v-if="placeholderSuggestion(i)" type="button" class="btn btn-sm btn-outline-primary d-block mt-2" :data-testid="`repair-previous-period-${i}`" @click="repairPlaceholder(i)">
              Använd föreslagna datum: {{ placeholderSuggestion(i)?.startdatum }} – {{ placeholderSuggestion(i)?.slutdatum }}
            </button>
          </div>
          <div class="input-section">
            <label :for="`startdatumTidigare${i}`" class="form-label"
              >Från och med:</label
            >
            <input
              :id="`startdatumTidigare${i}`"
              v-model.trim="
                arsredovisning.verksamhetsarTidigare[i - 1].startdatum
              "
              class="form-control"
              type="date"
            />
          </div>
          <div class="input-section">
            <label :for="`slutdatumTidigare${i}`" class="form-label"
              >Till och med:</label
            >
            <input
              :id="`slutdatumTidigare${i}`"
              v-model.trim="
                arsredovisning.verksamhetsarTidigare[i - 1].slutdatum
              "
              class="form-control"
              type="date"
            />
          </div>
        </template>
      </div>
    </CommonAccordionItem>
  </CommonAccordion>
</template>

<style lang="scss" scoped>
@import "@/assets/_variables.scss";

.input-section {
  margin-bottom: $spacing-md;

  &:first-child {
    margin-top: $spacing-sm;
  }
}

hr {
  margin: $spacing-xl 0;
}

.logo-container {
  border: 1px solid black;

  .logo {
    height: 2.48rem; // Matcha rendering
  }
}
</style>
