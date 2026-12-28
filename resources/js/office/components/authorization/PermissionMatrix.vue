<script setup lang="ts">
import { UiCheckbox } from '@ideal10/stylebook';
import type { PermissionModuleGroup } from '@/office/types/Authorization';

defineProps<{
    groups: PermissionModuleGroup[],
    disabled?: boolean,
}>();

const selected = defineModel<string[]>({ default: () => [] });

function toggle(name: string, checked: boolean) {
    selected.value = checked
        ? [...selected.value, name]
        : selected.value.filter(permission => permission !== name);
}

function toggleResource(names: string[], checked: boolean) {
    const rest = selected.value.filter(permission => !names.includes(permission));

    selected.value = checked ? [...rest, ...names] : rest;
}

function allSelected(names: string[]): boolean {
    return names.every(name => selected.value.includes(name));
}
</script>

<template>
    <div class="flex flex-col gap-4">
        <section v-for="group in groups" :key="group.module">
            <h2 class="mb-1 border-b border-line pb-1 text-note font-semibold tracking-wide text-muted uppercase">{{ group.label }}</h2>

            <div v-for="resource in group.resources" :key="resource.resource" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-1">
                <UiCheckbox
                    :id="`resource-${resource.resource}`"
                    class="min-w-72 font-semibold"
                    :label="resource.label"
                    :model-value="allSelected(resource.permissions.map(permission => permission.name))"
                    :disabled="disabled"
                    @update:model-value="toggleResource(resource.permissions.map(permission => permission.name), $event)"
                ></UiCheckbox>

                <UiCheckbox
                    v-for="permission in resource.permissions"
                    :id="permission.name"
                    :key="permission.name"
                    :label="permission.label"
                    :model-value="selected.includes(permission.name)"
                    :disabled="disabled"
                    @update:model-value="toggle(permission.name, $event)"
                ></UiCheckbox>
            </div>
        </section>
    </div>
</template>
