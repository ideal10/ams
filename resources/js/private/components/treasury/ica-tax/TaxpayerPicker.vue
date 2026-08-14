<script setup lang="ts">
import { ref, watch } from 'vue';
import { search } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/TaxpayerController';
import type { Taxpayer } from '@/private/types/treasury/ica-tax/Taxpayer';

const modelValue = defineModel<string | null>({ required: true });

const props = defineProps<{ error?: string }>();

const query = ref('');
const results = ref<Taxpayer[]>([]);
const loading = ref(false);
const searched = ref(false);
const selected = ref<Taxpayer | null>(null);
let debounceTimer: ReturnType<typeof setTimeout> | undefined;

watch(query, (value) => {
    clearTimeout(debounceTimer);

    if (value.trim().length < 2) {
        results.value = [];
        searched.value = false;

        return;
    }

    debounceTimer = setTimeout(async () => {
        loading.value = true;
        try {
            const response = await fetch(search.url() + '?q=' + encodeURIComponent(value), {
                headers: { Accept: 'application/json' },
            });
            const data = response.ok ? await response.json() as { results: Taxpayer[] } : { results: [] };
            results.value = data.results;
        } catch {
            // Financiero bridge unreachable: fall through to manual entry below.
            results.value = [];
        } finally {
            loading.value = false;
            searched.value = true;
        }
    }, 300);
});

function select(taxpayer: Taxpayer) {
    selected.value = taxpayer;
    modelValue.value = taxpayer.identification_number;
    results.value = [];
    query.value = '';
}

// Fallback for when the financiero bridge is unreachable or the taxpayer
// isn't found by search — the declaration screen shouldn't be blocked by a
// financiero outage (see FinancieroTaxpayer's degrade-gracefully design).
function useTyped() {
    const identificationNumber = query.value.trim();
    selected.value = { identification_number: identificationNumber, name: identificationNumber } as Taxpayer;
    modelValue.value = identificationNumber;
    results.value = [];
    query.value = '';
}

function clearSelection() {
    selected.value = null;
    modelValue.value = null;
}
</script>

<template>
    <div>
        <div v-if="selected" class="d-flex align-items-center gap-2 border rounded px-2 py-1">
            <div class="flex-grow-1">
                <div class="fw-semibold">{{ selected.name }}</div>
                <div class="small text-muted">{{ selected.identification_number }}</div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" @click="clearSelection">Cambiar</button>
        </div>

        <div v-else>
            <input
                v-model="query"
                type="text"
                :class="['form-control', 'form-control-sm', props.error ? 'is-invalid' : '']"
                placeholder="Buscar por identificación o nombre..."
            >
            <div v-if="loading" class="small text-muted mt-1">Buscando...</div>
            <ul v-else-if="results.length" class="list-group mt-1">
                <li
                    v-for="taxpayer in results"
                    :key="taxpayer.identification_number"
                    class="list-group-item list-group-item-action"
                    role="button"
                    @click="select(taxpayer)"
                >
                    <div class="fw-semibold">{{ taxpayer.name }}</div>
                    <div class="small text-muted">{{ taxpayer.identification_number }}</div>
                </li>
            </ul>
            <div v-else-if="searched && query.trim().length >= 2" class="small mt-1">
                <span class="text-muted">Sin coincidencias en financiero (puede estar fuera de línea).</span>
                <button type="button" class="btn btn-sm btn-link p-0 ms-1" @click="useTyped">
                    Usar "{{ query.trim() }}" como identificación
                </button>
            </div>
        </div>

        <div v-if="props.error" class="invalid-feedback d-block">{{ props.error }}</div>
    </div>
</template>
