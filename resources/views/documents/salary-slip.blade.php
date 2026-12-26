<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <meta name="robots" content="noindex, nofollow" />
    <title>Salary Slip {{ $periodLabel }} · {{ $employee['Name'] }} · {{ $academy->name }}</title>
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

            {{-- Employee + pay details --}}
            <table class="cols">
                <tr>
                    <td class="card" style="width: 48%;">
                            <div class="label">Employee Details</div>
                            <div class="strong" style="margin-bottom: 5px;">{{ $employee['Name'] }}</div>
                            <table class="kv">
                                @foreach (array_slice($employee, 1, null, true) as $k => $v)
                                    <tr>
                                        <td class="k">{{ $k }}</td>
                                        <td class="v">{{ $v }}</td>
                                    </tr>
                                @endforeach
                            </table>
                    </td>
                    <td class="spacer"></td>
                    <td class="card" style="width: 48%;">
                            <div class="label">Pay Details</div>
                            <div class="strong" style="margin-bottom: 5px;">{{ $periodLabel }}</div>
                            <table class="kv">
                                @foreach ($pay as $k => $v)
                                    <tr>
                                        <td class="k">{{ $k }}</td>
                                        <td class="v">{{ $v }}</td>
                                    </tr>
                                @endforeach
                            </table>
                    </td>
                </tr>
            </table>

            {{-- Earnings --}}
            <div class="section">Earnings</div>
            <table class="items">
                <tr>
                    <th style="width: 6%;">#</th>
                    <th>Description</th>
                    <th class="r" style="width: 24%;">Amount</th>
                </tr>
                @foreach ($earnings as $i => $row)
                    <tr>
                        <td class="muted">{{ $i + 1 }}</td>
                        <td>
                            <b>{{ $row['description'] }}</b>
                            @if ($row['detail'])<div class="sub">{{ $row['detail'] }}</div>@endif
                        </td>
                        <td class="r amt">{{ $row['amount'] }}</td>
                    </tr>
                @endforeach
            </table>

            {{-- Net pay --}}
            <table class="cols" style="margin-top: 14px;">
                <tr>
                    <td style="width: 52%;">
                        @if ($words)
                            <div class="words">
                                <div class="label" style="margin-bottom: 4px;">Net salary paid (in words)</div>
                                <div class="w">{{ $words }}</div>
                            </div>
                        @endif
                        <div style="padding-left: 14px;"><span class="stamp">PAID</span></div>
                    </td>
                    <td class="spacer"></td>
                    <td>
                        <table class="totals">
                            <tr>
                                <td class="k">Gross Earnings</td>
                                <td class="v">{{ $netPay }}</td>
                            </tr>
                            <tr class="sep">
                                <td class="k">Paid this financial year<br /><span class="small">{{ $fyLabel }}</span></td>
                                <td class="v">{{ $ytd }}</td>
                            </tr>
                            <tr class="grand">
                                <td class="k">Net Salary Paid</td>
                                <td class="v">{{ $netPay }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>

            {{-- Payment record --}}
            <div class="section">Payment Record</div>
            <table class="light">
                <tr>
                    <th>Date Paid</th>
                    <th>Mode</th>
                    <th>Reference</th>
                    <th class="r">Amount</th>
                </tr>
                @foreach ($payments as $p)
                    <tr>
                        <td>{{ $p['date'] }}</td>
                        <td>{{ $p['mode'] }}</td>
                        <td>{{ $p['reference'] }}</td>
                        <td class="r"><b>{{ $p['amount'] }}</b></td>
                    </tr>
                @endforeach
            </table>

            @include('documents._signature', [
                'closing' => 'Thank you for your dedication.',
                'closingSub' => 'Your work shapes the next generation of cricketers.',
            ])

        </div>
        <div class="pagefoot">
                <div class="foot">
                    {{ $academy->name }}@if ($academy->phone) &nbsp;·&nbsp; {{ $academy->phone }}@endif @if ($academy->email) &nbsp;·&nbsp; {{ $academy->email }}@endif<br />
                    This is a computer-generated salary slip and is confidential. &nbsp;·&nbsp; Generated on {{ now()->format('d M Y') }}
                </div>
            @include('documents._stripe')
        </div>
    </div>
</body>

</html>
