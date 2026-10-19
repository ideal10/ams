<script setup lang="ts">
import { computed } from 'vue';
import { usePermissions } from '@/private/composables/usePermissions';

const props = defineProps({
    invert: { type: Boolean, default: false },
    readonly: { type: Boolean, default: false },
    /** Permission needed to flip the toggle; it is read-only without it. */
    permission: { type: String, default: undefined },
});

const { can } = usePermissions();
const isReadonly = computed(() => props.readonly || (!!props.permission && !can(props.permission)));

const model = defineModel<boolean>();
const toggle = computed({
    get: () => props.invert !== model.value,
    set: (value) => { model.value = props.invert !== value; },
});
</script>

<style scoped>
.btn-trashed-toggle {
    width: 87px;
}
</style>

<template>
    <td class="d-flex justify-content-center">
        <span :class="[toggle ? 'bg-success' : 'bg-danger', 'status-dot', 'ms-1', 'my-1']"></span>

        <div class="ms-3 form-check form-switch">
            <input class="form-check-input" type="checkbox" role="switch" :readonly="isReadonly" :disabled="isReadonly" :checked="toggle" v-model="toggle">
        </div>
    </td>
</template>
