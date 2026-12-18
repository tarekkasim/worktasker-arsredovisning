<script lang="ts" setup>
/**
 * En modal som låter användaren börja på en ny årsredovisning. Användaren
 * fyller i företagets organisationsnummer, och företagets namn och fyra senaste
 * räkenskapsår hämtas automatiskt från Bolagsverket. Användaren har även
 * möjlighet att importera en SIE-fil.
 */

import { ref, unref, watch } from "vue";
import CommonModal from "@/components/common/CommonModal.vue";
import CommonFileInput from "@/components/common/CommonFileInput.vue";
import { starterArsredovisning } from "@/templates/starterArsredovisning.ts";
import {
  type Arsredovisning,
  createArsredovisningFromTemplate,
  ensureReportIdentity,
} from "@/model/arsredovisning/Arsredovisning.ts";
import { mapSieFileIntoArsredovisning } from "@/util/sieUtils.ts";
import CommonWizardButtons from "@/components/common/CommonWizardButtons.vue";
import type { ComponentExposed } from "vue-component-type-helpers";
import { useModalStore } from "@/components/common/composables/useModalStore.ts";
import { addTodoListItem } from "@/model/todolist/TodoList.ts";
import CommonWizardSteps from "@/components/common/CommonWizardSteps.vue";
import CommonOrgnrInput, {
  type OrgnrValidationStatus,
} from "@/components/common/CommonOrgnrInput.vue";

defineProps<{
  /** ID för modalinstansen som är unikt över hela applikationen. */
  instanceId: string;
}>();

const emit = defineEmits<{
  /** Triggas när användaren är färdig med flödet. */
  (e: "arsredovisningCreated", arsredovisning: Arsredovisning): void;
}>();

const modal = ref<ComponentExposed<typeof CommonModal>>();
defineExpose({
  /** Visar det modala fönstret. */
  show: () => {
    modal.value?.show();
  },
});

const arsredovisning = ref<Arsredovisning>(
  createArsredovisningFromTemplate(starterArsredovisning),
);
const sieFile = ref<File | undefined>();
const sieMessages = ref<string[]>([]);

const currentStep = ref<"sie-import" | "foretagsuppgifter">("sie-import");
const orgnrValidationStatus = ref<OrgnrValidationStatus>("awaiting_input");
const busy = ref<boolean>(false);
const lookupBusy = ref(false);
const lookupMessage = ref("");
const lookupName = ref("");
const lookupNumber = ref("");
const normalizedOrg = () => arsredovisning.value.foretagsinformation.organisationsnummer.replace(/-/g,"");
watch(normalizedOrg, (number) => {
  if (lookupNumber.value && lookupNumber.value !== number) {
    if (arsredovisning.value.foretagsinformation.foretagsnamn === lookupName.value)
      arsredovisning.value.foretagsinformation.foretagsnamn = "";
    lookupName.value = "";
    lookupNumber.value = "";
    lookupMessage.value = "";
  }
});
async function lookupCompany() {
  if (lookupBusy.value || orgnrValidationStatus.value !== "ok") return;
  const number = normalizedOrg();
  lookupBusy.value = true;
  lookupMessage.value = "";
  try {
    const response = await fetch(new URL("scb-lookup/", window.location.href), {
      method: "POST", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ orgnr: number }), cache: "no-store",
      credentials: "same-origin", signal: AbortSignal.timeout(10000),
    });
    if (number !== normalizedOrg()) return;
    if (response.status === 404) {
      lookupMessage.value = "Företaget hittades inte hos SCB. Ange företagsnamnet manuellt.";
      return;
    }
    if (!response.ok) throw new Error("lookup");
    const result = await response.json() as { namn?: unknown };
    if (typeof result.namn !== "string" || !result.namn.trim() || result.namn.length>512)
      throw new Error("lookup");
    if (number !== normalizedOrg()) return;
    lookupName.value = result.namn;
    lookupNumber.value = number;
    lookupMessage.value = "Företagsnamn hämtat från SCB. Kontrollera att det stämmer.";
    if (!arsredovisning.value.foretagsinformation.foretagsnamn)
      arsredovisning.value.foretagsinformation.foretagsnamn = result.namn;
  } catch {
    lookupMessage.value = "SCB-uppslagning är tillfälligt otillgänglig. Du kan fortsätta manuellt.";
  } finally { lookupBusy.value = false; }
}

const { showMessageModal } = useModalStore();
/**
 * Hanterar SIE-filen som användaren har valt och importerar dess innehåll till
 * årsredovisningen.
 *
 * @param file - SIE-filen som användaren har valt
 */
async function handleSieFile(file: File) {
  busy.value = true;

  try {
    clearSieFileDataFromArsredovisning();

    sieMessages.value = [];

    const sieFileText = await file.text();
    await mapSieFileIntoArsredovisning(
      sieFileText,
      arsredovisning.value,
      (message) => sieMessages.value.push(message),
    );

    // Bind the imported balances to the organisation in the source file.
    ensureReportIdentity(arsredovisning.value);

    if (sieMessages.value.length > 0) {
      showMessageModal(
        sieMessages.value.join("\n") +
          "\n\nVarningarna kommer att dyka upp i din att-åtgärda-lista.",
        "SIE-import",
      );
    }

    // Gå vidare till företagsuppgifterna, där organisationsnumret nu kan vara
    // förifyllt från SIE-filen.
    currentStep.value = "foretagsuppgifter";
  } catch (e) {
    console.error(e);
    showMessageModal(
      `Ett fel uppstod: ${e instanceof Error ? e.message : "Okänt fel"}`,
      "SIE-import",
    );
    sieFile.value = undefined;
  } finally {
    busy.value = false;
  }
}

/**
 * Tar bort allt i årsredovisningen förutom organisationsnumret.
 */
function clearSieFileDataFromArsredovisning() {
  const organisationsnummer =
    arsredovisning.value.foretagsinformation.organisationsnummer;
  arsredovisning.value = createArsredovisningFromTemplate(
    starterArsredovisning,
  ); // Nollställer
  arsredovisning.value.foretagsinformation.organisationsnummer =
    organisationsnummer;
}

/**
 * Skapar upp det "slutliga nya" årsredovisningsobjektet, emittar det och
 * stänger modalen.
 */
function createArsredovisning() {
  busy.value = true;
  ensureReportIdentity(arsredovisning.value);
  // Lägg till uppgifter i att-åtgärda-listan
  populateTodoList();

  // Nu är vi klara
  emit(
    "arsredovisningCreated",
    JSON.parse(JSON.stringify(arsredovisning.value)), // Deep copy
  );
  modal.value?.hide();
}

/**
 * Populerar att-åtgärda-listan i årsredovisningen utifrån aktuellt värde på
 * arsredovisning, sieFile och sieMessages.
 */
function populateTodoList() {
  addTodoListItem(arsredovisning.value.gredorState.todoList, {
    id: "worktasker-verify-company-details",
    title: "Kontrollera företagsuppgifter",
    timestamp: Date.now(),
    tasks: [
      { text: "Fyll i eller kontrollera företagsnamn, räkenskapsår och tidigare år under Grunduppgifter.", complete: false },
      { text: "Kontrollera att företaget får använda K2 och inte behöver revisionsberättelse.", complete: false },
    ],
  });

  if (sieFile.value != null) {
    // Vanliga att göra-uppgifter efter varje SIE-import
    addTodoListItem(arsredovisning.value.gredorState.todoList, {
      id: "sie-import-after",
      title: "Att göra efter SIE-import",
      description:
        "SIE-importen fyller inte i allt automatiskt. Följande (och" +
        " eventuellt mer) behöver du göra själv.",
      timestamp: Date.now(),
      tasks: [
        // Information om verksamheten behöver alltid fyllas i
        "Förvaltningsberättelse: Fyll i information om verksamheten",
        // Flerårsöversikten behöver kompletteras om företaget har haft mer än
        // ett tidigare räkenskapsår
        ...(arsredovisning.value.verksamhetsarTidigare.length > 1
          ? [
              "Förvaltningsberättelse: Komplettera flerårsöversikten med" +
                " tidigare räkenskapsår",
            ]
          : []),
        // Förändringar i eget kapital kan behöva kompletteras
        "Förvaltningsberättelse: Komplettera förändringar i eget kapital om" +
          " det behövs",
        // Resultatdispositionen behöver alltid kompletteras
        "Förvaltningsberättelse: Komplettera resultatdisposition med" +
          " styrelsens förslag",
        // Noter som t.ex. medelantalet anställda kan behöva läggas till
        "Noter: Lägg till eventuella noter om det behövs",
        // Underskrifter behöver alltid läggas till
        "Underskrifter: Lägg till underskrifter",
      ].map((message) => ({
        text: message,
        complete: false,
      })),
    });
  }

  if (sieMessages.value.length > 0) {
    // Varningar från SIE-importen
    addTodoListItem(arsredovisning.value.gredorState.todoList, {
      id: "sie-import-warnings",
      title: "Varningar från SIE-import",
      description: "Följande varningar uppstod när du importerade din SIE-fil.",
      timestamp: Date.now(),
      tasks: unref(sieMessages.value).map((message) => ({
        text: message,
        complete: false,
      })),
    });
  }
}

watch(sieFile, () => {
  if (sieFile.value) {
    handleSieFile(sieFile.value);
  } else {
    clearSieFileDataFromArsredovisning();
  }
});
</script>

<template>
  <CommonModal
    :id="`new-arsredovisning-modal-${instanceId}`"
    ref="modal"
    show-close-button
    title="Ny årsredovisning"
  >
    <div class="limit-width create-report">
      <CommonWizardSteps
        :steps="['Bokföring', 'Företag']"
        :current-step-number="currentStep === 'sie-import' ? 1 : 2"
      />

      <template v-if="currentStep === 'sie-import'">
        <h5>Hur vill du börja?</h5>
        <p>Välj en SIE-fil från ditt bokföringsprogram så fyller vi i resultat, balans och delar av förvaltningsberättelsen.</p>
        <CommonFileInput
          drag-and-drop-text-override="Dra och släpp din SIE-fil här"
          v-model="sieFile"
          :allowed-file-extensions="['.se', '.si', '.sie']"
          :disabled="busy"
          data-testid="new-arsredovisning-sie-file-input"
          allow-delete
        />
        <p class="manual-hint"><strong>Ingen SIE-fil?</strong> Välj <strong>Fyll i själv</strong> för att börja med en tom årsredovisning.</p>
      </template>

      <template v-else>
        <div v-if="sieFile" class="import-result" role="status"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> Bokföring importerad från {{ sieFile.name }}</div>
        <h5>Organisationsnummer</h5>
        <p>{{ sieFile ? "Kontrollera att numret stämmer med företaget i filen." : "Ange aktiebolagets organisationsnummer med tio siffror." }}</p>
        <CommonOrgnrInput
          v-model.trim="arsredovisning.foretagsinformation.organisationsnummer"
          data-testid="new-arsredovisning-modal-orgnr"
          :disabled="busy"
          placeholder="XXXXXX-XXXX"
          class="orgnr-input"
          @validation-status-change="
            (validationStatus) => (orgnrValidationStatus = validationStatus)
          "
        />
        <button type="button" class="btn btn-outline-primary mt-3" :disabled="busy || lookupBusy || orgnrValidationStatus !== 'ok'" @click="lookupCompany">
          {{ lookupBusy ? "Hämtar företagsnamn…" : "Hämta företagsnamn från SCB" }}
        </button>
        <p v-if="lookupMessage" role="status" class="small mt-2 mb-1">{{ lookupMessage }}</p>
        <p v-if="lookupName" class="fw-semibold mt-2 mb-1">{{ lookupName }}</p>
        <p class="manual-hint">Efter <strong>Skapa</strong> kan du kontrollera företagsnamn och räkenskapsår under <strong>Grunduppgifter</strong>.</p>
      </template>
    </div>

    <CommonWizardButtons
      v-if="currentStep === 'sie-import'"
      :next-button-disabled="busy"
      :next-button-text="
        busy
          ? 'Läser in filen…'
          : sieFile != null
            ? 'Nästa'
            : 'Fyll i själv'
      "
      previous-button-hidden
      @go-to-next-step="currentStep = 'foretagsuppgifter'"
    />

    <CommonWizardButtons
      v-else
      :next-button-disabled="
        busy || lookupBusy ||
        (orgnrValidationStatus !== 'ok' &&
          orgnrValidationStatus !== 'likely_not_aktiebolag')
      "
      :next-button-text="busy ? 'Skapar årsredovisning…' : 'Skapa'"
      :previous-button-disabled="busy || lookupBusy"
      @go-to-previous-step="currentStep = 'sie-import'"
      @go-to-next-step="createArsredovisning"
    />
  </CommonModal>
</template>

<style lang="scss" scoped>
@import "@/assets/_variables.scss";

.limit-width {
  width: min(100%, 36rem); min-width:0; color:#36567e;
  h5 { color:#133d85; font-weight:750; font-size:1.45rem; letter-spacing:-.03em; }
  .manual-hint { margin:1.2rem 0 0; font-size:.9rem; line-height:1.55; }
  .import-result { color:#086759; background:#e2f8f2; padding:.9rem; border-radius:12px; margin-bottom:1.2rem; overflow-wrap:anywhere; }
}

:deep(.orgnr-input) {
  width: 100%;
}
</style>
