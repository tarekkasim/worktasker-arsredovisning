// Synthetic browser regression; no network requests to Stripe or Bolagsverket.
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
          status, order_id: orderId, mode: "test", amount: 24875,
          currency: "sek", receipt_url: "https://pay.stripe.com/receipts/synthetic",
        } });
      }
    }).as("syntheticPayment");

    cy.visit("/betalning-preview/", {
      onBeforeLoad(win) {
        win.sessionStorage.setItem("WorkTaskerOrderTestAccess", "synthetic-only");
        cy.stub(win, "confirm").returns(false).as("paymentPrompt");
        cy.stub(win, "alert").as("paymentAlert");
        cy.stub(win, "open").returns({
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
    cy.contains("button", "Ladda ner .gredorfardig-fil").click();
    cy.get("@paymentPrompt").should("have.been.called");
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
    cy.contains("button", "Ladda ner .gredorfardig-fil").click();
    cy.wait("@syntheticPayment");
    cy.get("@exportBlob").should("have.been.called").then((spy) => {
      const file = spy.getCalls().map((call) => call.args[0]).find((blob) => blob.type === "application/json");
      expect(file, "actual final report JSON blob").to.exist;
      return file.text().then((json) => {
        const report = JSON.parse(json);
        expect(report.dataType).to.eq("arsredovisning_fardig");
        expect(report.data.foretagsinformation.foretagsnamn).to.be.a("string").and.not.be.empty;
      });
    });
    cy.contains("button", "Nästa").should("be.enabled").click();
    cy.contains("button", "Skriv ut eller spara årsredovisningen").click();
    cy.wait("@syntheticPayment");
    cy.get("@printDocument").should("have.been.calledWithMatch", /<ix:nonFraction/);
    cy.get("@printDocument").should("have.been.calledWithMatch", /@font-face/);
    cy.contains("button", "Nästa").should("be.enabled").click();
    cy.contains("Steg 5/5").should("be.visible");
    cy.get("@printDocument").then((spy) => {
      const html = spy.lastCall.args[0].replace(/<script type="text\/javascript">[\s\S]*?<\/script>\s*$/i, "");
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
    cy.contains("button", "Ladda ner .gredorfardig-fil").click();
    cy.wait("@syntheticPayment");
    cy.get("@paymentAlert").should("have.been.called");
    cy.contains("button", "Nästa").should("be.disabled");
  });
});
