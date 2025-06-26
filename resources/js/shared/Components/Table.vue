<script setup>
defineProps({
    headers: {
        type: Array,
        required: false,
        default: () => []
    }
});
</script>

<template>
    <div class="mb-3 table-responsive">
        <table class="table">
            <thead>
                <tr>
                    <slot name="headers">
                        <th v-for="header in headers" :key="header">{{ header }}</th>
                    </slot>
                </tr>
            </thead>
            <tbody>
                <slot name="rows"></slot>
            </tbody>
        </table>
    </div>
</template>
