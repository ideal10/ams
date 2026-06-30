<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { show } from '@/actions/App/Public/Http/Controllers/Page/PropertyTaxController';
import type { PublicProperty } from '@/public/types/PublicProperty';

defineProps<{ property: PublicProperty }>();
</script>

<template>
    <div class="card-pub card-pub-interactive h-100" @click="router.get(show(property.id).url)">
        <div class="d-flex align-items-start gap-3 mb-3">
            <span class="icon-tile">
                <i class="bi bi-house-door"></i>
            </span>
            <div class="flex-grow-1 min-width-0">
                <h6 class="heading-card mb-1">
                    {{ property.registration_number ?? 'Sin matrícula' }}
                </h6>
                <p class="text-muted-pub small mb-0">
                    Cédula catastral: {{ property.cadastral_code }}
                </p>
            </div>
        </div>

        <p v-if="property.latest_record?.address" class="small mb-2 text-muted-pub">
            <i class="bi bi-geo-alt me-1"></i>{{ property.latest_record.address }}
        </p>

        <div class="d-flex justify-content-between align-items-center mt-2 gap-2">
            <span
                v-if="property.latest_record?.property_type?.name"
                class="badge-emerald-solid"
            >
                {{ property.latest_record.property_type.name }}
            </span>
            <span
                v-if="property.latest_main_owner?.name"
                class="text-muted-pub small text-truncate ms-auto"
            >
                {{ property.latest_main_owner.name }}
            </span>
        </div>
    </div>
</template>
