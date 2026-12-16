<script lang="ts" setup>
import { ref } from "vue";
import { downloadAnnualPdf } from "@/util/annualPdf.ts";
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

const originalHash = defineModel<string>("originalHash", { required: true });
const emit = defineEmits<CommonWizardButtonsEmits>();

const busy = ref(false);
const result = ref("");
async function download() {
  if (busy.value || !props.ixbrl) return;
  busy.value = true;
  result.value = "";
  try {
    if (!(await ensureWorkTaskerExport(props.arsredovisning))) {
      result.value = "PDF-filen laddades inte ner. Kontrollera status under Betalning och kvitto.";
      return;
    }
    const filename = await downloadAnnualPdf(props.ixbrl, props.arsredovisning, async (blob) => {
      originalHash.value = "";
      try {
        const digest = await crypto.subtle.digest("SHA-256", await blob.arrayBuffer());
        originalHash.value = Array.from(new Uint8Array(digest), b => b.toString(16).padStart(2, "0")).join("");
      } catch { /* The customer can select the exact original manually. */ }
    });
    hasDownloadedPdf.value = true;
    result.value = "Nedladdningen har startat. Du hittar normalt filen " + filename + " i Hämtade filer.";
  } catch {
    result.value = "PDF-filen kunde inte skapas. Försök igen eller välj Skriv ut / PDF och spara via webbläsaren.";
  } finally {
    busy.value = false;
  }
}

async function exportUnsignedPdf() {
  if (!props.ixbrl) {
    return;
  }

  if (!(await ensureWorkTaskerExport(props.arsredovisning))) {
    result.value = "Utskriften startade inte. Kontrollera status under Betalning och kvitto.";
    return;
  }
  result.value = "";
  if (printDocument(props.ixbrl)) {
    originalHash.value = "";
    hasDownloadedPdf.value = true;
  }
}
</script>

<template>
  <div>
    <CommonModalSubtitle>
      Steg {{ currentStepNumber }}/{{ numSteps }}: Spara som PDF eller skriv ut
    </CommonModalSubtitle>

    <div class="file-zone">
      <div class="d-flex flex-wrap gap-2 my-3">
        <button type="button" class="btn btn-primary" :disabled="busy" @click="download">
          {{ busy ? "Skapar PDF…" : "Ladda ner årsredovisning" }}
        </button>
        <button type="button" class="btn btn-outline-secondary" :disabled="busy" @click="exportUnsignedPdf">Skriv ut / PDF</button>
      </div>
      <p class="small text-break" role="status">{{ result }}</p>
      <aside class="alert alert-info py-2">
        <strong>PDF-filen är inte elektroniskt signerad.</strong>
        Kontrollera alla sidor. Namnen i dokumentet är inga digitala underskrifter.
        Efter signering hämtar du den signerade filen från signeringstjänsten.
      </aside>
      <details class="small mb-2">
        <summary>Vill du skriva ut på papper?</summary>
        Välj <strong>Skriv ut / PDF</strong> och sedan din skrivare. Avmarkera <strong>Sidhuvud och sidfot</strong> under fler inställningar för att undvika webbadress och utskriftsdatum.
      </details>
      <p class="mb-2"><strong>Nästa steg:</strong> Signera kostnadsfritt med BankID och lägg till den signerade PDF-filen här i WorkTasker.</p>
    </div>

    <CommonWizardButtons
      :next-button-disabled="!hasDownloadedPdf"
      next-button-text="Nästa: signera"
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



a {
  font-weight: bold;
}
</style>
