<script setup lang="ts">
import type { PermissionModuleGroup } from '@/private/types/Authorization';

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
    <div class="d-flex flex-column gap-4">
        <section v-for="group in groups" :key="group.module">
            <h2 class="h6 text-uppercase text-secondary border-bottom pb-1">{{ group.label }}</h2>

            <div v-for="resource in group.resources" :key="resource.resource" class="d-flex flex-wrap align-items-center gap-3 py-1">
                <div class="form-check me-2" style="min-width: 18rem;">
                    <input
                        :id="`resource-${resource.resource}`"
                        class="form-check-input"
                        type="checkbox"
                        :checked="allSelected(resource.permissions.map(permission => permission.name))"
                        :disabled="disabled"
                        @change="toggleResource(resource.permissions.map(permission => permission.name), ($event.target as HTMLInputElement).checked)"
                    >
                    <label class="form-check-label fw-semibold" :for="`resource-${resource.resource}`">{{ resource.label }}</label>
                </div>

                <div v-for="permission in resource.permissions" :key="permission.name" class="form-check">
                    <input
                        :id="permission.name"
                        class="form-check-input"
                        type="checkbox"
                        :checked="selected.includes(permission.name)"
                        :disabled="disabled"
                        @change="toggle(permission.name, ($event.target as HTMLInputElement).checked)"
                    >
                    <label class="form-check-label" :for="permission.name">{{ permission.label }}</label>
                </div>
            </div>
        </section>
    </div>
</template>
