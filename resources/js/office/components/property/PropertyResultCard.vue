<script setup lang="ts">
import { UiBadge, UiIcon } from '@ideal10/stylebook';
import type { Property } from '@/office/types/treasury/Property';

defineProps<{ property: Property }>();
</script>

<template>
    <div class="flex h-full flex-col gap-2 rounded-panel border border-line bg-surface p-3 shadow-card transition hover:border-primary">
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
                <div class="mb-1 flex items-center gap-1 text-caption text-muted">
                    <UiIcon name="building" size="sm"></UiIcon>
                    {{ property.cadastral_code }}
                </div>
                <h6 class="m-0 truncate font-semibold text-copy">
                    {{ property.registration_number ?? 'Sin matrícula' }}
                </h6>
            </div>
            <UiBadge v-if="property.is_trashed" class="shrink-0" tone="neutral" label="Inactivo"></UiBadge>
            <UiBadge v-else class="shrink-0" tone="success" dot label="Activo"></UiBadge>
        </div>

        <p v-if="property.latest_record?.address" class="m-0 text-note text-muted">
            {{ property.latest_record.address }}
        </p>

        <div v-if="property.latest_main_owner?.name" class="truncate text-note text-muted">
            <UiIcon name="user" size="sm"></UiIcon>
            {{ property.latest_main_owner.name }}
        </div>
    </div>
</template>
