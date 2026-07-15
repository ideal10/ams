<script setup lang="ts">
import Layout from '@/private/layouts/Default.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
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

const rows = Array.isArray(assessments) ? assessments : assessments.data;
</script>

<template>
    <Layout title="Liquidaciones Prediales">
        <div class="card">
            <div class="card-header">
                {{ preview ? 'Vista previa de liquidaciones' : 'Liquidaciones' }} — {{ property.cadastral_code }}
            </div>
            <div class="table-responsive">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Vigencia</th>
                            <th>Total intereses</th>
                            <th>Dto. incentivo</th>
                            <th>Dto. interés</th>
                            <th>Total</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="a in rows" :key="a.id ?? a.fiscal_year">
                            <td>{{ a.fiscal_year }}</td>
                            <td>{{ formatCurrency(a.total_interest) }}</td>
                            <td>{{ formatCurrency(a.total_incentive_discount) }}</td>
                            <td>{{ formatCurrency(a.total_interest_discount) }}</td>
                            <td class="fw-bold">{{ formatCurrency(a.total) }}</td>
                            <td>
                                <a v-if="a.id" :href="show({ assessment: a.id }).url" class="btn btn-outline-primary btn-sm">
                                    Ver
                                </a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <LengthAwarePaginatorLinks v-if="!Array.isArray(assessments)" :paginator="assessments"></LengthAwarePaginatorLinks>
    </Layout>
</template>
