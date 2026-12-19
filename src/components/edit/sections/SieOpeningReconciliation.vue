<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import Decimal from "decimal.js";
import { type Arsredovisning, reportIdentityProblem } from "@/model/arsredovisning/Arsredovisning.ts";
import { validFiling } from "@/util/companyLookup.ts";
import { compareOpening, openingKeys, type OpeningKey, verifiedOpening } from "@/util/sieOpeningBalance.ts";

const props=defineProps<{report:Arsredovisning}>();
const state=ref<"idle"|"loading"|"unavailable"|"done">("idle");
const message=ref(""), registered=ref("");
const closing=ref<Partial<Record<OpeningKey,string>>>({});
const snapshot=computed(()=>verifiedOpening(props.report.sieOpeningBalance));
const matching=computed(()=>{
  const s=snapshot.value,p=props.report.verksamhetsarTidigare[0],c=props.report.verksamhetsarNuvarande;
  return !!s&&!reportIdentityProblem(props.report)&&
    s.orgnr===props.report.foretagsinformation.organisationsnummer.replace(/-/g,"").trim()&&
    s.currency===props.report.redovisningsinformation.redovisningsvaluta.kod&&
    s.current.startdatum===c.startdatum&&s.current.slutdatum===c.slutdatum&&
    s.previous.startdatum===p?.startdatum&&s.previous.slutdatum===p?.slutdatum;
});
const context=computed(()=>matching.value?JSON.stringify([props.report.id,snapshot.value]):"");
const rows=computed(()=>snapshot.value&&state.value==="done"?compareOpening(snapshot.value.values,closing.value):[]);
const imbalance=computed(()=>snapshot.value?new Decimal(snapshot.value.values.Tillgangar).minus(snapshot.value.values.EgetKapitalSkulder):null);
const mismatch=computed(()=>rows.value.some(row=>row.state==="difference"));
const partial=computed(()=>rows.value.some(row=>row.state==="missing"));
const rounding=computed(()=>rows.value.some(row=>row.state==="rounding"));
const labels={Tillgangar:"Summa tillgångar",EgetKapital:"Eget kapital",EgetKapitalSkulder:"Summa eget kapital och skulder"};
const format=(value:string)=>new Intl.NumberFormat("sv-SE",{maximumFractionDigits:2}).format(Number(value));
let revision=0,controller:AbortController|null=null;
let timer:ReturnType<typeof setTimeout>|undefined;
function cancel(){
  revision++;controller?.abort();controller=null;
  clearTimeout(timer);
  state.value="idle";message.value="";registered.value="";closing.value={};
}
async function run(){
  if(!matching.value||!snapshot.value||state.value==="loading")return;
  const source=snapshot.value,key=context.value,nonce=++revision;
  controller?.abort();
  const active=new AbortController();controller=active;
  state.value="loading";message.value="";registered.value="";closing.value={};
  const stillCurrent=()=>nonce===revision&&key===context.value;
  async function request(body:Record<string,string>){
    const timeout=setTimeout(()=>active.abort(),40000);
    try{
      const response=await fetch(new URL("scb-lookup/history.php",window.location.href),{
        method:"POST",headers:{"Content-Type":"application/json"},credentials:"same-origin",cache:"no-store",
        body:JSON.stringify({orgnr:source.orgnr,...body}),signal:active.signal
      });
      if(response.status===429)throw new Error("rate");
      if(response.status===422)throw new Error("unsupported");
      if(!response.ok)throw new Error("unavailable");
      return await response.json();
    }finally{clearTimeout(timeout);}
  }
  try{
    const list=await request({action:"list"});
    if(!stillCurrent())return;
    if(!Array.isArray(list.documents)||list.documents.length>500||!list.documents.every(validFiling))throw new Error("invalid");
    const docs=list.documents.filter((doc:unknown)=>validFiling(doc)&&doc.periodEnd===source.previous.slutdatum);
    if(docs.length!==1){
      state.value="unavailable";
      message.value=docs.length?"Flera registrerade dokument matchar året. Avstämningen kan inte välja ett säkert underlag automatiskt.":"Ingen digital årsredovisning matchar föregående räkenskapsår.";
      return;
    }
    const doc=docs[0];
    const result=await request({action:"compare",id:doc.id,start:source.previous.startdatum,end:source.previous.slutdatum,currency:source.currency});
    if(!stillCurrent())return;
    if(result.orgnr!==source.orgnr||result.start!==source.previous.startdatum||result.end!==source.previous.slutdatum||
      result.currency!==source.currency||result.documentId!==doc.id||result.registered!==doc.registered||
      !result.checks||typeof result.checks!=="object"||Array.isArray(result.checks))throw new Error("invalid");
    const values:Partial<Record<OpeningKey,string>>={};
    for(const k of openingKeys){
      const value=result.checks[k];
      if(value===undefined)continue;
      if(typeof value!=="string"||!/^-?\d{1,12}$/.test(value))throw new Error("invalid");
      values[k]=value;
    }
    closing.value=values;registered.value=doc.registered;state.value="done";
  }catch(error){
    if(!stillCurrent())return;
    state.value="unavailable";
    message.value=error instanceof Error&&error.message==="rate"?"Tillfällig begränsning hos Bolagsverket. Försök igen om en minut.":
      error instanceof Error&&error.message==="unsupported"?"Dokumentets format, period eller valuta kunde inte verifieras.":"Historiska balanser kunde inte hämtas eller verifieras. Kontrollera manuellt.";
  }finally{if(stillCurrent())controller=null;}
}
watch(context,()=>{
  cancel();
  if(context.value)timer=setTimeout(()=>void run(),250);
},{immediate:true,flush:"sync"});
onBeforeUnmount(cancel);
</script>

<template>
  <section v-if="report.sieOpeningBalance" class="opening-panel border rounded p-3 mb-3" data-testid="sie-opening-reconciliation" aria-label="Avstämning av ingående balanser">
    <h3 class="h6 mb-2">Avstämning av ingående balanser</h3>
    <p class="small mb-2">SIE-filens faktiska ingående balans jämförs med föregående års registrerade årsredovisning. Ingen bokföringsuppgift ändras.</p>
    <p v-if="!snapshot" class="text-warning-emphasis small mb-0" role="status">Avstämning ej möjlig. SIE-filen saknar verifierbart organisationsnummer, räkenskapsperioder eller ingående balans (#IB 0), eller innehåller en valuta eller konton som inte kan matchas säkert.</p>
    <template v-else>
      <p class="small mb-2">Ingående balans {{snapshot.current.startdatum}} · Föregående år {{snapshot.previous.startdatum}} – {{snapshot.previous.slutdatum}} · {{snapshot.currency}}</p>
      <p v-if="!matching" role="alert" class="text-warning-emphasis small mb-0">Organisationsnummer, räkenskapsår eller valuta skiljer sig från SIE-filen. Kontrollera Grunduppgifter innan avstämning.</p>
      <template v-else>
        <p v-if="imbalance&&!imbalance.isZero()" role="alert" class="alert alert-warning small p-2 mb-2">SIE-filens ingående balans balanserar inte: skillnad {{format(imbalance.toFixed())}} {{snapshot.currency}}.</p>
        <p v-if="snapshot.changedAccounts!==null&&snapshot.changedAccounts>0" role="alert" class="alert alert-warning small p-2 mb-2">{{snapshot.changedAccounts}} konton skiljer sig mellan SIE-filens ingående balans (#IB 0) och föregående års utgående balans (#UB -1).</p>
        <p v-if="state==='loading'||state==='idle'" role="status" class="small mb-0">Hämtar föregående års registrerade balans…</p>
        <template v-else-if="state==='unavailable'">
          <p role="status" class="small mb-2">{{message}}</p>
          <button type="button" class="btn btn-sm btn-outline-primary" @click="run">Försök igen</button>
        </template>
        <template v-else>
          <p class="small mb-2">Källa: Bolagsverket, registrerad {{registered}}.</p>
          <p v-if="mismatch" role="alert" class="alert alert-warning small p-2">Avvikelse i ingående balans. Kontrollera bokslut, omklassificeringar och eventuella rättelser innan du går vidare.</p>
          <p v-else-if="partial" role="status" class="small">Delvis avstämt – registrerade värden saknas för en eller flera poster.</p>
          <p v-else-if="rounding" role="status" class="small">Små differenser (högst 0,50 per post) kan bero på avrundning.</p>
          <p v-else role="status" class="text-success small">De tre jämförda balansposterna stämmer överens.</p>
          <div v-for="row in rows" :key="row.key" class="border-top py-2 small" :data-testid="'sie-opening-'+row.key">
            <strong>{{labels[row.key]}}</strong>
            <div>SIE: {{format(row.opening)}} · Bolagsverket: {{row.registered===null?"Saknas":format(row.registered)}} {{snapshot.currency}}</div>
            <div v-if="row.difference!==null" :class="row.state==='difference'?'text-danger fw-semibold':''">Differens: {{format(row.difference)}} {{snapshot.currency}} <span v-if="row.state==='rounding'">(möjlig avrundning)</span></div>
          </div>
          <p class="small text-muted mb-0">Kontroll på BAS-kontoklass 1 och 2 samt eget kapital (20). Omklassificeringar, avrundning eller olika presentationsprinciper kan ge skillnader. Kontrollen ersätter inte en fullständig kontoavstämning.</p>
        </template>
      </template>
    </template>
  </section>
</template>
<style scoped>
.opening-panel { overflow-wrap: anywhere; }
</style>
