<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { useEntity } from '@/shared/composables/useEntity';
import type { CurrentEntity } from '@/shared/types/models/CurrentEntity';
import { index as homeIndex } from '@/actions/App/Counter/Http/Controllers/Page/HomeController';

/**
 * Sign-in and registration: an emerald panel with the entity and the
 * portal's selling points beside the form card (stacked on phones).
 */
defineProps<{
    title: string;
    heading: string;
    accent: string;
    lead: string;
    points: string[];
    wide?: boolean;
}>();

const entity = useEntity() as CurrentEntity;
const year = new Date().getFullYear();
</script>

<template>
    <Head :title="`${title} - ${entity.name}`" />

    <div class="tw:flex tw:min-h-full tw:flex-col tw:lg:flex-row">
        <aside class="tw:hidden tw:flex-col tw:justify-between tw:gap-10 tw:bg-linear-to-br tw:from-emerald-700 tw:to-slate-900 tw:p-10 tw:text-white tw:lg:flex tw:lg:w-5/12 tw:xl:w-1/3">
            <Link :href="homeIndex()" class="tw:inline-flex tw:items-center tw:gap-2.5">
                <span class="tw:inline-flex tw:size-10 tw:items-center tw:justify-center tw:rounded-xl tw:bg-white/15 tw:text-lg">
                    <i class="bi bi-buildings-fill"></i>
                </span>
                <span class="tw:flex tw:flex-col tw:leading-tight">
                    <span class="tw:font-bold">{{ entity.name }}</span>
                    <span class="tw:text-sm tw:text-white/70">Portal de servicios</span>
                </span>
            </Link>

            <div>
                <h2 class="tw:mb-4 tw:text-3xl tw:leading-tight tw:font-extrabold tw:tracking-tight">
                    {{ heading }}<br><span class="tw:text-emerald-300">{{ accent }}</span>
                </h2>
                <p class="tw:mb-6 tw:text-white/80">{{ lead }}</p>
                <ul class="tw:flex tw:flex-col tw:gap-3">
                    <li v-for="point in points" :key="point" class="tw:flex tw:items-center tw:gap-3 tw:text-sm">
                        <i class="bi bi-check-circle-fill tw:text-emerald-300"></i>
                        <span>{{ point }}</span>
                    </li>
                </ul>
            </div>

            <div class="tw:text-xs tw:text-white/55">
                © {{ year }} IDEAL 10 S.A.S. Todos los derechos reservados.
            </div>
        </aside>

        <div class="tw:flex tw:grow tw:items-center tw:justify-center tw:bg-slate-50 tw:p-6">
            <div class="ct-card tw:w-full tw:p-8" :class="wide ? 'tw:max-w-xl' : 'tw:max-w-md'">
                <div class="tw:mb-6 tw:text-center tw:lg:hidden">
                    <Link :href="homeIndex()" class="tw:inline-flex tw:size-12 tw:items-center tw:justify-center tw:rounded-xl tw:bg-linear-to-br tw:from-emerald-500 tw:to-emerald-700 tw:text-xl tw:text-white">
                        <i class="bi bi-buildings-fill"></i>
                    </Link>
                </div>

                <slot />
            </div>
        </div>
    </div>
</template>
