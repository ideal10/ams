<script setup lang="ts">
import { onMounted, reactive } from 'vue';
import { UiAlert, UiBadge, UiButton, UiCheckbox, UiFormGrid, UiInput, UiPanel, UiSelect, UiSpinner, UiTable, type UiColumn } from '@ideal10/stylebook';
import { lookup } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyMutationController';
import {
    emptyPropertyMutationLine,
    emptyPropertyMutationOwner,
    type PropertyMutationFormOptions,
    type PropertyMutationLineInput,
    type PropertyMutationOperation,
    type PropertyYearSnapshot,
} from '@/office/types/treasury/PropertyMutation';

const lines = defineModel<PropertyMutationLineInput[]>({ required: true });

const { options, errors } = defineProps<{
    options: PropertyMutationFormOptions;
    errors: Partial<Record<string, string>>;
}>();

interface LookupState {
    loading: boolean;
    snapshot: PropertyYearSnapshot | null;
    error: string | null;
}

/** What each line's property fiscal year currently holds, keyed by the line itself so removing lines keeps it aligned. */
const lookups = reactive(new Map<PropertyMutationLineInput, LookupState>());

const ownerColumns: UiColumn[] = [
    { key: 'order', label: 'Orden', width: '5rem' },
    { key: 'name', label: 'Nombre' },
    { key: 'identification_type', label: 'Tipo doc.', width: '10rem' },
    { key: 'identification_number', label: 'Documento', width: '12rem' },
    { key: 'is_main', label: 'Principal', align: 'center', width: '6rem' },
];

const editableOwnerColumns: UiColumn[] = [...ownerColumns, { key: 'remove', label: '', width: '3rem' }];

/** Owner rows keyed by position, so typing in a cell never remounts it. */
function ownerRows(owners: PropertyMutationLineInput['owners']) {
    return owners.map((owner, ownerIndex) => ({ id: ownerIndex, owner, ownerIndex }));
}

const operationLabels: Record<PropertyMutationOperation, string> = { cancel: 'Cancela', inscribe: 'Inscribe' };

function error(index: number, field: string): string | undefined {
    return errors[`lines.${index}.${field}`];
}

function ownerError(index: number, ownerIndex: number, field: string): string | undefined {
    return errors[`lines.${index}.owners.${ownerIndex}.${field}`];
}

function addLine(operation: PropertyMutationOperation) {
    lines.value.push(emptyPropertyMutationLine(operation));
}

function removeLine(index: number) {
    lookups.delete(lines.value[index]);
    lines.value.splice(index, 1);
}

function addOwner(line: PropertyMutationLineInput) {
    line.owners.push(emptyPropertyMutationOwner(line.owners.length + 1));
}

function removeOwner(line: PropertyMutationLineInput, ownerIndex: number) {
    line.owners.splice(ownerIndex, 1);
}

function setMainOwner(line: PropertyMutationLineInput, ownerIndex: number) {
    line.owners.forEach((owner, index) => {
        owner.is_main = index === ownerIndex;
    });
}

async function fetchCurrent(line: PropertyMutationLineInput): Promise<PropertyYearSnapshot | null> {
    if (!line.cadastral_code || !line.fiscal_year) {
        lookups.delete(line);

        return null;
    }

    lookups.set(line, { loading: true, snapshot: null, error: null });

    try {
        const response = await fetch(lookup.url({ query: { cadastral_code: line.cadastral_code, fiscal_year: line.fiscal_year } }), {
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            throw new Error('Ingrese un código catastral y una vigencia válidos.');
        }

        const snapshot = await response.json() as PropertyYearSnapshot;
        lookups.set(line, { loading: false, snapshot, error: null });

        return snapshot;
    } catch (e) {
        lookups.set(line, { loading: false, snapshot: null, error: (e as Error).message });

        return null;
    }
}

/** Fills an Inscribe line with the year's current data, so the user only edits what the resolution changes. */
function fillFromSnapshot(line: PropertyMutationLineInput, snapshot: PropertyYearSnapshot) {
    if (snapshot.record) {
        Object.assign(line, {
            address: snapshot.record.address,
            appraisal_value: snapshot.record.appraisal_value,
            hectares: snapshot.record.hectares,
            square_meters: snapshot.record.square_meters,
            built_area: snapshot.record.built_area,
            stratum: snapshot.record.stratum,
            rate_per_mille: snapshot.record.rate_per_mille,
            property_type_id: snapshot.record.property_type_id,
            economic_destination_code: snapshot.record.economic_destination_code,
            economic_destination_id: snapshot.record.economic_destination_id,
        });
    }

    if (snapshot.owners.length > 0) {
        line.owners = snapshot.owners.map((owner) => ({ ...owner, name: owner.name ?? '', identification_number: owner.identification_number ?? '' }));
    }
}

async function copyCurrent(line: PropertyMutationLineInput) {
    const snapshot = await fetchCurrent(line);

    if (snapshot) {
        fillFromSnapshot(line, snapshot);
    }
}

/** Adds the Inscribe line that replaces what a Cancela line removes, prefilled with the current data. */
function addReplacement(index: number) {
    const cancel = lines.value[index];
    const replacement = emptyPropertyMutationLine('inscribe', cancel.cadastral_code.length === 25 ? cancel.cadastral_code : '', cancel.fiscal_year);
    const snapshot = lookups.get(cancel)?.snapshot;

    if (snapshot) {
        fillFromSnapshot(replacement, snapshot);
    }

    lines.value.splice(index + 1, 0, replacement);
}

function hasReplacement(line: PropertyMutationLineInput): boolean {
    return lines.value.some((other) => other.operation === 'inscribe'
        && other.cadastral_code === line.cadastral_code
        && other.fiscal_year === line.fiscal_year);
}

onMounted(() => {
    lines.value.filter((line) => line.operation === 'cancel').forEach((line) => fetchCurrent(line));
});
</script>

<template>
    <div class="flex flex-col gap-3">
        <UiPanel v-for="(line, index) in lines" :key="index">
            <template #title>
                Línea {{ index + 1 }}
                <UiBadge :tone="line.operation === 'cancel' ? 'danger' : 'success'" :label="operationLabels[line.operation]"></UiBadge>
            </template>
            <template #actions>
                <UiButton size="sm" variant="danger-outline" label="Quitar línea" @click="removeLine(index)"></UiButton>
            </template>

            <div class="flex flex-col gap-3">
                <div class="flex flex-wrap items-end gap-2">
                    <UiInput
                        :id="`cadastral-code-${index}`"
                        v-model.trim="line.cadastral_code"
                        label="Código catastral"
                        inputmode="numeric"
                        class="font-mono"
                        :maxlength="line.operation === 'inscribe' ? 25 : undefined"
                        :error="error(index, 'cadastral_code')"
                        @change="line.operation === 'cancel' && fetchCurrent(line)"
                    ></UiInput>
                    <UiInput
                        :id="`fiscal-year-${index}`"
                        :model-value="line.fiscal_year ?? ''"
                        @update:model-value="line.fiscal_year = $event === '' ? null : Number($event)"
                        class="w-28"
                        label="Vigencia"
                        type="number"
                        :error="error(index, 'fiscal_year')"
                        @change="line.operation === 'cancel' && fetchCurrent(line)"
                    ></UiInput>
                    <UiButton
                        v-if="line.operation === 'inscribe'"
                        variant="outline"
                        :loading="lookups.get(line)?.loading"
                        :disabled="!line.cadastral_code || !line.fiscal_year || lookups.get(line)?.loading"
                        label="Copiar datos actuales"
                        @click="copyCurrent(line)"
                    ></UiButton>
                </div>

                <div v-for="field in ['operation']" :key="field">
                    <div v-if="error(index, field)" class="text-note text-danger-text">{{ error(index, field) }}</div>
                </div>
                <UiAlert v-if="lookups.get(line)?.error" tone="danger">{{ lookups.get(line)?.error }}</UiAlert>

                <!-- Cancela: shows, read-only, exactly what will be cancelled. -->
                <template v-if="line.operation === 'cancel'">
                    <p class="m-0 text-note text-muted">
                        Se desactivarán el registro y los propietarios vigentes de este predio para la vigencia. Para reemplazarlos,
                        agregue una línea <strong>Inscribe</strong> del mismo predio y vigencia.
                    </p>

                    <div v-if="lookups.get(line)?.loading" class="flex items-center gap-2 text-note text-muted">
                        <UiSpinner></UiSpinner> Consultando datos vigentes…
                    </div>
                    <UiAlert v-else-if="!line.cadastral_code || !line.fiscal_year" tone="info">
                        Ingrese el código catastral y la vigencia para ver lo que se cancelará.
                    </UiAlert>
                    <template v-else-if="lookups.get(line)?.snapshot">
                        <UiAlert v-if="!lookups.get(line)?.snapshot?.record" tone="warning">
                            {{ lookups.get(line)?.snapshot?.exists ? `El predio no tiene registro vigente para la vigencia ${line.fiscal_year}; no hay nada que cancelar.` : 'El predio no existe; no hay nada que cancelar.' }}
                        </UiAlert>
                        <fieldset v-else disabled class="m-0 flex min-w-0 flex-col gap-3 border-0 p-0">
                            <div class="flex flex-wrap gap-1">
                                <UiBadge v-if="lookups.get(line)?.snapshot?.record?.paid_at" tone="warning" :label="`Pagada ${lookups.get(line)?.snapshot?.record?.paid_at}`"></UiBadge>
                                <UiBadge v-if="lookups.get(line)?.snapshot?.record?.settled_at" tone="warning" :label="`Saldada ${lookups.get(line)?.snapshot?.record?.settled_at}`"></UiBadge>
                            </div>
                            <UiFormGrid :columns="4">
                                <UiInput class="ui-span-2" label="Dirección" disabled :model-value="lookups.get(line)?.snapshot?.record?.address ?? ''"></UiInput>
                                <UiInput label="Avalúo" disabled :model-value="lookups.get(line)?.snapshot?.record?.appraisal_value ?? ''"></UiInput>
                                <UiInput label="Estrato" disabled :model-value="lookups.get(line)?.snapshot?.record?.stratum ?? ''"></UiInput>
                                <UiInput label="Hectáreas" disabled :model-value="lookups.get(line)?.snapshot?.record?.hectares ?? ''"></UiInput>
                                <UiInput label="Metros²" disabled :model-value="lookups.get(line)?.snapshot?.record?.square_meters ?? ''"></UiInput>
                                <UiInput label="Área construida" disabled :model-value="lookups.get(line)?.snapshot?.record?.built_area ?? ''"></UiInput>
                                <UiInput label="Destino (IGAC)" disabled :model-value="lookups.get(line)?.snapshot?.record?.economic_destination_code ?? ''"></UiInput>
                                <UiInput label="Tasa por mil (‰)" disabled :model-value="lookups.get(line)?.snapshot?.record?.rate_per_mille ?? '—'"></UiInput>
                            </UiFormGrid>
                            <UiTable :columns="ownerColumns" :rows="(lookups.get(line)?.snapshot?.owners ?? []).map((owner) => ({ ...owner, id: owner.order }))" dense>
                                <template #cell-identification-type="{ row }">{{ row.identification_type?.toUpperCase() }}</template>
                                <template #cell-is-main="{ row }"><UiCheckbox :model-value="row.is_main" disabled></UiCheckbox></template>
                            </UiTable>
                        </fieldset>
                        <div v-if="lookups.get(line)?.snapshot?.record && !hasReplacement(line)">
                            <UiButton label="Agregar Inscribe para reemplazarlo" @click="addReplacement(index)"></UiButton>
                        </div>
                    </template>
                </template>

                <!-- Inscribe: the record and owners to create. -->
                <template v-else>
                    <UiFormGrid :columns="4">
                        <UiInput :id="`address-${index}`" :model-value="line.address ?? ''" @update:model-value="line.address = $event" class="ui-span-2" label="Dirección" :error="error(index, 'address')"></UiInput>
                        <UiInput :id="`appraisal-${index}`" :model-value="line.appraisal_value ?? ''" @update:model-value="line.appraisal_value = $event" label="Avalúo" type="number" step="0.01" min="0" :error="error(index, 'appraisal_value')"></UiInput>
                        <UiInput :id="`stratum-${index}`" :model-value="line.stratum ?? ''" @update:model-value="line.stratum = $event === '' ? null : Number($event)" label="Estrato" type="number" min="0" max="9" :error="error(index, 'stratum')"></UiInput>
                        <UiInput
                            :id="`rate-per-mille-${index}`"
                            :model-value="line.rate_per_mille ?? ''" @update:model-value="line.rate_per_mille = $event"
                            label="Tasa por mil (‰)"
                            type="number"
                            step="0.0001"
                            min="0"
                            placeholder="Según configuración"
                            :error="error(index, 'rate_per_mille')"
                        ></UiInput>
                        <UiInput :id="`hectares-${index}`" :model-value="line.hectares ?? ''" @update:model-value="line.hectares = $event" label="Hectáreas" type="number" step="0.01" :error="error(index, 'hectares')"></UiInput>
                        <UiInput :id="`square-meters-${index}`" :model-value="line.square_meters ?? ''" @update:model-value="line.square_meters = $event" label="Metros²" type="number" step="0.01" :error="error(index, 'square_meters')"></UiInput>
                        <UiInput :id="`built-area-${index}`" :model-value="line.built_area ?? ''" @update:model-value="line.built_area = $event" label="Área construida" type="number" step="0.01" :error="error(index, 'built_area')"></UiInput>
                        <UiInput :id="`destination-code-${index}`" :model-value="line.economic_destination_code ?? ''" @update:model-value="line.economic_destination_code = $event" label="Destino (IGAC)" maxlength="10"></UiInput>
                        <UiSelect
                            :id="`destination-${index}`"
                            label="Destino económico"
                            placeholder="—"
                            :options="options.economicDestinations"
                            value-key="id"
                            label-key="name"
                            :model-value="line.economic_destination_id ?? ''"
                            :error="error(index, 'economic_destination_id')"
                            @update:model-value="line.economic_destination_id = $event === '' ? null : $event"
                        ></UiSelect>
                        <UiSelect
                            :id="`property-type-${index}`"
                            label="Tipo de predio"
                            placeholder="—"
                            :options="options.propertyTypes.map((type) => ({ id: type.id, name: `${type.code} — ${type.name}` }))"
                            value-key="id"
                            label-key="name"
                            :model-value="line.property_type_id ?? ''"
                            :error="error(index, 'property_type_id')"
                            @update:model-value="line.property_type_id = $event === '' ? null : $event"
                        ></UiSelect>
                    </UiFormGrid>

                    <UiTable :columns="editableOwnerColumns" :rows="ownerRows(line.owners)" dense>
                        <template #cell-order="{ row }">
                            <UiInput v-model.number="row.owner.order" aria-label="Orden" type="number" min="1" size="sm" :error="ownerError(index, row.ownerIndex, 'order')"></UiInput>
                        </template>
                        <template #cell-name="{ row }">
                            <UiInput v-model="row.owner.name" aria-label="Nombre" size="sm" :error="ownerError(index, row.ownerIndex, 'name')"></UiInput>
                        </template>
                        <template #cell-identification-type="{ row }">
                            <UiSelect
                                v-model="row.owner.identification_type"
                                aria-label="Tipo doc."
                                size="sm"
                                :options="options.idTypes"
                                :error="ownerError(index, row.ownerIndex, 'identification_type')"
                            ></UiSelect>
                        </template>
                        <template #cell-identification-number="{ row }">
                            <UiInput v-model.trim="row.owner.identification_number" aria-label="Documento" size="sm" :error="ownerError(index, row.ownerIndex, 'identification_number')"></UiInput>
                        </template>
                        <template #cell-is-main="{ row }">
                            <input
                                type="radio"
                                class="accent-primary"
                                aria-label="Principal"
                                :name="`main-owner-${index}`"
                                :checked="row.owner.is_main"
                                @change="setMainOwner(line, row.ownerIndex)"
                            >
                        </template>
                        <template #cell-remove="{ row }">
                            <UiButton size="sm" variant="link" icon="close" icon-only label="Quitar propietario" @click="removeOwner(line, row.ownerIndex)"></UiButton>
                        </template>
                    </UiTable>
                    <div>
                        <UiButton size="sm" icon="add" label="Agregar propietario" @click="addOwner(line)"></UiButton>
                    </div>
                </template>
            </div>
        </UiPanel>

        <UiAlert v-if="lines.length === 0" tone="info">
            Agregue una línea <strong>Cancela</strong> para desactivar lo que hay en una vigencia, o <strong>Inscribe</strong> para registrar datos nuevos.
        </UiAlert>

        <div class="flex gap-2">
            <UiButton variant="danger-outline" label="Agregar Cancela" @click="addLine('cancel')"></UiButton>
            <UiButton label="Agregar Inscribe" @click="addLine('inscribe')"></UiButton>
        </div>
    </div>
</template>
