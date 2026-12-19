<script lang="ts" setup>
/**
 * Accordion-post. Används inuti CommonAccordion.
 */

defineProps<{
  /** Unikt ID (över hela applikationen) för denna accordion-post. */
  id: string;

  /** Accordion-postens rubrik. */
  title?: string;
  initiallyOpen?: boolean;
}>();
</script>

<template>
  <div class="accordion-item">
    <div class="accordion-header">
      <button
        :aria-controls="id"
        :data-bs-target="`#${id}`"
        :data-testid="`accordion-item-${id}`"
        :aria-expanded="!!initiallyOpen"
        class="accordion-button" :class="{collapsed: !initiallyOpen}"
        data-bs-toggle="collapse"
        type="button"
      >
        {{ title }}
      </button>
    </div>
    <div :id="id" class="accordion-collapse collapse" :class="{show: initiallyOpen}">
      <div class="accordion-body">
        <slot />
      </div>
    </div>
  </div>
</template>

<style lang="scss" scoped></style>
