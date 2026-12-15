<script lang="ts" setup>
/**
 * Startsida med möjlighet att återgå till det lokala utkastet.
 */

import { useGredorStorage } from "@/components/common/composables/useGredorStorage.ts";
import { parseGredorFile, requestOpenFile } from "@/util/fileUtils.ts";
import {
  type Arsredovisning,
  createArsredovisningFromTemplate,
  upgradeArsredovisningObject,
} from "@/model/arsredovisning/Arsredovisning.ts";
import { exampleArsredovisning } from "@/templates/exampleArsredovisning.ts";
import EditNewArsredovisningModal from "@/components/edit/EditNewArsredovisningModal.vue";
import { nextTick, ref } from "vue";
import type { ComponentExposed } from "vue-component-type-helpers";
import { useModalStore } from "@/components/common/composables/useModalStore.ts";
import isMobile from "is-mobile";

/** Årsredovisningen som redigeras i applikationen. */
const arsredovisning = defineModel<Arsredovisning>("arsredovisning", {
  required: true,
});

const showFirstLaunchScreen = defineModel<boolean>("visible", { required: true });

// Äldre versioner sparade false när användaren gick vidare till redigeraren.
// Autosparningen i sig finns även för en tom mall.
const firstVisit = useGredorStorage(
  "AppShowFirstLaunchScreen",
  true,
);

const { showMessageModal } = useModalStore();

const newArsredovisningModalRenderId = ref<number>(0);
const newArsredovisningModal =
  ref<ComponentExposed<typeof EditNewArsredovisningModal>>();

const isRunningOnMobile = isMobile();

function openDraft(value: Arsredovisning) {
  if (!firstVisit.value && !window.confirm(
    "Det här ersätter ditt lokala utkast. Vill du fortsätta? Välj Avbryt om du vill spara utkastet på datorn först.",
  )) return;

  arsredovisning.value = value;
  firstVisit.value = false;
  showFirstLaunchScreen.value = false;
}

// Hantering av knappar
async function showNewArsredovisningModal() {
  if (!showFirstLaunchScreen.value) {
    return; // Förhindra flera klick
  }

  newArsredovisningModalRenderId.value++; // Så att komponenten nollställs
  await nextTick(); // Vänta tills den har uppdaterats
  newArsredovisningModal.value?.show(); // Nu kan vi visa modalen
}

async function importFile() {
  if (!showFirstLaunchScreen.value) {
    return; // Förhindra flera klick
  }

  const file = await requestOpenFile(".gredorutkast,.gredorfardig");
  const json = await file?.text();
  if (json) {
    try {
      const arsredovisningInput = parseGredorFile<Arsredovisning>(json, [
        "arsredovisning_utkast",
        "arsredovisning_fardig",
      ]).data;
      upgradeArsredovisningObject(arsredovisningInput);
      openDraft(arsredovisningInput);
    } catch {
      showMessageModal("Filen är ogiltig och kan inte öppnas.");
    }
  }
}

function showExampleArsredovisning() {
  if (!showFirstLaunchScreen.value) {
    return; // Förhindra flera klick
  }

  openDraft(createArsredovisningFromTemplate(exampleArsredovisning));
}

// Callbacks
function onArsredovisningCreated(value: Arsredovisning) {
  if (!showFirstLaunchScreen.value) {
    return; // Förhindra flera klick
  }

  openDraft(value);
}
</script>

<template>
  <transition appear name="fade">
    <div v-if="showFirstLaunchScreen" class="first-launch-container">
      <section class="welcome-shell">
        <div class="welcome-brand"><span class="brand-mark">W</span><strong>WorkTasker</strong></div>
        <div class="welcome-content">
          <div class="welcome-intro">
            <h2>Din årsredovisning, steg för steg.</h2>
            <p>Skapa en K2-årsredovisning för ditt aktiebolag utan revisor. Importera bokföringen, fyll i uppgifter och se rapporten direkt.</p>
            <p class="welcome-note">Prova gratis just nu. Planerat pris är 199 kr exkl. moms per bolag och räkenskapsår. Digital inlämning och BankID ingår inte.</p>
          </div>
          <div class="welcome-actions">
            <button v-if="!firstVisit" class="action-card primary-action" data-testid="resume-draft" @click="showFirstLaunchScreen = false">
              <i class="bi bi-pencil-square" aria-hidden="true"></i>
              <span><strong>Fortsätt med utkast</strong><small>Senast sparat i den här webbläsaren</small></span>
              <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </button>
            <button class="action-card" :class="{ 'primary-action': firstVisit }" data-testid="first-launch-screen-new-arsredovisning-button" @click="showNewArsredovisningModal">
              <i class="bi bi-file-earmark-plus" aria-hidden="true"></i>
              <span><strong>Skapa årsredovisning</strong><small>Starta från grunden eller importera SIE</small></span>
              <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </button>
            <button class="action-card" data-testid="first-launch-screen-open-arsredovisning-button" @click="importFile">
              <i class="bi bi-folder2-open" aria-hidden="true"></i>
              <span><strong>Öppna sparad fil</strong><small>Fortsätt där du slutade</small></span>
              <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </button>
            <button class="action-card" data-testid="first-launch-screen-example-arsredovisning-button" @click="showExampleArsredovisning">
              <i class="bi bi-eye" aria-hidden="true"></i>
              <span><strong>Visa exempel</strong><small>Utforska verktyget med exempeldata</small></span>
              <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </button>
          </div>
        </div>
        <p v-if="isRunningOnMobile" class="welcome-mobile">För bästa redigeringsupplevelse rekommenderas en dator.</p>
        <div class="welcome-footer"><span>Kontrollera alltid uppgifterna innan årsredovisningen skrivs under.</span><nav class="d-flex flex-wrap gap-3" aria-label="Information och villkor"><a href="./priser/">Priser</a><RouterLink to="/om">Om tjänsten</RouterLink></nav></div>
      </section>
    </div>
  </transition>

  <EditNewArsredovisningModal
    :key="`modal-render-${newArsredovisningModalRenderId}`"
    ref="newArsredovisningModal"
    instance-id="AppFirstLaunchScreen"
    @arsredovisning-created="onArsredovisningCreated"
  />
</template>

<style lang="scss" scoped>
@import "@/assets/_variables.scss";

.first-launch-container {
  position: fixed;
  inset: 0;
  overflow: auto;
  background: #e8eef6;
  display: grid;
  place-items: center;
  padding: 1.5rem;
  z-index: 20;
}
.welcome-shell {
  width: min(1050px, 100%);
  border-radius: 1.4rem;
  background: #fff;
  box-shadow: 0 24px 80px rgba(0, 16, 46, 0.16);
  overflow: hidden;
  color: #00102e;
  .welcome-brand {
    display: flex;
    align-items: center;
    gap: 0.8rem;
    padding: 1.3rem 2rem;
    border-bottom: 1px solid #e1e8f0;
    font-size: 1.3rem;
    .brand-mark { display: grid; place-items: center; background: #ffd00a; color: #00102e; border-radius: 0.65rem; width: 2.6rem; height: 2.6rem; font-weight: 800; }
  }
  .welcome-content { display: grid; grid-template-columns: 1fr 1fr; gap: 2.5rem; padding: 2.5rem; align-items: center; }
  h2 { font-size: clamp(2rem, 3.8vw, 3.35rem); font-weight: 750; line-height: 1.08; letter-spacing: -0.035em; }
  p { color: #455369; line-height: 1.65; }
  .welcome-note { background: #f0f4f9; padding: 1rem; border-left: 4px solid #ffd00a; border-radius: 0.6rem; font-size: 0.9rem; }
  .welcome-actions { display: grid; gap: 0.9rem; }
  .action-card { display: flex; align-items: center; gap: 1rem; width: 100%; text-align: left; border: 1px solid #c9d4e4; border-radius: 0.9rem; padding: 1.2rem; background: white; color: #00102e; transition: background .16s, border-color .16s; i { font-size: 1.5rem; } span { flex: 1; display: flex; flex-direction: column; } strong { font-size: 1.07rem; } small { margin-top: .2rem; } &:hover { background: #f3f6fa; border-color: #00102e; } }
  .primary-action { background: #ffd00a; border-color: #ffd00a; &:hover { background: #efbd00; } }
  .welcome-footer { display: flex; flex-wrap: wrap; justify-content: space-between; gap: .75rem; background: #00102e; color: #fff; padding: 1.1rem 2rem; font-size: .86rem; a { color: #ffd00a; } }
  .welcome-mobile { padding: 0 1.4rem; }
}
@media (max-width: 720px) {
  .first-launch-container { padding: 0.5rem; place-items: start center; }
  .welcome-shell .welcome-content { grid-template-columns: 1fr; padding: 1.4rem; gap: 1rem; }
}
// Transitions
.fade-enter-active,
.fade-leave-active {
  transition: $transition-base;
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}
</style>
