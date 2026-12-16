<script setup lang="ts">
import { onMounted, ref } from "vue";
import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import { makeAnnualPdf } from "@/util/annualPdf.ts";
import { ensureWorkTaskerExport } from "@/util/worktaskerPayment.ts";
import { currentSigningJob, integratedSigningStatus, startIntegratedSigning } from "@/util/worktaskerSigning.ts";

const props=defineProps<{arsredovisning:Arsredovisning; ixbrl?:string; returnJob?:string; returnFailed?:boolean}>();
const busy=ref(false);
const job=ref<string|null>(null);
const signed=ref(false);
const message=ref("");
const dismissed=ref(false);
async function refresh(download=false) {
  if (busy.value) return;
  busy.value=true;message.value="";
  try {
    job.value=await currentSigningJob(props.arsredovisning);
    if(props.returnJob && props.returnJob!==job.value) throw new Error("Öppna årsredovisningen som du signerade i samma webbläsare och försök igen.");
    if (!job.value) throw new Error("Ingen sparad signering hittades. Starta signering från Färdigställ.");
    signed.value=await integratedSigningStatus(props.arsredovisning,job.value,download);
    message.value=signed.value ? (download?"Den signerade PDF-filen laddas ned.":"Signeringen är slutförd. Du kan nu ladda ner dokumentet.") : props.returnFailed?"Signeringen återvände utan att vara slutförd.":"Signeringen är ännu inte slutförd. Försök kontrollera igen.";
  }catch(e){message.value=e instanceof Error?e.message:"Status kunde inte kontrolleras.";}
  finally{busy.value=false;}
}
async function start() {
  if(busy.value||!props.ixbrl||props.arsredovisning.redovisningsinformation.underskrifter.length!==1)return;
  busy.value=true;message.value="";
  try{
    if(!(await ensureWorkTaskerExport(props.arsredovisning)))return;
    const blob=await makeAnnualPdf(props.ixbrl,props.arsredovisning);
    await startIntegratedSigning(props.arsredovisning,blob);
  }catch(e){message.value=e instanceof Error?e.message:"Signering kunde inte startas.";}
  finally{busy.value=false;}
}
onMounted(async()=>{
  if(props.returnJob||props.returnFailed){await refresh();return;}
  try{job.value=await currentSigningJob(props.arsredovisning);}catch{/* No paid order yet. */}
});
function dismiss() {
  dismissed.value=true;
  const url=new URL(location.href);
  url.searchParams.delete("worktasker_signing");
  url.searchParams.delete("supplier_job_uuidz");
  history.replaceState(history.state,"",url.href);
}
</script>
<template>
  <section v-if="!dismissed" class="alert alert-info my-2" aria-label="WorkTasker BankID-signering">
    <strong>Signera med BankID</strong>
    <template v-if="ixbrl && arsredovisning.redovisningsinformation.underskrifter.length===1">
      <p class="small mb-2">Kontrollera årsredovisningen först. Knappen skickar den aktuella PDF-filen till TellusTalk för en underskrift med BankID. Du återvänder hit efter signering.</p>
      <button type="button" class="btn btn-primary me-2" :disabled="busy" @click="start">Skicka PDF och signera med BankID</button>
    </template>
    <p v-else-if="ixbrl" class="small">Integrerad signering stöder en underskrift. Använd alternativet för flera underskrifter nedan om flera ska signera.</p>
    <button v-if="job || returnJob || returnFailed || !ixbrl" type="button" class="btn btn-outline-primary me-2" :disabled="busy" @click="refresh()">Kontrollera signering</button>
    <button v-if="signed" type="button" class="btn btn-success me-2" :disabled="busy" @click="refresh(true)">Ladda ner signerad PDF</button>
    <button v-if="!ixbrl" type="button" class="btn btn-link" @click="dismiss">Stäng</button>
    <p v-if="busy" role="status" class="mt-2 mb-0">Kontaktar signeringstjänsten…</p>
    <p v-else-if="message" role="status" class="mt-2 mb-0">{{message}}</p>
  </section>
</template>
