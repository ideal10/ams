<script setup lang="ts">
import { ref, reactive } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { UiAlert, UiButton, UiCheckbox, UiFormGrid, UiPanel, UiSelect } from '@ideal10/stylebook';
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
const destinationCodeOptions = [
    { value: '', label: '— Otro —' },
    { value: 'R', label: 'R — Residencial' },
    { value: 'S', label: 'S — VIS' },
];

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
    <FormPage create-route="office.treasury.property_tax_settings.concept_caps.create" :create-href="conceptCapsRoutes.create().url" :back-href="conceptCapsRoutes.index().url" :layout="PropertyTax" title="Editar Tope de Tarifa" :form="form" @submit="form.put(update(conceptCap).url)">
        <FormSection>
            <FormField id="type" label="Tipo de tope" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="typeOptions"></SelectInput>
            </FormField>
            <FormField id="percentage" label="Porcentaje (%)" :error="form.errors.percentage" required>
                <NumberInput id="percentage" v-model="form.percentage" :min="0" :step="0.01"></NumberInput>
            </FormField>
            <FormField id="priority" label="Prioridad" :error="form.errors.priority" hint="Número menor = mayor prioridad. Los topes se aplican de menor a mayor prioridad." required>
                <NumberInput id="priority" v-model="form.priority" :min="1"></NumberInput>
            </FormField>
        </FormSection>

        <!-- Debug panel (outside form submission) -->
        <UiPanel title="Probar tope">
            <template #actions>
                <UiButton variant="link" size="sm" :label="debugVisible ? '▲ Ocultar' : '▼ Mostrar'" @click="debugVisible = !debugVisible"></UiButton>
            </template>

            <div v-show="debugVisible" class="flex flex-col gap-3">
                <p class="text-note text-muted">
                    Ingresa los montos para simular si este tope (en su estado <em>guardado</em>) se aplicaría y cuál sería el valor ajustado.
                </p>

                <UiFormGrid :columns="4">
                    <FormField id="debug-base-amount" label="Monto base actual" hint="Impuesto calculado antes del tope.">
                        <NumberInput id="debug-base-amount" v-model="debugInput.base_amount" :min="0" :step="0.01"></NumberInput>
                    </FormField>
                    <FormField id="debug-previous-amount" label="Monto año anterior" hint="Total del mismo tipo en el avalúo anterior.">
                        <NumberInput id="debug-previous-amount" v-model="debugInput.previous_amount" :min="0" :step="0.01"></NumberInput>
                    </FormField>
                    <UiSelect
                        id="debug-destination-code"
                        v-model="debugInput.economic_destination_code"
                        label="Código destino"
                        hint="Relevante para Ley 1995."
                        :options="destinationCodeOptions"
                    ></UiSelect>
                </UiFormGrid>

                <div class="flex flex-wrap gap-x-6 gap-y-2">
                    <UiCheckbox v-model="debugInput.is_new_construction" label="Nueva construcción"></UiCheckbox>
                    <UiCheckbox v-model="debugInput.is_large_rural_property" label="Predio rural ≥100 ha (Ley 1995)"></UiCheckbox>
                    <UiCheckbox v-model="debugInput.previous_year_bound_law44" label="Ley 44 aplicó el año anterior"></UiCheckbox>
                    <UiCheckbox v-model="debugInput.applies_backlog" label="Simular &quot;Aplica Rezago&quot; del estatuto"></UiCheckbox>
                </div>

                <div>
                    <UiButton size="sm" :disabled="debugLoading" :label="debugLoading ? 'Calculando…' : 'Simular tope'" @click="runDebug"></UiButton>
                </div>

                <div v-if="debugResult !== null" class="flex flex-col gap-2">
                    <p class="font-semibold">Condiciones evaluadas</p>
                    <ul class="flex flex-col gap-0.5">
                        <li v-for="condition in debugResult.conditions" :key="condition.key" :class="condition.passed ? 'text-success-text' : 'text-danger-text'">
                            {{ condition.passed ? '✓' : '✗' }} {{ condition.label }}
                        </li>
                    </ul>

                    <UiAlert v-if="debugResult.applied" tone="success">
                        <strong>Tope aplicado.</strong> El valor fue reducido de
                        <strong>{{ formatFloat(debugResult.original) }}</strong> a
                        <strong>{{ formatFloat(debugResult.capped) }}</strong>
                        (reducción: {{ formatFloat(debugResult.reduction) }}).
                    </UiAlert>
                    <UiAlert v-else tone="info">
                        <strong>Tope no aplicado.</strong> El monto base (<strong>{{ formatFloat(debugResult.original) }}</strong>) no fue limitado — revisa las condiciones anteriores. Sin cambios.
                    </UiAlert>
                </div>
            </div>
        </UiPanel>
    </FormPage>
</template>
