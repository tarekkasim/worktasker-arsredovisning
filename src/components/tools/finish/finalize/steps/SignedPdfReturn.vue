<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import VerificationWorker from "@/util/verifyPdf.worker.ts?worker";
import type { IntegrityResult } from "@/util/verifyBrowserPdf.ts";

const props = defineProps<{ expectedNames: string[]; originalHash: string }>();
const file = ref<File | null>(null);
const error = ref("");
const busy = ref(false);
const checked = ref(false);
const input = ref<HTMLInputElement>();
const verification = ref<IntegrityResult | null>(null);
const verifyError = ref("");
const verifying = ref(false);
const chosenOriginalHash = ref("");
const originalName = ref("");
const originalError = ref("");
const originalBusy = ref(false);
const expectedHash = computed(() => props.originalHash || chosenOriginalHash.value);
let worker: Worker | null = null;
let workerTimer: ReturnType<typeof setTimeout> | undefined;
let job = 0;
function stopWorker() {
  job++;
  worker?.terminate();
  worker = null;
  clearTimeout(workerTimer);
}
let selection = 0;
let originalSelection = 0;
function resetVerification() {
  stopWorker();
  verifying.value = false;
  verifyError.value = "";
  verification.value = null;
  checked.value = false;
}
watch(() => props.originalHash, () => {
  originalSelection++;
  originalBusy.value = false;
  chosenOriginalHash.value = "";
  originalName.value = "";
  originalError.value = "";
  resetVerification();
});
async function chooseOriginal(event: Event) {
  const target = event.target as HTMLInputElement;
  const original = target.files?.[0];
  target.value = "";
  if (!original) return;
  const ticket = ++originalSelection;
  resetVerification();
  chosenOriginalHash.value = "";
  originalName.value = "";
  originalError.value = "";
  originalBusy.value = true;
  try {
    if (original.size > 10 * 1024 * 1024 || await original.slice(0, 5).text() !== "%PDF-") throw new Error();
    const digest = await crypto.subtle.digest("SHA-256", await original.arrayBuffer());
    if (ticket !== originalSelection) return;
    chosenOriginalHash.value = Array.from(new Uint8Array(digest), b => b.toString(16).padStart(2, "0")).join("");
    originalName.value = original.name;
  } catch {
    if (ticket === originalSelection) originalError.value = "Välj exakt den osignerade PDF-filen (max 10 MB).";
  } finally { if (ticket === originalSelection) originalBusy.value = false; }
}
async function verifyFile() {
  if (!file.value || !/^[a-f0-9]{64}$/.test(expectedHash.value) || verifying.value) return;
  resetVerification();
  const ticket = job;
  verifying.value = true;
  try {
    const buffer = await file.value.arrayBuffer();
    if (ticket !== job) return;
    const instance = new VerificationWorker();
    worker = instance;
    const fail = () => {
      if (ticket !== job) return;
      stopWorker();
      verifying.value = false;
      verifyError.value = "Kontrollen kunde inte slutföras i webbläsaren. Försök igen eller öppna TellusTalks validering nedan.";
    };
    instance.onmessage = (event: MessageEvent<IntegrityResult>) => {
      if (ticket !== job) return;
      const data = event.data;
      if (!data || !["integrity_checked", "not_validated"].includes(data.status)) { fail(); return; }
      stopWorker();
      verifying.value = false;
      verification.value = data;
    };
    instance.onerror = fail;
    workerTimer = setTimeout(fail, 20000);
    // Transfer only to an isolated local worker; there is no HTTP request or PDF upload.
    instance.postMessage({ buffer, originalHash: expectedHash.value }, [buffer]);
  } catch {
    if (ticket === job) {
      stopWorker();
      verifying.value = false;
      verifyError.value = "Den lokala kontrollen kunde inte starta.";
    }
  }
}
watch([file, expectedHash], () => {
  if (file.value && expectedHash.value) void verifyFile();
});
const maxBytes = 30 * 1024 * 1024;
const fileSize = computed(() => file.value
  ? new Intl.NumberFormat("sv-SE", { maximumFractionDigits: 2 }).format(file.value.size / 1024 / 1024) + " MB"
  : "");

function clear() {
  selection++;
  resetVerification();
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
onBeforeUnmount(() => { selection++; originalSelection++; stopWorker(); });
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
      <p class="small mt-2 mb-2">Filen har endast kontrollerats som PDF, inte som en verifierad underskrift.</p>
      <div class="verify-panel mb-3">
        <h6 class="fw-bold">Kontrollera dokumentets integritet</h6>
        <p v-if="originalHash" class="small mb-2"><i class="bi bi-file-earmark-check" aria-hidden="true"></i> Referens till årsredovisningen har sparats från din PDF-nedladdning.</p>
        <div v-else>
          <p class="small mb-1">Välj den osignerade PDF som du laddade upp för signering. Vi jämför dess digitala fingeravtryck med det inbäddade originalet.</p>
          <label class="btn btn-sm btn-outline-secondary file-label">
            Välj original-PDF
            <input type="file" accept=".pdf,application/pdf" aria-label="Välj osignerat original" class="visually-hidden" @change="chooseOriginal" />
          </label>
          <p v-if="originalName" class="small text-break mb-2">{{ originalName }}</p>
          <p v-if="originalError" role="alert" class="small text-danger">{{ originalError }}</p>
        </div>
        <p class="small mb-2">Kontrollen startar automatiskt när både signaturfilen och originalets digitala fingeravtryck finns. All kryptografi körs lokalt i din webbläsare. Ingen PDF laddas upp.</p>
        <button type="button" class="btn btn-primary" :disabled="!expectedHash || originalBusy || verifying" data-testid="verify-signature" @click="verifyFile">
          <i class="bi bi-shield-check" aria-hidden="true"></i> {{ verifying ? "Kontrollerar kryptografi…" : "Kontrollera signaturfil" }}
        </button>
        <p v-if="verifyError" class="small mt-2 text-danger" role="alert">{{ verifyError }}</p>
        <div v-if="verification" class="mt-3" role="status">
          <p class="fw-bold mb-2">{{ verification.status === "integrity_checked" ? "Teknisk kontroll genomförd" : "Integriteten kunde inte styrkas" }}</p>
          <ul class="check-list">
            <li><i :class="verification.cms_integrity === true ? 'bi bi-check-circle text-success' : 'bi bi-exclamation-circle text-warning'" aria-hidden="true"></i> Dokumentversionens CMS-signatur: {{ verification.cms_integrity === true ? "kryptografiskt intakt" : "inte styrkt" }}</li>
            <li><i :class="verification.original_match === true ? 'bi bi-check-circle text-success' : 'bi bi-exclamation-circle text-warning'" aria-hidden="true"></i> Inbäddat original: {{ verification.original_match === true ? "matchar exakt" : "inte matchat" }}</li>
            <li><i :class="verification.timestamp_integrity === true ? 'bi bi-check-circle text-success' : 'bi bi-exclamation-circle text-warning'" aria-hidden="true"></i> Avslutande tidsstämpel: {{ verification.timestamp_integrity === true ? "kryptografiskt intakt" : "inte styrkt" }}</li>
            <li><i :class="verification.full_byte_coverage === true ? 'bi bi-check-circle text-success' : 'bi bi-exclamation-circle text-warning'" aria-hidden="true"></i> Sista kontrollerade signaturens byteintervall: {{ verification.full_byte_coverage === true ? "når filens slut" : "når inte filens slut" }}</li>
          </ul>
          <p v-if="verification.original_match !== true" class="small text-danger fw-bold">Originalet har inte kunnat bindas till din årsredovisning. Använd inte filen som verifierat underlag.</p>
          <p class="small mb-2">Signeringsposter i den kontrollerade dokumentversionen: {{ verification.evidence_records ?? 0 }}. Det är inte en verifiering av personernas BankID eller av att samtliga har signerat.</p>
        </div>
        <div class="trust-note mt-3">
          <strong>Certifikat och identitet behöver kontrolleras separat</strong>
          <p class="small mb-2">Vi kontrollerar inte EU:s förtroendelistor, certifikatens återkallelse, sena tillåtna PDF-ändringar eller varje BankID-identitet automatiskt. Använd en betrodd PDF-läsare eller TellusTalks egen validering.</p>
          <a class="btn btn-outline-primary btn-sm" href="https://api.tellustalk.com/ebox/validate_signatures/v1.htm" target="_blank" rel="noopener noreferrer">Öppna kostnadsfri certifikatkontroll <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
          <p class="small mb-0 mt-2">Där kan du själv välja att ladda upp filen till TellusTalk för ytterligare kontroll.</p>
        </div>
      </div>
      <p class="small">Öppna originalfilen i en PDF-läsare med signaturkontroll och jämför dokumentet med årsredovisningen.</p>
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
    <p class="small text-muted mt-3 mb-0">Filen och kontrollen stannar i din webbläsare. Den skickas inte till WorkTasker och sparas inte automatiskt när du stänger guiden. Spara alltid originalet på din enhet.</p>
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
.verify-panel { padding:.85rem; border:1px solid #d5e2ef; border-radius:.7rem; background:#f7fafc; }
.check-list { list-style:none; padding:0; margin:.5rem 0; font-size:.9rem; }
.check-list li { display:flex; gap:.45rem; align-items:baseline; margin:.45rem 0; }
.trust-note { padding:.7rem; border-radius:.6rem; background:#fff4db; color:#4e390b; }
</style>
