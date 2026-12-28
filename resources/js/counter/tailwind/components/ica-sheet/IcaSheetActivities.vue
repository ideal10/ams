<script setup lang="ts">
import { computed } from 'vue';
import IcaActivityPicker from './IcaActivityPicker.vue';
import IcaAmountField from './IcaAmountField.vue';
import IcaSheetSection from './IcaSheetSection.vue';
import IcaSheetRow from './IcaSheetRow.vue';
import { hintMessages, INITIAL_ACTIVITY_ROWS, MAX_ACTIVITY_ROWS } from './layout';
import { formatFloat } from '@/counter/formatting';
import type { IcaActivityPreview, IcaPortalActivityRow } from '@/counter/types/IcaTax';

/**
 * Section C, rows 17 to 19: the activities, each with its income, the rate
 * and the tax the engine works out for it, and the energy rows. Three
 * activity rows show at first; "Más actividades" adds one up to 25.
 */
const props = defineProps<{
    activities: { id: number; code: string; name: string }[];
    /** What the engine worked out per row, in the same order as the rows. */
    previews: (IcaActivityPreview | undefined)[];
    /** Line 17, the tax of all activities, as a decimal string. */
    activitiesTax?: string;
    /** Lines 18 and 19: label, whether they are typed, and the engine's amount. */
    capacityLine: { shown?: string; editable: boolean; label: string };
    law56Line: { shown?: string; editable: boolean; label: string };
    errors: Record<string, string | undefined>;
}>();

const rows = defineModel<IcaPortalActivityRow[]>('rows', { required: true });
const capacityValue = defineModel<string | null | undefined>('capacity');
const law56Value = defineModel<string | null | undefined>('law56');

const isBlank = (row: IcaPortalActivityRow): boolean => !row.economic_activity_id && (row.income === '' || row.income === null);

/** Rows are numbered for the taxpayer; the server counts only the rows that were sent. */
const sentIndex = computed(() => {
    let sent = 0;

    return rows.value.map((row) => (isBlank(row) ? -1 : sent++));
});

const totalIncome = computed(() => rows.value.reduce((sum, row) => sum + (Number(row.income) || 0), 0));

function errorOf(position: number, key: 'economic_activity_id' | 'income'): string | undefined {
    const sent = sentIndex.value[position];

    const server = sent >= 0 ? props.errors[`activities.${sent}.${key}`] : undefined;

    if (server || key !== 'economic_activity_id') {
        return server;
    }

    const id = rows.value[position].economic_activity_id;
    const repeated = id && rows.value.slice(0, position).some((row) => row.economic_activity_id === id);

    return repeated ? hintMessages.repeatedActivity : undefined;
}

function addActivity(): void {
    if (rows.value.length < MAX_ACTIVITY_ROWS) {
        rows.value.push({ economic_activity_id: null, income: '' });
    }
}

function removeActivity(position: number): void {
    rows.value.splice(position, 1);
}

function rateOf(preview: IcaActivityPreview | undefined): string {
    return formatFloat(Number(preview?.rate_per_mil ?? 0));
}
</script>

<template>
    <IcaSheetSection title="C. Discriminación de actividades gravadas">
        <div class="ica-row">
            <div class="ica-row__no">17</div>
            <div class="ica-row__body ica-row__body--wide">
                <div>
                    <div class="ica-activity ica-activity--head" aria-hidden="true">
                        <div>Actividades gravadas</div>
                        <div>Código actividad</div>
                        <div>Ingresos gravados</div>
                        <div>Tarifa (por mil)</div>
                        <div>Valor impuesto</div>
                    </div>

                    <div v-for="(row, position) in rows" :key="position" class="ica-activity" role="group" :aria-label="`Actividad ${position + 1}`">
                        <div>
                            Actividad {{ position + 1 }}{{ position === 0 ? ' (principal)' : '' }}
                            <button v-if="position >= INITIAL_ACTIVITY_ROWS" type="button" class="ica-remove" :aria-label="`Quitar la actividad ${position + 1}`" @click="removeActivity(position)">
                                <i class="bi bi-x-lg" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div>
                            <span class="ica-activity__cell-label">Código actividad</span>
                            <IcaActivityPicker v-model="row.economic_activity_id" :activities :label="`Código de la actividad ${position + 1}`" :invalid="Boolean(errorOf(position, 'economic_activity_id'))" />
                            <div v-if="errorOf(position, 'economic_activity_id')" class="ica-row__error" role="alert">{{ errorOf(position, 'economic_activity_id') }}</div>
                        </div>
                        <div>
                            <span class="ica-activity__cell-label">Ingresos gravados</span>
                            <IcaAmountField v-model="row.income" editable :label="`Ingresos gravados de la actividad ${position + 1}`" :invalid="Boolean(errorOf(position, 'income'))" />
                            <div v-if="errorOf(position, 'income')" class="ica-row__error" role="alert">{{ errorOf(position, 'income') }}</div>
                        </div>
                        <div>
                            <span class="ica-activity__cell-label">Tarifa (por mil)</span>
                            <IcaAmountField :editable="false" :shown="previews[position]?.rate_per_mil" :label="`Tarifa de la actividad ${position + 1}`" />
                        </div>
                        <div>
                            <span class="ica-activity__cell-label">Valor impuesto</span>
                            <IcaAmountField :editable="false" :shown="previews[position]?.tax" :label="`Impuesto de la actividad ${position + 1}`" />
                        </div>
                    </div>

                    <div class="ica-activity ica-activity--total">
                        <div>Total ingresos gravados</div>
                        <div>
                            <button type="button" class="ica-more" :disabled="rows.length >= MAX_ACTIVITY_ROWS" @click="addActivity">Más actividades</button>
                        </div>
                        <div>
                            <IcaAmountField :editable="false" :shown="String(totalIncome)" label="Total ingresos gravados" />
                        </div>
                        <div class="ica-activity__sum"><span class="ica-activity__label-inline">17. Total impuesto gravado</span></div>
                        <div>
                            <IcaAmountField :editable="false" :shown="activitiesTax" label="Total impuesto gravado (renglón 17)" />
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <IcaSheetRow number="18" :label="capacityLine.label" :error="errors['amounts.18']">
            <IcaAmountField v-model="capacityValue" :editable="capacityLine.editable" :shown="capacityLine.shown" label="Capacidad instalada (kW)" :invalid="Boolean(errors['amounts.18'])" />
        </IcaSheetRow>
        <IcaSheetRow number="19" :label="law56Line.label" :error="errors['amounts.19']">
            <IcaAmountField v-model="law56Value" :editable="law56Line.editable" :shown="law56Line.shown" label="Impuesto Ley 56 de 1981" :invalid="Boolean(errors['amounts.19'])" />
        </IcaSheetRow>
    </IcaSheetSection>
</template>
