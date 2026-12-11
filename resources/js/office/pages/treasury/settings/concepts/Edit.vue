<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { ref, computed } from 'vue';
import { router, useForm } from '@inertiajs/vue3';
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

function toggleCap(id: number) {
    const idx = form.cap_ids.indexOf(id);
    idx === -1 ? form.cap_ids.push(id) : form.cap_ids.splice(idx, 1);
}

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
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.concepts.create" :create-href="conceptsRoutes.create().url" :back-href="conceptsRoutes.index().url" :layout="PropertyTax" title="Editar Tarifa Predial" :form="form" @submit="form.put(update(concept))">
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
            <FormField id="has-incentive-discount" label="">
                <BooleanInput id="has-incentive-discount" label="Descuento incentivo" v-model="form.has_incentive_discount"></BooleanInput>
            </FormField>
            <FormField id="has-interest" label="">
                <BooleanInput id="has-interest" label="Aplica interés" v-model="form.has_interest"></BooleanInput>
            </FormField>
            <FormField id="has-interest-discount" label="">
                <BooleanInput id="has-interest-discount" label="Descuento de interés" v-model="form.has_interest_discount"></BooleanInput>
            </FormField>
        </FormSection>

        <FormSection title="Concepto padre (opcional)">
            <p class="text-muted small">
                Úsalo cuando este concepto es un recargo calculado sobre el
                resultado de otro (por ejemplo, bomberil o ambiental sobre el
                predial). Si eliges un concepto específico, tiene prioridad
                sobre el tipo; el tipo es principalmente para datos migrados
                donde no se enlazó un concepto concreto.
            </p>
            <FormField id="parent-concept-id" label="Concepto padre" :error="form.errors.parent_concept_id">
                <SelectInput id="parent-concept-id" v-model="form.parent_concept_id" :options="parentConceptOptions" placeholder="— Ninguno —"></SelectInput>
            </FormField>
            <FormField id="parent-concept-type" label="Tipo de concepto padre" :error="form.errors.parent_concept_type">
                <SelectInput id="parent-concept-type" v-model="form.parent_concept_type" :options="rateTypeOptions" placeholder="— Ninguno —"></SelectInput>
            </FormField>
        </FormSection>

        <FormSection v-if="conceptCaps.length > 0" title="Topes">
            <FormField id="cap-ids" label="Topes aplicables">
                <div class="d-flex flex-column gap-1">
                    <div v-for="cap in conceptCaps" :key="cap.id" class="form-check">
                        <input
                            :id="`cap-${cap.id}`"
                            class="form-check-input"
                            type="checkbox"
                            :value="cap.id"
                            :checked="form.cap_ids.includes(cap.id!)"
                            @change="toggleCap(cap.id!)"
                        >
                        <label :for="`cap-${cap.id}`" class="form-check-label">
                            <span class="fw-medium">{{ capTypeLabels[cap.type] ?? cap.type }}</span>
                            <span class="text-muted small ms-1">{{ buildCapDetail(cap) }} — Prioridad: {{ cap.priority }}</span>
                        </label>
                    </div>
                </div>
            </FormField>
        </FormSection>

        <div class="card mt-2">
            <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <h6 class="mb-0 fw-semibold">Tarifas ({{ concept.rates?.length ?? 0 }})</h6>
                <button
                    v-if="can('treasury.concepts.manage')"
                    type="button"
                    class="btn btn-sm btn-primary"
                    @click="router.get(createRate(concept))"
                >
                    + Agregar tarifa
                </button>
            </div>
            <p class="text-muted small mb-3">
                Un concepto puede tener varias tarifas que aplican al mismo tiempo a
                distintos predios según sus filtros (por ejemplo, una tarifa para
                predios residenciales y otra para comerciales). La vigencia es
                opcional y solo se usa en el caso excepcional de que el valor
                cambie a mitad de un período.
            </p>

            <table v-if="concept.rates?.length" class="table table-sm align-middle">
                <thead>
                    <tr>
                        <th class="text-end">Valor</th>
                        <th class="text-end">Divisor</th>
                        <th class="text-end">Tasa efectiva</th>
                        <th>Filtros</th>
                        <th>Vigencia (opcional)</th>
                        <th>Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="rate in concept.rates" :key="rate.id">
                        <td class="text-end">{{ formatFloat(rate.value) }}</td>
                        <td class="text-end">{{ rate.divisor ?? '—' }}</td>
                        <td class="text-end text-muted small">
                            <template v-if="rate.divisor">{{ formatFloat((rate.value / rate.divisor) * 100) }}%</template>
                            <template v-else>—</template>
                        </td>
                        <td>
                            <span
                                v-for="f in rate.filters"
                                :key="f.id"
                                class="badge bg-info text-dark me-1 badge-xs"
                                style="cursor: default;"
                                @mouseenter="(e) => showPopover(e as MouseEvent, filterTypeShortLabels[f.type] ?? f.type, filterDetail(f))"
                                @mouseleave="hoveredModifier = null"
                            >{{ filterTypeShortLabels[f.type] ?? f.type }}</span>
                            <span v-if="!rate.filters?.length" class="text-muted small">—</span>
                        </td>
                        <td class="small text-muted">{{ buildRatePeriodDetail(rate) }}</td>
                        <td>
                            <div class="d-flex align-items-center gap-1">
                                <button v-if="can('treasury.concepts.manage')" type="button" class="btn btn-sm btn-outline-secondary" @click="router.get(editRate(rate))">
                                    Editar
                                </button>
                                <ConfirmAction
                                    permission="treasury.concepts.manage"
                                    label="Eliminar"
                                    message="¿Eliminar esta tarifa?"
                                    @confirm="router.delete(destroyRate(rate))"
                                ></ConfirmAction>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            <p v-else class="text-muted small mb-0">Este concepto no tiene tarifas. Agrega una para que pueda aplicarse en los cálculos.</p>
            </div>
        </div>
    </FormPage>

    <!-- Hover popover (teleported to body to avoid overflow clipping) -->
    <Teleport to="body">
        <div
            v-if="hoveredModifier"
            class="priv-cap-tooltip"
            :style="{ top: popoverPos.y + 'px', left: popoverPos.x + 'px' }"
        >
            <div class="fw-semibold mb-1">{{ hoveredModifier.label }}</div>
            <div class="text-muted-priv">{{ hoveredModifier.detail }}</div>
        </div>
    </Teleport>
</template>
