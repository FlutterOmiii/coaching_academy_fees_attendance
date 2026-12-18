<?php

namespace App\Support\Documents;

use App\Models\Coach;
use App\Models\FeeInvoice;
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

        return Pdf::loadView('documents.invoice', $data)->setPaper('a4')->download($data['filename']);
    }

    public static function slipView(Coach $coach, Carbon $month, array $toolbar = []): View
    {
        return view('documents.salary-slip', SalarySlipDocument::data($coach, $month, false) + ['toolbar' => $toolbar]);
    }

    public static function slipPdf(Coach $coach, Carbon $month): Response
    {
        $data = SalarySlipDocument::data($coach, $month, true);

        return Pdf::loadView('documents.salary-slip', $data)->setPaper('a4')->download($data['filename']);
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
