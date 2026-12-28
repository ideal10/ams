<script setup lang="ts">
import { computed } from 'vue';
import { formatDate } from '@/counter/formatting';
import type { IcaPortalOption } from '@/counter/types/IcaTax';

/**
 * The top of the form: entity, title, the "300" badge, and the cells that
 * say which return this is (department, municipality, year, form, option
 * of use). Year, form and activity type are the taxpayer's choices.
 */
const props = defineProps<{
    entityName: string;
    entityIdentification: string | null;
    department: string | null;
    municipality: string;
    isDraft: boolean;
    isWithholding: boolean;
    formTypes: IcaPortalOption[];
    activityTypes: IcaPortalOption[];
    maxYear: number;
    /** When the return is due, from the calendar; null when it has none. */
    dueOn?: string | null;
    errors: Record<string, string | undefined>;
}>();

const formType = defineModel<string>('formType', { required: true });
const fiscalYear = defineModel<number>('fiscalYear', { required: true });
const period = defineModel<number | null>('period', { required: true });
const activityType = defineModel<string>('activityType', { required: true });

const hasChoice = computed(() => props.formTypes.length > 1);
</script>

<template>
    <div>
        <header class="ica-head">
            <div>
                <p class="ica-head__entity">{{ entityName }}</p>
                <p class="ica-head__title">Formulario único nacional de declaración y pago del impuesto de industria y comercio</p>
                <p v-if="entityIdentification" class="ica-head__nit">Nit: {{ entityIdentification }}</p>
            </div>
            <div class="ica-head__badge" aria-label="Formulario 300">300</div>
        </header>

        <div class="ica-box">
            <div class="ica-cells">
                <div class="ica-cell" style="--span: 3">
                    <span class="ica-cell__label">Departamento</span>
                    <output class="ica-field ica-field--readonly ica-field--center">{{ department ?? '—' }}</output>
                </div>
                <div class="ica-cell" style="--span: 3">
                    <span class="ica-cell__label">Municipio o distrito</span>
                    <output class="ica-field ica-field--readonly ica-field--center">{{ municipality }}</output>
                </div>
                <div class="ica-cell" style="--span: 2">
                    <label class="ica-cell__label" for="fiscal_year">Año gravable</label>
                    <input
                        id="fiscal_year"
                        v-model.number="fiscalYear"
                        type="number"
                        min="2000"
                        :max="maxYear"
                        class="ica-field ica-field--center"
                        :class="{ 'ica-field--invalid': errors.fiscal_year }"
                        :disabled="isDraft"
                        :aria-invalid="Boolean(errors.fiscal_year) || undefined"
                    >
                </div>
                <div class="ica-cell" style="--span: 4">
                    <label class="ica-cell__label" for="form_type">Formulario</label>
                    <select id="form_type" v-model="formType" class="ica-field ica-field--center" :disabled="isDraft || !hasChoice">
                        <option v-for="type in formTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                    </select>
                </div>
            </div>
            <div v-if="errors.fiscal_year" class="ica-row__error" role="alert">{{ errors.fiscal_year }}</div>

            <div class="ica-cells ica-cells--bordered">
                <div class="ica-cell ica-cell--bare" style="--span: 3">Opción de uso</div>
                <div class="ica-cell" style="--span: 3">
                    <span class="ica-cell__label">Declaración inicial</span>
                    <span class="ica-field ica-field--readonly ica-field--center"><span class="ica-check ica-check--on" role="img" aria-label="Seleccionada"></span></span>
                </div>
                <div class="ica-cell" style="--span: 3">
                    <span class="ica-cell__label">Solo pago</span>
                    <span class="ica-field ica-field--readonly ica-field--center"><span class="ica-check" role="img" aria-label="No seleccionada"></span></span>
                </div>
                <div class="ica-cell" style="--span: 3">
                    <span class="ica-cell__label">Declaración de corrección</span>
                    <span class="ica-field ica-field--readonly ica-field--center"><span class="ica-check" role="img" aria-label="No seleccionada"></span></span>
                </div>
            </div>

            <div class="ica-cells">
                <div v-if="isWithholding" class="ica-cell" style="--span: 3">
                    <label class="ica-cell__label" for="period">Mes</label>
                    <input
                        id="period"
                        v-model.number="period"
                        type="number"
                        min="1"
                        max="12"
                        class="ica-field ica-field--center"
                        :class="{ 'ica-field--invalid': errors.period }"
                        :aria-invalid="Boolean(errors.period) || undefined"
                    >
                    <div v-if="errors.period" class="ica-row__error" role="alert">{{ errors.period }}</div>
                </div>
                <div v-else class="ica-cell" style="--span: 3">
                    <label class="ica-cell__label" for="activity_type">Tipo de actividad</label>
                    <select id="activity_type" v-model="activityType" class="ica-field ica-field--center">
                        <option v-for="type in activityTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                    </select>
                </div>
                <div class="ica-cell" style="--span: 3">
                    <span class="ica-cell__label">Fecha máxima de presentación</span>
                    <output class="ica-field ica-field--readonly ica-field--center">{{ dueOn ? formatDate(new Date(`${dueOn}T00:00:00`)) : '—' }}</output>
                </div>
                <div class="ica-cell" style="--span: 6">
                    <span class="ica-cell__label">Número de formulario</span>
                    <output class="ica-field ica-field--readonly ica-field--center">Se asigna al presentar</output>
                </div>
            </div>
        </div>
    </div>
</template>
