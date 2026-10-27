<script setup lang="ts">
import { reactive } from 'vue';
import { lookup } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyMutationController';
import {
    emptyPropertyMutationLine,
    emptyPropertyMutationOwner,
    type PropertyMutationFormOptions,
    type PropertyMutationLineInput,
    type PropertyYearSnapshot,
} from '@/private/types/treasury/PropertyMutation';

const lines = defineModel<PropertyMutationLineInput[]>({ required: true });

const { options, errors } = defineProps<{
    options: PropertyMutationFormOptions;
    errors: Partial<Record<string, string>>;
}>();

/** Lookup state per line index: what the year currently holds, or why it could not be loaded. */
const lookups = reactive<Record<number, { loading: boolean; snapshot: PropertyYearSnapshot | null; error: string | null }>>({});

function inscribes(line: PropertyMutationLineInput): boolean {
    return line.operation !== 'cancel';
}

function error(index: number, field: string): string | undefined {
    return errors[`lines.${index}.${field}`];
}

function ownerError(index: number, ownerIndex: number, field: string): string | undefined {
    return errors[`lines.${index}.owners.${ownerIndex}.${field}`];
}

function addLine() {
    lines.value.push(emptyPropertyMutationLine());
}

function removeLine(index: number) {
    lines.value.splice(index, 1);
    delete lookups[index];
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

/**
 * Loads the year's live record and owners into the line, so the user only edits
 * what the resolution changes.
 */
async function loadCurrent(index: number) {
    const line = lines.value[index];
    lookups[index] = { loading: true, snapshot: null, error: null };

    try {
        const response = await fetch(lookup.url({ query: { cadastral_code: line.cadastral_code, fiscal_year: line.fiscal_year } }), {
            headers: { Accept: 'application/json' },
        });

        if (!response.ok) {
            throw new Error('Ingrese un código catastral y una vigencia válidos.');
        }

        const snapshot = await response.json() as PropertyYearSnapshot;
        lookups[index] = { loading: false, snapshot, error: null };

        if (snapshot.record) {
            Object.assign(line, {
                address: snapshot.record.address,
                appraisal_value: snapshot.record.appraisal_value,
                hectares: snapshot.record.hectares,
                square_meters: snapshot.record.square_meters,
                built_area: snapshot.record.built_area,
                stratum: snapshot.record.stratum,
                property_type_id: snapshot.record.property_type_id,
                economic_destination_code: snapshot.record.economic_destination_code,
                economic_destination_id: snapshot.record.economic_destination_id,
            });
        }

        if (snapshot.owners.length > 0) {
            line.owners = snapshot.owners.map((owner) => ({ ...owner, name: owner.name ?? '', identification_number: owner.identification_number ?? '' }));
        }
    } catch (e) {
        lookups[index] = { loading: false, snapshot: null, error: (e as Error).message };
    }
}
</script>

<template>
    <div>
        <div v-for="(line, index) in lines" :key="index" class="card mb-3">
            <div class="card-header d-flex flex-wrap gap-2 align-items-end">
                <strong class="me-2 align-self-center">Línea {{ index + 1 }}</strong>
                <div>
                    <label class="form-label small mb-0" :for="`operation-${index}`">Operación</label>
                    <select :id="`operation-${index}`" v-model="line.operation" class="form-select form-select-sm" :class="{ 'is-invalid': error(index, 'operation') }">
                        <option v-for="operation in options.operations" :key="operation.value" :value="operation.value">{{ operation.label }}</option>
                    </select>
                </div>
                <div>
                    <label class="form-label small mb-0" :for="`cadastral-code-${index}`">Código catastral</label>
                    <input :id="`cadastral-code-${index}`" v-model.trim="line.cadastral_code" type="text" inputmode="numeric" maxlength="30" class="form-control form-control-sm font-monospace" :class="{ 'is-invalid': error(index, 'cadastral_code') }">
                </div>
                <div style="width: 7rem">
                    <label class="form-label small mb-0" :for="`fiscal-year-${index}`">Vigencia</label>
                    <input :id="`fiscal-year-${index}`" v-model.number="line.fiscal_year" type="number" class="form-control form-control-sm" :class="{ 'is-invalid': error(index, 'fiscal_year') }">
                </div>
                <button type="button" class="btn btn-sm btn-outline-primary" :disabled="!line.cadastral_code || !line.fiscal_year || lookups[index]?.loading" @click="loadCurrent(index)">
                    <span v-if="lookups[index]?.loading" class="spinner-border spinner-border-sm me-1"></span>
                    Cargar datos actuales
                </button>
                <button type="button" class="btn btn-sm btn-outline-danger ms-auto" :disabled="lines.length === 1" @click="removeLine(index)">
                    Quitar línea
                </button>
            </div>

            <div class="card-body">
                <div v-for="field in ['operation', 'cadastral_code', 'fiscal_year']" :key="field">
                    <div v-if="error(index, field)" class="text-danger small">{{ error(index, field) }}</div>
                </div>

                <div v-if="lookups[index]?.error" class="alert alert-danger py-1 small">{{ lookups[index]?.error }}</div>
                <div v-else-if="lookups[index]?.snapshot" class="alert alert-light border py-1 small">
                    <template v-if="!lookups[index]?.snapshot?.exists">El predio no existe; inscribirlo lo creará.</template>
                    <template v-else-if="!lookups[index]?.snapshot?.record">El predio no tiene registro vigente para la vigencia {{ line.fiscal_year }}.</template>
                    <template v-else>
                        Datos vigentes cargados.
                        <span v-if="lookups[index]?.snapshot?.record?.paid_at" class="badge text-bg-warning ms-1">Pagada {{ lookups[index]?.snapshot?.record?.paid_at }}</span>
                        <span v-if="lookups[index]?.snapshot?.record?.settled_at" class="badge text-bg-warning ms-1">Saldada {{ lookups[index]?.snapshot?.record?.settled_at }}</span>
                    </template>
                    <span v-if="lookups[index]?.snapshot?.trashed" class="badge text-bg-secondary ms-1">Predio inactivo</span>
                </div>

                <p v-if="!inscribes(line)" class="text-secondary small mb-0">
                    Solo cancela: el registro y los propietarios de la vigencia se desactivan sin reemplazo.
                </p>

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
                        <div class="col-md-3">
                            <label class="form-label small mb-0" :for="`stratum-${index}`">Estrato</label>
                            <input :id="`stratum-${index}`" v-model.number="line.stratum" type="number" min="0" max="9" class="form-control form-control-sm" :class="{ 'is-invalid': error(index, 'stratum') }">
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

        <button type="button" class="btn btn-sm btn-outline-primary" @click="addLine">Agregar línea</button>
    </div>
</template>
