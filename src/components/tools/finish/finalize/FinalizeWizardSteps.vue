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

const props = defineProps<{
  /** Årsredovisningen som ska skickas in till Bolagsverket. */
  arsredovisning: Arsredovisning;

  /** Modalen som wizarden ligger i. */
  modal?: ComponentExposed<typeof CommonModal>;
}>();

// Keep invitations in this wizard only, separate from saved report data.
const invitations = ref({ link: "", people: [] as { name: string; email: string }[] });
watch(() => props.arsredovisning, (report) => {
  const people = report.redovisningsinformation.underskrifter.map(person => ({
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

const numSteps = 5;
const currentStep = ref<"reminder" | "gredorValidation" | "downloadGredor" | "downloadReport" | "finish">("reminder");

// Generering av iXBRL - sker i bakgrunden
const renderMain = ref<ComponentExposed<typeof RenderMain>>();

const { tryGenerateIXBRLInInterval } = useIXBRLGenerator({
  renderMain,
  arsredovisning: props.arsredovisning,
  ixbrlOutput: ixbrl,
});
let reportGeneratorIntervalId: number | undefined;
onMounted(() => {
  ixbrl.value = null;

  // Timeout så att förhandsgranskningen hinner ladda in innan vi skapar iXBRL
  setTimeout(async () => {
    // Konvertera renderad HTML till iXBRL
    reportGeneratorIntervalId = tryGenerateIXBRLInInterval();
  }, 250);
});

onBeforeUnmount(() => {
  if (reportGeneratorIntervalId != null) {
    clearInterval(reportGeneratorIntervalId);
  }
});
</script>

<template>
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
    :arsredovisning="arsredovisning"
    :current-step-number="4"
    :ixbrl="ixbrl"
    :num-steps="numSteps"
    class="limit-width"
    @go-to-previous-step="currentStep = 'downloadGredor'"
    @go-to-next-step="currentStep = 'finish'"
  />
  <FinalizeFinish
    v-if="currentStep === 'finish'"
    :arsredovisning="arsredovisning"
    :current-step-number="5"
    :ixbrl="ixbrl"
    :num-steps="numSteps"
    class="limit-width"
    @go-to-previous-step="currentStep = 'downloadReport'"
    @go-to-next-step="modal?.hide()"
  />
</template>

<style lang="scss" scoped>
* {
  max-height: 100%;
}

.limit-width {
  width:100%;
}
.final-progress { display:flex;gap:.4rem; margin-bottom:1rem;flex:none; }
.final-progress span { height:6px; flex:1; border-radius:8px; background:#dce9fa; }
.final-progress span.reached { background:#178a82; }
</style>
