{{-- Amber box, like the panel's warnings. Needs $text; $strong is an optional bold lead. --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fffbeb;border:1px solid #fde68a;border-radius:14px;">
    <tr>
        <td style="padding:14px 16px;font-size:13px;line-height:20px;color:#92400e;">
            @isset($strong)<strong>{{ $strong }}</strong> @endisset{{ $text }}
        </td>
    </tr>
</table>
