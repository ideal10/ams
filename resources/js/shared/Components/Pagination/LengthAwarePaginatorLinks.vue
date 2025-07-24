<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';

defineProps<{ paginator: LengthAwarePaginator<any> }>();
</script>

<template>
    <nav>
        <ul class="pagination justify-content-center">
            <li v-for="link in paginator.links" class="page-item" :class="{ active: link.active, disabled: !link.url }">
                <Link class="page-link" v-if="link.url" :href="link.url" preserve-state preserve-scroll>{{ link.label }}</Link>

                <span class="page-link" v-else>{{ link.label }}</span>
            </li>
        </ul>
    </nav>
</template>
