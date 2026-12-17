<script lang="ts" setup>
/**
 * En wizard för att dirigera användaren genom processen att färdigställa
 * årsredovisningen inför årsstämma.
 *
 * Wizarden är en modal som stegvis guidar användaren genom uppladdning av
 * signerad PDF, inmatning av uppgifter, acceptering av Bolagsverkets avtal,
 * validering och nedladdning av nödvändiga filer.
 */

import { onBeforeUnmount, onMounted, provide, ref, watch } from "vue";
import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import FinalizeDownloadReport from "@/components/tools/finish/finalize/steps/FinalizeDownloadReport.vue";
import type { ComponentExposed } from "vue-component-type-helpers";
import CommonModal from "@/components/common/CommonModal.vue";
import FinalizeReminder from "@/components/tools/finish/finalize/steps/FinalizeReminder.vue";
import FinalizeDownloadGredor from "@/components/tools/finish/finalize/steps/FinalizeDownloadGredor.vue";
import FinalizeFinish from "@/components/tools/finish/finalize/steps/FinalizeFinish.vue";
import type { TodoList } from "@/model/todolist/TodoList.ts";
import RenderMain from "@/components/render/RenderMain.vue";
import { useIXBRLGenerator } from "@/components/tools/finish/common/composables/useIXBRLGenerator.ts";
import FinalizeGredorValidation from "@/components/tools/finish/finalize/steps/FinalizeGredorValidation.vue";
import { getWorkTaskerPayment, isPaidExportEnabled, workTaskerPaymentMode } from "@/util/worktaskerPayment.ts";

const props = defineProps<{
  /** Årsredovisningen som ska skickas in till Bolagsverket. */
  arsredovisning: Arsredovisning;

  /** Modalen som wizarden ligger i. */
  modal?: ComponentExposed<typeof CommonModal>;
}>();

// Keep invitations in this wizard only, separate from saved report data.
const invitations = ref({ link: "", people: [] as { name: string; email: string }[] });
watch(() => JSON.stringify([props.arsredovisning.id, props.arsredovisning.redovisningsinformation.underskrifter.map(person => [person.tilltalsnamn, person.efternamn])]), () => {
  const people = props.arsredovisning.redovisningsinformation.underskrifter.map(person => ({
    name: [person.tilltalsnamn, person.efternamn].filter(Boolean).join(" "),
    email: "",
  }));
  invitations.value = { link: "", people: people.length ? people : [{ name: "", email: "" }] };
}, { immediate: true });
provide("worktasker-invitations", invitations);

/** Att-åtgärda-lista där fel/varningar kan läggas till av denna komponent. */
const todoList = defineModel<TodoList>("todoList", {
  required: true,
});

const ixbrl = ref<string | null>(null);
const hasDownloadedGredorfardig = ref<boolean>(false);
const hasDownloadedPdf = ref<boolean>(false);
const originalHash = ref("");
watch(() => JSON.stringify({ ...props.arsredovisning, gredorState: undefined }), () => {
  originalHash.value = "";
  hasDownloadedGredorfardig.value = false;
  hasDownloadedPdf.value = false;
});

const numSteps = 5;
const currentStep = ref<"reminder" | "gredorValidation" | "downloadGredor" | "downloadReport" | "finish">("reminder");


 // Remember only the current report version and wizard step in this tab.
 // No signed PDF, invitation URL or email address is written to storage.
const signingResumeKey = "WorkTaskerFreeSigningV1:" + location.pathname;
async function signingVersion() {
  const snapshot = { ...props.arsredovisning, gredorState: undefined };
  const bytes = await crypto.subtle.digest("SHA-256", new TextEncoder().encode(JSON.stringify(snapshot)));
  return Array.from(new Uint8Array(bytes), value => value.toString(16).padStart(2, "0")).join("");
}
async function rememberSigning() {
  try {
    const version = await signingVersion();
    if (currentStep.value === "finish") {
      sessionStorage.setItem(signingResumeKey, version);
      if (originalHash.value) sessionStorage.setItem(signingResumeKey + ":original", JSON.stringify({ version, hash: originalHash.value }));
      else sessionStorage.removeItem(signingResumeKey + ":original");
    }
  } catch {
    // The signing workflow still works if browser storage is unavailable.
  }
}
function clearSigningResume() {
  try { sessionStorage.removeItem(signingResumeKey); sessionStorage.removeItem(signingResumeKey + ":original"); } catch { /* optional storage */ }
}
const signingPaymentMessage = ref("");
let checkingSigningPayment = false;
async function signingPaymentVerified(): Promise<boolean> {
  if (!isPaidExportEnabled()) return true;
  try {
    const payment = await getWorkTaskerPayment(props.arsredovisning);
    if (payment.status === "paid" && payment.mode === workTaskerPaymentMode()) {
      signingPaymentMessage.value = "";
      return true;
    }
  } catch { /* Fail closed if payment verification is unavailable. */ }
  signingPaymentMessage.value = "Betalningen är inte verifierad. Kontrollera status under Betalning och kvitto.";
  return false;
}
async function resumeSigning() {
  try {
    const remembered = sessionStorage.getItem(signingResumeKey);
    if (!remembered) return;
    if (remembered !== await signingVersion()) {
      clearSigningResume();
      return;
    }
    if (currentStep.value !== "reminder") return;
    // A cached wizard marker is not a payment entitlement.
    if (!(await signingPaymentVerified())) { clearSigningResume(); return; }
    if (currentStep.value !== "reminder" || remembered !== await signingVersion()) return;
    const reference = JSON.parse(sessionStorage.getItem(signingResumeKey + ":original") || "null");
    if (reference?.version === remembered && typeof reference.hash === "string" && /^[a-f0-9]{64}$/.test(reference.hash)) originalHash.value = reference.hash;
    hasDownloadedGredorfardig.value = true;
    hasDownloadedPdf.value = true;
    currentStep.value = "finish";
  } catch { /* optional storage */ }
}
async function goToSigning() {
  if (checkingSigningPayment || !hasDownloadedPdf.value) return;
  checkingSigningPayment = true;
  try {
    if (!(await signingPaymentVerified())) { clearSigningResume(); return; }
    if (currentStep.value !== "downloadReport" || !hasDownloadedPdf.value) return;
    currentStep.value = "finish";
    void rememberSigning();
  } finally { checkingSigningPayment = false; }
}
function leaveSigning() {
  clearSigningResume();
  props.modal?.hide();
}
onMounted(() => { void resumeSigning(); });

// Generering av iXBRL - sker i bakgrunden
const renderMain = ref<ComponentExposed<typeof RenderMain>>();

const { tryGenerateIXBRLInInterval } = useIXBRLGenerator({
  renderMain,
  arsredovisning: props.arsredovisning,
  ixbrlOutput: ixbrl,
});
let reportGeneratorIntervalId: number | undefined;
let reportGeneratorTimeoutId: ReturnType<typeof setTimeout> | undefined;
onMounted(() => {
  ixbrl.value = null;

  // Timeout så att förhandsgranskningen hinner ladda in innan vi skapar iXBRL
  reportGeneratorTimeoutId = setTimeout(() => {
    // Konvertera renderad HTML till iXBRL
    reportGeneratorIntervalId = tryGenerateIXBRLInInterval();
  }, 250);
});

onBeforeUnmount(() => {
  if (reportGeneratorTimeoutId != null) clearTimeout(reportGeneratorTimeoutId);
  if (reportGeneratorIntervalId != null) {
    clearInterval(reportGeneratorIntervalId);
  }
});
</script>

<template>
  <div class="finalize-wizard-content">
  <div hidden>
    <RenderMain
      ref="renderMain"
      :arsredovisning="arsredovisning"
      :show-faststallelseintyg="false"
    />
  </div>
  <div class="final-progress" aria-hidden="true">
    <span v-for="(key, i) in ['reminder','gredorValidation','downloadGredor','downloadReport','finish']" :key="key"
      :class="{ reached: i <= ['reminder','gredorValidation','downloadGredor','downloadReport','finish'].indexOf(currentStep) }"></span>
  </div>
  <p v-if="signingPaymentMessage" class="alert alert-warning" role="status">{{ signingPaymentMessage }}</p>
  <Suspense :key="currentStep">
    <div class="finalize-step">
  <FinalizeReminder
    v-if="currentStep === 'reminder'"
    :arsredovisning="arsredovisning"
    :current-step-number="1"
    :num-steps="numSteps"
    class="limit-width"
    @go-to-next-step="currentStep = 'gredorValidation'"
  />
  <FinalizeGredorValidation
    v-if="currentStep === 'gredorValidation'"
    v-model:todo-list="todoList"
    :arsredovisning="arsredovisning"
    :current-step-number="2"
    :ixbrl="ixbrl"
    :num-steps="numSteps"
    class="limit-width"
    @go-to-previous-step="currentStep = 'reminder'"
    @go-to-next-step="currentStep = 'downloadGredor'"
  />
  <FinalizeDownloadGredor
    v-if="currentStep === 'downloadGredor'"
    v-model:has-downloaded-gredorfardig="hasDownloadedGredorfardig"
    :arsredovisning="arsredovisning"
    :current-step-number="3"
    :num-steps="numSteps"
    class="limit-width"
    @go-to-previous-step="currentStep = 'gredorValidation'"
    @go-to-next-step="currentStep = 'downloadReport'"
  />
  <FinalizeDownloadReport
    v-if="currentStep === 'downloadReport' && ixbrl != null"
    v-model:has-downloaded-pdf="hasDownloadedPdf"
    v-model:original-hash="originalHash"
    :arsredovisning="arsredovisning"
    :current-step-number="4"
    :ixbrl="ixbrl"
    :num-steps="numSteps"
    class="limit-width"
    @go-to-previous-step="currentStep = 'downloadGredor'"
    @go-to-next-step="goToSigning"
  />
  <FinalizeFinish
    v-if="currentStep === 'finish'"
    :original-hash="originalHash"
    :arsredovisning="arsredovisning"
    :current-step-number="5"
    :ixbrl="ixbrl"
    :num-steps="numSteps"
    class="limit-width"
    @go-to-previous-step="clearSigningResume(); currentStep = 'downloadReport'"
    @go-to-next-step="leaveSigning"
  />
    </div>
    <template #fallback>
      <p role="status" class="limit-width">Laddar steget…</p>
    </template>
  </Suspense>
  </div>
</template>

<style lang="scss" scoped>
* {
  max-height: 100%;
}

.limit-width, .finalize-step, .finalize-wizard-content {
  width:100%; min-width:0;
}
.final-progress { display:flex;gap:.4rem; margin-bottom:1rem;flex:none; }
.final-progress span { height:6px; flex:1; border-radius:8px; background:#dce9fa; }
.final-progress span.reached { background:#178a82; }
</style>
