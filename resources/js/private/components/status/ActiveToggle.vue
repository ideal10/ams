<script setup lang="ts">
const { readonly } = defineProps({
    readonly: { type: Boolean, default: false },
});

const model = defineModel<boolean>();
</script>

<template>
    <td class="d-flex justify-content-center">
        <span
            :class="[model ? 'bg-success' : 'bg-danger']"
            class="ms-1 my-1 border border-light rounded-circle"
            style="width: 1rem; height: 1rem;"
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
