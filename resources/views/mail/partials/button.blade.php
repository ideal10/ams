{{-- The card's main action, like .btn-primary. Needs $href and $label. --}}
<tr>
    <td align="center" class="px" style="padding:32px 40px 8px;">
        <table role="presentation" cellpadding="0" cellspacing="0">
            <tr>
                <td style="border-radius:12px;background:#059669;box-shadow:0 10px 20px -8px rgba(5,150,105,.45);">
                    <a href="{{ $href }}" style="display:inline-block;padding:15px 32px;font-size:15px;font-weight:600;color:#ffffff;text-decoration:none;border-radius:12px;">{{ $label }} &rarr;</a>
                </td>
            </tr>
        </table>
    </td>
</tr>
