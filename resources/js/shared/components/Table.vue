<script setup lang="ts">
/**
 * The slot-based table of the pages that write their own rows (`<tr>` and
 * `<td>` in the `rows` slot), with the look of the stylebook's `UiTable`. A
 * page that can describe its columns and rows as data uses `UiTable` instead,
 * which also sorts, opens rows and draws empty and loading states.
 *
 * `pub` is kept so pages do not change: there is a single look now.
 */
defineProps<{ headers?: string[]; pub?: boolean }>();
</script>

<template>
    <div class="ui-table-wrap" scroll-region="">
        <table class="ui-table ui-table--raw">
            <thead class="ui-table__head">
                <tr>
                    <slot name="headers">
                        <th v-for="header in headers" scope="col">{{ header }}</th>
                    </slot>
                </tr>
            </thead>

            <tbody>
                <slot name="rows"></slot>
            </tbody>
        </table>
    </div>
</template>
