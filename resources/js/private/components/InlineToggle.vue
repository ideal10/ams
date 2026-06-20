<script setup lang="ts">
// Canonical location: @/private/components/status/InlineToggle — pages will migrate imports in Phase 9.
import { computed } from 'vue';

const { invert } = defineProps({
    invert: { type: Boolean, default: false },
    readonly: { type: Boolean, default: false },
});

const model = defineModel<boolean>();
const toggle = computed({
    get: () => invert !== model.value,
    set: (value) => { model.value = invert !== value }
});
</script>

<style scoped>
.btn-trashed-toggle {
    width: 87px;
}
</style>

<template>
    <td class="d-flex justify-content-center">
        <span :class="[toggle ? 'bg-success' : 'bg-danger']" class="ms-1 my-1 border border-light rounded-circle" style="width: 1rem; height: 1rem;"></span>

        <div class="ms-3 form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" :readonly :disabled="readonly" :checked="toggle" v-model="toggle">
        </div>
    </td>
</template>
