<script setup lang="ts">
import { nextTick, onUnmounted, ref, useTemplateRef, watch } from 'vue';
import { router, useHttp } from '@inertiajs/vue3';
import { UiAlert, UiButton, UiEmpty, UiIcon, UiInput, UiSpinner } from '@ideal10/stylebook';
import Modal from '@/shared/components/Modal.vue';
import { search as searchProperties } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyController';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

/** One row of `PropertyController::search`. */
export type PickableProperty = {
    id: string;
    cadastral_code: string;
    registration_number: string | null;
    address: string | null;
    owner: string | null;
    is_trashed: boolean;
};

/**
 * Searches the properties and opens the page the caller maps the picked one
 * to, e.g. `(property) => create(property.id).url` for a nested create page.
 * Used by the property-less Treasury listings, whose documents always belong
 * to a property.
 */
const { targetUrl, title = 'Seleccionar predio' } = defineProps<{
    /** URL to visit for the picked property, generated with Wayfinder. */
    targetUrl: (property: PickableProperty) => string;
    title?: string;
}>();

const open = defineModel<boolean>({ required: true });

const http = useHttp<{ search: string; page: number }, LengthAwarePaginator<PickableProperty>>({ search: '', page: 1 });
const results = ref<LengthAwarePaginator<PickableProperty> | null>(null);
const failed = ref(false);
/** Property whose target page is loading; the other cards wait for it. */
const pickedId = ref<string | null>(null);
const searchField = useTemplateRef<{ $el: HTMLElement }>('searchField');

let debounceTimer: ReturnType<typeof setTimeout> | undefined;

function load(page = 1): void {
    clearTimeout(debounceTimer);
    http.cancel();
    http.page = page;
    failed.value = false;

    http.get(searchProperties.url(), {
        onSuccess: (response) => {
            results.value = response;
        },
        onHttpException: () => {
            failed.value = true;
        },
        onNetworkError: () => {
            failed.value = true;
        },
    }).catch(() => {
        // Failures are shown through `failed`; a cancelled search was superseded by a newer one.
    });
}

/**
 * Keeps the dialog open while the target page loads. When that page can't
 * open (e.g. the debt can't be calculated), it redirects back here and the
 * layout's error toast shows the flashed reason once the dialog closes.
 */
function pick(property: PickableProperty): void {
    if (pickedId.value !== null) {
        return;
    }

    pickedId.value = property.id;
    router.visit(targetUrl(property), {
        onFinish: () => {
            pickedId.value = null;
            open.value = false;
        },
    });
}

watch(() => http.search, () => {
    clearTimeout(debounceTimer);
    debounceTimer = setTimeout(() => load(), 300);
});

watch(open, async (isOpen) => {
    if (!isOpen) {
        clearTimeout(debounceTimer);
        pickedId.value = null;
        http.cancel();

        return;
    }

    if (results.value === null) {
        load();
    }

    await nextTick();
    searchField.value?.$el.querySelector('input')?.focus();
}, { immediate: true });

onUnmounted(() => {
    clearTimeout(debounceTimer);
    http.cancel();
});
</script>

<template>
    <Modal v-model="open" :title="title" size="wide">
        <template #subtitle>Elija el predio al que pertenece el nuevo documento.</template>

        <template #toolbar>
            <UiInput
                id="property-picker-search"
                ref="searchField"
                v-model="http.search"
                type="search"
                icon="search"
                label="Buscar predio"
                placeholder="Matrícula, cédula catastral, propietario o dirección"
                hint="Busca por matrícula inmobiliaria, cédula catastral, nombre o documento del propietario o dirección."
                autocomplete="off"
                @keydown.enter.prevent="load()"
            ></UiInput>
        </template>

        <UiAlert v-if="failed" tone="danger">
            No se pudo buscar los predios.
            <template #actions>
                <UiButton size="sm" label="Reintentar" @click="load(results?.current_page ?? 1)"></UiButton>
            </template>
        </UiAlert>

        <div v-else-if="results === null" class="grid grid-cols-1 gap-2 md:grid-cols-2" aria-busy="true" aria-label="Buscando predios">
            <div v-for="index in 6" :key="index" class="h-14 animate-pulse rounded-panel border border-line bg-sunken"></div>
        </div>

        <UiEmpty
            v-else-if="results.data.length === 0"
            icon="building"
            title="No hay predios para la búsqueda actual."
            text="Revise el texto o busque por otro dato del predio."
        ></UiEmpty>

        <ul
            v-else
            class="m-0 grid list-none grid-cols-1 gap-2 p-0 transition-opacity md:grid-cols-2"
            :class="{ 'opacity-60': http.processing }"
        >
            <li v-for="property in results.data" :key="property.id" class="min-w-0">
                <button
                    type="button"
                    class="group flex w-full cursor-pointer items-center gap-3 rounded-panel border border-line bg-surface px-3 py-2 text-left text-copy shadow-card transition hover:border-primary hover:bg-primary-soft focus-visible:border-primary focus-visible:outline-none disabled:cursor-wait"
                    :class="{ 'border-primary bg-primary-soft': pickedId === property.id, 'opacity-50': pickedId !== null && pickedId !== property.id }"
                    :disabled="pickedId !== null"
                    @click="pick(property)"
                >
                    <span class="inline-flex size-8 shrink-0 items-center justify-center rounded-control bg-primary-soft text-primary">
                        <UiSpinner v-if="pickedId === property.id"></UiSpinner>
                        <UiIcon v-else name="building"></UiIcon>
                    </span>

                    <span class="min-w-0 flex-1">
                        <span class="flex items-center gap-2">
                            <span class="truncate font-mono font-semibold">{{ property.cadastral_code }}</span>
                            <span v-if="property.is_trashed" class="shrink-0 rounded-control bg-sunken px-2 text-caption text-muted">Inactivo</span>
                        </span>
                        <span class="flex min-w-0 items-center gap-x-3 text-note text-muted">
                            <span class="shrink-0">
                                <UiIcon name="book" size="sm"></UiIcon>
                                {{ property.registration_number ?? 'Sin matrícula' }}
                            </span>
                            <span v-if="property.address" class="truncate">
                                <UiIcon name="pin" size="sm"></UiIcon>
                                {{ property.address }}
                            </span>
                        </span>
                        <span v-if="property.owner" class="block truncate text-note text-muted">
                            <UiIcon name="user" size="sm"></UiIcon>
                            {{ property.owner }}
                        </span>
                    </span>

                    <UiIcon class="shrink-0 text-muted group-hover:text-primary" name="chevron-right"></UiIcon>
                </button>
            </li>
        </ul>

        <template v-if="results && results.total > 0" #footer>
            <span class="mr-auto text-note text-muted">
                <span class="font-semibold text-copy">{{ results.from }}–{{ results.to }}</span> de {{ results.total }} predios
            </span>
            <template v-if="results.total > results.per_page">
                <UiButton
                    icon="chevron-left"
                    label="Anterior"
                    :disabled="!results.prev_page_url || http.processing || pickedId !== null"
                    @click="load(results.current_page - 1)"
                ></UiButton>
                <UiButton
                    icon-end="chevron-right"
                    label="Siguiente"
                    :disabled="!results.next_page_url || http.processing || pickedId !== null"
                    @click="load(results.current_page + 1)"
                ></UiButton>
            </template>
        </template>
    </Modal>
</template>
