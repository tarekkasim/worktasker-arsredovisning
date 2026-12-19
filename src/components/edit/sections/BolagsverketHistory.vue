<script setup lang="ts">
import { computed, ref, watch, onBeforeUnmount } from "vue";
import { PDFDocument } from "pdf-lib";
import { type CompanyLookup, type Filing, validFiling } from "@/util/companyLookup.ts";
const props = defineProps<{ orgnr: string; valid: boolean; company?: CompanyLookup | null; comparisonEnds?: string[] }>();
const emit = defineEmits<{ review: [filing: Filing] }>();
const filings = ref<Filing[]>([]);
const busy = ref(false);
const message = ref("");
const requested = ref(false);
const pdfInput = ref<HTMLInputElement|null>(null);
const pdfReference = ref<{name:string;url:string;pages:number}|null>(null);
const pdfMessage = ref("");
const pdfBusy = ref(false);
let pdfRevision = 0;
const orderedFilings = computed(()=>[...filings.value].sort((a,b)=>b.periodEnd.localeCompare(a.periodEnd)||b.registered.localeCompare(a.registered)||a.id.localeCompare(b.id)));
const canReview = (filing:Filing) => props.valid && !!props.comparisonEnds?.includes(filing.periodEnd);
function clearPdf(){
  pdfRevision++;
  if(pdfReference.value) URL.revokeObjectURL(pdfReference.value.url);
  pdfReference.value=null;pdfMessage.value="";pdfBusy.value=false;
  if(pdfInput.value)pdfInput.value.value="";
}
watch(()=>[props.orgnr,props.valid] as const,clearPdf,{flush:"sync"});
onBeforeUnmount(clearPdf);
async function choosePdf(event:Event){
  const input=event.target as HTMLInputElement;
  const file=input.files?.[0];
  if(!file)return;
  clearPdf();
  if(!props.valid)return;
  const current=++pdfRevision;
  pdfBusy.value=true;
  try{
    if(!file.name.toLowerCase().endsWith(".pdf")||file.size<5||file.size>16*1024*1024)throw Error("file");
    const bytes=await file.arrayBuffer();
    if(new TextDecoder().decode(bytes.slice(0,5))!=="%PDF-")throw Error("header");
    const doc=await PDFDocument.load(bytes,{updateMetadata:false});
    const pages=doc.getPageCount();
    if(pages<1||pages>500)throw Error("pages");
    if(current!==pdfRevision)return;
    pdfReference.value={name:file.name,url:URL.createObjectURL(new Blob([bytes],{type:"application/pdf"})),pages};
    pdfMessage.value="Dokumentet har öppnats som lokalt underlag. Kontrollera organisationsnummer och räkenskapsår i dokumentet innan du använder uppgifter.";
  }catch{
    if(current===pdfRevision)pdfMessage.value="PDF-filen kunde inte läsas. Välj en giltig, olåst PDF på högst 16 MB och 500 sidor.";
  }finally{
    if(current===pdfRevision)pdfBusy.value=false;
  }
}
let revision = 0;
let abort: AbortController | null = null;
let autoTimer: number | undefined;
const org = () => props.orgnr.replace(/-/g,"");
function reset() {
  window.clearTimeout(autoTimer);
  revision++;
  abort?.abort();
  abort=null;
  busy.value=false;
  filings.value=[];
  requested.value=false;
  message.value="";
}
watch(() => [props.orgnr,props.valid,props.company] as const, () => {
  reset();
  if (props.valid && props.company?.orgnr === org() && Array.isArray(props.company.documents)) {
    filings.value = props.company.documents;
    requested.value = true;
    message.value = filings.value.length ? "Välj en registrerad årsredovisning." : "Bolagsverket har inte returnerat några digitala årsredovisningar. Pappersinlämnade rapporter ingår inte i det kostnadsfria API:et. Du kan fortsätta utan import och uppdatera listan senare.";
  }
  if (props.valid && !filings.value.length) {
    // Restored drafts and SCB-only lookups have no cached document list.
    autoTimer=window.setTimeout(()=>{if(!requested.value||!filings.value.length)void run('list');},650);
  }
}, {immediate:true});
onBeforeUnmount(reset);
async function run(action: "list"|"download", filing?: Filing) {
  if (!props.valid || busy.value) return;
  window.clearTimeout(autoTimer);
  if (action==="download" && (!filing || !filings.value.some(f=>f.id===filing.id))) return;
  const nr=org(), current=++revision;
  const controller=new AbortController();
  abort=controller;
  const timeout=window.setTimeout(()=>controller.abort(),action==="list"?20000:40000);
  busy.value=true;
  message.value="";
  // Keep the previous verified list until a successful refresh replaces it.
  try {
    const response=await fetch(new URL("scb-lookup/history.php",window.location.href),{
      method:"POST", headers:{"Content-Type":"application/json"},
      body:JSON.stringify({orgnr:nr,action,...(filing ? {id:filing.id} : {})}),
      credentials:"same-origin",cache:"no-store",signal:controller.signal,
    });
    if (revision!==current || org()!==nr) return;
    if (response.status===429) { message.value="Många förfrågningar just nu. Försök igen om en minut."; return; }
    if (!response.ok) throw new Error("unavailable");
    if (action==="list") {
      const result=await response.json() as { documents?: unknown };
      if (revision!==current || org()!==nr) return;
      if (!Array.isArray(result.documents) || result.documents.length>500 || !result.documents.every(validFiling))
        throw new Error("invalid list");
      filings.value=result.documents;
      requested.value=true;
      message.value=filings.value.length ? "Välj en registrerad årsredovisning." : "Bolagsverket har inte returnerat några digitala årsredovisningar. Pappersinlämnade rapporter ingår inte i det kostnadsfria API:et. Du kan fortsätta utan import och uppdatera listan senare.";
    } else {
      if (!filing || !(response.headers.get("content-type")||"").toLowerCase().startsWith("application/zip"))
        throw new Error("invalid document");
      const blob=await response.blob();
      if (revision!==current || org()!==nr) return;
      if (blob.size===0 || blob.size>16*1024*1024) throw new Error("invalid size");
      const url=URL.createObjectURL(blob);
      const anchor=document.createElement("a");
      anchor.href=url;
      anchor.download="arsredovisning-"+nr+"-"+filing.periodEnd+".zip";
      anchor.click();
      window.setTimeout(()=>URL.revokeObjectURL(url),1000);
      message.value="Årsredovisningen har hämtats som ZIP-fil. Öppna den sparade filen för att granska innehållet.";
    }
  } catch {
    if (revision===current) message.value="Bolagsverkets dokumenttjänst är tillfälligt otillgänglig. Du kan fortsätta som vanligt.";
  } finally {
    window.clearTimeout(timeout);
    if (revision===current) { busy.value=false; abort=null; }
  }
}
</script>

<template>
  <div class="history-panel border rounded px-3 py-3 my-3" data-testid="bv-history">
    <h3 class="h6 mb-2">Tidigare årsredovisningar</h3>
    <p class="small mb-2">Välj en tidigare årsredovisning som underlag. Uppgifter från Bolagsverket kan granskas och återanvändas utan att befintliga fält skrivs över.</p>
    <button class="btn btn-outline-primary" type="button" :disabled="!valid || busy" data-testid="bv-history-list" @click="run('list')">
      {{ busy ? "Hämtar…" : requested ? "Uppdatera listan" : "Hämta tidigare årsredovisningar" }}
    </button>
    <p v-if="!valid" class="small mt-2">Kontrollera organisationsnumret och företagsidentiteten ovan för att hämta rapporter automatiskt.</p>
    <p v-else-if="!requested && !message && !busy" class="small mt-2">Söker efter registrerade rapporter automatiskt…</p>
    <p v-if="message" class="small mt-2 mb-0" role="status">{{ message }}</p>
    <ul v-if="requested && filings.length" class="list-group list-group-flush mt-2" aria-label="Registrerade årsredovisningar">
      <li v-for="(filing,index) in orderedFilings" :key="filing.id" class="list-group-item px-0 d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div>
          <strong>Räkenskapsår slutar {{ filing.periodEnd }}</strong>
          <div class="small text-muted">Bolagsverket · Registrerad {{ filing.registered }}</div>
          <span v-if="index===0" class="badge text-bg-light border me-1">Senaste tillgängliga</span>
          <span v-if="canReview(filing)" class="badge text-bg-success">Matchar jämförelseår</span>
          <span v-else class="badge text-bg-light border">Endast referens</span>
        </div>
        <div class="d-flex flex-wrap gap-2">
          <button v-if="canReview(filing)" type="button" class="btn btn-sm btn-primary" :disabled="busy" @click="emit('review',filing)">Använd som underlag</button>
          <button type="button" class="btn btn-sm btn-outline-primary" :disabled="busy" @click="run('download',filing)">Hämta dokument (ZIP)</button>
        </div>
      </li>
    </ul>
    <section class="border-top mt-3 pt-3" data-testid="bv-pdf-reference">
      <h4 class="h6">Alternativ: använd egen PDF</h4>
      <p class="small mb-2">Välj filen för att öppna den som underlag vid manuell inmatning. Dokumentet stannar i din webbläsare och inga uppgifter förs in automatiskt.</p>
      <label class="form-label small" for="bv-pdf-file">Välj PDF (max 16 MB)</label>
      <input id="bv-pdf-file" ref="pdfInput" class="form-control" type="file" accept=".pdf,application/pdf" :disabled="!valid||pdfBusy" @change="choosePdf">
      <p v-if="pdfMessage" class="small mt-2 mb-1" role="status">{{ pdfMessage }}</p>
      <div v-if="pdfReference" class="d-flex flex-wrap align-items-center gap-2 mt-2">
        <span class="text-break small">{{ pdfReference.name }} · {{ pdfReference.pages }} {{ pdfReference.pages===1?"sida":"sidor" }}</span>
        <a class="btn btn-outline-primary btn-sm" :href="pdfReference.url" target="_blank" rel="noopener noreferrer">Öppna PDF</a>
        <button class="btn btn-outline-secondary btn-sm" type="button" @click="clearPdf">Ta bort underlag</button>
      </div>
      <p class="small mt-3 mb-0">Saknar du dokumentet? <a href="https://bolagsverket.se/apierochoppnadata/nedladdningsbarafiler.2517.html" target="_blank" rel="noopener noreferrer">Bolagsverkets kostnadsfria dokumentarkiv</a> eller <a href="https://bolagsverket.se/sokforetagsinformation" target="_blank" rel="noopener noreferrer">Sök företagsinformation</a>.</p>
    </section>
  </div>
</template>
