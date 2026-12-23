<script setup lang="ts">
import { UiCheckbox, UiEmpty } from '@ideal10/stylebook';
import { computed } from 'vue';
import type { Auditor } from '@/office/types/internalAudit';

/** The team of an audit; the first one of the list leads it. */
defineProps<{ auditors: Auditor[] }>();

const team = defineModel<string[]>({ required: true });
const lead = computed({
    get: () => team.value[0] ?? '',
    set: (id: string) => (team.value = [id, ...team.value.filter((other) => other !== id)]),
});
</script>

<template>
    <div class="overflow-hidden rounded-panel border border-line bg-surface">
        <div class="grid grid-cols-[8rem_1fr_5rem] items-center gap-2 border-b border-line bg-sunken px-2 py-1 text-caption font-semibold text-muted">
            <span class="text-center">En el equipo</span><span>Auditor</span><span class="text-center">Líder</span>
        </div>
        <div v-for="auditor in auditors" :key="auditor.id" class="grid grid-cols-[8rem_1fr_5rem] items-center gap-2 border-b border-line px-2 py-0.5 text-note last:border-b-0">
            <span class="flex justify-center"><UiCheckbox v-model="team" :value="auditor.id" :aria-label="`${auditor.name} en el equipo`"></UiCheckbox></span>
            <span>{{ auditor.name }}</span>
            <span class="flex justify-center"><input v-model="lead" type="radio" name="team-lead" class="accent-primary" :value="auditor.id" :aria-label="`${auditor.name} lidera`"></span>
        </div>
        <UiEmpty v-if="!auditors.length" title="Nadie tiene el rol de auditor interno."></UiEmpty>
    </div>
</template>
