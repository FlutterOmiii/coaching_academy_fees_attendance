<?php

namespace App\Support\Documents;

use App\Models\Coach;
use App\Models\Expense;
use App\Support\AcademyProfile;
use App\Support\AmountInWords;
use Carbon\Carbon;

/**
 * One coach's salary slip for one month. A slip aggregates every salary
 * payment tagged to that month, so a salary paid in two instalments still
 * produces a single slip listing both.
 */
class SalarySlipDocument
{
    /** Salary payments for a coach in a month (empty ⇒ no slip to issue). */
    public static function payments(Coach $coach, Carbon $month)
    {
        return Expense::salaries()
            ->where('coach_id', $coach->id)
            ->whereYear('salary_month', $month->year)
            ->whereMonth('salary_month', $month->month)
            ->orderBy('expense_date')
            ->orderBy('id')
            ->get();
    }

    /** Slip number: stable and derivable, e.g. SAL-202612-COH0003. */
    public static function slipNo(Coach $coach, Carbon $month): string
    {
        return 'SAL-'.$month->format('Ym').'-'.($coach->coach_code ?: str_pad((string) $coach->id, 4, '0', STR_PAD_LEFT));
    }

    public static function data(Coach $coach, Carbon $month, bool $pdf = false): array
    {
        $month = $month->copy()->startOfMonth();
        $payments = self::payments($coach, $month);

        $academy = AcademyProfile::get();
        $money = fn ($v) => $academy->currency.number_format((float) $v, 2);

        $total = (float) $payments->sum('amount');
        $last = $payments->last();

        // Indian financial year (April–March) containing the slip month.
        $fyStart = $month->month >= 4 ? $month->copy()->month(4) : $month->copy()->subYear()->month(4);
        $fyStart = $fyStart->startOfMonth();
        $ytd = (float) Expense::salaries()
            ->where('coach_id', $coach->id)
            ->whereBetween('salary_month', [$fyStart->toDateString(), $month->toDateString()])
            ->sum('amount');

        $specialisation = Coach::SPECIALIZATIONS[$coach->specialization] ?? null;

        return [
            'pdf' => $pdf,
            'academy' => $academy,
            'logo' => $academy->letterheadLogo(),
            'signature' => $academy->signature($pdf),
            'money' => $money,

            'docTitle' => 'SALARY SLIP',
            'docNo' => self::slipNo($coach, $month),
            'periodLabel' => $month->format('F Y'),
            'status' => ['label' => 'PAID', 'tone' => 'success'],

            'employee' => array_filter([
                'Name' => $coach->full_name,
                'Coach ID' => $coach->coach_code,
                'Designation' => ($specialisation ? $specialisation.' ' : '').'Coach',
                'Date of Joining' => $coach->joining_date?->format('d M Y'),
                'Qualification' => $coach->qualification,
                'Phone' => $coach->phone,
                'Email' => $coach->email,
            ]),
            'pay' => array_filter([
                'Slip No' => self::slipNo($coach, $month),
                'Salary For' => $month->format('F Y'),
                'Paid On' => $last?->expense_date?->format('d M Y'),
                'Payment Mode' => $payments->map(fn ($p) => $p->payment_method_label)->unique()->implode(', '),
                'Payments' => $payments->count() > 1 ? $payments->count().' instalments' : null,
            ]),

            'earnings' => [[
                'description' => 'Coaching salary',
                'detail' => 'For the month of '.$month->format('F Y'),
                'amount' => $money($total),
            ]],
            'netPay' => $money($total),
            'words' => $academy->wordsAvailable() ? AmountInWords::rupees($total) : null,

            'payments' => $payments->map(fn ($p) => [
                'date' => $p->expense_date?->format('d M Y'),
                'mode' => $p->payment_method_label,
                'reference' => $p->reference_no ?: '—',
                'amount' => $money($p->amount),
            ])->all(),

            'ytd' => $money($ytd),
            'fyLabel' => 'FY '.$fyStart->format('Y').'–'.$fyStart->copy()->addYear()->format('y'),
            'filename' => 'Salary-Slip-'.self::slipNo($coach, $month).'.pdf',
        ];
    }
}
