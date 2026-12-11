<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import DirectorySearch from '@/admin/components/dashboard/DirectorySearch.vue';
import SiteVisits from '@/admin/components/dashboard/SiteVisits.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import type { AdminPageProps } from '@/admin/types/AdminPageProps';
import type { DirectorySearchData, SiteVisitsData } from '@/admin/types/components';

defineProps<{
    today: string;
    totalItems: number;
    /** The sections this user may open, by sidebar group; `count` is null for a section without records to count. */
    groups: { label: string; items: { href: string; icon: string; label: string; count: number | null }[] }[];
    recent: { href: string; icon: string; title: string; label: string; date: string }[];
    health: { href: string; ok: boolean; title: string; detail: string }[];
    visits: SiteVisitsData;
    /** Only with the entities section. */
    search: DirectorySearchData | null;
}>();

const page = usePage<AdminPageProps>();
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Panel de administración')" :in-tab="false" />
        </template>

        <div class="space-y-10">
            <div>
                <h2 class="text-lg font-bold text-slate-900">{{ __('Hola, :name', { name: page.props.auth.user?.name }) }}</h2>
                <p class="mt-1 text-sm text-slate-500">{{ today }} &middot; {{ __(':count elementos de contenido en total', { count: totalItems }) }}</p>
            </div>

            <DirectorySearch v-if="search" :search="search" />

            <SiteVisits :visits="visits" />

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <!-- Recent activity -->
                <div class="card lg:col-span-2">
                    <h3 class="font-bold text-slate-900">{{ __('Actividad reciente') }}</h3>
                    <p class="mt-1 text-sm text-slate-500">{{ __('Últimos elementos creados o editados en el sitio.') }}</p>

                    <ul class="mt-5 divide-y divide-slate-100">
                        <li v-for="entry in recent" :key="entry.href">
                            <Link :href="entry.href" class="group flex items-center gap-4 py-4">
                                <div class="icon-tile icon-tile-hover h-10 w-10">
                                    <AdminIcon :name="entry.icon" class="h-5 w-5" />
                                </div>
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-sm font-semibold text-slate-900">{{ entry.title }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500">{{ entry.label }}</p>
                                </div>
                                <span class="shrink-0 text-xs text-slate-400">{{ entry.date }}</span>
                            </Link>
                        </li>
                        <li v-if="!recent.length" class="py-8 text-center text-sm text-slate-500">{{ __('Todavía no hay actividad registrada.') }}</li>
                    </ul>
                </div>

                <!-- Side column: site status (first on phones) -->
                <div class="order-first space-y-6 lg:order-none">
                    <!-- What the panel's content is doing to the Site (App\Site\Support\SiteHealth),
                         only for the sections this user may open. -->
                    <div v-if="health.length" class="card">
                        <h3 class="font-bold text-slate-900">{{ __('Estado del sitio público') }}</h3>
                        <p class="mt-1 text-sm text-slate-500">{{ __('Cómo se ve la web con el contenido actual.') }}</p>
                        <ul class="mt-4 space-y-2">
                            <li v-for="check in health" :key="check.title">
                                <Link :href="check.href" :class="['group flex gap-3 rounded-xl px-3 py-2.5 transition', check.ok ? 'hover:bg-slate-50' : 'bg-amber-50 ring-1 ring-amber-200 hover:bg-amber-100/70']">
                                    <svg v-if="check.ok" class="mt-0.5 h-5 w-5 shrink-0 text-emerald-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
                                    <svg v-else class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/></svg>
                                    <span class="min-w-0">
                                        <span :class="['block text-sm font-semibold', check.ok ? 'text-slate-800' : 'text-amber-900']">{{ check.title }}</span>
                                        <span :class="['block text-xs', check.ok ? 'text-slate-500' : 'text-amber-800']">{{ check.detail }}</span>
                                    </span>
                                </Link>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>
            <!-- Sections, grouped: counts + quick access -->
            <div class="space-y-8">
                <div v-for="group in groups" :key="group.label">
                    <p class="admin-sidebar-group-label mb-4">{{ group.label }}</p>
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        <Link v-for="item in group.items" :key="item.href" :href="item.href" class="card-interactive group flex items-center gap-4">
                            <div class="icon-tile icon-tile-hover h-12 w-12">
                                <AdminIcon :name="item.icon" class="h-6 w-6" />
                            </div>
                            <div>
                                <p v-if="item.count !== null" class="text-2xl font-extrabold leading-none text-slate-900">{{ item.count }}</p>
                                <p :class="['text-sm font-semibold text-slate-600', item.count !== null && 'mt-1.5']">{{ item.label }}</p>
                            </div>
                        </Link>
                    </div>
                </div>
            </div>
        </div>
    </AdminLayout>
</template>
