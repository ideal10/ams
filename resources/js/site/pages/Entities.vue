<script setup lang="ts">
/**
 * Directorio de entidades: the listed entities, each with its citizen portal
 * (Counter), its staff portal (Office), its Financiero and its other systems.
 * Same split layout as Enlaces de interés.
 */
import { computed, ref } from 'vue';
import Seo from '@/site/components/Seo.vue';
import SiteLayout from '@/site/layouts/SiteLayout.vue';

interface DirectoryLink {
    id: number;
    name: string;
    href: string;
    host: string;
}

interface DirectoryEntity {
    id: string;
    name: string;
    logo: string | null;
    initials: string;
    level: string | null;
    counter: string | null;
    office: string | null;
    financiero: string | null;
    links: DirectoryLink[];
    /** Lowercase, accent-free name, level and link names. */
    search: string;
}

const props = defineProps<{ entities: DirectoryEntity[] }>();

const query = ref('');
const q = computed(() => query.value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim());
const visible = computed(() => props.entities.filter((entity) => !q.value || entity.search.includes(q.value)));
const portals = computed(() => props.entities.filter((entity) => entity.counter || entity.office).length);
const linkCount = computed(() => props.entities.reduce((total, entity) => total + entity.links.length, 0));

const button = 'inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition';
</script>

<template>
    <Seo title="Entidades" description="Entidades que trabajan con IDEAL.10: pagos y consultas en línea, acceso de funcionarios y otros servicios de cada entidad." />

    <SiteLayout>
        <div class="split-layout">
            <aside class="split-sidebar">
                <p class="s-kicker">Directorio de entidades</p>
                <h1>Entidades que trabajan con IDEAL.10.</h1>
                <p class="s-lead">Encuentra tu entidad para pagar y consultar en línea, o para entrar como funcionario.</p>

                <div class="split-stats">
                    <div class="split-stat">
                        <div class="split-stat-num">{{ entities.length }}</div>
                        <div>
                            <div class="split-stat-label">Entidades</div>
                            <div class="split-stat-sub">{{ portals }} con pagos o acceso en línea</div>
                        </div>
                    </div>
                    <div class="split-stat">
                        <div class="split-stat-num">{{ linkCount }}</div>
                        <div>
                            <div class="split-stat-label">Otros servicios</div>
                            <div class="split-stat-sub">Sitios web · Sedes electrónicas</div>
                        </div>
                    </div>
                </div>

                <div class="split-search">
                    <svg width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <circle cx="11" cy="11" r="8" /><path d="m21 21-4.35-4.35" />
                    </svg>
                    <input id="entitySearch" v-model="query" type="text" placeholder="Buscar entidad…" aria-label="Buscar entidad">
                </div>
                <div :class="['s-count', q && visible.length > 0 ? 'active' : '']">{{ q ? `${visible.length} resultado${visible.length !== 1 ? 's' : ''}` : '' }}</div>

                <div class="split-footer">
                    Cada servicio abre en una pestaña nueva.
                </div>
            </aside>

            <main class="split-main w-full min-w-0">
                <div class="split-group-heading">
                    Entidades
                    <span class="split-group-count">{{ visible.length }}</span>
                </div>

                <ul class="grid gap-3 [grid-template-columns:repeat(auto-fill,minmax(280px,1fr))]">
                    <li v-for="entity in visible" :key="entity.id" class="flex flex-col rounded-[14px] border border-slate-200 bg-white p-4" :data-entity="entity.id">
                        <div class="flex items-center gap-3">
                            <img v-if="entity.logo" :src="entity.logo" :alt="entity.name" class="h-11 w-11 shrink-0 rounded-xl border border-slate-100 bg-white object-contain p-1">
                            <span v-else class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-sm font-bold text-emerald-700" aria-hidden="true">{{ entity.initials }}</span>
                            <div class="min-w-0">
                                <h2 class="text-sm font-semibold leading-snug text-slate-800">{{ entity.name }}</h2>
                                <p v-if="entity.level" class="split-card-meta">{{ entity.level }}</p>
                            </div>
                        </div>

                        <div v-if="entity.counter || entity.office || entity.financiero" class="mt-4 flex flex-wrap gap-2">
                            <a v-if="entity.counter" :href="entity.counter" target="_blank" rel="noopener" :class="[button, 'bg-emerald-600 text-white hover:bg-emerald-700']">Pagos y consultas</a>
                            <a v-if="entity.office" :href="entity.office" target="_blank" rel="noopener" :class="[button, 'border border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100']">Acceso funcionarios</a>
                            <a v-if="entity.financiero" :href="entity.financiero" target="_blank" rel="noopener" :class="[button, 'border border-slate-200 text-slate-600 hover:border-emerald-200 hover:text-emerald-700']">Financiero</a>
                        </div>

                        <ul v-if="entity.links.length" class="mt-3 space-y-1 border-t border-slate-100 pt-3">
                            <li v-for="link in entity.links" :key="link.id">
                                <a :href="link.href" target="_blank" rel="noopener" class="group flex items-baseline justify-between gap-2 text-xs">
                                    <span class="font-semibold text-slate-700 group-hover:text-emerald-700">{{ link.name }}</span>
                                    <span class="truncate text-[10px] uppercase tracking-wide text-slate-400">{{ link.host }}</span>
                                </a>
                            </li>
                        </ul>
                    </li>
                </ul>

                <div class="split-empty" :style="!visible.length ? 'display: block' : undefined">
                    <svg width="36" height="36" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <circle cx="11" cy="11" r="8" /><path d="m21 21-4.35-4.35" />
                    </svg>
                    <p>{{ q ? 'Sin resultados.' : 'Todavía no hay entidades en el directorio.' }}</p>
                </div>
            </main>
        </div>
    </SiteLayout>
</template>
