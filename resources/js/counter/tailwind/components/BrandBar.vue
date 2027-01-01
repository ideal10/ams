<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { RouteDefinition } from '@/wayfinder';

defineProps<{
    title: string;
    subtitle?: string;
    href?: string | RouteDefinition<'get'>;
    icon?: string;
}>();
</script>

<template>
    <header class="tw:sticky tw:top-0 tw:z-40 tw:border-b tw:border-slate-200 tw:bg-white/85 tw:backdrop-blur">
        <div class="tw:mx-auto tw:max-w-7xl tw:px-4 tw:sm:px-6 tw:lg:px-8">
            <div class="tw:flex tw:min-h-14 tw:items-center tw:justify-between tw:gap-4 tw:py-2">
                <component
                    :is="href ? Link : 'div'"
                    :href="href"
                    class="tw:inline-flex tw:min-w-0 tw:items-center tw:gap-2.5 tw:lg:shrink-0 tw:text-slate-900"
                >
                    <span class="tw:inline-flex tw:size-9 tw:shrink-0 tw:items-center tw:justify-center tw:rounded-xl tw:bg-linear-to-br tw:from-emerald-500 tw:to-emerald-700 tw:text-white tw:shadow-md tw:shadow-emerald-600/30">
                        <i :class="`bi bi-${icon ?? 'buildings-fill'}`"></i>
                    </span>
                    <span class="tw:flex tw:min-w-0 tw:flex-col tw:leading-tight">
                        <span class="tw:truncate tw:text-[0.95rem] tw:font-bold tw:tracking-tight">{{ title }}</span>
                        <span v-if="subtitle" class="tw:text-[0.7rem] tw:font-medium tw:tracking-wider tw:text-slate-500 tw:uppercase">{{ subtitle }}</span>
                    </span>
                </component>

                <div v-if="$slots.default" class="tw:flex tw:shrink-0 tw:grow tw:items-center tw:justify-end tw:lg:min-w-0 tw:lg:shrink tw:gap-3">
                    <slot />
                </div>
            </div>

            <slot name="below" />
        </div>
    </header>
</template>
