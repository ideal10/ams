<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

defineProps<{ paginator: LengthAwarePaginator<any> }>();
</script>

<template>
    <nav v-if="paginator.links.length > 3">
        <ul class="pagination pagination-pub justify-content-center mb-0">
            <li
                v-for="link in paginator.links"
                :key="link.label"
                class="page-item"
                :class="{ active: link.active, disabled: !link.url }"
            >
                <Link
                    v-if="link.url"
                    :href="link.url"
                    class="page-link"
                    preserve-state
                    preserve-scroll
                    v-html="link.label"
                />
                <span v-else class="page-link" v-html="link.label"></span>
            </li>
        </ul>
    </nav>
</template>
