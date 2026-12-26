<?php

namespace App\Support\Documents;

use App\Models\Coach;
use App\Models\FeeInvoice;
use App\Models\FeePayment;
use App\Models\MatchFee;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Response;
use Illuminate\Contracts\View\View;

/**
 * One place that turns an invoice or salary slip into an on-screen page or a
 * PDF, used by both the admin routes and the parent/coach signed links so the
 * two can never drift apart.
 */
class DocumentRenderer
{
    public static function invoiceView(FeeInvoice $invoice, array $toolbar = []): View
    {
        return view('documents.invoice', InvoiceDocument::data($invoice, false) + ['toolbar' => $toolbar]);
    }

    public static function invoicePdf(FeeInvoice $invoice): Response
    {
        $data = InvoiceDocument::data($invoice, true);

        return self::pdf('documents.invoice', $data)->download($data['filename']);
    }

    public static function receiptView(FeePayment $payment, array $toolbar = []): View
    {
        return view('documents.receipt', ReceiptDocument::fee($payment, false) + ['toolbar' => $toolbar]);
    }

    public static function receiptPdf(FeePayment $payment): Response
    {
        $data = ReceiptDocument::fee($payment, true);

        return self::pdf('documents.receipt', $data)->download($data['filename']);
    }

    public static function matchReceiptView(MatchFee $matchFee, array $toolbar = []): View
    {
        return view('documents.receipt', ReceiptDocument::match($matchFee, false) + ['toolbar' => $toolbar]);
    }

    public static function matchReceiptPdf(MatchFee $matchFee): Response
    {
        $data = ReceiptDocument::match($matchFee, true);

        return self::pdf('documents.receipt', $data)->download($data['filename']);
    }

    public static function slipView(Coach $coach, Carbon $month, array $toolbar = []): View
    {
        return view('documents.salary-slip', SalarySlipDocument::data($coach, $month, false) + ['toolbar' => $toolbar]);
    }

    public static function slipPdf(Coach $coach, Carbon $month): Response
    {
        $data = SalarySlipDocument::data($coach, $month, true);

        return self::pdf('documents.salary-slip', $data)->download($data['filename']);
    }

    /**
     * Font subsetting embeds only the glyphs actually used: a PDF drops from
     * ~880 KB to ~45 KB, which matters to a parent downloading on mobile data.
     */
    private static function pdf(string $view, array $data)
    {
        return Pdf::loadView($view, $data)->setPaper('a4')->setOption(['enable_font_subsetting' => true]);
    }

    /** "2026-12" → Carbon, or 404 when malformed. */
    public static function parseMonth(string $month): Carbon
    {
        $parsed = Carbon::createFromFormat('!Y-m', $month);
        abort_unless($parsed && $parsed->format('Y-m') === $month, 404);

        return $parsed;
    }

    /** A slip only exists for a month in which salary was actually paid. */
    public static function assertSlipExists(Coach $coach, Carbon $month): void
    {
        abort_unless(SalarySlipDocument::payments($coach, $month)->isNotEmpty(), 404);
    }
}
