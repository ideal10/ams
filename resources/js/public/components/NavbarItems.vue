<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

defineProps<{ items: { href: string, label: string }[] }>();
</script>

<template>
    <ul class="nav col-12 col-lg-auto me-lg-auto mb-2 justify-content-center mb-md-0">
        <li v-for="item in items">
            <Link :href="item.href" class="nav-link px-2 link-body-emphasis">
                {{ item.label }}
            </Link>
        </li>
        <!--
        <li><a href="#" class="nav-link px-2 link-secondary">Welcome</a></li>
        <li><a href="#" class="nav-link px-2 link-body-emphasis">Inventory</a></li>
        <li><a href="#" class="nav-link px-2 link-body-emphasis">Customers</a></li>
        <li><a href="#" class="nav-link px-2 link-body-emphasis">Products</a></li>
        -->
    </ul>
</template>
