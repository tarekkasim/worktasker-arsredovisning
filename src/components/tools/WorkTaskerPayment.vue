<script setup lang="ts">
import { reportChecks } from "@/util/reportChecks.ts";
import { computed, onMounted, ref } from "vue";
import { requestSaveFile, requestOpenFile } from "@/util/fileUtils.ts";
import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import { getWorkTaskerPayment, isPaidExportEnabled, startWorkTaskerPayment, makeWorkTaskerPaymentReference, restoreWorkTaskerPaymentReference, WORKTASKER_ORDER_PRICE_INCL_VAT } from "@/util/worktaskerPayment.ts";

const props = defineProps<{ arsredovisning: Arsredovisning }>();
const open = ref(false);
const busy = ref(false);
const message = ref("");
const order = ref<Awaited<ReturnType<typeof getWorkTaskerPayment>> | null>(null);
const canceled = ref(new URLSearchParams(location.search).get("worktasker_payment") === "cancel");
const blockers = computed(() => reportChecks(props.arsredovisning));
const enabled = isPaidExportEnabled();

async function refresh() {
  open.value = true;
  busy.value = true;
  message.value = "";
  order.value = null;
  try {
    order.value = await getWorkTaskerPayment(props.arsredovisning);
  } catch (error) {
    message.value = error instanceof Error ? error.message : "Betalningen kunde inte verifieras.";
  } finally {
    busy.value = false;
  }
}

async function checkout() {
  if (busy.value) return;
  busy.value = true;
  message.value = "";
  try {
    canceled.value = false;
    await startWorkTaskerPayment(props.arsredovisning);
    await refresh();
  } catch (error) {
    message.value = error instanceof Error ? error.message : "Betalningen kunde inte startas.";
  } finally {
    busy.value = false;
  }
}

async function saveReference() {
  try {
    const json = await makeWorkTaskerPaymentReference(props.arsredovisning);
    requestSaveFile(json, "worktasker-betalningsreferens.json", "application/json");
  } catch (error) {
    message.value = error instanceof Error ? error.message : "Referensen kunde inte sparas.";
  }
}

async function restoreReference() {
  try {
    const file = await requestOpenFile(".json");
    if (!file) return;
    if (file.size > 4096) throw new Error("Betalningsreferensen är ogiltig.");
    await restoreWorkTaskerPaymentReference(props.arsredovisning, await file.text());
    await refresh();
  } catch (error) {
    message.value = error instanceof Error ? error.message : "Referensen kunde inte återställas.";
  }
}

onMounted(() => {
  if (enabled && new URLSearchParams(location.search).has("worktasker_payment")) {
    void refresh();
  }
});
</script>

<template>
  <div v-if="enabled" class="position-relative">
    <button class="btn btn-outline-primary" type="button" @click="refresh">
      <i class="bi bi-credit-card"></i> Betalning och kvitto
    </button>
    <Teleport to="body">
    <div v-if="open" class="payment-panel shadow rounded border p-3" role="region" aria-label="Betalning">
      <div class="d-flex justify-content-between align-items-center">
        <strong>WorkTasker Årsredovisning</strong>
        <button class="btn-close" aria-label="Stäng" type="button" @click="open = false"></button>
      </div>
      <p v-if="order?.status === 'paid' && order.amount === 24875" class="mt-2 mb-1">Tidigare pris: 199 kr exkl. moms · 248,75 kr inkl. moms</p>
      <p v-else class="mt-2 mb-1">999 kr exkl. moms · {{ WORKTASKER_ORDER_PRICE_INCL_VAT }} inkl. moms</p>
      <p class="small">Engångsbetalning för den aktuella årsredovisningen. Utkast och förhandsgranskning är kostnadsfria.</p>
      <div aria-live="polite">
        <p v-if="busy">Kontrollerar betalningen…</p>
        <p v-else-if="message" class="text-danger">{{ message }}</p>
        <template v-else-if="order?.status === 'paid'">
          <p class="text-success"><strong>Betalningen är verifierad{{ order.mode === "test" ? " (test)" : "" }}.</strong></p>
          <p>Stäng den här rutan och välj <strong>Färdigställ inför årsstämma</strong>. Efter kontrollerna kan du välja PDF eller en redigerbar kopia.</p>
          <a v-if="order.receipt_url" :href="order.receipt_url" target="_blank" rel="noopener noreferrer">Visa kvitto hos Stripe</a>
        </template>
        <p v-else-if="order?.status === 'revoked'" class="text-danger">Betalningen har återkallats. Kontakta WorkTasker.</p>
        <p v-else-if="canceled && order?.status === 'pending'" role="status">Du avbröt köpet. Ingen betalning har bekräftats. Du kan fortsätta i samma kassa eller stänga rutan och arbeta vidare.</p>
        <p v-else-if="order?.status === 'pending'">Ingen betalning har bekräftats. Har du redan betalat? Välj Kontrollera status innan du försöker igen.</p>
        <p v-else>Ingen bekräftad betalning ännu.</p>
        <p v-if="order?.order_id" class="small text-break">Ordernummer: {{ order.order_id }}</p>
      </div>
      <p v-if="!busy && order && !['paid','revoked'].includes(order.status) && blockers.length" role="alert" class="text-danger">{{ blockers.join(" ") }} Stäng rutan och rätta uppgifterna före betalning.</p>
      <p class="small mb-2">Läs <a href="./assets/kopvillkor.html" target="_blank" rel="noopener">köpvillkoren</a> och <a href="./assets/integritetspolicy.html" target="_blank" rel="noopener">integritetspolicyn</a> före köp. Köpet avser ett företag.</p>
      <button v-if="!busy && order && !['paid','revoked'].includes(order.status) && !blockers.length" class="btn btn-primary w-100" type="button" @click="checkout">Fortsätt till Stripe · {{ WORKTASKER_ORDER_PRICE_INCL_VAT }}</button>
      <button class="btn btn-link mt-1" :disabled="busy" type="button" @click="refresh">Kontrollera status</button>
      <button v-if="order?.order_id" class="btn btn-link" :disabled="busy" type="button" @click="saveReference">Spara privat betalningsreferens</button>
      <button class="btn btn-link" :disabled="busy" type="button" @click="restoreReference">Återställ betalningsreferens</button>
    </div>
    </Teleport>
  </div>
</template>

<style scoped>
.payment-panel {
  background: white;
  position: fixed;
  top: 50%;
  left: 50%;
  transform: translate(-50%, -50%);
  max-height: 85vh;
  max-height: 85dvh;
  box-sizing: border-box;
  overflow-wrap: anywhere;
  overflow-y: auto;
  overscroll-behavior: contain;
  width: min(440px, 92vw);
  z-index: 1050;
}
@media (max-width: 480px) {
  .payment-panel .btn { white-space: normal; max-width: 100%; min-height: 44px; }
}
</style>
