<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import { formatCurrency } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';
import { show } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AssessmentController';

const { property, assessments, preview } = defineProps<{
    property: Property;
    assessments: LengthAwarePaginator<PropertyTaxAssessment> | PropertyTaxAssessment[];
    preview?: boolean;
}>();
</script>

<template>
    <Layout title="Liquidaciones Prediales">
        <div class="card">
            <div class="card-header">
                {{ preview ? 'Vista previa de liquidaciones' : 'Liquidaciones' }} — {{ property.cadastral_code }}
            </div>
            <ResourceTable
                :paginator="!Array.isArray(assessments) ? assessments : undefined"
                :items="Array.isArray(assessments) ? assessments : undefined"
                empty-title="No hay liquidaciones registradas."
            >
                <template #headers>
                    <th>Vigencia</th>
                    <th>Total intereses</th>
                    <th>Dto. incentivo</th>
                    <th>Dto. interés</th>
                    <th>Total</th>
                    <th></th>
                </template>
                <template #rows="{ items }">
                    <tr v-for="a in items" :key="a.fiscal_year">
                        <td>{{ a.fiscal_year }}</td>
                        <td>{{ formatCurrency(a.total_interest) }}</td>
                        <td>{{ formatCurrency(a.total_incentive_discount) }}</td>
                        <td>{{ formatCurrency(a.total_interest_discount) }}</td>
                        <td class="fw-bold">{{ formatCurrency(a.total) }}</td>
                        <td>
                            <Link v-if="a.id" :href="show({ assessment: a.id }).url" class="btn btn-outline-primary btn-sm">
                                Ver
                            </Link>
                        </td>
                    </tr>
                </template>
            </ResourceTable>
        </div>
    </Layout>
</template>
