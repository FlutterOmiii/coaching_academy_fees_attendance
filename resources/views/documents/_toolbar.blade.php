{{-- On-screen action bar. $toolbar = [['label' =>, 'href' =>, 'kind' => 'primary|wa|'|, 'blank' => bool], …] --}}
<div class="toolbar">
    @foreach ($toolbar ?? [] as $btn)
        <a href="{{ $btn['href'] }}" class="{{ $btn['kind'] ?? '' }}" @if (! empty($btn['blank'])) target="_blank" rel="noopener" @endif>
            {{ $btn['label'] }}
        </a>
    @endforeach
    <button type="button" onclick="window.print()">🖨 Print</button>
</div>
