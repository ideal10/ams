<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { UiPagination } from '@ideal10/stylebook';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

/**
 * The pages of a Laravel length-aware paginator, with the stylebook's
 * pagination. A page change keeps the state and the scroll, and the query
 * string the paginator already carries.
 */
const props = defineProps<{ paginator: LengthAwarePaginator<any> }>();

function visit(page: number): void {
    const url = new URL(props.paginator.first_page_url, window.location.origin);

    url.searchParams.set('page', String(page));
    router.visit(url.pathname + url.search, { preserveState: true, preserveScroll: true });
}
</script>

<template>
    <UiPagination
        v-if="paginator.last_page > 1"
        :page="paginator.current_page"
        :pages="paginator.last_page"
        :total="paginator.total"
        @change="visit"
    ></UiPagination>
</template>
