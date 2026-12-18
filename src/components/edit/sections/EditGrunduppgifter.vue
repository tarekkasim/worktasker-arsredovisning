<script lang="ts" setup>
/**
 * En komponent för att redigera grunduppgifter i årsredovisningen.
 * Hanterar information som företagsnamn, organisationsnummer, författare, redovisningsvaluta och räkenskapsår.
 */

import { type Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import { REDOVISNINGSVALUTOR } from "@/data/redovisningsvalutor.ts";
import { AVGIVANDE_TYPER } from "@/data/avgivande.ts";
import BolagsverketHistory from "@/components/edit/sections/BolagsverketHistory.vue";
import CommonFileInput from "@/components/common/CommonFileInput.vue";
import CommonDeleteButton from "@/components/common/CommonDeleteButton.vue";
import CommonAccordion from "@/components/common/CommonAccordion.vue";
import CommonAccordionItem from "@/components/common/CommonAccordionItem.vue";
import { ref, watch } from "vue";
import CommonOrgnrInput, {
  type OrgnrValidationStatus,
} from "@/components/common/CommonOrgnrInput.vue";

/** Årsredovisningen som innehåller grunduppgifterna. */
const arsredovisning = defineModel<Arsredovisning>("arsredovisning", {
  required: true,
});

const maxLogoSizeKB = 512;

const orgnrValidationStatus = ref<OrgnrValidationStatus>("awaiting_input");
const lookupBusy = ref(false);
const lookupMessage = ref("");
const lookupName = ref("");
const normalizedOrg = () =>
  arsredovisning.value.foretagsinformation.organisationsnummer.replace(/-/g, "");
let lookupRevision = 0;

watch(normalizedOrg, () => {
  lookupRevision++;
  lookupMessage.value = "";
  lookupName.value = "";
});

async function lookupCompany() {
  if (lookupBusy.value || orgnrValidationStatus.value !== "ok") return;
  const number = normalizedOrg();
  const revision = ++lookupRevision;
  lookupBusy.value = true;
  lookupMessage.value = "";
  lookupName.value = "";
  try {
    const response = await fetch(new URL("scb-lookup/", window.location.href), {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ orgnr: number }),
      cache: "no-store",
      credentials: "same-origin",
      signal: AbortSignal.timeout(10000),
    });
    if (revision !== lookupRevision || number !== normalizedOrg()) return;
    if (response.status === 404) {
      lookupMessage.value = "Företaget hittades inte hos SCB. Ange företagsnamnet manuellt.";
      return;
    }
    if (!response.ok) throw new Error("lookup");
    const result = await response.json() as { namn?: unknown };
    if (typeof result.namn !== "string" || !result.namn.trim() || result.namn.length > 512)
      throw new Error("lookup");
    if (revision !== lookupRevision || number !== normalizedOrg()) return;
    lookupName.value = result.namn.trim();
    if (!arsredovisning.value.foretagsinformation.foretagsnamn)
      arsredovisning.value.foretagsinformation.foretagsnamn = lookupName.value;
    lookupMessage.value = "Företagsnamn hämtat från SCB. Kontrollera att det stämmer.";
  } catch {
    if (revision === lookupRevision)
      lookupMessage.value = "SCB-uppslagning är tillfälligt otillgänglig. Du kan fortsätta manuellt.";
  } finally {
    lookupBusy.value = false;
  }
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
    >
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
          {{ lookupBusy ? "Hämtar företagsnamn…" : "Hämta företagsnamn från SCB" }}
        </button>
        <p v-if="lookupMessage" role="status" class="small mt-2 mb-1">{{ lookupMessage }}</p>
        <p v-if="lookupName" class="fw-semibold mt-2 mb-1">{{ lookupName }}</p>
        <button
          v-if="lookupName && lookupName !== arsredovisning.foretagsinformation.foretagsnamn"
          type="button"
          class="btn btn-outline-primary mt-2"
          @click="applyCompanyName"
        >
          Använd företagsnamnet från SCB
        </button>
      </div>

      <BolagsverketHistory :orgnr="arsredovisning.foretagsinformation.organisationsnummer" :valid="orgnrValidationStatus === 'ok'" />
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
      <div data-testid="edit-grunduppgifter-rakenskapsar-nuvarande">
        <div class="input-section">
          <label class="form-label" for="startdatumNuvarande">
            Startdatum räkenskapsår för årsredovisningen:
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
            >Slutdatum räkenskapsår för årsredovisningen:</label
          >
          <input
            id="slutdatumNuvarande"
            v-model.trim="arsredovisning.verksamhetsarNuvarande.slutdatum"
            class="form-control"
            type="date"
          />
        </div>
      </div>

      <div
        v-for="i in 3"
        :key="`rakenskapsar-${i}`"
        :data-testid="`edit-grunduppgifter-rakenskapsar-nuvarande-${i}`"
        class="input-section"
      >
        <hr />

        <div class="form-check input-section">
          <input
            :id="`verksamhetsarTidigareAktivt${i}`"
            :checked="arsredovisning.verksamhetsarTidigare[i - 1] != null"
            class="form-check-input"
            type="checkbox"
            @change="
              (event: Event) => {
                if (event.target) {
                  if ((<HTMLInputElement>event.target).checked) {
                    while (arsredovisning.verksamhetsarTidigare.length < i) {
                      arsredovisning.verksamhetsarTidigare.push({
                        startdatum: '2000-01-01',
                        slutdatum: '2000-12-31',
                      });
                    }
                  } else {
                    arsredovisning.verksamhetsarTidigare.length = i - 1;
                  }
                }
              }
            "
          />
          <label
            :for="`verksamhetsarTidigareAktivt${i}`"
            class="form-check-label"
          >
            Verksamheten existerade {{ i }} år före årsredovisningens
            räkenskapsår
          </label>
        </div>
        <template v-if="arsredovisning.verksamhetsarTidigare.length > i - 1">
          <div class="input-section">
            <label :for="`startdatumTidigare${i}`" class="form-label"
              >Startdatum tidigare räkenskapsår, {{ i }} år före
              årsredovisningens räkenskapsår:</label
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
              >Slutdatum tidigare räkenskapsår, {{ i }} år före
              årsredovisningens räkenskapsår:</label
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
