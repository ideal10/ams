<script setup lang="ts">
import { ref, reactive } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import SelectInput from '@/office/components/forms/inputs/SelectInput.vue';
import NumberInput from '@/office/components/forms/inputs/NumberInput.vue';
import { update, debug as debugCap } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptCapController';
import { formatFloat } from '@/office/formatting';
import type { PropertyTaxConceptCap } from '@/office/types/treasury/settings/PropertyTaxConceptCap';
import conceptCapsRoutes from '@/routes/office/treasury/property_tax_settings/concept_caps';

const props = defineProps<{
    conceptCap: PropertyTaxConceptCap;
    typeLabels: Record<string, string>;
}>();

const typeOptions = Object.entries(props.typeLabels).map(([value, label]) => ({ value, label }));

const form = useForm({
    type: props.conceptCap.type as string,
    percentage: props.conceptCap.values[0] ?? null,
    priority: props.conceptCap.priority,
});

// Debug panel
type DebugCondition = { key: string; label: string; passed: boolean };
type DebugResult = { applied: boolean; original: number; capped: number; reduction: number; conditions: DebugCondition[] };

const debugVisible = ref(false);
const debugLoading = ref(false);
const debugResult = ref<DebugResult | null>(null);
const debugInput = reactive({
    base_amount: null as number | null,
    previous_amount: null as number | null,
    economic_destination_code: '' as string,
    is_new_construction: false,
    is_large_rural_property: false,
    previous_year_bound_law44: false,
    applies_backlog: false,
});

async function runDebug() {
    debugLoading.value = true;
    debugResult.value = null;
    try {
        const csrfToken = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
        const response = await fetch(debugCap.url(props.conceptCap), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                Accept: 'application/json',
            },
            body: JSON.stringify(debugInput),
        });
        debugResult.value = await response.json() as DebugResult;
    } finally {
        debugLoading.value = false;
    }
}
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.concept_caps.create" :create-href="conceptCapsRoutes.create().url" :back-href="conceptCapsRoutes.index().url" :layout="PropertyTax" title="Editar Tope de Tarifa" :form="form" @submit="form.put(update(conceptCap))">
        <FormSection>
            <FormField id="type" label="Tipo de tope" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="typeOptions"></SelectInput>
            </FormField>
            <FormField id="percentage" label="Porcentaje (%)" :error="form.errors.percentage" required>
                <NumberInput id="percentage" v-model="form.percentage" :min="0" :step="0.01"></NumberInput>
            </FormField>
            <FormField id="priority" label="Prioridad" :error="form.errors.priority" required>
                <NumberInput id="priority" v-model="form.priority" :min="1"></NumberInput>
                <p class="small text-muted mt-1 mb-0">Número menor = mayor prioridad. Los topes se aplican de menor a mayor prioridad.</p>
            </FormField>
        </FormSection>

        <!-- Debug panel (outside form submission) -->
        <div class="card mt-2">
            <div
                class="card-header card-header-toggle d-flex justify-content-between align-items-center"
                @click="debugVisible = !debugVisible"
            >
                <span class="fw-semibold small">Probar tope</span>
                <span class="text-muted small">{{ debugVisible ? '▲ Ocultar' : '▼ Mostrar' }}</span>
            </div>
            <div v-show="debugVisible" class="card-body">
                <p class="text-muted small mb-3">
                    Ingresa los montos para simular si este tope (en su estado <em>guardado</em>) se aplicaría y cuál sería el valor ajustado.
                </p>
                <div class="row g-2 mb-3">
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Monto base actual</label>
                        <input v-model.number="debugInput.base_amount" type="number" class="form-control form-control-sm" :min="0" step="0.01">
                        <p class="small text-muted mt-1 mb-0">Impuesto calculado antes del tope.</p>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Monto año anterior</label>
                        <input v-model.number="debugInput.previous_amount" type="number" class="form-control form-control-sm" :min="0" step="0.01">
                        <p class="small text-muted mt-1 mb-0">Total del mismo tipo en el avalúo anterior.</p>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Código destino</label>
                        <select v-model="debugInput.economic_destination_code" class="form-select form-select-sm">
                            <option value="">— Otro —</option>
                            <option value="R">R — Residencial</option>
                            <option value="S">S — VIS</option>
                        </select>
                        <p class="small text-muted mt-1 mb-0">Relevante para Ley 1995.</p>
                    </div>
                    <div class="col-md-3 d-flex align-items-end pb-1">
                        <div class="form-check">
                            <input id="is-new-construction" v-model="debugInput.is_new_construction" class="form-check-input" type="checkbox">
                            <label for="is-new-construction" class="form-check-label small">Nueva construcción</label>
                        </div>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-md-4">
                        <div class="form-check">
                            <input id="is-large-rural-property" v-model="debugInput.is_large_rural_property" class="form-check-input" type="checkbox">
                            <label for="is-large-rural-property" class="form-check-label small">Predio rural ≥100 ha (Ley 1995)</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check">
                            <input id="previous-year-bound-law44" v-model="debugInput.previous_year_bound_law44" class="form-check-input" type="checkbox">
                            <label for="previous-year-bound-law44" class="form-check-label small">Ley 44 aplicó el año anterior</label>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-check">
                            <input id="applies-backlog" v-model="debugInput.applies_backlog" class="form-check-input" type="checkbox">
                            <label for="applies-backlog" class="form-check-label small">Simular "Aplica Rezago" del estatuto</label>
                        </div>
                    </div>
                </div>

                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    :disabled="debugLoading"
                    @click="runDebug"
                >
                    {{ debugLoading ? 'Calculando…' : 'Simular tope' }}
                </button>

                <div v-if="debugResult !== null" class="mt-3">
                    <p class="small fw-semibold mb-1">Condiciones evaluadas</p>
                    <ul class="list-unstyled small mb-3">
                        <li v-for="condition in debugResult.conditions" :key="condition.key" :class="condition.passed ? 'text-success' : 'text-danger'">
                            {{ condition.passed ? '✓' : '✗' }} {{ condition.label }}
                        </li>
                    </ul>

                    <div v-if="debugResult.applied" class="alert alert-success py-2 small mb-0">
                        <strong>Tope aplicado.</strong> El valor fue reducido de
                        <strong>{{ formatFloat(debugResult.original) }}</strong> a
                        <strong>{{ formatFloat(debugResult.capped) }}</strong>
                        (reducción: {{ formatFloat(debugResult.reduction) }}).
                    </div>
                    <div v-else class="alert alert-info py-2 small mb-0">
                        <strong>Tope no aplicado.</strong> El monto base (<strong>{{ formatFloat(debugResult.original) }}</strong>) no fue limitado — revisa las condiciones anteriores. Sin cambios.
                    </div>
                </div>
            </div>
        </div>
    </FormPage>
</template>
