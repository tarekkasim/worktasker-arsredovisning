<script lang="ts" setup>
/**
 * En stegindikator för wizard-flöden som visar numrerade steg med etiketter.
 * Det aktuella steget markeras.
 */

defineProps<{
  /** Etiketterna för varje steg, i ordning. */
  steps: string[];

  /** Nuvarande stegnummer (1-baserat). */
  currentStepNumber: number;
}>();
</script>

<template>
  <div class="wizard-steps">
    <template v-for="(step, index) in steps" :key="index">
      <div v-if="index > 0" class="connector"></div>

      <div class="step" :class="{ active: index + 1 === currentStepNumber, done: index + 1 < currentStepNumber }" :aria-current="index + 1 === currentStepNumber ? 'step' : undefined">
        <div class="step-number"><i v-if="index + 1 < currentStepNumber" class="bi bi-check-lg" aria-label="Klar"></i><span v-else>{{ index + 1 }}</span></div>
        <div class="step-label">{{ step }}</div>
      </div>
    </template>
  </div>
</template>

<style lang="scss" scoped>
@import "@/assets/_variables.scss";

.wizard-steps {
  display: flex;
  align-items: center;
  gap: $spacing-md;
  margin-bottom: $spacing-xl;
}

.step {
  display: flex;
  align-items: center;
  gap: $spacing-sm;

  .step-number {
    display: flex;
    flex-shrink: 0;
    align-items: center;
    justify-content: center;
    width: 2rem;
    height: 2rem;
    border-radius: 50%;
    background-color: #e7f1ff;
    color: $medium;
    font-weight: 600;
  }

  .step-label {
    color: #506887;
    font-weight: 600;
    font-size: .9rem; overflow-wrap:anywhere;
  }

  &.done .step-number { color:#087265; background:#d8f6ef; }
  &.active {
    .step-number {
      background-color: #ffd42d;
      color: #143975;
    }

    .step-label {
      color:#164ca6;
    }
  }
}

.connector {
  flex: 1;
  min-width: $spacing-lg;
  height: 2px;
  background-color: $border-color-normal;
}
@media(max-width:480px) {
  .wizard-steps {gap:.5rem;margin-bottom:1.2rem;}
  .step {gap:.4rem;}
  .step .step-number {width:1.7rem;height:1.7rem;}
  .connector {min-width:6px;}
}
</style>
