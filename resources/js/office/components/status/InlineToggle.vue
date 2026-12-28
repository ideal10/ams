<script setup lang="ts">
import { computed } from 'vue';
import { UiStatusToggle } from '@ideal10/stylebook';
import { usePermissions } from '@/office/composables/usePermissions';

/** `ActiveToggle` for a flag that means the opposite (`invert`, e.g. "trashed"). */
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

<template>
    <td class="ui-table__td">
        <UiStatusToggle v-model="toggle" :disabled="isReadonly"></UiStatusToggle>
    </td>
</template>
