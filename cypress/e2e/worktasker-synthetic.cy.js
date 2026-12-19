// Synthetic browser regression; no network requests to Stripe or Bolagsverket.
import { PDFDocument } from "pdf-lib";
import { readSieOpeningBalance, compareOpening } from "../../src/util/sieOpeningBalance.ts";
describe("WorkTasker annual report in a subdirectory", () => {
  it("generates iXBRL and gates export on a simulated verified order", () => {
    const orderId = "a".repeat(32);
    let status = "paid";
    cy.intercept("POST", "/betalning/", (req) => {
      expect(req.body.mode).to.eq("test");
      expect(req.body.report_hash).to.match(/^[a-f0-9]{64}$/);
      expect(req.body.token).to.match(/^[a-f0-9]{64}$/);
      expect(req.body).not.to.have.property("organisationsnummer");
      expect(req.body).not.to.have.property("arsredovisning");
      if (req.body.action === "create") {
        req.reply({ statusCode: 200, body: { status: "paid", order_id: orderId } });
      } else {
        expect(req.body.action).to.eq("status");
        expect(req.body.order_id).to.eq(orderId);
        req.reply({ statusCode: 200, body: {
          status, order_id: orderId, mode: "test", amount: 124875,
          currency: "sek", receipt_url: "https://pay.stripe.com/receipts/synthetic",
        } });
      }
    }).as("syntheticPayment");

    cy.visit("/betalning-preview/", {
      onBeforeLoad(win) {
        win.sessionStorage.setItem("WorkTaskerOrderTestAccess", "synthetic-only");
        cy.stub(win, "confirm").returns(false).as("paymentPrompt");
        cy.stub(win, "alert").as("paymentAlert");
        cy.stub(win, "open").onFirstCall().returns(null).onSecondCall().returns({
          document: {
            open: () => {},
            write: cy.stub().as("printDocument"),
            close: () => {},
          },
        });
        cy.spy(win.URL, "createObjectURL").as("exportBlob");
      },
    });
    cy.contains("button", "Visa exempel", { timeout: 30000 }).click();
    cy.contains("button", "Färdigställ inför årsstämma").click();
    cy.contains("button", "Nästa").click();
    cy.contains("Steg 2/5", { timeout: 30000 }).should("be.visible");
    cy.contains("button", "Nästa", { timeout: 30000 }).should("be.enabled").click();
    cy.contains("PDF och redigerbar kopia ingår i samma köp för 1 248,75 kr inkl. moms.").should("be.visible");
    cy.contains("summary", "Hur öppnar jag kopian igen?").click();
    cy.get("details[open] a").should("have.attr", "href", Cypress.config("baseUrl") + "/betalning-preview/");
    cy.contains("details", "Hämtade filer").should("contain", "Öppna sparad fil").and("contain", "Kopia_Årsredovisning").and("contain", "Utkast_Årsredovisning").and("not.contain", ".gredor");
    cy.contains("summary", "Hur öppnar jag kopian igen?").click();
    cy.contains("button", "Spara som PDF").click();
    cy.contains("dialog", "Öppna testkassan").contains("button", "Avbryt").click();
    cy.contains("PDF-exporten startade inte.").should("be.visible");
    cy.contains("Kopian sparades inte.").should("not.exist");
    cy.contains("button", "Spara redigerbar kopia").click();
    cy.contains("dialog", "Öppna testkassan").contains("button", "Avbryt").click();
    cy.contains("Kopian sparades inte.").should("be.visible");
    cy.contains("button", "Nästa").should("be.disabled");
    cy.get('[aria-label="Close"]').filter(":visible").click();

    cy.contains("button", "Betalning och kvitto").click();
    cy.contains("Ingen bekräftad betalning ännu.").should("be.visible");
    for (const [width, height] of [[320,568],[390,844],[768,1024]]) {
      cy.viewport(width, height);
      cy.get(".payment-panel").should(panel => {
        const el = panel[0];
        const rect = el.getBoundingClientRect();
        expect(rect.left).to.be.at.least(0);
        expect(rect.right).to.be.at.most(width + 1);
        expect(rect.height).to.be.at.most(height);
        expect(el.scrollWidth).to.be.at.most(el.clientWidth + 1);
      });
      cy.contains("button", "Fortsätt till Stripe").scrollIntoView().should("be.visible");
    }
    cy.viewport(1000,660);
    cy.contains("button", "Fortsätt till Stripe").click();
    cy.wait("@syntheticPayment");
    cy.wait("@syntheticPayment");
    cy.get('[role="region"][aria-label="Betalning"]', { timeout: 10000 }).should(($panel) => {
      expect($panel.text()).to.include("Betalningen är verifierad");
    });
    cy.contains("a", "Visa kvitto hos Stripe").should("have.attr", "href", "https://pay.stripe.com/receipts/synthetic");
    cy.get('[aria-label="Stäng"]').filter(":visible").click();

    cy.contains("button", "Färdigställ inför årsstämma").click();
    cy.contains("button", "Nästa").click();
    cy.contains("button", "Nästa", { timeout: 30000 }).should("be.enabled").click();
    cy.contains("button", "Spara redigerbar kopia").click();
    cy.wait("@syntheticPayment");
    cy.get("@exportBlob").should("have.been.called").then((spy) => {
      const file = spy.getCalls().map((call) => call.args[0]).find((blob) => blob.type === "application/json");
      expect(file, "actual final report JSON blob").to.exist;
      return file.text().then((json) => {
        const report = JSON.parse(json);
        expect(report.dataType).to.eq("arsredovisning_fardig");
        expect(report.data).to.have.property("worktaskerState");
        expect(report.data).not.to.have.property("gredorState");
        expect(report.data.foretagsinformation.foretagsnamn).to.be.a("string").and.not.be.empty;
      });
    });
    cy.contains("button", "Nästa").should("be.enabled").click();
    cy.contains("button", "Skriv ut / PDF").click();
    cy.wait("@syntheticPayment");
    cy.get("@paymentAlert").should("have.been.calledWithMatch", /Utskriftsfönstret/);
    cy.contains("button", "Nästa").should("be.disabled");
    cy.contains("button", "Skriv ut / PDF").click();
    cy.wait("@syntheticPayment");
    cy.get("@printDocument").should("have.been.calledWithMatch", /<ix:nonFraction/);
    cy.get("@printDocument").should("have.been.calledWithMatch", /@font-face/);
    cy.contains("PDF-filen är inte elektroniskt signerad").should("exist");
    cy.contains("button", "Ladda ner årsredovisning").click();
    cy.contains("Nedladdningen har startat.", {timeout: 30000}).should("be.visible");
    cy.get("@exportBlob").then(spy => {
      const pdf = spy.getCalls().map(c => c.args[0]).find(f => f.type === "application/pdf");
      expect(pdf.size).to.be.greaterThan(5000);
      return pdf.slice(0, 5).text().then(s => expect(s).to.eq("%PDF-")).then(() =>
        pdf.arrayBuffer()).then(async buffer => {
          const base64 = Cypress.Buffer.from(buffer).toString("base64");
          const parsed = await PDFDocument.load(base64);
          expect(parsed.getPageCount(), "PDF pages").to.be.greaterThan(2);
          return base64;
        });
    }).then(base64 => cy.writeFile("cypress/downloads/worktasker-synthetic-direct.pdf", base64, "base64"));
    cy.contains("button", "Nästa").should("be.enabled").click();
    cy.contains("Steg 5/5").should("be.visible");
    cy.contains("Signera digitalt med BankID").should("be.visible");
    cy.contains("Kostnadsfri signering via TellusTalk").should("not.exist");
    cy.contains("summary", "Så här gör du").should("be.visible");
    cy.get('a[href="https://elektronisksignering.se/signera-flera/"]').should("not.exist");
    cy.contains("a", "Signera själv").should("be.visible");
    cy.contains("a", "Öppna Min eBox").should("be.visible");
    cy.window().should(win => {
      expect(win.sessionStorage.getItem("WorkTaskerFreeSigningV1:/betalning-preview/")).to.match(/^[a-f0-9]{64}$/);
    });
    cy.get('[aria-label="Close"]').filter(":visible").click();
    cy.contains("button", "Färdigställ inför årsstämma").click();
    cy.contains("Steg 5/5", { timeout: 30000 }).should("be.visible");
    cy.contains("a", "Signera själv").then(link => {
      link[0].addEventListener("click", e => e.preventDefault(), { once: true });
    }).click();
    cy.window().then(win => {
      win.dispatchEvent(new Event("blur"));
      win.dispatchEvent(new Event("focus"));
    });
    cy.contains("Välkommen tillbaka!").should("be.visible");
    cy.get('[data-testid="signed-pdf-input"]').selectFile({
      contents: Cypress.Buffer.from("this is not a PDF"), fileName: "fel.pdf", mimeType: "application/pdf"
    }, { force: true });
    cy.contains("Filen ser inte ut som en komplett PDF.").should("be.visible");
    cy.get('[data-testid="signed-pdf-input"]').selectFile("cypress/downloads/worktasker-synthetic-direct.pdf", { force: true });
    cy.contains("PDF mottagen").should("be.visible");
    cy.contains("inte som en verifierad underskrift").should("be.visible");
    cy.contains("Integriteten kunde inte styrkas", {timeout: 30000}).should("be.visible");
    cy.contains("Certifikat och identitet behöver kontrolleras separat").should("be.visible");
    cy.get("#worktasker-manual-signature-check").should("not.be.checked");
    cy.get("#worktasker-manual-signature-check").check();
    cy.contains("WorkTasker har inte verifierat signaturerna automatiskt.").should("be.visible");
    cy.contains("button", "Ta bort fil").click();
    cy.contains("PDF mottagen").should("not.exist");
    cy.contains("a", "Signera själv").should("have.attr", "href", "https://elektronisksignering.se/signera-direkt/");
    cy.contains("a", "Öppna Min eBox").should("have.attr", "href", "https://min.ebox.nu/v2.htm");
    cy.contains("summary", "Bjud in fler").click();
    cy.get(".signing input[type=email]").first().type("qa@example.org");
    cy.get(".signing input[type=url]").type("https://min.ebox.nu.invalid/test");
    cy.get('.signing a[href^="mailto:"]').should("not.exist");
    cy.get(".signing input[type=url]").clear().type("https://min.ebox.nu/v2.htm#fake&qa=1");
    cy.get('.signing a[href^="mailto:"]').should("have.length", 1).then(link => {
      const url = new URL(link.attr("href"));
      expect(url.pathname).to.equal("qa@example.org");
      expect(url.searchParams.get("body")).to.contain("https://min.ebox.nu/v2.htm#fake&qa=1");
    });
    cy.contains("button", "Rensa länk och adresser").click();
    cy.get('.signing a[href^="mailto:"]').should("not.exist");
    cy.contains("summary", "Bjud in fler").click();
    cy.contains("Årsredovisningen är inte inskickad.").should("be.visible");
    cy.get("@printDocument").then((spy) => {
      const html = spy.lastCall.args[0].replace(/<script type="text\/javascript">[\s\S]*?<\/script>\s*$/i, "");
      cy.writeFile("cypress/downloads/worktasker-synthetic-report.html", html);
    });
    // A cached signing stage must not survive revocation of the server entitlement.
    cy.get('[aria-label="Close"]').filter(":visible").click();
    cy.then(() => { status = "revoked"; });
    cy.contains("button", "Färdigställ inför årsstämma").click();
    cy.contains("Betalningen är inte verifierad. Kontrollera status under Betalning och kvitto.").should("be.visible");
    cy.contains("Steg 1/5").should("be.visible");
    cy.contains("Steg 5/5").should("not.exist");
    cy.get('[aria-label="Close"]').filter(":visible").click();
    cy.contains("button", "Betalning och kvitto").click();
    cy.wait("@syntheticPayment");
    cy.contains("Betalningen har återkallats.").should("be.visible");
    cy.get('[aria-label="Stäng"]').filter(":visible").click();
    cy.contains("button", "Färdigställ inför årsstämma").click();
    cy.contains("button", "Nästa").click();
    cy.contains("button", "Nästa", { timeout: 30000 }).should("be.enabled").click();
    cy.contains("button", "Spara redigerbar kopia").click();
    cy.wait("@syntheticPayment");
    cy.get("@paymentAlert").should("have.been.calledWithMatch", /Betalningen har återkallats/);
    cy.contains("button", "Nästa").should("be.disabled");
  });
});

// Synthetic browser regression; no network requests to Stripe or Bolagsverket.
describe("New customer SIE import through paid export", () => {
  it("generates iXBRL and gates export on a simulated verified order", () => {
    const orderId = "a".repeat(32);
    let status = "paid";
    cy.intercept("POST", "/betalning/", (req) => {
      expect(req.body.mode).to.eq("test");
      expect(req.body.report_hash).to.match(/^[a-f0-9]{64}$/);
      expect(req.body.token).to.match(/^[a-f0-9]{64}$/);
      expect(req.body).not.to.have.property("organisationsnummer");
      expect(req.body).not.to.have.property("arsredovisning");
      if (req.body.action === "create") {
        req.reply({ statusCode: 200, body: { status: "paid", order_id: orderId } });
      } else {
        expect(req.body.action).to.eq("status");
        expect(req.body.order_id).to.eq(orderId);
        req.reply({ statusCode: 200, body: {
          status, order_id: orderId, mode: "test", amount: 124875,
          currency: "sek", receipt_url: "https://pay.stripe.com/receipts/synthetic",
        } });
      }
    }).as("syntheticPayment");

    cy.intercept("POST", "/betalning-preview/scb-lookup/history.php", {documents:[]});
    cy.visit("/betalning-preview/", {
      onBeforeLoad(win) {
        win.sessionStorage.setItem("WorkTaskerOrderTestAccess", "synthetic-only");
        cy.stub(win, "confirm").returns(false).as("paymentPrompt");
        cy.stub(win, "alert").as("paymentAlert");
        cy.stub(win, "open").onFirstCall().returns(null).onSecondCall().returns({
          document: {
            open: () => {},
            write: cy.stub().as("printDocument"),
            close: () => {},
          },
        });
        cy.spy(win.URL, "createObjectURL").as("exportBlob");
      },
    });
    cy.viewport(390, 844);
    cy.get(".welcome-shell", { timeout: 30000 }).should("be.visible").should(el => {
      expect(el[0].scrollWidth).to.be.at.most(el[0].clientWidth + 1);
    });
    cy.get(".welcome-brand").should("have.attr","href","./#/");
    cy.contains("button", "Skapa årsredovisning", { timeout: 30000 }).click();
    cy.get(".modal.show").should("be.visible");
    cy.wait(600);
    const sie = "#FLAGGA 0\n#PROGRAM \"WorkTasker QA\" 1\n#FORMAT PC8\n#GEN 20261215\n#SIETYP 1\n#FNAMN \"Syntetisk Testkund AB\"\n#ORGNR 556000-0001\n#RAR 0 20250101 20251231\n#RAR -1 20240101 20241231\n#KONTO 1930 \"Bank\"\n#KONTO 2081 \"Aktiekapital\"\n#KONTO 2099 \"Resultat\"\n#KONTO 3010 \"Sales\"\n#KONTO 5010 \"Rent\"\n#KONTO 8999 \"Resultat\"\n#IB 0 1930 25000\n#IB 0 2081 -25000\n#UB 0 1930 105000\n#UB 0 2081 -25000\n#UB 0 2099 -80000\n#RES 0 3010 -120000\n#RES 0 5010 40000\n#RES 0 8999 80000\n";
    cy.writeFile("cypress/downloads/worktasker-synthetic-report.se", sie);
    cy.get('[data-testid="new-arsredovisning-sie-file-input"]').selectFile({
      contents: Cypress.Buffer.from(sie), fileName: "syntetisk.se", mimeType: "text/plain"
    }, { action: "drag-drop" });
    cy.contains("h5", "Organisationsnummer", {timeout: 20000}).should("exist");
    cy.get("body").then(body => {
      if (body.find("button:contains('OK'):visible").length) cy.contains("button", /^OK$/).click();
    });
    cy.contains(".modal.show button", /^Skapa$/).should("be.enabled").click();
    cy.get(".modal.show").should("not.exist");
    cy.get("a.worktasker-brand").should("have.attr","href","./#/");
    for (const width of [390, 1055, 1280]) {
      cy.viewport(width,844);
      cy.document().should(doc => expect(doc.documentElement.scrollWidth).to.be.at.most(width + 1));
      cy.get('[data-testid="show-finalize-wizard-button"]').should(el => {
        expect(el[0].getBoundingClientRect().right).to.be.at.most(width + 1);
      });
    }
    cy.viewport(390,844);
    cy.contains("button", "Visa rapport").click();
    cy.get("#renderer").should("be.visible");
    cy.contains("button", "Redigera").click();
    cy.contains("button", "Startsida").click();
    cy.contains("button", "Fortsätt med min årsredovisning").click();
    cy.get("#organisationsnummer").should("have.value","556000-0001");
    cy.get("#foretagsnamn").then(el => { if (!el.is(":visible")) cy.contains("button", "Företagsinformation").click(); });
    cy.get("#foretagsnamn").type("Syntetisk Testkund AB");
    cy.contains("a", "Underskrifter").click();
    cy.get("#undertecknandeOrt").then(el => { if (!el.is(":visible")) cy.contains("button", "Ort och datum").click(); });
    cy.get("#tilltalsnamn0").then(el => { if (!el.is(":visible")) cy.contains("button", "Underskrifter").click(); });
    cy.get("#undertecknandeOrt").type("Uppsala");
    cy.get("#tilltalsnamn0").type("Test");
    cy.get("#efternamn0").type("Exempel");
    cy.get("#roll0").type("Styrelseledamot");
    cy.get("#datum0").focus().blur();
    cy.contains("button", "Färdigställ inför årsstämma").click();
    cy.contains("Kontrollera årets skatt").should("be.visible");
    cy.contains("button", "Nästa").click();
    cy.contains("Fyll i företagets verkliga verksamhet och säte", {timeout: 30000}).should("be.visible");
    cy.contains("button", "Nästa").should("be.disabled");
    cy.get('[aria-label="Close"]').filter(":visible").click();
    cy.contains("button", "Betalning och kvitto").click();
    cy.contains("Rätta uppgifterna", {matchCase:false}).should("be.visible");
    cy.contains("button", "Fortsätt till Stripe").should("not.exist");
    cy.get('[aria-label="Stäng"]').filter(":visible").click();
    cy.contains("a", "Förvaltningsberättelse").click();
    cy.get("textarea").first().then(el => { if (!el.is(":visible")) cy.contains("button", /^Verksamheten$/).click(); });
    cy.get("textarea").first().clear().type("Företaget bedriver IT-konsultverksamhet. Bolaget har sitt säte i Uppsala kommun.").blur();
    cy.contains("button", "Färdigställ inför årsstämma").click();
    cy.contains("button", "Nästa").click();
    cy.contains("Steg 2/5", { timeout: 30000 }).should("be.visible");
    cy.contains("button", "Nästa", { timeout: 30000 }).should("be.enabled").click();
    cy.contains("button", "Spara som PDF").click();
    cy.contains("dialog", "Öppna testkassan").contains("button", "Avbryt").click();
    cy.contains("PDF-exporten startade inte.").should("be.visible");
    cy.contains("Kopian sparades inte.").should("not.exist");
    cy.contains("button", "Spara redigerbar kopia").click();
    cy.contains("dialog", "Öppna testkassan").contains("button", "Avbryt").click();
    cy.contains("Kopian sparades inte.").should("be.visible");
    cy.contains("button", "Nästa").should("be.disabled");
    cy.get('[aria-label="Close"]').filter(":visible").click();

    cy.contains("button", "Betalning och kvitto").click();
    cy.contains("Ingen bekräftad betalning ännu.").should("be.visible");
    cy.contains("button", "Fortsätt till Stripe").click();
    cy.wait("@syntheticPayment");
    cy.wait("@syntheticPayment");
    cy.get('[role="region"][aria-label="Betalning"]', { timeout: 10000 }).should(($panel) => {
      expect($panel.text()).to.include("Betalningen är verifierad");
    });
    cy.contains("a", "Visa kvitto hos Stripe").should("have.attr", "href", "https://pay.stripe.com/receipts/synthetic");
    cy.get('[aria-label="Stäng"]').filter(":visible").click();

    cy.contains("button", "Färdigställ inför årsstämma").click();
    cy.contains("button", "Nästa").click();
    cy.contains("button", "Nästa", { timeout: 30000 }).should("be.enabled").click();
    cy.contains("button", "Spara redigerbar kopia").click();
    cy.wait("@syntheticPayment");
    cy.get("@exportBlob").should("have.been.called").then((spy) => {
      const file = spy.getCalls().map((call) => call.args[0]).find((blob) => blob.type === "application/json");
      expect(file, "actual final report JSON blob").to.exist;
      return file.text().then((json) => {
        const report = JSON.parse(json);
        expect(report.dataType).to.eq("arsredovisning_fardig");
        expect(report.data).to.have.property("worktaskerState");
        expect(report.data).not.to.have.property("gredorState");
        expect(report.data.foretagsinformation.foretagsnamn).to.be.a("string").and.not.be.empty;
      });
    });
    cy.contains("button", "Nästa").should("be.enabled").click();
    cy.contains("button", "Skriv ut / PDF").click();
    cy.wait("@syntheticPayment");
    cy.get("@paymentAlert").should("have.been.calledWithMatch", /Utskriftsfönstret/);
    cy.contains("button", "Nästa").should("be.disabled");
    cy.contains("button", "Skriv ut / PDF").click();
    cy.wait("@syntheticPayment");
    cy.get("@printDocument").should("have.been.calledWithMatch", /<ix:nonFraction/);
    cy.get("@printDocument").should("have.been.calledWithMatch", /@font-face/);
    cy.contains("PDF-filen är inte elektroniskt signerad").should("exist");
    cy.contains("button", "Ladda ner årsredovisning").click();
    cy.contains("Nedladdningen har startat.", {timeout: 30000}).should("be.visible");
    cy.get("@exportBlob").then(spy => {
      const pdf = spy.getCalls().map(c => c.args[0]).find(f => f.type === "application/pdf");
      expect(pdf.size).to.be.greaterThan(5000);
      return pdf.slice(0, 5).text().then(s => expect(s).to.eq("%PDF-"));
    });
    cy.contains("button", "Nästa").should("be.enabled").click();
    cy.contains("Steg 5/5").should("be.visible");
    cy.contains("a", "Signera själv").should("have.attr", "href", "https://elektronisksignering.se/signera-direkt/");
    cy.contains("a", "Öppna Min eBox").should("have.attr", "href", "https://min.ebox.nu/v2.htm");
    cy.contains("Årsredovisningen är inte inskickad.").should("be.visible");
    cy.get("@printDocument").then((spy) => {
      const html = spy.lastCall.args[0].replace(/<script type="text\/javascript">[\s\S]*?<\/script>\s*$/i, "");
      const plain = new DOMParser().parseFromString(html, "text/html").body.textContent.replace(/\s/g,"");
      for (const value of ["SyntetiskTestkundAB","120000","105000","80000","40000"]) expect(plain.includes(value),value).to.eq(true);
      cy.writeFile("cypress/downloads/worktasker-synthetic-report.html", html);
    });
    cy.contains("button", "Klar").click();
    cy.then(() => { status = "revoked"; });
    cy.contains("button", "Betalning och kvitto").click();
    cy.wait("@syntheticPayment");
    cy.contains("Betalningen har återkallats.").should("be.visible");
    cy.get('[aria-label="Stäng"]').filter(":visible").click();
    cy.contains("button", "Färdigställ inför årsstämma").click();
    cy.contains("button", "Nästa").click();
    cy.contains("button", "Nästa", { timeout: 30000 }).should("be.enabled").click();
    cy.contains("button", "Spara redigerbar kopia").click();
    cy.wait("@syntheticPayment");
    cy.get("@paymentAlert").should("have.been.calledWithMatch", /Betalningen har återkallats/);
    cy.contains("button", "Nästa").should("be.disabled");
  });
});

describe("WorkTasker landing page", () => {
  it("opens the editor from the pricing design on mobile and desktop", () => {
    for (const width of [390, 1280]) {
      cy.viewport(width, 844);
      cy.visit("/betalning-preview/landing.html#/");
      cy.contains("h1", "Skapa ditt aktiebolags").should("be.visible");
      cy.contains("h2", "Så skapar du din årsredovisning").should("be.visible");
      cy.contains("label", "Välj ditt företag").should("be.visible");
      cy.document().then(doc => expect(doc.documentElement.scrollWidth).to.be.at.most(width + 1));
      cy.get('label[for="st1"]').click();
      cy.contains(".sheet","Rörelseresultat").should("be.visible");
      cy.get('label[for="st2"]').click();
      cy.contains(".sheet","Klar för granskning").should("be.visible");
      cy.contains("summary","Måste jag ha en SIE-fil").click();
      cy.contains("details","Måste jag ha en SIE-fil").find("p").should("be.visible");
      cy.get("header").scrollIntoView();
      cy.contains("a", "Skapa årsredovisning").click();
      cy.location("pathname").should("eq", "/betalning-preview/verktyg.html");
      cy.contains("button", "Skapa årsredovisning", { timeout: 30000 }).should("be.visible");
      cy.contains("button","Skapa årsredovisning").click();
      cy.contains("button","Fyll i själv").click();
      cy.contains("h5","Organisationsnummer").should("be.visible");
      cy.get(".modal.show .modal-body").should(el => {
        expect(el[0].scrollWidth).to.be.at.most(el[0].clientWidth + 1);
      });
      cy.contains("button","Tillbaka").click();
      cy.get('.modal.show [data-testid="new-arsredovisning-sie-file-input"]').contains("button", "Välj fil").scrollIntoView().should("be.visible");
      cy.get(".modal.show .btn-close").click();
      cy.get(".modal.show").should("not.exist");
      cy.get(".welcome-brand").click();
      cy.location("pathname").should("eq","/betalning-preview/");
    }
  });
});

describe("Manual report with no business activity", () => {
  it("blocks missing income statement, permits a confirmed zero result in both years", () => {
    cy.visit("/betalning-preview/", { onBeforeLoad(win) {
      win.sessionStorage.setItem("WorkTaskerOrderTestAccess", "synthetic-only");
    }});
    cy.contains("button", "Skapa årsredovisning", { timeout: 30000 }).click();
    cy.contains("button", "Fyll i själv").click();
    cy.get('[data-testid="new-arsredovisning-modal-orgnr"] input, input[data-testid="new-arsredovisning-modal-orgnr"]').first().type("556000-0019");
    cy.contains(".modal.show button", /^Skapa$/).should("be.enabled").click();
    cy.contains("button", "Betalning och kvitto").click();
    cy.get(".payment-panel [role=alert]").should("contain", "Resultaträkningen 2025-12-31 saknar ett giltigt årets resultat")
      .and("contain", "Resultaträkningen 2024-12-31 saknar ett giltigt årets resultat");
    cy.contains("button", "Fortsätt till Stripe").should("not.exist");
    cy.get('[aria-label="Stäng"]').filter(":visible").click();
    cy.contains("a", /^Resultaträkning$/).click();
    cy.get('[data-testid^="edit-se-gen-base:Nettoomsattning-"][data-testid$="-current-year"]').first()
      .then(el => { if (!el.is(":visible")) cy.contains("button", /^Resultaträkning$/).click(); });
    cy.get('[data-testid^="edit-se-gen-base:Nettoomsattning-"][data-testid$="-current-year"]').filter(":visible").first().type("0");
    cy.get('[data-testid^="edit-se-gen-base:Nettoomsattning-"][data-testid$="-previous-year-1"]').filter(":visible").first().type("0");
    cy.get('[data-testid^="edit-se-gen-base:AretsResultat-"][data-testid$="-current-year"]').first().should("have.value", "0");
    cy.get('[data-testid^="edit-se-gen-base:AretsResultat-"][data-testid$="-previous-year-1"]').first().should("have.value", "0");
    cy.contains("button", "Betalning och kvitto").click();
    cy.get(".payment-panel [role=alert]").should("not.contain", "saknar ett giltigt årets resultat");
    cy.get('[aria-label="Stäng"]').filter(":visible").click();
    cy.get(".arsredovisning-content table").contains("h2", "Resultaträkning").should("exist");
  });
});

describe("SCB company lookup", () => {
  it("uses only the selected organization number and fills the company name", () => {
    cy.intercept("POST", "/betalning-preview/scb-lookup/company.php", {statusCode:503,body:{}});
    cy.intercept("POST", "/betalning-preview/scb-lookup/", req => {
      expect(req.body).to.deep.equal({orgnr:"5560000001"});
      req.reply({statusCode:200, body:{namn:"SCB Syntetisk Testkund AB"}});
    }).as("scbLookup");
    cy.visit("/betalning-preview/");
    cy.contains("button","Skapa årsredovisning",{timeout:30000}).click();
    cy.contains("button","Fyll i själv").click();
    cy.get('[data-testid="new-arsredovisning-modal-orgnr"] input, input[data-testid="new-arsredovisning-modal-orgnr"]').first().type("556000-0001");
    cy.contains(".modal.show button","Hämta företagsuppgifter").should("be.enabled").click();
    cy.wait("@scbLookup");
    cy.contains("Företagsnamn hämtat från SCB").should("be.visible");
    cy.contains("SCB Syntetisk Testkund AB").should("be.visible");
    cy.contains(".modal.show button",/^Skapa$/).click();
    cy.get("#foretagsnamn").should("have.value","SCB Syntetisk Testkund AB");
  });
});


describe("SCB lookup in existing company information", () => {
  it("validates the organization number, preserves existing names until approved, and handles lookup failure", () => {
    let code = 200;
    cy.intercept("POST", "/betalning-preview/scb-lookup/company.php", {statusCode:503,body:{}});
    cy.intercept("POST", "/betalning-preview/scb-lookup/", req => {
      expect(req.body).to.deep.equal({orgnr:"5560000001"});
      req.reply({statusCode:code, body:code === 200 ? {namn:"SCB Syntetisk Testkund AB"} : {}});
    }).as("editScbLookup");
    cy.visit("/betalning-preview/");
    cy.contains("button", "Visa exempel", {timeout:30000}).click();
    cy.contains("a", /^Grunduppgifter$/).click();
    cy.get("#foretagsnamn").then(el => {
      if (!el.is(":visible")) cy.contains("button", "Företagsinformation").click();
    });
    cy.get("#foretagsnamn").clear().type("Befintligt företagsnamn AB");
    cy.get("#organisationsnummer").clear().type("556000-0002");
    cy.get('[data-testid="edit-scb-lookup"]').should("be.disabled");
    cy.get("#organisationsnummer").clear().type("556000-0001");
    cy.get('[data-testid="edit-scb-lookup"]').should("be.enabled").click();
    cy.wait("@editScbLookup");
    cy.contains("Företagsnamn hämtat från SCB").should("be.visible");
    cy.get("#foretagsnamn").should("have.value","Befintligt företagsnamn AB");
    cy.contains("button","Använd företagsnamnet från SCB").click();
    cy.get("#foretagsnamn").should("have.value","SCB Syntetisk Testkund AB");
    cy.get("#foretagsnamn").clear();
    cy.get('[data-testid="edit-scb-lookup"]').click();
    cy.wait("@editScbLookup");
    cy.get("#foretagsnamn").should("have.value","SCB Syntetisk Testkund AB");
    cy.then(() => { code = 404; });
    cy.get('[data-testid="edit-scb-lookup"]').click();
    cy.wait("@editScbLookup");
    cy.contains("Företaget hittades inte hos SCB").should("be.visible");
    cy.get("#foretagsnamn").should("have.value","SCB Syntetisk Testkund AB");
  });
});

describe("Published signing wizard lifecycle", () => {
  it("opens a fresh report after load, closes and reopens without losing the app", () => {
    cy.visit("/betalning-preview/");
    cy.contains("button", "Visa exempel", {timeout:30000}).click();
    cy.get("#renderer").contains("Exempelbolaget AB", {timeout:30000}).should("exist");
    for (let i=0; i<3; i++) {
      cy.contains("button", "Färdigställ inför årsstämma").click();
      cy.contains("Steg 1/5", {timeout:30000}).should("be.visible");
      cy.contains("button", "Nästa").should("be.enabled").click();
      cy.contains("Steg 2/5", {timeout:30000}).should("be.visible");
      cy.contains("button", "Tillbaka").click();
      cy.contains("Steg 1/5", {timeout:30000}).should("be.visible");
      cy.get('[aria-label="Close"]').filter(":visible").click();
      cy.get(".modal.show").should("not.exist");
      cy.get("#app").contains("Färdigställ inför årsstämma").should("be.visible");
    }
  });
});


describe("Manual result disposition", () => {
  it("calculates ordinary totals from entered figures and reports a mismatch", () => {
    cy.intercept("POST", "**/scb-lookup/**", { statusCode: 404, body: {} });
    cy.visit("/betalning-preview/");
    cy.contains("button", "Skapa årsredovisning", { timeout: 30000 }).click();
    cy.contains("button", "Fyll i själv").click();
    cy.get('[data-testid="new-arsredovisning-modal-orgnr"] input, input[data-testid="new-arsredovisning-modal-orgnr"]').first().type("556000-0019");
    cy.contains(".modal.show button", /^Skapa$/).should("be.enabled").click();
    cy.contains("a", /^Förvaltningsberättelse$/).click();
    cy.contains("button", /^Resultatdisposition$/).click();
    const disposition = "#forvaltningsberattelse-accordion-se-gen-base\\:Resultatdisposition";
    const field = name => cy.get(disposition).find('[data-testid^="edit-se-gen-base:' + name + '-"][data-testid$="-current-year"]').filter(":visible").first();
    field("AretsResultatEgetKapital").clear().type("79400");
    field("ForslagDispositionBalanserasINyRakning").clear().type("79400");
    cy.contains("button", "Beräkna summor").click();
    field("FrittEgetKapital").should("have.value", "79400");
    field("ForslagDisposition").should("have.value", "79400");
    field("ForslagDispositionBalanserasINyRakning").clear().type("79000");
    cy.contains("button", "Betalning och kvitto").click();
    cy.get(".payment-panel [role=alert]").should("contain", "Resultatdisposition: summa föreslagen disposition");
  });
});


describe("Payment bypass regression – fail closed", () => {
  it("does not trust success URL, pending order, wrong amount or mode, server failure or revoked payment", () => {
    const orderId = "b".repeat(32);
    let response = { status: "pending", order_id: orderId, mode: "test", amount: 124875, currency: "sek" };
    let httpStatus = 200;
    cy.intercept("POST", "/betalning/", req => {
      if (req.body.action === "create") {
        // Even a create response claiming success must not unlock without status.
        req.reply({ statusCode: 200, body: { status: "paid", order_id: orderId } });
      } else {
        expect(req.body.action).to.eq("status");
        req.reply({ statusCode: httpStatus, body: response });
      }
    }).as("gateStatus");
    // Start with a synthetic report, then simulate the return that skips the welcome screen.
    cy.visit("/betalning-preview/");
    cy.contains("button", "Visa exempel", {timeout: 30000}).click();
    cy.window().should(win => {
      expect(win.localStorage.getItem("WorkTaskerStage:AppAutosaveArsredovisning")).to.contain("Exempelbolaget AB");
    });
    cy.visit("/betalning-preview/?worktasker_payment=success#/", {
      onBeforeLoad(win) {
        win.sessionStorage.setItem("WorkTaskerOrderTestAccess", "synthetic-only");
        cy.stub(win, "alert").as("gateAlert");
        cy.spy(win.URL, "createObjectURL").as("gateBlob");
      }
    });
    cy.contains("Ingen bekräftad betalning ännu.", {timeout: 30000}).should("be.visible");
    cy.contains("Betalningen är verifierad").should("not.exist");
    cy.contains("button", "Fortsätt till Stripe").click();
    cy.wait("@gateStatus");
    cy.wait("@gateStatus");
    cy.contains("Ingen betalning har bekräftats.").should("be.visible");
    cy.get('[aria-label="Stäng"]').filter(":visible").click();
    cy.contains("button", "Färdigställ inför årsstämma").click();
    cy.contains("button", "Nästa").click();
    cy.contains("button", "Nästa", { timeout: 30000 }).should("be.enabled").click();
    cy.contains("button", "Spara som PDF").click();
    cy.contains("dialog", "Öppna testkassan").contains("button", "Avbryt").click();
    cy.contains("PDF-exporten startade inte.").should("be.visible");
    cy.contains("button", "Nästa").should("be.disabled");

    for (const invalid of [
      { amount: 1 },
      { mode: "live" },
      { order_id: "c".repeat(32) },
      { currency: "usd" },
    ]) {
      cy.then(() => { response = { status: "paid", order_id: orderId, mode: "test", amount: 124875, currency: "sek", ...invalid }; });
      cy.contains("button", "Spara redigerbar kopia").click();
      cy.contains("dialog", "Betalningen kunde inte verifieras.").contains("button", "Stäng").click();
      cy.contains("Kopian sparades inte.").should("be.visible");
      cy.contains("button", "Nästa").should("be.disabled");
    }
    cy.then(() => { httpStatus = 503; });
    cy.contains("button", "Spara som PDF").click();
    cy.contains("dialog", /HTTP 503/).contains("button", "Stäng").click();
    cy.contains("PDF-exporten startade inte.").should("be.visible");
    cy.contains("button", "Nästa").should("be.disabled");
    cy.then(() => { httpStatus = 200; response = { status: "revoked", order_id: orderId, mode: "test", amount: 124875, currency: "sek" }; });
    cy.contains("button", "Spara redigerbar kopia").click();
    cy.get("@gateAlert").should("have.been.calledWithMatch", /Betalningen har återkallats/);
    cy.contains("button", "Nästa").should("be.disabled");
    cy.get("@gateBlob").then(spy => {
      expect(spy.getCalls().filter(c => ["application/pdf", "application/json", "text/html"].includes(c.args[0]?.type)), "no paid report emitted").to.have.length(0);
    });
  });
});


describe("Launch pricing matches checkout configuration", () => {
  for (const path of ["/betalning-preview/priser/", "/betalning-preview/landing.html"]) {
    it("shows the paid export price at " + path, () => {
      cy.visit(path);
      cy.get("#price-amount").should("have.text", "999 kr");
      cy.get("#price-details").should("contain", "1 248,75 kr inklusive moms");
      cy.get("#price-intro").should("contain", "Betala först");
    });
    it("shows free export only when configured at " + path, () => {
      cy.intercept({ method: "GET", pathname: "/betalning-preview/config.js", query: { wt_price: /\d+/ } }, { statusCode: 200, headers: { "content-type": "application/javascript" }, body: 'window.config = { VITE_WORKTASKER_PAID_EXPORT: "false" };' });
      cy.visit(path);
      cy.get("#price-amount").should("have.text", "0 kr");
      cy.get("#price-intro").should("contain", "inklusive PDF");
    });
  }
});

describe("Bolagsverket annual report history", () => {
  it("automatically lists available reports, preserves current fields and clears stale results", () => {
    let code=200;
    cy.intercept("POST","/betalning-preview/scb-lookup/history.php",req=>{
      expect(req.body).to.deep.equal({orgnr:"5560000001",action:"list"});
      req.reply({statusCode:code,body:code===200?{documents:[
        {id:"test-annual-report",periodEnd:"2025-12-31",registered:"2026-04-04",format:"application/zip"}
      ]}:{}});
    }).as("bvHistory");
    cy.visit("/betalning-preview/");
    cy.contains("button","Skapa årsredovisning",{timeout:30000}).click();
    cy.contains("button","Fyll i själv").click();
    cy.get('[data-testid="new-arsredovisning-modal-orgnr"] input, input[data-testid="new-arsredovisning-modal-orgnr"]').first().type("556000-0001");
    cy.contains(".modal.show button",/^Skapa$/).click();
    cy.contains("a",/^Grunduppgifter$/).click();
    cy.get("#foretagsnamn").then(el=>{
      if(!el.is(":visible"))cy.contains("button","Företagsinformation").click();
    });
    cy.get("#foretagsnamn").clear().type("Befintligt AB");
    cy.wait("@bvHistory");
    cy.get("#organisationsnummer").clear().type("556000-0002");
    cy.get('[data-testid="bv-history-list"]').should("be.disabled");
    cy.get("#organisationsnummer").clear().type("556000-0001");
    cy.wait("@bvHistory");
    cy.get('[data-testid="bv-history-list"]').should("be.enabled");
    cy.get('[data-testid="bv-history"]').should("contain","2025-12-31").and("contain","2026-04-04");
    cy.get("#foretagsnamn").should("have.value","Befintligt AB");
    cy.get("#organisationsnummer").clear().type("556000-0019");
    cy.get('[data-testid="bv-history"]').should("not.contain","2025-12-31");
    cy.get("#organisationsnummer").clear().type("556000-0001");
    cy.then(()=>{code=429;});
    cy.wait("@bvHistory");
    cy.get('[data-testid="bv-history"]').should("contain","Försök igen om en minut");
    cy.get("#foretagsnamn").should("have.value","Befintligt AB");
  });
});

describe("Bolagsverket reviewed comparison values", () => {
  it("only fills explicitly selected empty prior-year fields and preserves conflicts", () => {
    cy.intercept("POST","/betalning-preview/scb-lookup/history.php",req=>{
      expect(req.body.orgnr).to.eq("5560000001");
      if(req.body.action==="list")req.reply({statusCode:200,body:{documents:[
        {id:"test-2024",periodEnd:"2024-12-31",registered:"2025-04-04",format:"application/zip"}
      ]}});
      else {
        expect(req.body).to.deep.equal({orgnr:"5560000001",action:"compare",id:"test-2024",start:"2024-01-01",end:"2024-12-31",currency:"SEK"});
        req.reply({statusCode:200,body:{orgnr:"5560000001",start:"2024-01-01",end:"2024-12-31",currency:"SEK",
          documentId:"test-2024",registered:"2025-04-04",values:{Nettoomsattning:"12345",ResultatEfterFinansiellaPoster:"98765",Soliditet:"45.25"},checks:{Tillgangar:"100000"},texts:{AllmantVerksamheten:"IT-konsultverksamhet i Uppsala.",RedovisningsVarderingsprinciper:"Tidigare K2-principer."}}});
      }
    }).as("comparison");
    cy.visit("/betalning-preview/");
    cy.contains("button","Skapa årsredovisning",{timeout:30000}).click();
    cy.contains("button","Fyll i själv").click();
    cy.get('[data-testid="new-arsredovisning-modal-orgnr"] input, input[data-testid="new-arsredovisning-modal-orgnr"]').first().type("556000-0001");
    cy.contains(".modal.show button",/^Skapa$/).click();
    cy.contains("a",/^Förvaltningsberättelse$/).click();
    cy.get('[data-testid="bv-comparison"]').then(el=>{
      if(!el.is(":visible"))cy.contains("button","Flerårsöversikt").click();
    });
    const sales='[data-testid^="edit-se-gen-base:Nettoomsattning"][data-testid$="previous-year-1"]';
    const currentSales='[data-testid^="edit-se-gen-base:Nettoomsattning"][data-testid$="current-year"]';
    const profit='[data-testid^="edit-se-gen-base:ResultatEfterFinansiellaPoster"][data-testid$="previous-year-1"]';
    cy.get(sales).filter(":visible").clear();
    cy.get(currentSales).filter(":visible").invoke("val").as("currentSales");
    cy.get(profit).filter(":visible").clear().type("20000").invoke("val").as("priorProfit");
    const solidity='[data-testid^="edit-se-gen-base:Soliditet"][data-testid$="previous-year-1"]';
    cy.get(solidity).filter(":visible").clear().type("50");
    cy.contains("button","Hämta förslag från Bolagsverket").click();
    cy.wait("@comparison");
    cy.contains("button","Granska nyckeltal").click();
    cy.wait("@comparison");
    cy.get('[data-testid="bv-comparison-preview"]').should("contain","Avviker").and("contain","Registrerad rapport");
    cy.get(sales).filter(":visible").should("have.value","");
    cy.contains("button","För in valda värden").should("be.disabled");
    cy.get('[data-testid="bv-comparison-preview"] input[type="checkbox"]').should("have.length",1).check();
    cy.contains("button","För in valda värden").click();
    cy.get(sales).filter(":visible").should("have.value","12345");
    cy.get("@currentSales").then(value=>cy.get(currentSales).filter(":visible").should("have.value",value));
    cy.get("@priorProfit").then(value=>cy.get(profit).filter(":visible").should("have.value",value));
    cy.get('[data-testid="bv-prior-policy"]').should("contain","Tidigare K2-principer.").and("contain","Befintlig not bevaras");
    cy.get('[data-testid="bv-historical-checks"]').should("contain","Summa tillgångar");
    cy.contains("button","Använd tidigare verksamhetstext").click();
    cy.contains("button","Använd tidigare verksamhetstext").should("not.exist");
    cy.contains("button","Verksamheten").then(el=>{if(el.attr("aria-expanded")!=="true")cy.wrap(el).click();});
    cy.get("textarea").first().should("have.value","IT-konsultverksamhet i Uppsala.");
  });
});

describe("Company identity and example isolation", () => {
  it("warns when an example is assigned another company and blocks finalization", () => {
    cy.visit("/betalning-preview/");
    cy.contains("button","Visa exempel",{timeout:30000}).click();
    cy.get('[data-testid="company-identity-warning"]').should("contain","exempelutkast");
    cy.contains("a",/^Grunduppgifter$/).click();
    cy.get("#organisationsnummer").then(el => {
      if (!el.is(":visible")) cy.contains("button","Företagsinformation").click();
    });
    cy.get("#organisationsnummer").clear().type("556000-0001");
    cy.get('[data-testid="company-identity-warning"]').should("contain","Organisationsnumret har ändrats");
    cy.contains("button","Färdigställ inför årsstämma").click();
    cy.contains("button","Nästa").click();
    cy.contains("Organisationsnumret har ändrats från det som utkastet tillhör").should("be.visible");
    cy.contains("button","Nästa").should("be.disabled");
  });
});

describe("Unified Bolagsverket company lookup", () => {
  it("uses one lookup for company, report history and a reviewable activity suggestion", () => {
    cy.intercept("POST","/betalning-preview/scb-lookup/company.php", req => {
      expect(req.body).to.deep.equal({orgnr:"5560000001"});
      req.reply({body:{orgnr:"5560000001",source:"bolagsverket",name:"Syntetisk BV AB",
        activity:"IT-konsultverksamhet.",form:"Aktiebolag",
        documents:[{id:"synthetic",periodEnd:"2024-12-31",registered:"2025-04-04",format:"application/zip"}]}});
    }).as("company");
    cy.visit("/betalning-preview/");
    cy.contains("button","Skapa årsredovisning",{timeout:30000}).click();
    cy.contains("button","Fyll i själv").click();
    cy.get('[data-testid="new-arsredovisning-modal-orgnr"] input, input[data-testid="new-arsredovisning-modal-orgnr"]').first().type("556000-0001");
    cy.contains(".modal.show button","Hämta företagsuppgifter").click();
    cy.wait("@company");
    cy.contains("1 digitala årsredovisningar hittades").should("be.visible");
    cy.contains(".modal.show button",/^Skapa$/).click();
    cy.get("#foretagsnamn").should("have.value","Syntetisk BV AB");
    cy.get('[data-testid="bv-history"]').should("contain","2024-12-31");
    cy.contains("a", /^Förvaltningsberättelse$/).click();
    cy.get('[data-testid="bv-activity-suggestion"]').then(el=>{
      if(!el.is(":visible")) cy.contains("button","Verksamheten").click();
    });
    cy.contains("button","Använd verksamhetsbeskrivningen").click();
    cy.get("textarea").first().should("have.value","IT-konsultverksamhet.");
    cy.contains("button","Använd verksamhetsbeskrivningen").should("not.exist");
  });
});

describe("Partial Bolagsverket coverage", () => {
  it("preserves filings when the organisation lookup needs SCB fallback", () => {
    cy.intercept("POST","/betalning-preview/scb-lookup/company.php",{body:{orgnr:"5560000001",source:"bolagsverket",name:null,documents:[{id:"synthetic",periodEnd:"2024-12-31",registered:"2025-04-04",format:"application/zip"}]}}).as("partialCompany");
    cy.intercept("POST","/betalning-preview/scb-lookup/",{body:{namn:"SCB Reserv AB"}}).as("fallbackCompany");
    cy.visit("/betalning-preview/");
    cy.contains("button","Skapa årsredovisning",{timeout:30000}).click();
    cy.contains("button","Fyll i själv").click();
    cy.get('[data-testid="new-arsredovisning-modal-orgnr"] input, input[data-testid="new-arsredovisning-modal-orgnr"]').first().type("556000-0001");
    cy.contains(".modal.show button","Hämta företagsuppgifter").click();
    cy.wait("@partialCompany");
    cy.wait("@fallbackCompany");
    cy.contains("1 digitala årsredovisningar hittades").should("be.visible");
    cy.contains(".modal.show button",/^Skapa$/).click();
    cy.get("#foretagsnamn").should("have.value","SCB Reserv AB");
    cy.get('[data-testid="bv-history"]').should("contain","2024-12-31");
  });
});


describe("Bolagsverket bulk history", () => {
  it("reviews two matching years, skips ambiguous documents and fills only empty cells", () => {
    const documents=[
      {id:"bulk-2024",periodEnd:"2024-12-31",registered:"2025-04-04",format:"application/zip"},
      {id:"bulk-2023",periodEnd:"2023-12-31",registered:"2024-04-04",format:"application/zip"},
      {id:"bulk-2022-a",periodEnd:"2022-12-31",registered:"2023-04-04",format:"application/zip"},
      {id:"bulk-2022-b",periodEnd:"2022-12-31",registered:"2023-05-04",format:"application/zip"}
    ];
    const compared=[];
    cy.intercept("POST","/betalning-preview/scb-lookup/history.php",req=>{
      expect(req.body.orgnr).to.eq("5560000001");
      if(req.body.action==="list") return req.reply({body:{documents}});
      const doc=documents.find(d=>d.id===req.body.id);
      expect(doc.id).to.be.oneOf(["bulk-2024","bulk-2023"]);
      expect(req.body.start).to.eq(doc.periodEnd.slice(0,4)+"-01-01");
      expect(req.body.end).to.eq(doc.periodEnd);
      compared.push(doc.id);
      req.reply({body:{orgnr:"5560000001",start:req.body.start,end:req.body.end,currency:"SEK",
        documentId:doc.id,registered:doc.registered,values:{Nettoomsattning:doc.id==="bulk-2024"?"1000":"2000",ResultatEfterFinansiellaPoster:"300"},texts:{RedovisningsprinciperTjansteOchEntreprenaduppdrag:doc.id==="bulk-2024"?"Uppdrag redovisas enligt huvudregeln.":"Historisk äldre text."}}});
    }).as("bulk");
    cy.visit("/betalning-preview/");
    cy.contains("button","Skapa årsredovisning",{timeout:30000}).click();
    cy.contains("button","Fyll i själv").click();
    cy.get('[data-testid="new-arsredovisning-modal-orgnr"] input, input[data-testid="new-arsredovisning-modal-orgnr"]').first().type("556000-0001");
    cy.contains(".modal.show button",/^Skapa$/).click();
    cy.contains("a",/^Grunduppgifter$/).click();
    cy.get("#startdatumNuvarande").then(el=>{
      if(!el.is(":visible"))cy.contains("button",/^Räkenskapsår$/).click();
    });
    cy.get("#startdatumNuvarande").clear().type("2026-01-01");
    cy.get("#slutdatumNuvarande").clear().type("2026-12-31");
    cy.get("#verksamhetsarTidigareAktivt1").uncheck();
    cy.contains("label", "Föregående räkenskapsår (2025)").should("be.visible");
    cy.get("#verksamhetsarTidigareAktivt2").check();
    cy.get("#startdatumTidigare1").should("have.value","2025-01-01");
    cy.get("#slutdatumTidigare1").should("have.value","2025-12-31");
    cy.get("#startdatumTidigare2").should("have.value","2024-01-01");
    cy.get("#startdatumTidigare1").clear().type("2025-02-01");
    cy.get("#verksamhetsarTidigareAktivt3").check();
    cy.get("#startdatumTidigare1").should("have.value","2025-02-01");
    cy.get("#startdatumTidigare3").clear().type("2000-01-01");
    cy.get("#slutdatumTidigare3").clear().type("2000-12-31");
    cy.contains("label","Räkenskapsåret tre år tillbaka (datum behöver kontrolleras)").should("be.visible");
    cy.get('[data-testid="repair-previous-period-3"]').click();
    cy.get("#startdatumTidigare3").should("have.value","2023-01-01");
    cy.get("#slutdatumTidigare3").should("have.value","2023-12-31");
    cy.get("#startdatumTidigare1").should("have.value","2025-02-01");
    cy.get("#verksamhetsarTidigareAktivt1").uncheck();
    cy.get("#startdatumNuvarande").clear().type("2025-01-01");
    cy.get("#slutdatumNuvarande").clear().type("2025-12-31");
    cy.contains("label", "Föregående räkenskapsår (2024)").should("be.visible");
    cy.contains("label", "Räkenskapsåret två år tillbaka (2023)").should("be.visible");
    cy.contains("label", "Räkenskapsåret tre år tillbaka (2022)").should("be.visible");
    for(let i=1;i<=3;i++){
      cy.get("#verksamhetsarTidigareAktivt"+i).check();
      cy.get("#startdatumTidigare"+i).should("have.value",(2025-i)+"-01-01");
      cy.get("#slutdatumTidigare"+i).should("have.value",(2025-i)+"-12-31");
    }
    cy.contains("a",/^Förvaltningsberättelse$/).click();
    cy.get('[data-testid="bv-comparison"]').then(el=>{
      if(!el.is(":visible"))cy.contains("button","Flerårsöversikt").click();
    });
    const sales=i=>'[data-testid^="edit-se-gen-base:Nettoomsattning"][data-testid$="previous-year-'+i+'"]';
    const profit=i=>'[data-testid^="edit-se-gen-base:ResultatEfterFinansiellaPoster"][data-testid$="previous-year-'+i+'"]';
    cy.get(sales(1)).filter(":visible").clear().type("0");
    cy.get(sales(2)).filter(":visible").clear();
    cy.get(sales(3)).filter(":visible").clear();
    cy.get(profit(1)).filter(":visible").clear();
    cy.get(profit(2)).filter(":visible").clear();
    cy.contains("button","Hämta alla tidigare år").click();
    cy.get('[data-testid="bv-batch"]').should("contain","2024-12-31").and("contain","2023-12-31").and("contain","Flera rapporter");
    cy.contains("button","Fyll i 3 tomma historiska fält").should("be.enabled");
    cy.get(sales(2)).filter(":visible").should("have.value","");
    cy.contains("button","Fyll i 3 tomma historiska fält").click();
    cy.get(sales(1)).filter(":visible").should("have.value","0");
    cy.get(sales(2)).filter(":visible").should("have.value","2000");
    cy.get(sales(3)).filter(":visible").should("have.value","");
    cy.get(profit(1)).filter(":visible").should("have.value","300");
    cy.get(profit(2)).filter(":visible").should("have.value","300");
    cy.contains("button","Fyll i 0 tomma historiska fält").should("be.disabled");
    cy.get('[data-testid="bv-year-changes"]').should("contain","Två registrerade rapporter").and("contain","2023-12-31").and("contain","2024-12-31");
    cy.get('[data-testid="bv-text-change"]').should("contain","Tjänste- och entreprenaduppdrag");
    cy.get('[data-testid="bv-extra-notes"]').should("contain","Uppdrag redovisas enligt huvudregeln.").and("not.contain","Historisk äldre text.");
    cy.contains("button","Återanvänd 1 tomma textfält").click();
    cy.get('[data-testid="bv-extra-notes"]').should("contain","Befintlig not bevaras");
    cy.get('[data-testid="bv-extra-notes"]').contains("button","Använd nottext").should("not.exist");
    cy.contains("a",/^Noter$/).click();
    cy.get("textarea").should(($els)=>{
      expect([...$els].some(e=>e.value==="Uppdrag redovisas enligt huvudregeln.")).to.eq(true);
    });
    cy.then(()=>expect(compared).to.deep.equal(["bulk-2024","bulk-2023"]));
  });
});

describe("SIE opening balances against registered report", () => {
  const sie = [
    "#FLAGGA 0","#PROGRAM \"WorkTasker QA\" 1","#FORMAT PC8","#SIETYP 1",
    "#ORGNR 556000-0001","#RAR 0 20250101 20251231","#RAR -1 20240101 20241231","#VALUTA SEK",
    '#KONTO 1930 "Bank"','#KONTO 2081 "Aktiekapital"','#KONTO 2099 "Resultat"','#KONTO 3010 "Sales"','#KONTO 5010 "Rent"','#KONTO 8999 "Resultat"',
    "#UB -1 1930 24000","#UB -1 2081 -24000","#IB 0 1930 25000","#IB 0 2081 -25000",
    "#UB 0 1930 105000","#UB 0 2081 -25000","#UB 0 2099 -80000",
    "#RES 0 3010 -120000","#RES 0 5010 40000","#RES 0 8999 80000"
  ].join("\n")+"\n";
  it("uses actual #IB not #UB, refuses missing metadata or duplicated balances and distinguishes rounding",()=>{
    const parsed=readSieOpeningBalance(sie);
    expect(parsed.status).to.eq("ready");
    expect(parsed.values).to.deep.equal({Tillgangar:"25000",EgetKapital:"25000",EgetKapitalSkulder:"25000"});
    expect(parsed.changedAccounts).to.eq(2);
    expect(readSieOpeningBalance(sie.replace(/#VALUTA SEK\n/,"")).currency).to.eq("SEK");
    expect(readSieOpeningBalance(sie.replace("#VALUTA SEK","#VALUTA USD")).status).to.eq("unavailable");
    expect(readSieOpeningBalance(sie.replace(/#IB 0 .*\n/g,""))).to.deep.equal({status:"unavailable",reason:"no-ib"});
    expect(readSieOpeningBalance(sie+"#IB 0 1930 25000\n")).to.deep.equal({status:"unavailable",reason:"unsupported"});
    expect(readSieOpeningBalance(sie.replace("20241231","20241230")).status).to.eq("unavailable");
    const rows=compareOpening({Tillgangar:"25000.25",EgetKapital:"25000",EgetKapitalSkulder:"25000"},{Tillgangar:"25000",EgetKapital:"24000"});
    expect(rows.map(r=>r.state)).to.deep.equal(["rounding","difference","missing"]);
  });
  it("automatically reconciles locally and invalidates results on identity changes",()=>{
    cy.intercept("POST","/betalning-preview/scb-lookup/history.php",req=>{
      expect(req.body.orgnr).to.eq("5560000001");
      if(req.body.action==="list"){
        expect(req.body).to.deep.equal({orgnr:"5560000001",action:"list"});
        req.reply({documents:[{id:"opening-2024",periodEnd:"2024-12-31",registered:"2025-06-01",format:"iXBRL"}]});
      }else{
        expect(req.body).to.deep.equal({orgnr:"5560000001",action:"compare",id:"opening-2024",start:"2024-01-01",end:"2024-12-31",currency:"SEK"});
        req.reply({orgnr:"5560000001",documentId:"opening-2024",start:"2024-01-01",end:"2024-12-31",registered:"2025-06-01",currency:"SEK",checks:{Tillgangar:"24000",EgetKapital:"24000",EgetKapitalSkulder:"24000"}});
      }
    }).as("openingHistory");
    cy.visit("/betalning-preview/",{onBeforeLoad(win){win.sessionStorage.setItem("WorkTaskerOrderTestAccess","synthetic-only");}});
    cy.viewport(1280,844);
    cy.contains("button","Skapa årsredovisning",{timeout:30000}).click();
    cy.get('[data-testid="new-arsredovisning-sie-file-input"]').selectFile({contents:Cypress.Buffer.from(sie),fileName:"opening.se",mimeType:"text/plain"},{action:"drag-drop"});
    cy.contains("h5","Organisationsnummer",{timeout:20000}).should("exist");
    cy.get("body").then(body=>{if(body.find("button:contains('OK'):visible").length)cy.contains("button",/^OK$/).click();});
    cy.contains(".modal.show button",/^Skapa$/).should("be.enabled").click();
    cy.wait("@openingHistory");cy.wait("@openingHistory");
    cy.get('[data-testid="sie-opening-reconciliation"]').should("contain","Avvikelse i ingående balans").and("contain","2 konton skiljer sig");
    cy.get('[data-testid="sie-opening-Tillgangar"]').should(el=>{
      const plain=el.text().replace(/\s/g,"");
      expect(plain).to.include("SIE:25000");
      expect(plain).to.include("Bolagsverket:24000");
      expect(plain).to.include("Differens:1000");
    });
    cy.contains("a","Balansräkning").click();
    cy.get('[data-testid="sie-opening-Tillgangar"]').should("exist");
    cy.contains("a","Grunduppgifter").click();
    cy.get("#organisationsnummer").then(el=>{if(!el.is(":visible"))cy.contains("button","Företagsinformation").click();});
    cy.get("#organisationsnummer").clear().type("556000-0002");
    cy.get('[data-testid="sie-opening-reconciliation"]').should("contain","skiljer sig från SIE-filen");
    cy.get('[data-testid="sie-opening-Tillgangar"]').should("not.exist");
  });
});


describe("Bolagsverket nonmatching history", () => {
  it("refreshes empty cached history, shows other available reports, and never imports the wrong year", () => {
    cy.intercept("POST","/betalning-preview/scb-lookup/company.php",{body:{orgnr:"5560000001",source:"bolagsverket",name:"Exempel AB",documents:[]}}).as("companyEmpty");
    let requests=0;
    cy.intercept("POST","/betalning-preview/scb-lookup/history.php",req=>{
      expect(req.body.action).to.eq("list");
      expect(req.body.orgnr).to.eq("5560000001");
      requests++;
      req.reply({body:{documents:requests===1?[
        {id:"older-2019",periodEnd:"2019-12-31",registered:"2020-05-04",format:"application/zip"},
        {id:"other-2020",periodEnd:"2020-12-31",registered:"2021-06-03",format:"application/zip"}
      ]:[]}});
    }).as("freshHistory");
    cy.visit("/betalning-preview/");
    cy.contains("button","Skapa årsredovisning",{timeout:30000}).click();
    cy.contains("button","Fyll i själv").click();
    cy.get('[data-testid="new-arsredovisning-modal-orgnr"] input, input[data-testid="new-arsredovisning-modal-orgnr"]').first().type("556000-0001");
    cy.contains(".modal.show button","Hämta företagsuppgifter").click();
    cy.wait("@companyEmpty");
    cy.contains(".modal.show button",/^Skapa$/).click();
    cy.contains("a",/^Förvaltningsberättelse$/).click();
    cy.get('[data-testid="bv-comparison"]').then(el=>{
      if(!el.is(":visible"))cy.contains("button","Flerårsöversikt").click();
    });
    cy.contains("button","Hämta förslag från Bolagsverket").click();
    cy.wait("@freshHistory");
    cy.get('[data-testid="bv-other-filings"]').should("contain","2019-12-31").and("contain","2020-12-31").and("contain","förs inte automatiskt");
    cy.contains("button","Granska nyckeltal").should("not.exist");
    cy.contains("button","Hämta förslag från Bolagsverket").click();
    cy.wait("@freshHistory");
    cy.get('[data-testid="bv-other-filings"]').should("not.exist");
    cy.get('[data-testid="bv-comparison"]').should("contain","Pappersinlämnade rapporter ingår inte");
    cy.contains("button","Granska nyckeltal").should("not.exist");
  });
});

describe("Annual report source workspace",()=>{
  it("opens a matching report from Grunduppgifter and keeps local PDF files isolated",()=>{
    const docs=[
      {id:"selected-test-2024",periodEnd:"2024-12-31",registered:"2025-05-04",format:"application/zip"},
      {id:"other-test-2020",periodEnd:"2020-12-31",registered:"2021-06-02",format:"application/zip"}
    ];
    cy.intercept("POST","/betalning-preview/scb-lookup/history.php",req=>{
      expect(req.body.orgnr).to.eq("5560000001");
      if(req.body.action==="list")req.reply({documents:docs});
      else {
        expect(req.body).to.deep.equal({orgnr:"5560000001",action:"compare",id:"selected-test-2024",start:"2024-01-01",end:"2024-12-31",currency:"SEK"});
        req.reply({orgnr:"5560000001",start:"2024-01-01",end:"2024-12-31",currency:"SEK",documentId:docs[0].id,registered:docs[0].registered,values:{Nettoomsattning:"10000"},texts:{}});
      }
    }).as("sourceHistory");
    cy.visit("/betalning-preview/");
    cy.contains("button","Skapa årsredovisning",{timeout:30000}).click();
    cy.contains("button","Fyll i själv").click();
    cy.get('[data-testid="new-arsredovisning-modal-orgnr"] input, input[data-testid="new-arsredovisning-modal-orgnr"]').first().type("556000-0001");
    cy.contains(".modal.show button",/^Skapa$/).click();
    cy.contains("a",/^Grunduppgifter$/).click();
    cy.get("#foretagsnamn").then(el=>{if(!el.is(":visible"))cy.contains("button","Företagsinformation").click();});
    cy.get("#foretagsnamn").clear().type("Exempel AB");
    cy.wait("@sourceHistory");
    cy.get('[data-testid="bv-history"]').should("contain","Senaste tillgängliga").and("contain","Endast referens");
    cy.get('[data-testid="bv-history"]').contains("button","Använd som underlag").should("have.length",1);
    cy.get("#bv-pdf-file").selectFile({contents:Cypress.Buffer.from("not a PDF"),fileName:"fel.pdf",mimeType:"application/pdf"});
    cy.get('[data-testid="bv-pdf-reference"]').should("contain","PDF-filen kunde inte läsas");
    const pdfObjects=["<< /Type /Catalog /Pages 2 0 R >>","<< /Type /Pages /Kids [3 0 R] /Count 1 >>","<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 300] >>"];
    let pdf="%PDF-1.4\n";const offsets=[0];
    pdfObjects.forEach((body,i)=>{offsets.push(pdf.length);pdf+=(i+1)+" 0 obj\n"+body+"\nendobj\n";});
    const xref=pdf.length;pdf+="xref\n0 4\n0000000000 65535 f \n";
    offsets.slice(1).forEach(o=>{pdf+=String(o).padStart(10,"0")+" 00000 n \n";});
    pdf+="trailer\n<< /Size 4 /Root 1 0 R >>\nstartxref\n"+xref+"\n%%EOF\n";
    cy.get("#bv-pdf-file").selectFile({contents:Cypress.Buffer.from(pdf),fileName:"exempel.pdf",mimeType:"application/pdf"});
    cy.get('[data-testid="bv-pdf-reference"]').should("contain","exempel.pdf").and("contain","1 sida").contains("a","Öppna PDF").should("have.attr","href").and("match",/^blob:/);
    cy.get("#foretagsnamn").should("have.value","Exempel AB");
    cy.get('[data-testid="bv-pdf-reference"]').contains("button","Ta bort underlag").click();
    cy.get('[data-testid="bv-pdf-reference"]').contains("a","Öppna PDF").should("not.exist");
    cy.get('[data-testid="bv-history"]').contains("button","Använd som underlag").click();
    cy.wait("@sourceHistory");
    cy.wait("@sourceHistory");
    cy.get('[data-testid="bv-comparison-preview"]').should("be.visible").and("contain","Registrerad rapport");
    cy.contains("button","För in valda värden").should("be.disabled");
  });
});

describe("Guided annual report", () => {
  it("uses the current report to offer a confirmed activity description without overwriting existing text", () => {
    cy.intercept("POST", "/betalning-preview/scb-lookup/history.php", { documents: [] });
    cy.visit("/betalning-preview/");
    cy.viewport(1280, 900);
    cy.contains("button", "Skapa årsredovisning", { timeout: 30000 }).click();
    cy.contains("button", "Fyll i själv").click();
    cy.get('[data-testid="new-arsredovisning-modal-orgnr"] input, input[data-testid="new-arsredovisning-modal-orgnr"]').first().type("556000-0001");
    cy.contains(".modal.show button", /^Skapa$/).click();
    cy.get(".modal.show").should("not.exist");
    cy.get('[data-testid="guided-step"]').should("contain.text", "Steg 1 av 6");
    cy.get('[data-testid="guide-previous"]').should("be.disabled");
    cy.get('[data-testid="guide-next"]').click();
    cy.get('[data-testid="guide-context"]').should("contain.text", "Vad gjorde företaget");
    cy.get("#guide-activity").type("konsultverksamhet inom IT");
    cy.get("#guide-municipality").type("Uppsala");
    cy.get('[data-testid="guide-activity-preview"]').should("have.text", "Bolaget bedriver konsultverksamhet inom IT med säte i Uppsala.");
    cy.get('[data-testid="guide-apply-activity"]').click();
    cy.get('[data-testid="guide-context"]').should("contain.text", "Granska verksamhetstexten");
    cy.get('[data-testid="guide-apply-activity"]').should("not.exist");
    cy.get('[data-testid="guide-toggle"]').click();
    cy.get('[data-testid="guided-step"]').should("not.exist");
    cy.get("#renderer").should("contain.text", "Bolaget bedriver konsultverksamhet inom IT med säte i Uppsala.");
    cy.get('[data-testid="guide-toggle"]').click();
    cy.get('[data-testid="guide-next"]').click();
    cy.get('[data-testid="guided-step"]').should("contain.text", "Steg 3 av 6");
    cy.get('[data-testid="guide-next"]').click();
    cy.get('[data-testid="guided-step"]').should("contain.text", "Steg 4 av 6");
    cy.get('[data-testid="guide-next"]').click();
    cy.get('[data-testid="guided-step"]').should("contain.text", "Steg 5 av 6");
    cy.get('[data-testid="guide-context"]').contains("button", "Jag vet inte").click();
    cy.get('[data-testid="guide-context"]').should("contain.text", "Inga noter läggs till eller tas bort");
    cy.get('[data-testid="guide-next"]').click();
    cy.get('[data-testid="guide-context"]').should("contain.text", "Minst en namnuppgift saknas");
    cy.get('[data-testid="guide-next"]').should("not.exist");
    cy.get('[data-testid="guide-previous"]').click();
    cy.get('[data-testid="guided-step"]').should("contain.text", "Steg 5 av 6");
    cy.contains("a", /^Förvaltningsberättelse$/).click();
    cy.get('[data-testid="guide-context"]').should("contain.text", "Granska verksamhetstexten");
  });
});
