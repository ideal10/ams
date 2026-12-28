<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { ref, computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
import { UiBadge, UiButton, UiCheckbox, UiPanel, UiTable, type UiColumn } from '@ideal10/stylebook';
import ActionButton from '@/office/components/actions/ActionButton.vue';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import NumberInput from '@/office/components/forms/inputs/NumberInput.vue';
import SelectInput from '@/office/components/forms/inputs/SelectInput.vue';
import BooleanInput from '@/office/components/forms/inputs/BooleanInput.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import { update } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptController';
import { create as createRate, edit as editRate, destroy as destroyRate } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptRateController';
import { formatFloat } from '@/office/formatting';
import { capTypeLabels, rateSettingTypeLabels, buildCapDetail, filterTypeShortLabels, buildFilterDetail, buildRatePeriodDetail } from '@/office/formatting/propertyTaxModifiers';
import type { PropertyTaxConcept } from '@/office/types/treasury/settings/PropertyTaxConcept';
import type { PropertyTaxStatute } from '@/office/types/treasury/settings/PropertyTaxStatute';
import type { PropertyTaxConceptRate } from '@/office/types/treasury/settings/PropertyTaxConceptRate';
import type { PropertyTaxConceptRateFilter } from '@/office/types/treasury/settings/PropertyTaxConceptRateFilter';
import type { PropertyTaxConceptCap } from '@/office/types/treasury/settings/PropertyTaxConceptCap';
import conceptsRoutes from '@/routes/office/treasury/property_tax_settings/concepts';

const props = defineProps<{
    concept: PropertyTaxConcept & {
        statute?: PropertyTaxStatute;
        rates?: (PropertyTaxConceptRate & { filters?: PropertyTaxConceptRateFilter[] })[];
    };
    statutes: Pick<PropertyTaxStatute, 'id' | 'name'>[];
    concepts: { id: number; type: string; statute_id: number }[];
    conceptCaps: (Pick<PropertyTaxConceptCap, 'id' | 'type' | 'values' | 'priority'>)[];
    propertyTypes: { id: number; name: string; code: string }[];
    economicDestinations: { id: number; name: string }[];
    fiscalUnitRanges: { id: number; name: string }[];
}>();

const rateTypeOptions = [
    { value: 'property', label: rateSettingTypeLabels.property },
    { value: 'fire_department', label: rateSettingTypeLabels.fire_department },
    { value: 'environmental', label: rateSettingTypeLabels.environmental },
    { value: 'street_lighting', label: rateSettingTypeLabels.street_lighting },
];

const form = useForm({
    type: props.concept.type,
    min_value: props.concept.min_value !== null ? Number(props.concept.min_value) : null,
    has_incentive_discount: props.concept.has_incentive_discount,
    has_interest: props.concept.has_interest,
    has_interest_discount: props.concept.has_interest_discount,
    statute_id: props.concept.statute?.id ?? null as number | null,
    cap_ids: (props.concept.caps ?? []).map((c) => c.id!),
    parent_concept_id: props.concept.parent?.id ?? null,
    parent_concept_type: props.concept.parent_concept_type,
});

// Only concepts in the same statute can realistically resolve as a parent —
// the calculator only considers concepts loaded for the current statute.
const parentConceptOptions = computed(() => props.concepts
    .filter((c) => c.statute_id === form.statute_id)
    .map((c) => ({ value: c.id, label: `${rateSettingTypeLabels[c.type] ?? c.type} (#${c.id})` })));

// Hover popover for each rate's filter badges
const hoveredModifier = ref<{ label: string; detail: string } | null>(null);
const popoverPos = ref({ x: 0, y: 0 });

function showPopover(e: MouseEvent, label: string, detail: string) {
    hoveredModifier.value = { label, detail };
    popoverPos.value = { x: e.clientX + 14, y: e.clientY - 8 };
}

function filterDetail(f: PropertyTaxConceptRateFilter): string {
    return buildFilterDetail(f, {
        propertyTypes: props.propertyTypes,
        economicDestinations: props.economicDestinations,
        fiscalUnitRanges: props.fiscalUnitRanges,
    });
}

const { can } = usePermissions();

const rateColumns: UiColumn[] = [
    { key: 'value', label: 'Valor', align: 'right', format: (value) => formatFloat(value) },
    { key: 'divisor', label: 'Divisor', align: 'right', format: (value) => String(value ?? '—') },
    { key: 'effective_rate', label: 'Tasa efectiva', align: 'right' },
    { key: 'filters', label: 'Filtros' },
    { key: 'period', label: 'Vigencia (opcional)', format: (_, row) => buildRatePeriodDetail(row) },
    { key: 'actions', label: 'Acciones', fit: true },
];

function openRate(rate: PropertyTaxConceptRate): void {
    if (can('treasury.concepts.manage')) {
        router.get(editRate(rate));
    }
}
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.concepts.create" :create-href="conceptsRoutes.create().url" :back-href="conceptsRoutes.index().url" :layout="PropertyTax" title="Editar Tarifa Predial" :form="form" @submit="form.put(update(concept).url)">
        <FormSection title="Configuración">
            <FormField id="statute-id" label="Estatuto" :error="form.errors.statute_id" required>
                <SelectInput id="statute-id" v-model="form.statute_id" :options="statutes.map(s => ({ value: s.id!, label: s.name }))"></SelectInput>
            </FormField>
            <FormField id="type" label="Tipo" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="rateTypeOptions"></SelectInput>
            </FormField>
            <FormField id="min-value" label="Valor mínimo" :error="form.errors.min_value">
                <NumberInput id="min-value" v-model="form.min_value" :min="0"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection title="Opciones">
            <BooleanInput id="has-incentive-discount" label="Descuento incentivo" v-model="form.has_incentive_discount"></BooleanInput>
            <BooleanInput id="has-interest" label="Aplica interés" v-model="form.has_interest"></BooleanInput>
            <BooleanInput id="has-interest-discount" label="Descuento de interés" v-model="form.has_interest_discount"></BooleanInput>
        </FormSection>

        <FormSection title="Concepto padre (opcional)">
            <p class="ui-span-full text-note text-muted">
                Úsalo cuando este concepto es un recargo calculado sobre el resultado de otro (por ejemplo, bomberil o ambiental sobre el predial). Si eliges un concepto específico, tiene prioridad sobre el tipo; el tipo es principalmente para datos migrados donde no se enlazó un concepto concreto.
            </p>
            <FormField id="parent-concept-id" label="Concepto padre" :error="form.errors.parent_concept_id">
                <SelectInput id="parent-concept-id" v-model="form.parent_concept_id" :options="parentConceptOptions" placeholder="— Ninguno —"></SelectInput>
            </FormField>
            <FormField id="parent-concept-type" label="Tipo de concepto padre" :error="form.errors.parent_concept_type">
                <SelectInput id="parent-concept-type" v-model="form.parent_concept_type" :options="rateTypeOptions" placeholder="— Ninguno —"></SelectInput>
            </FormField>
        </FormSection>

        <FormSection v-if="conceptCaps.length > 0" title="Topes">
            <FormField id="cap-ids" label="Topes aplicables" :span="3">
                <div class="flex flex-col gap-1">
                    <UiCheckbox
                        v-for="cap in conceptCaps"
                        :key="cap.id"
                        v-model="form.cap_ids"
                        :value="cap.id"
                        :label="capTypeLabels[cap.type] ?? cap.type"
                        :description="`${buildCapDetail(cap)} — Prioridad: ${cap.priority}`"
                    ></UiCheckbox>
                </div>
            </FormField>
        </FormSection>

        <UiPanel :title="`Tarifas (${concept.rates?.length ?? 0})`">
            <template v-if="can('treasury.concepts.manage')" #actions>
                <UiButton variant="primary" size="sm" icon="add" label="Agregar tarifa" @click="router.get(createRate(concept))"></UiButton>
            </template>

            <div class="flex flex-col gap-3">
                <p class="text-note text-muted">
                    Un concepto puede tener varias tarifas que aplican al mismo tiempo a
                    distintos predios según sus filtros (por ejemplo, una tarifa para
                    predios residenciales y otra para comerciales). La vigencia es
                    opcional y solo se usa en el caso excepcional de que el valor
                    cambie a mitad de un período.
                </p>

                <UiTable
                    v-if="concept.rates?.length"
                    openable
                    :columns="rateColumns"
                    :rows="concept.rates"
                    @open="openRate"
                >
                    <template #cell-effective_rate="{ row }">
                        <span class="text-muted">{{ row.divisor ? `${formatFloat((row.value / row.divisor) * 100)}%` : '—' }}</span>
                    </template>
                    <template #cell-filters="{ row }">
                        <span class="inline-flex flex-wrap gap-1">
                            <span
                                v-for="f in row.filters"
                                :key="f.id"
                                class="cursor-default"
                                @mouseenter="(e) => showPopover(e as MouseEvent, filterTypeShortLabels[f.type] ?? f.type, filterDetail(f))"
                                @mouseleave="hoveredModifier = null"
                            >
                                <UiBadge tone="info" :label="filterTypeShortLabels[f.type] ?? f.type"></UiBadge>
                            </span>
                            <span v-if="!row.filters?.length" class="text-muted">—</span>
                        </span>
                    </template>
                    <template #cell-actions="{ row }">
                        <div class="flex items-center gap-1">
                            <ActionButton v-if="can('treasury.concepts.manage')" label="Editar" @click="router.get(editRate(row))"></ActionButton>
                            <ConfirmAction
                                permission="treasury.concepts.manage"
                                label="Eliminar"
                                message="¿Eliminar esta tarifa?"
                                @confirm="router.delete(destroyRate(row))"
                            ></ConfirmAction>
                        </div>
                    </template>
                </UiTable>
                <p v-else class="text-note text-muted">Este concepto no tiene tarifas. Agrega una para que pueda aplicarse en los cálculos.</p>
            </div>
        </UiPanel>
    </FormPage>

    <!-- Hover popover (teleported to body to avoid overflow clipping) -->
    <Teleport to="body">
        <div
            v-if="hoveredModifier"
            class="pointer-events-none fixed z-50 max-w-xs rounded-panel border border-line bg-surface px-2 py-1 text-note shadow-card"
            :style="{ top: popoverPos.y + 'px', left: popoverPos.x + 'px' }"
        >
            <div class="mb-1 font-semibold">{{ hoveredModifier.label }}</div>
            <div class="text-muted">{{ hoveredModifier.detail }}</div>
        </div>
    </Teleport>
</template>
