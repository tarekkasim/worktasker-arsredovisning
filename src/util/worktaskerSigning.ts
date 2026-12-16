import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import { getConfigValue } from "@/util/configUtils.ts";
import { workTaskerSigningAccess } from "@/util/worktaskerPayment.ts";

export function integratedSigningEnabled() {
  return getConfigValue("VITE_WORKTASKER_WEB_SIGN") === "true";
}
export function multiSigningEnabled() {
  return integratedSigningEnabled() && getConfigValue("VITE_WORKTASKER_MULTI_SIGN") === "true";
}
const validJob = (id: unknown): id is string => typeof id === "string" && /^[a-f0-9]{32}$/.test(id);
type Access = Awaited<ReturnType<typeof workTaskerSigningAccess>>;
function key(access: Access) { return "WorkTaskerWebsignV1:" + access.mode + ":" + access.order_id; }
async function call(access: Access, body: object) {
  const r = await fetch("/signering/", {
    method:"POST", credentials:"same-origin", cache:"no-store",
    headers:{"Content-Type":"application/json"}, body:JSON.stringify({...access,...body}),
  });
  if (!r.ok) throw new Error(r.status===403 ? "Signering kräver en verifierad betalning och rätt åtkomst." : "Signeringstjänsten är inte tillgänglig. Försök igen senare.");
  return r.json();
}
export async function currentSigningJob(report: Arsredovisning) {
  const access = await workTaskerSigningAccess(report);
  const id = localStorage.getItem(key(access));
  return validJob(id) ? id : null;
}
async function encodePdf(blob: Blob): Promise<string> {
  if (blob.size > 8 * 1024 * 1024) throw new Error("PDF-filen får vara högst 8 MB vid integrerad signering.");
  return new Promise<string>((resolve,reject) => {
    const reader = new FileReader();
    reader.onerror = reject;
    reader.onload = () => resolve(String(reader.result).split(",")[1] ?? "");
    reader.readAsDataURL(blob);
  });
}
export type SigningPerson = {name:string;email:string;personal_id:string};
export async function startMultiSigning(report:Arsredovisning, blob:Blob, people:SigningPerson[], requestId:string) {
  const access=await workTaskerSigningAccess(report);
  const pdf=await encodePdf(blob);
  const result=await call(access,{action:"create_multi",pdf,people,request_id:requestId});
  if(!validJob(result.job_uuid))throw new Error("Signeringsreferensen är ogiltig.");
  localStorage.setItem(key(access),result.job_uuid);
  return result.job_uuid;
}
export async function startIntegratedSigning(report: Arsredovisning, blob: Blob) {
  if (blob.size > 8 * 1024 * 1024) throw new Error("PDF-filen får vara högst 8 MB vid integrerad signering.");
  const access = await workTaskerSigningAccess(report);
  const encoded = await new Promise<string>((resolve,reject) => {
    const reader = new FileReader();
    reader.onerror = reject;
    reader.onload = () => resolve(String(reader.result).split(",")[1] ?? "");
    reader.readAsDataURL(blob);
  });
  const result = await call(access,{action:"create",pdf:encoded});
  if (!validJob(result.job_uuid) || typeof result.redirect_url !== "string") throw new Error("Signeringslänken är ogiltig.");
  const url = new URL(result.redirect_url);
  if (url.protocol!=="https:" || url.hostname!=="k8api.tellustalk.com" || url.username || url.password || url.port || !url.pathname.startsWith("/menu/v1/")) throw new Error("Okänd signeringstjänst.");
  localStorage.setItem(key(access),result.job_uuid);
  window.location.assign(url.href);
}
export async function integratedSigningStatus(report: Arsredovisning, job: string, download=false) {
  const access=await workTaskerSigningAccess(report);
  if (!validJob(job) || localStorage.getItem(key(access))!==job) throw new Error("Signeringsreferensen gäller inte den öppna årsredovisningen.");
  const response=await call(access,{action:download?"download":"status",job_uuid:job});
  if (response.status==="pending") return false;
  if (response.status!=="signed") throw new Error("Signeringsstatus kunde inte verifieras.");
  if (download) {
    if (typeof response.pdf!=="string") throw new Error("Signerad PDF saknas.");
    const raw=atob(response.pdf);
    if (!raw.startsWith("%PDF-")) throw new Error("Den signerade filen är ogiltig.");
    const bytes=Uint8Array.from(raw,c=>c.charCodeAt(0));
    const blob=new Blob([bytes],{type:"application/pdf"});
    const url=URL.createObjectURL(blob);
    const a=document.createElement("a");
    a.href=url; a.download="Arsredovisning_signerad.pdf";
    document.body.append(a); a.click(); a.remove();
    window.setTimeout(()=>URL.revokeObjectURL(url),60_000);
  }
  return true;
}
