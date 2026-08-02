<script setup lang="ts">
import type { Property } from '@/private/types/treasury/Property';

defineProps<{ property: Property }>();
</script>

<template>
    <div class="card-pub card-pub-interactive h-100">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
            <div class="min-width-0">
                <div class="page-eyebrow mb-1">
                    <i class="bi bi-house-door me-1"></i>
                    {{ property.cadastral_code }}
                </div>
                <h6 class="heading-card text-truncate">
                    {{ property.registration_number ?? 'Sin matrícula' }}
                </h6>
            </div>
            <span v-if="property.is_trashed" class="badge-neutral flex-shrink-0">Inactivo</span>
            <span v-else class="badge-emerald flex-shrink-0"><span class="dot"></span>Activo</span>
        </div>

        <p v-if="property.latest_record?.address" class="text-muted-priv mb-2" style="font-size: 0.8125rem;">
            <i class="bi bi-geo-alt me-1"></i>{{ property.latest_record.address }}
        </p>

        <div
            v-if="property.latest_main_owner?.name"
            class="text-muted-priv text-truncate pt-2"
            style="font-size: 0.8125rem; border-top: 1px solid var(--priv-slate-100);"
        >
            <i class="bi bi-person me-1"></i>{{ property.latest_main_owner.name }}
        </div>
    </div>
</template>
