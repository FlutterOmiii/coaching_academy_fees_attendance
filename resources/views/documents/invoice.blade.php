<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex, nofollow" />
    <title>Invoice {{ $docNo }} · {{ $academy->name }}</title>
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

            {{-- Parties + invoice details --}}
            <table class="cols">
                <tr>
                    <td class="card" style="width: 29%;">
                            <div class="label">Billed To</div>
                            <div class="strong">{{ $billTo['name'] }}</div>
                            <div class="small muted" style="margin-top: 3px;">
                                {{ $billTo['relation'] }} {{ $student['name'] }}
                                @if ($billTo['phone'])<br />Phone: {{ $billTo['phone'] }}@endif
                                @if ($billTo['email'])<br />{{ $billTo['email'] }}@endif
                                @if ($billTo['address'])<br />{{ $billTo['address'] }}@endif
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
                            <div class="label">Invoice Details</div>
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

            {{-- Line items --}}
            <div class="section">Fee Details</div>
            <table class="items">
                <tr>
                    <th style="width: 6%;">#</th>
                    <th>Description</th>
                    <th style="width: 20%;">Period</th>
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
                                <div class="label" style="margin-bottom: 4px;">{{ $wordsLabel }}</div>
                                <div class="w">{{ $words }}</div>
                            </div>
                        @endif
                        @if ($fullyPaid)
                            <div style="padding-left: 14px;"><span class="stamp">PAID</span></div>
                        @endif
                    </td>
                    <td class="spacer"></td>
                    <td>
                        <table class="totals">
                            <tr>
                                <td class="k">Subtotal</td>
                                <td class="v">{{ $totals['subtotal'] }}</td>
                            </tr>
                            @if ($totals['discount'])
                                <tr>
                                    <td class="k">Discount</td>
                                    <td class="v good">{{ $totals['discount'] }}</td>
                                </tr>
                            @endif
                            @if ($totals['late_fee'])
                                <tr>
                                    <td class="k">Late Fee</td>
                                    <td class="v bad">+ {{ $totals['late_fee'] }}</td>
                                </tr>
                            @endif
                            <tr class="sep">
                                <td class="k"><b>Total</b></td>
                                <td class="v">{{ $totals['total'] }}</td>
                            </tr>
                            <tr>
                                <td class="k">Amount Paid</td>
                                <td class="v good">− {{ $totals['paid'] }}</td>
                            </tr>
                            <tr class="grand">
                                <td class="k">{{ $totals['balance_label'] }}</td>
                                <td class="v">{{ $totals['balance'] }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            {{-- Payments received --}}
            @if (count($payments))
                <div class="section">Payments Received</div>
                <table class="light">
                    <tr>
                        <th>Receipt No</th>
                        <th>Date</th>
                        <th>Mode</th>
                        <th>Reference</th>
                        <th class="r">Amount</th>
                    </tr>
                    @foreach ($payments as $p)
                        <tr>
                            <td><b>{{ $p['receipt'] }}</b></td>
                            <td>{{ $p['date'] }}</td>
                            <td>{{ $p['mode'] }}</td>
                            <td>{{ $p['reference'] }}</td>
                            <td class="r"><b>{{ $p['amount'] }}</b></td>
                        </tr>
                    @endforeach
                </table>
            @endif

            {{-- How to pay + terms --}}
            @php $showPay = ! $fullyPaid && filled($academy->paymentInstructions); @endphp
            <table class="cols" style="margin-top: 14px;">
                <tr>
                    @if ($showPay)
                        <td class="card plain" style="width: 48%;">
                            <div class="label">How to Pay</div>
                            <div class="note">{!! nl2br(e($academy->paymentInstructions)) !!}</div>
                        </td>
                        <td class="spacer"></td>
                    @endif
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
                'closing' => $fullyPaid ? 'Thank you for your payment.' : 'Thank you for training with us.',
                'closingSub' => $fullyPaid ? 'This invoice has been settled in full.' : 'Please ignore this invoice if you have already paid.',
            ])

        </div>
        <div class="pagefoot">
                <div class="foot">
                    {{ $academy->name }}@if ($academy->phone) &nbsp;·&nbsp; {{ $academy->phone }}@endif @if ($academy->email) &nbsp;·&nbsp; {{ $academy->email }}@endif<br />
                    This is a computer-generated invoice. &nbsp;·&nbsp; Generated on {{ now()->format('d M Y') }}
                </div>
            @include('documents._stripe')
        </div>
    </div>
</body>

</html>
