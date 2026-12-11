<script setup lang="ts">
/**
 * The logo picker of the entity forms (ported from ideal-10.com's entity
 * editor): the Site clients' logos, best matches first, plus "upload another
 * image". A client scores one point per word it shares with the target's own
 * name, and two with the context (target + entity name), so "Concejo" in
 * "Alcaldía de Cubarral" puts "Concejo de Cubarral" on top.
 */
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import { useTrans } from '@/admin/lib/i18n';
import { normalize, words } from '@/admin/lib/entity-names';
import type { LogoClient } from '@/admin/types/EntityFormOptions';

const props = withDefaults(defineProps<{
    open: boolean;
    /** Whose logo is being chosen ("Para :name"). */
    label: string;
    clients: LogoClient[];
    selectedClientId: number | null;
    /** The target's own name and the surrounding entity's name, for the suggestions. */
    ownName: string;
    contextName: string;
    allowUpload?: boolean;
}>(), { allowUpload: true });

const emit = defineEmits<{ choose: [client: LogoClient]; upload: []; close: [] }>();

const __ = useTrans();
const query = ref('');
const search = ref<HTMLInputElement | null>(null);

const ranked = computed(() => {
    const q = normalize(query.value);
    const context = new Set(words(`${props.ownName} ${props.contextName}`));
    const own = new Set(words(props.ownName));

    return props.clients
        .filter((client) => !q || normalize(client.name).includes(q))
        .map((client) => {
            const clientWords = words(client.name);

            return { ...client, score: clientWords.filter((word) => context.has(word)).length * 2 + clientWords.filter((word) => own.has(word)).length };
        })
        .sort((a, b) => b.score - a.score || a.name.localeCompare(b.name));
});

const splitAt = (text: string, placeholder: string): { before: string; after: string } => {
    const [before = '', after = ''] = text.split(placeholder);

    return { before, after };
};
const pickerFor = computed(() => splitAt(__('Para :name'), ':name'));
const noMatch = computed(() => splitAt(__('Ningún cliente coincide con “:query”.'), ':query'));

function onKey(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        emit('close');
    }
}

watch(() => props.open, (open) => {
    if (open) {
        query.value = '';
        document.addEventListener('keydown', onKey);
        nextTick(() => search.value?.focus());
    } else {
        document.removeEventListener('keydown', onKey);
    }
});
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <Transition
        enter-active-class="transition ease-out duration-150" enter-from-class="opacity-0" enter-to-class="opacity-100"
        leave-active-class="transition ease-in duration-75" leave-from-class="opacity-100" leave-to-class="opacity-0"
    >
        <div
            v-show="open"
            class="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/50 p-0 backdrop-blur-sm sm:items-center sm:p-6"
            role="dialog"
            aria-modal="true"
            aria-labelledby="logo-picker-title"
            @click.self="emit('close')"
        >
            <div v-show="open" class="flex max-h-[85vh] w-full max-w-3xl flex-col overflow-hidden rounded-t-3xl bg-white shadow-2xl sm:rounded-3xl">
                <header class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 pt-5 pb-4">
                    <div class="min-w-0">
                        <h2 id="logo-picker-title" class="text-lg font-bold text-slate-900">{{ __('Elegir logo') }}</h2>
                        <p class="truncate text-sm text-slate-500">{{ pickerFor.before }}<span class="font-semibold text-slate-700">{{ label }}</span>{{ pickerFor.after }}</p>
                    </div>
                    <button type="button" class="btn-icon" :title="__('Cerrar')" @click="emit('close')">
                        <AdminIcon name="x-mark" class="h-5 w-5" />
                        <span class="sr-only">{{ __('Cerrar') }}</span>
                    </button>
                </header>

                <div class="flex flex-col gap-3 border-b border-slate-100 px-6 py-4 sm:flex-row">
                    <label class="relative block flex-1">
                        <span class="sr-only">{{ __('Buscar cliente') }}</span>
                        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-slate-400">
                            <AdminIcon name="magnifying-glass" class="h-4 w-4" />
                        </span>
                        <input ref="search" v-model="query" type="search" :placeholder="__('Buscar entre los clientes…')" class="field-input !py-2.5 pl-9" @keydown.enter.prevent>
                    </label>
                    <button v-if="allowUpload" type="button" class="btn-secondary !px-4 !py-2.5" @click="emit('upload')">
                        <AdminIcon name="photo" class="h-4 w-4" />
                        {{ __('Subir otra imagen') }}
                    </button>
                </div>

                <div class="overflow-y-auto px-6 py-5">
                    <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 md:grid-cols-4">
                        <li v-for="client in ranked" :key="client.id">
                            <button
                                type="button"
                                :class="['relative flex h-full w-full flex-col items-center gap-2 rounded-2xl border p-3 text-center transition hover:-translate-y-0.5 hover:border-emerald-300 hover:shadow-md focus:outline-none focus:ring-4 focus:ring-emerald-200', selectedClientId === client.id ? 'border-emerald-500 bg-emerald-50 ring-2 ring-emerald-500' : 'border-slate-200 bg-white']"
                                @click="emit('choose', client)"
                            >
                                <span v-show="client.score >= 2 && !query" class="absolute top-2 left-2 rounded-full bg-emerald-600 px-1.5 py-0.5 text-[10px] font-bold text-white">{{ __('Sugerido') }}</span>
                                <img :src="client.img ?? undefined" :alt="client.name" class="h-20 w-full object-contain" loading="lazy">
                                <span class="line-clamp-2 text-xs font-semibold leading-4 text-slate-700">{{ client.name }}</span>
                            </button>
                        </li>
                    </ul>

                    <div v-show="ranked.length === 0" class="py-10 text-center">
                        <p class="font-semibold text-slate-900">{{ noMatch.before }}<span>{{ query }}</span>{{ noMatch.after }}</p>
                        <p class="mt-1 text-sm text-slate-500">{{ __('Puedes subir una imagen desde tu equipo, o agregar el cliente en la sección Clientes.') }}</p>
                    </div>
                </div>
            </div>
        </div>
    </Transition>
</template>
