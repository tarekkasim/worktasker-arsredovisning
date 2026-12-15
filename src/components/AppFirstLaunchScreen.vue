<script lang="ts" setup>
import { unlockReport } from "@/util/reportFile.ts";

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

const props = defineProps<{ canResume: boolean }>();
const showFirstLaunchScreen = defineModel<boolean>("visible", { required: true });
function mayReplace() {
  return !props.canResume || window.confirm("Den nya rapporten ersätter ditt lokala utkast. Har du sparat en kopia? Välj Avbryt om du vill fortsätta med utkastet.");
}

const { showMessageModal } = useModalStore();

const newArsredovisningModalRenderId = ref<number>(0);
const newArsredovisningModal =
  ref<ComponentExposed<typeof EditNewArsredovisningModal>>();

const isRunningOnMobile = isMobile();

// Hantering av knappar
async function showNewArsredovisningModal() {
  if (!showFirstLaunchScreen.value || !mayReplace()) {
    return; // Förhindra flera klick
  }

  newArsredovisningModalRenderId.value++; // Så att komponenten nollställs
  await nextTick(); // Vänta tills den har uppdaterats
  newArsredovisningModal.value?.show(); // Nu kan vi visa modalen
}

async function importFile() {
  if (!showFirstLaunchScreen.value || !mayReplace()) {
    return; // Förhindra flera klick
  }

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
      return;
    }
    showFirstLaunchScreen.value = false;
  }
}

function showExampleArsredovisning() {
  if (!showFirstLaunchScreen.value || !mayReplace()) {
    return; // Förhindra flera klick
  }

  arsredovisning.value = createArsredovisningFromTemplate(
    exampleArsredovisning,
  );
  showFirstLaunchScreen.value = false;
}

// Callbacks
function onArsredovisningCreated(value: Arsredovisning) {
  if (!showFirstLaunchScreen.value) {
    return; // Förhindra flera klick
  }

  arsredovisning.value = value;
  showFirstLaunchScreen.value = false;
}
</script>

<template>
  <transition appear name="fade">
    <div v-if="showFirstLaunchScreen" class="first-launch-container">
      <section class="welcome-shell">
        <div class="welcome-bar">
          <a class="welcome-brand" href="./#/" aria-label="WorkTasker – till startsidan" title="Till startsidan">
            <span class="brand-mark" aria-hidden="true">W</span><strong>WorkTasker</strong>
          </a>
          <a class="home-link" href="./#/"><i class="bi bi-arrow-left" aria-hidden="true"></i> Startsida</a>
        </div>
        <div class="welcome-content">
          <div class="welcome-intro">
            <span class="eyebrow">Årsredovisning K2</span>
            <h2>Din årsredovisning,<br><em>steg för steg.</em></h2>
            <p>För mindre aktiebolag utan revisor. Börja med bokföringen och fyll i det som saknas. Du kan spara ett utkast när du vill.</p>
            <ol class="journey">
              <li><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>Importera eller fyll i själv</li>
              <li><i class="bi bi-list-check" aria-hidden="true"></i>Granska uppgifterna</li>
              <li><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>Spara som PDF för underskrift</li>
            </ol>
          </div>
          <div class="welcome-actions">
            <button v-if="canResume" class="action-card primary-action" type="button" @click="showFirstLaunchScreen = false">
              <i class="bi bi-arrow-return-right" aria-hidden="true"></i>
              <span><strong>Fortsätt med min årsredovisning</strong><small>Öppna utkastet i den här webbläsaren</small></span><i class="bi bi-arrow-right" aria-hidden="true"></i>
            </button>
            <button class="action-card" :class="{ 'primary-action': !canResume }" data-testid="first-launch-screen-new-arsredovisning-button" @click="showNewArsredovisningModal">
              <i class="bi bi-file-earmark-plus" aria-hidden="true"></i>
              <span><strong>Skapa årsredovisning</strong><small>Importera en SIE-fil eller fyll i uppgifterna själv</small></span>
              <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </button>
            <button class="action-card" data-testid="first-launch-screen-open-arsredovisning-button" @click="importFile">
              <i class="bi bi-folder2-open" aria-hidden="true"></i>
              <span><strong>Öppna sparad fil</strong><small>Välj ett utkast eller en sparad kopia på din enhet</small></span>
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
        <div class="welcome-footer"><span>BankID-signering sker i en separat tjänst. Du lämnar själv in årsredovisningen.</span><nav class="d-flex flex-wrap gap-3" aria-label="Information och villkor"><a href="./priser/">Priser</a><RouterLink to="/om">Om tjänsten</RouterLink></nav></div>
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
  position: fixed; inset: 0; z-index: 20; overflow: auto;
  background: radial-gradient(ellipse at 12% 0%, #d7edff, transparent 60%), #f1f6ff;
  display: grid; grid-template-columns: minmax(0,1fr); place-items: safe center; padding: clamp(.5rem,3vw,3rem);
}
.welcome-shell {
  width: min(1080px,100%); background: white; color:#163969; border: 1px solid #d5e5fb;
  border-radius: 26px; overflow: hidden; box-shadow: 0 22px 65px #2456a51a;
  a { text-decoration: none; color: #184baf; }
  a:hover { text-decoration: underline; }
  a:focus-visible, button:focus-visible { outline: 3px solid #218de0; outline-offset: 3px; }
}
.welcome-bar,.welcome-brand,.welcome-footer { display:flex; align-items:center; gap: .75rem; }
.welcome-bar,.welcome-footer { justify-content:space-between; flex-wrap:wrap; padding: 1.15rem clamp(1rem,3vw,2rem); }
.welcome-brand { font-size:1.28rem; letter-spacing:-.04em; }
.brand-mark { display:grid;place-items:center;background:#ffd00a;color:#123e93;width:2.55rem;height:2.55rem;border-radius:13px;font-weight:850; }
.home-link { font-size:.9rem; font-weight:650; }
.welcome-content { display:grid; grid-template-columns: .98fr 1.02fr; border-block:1px solid #e0eafa; }
.welcome-intro { padding:clamp(1.5rem,4vw,3.35rem); background:radial-gradient(circle at 100% 100%,#1d74df 0 17%,transparent 17.2%),radial-gradient(circle at 100% 100%,#2863ce 0 30%,transparent 30.2%),linear-gradient(130deg,#103e9a,#1458c8); color:white; }
.eyebrow { font-size:.78rem; font-weight:750; letter-spacing:.11em; text-transform:uppercase; }
h2 { color:white; font-size:clamp(2rem,3.5vw,3rem); font-weight:780; letter-spacing:-.045em; line-height:1.09; margin:1.1rem 0; }
em { color:#ffda36;font-style:normal; }
p { line-height:1.65; }
.journey { list-style:none; margin:1.5rem 0 0; padding:0; display:grid; gap:.75rem; font-size:.93rem; font-weight:550; }
.journey i { color:#ffde58; margin-right:.75rem; font-size:1.15rem; }
.welcome-actions { display:grid; align-content:center; padding:clamp(1.2rem,3vw,2.4rem); gap:.85rem; min-width:0; }
.action-card {
  display:flex; align-items:center; gap:.95rem; text-align:left; padding:1.1rem; border:1px solid #d4e2f5; border-radius:16px; background:white; color:#173c76; transition:background .16s,border-color .16s,box-shadow .16s;
  i:first-child { display:grid;place-items:center;flex:none;width:2.65rem;height:2.65rem;background:#edf5ff;border-radius:13px;color:#175acd;font-size:1.3rem; }
  span { flex:1; min-width:0; overflow-wrap:anywhere; }
  strong,small { display:block; } strong { line-height:1.3;letter-spacing:-.02em; }
  small { font-size:.84rem;margin-top:.25rem;color:#486285; }
  &:hover { background:#f6faff;border-color:#76a4ed;box-shadow:0 6px 16px #1959af12; }
}
.primary-action { background:#ffd321;border-color:#ffd321;color:#113982; i:first-child { background:#fff3b7;color:#123d91; } small { color:#24446c; } &:hover {background:#ffdf53;border-color:#efc016;} }
.welcome-footer,.welcome-mobile { font-size:.84rem; color:#456180; }
.welcome-mobile { margin:1rem; }
@media(max-width:760px) {
  .first-launch-container { place-items:start center; }
  .welcome-content { grid-template-columns:minmax(0,1fr); }
  .journey { display:none; }
  .welcome-intro { padding:1.3rem; p { margin:0; font-size:.91rem; } }
  h2 { font-size:clamp(1.48rem,6.8vw,2rem);margin:.65rem 0; }
  .welcome-actions { padding:1rem; }
  .action-card { padding:.85rem;gap:.65rem; }
  .welcome-brand { font-size:1.05rem;gap:.45rem; }
  .home-link {font-size:.8rem;}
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
