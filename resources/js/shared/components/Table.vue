<script setup lang="ts">
/**
 * `pub` renders the `table-pub` design (the same wrapper/table markup Public
 * and the newer Private pages use). Without it the legacy `table-blue` look is
 * kept, which Admin and the older Private pages still rely on. Drop the prop and
 * the `table-blue` branch once those pages move to `table-pub`.
 */
defineProps<{ headers?: string[]; pub?: boolean }>();
</script>

<template>
    <div class="mb-3" :class="{ 'table-pub-wrapper': pub }">
        <div class="table-responsive overflow-x-auto" scroll-region="">
            <table class="table table-hover" :class="pub ? 'table-pub align-middle' : 'table-blue table-bordered table-sm'">
                <thead>
                    <tr :class="{ 'text-center': !pub }">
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
    </div>
</template>
