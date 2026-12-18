export type Filing = { id: string; periodEnd: string; registered: string; format: string };
export type CompanyLookup = {
  orgnr: string; source: "bolagsverket" | "scb"; name: string;
  nameSource?: "bolagsverket" | "scb";
  activity?: string | null; form?: string | null; registered?: string | null;
  active?: "JA" | "NEJ" | null; sni?: {code: string; label: string}[];
  documents?: Filing[] | null;
};
const date = /^\d{4}-\d{2}-\d{2}$/;
const plain = (x: unknown, max: number): x is string =>
  typeof x === "string" && x.trim().length > 0 && x.length <= max && !/[<>]/.test(x) && !Array.from(x).some(char => {
    const code = char.charCodeAt(0);
    return (code < 32 && ![9,10,13].includes(code)) || code === 127;
  });
export function validFiling(x: unknown): x is Filing {
  if (!x || typeof x !== "object") return false;
  const f = x as Partial<Filing>;
  return typeof f.id === "string" && /^[A-Za-z0-9][A-Za-z0-9._~-]{0,255}$/.test(f.id)
    && typeof f.periodEnd === "string" && date.test(f.periodEnd)
    && typeof f.registered === "string" && date.test(f.registered)
    && plain(f.format,80);
}
export function verifiedCompany(value: unknown, orgnr: string): CompanyLookup | null {
  if (!value || typeof value !== "object") return null;
  const c = value as Partial<CompanyLookup>;
  if (c.orgnr !== orgnr || !/^\d{10}$/.test(orgnr) || !(plain(c.name,512) || (c.source === "bolagsverket" && (c.name == null || c.name === ""))) ||
      (c.source !== "bolagsverket" && c.source !== "scb")) return null;
  if (c.source === "scb") return plain(c.name,512)?{orgnr,source:"scb",name:c.name.trim(),nameSource:"scb"}:null;
  const documents = Array.isArray(c.documents) && c.documents.length<=500 && c.documents.every(validFiling)
    && new Set(c.documents.map(f=>f.id)).size===c.documents.length ? c.documents : null;
  return {orgnr,source:"bolagsverket",name:plain(c.name,512)?c.name.trim():"",nameSource:c.nameSource==="scb"?"scb":"bolagsverket",
    activity:plain(c.activity,12000)?c.activity.trim():null,
    form:plain(c.form,512)?c.form:null,
    registered:typeof c.registered==="string"&&date.test(c.registered)?c.registered:null,
    active:c.active==="JA"||c.active==="NEJ"?c.active:null,
    sni:Array.isArray(c.sni)?c.sni.slice(0,30).filter(s=>s&&typeof s.code==="string"&&/^\d{2,5}$/.test(s.code)&&plain(s.label,512)):[],
    documents};
}
async function request(path: string, orgnr: string, timeout: number) {
  return fetch(new URL(path,window.location.href),{method:"POST",
    headers:{"Content-Type":"application/json"},body:JSON.stringify({orgnr}),
    cache:"no-store",credentials:"same-origin",signal:AbortSignal.timeout(timeout)});
}
export async function fetchCompany(orgnr: string): Promise<{company:CompanyLookup|null;message:string}> {
  let partial: CompanyLookup | null = null;
  try {
    const response=await request("scb-lookup/company.php",orgnr,27000);
    if(response.ok) {
      const company=verifiedCompany(await response.json(),orgnr);
      if(company?.source==="bolagsverket") {
        if(company.name) return {company,message:"Företagsuppgifter hämtade från Bolagsverket. Kontrollera att de stämmer."};
        partial=company;
      }
    }
  } catch { /* SCB remains available independently. */ }
  try {
    const response=await request("scb-lookup/",orgnr,10000);
    if(response.status===404) return {company:partial,message:"Företaget hittades inte hos SCB. Ange företagsnamnet manuellt."};
    if(!response.ok) throw new Error("lookup");
    const result=await response.json() as {namn?:unknown};
    const company=verifiedCompany({orgnr,source:"scb",name:result.namn},orgnr);
    if(!company) throw new Error("lookup");
    if(partial) return {company:{...partial,name:company.name,nameSource:"scb"},message:"Företagsnamn hämtat från SCB. Tillgängliga årsredovisningar hämtade från Bolagsverket."};
    return {company,message:"Företagsnamn hämtat från SCB. Bolagsverkets företagsuppgifter kunde inte hämtas."};
  } catch {
    return {company:partial,message:partial?"Företagsnamnet kunde inte hämtas. Ange det manuellt; tillgänglig historik visas nedan.":"Företagsuppgifter är tillfälligt otillgängliga. Du kan fortsätta manuellt."};
  }
}
