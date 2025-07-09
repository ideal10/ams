<script setup lang="ts">
defineProps<{
    enableCreate?: boolean,
    enableSubmit?: boolean,
    enableSearch?: boolean,
    enableGoBack?: boolean,
}>();

defineEmits(['create', 'submit', 'search']);
</script>

<template>
    <div class="mb-3 d-flex gap-2">
        <button v-if="enableCreate" class="btn btn-outline-dark" @click="$emit('create')">
            <span>Nuevo</span>
        </button>

        <button v-if="enableSubmit" class="btn btn-outline-dark" @click="$emit('submit')">
            <span>Guardar</span>
        </button>

        <button v-if="enableSearch" class="btn btn-outline-dark" @click="$emit('search')">
            <span>Buscar</span>
        </button>

        <slot></slot> <!-- This slot can be used to add additional buttons or controls -->

        <button v-if="enableGoBack === false" class="btn btn-outline-dark" @click="$actions.back">
            <span>Atrás</span>
        </button>

        <slot name="after-back"></slot> <!-- This slot can be used to add additional controls after the back button -->
    </div>
</template>
