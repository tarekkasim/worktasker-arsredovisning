describe("Guidad årsredovisning", () => {
  beforeEach(() => {
    cy.viewport(1280, 900);
    cy.visit("http://localhost:4173/verktyg.html#/");
    cy.get('[data-testid="first-launch-screen-example-arsredovisning-button"]').click();
  });

  it("navigerar alla rapportdelar utan att markera uppgifterna godkända", () => {
    cy.get('[data-testid="guided-step"]').should("contain.text", "Steg 1 av 6");
    cy.get('[data-testid="guide-previous"]').should("be.disabled");
    cy.get('[data-testid="guide-next"]').click();
    cy.get('[data-testid="guided-step"]').should("contain.text", "Steg 2 av 6");
    cy.get('[data-testid="guided-step"] summary').click();
    cy.get('[data-testid="guided-step"]').should("contain.text", "Bolaget bedriver");
    cy.get('[data-testid="guided-step"]').should("contain.text", "Nästa steg innebär inte att uppgifterna godkänts");
    for (let step = 3; step <= 6; step++) {
      cy.get('[data-testid="guide-next"]').click();
      cy.get('[data-testid="guided-step"]').should("contain.text", `Steg ${step} av 6`);
    }
    cy.get('[data-testid="guide-next"]').should("not.exist");
    cy.get('[data-testid="guide-previous"]').click();
    cy.get('[data-testid="guided-step"]').should("contain.text", "Steg 5 av 6");
  });

  it("behåller samma rapport och befintlig navigering i detaljerat läge", () => {
    cy.get("#foretagsnamn").invoke("val").then((name) => {
      cy.get('[data-testid="guide-toggle"]').click();
      cy.get('[data-testid="guided-step"]').should("not.exist");
      cy.contains("a", /^Noter$/).click();
      cy.contains("a", /^Grunduppgifter$/).click();
      cy.get("#foretagsnamn").should("have.value", name);
      cy.get('[data-testid="guide-toggle"]').click();
      cy.get('[data-testid="guided-step"]').should("contain.text", "Steg 1 av 6");
    });
  });
});
