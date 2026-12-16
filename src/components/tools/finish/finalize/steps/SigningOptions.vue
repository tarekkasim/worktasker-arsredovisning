<script setup lang="ts">
import { computed, inject, ref, type Ref } from "vue";

defineProps<{ integrated?: boolean }>();
interface Person { name: string; email: string }
const draft = inject<Ref<{ link: string; people: Person[] }>>("worktasker-invitations")!;
const copied = ref<number | null>(null);
const failed = ref(false);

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
    <h5 class="fw-bold">{{ integrated ? "Manuell signering och flera underskrifter" : "Signera PDF med BankID" }}</h5>
    <p>Kontrollera den sparade PDF-filen först. Välj sedan hur många som ska skriva under.</p>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-outline-primary" href="https://elektronisksignering.se/signera-direkt/" target="_blank" rel="noopener noreferrer">Signera själv ↗</a>
      <a class="btn btn-outline-primary" href="https://min.ebox.nu/v2.htm" target="_blank" rel="noopener noreferrer">Öppna Min eBox ↗</a>
    </div>
    <p class="small mt-2">De manuella alternativen öppnas i en ny flik. Du laddar själv upp PDF-filen där.</p>
    <details class="bg-white rounded p-3 mb-2" @input="resetStatus">
      <summary class="fw-bold">Bjud in fler att skriva under</summary>
      <h6 class="fw-bold mt-3">1. Skapa en privat länk</h6>
      <p>Välj <strong>Öppna Min eBox</strong> ovan och logga in med BankID. Skapa ett meddelande, bifoga den sparade årsredovisningen och tillåt signering. Kopiera delningslänken och gå tillbaka till den här fliken.</p>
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
      <p class="mb-0">Gå tillbaka till Min eBox. Kontrollera att alla har skrivit under och ladda ner originalet under <strong>Signed File</strong>.</p>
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
.signing .btn { flex: 1 1 9rem; }
</style>
