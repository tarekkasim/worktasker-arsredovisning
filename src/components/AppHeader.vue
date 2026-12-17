<script lang="ts" setup>
import { unlockReport } from "@/util/reportFile.ts";
/**
 * Applikationens sidhuvud inklusive huvudmeny.
 */

import { getConfigValue } from "@/util/configUtils.ts";
import { nextTick, ref, useTemplateRef } from "vue";
import {
  parseGredorFile,
  requestOpenFile,
  requestSaveFile,
} from "@/util/fileUtils.ts";
import {
  type Arsredovisning,
  upgradeArsredovisningObject,
} from "@/model/arsredovisning/Arsredovisning.ts";
import type { DataContainer } from "@/model/DataContainer.ts";
import EditNewArsredovisningModal from "@/components/edit/EditNewArsredovisningModal.vue";
import type { ComponentExposed } from "vue-component-type-helpers";
import { Dropdown } from "bootstrap";
import { useModalStore } from "@/components/common/composables/useModalStore.ts";
import { askPassword, reportFilename, serializeReport } from "@/util/reportFile.ts";
import { downloadAnnualPdf } from "@/util/annualPdf.ts";
import { ensureWorkTaskerExport } from "@/util/worktaskerPayment.ts";

defineEmits<{ home: [] }>();
const props = defineProps<{
  /** Valfri sidrubrik. */
  pageTitle?: string;

  /** En funktion som returnerar iXBRL för utskriftsfunktionen. */
  getIxbrlForPreview?: () => Promise<string | undefined>;
}>();

/** Årsredovisningen som redigeras i applikationen. */
const arsredovisning = defineModel<Arsredovisning>("arsredovisning");

const environmentName = getConfigValue("VITE_ENV_NAME");

// Ny årsredovisning
const newArsredovisningModalRenderId = ref<number>(0);
const newArsredovisningModal =
  ref<ComponentExposed<typeof EditNewArsredovisningModal>>();

const { showMessageModal } = useModalStore();

async function showNewArsredovisningModal() {
  newArsredovisningModalRenderId.value++; // Så att komponenten nollställs
  await nextTick(); // Vänta tills den har uppdaterats
  newArsredovisningModal.value?.show(); // Nu kan vi visa modalen
}

// Öppna/Spara
async function importFile() {
  const file = await requestOpenFile(".wtutkast,.wtkopia,.gredorutkast,.gredorfardig");
  const json = await file?.text();
  if (json) {
    try {
      const unlocked = await unlockReport(json);
      if (unlocked === undefined) { return; }
      const arsredovisningInput = parseGredorFile<Arsredovisning>(unlocked, [
        "arsredovisning_utkast",
        "arsredovisning_fardig",
      ]).data;
      upgradeArsredovisningObject(arsredovisningInput);
      arsredovisning.value = arsredovisningInput;
    } catch {
      showMessageModal("Filen kunde inte öppnas. Kontrollera lösenordet om filen är skyddad. Välj ett utkast eller en kopia från WorkTasker.");
    }
  }
}

async function exportFile(protectedFile = false) {
  if (!arsredovisning.value) {
    throw new Error("arsredovisning is not defined");
  }

  const dataContainer: DataContainer<Arsredovisning> = {
    dataType: "arsredovisning_utkast",
    version: 1,
    data: arsredovisning.value,
  };

  const password = protectedFile ? await askPassword(true) : undefined;
  if (protectedFile && password === undefined) return;
  try {
    const json = await serializeReport(dataContainer, password);
    requestSaveFile(json, reportFilename(dataContainer.data, true), "application/json");
  } catch {
    showMessageModal("Utkastet kunde inte sparas. Försök igen i en uppdaterad webbläsare.");
  }
}

// Utskrift
const moreDropdownToggle = useTemplateRef("moreDropdownToggle");
const isPrinting = ref(false);

async function print() {
  if (!props.getIxbrlForPreview) {
    throw new Error("getIxbrlForPreview is not defined");
  }

  if (isPrinting.value) {
    return;
  }

  if (!arsredovisning.value || !(await ensureWorkTaskerExport(arsredovisning.value))) return;
  isPrinting.value = true;
  try {
    const ixbrl = await props.getIxbrlForPreview();
    if (ixbrl) {
      await downloadAnnualPdf(ixbrl, arsredovisning.value);
    }
  } catch {
    showMessageModal("PDF-filen kunde inte skapas. Prova igen via Färdigställ inför årsstämma.");
  } finally {
    isPrinting.value = false;
    if (moreDropdownToggle.value) {
      Dropdown.getInstance(moreDropdownToggle.value)?.hide();
    }
  }
}

// Felsökningspaket
const isExportingIXBRL = ref(false);

async function exportIXBRL() {
  if (!props.getIxbrlForPreview) {
    throw new Error("getIxbrlForPreview is not defined");
  }

  if (isExportingIXBRL.value) {
    return;
  }

  if (!arsredovisning.value || !(await ensureWorkTaskerExport(arsredovisning.value))) return;
  isExportingIXBRL.value = true;

  try {
    const ixbrl = await props.getIxbrlForPreview();
    if (ixbrl) {
      requestSaveFile(ixbrl, "arsredovisning.xhtml", "text/html");
    }
  } finally {
    isExportingIXBRL.value = false;
  }
}
</script>

<template>
  <header
    class="d-flex flex-row justify-content-between"
    :class="{ 'has-page-title': !!pageTitle }"
  >
    <div class="site-title">
      <h1>
        <button v-if="getIxbrlForPreview" type="button" class="home-button" @click="$emit('home')">Startsida</button>
        <a class="worktasker-brand" href="./#/" aria-label="WorkTasker Årsredovisning – till startsidan" title="Till startsidan">
          <span class="brand-mark" aria-hidden="true">W</span>
          <span class="brand-text"><strong>WorkTasker</strong><small>Årsredovisning</small></span>
        </a>
        <span v-if="environmentName && environmentName !== 'Beta'" aria-label="Miljö" class="environment">{{
          environmentName
        }}</span>
      </h1>

      <div v-if="arsredovisning" class="d-flex gap-2 menu">
        <button
          id="newArsredovisningBtn"
          class="btn btn-primary"
          @click="showNewArsredovisningModal"
        >
          <i class="bi bi-file-earmark"></i>Ny årsredovisning
        </button>
        <div id="openAndSaveArsredovisningBtns" class="gap-2">
          <button
            id="openArsredovisningBtn"
            class="btn btn-primary"
            @click="importFile"
          >
            <i class="bi bi-folder2-open"></i>Öppna
          </button>
          <button
            id="saveArsredovisningBtn"
            title="Spara på datorn. Välj Öppna här högst upp för att fortsätta senare."
            class="btn btn-primary"
            @click="exportFile()"
          >
            <i class="bi bi-floppy"></i>Spara utkast
          </button>
        </div>
        <div class="dropdown">
          <button
            v-if="getIxbrlForPreview"
            ref="moreDropdownToggle"
            aria-expanded="false"
            class="btn btn-outline-primary dropdown-toggle"
            data-bs-auto-close="outside"
            data-bs-toggle="dropdown"
            type="button"
          >
            Mer…
          </button>
          <ul class="dropdown-menu">
            <li><button type="button" class="dropdown-item" @click="exportFile(true)">Spara lösenordsskyddat utkast</button></li>
            <li>
              <a
                :role="!isPrinting ? 'button' : 'status'"
                class="dropdown-item"
                href="#"
                @click.prevent="print"
              >
                <template v-if="!isPrinting">
                  <i v-if="!isPrinting" class="bi bi-printer"></i>
                  Ladda ner årsredovisning (PDF)
                </template>
                <template v-else>
                  <div class="spinner-border"></div>
                  Förbereder utskrift…
                </template>
              </a>
            </li>
            <li>
              <a
                :role="!isExportingIXBRL ? 'button' : 'status'"
                class="dropdown-item"
                href="#"
                @click.prevent="exportIXBRL"
              >
                <template v-if="!isExportingIXBRL">
                  <i
                    v-if="!isExportingIXBRL"
                    class="bi bi-file-earmark-arrow-down"
                  ></i>
                  Avancerat: Exportera iXBRL-fil
                </template>
                <template v-else>
                  <div class="spinner-border"></div>
                  Förbereder iXBRL-export…
                </template>
              </a>
            </li>
          </ul>
        </div>
      </div>
    </div>

    <h2 v-if="pageTitle" class="page-title">{{ pageTitle }}</h2>

    <div class="extra-content">
      <div class="extra-content-contents">
        <slot name="extra-content" />
      </div>
    </div>
  </header>

  <EditNewArsredovisningModal
    :key="`modal-render-${newArsredovisningModalRenderId}`"
    ref="newArsredovisningModal"
    instance-id="AppHeader"
    @arsredovisning-created="(value) => (arsredovisning = value)"
  />
</template>

<style lang="scss" scoped>
@import "@/assets/_variables.scss";

header {
  background: #fff;
  padding: $spacing-md;
  border-radius: 0.875rem;
  padding-bottom: $spacing-md;
  border-bottom: 1px solid $border-color-normal;

  .site-title {
    display: flex;
  }

  h1 {
    margin-bottom: 0;
    display: flex;
    align-items: center;

    .worktasker-brand {
      text-decoration: none;
      &:hover strong { text-decoration: underline; }
      &:focus-visible { outline: 3px solid #3476cf; outline-offset: 3px; }
      display: flex;
      align-items: center;
      gap: 0.65rem;
      white-space: nowrap;
      color: #164493;
      .brand-mark {
        display: grid;
        place-items: center;
        font-size: 1.65rem;
        width: 3rem;
        height: 3rem;
        border-radius: 0.7rem;
        background: #ffd00a;
        color: #164493;
        font-weight: 800;
      }
      .brand-text {
        display: flex;
        flex-direction: column;
        font-size: 1.18rem;
        line-height: 1.15;
        small { font-size: 0.76rem; font-weight: 500; margin-top: 0.22rem; }
      }
    }

    .environment {
      position: relative;
      left: 16px;
      top: -3px;
      color: $secondary-color;
      font-weight: 600;
      font-style: italic;
      font-size: 18pt;

      &:after {
        content: "";
        display: inline-block;
        width: 16px;
      }
    }
  }

  .menu {
    padding-left: $spacing-xl;
    border-left: 1px solid $border-color-normal;
    margin-left: $spacing-xl;

    & > div {
      display: flex;
    }
  }

  .dropdown-menu {
    li:not(:last-child) {
      padding-bottom: $spacing-xs;
      border-bottom: 1px solid $border-color-normal;
    }

    li:not(:first-child) {
      padding-top: $spacing-xs;
    }
  }

  .extra-content-contents {
    display: flex;
    height: 100%;
  }

  &.has-page-title {
    .site-title,
    .extra-content {
      // Så att .page-title centreras
      flex-grow: 1;
      flex-basis: 0;
    }

    .page-title {
      align-self: center;
      font-size: $font-size-xxl;
      margin: 0;
    }

    .extra-content-contents {
      width: fit-content;
      margin-left: auto;
    }
  }
}

.home-button { background: white; color: #184fae; font-size: .93rem; border: 1px solid #cad6e4; padding: .55rem; border-radius: .55rem; margin-right: .7rem; }
@media (max-width: 1239px) {
  header:not(.has-page-title) {
    padding: .3rem;
    .site-title { flex-direction: column; min-width: 0; width: 100%; }
    h1 { justify-content: space-between; flex-wrap: wrap; }
    h1 .environment { font-size: .8rem; left: 0; top: 0; }
    h1 .environment:after { display: none; }
    h1 .worktasker-brand .brand-mark { width: 2rem; height: 2rem; font-size: 1rem; }
    h1 .worktasker-brand .brand-text { font-size: .95rem; }
    .menu { margin: .4rem 0 0; padding: 0; border: none; flex-wrap: wrap; gap: .25rem !important; }
    #openAndSaveArsredovisningBtns { display: contents; }
    .menu .btn { padding: .3rem .44rem; font-size: .84rem; min-height: 44px; }
    .menu > button, .menu > div > button { flex: 1; }
  }
}
</style>
