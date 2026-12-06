<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { show } from '@/actions/App/Counter/Http/Controllers/Page/PropertyTaxController';
import type { CounterProperty } from '@/counter/types/CounterProperty';

defineProps<{ property: CounterProperty }>();
</script>

<template>
    <div class="card-pub card-pub-interactive h-100" @click="router.get(show(property.id))">
        <div class="d-flex align-items-start justify-content-between gap-2 mb-2">
            <div class="min-width-0">
                <div class="page-eyebrow mb-1">
                    <i class="bi bi-house-door me-1"></i>
                    {{ property.cadastral_code }}
                </div>
                <h6 class="heading-card mb-0 text-truncate">
                    {{ property.registration_number ?? 'Sin matrícula' }}
                </h6>
            </div>
            <span
                v-if="property.latest_record?.property_type?.name"
                class="badge-neutral flex-shrink-0"
            >
                {{ property.latest_record.property_type.name }}
            </span>
        </div>

        <p v-if="property.latest_record?.address" class="text-muted-pub mb-2" style="font-size: 0.8125rem;">
            <i class="bi bi-geo-alt me-1"></i>{{ property.latest_record.address }}
        </p>

        <div
            v-if="property.latest_main_owner?.name"
            class="text-muted-pub text-truncate pt-2"
            style="font-size: 0.8125rem; border-top: 1px solid var(--pub-slate-100);"
        >
            <i class="bi bi-person me-1"></i>{{ property.latest_main_owner.name }}
        </div>
    </div>
</template>
