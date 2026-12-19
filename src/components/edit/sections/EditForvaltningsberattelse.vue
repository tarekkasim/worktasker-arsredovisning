<script lang="ts" setup>
/**
 * En komponent för att redigera förvaltningsberättelsen i årsredovisningen.
 * Visar olika delar av förvaltningsberättelsen som flerårsöversikt, förändringar i eget kapital och resultatdisposition.
 */

import { type Arsredovisning, reportIdentityProblem } from "@/model/arsredovisning/Arsredovisning.ts";
import EditBelopprad from "@/components/edit/blocks/EditBelopprad.vue";
import { createBelopprad } from "@/model/arsredovisning/Belopprad.ts";
import { getTaxonomyManager } from "@/util/TaxonomyManager.ts";
import EditForvaltningsberattelseFlerarsoversikt from "@/components/edit/sections/forvaltningsberattelse/EditForvaltningsberattelseFlerarsoversikt.vue";
import EditForvaltningsberattelseForandringar from "@/components/edit/sections/forvaltningsberattelse/EditForvaltningsberattelseForandringar.vue";
import BaseEditBeloppradTitle from "@/components/edit/blocks/belopprad/BaseEditBeloppradTitle.vue";
import { usePrepopulateSection } from "@/components/edit/composables/usePrepopulateSection.ts";
import { TaxonomyRootName } from "@/model/taxonomy/TaxonomyItem.ts";
import CommonModal from "@/components/common/CommonModal.vue";
import { computed, useTemplateRef } from "vue";
import type { ComponentExposed } from "vue-component-type-helpers";
import CommonWizardButtons from "@/components/common/CommonWizardButtons.vue";
import CommonAccordion from "@/components/common/CommonAccordion.vue";
import CommonAccordionItem from "@/components/common/CommonAccordionItem.vue";
import { dispositionTotals } from "@/util/reportChecks.ts";
import { isBeloppradMonetary } from "@/model/arsredovisning/beloppradtyper/BeloppradMonetary.ts";

import { verifiedCompany } from "@/util/companyLookup.ts";
import { isBeloppradString } from "@/model/arsredovisning/beloppradtyper/BeloppradString.ts";

// TaxonomyManager och rader
const taxonomyManager = await getTaxonomyManager(
  TaxonomyRootName.FORVALTNINGSBERATTELSE,
);
const availableTaxonomyItems = taxonomyManager.getRoot();

const props = defineProps<{ initialFilingId?: string }>();
// Data
/** Årsredovisningen som innehåller förvaltningsberättelsen. */
const arsredovisning = defineModel<Arsredovisning>("arsredovisning", {
  required: true,
});

// Modal för förändringar i eget kapital
const forandringarModal =
  useTemplateRef<ComponentExposed<typeof CommonModal>>("forandringarModal");

// Förpopulera rader
const { prepopulateSection, groupPrepopulatedSection } = usePrepopulateSection({
  taxonomyManager,
  availableTaxonomyItems,
  arsredovisning: arsredovisning,
  sectionName: "forvaltningsberattelse",
  maxNumPreviousYears: 0,
});

const belopprader = prepopulateSection();
const groups = availableTaxonomyItems.children[0].children;
const groupedBelopprader = groupPrepopulatedSection(belopprader, groups);

const activitySuggestion = computed(() => {
  if (reportIdentityProblem(arsredovisning.value)) return null;
  const company = verifiedCompany(arsredovisning.value.companyLookup,
    arsredovisning.value.foretagsinformation.organisationsnummer.replace(/-/g,""));
  return company?.source === "bolagsverket" ? company.activity : null;
});
const activityRow = computed(() => belopprader.value.find(row =>
  row.taxonomyItemName === "se-gen-base:AllmantVerksamheten" && isBeloppradString(row)));
const canApplyActivity = computed(() => {
  const row=activityRow.value;
  return !!row && isBeloppradString(row) && !row.text?.trim();
});
function useActivitySuggestion() {
  const row=activityRow.value;
  if (row && isBeloppradString(row) && !row.text?.trim() && activitySuggestion.value)
    row.text=activitySuggestion.value;
}

function calculateDispositionTotals() {
  const totals = dispositionTotals(arsredovisning.value);
  const values = {
    "se-gen-base:FrittEgetKapital": totals.available,
    "se-gen-base:FrittEgetKapitalEfterUtdelningBeslutadExtraBolagsstamma": totals.afterExtra,
    "se-gen-base:ForslagDisposition": totals.proposed,
  };
  for (const row of belopprader.value) {
    if (row.parentTaxonomyItemName !== "se-gen-base:Resultatdisposition" ||
      !isBeloppradMonetary(row)) continue;
    const value = values[row.taxonomyItemName as keyof typeof values];
    if (value != null) row.beloppNuvarandeAr = value.toFixed();
  }
}
</script>

<template>
  <CommonAccordion>
    <CommonAccordionItem
      v-for="(group, groupIndex) in groups"
      :id="`forvaltningsberattelse-accordion-${group.xmlName}`"
      :key="group.xmlName"
      :title="group.additionalData.displayLabel"
      :initially-open="!!props.initialFilingId && group.xmlName === 'se-gen-base:Flerarsoversikt'"
    >
      <EditForvaltningsberattelseFlerarsoversikt
        v-if="group.xmlName === 'se-gen-base:Flerarsoversikt'"
        :arsredovisning="arsredovisning"
         :activity-row="activityRow"
        :initial-filing-id="props.initialFilingId"
        :group-taxonomy-item="
          availableTaxonomyItems.childrenFlat.find(
            (item) => item.xmlName === 'se-gen-base:Flerarsoversikt',
          )!
        "
        :taxonomy-manager="taxonomyManager"
      />
      <template
        v-else-if="group.xmlName === 'se-gen-base:ForandringEgetKapital'"
      >
        <!-- Vi har denna som en modal pga att den blir för bred annars -->
        <button class="btn btn-primary" @click="forandringarModal?.show()">
          Visa tabell
        </button>
      </template>
      <template v-else>
        <p v-if="group.xmlName === 'se-gen-base:VerksamhetenAbstract' && !reportIdentityProblem(arsredovisning)" class="small">Du kan även granska och återanvända tidigare verksamhetstext under Flerårsöversikt.</p>
        <div v-if="group.xmlName === 'se-gen-base:VerksamhetenAbstract' && activitySuggestion" class="border rounded p-3 mb-3" data-testid="bv-activity-suggestion">
          <strong>Förslag från Bolagsverket</strong>
          <p class="mt-2 mb-2" style="white-space: pre-wrap">{{ activitySuggestion }}</p>
          <p class="small">Detta är registrerad verksamhet. Kontrollera vad företaget faktiskt gjorde under räkenskapsåret och komplettera med bolagets säte.</p>
          <button v-if="canApplyActivity" type="button" class="btn btn-outline-primary" @click="useActivitySuggestion">Använd verksamhetsbeskrivningen</button>
          <p v-else class="small mb-0">Befintlig text ändras inte automatiskt.</p>
        </div>
        <div v-if="group.xmlName === 'se-gen-base:Resultatdisposition'" class="mb-3">
          <button type="button" class="btn btn-outline-primary" @click="calculateDispositionTotals">
            Beräkna summor
          </button>
          <p class="form-text mb-0">Beräknar summorna från ifyllda belopp. Vid ianspråktagande av bundna fonder behöver förslagets summa kontrolleras manuellt.</p>
        </div>
      <table>
        <thead v-if="groupedBelopprader[groupIndex].length > 1">
          <tr>
            <th scope="col">
              <BaseEditBeloppradTitle
                :belopprad="createBelopprad(group)"
                :taxonomy-manager="taxonomyManager"
              />
            </th>
          </tr>
        </thead>
        <tbody>
          <EditBelopprad
            v-for="(belopprad, index) in groupedBelopprader[groupIndex]"
            :key="belopprad.taxonomyItemName"
            v-model:belopprad="groupedBelopprader[groupIndex][index]"
            v-model:belopprader="groupedBelopprader[groupIndex]"
            :comparable-num-previous-years="0"
            :string-minimum-level="1"
            :taxonomy-manager="taxonomyManager"
            string-multiline
          />
        </tbody>
      </table>
      </template>
    </CommonAccordionItem>
  </CommonAccordion>

  <CommonModal
    id="edit-forvaltningsberattelse-forandringar-modal"
    ref="forandringarModal"
    title="Förändringar i eget kapital"
  >
    <EditForvaltningsberattelseForandringar
      :arsredovisning="arsredovisning"
      :group-taxonomy-item="
        availableTaxonomyItems.childrenFlat.find(
          (item) => item.xmlName === 'se-gen-base:ForandringEgetKapital',
        )!
      "
      :taxonomy-manager="taxonomyManager"
    />
    <CommonWizardButtons
      next-button-text="Klar"
      previous-button-hidden
      @go-to-next-step="forandringarModal?.hide()"
    />
  </CommonModal>
</template>

<style lang="scss" scoped></style>
