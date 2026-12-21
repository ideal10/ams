<script setup lang="ts">
import { useEntity } from '@/shared/composables/useEntity';
import type { CurrentEntity } from '@/shared/types/models/CurrentEntity';

const entity = useEntity() as CurrentEntity;
const year = new Date().getFullYear();
</script>

<template>
    <footer class="tw:mt-auto tw:border-t tw:border-slate-200 tw:bg-white">
        <div class="tw:mx-auto tw:flex tw:max-w-7xl tw:flex-wrap tw:items-center tw:justify-between tw:gap-2 tw:px-4 tw:py-4 tw:text-xs tw:text-slate-500 tw:sm:px-6 tw:lg:px-8">
            <span>
                © {{ year }}
                <a href="https://ideal-10.com/" target="_blank" rel="noreferrer noopener" class="tw:font-medium tw:text-slate-700 tw:hover:underline">IDEAL 10 S.A.S</a>.
                Todos los derechos reservados.
            </span>
            <span class="tw:flex tw:flex-wrap tw:gap-4">
                <span v-if="entity.settings.identification_number"><i class="bi bi-hash tw:mr-1"></i>NIT {{ entity.settings.identification_number }}</span>
                <span v-if="entity.settings.phone_number"><i class="bi bi-telephone tw:mr-1"></i>{{ entity.settings.phone_number }}</span>
                <span v-if="entity.settings.email"><i class="bi bi-envelope tw:mr-1"></i>{{ entity.settings.email }}</span>
                <span v-if="entity.settings.address" class="tw:hidden tw:md:inline"><i class="bi bi-geo-alt tw:mr-1"></i>{{ entity.settings.address }}</span>
            </span>
        </div>
    </footer>
</template>
