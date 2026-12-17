import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import type { DataContainer } from "@/model/DataContainer.ts";
import { formatDateForFilename } from "@/util/formatUtils.ts";

export function reportFilename(report: Arsredovisning, draft: boolean) {
  const name = (report.foretagsinformation.foretagsnamn || "").normalize("NFC")
    .replace(/[^\p{L}\p{N}-]+/gu, "_").slice(0, 60).replace(/^_+|_+$/g, "");
  const period = report.verksamhetsarNuvarande;
  const years = [...new Set([period.startdatum, period.slutdatum]
    .map(d => d?.match(/^\d{4}/)?.[0]).filter(Boolean))].join("-");
  return [draft ? "Utkast" : "Kopia", "Årsredovisning", name, years,
    formatDateForFilename(new Date())].filter(Boolean).join("_") + (draft ? ".wtutkast" : ".wtkopia");
}

const encoder = new TextEncoder();
function encode(buffer: ArrayBuffer) {
  const bytes = new Uint8Array(buffer);
  let result = "";
  for (let i = 0; i < bytes.length; i += 24576) {
    result += btoa(String.fromCharCode(...bytes.subarray(i, i + 24576)));
  }
  return result;
}
const decode = (s: string) => Uint8Array.from(atob(s), c => c.charCodeAt(0));
async function derive(password: string, salt: ArrayBuffer) {
  const raw = await crypto.subtle.importKey("raw", encoder.encode(password), "PBKDF2", false, ["deriveKey"]);
  return crypto.subtle.deriveKey({ name: "PBKDF2", salt, iterations: 600000, hash: "SHA-256" },
    raw, { name: "AES-GCM", length: 256 }, false, ["encrypt", "decrypt"]);
}

export async function serializeReport(container: DataContainer<Arsredovisning>, password?: string) {
  const { gredorState, ...report } = container.data;
  const json = JSON.stringify({ ...container, data: { ...report, worktaskerState: gredorState } });
  if (password === undefined) return json;
  if (password.length < 12) throw new Error("För kort lösenord");
  const salt = crypto.getRandomValues(new Uint8Array(16));
  const iv = crypto.getRandomValues(new Uint8Array(12));
  const encrypted = await crypto.subtle.encrypt({ name: "AES-GCM", iv },
    await derive(password, salt.buffer), encoder.encode(json));
  return JSON.stringify({ worktaskerEncrypted: 1, salt: encode(salt.buffer), iv: encode(iv.buffer), body: encode(encrypted) });
}

export async function unlockReport(json: string, ask = askPassword) {
  const file = JSON.parse(json);
  if (file.worktaskerEncrypted !== 1) return json;
  const password = await ask(false);
  if (password === undefined) return;
  const salt = decode(file.salt);
  const iv = decode(file.iv);
  if (iv.length !== 12 || salt.length !== 16) throw new Error("Ogiltig fil");
  const decrypted = await crypto.subtle.decrypt({ name: "AES-GCM", iv },
    await derive(password, salt.buffer), decode(file.body));
  return new TextDecoder().decode(decrypted);
}

export function askPassword(create: boolean): Promise<string | undefined> {
  return new Promise(resolve => {
    const dialog = document.createElement("dialog");
    dialog.style.cssText = "width:min(440px,94vw);padding:24px;border:0;border-radius:16px;box-shadow:0 10px 60px #0004";
    const title = document.createElement("h4");
    title.textContent = create ? "Skydda filen med lösenord" : "Öppna skyddad fil";
    dialog.setAttribute("aria-label", title.textContent);
    const info = document.createElement("p");
    info.textContent = create ? "Välj minst 12 tecken. Spara lösenordet separat. WorkTasker kan inte återställa det. Skyddet gäller bara den här filen." : "Ange lösenordet du valde när du sparade filen.";
    const form = document.createElement("form");
    form.method = "dialog";
    const fields = (create ? ["Lösenord", "Upprepa lösenord"] : ["Lösenord"]).map(label => {
      const field = document.createElement("input");
      field.type = "password";
      field.autocomplete = create ? "new-password" : "current-password";
      field.placeholder = label;
      field.setAttribute("aria-label", label);
      field.className = "form-control mb-3";
      field.required = true;
      field.minLength = 12;
      field.oninput = () => field.setCustomValidity("");
      form.append(field);
      return field;
    });
    const ok = document.createElement("button");
    ok.textContent = create ? "Spara skyddad fil" : "Öppna fil";
    ok.className = "btn btn-primary me-2";
    ok.value = "ok";
    const cancel = document.createElement("button");
    cancel.type = "button";
    cancel.className = "btn btn-outline-secondary";
    cancel.textContent = "Avbryt";
    cancel.onclick = () => dialog.close();
    form.onsubmit = event => {
      if (create && fields[0].value !== fields[1].value) {
        event.preventDefault();
        fields[1].setCustomValidity("Lösenorden skiljer sig åt.");
        fields[1].reportValidity();
      }
    };
    form.oninput = () => fields[1]?.setCustomValidity("");
    form.append(ok, cancel);
    dialog.append(title, info, form);
    document.body.append(dialog);
    dialog.onclose = () => {
      const value = dialog.returnValue === "ok" ? fields[0].value : undefined;
      dialog.remove();
      resolve(value);
    };
    dialog.showModal();
  });
}
