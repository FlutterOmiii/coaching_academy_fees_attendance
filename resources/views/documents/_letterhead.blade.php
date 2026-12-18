{{-- Academy identity on the left, document title/number/status on the right. --}}
<table class="lh">
    <tr>
        <td style="width: 60%;">
            <table>
                <tr>
                    <td style="padding-right: 13px; vertical-align: middle;">
                        <img class="logo" src="{{ $logo }}" alt="" />
                    </td>
                    <td style="vertical-align: middle;">
                        <div class="org-name">{{ $academy->name }}</div>
                        <div class="org-meta">
                            @forelse ($academy->contactLines() as $line)
                                {{ $line }}<br />
                            @empty
                                Cricket Coaching &amp; Training Academy
                            @endforelse
                        </div>
                    </td>
                </tr>
            </table>
        </td>
        <td style="width: 40%;">
            <div class="doc-title">{{ $docTitle }}</div>
            <div class="doc-no">{{ $docNo }}</div>
            <div class="doc-pill"><span class="pill {{ $status['tone'] }}">{{ $status['label'] }}</span></div>
        </td>
    </tr>
</table>
<div class="rule"></div>
