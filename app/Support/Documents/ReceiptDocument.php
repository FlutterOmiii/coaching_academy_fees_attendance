<?php

namespace App\Support\Documents;

use App\Models\FeePayment;
use App\Models\MatchFee;
use App\Support\AcademyProfile;
use App\Support\AmountInWords;

/**
 * Turns a fee payment or a match-fee payment into the one structure the receipt
 * template prints, so the parent's WhatsApp page, the PDF and the admin screen
 * can never show different figures.
 *
 * A receipt is a point-in-time record: the "paid earlier" and "balance
 * remaining" figures are as they stood when THIS payment was taken, even if
 * more payments have been made against the invoice since.
 */
class ReceiptDocument
{
    /** A monthly-fee payment, taken against an invoice. */
    public static function fee(FeePayment $payment, bool $pdf = false): array
    {
        $payment->loadMissing('student', 'invoice.batch', 'invoice.feeStructure', 'receivedBy');

        $academy = AcademyProfile::get();
        $money = fn ($v) => $academy->currency.number_format((float) $v, 2);
        $invoice = $payment->invoice;
        $amount = (float) $payment->amount;

        $earlier = $invoice
            ? (float) $invoice->payments()->where('status', 'completed')->where('id', '<', $payment->id)->sum('amount')
            : 0.0;
        $invoiceTotal = $invoice ? (float) $invoice->total_amount : $amount;
        $remaining = max(0.0, $invoiceTotal - $earlier - $amount);
        $settled = $remaining <= 0.004;

        $totals = [
            'rows' => array_values(array_filter([
                ['Invoice Total', $money($invoiceTotal), null],
                $earlier > 0 ? ['Paid Earlier', '− '.$money($earlier), 'good'] : null,
            ])),
            'received' => $money($amount),
            'after' => [
                'Balance Remaining',
                $money($remaining),
                $settled ? 'good' : 'bad',
            ],
        ];

        return self::build($academy, $pdf, $payment->student, [
            'docNo' => $payment->receipt_no,
            'date' => $payment->payment_date,
            'mode' => $payment->mode_label,
            'reference' => $payment->reference_no,
            'receivedBy' => $payment->receivedBy?->name,
            'notes' => $payment->notes,
            'meta' => array_filter([
                'Against Invoice' => $invoice?->invoice_no,
                'Billing Period' => $invoice?->period_label,
            ]),
            'batch' => $invoice?->batch?->name,
            'items' => [[
                'description' => 'Coaching fee'.($invoice?->feeStructure ? ' — '.$invoice->feeStructure->name : ''),
                'detail' => $invoice ? 'Against invoice '.$invoice->invoice_no : null,
                'period' => $invoice?->period_label ?? '—',
                'amount' => $money($amount),
            ]],
            'totals' => $totals,
            'amount' => $amount,
            'stamp' => $settled ? 'PAID IN FULL' : null,
            'closingSub' => $settled
                ? 'The fee for '.($invoice?->period_label ?? 'this period').' is settled in full.'
                : 'A balance of '.$money($remaining).' remains on this invoice.',
            'filename' => 'Receipt-'.$payment->receipt_no.'.pdf',
        ]);
    }

    /** A one-off match-fee payment. */
    public static function match(MatchFee $matchFee, bool $pdf = false): array
    {
        $matchFee->loadMissing('student', 'match', 'collectedBy');

        $academy = AcademyProfile::get();
        $money = fn ($v) => $academy->currency.number_format((float) $v, 2);
        $match = $matchFee->match;
        $amount = (float) $matchFee->amount;

        return self::build($academy, $pdf, $matchFee->student, [
            'docNo' => $matchFee->receipt_no,
            'date' => $matchFee->payment_date,
            'mode' => $matchFee->mode_label,
            'reference' => $matchFee->reference_no,
            'receivedBy' => $matchFee->collectedBy?->name,
            'notes' => $matchFee->notes,
            'meta' => array_filter([
                'Match' => $match?->title,
                'Match Date' => $match?->match_date?->format('d M Y'),
                'Venue' => $match?->venue,
            ]),
            'batch' => null,
            'items' => [[
                'description' => 'Match fee'.($match?->title ? ' — '.$match->title : ''),
                'detail' => $match?->venue ? 'Venue: '.$match->venue : null,
                'period' => $match?->match_date?->format('d M Y') ?? '—',
                'amount' => $money($amount),
            ]],
            'totals' => ['rows' => [], 'received' => $money($amount), 'after' => null],
            'amount' => $amount,
            'stamp' => 'PAID',
            'closingSub' => 'The match fee is settled in full.',
            'filename' => 'Receipt-'.$matchFee->receipt_no.'.pdf',
        ]);
    }

    private static function build(AcademyProfile $academy, bool $pdf, $student, array $d): array
    {
        $address = $student ? trim(implode(', ', array_filter([
            $student->address, $student->city, $student->state, $student->pincode,
        ]))) : '';

        return [
            'pdf' => $pdf,
            'academy' => $academy,
            'logo' => $academy->letterheadLogo(),
            'signature' => $academy->signature($pdf),

            'docTitle' => 'RECEIPT',
            'docNo' => $d['docNo'],
            'status' => ['label' => 'PAYMENT RECEIVED', 'tone' => 'success'],

            'receivedFrom' => [
                'name' => $student?->guardian_name ?: $student?->full_name,
                'relation' => $student?->guardian_relation ? ucfirst($student->guardian_relation).' of' : 'Guardian of',
                'phone' => $student?->guardian_phone,
                'address' => $address,
            ],
            'student' => [
                'name' => $student?->full_name,
                'code' => $student?->student_code,
                'batch' => $d['batch'],
                'role' => $student?->playing_role_label,
            ],
            'meta' => array_filter([
                'Receipt No' => $d['docNo'],
                'Receipt Date' => $d['date']?->format('d M Y'),
                'Payment Mode' => $d['mode'],
                'Reference No' => $d['reference'],
                'Received By' => $d['receivedBy'],
            ]) + $d['meta'],

            'items' => $d['items'],
            'totals' => $d['totals'],
            'words' => $academy->wordsAvailable() ? AmountInWords::rupees($d['amount']) : null,
            'stamp' => $d['stamp'],
            'notes' => $d['notes'],
            'closingSub' => $d['closingSub'],
            'receivedBy' => $d['receivedBy'],
            'filename' => $d['filename'],
        ];
    }
}
