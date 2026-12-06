<script setup lang="ts">
withDefaults(defineProps<{
    label?: string;
    icon?: string;
    size?: 'sm' | 'md';
    align?: 'start' | 'end';
}>(), {
    label: 'Acciones',
    size: 'sm',
    align: 'end',
});
</script>

<template>
    <div class="dropdown">
        <button
            type="button"
            :class="['btn', `btn-${size}`, 'btn-outline-secondary', 'dropdown-toggle']"
            data-bs-toggle="dropdown"
            :aria-expanded="false"
        >
            <i v-if="icon" :class="['bi', icon, 'me-1']"></i>
            {{ label }}
        </button>

        <ul :class="['dropdown-menu', `dropdown-menu-${align}`]">
            <slot></slot>
        </ul>
    </div>
</template>
