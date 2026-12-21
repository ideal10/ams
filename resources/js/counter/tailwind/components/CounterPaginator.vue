<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

defineProps<{ paginator: LengthAwarePaginator<any> }>();
</script>

<template>
    <nav v-if="paginator.links.length > 3" aria-label="Paginación">
        <ul class="tw:flex tw:flex-wrap tw:items-center tw:justify-center tw:gap-1">
            <li v-for="link in paginator.links" :key="link.label">
                <Link
                    v-if="link.url"
                    :href="link.url"
                    class="tw:inline-flex tw:min-w-9 tw:items-center tw:justify-center tw:rounded-lg tw:border tw:px-3 tw:py-1.5 tw:text-sm tw:font-medium tw:transition-colors"
                    :class="link.active
                        ? 'tw:border-emerald-600 tw:bg-emerald-600 tw:text-white'
                        : 'tw:border-slate-200 tw:bg-white tw:text-slate-700 tw:hover:bg-slate-50'"
                    preserve-state
                    preserve-scroll
                    v-html="link.label"
                />
                <span
                    v-else
                    class="tw:inline-flex tw:min-w-9 tw:items-center tw:justify-center tw:rounded-lg tw:border tw:border-slate-200 tw:bg-slate-50 tw:px-3 tw:py-1.5 tw:text-sm tw:text-slate-400"
                    v-html="link.label"
                ></span>
            </li>
        </ul>
    </nav>
</template>
