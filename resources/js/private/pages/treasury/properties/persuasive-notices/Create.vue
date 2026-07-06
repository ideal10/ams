<script setup lang="ts">
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveNoticeController';
import { formatCurrency } from '@/private/formatting';
import type { Property } from '@/private/types/treasury/Property';

interface AssessmentPreview {
    fiscal_year: number;
    total_value: number;
    total_interest: number;
    total: number;
}

const props = defineProps<{
    property: Property;
    assessments: AssessmentPreview[];
}>();

const form = useForm({
    years: props.assessments.map((a) => a.fiscal_year),
    notice_date: new Date().toISOString().substring(0, 10),
});

function toggleYear(year: number) {
    const idx = form.years.indexOf(year);
    if (idx >= 0) {
        form.years.splice(idx, 1);
    } else {
        form.years.push(year);
    }
}

const selectedTotal = computed(() =>
    props.assessments
        .filter((a) => form.years.includes(a.fiscal_year))
        .reduce((sum, a) => sum + a.total, 0),
);

function submit() {
    form.post(store(props.property.id).url);
}
</script>

<template>
    <Layout :title="`Nueva Factura Persuasiva — ${property.cadastral_code}`">
        <template #actions>
            <ActionButtons enable-submit :disable-submit="form.years.length === 0" @submit="submit"></ActionButtons>
        </template>

        <form @submit.prevent="submit">
            <div class="row g-3 mb-4">
                <div class="col-md-3">
                    <label class="form-label">Fecha de la factura</label>
                    <input
                        v-model="form.notice_date"
                        type="date"
                        class="form-control"
                        :class="{ 'is-invalid': form.errors.notice_date }"
                    >
                    <div v-if="form.errors.notice_date" class="invalid-feedback">{{ form.errors.notice_date }}</div>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div><strong>Total seleccionado:</strong> {{ formatCurrency(selectedTotal) }}</div>
                </div>
            </div>

            <div v-if="form.errors.years" class="alert alert-danger">{{ form.errors.years }}</div>

            <table class="table table-hover align-middle">
                <thead>
                    <tr>
                        <th></th>
                        <th>Vigencia</th>
                        <th>Liquidación</th>
                        <th>Intereses</th>
                        <th>Total</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="assessment in assessments" :key="assessment.fiscal_year">
                        <td>
                            <input
                                type="checkbox"
                                class="form-check-input"
                                :checked="form.years.includes(assessment.fiscal_year)"
                                @change="toggleYear(assessment.fiscal_year)"
                            >
                        </td>
                        <td>{{ assessment.fiscal_year }}</td>
                        <td>{{ formatCurrency(assessment.total_value) }}</td>
                        <td>{{ formatCurrency(assessment.total_interest) }}</td>
                        <td>{{ formatCurrency(assessment.total) }}</td>
                    </tr>
                </tbody>
            </table>
        </form>
    </Layout>
</template>
