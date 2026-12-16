<script lang="ts" setup>
/**
 * En modal som låter användaren börja på en ny årsredovisning. Användaren
 * fyller i företagets organisationsnummer och kan hämta aktuellt företagsnamn
 * från SCB. Räkenskapsåren kontrolleras manuellt. Användaren har även
 * möjlighet att importera en SIE-fil.
 */

import { ref, unref, watch } from "vue";
import CommonModal from "@/components/common/CommonModal.vue";
import CommonFileInput from "@/components/common/CommonFileInput.vue";
import { starterArsredovisning } from "@/templates/starterArsredovisning.ts";
import {
  type Arsredovisning,
  createArsredovisningFromTemplate,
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

const { showMessageModal } = useModalStore();
const companyLookupStatus = ref("");
const lookupBusy = ref(false);

watch(
  () => arsredovisning.value.foretagsinformation.organisationsnummer,
  () => { companyLookupStatus.value = ""; },
);

async function lookupCompany() {
  if (lookupBusy.value || orgnrValidationStatus.value !== "ok") return;
  const company = arsredovisning.value.foretagsinformation;
  const orgnr = company.organisationsnummer.replace("-", "");
  lookupBusy.value = true;
  companyLookupStatus.value = "Hämtar företagsnamn från SCB…";
  try {
    const response = await fetch("/api/scb-company.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ orgnr }),
      signal: AbortSignal.timeout(12000),
    });
    if (company !== arsredovisning.value.foretagsinformation ||
        orgnr !== company.organisationsnummer.replace("-", "")) return;
    if (!response.ok) {
      companyLookupStatus.value = response.status === 404
        ? "Företaget hittades inte i SCB:s register."
        : response.status === 429
          ? "För många uppslag just nu. Försök igen om en stund."
          : "SCB är inte tillgängligt just nu.";
      return;
    }
    const result = await response.json();
    if (company !== arsredovisning.value.foretagsinformation ||
        orgnr !== company.organisationsnummer.replace("-", "")) return;
    if (result.orgnr !== orgnr || typeof result.foretagsnamn !== "string" ||
        !result.foretagsnamn.trim() || result.source !== "SCB") {
      throw new Error("Ogiltigt svar");
    }
    if (company.foretagsnamn && company.foretagsnamn !== result.foretagsnamn &&
        !window.confirm("Ersätta befintligt företagsnamn med namnet från SCB?")) {
      companyLookupStatus.value = "Befintligt företagsnamn behölls.";
      return;
    }
    company.foretagsnamn = result.foretagsnamn;
    companyLookupStatus.value = "Företagsnamn hämtat från SCB. Kontrollera uppgifterna.";
  } catch {
    companyLookupStatus.value = "Kunde inte hämta företagsnamnet från SCB.";
  } finally {
    lookupBusy.value = false;
  }
}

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
    <div class="limit-width">
      <CommonWizardSteps
        :steps="['SIE-import', 'Företagsuppgifter']"
        :current-step-number="currentStep === 'sie-import' ? 1 : 2"
      />

      <template v-if="currentStep === 'sie-import'">
        <h5>Importera bokföring (frivilligt)</h5>

        <p>
          Har du en SIE-fil från ditt bokföringssystem kan du importera den för
          att få resultaträkningen, balansräkningen och delar av
          förvaltningsberättelsen ifyllda automatiskt. Om SIE-filen innehåller
          ett organisationsnummer fylls även det i automatiskt.
        </p>

        <p>
          Efter import bör du kontrollera att fälten blev korrekt ifyllda samt
          fylla i de uppgifter som återstår – oftast delar av
          förvaltningsberättelsen och noterna.
        </p>

        <CommonFileInput
          v-model="sieFile"
          :allowed-file-extensions="['.se', '.si', '.sie']"
          :disabled="busy"
          data-testid="new-arsredovisning-sie-file-input"
          allow-delete
        />
      </template>

      <template v-else>
        <h5>Organisationsnummer</h5>

        <p>
          Skriv in företagets organisationsnummer och hämta företagsnamnet från SCB, eller fyll i namnet själv. Kontrollera räkenskapsåren under Grunduppgifter.
        </p>

        <CommonOrgnrInput
          v-model.trim="arsredovisning.foretagsinformation.organisationsnummer"
          data-testid="new-arsredovisning-modal-orgnr"
          :disabled="busy"
          placeholder="Skriv företagets organisationsnummer här…"
          class="orgnr-input"
          @validation-status-change="
            (validationStatus) => (orgnrValidationStatus = validationStatus)
          "
        />
        <button
          type="button"
          class="btn btn-outline-secondary mt-2"
          :disabled="busy || lookupBusy || orgnrValidationStatus !== 'ok'"
          @click="lookupCompany"
        >Hämta från SCB</button>
        <p v-if="companyLookupStatus" role="status" class="mt-2 mb-1">
          {{ companyLookupStatus }}
        </p>
        <label class="d-block mt-3">
          Företagsnamn
          <input
            v-model.trim="arsredovisning.foretagsinformation.foretagsnamn"
            class="form-control"
            :disabled="busy || lookupBusy"
          />
        </label>
      </template>
    </div>

    <CommonWizardButtons
      v-if="currentStep === 'sie-import'"
      :next-button-disabled="busy"
      :next-button-text="
        busy
          ? 'Vänta – arbetar…'
          : sieFile != null
            ? 'Nästa'
            : 'Hoppa över import'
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
      :next-button-text="busy ? 'Vänta – arbetar…' : 'Skapa'"
      :previous-button-disabled="busy || lookupBusy"
      @go-to-previous-step="currentStep = 'sie-import'"
      @go-to-next-step="createArsredovisning"
    />
  </CommonModal>
</template>

<style lang="scss" scoped>
@import "@/assets/_variables.scss";

.limit-width {
  width: var(--bs-modal-width, 500px);
}

:deep(.orgnr-input) {
  width: 75%;
}
</style>
