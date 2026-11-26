<script setup lang="ts">
import { onMounted, reactive } from 'vue';
import { lookup } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyMutationController';
import {
    emptyPropertyMutationLine,
    emptyPropertyMutationOwner,
    type PropertyMutationFormOptions,
    type PropertyMutationLineInput,
    type PropertyMutationOperation,
    type PropertyYearSnapshot,
} from '@/private/types/treasury/PropertyMutation';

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
    <div>
        <div v-for="(line, index) in lines" :key="index" class="card mb-3" :class="line.operation === 'cancel' ? 'border-danger-subtle' : 'border-success-subtle'">
            <div class="card-header d-flex flex-wrap gap-2 align-items-end">
                <strong class="align-self-center">Línea {{ index + 1 }}</strong>
                <span class="badge align-self-center me-2" :class="line.operation === 'cancel' ? 'text-bg-danger' : 'text-bg-success'">
                    {{ operationLabels[line.operation] }}
                </span>
                <div>
                    <label class="form-label small mb-0" :for="`cadastral-code-${index}`">Código catastral</label>
                    <input
                        :id="`cadastral-code-${index}`"
                        v-model.trim="line.cadastral_code"
                        type="text"
                        inputmode="numeric"
                        :maxlength="line.operation === 'inscribe' ? 25 : undefined"
                        class="form-control form-control-sm font-monospace"
                        :class="{ 'is-invalid': error(index, 'cadastral_code') }"
                        @change="line.operation === 'cancel' && fetchCurrent(line)"
                    >
                </div>
                <div style="width: 7rem">
                    <label class="form-label small mb-0" :for="`fiscal-year-${index}`">Vigencia</label>
                    <input
                        :id="`fiscal-year-${index}`"
                        v-model.number="line.fiscal_year"
                        type="number"
                        class="form-control form-control-sm"
                        :class="{ 'is-invalid': error(index, 'fiscal_year') }"
                        @change="line.operation === 'cancel' && fetchCurrent(line)"
                    >
                </div>
                <button
                    v-if="line.operation === 'inscribe'"
                    type="button"
                    class="btn btn-sm btn-outline-primary"
                    :disabled="!line.cadastral_code || !line.fiscal_year || lookups.get(line)?.loading"
                    @click="copyCurrent(line)"
                >
                    <span v-if="lookups.get(line)?.loading" class="spinner-border spinner-border-sm me-1"></span>
                    Copiar datos actuales
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger ms-auto" @click="removeLine(index)">
                    Quitar línea
                </button>
            </div>

            <div class="card-body">
                <div v-for="field in ['operation', 'cadastral_code', 'fiscal_year']" :key="field">
                    <div v-if="error(index, field)" class="text-danger small">{{ error(index, field) }}</div>
                </div>
                <div v-if="lookups.get(line)?.error" class="alert alert-danger py-1 small">{{ lookups.get(line)?.error }}</div>

                <!-- Cancela: shows, read-only, exactly what will be cancelled. -->
                <template v-if="line.operation === 'cancel'">
                    <p class="text-secondary small mb-2">
                        Se desactivarán el registro y los propietarios vigentes de este predio para la vigencia. Para reemplazarlos,
                        agregue una línea <strong>Inscribe</strong> del mismo predio y vigencia.
                    </p>

                    <div v-if="lookups.get(line)?.loading" class="text-secondary small">
                        <span class="spinner-border spinner-border-sm me-1"></span> Consultando datos vigentes…
                    </div>
                    <div v-else-if="!line.cadastral_code || !line.fiscal_year" class="alert alert-light border py-1 small mb-0">
                        Ingrese el código catastral y la vigencia para ver lo que se cancelará.
                    </div>
                    <template v-else-if="lookups.get(line)?.snapshot">
                        <div v-if="!lookups.get(line)?.snapshot?.record" class="alert alert-warning py-1 small mb-0">
                            {{ lookups.get(line)?.snapshot?.exists ? `El predio no tiene registro vigente para la vigencia ${line.fiscal_year}; no hay nada que cancelar.` : 'El predio no existe; no hay nada que cancelar.' }}
                        </div>
                        <fieldset v-else disabled>
                            <div class="mb-2 small">
                                <span v-if="lookups.get(line)?.snapshot?.record?.paid_at" class="badge text-bg-warning me-1">Pagada {{ lookups.get(line)?.snapshot?.record?.paid_at }}</span>
                                <span v-if="lookups.get(line)?.snapshot?.record?.settled_at" class="badge text-bg-warning me-1">Saldada {{ lookups.get(line)?.snapshot?.record?.settled_at }}</span>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-md-6">
                                    <label class="form-label small mb-0">Dirección</label>
                                    <input :value="lookups.get(line)?.snapshot?.record?.address" type="text" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-0">Avalúo</label>
                                    <input :value="lookups.get(line)?.snapshot?.record?.appraisal_value" type="text" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-0">Estrato</label>
                                    <input :value="lookups.get(line)?.snapshot?.record?.stratum" type="text" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-0">Hectáreas</label>
                                    <input :value="lookups.get(line)?.snapshot?.record?.hectares" type="text" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-0">Metros²</label>
                                    <input :value="lookups.get(line)?.snapshot?.record?.square_meters" type="text" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-0">Área construida</label>
                                    <input :value="lookups.get(line)?.snapshot?.record?.built_area" type="text" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-0">Destino (IGAC)</label>
                                    <input :value="lookups.get(line)?.snapshot?.record?.economic_destination_code" type="text" class="form-control form-control-sm">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label small mb-0">Tasa por mil (‰)</label>
                                    <input :value="lookups.get(line)?.snapshot?.record?.rate_per_mille ?? '—'" type="text" class="form-control form-control-sm">
                                </div>
                            </div>
                            <table class="table table-sm align-middle mb-2">
                                <thead>
                                    <tr>
                                        <th style="width: 5rem">Orden</th>
                                        <th>Nombre</th>
                                        <th style="width: 10rem">Tipo doc.</th>
                                        <th style="width: 12rem">Documento</th>
                                        <th class="text-center" style="width: 6rem">Principal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr v-for="owner in lookups.get(line)?.snapshot?.owners" :key="owner.order">
                                        <td><input :value="owner.order" type="text" class="form-control form-control-sm"></td>
                                        <td><input :value="owner.name" type="text" class="form-control form-control-sm"></td>
                                        <td><input :value="owner.identification_type?.toUpperCase()" type="text" class="form-control form-control-sm"></td>
                                        <td><input :value="owner.identification_number" type="text" class="form-control form-control-sm"></td>
                                        <td class="text-center"><input type="checkbox" class="form-check-input" :checked="owner.is_main"></td>
                                    </tr>
                                </tbody>
                            </table>
                        </fieldset>
                        <button
                            v-if="lookups.get(line)?.snapshot?.record && !hasReplacement(line)"
                            type="button"
                            class="btn btn-sm btn-outline-success"
                            @click="addReplacement(index)"
                        >
                            Agregar Inscribe para reemplazarlo
                        </button>
                    </template>
                </template>

                <!-- Inscribe: the record and owners to create. -->
                <template v-else>
                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small mb-0" :for="`address-${index}`">Dirección</label>
                            <input :id="`address-${index}`" v-model="line.address" type="text" class="form-control form-control-sm" :class="{ 'is-invalid': error(index, 'address') }">
                            <div class="invalid-feedback">{{ error(index, 'address') }}</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small mb-0" :for="`appraisal-${index}`">Avalúo</label>
                            <input :id="`appraisal-${index}`" v-model="line.appraisal_value" type="number" step="0.01" min="0" class="form-control form-control-sm" :class="{ 'is-invalid': error(index, 'appraisal_value') }">
                            <div class="invalid-feedback">{{ error(index, 'appraisal_value') }}</div>
                        </div>
                        <div class="col-md-1">
                            <label class="form-label small mb-0" :for="`stratum-${index}`">Estrato</label>
                            <input :id="`stratum-${index}`" v-model.number="line.stratum" type="number" min="0" max="9" class="form-control form-control-sm" :class="{ 'is-invalid': error(index, 'stratum') }">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-0" :for="`rate-per-mille-${index}`">Tasa por mil (‰)</label>
                            <input
                                :id="`rate-per-mille-${index}`"
                                v-model="line.rate_per_mille"
                                type="number"
                                step="0.0001"
                                min="0"
                                placeholder="Según configuración"
                                class="form-control form-control-sm"
                                :class="{ 'is-invalid': error(index, 'rate_per_mille') }"
                            >
                            <div class="invalid-feedback">{{ error(index, 'rate_per_mille') }}</div>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-0" :for="`hectares-${index}`">Hectáreas</label>
                            <input :id="`hectares-${index}`" v-model="line.hectares" type="number" step="0.01" class="form-control form-control-sm" :class="{ 'is-invalid': error(index, 'hectares') }">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-0" :for="`square-meters-${index}`">Metros²</label>
                            <input :id="`square-meters-${index}`" v-model="line.square_meters" type="number" step="0.01" class="form-control form-control-sm" :class="{ 'is-invalid': error(index, 'square_meters') }">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-0" :for="`built-area-${index}`">Área construida</label>
                            <input :id="`built-area-${index}`" v-model="line.built_area" type="number" step="0.01" class="form-control form-control-sm" :class="{ 'is-invalid': error(index, 'built_area') }">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-0" :for="`destination-code-${index}`">Destino (IGAC)</label>
                            <input :id="`destination-code-${index}`" v-model="line.economic_destination_code" type="text" maxlength="10" class="form-control form-control-sm">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-0" :for="`destination-${index}`">Destino económico</label>
                            <select :id="`destination-${index}`" v-model="line.economic_destination_id" class="form-select form-select-sm" :class="{ 'is-invalid': error(index, 'economic_destination_id') }">
                                <option :value="null">—</option>
                                <option v-for="destination in options.economicDestinations" :key="destination.id" :value="destination.id">{{ destination.name }}</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small mb-0" :for="`property-type-${index}`">Tipo de predio</label>
                            <select :id="`property-type-${index}`" v-model="line.property_type_id" class="form-select form-select-sm" :class="{ 'is-invalid': error(index, 'property_type_id') }">
                                <option :value="null">—</option>
                                <option v-for="type in options.propertyTypes" :key="type.id" :value="type.id">{{ type.code }} — {{ type.name }}</option>
                            </select>
                        </div>
                    </div>

                    <table class="table table-sm align-middle mb-1">
                        <thead>
                            <tr>
                                <th style="width: 5rem">Orden</th>
                                <th>Nombre</th>
                                <th style="width: 10rem">Tipo doc.</th>
                                <th style="width: 12rem">Documento</th>
                                <th class="text-center" style="width: 6rem">Principal</th>
                                <th style="width: 3rem"></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="(owner, ownerIndex) in line.owners" :key="ownerIndex">
                                <td><input v-model.number="owner.order" type="number" min="1" class="form-control form-control-sm" :class="{ 'is-invalid': ownerError(index, ownerIndex, 'order') }"></td>
                                <td><input v-model="owner.name" type="text" class="form-control form-control-sm" :class="{ 'is-invalid': ownerError(index, ownerIndex, 'name') }"></td>
                                <td>
                                    <select v-model="owner.identification_type" class="form-select form-select-sm" :class="{ 'is-invalid': ownerError(index, ownerIndex, 'identification_type') }">
                                        <option v-for="type in options.idTypes" :key="type.value" :value="type.value">{{ type.label }}</option>
                                    </select>
                                </td>
                                <td><input v-model.trim="owner.identification_number" type="text" class="form-control form-control-sm" :class="{ 'is-invalid': ownerError(index, ownerIndex, 'identification_number') }"></td>
                                <td class="text-center">
                                    <input type="radio" class="form-check-input" :name="`main-owner-${index}`" :checked="owner.is_main" @change="setMainOwner(line, ownerIndex)">
                                </td>
                                <td>
                                    <button type="button" class="btn btn-sm btn-link text-danger p-0" aria-label="Quitar propietario" @click="removeOwner(line, ownerIndex)">✕</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="addOwner(line)">Agregar propietario</button>
                </template>
            </div>
        </div>

        <div v-if="lines.length === 0" class="alert alert-light border small">
            Agregue una línea <strong>Cancela</strong> para desactivar lo que hay en una vigencia, o <strong>Inscribe</strong> para registrar datos nuevos.
        </div>

        <div class="d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-danger" @click="addLine('cancel')">Agregar Cancela</button>
            <button type="button" class="btn btn-sm btn-outline-success" @click="addLine('inscribe')">Agregar Inscribe</button>
        </div>
    </div>
</template>
