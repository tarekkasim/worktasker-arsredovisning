<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import type { Belopprad } from "@/model/arsredovisning/Belopprad.ts";
import { isBeloppradComparable } from "@/model/arsredovisning/beloppradtyper/BaseBeloppradComparable.ts";

const props = defineProps<{report: Arsredovisning;rows: Belopprad[]}>();
const metrics = [
  { key: "Nettoomsattning", label: "Nettoomsättning", type: "xbrli:monetaryItemType" },
  { key: "ResultatEfterFinansiellaPoster", label: "Resultat efter finansiella poster", type: "xbrli:monetaryItemType" },
  { key: "Soliditet", label: "Soliditet", type: "xbrli:pureItemType" },
] as const;
type Metric = typeof metrics[number]["key"];
type Filing = {id:string;periodEnd:string;registered:string;format:string};
type Period = {startdatum:string;slutdatum:string};
type Preview = {filing:Filing;period:Period;index:number;values:Partial<Record<Metric,string>>};
const date = /^\d{4}-\d{2}-\d{2}$/;
const documentId = /^[A-Za-z0-9][A-Za-z0-9._~-]{0,255}$/;
const org = computed(()=>props.report.foretagsinformation.organisationsnummer.replace(/-/g,""));
const currency = computed(()=>props.report.redovisningsinformation.redovisningsvaluta.kod);
const periods = computed(()=>props.report.verksamhetsarTidigare.slice(0,3));
const eligible = (p:Period) => date.test(p.startdatum)&&date.test(p.slutdatum)&&p.startdatum<=p.slutdatum&&
  date.test(props.report.verksamhetsarNuvarande.startdatum)&&p.slutdatum<props.report.verksamhetsarNuvarande.startdatum&&
  periods.value.filter(y=>y.slutdatum===p.slutdatum).length===1;
const ready = computed(()=>/^55[69]\d{7}$/.test(org.value)&&["SEK","EUR"].includes(currency.value)&&periods.value.some(eligible));
const busy=ref(false), message=ref(""), filings=ref<Filing[]>([]), preview=ref<Preview|null>(null);
const selection=ref<Metric[]>([]);
let revision=0, controller:AbortController|null=null;
const identity = ()=>JSON.stringify([props.report.id,org.value,currency.value,props.report.verksamhetsarNuvarande.startdatum,periods.value]);
const matches = computed(()=>filings.value.flatMap(f=>periods.value.map((p,index)=>({filing:f,period:p,index}))
  .filter(x=>eligible(x.period)&&x.period.slutdatum===f.periodEnd)));
function reset(){
  revision++;controller?.abort();controller=null;busy.value=false;message.value="";filings.value=[];preview.value=null;selection.value=[];
}
watch(identity,reset,{flush:"sync"});
watch(()=>props.report,reset,{flush:"sync"});
onBeforeUnmount(reset);

function validFiling(x:unknown):x is Filing{
  if(!x||typeof x!=="object")return false;
  const f=x as Partial<Filing>;
  return typeof f.id==="string"&&documentId.test(f.id)&&typeof f.periodEnd==="string"&&date.test(f.periodEnd)
    &&typeof f.registered==="string"&&date.test(f.registered)&&typeof f.format==="string"&&f.format.length<=80;
}
function validValue(metric:Metric,value:unknown):value is string {
  return typeof value==="string"&&(metric==="Soliditet"?/^-?\d{1,12}(?:\.\d{1,6})?$/:/^-?\d{1,12}$/).test(value);
}
function rowFor(metric:Metric){
  const m=metrics.find(x=>x.key===metric)!;
  const rows=props.rows.filter(row=>row.taxonomyItemName==="se-gen-base:"+metric&&
    row.parentTaxonomyItemName==="se-gen-base:Flerarsoversikt"&&row.type===m.type);
  return rows.length===1&&isBeloppradComparable(rows[0])?rows[0]:null;
}
function current(metric:Metric){
  const p=preview.value,row=rowFor(metric);
  return p&&row?row.beloppTidigareAr[p.index]:undefined;
}
const suggestions = computed(()=>metrics.flatMap(m=>{
  const value=preview.value?.values[m.key];
  return value===undefined?[]:[{...m,value,existing:current(m.key)}];
}));
function format(value:string,metric:Metric){
  return new Intl.NumberFormat("sv-SE",{maximumFractionDigits:6}).format(Number(value))+
    (metric==="Soliditet"?" %":" "+currency.value);
}
async function request(action:"list"|"compare",match?:{filing:Filing;period:Period;index:number}){
  if(!ready.value||busy.value)return;
  if(action==="compare"&&(!match||!matches.value.some(x=>x.index===match.index&&x.filing.id===match.filing.id)))return;
  const snapshot=identity(), nonce=++revision;
  const activeController=new AbortController();
  controller=activeController;
  const timeout=window.setTimeout(()=>activeController.abort(),action==="list"?20000:40000);
  busy.value=true;message.value="";preview.value=null;selection.value=[];
  if(action==="list")filings.value=[];
  try {
    const response=await fetch(new URL("scb-lookup/history.php",window.location.href),{
      method:"POST",headers:{"Content-Type":"application/json"},credentials:"same-origin",cache:"no-store",
      body:JSON.stringify({orgnr:org.value,action,...(match?{id:match.filing.id,start:match.period.startdatum,end:match.period.slutdatum,currency:currency.value}:{})}),
      signal:activeController.signal,
    });
    if(nonce!==revision||snapshot!==identity())return;
    if(response.status===429){message.value="Många förfrågningar just nu. Försök igen om en minut.";return;}
    if(response.status===422){message.value="Rapportens format, period eller taxonomi kan inte verifieras. Fyll i värdena manuellt.";return;}
    if(!response.ok)throw Error("unavailable");
    const result=await response.json();
    if(nonce!==revision||snapshot!==identity())return;
    if(action==="list"){
      if(!Array.isArray(result.documents)||result.documents.length>500||!result.documents.every(validFiling))throw Error("invalid list");
      filings.value=result.documents;
      message.value=matches.value.length?"Välj en registrerad rapport för ett tidigare räkenskapsår.":"Inga registrerade digitala årsredovisningar matchar dina tidigare räkenskapsår.";
      return;
    }
    if(!match||result.orgnr!==org.value||result.currency!==currency.value||result.start!==match.period.startdatum||
      result.end!==match.period.slutdatum||result.documentId!==match.filing.id||result.registered!==match.filing.registered||
      !result.values||typeof result.values!=="object"||Array.isArray(result.values))throw Error("invalid preview");
    const values:Preview["values"]={};
    for(const m of metrics){
      const value=result.values[m.key];
      if(value===undefined)continue;
      if(!validValue(m.key,value))throw Error("invalid value");
      values[m.key]=value;
    }
    preview.value={...match,period:{...match.period},values};
    message.value=Object.keys(values).length?"Granska rapportens värden. Bara tomma fält kan fyllas i här.":"Inga entydiga nyckeltal kunde verifieras i rapporten.";
  }catch{
    if(nonce===revision)message.value="Bolagsverkets dokumenttjänst är tillfälligt otillgänglig. Du kan fylla i värdena manuellt.";
  }finally{
    window.clearTimeout(timeout);
    if(nonce===revision){busy.value=false;controller=null;}
  }
}
function apply(){
  const p=preview.value;
  if(!p||busy.value||!eligible(p.period)||periods.value[p.index]?.startdatum!==p.period.startdatum||
    periods.value[p.index]?.slutdatum!==p.period.slutdatum)return;
  let applied=0;
  for(const metric of selection.value){
    const value=p.values[metric],row=rowFor(metric);
    // Recheck the live row before applying. Never replace a populated value
    // (including zero), never create a new year or touch current-year fields.
    if(row&&validValue(metric,value)&&row.beloppTidigareAr[p.index]===""){
      row.beloppTidigareAr[p.index]=value;applied++;
    }
  }
  selection.value=[];
  message.value=applied?applied+" valda värden fördes in i flerårsöversikten. Kontrollera dem mot den registrerade rapporten.":"Inga tomma, valda fält kunde fyllas i.";
}
</script>

<template>
  <div class="border rounded p-3 my-3" data-testid="bv-comparison">
    <h3 class="h6">Jämförelsetal från Bolagsverket</h3>
    <p class="small">Hämta nettoomsättning, resultat efter finansiella poster och soliditet från tidigare registrerade K2-årsredovisningar. Befintliga belopp ändras inte.</p>
    <button class="btn btn-outline-primary" type="button" :disabled="!ready||busy" @click="request('list')">
      {{ busy?"Hämtar…":"Hämta förslag från Bolagsverket" }}
    </button>
    <p v-if="!ready" class="small text-muted mt-2">Ange organisationsnummer, valuta och tidigare räkenskapsår under Grunduppgifter först.</p>
    <p v-if="message" class="small mt-2" role="status">{{ message }}</p>
    <ul v-if="matches.length" class="list-group list-group-flush">
      <li v-for="match in matches" :key="match.filing.id" class="list-group-item px-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <span>{{ match.period.startdatum }} – {{ match.period.slutdatum }}<br><small>Registrerad {{ match.filing.registered }}</small></span>
        <button type="button" class="btn btn-sm btn-outline-primary" :disabled="busy" @click="request('compare',match)">Granska nyckeltal</button>
      </li>
    </ul>
    <div v-if="preview&&suggestions.length" class="mt-3" data-testid="bv-comparison-preview">
      <p class="small">Källa: Bolagsverket, registrerad {{ preview.filing.registered }}. Räkenskapsår {{ preview.period.startdatum }} – {{ preview.period.slutdatum }}. Värden kan vara avrundade i källdokumentet.</p>
      <div v-for="item in suggestions" :key="item.key" class="border-top py-2">
        <div class="fw-semibold">{{ item.label }}</div>
        <div class="small">Registrerad rapport: {{ format(item.value,item.key) }}</div>
        <label v-if="item.existing===''" class="form-check">
          <input v-model="selection" :value="item.key" type="checkbox" class="form-check-input">
          <span class="form-check-label">Använd detta värde i det tomma fältet</span>
        </label>
        <div v-else-if="item.existing!==undefined" class="small">
          Befintligt värde: {{ item.existing }} {{ item.key==='Soliditet'?'%':currency }}.
          <span v-if="Number(item.existing)!==Number(item.value)" class="text-warning-emphasis">Avviker – kontrollera mot SIE eller bokföring.</span>
          <span v-else>Stämmer överens.</span>
        </div>
        <div v-else class="small">Fältet kunde inte matchas. Fyll i det manuellt.</div>
      </div>
      <button type="button" class="btn btn-primary mt-2" :disabled="busy||!selection.length" @click="apply">För in valda värden</button>
    </div>
  </div>
</template>
