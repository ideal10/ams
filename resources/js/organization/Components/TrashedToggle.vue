<script setup lang="ts">
import { computed } from 'vue';

const is_trashed = defineModel<boolean>();
const toggle = computed({
    get: () => !is_trashed.value,
    set: (value) => { is_trashed.value = !value }
});
</script>

<style scoped>
.btn-trashed-toggle {
    width: 87px;
}
</style>

<template>
    <td class="d-flex justify-content-center">
        <span :class="[is_trashed ? 'bg-danger' : 'bg-success']" class="ms-1 my-1 border border-light rounded-circle" style="width: 1rem; height: 1rem;"></span>

        <div class="ms-3 form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" :checked="toggle" v-model="toggle">
        </div>
    </td>
</template>
