<script setup>
import Table from '@/shared/components/SimpleTable.vue';

defineProps({ predialIgacUpdate: Object });
</script>

<template>
    <Table
        empty-message="No hay resultados."
        :headers="['Línea', 'Errores', 'Tipo', 'Código Catastro', 'Destino Económico', 'Orden/Total', 'Propietario', 'Dirección', 'Área', 'área Construida', 'Valor Avalúo', 'Vigencia']"
        :elements="predialIgacUpdate.predial_igac_update_details"
    >
        <template #id="{ element }">{{ element.line }}</template>

        <template #row="{ element }">
            <td class="px-3 py-4">{{ element.exception ?? 'Sin Errores' }}</td>
            <td class="px-2 py-4">{{ element.tipo_predio }}</td>
            <td class="px-2 py-4">{{ element.codigo_catastro }}</td>
            <td class="px-2 py-4">{{ element.codigo_destino_economico }}</td>
            <td class="px-2 py-4">{{ `${element.orden}/${element.total}` }}</td>
            <td class="px-2 py-4">{{ `${element.tipo_documento} ${element.documento} - ${element.nombre_propietario}` }}</td>
            <td class="px-2 py-4">{{ element.direccion }}</td>
            <td class="px-2 py-4">{{ element.hectareas }} Ha<br>{{ element.metros_cuadrados }} m²</td>
            <td class="px-2 py-4">{{ element.area_construida }} m²</td>
            <td class="px-2 py-4">{{ $numbers.cop(element.valor_avaluo) }}</td>
            <td class="px-3 py-4">{{ element.vigencia }}</td>
        </template>
    </Table>
</template>
