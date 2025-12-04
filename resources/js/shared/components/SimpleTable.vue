<script setup lang="ts">
defineProps<{ headers?: string[] }>();
</script>

<style scoped>
.table-blue {
    --bs-table-hover-bg: var(--org-bg-dark-blue) !important;
}

.table-blue thead {
    --bs-table-bg: var(--org-bg-blue) !important;
}
</style>

<template>
    <div class="mb-3 table-responsive overflow-x-auto" scroll-region="">
        <table class="table table-blue table-bordered table-hover table-sm">
            <thead>
                <tr class="text-center">
                    <slot name="headers">
                        <th v-for="header in headers">{{ header }}</th>
                    </slot>
                </tr>
            </thead>

            <tbody>
                <slot name="rows"></slot>
            </tbody>
        </table>
    </div>
</template>
