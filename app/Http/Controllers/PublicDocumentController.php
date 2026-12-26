<?php

namespace App\Http\Controllers;

use App\Models\Coach;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\MatchFee;
use App\Support\Documents\DocumentRenderer;
use Illuminate\Support\Facades\URL;

/**
 * Documents opened from WhatsApp behind signed URLs (no login): receipts,
 * invoices and salary slips are all the same professional documents (page +
 * PDF) the admin screens show, built by DocumentRenderer.
 */
class PublicDocumentController extends Controller
{
    /** Monthly fee payment receipt — the full professional document, with a PDF download. */
    public function receipt(FeePayment $payment)
    {
        return DocumentRenderer::receiptView($payment, [
            ['label' => '⬇ Download PDF', 'href' => URL::signedRoute('public.receipt.pdf', ['payment' => $payment->id]), 'kind' => 'primary'],
        ]);
    }

    public function receiptPdf(FeePayment $payment)
    {
        return DocumentRenderer::receiptPdf($payment);
    }

    /** Match fee receipt — only once the fee has actually been paid. */
    public function matchReceipt(MatchFee $matchFee)
    {
        abort_unless($matchFee->status === 'paid', 404);

        return DocumentRenderer::matchReceiptView($matchFee, [
            ['label' => '⬇ Download PDF', 'href' => URL::signedRoute('public.match-receipt.pdf', ['matchFee' => $matchFee->id]), 'kind' => 'primary'],
        ]);
    }

    public function matchReceiptPdf(MatchFee $matchFee)
    {
        abort_unless($matchFee->status === 'paid', 404);

        return DocumentRenderer::matchReceiptPdf($matchFee);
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
