<script lang="ts" setup>
/**
 * En generell komponent för modala fönster.
 */

import { computed, onMounted, provide, ref, useTemplateRef } from "vue";
import { Modal } from "bootstrap";

const props = defineProps<{
  /** Unikt ID (över hela applikationen) för fönstret. */
  id: string;

  /** Fönstrets rubrik. */
  title?: string;

  /** Huruvida fönstret ska visas direkt. */
  showOnMount?: boolean;

  /** Huruvida fönstret ska ha en stäng-knapp (X) uppe till höger. */
  showCloseButton?: boolean;

  /** Huruvida innehållet i fönstret ska avmonteras när fönstret döljs. */
  unmountContentOnHide?: boolean;
}>();

defineExpose({
  /** Visar det modala fönstret. */
  show: () => {
    modal?.show();
    modalHasBeenShown.value = true;
  },

  /** Döljer det modala fönstret. */
  hide: () => {
    modal?.hide();
  },
});

const footerTeleportPointId = computed(() => `${props.id}-footer-teleport`);

provide(
  "footerTeleportPoint",
  computed(() => `#${footerTeleportPointId.value}`),
);

const modalRef = useTemplateRef("modal-div");
const modalHasBeenShown = ref<boolean>(false);
let modal: Modal | undefined;
onMounted(() => {
  const element = modalRef.value;
  if (element) {
    modal = new Modal(element, {
      backdrop: "static",
      keyboard: false,
    });

    if (props.showOnMount) {
      modal.show();
      modalHasBeenShown.value = true;
    }

    element.addEventListener("hidden.bs.modal", () => {
      if (props.unmountContentOnHide) {
        modalHasBeenShown.value = false;
      }
    });
  }
});
</script>

<template>
  <Teleport to="body">
    <div ref="modal-div" class="modal fade" :aria-label="title" role="dialog" tabindex="-1">
      <div class="modal-dialog modal-dialog-centered" role="document">
        <div class="modal-content">
          <div v-if="title || showCloseButton" class="modal-header">
            <h3 v-if="title" class="modal-title">{{ title }}</h3>
            <button
              v-if="showCloseButton"
              aria-label="Close"
              class="btn-close"
              data-bs-dismiss="modal"
              type="button"
            ></button>
          </div>
          <div v-if="modalHasBeenShown" class="modal-body">
            <Suspense>
              <slot />
            </Suspense>
          </div>
          <div :id="footerTeleportPointId" class="modal-footer"></div>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style lang="scss" scoped>
@import "@/assets/_variables.scss";

.modal-dialog {
  width:fit-content; min-width:min(36rem,calc(100% - 1.5rem)); max-width:calc(100% - 1.5rem);
  margin-inline:auto;
}
.modal-content { border:0; border-radius:22px; box-shadow:0 24px 70px #123e8350; max-height:calc(100dvh - 2 * var(--bs-modal-margin)); }
.modal-header {
  background:linear-gradient(115deg,#113e99,#155bca);
  border-radius:22px 22px 0 0; border:0; padding:1.25rem 1.6rem;
  h3 { font-size:clamp(1.13rem,4vw,1.4rem); color:white; letter-spacing:-.025em; font-weight:710; }
  .btn-close { filter:brightness(0) invert(1);opacity:1; }
}
.modal-body {
  display:flex; max-width:100%; min-height:0; overflow:auto; overscroll-behavior:contain;
  padding:clamp(1rem,4vw,1.75rem); color:#2c507d; line-height:1.55;
}
.modal-body:has(.limit-width) { flex-direction:column; width:min(40rem,calc(100vw - 1.5rem)); }
.modal-body :deep(.limit-width) { flex:none; width:100%; min-width:0; max-height:none; overflow-wrap:anywhere; }
.modal-footer { background:#f4f8ff; border-top:1px solid #dfeafa; padding:.8rem 1.25rem; border-radius:0 0 22px 22px; }
.modal-footer:empty {display:none;}
@media(max-width:580px){
  .modal-dialog {width:calc(100% - 1.25rem);}
  .modal-footer {padding:.6rem;}
  .modal-header {padding:1rem;}
}
</style>
