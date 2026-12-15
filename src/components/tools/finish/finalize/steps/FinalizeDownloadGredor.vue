<script lang="ts" setup>
/**
 * En komponent för att ladda ner en .gredorfardig-fil som innehåller den
 * färdiga årsredovisningen.
 *
 * Komponenten ger användaren möjlighet att ladda ner en JSON-fil med
 * årsredovisningsdata, som kommer att behövas efter årsstämman, när
 * årsredovisningen skickas in till Bolagsverket.
 */

import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import CommonWizardButtons, {
  type CommonWizardButtonsEmits,
} from "@/components/common/CommonWizardButtons.vue";
import type { CommonStepProps } from "@/components/tools/finish/common/steps/CommonStepProps.ts";
import type { DataContainer } from "@/model/DataContainer.ts";
import { requestSaveFile } from "@/util/fileUtils.ts";
import CommonModalSubtitle from "@/components/common/CommonModalSubtitle.vue";
import { formatDateForFilename } from "@/util/formatUtils.ts";
import { ref } from "vue";
import { ensureWorkTaskerExport, isPaidExportEnabled } from "@/util/worktaskerPayment.ts";

const props = defineProps<
  CommonStepProps & {
    /** Årsredovisningen som ska skickas in till Bolagsverket. */
    arsredovisning: Arsredovisning;
  }
>();

/** Huruvida användaren har laddat ned .gredorfardig-filen. */
const hasDownloadedGredorfardig = defineModel<boolean>(
  "hasDownloadedGredorfardig",
  {
    required: true,
  },
);

const emit = defineEmits<CommonWizardButtonsEmits>();

const exportStopped = ref(false);
const paidExport = isPaidExportEnabled();
async function exportGredorfardig() {
  exportStopped.value = false;
  if (!(await ensureWorkTaskerExport(props.arsredovisning))) {
    exportStopped.value = true;
    return;
  }
  const dataContainer: DataContainer<Arsredovisning> = {
    dataType: "arsredovisning_fardig",
    version: 1,
    data: props.arsredovisning,
  };

  requestSaveFile(
    JSON.stringify(dataContainer),
    `Kopia_Årsredovisning_${formatDateForFilename(new Date())}.wtkopia`,
    "application/json",
  );

  hasDownloadedGredorfardig.value = true;
}
const reopenUrl = new URL("./", window.location.href);
</script>

<template>
  <div>
    <CommonModalSubtitle>
      Steg {{ currentStepNumber }}/{{ numSteps }}: Spara en kopia för senare
    </CommonModalSubtitle>

    <p>Välj <strong>Spara kopia</strong> för att spara årsredovisningen på din dator.
      Kopian är till för att fortsätta arbeta med uppgifterna. I nästa steg kan du spara en PDF för att läsa eller skriva ut.</p>
    <p v-if="paidExport && !hasDownloadedGredorfardig">Kopia och PDF ingår i samma köp (248,75 kr inkl. moms).</p>
    <p v-if="exportStopped && !hasDownloadedGredorfardig" role="status" class="alert alert-warning">Kopian sparades inte. Välj Spara kopia för att försöka igen. Har du redan betalat? Stäng guiden och välj Betalning och kvitto → Kontrollera status.</p>
    <div class="file-zone">
      <div class="download-zone">
        <button class="btn btn-primary" @click="exportGredorfardig">
          Spara kopia
        </button>
      </div>

      <p>När filen har laddats ner väljer du <strong>Nästa</strong> för att gå till PDF och utskrift.</p>
    </div>

    <details class="my-3">
      <summary><strong>Hur öppnar jag kopian igen?</strong></summary>
      <ol class="mt-2 mb-0">
        <li>Gå till <a :href="reopenUrl.href" target="_blank" rel="noopener noreferrer">{{ reopenUrl.host + reopenUrl.pathname }}</a> i webbläsaren.</li>
        <li>Välj <strong>Öppna sparad fil</strong> på startsidan. Om du redan ser en årsredovisning väljer du <strong>Öppna</strong> högst upp, bredvid <strong>Ny årsredovisning</strong>.</li>
        <li>Gå till <strong>Hämtade filer</strong> eller mappen där du sparade kopian. Välj filen som börjar med <strong>Kopia_Årsredovisning</strong> och klicka på <strong>Öppna</strong>.</li>
      </ol>
      <p class="mt-2">Har du valt <strong>Spara utkast</strong>? Välj då filen som börjar med <strong>Utkast_Årsredovisning</strong>. Äldre filer går också att öppna.</p>
    </details>
    <CommonWizardButtons
      :next-button-disabled="!hasDownloadedGredorfardig"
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
  padding: $spacing-sm $spacing-md;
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
