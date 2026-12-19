<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from "vue";
import { type Arsredovisning, reportIdentityProblem } from "@/model/arsredovisning/Arsredovisning.ts";
import { type Belopprad, createBelopprad, createBeloppradInList } from "@/model/arsredovisning/Belopprad.ts";
import { getTaxonomyManager } from "@/util/TaxonomyManager.ts";
import { TaxonomyRootName } from "@/model/taxonomy/TaxonomyItem.ts";
import { isBeloppradComparable } from "@/model/arsredovisning/beloppradtyper/BaseBeloppradComparable.ts";

import { verifiedCompany } from "@/util/companyLookup.ts";
import { isBeloppradString } from "@/model/arsredovisning/beloppradtyper/BeloppradString.ts";
const props = defineProps<{report: Arsredovisning;rows: Belopprad[];activityRow?: Belopprad;initialFilingId?:string}>();
const metrics = [
  { key: "Nettoomsattning", label: "Nettoomsättning", type: "xbrli:monetaryItemType" },
  { key: "ResultatEfterFinansiellaPoster", label: "Resultat efter finansiella poster", type: "xbrli:monetaryItemType" },
  { key: "Tillgangar", label: "Balansomslutning", type: "xbrli:monetaryItemType" },
  { key: "Soliditet", label: "Soliditet", type: "xbrli:pureItemType" },
] as const;
type Metric = typeof metrics[number]["key"];
type Filing = {id:string;periodEnd:string;registered:string;format:string};
type Period = {startdatum:string;slutdatum:string};
const checkLabels = {Tillgangar:"Summa tillgångar",EgetKapital:"Eget kapital",EgetKapitalSkulder:"Summa eget kapital och skulder",AretsResultat:"Årets resultat"} as const;
type Check = keyof typeof checkLabels;
const extraNotes = [
  {key:"AvskrivningarImmateriellaAnlaggningstillgangarKommentar",parent:"RedovisningsprinciperImmateriellaAnlaggningstillgangar",label:"Avskrivningar – immateriella anläggningstillgångar"},
  {key:"AvskrivningarMateriellaAnlaggningstillgangarKommentar",parent:"RedovisningsprinciperMateriellaAnlaggningstillgangar",label:"Avskrivningar – materiella anläggningstillgångar"},
  {key:"RedovisningsprinciperTjansteOchEntreprenaduppdrag",parent:"RedovisningsprinciperAbstract",label:"Tjänste- och entreprenaduppdrag"},
  {key:"RedovisningsprinciperAnskaffningsvardeEgentillverkadevaror",parent:"RedovisningsprinciperAbstract",label:"Anskaffningsvärde för egentillverkade varor"},
] as const;
type ExtraNote = typeof extraNotes[number];
type TextKey = "AllmantVerksamheten"|"RedovisningsVarderingsprinciper"|ExtraNote["key"];
const textKeys:TextKey[]=["AllmantVerksamheten","RedovisningsVarderingsprinciper",...extraNotes.map(n=>n.key)];
type Preview = {framework:"K2"|"K3";filing:Filing;period:Period;index:number;values:Partial<Record<Metric,string>>;checks:Partial<Record<Check,string>>;texts:Partial<Record<TextKey,string>>};
const date = /^\d{4}-\d{2}-\d{2}$/;
const documentId = /^[A-Za-z0-9][A-Za-z0-9._~-]{0,255}$/;
const org = computed(()=>props.report.foretagsinformation.organisationsnummer.replace(/-/g,""));
const currency = computed(()=>props.report.redovisningsinformation.redovisningsvaluta.kod);
const periods = computed(()=>props.report.verksamhetsarTidigare.slice(0,3));
const eligible = (p:Period) => date.test(p.startdatum)&&date.test(p.slutdatum)&&p.startdatum<=p.slutdatum&&
  date.test(props.report.verksamhetsarNuvarande.startdatum)&&p.slutdatum<props.report.verksamhetsarNuvarande.startdatum&&
  periods.value.filter(y=>y.slutdatum===p.slutdatum).length===1;
const ready = computed(()=>!reportIdentityProblem(props.report)&&/^55[69]\d{7}$/.test(org.value)&&["SEK","EUR"].includes(currency.value)&&periods.value.some(eligible));
const busy=ref(false), message=ref(""), filings=ref<Filing[]>([]), preview=ref<Preview|null>(null);
const selection=ref<Metric[]>([]);
const batchBusy=ref(false), batchPreviews=ref<Preview[]>([]);
const batchIssues=ref<string[]>([]);
const batchProgress=ref("");
const batchSuggestions=computed(()=>batchPreviews.value.flatMap(p=>metrics.flatMap(m=>{
  const value=p.values[m.key];
  if(value===undefined)return [];
  return [{...m,value,period:p.period,index:p.index,existing:rowFor(m.key)?.beloppTidigareAr[p.index]}];
})));
const batchEmpty=computed(()=>batchSuggestions.value.filter(item=>item.existing==="").length);
let batchGeneration=0;
let revision=0, controller:AbortController|null=null;
const identity = ()=>JSON.stringify([props.report.id,org.value,currency.value,props.report.verksamhetsarNuvarande.startdatum,props.report.verksamhetsarNuvarande.slutdatum,reportIdentityProblem(props.report),periods.value]);
const knownFilings = computed(()=>verifiedCompany(props.report.companyLookup,org.value)?.documents ?? null);
const matches = computed(()=>filings.value.flatMap(f=>periods.value.map((p,index)=>({filing:f,period:p,index}))
  .filter(x=>eligible(x.period)&&x.period.slutdatum===f.periodEnd)));
const unmatchedFilings = computed(()=>filings.value.filter(f=>!matches.value.some(m=>m.filing.id===f.id)));
const expectedPeriods = computed(()=>periods.value.filter(eligible).map(p=>p.slutdatum));
function listMessage(){
  if(!filings.value.length)return "Bolagsverket har inte returnerat några digitala årsredovisningar för företaget. Pappersinlämnade rapporter ingår inte i det kostnadsfria API:et. Du kan fortsätta och fylla i uppgifterna själv.";
  if(!matches.value.length)return "Bolagsverket har returnerat årsredovisningar, men ingen av dem matchar de jämförelseår som du valt. Se övriga tillgängliga rapporter nedan.";
  return "Välj en registrerad rapport för ett tidigare räkenskapsår.";
}
function reset(){
  revision++;batchGeneration++;controller?.abort();controller=null;busy.value=false;message.value="";filings.value=[];preview.value=null;selection.value=[];batchBusy.value=false;batchPreviews.value=[];batchIssues.value=[];batchProgress.value="";
}
watch(identity,reset,{flush:"sync"});
watch(()=>props.report,reset,{flush:"sync"});
onBeforeUnmount(reset);

function validFiling(x:unknown):x is Filing{
  if(!x||typeof x!=="object")return false;
  const f=x as Partial<Filing>;
  return typeof f.id==="string"&&documentId.test(f.id)&&typeof f.periodEnd==="string"&&date.test(f.periodEnd)
    &&typeof f.registered==="string"&&date.test(f.registered)&&typeof f.format==="string"&&f.format.length<=80;
}
function validValue(metric:Metric|Check,value:unknown):value is string {
  return typeof value==="string"&&(metric==="Soliditet"?/^-?\d{1,12}(?:\.\d{1,6})?$/:/^-?\d{1,12}$/).test(value);
}
function rowFor(metric:Metric){
  const m=metrics.find(x=>x.key===metric)!;
  const rows=props.rows.filter(row=>row.taxonomyItemName==="se-gen-base:"+metric&&
    row.parentTaxonomyItemName==="se-gen-base:Flerarsoversikt"&&row.type===m.type);
  return rows.length===1&&isBeloppradComparable(rows[0])?rows[0]:null;
}
function current(metric:Metric){
  const p=preview.value,row=rowFor(metric);
  return p&&row?row.beloppTidigareAr[p.index]:undefined;
}
const suggestions = computed(()=>metrics.flatMap(m=>{
  const value=preview.value?.values[m.key];
  return value===undefined?[]:[{...m,value,existing:current(m.key)}];
}));
function format(value:string,metric:Metric|Check){
  return new Intl.NumberFormat("sv-SE",{maximumFractionDigits:6}).format(Number(value))+
    (metric==="Soliditet"?" %":" "+currency.value);
}
function validText(value:unknown):value is string {
  return typeof value==="string"&&value.trim().length>0&&value.length<=12000&&!/[<>]/.test(value)&&
    !Array.from(value).some(c=>{const code=c.charCodeAt(0);return (code<32&&![9,10,13].includes(code))||code===127;});
}
function checkLocal(key:Check):string|undefined {
  const p=preview.value;
  if(!p||p.index!==0)return undefined;
  const list=key==="AretsResultat"?props.report.resultatrakning:props.report.balansrakning;
  const rows=list.filter(r=>r.taxonomyItemName==="se-gen-base:"+key&&r.type==="xbrli:monetaryItemType");
  const row=rows.length===1?rows[0]:null;
  const amount=row&&isBeloppradComparable(row)?row.beloppTidigareAr[p.index]:undefined;
  return validValue(key,amount)?amount:undefined;
}
const checks=computed(()=>Object.entries(preview.value?.checks??{}).map(([key,value])=>({
  key:key as Check,label:checkLabels[key as Check],value,local:checkLocal(key as Check)
})));
const reviewSource=computed(()=>{
  if(busy.value||batchBusy.value)return null;
  const p=preview.value??batchPreviews.value.find(p=>p.index===0);
  return p&&p.index===0&&eligible(p.period)&&periods.value.every(y=>y.slutdatum<=p.period.slutdatum)?p:null;
});
function extraRows(note:ExtraNote){
  return props.report.noter.filter(r=>r.taxonomyItemName==="se-gen-base:"+note.key);
}
const extraSuggestions=computed(()=>extraNotes.flatMap(note=>{
  const text=reviewSource.value?.texts[note.key];
  if(!validText(text))return [];
  const rows=extraRows(note);
  const existing=rows.length===1&&isBeloppradString(rows[0])&&rows[0].parentTaxonomyItemName==="se-gen-base:"+note.parent&&rows[0].labelType==="terseLabel"?(rows[0].text??''):undefined;
  const applicable=rows.length===0||(rows.length===1&&existing!==undefined&&!existing.trim());
  return [{...note,text,existing,applicable}];
}));
const noteBusy=ref(false);
async function applyExtraNote(note:ExtraNote){
  const source=reviewSource.value;
  const text=source?.texts[note.key];
  if(!source||!ready.value||noteBusy.value||!validText(text))return;
  const snapshot=identity(), nonce=revision, report=props.report;
  noteBusy.value=true;
  try{
    const manager=await getTaxonomyManager(TaxonomyRootName.NOTER);
    if(snapshot!==identity()||nonce!==revision||report!==props.report||reviewSource.value!==source||!ready.value)return;
    const item=manager.getItemByCompleteInfo("se-gen-base:"+note.key,"terseLabel","se-gen-base:"+note.parent);
    if(item.properties.type!=="xbrli:stringItemType"||item.properties.periodType!=="duration")return;
    const rows=extraRows(note);
    if(rows.length>1)return;
    if(rows.length===1){
      const row=rows[0];
      if(!isBeloppradString(row)||row.parentTaxonomyItemName!==item.parent?.xmlName||row.labelType!==item.additionalData.labelType||row.text?.trim())return;
      row.text=text;
    }else{
      const row=createBelopprad(item);
      if(!isBeloppradString(row))return;
      row.text=text;
      if(!createBeloppradInList(manager,report.noter,item,row,null,"all"))return;
    }
    message.value="Tidigare nottext införd som utkast. Kontrollera att den gäller årets förhållanden.";
  }catch{
    message.value="Noten kunde inte matchas säkert. Komplettera manuellt under Noter.";
  }finally{noteBusy.value=false;}
}
const changes=computed(()=>{
  if(busy.value||batchBusy.value)return [];
  const reports=batchPreviews.value.length?batchPreviews.value:(preview.value?[preview.value]:[]);
  return reports.flatMap(older=>{
    const newer=reports.find(p=>p.index===older.index-1&&p.period.startdatum>older.period.slutdatum);
    const currentPeriod=props.report.verksamhetsarNuvarande;
    const isCurrent=older===reviewSource.value&&date.test(currentPeriod.startdatum)&&date.test(currentPeriod.slutdatum)&&currentPeriod.startdatum<=currentPeriod.slutdatum&&older.period.slutdatum<currentPeriod.startdatum;
    if(!newer&&!isCurrent)return [];
    return metrics.flatMap(m=>{
      const before=older.values[m.key];
      const after=newer?newer.values[m.key]:rowFor(m.key)?.beloppNuvarandeAr;
      if(!validValue(m.key,before)||!validValue(m.key,after))return [];
      const diff=Number(after)-Number(before);
      const delta=new Intl.NumberFormat("sv-SE",{maximumFractionDigits:6,signDisplay:"exceptZero"}).format(diff)+(m.key==="Soliditet"?" procentenheter":" "+currency.value);
      return [{key:m.key+":"+older.index,label:m.label,from:older.period.slutdatum,to:newer?.period.slutdatum??currentPeriod.slutdatum,before:format(before,m.key),after:format(after,m.key),delta,local:!newer}];
    });
  });
});
const textChanges=computed(()=>{
  if(busy.value||batchBusy.value)return [];
  return batchPreviews.value.flatMap(older=>{
    const newer=batchPreviews.value.find(p=>p.index===older.index-1&&p.period.startdatum>older.period.slutdatum);
    if(!newer)return [];
    return textKeys.flatMap(key=>{
      const before=older.texts[key],after=newer.texts[key];
      if(!validText(before)||!validText(after)||before.replace(/\s+/g," ").trim()===after.replace(/\s+/g," ").trim())return [];
      const label=key==="AllmantVerksamheten"?"Allmänt om verksamheten":key==="RedovisningsVarderingsprinciper"?"Redovisnings- och värderingsprinciper":extraNotes.find(n=>n.key===key)?.label??key;
      return [{key:key+":"+older.index,label,from:older.period.slutdatum,to:newer.period.slutdatum,before,after}];
    });
  });
});
const previousActivity=computed(()=>reviewSource.value?.texts.AllmantVerksamheten??null);
const previousPolicy=computed(()=>reviewSource.value?.texts.RedovisningsVarderingsprinciper??null);
const noteRow=computed(()=>{
  const rows=props.report.noter.filter(r=>r.taxonomyItemName==="se-gen-base:RedovisningsVarderingsprinciper"&&
     r.parentTaxonomyItemName==="se-gen-base:RedovisningsprinciperAbstract"&&isBeloppradString(r));
  return rows.length===1?rows[0]:undefined;
});
const blankText=(row:Belopprad|undefined)=>!!row&&isBeloppradString(row)&&!row.text?.trim();
const canApplyPreviousActivity=computed(()=>ready.value&&!!previousActivity.value&&blankText(props.activityRow));
const canApplyPreviousPolicy=computed(()=>ready.value&&!!previousPolicy.value&&blankText(noteRow.value));
function applyText(key:TextKey){
  if(!ready.value||!reviewSource.value||busy.value||batchBusy.value)return;
  const row=key==="AllmantVerksamheten"?props.activityRow:noteRow.value;
  const text=reviewSource.value?.texts[key];
  if(row&&isBeloppradString(row)&&!row.text?.trim()&&validText(text)){
    row.text=text;
    message.value="Historisk text införd som utkast. Kontrollera att den fortfarande gäller.";
  }
}
const reusableTextCount=computed(()=>Number(canApplyPreviousActivity.value)+Number(canApplyPreviousPolicy.value)+extraSuggestions.value.filter(n=>n.applicable).length);
async function reuseAllTexts(){
  if(!ready.value||!reviewSource.value||noteBusy.value||!reusableTextCount.value)return;
  const snapshot=identity(),source=reviewSource.value;
  if(canApplyPreviousActivity.value)applyText("AllmantVerksamheten");
  if(canApplyPreviousPolicy.value)applyText("RedovisningsVarderingsprinciper");
  for(const note of [...extraSuggestions.value].filter(n=>n.applicable)){
    if(snapshot!==identity()||reviewSource.value!==source)return;
    await applyExtraNote(note);
  }
  if(snapshot===identity()&&reviewSource.value===source)
    message.value="Tillgängliga texter har behandlats. Kontrollera de införda texterna och eventuella kvarvarande noter för det nya året.";
}
function useKnownFilings(){
  if(!ready.value||!knownFilings.value?.length)return false;
  // Reuse the company lookup only for the first successful matching query.
  // An empty or mismatching snapshot must never prevent a current lookup.
  if(filings.value.length)return false;
  filings.value=knownFilings.value;
  if(!matches.value.length)return false;
  preview.value=null;selection.value=[];
  message.value=listMessage();
  return true;
}
async function request(action:"list"|"compare",match?:{filing:Filing;period:Period;index:number},inBatch=false,refresh=false){
  if(batchBusy.value&&!inBatch)return;
  if(!inBatch){batchPreviews.value=[];batchIssues.value=[];}
  if(!ready.value||busy.value)return;
  if(action==="list"&&!refresh&&useKnownFilings())return;
  if(action==="compare"&&(!match||!matches.value.some(x=>x.index===match.index&&x.filing.id===match.filing.id)))return;
  const snapshot=identity(), nonce=++revision;
  const activeController=new AbortController();
  controller=activeController;
  const timeout=window.setTimeout(()=>activeController.abort(),action==="list"?20000:40000);
  busy.value=true;message.value="";preview.value=null;selection.value=[];
  // Keep previously shown documents while refreshing; an unavailable service is not an empty result.
  try {
    const response=await fetch(new URL("scb-lookup/history.php",window.location.href),{
      method:"POST",headers:{"Content-Type":"application/json"},credentials:"same-origin",cache:"no-store",
      body:JSON.stringify({orgnr:org.value,action,...(match?{id:match.filing.id,start:match.period.startdatum,end:match.period.slutdatum,currency:currency.value}:{})}),
      signal:activeController.signal,
    });
    if(nonce!==revision||snapshot!==identity())return;
    if(response.status===429){message.value="Många förfrågningar just nu. Försök igen om en minut.";return;}
    if(response.status===422){message.value="Rapporten finns hos Bolagsverket, men dess innehåll kunde inte verifieras för automatisk import. Hämta originalet under Grunduppgifter.";return;}
    if(!response.ok)throw Error("unavailable");
    const result=await response.json();
    if(nonce!==revision||snapshot!==identity())return;
    if(action==="list"){
      if(!Array.isArray(result.documents)||result.documents.length>500||!result.documents.every(validFiling))throw Error("invalid list");
      filings.value=result.documents;
      message.value=listMessage();
      return;
    }
    if(!match||result.orgnr!==org.value||result.currency!==currency.value||result.start!==match.period.startdatum||
      result.end!==match.period.slutdatum||result.documentId!==match.filing.id||result.registered!==match.filing.registered||
      !result.values||typeof result.values!=="object"||Array.isArray(result.values))throw Error("invalid preview");
    const values:Preview["values"]={};
    for(const m of metrics){
      const value=result.values[m.key];
      if(value===undefined)continue;
      if(!validValue(m.key,value))throw Error("invalid value");
      values[m.key]=value;
    }
    const checks:Preview["checks"]={};
    const texts:Preview["texts"]={};
    for(const key of Object.keys(checkLabels) as Check[]){
      const value=result.checks?.[key];
      if(value===undefined)continue;
      if(!validValue(key,value))throw Error("invalid check");
      checks[key]=value;
    }
    for(const key of textKeys){
      const value=result.texts?.[key];
      if(value===undefined)continue;
      if(!validText(value))throw Error("invalid text");
      texts[key]=value;
    }
    const framework=result.framework??"K2";
    if(framework!=="K2"&&framework!=="K3")throw Error("invalid framework");
    if(framework==="K3"){
      for(const key of textKeys)if(key!=="AllmantVerksamheten")delete texts[key];
      for(const key of Object.keys(checkLabels) as Check[])delete checks[key];
    }
    preview.value={...match,period:{...match.period},values,checks,texts,framework};
    message.value=Object.keys(values).length||Object.keys(texts).length||Object.keys(checks).length?"Granska rapportens värden. Bara tomma fält kan fyllas i här.":"Inga entydiga nyckeltal kunde verifieras i rapporten.";
  }catch{
    if(nonce===revision)message.value="Bolagsverkets dokumenttjänst är tillfälligt otillgänglig. Du kan fylla i värdena manuellt.";
  }finally{
    window.clearTimeout(timeout);
    if(nonce===revision){busy.value=false;controller=null;}
  }
}
// A selection from Grunduppgifter must be revalidated against the live list.
watch(()=>props.initialFilingId,async id=>{
  if(!id||!ready.value||!documentId.test(id))return;
  const snapshot=identity();
  await request("list",undefined,false,true);
  if(snapshot!==identity()||!message.value.startsWith("Välj en registrerad rapport"))return;
  const selected=matches.value.find(m=>m.filing.id===id);
  if(selected)await request("compare",selected);
  else message.value="Den valda årsredovisningen matchar inte längre ett jämförelseår. Välj ett annat dokument eller kontrollera datumen.";
},{immediate:true});
async function fetchBatch(){
  if(!ready.value||busy.value||batchBusy.value)return;
  const snapshot=identity(), generation=++batchGeneration;
  const active=()=>generation===batchGeneration&&snapshot===identity()&&batchBusy.value;
  batchBusy.value=true;batchPreviews.value=[];batchIssues.value=[];
  batchProgress.value="Hämtar dokumentlista…";
  try{
    await request("list",undefined,true,true);
    if(!active())return;
    if(!filings.value.length||message.value.startsWith("Bolagsverkets dokumenttjänst")||message.value.startsWith("Många förfrågningar")){batchIssues.value.push(message.value||"Inga dokument tillgängliga.");return;}
    const groups=periods.value.map((period,index)=>({period,index,matches:matches.value.filter(m=>m.index===index)}));
    for(const group of groups){
      if(!active())return;
      const label=group.period.slutdatum;
      if(group.matches.length!==1){
        batchIssues.value.push(label+": "+(group.matches.length?"Flera rapporter – välj dokument manuellt.":"Ingen matchande rapport."));
        continue;
      }
      batchProgress.value="Granskar "+label+"…";
      await request("compare",group.matches[0],true);
      if(!active())return;
      const result=preview.value as Preview|null;
      if(result&&result.index===group.index&&(Object.keys(result.values).length||Object.keys(result.texts).length||Object.keys(result.checks).length))batchPreviews.value.push(result);
      else batchIssues.value.push(label+": Inga verifierade nyckeltal. "+message.value);
      if(message.value.startsWith("Många förfrågningar")){
        batchIssues.value.push("Återstående år hämtades inte på grund av tillfällig begränsning. Försök igen senare.");break;
      }
    }
    preview.value=null;selection.value=[];
    message.value=batchPreviews.value.length?"Granska de hämtade värdena för varje år innan du för in dem.":"Inga historiska nyckeltal kunde verifieras.";
  }finally{
    if(active()){batchBusy.value=false;batchProgress.value="";}
  }
}
function applyBatch(){
  if(!ready.value||busy.value||batchBusy.value)return;
  let applied=0;
  for(const p of batchPreviews.value){
    if(!eligible(p.period)||periods.value[p.index]?.startdatum!==p.period.startdatum||
      periods.value[p.index]?.slutdatum!==p.period.slutdatum)continue;
    for(const m of metrics){
      const value=p.values[m.key],row=rowFor(m.key);
      if(row&&validValue(m.key,value)&&row.beloppTidigareAr[p.index]===""){
        row.beloppTidigareAr[p.index]=value;applied++;
      }
    }
  }
  message.value=applied?applied+" historiska värden fördes in i tomma fält. Kontrollera dem mot rapporterna.":"Inga tomma fält kunde fyllas i.";
}
function apply(){
  const p=preview.value;
  if(!p||!ready.value||busy.value||batchBusy.value||!eligible(p.period)||periods.value[p.index]?.startdatum!==p.period.startdatum||
    periods.value[p.index]?.slutdatum!==p.period.slutdatum)return;
  let applied=0;
  for(const metric of selection.value){
    const value=p.values[metric],row=rowFor(metric);
    // Recheck the live row before applying. Never replace a populated value
    // (including zero), never create a new year or touch current-year fields.
    if(row&&validValue(metric,value)&&row.beloppTidigareAr[p.index]===""){
      row.beloppTidigareAr[p.index]=value;applied++;
    }
  }
  selection.value=[];
  message.value=applied?applied+" valda värden fördes in i flerårsöversikten. Kontrollera dem mot den registrerade rapporten.":"Inga tomma, valda fält kunde fyllas i.";
}
</script>

<template>
  <div class="border rounded p-3 my-3" data-testid="bv-comparison">
    <h3 class="h6">Återanvänd tidigare årsredovisning</h3>
    <p class="small">Granska nyckeltal och verksamhetstext från tidigare registrerade årsredovisningar. Redovisningsprinciper och noter återanvänds endast från K2. Befintliga uppgifter ändras inte.</p>
    <button class="btn btn-outline-primary" type="button" :disabled="!ready||busy||batchBusy" @click="request('list',undefined,false,filings.length>0)">
      {{ busy?"Hämtar…":"Hämta förslag från Bolagsverket" }}
    </button>
    <button class="btn btn-primary ms-2" type="button" :disabled="!ready||busy||batchBusy" @click="fetchBatch">
      Hämta alla tidigare år
    </button>
    <p v-if="batchProgress" class="small mt-2" role="status">{{ batchProgress }}</p>
    <p v-if="!ready" class="small text-muted mt-2">Kontrollera företagets identitet, valuta och tidigare räkenskapsår under Grunduppgifter först.</p>
    <p v-if="message" class="small mt-2" role="status">{{ message }}</p>
    <ul v-if="matches.length" class="list-group list-group-flush">
      <li v-for="match in matches" :key="match.index+':'+match.filing.id" class="list-group-item px-0 d-flex flex-wrap gap-2 justify-content-between align-items-center">
        <span>{{ match.period.startdatum }} – {{ match.period.slutdatum }}<br><small>Registrerad {{ match.filing.registered }}</small></span>
        <button type="button" class="btn btn-sm btn-outline-primary" :disabled="busy||batchBusy" @click="request('compare',match)">Granska nyckeltal</button>
      </li>
    </ul>
    <section v-if="unmatchedFilings.length" class="border-top mt-3 pt-3" data-testid="bv-other-filings">
      <h4 class="h6">Övriga tillgängliga årsredovisningar</h4>
      <p class="small mb-2">Dessa rapporter matchar inte ett valt jämförelseår. De visas som referens och förs inte automatiskt in i fel räkenskapsår.</p>
      <p v-if="expectedPeriods.length" class="small">Valda jämförelseår slutar: {{ expectedPeriods.join(", ") }}. Om datumen är fel kan du rätta dem under Grunduppgifter.</p>
      <ul class="list-group list-group-flush">
        <li v-for="filing in unmatchedFilings" :key="filing.id" class="list-group-item px-0">
          <strong>Räkenskapsår slutar {{ filing.periodEnd }}</strong>
          <div class="small text-muted">Registrerad {{ filing.registered }}</div>
        </li>
      </ul>
      <p class="small mt-2 mb-0">Du kan hämta hela dokumentet under Grunduppgifter → Tidigare årsredovisningar och använda det som underlag för manuell inmatning.</p>
    </section>
    <div v-if="batchPreviews.length||batchIssues.length" class="mt-3" data-testid="bv-batch">
      <h4 class="h6">Historiska nyckeltal per räkenskapsår</h4>
      <p class="small">Högst tre tidigare år i flerårsöversikten. Bara verifierade värden i tomma fält kan föras in. Saknade värden lämnas tomma.</p>
      <div v-for="p in batchPreviews" :key="p.index" class="border-top py-2">
        <strong>{{ p.period.startdatum }} – {{ p.period.slutdatum }}</strong>
        <div class="small">Källa: Bolagsverket, registrerad {{ p.filing.registered }} · {{ p.framework }}</div>
        <div v-for="item in batchSuggestions.filter(i=>i.index===p.index)" :key="item.key" class="small">
          {{ item.label }}: {{ format(item.value,item.key) }}.
          <span v-if="item.existing===''" class="text-success">Tomt fält.</span>
          <span v-else-if="item.existing===undefined">Fält saknas.</span>
          <span v-else-if="Number(item.existing)!==Number(item.value)" class="text-warning-emphasis">Avviker från {{ format(item.existing,item.key) }} – befintligt värde bevaras.</span>
          <span v-else>Stämmer överens.</span>
        </div>
      </div>
      <ul v-if="batchIssues.length" class="small">
        <li v-for="issue in batchIssues" :key="issue">{{ issue }}</li>
      </ul>
      <button v-if="batchPreviews.length" type="button" class="btn btn-primary mt-2" :disabled="busy||batchBusy||!batchEmpty" @click="applyBatch">Fyll i {{ batchEmpty }} tomma historiska fält</button>
    </div>
    <div v-if="!batchBusy&&preview&&(suggestions.length||checks.length||previousActivity||previousPolicy||extraSuggestions.length)" class="mt-3" data-testid="bv-comparison-preview">
      <p v-if="preview.framework==='K3'" class="small text-warning-emphasis">K3-rapport: endast verifierade historiska nyckeltal och verksamhetstext. K3-noter och redovisningsprinciper förs inte över till K2.</p>
      <p class="small">Källa: Bolagsverket, registrerad {{ preview.filing.registered }}. Räkenskapsår {{ preview.period.startdatum }} – {{ preview.period.slutdatum }}. Värden kan vara avrundade i källdokumentet.</p>
      <div v-for="item in suggestions" :key="item.key" class="border-top py-2">
        <div class="fw-semibold">{{ item.label }}</div>
        <div class="small">Registrerad rapport: {{ format(item.value,item.key) }}</div>
        <label v-if="item.existing===''" class="form-check">
          <input v-model="selection" :value="item.key" type="checkbox" class="form-check-input">
          <span class="form-check-label">Använd detta värde i det tomma fältet</span>
        </label>
        <div v-else-if="item.existing!==undefined" class="small">
          Befintligt värde: {{ item.existing }} {{ item.key==='Soliditet'?'%':currency }}.
          <span v-if="Number(item.existing)!==Number(item.value)" class="text-warning-emphasis">Avviker – kontrollera mot SIE eller bokföring.</span>
          <span v-else>Stämmer överens.</span>
        </div>
        <div v-else class="small">Fältet kunde inte matchas. Fyll i det manuellt.</div>
      </div>
      <button v-if="suggestions.length" type="button" class="btn btn-primary mt-2" :disabled="busy||!selection.length" @click="apply">För in valda värden</button>
      <section v-if="checks.length" class="border-top mt-3 pt-3" data-testid="bv-historical-checks">
        <h4 class="h6">Kontroll mot föregående års bokföring</h4>
        <p class="small">Jämför registrerade kontrolltal med jämförelsekolumnen i resultat- och balansräkningen. Avrundning i källan kan ge differenser.</p>
        <div v-for="check in checks" :key="check.key" class="border-top py-2 small">
          <strong>{{ check.label }}</strong>
          <div>Registrerad rapport: {{ format(check.value,check.key) }}</div>
          <div v-if="check.local!==undefined">Ditt jämförelsevärde: {{ format(check.local,check.key) }}.
            <span v-if="Number(check.local)!==Number(check.value)" class="text-warning-emphasis fw-semibold">Avviker – kontrollera bokföringen.</span>
            <span v-else>Stämmer överens.</span>
          </div>
          <div v-else>Inget jämförbart belopp tillgängligt.</div>
        </div>
      </section>
    </div>
      <section v-if="previousActivity" class="border-top mt-3 pt-3" data-testid="bv-prior-activity">
        <h4 class="h6">Tidigare års allmänna verksamhetsbeskrivning</h4>
        <p style="white-space:pre-wrap">{{ previousActivity }}</p>
        <p class="small">Kontrollera att texten, inklusive eventuella datum och säte, fortfarande stämmer för det nya året.</p>
        <button v-if="canApplyPreviousActivity" class="btn btn-outline-primary" type="button" @click="applyText('AllmantVerksamheten')">Använd tidigare verksamhetstext</button>
        <p v-else class="small">Befintlig verksamhetstext ändras inte.</p>
      </section>
      <section v-if="previousPolicy" class="border-top mt-3 pt-3" data-testid="bv-prior-policy">
        <h4 class="h6">Tidigare redovisnings- och värderingsprinciper</h4>
        <p style="white-space:pre-wrap">{{ previousPolicy }}</p>
        <p class="small">Kontrollera mot gällande regler och årets förhållanden innan texten återanvänds i Noter.</p>
        <button v-if="canApplyPreviousPolicy" class="btn btn-outline-primary" type="button" @click="applyText('RedovisningsVarderingsprinciper')">Använd tidigare redovisningsprinciper</button>
        <p v-else class="small">Befintlig not bevaras. Granska texten och komplettera manuellt under Noter.</p>
      </section>
    <button v-if="reusableTextCount" type="button" class="btn btn-primary mt-3" :disabled="noteBusy" @click="reuseAllTexts">Återanvänd {{ reusableTextCount }} tomma textfält</button>
    <section v-if="extraSuggestions.length" class="border-top mt-3 pt-3" data-testid="bv-extra-notes">
      <h4 class="h6">Tidigare K2-noter</h4>
      <p class="small">Källa: Bolagsverket, {{ reviewSource?.period.slutdatum }}. Kontrollera varje text mot årets faktiska förhållanden. Inga belopp eller befintliga noter skrivs över.</p>
      <div v-for="note in extraSuggestions" :key="note.key" class="border-top py-2">
        <strong>{{ note.label }}</strong>
        <p style="white-space:pre-wrap">{{ note.text }}</p>
        <button v-if="note.applicable" type="button" class="btn btn-outline-primary btn-sm" :disabled="noteBusy" @click="applyExtraNote(note)">Använd nottext</button>
        <p v-else class="small">Befintlig not bevaras eller kan inte matchas entydigt.
          <span v-if="note.existing&&note.existing.trim()!==note.text.trim()" class="text-warning-emphasis">Texten skiljer sig från årets not.</span>
        </p>
      </div>
    </section>
    <section v-if="changes.length||textChanges.length" class="border-top mt-3 pt-3" data-testid="bv-year-changes">
      <h4 class="h6">Förändringar mellan räkenskapsåren</h4>
      <p class="small">Skillnader mellan verifierade värden, eller mot årets ifyllda belopp. Räkenskapsårens längd och avrundning kan påverka jämförelsen.</p>
      <div v-for="item in changes" :key="item.key" class="border-top py-2 small">
        <strong>{{ item.label }}: {{ item.delta }}</strong>
        <div>{{ item.from }}: {{ item.before }} → {{ item.to }}: {{ item.after }}</div>
        <span>{{ item.local?"Jämfört med årets utkast":"Två registrerade rapporter" }}</span>
      </div>
      <details v-for="item in textChanges" :key="item.key" class="border-top py-2 small" data-testid="bv-text-change">
        <summary>{{ item.label }} – ändrad text ({{ item.from }} → {{ item.to }})</summary>
        <p>Registrerad {{ item.from }}:</p><p style="white-space:pre-wrap">{{ item.before }}</p>
        <p>Registrerad {{ item.to }}:</p><p style="white-space:pre-wrap">{{ item.after }}</p>
      </details>
    </section>
  </div>
</template>
