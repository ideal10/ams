<script setup lang="ts">
import ActionBarLink from '@/shared/components/ActionBarLink.vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { annul, download, downloadInstallment } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AgreementController';
import { create as createPayment, reverse } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AgreementPaymentController';
import { formatDate } from '@/office/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { Property } from '@/office/types/treasury/Property';
import type { PropertyTaxAgreement } from '@/office/types/treasury/PropertyTaxAgreement';
import agreementsRoutes from '@/routes/office/treasury/agreements';
import propertyAgreementsRoutes from '@/routes/office/treasury/properties/agreements';

const { property, agreement } = defineProps<{
    property: Property;
    agreement: PropertyTaxAgreement;
}>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Acuerdo de Pago">
        <template #actions>
            <ActionButtons create-route="office.treasury.properties.agreements.create" :create-href="propertyAgreementsRoutes.create(property.id!).url" :back-href="propertyAgreementsRoutes.index(property.id!).url" :search-href="agreementsRoutes.index().url">
                <ActionBarLink external :href="download({ property, agreement }).url" label="Descargar PDF" icon="bi-file-earmark-pdf"></ActionBarLink>
                <ActionBarLink
                    v-if="!agreement.annulled_at && !agreement.paid_at && can('treasury.agreements.register_payment')"
                    :href="createPayment({ property, agreement }).url"
                    label="Registrar Abono"
                    icon="bi-cash-coin"
                ></ActionBarLink>
                <ConfirmAction bar icon="bi-slash-circle"
                    permission="treasury.agreements.annul"
                    v-if="!agreement.annulled_at"
                    label="Anular"
                    variant="danger"
                    message="¿Confirmar anulación del acuerdo de pago?"
                    @confirm="router.post(annul({ property, agreement }).url)"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos del Acuerdo</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Consecutivo</dt>
                            <dd class="col-sm-7">{{ agreement.consecutive }}</dd>
                            <dt class="col-sm-5">Vigencias</dt>
                            <dd class="col-sm-7">{{ agreement.years?.join(', ') }}</dd>
                            <dt class="col-sm-5">Valor total</dt>
                            <dd class="col-sm-7">{{ formatCurrency(agreement.total_amount) }}</dd>
                            <dt class="col-sm-5">Fecha del acuerdo</dt>
                            <dd class="col-sm-7">{{ formatDate(agreement.agreed_at) }}</dd>
                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7">
                                <StatusBadge
                                    :label="agreement.annulled_at ? 'Anulado' : (agreement.paid_at ? 'Pagado' : 'Vigente')"
                                    :variant="agreement.annulled_at ? 'secondary' : (agreement.paid_at ? 'primary' : 'success')"
                                ></StatusBadge>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">Cuotas</div>
            <div class="card-body p-0">
                <table class="table mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Fecha de vencimiento</th>
                            <th>Valor</th>
                            <th>Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="installment in agreement.installments" :key="installment.id">
                            <td>{{ installment.number }}</td>
                            <td>{{ formatDate(installment.due_date) }}</td>
                            <td>{{ formatCurrency(installment.amount) }}</td>
                            <td>
                                <StatusBadge
                                    :label="installment.paid_at ? 'Pagada' : 'Pendiente'"
                                    :variant="installment.paid_at ? 'success' : 'secondary'"
                                ></StatusBadge>
                            </td>
                            <td class="text-end">
                                <a
                                    v-if="!installment.paid_at && !agreement.annulled_at && can('treasury.agreements.download')"
                                    :href="downloadInstallment({ property, agreement, installment }).url"
                                    class="btn btn-outline-primary btn-sm"
                                >
                                    Descargar cuota
                                </a>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header">Abonos</div>
            <div class="card-body p-0">
                <table v-if="agreement.payments?.length" class="table mb-0">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Valor</th>
                            <th>Cuotas cubiertas</th>
                            <th>Contabilidad</th>
                            <th>Fecha</th>
                            <th>Estado</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="payment in agreement.payments" :key="payment.id">
                            <td>{{ payment.consecutive }}</td>
                            <td>{{ formatCurrency(payment.amount) }}</td>
                            <td>{{ payment.installments?.map((i) => i.number).join(', ') }}</td>
                            <td>
                                <StatusBadge
                                    v-if="!payment.reversed_at"
                                    :label="payment.financiero_synced_at ? 'Contabilizado' : (payment.financiero_sync_error ? 'Error' : 'Pendiente')"
                                    :variant="payment.financiero_synced_at ? 'success' : (payment.financiero_sync_error ? 'danger' : 'secondary')"
                                ></StatusBadge>
                            </td>
                            <td>{{ formatDate(payment.created_at) }}</td>
                            <td>
                                <StatusBadge
                                    :label="payment.reversed_at ? 'Reversado' : 'Activo'"
                                    :variant="payment.reversed_at ? 'secondary' : 'success'"
                                ></StatusBadge>
                            </td>
                            <td class="text-end">
                                <ConfirmAction
                                    permission="treasury.agreements.reverse_payment"
                                    v-if="!payment.reversed_at"
                                    label="Reversar"
                                    variant="danger"
                                    message="¿Confirmar reversión del abono?"
                                    @confirm="router.post(reverse({ property, agreement, payment }).url)"
                                ></ConfirmAction>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="text-muted p-3 mb-0">Sin abonos registrados.</p>
            </div>
        </div>
    </Layout>
</template>
