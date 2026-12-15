<script lang="ts" setup>
import SigningOptions from "./SigningOptions.vue";
/**
 * En komponent för att ladda ner en .gredorfardig-fil som innehåller den
 * färdiga årsredovisningen.
 *
 * Komponenten ger användaren möjlighet att ladda ner en JSON-fil med
 * årsredovisningsdata, som kommer att behövas efter årsstämman, när
 * årsredovisningen skickas in till Bolagsverket
 */

import CommonWizardButtons, {
  type CommonWizardButtonsEmits,
} from "@/components/common/CommonWizardButtons.vue";
import type { CommonStepProps } from "@/components/tools/finish/common/steps/CommonStepProps.ts";
import CommonModalSubtitle from "@/components/common/CommonModalSubtitle.vue";

defineProps<CommonStepProps>();

const emit = defineEmits<CommonWizardButtonsEmits>();
</script>

<template>
  <div>
    <CommonModalSubtitle>
      Steg {{ currentStepNumber }}/{{ numSteps }}: Guiden är klar
    </CommonModalSubtitle>

    <p>Kontrollera att alla uppgifter stämmer innan ni skriver under årsredovisningen och håller årsstämman.</p>
    <SigningOptions />
    <p>Fastställelseintyget hanteras separat efter årsstämman. Vid digital inlämning undertecknas det i Bolagsverkets e-tjänst.</p>
    <p class="mb-0"><strong>Årsredovisningen är inte inskickad.</strong> Du behöver lämna in den till Bolagsverket separat. Välj <strong>Klar</strong> för att stänga guiden.</p>

    <CommonWizardButtons
      :previous-button-hidden="currentStepNumber === 1"
      next-button-text="Klar"
      @go-to-previous-step="emit('goToPreviousStep')"
      @go-to-next-step="emit('goToNextStep')"
    />
  </div>
</template>

<style lang="scss" scoped></style>
