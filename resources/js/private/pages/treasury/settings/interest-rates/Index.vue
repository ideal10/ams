<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { ref, computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ConfirmAction from '@/private/components/actions/ConfirmAction.vue';
import { upsert, activeToggle, destroy } from '@/actions/App/Private/Http/Controllers/Treasury/InterestRateController';
import { formatFloat, monthList } from '@/private/formatting';
import type { InterestRate } from '@/private/types/treasury/settings/InterestRate';

const props = defineProps<{
    years: number[];
    matrix: Record<string, Record<string, InterestRate>>;
}>();

const months = monthList();
const monthAbbr = months.map((m) => m.name.slice(0, 3).replace(/\./, '').toUpperCase());

const localYears = ref<number[]>([]);
const newYearInput = ref<number | null>(null);

const allYears = computed(() => {
    const combined = [...localYears.value, ...props.years];
    return [...new Set(combined)].sort();
});

function addYear() {
    const y = newYearInput.value;
    if (!y || allYears.value.includes(y)) {
        return;
    }
    localYears.value.push(y);
    newYearInput.value = null;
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
    editForm.post(upsert(), {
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

<style scoped>
.rate-cell-clickable { cursor: pointer; }
.rate-cell-text { font-size: 0.7rem; line-height: 1.2; }
.rate-input-label { font-size: 0.7rem; }
.rate-error-text { font-size: 0.65rem; }
.rate-action-btn { font-size: 0.6rem; padding: 1px 4px; }
</style>

<template>
    <Layout title="Tasas de Interés">
        <p class="text-muted small mt-2">
            Haz clic en cualquier celda para editar las tasas. Mor. = Moratorio, Cor. = Corriente.
        </p>

        <div v-if="can('treasury.interest_rates.manage')" class="d-flex align-items-center gap-2">
            <span class="text-muted small">Agregar año:</span>
            <input
                v-model.number="newYearInput"
                class="form-control form-control-sm"
                type="number"
                :min="2000"
                :max="2100"
                placeholder="Ej: 2025"
                style="width: 100px;"
                @keydown.enter.prevent="addYear()"
            >
            <button type="button" class="btn btn-sm btn-outline-primary" @click="addYear()">+</button>
        </div>

        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle" style="min-width: 900px;">
                <thead class="table-light">
                    <tr>
                        <th class="text-center" style="width: 70px;">Año</th>
                        <th v-for="(abbr, i) in monthAbbr" :key="i" class="text-center" style="min-width: 90px;">
                            {{ abbr }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="year in allYears" :key="year">
                        <td class="text-center fw-semibold">{{ year }}</td>
                        <td v-for="month in 12" :key="month" class="p-1">
                            <!-- Inline edit form -->
                            <template v-if="isEditing(year, month)">
                                <div class="d-flex flex-column gap-1">
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text rate-input-label">Mor.</span>
                                        <input
                                            v-model.number="editForm.late_rate"
                                            class="form-control form-control-sm"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            style="width: 60px;"
                                        >
                                    </div>
                                    <div class="input-group input-group-sm">
                                        <span class="input-group-text rate-input-label">Cor.</span>
                                        <input
                                            v-model.number="editForm.current_rate"
                                            class="form-control form-control-sm"
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            style="width: 60px;"
                                        >
                                    </div>
                                    <div class="d-flex gap-1">
                                        <button type="button" class="btn btn-xs btn-primary flex-fill badge-xs" :disabled="editForm.processing" @click="saveEdit()">
                                            Guardar
                                        </button>
                                        <button type="button" class="btn btn-xs btn-outline-secondary badge-xs" @click="cancelEdit()">
                                            X
                                        </button>
                                    </div>
                                    <div v-if="editForm.errors.late_rate || editForm.errors.current_rate" class="text-danger rate-error-text">
                                        {{ editForm.errors.late_rate ?? editForm.errors.current_rate }}
                                    </div>
                                </div>
                            </template>

                            <!-- Empty cell -->
                            <template v-else-if="!getCell(year, month)">
                                <div class="text-center">
                                    <button
                                        v-if="can('treasury.interest_rates.manage')"
                                        type="button"
                                        class="btn btn-sm btn-outline-secondary badge-xs"
                                        @click="startEdit(year, month)"
                                    >+</button>
                                </div>
                            </template>

                            <!-- Filled cell -->
                            <template v-else>
                                <div class="position-relative rate-cell-clickable" @click="can('treasury.interest_rates.manage') && startEdit(year, month)">
                                    <div class="d-flex align-items-center gap-1 mb-1">
                                        <span
                                            :class="['status-dot--xs', getCell(year, month)!.is_active ? 'bg-success' : 'bg-secondary']"
                                        ></span>
                                        <span class="rate-cell-text">
                                            {{ formatFloat(getCell(year, month)!.late_rate) }}% mor.
                                        </span>
                                    </div>
                                    <div class="rate-cell-text" style="padding-left: 10px;">
                                        {{ formatFloat(getCell(year, month)!.current_rate) }}% cor.
                                    </div>
                                </div>
                                <div v-if="can('treasury.interest_rates.manage')" class="d-flex gap-1 mt-1" @click.stop>
                                    <button
                                        type="button"
                                        class="btn btn-outline-secondary rate-action-btn"
                                        :title="getCell(year, month)!.is_active ? 'Desactivar' : 'Activar'"
                                        @click="toggleCellActive(getCell(year, month)!)"
                                    >
                                        {{ getCell(year, month)!.is_active ? 'Act.' : 'Inact.' }}
                                    </button>
                                    <ConfirmAction
                                        label="Elim."
                                        variant="danger"
                                        size="sm"
                                        @confirm="deleteCell(getCell(year, month)!)"
                                    ></ConfirmAction>
                                </div>
                            </template>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Layout>
</template>
