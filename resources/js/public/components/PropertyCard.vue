<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { show } from '@/actions/App/Public/Http/Controllers/Page/PropertyTaxController';
import type { PublicProperty } from '@/public/types/PublicProperty';

defineProps<{ property: PublicProperty }>();
</script>

<template>
    <div class="card h-100 shadow-sm" style="cursor: pointer;" @click="router.get(show(property.id).url)">
        <div class="card-body">
            <h6 class="card-title fw-semibold mb-1">
                {{ property.registration_number ?? 'Sin matrícula' }}
            </h6>
            <p class="card-text text-muted small mb-2">
                {{ property.cadastral_code }}
            </p>

            <p v-if="property.latest_record?.address" class="card-text small mb-1">
                <i class="bi bi-geo-alt me-1"></i>{{ property.latest_record.address }}
            </p>

            <div class="d-flex justify-content-between align-items-center mt-2">
                <span
                    v-if="property.latest_record?.property_type?.name"
                    class="badge bg-secondary-subtle text-secondary-emphasis"
                >
                    {{ property.latest_record.property_type.name }}
                </span>
                <span
                    v-if="property.latest_main_owner?.name"
                    class="text-muted small text-truncate ms-2"
                >
                    {{ property.latest_main_owner.name }}
                </span>
            </div>
        </div>
    </div>
</template>
