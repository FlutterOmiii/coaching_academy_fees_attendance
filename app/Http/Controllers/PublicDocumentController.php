<?php

namespace App\Http\Controllers;

use App\Models\Coach;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\MatchFee;
use App\Models\Setting;
use App\Support\Documents\DocumentRenderer;
use Illuminate\Support\Facades\URL;

/**
 * Documents opened from WhatsApp behind signed URLs (no login): receipts use
 * the compact public template; invoices and salary slips use the full
 * professional documents (page + PDF) shared with the admin screens.
 */
class PublicDocumentController extends Controller
{
    /** Monthly fee payment receipt. */
    public function receipt(FeePayment $payment)
    {
        $payment->load('student', 'invoice.batch');
        $currency = Setting::get('currency_symbol', '₹');

        return view('public.document', [
            'docTitle' => 'Payment Receipt',
            'docNo' => $payment->receipt_no,
            'docDate' => $payment->payment_date?->format('d M Y'),
            'student' => $payment->student,
            'badge' => 'Payment Received',
            'rows' => array_filter([
                'For the month of' => $payment->invoice?->period_label,
                'Batch' => $payment->invoice?->batch?->name,
                'Payment Mode' => $payment->mode_label,
                'Reference No' => $payment->reference_no,
            ]),
            'amountLabel' => 'Amount Received',
            'amount' => $currency.number_format((float) $payment->amount, 2),
            'footNote' => ((float) ($payment->invoice?->balance_amount ?? 0)) <= 0
                ? 'The fee for '.$payment->invoice?->period_label.' is fully paid. Thank you!'
                : 'Remaining balance: '.$currency.number_format((float) $payment->invoice->balance_amount, 2),
        ]);
    }

    /** Match fee receipt. */
    public function matchReceipt(MatchFee $matchFee)
    {
        abort_unless($matchFee->status === 'paid', 404);
        $matchFee->load('student', 'match');
        $currency = Setting::get('currency_symbol', '₹');

        return view('public.document', [
            'docTitle' => 'Match Fee Receipt',
            'docNo' => $matchFee->receipt_no,
            'docDate' => $matchFee->payment_date?->format('d M Y'),
            'student' => $matchFee->student,
            'badge' => 'Payment Received',
            'rows' => array_filter([
                'Match' => $matchFee->match?->title,
                'Match Date' => $matchFee->match?->match_date?->format('d M Y'),
                'Venue' => $matchFee->match?->venue,
                'Payment Mode' => $matchFee->mode_label,
                'Reference No' => $matchFee->reference_no,
            ]),
            'amountLabel' => 'Amount Received',
            'amount' => $currency.number_format((float) $matchFee->amount, 2),
            'footNote' => 'The match fee is fully paid. Thank you!',
        ]);
    }

    /** Monthly fee invoice — the full professional document, with a PDF download. */
    public function invoice(FeeInvoice $invoice)
    {
        return DocumentRenderer::invoiceView($invoice, [
            ['label' => '⬇ Download PDF', 'href' => URL::signedRoute('public.invoice.pdf', ['invoice' => $invoice->id]), 'kind' => 'primary'],
        ]);
    }

    public function invoicePdf(FeeInvoice $invoice)
    {
        return DocumentRenderer::invoicePdf($invoice);
    }

    /** A coach's salary slip for one month (YYYY-MM), sent on WhatsApp. */
    public function salarySlip(Coach $coach, string $month)
    {
        $when = DocumentRenderer::parseMonth($month);
        DocumentRenderer::assertSlipExists($coach, $when);

        return DocumentRenderer::slipView($coach, $when, [
            ['label' => '⬇ Download PDF', 'href' => URL::signedRoute('public.salary-slip.pdf', ['coach' => $coach->id, 'month' => $month]), 'kind' => 'primary'],
        ]);
    }

    public function salarySlipPdf(Coach $coach, string $month)
    {
        $when = DocumentRenderer::parseMonth($month);
        DocumentRenderer::assertSlipExists($coach, $when);

        return DocumentRenderer::slipPdf($coach, $when);
    }
}
