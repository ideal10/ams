<script setup lang="ts">
/**
 * Home hero graphic: IDEAL.10 at the center and one linked node per
 * product module on a ring around it, with dots flowing along the spokes.
 *
 * `layout` comes from App\Site\Support\IntegrationDiagram: a full ring, a
 * compact ring of icons, or a plain list, depending on how many there are.
 */
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import CatalogIcon from '@/site/components/CatalogIcon.vue';
import CheckIcon from '@/site/components/icons/CheckIcon.vue';
import type { DiagramLayout, SiteProductModule } from '@/site/types/SitePageProps';
import { show as productModule } from '@/routes/site/product-modules';

const props = defineProps<{
    components: SiteProductModule[];
    layout: DiagramLayout;
}>();

const round2 = (n: number): number => Math.round(n * 100) / 100;

const mode = computed(() => props.layout.mode);
const iconsOnPhones = computed(() => props.layout.iconsOnPhones);
const nodes = computed(() => props.components.map((component, i) => {
    const angle = ((-90 + (i * 360) / Math.max(props.components.length, 1)) * Math.PI) / 180;

    return {
        component,
        label: component.shortName,
        x: round2(50 + 38 * Math.cos(angle)),
        y: round2(50 + 38 * Math.sin(angle)),
    };
}));
const delay = (i: number): string => `${Number((i * 0.45).toFixed(2))}s`;
</script>

<template>
    <div v-if="mode === 'list'" class="float-gentle rounded-2xl border border-emerald-100 bg-white p-4 shadow-2xl shadow-slate-200/60 ring-1 ring-slate-100 dark:border-slate-700 dark:bg-slate-900 dark:shadow-slate-900/50 dark:ring-slate-800">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3 dark:border-slate-700">
            <div>
                <p class="text-xs font-bold uppercase tracking-widest text-emerald-600 dark:text-emerald-400">Operación diaria</p>
                <h2 class="mt-0.5 text-base font-bold text-slate-900 dark:text-white">Procesos integrados</h2>
            </div>
            <span class="flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-semibold text-emerald-700 ring-1 ring-emerald-200 dark:bg-emerald-950 dark:text-emerald-300 dark:ring-emerald-800">
                <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-emerald-500"></span>
                En línea
            </span>
        </div>
        <div class="mt-3 grid gap-1.5">
            <Link v-for="c in components" :key="c.slug" :href="productModule(c)" class="group flex items-center gap-2.5 rounded-lg bg-slate-50 p-2 transition hover:bg-emerald-50 dark:bg-slate-800 dark:hover:bg-slate-700/60">
                <div class="icon-tile icon-tile-hover size-8 rounded-md group-hover:bg-emerald-600 group-hover:text-white">
                    <CatalogIcon :svg="c.iconSvg" class="h-4 w-4" />
                </div>
                <div>
                    <p class="text-sm font-semibold text-slate-900 dark:text-white">{{ c.name }}</p>
                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ c.body }}</p>
                </div>
            </Link>
        </div>
    </div>
    <div v-else class="relative mx-auto aspect-square w-full max-w-[520px]" data-no-reveal :data-diagram-mode="mode">
        <!-- Rings and spokes. -->
        <svg class="absolute inset-0 h-full w-full" viewBox="0 0 100 100" fill="none" aria-hidden="true">
            <circle cx="50" cy="50" r="47" class="stroke-emerald-100 dark:stroke-emerald-900/50" stroke-width="1" vector-effect="non-scaling-stroke" />
            <circle cx="50" cy="50" r="38" class="stroke-emerald-200 dark:stroke-emerald-800" stroke-width="1.5" stroke-dasharray="4 6" vector-effect="non-scaling-stroke" />
            <circle cx="50" cy="50" r="24" class="fill-emerald-50/70 dark:fill-emerald-950/40" />
            <template v-for="(n, i) in nodes" :key="n.component.slug">
                <line x1="50" y1="50" :x2="n.x" :y2="n.y" class="stroke-emerald-300 dark:stroke-emerald-700" stroke-width="1.5" vector-effect="non-scaling-stroke" />
                <circle r="0.9" class="hero-flow-dot fill-emerald-500">
                    <animateMotion dur="2.8s" :begin="delay(i)" repeatCount="indefinite"
                        :path="i % 2 ? `M${n.x} ${n.y} L50 50` : `M50 50 L${n.x} ${n.y}`" />
                </circle>
            </template>
        </svg>

        <!-- Center: IDEAL.10. -->
        <div class="absolute left-1/2 top-1/2 flex size-[30%] -translate-x-1/2 -translate-y-1/2 items-center justify-center">
            <span class="absolute inset-0 animate-[ping_3s_cubic-bezier(0,0,0.2,1)_infinite] rounded-full bg-emerald-200/60 dark:bg-emerald-700/30"></span>
            <div class="relative flex size-full items-center justify-center rounded-full bg-white p-[18%] shadow-xl shadow-emerald-900/10 ring-1 ring-emerald-100 dark:ring-emerald-800">
                <img src="/assets/img/logo/ideal10.svg" alt="IDEAL.10" class="h-full w-full object-contain">
            </div>
        </div>

        <!-- Component nodes. -->
        <template v-for="n in nodes" :key="n.component.slug">
            <Link v-if="mode === 'compact'" :href="productModule(n.component)"
               :style="`left: ${n.x}%; top: ${n.y}%`"
               :aria-label="n.component.name"
               class="group absolute -translate-x-1/2 -translate-y-1/2 rounded-xl bg-white p-1.5 shadow-lg shadow-slate-200/70 ring-1 ring-slate-100 transition hover:z-10 hover:ring-emerald-200 focus-visible:z-10 sm:p-2 dark:bg-slate-900 dark:shadow-slate-950/50 dark:ring-slate-800 dark:hover:ring-emerald-700">
                <span class="icon-tile icon-tile-hover size-8 rounded-lg group-hover:bg-emerald-600 group-hover:text-white sm:size-9">
                    <CatalogIcon :svg="n.component.iconSvg" class="h-4 w-4 sm:h-5 sm:w-5" />
                </span>
                <span class="pointer-events-none absolute left-1/2 top-full mt-1.5 -translate-x-1/2 whitespace-nowrap rounded-md bg-slate-900 px-2 py-1 text-[11px] font-semibold text-white opacity-0 shadow-lg transition group-hover:opacity-100 group-focus-visible:opacity-100 dark:bg-white dark:text-slate-900">{{ n.label }}</span>
            </Link>
            <Link v-else :href="productModule(n.component)"
               :style="`left: ${n.x}%; top: ${n.y}%`"
               :aria-label="iconsOnPhones ? n.component.name : undefined"
               :class="['group absolute flex -translate-x-1/2 -translate-y-1/2 flex-col items-center gap-1.5 rounded-xl bg-white text-center shadow-lg shadow-slate-200/70 ring-1 ring-slate-100 transition hover:-translate-y-[calc(50%+4px)] hover:shadow-emerald-200/60 hover:ring-emerald-200 sm:w-28 sm:p-3 dark:bg-slate-900 dark:shadow-slate-950/50 dark:ring-slate-800 dark:hover:ring-emerald-700', iconsOnPhones ? 'p-1.5' : 'w-24 p-2.5']">
                <span class="icon-tile icon-tile-hover size-9 rounded-lg group-hover:bg-emerald-600 group-hover:text-white sm:size-10">
                    <CatalogIcon :svg="n.component.iconSvg" class="h-5 w-5" />
                </span>
                <span :class="['text-[11px] font-semibold leading-tight text-slate-800 sm:text-xs dark:text-slate-100', iconsOnPhones ? 'hidden sm:block' : '']">{{ n.label }}</span>
            </Link>
        </template>

        <!-- Floating status chips (desktop only, small rings only). -->
        <template v-if="layout.chips">
            <div class="float-gentle absolute -left-[6%] top-[10%] hidden items-center gap-2 rounded-lg bg-white px-3 py-2 text-xs shadow-lg shadow-slate-200/70 ring-1 ring-slate-100 sm:flex dark:bg-slate-900 dark:shadow-slate-950/50 dark:ring-slate-800">
                <span class="flex size-6 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-300"><CheckIcon /></span>
                <span><span class="block font-semibold text-slate-800 dark:text-slate-100">CDP aprobado</span><span class="text-slate-500 dark:text-slate-400">Presupuesto → Contratación</span></span>
            </div>
            <div class="float-gentle absolute -right-[6%] bottom-[10%] hidden items-center gap-2 rounded-lg bg-white px-3 py-2 text-xs shadow-lg shadow-slate-200/70 ring-1 ring-slate-100 [animation-delay:-3s] sm:flex dark:bg-slate-900 dark:shadow-slate-950/50 dark:ring-slate-800">
                <span class="flex size-6 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 dark:bg-emerald-900 dark:text-emerald-300"><CheckIcon /></span>
                <span><span class="block font-semibold text-slate-800 dark:text-slate-100">Pago registrado</span><span class="text-slate-500 dark:text-slate-400">Tesorería → Contabilidad</span></span>
            </div>
        </template>
    </div>
</template>
