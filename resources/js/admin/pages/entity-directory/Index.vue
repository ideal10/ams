<script setup lang="ts">
/**
 * Entidades → Directorio (ported from ideal-10.com): a searchable grid of
 * entity cards; clicking one opens a side panel with its accesses (Counter,
 * Office, Financiero, built from its subdomain), its other links and its
 * dependencies. It is the entity index: with the permissions, entities are
 * created ("Nueva entidad"), edited and deleted (the panel's buttons) here.
 *
 * The side panel opens in two steps so the slide stays smooth: `selected`
 * renders the entity's content while the panel is still off-screen, and
 * `panel` starts the slide on a later frame. Closing does the reverse.
 */
import { Link } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { create, destroy, edit } from '@/actions/App/Http/Controllers/EntityController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import EntityLogo from '@/admin/components/EntityLogo.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { normalize } from '@/admin/lib/entity-names';
import { useTrans } from '@/admin/lib/i18n';
import { lockScroll, unlockScroll } from '@/admin/lib/scroll-lock';
import type { EntityLogoModel } from '@/admin/types/components';

interface DirectoryLink {
    id: number;
    name: string;
    href: string;
    host: string;
    logo: EntityLogoModel;
    search: string;
}

interface DirectoryEntity {
    id: string;
    slug: string;
    name: string;
    logo: EntityLogoModel;
    level: string | null;
    parent: string | null;
    parentId: string | null;
    tenant: string | null;
    isActive: boolean;
    isListed: boolean;
    linksLabel: string;
    search: string;
    access: { counter: string | null; office: string | null; financiero: string | null };
    links: DirectoryLink[];
}

const props = defineProps<{ entities: DirectoryEntity[]; summary: string }>();
const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);

const __ = useTrans();
const SLIDE_OUT_MS = 200;

const query = ref('');
const q = computed(() => normalize(query.value));

const entityVisible = (entity: DirectoryEntity): boolean => !q.value || entity.search.includes(q.value) || entity.links.some((link) => link.search.includes(q.value));

/** Links that match when only they (not the entity) match. */
const matchingLinks = (entity: DirectoryEntity): number[] => (!q.value || entity.search.includes(q.value)
    ? []
    : entity.links.filter((link) => link.search.includes(q.value)).map((link) => link.id));

const visibleCount = computed(() => props.entities.filter(entityVisible).length);
const countText = computed(() => (visibleCount.value === 1 ? __('1 entidad coincide') : __(':count entidades coinciden')).replace(':count', String(visibleCount.value)));
const noMatch = computed(() => {
    const [before = '', after = ''] = __('Nada coincide con “:query”').split(':query');

    return { before, after };
});

const selected = ref<string | null>(null);
const panel = ref(false);
const panelClose = ref<HTMLButtonElement | null>(null);
const current = computed(() => props.entities.find((entity) => entity.id === selected.value));
const dependencies = computed(() => props.entities.filter((entity) => entity.parentId !== null && entity.parentId === selected.value));

/** The accesses built from the subdomain: what citizens and staff open. */
const accesses = computed(() => {
    const entity = current.value;

    if (!entity) {
        return [];
    }

    return [
        { key: 'counter', label: __('Pagos y consultas'), hint: __('Portal de los ciudadanos'), icon: 'credit-card', url: entity.access.counter },
        { key: 'office', label: __('Acceso funcionarios'), hint: __('Portal de los funcionarios'), icon: 'shield-check', url: entity.access.office },
        { key: 'financiero', label: __('Financiero'), hint: __('Sistema financiero de la entidad'), icon: 'chart-bar', url: entity.access.financiero },
    ].filter((access): access is typeof access & { url: string } => access.url !== null);
});

let clearing: ReturnType<typeof setTimeout> | undefined;

function open(id: string): void {
    clearTimeout(clearing);
    selected.value = id;
    lockScroll();

    // Two frames: one for Vue to render the content, one for the browser to paint it.
    requestAnimationFrame(() => requestAnimationFrame(() => {
        panel.value = true;
        nextTick(() => panelClose.value?.focus({ preventScroll: true }));
    }));
}

/** A dependency opens in the same panel. */
function switchTo(id: string): void {
    selected.value = id;
}

// The confirmation opens once the panel is out of the way.
function confirmDelete(entity: DirectoryEntity): void {
    close();
    deleteModal.value?.open(destroy.url(entity.id));
}

function close(): void {
    if (!panel.value && selected.value === null) {
        return;
    }

    panel.value = false;
    unlockScroll();
    clearing = setTimeout(() => (selected.value = null), SLIDE_OUT_MS);
}

const onKey = (e: KeyboardEvent): void => {
    if (e.key === 'Escape') {
        close();
    }
};
onMounted(() => document.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    document.removeEventListener('keydown', onKey);
    clearTimeout(clearing);
    unlockScroll();
});
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Directorio de entidades')" />
        </template>

        <div>
            <!-- Search -->
            <div v-if="entities.length" class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                <label class="relative block w-full sm:max-w-sm">
                    <span class="sr-only">{{ __('Buscar entidad o enlace') }}</span>
                    <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400">
                        <AdminIcon name="magnifying-glass" class="h-4 w-4" />
                    </span>
                    <input v-model="query" type="search" :placeholder="__('Buscar entidad o enlace…')" class="field-input !py-2.5 pl-10">
                </label>
                <div class="flex items-center justify-between gap-3 sm:justify-end">
                    <p class="text-sm text-slate-500">{{ query ? countText : summary }}</p>
                    <Link v-if="can('entities.create')" :href="create.url()" class="btn-primary !px-4 !py-2.5">
                        <AdminIcon name="plus" class="h-4 w-4" />
                        {{ __('Nueva entidad') }}
                    </Link>
                </div>
            </div>

            <div v-if="!entities.length" class="card flex flex-col items-center py-16 text-center">
                <span class="icon-tile h-16 w-16"><AdminIcon name="squares" class="h-8 w-8" /></span>
                <h2 class="mt-5 text-lg font-bold text-slate-900">{{ __('El directorio está vacío') }}</h2>
                <p class="mt-1 max-w-sm text-sm text-slate-500">{{ __('Cuando agregues entidades aparecerán aquí.') }}</p>
                <Link v-if="can('entities.create')" :href="create.url()" class="btn-primary mt-6">{{ __('Nueva entidad') }}</Link>
            </div>
            <template v-else>
                <!-- Entity cards --------------------------------------------- -->
                <ul class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-5">
                    <Transition
                        v-for="entity in entities"
                        :key="entity.id"
                        enter-active-class="transition ease-out duration-150" enter-from-class="opacity-0" enter-to-class="opacity-100"
                        leave-active-class="transition ease-in duration-75" leave-from-class="opacity-100" leave-to-class="opacity-0"
                    >
                        <li v-show="entityVisible(entity)" :data-tenant="entity.tenant ? '' : undefined">
                            <button
                                type="button"
                                class="group flex h-full w-full flex-col overflow-hidden rounded-2xl bg-white text-left shadow-sm ring-1 ring-slate-100 transition duration-300 ease-out hover:-translate-y-1 hover:shadow-xl hover:shadow-emerald-900/10 hover:ring-emerald-200 focus:outline-none focus-visible:ring-4 focus-visible:ring-emerald-300"
                                @click="open(entity.id)"
                            >
                                <!-- Cover: the logo itself, blown up and blurred, tints each card with its own colors. -->
                                <span class="relative block h-24 overflow-hidden bg-gradient-to-br from-emerald-500 to-teal-700">
                                    <template v-if="entity.logo.url">
                                        <img :src="entity.logo.url" alt="" class="absolute inset-0 h-full w-full scale-150 object-cover opacity-70 blur-2xl saturate-150" aria-hidden="true">
                                        <span class="absolute inset-0 bg-gradient-to-b from-white/10 to-white/40"></span>
                                    </template>
                                    <span v-else class="absolute inset-0 opacity-25 [background-image:radial-gradient(rgba(255,255,255,.8)_1px,transparent_1px)] [background-size:14px_14px]"></span>
                                </span>

                                <span class="relative -mt-10 flex justify-center">
                                    <span class="rounded-[1.25rem] bg-white p-1 shadow-lg shadow-slate-900/10 transition duration-300 group-hover:scale-105 group-hover:-rotate-2">
                                        <EntityLogo :model="entity.logo" class="h-16 w-16 rounded-2xl text-xl" />
                                    </span>
                                </span>

                                <span class="flex flex-1 flex-col items-center px-4 pt-3 pb-4 text-center">
                                    <span class="text-base font-extrabold leading-tight text-slate-900">{{ entity.name }}</span>
                                    <span class="mt-0.5 text-xs text-slate-500">
                                        {{ entity.linksLabel }}
                                    </span>

                                    <!-- AMS status: inactive, or run on AMS (tenant). -->
                                    <span v-if="!entity.isActive || entity.tenant" class="ams-only mt-2 flex flex-wrap justify-center gap-1">
                                        <span v-if="!entity.isActive" class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">{{ __('Inactiva') }}</span>
                                        <span v-if="entity.tenant" class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-emerald-200">AMS</span>
                                    </span>

                                    <!-- While searching, name the links that matched. -->
                                    <span v-show="matchingLinks(entity).length" class="mt-2 flex flex-wrap justify-center gap-1">
                                        <span v-for="link in entity.links" v-show="matchingLinks(entity).includes(link.id)" :key="link.id" class="rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 ring-1 ring-emerald-200">{{ link.name }}</span>
                                    </span>

                                    <span v-if="entity.links.length" v-show="!matchingLinks(entity).length" class="mt-auto flex items-center pt-3">
                                        <span class="flex -space-x-2">
                                            <EntityLogo v-for="link in entity.links.slice(0, 5)" :key="link.id" :model="link.logo" class="h-7 w-7 rounded-full text-[9px] ring-2 ring-white" />
                                        </span>
                                        <span v-if="entity.links.length > 5" class="-ml-2 flex h-7 w-7 items-center justify-center rounded-full bg-slate-100 text-[10px] font-bold text-slate-600 ring-2 ring-white">+{{ entity.links.length - 5 }}</span>
                                    </span>
                                </span>
                            </button>
                        </li>
                    </Transition>
                </ul>

                <div v-show="query && visibleCount === 0" class="mt-8 rounded-3xl border-2 border-dashed border-slate-200 py-14 text-center">
                    <p class="text-lg font-bold text-slate-900">{{ noMatch.before }}<span>{{ query }}</span>{{ noMatch.after }}</p>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Prueba con el nombre, el slug o el subdominio de la entidad, o con el de un enlace.') }}</p>
                </div>

                <!-- Side panel ---------------------------------------------- -->
                <div v-show="selected !== null" class="fixed inset-0 z-50" role="dialog" aria-modal="true">
                    <Transition
                        enter-active-class="transition ease-out duration-300" enter-from-class="opacity-0" enter-to-class="opacity-100"
                        leave-active-class="transition ease-in duration-300" leave-from-class="opacity-100" leave-to-class="opacity-0"
                    >
                        <div v-show="panel" class="absolute inset-0 bg-slate-900/50" @click="close"></div>
                    </Transition>

                    <div
                        :class="['absolute inset-y-0 right-0 flex w-full max-w-xl flex-col overflow-hidden bg-slate-50 shadow-2xl transition-transform will-change-transform', panel ? 'translate-x-0 duration-300 ease-out' : 'translate-x-full duration-200 ease-in']"
                    >
                        <div v-if="current" class="flex h-full flex-col overflow-y-auto">
                            <!-- Panel cover -->
                            <header class="relative shrink-0 overflow-hidden bg-gradient-to-br from-emerald-600 to-teal-800 px-6 pt-6 pb-8 text-white sm:px-8">
                                <template v-if="current.logo.url">
                                    <img :src="current.logo.url" alt="" class="absolute inset-0 h-full w-full scale-150 object-cover opacity-50 blur-3xl saturate-150" aria-hidden="true">
                                    <span class="absolute inset-0 bg-gradient-to-t from-slate-900/70 via-slate-900/30 to-transparent"></span>
                                </template>
                                <span v-else class="absolute inset-0 opacity-20 [background-image:radial-gradient(rgba(255,255,255,.8)_1px,transparent_1px)] [background-size:16px_16px]"></span>

                                <div class="relative flex justify-end">
                                    <button ref="panelClose" type="button" class="rounded-full bg-white/15 p-2 text-white ring-1 ring-white/30 transition hover:bg-white/25 focus:outline-none focus-visible:ring-4 focus-visible:ring-white/50" :title="__('Cerrar')" @click="close">
                                        <AdminIcon name="x-mark" class="h-5 w-5" />
                                        <span class="sr-only">{{ __('Cerrar') }}</span>
                                    </button>
                                </div>

                                <div class="relative mt-2 flex flex-col items-center text-center sm:flex-row sm:items-end sm:gap-6 sm:text-left">
                                    <span class="rounded-[2rem] bg-white p-2 shadow-2xl">
                                        <EntityLogo :model="current.logo" class="h-28 w-28 rounded-[1.6rem] text-4xl" />
                                    </span>
                                    <div class="mt-4 min-w-0 sm:mt-0 sm:pb-1">
                                        <h2 class="text-2xl font-extrabold tracking-tight drop-shadow sm:text-3xl">{{ current.name }}</h2>
                                        <p class="mt-1 text-sm text-white/85">
                                            {{ [current.level, current.parent, current.tenant ? __('Tenant :name', { name: current.tenant }) : null].filter(Boolean).join(' · ') || current.linksLabel }}
                                        </p>
                                        <div class="mt-3 flex flex-wrap justify-center gap-2 sm:justify-start">
                                            <Link v-if="can('entities.update')" :href="edit.url(current.id)" class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3.5 py-1.5 text-xs font-bold text-white ring-1 ring-white/40 transition hover:bg-white/25">
                                                <AdminIcon name="pencil" class="h-3.5 w-3.5" />
                                                {{ __('Editar') }}
                                            </Link>
                                            <button v-if="can('entities.delete')" type="button" class="inline-flex items-center gap-1.5 rounded-full bg-white/15 px-3.5 py-1.5 text-xs font-bold text-white ring-1 ring-white/40 transition hover:bg-red-600 hover:ring-red-600" @click="confirmDelete(current)">
                                                <AdminIcon name="trash" class="h-3.5 w-3.5" />
                                                {{ __('Eliminar') }}
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </header>

                            <div class="flex-1 space-y-6 px-6 py-6 sm:px-8">
                                <!-- Accesses built from the subdomain -->
                                <section>
                                    <h3 class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('Accesos') }}</h3>
                                    <div v-if="accesses.length" class="grid gap-2 sm:grid-cols-2">
                                        <a v-for="access in accesses" :key="access.key" :href="access.url" target="_blank" rel="noopener"
                                           class="group flex items-center gap-3 rounded-2xl bg-white px-4 py-3 shadow-sm ring-1 ring-slate-100 transition hover:bg-emerald-50/60 hover:ring-emerald-200">
                                            <span class="icon-tile h-10 w-10 shrink-0"><AdminIcon :name="access.icon" class="h-5 w-5" /></span>
                                            <span class="min-w-0 flex-1">
                                                <span class="block truncate text-sm font-bold text-slate-900 group-hover:text-emerald-700">{{ access.label }}</span>
                                                <span class="block truncate text-xs text-slate-500">{{ access.hint }}</span>
                                            </span>
                                            <AdminIcon name="arrow-up-right" class="h-4 w-4 shrink-0 text-slate-400 group-hover:text-emerald-700" />
                                            <span class="sr-only">{{ __('(se abre en una pestaña nueva)') }}</span>
                                        </a>
                                    </div>
                                    <p v-else class="rounded-2xl border-2 border-dashed border-slate-200 bg-white px-4 py-4 text-sm text-slate-500">
                                        {{ __('Sin accesos: la entidad no tiene subdominio ni portales habilitados.') }}
                                    </p>
                                </section>

                                <!-- Other links (entity_links) -->
                                <section>
                                    <h3 class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('Otros enlaces') }}</h3>
                                    <div v-if="!current.links.length" class="rounded-3xl border-2 border-dashed border-slate-200 bg-white py-8 text-center">
                                        <p class="font-bold text-slate-900">{{ __('Todavía no tiene enlaces') }}</p>
                                        <Link v-if="can('entities.update')" :href="edit.url(current.id)" class="mt-3 inline-block text-sm font-semibold text-emerald-700 hover:underline">{{ __('Agregar enlaces') }}</Link>
                                    </div>
                                    <ul v-else class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                                        <li v-for="link in current.links" :key="link.id">
                                            <a :href="link.href" target="_blank" rel="noopener"
                                               class="group flex items-center gap-4 px-4 py-3 transition hover:bg-emerald-50/60 focus:outline-none focus-visible:bg-emerald-50">
                                                <EntityLogo :model="link.logo" class="h-11 w-11 rounded-xl text-sm" />
                                                <span class="min-w-0 flex-1">
                                                    <span class="block truncate text-sm font-bold text-slate-900 group-hover:text-emerald-700">{{ link.name }}</span>
                                                    <span class="block truncate text-xs text-slate-500">{{ link.host }}</span>
                                                </span>
                                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-400 transition group-hover:bg-emerald-600 group-hover:text-white">
                                                    <AdminIcon name="arrow-up-right" class="h-4 w-4" />
                                                </span>
                                                <span class="sr-only">{{ __('(se abre en una pestaña nueva)') }}</span>
                                            </a>
                                        </li>
                                    </ul>
                                </section>

                                <!-- Dependencies (child entities) -->
                                <section v-if="dependencies.length">
                                    <h3 class="mb-2 text-xs font-bold uppercase tracking-wide text-slate-500">{{ __('Dependencias') }}</h3>
                                    <ul class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                                        <li v-for="dependency in dependencies" :key="dependency.id">
                                            <button type="button" class="group flex w-full items-center gap-4 px-4 py-3 text-left transition hover:bg-emerald-50/60" @click="switchTo(dependency.id)">
                                                <EntityLogo :model="dependency.logo" class="h-11 w-11 rounded-xl text-sm" />
                                                <span class="min-w-0 flex-1 truncate text-sm font-bold text-slate-900 group-hover:text-emerald-700">{{ dependency.name }}</span>
                                            </button>
                                        </li>
                                    </ul>
                                </section>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar esta entidad?')" :text="__('Se eliminarán también sus enlaces y su logo; sus dependencias quedan sin entidad padre y su tenant AMS no se borra. Esta acción no se puede deshacer.')" />
    </AdminLayout>
</template>
