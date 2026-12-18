<?php

namespace Tests\Unit;

use App\Support\AmountInWords;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AmountInWordsTest extends TestCase
{
    #[DataProvider('amounts')]
    public function test_it_spells_amounts_the_indian_way(float|int|string $amount, string $expected): void
    {
        $this->assertSame($expected, AmountInWords::rupees($amount));
    }

    public static function amounts(): array
    {
        return [
            'zero' => [0, 'Rupees Zero Only'],
            'small' => [5, 'Rupees Five Only'],
            'teen' => [13, 'Rupees Thirteen Only'],
            'round tens' => [90, 'Rupees Ninety Only'],
            'hundred with remainder' => [105, 'Rupees One Hundred and Five Only'],
            'typical monthly fee' => [2800, 'Rupees Two Thousand Eight Hundred Only'],
            'thousands with tens' => [52500, 'Rupees Fifty Two Thousand Five Hundred Only'],
            'lakh' => [100000, 'Rupees One Lakh Only'],
            'lakhs and thousands' => [123456, 'Rupees One Lakh Twenty Three Thousand Four Hundred and Fifty Six Only'],
            'crore' => [12345678, 'Rupees One Crore Twenty Three Lakh Forty Five Thousand Six Hundred and Seventy Eight Only'],
            'paise' => ['1250.50', 'Rupees One Thousand Two Hundred and Fifty and Fifty Paise Only'],
            'paise only' => [0.75, 'Rupees Zero and Seventy Five Paise Only'],
        ];
    }
}
