<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { download, word, trashedToggle, destroy } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveNoticeController';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { Property } from '@/private/types/treasury/Property';

interface PersuasiveNotice {
    id: string;
    consecutive: number;
    amount: number;
    administrative_charge?: number | null;
    years: number[];
    notice_date: string;
    created_at: string;
    deleted_at: string | null;
    assessments?: Array<{
        id: string;
        fiscal_year: number;
        total: number;
        total_value: number;
        total_interest: number;
        total_incentive_discount: number;
        details?: Array<{
            id: string;
            type: string;
            gross_value: number;
            value: number;
            incentive_discount: number;
            net_value: number;
            interest: number;
            interest_discount: number;
            total: number;
        }>;
    }>;
}

const { property, notice } = defineProps<{
    property: Property;
    notice: PersuasiveNotice;
}>();

function confirmDestroy() {
    if (confirm('¿Eliminar permanentemente esta factura persuasiva? Esta acción no se puede deshacer.')) {
        router.delete(destroy({ property, persuasive_notice: notice }).url);
    }
}
</script>

<template>
    <Layout title="Factura Persuasiva">
        <template #actions>
            <ActionButtons>
                <a :href="download({ property, persuasive_notice: notice }).url" class="btn btn-outline-primary btn-sm">
                    PDF
                </a>
                <a :href="word({ property, persuasive_notice: notice }).url" class="btn btn-outline-secondary btn-sm ms-2">
                    Word
                </a>
                <button class="btn btn-outline-warning btn-sm ms-2"
                    @click="router.patch(trashedToggle({ property, persuasive_notice: notice }).url)">
                    {{ notice.deleted_at ? 'Restaurar' : 'Anular' }}
                </button>
                <button class="btn btn-outline-danger btn-sm ms-2" @click="confirmDestroy">
                    Eliminar
                </button>
            </ActionButtons>
        </template>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos de la Factura Persuasiva</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Consecutivo</dt>
                            <dd class="col-sm-7">{{ notice.consecutive }}</dd>
                            <dt class="col-sm-5">Vigencias</dt>
                            <dd class="col-sm-7">{{ notice.years?.join(', ') }}</dd>
                            <dt class="col-sm-5">Total</dt>
                            <dd class="col-sm-7">{{ formatCurrency(notice.amount) }}</dd>
                            <dt class="col-sm-5">Cargo administrativo</dt>
                            <dd class="col-sm-7">{{ formatCurrency(notice.administrative_charge) }}</dd>
                            <dt class="col-sm-5">Fecha de la factura</dt>
                            <dd class="col-sm-7">{{ formatDate(notice.notice_date) }}</dd>
                            <dt class="col-sm-5">Generada</dt>
                            <dd class="col-sm-7">{{ formatDate(notice.created_at) }}</dd>
                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7">
                                <span v-if="notice.deleted_at" class="badge bg-secondary">Anulada</span>
                                <span v-else class="badge bg-primary">Activa</span>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="notice.assessments?.length" class="card">
            <div class="card-header">Liquidaciones incluidas</div>
            <div v-for="a in notice.assessments" :key="a.id" class="border-bottom">
                <div class="px-3 pt-3 pb-1 d-flex justify-content-between align-items-center">
                    <strong>Vigencia {{ a.fiscal_year }}</strong>
                    <span class="fw-bold">{{ formatCurrency(a.total) }}</span>
                </div>
                <div v-if="a.details?.length" class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Concepto</th>
                                <th>Valor bruto</th>
                                <th>Valor</th>
                                <th>Dto. incentivo</th>
                                <th>Interés</th>
                                <th>Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="d in a.details" :key="d.id">
                                <td>{{ d.type }}</td>
                                <td>{{ formatCurrency(d.gross_value) }}</td>
                                <td>{{ formatCurrency(d.value) }}</td>
                                <td>{{ formatCurrency(d.incentive_discount) }}</td>
                                <td>{{ formatCurrency(d.interest) }}</td>
                                <td class="fw-bold">{{ formatCurrency(d.total) }}</td>
                            </tr>
                        </tbody>
                        <tfoot class="table-secondary">
                            <tr>
                                <td colspan="3"><small class="text-muted">Subtotales</small></td>
                                <td>{{ formatCurrency(a.total_incentive_discount) }}</td>
                                <td>{{ formatCurrency(a.total_interest) }}</td>
                                <td class="fw-bold">{{ formatCurrency(a.total) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </Layout>
</template>
