import type { SieOpeningBalance } from "@/util/sieOpeningBalance.ts";
import type { CompanyLookup } from "@/util/companyLookup.ts";
import type { Belopprad } from "@/model/arsredovisning/Belopprad.ts";
import { BeloppFormat } from "@/model/arsredovisning/BeloppFormat.ts";
import type { Faststallelseintyg } from "@/model/arsredovisning/Faststallelseintyg.ts";
import type { Redovisningsinformation } from "@/model/arsredovisning/Redovisningsinformation.ts";
import type { TodoList } from "@/model/todolist/TodoList.ts";

export interface Arsredovisning {
  sieOpeningBalance?: SieOpeningBalance; // Lokalt underlag från originalets #IB 0
  companyLookup?: CompanyLookup; // Källa, organisationsnummer och hämtade förslag
  id?: string; // Unikt ID som sätts när objektet skapas från en mall
  originalOrganisationsnummer?: string; // Identiteten som utkastets innehåll tillhör
  exampleDraft?: boolean; // Exempeldata får inte förväxlas med riktiga företagsuppgifter
  metadata: Metadata;
  foretagsinformation: Foretagsinformation;
  redovisningsinformation: Redovisningsinformation;
  installningar: Installningar;
  faststallelseintyg: Faststallelseintyg;
  verksamhetsarNuvarande: Verksamhetsar;
  verksamhetsarTidigare: Verksamhetsar[];
  forvaltningsberattelse: Belopprad[];
  resultatrakning: Belopprad[];
  balansrakning: Belopprad[];
  noter: Belopprad[];
  gredorState: ArsredovisningGredorState;
}

export interface Metadata {
  taxonomiTyp: "k2";
  taxonomiVersion: "2021-10-31";
}

export interface Foretagsinformation {
  foretagsnamn: string;
  organisationsnummer: string;
  logotyp: Logotyp;
}

export interface Logotyp {
  base64: string | null;
  placering: "vänster" | "höger" | "topp";
}

export interface Installningar {
  flerarsoversiktBeloppFormat: BeloppFormat;
}

export interface Verksamhetsar {
  startdatum: string; // Exempel: "2024-01-01"
  slutdatum: string; // Exempel: "2024-12-31"
}

export interface ArsredovisningGredorState {
  todoList: TodoList;
}

export type BeloppradSectionName = Exclude<
  {
    [K in keyof Arsredovisning]: Arsredovisning[K] extends Belopprad[]
      ? K
      : never;
  }[keyof Arsredovisning],
  undefined
>;

/**
 * Skapar en ny årsredovisning från en mall.
 *
 * @param template - Mallen för årsredovisningen
 * @returns En ny årsredovisning från mallen
 */
export function createArsredovisningFromTemplate(
  template: Arsredovisning,
): Arsredovisning {
  const result = JSON.parse(JSON.stringify(template)); // Deep copy
  result.id = crypto.randomUUID();
  ensureReportIdentity(result);
  return result;
}

/**
 * Uppgraderar ett årsredovisningsobjekt så att det fungerar med den senaste
 * versionen av applikationen. Muterar objektet.
 *
 * @param arsredovisning - Årsredovisningen att uppgradera. Muteras.
 */
export function upgradeArsredovisningObject(
  arsredovisning: Arsredovisning,
): void {
  if (arsredovisning.id == null) {
    arsredovisning.id = crypto.randomUUID();
  }

  ensureReportIdentity(arsredovisning);

  if (arsredovisning.gredorState == null) {
    arsredovisning.gredorState = { todoList: { items: [] } };
  }

  if (arsredovisning.foretagsinformation.logotyp == null) {
    arsredovisning.foretagsinformation.logotyp = {
      base64: null,
      placering: "höger",
    };
  }
}

const exampleOrganisation = "5560021361";
export const normalizedReportOrganisation = (number: string) => number.replace(/-/g, "").trim();

export function isExampleReport(report: Arsredovisning): boolean {
  // Mark older drafts even if their company name/number has already been replaced.
  return report.exampleDraft === true ||
    report.foretagsinformation.foretagsnamn === "Exempelbolaget AB" ||
    report.forvaltningsberattelse.some(row =>
      "text" in row && typeof row.text === "string" &&
      (row.text.includes("Verksamheten har varit att grilla körv.") ||
        row.text.includes("Mängden körv som grillas har ökat från 1st/månad till 2st/månad.")));
}

export function ensureReportIdentity(report: Arsredovisning): void {
  if (isExampleReport(report)) {
    report.exampleDraft = true;
    report.originalOrganisationsnummer = exampleOrganisation;
  } else if (!report.originalOrganisationsnummer) {
    const org = normalizedReportOrganisation(report.foretagsinformation.organisationsnummer);
    if (/^\d{10}$/.test(org)) report.originalOrganisationsnummer = org;
  }
}

export function reportIdentityProblem(report: Arsredovisning, allowUnchangedExample = false): string | null {
  const org = normalizedReportOrganisation(report.foretagsinformation.organisationsnummer);
  const example = isExampleReport(report);
  const original = example ? exampleOrganisation : report.originalOrganisationsnummer;
  if (original && org !== original) {
    return "Organisationsnumret har ändrats från det som utkastet tillhör. Uppgifter och belopp kan tillhöra ett annat företag. Återställ numret eller spara en kopia och skapa en ny årsredovisning. Ingen befintlig uppgift raderas automatiskt.";
  }
  if (example && !allowUnchangedExample) {
    return "Detta är ett exempelutkast med påhittade uppgifter. Skapa en ny årsredovisning för ditt företag innan du betalar eller exporterar.";
  }
  return null;
}
