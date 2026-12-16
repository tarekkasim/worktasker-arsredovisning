<script setup lang="ts">
import { computed, onMounted, ref } from "vue";
import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import { makeAnnualPdf } from "@/util/annualPdf.ts";
import { ensureWorkTaskerExport } from "@/util/worktaskerPayment.ts";
import { currentSigningJob, integratedSigningStatus, startIntegratedSigning, startMultiSigning, multiSigningEnabled } from "@/util/worktaskerSigning.ts";

const props=defineProps<{arsredovisning:Arsredovisning; ixbrl?:string; returnJob?:string; returnFailed?:boolean}>();
const busy=ref(false);
const job=ref<string|null>(null);
const signed=ref(false);
const message=ref("");
const dismissed=ref(false);
const people=ref(props.arsredovisning.redovisningsinformation.underskrifter.map(person=>({
  name:[person.tilltalsnamn,person.efternamn].filter(Boolean).join(" "),
  email:"",personal_id:"",
})));
const confirmed=ref(false);
const requestId=ref(Array.from(crypto.getRandomValues(new Uint8Array(32)),x=>x.toString(16).padStart(2,"0")).join(""));
const ready=computed(()=>people.value.length>=2&&people.value.length<=20&&confirmed.value&&people.value.every(p=>p.name.trim()&&/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(p.email)&&/^\d{8}-\d{4}$/.test(p.personal_id))&&new Set(people.value.map(p=>p.email.toLowerCase())).size===people.value.length&&new Set(people.value.map(p=>p.personal_id)).size===people.value.length);
async function startMulti(){
  if(!props.ixbrl||!ready.value||busy.value)return;
  busy.value=true;message.value="";
  try{
    if(!(await ensureWorkTaskerExport(props.arsredovisning)))return;
    const blob=await makeAnnualPdf(props.ixbrl,props.arsredovisning);
    job.value=await startMultiSigning(props.arsredovisning,blob,people.value,requestId.value);
    signed.value=false;
    people.value.forEach(p=>{p.email="";p.personal_id="";});
    confirmed.value=false;
    message.value="Signeringsjobbet är skapat. TellusTalk skickar inbjudningar till de angivna e-postadresserna. Kontrollera status när alla har signerat.";
  }catch(e){message.value=e instanceof Error?e.message:"Signeringsjobbet kunde inte skapas. Kontrollera status innan du försöker igen.";}
  finally{busy.value=false;}
}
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
    <template v-else-if="ixbrl && multiSigningEnabled() && people.length>=2 && people.length<=20">
      <p class="small">Alla angivna personer signerar samma dokument med BankID. Personnumret låser inbjudan till rätt person och döljs i den signerade filen. Dokumentet och uppgifterna skickas till TellusTalk när du startar.</p>
      <fieldset v-for="(person,i) in people" :key="i" class="border-top py-2" :disabled="busy || !!job">
        <legend class="fs-6 fw-bold">{{person.name}}</legend>
        <label class="d-block mb-1">E-postadress
          <input v-model.trim="person.email" type="email" autocomplete="off" maxlength="254" class="form-control" />
        </label>
        <label class="d-block">Personnummer (ÅÅÅÅMMDD-NNNN)
          <input v-model.trim="person.personal_id" autocomplete="off" maxlength="13" class="form-control" />
        </label>
      </fieldset>
      <label v-if="!job" class="d-flex gap-2 my-2">
        <input v-model="confirmed" type="checkbox" :disabled="busy" />
        Jag har kontrollerat mottagarna och godkänner att dokumentet och uppgifterna skickas till TellusTalk för signering.
      </label>
      <button v-if="!job" type="button" class="btn btn-primary me-2" :disabled="busy || !ready" @click="startMulti">Skicka signeringsinbjudningar</button>
      <p v-else class="small">Ett signeringsjobb finns sparat för rapporten. Kontrollera status innan du startar ett nytt jobb eller ändrar dokumentet.</p>
    </template>
    <p v-else-if="ixbrl" class="small">Använd alternativet för flera underskrifter nedan om integrerad signering för flera personer inte är aktiverad.</p>
    <button v-if="job || returnJob || returnFailed || !ixbrl" type="button" class="btn btn-outline-primary me-2" :disabled="busy" @click="refresh()">Kontrollera signering</button>
    <button v-if="signed" type="button" class="btn btn-success me-2" :disabled="busy" @click="refresh(true)">Ladda ner signerad PDF</button>
    <button v-if="!ixbrl" type="button" class="btn btn-link" @click="dismiss">Stäng</button>
    <p v-if="busy" role="status" class="mt-2 mb-0">Kontaktar signeringstjänsten…</p>
    <p v-else-if="message" role="status" class="mt-2 mb-0">{{message}}</p>
  </section>
</template>
