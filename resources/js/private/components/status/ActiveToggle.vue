<script setup lang="ts">
import { computed } from 'vue';
import { usePermissions } from '@/private/composables/usePermissions';

const props = defineProps({
    readonly: { type: Boolean, default: false },
    /** Permission needed to flip the toggle; it is read-only without it. */
    permission: { type: String, default: undefined },
});

const { can } = usePermissions();
const isReadonly = computed(() => props.readonly || (!!props.permission && !can(props.permission)));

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
                :readonly="isReadonly"
                :disabled="isReadonly"
                v-model="model"
            >
        </div>
    </td>
</template>
