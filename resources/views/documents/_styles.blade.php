{{--
    Shared look for printed documents (invoice, salary slip). Table-based
    layout only — no flex/grid — so the browser and the PDF engine (dompdf)
    draw exactly the same page.
--}}
<style>
    @page { margin: 0; }
    * { margin: 0; padding: 0; }
    body {
        font-family: DejaVu Sans, 'Segoe UI', 'Helvetica Neue', Arial, sans-serif;
        font-size: 10.5px; line-height: 1.5; color: #1d2939;
        -webkit-print-color-adjust: exact; print-color-adjust: exact;
    }
    table { border-collapse: collapse; }
    img { border: 0; }

    /* ---- sheet ---------------------------------------------------------- */
    .sheet { width: 100%; background: #fff; }
    table.stripe { width: 100%; border-collapse: collapse; }
    table.stripe td { height: 7px; padding: 0; font-size: 0; line-height: 0; }
    table.stripe td.s1 { width: 62%; background: #0074bc; }
    table.stripe td.s2 { width: 24%; background: #e36612; }
    table.stripe td.s3 { background: #77c127; }
    .inner { padding: 22px 44px 18px; }

    /* ---- letterhead ----------------------------------------------------- */
    table.lh { width: 100%; }
    table.lh td { vertical-align: middle; }
    td.lh-logo { width: 1%; padding-right: 18px; white-space: nowrap; }
    td.lh-org { padding-left: 18px; border-left: 1px solid #d5dfe9; }
    td.lh-doc { width: 34%; }
    .logo { display: block; }
    .org-name { font-size: 16px; font-weight: bold; color: #00497a; line-height: 1.25; margin-bottom: 3px; }
    .org-meta { font-size: 9px; color: #667085; line-height: 1.65; }
    .doc-title { font-size: 27px; font-weight: bold; letter-spacing: 4px; color: #00497a; text-align: right; line-height: 1.1; }
    .doc-no { font-size: 11.5px; color: #667085; text-align: right; margin-top: 5px; }
    .doc-pill { text-align: right; margin-top: 9px; }
    .pill {
        display: inline-block; padding: 3px 13px; border-radius: 12px; border: 1px solid #e4e7ec;
        font-size: 9px; font-weight: bold; letter-spacing: 1.2px;
    }
    .pill.success { background: #ecfdf3; color: #067647; border-color: #abefc6; }
    .pill.warning { background: #fffaeb; color: #b54708; border-color: #fedf89; }
    .pill.danger { background: #fef3f2; color: #b42318; border-color: #fecdca; }
    .pill.info { background: #eaf4fb; color: #00497a; border-color: #b8dbf1; }
    .pill.muted { background: #f2f4f7; color: #475467; border-color: #e4e7ec; }

    .rule { border-top: 1px solid #d5dfe9; margin: 14px 0 14px; }

    /* ---- layout columns --------------------------------------------------- */
    table.cols { width: 100%; border-collapse: separate; border-spacing: 0; }
    table.cols > tr > td, table.cols > tbody > tr > td { vertical-align: top; }
    td.spacer { width: 14px; }

    /* A card is a table cell, so neighbouring cards always share one height. */
    td.card { background: #f8f9fc; border: 1px solid #e4e7ec; border-radius: 8px; padding: 12px 14px; }
    td.card.plain { background: #fff; }
    .label {
        font-size: 8px; font-weight: bold; letter-spacing: 1.6px; text-transform: uppercase;
        color: #667085; margin-bottom: 6px;
    }
    .strong { font-size: 12.5px; font-weight: bold; color: #00497a; line-height: 1.35; }
    .muted { color: #667085; }
    .small { font-size: 9.5px; }
    table.kv { width: 100%; }
    table.kv td { padding: 2px 0; font-size: 9.5px; vertical-align: top; }
    table.kv td.k { color: #667085; padding-right: 10px; white-space: nowrap; }
    table.kv td.v { text-align: right; font-weight: bold; color: #1d2939; }

    /* ---- items & tables ---------------------------------------------------- */
    .section { font-size: 8px; font-weight: bold; letter-spacing: 1.6px; text-transform: uppercase; color: #00497a; margin: 15px 0 6px; border-left: 3px solid #e36612; padding-left: 7px; }
    table.items { width: 100%; }
    table.items th {
        background: #00497a; color: #fff; padding: 9px 12px; text-align: left;
        font-size: 8.5px; font-weight: bold; letter-spacing: 1.2px; text-transform: uppercase;
    }
    table.items th.r, table.items td.r { text-align: right; }
    table.items td { padding: 10px 12px; border-bottom: 1px solid #e4e7ec; vertical-align: top; font-size: 10.5px; }
    table.items td .sub { font-size: 9px; color: #667085; margin-top: 2px; }
    table.items td.amt { font-weight: bold; white-space: nowrap; }

    table.light th { background: #f2f4f7; color: #475467; padding: 7px 12px; text-align: left; font-size: 8.5px; letter-spacing: 1px; text-transform: uppercase; }
    table.light th.r, table.light td.r { text-align: right; }
    table.light td { padding: 8px 12px; border-bottom: 1px solid #eef0f4; font-size: 10px; }
    table.light { width: 100%; border: 1px solid #e4e7ec; }

    /* ---- totals ---------------------------------------------------------------- */
    table.totals { width: 100%; }
    table.totals td { padding: 5px 12px; font-size: 10.5px; }
    table.totals td.k { color: #667085; }
    table.totals td.v { text-align: right; font-weight: bold; white-space: nowrap; }
    table.totals tr.sep td { border-top: 1px solid #e4e7ec; padding-top: 8px; }
    table.totals tr.grand td {
        background: #00497a; color: #fff; font-size: 13px; font-weight: bold; padding: 10px 12px;
    }
    table.totals tr.grand td.k { color: #bcdcf1; font-size: 9.5px; letter-spacing: 1.2px; text-transform: uppercase; }
    .good { color: #067647; }
    .bad { color: #b42318; }

    .words { background: #eaf4fb; border-left: 3px solid #e36612; padding: 10px 14px; }
    .words .w { font-size: 11.5px; font-weight: bold; color: #00497a; line-height: 1.4; }

    .stamp {
        display: inline-block; margin-top: 16px; padding: 4px 20px; border: 3px solid #067647; border-radius: 7px;
        color: #067647; font-size: 24px; font-weight: bold; letter-spacing: 5px;
        -webkit-transform: rotate(-9deg); transform: rotate(-9deg);
    }

    .stamp.long { font-size: 16px; letter-spacing: 3px; padding: 5px 16px; }

    .note { font-size: 9.5px; line-height: 1.6; color: #475467; }
    .note b { color: #1d2939; }

    /* ---- signature + footer ---------------------------------------------------- */
    table.sign { width: 100%; margin-top: 18px; page-break-inside: avoid; }
    table.sign td { vertical-align: bottom; }
    .sig-img { max-height: 46px; max-width: 170px; }
    .sig-line { border-top: 1px solid #98a2b3; padding-top: 5px; width: 190px; margin-left: auto; text-align: center; }
    .sig-name { font-size: 10.5px; font-weight: bold; color: #00497a; }
    .thanks { font-size: 11px; font-weight: bold; color: #00497a; }

    /* Footer + brand stripe: pinned to the bottom of every PDF page; flows normally on screen. */
    .foot { margin: 14px 44px 0; border-top: 1px solid #e4e7ec; padding: 9px 0 13px; text-align: center; font-size: 8.5px; color: #98a2b3; line-height: 1.6; }
    @if ($pdf)
    .pagefoot { position: fixed; left: 0; right: 0; bottom: 0; }
    .foot { margin-top: 0; }
    .inner { padding-bottom: 84px; }
    @endif

    @if (! $pdf)
    /* ---- on-screen only: page frame, toolbar, phones --------------------------- */
    html { background: #eef1f6; }
    body { padding: 0 12px 44px; }
    .toolbar { max-width: 794px; margin: 0 auto; padding: 16px 0 14px; display: flex; gap: 8px; justify-content: flex-end; flex-wrap: wrap; }
    .toolbar .grow { flex: 1; }
    .toolbar a, .toolbar button {
        display: inline-block; padding: 9px 16px; font: 600 13px/1.2 'Segoe UI', Arial, sans-serif; border-radius: 8px; cursor: pointer;
        text-decoration: none; border: 1px solid #c7cdd9; background: #fff; color: #1d2939;
    }
    .toolbar a.primary, .toolbar button.primary { background: #00497a; border-color: #00497a; color: #fff; }
    .toolbar a.wa { background: #12a150; border-color: #12a150; color: #fff; }
    .sheet { max-width: 794px; margin: 0 auto; border-radius: 12px; overflow: hidden; box-shadow: 0 12px 40px rgba(15, 27, 77, .14); }

    @media (max-width: 760px) {
        body { padding: 0 0 30px; }
        .toolbar { padding: 12px; }
        .sheet { border-radius: 0; }
        .inner { padding: 20px 16px 20px; }
        .foot { margin: 14px 16px 0; }
        table.lh > tbody > tr > td, table.cols > tbody > tr > td { display: block; width: 100% !important; }
        td.lh-logo { padding: 0 0 12px; }
        td.lh-org { padding-left: 0; border-left: 0; }
        td.spacer { display: none !important; }
        .doc-title, .doc-no, .doc-pill { text-align: left; }
        .doc-title { font-size: 22px; margin-top: 14px; }
        td.card, table.cols > tbody > tr > td > .words { box-sizing: border-box; margin-bottom: 10px; }
        table.cols { table-layout: fixed; }
        .sig-line { margin-left: 0; }
        .stamp { margin-bottom: 24px; }
        table.sign > tbody > tr > td { display: block; width: 100% !important; text-align: left !important; }
    }
    @media print {
        html, body { background: #fff; padding: 0; }
        .toolbar { display: none; }
        .sheet { box-shadow: none; border-radius: 0; max-width: none; }
    }
    @endif
</style>
