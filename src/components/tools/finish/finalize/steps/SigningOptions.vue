<script setup lang="ts">
import { computed, inject, ref, onMounted, onBeforeUnmount, nextTick, type Ref } from "vue";
import SignedPdfReturn from "./SignedPdfReturn.vue";

interface Person { name: string; email: string }
const draft = inject<Ref<{ link: string; people: Person[] }>>("worktasker-invitations")!;
const copied = ref<number | null>(null);
const failed = ref(false);
defineProps<{ expectedNames: string[]; originalHash: string }>();
const multiGuide = ref<HTMLDetailsElement>();
const opened = ref<"single" | "multi" | null>(null);
const returned = ref(false);
const returnPanel = ref<HTMLElement>();
let left = false;
function onAway() { if (opened.value) left = true; }
function onReturn() {
  if (!opened.value || !left || document.hidden) return;
  left = false;
  returned.value = true;
  void nextTick(() => returnPanel.value?.scrollIntoView({ block: "nearest", behavior: "auto" }));
}
function onVisibility() { if (document.hidden) onAway(); else onReturn(); }
onMounted(() => {
  window.addEventListener("blur", onAway);
  window.addEventListener("focus", onReturn);
  document.addEventListener("visibilitychange", onVisibility);
});
onBeforeUnmount(() => {
  window.removeEventListener("blur", onAway);
  window.removeEventListener("focus", onReturn);
  document.removeEventListener("visibilitychange", onVisibility);
});
function startSigning(mode: "single" | "multi") {
  opened.value = mode;
  returned.value = false;
  left = false;
  if (mode === "multi" && multiGuide.value) multiGuide.value.open = true;
}

function validLink(value: string) {
  if (!/^https:\/\/min\.ebox\.nu\/[^\s\\]+$/i.test(value)) return false;
  try {
    const url = new URL(value);
    return Boolean(url.search || url.hash || !/^\/(?:v2\.htm)?$/i.test(url.pathname));
  } catch {
    return false;
  }
}
const ready = computed(() => validLink(draft.value.link));
function validEmail(value: string) {
  return /^[a-z0-9_+.-]+@[a-z0-9.-]+\.[a-z]{2,}$/i.test(value) &&
    !value.includes("..") && !value.startsWith(".") && !value.includes(".@");
}
function duplicate(email: string) {
  return draft.value.people.filter(p => p.email.toLowerCase() === email.toLowerCase()).length > 1;
}
function message(person: Person) {
  const greeting = person.name ? "Hej " + person.name + "!" : "Hej!";
  return greeting + "\n\nDu har fått en årsredovisning att granska. Öppna den privata länken till Min eBox och logga in med BankID.\n\n" +
    draft.value.link + "\n\nKontrollera företaget, räkenskapsåret och innehållet innan du väljer Signera. Dela inte länken vidare. Kontakta avsändaren om något är oklart.";
}
function emailLink(person: Person) {
  return "mailto:" + person.email + "?subject=" + encodeURIComponent("Årsredovisning för underskrift") +
    "&body=" + encodeURIComponent(message(person));
}
async function copyMessage(person: Person, index: number) {
  resetStatus();
  try {
    await navigator.clipboard.writeText(message(person));
    copied.value = index;
  } catch {
    failed.value = true;
  }
}
function resetStatus() {
  copied.value = null;
  failed.value = false;
}
function clearDraft() {
  draft.value.link = "";
  draft.value.people.forEach(person => { person.email = ""; });
  resetStatus();
}
</script>

<template>
  <section class="signing my-3" aria-label="Elektronisk underskrift">
    <div class="signing-heading">
      <span class="signing-icon"><i class="bi bi-shield-check" aria-hidden="true"></i></span>
      <div>
        <h5 class="fw-bold mb-1">Signera digitalt med BankID</h5>
        <p class="small mb-0">Signera årsredovisningen kostnadsfritt, tryggt och enkelt.</p>
      </div>
    </div>
    <p class="mt-3 mb-2">Ladda upp den färdiga, granskade årsredovisningen hos den externa signeringstjänsten TellusTalk.</p>
    <div v-if="expectedNames.length" class="expected mb-3">
      <strong>Förväntade undertecknare ({{ expectedNames.length }})</strong>
      <ul class="mb-0 mt-1">
        <li v-for="(name, index) in expectedNames" :key="index">{{ name }}</li>
      </ul>
    </div>
    <div class="signing-choices">
      <div class="signing-choice">
        <strong>En undertecknare</strong>
        <p class="small mb-2">Ladda upp PDF (max 10 MB) och signera direkt med BankID.</p>
        <a class="btn w-100" :class="expectedNames.length > 1 ? 'btn-outline-primary' : 'btn-primary'" href="https://elektronisksignering.se/signera-direkt/" target="_blank" rel="noopener noreferrer" @click="startSigning('single')">Signera själv <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
      </div>
      <div class="signing-choice">
        <strong>Flera undertecknare</strong>
        <p class="small mb-2">Skapa en länk och bjud in alla som ska signera samma PDF.</p>
        <a class="btn w-100" :class="expectedNames.length > 1 ? 'btn-primary' : 'btn-outline-primary'" href="https://min.ebox.nu/v2.htm" target="_blank" rel="noopener noreferrer" @click="startSigning('multi')">Öppna Min eBox <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
      </div>
    </div>
    <p class="return-hint mt-3 mb-3" role="status">
      <i class="bi bi-arrow-return-left" aria-hidden="true"></i>
      <span v-if="opened">Signeringstjänsten öppnas separat. När du har laddat ner filen, stäng den andra fliken eller växla tillbaka hit.</span>
      <span v-else>Vi håller den här fliken öppen. Växla tillbaka hit när du har signerat och hämtat PDF-filen.</span>
    </p>
    <details ref="multiGuide" class="bg-white rounded p-3 mb-2" @input="resetStatus">
      <summary class="fw-bold">Bjud in fler att skriva under</summary>
      <h6 class="fw-bold mt-3">1. Skapa en privat länk</h6>
      <p>Välj <strong>Öppna Min eBox</strong> ovan och logga in med BankID. Skapa ett meddelande, bifoga den sparade årsredovisningen och tillåt signering. Kopiera delningslänken och gå tillbaka till den här fliken. Kontrollera filstorleksgränsen i Min eBox.</p>
      <label class="d-block fw-bold">Klistra in delningslänken
        <input v-model.trim="draft.link" type="url" autocomplete="off" spellcheck="false" class="form-control mt-1" placeholder="https://min.ebox.nu/…" />
      </label>
      <p v-if="draft.link && !ready" class="text-danger" role="alert">Kopiera hela delningslänken från Min eBox. Startsidan fungerar inte.</p>
      <h6 class="fw-bold mt-3">2. Skicka ett mejl till varje person</h6>
      <p>Kontrollera namnen från årsredovisningen och fyll i adresserna. Välj <strong>Öppna mejl</strong> och tryck på <strong>Skicka</strong> i ditt mejlprogram. Använder du webbmejl kan du kopiera texten i stället.</p>
      <fieldset v-for="(person, i) in draft.people" :key="i" class="border-top py-2">
        <legend class="fs-6 fw-bold">Mottagare {{ i + 1 }}</legend>
        <div class="row g-2">
          <label class="col-sm-6">Namn
            <input v-model="person.name" class="form-control" autocomplete="off" maxlength="120" />
          </label>
          <label class="col-sm-6">E-postadress
            <input v-model.trim="person.email" class="form-control" type="email" autocomplete="off" maxlength="254" />
          </label>
        </div>
        <p v-if="person.email && !validEmail(person.email)" class="text-danger">Ange en e-postadress, till exempel namn@exempel.se.</p>
        <p v-else-if="person.email && duplicate(person.email)" class="text-danger">Adressen finns på flera rader. Kontrollera mottagarna.</p>
        <div v-if="ready" class="mt-2">
          <details>
            <summary>Granska mejltexten</summary>
            <textarea class="form-control" aria-label="Mejltext" readonly rows="6" :value="message(person)" />
          </details>
          <div class="d-flex flex-wrap gap-2 mt-2">
            <a v-if="validEmail(person.email) && !duplicate(person.email)" class="btn btn-primary" :href="emailLink(person)">Öppna mejl</a>
            <button type="button" class="btn btn-outline-primary" @click="copyMessage(person, i)">{{ copied === i ? "Text kopierad" : "Kopiera text" }}</button>
          </div>
        </div>
      </fieldset>
      <p v-if="failed" role="alert">Öppna Granska mejltexten och kopiera texten manuellt.</p>
      <p class="small">Dela bara länken med de personer som ska skriva under. WorkTasker sparar inte länken eller adresserna i årsredovisningen.</p>
      <button type="button" class="btn btn-sm btn-outline-secondary" @click="clearDraft">Rensa länk och adresser</button>
      <h6 class="fw-bold mt-3">3. Spara den signerade filen</h6>
      <p class="mb-0">Gå tillbaka till Min eBox. Kontrollera att alla har skrivit under och ladda ner originalet under <strong>Signed File</strong> (signerad fil). Du som skapade meddelandet behöver också ha signerat för att kunna ladda ner filen.</p>
    </details>
    <details>
      <summary class="fw-bold">Så här gör du</summary>
      <ol class="small mt-2 mb-1">
        <li><strong>En underskrift</strong> – välj Signera själv. Ladda upp din PDF (högst 10 MB). Du kan välja att dölja ditt personnummer i signaturen. Bekräfta med svenskt BankID.</li>
        <li><strong>Flera underskrifter</strong> – välj Bjud in fler att skriva under. Logga in med BankID på Min eBox, skapa ett meddelande med PDF-filen och dela länken enbart med dem som ska skriva under.</li>
        <li>Kontrollera att alla har skrivit under. Ladda ner och spara den signerade originalfilen. En utskrift bevarar inte den elektroniska signaturen.</li>
      </ol>
      <a class="small" href="https://elektronisksignering.se/signera-flera/" target="_blank" rel="noopener noreferrer">Guide och frågor om signering ↗</a>
    </details>
    <div ref="returnPanel">
      <div v-if="returned" class="alert alert-info py-2 mt-3" role="status">
        <strong>Välkommen tillbaka!</strong> Har du signerat klart? Lägg till originalfilen nedan. Vi kan inte läsa signeringens status från den externa fliken.
      </div>
      <SignedPdfReturn :expected-names="expectedNames" :original-hash="originalHash" />
    </div>
  </section>
</template>

<style scoped>
.signing {
  padding: 1rem;
  background: #f4f8fc;
  color: #00102e;
  border: 1px solid #d5e2ef;
  border-radius: 0.875rem;
}
.signing-heading { display:flex; align-items:center; gap:.75rem; }
.signing-icon { width:2.75rem; height:2.75rem; flex:none; display:grid; place-items:center; border-radius:.75rem; background:#e1f3eb; color:#14664e; font-size:1.5rem; }
.expected { padding:.65rem .85rem; background:#fff; border:1px solid #d5e2ef; border-radius:.6rem; overflow-wrap:anywhere; }
.signing-choices { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%, 14rem),1fr)); gap:.65rem; }
.signing-choice { display:flex; flex-direction:column; padding:.85rem; background:white; border:1px solid #d5e2ef; border-radius:.7rem; }
.signing-choice p { flex:1; }
.signing-choice .btn { min-height:44px; margin-top:.4rem; }
.return-hint { display:flex; gap:.55rem; background:#e6eef7; border-radius:.6rem; padding:.7rem; font-size:.9rem; }
.signing .btn { white-space:normal; }
</style>
