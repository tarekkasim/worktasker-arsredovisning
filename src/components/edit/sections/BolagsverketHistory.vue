<script setup lang="ts">
import { ref, watch, onBeforeUnmount } from "vue";
import { type CompanyLookup, type Filing, validFiling } from "@/util/companyLookup.ts";
const props = defineProps<{ orgnr: string; valid: boolean; company?: CompanyLookup | null }>();
const filings = ref<Filing[]>([]);
const busy = ref(false);
const message = ref("");
const requested = ref(false);
let revision = 0;
let abort: AbortController | null = null;
const org = () => props.orgnr.replace(/-/g,"");
function reset() {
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
}, {immediate:true});
onBeforeUnmount(reset);
async function run(action: "list"|"download", filing?: Filing) {
  if (!props.valid || busy.value) return;
  if (action==="download" && (!filing || !filings.value.some(f=>f.id===filing.id))) return;
  const nr=org(), current=++revision;
  const controller=new AbortController();
  abort=controller;
  const timeout=window.setTimeout(()=>controller.abort(),action==="list"?20000:40000);
  busy.value=true;
  message.value="";
  if (action==="list") { requested.value=false; filings.value=[]; }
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
    <p class="small mb-2">Hämta tidigare digitalt inlämnade årsredovisningar från Bolagsverket. Dina nuvarande uppgifter ändras inte.</p>
    <button class="btn btn-outline-primary" type="button" :disabled="!valid || busy" data-testid="bv-history-list" @click="run('list')">
      {{ busy ? "Hämtar…" : requested ? "Uppdatera listan" : "Hämta tidigare årsredovisningar" }}
    </button>
    <p v-if="message" class="small mt-2 mb-0" role="status">{{ message }}</p>
    <ul v-if="requested && filings.length" class="list-group list-group-flush mt-2" aria-label="Registrerade årsredovisningar">
      <li v-for="filing in filings" :key="filing.id" class="list-group-item px-0 d-flex flex-wrap gap-2 align-items-center justify-content-between">
        <div>
          <strong>Räkenskapsår slutar {{ filing.periodEnd }}</strong>
          <div class="text-muted small">Registrerad {{ filing.registered }}</div>
        </div>
        <button type="button" class="btn btn-sm btn-outline-primary" :disabled="busy" @click="run('download',filing)">Hämta ZIP</button>
      </li>
    </ul>
  </div>
</template>
