<script setup>
defineProps({
    enableCreate: Boolean,
    enableSave:   Boolean,
    enableSearch: Boolean,
    enableGoBack: { type: Boolean, default: true },
})

defineEmits(['create', 'save', 'search']);

function goBack() {
    window.history.back();
}
</script>

<template>
    <div class="mb-3 d-flex gap-2">
        <button v-if="enableCreate" class="btn btn-outline-dark" @click="$emit('create')">
            <span>Nuevo</span>
        </button>

        <button v-if="enableSave" class="btn btn-outline-dark" @click="$emit('save')">
            <span>Guardar</span>
        </button>

        <button v-if="enableSearch" class="btn btn-outline-dark" @click="$emit('search')">
            <span>Buscar</span>
        </button>

        <button v-if="enableGoBack" class="btn btn-outline-dark" @click="goBack">
            <span>Atrás</span>
        </button>
    </div>
</template>
