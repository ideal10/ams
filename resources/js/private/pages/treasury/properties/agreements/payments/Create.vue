<script setup lang="ts">
import { computed, reactive } from 'vue';
import { useForm, usePage } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import PropertyTax from '@/private/layouts/PropertyTax.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import MoneyInput from '@/private/components/forms/inputs/MoneyInput.vue';
import ErrorAlert from '@/private/components/state/ErrorAlert.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AgreementPaymentController';
import { formatDate } from '@/private/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyTaxAgreement } from '@/private/types/treasury/PropertyTaxAgreement';
import type { PropertyTaxAgreementInstallment } from '@/private/types/treasury/PropertyTaxAgreementInstallment';

const { property, agreement, installments } = defineProps<{
    property: Property;
    agreement: PropertyTaxAgreement;
    installments: Array<PropertyTaxAgreementInstallment>;
}>();

const page = usePage<{ errors: Record<string, string> }>();

const selected = reactive<Record<string, { checked: boolean; amount: number | null }>>(
    Object.fromEntries(installments.map((i) => [i.id as string, { checked: false, amount: i.amount }])),
);

const form = useForm({
    installments: [] as Array<{ id: string; amount: number | null }>,
});

const total = computed(() => {
    return Object.values(selected)
        .filter((s) => s.checked)
        .reduce((sum, s) => sum + (s.amount ?? 0), 0);
});

function submit() {
    form.installments = installments
        .filter((i) => selected[i.id as string].checked)
        .map((i) => ({ id: i.id as string, amount: selected[i.id as string].amount }));

    form.post(store({ property, agreement }).url);
}
</script>

<template>
    <FormPage :layout="PropertyTax" title="Registrar Abono" :form="form" @submit="submit">
        <ErrorAlert v-if="page.props.errors?.error" :message="page.props.errors.error"></ErrorAlert>

        <FormSection title="Cuotas pendientes">
            <div v-for="installment in installments" :key="installment.id" class="col-12">
                <div class="row g-2 align-items-center">
                    <div class="col-auto">
                        <input
                            :id="`checked_${installment.id}`"
                            v-model="selected[installment.id as string].checked"
                            type="checkbox"
                            class="form-check-input"
                        >
                    </div>
                    <div class="col-md-3">
                        <label :for="`checked_${installment.id}`">
                            Cuota {{ installment.number }} — vence {{ formatDate(installment.due_date) }}
                        </label>
                    </div>
                    <div class="col-md-4">
                        <MoneyInput
                            :id="`amount_${installment.id}`"
                            v-model="selected[installment.id as string].amount"
                            :disabled="!selected[installment.id as string].checked"
                            :error="(form.errors as Record<string, string>)[`installments.${installments.indexOf(installment)}.amount`]"
                        ></MoneyInput>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="alert alert-info">
                    Total a abonar: {{ formatCurrency(total) }}
                </div>
            </div>
        </FormSection>
    </FormPage>
</template>
