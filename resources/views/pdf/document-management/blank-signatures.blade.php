{{--
    Lines to sign by hand: who signs these documents is not set up anywhere.

    Parameters:
    - list<string> $labels  what each signature is for, up to three.
--}}
<table style="width: 100%; margin-top: 46px; page-break-inside: avoid;">
    <tr>
        @foreach($labels as $label)
            <td style="padding: 0 24px; text-align: center; vertical-align: top;">
                <div style="border-top: 1px solid #64748b; padding-top: 3px; max-width: 260px; margin: 0 auto;">
                    <p class="doc-small doc-bold">{{ $label }}</p>
                    <p class="doc-small doc-muted" style="text-align: left;">Nombre:</p>
                    <p class="doc-small doc-muted" style="text-align: left;">Cargo:</p>
                </div>
            </td>
        @endforeach
    </tr>
</table>
