<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import CatalogIcon from '@/site/components/CatalogIcon.vue';
import Seo from '@/site/components/Seo.vue';
import ArrowRightIcon from '@/site/components/icons/ArrowRightIcon.vue';
import ChevronLeftIcon from '@/site/components/icons/ChevronLeftIcon.vue';
import SiteLayout from '@/site/layouts/SiteLayout.vue';
import type { SiteProductModule } from '@/site/types/SitePageProps';
import { contact, home, ideal10 } from '@/routes/site';
import { show as productModule } from '@/routes/site/product-modules';

const props = defineProps<{
    current: SiteProductModule;
    /** 1-based position of `current` in the list. */
    position: number;
    productModules: SiteProductModule[];
    /** The Markdown, rendered and sanitized on the server. */
    renderedContent: string;
}>();

const others = computed(() => props.productModules.filter((c) => c.slug !== props.current.slug));
</script>

<template>
    <Seo :title="current.name" />

    <SiteLayout>
        <!-- HERO ------------------------------------------------------------------ -->
        <section class="relative overflow-hidden bg-white pt-28 pb-16 dark:bg-slate-950 lg:pt-32 lg:pb-20">
            <div class="pointer-events-none absolute -top-32 right-0 h-[600px] w-[600px] rounded-full bg-emerald-50 opacity-80 blur-3xl dark:opacity-10"></div>
            <div class="pointer-events-none absolute top-24 left-1/3 h-72 w-72 rounded-full bg-emerald-100 opacity-40 blur-2xl dark:opacity-5"></div>

            <div class="container-page relative">
                <nav class="flex flex-wrap items-center gap-2 text-sm text-slate-500 dark:text-slate-400" aria-label="Breadcrumb">
                    <Link :href="home()" class="transition hover:text-emerald-700 dark:hover:text-emerald-400">Inicio</Link>
                    <span aria-hidden="true" class="text-slate-300 dark:text-slate-600">›</span>
                    <Link :href="ideal10()" class="transition hover:text-emerald-700 dark:hover:text-emerald-400">IDEAL.10</Link>
                    <span aria-hidden="true" class="text-slate-300 dark:text-slate-600">›</span>
                    <span class="font-semibold text-slate-700 dark:text-slate-200">{{ current.name }}</span>
                </nav>

                <div class="mt-10 grid gap-12 lg:grid-cols-[1.15fr_.85fr] lg:items-center">
                    <div>
                        <p class="kicker">Componente {{ position }} de {{ productModules.length }}</p>
                        <h1 class="heading-page">{{ current.name }}</h1>
                        <p class="mt-5 max-w-2xl text-lg leading-8 text-slate-600 dark:text-slate-300">{{ current.body }}</p>

                        <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                            <Link :href="contact()" class="btn-primary">Solicitar información <ArrowRightIcon /></Link>
                            <Link :href="ideal10()" class="btn-secondary"><ChevronLeftIcon />Ver todos los componentes</Link>
                        </div>
                    </div>

                    <div class="relative">
                        <div class="absolute -inset-4 -z-10 rounded-3xl bg-emerald-100/60 blur-2xl dark:bg-emerald-900/30"></div>
                        <div class="rounded-3xl border border-emerald-100 bg-gradient-to-br from-white to-emerald-50/50 p-8 shadow-2xl shadow-emerald-100/40 dark:border-slate-700 dark:from-slate-900 dark:to-slate-900 dark:shadow-emerald-950/30 sm:p-10">
                            <div class="icon-tile h-20 w-20 rounded-2xl">
                                <CatalogIcon :svg="current.iconSvg" class="h-10 w-10" />
                            </div>
                            <p class="mt-6 text-xs font-bold uppercase tracking-widest text-emerald-600 dark:text-emerald-400">Plataforma IDEAL.10</p>
                            <h2 class="mt-2 text-2xl font-bold text-slate-900 dark:text-white">Módulo integrado</h2>
                            <p class="mt-3 text-sm leading-6 text-slate-500 dark:text-slate-400">Diseñado para operar bajo la normativa de entidades públicas territoriales con trazabilidad y consistencia entre procesos.</p>

                            <dl class="mt-6 grid grid-cols-2 gap-4 border-t border-slate-100 pt-6 dark:border-slate-800">
                                <div>
                                    <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Modalidad</dt>
                                    <dd class="mt-1 text-sm font-bold text-slate-900 dark:text-white">En la nube</dd>
                                </div>
                                <div>
                                    <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Soporte</dt>
                                    <dd class="mt-1 text-sm font-bold text-slate-900 dark:text-white">Acompañado</dd>
                                </div>
                            </dl>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- CONTENT --------------------------------------------------------------- -->
        <section class="bg-slate-50 py-16 dark:bg-slate-900 lg:py-20">
            <div class="container-page">
                <div class="mx-auto max-w-4xl">
                    <div class="mb-8 inline-flex items-center gap-2 rounded-full bg-white px-4 py-2 text-xs font-bold uppercase tracking-widest text-emerald-700 ring-1 ring-emerald-100 dark:bg-slate-950 dark:text-emerald-300 dark:ring-emerald-900">
                        <span class="relative flex h-2 w-2">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
                        </span>
                        Detalles del componente
                    </div>

                    <article class="component-prose rounded-3xl border border-slate-100 bg-white p-8 shadow-sm dark:border-slate-800 dark:bg-slate-950 sm:p-12" v-html="renderedContent"></article>
                </div>
            </div>
        </section>

        <!-- OTHER COMPONENTS ------------------------------------------------------ -->
        <section class="section">
            <div class="container-page">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div class="max-w-2xl">
                        <p class="kicker">Más componentes</p>
                        <h2 class="heading-section">Explora los otros módulos de IDEAL.10</h2>
                    </div>
                    <Link :href="ideal10()" class="link-arrow">Ver todos <ArrowRightIcon /></Link>
                </div>

                <div class="mt-10 grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    <Link v-for="c in others" :key="c.slug" :href="productModule(c)" class="card-interactive group">
                        <div class="icon-tile icon-tile-hover mb-4 h-11 w-11 dark:group-hover:bg-emerald-600 dark:group-hover:text-white">
                            <CatalogIcon :svg="c.iconSvg" class="h-5 w-5" />
                        </div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">{{ c.name }}</h3>
                        <p class="mt-2 text-sm leading-6 text-slate-600 dark:text-slate-300">{{ c.body }}</p>
                        <span class="link-arrow mt-4">Leer más <ArrowRightIcon class="h-3.5 w-3.5" /></span>
                    </Link>
                </div>
            </div>
        </section>
    </SiteLayout>
</template>
