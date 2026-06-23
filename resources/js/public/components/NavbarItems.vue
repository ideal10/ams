<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

type Item = { href: string; label: string; icon: string; routeName?: string };

defineProps<{ items: Item[]; stacked?: boolean }>();

const isActive = (routeName?: string): boolean => {
    if (!routeName) {
        return false;
    }

    try {
        return route().current(routeName) === true;
    } catch {
        return false;
    }
};
</script>

<template>
    <ul
        class="nav gap-1 mb-0"
        :class="stacked ? 'flex-column align-items-stretch' : 'align-items-center'"
    >
        <li v-for="item in items" :key="item.href" class="nav-item">
            <Link :href="item.href" class="nav-link-pub" :class="{ active: isActive(item.routeName) }">
                <i v-if="item.icon" :class="`bi bi-${item.icon}`"></i>
                <span>{{ item.label }}</span>
            </Link>
        </li>
    </ul>
</template>
