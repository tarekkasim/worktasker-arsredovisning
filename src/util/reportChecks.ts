import Decimal from "decimal.js";
import { type Arsredovisning, reportIdentityProblem } from "@/model/arsredovisning/Arsredovisning.ts";
import { getConfigValue } from "@/util/configUtils.ts";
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

// The K2 presentation contains these totals, but its calculation linkbase
// only defines the dividend subtotal. Handle the ordinary disposition here
// without guessing the treatment of releases from restricted equity.
export function dispositionTotals(report: Arsredovisning) {
  const value = (name: string, parent: string) => amount(
    report.forvaltningsberattelse.find(row =>
      row.taxonomyItemName === "se-gen-base:" + name &&
      row.parentTaxonomyItemName === "se-gen-base:" + parent
    ) as BaseBeloppradComparable | undefined, 0);
  const sum = (values: (Decimal | null)[]) =>
    values.some(v => v !== null) ? values.reduce<Decimal>((n, v) => n.plus(v ?? 0), new Decimal(0)) : null;
  const available = sum(["Overkursfond", "BalanseratResultat", "AretsResultatEgetKapital"]
    .map(name => value(name, "MedelDisponeraAbstract")));
  const extra = value("UtdelningBeslutadExtraBolagsstamma", "UtdelningBeslutadExtraBolagsstammaAbstract");
  const dividend = sum(["ForslagDispositionUtdelningAnnanUtdelning", "ForslagDispositionUtdelningAterbetalningVillkoratAktieagartillskott"]
    .map(name => value(name, "ForslagDispositionUtdelningSpecificationAbstract"))) ??
    value("ForslagDispositionUtdelning", "ForslagDispositionAbstract");
  const restrictedRelease = ["IanspraktagandeReservfond", "IanspraktagandeBundenOverkursfond", "IanspraktagandeUppskrivningsfond"]
    .some(name => value("ForslagDisposition" + name, "ForslagDispositionAbstract")?.isZero() === false);
  const proposed = restrictedRelease ? null : sum([dividend, ...["Fondemission", "AvsattningReservfond", "BalanserasINyRakning"]
    .map(name => value("ForslagDisposition" + name, "ForslagDispositionAbstract"))]);
  return {
    available,
    afterExtra: extra !== null && available !== null ? available.minus(extra) : null,
    proposed,
    extra,
    restrictedRelease,
    enteredAvailable: value("FrittEgetKapital", "Resultatdisposition"),
    enteredAfterExtra: value("FrittEgetKapitalEfterUtdelningBeslutadExtraBolagsstamma", "Resultatdisposition"),
    enteredProposed: value("ForslagDisposition", "Resultatdisposition"),
  };
}

export function reportChecks(report: Arsredovisning, html?: string | null): string[] {
  const issues: string[] = [];
  const testMode = getConfigValue("VITE_WORKTASKER_ORDER_MODE") === "test" || getConfigValue("VITE_IS_CYPRESS") === "true";
  const identityProblem = reportIdentityProblem(report, testMode);
  if (identityProblem) issues.push(identityProblem);
  const activity = report.forvaltningsberattelse.find(row => row.taxonomyItemName.endsWith(":AllmantVerksamheten"));
  if (!activity || !("text" in activity) || typeof activity.text !== "string" || !activity.text.replace(/<[^>]*>/g, "").trim()) {
    issues.push("Fyll i företagets verkliga verksamhet och säte under Förvaltningsberättelse → Verksamheten.");
  }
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
  const d = dispositionTotals(report);
  const checkDispositionSum = (expected: Decimal | null, actual: Decimal | null, label: string) => {
    if (expected !== null && (actual === null || !actual.eq(expected))) {
      issues.push("Resultatdisposition: " + label + " ska vara " + expected.toFixed() + " kr. Kontrollera summan under Förvaltningsberättelse → Resultatdisposition.");
    }
  };
  checkDispositionSum(d.available, d.enteredAvailable, "summa medel till årsstämmans förfogande");
  checkDispositionSum(d.afterExtra, d.enteredAfterExtra, "summa efter efterutdelning");
  checkDispositionSum(d.proposed, d.enteredProposed, "summa föreslagen disposition");
  if (d.available !== null && d.proposed !== null && !d.proposed.eq(d.afterExtra ?? d.available)) {
    issues.push("Resultatdisposition: föreslagen disposition stämmer inte med tillgängliga medel.");
  }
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
