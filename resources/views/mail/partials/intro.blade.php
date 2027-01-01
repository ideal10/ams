{{-- Greeting and first paragraph of the card. Needs $name (may be empty) and $intro. --}}
<tr>
    <td class="px" style="padding:20px 40px 0;">
        <h1 style="margin:0 0 10px;font-size:26px;line-height:32px;font-weight:800;letter-spacing:-.5px;color:#0f172a;">{{ filled($name) ? __('¡Hola, :name!', ['name' => $name]) : __('¡Hola!') }}</h1>
        <p style="margin:0;font-size:15px;line-height:26px;color:#475569;">{{ $intro }}</p>
    </td>
</tr>
