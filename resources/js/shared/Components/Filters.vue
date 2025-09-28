<script setup lang="ts">
const search = defineModel<string>('search');

defineProps<{ enableSearch: boolean }>();
</script>

<template>
    <form @submit.prevent>
        <div v-if="enableSearch" class="mb-3 form-floating">
            <input type="text" id="search" class="form-control" placeholder="Término de búsqueda" v-model="search">
            <label for="search">Término de búsqueda</label>
        </div>

        <slot></slot> <!-- This slot can be used to add additional filters or controls -->
    </form>
</template>
