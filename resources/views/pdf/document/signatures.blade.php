{{--
    Centred signature lines, up to three per row, each with the signer's name
    and position in uppercase.

    Parameters:
    - list<array{name: string, position?: string|null}> $signatories
--}}
@foreach(array_chunk(array_values($signatories), 3) as $row)
    <div class="doc-signatures">
        @foreach($row as $signatory)
            <div class="doc-signature">
                <p class="doc-signature-name">{{ mb_strtoupper($signatory['name']) }}</p>
                @if(! empty($signatory['position']))
                    <p class="doc-signature-position">{{ mb_strtoupper($signatory['position']) }}</p>
                @endif
            </div>
        @endforeach
    </div>
@endforeach
