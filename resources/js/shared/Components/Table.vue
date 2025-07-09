<script setup lang="ts">
defineProps<{ headers?: string[] }>();
</script>

<template>
    <div class="mb-3 table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <slot name="headers">
                        <th v-if="headers" v-for="header in headers">{{ header }}</th>
                    </slot>
                </tr>
            </thead>

            <tbody>
                <slot name="rows"></slot>
            </tbody>
        </table>
    </div>
</template>
