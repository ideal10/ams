<script setup lang="ts">
import Copyright from '@/shared/components/Copyright.vue';
import { useEntity } from '@/shared/composables/useEntity';
import type { CurrentEntity } from '@/shared/types/models/CurrentEntity';

const entity = useEntity() as CurrentEntity;
</script>

<template>
    <footer class="footer-pub mt-auto">
        <div class="container-fluid px-3 px-md-4">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <span><Copyright /></span>
                <span class="d-flex flex-wrap gap-3">
                    <span v-if="entity.settings.identification_number"><i class="bi bi-hash me-1"></i>NIT {{ entity.settings.identification_number }}</span>
                    <span v-if="entity.settings.phone_number"><i class="bi bi-telephone me-1"></i>{{ entity.settings.phone_number }}</span>
                    <span v-if="entity.settings.email"><i class="bi bi-envelope me-1"></i>{{ entity.settings.email }}</span>
                    <span v-if="entity.settings.address" class="d-none d-md-inline"><i class="bi bi-geo-alt me-1"></i>{{ entity.settings.address }}</span>
                </span>
            </div>
        </div>
    </footer>
</template>
