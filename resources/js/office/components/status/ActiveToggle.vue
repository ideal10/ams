<script setup lang="ts">
import { computed } from 'vue';
import { UiStatusToggle } from '@ideal10/stylebook';
import { usePermissions } from '@/office/composables/usePermissions';

/** The `<td>` of an active / inactive state that a click changes (`UiStatusToggle`), read-only without the permission. */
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
    <td class="ui-table__td">
        <UiStatusToggle v-model="model" :disabled="isReadonly"></UiStatusToggle>
    </td>
</template>
