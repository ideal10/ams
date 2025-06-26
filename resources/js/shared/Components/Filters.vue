<script setup>
const search = defineModel('search');

defineProps({
    enableSearch: Boolean
});
</script>

<template>
    <form @submit.prevent>
        <div v-if="enableSearch" class="mb-3 form-floating">
            <input type="text" id="search" v-model="search" class="form-control" placeholder="Término de búsqueda">
            <label for="search">Término de búsqueda</label>
        </div>
    </form>
</template>
