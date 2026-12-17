<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Statement of Comparison of Budget and Actual Amounts (SCBAA) — one fiscal year, by RECEIPTS and
// PAYMENTS, with Original Budget / Final Budget / Actual Amounts (comparable basis) / Difference.
// Actuals are read from every POSTED JEV in fims.general_ledger; the budget columns come from
// fims.budget_line_items (Payments) and fims.fund_tracking SARO/NCA (subsidy) — see ScbaaService.php.
// Read-only. Served via GET /scbaa.
$_sb_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_sb_api = preg_match('~/api$~', $_sb_api) ? $_sb_api : $_sb_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
/* ── Print layout: match NHA's official signed SCBAA form ─────────────────── */
@media print {
    #sb-root .no-print { display: none !important; }
    #sb-root .nha-fs-print-only { display: block !important; }
    #sb-root .nha-tbl-scroll, #sb-root .nha-table-wrap { overflow: visible !important; box-shadow: none !important; border: 0 !important; }

    /* Full bordered grid, plain (no fill) header — like the printed statement */
    #sb-root .fims-report-table { border-collapse: collapse !important; width: 100%; font-size: 11px; }
    #sb-root .fims-report-table th,
    #sb-root .fims-report-table td { border: 1px solid #000 !important; padding: 2px 8px !important; background: #fff !important; color: #000 !important; }
    #sb-root .fims-report-table thead th { text-align: center; font-weight: 700; vertical-align: middle; }
    #sb-root .sb-amt { text-align: right; white-space: nowrap; }
    #sb-root .sb-section-cell { font-weight: 700; }
    #sb-root tr.sb-total td, #sb-root tr.sb-net td { font-weight: 700; }

    /* Signatory block */
    #sb-root .sb-sign { margin-top: 26px; width: 100%; border-collapse: collapse; font-size: 11px; page-break-inside: avoid; }
    #sb-root .sb-sign td { vertical-align: bottom; padding: 4px 16px; text-align: center; }
    #sb-root .sb-sign .sb-sign-label { text-align: left; padding-top: 10px; }
    #sb-root .sb-sign .sb-sign-name { font-weight: 700; text-transform: uppercase; }
    #sb-root .sb-footnote { display: block !important; font-size: 10px; margin-top: 6px; }
}
/* On screen the signatory/letterhead blocks stay hidden (nha-fs-print-only). */
#sb-root .sb-sign td { vertical-align: bottom; }
</style>

<div id="sb-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Statement of Comparison of Budget and Actual Amount</h1>
            <p class="app-page-subtitle">Compares the approved budget against actual receipts and payments for the selected fiscal year.
                Actual payments are the checks issued, classified by the expense object of the voucher each check paid; actual
                receipts come from the General Ledger. The budget columns are read from the approved budget line items (Payments)
                and SARO/NCA fund releases (Assistance and Subsidy). Lines with no budget source print a dash and are counted as
                zero in the totals.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="sb-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- Format menu of the Print / Export button -->
    <div id="sb-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="print"><strong>Print / PDF</strong><small>Open the printable statement</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Download (.xlsx)</small></button>
    </div>

    <!-- Error banner -->
    <div id="sb-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="sb-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="sb-filter-fy">Fiscal Year</label>
                <select id="sb-filter-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="sb-filter-book">Book</label>
                <select id="sb-filter-book" class="nha-filter-select">
                    <option value="">All Books (Consolidated)</option>
                </select>
            </div>
        </div>
        <button id="sb-print" type="button" class="nha-btn-hdr" title="Print or export the statement" style="white-space:nowrap;">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
            Print / Export
        </button>
        <button id="sb-clear" type="button" class="nha-btn-hdr nha-btn-outline" title="Reset filters" style="white-space:nowrap;">Clear</button>
    </div>

    <!-- ── REPORT LETTERHEAD (shown only on print) ────────── -->
    <div class="nha-fs-lh nha-fs-print-only" style="display:none;">
        <table><tr>
            <td class="nha-fs-lh-l">
                <img src="/_shared/images/letterhead/nha-logo.png" alt="NHA" class="nha-fs-lh-logo">
            </td>
            <td class="nha-fs-title nha-fs-lh-c">
                <div>NATIONAL HOUSING AUTHORITY</div>
                <div>STATEMENT OF COMPARISON OF BUDGET AND ACTUAL AMOUNT</div>
                <div id="sb-title-book">CONSOLIDATED</div>
                <div class="nha-fs-title-sub"><span id="sb-report-date">—</span></div>
            </td>
            <td class="nha-fs-lh-r">
                <img src="/_shared/images/letterhead/pambansang-pabahay.png" alt="Pambansang Pabahay" class="nha-fs-lh-seal">
                <img src="/_shared/images/letterhead/bagong-pilipinas.png" alt="Bagong Pilipinas" class="nha-fs-lh-seal">
            </td>
        </tr></table>
    </div>

    <!-- ── TABLE ──────────────────────────────────────────── -->
    <div class="nha-table-wrap fims-report-table-wrap">
        <div class="nha-tbl-scroll fims-report-table-scroll">
            <table class="nha-tbl fims-report-table">
                <thead id="sb-thead">
                    <tr>
                        <th rowspan="2" style="vertical-align:bottom;"></th>
                        <th colspan="2" class="text-center">Budgeted Amounts <sup>a/</sup></th>
                        <th rowspan="2" class="text-end" style="vertical-align:bottom;">Actual Amounts on Comparable Basis</th>
                        <th rowspan="2" class="text-end" style="vertical-align:bottom;">Difference Final Budget and Actual</th>
                    </tr>
                    <tr>
                        <th class="text-end">Original</th>
                        <th class="text-end">Final</th>
                    </tr>
                </thead>
                <tbody id="sb-tbody">
                    <tr><td colspan="5"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- footnote (a/) — shown on screen when a no-budget line exists; always on print -->
    <div id="sb-footnote" class="sb-footnote nha-fs-note" style="display:none; margin-top:8px; font-size:12px; color:#555;">
        <span><strong>a/</strong> Budgeted amounts are per the DBM-approved Corporate Operating Budget (COB).</span>
        <span id="sb-footnote-nobudget" style="display:none;"><br><em>&mdash;</em> No budget source exists in the system for this line (own-income receipts are not budgeted as line items); it is treated as zero in the totals.</span>
    </div>

    <!-- ── CERTIFICATION / SIGNATORIES (shown only on print) ─ -->
    <div class="nha-fs-print-only" style="display:none;">
        <table class="sb-sign">
            <tr>
                <td class="sb-sign-label" colspan="2">Certified Correct:</td>
                <td class="sb-sign-label">Recommending Approval:</td>
            </tr>
            <tr id="sb-sign-row-1" style="height:48px;">
                <!-- filled by sb_renderSignatories(): Hugo | Ortiz | Diolola -->
            </tr>
            <tr>
                <td></td>
                <td class="sb-sign-label" style="text-align:center;">Approved by:</td>
                <td></td>
            </tr>
            <tr id="sb-sign-row-2" style="height:48px;">
                <!-- filled by sb_renderSignatories(): (blank) | Tai | (blank) -->
            </tr>
        </table>
    </div>

</div><!-- /#sb-root -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   STATEMENT OF COMPARISON OF BUDGET AND ACTUAL AMOUNT   prefix: sb_
═══════════════════════════════════════════════════════════════ */

const SB_BASE     = <?= json_encode($_sb_api) ?>;
const SB_API      = SB_BASE + '/scbaa';
const SB_FY_API   = SB_BASE + '/fiscal_year/all';
const SB_BOOK_API = SB_BASE + '/books/all';

let sb_books = [];
let sb_lastData = null;

/* Signatories printed on the official SCBAA form (edit here to change names/titles). */
const SB_SIGNATORIES = {
    certified: [
        { name: 'CRISALYN T. HUGO', title1: 'Officer-In-Charge',  title2: 'Accounting Department' },
        { name: 'MARTHA D. ORTIZ',  title1: 'Department Manager', title2: 'Financial Management Department' },
    ],
    recommending: { name: 'LORNA S. DIOLOLA', title1: 'Group Manager, Financial Services Group', title2: '' },
    approved:     { name: 'JOEBEN A. TAI',    title1: 'General Manager',                           title2: '' },
};

const $sb = id => document.getElementById(id);

/* Build a signature cell: blank line to sign over, bold name, then title line(s). */
function sb_sigCell(s) {
    if (!s) return '<td></td>';
    const t2 = s.title2 ? `<div>${s.title2}</div>` : '';
    return `<td><div class="sb-sign-name" style="border-top:1px solid #000; padding-top:3px;">${s.name}</div><div>${s.title1}</div>${t2}</td>`;
}

function sb_renderSignatories() {
    const c = SB_SIGNATORIES;
    $sb('sb-sign-row-1').innerHTML = sb_sigCell(c.certified[0]) + sb_sigCell(c.certified[1]) + sb_sigCell(c.recommending);
    $sb('sb-sign-row-2').innerHTML = '<td></td>' + sb_sigCell(c.approved) + '<td></td>';
}

function sb_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

/* Accounting format: 1,234.56 ; negatives in parentheses; null/blank budget → '' */
function sb_fmt(v, blankIfNull = false) {
    if (v === null || v === undefined || (blankIfNull && v === '')) return '';
    const n = Number(v);
    if (!isFinite(n)) return '';
    if (n === 0) return '-';
    const s = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? '(' + s + ')' : s;
}

async function sb_boot() {
    sb_renderSignatories();
    await Promise.all([sb_loadFiscalYears(), sb_loadBooks()]);
    sb_bindEvents();
    sb_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', sb_boot);
else sb_boot();

function sb_bindEvents() {
    $sb('sb-filter-fy').addEventListener('change', sb_load);
    $sb('sb-filter-book').addEventListener('change', sb_load);
    $sb('sb-refresh').addEventListener('click', sb_load);
    $sb('sb-clear').addEventListener('click', () => {
        const fy = $sb('sb-filter-fy');
        const cur = String(new Date().getFullYear());
        if ([...fy.options].some(o => o.value === cur)) fy.value = cur;
        else if (fy.options.length) fy.selectedIndex = 0;
        $sb('sb-filter-book').value = '';
        sb_load();
    });

    // Print / Export popup menu
    const menu = $sb('sb-export-menu');
    $sb('sb-print').addEventListener('click', (e) => {
        e.stopPropagation();
        if (menu.style.display === 'block') { menu.style.display = 'none'; return; }
        // Show first so offsetWidth is measurable, THEN right-align the menu under the button.
        menu.style.visibility = 'hidden';
        menu.style.display = 'block';
        const r = e.currentTarget.getBoundingClientRect();
        menu.style.top  = (r.bottom + 4) + 'px';
        menu.style.left = Math.max(8, Math.min(r.right - menu.offsetWidth, window.innerWidth - menu.offsetWidth - 8)) + 'px';
        menu.style.visibility = 'visible';
    });
    document.addEventListener('click', () => { menu.style.display = 'none'; });
    menu.querySelectorAll('.nha-pop-item').forEach(btn => {
        btn.addEventListener('click', () => {
            menu.style.display = 'none';
            if (btn.dataset.format === 'print') sb_printDocument();
            else sb_exportExcel();
        });
    });
}

async function sb_loadFiscalYears() {
    const sel = $sb('sb-filter-fy');
    const cur = new Date().getFullYear();
    try {
        const res = await sb_authFetch(SB_FY_API);
        const json = await res.json();
        const years = (json.data || json || []).map(r => r.fiscal_yr ?? r.year ?? r).filter(Boolean).map(Number);
        years.push(cur); // always offer the current year
        const uniq = [...new Set(years)].sort((a, b) => b - a);
        sel.innerHTML = uniq.map(y => `<option value="${y}">${y}</option>`).join('');
    } catch (e) {
        sel.innerHTML = `<option value="${cur}">${cur}</option>`;
    }
    sel.value = String(cur); // default to the current year
}

async function sb_loadBooks() {
    const sel = $sb('sb-filter-book');
    try {
        const res = await sb_authFetch(SB_BOOK_API);
        const json = await res.json();
        sb_books = json.data || json || [];
        sel.innerHTML = '<option value="">All Books (Consolidated)</option>' +
            sb_books.map(b => `<option value="${b.book_id}">${b.name}</option>`).join('');
    } catch (e) { /* keep default */ }
}

async function sb_load() {
    sb_hideError();
    const fy = $sb('sb-filter-fy').value;
    const bookId = $sb('sb-filter-book').value;
    $sb('sb-tbody').innerHTML = '<tr><td colspan="5"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';

    const qs = new URLSearchParams();
    if (fy) qs.set('fiscal_yr', fy);
    if (bookId) qs.set('book_id', bookId);

    try {
        const res = await sb_authFetch(SB_API + '?' + qs.toString());
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Request failed');
        sb_lastData = json.data;
        sb_render(json.data);
    } catch (e) {
        sb_showError(e.message || 'Failed to load the statement.');
        $sb('sb-tbody').innerHTML = '';
    }
}

function sb_render(data) {
    const rows = data.rows || [];
    const dash = '<span title="No budget source">&mdash;</span>';
    const amtCells = (r) => {
        const orig = r.no_budget ? dash : sb_fmt(r.original);
        const fin  = r.no_budget ? dash : sb_fmt(r.final);
        return `<td class="sb-amt text-end">${orig}</td>`
             + `<td class="sb-amt text-end">${fin}</td>`
             + `<td class="sb-amt text-end">${sb_fmt(r.actual)}</td>`
             + `<td class="sb-amt text-end">${sb_fmt(r.difference)}</td>`;
    };
    const html = rows.map(r => {
        if (r.kind === 'section') {
            // 5 separate cells (not colspan) so the printed grid's vertical lines stay continuous
            return `<tr class="sb-section"><td class="sb-section-cell"><strong>${r.label}</strong></td><td></td><td></td><td></td><td></td></tr>`;
        }
        if (r.kind === 'line') {
            return `<tr><td style="padding-left:24px;">${r.label}</td>${amtCells(r)}</tr>`;
        }
        if (r.kind === 'total') {
            return `<tr class="sb-total fims-rt-subtotal" style="font-weight:700; border-top:1px solid #999;"><td style="padding-left:40px;">${r.label}</td>${amtCells(r)}</tr>`;
        }
        if (r.kind === 'net') {
            return `<tr class="sb-net fims-rt-grand" style="font-weight:700; border-top:2px solid #333; border-bottom:2px double #333;"><td>${r.label}</td>${amtCells(r)}</tr>`;
        }
        return '';
    }).join('');

    $sb('sb-tbody').innerHTML = html || '<tr><td colspan="5" class="text-center" style="padding:20px; color:#999;">No data for this period.</td></tr>';
    // Footnote: the "a/" COB note always prints; the em-dash note only when a no-budget line exists.
    $sb('sb-footnote').style.display = 'block';
    $sb('sb-footnote-nobudget').style.display = data.has_no_budget ? 'inline' : 'none';

    // Print header context
    const bookSel = $sb('sb-filter-book');
    const bookName = bookSel.value ? (bookSel.options[bookSel.selectedIndex].text || '') : 'CONSOLIDATED';
    $sb('sb-title-book').textContent = bookName.toUpperCase();
    $sb('sb-report-date').textContent = 'For the Year Ended December 31, ' + (data.fiscal_yr || '');
}

function sb_showError(msg) { $sb('sb-error-msg').textContent = msg; $sb('sb-error').style.display = 'flex'; }
function sb_hideError() { $sb('sb-error').style.display = 'none'; }

/* ── Print / PDF: render a self-contained document in a hidden iframe and print it, so the
      app shell (sidebar, header) never appears and the layout always matches the official form. ── */
function sb_rowsPrintHTML(d) {
    const dash = '&mdash;';
    const amt = (r) => {
        const o = r.no_budget ? dash : sb_fmt(r.original);
        const f = r.no_budget ? dash : sb_fmt(r.final);
        return `<td class="n">${o}</td><td class="n">${f}</td><td class="n">${sb_fmt(r.actual)}</td><td class="n">${sb_fmt(r.difference)}</td>`;
    };
    return (d.rows || []).map(r => {
        if (r.kind === 'section') return `<tr class="sec"><td>${r.label}</td><td></td><td></td><td></td><td></td></tr>`;
        if (r.kind === 'line')    return `<tr><td class="ind">${r.label}</td>${amt(r)}</tr>`;
        if (r.kind === 'total')   return `<tr class="tot"><td class="ind2">${r.label}</td>${amt(r)}</tr>`;
        if (r.kind === 'net')     return `<tr class="net"><td>${r.label}</td>${amt(r)}</tr>`;
        return '';
    }).join('');
}

function sb_signPrintHTML() {
    const S = SB_SIGNATORIES;
    const cell = (s) => s ? `<td><div class="sn">${s.name}</div><div>${s.title1}</div>${s.title2 ? `<div>${s.title2}</div>` : ''}</td>` : '<td></td>';
    return `<table class="sign">
        <tr><td colspan="2" class="lbl">Certified Correct:</td><td class="lbl">Recommending Approval:</td></tr>
        <tr class="sp">${cell(S.certified[0])}${cell(S.certified[1])}${cell(S.recommending)}</tr>
        <tr><td></td><td class="lbl" style="text-align:center">Approved by:</td><td></td></tr>
        <tr class="sp"><td></td>${cell(S.approved)}<td></td></tr>
    </table>`;
}

function sb_buildPrintHTML(d) {
    const bookSel  = $sb('sb-filter-book');
    const bookName = bookSel.value ? (bookSel.options[bookSel.selectedIndex].text || '') : 'CONSOLIDATED';
    const noBudget = d.has_no_budget
        ? '<br><span>&mdash; No budget source exists in the system for this line (own-income receipts are not budgeted as line items); it is treated as zero in the totals.</span>'
        : '';
    return `<!doctype html><html><head><meta charset="utf-8"><title>SCBAA ${d.fiscal_yr || ''}</title>
    <style>
        @page { size: landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color:#000; font-size:11px; margin:0; }
        .lh { display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; }
        .lh .c { text-align:center; flex:1; line-height:1.35; padding:0 10px; }
        .lh .c .t1 { font-weight:700; }
        .lh > img { height:54px; }
        .lh .seals img { height:46px; margin-left:4px; }
        table.t { border-collapse:collapse; width:100%; }
        table.t th, table.t td { border:1px solid #000; padding:2px 8px; vertical-align:middle; }
        table.t thead th { text-align:center; font-weight:700; }
        table.t td.n { text-align:right; white-space:nowrap; }
        td.ind { padding-left:22px; }
        td.ind2 { padding-left:36px; }
        tr.sec td, tr.tot td, tr.net td { font-weight:700; }
        .fn { margin-top:6px; font-size:9px; color:#333; }
        table.sign { width:100%; margin-top:28px; border-collapse:collapse; page-break-inside:avoid; }
        table.sign td { text-align:center; vertical-align:bottom; padding:4px 16px; }
        table.sign td.lbl { text-align:left; padding-top:8px; }
        table.sign tr.sp td { height:48px; }
        table.sign .sn { font-weight:700; border-top:1px solid #000; padding-top:3px; }
    </style></head><body>
    <div class="lh">
        <img src="/_shared/images/letterhead/nha-logo.png" alt="">
        <div class="c">
            <div class="t1">NATIONAL HOUSING AUTHORITY</div>
            <div class="t1">STATEMENT OF COMPARISON OF BUDGET AND ACTUAL AMOUNT</div>
            <div>${bookName.toUpperCase()}</div>
            <div>For the Year Ended December 31, ${d.fiscal_yr || ''}</div>
        </div>
        <div class="seals"><img src="/_shared/images/letterhead/pambansang-pabahay.png" alt=""><img src="/_shared/images/letterhead/bagong-pilipinas.png" alt=""></div>
    </div>
    <table class="t">
        <thead>
            <tr><th rowspan="2"></th><th colspan="2">BUDGETED AMOUNTS <sup>a/</sup></th><th rowspan="2">ACTUAL AMOUNTS ON COMPARABLE BASIS</th><th rowspan="2">DIFFERENCE FINAL BUDGET AND ACTUAL</th></tr>
            <tr><th>ORIGINAL</th><th>FINAL</th></tr>
        </thead>
        <tbody>${sb_rowsPrintHTML(d)}</tbody>
    </table>
    <div class="fn"><strong>a/</strong> Budgeted amounts are per the DBM-approved Corporate Operating Budget (COB).${noBudget}</div>
    ${sb_signPrintHTML()}
    </body></html>`;
}

function sb_printDocument() {
    if (!sb_lastData) { window.print(); return; }
    const old = document.getElementById('sb-print-frame');
    if (old) old.remove();
    const f = document.createElement('iframe');
    f.id = 'sb-print-frame';
    f.setAttribute('aria-hidden', 'true');
    f.style.cssText = 'position:fixed; right:0; bottom:0; width:0; height:0; border:0; visibility:hidden;';
    document.body.appendChild(f);
    const doc = f.contentWindow.document;
    doc.open();
    doc.write(sb_buildPrintHTML(sb_lastData));
    doc.close();

    const go = () => { try { f.contentWindow.focus(); f.contentWindow.print(); } catch (e) { /* ignore */ } };
    const imgs = [...doc.images];
    let pending = imgs.filter(i => !i.complete).length;
    if (!pending) { setTimeout(go, 150); return; }
    imgs.forEach(i => { if (!i.complete) i.onload = i.onerror = () => { if (--pending <= 0) setTimeout(go, 100); }; });
    setTimeout(go, 1500); // safety fallback if an image never resolves
}

/* ── Excel export (client-side, ExcelJS) — matches the official signed SCBAA form ── */
async function sb_exportExcel() {
    if (!sb_lastData || typeof ExcelJS === 'undefined') { window.print(); return; }
    const d = sb_lastData;
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('SCBAA');
    ws.columns = [{ width: 42 }, { width: 20 }, { width: 20 }, { width: 22 }, { width: 22 }];

    const bookSel  = $sb('sb-filter-book');
    const bookName = bookSel.value ? bookSel.options[bookSel.selectedIndex].text : 'Consolidated';
    const numFmt   = '#,##0.00;(#,##0.00)';
    const thin     = { style: 'thin', color: { argb: 'FF000000' } };
    const boxAll   = { top: thin, left: thin, bottom: thin, right: thin };
    const C = (a, n) => a + n; // column letter + row number helper

    // ── Letterhead (merged, centered) ──
    const centerTitle = (t, bold = true) => {
        const row = ws.addRow([t]);
        ws.mergeCells(`A${row.number}:E${row.number}`);
        row.getCell(1).alignment = { horizontal: 'center' };
        row.getCell(1).font = { bold, size: 11 };
        return row;
    };
    centerTitle('NATIONAL HOUSING AUTHORITY');
    centerTitle('STATEMENT OF COMPARISON OF BUDGET AND ACTUAL AMOUNT');
    if (bookName !== 'Consolidated') centerTitle(bookName.toUpperCase(), false);
    centerTitle('FOR THE YEAR ENDED DECEMBER 31, ' + (d.fiscal_yr || ''), false);
    ws.addRow([]);

    // ── Header (two rows, merged like the form) ──
    const h1 = ws.addRow(['', 'BUDGETED AMOUNTS  a/', '', 'ACTUAL AMOUNTS ON COMPARABLE BASIS', 'DIFFERENCE FINAL BUDGET AND ACTUAL']);
    const h2 = ws.addRow(['', 'ORIGINAL', 'FINAL', '', '']);
    const r1 = h1.number, r2 = h2.number;
    ws.mergeCells(`A${r1}:A${r2}`);
    ws.mergeCells(`B${r1}:C${r1}`);
    ws.mergeCells(`D${r1}:D${r2}`);
    ws.mergeCells(`E${r1}:E${r2}`);
    [h1, h2].forEach(h => h.eachCell(c => {
        c.font = { bold: true, size: 10 };
        c.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
    }));

    // ── Data rows ──
    const firstDataRow = r2 + 1;
    (d.rows || []).forEach(r => {
        if (r.kind === 'section') {
            const row = ws.addRow([r.label, '', '', '', '']);
            row.getCell(1).font = { bold: true };
            return;
        }
        const orig = r.no_budget ? '—' : (r.original ?? 0);
        const fin  = r.no_budget ? '—' : (r.final ?? 0);
        const indent = (r.kind === 'line') ? '    ' : (r.kind === 'total' ? '      ' : '');
        const row = ws.addRow([indent + r.label, orig, fin, r.actual ?? 0, r.difference ?? 0]);
        [2, 3, 4, 5].forEach(c => {
            const cell = row.getCell(c);
            if (typeof cell.value === 'number') cell.numFmt = numFmt;
            cell.alignment = { horizontal: 'right' };
        });
        if (r.kind === 'total' || r.kind === 'net') row.font = { bold: true };
    });
    const lastDataRow = ws.lastRow.number;

    // ── Borders over the whole table (header + data) ──
    for (let r = r1; r <= lastDataRow; r++) {
        for (let c = 1; c <= 5; c++) ws.getCell(r, c).border = boxAll;
    }

    // ── Footnote ──
    ws.addRow([]);
    const fn = ws.addRow(['a/ Budgeted amounts are per the DBM-approved Corporate Operating Budget (COB).']);
    ws.mergeCells(`A${fn.number}:E${fn.number}`);
    fn.getCell(1).font = { italic: true, size: 9 };

    // ── Signatories ──
    ws.addRow([]); ws.addRow([]);
    const S = SB_SIGNATORIES;
    const sigLabel = ws.addRow(['Certified Correct:', '', '', 'Recommending Approval:', '']);
    sigLabel.getCell(1).font = sigLabel.getCell(4).font = { bold: false };
    ws.addRow([]); ws.addRow([]); // space to sign
    const names = ws.addRow([S.certified[0].name, '', S.certified[1].name, S.recommending.name, '']);
    names.eachCell(c => { c.font = { bold: true }; c.alignment = { horizontal: 'center' }; });
    const t1 = ws.addRow([S.certified[0].title1, '', S.certified[1].title1, S.recommending.title1, '']);
    const t2 = ws.addRow([S.certified[0].title2, '', S.certified[1].title2, '', '']);
    [t1, t2].forEach(row => row.eachCell(c => c.alignment = { horizontal: 'center' }));

    ws.addRow([]); ws.addRow([]);
    const apLabel = ws.addRow(['', '', 'Approved by:', '', '']);
    apLabel.getCell(3).alignment = { horizontal: 'center' };
    ws.addRow([]); ws.addRow([]);
    const apName = ws.addRow(['', '', S.approved.name, '', '']);
    apName.getCell(3).font = { bold: true };
    apName.getCell(3).alignment = { horizontal: 'center' };
    const apTitle = ws.addRow(['', '', S.approved.title1, '', '']);
    apTitle.getCell(3).alignment = { horizontal: 'center' };

    const buf = await wb.xlsx.writeBuffer();
    const blob = new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `SCBAA_${bookName.replace(/\s+/g, '_')}_${d.fiscal_yr || ''}.xlsx`;
    a.click();
    URL.revokeObjectURL(a.href);
}
</script>
