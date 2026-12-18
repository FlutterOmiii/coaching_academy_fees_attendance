<?php

namespace App\Support;

/**
 * Writes an amount in words the Indian way (thousand / lakh / crore), as
 * printed on invoices and salary slips: "Rupees Twelve Thousand Five Hundred
 * and Fifty Paise Only".
 */
class AmountInWords
{
    private const ONES = [
        '', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten',
        'Eleven', 'Twelve', 'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen',
    ];

    private const TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    public static function rupees(float|int|string $amount): string
    {
        $amount = round((float) $amount, 2);
        $rupees = (int) floor($amount);
        $paise = (int) round(($amount - $rupees) * 100);

        $words = 'Rupees '.($rupees === 0 ? 'Zero' : self::number($rupees));

        if ($paise > 0) {
            $words .= ' and '.self::number($paise).' Paise';
        }

        return $words.' Only';
    }

    /** A whole number in Indian grouping, e.g. 1234567 → Twelve Lakh Thirty Four Thousand Five Hundred and Sixty Seven. */
    public static function number(int $n): string
    {
        if ($n === 0) {
            return 'Zero';
        }

        $parts = [];

        foreach ([[10000000, 'Crore'], [100000, 'Lakh'], [1000, 'Thousand']] as [$unit, $label]) {
            if ($n >= $unit) {
                $parts[] = self::number(intdiv($n, $unit)).' '.$label;
                $n %= $unit;
            }
        }

        if ($n >= 100) {
            $parts[] = self::ONES[intdiv($n, 100)].' Hundred';
            $n %= 100;
            // "One Hundred and Five" — British/Indian style joins the remainder with "and".
            if ($n > 0) {
                $parts[] = 'and';
            }
        }

        if ($n > 0) {
            $parts[] = $n < 20 ? self::ONES[$n] : trim(self::TENS[intdiv($n, 10)].' '.self::ONES[$n % 10]);
        }

        return implode(' ', $parts);
    }
}
