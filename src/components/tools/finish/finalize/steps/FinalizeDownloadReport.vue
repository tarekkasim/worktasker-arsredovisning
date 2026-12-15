<script lang="ts" setup>
/**
 * En komponent för att ladda ner den färdigställda årsredovisningen som PDF
 * eller skriva ut den.
 */

import CommonWizardButtons, {
  type CommonWizardButtonsEmits,
} from "@/components/common/CommonWizardButtons.vue";
import type { CommonStepProps } from "@/components/tools/finish/common/steps/CommonStepProps.ts";
import CommonModalSubtitle from "@/components/common/CommonModalSubtitle.vue";
import { printDocument } from "@/util/documentUtils.ts";
import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import { ensureWorkTaskerExport } from "@/util/worktaskerPayment.ts";

const props = defineProps<
  CommonStepProps & {
    /** Årsredovisningen i iXBRL-format. */
    ixbrl: string;
    arsredovisning: Arsredovisning;
  }
>();

/** Huruvida användaren har laddat ned PDF-filen. */
const hasDownloadedPdf = defineModel<boolean>("hasDownloadedPdf", {
  required: true,
});

const emit = defineEmits<CommonWizardButtonsEmits>();

async function exportUnsignedPdf() {
  if (!props.ixbrl) {
    return;
  }

  if (!(await ensureWorkTaskerExport(props.arsredovisning))) return;
  printDocument(props.ixbrl);
  hasDownloadedPdf.value = true;
}
</script>

<template>
  <div>
    <CommonModalSubtitle>
      Steg {{ currentStepNumber }}/{{ numSteps }}: Spara som PDF eller skriv ut
    </CommonModalSubtitle>

    <div class="file-zone">
      <div class="download-zone">
        <button class="btn btn-primary" @click="exportUnsignedPdf">
          Skriv ut / PDF
        </button>
      </div>

      <ol>
        <li>Klicka på knappen ovan för att öppna utskriftsfönstret.</li>
        <li>Välj <strong>Spara som PDF</strong> i listan över skrivare och klicka på <strong>Spara</strong>. För en papperskopia väljer du din skrivare och klickar på <strong>Skriv ut</strong>.</li>
        <li>Kontrollera att du har fått alla sidor och välj sedan <strong>Nästa</strong> här i WorkTasker.</li>
      </ol>
      <p>Vill du signera digitalt? Du kan använda en separat tjänst som
        <a href="https://elektronisksignering.se/" target="_blank" rel="noopener noreferrer">elektronisksignering.se</a>.</p>
    </div>

    <CommonWizardButtons
      :next-button-disabled="!hasDownloadedPdf"
      :previous-button-hidden="currentStepNumber === 1"
      @go-to-previous-step="emit('goToPreviousStep')"
      @go-to-next-step="emit('goToNextStep')"
    />
  </div>
</template>

<style lang="scss" scoped>
@import "@/assets/_variables.scss";

.file-zone {
  border: 1px solid $border-color-dark;
  border-radius: var(--bs-border-radius);
  padding: 0.5rem 1rem;
}

.download-zone {
  display: flex;
  align-items: center;
  justify-content: center;

  height: 5rem;
}

a {
  font-weight: bold;
}
</style>
