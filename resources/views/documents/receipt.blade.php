<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex, nofollow" />
    <title>Receipt {{ $docNo }} · {{ $academy->name }}</title>
    @include('documents._styles')
</head>

<body>
    @unless ($pdf)
        @include('documents._toolbar')
    @endunless

    <div class="sheet">
        @include('documents._stripe')
        <div class="inner">

            @include('documents._letterhead')

            {{-- Who paid, for whom, and the receipt's own details --}}
            <table class="cols">
                <tr>
                    <td class="card" style="width: 29%;">
                        <div class="label">Received From</div>
                        <div class="strong">{{ $receivedFrom['name'] }}</div>
                        <div class="small muted" style="margin-top: 3px;">
                            {{ $receivedFrom['relation'] }} {{ $student['name'] }}
                            @if ($receivedFrom['phone'])<br />Phone: {{ $receivedFrom['phone'] }}@endif
                            @if ($receivedFrom['address'])<br />{{ $receivedFrom['address'] }}@endif
                        </div>
                    </td>
                    <td class="spacer"></td>
                    <td class="card" style="width: 25%;">
                        <div class="label">Student</div>
                        <div class="strong">{{ $student['name'] }}</div>
                        <div class="small muted" style="margin-top: 3px;">
                            ID: {{ $student['code'] }}
                            @if ($student['batch'])<br />Batch: {{ $student['batch'] }}@endif
                            @if ($student['role'])<br />{{ $student['role'] }}@endif
                        </div>
                    </td>
                    <td class="spacer"></td>
                    <td class="card" style="width: 42%;">
                        <div class="label">Receipt Details</div>
                        <table class="kv">
                            @foreach ($meta as $k => $v)
                                <tr>
                                    <td class="k">{{ $k }}</td>
                                    <td class="v">{{ $v }}</td>
                                </tr>
                            @endforeach
                        </table>
                    </td>
                </tr>
            </table>

            {{-- What the payment was for --}}
            <div class="section">Payment Details</div>
            <table class="items">
                <tr>
                    <th style="width: 6%;">#</th>
                    <th>Description</th>
                    <th style="width: 20%;">For</th>
                    <th class="r" style="width: 20%;">Amount</th>
                </tr>
                @foreach ($items as $i => $item)
                    <tr>
                        <td class="muted">{{ $i + 1 }}</td>
                        <td>
                            <b>{{ $item['description'] }}</b>
                            @if ($item['detail'])<div class="sub">{{ $item['detail'] }}</div>@endif
                        </td>
                        <td>{{ $item['period'] }}</td>
                        <td class="r amt">{{ $item['amount'] }}</td>
                    </tr>
                @endforeach
            </table>

            {{-- Words + totals --}}
            <table class="cols" style="margin-top: 14px;">
                <tr>
                    <td style="width: 52%;">
                        @if ($words)
                            <div class="words">
                                <div class="label" style="margin-bottom: 4px;">Amount received (in words)</div>
                                <div class="w">{{ $words }}</div>
                            </div>
                        @endif
                        @if ($stamp)
                            <div style="padding-left: 14px;"><span class="stamp {{ strlen($stamp) > 6 ? 'long' : '' }}">{{ $stamp }}</span></div>
                        @endif
                    </td>
                    <td class="spacer"></td>
                    <td>
                        <table class="totals">
                            @foreach ($totals['rows'] as [$k, $v, $tone])
                                <tr>
                                    <td class="k">{{ $k }}</td>
                                    <td class="v {{ $tone }}">{{ $v }}</td>
                                </tr>
                            @endforeach
                            <tr class="grand">
                                <td class="k">Amount Received</td>
                                <td class="v">{{ $totals['received'] }}</td>
                            </tr>
                            @if ($totals['after'])
                                <tr>
                                    <td class="k">{{ $totals['after'][0] }}</td>
                                    <td class="v {{ $totals['after'][2] }}">{{ $totals['after'][1] }}</td>
                                </tr>
                            @endif
                        </table>
                    </td>
                </tr>
            </table>

            {{-- Notes + terms --}}
            <table class="cols" style="margin-top: 16px;">
                <tr>
                    <td class="card plain">
                        <div class="label">Terms &amp; Notes</div>
                        <div class="note">
                            @if ($notes){!! nl2br(e($notes)) !!}<br /><br />@endif
                            {!! nl2br(e($academy->terms)) !!}
                        </div>
                    </td>
                </tr>
            </table>

            @include('documents._signature', [
                'closing' => 'Thank you for your payment.',
                'closingSub' => $closingSub,
            ])
        </div>

        <div class="pagefoot">
            <div class="foot">
                {{ $academy->name }}@if ($academy->phone) &nbsp;·&nbsp; {{ $academy->phone }}@endif @if ($academy->email) &nbsp;·&nbsp; {{ $academy->email }}@endif<br />
                This is a computer-generated receipt and does not require a physical signature. &nbsp;·&nbsp; Generated on {{ now()->format('d M Y') }}
            </div>
            @include('documents._stripe')
        </div>
    </div>
</body>

</html>
