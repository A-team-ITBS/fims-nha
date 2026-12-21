<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Status of Payment on Contracts — per-contractor billing tracker (Mobilization + progress billings),
// contract balance / advance-payment balance. The "contract" is a fims.statement_work_accomplishments
// (SWA) record; contractor/project/cost figures are read live via its RFA (see StatusOfPaymentService.php,
// which reuses InfraIarService). Billing figures are read live from fims.disbursement_vouchers and its
// deduction/ATC lines. Read-only. Served via GET /StatusOfPaymentPage.
$_sp_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_sp_api = preg_match('~/api$~', $_sp_api) ? $_sp_api : $_sp_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
@media print {
    #sp-root .no-print { display: none !important; }
    #sp-root .nha-fs-print-only { display: block !important; }
    #sp-root .nha-tbl-scroll, #sp-root .nha-table-wrap { overflow: visible !important; box-shadow: none !important; border: 0 !important; }
    #sp-root .fims-report-table { border-collapse: collapse !important; width: 100%; font-size: 10px; }
    #sp-root .fims-report-table th,
    #sp-root .fims-report-table td { border: 1px solid #000 !important; padding: 2px 6px !important; background: #fff !important; color: #000 !important; }
    #sp-root .fims-report-table thead th { text-align: center; font-weight: 700; vertical-align: middle; }
    #sp-root .sp-amt { text-align: right; white-space: nowrap; }
    #sp-root tr.sp-total td { font-weight: 700; }
}
#sp-root .sp-amt { text-align: right; white-space: nowrap; }
#sp-root .fims-report-table td.sp-code { white-space: nowrap; }
#sp-root .fims-report-table .sp-project { max-width: 220px; white-space: normal; }
#sp-root .sp-summary { display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 12px; }
#sp-root .sp-summary-box { border: 1px solid #ccc; border-radius: 6px; padding: 8px 14px; min-width: 120px; }
#sp-root .sp-summary-box .label { font-size: 11px; color: #666; text-transform: uppercase; }
#sp-root .sp-summary-box .value { font-size: 16px; font-weight: 700; }
#sp-root .sp-section-title { font-weight: 700; margin: 18px 0 6px; font-size: 13px; }
#sp-root table.sp-info-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
#sp-root table.sp-info-table th, #sp-root table.sp-info-table td { border: 1px solid #ddd; padding: 4px 8px; font-size: 12px; }
#sp-root table.sp-info-table th { background: #f3f3f3; text-align: left; }
</style>

<div id="sp-root" class="nha-root nha-fs">

    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17V7m0 10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2h2a2 2 0 012 2m0 10a2 2 0 002 2h2a2 2 0 002-2M9 7a2 2 0 012-2h2a2 2 0 012 2m0 10V7m0 10a2 2 0 002 2h2a2 2 0 002-2V7a2 2 0 00-2-2h-2a2 2 0 00-2 2"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Status of Payment on Contracts</h1>
            <p class="app-page-subtitle">Per-contract billing tracker — Mobilization and progress billings with JEV#/DV#/Check#, gross, retention,
                recoupment, withholding tax (2% EWT / 5% VAT), and net payment; plus contract/advance-payment balances.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="sp-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <div id="sp-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="sp-error-msg">Failed to load data.</span>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group" style="min-width:320px;">
                <label class="nha-filter-label" for="sp-filter-contract">Contract</label>
                <select id="sp-filter-contract" class="nha-filter-select"></select>
            </div>
        </div>
        <button id="sp-print" type="button" class="nha-btn-hdr" title="Print or export the report" style="white-space:nowrap;">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
            Print / Export
        </button>
    </div>

    <!-- Format menu of the Print / Export button -->
    <div id="sp-export-menu" role="menu" class="nha-pop no-print" style="display:none;">
        <button type="button" role="menuitem" class="nha-pop-item" data-format="print"><strong>Print / PDF</strong><small>Open the printable statement</small></button>
        <button type="button" role="menuitem" class="nha-pop-item" data-format="xlsx"><strong>Excel</strong><small>Download (.xlsx)</small></button>
    </div>

    <div id="sp-empty" class="nha-fs-note" style="display:none; padding:24px; text-align:center; color:#888;">No contract selected, or the contract has no data yet.</div>

    <div id="sp-content" style="display:none;">

        <!-- ── LETTERHEAD (print only) ─────────────────────── -->
        <div class="nha-fs-lh nha-fs-print-only" style="display:none;">
            <table><tr>
                <td class="nha-fs-lh-l"><img src="/_shared/images/letterhead/nha-logo.png" alt="NHA" class="nha-fs-lh-logo"></td>
                <td class="nha-fs-title nha-fs-lh-c">
                    <div>NATIONAL HOUSING AUTHORITY</div>
                    <div>STATUS OF PAYMENT ON CONTRACTS</div>
                    <div id="sp-title-project">&mdash;</div>
                </td>
                <td class="nha-fs-lh-r">
                    <img src="/_shared/images/letterhead/pambansang-pabahay.png" alt="" class="nha-fs-lh-seal">
                    <img src="/_shared/images/letterhead/bagong-pilipinas.png" alt="" class="nha-fs-lh-seal">
                </td>
            </tr></table>
        </div>

        <!-- ── SUMMARY BOX ──────────────────────────────────── -->
        <div class="sp-summary">
            <div class="sp-summary-box"><div class="label">Gross</div><div class="value" id="sp-sum-gross">&mdash;</div></div>
            <div class="sp-summary-box"><div class="label">Retention</div><div class="value" id="sp-sum-retention">&mdash;</div></div>
            <div class="sp-summary-box"><div class="label">Balance of Contract Cost</div><div class="value" id="sp-sum-balance">&mdash;</div></div>
            <div class="sp-summary-box"><div class="label">Net</div><div class="value" id="sp-sum-net">&mdash;</div></div>
            <div class="sp-summary-box"><div class="label">Advance Balance</div><div class="value" id="sp-sum-advance">&mdash;</div></div>
            <div class="sp-summary-box"><div class="label">% Accomplishment</div><div class="value" id="sp-sum-percent">&mdash;</div></div>
        </div>

        <!-- ── MAIN TABLE ───────────────────────────────────── -->
        <div class="nha-table-wrap fims-report-table-wrap">
            <div class="nha-tbl-scroll fims-report-table-scroll">
                <table class="nha-tbl fims-report-table">
                    <thead>
                        <tr>
                            <th rowspan="2" style="vertical-align:bottom;">Contractor</th>
                            <th rowspan="2" style="vertical-align:bottom;">Project</th>
                            <th rowspan="2" style="vertical-align:bottom;">Total Contract Cost</th>
                            <th rowspan="2" style="vertical-align:bottom;">JEV#</th>
                            <th rowspan="2" style="vertical-align:bottom;">DV#</th>
                            <th colspan="2" class="text-center">Check#</th>
                            <th rowspan="2" class="text-end" style="vertical-align:bottom;">Gross</th>
                            <th rowspan="2" class="text-end" style="vertical-align:bottom;">Retention</th>
                            <th rowspan="2" class="text-end" style="vertical-align:bottom;">Recoupment</th>
                            <th colspan="2" class="text-center">Withholding Tax</th>
                            <th rowspan="2" class="text-end" style="vertical-align:bottom;">Net Payment</th>
                            <th rowspan="2" style="vertical-align:bottom;">Period Covered</th>
                            <th rowspan="2" style="vertical-align:bottom;">%</th>
                        </tr>
                        <tr>
                            <th>No.</th><th>Date</th>
                            <th>2% EWT</th><th>5% VAT</th>
                        </tr>
                    </thead>
                    <tbody id="sp-tbody">
                        <tr><td colspan="14"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ── BALANCE NOTES ────────────────────────────────── -->
        <div class="sp-section-title">Balances</div>
        <table class="sp-info-table">
            <tr><th style="width:260px;">Balance of Contract Cost</th><td id="sp-balance-contract" class="sp-amt">&mdash;</td></tr>
            <tr><th>Balance of Advance Payment</th><td id="sp-balance-advance" class="sp-amt">&mdash;</td></tr>
        </table>

        <!-- ── PROJECT INFO ─────────────────────────────────── -->
        <div class="sp-section-title">Project Information</div>
        <table class="sp-info-table">
            <tr><th style="width:260px;">RFA Number</th><td id="sp-info-rfa">&mdash;</td></tr>
            <tr><th>Location</th><td id="sp-info-location">&mdash;</td></tr>
            <tr><th>Original Contract Cost</th><td id="sp-info-original-cost" class="sp-amt">&mdash;</td></tr>
            <tr><th>Variation Order</th><td id="sp-info-vo" class="sp-amt">&mdash;</td></tr>
            <tr><th>Date Started</th><td id="sp-info-started">&mdash;</td></tr>
            <tr><th>Contract Duration</th><td id="sp-info-duration">&mdash;</td></tr>
            <tr><th>Revised Completion Date (per TS)</th><td id="sp-info-revised">&mdash;</td></tr>
        </table>
    </div>

</div><!-- /#sp-root -->

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
/* ══════════════════════════════════════════════════════════════
   STATUS OF PAYMENT ON CONTRACTS   prefix: sp_
═══════════════════════════════════════════════════════════════ */

const SP_BASE          = <?= json_encode($_sp_api) ?>;
const SP_API           = SP_BASE + '/status_of_payment';
const SP_CONTRACTS_API = SP_BASE + '/status_of_payment/contracts';

let sp_lastData = null;

const $sp = id => document.getElementById(id);

function sp_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}

function sp_fmt(v) {
    if (v === null || v === undefined || v === '') return '';
    const n = Number(v);
    if (!isFinite(n)) return '';
    if (n === 0) return '-';
    const s = Math.abs(n).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? '(' + s + ')' : s;
}

function sp_date(v) {
    if (!v) return '';
    const d = new Date(v);
    if (isNaN(d.getTime())) return v;
    return d.toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' });
}

async function sp_boot() {
    await sp_loadContracts();
    sp_bindEvents();
    if ($sp('sp-filter-contract').value) sp_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', sp_boot);
else sp_boot();

function sp_bindEvents() {
    $sp('sp-filter-contract').addEventListener('change', sp_load);
    $sp('sp-refresh').addEventListener('click', sp_load);

    // Print / Export popup menu
    const menu = $sp('sp-export-menu');
    $sp('sp-print').addEventListener('click', (e) => {
        e.stopPropagation();
        if (menu.style.display === 'block') { menu.style.display = 'none'; return; }
        menu.style.visibility = 'hidden';
        menu.style.display = 'block';
        const r = e.currentTarget.getBoundingClientRect();
        menu.style.top = (r.bottom + 4) + 'px';
        menu.style.left = Math.max(8, Math.min(r.right - menu.offsetWidth, window.innerWidth - menu.offsetWidth - 8)) + 'px';
        menu.style.visibility = 'visible';
    });
    document.addEventListener('click', () => { menu.style.display = 'none'; });
    menu.querySelectorAll('.nha-pop-item').forEach(btn => {
        btn.addEventListener('click', () => {
            menu.style.display = 'none';
            if (btn.dataset.format === 'print') sp_printDocument();
            else sp_exportExcel();
        });
    });
}

async function sp_loadContracts() {
    const sel = $sp('sp-filter-contract');
    try {
        const res = await sp_authFetch(SP_CONTRACTS_API);
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load contracts');
        const rows = json.data || [];
        sel.innerHTML = '<option value="">Select a contract…</option>' +
            rows.map(r => `<option value="${r.swa_id}">${r.contract || r.swa_number} — ${r.project_name || r.vendor_name}</option>`).join('');
    } catch (e) {
        sel.innerHTML = '<option value="">Failed to load contracts</option>';
    }
}

async function sp_load() {
    sp_hideError();
    const contractId = $sp('sp-filter-contract').value;
    if (!contractId) {
        $sp('sp-content').style.display = 'none';
        $sp('sp-empty').style.display = 'block';
        return;
    }
    $sp('sp-empty').style.display = 'none';
    $sp('sp-content').style.display = 'block';
    $sp('sp-tbody').innerHTML = '<tr><td colspan="14"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';

    try {
        const res = await sp_authFetch(SP_API + '?contract_id=' + encodeURIComponent(contractId));
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Request failed');
        sp_lastData = json.data;
        sp_render(json.data);
    } catch (e) {
        sp_lastData = null;
        sp_showError(e.message || 'Failed to load the report.');
        $sp('sp-tbody').innerHTML = '';
    }
}

/* leadCells(true, c): the Contractor/Project/Total Contract Cost cells, shown once on the very first
   data row only; leadCells(false): three blank cells holding that column position on every later row. */
function sp_leadCells(isFirst, c) {
    if (!isFirst) return '<td></td><td></td><td></td>';
    return `<td>${c.vendor_name || ''}</td>
            <td class="sp-project">${c.project_name || ''}</td>
            <td class="sp-amt sp-code">${sp_fmt(c.contract_amount)}</td>`;
}

function sp_billingRow(r, c, isFirst, bold) {
    return `<tr${bold ? ' style="font-weight:600;"' : ''}>
        ${sp_leadCells(isFirst, c)}
        <td class="sp-code">${r.jev_no || ''}</td>
        <td class="sp-code">${r.dv_no || ''}</td>
        <td class="sp-code">${r.check_number || ''}</td>
        <td class="sp-code">${sp_date(r.check_date)}</td>
        <td class="sp-amt">${sp_fmt(r.gross)}</td>
        <td class="sp-amt">${sp_fmt(r.retention)}</td>
        <td class="sp-amt">${sp_fmt(r.recoupment)}</td>
        <td class="sp-amt">${sp_fmt(r.ewt)}</td>
        <td class="sp-amt">${sp_fmt(r.vat)}</td>
        <td class="sp-amt">${sp_fmt(r.net)}</td>
        <td>${r.period_covered || ''}</td>
        <td class="text-center">${r.percentage_accomplishment != null ? r.percentage_accomplishment + '%' : ''}</td>
    </tr>`;
}

/* Shared by the on-screen table, the print document and the Excel export. */
function sp_buildRowsHTML(d) {
    const c = d.contract;
    const t = d.totals;

    let rows = '';
    const billingCount = (d.mobilization ? 1 : 0) + d.billings.length;
    let firstRow = true;

    if (d.mobilization) {
        rows += sp_billingRow(d.mobilization, c, firstRow, true);
        firstRow = false;
    }

    d.billings.forEach(r => {
        rows += sp_billingRow(r, c, firstRow, false);
        firstRow = false;
    });

    if (!billingCount) {
        rows = `<tr>
            <td>${c.vendor_name || ''}</td><td>${c.project_name || ''}</td>
            <td class="sp-amt">${sp_fmt(c.contract_amount)}</td>
            <td colspan="11" class="text-center" style="color:#999;">No billings recorded yet.</td>
        </tr>`;
    }

    rows += `<tr class="sp-total fims-rt-subtotal" style="font-weight:700; border-top:2px solid #333;">
        <td colspan="2">REGION</td>
        <td class="sp-amt">${sp_fmt(c.contract_amount)}</td>
        <td colspan="4"></td>
        <td class="sp-amt">${sp_fmt(t.gross)}</td>
        <td class="sp-amt">${sp_fmt(t.retention)}</td>
        <td class="sp-amt">${sp_fmt(t.recoupment)}</td>
        <td class="sp-amt">${sp_fmt(t.ewt)}</td>
        <td class="sp-amt">${sp_fmt(t.vat)}</td>
        <td class="sp-amt">${sp_fmt(t.net)}</td>
        <td colspan="2"></td>
    </tr>`;

    return rows;
}

function sp_render(d) {
    const c = d.contract;
    const t = d.totals;

    $sp('sp-tbody').innerHTML = sp_buildRowsHTML(d);

    $sp('sp-sum-gross').textContent = sp_fmt(t.gross);
    $sp('sp-sum-retention').textContent = sp_fmt(t.retention);
    $sp('sp-sum-balance').textContent = sp_fmt(d.balance_of_contract_cost);
    $sp('sp-sum-net').textContent = sp_fmt(t.net);
    $sp('sp-sum-advance').textContent = sp_fmt(d.balance_of_advance_payment);
    $sp('sp-sum-percent').textContent = (t.percent_accomplishment * 100).toFixed(1) + '%';

    $sp('sp-balance-contract').textContent = sp_fmt(d.balance_of_contract_cost);
    $sp('sp-balance-advance').textContent = sp_fmt(d.balance_of_advance_payment);

    $sp('sp-info-rfa').textContent = c.rfa_number || '—';
    $sp('sp-info-location').textContent = c.location || '—';
    $sp('sp-info-original-cost').textContent = sp_fmt(c.original_contract_cost);
    $sp('sp-info-vo').textContent = sp_fmt(c.variation_order);
    $sp('sp-info-started').textContent = sp_date(c.date_started) || '—';
    $sp('sp-info-duration').textContent = c.contract_duration || '—';
    $sp('sp-info-revised').textContent = sp_date(c.completion_date_revised) || '—';

    $sp('sp-title-project').textContent = (c.project_name || c.vendor_name || '').toUpperCase();
}

function sp_showError(msg) { $sp('sp-error-msg').textContent = msg; $sp('sp-error').style.display = 'flex'; }
function sp_hideError() { $sp('sp-error').style.display = 'none'; }

/* ── Print / PDF: render a self-contained document in a hidden iframe and print it, so the
      app shell (sidebar, header) never appears and the layout always matches the official form. ── */
const SP_TABLE_HEADER_HTML = `
    <tr>
        <th rowspan="2">Contractor</th>
        <th rowspan="2">Project</th>
        <th rowspan="2">Total Contract Cost</th>
        <th rowspan="2">JEV#</th>
        <th rowspan="2">DV#</th>
        <th colspan="2">Check#</th>
        <th rowspan="2">Gross</th>
        <th rowspan="2">Retention</th>
        <th rowspan="2">Recoupment</th>
        <th colspan="2">Withholding Tax</th>
        <th rowspan="2">Net Payment</th>
        <th rowspan="2">Period Covered</th>
        <th rowspan="2">%</th>
    </tr>
    <tr><th>No.</th><th>Date</th><th>2% EWT</th><th>5% VAT</th></tr>`;

function sp_buildPrintHTML(d) {
    const c = d.contract;
    const title = (c.project_name || c.vendor_name || '').toUpperCase();
    return `<!doctype html><html><head><meta charset="utf-8"><title>Status of Payment ${c.contract_number || ''}</title>
    <style>
        @page { size: landscape; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color:#000; font-size:10px; margin:0; }
        .lh { display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; }
        .lh .c { text-align:center; flex:1; line-height:1.35; padding:0 10px; }
        .lh .c .t1 { font-weight:700; }
        .lh > img { height:54px; }
        .lh .seals img { height:46px; margin-left:4px; }
        .summary { display:flex; gap:14px; margin-bottom:10px; flex-wrap:wrap; }
        .summary div { border:1px solid #999; border-radius:4px; padding:6px 10px; }
        .summary .label { font-size:9px; color:#555; text-transform:uppercase; }
        .summary .value { font-size:13px; font-weight:700; }
        table.t { border-collapse:collapse; width:100%; margin-bottom:14px; }
        table.t th, table.t td { border:1px solid #000; padding:3px 6px; vertical-align:middle; white-space:nowrap; }
        table.t thead th { text-align:center; font-weight:700; }
        table.t td.sp-amt { text-align:right; }
        table.t td.text-center { text-align:center; }
        tr.sp-total td { font-weight:700; }
        .sec-title { font-weight:700; margin:10px 0 4px; font-size:12px; }
        table.info { border-collapse:collapse; width:100%; margin-bottom:10px; }
        table.info th, table.info td { border:1px solid #ccc; padding:3px 8px; font-size:10px; }
        table.info th { background:#f3f3f3; text-align:left; width:220px; }
        table.info td.sp-amt { text-align:right; }
    </style></head><body>
    <div class="lh">
        <img src="/_shared/images/letterhead/nha-logo.png" alt="">
        <div class="c">
            <div class="t1">NATIONAL HOUSING AUTHORITY</div>
            <div class="t1">STATUS OF PAYMENT ON CONTRACTS</div>
            <div>${title}</div>
        </div>
        <div class="seals"><img src="/_shared/images/letterhead/pambansang-pabahay.png" alt=""><img src="/_shared/images/letterhead/bagong-pilipinas.png" alt=""></div>
    </div>
    <div class="summary">
        <div><div class="label">Gross</div><div class="value">${sp_fmt(d.totals.gross)}</div></div>
        <div><div class="label">Retention</div><div class="value">${sp_fmt(d.totals.retention)}</div></div>
        <div><div class="label">Balance of Contract Cost</div><div class="value">${sp_fmt(d.balance_of_contract_cost)}</div></div>
        <div><div class="label">Net</div><div class="value">${sp_fmt(d.totals.net)}</div></div>
        <div><div class="label">Advance Balance</div><div class="value">${sp_fmt(d.balance_of_advance_payment)}</div></div>
        <div><div class="label">% Accomplishment</div><div class="value">${(d.totals.percent_accomplishment * 100).toFixed(1)}%</div></div>
    </div>
    <table class="t"><thead>${SP_TABLE_HEADER_HTML}</thead><tbody>${sp_buildRowsHTML(d)}</tbody></table>
    <div class="sec-title">Balances</div>
    <table class="info">
        <tr><th>Balance of Contract Cost</th><td class="sp-amt">${sp_fmt(d.balance_of_contract_cost)}</td></tr>
        <tr><th>Balance of Advance Payment</th><td class="sp-amt">${sp_fmt(d.balance_of_advance_payment)}</td></tr>
    </table>
    <div class="sec-title">Project Information</div>
    <table class="info">
        <tr><th>RFA Number</th><td>${c.rfa_number || '—'}</td></tr>
        <tr><th>Location</th><td>${c.location || '—'}</td></tr>
        <tr><th>Original Contract Cost</th><td class="sp-amt">${sp_fmt(c.original_contract_cost)}</td></tr>
        <tr><th>Variation Order</th><td class="sp-amt">${sp_fmt(c.variation_order)}</td></tr>
        <tr><th>Date Started</th><td>${sp_date(c.date_started) || '—'}</td></tr>
        <tr><th>Contract Duration</th><td>${c.contract_duration || '—'}</td></tr>
        <tr><th>Revised Completion Date (per TS)</th><td>${sp_date(c.completion_date_revised) || '—'}</td></tr>
    </table>
    </body></html>`;
}

function sp_printDocument() {
    if (!sp_lastData) { window.print(); return; }
    const old = document.getElementById('sp-print-frame');
    if (old) old.remove();
    const f = document.createElement('iframe');
    f.id = 'sp-print-frame';
    f.setAttribute('aria-hidden', 'true');
    f.style.cssText = 'position:fixed; right:0; bottom:0; width:0; height:0; border:0; visibility:hidden;';
    document.body.appendChild(f);
    const doc = f.contentWindow.document;
    doc.open();
    doc.write(sp_buildPrintHTML(sp_lastData));
    doc.close();

    const go = () => { try { f.contentWindow.focus(); f.contentWindow.print(); } catch (e) { /* ignore */ } };
    const imgs = [...doc.images];
    let pending = imgs.filter(i => !i.complete).length;
    if (!pending) { setTimeout(go, 150); return; }
    imgs.forEach(i => { if (!i.complete) i.onload = i.onerror = () => { if (--pending <= 0) setTimeout(go, 100); }; });
    setTimeout(go, 1500); // safety fallback if an image never resolves
}

/* ── Excel export (client-side, ExcelJS) — mirrors the manual spreadsheet's layout ── */
async function sp_exportExcel() {
    if (!sp_lastData || typeof ExcelJS === 'undefined') { window.print(); return; }
    const d = sp_lastData;
    const c = d.contract;
    const t = d.totals;
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('Status of Payment');
    ws.columns = [
        { width: 18 }, { width: 24 }, { width: 16 }, { width: 14 }, { width: 14 },
        { width: 11 }, { width: 11 }, { width: 14 }, { width: 13 }, { width: 13 },
        { width: 11 }, { width: 11 }, { width: 14 }, { width: 18 }, { width: 8 },
    ];
    const numFmt = '#,##0.00;(#,##0.00)';
    const thin = { style: 'thin', color: { argb: 'FF000000' } };
    const boxAll = { top: thin, left: thin, bottom: thin, right: thin };

    const centerTitle = (text, bold = true) => {
        const row = ws.addRow([text]);
        ws.mergeCells(`A${row.number}:O${row.number}`);
        row.getCell(1).alignment = { horizontal: 'center' };
        row.getCell(1).font = { bold, size: 11 };
        return row;
    };
    centerTitle('NATIONAL HOUSING AUTHORITY');
    centerTitle('STATUS OF PAYMENT ON CONTRACTS');
    centerTitle((c.project_name || c.vendor_name || '').toUpperCase(), false);
    ws.addRow([]);

    // ── Summary row ──
    const sumLabels = ws.addRow(['GROSS', 'RETENTION', '', 'BALANCE OF CONTRACT COST', '', 'NET', '', 'ADVANCE BALANCE', '', '% ACCOMPLISHMENT']);
    const sumValues = ws.addRow([
        t.gross, t.retention, '', d.balance_of_contract_cost, '', t.net, '', d.balance_of_advance_payment, '',
        (t.percent_accomplishment * 100).toFixed(1) + '%',
    ]);
    sumLabels.font = { italic: true, size: 9, color: { argb: 'FF888888' } };
    sumValues.font = { bold: true };
    [1, 2, 4, 6, 8].forEach(col => { const cell = sumValues.getCell(col); if (typeof cell.value === 'number') cell.numFmt = numFmt; });
    ws.addRow([]);

    // ── Header (two rows, merged) ──
    const h1 = ws.addRow(['Contractor', 'Project', 'Total Contract Cost', 'JEV#', 'DV#', 'Check#', '', 'Gross', 'Retention', 'Recoupment', 'Withholding Tax', '', 'Net Payment', 'Period Covered', '%']);
    const h2 = ws.addRow(['', '', '', '', '', 'No.', 'Date', '', '', '', '2% EWT', '5% VAT', '', '', '']);
    const r1 = h1.number, r2 = h2.number;
    ['A', 'B', 'C', 'D', 'E', 'H', 'I', 'J', 'M', 'N', 'O'].forEach(col => ws.mergeCells(`${col}${r1}:${col}${r2}`));
    ws.mergeCells(`F${r1}:G${r1}`);
    ws.mergeCells(`K${r1}:L${r1}`);
    [h1, h2].forEach(h => h.eachCell(c2 => {
        c2.font = { bold: true, size: 10, color: { argb: 'FFFFFFFF' } };
        c2.alignment = { horizontal: 'center', vertical: 'middle', wrapText: true };
        c2.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF000E3E' } };
    }));

    // ── Data rows ──
    const addDataRow = (r, isMobilization, showLead) => {
        const row = ws.addRow([
            showLead ? (c.vendor_name || '') : '',
            showLead ? (c.project_name || '') : '',
            showLead ? c.contract_amount : '',
            r.jev_no || '', r.dv_no || '', r.check_number || '',
            r.check_date || '',
            r.gross, r.retention, r.recoupment, r.ewt, r.vat, r.net,
            r.period_covered || '',
            r.percentage_accomplishment != null ? r.percentage_accomplishment / 100 : '',
        ]);
        [3, 8, 9, 10, 11, 12, 13].forEach(col => { const cell = row.getCell(col); if (typeof cell.value === 'number') cell.numFmt = numFmt; });
        if (row.getCell(15).value !== '') row.getCell(15).numFmt = '0.0%';
        if (isMobilization) row.font = { bold: true };
        return row;
    };
    let firstRow = true;
    if (d.mobilization) { addDataRow(d.mobilization, true, firstRow); firstRow = false; }
    d.billings.forEach(r => { addDataRow(r, false, firstRow); firstRow = false; });

    const region = ws.addRow(['REGION', '', c.contract_amount, '', '', '', '', t.gross, t.retention, t.recoupment, t.ewt, t.vat, t.net, '', '']);
    region.font = { bold: true };
    [3, 8, 9, 10, 11, 12, 13].forEach(col => { region.getCell(col).numFmt = numFmt; });

    for (let r = r1; r <= region.number; r++) {
        for (let col = 1; col <= 15; col++) ws.getCell(r, col).border = boxAll;
    }

    // ── Balances / Project Info ──
    ws.addRow([]);
    const balRows = [
        ['Balance of Contract Cost', d.balance_of_contract_cost],
        ['Balance of Advance Payment', d.balance_of_advance_payment],
    ];
    balRows.forEach(([label, val]) => {
        const row = ws.addRow([label, '', '', val]);
        row.getCell(1).font = { bold: true };
        row.getCell(4).numFmt = numFmt;
    });
    ws.addRow([]);
    const infoRows = [
        ['RFA Number', c.rfa_number || ''],
        ['Location', c.location || ''],
        ['Original Contract Cost', c.original_contract_cost],
        ['Variation Order', c.variation_order],
        ['Date Started', c.date_started || ''],
        ['Contract Duration', c.contract_duration || ''],
        ['Revised Completion Date (per TS)', c.completion_date_revised || ''],
    ];
    infoRows.forEach(([label, val]) => {
        const row = ws.addRow([label, '', '', val]);
        row.getCell(1).font = { bold: true };
        if (typeof val === 'number') row.getCell(4).numFmt = numFmt;
    });

    const buf = await wb.xlsx.writeBuffer();
    const blob = new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = `StatusOfPayment_${(c.contract_number || c.swa_number || '').replace(/\s+/g, '_')}.xlsx`;
    a.click();
    URL.revokeObjectURL(a.href);
}
</script>
