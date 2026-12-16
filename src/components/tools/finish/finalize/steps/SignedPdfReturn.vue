<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from "vue";

defineProps<{ expectedNames: string[]; originalHash: string }>();
const file = ref<File | null>(null);
const error = ref("");
const busy = ref(false);
const checked = ref(false);
const input = ref<HTMLInputElement>();
let selection = 0;
const maxBytes = 30 * 1024 * 1024;
const fileSize = computed(() => file.value
  ? new Intl.NumberFormat("sv-SE", { maximumFractionDigits: 2 }).format(file.value.size / 1024 / 1024) + " MB"
  : "");

function clear() {
  selection++;
  file.value = null;
  busy.value = false;
  checked.value = false;
  error.value = "";
  if (input.value) input.value.value = "";
}

async function selectFiles(files: File[]) {
  if (!files.length) return;
  clear();
  const version = selection;
  if (files.length !== 1) {
    error.value = "Välj en PDF-fil i taget.";
    return;
  }
  const candidate = files[0];
  if (!/\.pdf$/i.test(candidate.name) || candidate.size < 10 || candidate.size > maxBytes) {
    error.value = "Välj en PDF-fil på högst 30 MB.";
    return;
  }
  busy.value = true;
  try {
    const header = await candidate.slice(0, 5).text();
    const tail = await candidate.slice(Math.max(0, candidate.size - 4096)).text();
    if (version !== selection) return;
    if (header !== "%PDF-" || !tail.includes("%%EOF")) {
      error.value = "Filen ser inte ut som en komplett PDF. Ladda ner originalet från signeringstjänsten igen.";
      return;
    }
    file.value = candidate;
  } catch {
    if (version === selection) error.value = "Det gick inte att läsa filen. Försök igen.";
  } finally {
    if (version === selection) busy.value = false;
  }
}

function onInput(event: Event) {
  const target = event.target as HTMLInputElement;
  // Copy the FileList before resetting the input to allow choosing the same file.
  void selectFiles(Array.from(target.files ?? []));
}
function onDrop(event: DragEvent) {
  void selectFiles(Array.from(event.dataTransfer?.files ?? []));
}
function download() {
  if (!file.value) return;
  const url = URL.createObjectURL(file.value);
  const a = document.createElement("a");
  a.href = url;
  a.download = file.value.name;
  document.body.appendChild(a);
  a.click();
  a.remove();
  // Let the browser finish the download before releasing the unchanged bytes.
  setTimeout(() => URL.revokeObjectURL(url), 60000);
}
onBeforeUnmount(() => { selection++; });
</script>

<template>
  <section class="pdf-return mt-3" aria-label="Ta emot signerad PDF">
    <h5 class="fw-bold mb-1">Lägg till signerad PDF</h5>
    <p class="small">Hämta den signerade originalfilen från signeringstjänsten. Skriv inte ut en ny PDF – då kan signaturinformationen försvinna.</p>
    <div class="drop-area" @dragover.prevent @drop.prevent="onDrop">
      <i class="bi bi-cloud-arrow-up drop-icon" aria-hidden="true"></i>
      <strong>Dra PDF-filen hit</strong>
      <span class="small">eller välj filen från Hämtade filer</span>
      <label class="btn btn-outline-primary file-label mb-1">
        Välj PDF-fil
        <input ref="input" type="file" accept=".pdf,application/pdf" aria-label="Välj signerad PDF" data-testid="signed-pdf-input" class="visually-hidden" @change="onInput" />
      </label>
      <span class="small text-muted">PDF, högst 30 MB</span>
    </div>
    <p v-if="busy" role="status" class="small mt-2">Läser filen…</p>
    <p v-if="error" role="alert" class="text-danger mt-2">{{ error }}</p>
    <div v-if="file" class="selected-file mt-3">
      <div class="file-title">
        <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
        <div>
          <strong class="d-block text-break">{{ file.name }}</strong>
          <span class="small">{{ fileSize }} · PDF mottagen</span>
        </div>
      </div>
      <p class="small mt-2 mb-2">Filen har endast kontrollerats som PDF, inte som en verifierad underskrift. Öppna originalfilen i en PDF-läsare med signaturkontroll och jämför dokumentet med årsredovisningen.</p>
      <div class="alert alert-info py-2">
        <h6 class="fw-bold mb-1">Kontrollera underskrifterna</h6>
        <p v-if="originalHash" class="small mb-2">Ett lokalt digitalt fingeravtryck finns för den ursprungliga årsredovisningen.</p>
        <p class="small mb-2">Arbetsflödet skickar inte din PDF automatiskt. Du kan öppna den i en betrodd PDF-läsare eller använda TellusTalks egen validering.</p>
        <a class="btn btn-outline-primary btn-sm" href="https://api.tellustalk.com/ebox/validate_signatures/v1.htm" target="_blank" rel="noopener noreferrer">Öppna TellusTalks validering <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
        <p class="small mb-0 mt-2">På den externa sidan väljer du själv om du vill ladda upp en fil till TellusTalk. WorkTasker överför ingenting dit.</p>
      </div>
      <div class="form-check">
        <input id="worktasker-manual-signature-check" v-model="checked" class="form-check-input" type="checkbox" />
        <label class="form-check-label" for="worktasker-manual-signature-check">
          Jag har kontrollerat rätt företag, räkenskapsår, innehåll och alla {{ expectedNames.length || "nödvändiga" }} underskrifter i originalfilen.
        </label>
      </div>
      <p v-if="checked" class="small mt-2 fw-bold" role="status">Din manuella kontroll är markerad. WorkTasker har inte verifierat signaturerna automatiskt.</p>
      <div class="d-flex flex-wrap gap-2 mt-3">
        <button type="button" class="btn btn-primary" @click="download"><i class="bi bi-download" aria-hidden="true"></i> Spara original-PDF</button>
        <button type="button" class="btn btn-outline-secondary" @click="clear">Ta bort fil</button>
      </div>
    </div>
    <p class="small text-muted mt-3 mb-0">Filen hanteras bara i din webbläsare. Den skickas inte till WorkTasker och sparas inte automatiskt när du stänger guiden. Spara alltid originalet på din enhet.</p>
  </section>
</template>

<style scoped>
.pdf-return { border-top:1px solid #c7d8e6; padding-top:1.15rem; }
.drop-area { display:flex; flex-direction:column; align-items:center; text-align:center; gap:.35rem; padding:1.15rem .65rem; background:#fff; border:2px dashed #91a9be; border-radius:.75rem; }
.drop-icon { color:#236a9a; font-size:1.8rem; }
.file-label { position:relative; cursor:pointer; margin-top:.4rem; min-height:44px; }
.file-label:focus-within { outline:3px solid #486eb3; outline-offset:3px; }
.selected-file { padding:.85rem; border:1px solid #c7d8e6; background:#fff; border-radius:.75rem; }
.file-title { display:flex; align-items:center; gap:.6rem; }
.file-title > i { flex:none; color:#236a9a; font-size:1.5rem; }
.file-title > div { min-width:0; }
.selected-file .btn { min-height:44px; white-space:normal; }
</style>
