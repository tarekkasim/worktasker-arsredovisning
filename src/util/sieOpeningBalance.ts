import Decimal from "decimal.js";

export const openingKeys = ["Tillgangar", "EgetKapital", "EgetKapitalSkulder"] as const;
export type OpeningKey = typeof openingKeys[number];
type Period = {startdatum:string;slutdatum:string};
export type SieOpeningBalance =
  | {status:"unavailable";reason:"metadata"|"no-ib"|"unsupported"}
  | {status:"ready";orgnr:string;currency:"SEK"|"EUR";current:Period;previous:Period;
     values:Record<OpeningKey,string>; changedAccounts:number|null};

const amount = /^-?\d{1,12}(?:\.\d{1,2})?$/;
const account = /^[12]\d{3}$/;
const orgPattern = /^55[69]\d{7}$/;
function date(value:unknown):string|null {
  if(typeof value!=="string"||!/^\d{8}$/.test(value))return null;
  const iso=value.slice(0,4)+"-"+value.slice(4,6)+"-"+value.slice(6);
  const d=new Date(iso+"T00:00:00Z");
  return Number.isFinite(d.getTime())&&d.toISOString().slice(0,10)===iso?iso:null;
}
function period(parts:string[]|undefined):Period|null {
  const startdatum=date(parts?.[2]),slutdatum=date(parts?.[3]);
  return startdatum&&slutdatum&&startdatum<=slutdatum?{startdatum,slutdatum}:null;
}
function adjacent(previous:Period,current:Period):boolean {
  return Date.parse(current.startdatum)-Date.parse(previous.slutdatum)===86400000;
}
function validPeriod(value:unknown):value is Period {
  if(!value||typeof value!=="object")return false;
  const p=value as Partial<Period>;
  return typeof p.startdatum==="string"&&typeof p.slutdatum==="string"&&
    date(p.startdatum.replace(/-/g,""))===p.startdatum&&date(p.slutdatum.replace(/-/g,""))===p.slutdatum&&p.startdatum<=p.slutdatum;
}

/** Read original #IB 0 independently of the importer's previous-year fallback.
 * Persist only totals and the count of differing accounts, never the source file. */
export function readSieOpeningBalance(text:string):SieOpeningBalance {
  const metadata=new Map<string,string[]>(), ib=new Map<string,Decimal>(), ub=new Map<string,Decimal>();
  let badMetadata=false,badIb=false,badUb=false;
  for(const line of text.split(/\r?\n/)){
    const parts=line.match(/(?:[^\s"]+|"[^"]*")+/g);
    if(!parts)continue;
    const tag=parts[0],year=parts[1];
    if(tag==="#ORGNR"||tag==="#VALUTA"||(tag==="#RAR"&&(year==="0"||year==="-1"))){
      const key=tag==="#RAR"?tag+year:tag;
      if(metadata.has(key))badMetadata=true;
      metadata.set(key,parts);
    }
    const opening=tag==="#IB"&&year==="0",closing=tag==="#UB"&&year==="-1";
    if(!opening&&!closing)continue;
    const entries=opening?ib:ub;
    if(!account.test(parts[2]??"")||!amount.test(parts[3]??"")||entries.has(parts[2])){
      if(opening)badIb=true;else badUb=true;
      continue;
    }
    entries.set(parts[2],new Decimal(parts[3]));
  }
  const orgnr=(metadata.get("#ORGNR")?.[1]??"").replace(/["-]/g,"");
  // SIE 4B/4C: an absent #VALUTA means SEK. An explicit invalid currency is not inferred.
  const currency=metadata.has("#VALUTA")?metadata.get("#VALUTA")?.[1]?.replace(/^"|"$/g,""):"SEK";
  const current=period(metadata.get("#RAR0")),previous=period(metadata.get("#RAR-1"));
  if(badMetadata||!orgPattern.test(orgnr)||!current||!previous||!adjacent(previous,current)||(currency!=="SEK"&&currency!=="EUR"))
    return {status:"unavailable",reason:"metadata"};
  if(badIb)return {status:"unavailable",reason:"unsupported"};
  if(!ib.size)return {status:"unavailable",reason:"no-ib"};
  const sum=(prefix:string)=>[...ib].reduce((total,[key,value])=>key.startsWith(prefix)?total.plus(value):total,new Decimal(0));
  const values={Tillgangar:sum("1").toFixed(),EgetKapital:sum("20").negated().toFixed(),EgetKapitalSkulder:sum("2").negated().toFixed()};
  if(!openingKeys.every(key=>amount.test(values[key])))return {status:"unavailable",reason:"unsupported"};
  const changedAccounts=ub.size&&!badUb?[...new Set([...ib.keys(),...ub.keys()])].filter(key=>!(ib.get(key)??new Decimal(0)).eq(ub.get(key)??0)).length:null;
  return {status:"ready",orgnr,currency,current,previous,values,changedAccounts};
}

export function verifiedOpening(value:unknown):Extract<SieOpeningBalance,{status:"ready"}>|null {
  if(!value||typeof value!=="object")return null;
  const v=value as Partial<Extract<SieOpeningBalance,{status:"ready"}>>;
  if(v.status!=="ready"||typeof v.orgnr!=="string"||!orgPattern.test(v.orgnr)||
    (v.currency!=="SEK"&&v.currency!=="EUR")||!validPeriod(v.current)||!validPeriod(v.previous)||!adjacent(v.previous,v.current)||
    !v.values||!openingKeys.every(key=>typeof v.values?.[key]==="string"&&amount.test(v.values[key]))||
    (v.changedAccounts!==null&&(!Number.isInteger(v.changedAccounts)||v.changedAccounts===undefined||v.changedAccounts<0||v.changedAccounts>20000)))return null;
  return v as Extract<SieOpeningBalance,{status:"ready"}>;
}

export function compareOpening(opening:Record<OpeningKey,string>, closing:Partial<Record<OpeningKey,string>>) {
  return openingKeys.map(key=>{
    const registered=closing[key];
    if(registered===undefined)return {key,opening:opening[key],registered:null,difference:null,state:"missing" as const};
    const delta=new Decimal(opening[key]).minus(registered);
    return {key,opening:opening[key],registered,difference:delta.toFixed(),state:delta.isZero()?"match" as const:delta.abs().lte("0.5")?"rounding" as const:"difference" as const};
  });
}
