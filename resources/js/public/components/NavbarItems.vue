<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ items: { href: string, label: string, icon: string }[] }>();
</script>

<template>
    <ul class="nav col-12 col-lg-auto me-lg-auto mb-2 justify-content-center mb-md-0">
        <li v-for="item in items">
            <Link :href="item.href" class="btn btn-outline-dark me-2 px-2">
                {{ item.label }}

                <i v-if="item.icon" :class="`fs-5 ms-1 bi bi-${item.icon}`"></i>
            </Link>
        </li>
    </ul>
</template>
