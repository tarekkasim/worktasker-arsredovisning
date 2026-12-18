import { reportChecks } from "@/util/reportChecks.ts";
import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import { getConfigValue } from "@/util/configUtils.ts";

type OrderStatus = "pending" | "paid" | "expired" | "revoked";
type PaymentRecord = { token: string; orderId?: string };
type PaymentStatus = {
  status: OrderStatus | "notStarted";
  order_id?: string;
  amount?: number;
  currency?: string;
  mode?: "test" | "live";
  receipt_url?: string | null;
};

// Test orders and live Stripe orders have independent server configuration and webhooks.
function paymentApi(): string { return workTaskerPaymentMode() === "test" ? "/betalning/" : "/betalning-live/"; }
const ORDER_AMOUNT = 124875;
const LEGACY_ORDER_AMOUNT = 24875;
export const WORKTASKER_ORDER_PRICE_INCL_VAT = new Intl.NumberFormat("sv-SE", {
  minimumFractionDigits: 2, maximumFractionDigits: 2,
}).format(ORDER_AMOUNT / 100).replace(/[\u00a0\u202f]/g, " ") + " kr";
const knownAmount = (value: number | undefined) => value === ORDER_AMOUNT || value === LEGACY_ORDER_AMOUNT;

export function workTaskerPaymentMode(): "test" | "live" {
  return getConfigValue("VITE_WORKTASKER_ORDER_MODE") === "test" ? "test" : "live";
}
const STORAGE_PREFIX = "WorkTaskerOrderV1:";
const isHex = (value: string, length: number) =>
  value.length === length && /^[a-f0-9]+$/.test(value);

export function isPaidExportEnabled(): boolean {
  return getConfigValue("VITE_WORKTASKER_PAID_EXPORT") === "true";
}

function randomHex(): string {
  return Array.from(crypto.getRandomValues(new Uint8Array(32)), (x) =>
    x.toString(16).padStart(2, "0"),
  ).join("");
}

async function subjectStorageKey(report: Arsredovisning): Promise<string> {
  const org = report.foretagsinformation.organisationsnummer.replace(/\D/g, "");
  const { startdatum, slutdatum } = report.verksamhetsarNuvarande;
  if (org.length !== 10 || !startdatum || !slutdatum) {
    throw new Error("Fyll i organisationsnummer och räkenskapsår först.");
  }
  // This digest is a browser-local lookup key only, never sent to the server.
  const bytes = await crypto.subtle.digest(
    "SHA-256",
    new TextEncoder().encode(JSON.stringify([org, startdatum, slutdatum])),
  );
  const subject = Array.from(new Uint8Array(bytes), (x) =>
    x.toString(16).padStart(2, "0"),
  ).join("");
  return "WorkTaskerOrderSubjectV1:" + workTaskerPaymentMode() + ":" + subject;
}

async function paymentIdentity(report: Arsredovisning): Promise<string> {
  const key = await subjectStorageKey(report);
  const existing = localStorage.getItem(key);
  if (existing && isHex(existing, 64)) return existing;
  // A random pseudonym per company/year. No org number, dates, amounts or
  // report contents leave the browser. Corrections/new drafts in that year reuse it.
  const random = randomHex();
  localStorage.setItem(key, random);
  return random;
}

function readOrder(hash: string): PaymentRecord {
  const key = STORAGE_PREFIX + workTaskerPaymentMode() + ":" + hash;
  const raw = localStorage.getItem(key);
  if (raw) {
    const value = JSON.parse(raw) as PaymentRecord;
    if (!isHex(value.token, 64) || (value.orderId && !isHex(value.orderId, 32))) {
      throw new Error("Betalningsreferensen är ogiltig. Kontakta WorkTasker.");
    }
    return value;
  }
  const value = { token: randomHex() };
  localStorage.setItem(key, JSON.stringify(value));
  return value;
}

function writeOrder(hash: string, value: PaymentRecord): void {
  localStorage.setItem(STORAGE_PREFIX + workTaskerPaymentMode() + ":" + hash, JSON.stringify(value));
}

function paymentDialog(message: string, action: string, code = false, legal = false): Promise<string> {
  return new Promise((resolve) => {
    const dialog = document.createElement("dialog");
    dialog.style.cssText = "width:min(420px,92vw);border:0;border-radius:14px;padding:24px;box-shadow:0 10px 60px #0004";
    const title = document.createElement("h4");
    title.textContent = workTaskerPaymentMode() === "test" ? "WorkTasker · Betaltest" : "WorkTasker · Betalning";
    dialog.setAttribute("aria-label", title.textContent);
    const description = document.createElement("p");
    description.textContent = message;
    const form = document.createElement("form");
    form.method = "dialog";
    const field = document.createElement("input");
    if (code) {
      field.type = "password";
      field.required = true;
      field.autocomplete = "off";
      field.placeholder = "Intern testkod";
      field.setAttribute("aria-label", field.placeholder);
      field.className = "form-control mb-3";
      form.append(field);
    }
    const ok = document.createElement("button");
    ok.value = "ok";
    ok.className = "btn btn-primary me-2";
    ok.textContent = action;
    form.append(ok);
    if (action !== "Stäng") {
      const cancel = document.createElement("button");
      cancel.type = "button";
      cancel.className = "btn btn-outline-secondary";
      cancel.textContent = "Avbryt";
      cancel.onclick = () => dialog.close();
      form.append(cancel);
    }
    dialog.append(title, description);
    if (legal) {
      const links = document.createElement("p");
      links.append("Före köp: läs ");
      for (const [url, label] of [["./assets/kopvillkor.html", "köpvillkoren"], ["./assets/integritetspolicy.html", "integritetspolicyn"]]) {
        const link = document.createElement("a");
        link.href = url;
        link.target = "_blank";
        link.rel = "noopener";
        link.textContent = label;
        if (links.childNodes.length > 1) links.append(" och ");
        links.append(link);
      }
      links.append(". Köpet avser ett företag.");
      dialog.append(links);
    }
    dialog.append(form);
    document.body.append(dialog);
    dialog.onclose = () => {
      const answer = dialog.returnValue === "ok" ? (code ? field.value.trim() : "ok") : "";
      dialog.remove();
      resolve(answer);
    };
    dialog.showModal();
  });
}

async function api(body: object): Promise<unknown> {
  let request: object = { ...body, mode: workTaskerPaymentMode() };
  if (workTaskerPaymentMode() === "test") {
    const testAccess = sessionStorage.getItem("WorkTaskerOrderTestAccess") || await paymentDialog("Ange WorkTaskers interna testkod. Inga riktiga pengar dras.", "Fortsätt", true);
    if (!testAccess) throw new Error("Testkod saknas.");
    sessionStorage.setItem("WorkTaskerOrderTestAccess", testAccess);
    request = { ...request, test_access: testAccess };
  }
  const response = await fetch(paymentApi(), {
    method: "POST",
    credentials: "same-origin",
    headers: { "Content-Type": "application/json" },
    body: JSON.stringify(request),
    cache: "no-store",
  });
  if (!response.ok) {
    if (workTaskerPaymentMode() === "test") {
      if (response.status === 403) {
        sessionStorage.removeItem("WorkTaskerOrderTestAccess");
        throw new Error("Åtkomst nekad (403). Kontrollera testkoden och försök igen.");
      }
      throw new Error("Betalservern svarade med HTTP " + response.status + ". Ingen export har låsts upp.");
    }
    throw new Error("Betaltjänsten kan inte nås just nu. Försök igen senare.");
  }
  return response.json();
}

function validStatus(value: unknown): value is PaymentStatus {
  if (typeof value !== "object" || value === null) return false;
  const status = (value as PaymentStatus).status;
  return ["pending", "paid", "expired", "revoked"].includes(status);
}

export async function getWorkTaskerPayment(
  report: Arsredovisning,
): Promise<PaymentStatus> {
  const hash = await paymentIdentity(report);
  const local = readOrder(hash);
  if (!local.orderId) return { status: "notStarted" };
  const result = await api({
    action: "status",
    token: local.token,
    report_hash: hash,
    order_id: local.orderId,
  });
  if (!validStatus(result) || result.order_id !== local.orderId ||
      !knownAmount(result.amount) || result.currency !== "sek" || result.mode !== workTaskerPaymentMode()) {
    throw new Error("Betalningen kunde inte verifieras.");
  }
  if (result.receipt_url) {
    const url = new URL(result.receipt_url);
    if (url.protocol !== "https:" || url.hostname !== "pay.stripe.com") {
      result.receipt_url = null;
    }
  }
  return result;
}

export async function startWorkTaskerPayment(report: Arsredovisning): Promise<void> {
  const issues = reportChecks(report);
  if (issues.length) throw new Error(issues.join(" "));
  const hash = await paymentIdentity(report);
  let local = readOrder(hash);
  if (local.orderId) {
    const existing = await getWorkTaskerPayment(report);
    if (existing.status === "paid" && existing.mode === workTaskerPaymentMode()) return;
    if (existing.status === "paid") throw new Error("Betalningen tillhör en annan miljö.");
    if (existing.status === "revoked") {
      throw new Error("Betalningen har återkallats. Kontakta WorkTasker.");
    }
    if (existing.status === "expired" || (existing.status === "pending" && existing.amount !== ORDER_AMOUNT)) {
      local = { token: randomHex() };
      writeOrder(hash, local);
    }
  }
  const result = await api({
    action: "create",
    token: local.token,
    report_hash: hash,
  }) as { status?: string; order_id?: string; url?: string | null };
  if (!result.order_id || !isHex(result.order_id, 32)) {
    throw new Error("Betalningsreferensen kunde inte skapas.");
  }
  writeOrder(hash, { ...local, orderId: result.order_id });
  if (result.status === "paid") return;
  if (result.status !== "pending" || !result.url) {
    throw new Error("Betalningen kan inte startas. Kontrollera status.");
  }
  const url = new URL(result.url);
  if (url.protocol !== "https:" || url.hostname !== "checkout.stripe.com") {
    throw new Error("Okänd betalkassa.");
  }
  window.location.assign(url.href);
}

export async function ensureWorkTaskerExport(
  report: Arsredovisning,
): Promise<boolean> {
  const issues = reportChecks(report);
  if (issues.length) {
    window.alert(issues.join("\n"));
    return false;
  }
  if (!isPaidExportEnabled()) return true;
  try {
    const status = await getWorkTaskerPayment(report);
    if (status.status === "paid" && status.mode === workTaskerPaymentMode()) return true;
    if (status.status === "paid" || status.status === "revoked") {
      window.alert(status.status === "revoked" ? "Betalningen har återkallats. Kontakta WorkTasker." : "Betalningen tillhör en annan miljö.");
      return false;
    }
    if (workTaskerPaymentMode() === "test" ? await paymentDialog("Öppna Stripes testkassa för 1 248,75 kr inklusive moms. Inga riktiga pengar dras.", "Öppna testkassan", false, true) : await paymentDialog("Färdigställ årsredovisningen för 999 kr exkl. moms (1 248,75 kr inkl. moms). Vill du öppna Stripes säkra betalkassa?", "Öppna betalkassan", false, true)) {
      await startWorkTaskerPayment(report);
    }
  } catch (error) {
    const message = error instanceof Error ? error.message : "Betalningen gick inte att verifiera.";
    if (workTaskerPaymentMode() === "test") await paymentDialog(message, "Stäng");
    else window.alert(message);
  }
  return false;
}

/** Private local recovery file; it is not emailed or uploaded to WorkTasker. */
export async function makeWorkTaskerPaymentReference(report: Arsredovisning): Promise<string> {
  const hash = await paymentIdentity(report);
  const local = readOrder(hash);
  if (!local.orderId) throw new Error("Det finns ingen order att spara.");
  return JSON.stringify({
    version: 1,
    mode: workTaskerPaymentMode(),
    subject_key: await subjectStorageKey(report),
    report_hash: hash,
    order_id: local.orderId,
    token: local.token,
  });
}

export async function restoreWorkTaskerPaymentReference(
  report: Arsredovisning,
  json: string,
): Promise<void> {
  const subjectKey = await subjectStorageKey(report);
  const ref = JSON.parse(json) as {
    version: number;
    mode: string;
    subject_key: string;
    report_hash: string;
    order_id: string;
    token: string;
  };
  if (ref.version !== 1 || ref.mode !== workTaskerPaymentMode() ||
      ref.subject_key !== subjectKey || !isHex(ref.report_hash, 64) || !isHex(ref.order_id, 32) || !isHex(ref.token, 64)) {
    throw new Error("Betalningsreferensen gäller inte denna rapport eller miljö.");
  }
  const result = await api({
    action: "status",
    token: ref.token,
    report_hash: ref.report_hash,
    order_id: ref.order_id,
  });
  if (!validStatus(result) || result.order_id !== ref.order_id ||
      !knownAmount(result.amount) || result.currency !== "sek" ||
      result.mode !== workTaskerPaymentMode()) {
    throw new Error("Betalningsreferensen kunde inte verifieras.");
  }
  const existing = await getWorkTaskerPayment(report);
  if (existing.status === "paid" && existing.order_id !== ref.order_id) {
    throw new Error("Den här rapporten har redan en verifierad betalning.");
  }
  writeOrder(ref.report_hash, { token: ref.token, orderId: ref.order_id });
  localStorage.setItem(subjectKey, ref.report_hash);
}
