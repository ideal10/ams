{{-- v0.1 factura_persuasiva footer: slogan and contact lines (no page counter). --}}
<footer>
    <table class="border-none">
        <tr>
            <td colspan="10" class="border-none align-center">
                <p class="text-center fs-0 m-0">{{ tenant()->slogan }}</p>
                <p class="text-center fs-0 m-0">Dirección: {{ tenant()->address }} - teléfono: {{ tenant()->phone_number }}</p>
                <p class="text-center fs-0 m-0">Correo: {{ tenant()->email }} - Sitio web: {{ tenant()->website }}</p>
            </td>
        </tr>
        <tr>
            <td class="border-none">
                <p class="fs-s-1 text-right page-num"></p>
            </td>
        </tr>
    </table>
</footer>
