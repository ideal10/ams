<script setup lang="ts">
const { readonly } = defineProps({
    readonly: { type: Boolean, default: false },
});

const model = defineModel<boolean>();
</script>

<template>
    <td class="d-flex justify-content-center">
        <span
            :class="[model ? 'bg-success' : 'bg-danger', 'status-dot', 'ms-1', 'my-1']"
        ></span>

        <div class="ms-3 form-check form-switch">
            <input
                class="form-check-input"
                type="checkbox"
                role="switch"
                :readonly
                :disabled="readonly"
                v-model="model"
            >
        </div>
    </td>
</template>
