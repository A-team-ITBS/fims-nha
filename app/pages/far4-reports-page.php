<?php
namespace PHPMaker2024\FIMS;
@session_start();

// far4-reports-page.php — FAR 4 Reports (PHPMaker page Far4Reportspage, view views/Far4Reportspage.php; Reports menu).
// DBM FAR No. 4: Monthly Report of Disbursements — per Program / Project: the month's disbursements from the current year's budget (PS, MOOE, Fin. Exp, CO)
// and from prior years' budgets (accounts payable), with the Previous Report / This Month / As of Date summary — read-only.
// API: GET {API.FIMS_URL}/far_report/far4p?fiscal_year=YYYY&month=1-12 (app/routes/far_report.php → FarReportService::fetchFar4Programs).
// Print / Export: PDF = POST {API.FIMS_URL}/print/far4 (Far4PrintService); Excel = built here (ExcelJS) — both shown in a preview first.
// Look: the shared kit of _shared/css/nha-fims.css, as the Trial Balance page (fims-report-table*, nha-summary, nha-xp-*).
// Tables behind each figure: system_docs/general/FAR-ERD.md.
$_far_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_far_api = preg_match('~/api$~', $_far_api) ? $_far_api : $_far_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
    /* The page uses the kit of _shared/css/nha-fims.css (nha-fs, nha-summary, nha-filters, fims-report-table*, nha-pop*, nha-xp-*), as the
       Trial Balance page does; the kit carries the dark theme too. This page only adds: a centred two-row column heading (the kit pins every
       header cell to the top, which would stack the second row on the first, so the heading scrolls with the table here), and the wider
       Excel preview (11 columns, two-line cells that keep their line break), and the Summary block under the table. */
    #far-root .far-sum { width: auto; min-width: 560px; margin: 14px 0 0; border-collapse: collapse; font-size: 13px; }
    #far-root .far-sum th, #far-root .far-sum td { border: 1px solid var(--afims-border, #E4ECF2); padding: 6px 12px; }
    #far-root .far-sum th { text-align: center; background: var(--afims-surface-subtle, #F4F7FA); font-weight: 700; }
    #far-root .far-sum td.n { text-align: right; font-variant-numeric: tabular-nums; }
    #far-root .far-sum td.l { font-weight: 700; }
    #far-root table.fims-report-table thead th { position: static; }
    #far-root table.fims-report-table thead tr.far-grp th { text-align: center; border-bottom: 1px solid rgba(255,255,255,.25); }
    #far-root table.fims-report-table thead tr:nth-child(2) th { text-align: right; }
    #far-root table.nha-xp-xl { min-width: 1300px; }
    #far-root table.nha-xp-xl td.rn { width: 34px; }
    #far-root table.nha-xp-xl td { white-space: nowrap; }
    #far-root table.nha-xp-xl td.w { white-space: pre-line; }
</style>

<div id="far-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6m4 6V7m4 10v-3M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
        </div>
        <div>
            <h1 class="app-page-title">FAR 4 · Monthly Disbursements</h1>
            <p class="app-page-subtitle">DBM Financial Accountability Report No. 4: the money Treasury released in a month for each Program / Project, from the current year's budget (PS, MOOE, Fin. Exp, CO) and from prior years' budgets (accounts payable).</p>
        </div>
        <div class="app-page-header-actions">
            <a href="Far4PrintHistoryPage" class="nha-btn-hdr" title="See every time FAR 4 was printed or downloaded, and check whether figures changed since">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Print History
            </a>
            <button id="far-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- ── PRINT / EXPORT PREVIEW ─────────────────────────── -->
    <div id="far-overlay" class="nha-overlay no-print">
        <div class="nha-modal nha-modal-xl" role="dialog" aria-modal="true" aria-labelledby="far-x-title">
            <div class="nha-modal-hdr">
                <h3 class="nha-modal-title" id="far-x-title">FAR 4</h3>
                <button type="button" class="nha-modal-close" id="far-x-close" aria-label="Close">&times;</button>
            </div>
            <div class="nha-modal-body">
                <div class="nha-xp-bar">
                    <span class="nha-xp-info" id="far-x-info"></span>
                    <span class="nha-xp-actions">
                        <button type="button" class="nha-btn nha-btn-outline" id="far-x-print" disabled>Print</button>
                        <button type="button" class="nha-btn nha-btn-primary" id="far-x-download" disabled>Download</button>
                    </span>
                </div>
                <div class="nha-xp-stage">
                    <div class="nha-xp-msg" id="far-x-msg">Loading preview&hellip;</div>
                    <iframe class="nha-xp-frame" id="far-x-frame" title="FAR 4 PDF preview" hidden></iframe>
                    <div class="nha-xp-sheet" id="far-x-sheet" hidden></div>
                </div>
                <div class="nha-xp-err" id="far-x-err" role="alert" hidden></div>
            </div>
        </div>
    </div>

    <!-- Error banner -->
    <div id="far-error" class="nha-error" style="display:none;">
        <svg fill="none" viewBox="0 0 24 24" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
        <span id="far-error-msg">Failed to load data.</span>
    </div>

    <!-- Verify banner (shown only when opened from the Print History page with ?verifyLog=ID): compares the live
         figures against the snapshot saved when this copy was printed, and reports whether anything changed since. -->
    <div id="far-verify" class="no-print" style="display:none;"></div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print" style="display:flex; align-items:flex-end; gap:12px;">
        <div class="nha-filter-row" style="flex:1;">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="far-fy">Fiscal Year</label>
                <select id="far-fy" class="nha-filter-select"></select>
            </div>
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="far-month">Month</label>
                <select id="far-month" class="nha-filter-select"></select>
            </div>
        </div>
        <div style="display:flex; gap:8px;">
            <button type="button" class="nha-btn nha-btn-outline" id="far-excel-btn" title="Export FAR 4 to Excel (.xlsx) for the current filters" style="white-space:nowrap;">
                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M12 4v12m0 0l-4-4m4 4l4-4"/></svg>
                Excel
            </button>
            <button type="button" class="nha-btn" id="far-print-btn" title="Print FAR 4 for the current filters" style="white-space:nowrap;">
                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
                Print
            </button>
        </div>
    </div>

    <!-- ── SUMMARY CARDS ──────────────────────────────────── -->
    <div class="nha-summary" id="far-cards"></div>

    <!-- ── REPORT TABLE ───────────────────────────────────── -->
    <div class="nha-table-wrap fims-report-table-wrap">
        <div class="nha-tbl-scroll fims-report-table-scroll">
            <table class="nha-tbl fims-report-table">
                <thead>
                    <tr class="far-grp"><th rowspan="2" style="text-align:left;">Particulars</th><th colspan="5">Current Year Budget</th><th colspan="2">Prior Year's Budget</th>
                        <th rowspan="2" class="text-end">Total</th><th rowspan="2" class="text-end">Grand Total</th><th rowspan="2" style="text-align:left;">Remarks</th></tr>
                    <tr><th class="text-end">PS</th><th class="text-end">MOOE</th><th class="text-end">Fin. Exp</th><th class="text-end">CO</th><th class="text-end">Total</th>
                        <th class="text-end">Prior Year's Accounts Payable</th><th class="text-end">Current Year's Accounts Payable</th></tr>
                </thead>
                <tbody id="far-tbody">
                    <tr><td colspan="11"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
                <tfoot id="far-tfoot"></tfoot>
            </table>
        </div>
    </div>
    <table class="far-sum" id="far-summary" hidden>
        <thead><tr><th></th><th>Previous Report</th><th>This Month</th><th>As of Date</th></tr></thead>
        <tbody><tr><td class="l">Actual Disbursements</td><td class="n" id="far-sum-prev"></td><td class="n" id="far-sum-month"></td><td class="n" id="far-sum-asof"></td></tr></tbody>
    </table>
    <p class="nha-fs-hint">A disbursement is the gross of a DV once Treasury has released it, shared over the RFAs / LAAs it pays (the same figure as FAR 1), by the month of release and the Program / Project of the budget line.
        Prior Year's Accounts Payable = budgets of two or more years back; Current Year's Accounts Payable = last year's budget, paid this year. Accounts other than PS, Fin. Exp and CO are counted under MOOE.
        Previous Report = everything released before the month.</p>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
const FAR_BASE = <?= json_encode($_far_api) ?>;
const FAR_API = FAR_BASE + '/far_report/far4p';
const FAR_PRINT_API = FAR_BASE + '/print/far4';
const $far = id => document.getElementById(id);
const FAR_MONTHS = ['January','February','March','April','May','June','July','August','September','October','November','December'];
/* The table / sheet: 11 columns — Particulars · PS · MOOE · Fin. Exp · CO · Total · Prior Year's AP · Current Year's AP · Total · Grand Total · Remarks */
const FAR_N = 11;
const FAR_SIGNERS = [   // the three signature blocks of the sample (names are filled in by hand)
    { role: 'CERTIFIED CORRECT:', title: 'Manager, Accounting Department', from: 0, to: 2 },
    { role: 'RECOMMENDING APPROVAL:', title: 'Group Manager, Financial Services Group', from: 3, to: 6 },
    { role: 'APPROVED BY:', title: 'General Manager', from: 7, to: 10 },
];

/* ── Helpers ─────────────────────────────────────────── */
function far_esc(v) { return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
/* ₱ 1,234.00 — a negative in brackets */
function far_peso(v) {
    const n = Number(v || 0), s = '₱ ' + Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? '(' + s + ')' : s;
}
/* an empty amount shows "-" instead of ₱ 0.00, as on the Trial Balance; a negative one is red */
const far_pesoOrDash = v => Math.abs(Number(v || 0)) < 0.005 ? '-' : (Number(v) < 0 ? `<span class="fims-report-table-neg">${far_peso(v)}</span>` : far_peso(v));
const far_num = v => `<td class="text-end nha-mono fims-report-table-num">${far_pesoOrDash(v)}</td>`;
function far_card(color, label, value, sub) {
    return `<div class="nha-sc nha-sc-${color}"><div class="nha-sc-top"><div>
        <div class="nha-sc-label">${far_esc(label)}</div><div class="nha-sc-val">${far_esc(value)}</div></div></div>
        <p class="nha-kpi-sub">${far_esc(sub)}</p></div>`;
}
function far_empty(cols, msg = 'No data for the selected period.') {
    return `<tr><td colspan="${cols}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${far_esc(msg)}</span></div></td></tr>`;
}
function far_showError(msg) { $far('far-error').style.display = 'flex'; $far('far-error-msg').textContent = msg; }
function far_hideError()    { $far('far-error').style.display = 'none'; }
function far_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}
const far_fetch = url => far_authFetch(url).then(r => r.json());

/* ── Boot ─────────────────────────────────────────────── */
function far_boot() {
    const now = new Date();
    const y = now.getFullYear();
    $far('far-fy').innerHTML = [y + 1, y, y - 1, y - 2].map(v => `<option value="${v}"${v === y ? ' selected' : ''}>${v}</option>`).join('');
    $far('far-month').innerHTML = FAR_MONTHS.map((m, i) => `<option value="${i + 1}"${i === now.getMonth() ? ' selected' : ''}>${m}</option>`).join('');

    ['far-fy', 'far-month'].forEach(id => $far(id).addEventListener('change', far_load));
    $far('far-refresh').addEventListener('click', far_load);
    far_applyUrlParams();   // Print History "Check for changes" opens this page on the printed filters
    far_bindExport();
    far_load().then(far_maybeVerify);   // if ?verifyLog=ID, compare the live figures against the printed snapshot
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', far_boot);
else far_boot();

/* ── Load ─────────────────────────────────────────────── */
let far_seq = 0;
async function far_load() {
    const seq = ++far_seq;
    window.PagePreloader?.show();
    far_hideError();
    $far('far-tbody').innerHTML = `<tr><td colspan="${FAR_N}"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    $far('far-tfoot').innerHTML = '';
    try {
        const json = await far_fetch(FAR_API + '?' + new URLSearchParams({ fiscal_year: $far('far-fy').value, month: $far('far-month').value }));
        if (seq !== far_seq) return;   // a newer request (another month / refresh) is already running
        if (!json || !json.success) throw new Error(json?.message || 'Could not load the report.');
        far_render4(json);
    } catch (e) {
        if (seq !== far_seq) return;
        far_last = { fiscal_year: $far('far-fy').value, month: $far('far-month').value, data: [], totals: {}, summary: {} };   // nothing to export after a failed load
        $far('far-cards').innerHTML = '';
        $far('far-summary').hidden = true;
        $far('far-tbody').innerHTML = far_empty(FAR_N, 'Nothing to show.');
        far_showError('Could not load data: ' + e.message);
    } finally {
        if (seq === far_seq) window.PagePreloader?.hide();
    }
}

/* ── FAR 4 ────────────────────────────────────────────── */
let far_last = { fiscal_year: '', month: '', data: [], totals: {}, summary: {} };   // last loaded report, reused by the PDF / Excel export
/* a row is a Project (with its Program beneath) or, with no project, the Program itself */
const far_rowName = r => r.project_name || r.program_name || '—';
const far_rowSub  = r => r.project_name && r.program_name ? r.program_name : '';
function far_render4(json) {
    far_last = json;
    const t = json.totals || {}, sm = json.summary || {};
    $far('far-cards').innerHTML =
        far_card('navy', 'Disbursed this Month', far_peso(sm.this_month), 'Current year budget + accounts payable') +
        far_card('blue', 'Current Year Budget', far_peso(t.total), 'PS · MOOE · Fin. Exp · CO') +
        far_card('amber', 'Accounts Payable Paid', far_peso(t.payables), 'From prior years\' budgets') +
        far_card('green', 'As of Date', far_peso(sm.as_of), `Previous report ${far_peso(sm.previous)}`);

    $far('far-sum-prev').textContent = far_peso(sm.previous);
    $far('far-sum-month').textContent = far_peso(sm.this_month);
    $far('far-sum-asof').textContent = far_peso(sm.as_of);
    $far('far-summary').hidden = false;

    const cols = r => far_num(r.ps) + far_num(r.mooe) + far_num(r.fin_exp) + far_num(r.co) + far_num(r.total)
        + far_num(r.py_payable) + far_num(r.cy_payable) + far_num(r.payables) + far_num(r.grand_total) + '<td></td>';
    const rows = json.data || [];
    if (!rows.length) { $far('far-tbody').innerHTML = far_empty(FAR_N, 'No disbursements released in this month.'); return; }

    $far('far-tbody').innerHTML = rows.map(r => `<tr class="fims-report-table-row"><td style="white-space:normal;min-width:260px;"><div class="nha-td-bold">${far_esc(far_rowName(r))}</div>
        ${far_rowSub(r) ? `<div class="nha-td-sub">${far_esc(far_rowSub(r))}</div>` : ''}</td>${cols(r)}</tr>`).join('');
    $far('far-tfoot').innerHTML = `<tr class="fims-report-table-total-row"><td>TOTAL</td>${cols(t)}</tr>`;
}

/* ── Print / Excel: buttons → preview → Print / Download ─────────────────────────────────────────
   PDF   — the server renders it (POST /print/far4 → PrintService 'FAR4' → Far4PrintService, Dompdf, A4 landscape); the preview IS
           that PDF, so Print and Download give exactly what is shown.
   Excel — built here with ExcelJS from far_sheet(); the preview draws the SAME sheet model, so the two cannot drift.
   Layout follows the NHA FAR No. 4 sample: title block, a two-row heading (Current Year Budget / Prior Year's Budget), one row per Program / Project,
   a TOTAL row, the Summary (Previous Report / This Month / As of Date) and the three signature blocks. Colours follow the GAD FAR export. */
const far_x = { format: 'pdf', seq: 0, file: null, url: null };   // file = { blob, filename } shown in the preview

function far_bindExport() {
    // Print button in the filter bar → PDF preview (same as the Trial Balance); Excel → the sheet preview
    $far('far-print-btn').addEventListener('click', () => far_openExport('pdf'));
    $far('far-excel-btn').addEventListener('click', () => far_openExport('xlsx'));
    $far('far-x-close').addEventListener('click', far_closeExport);
    $far('far-overlay').addEventListener('click', e => { if (e.target === $far('far-overlay')) far_closeExport(); });
    $far('far-x-print').addEventListener('click', far_printPdf);
    $far('far-x-download').addEventListener('click', far_downloadFile);
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && $far('far-overlay').classList.contains('open')) { e.preventDefault(); far_closeExport(); }
    });
}

/* The file name stem both formats share: FAR-4_<year>-<month> (the server builds the same one for the PDF). */
const far_fileStem = () => 'FAR-4_' + (far_last.fiscal_year || $far('far-fy').value) + '-' + String(far_last.month || $far('far-month').value).padStart(2, '0');
const far_period = () => FAR_MONTHS[(far_last.month || $far('far-month').value) - 1] + ' ' + (far_last.fiscal_year || $far('far-fy').value);
/* as the sample's subtitle: "For the month of December 31, 2024" (the month's last day) */
const far_periodEnd = () => {
    const m = Number(far_last.month || $far('far-month').value), y = Number(far_last.fiscal_year || $far('far-fy').value);
    return FAR_MONTHS[m - 1] + ' ' + new Date(y, m, 0).getDate() + ', ' + y;
};

function far_xState(msg, err) {
    $far('far-x-msg').hidden = !msg;
    if (msg) $far('far-x-msg').textContent = msg;
    $far('far-x-err').hidden = !err;
    if (err) $far('far-x-err').textContent = err;
}
function far_xReady(on) { $far('far-x-print').disabled = $far('far-x-download').disabled = !on; }
function far_releaseFile() {
    if (far_x.url) URL.revokeObjectURL(far_x.url);
    far_x.url = null; far_x.file = null;
}

async function far_openExport(format) {
    if (!(far_last.data || []).length) { alert('Nothing to export — FAR 4 has no disbursements for this period.'); return; }
    if (format === 'xlsx' && !window.ExcelJS) { alert('Excel library failed to load. Check your internet connection and reload.'); return; }

    const my = ++far_x.seq;
    far_releaseFile();
    far_x.format = format === 'xlsx' ? 'xlsx' : 'pdf';
    const pdf = far_x.format === 'pdf';
    $far('far-x-title').textContent = 'FAR 4 — ' + (pdf ? 'PDF' : 'Excel');
    $far('far-x-info').textContent = 'For the month of ' + far_period();
    $far('far-x-print').hidden = !pdf;                       // an Excel file is downloaded, not printed
    $far('far-x-download').textContent = pdf ? 'Download PDF' : 'Download Excel';
    far_xReady(false);
    $far('far-x-frame').hidden = true; $far('far-x-frame').removeAttribute('src');
    $far('far-x-sheet').hidden = true;
    far_xState('Loading preview…', '');
    $far('far-overlay').classList.add('open');

    try {
        if (pdf) await far_loadPdf(my); else await far_loadExcel(my);
    } catch (e) {
        if (my !== far_x.seq) return;                        // closed or reopened while loading
        far_xState('The preview could not be loaded.', e.message);
    }
}

function far_closeExport() {
    far_x.seq++;
    $far('far-overlay').classList.remove('open');
    $far('far-x-frame').hidden = true; $far('far-x-frame').removeAttribute('src');
    $far('far-x-sheet').innerHTML = '';
    far_releaseFile();
}

async function far_loadPdf(my) {
    const res = await far_authFetch(FAR_PRINT_API, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ fiscal_year: far_last.fiscal_year, month: far_last.month, rows: far_last.data, summary: far_last.summary || {}, format: 'pdf' }),
    });
    let json = null; try { json = await res.json(); } catch (e) { /* not JSON */ }
    if (!res.ok || !json || json.success === false) throw new Error((json && json.message) || ('HTTP ' + res.status));
    if (my !== far_x.seq) return;

    const bin = atob(json.data), bytes = new Uint8Array(bin.length);
    for (let i = 0; i < bin.length; i++) bytes[i] = bin.charCodeAt(i);
    far_x.file = { blob: new Blob([bytes], { type: json.mime || 'application/pdf' }), filename: json.filename || (far_fileStem() + '.pdf') };
    far_x.url  = URL.createObjectURL(far_x.file.blob);

    $far('far-x-frame').src = far_x.url + '#toolbar=0&navpanes=0';   // the viewer's own toolbar is hidden: Print / Download are above
    $far('far-x-frame').hidden = false;
    far_xState('', '');
    far_xReady(true);
}

async function far_loadExcel(my) {
    const buf = await far_buildWorkbook().xlsx.writeBuffer();
    if (my !== far_x.seq) return;
    far_x.file = { blob: new Blob([buf], { type: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' }), filename: far_fileStem() + '.xlsx' };
    $far('far-x-sheet').innerHTML = far_excelPreviewHtml();
    $far('far-x-sheet').hidden = false;
    far_xState('', '');
    far_xReady(true);
}

/* Print the PDF shown in the preview; if the browser won't print from the frame, open it in a tab (its viewer prints). */
function far_printPdf() {
    const frame = $far('far-x-frame');
    try {
        frame.contentWindow.focus();
        frame.contentWindow.print();
    } catch (e) {
        if (far_x.url) window.open(far_x.url, '_blank');
    }
    far_recordPrint('print', 'pdf');   // audit trail: this is an explicit print
}

function far_downloadFile() {
    if (!far_x.file) return;
    const a = document.createElement('a');
    const url = URL.createObjectURL(far_x.file.blob);
    a.href = url;
    a.download = far_x.file.filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
    far_recordPrint('download', far_x.format);   // audit trail: explicit download (PDF or Excel)
}

/* ══════════════════════════════════════════════════════════════
   PRINT AUDIT TRAIL — record each explicit Print / Download, and (verify mode) check a printed copy against the
   live figures. Snapshot = the exact figures on screen; the server hashes them so a later change to the books shows up as a difference.
   Backed by app/routes/far_print_log.php (fims.report_print_log, report_type 'FAR4'); the Print History page is Far4PrintHistoryPage.
   Note: the FAR reports are office-scoped (see far_report.php) — a copy is only comparable for a user who sees the same offices.
═══════════════════════════════════════════════════════════════ */
const FAR_LOG_API = FAR_BASE + '/far4/print-log';

/* Honour fiscal_year / month from the URL so a link can open the page on an exact scope (Print History verify). */
function far_applyUrlParams() {
    const q = new URLSearchParams(location.search);
    const fy = q.get('fiscal_year');
    if (fy && /^\d{4}$/.test(fy)) {
        const sel = $far('far-fy');
        if (![...sel.options].some(o => o.value === fy)) sel.add(new Option(fy, fy));   // an older year than the list offers
        sel.value = fy;
    }
    const mo = q.get('month');
    if (mo && /^([1-9]|1[0-2])$/.test(mo)) $far('far-month').value = mo;
}

const far_logMonth = () => +(far_last.month || $far('far-month').value) || 1;
const far_hasData = () => (far_last.data || []).length > 0;
const far_logFy = () => far_last.fiscal_year || null;
const far_logViewMode = () => 'm' + String(far_logMonth()).padStart(2, '0');
const far_logPeriodTo = () => null;
const far_logTitle = () => 'FAR 4 — Fiscal Year ' + far_last.fiscal_year + ' — ' + FAR_MONTHS[far_logMonth() - 1];

/* The report title block, mirroring the printed one. */
function far_titleLines() {
    return [
        { text: 'NATIONAL HOUSING AUTHORITY', bold: true },
        { text: 'MONTHLY REPORT OF DISBURSEMENTS', bold: true },
        { text: 'FAR No. 4   |   For the month of ' + FAR_MONTHS[far_logMonth() - 1] + ' ' + far_last.fiscal_year, bold: false },
    ];
}

/* The figures on screen as the snapshot the audit trail stores — the rows, the TOTAL and the Summary of the table / PDF / Excel (far_last).
   { title_lines, columns, rows:[{kind,title,values}] }; values line up with columns[1..]. */
function far_snapshot() {
    const columns = ['Particulars', 'PS', 'MOOE', 'Fin. Exp', 'CO', 'Current Year Budget Total', "Prior Year's Accounts Payable", "Current Year's Accounts Payable", 'Total', 'Grand Total'];
    const amounts = r => ['ps', 'mooe', 'fin_exp', 'co', 'total', 'py_payable', 'cy_payable', 'payables', 'grand_total'].map(k => Number((r || {})[k]) || 0);
    const out = (far_last.data || []).map(r => ({ kind: 'item', title: far_rowName(r) + (far_rowSub(r) ? ' (' + far_rowSub(r) + ')' : ''), values: amounts(r) }));
    out.push({ kind: 'total', title: 'TOTAL', values: amounts(far_last.totals) });
    // Summary (Actual Disbursements): the figure sits under the last column
    const sm = far_last.summary || {}, pad = Array(8).fill(null);
    [['Summary — Previous Report', sm.previous], ['Summary — This Month', sm.this_month], ['Summary — As of Date', sm.as_of]]
        .forEach(([t, v]) => out.push({ kind: 'item', title: t, values: [...pad, Number(v) || 0] }));
    return { title_lines: far_titleLines(), columns, rows: out };
}

/* Record one print / download. Never blocks or breaks the actual print — any failure is swallowed. */
async function far_recordPrint(action, format) {
    try {
        if (!far_hasData()) return;
        const payload = {
            report_type:  'FAR4',
            report_title: far_logTitle(),
            fiscal_year:  far_logFy(),
            book_id:      null,
            view_mode:    far_logViewMode(),
            period_from:  null,
            period_to:    far_logPeriodTo(),
            format:       (format || far_x.format) === 'xlsx' ? 'xlsx' : 'pdf',
            action:       action,
            snapshot:     far_snapshot(),
        };
        await far_authFetch(FAR_LOG_API, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify(payload),
        });
    } catch (e) { /* audit logging must never interrupt printing */ }
}

/* Verify mode: the Print History page links here with ?verifyLog=ID plus the filters that copy was printed with
   (far_applyUrlParams reads them), so the same figures re-render. */
async function far_maybeVerify() {
    const id = new URLSearchParams(location.search).get('verifyLog');
    if (!id) return;
    if (!far_hasData()) { far_showVerify('warn', 'There are no figures for these filters, so this printed copy can’t be compared.'); return; }
    try {
        const res = await far_authFetch(`${FAR_LOG_API}/${encodeURIComponent(id)}/verify`, {
            method: 'POST', headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ snapshot: far_snapshot() }),
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Verification failed.');
        far_showVerifyResult(json.data);
    } catch (e) {
        far_showVerify('warn', 'Could not check this printed copy: ' + far_esc(e.message));
    }
}

function far_showVerify(kind, html) {
    const el = $far('far-verify');
    const style = kind === 'ok'
        ? 'background:#e8f5e9;border:1px solid #66bb6a;color:#1b5e20;'
        : (kind === 'danger' ? 'background:#fdecea;border:1px solid #ef5350;color:#b71c1c;'
                             : 'background:#fff8e1;border:1px solid #ffca28;color:#8a6d00;');
    el.setAttribute('style', style + 'display:block;border-radius:8px;padding:12px 14px;margin:0 0 12px;font-size:13px;line-height:1.5;');
    el.innerHTML = html;
}

function far_showVerifyResult(d) {
    const who  = d.printed_by_name ? far_esc(d.printed_by_name) : 'someone';
    const when = d.printed_at ? new Date(String(d.printed_at).replace(' ', 'T')).toLocaleString('en-PH') : 'an earlier date';
    if (d.status === 'unchanged') {
        far_showVerify('ok', `<strong>✓ Unchanged.</strong> These figures still match the copy printed by ${who} on ${when}.`);
        return;
    }
    const cell = 'padding:3px 8px;border-top:1px solid #f0c0bc;';
    const rows = (Array.isArray(d.differences) ? d.differences : []).map(x =>
        `<tr><td style="${cell}">${far_esc(x.title)}</td><td style="${cell}">${far_esc(x.column)}</td>
            <td style="${cell}text-align:right;white-space:nowrap;">${far_esc(x.printed)}</td>
            <td style="${cell}text-align:right;white-space:nowrap;">${far_esc(x.current)}</td></tr>`).join('');
    far_showVerify('danger',
        `<strong>⚠ Figures changed.</strong> The numbers below differ from the copy printed by ${who} on ${when}.`
        + (rows ? `<table style="width:100%;border-collapse:collapse;margin-top:8px;font-size:12px;">
            <thead><tr style="text-align:left;">
                <th style="padding:3px 8px;">Row</th><th style="padding:3px 8px;">Column</th>
                <th style="padding:3px 8px;text-align:right;">Printed</th><th style="padding:3px 8px;text-align:right;">Now</th>
            </tr></thead><tbody>${rows}</tbody></table>` : ''));
}

/* ── The sheet (shared by the Excel file and its preview) ───────────────────────────────────── */
const FAR_KIND = {   // the GAD FAR export's looks: purple title, coloured group heading, purple total
    org:   { b: 1, sz: 12, h: 'center' },
    title: { b: 1, sz: 14, h: 'center' },
    sub:   { i: 1, sz: 10, h: 'center' },
    meta:  { sz: 10, h: 'left' },
    blank: {},
    head:  { b: 1, sz: 10, h: 'center', box: 1, wrap: 1 },
    item:  { sz: 10, box: 1, wrap: 1 },
    total: { b: 1, sz: 11, box: 1 },
    sumh:  { b: 1, sz: 10, h: 'center', box: 1 },
    sumv:  { b: 1, sz: 10, box: 1, h: 'right' },
    sig:   { b: 1, sz: 10, h: 'left' },
    sigl:  { sz: 10, h: 'left' },
};
const FAR_ROW_H = { org: 18, title: 22, head: 30, item: 28, total: 20, sig: 22 };
/* column → heading colours: Current Year Budget (PS … Total) orange · the payables lavender · Total / Grand Total red */
/* Look of one cell: { b, i, sz, h, box, wrap } from its row kind + column. */
function far_cellStyle(kind, c) {
    const st = { ...(FAR_KIND[kind] || {}) };
    if (kind === 'item' || kind === 'total') st.h = c === 0 ? 'left' : (c === 10 ? 'left' : 'right');
    if (kind === 'head' && c === 0) st.h = 'left';
    if (kind === 'sumv' && c === 0) st.h = 'left';
    return st;
}

/* The report as a grid: { grid[r][c], kinds[r], merges [[r1, c1, r2, c2]] (0-based, inclusive), over {"r,c": style override}, headEnd }. */
function far_sheet() {
    const rows = far_last.data || [], t = far_last.totals || {}, sm = far_last.summary || {}, N = FAR_N;
    const grid = [], kinds = [], merges = [], over = {};
    const add = (kind, cells) => { const r = cells.slice(); while (r.length < N) r.push(''); grid.push(r); kinds.push(kind); return grid.length - 1; };
    const band = (kind, text) => { const r = add(kind, [text]); merges.push([r, 0, r, N - 1]); };
    const money = (...v) => v.map(x => Number(x || 0));
    const amounts = r => money(r.ps, r.mooe, r.fin_exp, r.co, r.total, r.py_payable, r.cy_payable, r.payables, r.grand_total);

    band('org', 'NATIONAL HOUSING AUTHORITY');
    band('title', 'MONTHLY REPORT OF DISBURSEMENTS');
    band('sub', 'FAR No. 4   |   For the month of ' + far_periodEnd());
    band('meta', 'DEPARTMENT :');
    band('meta', 'AGENCY : NATIONAL HOUSING AUTHORITY');
    add('blank', []);

    // two-row heading: Particulars / Total / Grand Total / Remarks span both rows; "Current Year Budget" spans PS … Total, "Prior Year's Budget" the two payables
    const h1 = add('head', ['PARTICULARS', 'CURRENT YEAR BUDGET', '', '', '', '', "PRIOR YEAR'S BUDGET", '', 'TOTAL', 'GRAND TOTAL', 'REMARKS']);
    const h2 = add('head', ['', 'PS', 'MOOE', 'Fin. Exp', 'CO', 'TOTAL', "PRIOR YEAR'S ACCOUNTS PAYABLE", "CURRENT YEAR'S ACCOUNTS PAYABLE", '', '', '']);
    [[h1, 0, h2, 0], [h1, 1, h1, 5], [h1, 6, h1, 7], [h1, 8, h2, 8], [h1, 9, h2, 9], [h1, 10, h2, 10]].forEach(m => merges.push(m));

    rows.forEach(r => add('item', [far_rowName(r) + (far_rowSub(r) ? '\n' + far_rowSub(r) : ''), ...amounts(r), '']));
    add('total', ['TOTAL', ...amounts(t), '']);
    add('blank', []);

    // Summary: Previous Report / This Month / As of Date
    const s0 = add('meta', ['Summary:']);
    over[s0 + ',0'] = { b: 1 };
    const s1 = add('sumh', ['', 'Previous Report', '', 'This Month', '', 'As of Date', '']);
    const s2 = add('sumv', ['Actual Disbursements', Number(sm.previous || 0), '', Number(sm.this_month || 0), '', Number(sm.as_of || 0), '']);
    [[s1, 1, s1, 2], [s1, 3, s1, 4], [s1, 5, s1, 6], [s2, 1, s2, 2], [s2, 3, s2, 4], [s2, 5, s2, 6]].forEach(m => merges.push(m));
    add('blank', []);

    // signature blocks (names are filled in by hand)
    const sg1 = add('sig', []), sg2 = add('sigl', []), sg3 = add('sigl', []), sg4 = add('sigl', []);
    FAR_SIGNERS.forEach(b => {
        grid[sg1][b.from] = b.role;
        grid[sg3][b.from] = '______________________________';
        grid[sg4][b.from] = b.title;
        [sg1, sg2, sg3, sg4].forEach(r => merges.push([r, b.from, r, b.to]));
    });
    over[sg3 + ',0'] = over[sg3 + ',3'] = over[sg3 + ',7'] = { h: 'center' };

    return { grid, kinds, merges, over, headEnd: h2 + 1 };
}

/* ── Excel workbook (ExcelJS) ──────────────────────────────── */
function far_buildWorkbook() {
    const S = far_sheet();
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('FAR 4', {
        pageSetup: { paperSize: 9, orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0 },   // 9 = A4
    });
    ws.columns = [{ width: 46 }, { width: 15 }, { width: 15 }, { width: 15 }, { width: 15 }, { width: 16 }, { width: 18 }, { width: 18 }, { width: 16 }, { width: 18 }, { width: 16 }];
    const NUM = '#,##0.00;(#,##0.00);"-"';
    const thin = { style: 'thin', color: { argb: 'FFBFC7DB' } };

    S.grid.forEach((vals, r) => {
        const kind = S.kinds[r];
        const row = ws.addRow(vals);
        if (FAR_ROW_H[kind]) row.height = FAR_ROW_H[kind];
        vals.forEach((v, c) => {
            const st = { ...far_cellStyle(kind, c), ...(S.over[r + ',' + c] || {}) };
            const cell = row.getCell(c + 1);
            cell.font = { name: 'Calibri', size: st.sz || 10, bold: !!st.b, italic: !!st.i, color: { argb: 'FF000000' } };
            cell.alignment = { horizontal: st.h, vertical: kind === 'item' ? 'top' : 'middle', wrapText: !!st.wrap };
            if (st.box) cell.border = { top: thin, bottom: thin, left: thin, right: thin };
            if (typeof v === 'number') cell.numFmt = NUM;
        });
    });
    S.merges.forEach(([r1, c1, r2, c2]) => ws.mergeCells(r1 + 1, c1 + 1, r2 + 1, c2 + 1));
    ws.views = [{ state: 'frozen', ySplit: S.headEnd }];   // the header rows stay put
    return wb;
}

/* The Excel preview: the sheet model drawn as a spreadsheet (merged cells, fills, borders, number format as the file has them). */
function far_excelPreviewHtml() {
    const S = far_sheet();
    const money = v => {
        if (Math.abs(v) < 0.005) return '-';
        const s = Math.abs(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        return v < 0 ? `(${s})` : s;
    };
    const span = {}, covered = new Set();
    S.merges.forEach(([r1, c1, r2, c2]) => {
        span[r1 + ',' + c1] = [r2 - r1 + 1, c2 - c1 + 1];
        for (let r = r1; r <= r2; r++) for (let c = c1; c <= c2; c++) if (r !== r1 || c !== c1) covered.add(r + ',' + c);
    });
    const css = (st, kind) => [
        'color:#000', st.b && 'font-weight:700', st.i && 'font-style:italic',
        st.sz && 'font-size:' + st.sz + 'pt', st.h && 'text-align:' + st.h, st.box && 'border:1px solid #BFC7DB',
        kind === 'item' ? 'vertical-align:top' : (st.h === 'center' && 'vertical-align:middle'),
        kind === 'head' && 'height:26px', kind === 'title' && 'height:26px',
    ].filter(Boolean).join(';');

    const body = S.grid.map((vals, r) => {
        const kind = S.kinds[r];
        const cells = vals.map((v, c) => {
            if (covered.has(r + ',' + c)) return '';
            const [rs, cs] = span[r + ',' + c] || [1, 1];
            const isNum = typeof v === 'number';
            const st = { ...far_cellStyle(kind, c), ...(S.over[r + ',' + c] || {}) };
            const cls = (isNum ? 'n ' : '') + (kind === 'item' && typeof v === 'string' && v.includes('\n') ? 'w' : '');
            return `<td${rs > 1 ? ` rowspan="${rs}"` : ''}${cs > 1 ? ` colspan="${cs}"` : ''}${cls.trim() ? ` class="${cls.trim()}"` : ''} style="${css(st, kind)}">${isNum ? money(v) : far_esc(v)}</td>`;
        }).join('');
        return `<tr><td class="rn">${r + 1}</td>${cells}</tr>`;
    }).join('');

    const widths = [260, 100, 100, 100, 100, 110, 130, 130, 110, 120, 100];
    const letters = widths.map((_, c) => `<th>${String.fromCharCode(65 + c)}</th>`).join('');
    return `<table class="nha-xp-xl"><colgroup><col style="width:34px">${widths.map(w => `<col style="width:${w}px">`).join('')}</colgroup>`
        + `<thead><tr><th></th>${letters}</tr></thead><tbody>${body}</tbody></table>`;
}
</script>
