<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { show } from '@/actions/App/Counter/Http/Controllers/Page/PropertyTaxController';
import type { CounterProperty } from '@/counter/types/CounterProperty';

defineProps<{ property: CounterProperty }>();
</script>

<template>
    <Link
        :href="show(property.id)"
        class="ct-card tw:group tw:flex tw:h-full tw:flex-col tw:transition tw:hover:border-emerald-300 tw:hover:shadow-md"
    >
        <div class="tw:mb-2 tw:flex tw:items-start tw:justify-between tw:gap-2">
            <div class="tw:min-w-0">
                <div class="tw:mb-1 tw:text-xs tw:font-semibold tw:uppercase tw:tracking-wide tw:text-slate-500">
                    <i class="bi bi-house-door tw:mr-1"></i>{{ property.cadastral_code }}
                </div>
                <h3 class="ct-heading-card tw:truncate tw:group-hover:text-emerald-700">
                    {{ property.registration_number ?? 'Sin matrícula' }}
                </h3>
            </div>
            <span
                v-if="property.latest_record?.property_type?.name"
                class="tw:shrink-0 tw:rounded-md tw:border tw:border-slate-200 tw:bg-slate-50 tw:px-2 tw:py-0.5 tw:text-xs tw:font-medium tw:text-slate-600"
            >
                {{ property.latest_record.property_type.name }}
            </span>
        </div>

        <p v-if="property.latest_record?.address" class="tw:mb-2 tw:text-sm tw:text-slate-600">
            <i class="bi bi-geo-alt tw:mr-1 tw:text-slate-400"></i>{{ property.latest_record.address }}
        </p>

        <div
            v-if="property.latest_main_owner?.name"
            class="tw:mt-auto tw:truncate tw:border-t tw:border-slate-100 tw:pt-2 tw:text-sm tw:text-slate-600"
        >
            <i class="bi bi-person tw:mr-1 tw:text-slate-400"></i>{{ property.latest_main_owner.name }}
        </div>
    </Link>
</template>
