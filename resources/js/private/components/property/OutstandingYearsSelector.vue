<script setup lang="ts">
import { computed } from 'vue';
import { formatCurrency } from '@/private/formatting';
import type { OutstandingYear } from '@/private/types/treasury/OutstandingYear';

const { years, requirePrescription = false } = defineProps<{
    years: OutstandingYear[];
    /** Only years that meet Estatuto Tributario art. 817's five-year term can be selected. */
    requirePrescription?: boolean;
}>();

const selected = defineModel<number[]>({ required: true });

const selectableYears = computed(() => years.filter((year) => !requirePrescription || year.prescribed));

const allSelected = computed(() => selectableYears.value.length > 0 && selected.value.length === selectableYears.value.length);

const selectedTotal = computed(() => years
    .filter((year) => selected.value.includes(year.fiscal_year))
    .reduce((sum, year) => sum + Number(year.total), 0));

function toggleAll(checked: boolean) {
    selected.value = checked ? selectableYears.value.map((year) => year.fiscal_year) : [];
}
</script>

<template>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th class="text-center" style="width: 2.5rem">
                        <input
                            class="form-check-input"
                            type="checkbox"
                            aria-label="Seleccionar todas las vigencias"
                            :checked="allSelected"
                            @change="toggleAll(($event.target as HTMLInputElement).checked)"
                        >
                    </th>
                    <th>Vigencia</th>
                    <th class="text-end">Impuesto y sobretasas</th>
                    <th class="text-end">Intereses</th>
                    <th class="text-end">Total</th>
                    <th v-if="requirePrescription">Art. 817</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="year in years" :key="year.fiscal_year">
                    <td class="text-center">
                        <input
                            :id="`year-${year.fiscal_year}`"
                            v-model="selected"
                            class="form-check-input"
                            type="checkbox"
                            :value="year.fiscal_year"
                            :disabled="requirePrescription && !year.prescribed"
                        >
                    </td>
                    <td><label :for="`year-${year.fiscal_year}`">{{ year.fiscal_year }}</label></td>
                    <td class="text-end">{{ formatCurrency(Number(year.total_value)) }}</td>
                    <td class="text-end">{{ formatCurrency(Number(year.total_interest)) }}</td>
                    <td class="text-end">{{ formatCurrency(Number(year.total)) }}</td>
                    <td v-if="requirePrescription">
                        <span v-if="year.prescribed" class="badge text-bg-success">Prescrita</span>
                        <span v-else class="badge text-bg-secondary">Menos de 5 años</span>
                    </td>
                </tr>
            </tbody>
            <tfoot>
                <tr class="fw-bold">
                    <td colspan="4" class="text-end">Total seleccionado</td>
                    <td class="text-end">{{ formatCurrency(selectedTotal) }}</td>
                    <td v-if="requirePrescription"></td>
                </tr>
            </tfoot>
        </table>
    </div>
</template>
