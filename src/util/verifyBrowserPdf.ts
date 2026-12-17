import { PDFDocument, PDFName, PDFDict, PDFArray, PDFHexString, PDFNumber, PDFRawStream, PDFString } from "pdf-lib";
import { ContentInfo, SignedData } from "pkijs";

export type IntegrityResult = {
  status: "integrity_checked" | "not_validated";
  cms_integrity: boolean;
  original_match: boolean;
  timestamp_integrity: boolean;
  full_byte_coverage: boolean;
  evidence_records: number;
  trust: "not_checked";
  bankid_identities: "not_checked";
};
const MAX = 30 * 1024 * 1024;
const name = (key: string) => PDFName.of(key);
const text = new TextDecoder("latin1");
const same = (a: Uint8Array, b: Uint8Array) => a.length === b.length && a.every((value, i) => value === b[i]);
const digest = async (data: Uint8Array) => Array.from(new Uint8Array(await crypto.subtle.digest("SHA-256", data.slice().buffer)), b => b.toString(16).padStart(2, "0")).join("");
const blank = (): IntegrityResult => ({ status: "not_validated", cms_integrity: false, original_match: false, timestamp_integrity: false, full_byte_coverage: false, evidence_records: 0, trust: "not_checked", bankid_identities: "not_checked" });

async function signatures(bytes: Uint8Array) {
  const doc = await PDFDocument.load(bytes, { updateMetadata: false, throwOnInvalidObject: true });
  const fields = doc.getForm().getFields();
  if (fields.length > 200) throw new Error("fields");
  const result = [];
  for (const field of fields) {
    const dict = field.acroField.dict;
    if (dict.lookupMaybe(name("FT"), PDFName)?.asString() !== "/Sig") continue;
    const value = dict.lookupMaybe(name("V"), PDFDict);
    if (!value) continue;
    const kind = value.lookup(name("SubFilter"), PDFName).asString();
    if (!["/ETSI.CAdES.detached", "/adbe.pkcs7.detached", "/ETSI.RFC3161"].includes(kind)) throw new Error("type");
    const range = value.lookup(name("ByteRange"), PDFArray);
    if (range.size() !== 4) throw new Error("range");
    const [start,a,b,length] = [0,1,2,3].map(i => range.lookup(i, PDFNumber).asNumber());
    const end = b + length;
    if (![start,a,b,length,end].every(Number.isSafeInteger) || start !== 0 || !(0 < a && a < b && b < end && end <= bytes.length) || b-a > 1024*1024 || !text.decode(bytes.subarray(Math.max(0,end-128),end)).trimEnd().endsWith("%%EOF")) throw new Error("range");
    const contents = value.lookup(name("Contents"), PDFHexString).asBytes();
    const gap = text.decode(bytes.subarray(a,b));
    if (!/^<[a-f0-9\s]+>$/i.test(gap)) throw new Error("gap");
    const hex = gap.slice(1,-1).replace(/\s/g, "");
    const exact = Uint8Array.from(hex.match(/.{2}/g) ?? [], h => parseInt(h,16));
    if (hex.length % 2 || !same(contents,exact)) throw new Error("gap");
    result.push({kind,end,a,b,contents});
  }
  if (result.length > 12) throw new Error("signatures");
  return {doc,result};
}

async function checkOriginal(doc: PDFDocument, expected: string) {
  // Re-read attachments from the CMS-covered revision, never the latest untrusted revision.
  const names = doc.catalog.lookupMaybe(name("Names"),PDFDict)?.lookupMaybe(name("EmbeddedFiles"),PDFDict)?.lookupMaybe(name("Names"),PDFArray);
  if (!names || names.size() !== 4) return {match:false,count:0};
  const attachments = new Map<string,Uint8Array>();
  for (let i=0;i<names.size();i+=2) {
    const fileName = names.lookup(i,PDFString,PDFHexString).decodeText();
    if (attachments.has(fileName)) return {match:false,count:0};
    const stream = names.lookup(i+1,PDFDict).lookup(name("EF"),PDFDict).lookup(name("F"));
    if (!(stream instanceof PDFRawStream)) return {match:false,count:0};
    if (stream.contents.length > 10*1024*1024) return {match:false,count:0};
    const filter = stream.dict.lookupMaybe(name("Filter"),PDFName)?.asString();
    if (filter && filter !== "/FlateDecode") return {match:false,count:0};
    const source = new Blob([stream.contents.slice().buffer]).stream();
    const reader = (filter ? source.pipeThrough(new DecompressionStream("deflate")) : source).getReader();
    const chunks: Uint8Array[] = [];
    let total = 0;
    try {
      for (;;) {
        const chunk = await reader.read();
        if (chunk.done) break;
        total += chunk.value.length;
        if (total > 10*1024*1024) { await reader.cancel(); return {match:false,count:0}; }
        chunks.push(chunk.value);
      }
    } finally { reader.releaseLock(); }
    const data = new Uint8Array(total);
    let offset = 0;
    for (const chunk of chunks) { data.set(chunk,offset); offset += chunk.length; }
    if (data.length > 10*1024*1024) return {match:false,count:0};
    attachments.set(fileName,data);
  }
  const original = [...attachments.entries()].find(([key]) => key.toLowerCase().endsWith(".pdf"))?.[1];
  const json = attachments.get("signatures.json");
  if (!original || !json || json.length > 2*1024*1024 || await digest(original) !== expected) return {match:false,count:0};
  const evidence: unknown = JSON.parse(new TextDecoder().decode(json));
  if (!Array.isArray(evidence) || evidence.length>100) return {match:true,count:0};
  const identities = new Set<string>();
  for (const record of evidence) {
    if (!record || typeof record.personal_id !== "string" || !record.personal_id || identities.has(record.personal_id) || typeof record.signature_data !== "string" || !record.signature_data || !Array.isArray(record.signed_files) || record.signed_files.length !== 1 || record.signed_files[0]?.sha256 !== expected || ![original.length,4*Math.ceil(original.length/3)].includes(record.signed_files[0]?.size)) return {match:true,count:0};
    identities.add(record.personal_id);
  }
  return {match:true,count:identities.size};
}

/** Offline mathematical integrity only. Embedded certificates are NOT trust anchors. */
export async function verifyBrowserPdf(buffer: ArrayBuffer, expectedOriginalHash: string): Promise<IntegrityResult> {
  const bytes = new Uint8Array(buffer);
  const failure = blank();
  if (bytes.length > MAX || text.decode(bytes.subarray(0,5)) !== "%PDF-" || !/^[a-f0-9]{64}$/.test(expectedOriginalHash) || !text.decode(bytes.subarray(Math.max(0,bytes.length-128))).trimEnd().endsWith("%%EOF")) return failure;
  try {
    const {result: fields} = await signatures(bytes);
    if (!fields.length) return failure;
    const verified = [];
    for (const field of fields.sort((a,b)=>a.end-b.end)) {
      const {kind,end,a,b,contents} = field;
      const cms = new SignedData({ schema: ContentInfo.fromBER(Uint8Array.from(contents).buffer).content });
      const timestamp = kind === "/ETSI.RFC3161";
      // Reject unexpected encapsulated content; a detached document signature must sign the actual byte ranges.
      if (timestamp ? cms.encapContentInfo.eContentType !== "1.2.840.113549.1.9.16.1.4" : cms.encapContentInfo.eContentType !== "1.2.840.113549.1.7.1" || !!cms.encapContentInfo.eContent) return failure;
      if (cms.signerInfos.length !== 1 || !["2.16.840.1.101.3.4.2.1","2.16.840.1.101.3.4.2.2","2.16.840.1.101.3.4.2.3"].includes(cms.signerInfos[0].digestAlgorithm.algorithmId)) return failure;
      const payload = new Uint8Array(a+end-b);
      payload.set(bytes.subarray(0,a)); payload.set(bytes.subarray(b,end),a);
      const check = await cms.verify({signer:0,data:payload.buffer,checkChain:false,extendedMode:true});
      if (check.signatureVerified !== true) return failure;
      const revision = await signatures(bytes.subarray(0,end));
      if (!revision.result.some(v=>v.end===end && v.a===a && v.b===b && v.kind===kind && same(v.contents,contents))) return failure;
      verified.push({kind,end,doc:revision.doc});
    }
    const lastCms = verified.filter(v=>v.kind!=="/ETSI.RFC3161").at(-1);
    if (!lastCms) return failure;
    const original = await checkOriginal(lastCms.doc,expectedOriginalHash);
    const last = verified.at(-1)!;
    return {status:"integrity_checked", cms_integrity:true, original_match:original.match, timestamp_integrity:last.kind==="/ETSI.RFC3161" && last.end===bytes.length, full_byte_coverage:last.end===bytes.length, evidence_records:original.count, trust:"not_checked", bankid_identities:"not_checked"};
  } catch { return failure; }
}
