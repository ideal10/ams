<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { CursorPaginator } from '@/shared/Types/Pagination';

defineProps<{ paginator: CursorPaginator<any> }>();
</script>

<template>
    <nav>
        <ul class="pagination justify-content-center">
            <Link class="page-link" v-if="paginator.prev_cursor" :href="`?cursor=${paginator.prev_cursor}`" preserve-state preserve-scroll>Previous</Link>

            <Link class="page-link" v-if="paginator.next_cursor" :href="`?cursor=${paginator.next_cursor}`" preserve-state preserve-scroll>Next</Link>
        </ul>
    </nav>
</template>
