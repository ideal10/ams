<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import Layout from '@/private/layouts/IcaTax.vue';
import { index as economicActivitiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/EconomicActivityController';
import { index as rateSettingsIndex } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/RateSettingController';
import { index as sanctionsIndex } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/SanctionController';
</script>

<template>
    <Layout title="Impuesto de Industria y Comercio">
        <div class="px-3">
            <div class="list-group">
                <Link class="list-group-item list-group-item-action" :href="economicActivitiesIndex()">
                    Actividades económicas (CIIU)
                </Link>
                <Link class="list-group-item list-group-item-action" :href="rateSettingsIndex()">
                    Tarifas ICA
                </Link>
                <Link class="list-group-item list-group-item-action" :href="sanctionsIndex()">
                    Sanciones
                </Link>
            </div>
        </div>
    </Layout>
</template>
