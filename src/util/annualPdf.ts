import type { Arsredovisning } from "@/model/arsredovisning/Arsredovisning.ts";

const ink = "#102842";
const accent = "#08695F";
const muted = "#465D72";
const line = (width = 491) => ({ canvas: [{ type: "line", x1: 0, y1: 0, x2: width, y2: 0, lineWidth: 0.7, lineColor: "#B7C7D3" }] });

// Read only the visible report, never the hidden XBRL contexts. Keep paragraph
// boundaries and signs, including the minus signs outside ix:nonFraction.
function words(node: Node): string {
  if (node.nodeType === 3) return (node.textContent || "").replace(/\s+/g, " ");
  if (node.nodeType !== 1) return "";
  const e = node as Element;
  if (e.matches("script,style,[hidden],.signature")) return "";
  if (e.matches("br")) return "\n";
  const value = Array.from(e.childNodes, words).join("");
  return e.matches("p,div,li,h1,h2,h3,h4") ? "\n" + value + "\n" : value;
}
const read = (e?: Element | null) => e ? words(e).replace(/ +/g, " ").replace(/ *\n[ \n]*/g, "\n").trim() : "";

function tableContent(table: HTMLTableElement) {
  const rows = Array.from(table.rows).filter(row => read(row));
  if (!rows.length) return [];
  const count = Math.max(...rows.map(r => r.cells.length));
  const hasNote = !!table.querySelector(".not-container");
  const width = count > 4 ? Math.floor(300 / (count - 1)) - 10 : 84;
  const widths = ["*", ...Array.from({ length: count - 1 }, (_, i) => hasNote && !i ? 26 : width)];
  // Give short financial statements more space without expanding long notes.
  const shortStatement = /^(Resultaträkning|Balansräkning)/.test(read(rows[0]?.cells[0])) &&
    rows.length <= 18 && count <= 4 && rows.every(r => read(r).length < 110);
  const padding = shortStatement ? 8 : 4;
  const body = rows.map(row => {
    const cells = Array.from(row.cells);
    const head = row.parentElement?.tagName === "THEAD";
    const single = cells.length === 1;
    const label = read(cells[0]);
    const total = row.classList.contains("summa") || /^(Summa|Årets resultat$|Belopp vid årets utgång)/.test(label);
    const section = single && row.classList.contains("empty-value") && label.length < 110;
    const data: object[] = [];
    cells.forEach((cell, i) => {
      const span = single ? count : Math.min(cell.colSpan, count - data.length - (cells.length - i - 1));
      const text = head && i === 0 && /^(Resultaträkning|Balansräkning)$/.test(label) ? "Post" : read(cell);
      const number = i > 0 && /^[−+\d\s.,–-]+$/.test(text);
      const longest = text.split("\n").reduce((n, v) => Math.max(n, v.length), 1);
      data.push({
        text: number ? text.replace(/ /g, "\u00a0") : text,
        colSpan: span, alignment: i ? "right" : "left",
        fontSize: number ? Math.min(shortStatement ? 11 : 10, (hasNote && i === 1 ? 26 : width) / (longest * 0.56)) : shortStatement ? 11 : head ? 10 : 9.8,
        bold: head || section || total, color: head ? "#ffffff" : ink,
        fillColor: head ? ink : total ? "#E6F3F0" : section ? "#EFF3F7" : null,
      });
      for (let k = 1; k < span; k++) data.push({});
    });
    while (data.length < count) data.push({});
    return data;
  });
  const headerRows = rows.filter(r => r.parentElement?.tagName === "THEAD").length;
  return [{
    margin: [0, 7, 0, 5],
    table: { widths, body, headerRows, keepWithHeaderRows: headerRows && rows.length > headerRows ? 1 : 0,
      dontBreakRows: rows.every(r => read(r).length < 220 && read(r).split("\n").length < 15) && count <= 4 },
    layout: {
      vLineWidth: () => 0, hLineWidth: () => 0.45, hLineColor: () => "#D6DFE7",
      paddingLeft: () => 4, paddingRight: () => 4, paddingTop: () => padding, paddingBottom: () => padding,
    },
  }];
}

export async function makeAnnualPdf(html: string, report: Arsredovisning) {
  const template = document.createElement("template");
  template.innerHTML = html;
  const root = template.content.querySelector(".arsredovisning-content");
  const cover = root?.querySelector(".cover");
  if (!root || !cover || !root.querySelector("table")) throw new Error("Rapporten saknar innehåll");
  // Never silently export an incomplete report if the renderer omits a required statement.
  const headings = Array.from(root.querySelectorAll("table h2"), read);
  for (const required of ["Resultaträkning", "Balansräkning"]) {
    if (!headings.includes(required)) throw new Error(required + " saknas i PDF-underlaget");
  }
  const company = report.foretagsinformation.foretagsnamn;
  const org = report.foretagsinformation.organisationsnummer;
  const year = report.verksamhetsarNuvarande;
  const period = year.startdatum + " – " + year.slutdatum;
  const content: object[] = [];
  const index: object[] = [];
  const logo = cover.querySelector("img")?.getAttribute("src");
  if (logo && /^data:image\/(png|jpeg);base64,/i.test(logo)) content.push({image: logo, fit: [154, 52], margin: [0, 0, 0, 12]});
  content.push(
    {text: "ÅRSREDOVISNING", characterSpacing: 2, color: accent, bold: true, fontSize: 13, margin: [0, 55, 0, 24]},
    {text: company, fontSize: company.length > 50 ? 22 : 30, bold: true, color: ink},
    {text: "Org.nr " + org, fontSize: 12, color: muted, margin: [0, 6, 0, 26]},
    line(),
    {text: "Räkenskapsår", color: muted, margin: [0, 21, 0, 4]},
    {text: period, bold: true, fontSize: 17, margin: [0, 0, 0, 22]},
    ...Array.from(cover.querySelectorAll("p"), p => ({text: read(p), margin: [0, 0, 0, 7]})),
    {text: "Innehåll", bold: true, color: accent, fontSize: 14, margin: [0, 46, 0, 15]},
    {stack: index},
  );
  let next = true;
  for (const section of Array.from(root.children)) {
    if (section === cover) continue;
    if (section.matches(".page-break")) { next = true; continue; }
    if (!read(section)) continue;
    const signatures = section.matches(".signatures-container");
    const title = signatures ? "Underskrifter" : read(section.querySelector("h2, thead tr > :first-child")).split("\n")[0];
    const id = "part" + index.length;
    if (title) {
      index.push({columns: [{text: title, width: "*"}, {pageReference: id, width: 40, alignment: "right", bold: true}], margin: [0, 5, 0, 5]}, line());
      content.push({text: title, id, pageBreak: next ? "before" : undefined, fontSize: 18, bold: true, color: ink, margin: [0, next ? 0 : 20, 0, 9]});
    }
    next = false;
    if (signatures) {
      content.push({text: read(section.querySelector(".ort-datum")), margin: [0, 0, 0, 4]});
      const names = Array.from(section.querySelectorAll(".name"));
      if (!names.length) throw new Error("Underskriftsuppgifter saknas");
      for (const name of names) {
        content.push({unbreakable: true, stack: [{...line(235), margin: [0, 37, 0, 6]}, {text: read(name), lineHeight: 1.24}]});
      }
      continue;
    }
    const add = (e: Element) => {
      if (e.matches("table")) content.push(...tableContent(e as HTMLTableElement));
      else if (e.matches("h2,.page-break")) return;
      else if (e.querySelector("table")) Array.from(e.children).forEach(add);
      else if (read(e)) content.push({text: read(e), margin: [0, 5, 0, 5]});
    };
    add(section);
  }
  const [{default: pdf}, {default: fonts}] = await Promise.all([import("pdfmake/build/pdfmake"), import("pdfmake/build/vfs_fonts")]);
  pdf.addVirtualFileSystem(fonts);
  const blob = await pdf.createPdf({
    info: { title: company + " – Årsredovisning " + period, author: company },
    pageSize: "A4", pageMargins: [52, 72, 52, 65], defaultStyle: { fontSize: 10.5, lineHeight: 1.15, color: ink },
    header: (page: number) => page === 1 ? null : ({
      margin: [52, 29, 52, 0], fontSize: 9, color: muted, stack: [
        { columns: [{ text: company, width: "*" }, { text: "Org.nr " + org, alignment: "right", width: 120 }], margin: [0, 0, 0, 6] }, line()]
    }),
    footer: (page: number, pages: number) => ({
      margin: [52, 13, 52, 0], fontSize: 9, color: muted, stack: [line(),
        { columns: [{ text: "Årsredovisning   /   " + period }, { text: page + " / " + pages, alignment: "right" }], margin: [0, 8, 0, 0] }]
    }),
    content,
  }).getBlob();
  // Validate the generated document before offering it or hashing it for signing.
  const { PDFDocument } = await import("pdf-lib");
  const parsed = await PDFDocument.load(await blob.arrayBuffer());
  if (!parsed.getPageCount()) throw new Error("PDF-filen saknar sidor");
  return blob;
}

export async function downloadAnnualPdf(html: string, report: Arsredovisning, onOriginal?: (blob: Blob) => Promise<void>) {
  const blob = await makeAnnualPdf(html, report);
  if (onOriginal) await onOriginal(blob);
  const clean = report.foretagsinformation.foretagsnamn.replace(/[^\p{L}\p{N}-]+/gu, "_").slice(0, 70);
  const filename = "Årsredovisning_" + clean + "_" + report.verksamhetsarNuvarande.slutdatum.slice(0, 4) + ".pdf";
  const a = document.createElement("a");
  a.href = URL.createObjectURL(blob);
  a.download = filename;
  document.body.appendChild(a);
  a.click();
  a.remove();
  setTimeout(() => URL.revokeObjectURL(a.href), 60000);
  return filename;
}
