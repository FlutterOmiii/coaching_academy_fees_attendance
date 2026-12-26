<?php

namespace App\Support\Documents;

use App\Models\FeeInvoice;
use App\Support\AcademyProfile;
use App\Support\AmountInWords;

/**
 * Turns a FeeInvoice into the plain structure the invoice template prints, so
 * the on-screen page, the PDF and the parent's WhatsApp link all show the same
 * figures from one place.
 */
class InvoiceDocument
{
    /** status => [label, tone] — tone drives the pill colour. */
    private const STATUS = [
        'paid' => ['PAID', 'success'],
        'partial' => ['PARTIALLY PAID', 'warning'],
        'overdue' => ['OVERDUE', 'danger'],
        'pending' => ['PAYMENT DUE', 'info'],
        'cancelled' => ['CANCELLED', 'muted'],
    ];

    public static function data(FeeInvoice $invoice, bool $pdf = false): array
    {
        $invoice->loadMissing('student', 'batch', 'feeStructure', 'payments.receivedBy');

        $academy = AcademyProfile::get();
        $student = $invoice->student;
        $money = fn ($v) => $academy->currency.number_format((float) $v, 2);

        [$statusLabel, $statusTone] = self::STATUS[$invoice->status] ?? [strtoupper((string) $invoice->status), 'muted'];

        $balance = (float) $invoice->balance_amount;
        $fullyPaid = $invoice->status !== 'cancelled' && $balance <= 0;

        $address = $student ? trim(implode(', ', array_filter([
            $student->address, $student->city, $student->state, $student->pincode,
        ]))) : '';

        return [
            'pdf' => $pdf,
            'academy' => $academy,
            'logo' => $academy->letterheadLogo(),
            'signature' => $academy->signature($pdf),
            'money' => $money,

            'docTitle' => 'INVOICE',
            'docNo' => $invoice->invoice_no,
            'status' => ['label' => $statusLabel, 'tone' => $statusTone],
            'fullyPaid' => $fullyPaid,

            'billTo' => [
                'name' => $student?->guardian_name ?: $student?->full_name,
                'relation' => $student?->guardian_relation ? ucfirst($student->guardian_relation).' of' : 'Guardian of',
                'phone' => $student?->guardian_phone,
                'email' => $student?->guardian_email,
                'address' => $address,
            ],
            'student' => [
                'name' => $student?->full_name,
                'code' => $student?->student_code,
                'batch' => $invoice->batch?->name,
                'role' => $student?->playing_role_label,
            ],
            'meta' => array_filter([
                'Invoice No' => $invoice->invoice_no,
                'Issue Date' => $invoice->issue_date?->format('d M Y'),
                'Due Date' => $invoice->due_date?->format('d M Y'),
                'Billing Period' => $invoice->period_label,
                'Fee Plan' => $invoice->feeStructure?->name,
            ]),

            'items' => [[
                'description' => 'Coaching fee'.($invoice->feeStructure ? ' — '.$invoice->feeStructure->name : ''),
                'detail' => $invoice->batch ? 'Batch: '.$invoice->batch->name : null,
                'period' => $invoice->period_label,
                'amount' => $money($invoice->amount),
            ]],

            'totals' => [
                'subtotal' => $money($invoice->amount),
                'discount' => (float) $invoice->discount > 0 ? '− '.$money($invoice->discount) : null,
                'late_fee' => (float) $invoice->late_fee > 0 ? $money($invoice->late_fee) : null,
                'total' => $money($invoice->total_amount),
                'paid' => $money($invoice->paid_amount),
                'balance' => $money($balance),
                'balance_label' => $fullyPaid ? 'Balance' : 'Balance Due',
            ],

            'payments' => $invoice->payments->sortBy('payment_date')->values()->map(fn ($p) => [
                'receipt' => $p->receipt_no,
                'date' => $p->payment_date?->format('d M Y'),
                'mode' => $p->mode_label,
                'reference' => $p->reference_no ?: '—',
                'amount' => $money($p->amount),
            ])->all(),

            // Spell out what is still owed (or, once settled, the invoice total).
            'words' => $academy->wordsAvailable()
                ? AmountInWords::rupees($fullyPaid ? $invoice->total_amount : $balance)
                : null,
            'wordsLabel' => $fullyPaid ? 'Total paid (in words)' : 'Amount due (in words)',

            'notes' => $invoice->notes,
            'filename' => 'Invoice-'.$invoice->invoice_no.'.pdf',
        ];
    }
}
