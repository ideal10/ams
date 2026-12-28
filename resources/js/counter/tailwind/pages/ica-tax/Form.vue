<script setup lang="ts">
import { computed, watch } from 'vue';
import Layout from '@/counter/tailwind/layouts/Default.vue';
import PageContainer from '@/counter/tailwind/components/PageContainer.vue';
import BackLink from '@/counter/tailwind/components/BackLink.vue';
import IcaAmountField from '@/counter/tailwind/components/ica-sheet/IcaAmountField.vue';
import IcaSheet from '@/counter/tailwind/components/ica-sheet/IcaSheet.vue';
import IcaSheetActivities from '@/counter/tailwind/components/ica-sheet/IcaSheetActivities.vue';
import IcaSheetHeader from '@/counter/tailwind/components/ica-sheet/IcaSheetHeader.vue';
import IcaSheetRow from '@/counter/tailwind/components/ica-sheet/IcaSheetRow.vue';
import IcaSheetSection from '@/counter/tailwind/components/ica-sheet/IcaSheetSection.vue';
import IcaSheetTaxpayer from '@/counter/tailwind/components/ica-sheet/IcaSheetTaxpayer.vue';
import { INITIAL_ACTIVITY_ROWS, incomeHints, incomeSection, liquidationSection, paymentSection, voluntaryRows } from '@/counter/tailwind/components/ica-sheet/layout';
import type { IcaRowDefinition, IcaSectionDefinition } from '@/counter/tailwind/components/ica-sheet/layout';
import { show as showTaxpayer } from '@/actions/App/Counter/Http/Controllers/Page/IcaTax/IcaTaxPortalController';
import { useIcaDeclarationForm } from '@/counter/composables/useIcaDeclarationForm';
import { useEntity } from '@/shared/composables/useEntity';
import type { IcaPortalFormProps } from '@/counter/types/IcaTax';
import type { CurrentEntity } from '@/shared/types/models/CurrentEntity';

/**
 * The Counter's ICA declaration editor, drawn as the printed national form
 * (form 300): sections A to D, payment and voluntary payment. Rows the
 * taxpayer types are inputs; the rest are read-only and fill from the
 * engine's preview as the taxpayer types. Signing, the slip, and the
 * signature and QR blocks of the paper form stay on the declaration page.
 */
const props = defineProps<IcaPortalFormProps>();

const entity = useEntity() as CurrentEntity;
const { form, isWithholding, totals, previewError, activityPreview, addWithholding, submit } = useIcaDeclarationForm(props);
const errors = computed(() => form.errors as Record<string, string | undefined>);

// The paper form starts with three activity rows.
while (form.activities.length < INITIAL_ACTIVITY_ROWS && !props.declaration) {
    form.activities.push({ economic_activity_id: null, income: '' });
}

// A server error says what was wrong with the last save; editing makes it stale.
watch(() => form.data(), () => form.clearErrors(), { deep: true });

const lineInfo = computed(() => new Map(props.sheetLines.map((line) => [line.line, line])));
const calculated = computed(() => new Map((totals.value?.lines ?? []).map((line) => [line.line, line.amount])));

const labelOf = (line: number): string => lineInfo.value.get(line)?.label ?? `Renglón ${line}`;
const isEditable = (line: number): boolean => lineInfo.value.get(line)?.editable ?? false;
const shownOf = (line: number): string | undefined => calculated.value.get(line);
const hints = computed(() => incomeHints(form.amounts));
// The server's answer wins; the hint says the same before the taxpayer saves.
const errorOf = (line: number): string | undefined => errors.value[`amounts.${line}`] ?? hints.value[line];

const sections: IcaSectionDefinition[] = [incomeSection];
const afterActivities: IcaSectionDefinition[] = [liquidationSection, paymentSection];
const shownLines = computed(() => (totals.value?.lines ?? []).filter((line) => Number(line.amount) !== 0));
const hasErrors = computed(() => Object.keys(form.errors).length > 0);

function rowOf(definition: IcaRowDefinition) {
    return {
        number: definition.line,
        label: labelOf(definition.line),
        hint: definition.hint,
        tone: definition.tone,
    };
}
</script>

<template>
    <Layout title="Declaración de industria y comercio">
        <PageContainer>
            <div class="tw:mb-3"><BackLink :href="showTaxpayer(taxpayer.id).url">{{ taxpayer.name }}</BackLink></div>
            <span class="ct-kicker">{{ taxpayer.identification_number }}</span>
            <h1 class="ct-heading tw:mb-6">{{ declaration ? 'Editar borrador' : 'Nueva declaración' }}</h1>

            <form novalidate @submit.prevent="submit">
                <IcaSheet>
                    <IcaSheetHeader
                        v-model:form-type="form.form_type"
                        v-model:fiscal-year="form.fiscal_year"
                        v-model:period="form.period"
                        v-model:activity-type="form.activity_type"
                        :entity-name="entity.settings.entity ?? entity.name"
                        :entity-identification="entity.settings.identification_number"
                        :department="entity.settings.department"
                        :municipality="entity.name"
                        :is-draft="!!declaration"
                        :is-withholding="isWithholding"
                        :form-types="formTypes"
                        :activity-types="activityTypes"
                        :max-year="maxYear"
                        :due-on="totals?.due_on"
                        :errors="errors"
                    />

                    <template v-if="!isWithholding">
                        <IcaSheetTaxpayer :taxpayer="taxpayerSheet" />

                        <IcaSheetSection v-for="section in sections" :key="section.key" :title="section.title">
                            <IcaSheetRow v-for="row in section.rows" :key="row.line" v-bind="rowOf(row)" :error="errorOf(row.line)">
                                <IcaAmountField v-model="form.amounts[row.line]" :editable="isEditable(row.line)" :shown="shownOf(row.line)" :label="`Renglón ${row.line}: ${labelOf(row.line)}`" :invalid="Boolean(errorOf(row.line))" />
                            </IcaSheetRow>
                        </IcaSheetSection>

                        <IcaSheetActivities
                            v-model:rows="form.activities"
                            v-model:capacity="form.amounts[18]"
                            v-model:law56="form.amounts[19]"
                            :activities="activities"
                            :previews="activityPreview"
                            :activities-tax="shownOf(17)"
                            :capacity-line="{ shown: shownOf(18), editable: isEditable(18), label: labelOf(18) }"
                            :law56-line="{ shown: shownOf(19), editable: isEditable(19), label: labelOf(19) }"
                            :errors="errors"
                        />

                        <IcaSheetSection v-for="section in afterActivities" :key="section.key" :title="section.title">
                            <IcaSheetRow v-for="row in section.rows" :key="row.line" v-bind="rowOf(row)" :error="errorOf(row.line)">
                                <IcaAmountField v-model="form.amounts[row.line]" :editable="isEditable(row.line)" :shown="shownOf(row.line)" :label="`Renglón ${row.line}: ${labelOf(row.line)}`" :invalid="Boolean(errorOf(row.line))" />
                            </IcaSheetRow>
                        </IcaSheetSection>

                        <div class="ica-box">
                            <div class="ica-row__label" style="justify-content: center; font-weight: 600; font-size: 13pt; border-right: 0">Sección pago voluntario</div>
                            <IcaSheetRow v-for="row in voluntaryRows" :key="row.line" v-bind="rowOf(row)" :error="errorOf(row.line)">
                                <IcaAmountField v-model="form.amounts[row.line]" :editable="isEditable(row.line)" :shown="shownOf(row.line)" :label="`Renglón ${row.line}: ${labelOf(row.line)}`" :invalid="Boolean(errorOf(row.line))" />
                            </IcaSheetRow>
                        </div>
                    </template>

                    <template v-else>
                        <IcaSheetSection title="Retenciones practicadas">
                            <div v-for="(row, position) in form.withholdings" :key="position" class="ica-row">
                                <div class="ica-row__no">{{ position + 1 }}</div>
                                <div class="ica-cells">
                                    <div class="ica-cell" style="--span: 3">
                                        <label class="ica-cell__label" :for="`withholding-id-${position}`">Identificación</label>
                                        <input :id="`withholding-id-${position}`" v-model="row.identification" class="ica-field ica-field--left" :class="{ 'ica-field--invalid': errors[`withholdings.${position}.identification`] }">
                                    </div>
                                    <div class="ica-cell" style="--span: 5">
                                        <label class="ica-cell__label" :for="`withholding-name-${position}`">Nombre del retenido</label>
                                        <input :id="`withholding-name-${position}`" v-model="row.name" class="ica-field ica-field--left" :class="{ 'ica-field--invalid': errors[`withholdings.${position}.name`] }">
                                    </div>
                                    <div class="ica-cell" style="--span: 3">
                                        <label class="ica-cell__label" :for="`withholding-amount-${position}`">Valor retenido</label>
                                        <input :id="`withholding-amount-${position}`" v-model="row.amount" type="number" min="0" step="any" class="ica-field" :class="{ 'ica-field--invalid': errors[`withholdings.${position}.amount`] }">
                                    </div>
                                    <div class="ica-cell ica-cell--bare" style="--span: 1">
                                        <button type="button" class="ica-remove" aria-label="Quitar" @click="form.withholdings.splice(position, 1)"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
                                    </div>
                                </div>
                            </div>
                            <div class="ica-row">
                                <div class="ica-row__no"></div>
                                <div class="ica-row__value"><button type="button" class="ica-more" @click="addWithholding">Agregar retenido</button></div>
                            </div>
                        </IcaSheetSection>

                        <IcaSheetSection v-if="shownLines.length" title="Liquidación">
                            <IcaSheetRow v-for="line in shownLines" :key="line.line" :number="line.line" :label="line.label">
                                <IcaAmountField :editable="false" :shown="line.amount" :label="`Renglón ${line.line}: ${line.label}`" />
                            </IcaSheetRow>
                        </IcaSheetSection>
                    </template>
                </IcaSheet>

                <div class="tw:mt-6 tw:flex tw:flex-col tw:gap-3 tw:sm:flex-row tw:sm:items-center">
                    <button type="submit" class="ct-btn ct-btn-primary tw:shrink-0 tw:whitespace-nowrap" :disabled="form.processing">Guardar borrador</button>
                    <p class="tw:text-sm tw:text-slate-500">Después de guardar podrá revisarla y firmarla para presentarla. Las retenciones, autorretenciones y anticipos que AMS ya conoce se llenan solos si deja el renglón en blanco.</p>
                </div>
                <div v-if="previewError" class="tw:mt-3 tw:text-sm tw:text-slate-500" role="status">{{ previewError }}</div>
                <div v-if="hasErrors" class="tw:mt-3 tw:rounded-lg tw:bg-red-50 tw:p-3 tw:text-sm tw:text-red-700" role="alert">Revise los datos marcados.</div>
            </form>
        </PageContainer>
    </Layout>
</template>
