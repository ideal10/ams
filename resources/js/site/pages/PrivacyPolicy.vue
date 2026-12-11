<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import ArrowRightIcon from '@/shared/ideal10/icons/ArrowRightIcon.vue';
import WhatsappIcon from '@/shared/ideal10/icons/WhatsappIcon.vue';
import Seo from '@/site/components/Seo.vue';
import SiteLayout from '@/site/layouts/SiteLayout.vue';
import type { PolicySection, SitePageProps } from '@/site/types/SitePageProps';
import { contact, home } from '@/routes/site';

const props = defineProps<{
    publishedAt: string;
    /**
     * The policy's Markdown, rendered and sanitized on the server
     * (App\Site\Support\Markdown); each ## section has an id for the index.
     */
    html: string;
    /** One entry per section. */
    toc: PolicySection[];
}>();

const page = usePage<SitePageProps>();
const whatsapp = computed(() => page.props.supportPhones?.find((phone) => phone.isWhatsapp));

// The index marks the section being read.
const current = ref<string | null>(props.toc[0]?.id ?? null);
const tocOpen = ref(false); // the index on phones, folded by default
let observer: IntersectionObserver | null = null;

onMounted(() => {
    const headings = props.toc
        .map((item) => document.getElementById(item.id))
        .filter((heading): heading is HTMLElement => heading !== null);

    if (!headings.length || !('IntersectionObserver' in window)) {
        return;
    }

    observer = new IntersectionObserver((entries) => {
        const visible = entries
            .filter((entry) => entry.isIntersecting)
            .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top);

        if (visible.length) {
            current.value = visible[0].target.id;
        }
    }, { rootMargin: '-96px 0px -65% 0px' });

    headings.forEach((heading) => observer?.observe(heading));
});
onBeforeUnmount(() => observer?.disconnect());

const print = (): void => window.print();
</script>

<template>
    <Seo title="Política de tratamiento de datos personales" description="Cómo IDEAL 10 S.A.S. recolecta, usa y protege tus datos personales, y cómo puedes conocerlos, actualizarlos o pedir que se eliminen, según la Ley 1581 de 2012." />

    <SiteLayout>
        <!-- HERO ------------------------------------------------------------------ -->
        <section class="relative overflow-hidden bg-white pt-28 pb-12 dark:bg-slate-950 lg:pt-32 print:pt-0 print:pb-6">
            <div class="pointer-events-none absolute -top-32 right-0 h-[520px] w-[520px] rounded-full bg-emerald-50 opacity-80 blur-3xl dark:opacity-10 print:hidden"></div>

            <div class="container-page relative">
                <nav class="flex flex-wrap items-center gap-2 text-sm text-slate-500 dark:text-slate-400 print:hidden" aria-label="Breadcrumb">
                    <Link :href="home()" class="transition hover:text-emerald-700 dark:hover:text-emerald-400">Inicio</Link>
                    <span aria-hidden="true" class="text-slate-300 dark:text-slate-600">›</span>
                    <span class="font-semibold text-slate-700 dark:text-slate-200">Política de tratamiento de datos</span>
                </nav>

                <div class="mt-8 max-w-3xl">
                    <p class="kicker">Protección de datos personales</p>
                    <h1 class="heading-page">Política de tratamiento de datos personales</h1>
                    <p class="lead-lg">Cómo IDEAL 10 S.A.S. recolecta, usa y protege tus datos personales, y cómo puedes conocerlos, actualizarlos o pedir que se eliminen.</p>
                </div>

                <div class="mt-8 flex flex-wrap items-center gap-3">
                    <span class="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3.5 py-1.5 text-sm font-semibold text-emerald-800 ring-1 ring-emerald-100 dark:bg-emerald-950 dark:text-emerald-300 dark:ring-emerald-900">
                        <span class="h-2 w-2 rounded-full bg-emerald-500" aria-hidden="true"></span>
                        Vigente desde el {{ publishedAt }}
                    </span>
                    <span class="inline-flex rounded-full bg-slate-100 px-3.5 py-1.5 text-sm font-medium text-slate-700 dark:bg-slate-800 dark:text-slate-300">Ley 1581 de 2012</span>
                    <button type="button" class="link-arrow ml-auto print:hidden" @click="print">Imprimir o guardar en PDF</button>
                </div>
            </div>
        </section>

        <!-- CONTENT --------------------------------------------------------------- -->
        <section class="bg-slate-50 py-12 dark:bg-slate-900 lg:py-16 print:bg-white print:py-0">
            <div class="container-page">
                <div class="grid gap-8 lg:grid-cols-[17rem_minmax(0,1fr)] lg:items-start">
                    <!-- Index: a collapsible list on phones, sticky beside the text on large screens. -->
                    <aside class="space-y-5 lg:sticky lg:top-24 print:hidden">
                        <nav class="rounded-2xl border border-slate-100 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-950" aria-label="Secciones de la política">
                            <button type="button" class="flex w-full items-center justify-between text-xs font-bold uppercase tracking-widest text-emerald-700 dark:text-emerald-400 lg:hidden" :aria-expanded="tocOpen ? 'true' : 'false'" @click="tocOpen = !tocOpen">
                                En esta página
                                <svg :class="['h-4 w-4 text-slate-400 transition', tocOpen && 'rotate-180']" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 8.25l-7.5 7.5-7.5-7.5" /></svg>
                            </button>
                            <p class="hidden text-xs font-bold uppercase tracking-widest text-emerald-700 dark:text-emerald-400 lg:block">En esta página</p>
                            <ol :class="['mt-4 space-y-1 border-l border-slate-100 text-sm dark:border-slate-800 lg:block', tocOpen ? 'block' : 'hidden']">
                                <li v-for="item in toc" :key="item.id">
                                    <a :href="`#${item.id}`" :aria-current="current === item.id ? 'location' : undefined"
                                       :class="['-ml-px block border-l-2 py-1.5 pl-4 leading-5 transition', current === item.id ? 'border-emerald-500 font-semibold text-emerald-700 dark:text-emerald-400' : 'border-transparent text-slate-600 hover:border-slate-300 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white']"
                                       @click="tocOpen = false">
                                        {{ item.title }}
                                    </a>
                                </li>
                            </ol>
                        </nav>

                        <div class="rounded-2xl bg-emerald-900 p-5 text-emerald-50">
                            <p class="font-bold text-white">¿Preguntas sobre tus datos?</p>
                            <p class="mt-1.5 text-sm leading-6 text-emerald-200">Escríbenos para consultarlos, actualizarlos o pedir que los eliminemos.</p>
                            <div class="mt-4 flex flex-col gap-2">
                                <a v-if="whatsapp" :href="whatsapp.href" target="_blank" rel="noopener" class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-50">
                                    <WhatsappIcon class="h-4 w-4" /> WhatsApp
                                </a>
                                <Link :href="contact()" class="inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-sm font-semibold text-white ring-1 ring-emerald-700 transition hover:bg-emerald-800">
                                    Ir a contacto <ArrowRightIcon class="h-3.5 w-3.5" />
                                </Link>
                            </div>
                        </div>
                    </aside>

                    <article class="component-prose policy-prose rounded-3xl border border-slate-100 bg-white p-8 shadow-sm dark:border-slate-800 dark:bg-slate-950 sm:p-12 print:border-0 print:p-0 print:shadow-none" v-html="html"></article>
                </div>
            </div>
        </section>
    </SiteLayout>
</template>
