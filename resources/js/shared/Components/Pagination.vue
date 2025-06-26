<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({
    paginator: {
        type: Object,
        required: true
    }
});
</script>

<template>
    <nav>
        <ul class="pagination justify-content-center">
            <li v-for="link in paginator.links" class="page-item" :class="{ active: link.active, disabled: link.url === null }" :key="link.label">
                <Link class="page-link" v-if="link.url" :href="link.url">{{ link.label }}</Link>
                <span class="page-link" v-else>{{ link.label }}</span>
            </li>
        </ul>
    </nav>
</template>
