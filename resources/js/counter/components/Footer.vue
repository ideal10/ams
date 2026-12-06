<script setup lang="ts">
import Copyright from '@/shared/components/Copyright.vue';
import { useTenant } from '@/shared/composables/useTenant';
import type { Tenant } from '@/shared/types/models/Tenant';

const tenant = useTenant() as Tenant;
</script>

<template>
    <footer class="footer-pub mt-auto">
        <div class="container-fluid px-3 px-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span><Copyright /></span>
                <span class="d-flex flex-wrap gap-3">
                    <span v-if="tenant.identification_number"><i class="bi bi-hash me-1"></i>NIT {{ tenant.identification_number }}</span>
                    <span v-if="tenant.phone_number"><i class="bi bi-telephone me-1"></i>{{ tenant.phone_number }}</span>
                    <span v-if="tenant.email"><i class="bi bi-envelope me-1"></i>{{ tenant.email }}</span>
                    <span v-if="tenant.address" class="d-none d-md-inline"><i class="bi bi-geo-alt me-1"></i>{{ tenant.address }}</span>
                </span>
            </div>
        </div>
    </footer>
</template>
