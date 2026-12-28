<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { ref, computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import { UiAlert, UiBadge, UiButton, UiInput, UiTable } from '@ideal10/stylebook';
import type { UiColumn } from '@ideal10/stylebook';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import { upsert, activeToggle, destroy } from '@/actions/App/Office/Http/Controllers/Treasury/InterestRateController';
import { formatFloat, monthList } from '@/office/formatting';
import type { InterestRate } from '@/office/types/treasury/settings/InterestRate';

const props = defineProps<{
    years: number[];
    matrix: Record<string, Record<string, InterestRate>>;
}>();

const months = monthList();
const monthAbbr = months.map((m) => m.name.slice(0, 3).replace(/\./, '').toUpperCase());

const localYears = ref<number[]>([]);
const newYearInput = ref<number | string>('');

const allYears = computed(() => {
    const combined = [...localYears.value, ...props.years];
    return [...new Set(combined)].sort();
});

const columns = computed<UiColumn[]>(() => [
    { key: 'year', label: 'Año', align: 'center', width: '70px' },
    ...monthAbbr.map((abbr, i) => ({ key: `m${i + 1}`, label: abbr, align: 'center' as const, width: '110px' })),
]);

const yearRows = computed(() => allYears.value.map((year) => ({ id: year, year })));

function addYear() {
    const y = Number(newYearInput.value);
    if (!y || allYears.value.includes(y)) {
        return;
    }
    localYears.value.push(y);
    newYearInput.value = '';
}

function getCell(year: number, month: number): InterestRate | undefined {
    return props.matrix[String(year)]?.[String(month)];
}

// --- Inline editing ---
const editingCell = ref<{ year: number; month: number } | null>(null);

const editForm = useForm({
    applies_in_year: 0,
    applies_in_month: 0,
    late_rate: 0 as number,
    current_rate: 0 as number,
});

function startEdit(year: number, month: number) {
    const cell = getCell(year, month);
    editForm.applies_in_year = year;
    editForm.applies_in_month = month;
    editForm.late_rate = cell?.late_rate ?? 0;
    editForm.current_rate = cell?.current_rate ?? 0;
    editingCell.value = { year, month };
}

function cancelEdit() {
    editingCell.value = null;
    editForm.reset();
}

function saveEdit() {
    editForm.post(upsert().url, {
        preserveScroll: true,
        onSuccess: () => {
            editingCell.value = null;
            editForm.reset();
        },
    });
}

function isEditing(year: number, month: number): boolean {
    return editingCell.value?.year === year && editingCell.value?.month === month;
}

function toggleCellActive(cell: InterestRate) {
    router.patch(activeToggle(cell), {}, { preserveScroll: true });
}

function deleteCell(cell: InterestRate) {
    router.delete(destroy(cell), { preserveScroll: true });
}

const { can } = usePermissions();
</script>

<template>
    <Layout title="Tasas de Interés">
        <UiAlert tone="info" message="Haz clic en cualquier celda para editar las tasas. Mor. = Moratorio, Cor. = Corriente."></UiAlert>

        <div v-if="can('treasury.interest_rates.manage')" class="flex items-center gap-2">
            <span class="text-note text-muted">Agregar año:</span>
            <UiInput
                v-model="newYearInput"
                class="w-28"
                type="number"
                :min="2000"
                :max="2100"
                placeholder="Ej: 2025"
                aria-label="Agregar año"
                @keydown.enter.prevent="addYear()"
            ></UiInput>
            <UiButton size="sm" label="+" @click="addYear()"></UiButton>
        </div>

        <UiTable :columns="columns" :rows="yearRows" row-key="year" empty="No hay tasas registradas.">
            <template #cell-year="{ row }">
                <span class="font-semibold">{{ row.year }}</span>
            </template>

            <template v-for="month in 12" :key="month" #[`cell-m${month}`]="{ row }">
                <!-- Inline edit form -->
                <div v-if="isEditing(row.year, month)" class="flex flex-col gap-1">
                    <UiInput v-model="editForm.late_rate" type="number" step="0.01" min="0" prefix="Mor." aria-label="Tasa moratoria"></UiInput>
                    <UiInput v-model="editForm.current_rate" type="number" step="0.01" min="0" prefix="Cor." aria-label="Tasa corriente"></UiInput>
                    <div class="flex gap-1">
                        <UiButton variant="primary" size="sm" label="Guardar" :disabled="editForm.processing" @click="saveEdit()"></UiButton>
                        <UiButton size="sm" label="X" @click="cancelEdit()"></UiButton>
                    </div>
                    <div v-if="editForm.errors.late_rate || editForm.errors.current_rate" class="text-caption text-danger">
                        {{ editForm.errors.late_rate ?? editForm.errors.current_rate }}
                    </div>
                </div>

                <!-- Empty cell -->
                <div v-else-if="!getCell(row.year, month)" class="text-center">
                    <UiButton v-if="can('treasury.interest_rates.manage')" size="sm" label="+" @click="startEdit(row.year, month)"></UiButton>
                </div>

                <!-- Filled cell -->
                <div v-else class="flex flex-col gap-1">
                    <div
                        :class="can('treasury.interest_rates.manage') ? 'cursor-pointer' : ''"
                        @click="can('treasury.interest_rates.manage') && startEdit(row.year, month)"
                    >
                        <div class="flex items-center gap-1 text-caption">
                            <UiBadge :tone="getCell(row.year, month)!.is_active ? 'success' : 'neutral'" dot></UiBadge>
                            <span>{{ formatFloat(getCell(row.year, month)!.late_rate) }}% mor.</span>
                        </div>
                        <div class="text-caption pl-3">{{ formatFloat(getCell(row.year, month)!.current_rate) }}% cor.</div>
                    </div>
                    <div v-if="can('treasury.interest_rates.manage')" class="flex gap-1" @click.stop>
                        <UiButton
                            size="sm"
                            :title="getCell(row.year, month)!.is_active ? 'Desactivar' : 'Activar'"
                            :label="getCell(row.year, month)!.is_active ? 'Act.' : 'Inact.'"
                            @click="toggleCellActive(getCell(row.year, month)!)"
                        ></UiButton>
                        <ConfirmAction
                            label="Elim."
                            variant="danger"
                            size="sm"
                            @confirm="deleteCell(getCell(row.year, month)!)"
                        ></ConfirmAction>
                    </div>
                </div>
            </template>
        </UiTable>
    </Layout>
</template>
