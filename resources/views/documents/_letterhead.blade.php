{{-- Logo | academy contact details | document title, number and status. --}}
<table class="lh">
    <tr>
        <td class="lh-logo">
            <img class="logo" src="{{ $logo['src'] }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" alt="{{ $academy->name }}" />
        </td>
        <td class="lh-org">
            @if ($logo['showName'])
                <div class="org-name">{{ $academy->name }}</div>
            @endif
            <div class="org-meta">
                @forelse ($academy->contactLines() as $line)
                    {{ $line }}<br />
                @empty
                    @if ($logo['showName'])Cricket Coaching &amp; Training Academy @endif
                @endforelse
            </div>
        </td>
        <td class="lh-doc">
            <div class="doc-title">{{ $docTitle }}</div>
            <div class="doc-no">{{ $docNo }}</div>
            <div class="doc-pill"><span class="pill {{ $status['tone'] }}">{{ $status['label'] }}</span></div>
        </td>
    </tr>
</table>
<div class="rule"></div>
