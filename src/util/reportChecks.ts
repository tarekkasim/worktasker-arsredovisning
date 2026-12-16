import Decimal from "decimal.js";
import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";
import type { BaseBeloppradComparable } from "@/model/arsredovisning/beloppradtyper/BaseBeloppradComparable.ts";

const unfinished = /\[\s*(?:\.\s*\.\s*\.|…)\s*\]/u;
function containsTemplate(value: unknown): boolean {
  if (typeof value === "string") return unfinished.test(value.replace(/<[^>]*>/g, ""));
  if (!value || typeof value !== "object") return false;
  return Object.values(value).some(containsTemplate);
}

function amount(row: BaseBeloppradComparable | undefined, index: number) {
  const raw = index === 0 ? row?.beloppNuvarandeAr : row?.beloppTidigareAr?.[index - 1];
  const value = String(raw ?? "").replace(/\s/g, "").replace(",", ".").replace("−", "-");
  return /^[-+]?\d+(?:\.\d+)?$/.test(value) ? new Decimal(value) : null;
}

export function reportChecks(report: Arsredovisning, html?: string | null): string[] {
  const issues: string[] = [];
  const total = (key: string) => report.balansrakning.find(row =>
    row.taxonomyItemName === "se-gen-base:" + key) as BaseBeloppradComparable | undefined;
  const assets = total("Tillgangar");
  const equity = total("EgetKapitalSkulder");
  // Older years in the multi-year overview need not have balance-sheet columns.
  const comparisons = Math.max(1, assets?.beloppTidigareAr?.length ?? 0, equity?.beloppTidigareAr?.length ?? 0);
  [report.verksamhetsarNuvarande, ...report.verksamhetsarTidigare.slice(0, comparisons)].forEach((year, i) => {
    const date = year.slutdatum || (i ? "jämförelseåret" : "aktuellt år");
    const a = amount(assets, i);
    const b = amount(equity, i);
    if (!a || !b) {
      issues.push("Balansräkningen " + date + " saknar en giltig totalsumma. Kontrollera tillgångar samt eget kapital och skulder.");
    } else if (!a.eq(b)) {
      const fmt = (n: Decimal) => n.toFixed().replace(/\B(?=(\d{3})+(?!\d))/g, " ").replace(".", ",");
      issues.push("Balansräkningen " + date + " stämmer inte. Tillgångar " + fmt(a) +
        " kr, eget kapital och skulder " + fmt(b) + " kr. Differens " + fmt(a.minus(b).abs()) + " kr. Kontrollera bokföringen och rätta underlaget.");
    }
  });
  // A missing result is not the same thing as a confirmed zero result.
  // Only require the current year and the actual comparative column (one year).
  const result = report.resultatrakning.find(row =>
    row.taxonomyItemName === "se-gen-base:AretsResultat") as BaseBeloppradComparable | undefined;
  [report.verksamhetsarNuvarande, ...report.verksamhetsarTidigare.slice(0, 1)].forEach((year, i) => {
    if (amount(result, i) === null) {
      const date = year.slutdatum || (i ? "jämförelseåret" : "aktuellt år");
      issues.push("Resultaträkningen " + date + " saknar ett giltigt årets resultat. Fyll i intäkter och kostnader under Resultaträkning. Om verksamheten saknar intäkter och kostnader, ange uttryckligen 0 i en intäktsrad för det året.");
    }
  });
  const sections: [string, unknown][] = [
    ["Grunduppgifter", [report.foretagsinformation.foretagsnamn, report.redovisningsinformation]],
    ["Förvaltningsberättelse → Verksamheten", report.forvaltningsberattelse.filter(r => r.taxonomyItemName.endsWith(":AllmantVerksamheten"))],
    ["Förvaltningsberättelse", report.forvaltningsberattelse.filter(r => !r.taxonomyItemName.endsWith(":AllmantVerksamheten"))],
    ["Resultaträkning", report.resultatrakning], ["Balansräkning", report.balansrakning], ["Noter", report.noter],
  ];
  const unfinishedSections = sections.filter(([, value]) => containsTemplate(value)).map(([label]) => label);
  if (unfinishedSections.length || (html && unfinished.test(html))) {
    issues.push("Ersätt malltexten [...] med företagets uppgifter i " +
      (unfinishedSections.join(", ") || "de markerade avsnitten i förhandsgranskningen") + ".");
  }
  return issues;
}

export function unchangedTaxResult(report: Arsredovisning): boolean {
  const current = (name: string) => amount(report.resultatrakning.find(row =>
    row.taxonomyItemName === "se-gen-base:" + name) as BaseBeloppradComparable | undefined, 0);
  const before = current("ResultatForeSkatt");
  const after = current("AretsResultat");
  return !!before && before.gt(0) && !!after && before.eq(after);
}
