<script setup lang="ts">
/**
 * Icon field for a form (App\Site\Support\Icons). Shows the chosen icon in a
 * single "Seleccionar icono" button; clicking it opens a searchable modal
 * with the featured icons first and then the whole Lucide set. The library
 * (resources/icons/lucide.json, ~700 KB) is its own chunk, loaded only then.
 */
import { computed, nextTick, ref, watch } from 'vue';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import InputError from '@/admin/components/form/InputError.vue';
import Modal from '@/admin/components/Modal.vue';
import { useTrans } from '@/admin/lib/i18n';
import { buildDictionary, buildLibrary, searchIcons } from '@/admin/lib/icon-search';
import type { Dictionary, FeaturedIcons, LibraryIcon, LucideData } from '@/admin/lib/icon-search';

const selected = defineModel<string | null>();
const props = withDefaults(defineProps<{
    /** Featured icons as key => { svg, label } (Icons::featured()). */
    featured: FeaturedIcons;
    /** SVG and label of the icon already chosen, if any. */
    selectedSvg?: string;
    selectedLabel?: string;
    hint?: string;
    error?: string;
}>(), { selectedSvg: '', selectedLabel: '' });

const __ = useTrans();
const svg = ref(props.selectedSvg);
const label = ref(props.selectedLabel);
const open = ref(false);
const query = ref('');
const debounced = ref('');
const library = ref<LibraryIcon[] | null>(null);
const dictionary = ref<Dictionary>([]);
const limit = ref(240);
const search = ref<HTMLInputElement | null>(null);
const resultsBox = ref<HTMLElement | null>(null);

let timer: ReturnType<typeof setTimeout> | undefined;
watch(query, (q) => {
    clearTimeout(timer);
    timer = setTimeout(() => (debounced.value = q), 150);
});
watch(debounced, () => {
    limit.value = 240;

    if (resultsBox.value) {
        resultsBox.value.scrollTop = 0;
    }
});

const results = computed(() => (library.value ? searchIcons(library.value, dictionary.value, debounced.value) : []));
const sections = computed(() => {
    const visible = results.value.slice(0, limit.value);

    if (debounced.value.trim()) {
        return visible.length ? [{ title: __('Resultados'), icons: visible }] : [];
    }

    return [
        { title: __('Destacados'), icons: visible.filter((icon) => icon.featured) },
        { title: __('Todos los iconos'), icons: visible.filter((icon) => !icon.featured) },
    ].filter((section) => section.icons.length);
});
const countText = computed(() => {
    if (!library.value) {
        return '';
    }

    const n = results.value.length;

    return n === library.value.length
        ? __(':count iconos disponibles', { count: n })
        : __(':count de :total iconos', { count: n, total: library.value.length });
});

async function openLibrary(): Promise<void> {
    open.value = true;
    await nextTick();
    setTimeout(() => search.value?.focus(), 50);

    if (library.value) {
        return;
    }

    const [{ default: data }, { default: es }] = await Promise.all([
        import('../../../icons/lucide.json'),
        import('../../../icons/es.json'),
    ]);
    dictionary.value = buildDictionary(es as Record<string, string>);
    library.value = buildLibrary(data as unknown as LucideData, props.featured);
}

function choose(icon: LibraryIcon): void {
    selected.value = icon.key;
    svg.value = icon.svg;
    label.value = icon.label;
    open.value = false;
}
</script>

<template>
    <div>
        <span class="field-label">{{ __('Icono') }}</span>
        <p v-if="hint" class="-mt-1 mb-3 text-sm text-slate-500">{{ hint }}</p>

        <button
            type="button"
            :class="['group flex w-full max-w-lg items-center gap-4 rounded-2xl border bg-white p-3 pr-4 text-left shadow-sm transition hover:border-emerald-400 hover:shadow-md focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-emerald-200', selected ? 'border-slate-200' : 'border-dashed border-slate-300']"
            aria-haspopup="dialog"
            @click="openLibrary"
        >
            <span class="icon-tile size-14 shrink-0 rounded-xl transition group-hover:scale-105">
                <svg v-if="selected" class="h-7 w-7" viewBox="0 0 24 24" fill="none" aria-hidden="true" v-html="svg"></svg>
                <span v-else><AdminIcon name="photo" class="h-6 w-6" /></span>
            </span>

            <span class="min-w-0 flex-1">
                <span class="block text-xs font-semibold uppercase tracking-wide text-slate-400">{{ selected ? __('Icono seleccionado') : __('Sin icono') }}</span>
                <span class="block truncate font-semibold text-slate-800">{{ selected ? label : __('Elige uno de la biblioteca') }}</span>
            </span>

            <span class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-emerald-600 px-3.5 py-1.5 text-sm font-semibold text-white transition group-hover:bg-emerald-700">
                <AdminIcon name="magnifying-glass" class="h-4 w-4" />
                <span>{{ selected ? __('Cambiar') : __('Seleccionar icono') }}</span>
            </span>
        </button>
        <InputError :message="error" class="mt-2" />

        <Modal :show="open" max-width="5xl" @close="open = false">
            <div class="flex max-h-[85vh] flex-col">
                <div class="border-b border-slate-200 p-5">
                    <div class="mb-3 flex items-start justify-between gap-4">
                        <div>
                            <h3 class="text-lg font-semibold text-slate-900">{{ __('Seleccionar icono') }}</h3>
                            <p class="text-sm text-slate-500">
                                <span v-if="library">{{ countText }}</span>
                                <span v-else>{{ __('Cargando iconos…') }}</span>
                            </p>
                        </div>
                        <button type="button" class="btn-icon" @click="open = false">
                            <AdminIcon name="x-mark" class="h-4 w-4" />
                            <span class="sr-only">{{ __('Cerrar') }}</span>
                        </button>
                    </div>
                    <input
                        ref="search"
                        v-model="query"
                        type="search"
                        class="field-input w-full"
                        data-icon-search
                        :placeholder="__('Buscar: usuario, dinero, gráfico, camión, salud…')"
                        :aria-label="__('Buscar icono')"
                        @keydown.enter.prevent
                    >
                </div>

                <div ref="resultsBox" class="overflow-y-auto p-5" data-icon-results>
                    <section v-for="section in sections" :key="section.title" class="mb-6 last:mb-0">
                        <h4 class="mb-3 text-xs font-semibold uppercase tracking-wide text-slate-400">{{ section.title }}</h4>
                        <div class="grid grid-cols-3 gap-2 sm:grid-cols-6 lg:grid-cols-8">
                            <button
                                v-for="icon in section.icons"
                                :key="icon.key"
                                type="button"
                                :class="['flex flex-col items-center gap-2 rounded-xl border px-2 py-3 text-center transition hover:border-emerald-300 hover:bg-emerald-50/50 focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-emerald-200', icon.key === selected ? 'border-emerald-500 bg-emerald-50 ring-2 ring-emerald-500' : 'border-slate-200 bg-white']"
                                :title="icon.label"
                                @click="choose(icon)"
                            >
                                <span class="icon-tile size-9"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" aria-hidden="true" v-html="icon.svg"></svg></span>
                                <span class="w-full truncate text-[11px] font-semibold leading-tight text-slate-600">{{ icon.label }}</span>
                            </button>
                        </div>
                    </section>

                    <p v-if="library && results.length === 0" class="py-10 text-center text-sm text-slate-500">
                        {{ __('No hay iconos que coincidan. Prueba con otra palabra (también en inglés).') }}
                    </p>

                    <div v-if="results.length > limit" class="mt-4 text-center">
                        <button type="button" class="btn-secondary !px-4 !py-2 text-sm" @click="limit += 240">{{ __('Mostrar más') }}</button>
                    </div>
                </div>
            </div>
        </Modal>
    </div>
</template>
