{{-- Closing line on the left, authorised signatory on the right. $closing is the left-hand text. --}}
<table class="sign">
    <tr>
        <td style="width: 55%;">
            <div class="thanks">{{ $closing }}</div>
            <div class="small muted" style="margin-top: 3px;">{{ $closingSub ?? '' }}</div>
        </td>
        <td style="width: 45%; text-align: right;">
            @if ($signature)
                <img class="sig-img" src="{{ $signature }}" alt="" />
            @else
                <div style="height: 40px;"></div>
            @endif
            <div class="sig-line">
                @if ($academy->signatoryName)
                    <div class="sig-name">{{ $academy->signatoryName }}</div>
                @endif
                <div class="small muted">{{ $academy->signatoryTitle }}</div>
                <div class="small muted">For {{ $academy->name }}</div>
            </div>
        </td>
    </tr>
</table>
