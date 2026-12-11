<script setup lang="ts">
/**
 * Dashboard directory search: type part of a municipality or sub-entity
 * name and open its link (new tab) without going to the directory. An
 * entity without sub-entities is still findable: its row leads to its edit
 * page to add them.
 *
 * Keys: "/" focuses the box, ↑/↓ move the highlight, Enter opens it,
 * Escape clears the search.
 */
import { Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import type { ComponentPublicInstance } from 'vue';
import { create as entityCreate } from '@/actions/App/Http/Controllers/EntityController';
import { index as entityIndex } from '@/actions/App/Http/Controllers/EntityDirectoryController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import EntityLogo from '@/admin/components/EntityLogo.vue';
import { useTrans } from '@/admin/lib/i18n';
import type { DirectorySearchData, DirectorySearchRow } from '@/admin/types/components';
import ArrowRightIcon from '@/shared/ideal10/icons/ArrowRightIcon.vue';

const props = defineProps<{ search: DirectorySearchData }>();

const __ = useTrans();
const MAX_RESULTS = 8;
const normalize = (value: string | null | undefined): string => (value || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim().toLowerCase();

const query = ref('');
const active = ref(0);
const box = ref<HTMLInputElement | null>(null);
const links = ref<Record<string, Element | ComponentPublicInstance | null>>({});

function setLink(key: string, el: Element | ComponentPublicInstance | null): void {
    links.value[key] = el;
}

/** Matching rows, best first: name starts with the query, then contains it. */
const results = computed<DirectorySearchRow[]>(() => {
    const q = normalize(query.value);

    if (!q) {
        return [];
    }

    const words = q.split(/\s+/);
    const first = words[0] ?? '';
    const matches = props.search.rows.filter((row) => words.every((word) => row.text.includes(word)));
    matches.sort((a, b) => Number(!a.text.startsWith(first)) - Number(!b.text.startsWith(first)));

    return matches.slice(0, MAX_RESULTS);
});

function move(step: number): void {
    const count = results.value.length;

    if (count) {
        active.value = (active.value + step + count) % count;
    }
}

function openActive(): void {
    const row = results.value[active.value];
    const link = row ? links.value[row.key] : null;
    // An <a>, or the <Link> component (its element is $el).
    const element = link && '$el' in link ? link.$el : link;
    (element as HTMLElement | null)?.click();
}

function pick(name: string): void {
    query.value = name;
    active.value = 0;
    box.value?.focus();
}

const noMatch = computed(() => {
    const [before = '', after = ''] = __('Nada coincide con “:query”').split(':query');

    return { before, after };
});

function onSlash(event: KeyboardEvent): void {
    if (event.key === '/' && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement?.tagName ?? '')) {
        event.preventDefault();
        box.value?.focus();
    }
}
onMounted(() => window.addEventListener('keydown', onSlash));
onBeforeUnmount(() => window.removeEventListener('keydown', onSlash));
</script>

<template>
    <div class="card">
        <div class="flex items-center justify-between gap-3">
            <h3 class="font-bold text-slate-900">{{ __('Entrar a una entidad') }}</h3>
            <Link v-if="can('entities.view')" :href="entityIndex.url()" class="link-arrow">{{ __('Ver directorio') }} <ArrowRightIcon /></Link>
        </div>

        <p v-if="!search.rows.length" class="mt-3 text-sm text-slate-500">
            {{ __('Todavía no hay entidades.') }}
            <Link v-if="can('entities.create')" :href="entityCreate.url()" class="font-semibold text-emerald-700 hover:underline">{{ __('Agregar entidad') }}</Link>
        </p>
        <template v-else>
            <label class="relative mt-4 block">
                <span class="sr-only">{{ __('Buscar municipio o subentidad') }}</span>
                <span class="pointer-events-none absolute inset-y-0 left-4 flex items-center text-slate-400">
                    <AdminIcon name="magnifying-glass" class="h-5 w-5" />
                </span>
                <input ref="box" v-model="query" type="search"
                       :placeholder="__('Buscar municipio o subentidad…')" autocomplete="off"
                       class="field-input !py-3.5 pl-12 text-base"
                       @input="active = 0"
                       @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)"
                       @keydown.enter.prevent="openActive" @keydown.esc="query = ''">
                <kbd v-show="!query" class="pointer-events-none absolute inset-y-0 right-4 my-auto hidden h-6 items-center rounded-md border border-slate-200 bg-slate-50 px-2 text-xs font-semibold text-slate-500 sm:flex">/</kbd>
            </label>

            <!-- Results -->
            <ul v-show="query" class="mt-3 flex flex-col gap-1">
                <li v-for="(row, rank) in results" :key="row.key">
                    <a v-if="row.entity" :ref="(el) => setLink(row.key, el)" :href="row.href" target="_blank" rel="noopener"
                       :class="['group flex items-center gap-3 rounded-xl px-3 py-2.5 transition', rank === active ? 'bg-emerald-50 ring-1 ring-emerald-200' : '']"
                       @mouseenter="active = rank">
                        <EntityLogo :model="row.logo" class="h-10 w-10 rounded-lg text-xs" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-bold text-slate-900">{{ row.name }} <span class="font-medium text-slate-500">· {{ row.entity }}</span></span>
                            <span class="block truncate text-xs text-slate-500">{{ row.host }}</span>
                        </span>
                        <span :class="['flex h-8 w-8 shrink-0 items-center justify-center rounded-full transition', rank === active ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-400']">
                            <AdminIcon name="arrow-up-right" class="h-4 w-4" />
                        </span>
                        <span class="sr-only">{{ __('(se abre en una pestaña nueva)') }}</span>
                    </a>
                    <Link v-else :ref="(el) => setLink(row.key, el)" :href="row.href"
                          :class="['group flex items-center gap-3 rounded-xl px-3 py-2.5 transition', rank === active ? 'bg-emerald-50 ring-1 ring-emerald-200' : '']"
                          @mouseenter="active = rank">
                        <EntityLogo :model="row.logo" class="h-10 w-10 rounded-lg text-xs" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-bold text-slate-900">{{ row.name }}</span>
                            <span class="block truncate text-xs text-slate-500">{{ __('Sin subentidades todavía · Agregar') }}</span>
                        </span>
                        <span :class="['flex h-8 w-8 shrink-0 items-center justify-center rounded-full transition', rank === active ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-400']">
                            <AdminIcon name="pencil" class="h-4 w-4" />
                        </span>
                    </Link>
                </li>
            </ul>
            <p v-show="query && !results.length" class="mt-4 rounded-xl border-2 border-dashed border-slate-200 py-6 text-center text-sm text-slate-500">
                {{ noMatch.before }}<span>{{ query }}</span>{{ noMatch.after }}
            </p>

            <!-- Before typing: one-click shortcuts to each entity. -->
            <div v-show="!query" class="mt-4 flex flex-wrap gap-2">
                <button v-for="entity in search.entities" :key="entity.id" type="button" class="inline-flex items-center gap-2 rounded-full bg-white py-1 pr-3 pl-1 text-xs font-semibold text-slate-700 ring-1 ring-slate-200 transition hover:bg-emerald-50 hover:text-emerald-700 hover:ring-emerald-200" @click="pick(entity.name)">
                    <EntityLogo :model="entity.logo" class="h-6 w-6 rounded-full text-[9px]" />
                    {{ entity.name }}
                </button>
            </div>
        </template>
    </div>
</template>
