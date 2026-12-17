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
import { askPassword, reportFilename, serializeReport } from "@/util/reportFile.ts";
import { computed, onMounted, ref } from "vue";
import { ensureWorkTaskerExport, isPaidExportEnabled, getWorkTaskerPayment, workTaskerPaymentMode, WORKTASKER_ORDER_PRICE_INCL_VAT } from "@/util/worktaskerPayment.ts";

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

const exportStopped = ref("");
const paidExport = isPaidExportEnabled();
const protect = ref(false);
const busy = ref(false);
const notice = ref("");
const receipt = ref("");
const verified = ref(false);
const reviewTax = computed(() => {
  const rows = props.arsredovisning.resultatrakning;
  const amount = (type: string) => {
    const row = rows.find(r => r.taxonomyItemName.endsWith(":" + type));
    return row && "beloppNuvarandeAr" in row ? Number(row.beloppNuvarandeAr) : NaN;
  };
  const profit = amount("ResultatForeSkatt");
  return profit > 0 && profit === amount("AretsResultat") &&
    !rows.some(r => /:Skatt|:AktuellSkatt|:UppskjutenSkatt/i.test(r.taxonomyItemName) &&
      "beloppNuvarandeAr" in r && !!Number(r.beloppNuvarandeAr));
});
const remaining = computed(() => props.arsredovisning.gredorState.todoList.items
  .flatMap(item => item.tasks.filter(task => !task.complete).map(task => task.text)));
const missing = computed(() => {
  const f = props.arsredovisning.faststallelseintyg;
  return [!f?.datumArsstamma && "stämmodatum", !f?.resultatdispositionBeslut?.text && "beslut om resultatet",
    (!f?.underskrift?.tilltalsnamn || !f?.underskrift?.efternamn) && "namn på den som skriver under"].filter(Boolean).join(", ");
});
onMounted(async () => {
  if (!paidExport) return;
  try {
    const order = await getWorkTaskerPayment(props.arsredovisning);
    if (order.status === "paid" && order.mode === workTaskerPaymentMode()) {
      verified.value = true;
      receipt.value = order.receipt_url || "";
    }
  } catch {
    notice.value = "Kunde inte hämta betalstatus. Kontrollera betalningen under Betalning och kvitto.";
  }
});
async function save(pdf: boolean) {
  if (busy.value) return;
  busy.value = true;
  notice.value = "";
  try {
    await exportGredorfardig(pdf);
  } catch {
    notice.value = "Exporten kunde inte starta. Försök igen i en uppdaterad webbläsare.";
  } finally {
    busy.value = false;
  }
}
async function exportGredorfardig(pdf: boolean) {
  exportStopped.value = "";
  if (!(await ensureWorkTaskerExport(props.arsredovisning))) {
    verified.value = false;
    receipt.value = "";
    hasDownloadedGredorfardig.value = false;
    exportStopped.value = pdf ? "PDF-exporten startade inte." : "Kopian sparades inte.";
    return;
  }
  if (pdf) {
    emit("goToNextStep");
    return;
  }
  const password = protect.value ? await askPassword(true) : undefined;
  if (protect.value && password === undefined) return;
  const dataContainer: DataContainer<Arsredovisning> = {
    dataType: "arsredovisning_fardig",
    version: 1,
    data: props.arsredovisning,
  };

  const filename = reportFilename(props.arsredovisning, false);
  requestSaveFile(await serializeReport(dataContainer, password), filename, "application/json");
  notice.value = "Nedladdningen har startat. Leta efter " + filename + " i Hämtade filer.";

  hasDownloadedGredorfardig.value = true;
}
const reopenUrl = new URL("./", window.location.href);
</script>

<template>
  <div>
    <CommonModalSubtitle>
      Steg {{ currentStepNumber }}/{{ numSteps }}: Välj hur du vill spara
    </CommonModalSubtitle>

    <p v-if="verified" class="text-success fw-bold">Betalningen är verifierad. PDF och kopia ingår.</p>
    <p v-else-if="paidExport">PDF och redigerbar kopia ingår i samma köp för {{ WORKTASKER_ORDER_PRICE_INCL_VAT }} inkl. moms.</p>
    <p v-if="exportStopped" role="status" class="alert alert-warning">{{ exportStopped }} Välj ett alternativ för att försöka igen. Har du betalat? Kontrollera status under Betalning och kvitto.</p>
    <div v-if="reviewTax" class="alert alert-warning small" role="status">
      <strong>Kontrollera årets skatt.</strong> Resultatet är positivt och oförändrat efter skatt. Kontrollera mot skatteberäkningen och bokföringen innan du skriver under. Om skatten ska vara noll behöver du inte ändra beloppen.
    </div>
    <div class="file-zone mb-3">
      <button class="btn btn-primary" :disabled="busy" @click="save(true)">Spara som PDF</button>
      <p class="small mt-2">För att läsa, skriva ut eller dela. Välj <strong>Ladda ner årsredovisning</strong> i nästa steg för att spara PDF-filen direkt.</p>
      <hr>
      <button class="btn btn-outline-primary" :disabled="busy" @click="save(false)">Spara redigerbar kopia</button>
      <p class="small mt-2 mb-1">För att fortsätta arbeta på den här webbplatsen. Filen innehåller företagets uppgifter.</p>
      <label class="small"><input v-model="protect" type="checkbox" :disabled="busy"> Skydda kopian med lösenord</label>
      <p class="small mb-0">{{ protect ? "Du väljer lösenord när du sparar. Det kan inte återställas." : "Utan lösenord kan alla som har filen läsa innehållet." }}</p>
      <template v-if="receipt">
        <hr>
        <a :href="receipt" target="_blank" rel="noopener noreferrer">Öppna kvitto hos Stripe ↗</a>
        <p class="small mb-0">Spara kvittot för bokföringen från sidan som öppnas.</p>
      </template>
    </div>
    <p role="status" class="small text-break">{{ notice }}</p>
    <details v-if="remaining.length" class="my-2">
      <summary><strong>Att granska manuellt ({{ remaining.length }})</strong></summary>
      <p class="small">Stäng guiden och välj <strong>Att åtgärda</strong>. Bocka av varje punkt när du har kontrollerat den.</p>
      <ul class="small"><li v-for="(task, i) in remaining" :key="i">{{ task }}</li></ul>
    </details>
    <p v-if="missing" class="small mb-2"><strong>Efter årsstämman</strong> behöver du komplettera fastställelseintyget med {{ missing }}. Du kan spara rapporten redan nu.</p>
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



a {
  font-weight: bold;
}
</style>
