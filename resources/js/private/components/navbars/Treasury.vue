<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { useAppName } from '@/shared/composables/useAppName';
import type { PrivatePageProps } from '@/private/types/PrivatePageProps';
import { index as propertiesIndex } from '@/routes/private/treasury/properties/index';
import { index as invoicesIndex } from '@/routes/private/treasury/invoices/index';
import { index as accountStatementsIndex } from '@/routes/private/treasury/account_statements/index';
import { index as massInvoiceIndex } from '@/routes/private/treasury/persuasive_invoice_generations/index';
import { index as massAccountStatementIndex } from '@/routes/private/treasury/mass_account_statement_generations/index';
import { index as propertyDataImportsIndex } from '@/routes/private/treasury/property_data_imports/index';
import { index as notificationsIndex } from '@/routes/private/treasury/notifications/index';
import { index as persuasiveNoticesIndex } from '@/routes/private/treasury/persuasive_notices/index';
import { index as propertyTaxIndex } from '@/routes/private/treasury/property_tax/index';
import { index as fiscalUnitsIndex } from '@/routes/private/treasury/fiscal_units/index';
import { index as interestRatesIndex } from '@/routes/private/treasury/interest_rates/index';
import { index as propertyTypesIndex } from '@/routes/private/treasury/property_tax_settings/property_types/index';
import { index as statutesIndex } from '@/routes/private/treasury/property_tax_settings/statutes/index';
import { index as rateSettingsIndex } from '@/routes/private/treasury/property_tax_settings/rate_settings/index';
import { index as rateFiltersIndex } from '@/routes/private/treasury/property_tax_settings/rate_filters/index';
import { index as rateCapsIndex } from '@/routes/private/treasury/property_tax_settings/rate_caps/index';
import { index as incentiveDiscountsIndex } from '@/routes/private/treasury/property_tax_settings/incentive_discounts/index';
import { index as interestDiscountsIndex } from '@/routes/private/treasury/property_tax_settings/interest_discounts/index';

const appName = useAppName();
const page = usePage<PrivatePageProps>();

const user = page.props.auth.user;

function isActive(href: string): boolean {
    return page.url.startsWith(href);
}

const logoutUrl = '/private/logout';
</script>

<template>
    <nav class="navbar navbar-expand-lg bg-dark navbar-dark border-bottom border-secondary px-3 py-1">
        <span class="navbar-brand mb-0 fs-6 fw-semibold">{{ appName }}</span>

        <div class="collapse navbar-collapse">
            <ul class="navbar-nav me-auto">
                <li class="nav-item dropdown">
                    <button
                        class="nav-link dropdown-toggle btn btn-link text-white"
                        data-bs-toggle="dropdown"
                        data-bs-auto-close="outside"
                        aria-expanded="false"
                    >
                        Tesorería
                    </button>

                    <div class="dropdown-menu p-3" style="min-width: 580px;">
                        <div class="row g-0">
                            <!-- Principal -->
                            <div class="col-4">
                                <p class="text-uppercase text-muted fw-bold" style="font-size: 0.7rem; letter-spacing: 0.08em;">Principal</p>
                                <span class="dropdown-item text-muted disabled px-1">Pagos Electrónicos</span>
                            </div>

                            <!-- Predial -->
                            <div class="col-4">
                                <p class="text-uppercase text-muted fw-bold" style="font-size: 0.7rem; letter-spacing: 0.08em;">Predial</p>
                                <Link
                                    :href="propertiesIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(propertiesIndex()) }"
                                >Predios</Link>
                                <Link
                                    :href="invoicesIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(invoicesIndex()) }"
                                >Facturas</Link>
                                <Link
                                    :href="accountStatementsIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(accountStatementsIndex()) }"
                                >Estados de Cuenta</Link>
                                <Link
                                    :href="massInvoiceIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(massInvoiceIndex()) }"
                                >Facturación Masiva</Link>
                                <Link
                                    :href="massAccountStatementIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(massAccountStatementIndex()) }"
                                >Carteras</Link>
                                <Link
                                    :href="propertyDataImportsIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(propertyDataImportsIndex()) }"
                                >Importaciones IGAC</Link>
                                <Link
                                    :href="notificationsIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(notificationsIndex()) }"
                                >Notificaciones</Link>
                                <Link
                                    :href="persuasiveNoticesIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(persuasiveNoticesIndex()) }"
                                >Facturas Persuasivas</Link>
                                <Link
                                    :href="propertyTaxIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(propertyTaxIndex()) }"
                                >Impuesto Predial</Link>
                            </div>

                            <!-- Parámetros -->
                            <div class="col-4">
                                <p class="text-uppercase text-muted fw-bold" style="font-size: 0.7rem; letter-spacing: 0.08em;">Parámetros</p>
                                <Link
                                    :href="fiscalUnitsIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(fiscalUnitsIndex()) }"
                                >Unidades Fiscales</Link>
                                <Link
                                    :href="propertyTypesIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(propertyTypesIndex()) }"
                                >Tipos de Predio</Link>
                                <Link
                                    :href="interestRatesIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(interestRatesIndex()) }"
                                >Tasas de Interés</Link>
                                <Link
                                    :href="incentiveDiscountsIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(incentiveDiscountsIndex()) }"
                                >Desc. Incentivo</Link>
                                <Link
                                    :href="interestDiscountsIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(interestDiscountsIndex()) }"
                                >Desc. Mora</Link>
                                <span class="dropdown-item text-muted disabled px-1">Destinos Económicos</span>
                                <Link
                                    :href="statutesIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(statutesIndex()) }"
                                >Estatutos</Link>
                                <Link
                                    :href="rateSettingsIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(rateSettingsIndex()) }"
                                >Tarifas</Link>
                                <Link
                                    :href="rateFiltersIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(rateFiltersIndex()) }"
                                >Filtros de Tarifa</Link>
                                <Link
                                    :href="rateCapsIndex()"
                                    class="dropdown-item px-1"
                                    :class="{ active: isActive(rateCapsIndex()) }"
                                >Topes de Tarifa</Link>
                            </div>
                        </div>
                    </div>
                </li>
            </ul>

            <div class="d-flex align-items-center gap-2 ms-auto">
                <span class="text-white-50 small">{{ user?.name }}</span>
                <Link
                    :href="logoutUrl"
                    method="post"
                    as="button"
                    class="btn btn-sm btn-outline-secondary text-white"
                >Cerrar sesión</Link>
            </div>
        </div>
    </nav>
</template>
