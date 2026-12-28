<script setup lang="ts">
import { UiButton } from '@ideal10/stylebook';
import type { CursorPaginator } from '@/shared/types/Pagination';

/** Previous and next of a cursor paginator, with the stylebook's buttons. */
defineProps<{ paginator: CursorPaginator<any> }>();
</script>

<template>
    <nav class="flex justify-center gap-2" aria-label="Paginación">
        <UiButton v-if="paginator.prev_cursor" :href="`?cursor=${paginator.prev_cursor}`" preserve-state preserve-scroll icon="chevron-left" label="Anterior"></UiButton>

        <UiButton v-if="paginator.next_cursor" :href="`?cursor=${paginator.next_cursor}`" preserve-state preserve-scroll icon-end="chevron-right" label="Siguiente"></UiButton>
    </nav>
</template>
