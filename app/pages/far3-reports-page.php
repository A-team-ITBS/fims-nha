<?php
namespace PHPMaker2024\FIMS;
@session_start();

// far3-reports-page.php — FAR 3 Reports (PHPMaker page Far3ReportsPage, view views/Far3ReportsPage.php; Reports menu).
// DBM FAR No. 3: Aging of Due and Demandable Obligations (unpaid RFAs / LAAs as of a date) — read-only.
// API: GET {API.FIMS_URL}/far_report/far3?as_of=YYYY-MM-DD (app/routes/far_report.php → FarReportService::fetchFar3).
// Tables behind each figure: system_docs/general/FAR-ERD.md.
$_far_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_far_api = preg_match('~/api$~', $_far_api) ? $_far_api : $_far_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
    /* The page uses the kit of _shared/css/nha-fims.css (nha-fs, nha-summary, nha-filters, fims-report-table*, nha-pop*, nha-xp-*), as the
       Trial Balance page does; the kit carries the dark theme too. Only this page's Excel preview differs: a wider sheet (12 columns),
       a fixed row-number column, and two-line cells that keep their line break. */
    #far-root table.nha-xp-xl { min-width: 1900px; }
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
            <h1 class="app-page-title">FAR 3 · AGING OF DUE AND DEMANDABLE OBLIGATIONS</h1>
            <p class="app-page-subtitle">DBM Financial Accountability Report No. 3: the obligations (RFAs and LAAs) that are still unpaid on a date, grouped by how long they have been due.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="Far3PrintHistoryPage" class="nha-btn-hdr" title="See every time FAR 3 was printed or downloaded, and check whether figures changed since">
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
                <h3 class="nha-modal-title" id="far-x-title">FAR 3</h3>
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
                    <iframe class="nha-xp-frame" id="far-x-frame" title="FAR 3 PDF preview" hidden></iframe>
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
                <label class="nha-filter-label" for="far-quarter">Quarter</label>
                <select id="far-quarter" class="nha-filter-select">
                    <option value="1">Q1 (Jan – Mar)</option>
                    <option value="2">Q2 (Apr – Jun)</option>
                    <option value="3">Q3 (Jul – Sep)</option>
                    <option value="4">Q4 (Oct – Dec)</option>
                </select>
            </div>
        </div>
        <div style="display:flex; gap:8px;">
            <button type="button" class="nha-btn nha-btn-outline" id="far-excel-btn" title="Export FAR 3 to Excel (.xlsx) for the current filters" style="white-space:nowrap;">
                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M12 4v12m0 0l-4-4m4 4l4-4"/></svg>
                Excel
            </button>
            <button type="button" class="nha-btn" id="far-print-btn" title="Print FAR 3 for the current filters" style="white-space:nowrap;">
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
                <thead id="far-thead"></thead>
                <tbody id="far-tbody">
                    <tr><td colspan="12"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
                <tfoot id="far-tfoot"></tfoot>
            </table>
        </div>
    </div>
    <p class="nha-fs-hint">Grouped by program, then office · RFA Amount = what the RFA / LAA obligated, on the Date it was approved · Disbursement = its DV's share once Treasury has released it: Carry-over (obligated before this year) as of last 31 Dec and from 1 Jan to the chosen date, Current (obligated this year) before the chosen month and in it · Total = all disbursed · Accounts Payable = RFA Amount less Total · the cards above age the Accounts Payable from the day the PO delivery was accepted, else the day its IAR was opened, else the day the RFA / LAA was approved.</p>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
const FAR_BASE = <?= json_encode($_far_api) ?>;
const FAR_API = FAR_BASE + '/far_report/far3';
const FAR_PRINT_API = FAR_BASE + '/print/far3';
const $far = id => document.getElementById(id);
/* The table / sheet follows the GAD FAR 3 template: 12 columns — Project Site / Payee / Contractor · Particulars · RFA # · Date · SARO · RFA Amount ·
   DISBURSEMENT (Carry-over: as of 12/31 of last year | JAN–<month>; Current: JAN–<month before> | <month>) · Total · Accounts Payable.
   A banner / total row spans the first FAR_LABEL_SPAN columns with its label, then the 7 money columns follow. */
const FAR_N = 12, FAR_LABEL_SPAN = 5;
const FAR_MONEY_COLS = [5, 6, 7, 8, 9, 10, 11], FAR_DATE_COL = 3;
/* the 7 money columns' row fields, left to right */
const FAR_MONEY_KEYS = ['obligated_amount', 'disb_carry_prior', 'disb_carry_ytd', 'disb_current_prior', 'disb_current_month', 'paid_amount', 'amount'];
const FAR_MON = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
/* Period labels of the Disbursement block for an as-of date: "As of 12/31/2025" · JAN-MAR | JAN-FEB · MAR (the server's Far3PrintService builds the same). */
function far_periods(iso) {
    const m = /^(\d{4})-(\d{2})/.exec(iso || '') || [0, String(new Date().getFullYear()), String(new Date().getMonth() + 1)];
    const y = +m[1], mon = +m[2];
    return { prior: 'As of 12/31/' + (y - 1), co_ytd: mon === 1 ? 'JAN' : 'JAN-' + FAR_MON[mon - 1],
        cu_prior: mon === 1 ? '—' : mon === 2 ? 'JAN' : 'JAN-' + FAR_MON[mon - 2], cu_month: FAR_MON[mon - 1], fy: String(y) };
}
/* the table's three heading rows (the first six columns, Total and Accounts Payable span all three) */
function far_head(iso) {
    const p = far_periods(iso);
    return `<tr><th rowspan="3">Project Site / Payee / Contractor</th><th rowspan="3">Particulars</th><th rowspan="3">RFA #</th><th rowspan="3">Date</th><th rowspan="3">SARO</th>
        <th rowspan="3" class="text-end">RFA Amount</th><th colspan="4" class="text-center">D I S B U R S E M E N T</th><th rowspan="3" class="text-end">Total</th><th rowspan="3" class="text-end">Accounts Payable</th></tr>
        <tr><th colspan="2" class="text-center">CARRY - OVER</th><th colspan="2" class="text-center">C U R R E N T</th></tr>
        <tr><th class="text-end">${far_esc(p.prior)}</th><th class="text-end">${far_esc(p.co_ytd)}</th><th class="text-end">${far_esc(p.cu_prior)}</th><th class="text-end">${far_esc(p.cu_month)}</th></tr>`;
}

/* ── Helpers ─────────────────────────────────────────── */
function far_esc(v) { return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
const far_peso = v => '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
/* an empty amount shows "-" instead of ₱ 0.00, as on the Trial Balance */
const far_pesoOrDash = v => Math.abs(Number(v || 0)) < 0.005 ? '-' : far_peso(v);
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

/* The report date: the last day of the chosen quarter of the chosen fiscal year (the unpaid obligations as of then). */
const far_asof = () => $far('far-fy').value + ['-03-31', '-06-30', '-09-30', '-12-31'][(+$far('far-quarter').value || 1) - 1];

/* ── Boot ─────────────────────────────────────────────── */
function far_boot() {
    const n = new Date(), y = n.getFullYear();
    $far('far-fy').innerHTML = [y + 1, y, y - 1, y - 2].map(v => `<option value="${v}"${v === y ? ' selected' : ''}>${v}</option>`).join('');
    $far('far-quarter').value = String(Math.floor(n.getMonth() / 3) + 1);
    ['far-fy', 'far-quarter'].forEach(id => $far(id).addEventListener('change', far_load));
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
    $far('far-thead').innerHTML = far_head(far_asof());
    $far('far-tbody').innerHTML = `<tr><td colspan="${FAR_N}"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    $far('far-tfoot').innerHTML = '';
    try {
        const json = await far_fetch(FAR_API + '?' + new URLSearchParams({ as_of: far_asof() }));
        if (seq !== far_seq) return;   // a newer request (another date / refresh) is already running
        if (!json || !json.success) throw new Error(json?.message || 'Could not load the report.');
        far_render3(json);
    } catch (e) {
        if (seq !== far_seq) return;
        far_last = { as_of: far_asof(), data: [], totals: {} };   // nothing to export after a failed load
        $far('far-cards').innerHTML = '';
        $far('far-tbody').innerHTML = far_empty(FAR_N, 'Nothing to show.');
        far_showError('Could not load data: ' + e.message);
    } finally {
        if (seq === far_seq) window.PagePreloader?.hide();
    }
}

/* ── FAR 3 ────────────────────────────────────────────── */
let far_last = { as_of: '', data: [], totals: {} };   // last loaded report, reused by the PDF / Excel export
function far_render3(json) {
    far_last = json;
    const t = json.totals || {};
    $far('far-cards').innerHTML =
        far_card('green', '0 – 30 days', far_peso(t['0_30']), 'Recently due') +
        far_card('amber', '31 – 90 days', far_peso(t['31_90']), 'Follow up') +
        far_card('orange', '91 – 365 days', far_peso(t['91_365']), 'Overdue') +
        far_card('red', 'Over 1 year', far_peso(t.over_365), `Total unpaid: ${far_peso(t.total)} (${t.count || 0})`);

    const rows = json.data || [];
    $far('far-thead').innerHTML = far_head(json.as_of || far_asof());
    if (!rows.length) { $far('far-tbody').innerHTML = far_empty(FAR_N, 'No unpaid obligations on this date.'); return; }

    const itemRow = r => `<tr class="fims-report-table-row">
            <td>${far_esc(r.payee || '—')}${r.project_code ? `<div class="nha-td-sub">${far_esc(r.project_code)}</div>` : ''}</td>
            <td>${far_esc(r.particulars || '—')}</td>
            <td><code class="nha-code">${far_esc(r.allocation_number || r.request_referrence_no)}</code>
                <div class="nha-td-sub">${far_esc(r.allocation_type || '')}</div></td>
            <td class="nha-td-date">${far_esc(r.obligated_date)}</td>
            <td>${far_esc(r.saro_no || '—')}</td>
            ${FAR_MONEY_KEYS.map(k => far_num(r[k])).join('')}</tr>`;
    const sumRow = (cls, label, s) => `<tr class="${cls}"><td colspan="${FAR_LABEL_SPAN}">${far_esc(label)}</td>${s.map(far_num).join('')}</tr>`;

    // Program banner (with its total) → Office banner → its rows → Office total, as in the GAD FAR 3; the kit's report-table rows, as in the Trial Balance
    $far('far-tbody').innerHTML = far_group(rows).map(p =>
        sumRow('fims-report-table-major-row', p.program, p.tot)
        + p.regions.map(g =>
            `<tr class="fims-report-table-group-row"><td colspan="${FAR_N}">${far_esc(g.region)}</td></tr>`
            + g.rows.map(itemRow).join('')
            + sumRow('fims-report-table-subtotal-row', 'Total ' + g.region, g.tot)).join('')
    ).join('');
    $far('far-tfoot').innerHTML = sumRow('fims-report-table-total-row', 'Total (' + (t.count != null ? t.count : rows.length) + ')', far_sum(rows));
}

/* Rows → [{ program, tot, regions: [{ region, tot, rows }] }], programs and regions A–Z (the GAD FAR 3 groups by Program → Region). */
/* the 7 money columns added up: [RFA Amount, carry-over prior, carry-over this year, current before the month, current month, Total, Accounts Payable] */
const far_sum = rs => FAR_MONEY_KEYS.map(k => rs.reduce((s, r) => s + Number(r[k] || 0), 0));
function far_group(rows) {
    const progs = new Map();
    rows.forEach(r => {
        const p = String(r.program_code || 'No program').toUpperCase(), g = r.rc_name || 'No office';
        if (!progs.has(p)) progs.set(p, new Map());
        if (!progs.get(p).has(g)) progs.get(p).set(g, []);
        progs.get(p).get(g).push(r);
    });
    const az = (a, b) => a[0].localeCompare(b[0]);
    return [...progs.entries()].sort(az).map(([program, regs]) => {
        const regions = [...regs.entries()].sort(az).map(([region, rs]) => ({ region, rows: rs, tot: far_sum(rs) }));
        return { program, regions, tot: far_sum(regions.flatMap(g => g.rows)) };
    });
}

/* ── Print / Excel: buttons → preview → Print / Download ─────────────────────────────────────────
   PDF   — the server renders it (POST /print/far3 → PrintService 'FAR3' → Far3PrintService, Dompdf, A4 landscape); the preview IS
           that PDF, so Print and Download give exactly what is shown.
   Excel — built here with ExcelJS from far_sheet(); the preview draws the SAME sheet model, so the two cannot drift.
   Look and structure follow the GAD FAR 3 template: its title block, the three-row Disbursement heading, Program → Office banner rows with
   totals, a GRAND TOTAL row. */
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

/* The file name stem both formats share: FAR-3_<date> (the server builds the same one for the PDF). */
const far_fileStem = () => 'FAR-3_' + (far_last.as_of || far_asof());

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
    if (!(far_last.data || []).length) { alert('Nothing to export — FAR 3 has no unpaid obligations on this date.'); return; }
    if (format === 'xlsx' && !window.ExcelJS) { alert('Excel library failed to load. Check your internet connection and reload.'); return; }

    const my = ++far_x.seq;
    far_releaseFile();
    far_x.format = format === 'xlsx' ? 'xlsx' : 'pdf';
    const pdf = far_x.format === 'pdf';
    $far('far-x-title').textContent = 'FAR 3 — ' + (pdf ? 'PDF' : 'Excel');
    $far('far-x-info').textContent = 'Unpaid as of ' + far_last.as_of;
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
        body: JSON.stringify({ as_of: far_last.as_of, rows: far_last.data, format: 'pdf' }),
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
   Backed by app/routes/far_print_log.php (fims.report_print_log, report_type 'FAR3'); the Print History page is Far3PrintHistoryPage.
   Note: the FAR reports are office-scoped (see far_report.php) — a copy is only comparable for a user who sees the same offices.
═══════════════════════════════════════════════════════════════ */
const FAR_LOG_API = FAR_BASE + '/far3/print-log';

/* Honour fiscal_year / quarter from the URL so a link can open the page on an exact scope (Print History verify). */
function far_applyUrlParams() {
    const q = new URLSearchParams(location.search);
    const fy = q.get('fiscal_year');
    if (fy && /^\d{4}$/.test(fy)) {
        const sel = $far('far-fy');
        if (![...sel.options].some(o => o.value === fy)) sel.add(new Option(fy, fy));   // an older year than the list offers
        sel.value = fy;
    }
    const qt = q.get('quarter');
    if (qt && /^[1-4]$/.test(qt)) $far('far-quarter').value = qt;
}

const FAR_LOG_Q = ['Q1 (Jan – Mar)', 'Q2 (Apr – Jun)', 'Q3 (Jul – Sep)', 'Q4 (Oct – Dec)'];
/* FAR 3 is "as of" the last day of a quarter: the year and the quarter come from that date. */
const far_logAsOf = () => far_last.as_of || far_asof();
const far_logFy = () => (far_logAsOf().match(/^\d{4}/) || [null])[0];
const far_logQ = () => Math.ceil((+(far_logAsOf().slice(5, 7)) || 12) / 3);
const far_hasData = () => (far_last.data || []).length > 0;
const far_logViewMode = () => 'q' + far_logQ();
const far_logPeriodTo = () => far_logAsOf();
const far_logTitle = () => 'FAR 3 — Aging of Due and Demandable Obligations — as of ' + far_longDate(far_logAsOf());

/* The report title block, mirroring the printed one. */
function far_titleLines() {
    return [
        { text: 'NATIONAL HOUSING AUTHORITY', bold: true },
        { text: 'AGING OF DUE AND DEMANDABLE OBLIGATIONS', bold: true },
        { text: 'As of the ' + far_longDate(far_logAsOf()).toUpperCase(), bold: false },
        { text: 'Form: FAR 3   |   FY ' + far_logFy(), bold: false },
    ];
}

/* The figures on screen as the snapshot the audit trail stores — the same rows and groups as the table / PDF / Excel (far_last, far_group).
   { title_lines, columns, rows:[{kind,title,values}] }; values line up with columns[1..] (text values are kept as typed). */
function far_snapshot() {
    const columns = ['Project Site / Payee / Contractor', 'Particulars', 'RFA #', 'Date', 'SARO', 'RFA Amount',
        'Disbursement: carry-over, prior years', 'Disbursement: carry-over, this year to date', 'Disbursement: current, before the month',
        'Disbursement: current, the month', 'Total', 'Accounts Payable'];
    const rows = far_last.data || [];
    const blank = ['', '', '', ''];
    const out = [];
    far_group(rows).forEach(p => {
        out.push({ kind: 'major', title: p.program, values: [] });
        p.regions.forEach(g => {
            out.push({ kind: 'major', title: g.region, values: [] });
            g.rows.forEach(r => out.push({ kind: 'item', title: (r.payee || '—') + (r.project_code ? ' (' + r.project_code + ')' : ''),
                values: [r.particulars || '—', r.allocation_number || r.request_referrence_no || '—', r.obligated_date || '', r.saro_no || '—',
                    ...FAR_MONEY_KEYS.map(k => Number(r[k]) || 0)] }));
            out.push({ kind: 'subtotal', title: 'Total ' + g.region, values: [...blank, ...g.tot] });
        });
    });
    out.push({ kind: 'total', title: 'GRAND TOTAL', values: [...blank, ...far_sum(rows)] });
    return { title_lines: far_titleLines(), columns, rows: out };
}

/* Record one print / download. Never blocks or breaks the actual print — any failure is swallowed. */
async function far_recordPrint(action, format) {
    try {
        if (!far_hasData()) return;
        const payload = {
            report_type:  'FAR3',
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
const FAR_KIND = {   // the GAD FAR export's looks: lavender program row, softer region row, heavier total
    org:   { b: 1, sz: 12, h: 'center' },
    title: { b: 1, sz: 14, h: 'center' },
    sub:   { i: 1, sz: 10, h: 'center' },
    meta:  { sz: 10, h: 'left' },
    blank: {},
    head:  { b: 1, sz: 10, h: 'center', box: 1, wrap: 1 },
    prog:  { b: 1, sz: 10, box: 1, wrap: 1 },
    reg:   { b: 1, sz: 10, box: 1, wrap: 1 },
    item:  { sz: 10, box: 1, wrap: 1 },
    sumr:  { b: 1, sz: 10, box: 1 },
    total: { b: 1, sz: 11, box: 1 },
};
const FAR_ROW_H = { org: 18, title: 22, head: 24, prog: 18, reg: 16, item: 30, sumr: 16, total: 20 };
/* Look of one cell: { b, i, sz, h, box, wrap } from its row kind + column. */
function far_cellStyle(kind, c) {
    const st = { ...(FAR_KIND[kind] || {}) };
    if (['item', 'prog', 'sumr', 'total'].includes(kind)) {
        st.h = FAR_MONEY_COLS.includes(c) ? 'right' : c === FAR_DATE_COL ? 'center' : 'left';
    }
    if (kind === 'head' && c <= 1) st.h = 'left';
    return st;
}
/* "2026-03-31" → "March 31, 2026" */
function far_longDate(iso) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || '');
    return m ? new Date(+m[1], +m[2] - 1, +m[3]).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }) : String(iso || '');
}

/* The report as a grid: { grid[r][c], kinds[r], merges [[r1, c1, r2, c2]] (0-based, inclusive), over {"r,c": style override}, headEnd }. */
function far_sheet() {
    const rows = far_last.data || [], t = far_last.totals || {}, N = FAR_N;
    const grid = [], kinds = [], merges = [], over = {};
    const add = (kind, cells) => { const r = cells.slice(); while (r.length < N) r.push(''); grid.push(r); kinds.push(kind); return grid.length - 1; };
    const band = (kind, text) => { const r = add(kind, [text]); merges.push([r, 0, r, N - 1]); };

    const P = far_periods(far_last.as_of), asOf = far_longDate(far_last.as_of).toUpperCase();
    band('org', 'NATIONAL HOUSING AUTHORITY');
    band('title', 'AGING OF DUE AND DEMANDABLE OBLIGATIONS');
    band('sub', 'As of the ' + asOf);
    band('sub', 'Form: FAR 3   |   FY ' + P.fy);
    // the template's meta lines; the app holds no Department / Organization Code / Funding Source Code, so those print "—"
    ['Department: —', 'Agency: NATIONAL HOUSING AUTHORITY', 'Operating Unit: NO OBLIGATIONS/DEOBLIGATIONS as of ' + asOf,
        'Organization Code (UACS): —', 'Funding Source Code (as clustered): —'].forEach(t => band('meta', t));
    add('blank', []);

    // three heading rows, as the template: columns A–F, Total and Accounts Payable span all three; DISBURSEMENT → CARRY-OVER / CURRENT → the four periods
    const h1 = add('head', ['Project Site / Payee / Contractor', 'Particulars', 'RFA #', 'Date', 'SARO', 'RFA Amount', 'D I S B U R S E M E N T', '', '', '', 'Total', 'Accounts Payable']);
    const h2 = add('head', ['', '', '', '', '', '', 'CARRY - OVER', '', 'C U R R E N T', '', '', '']);
    const h3 = add('head', ['', '', '', '', '', '', P.prior, P.co_ytd, P.cu_prior, P.cu_month, '', '']);
    [0, 1, 2, 3, 4, 5, 10, 11].forEach(c => merges.push([h1, c, h3, c]));
    merges.push([h1, 6, h1, 9], [h2, 6, h2, 7], [h2, 8, h2, 9]);
    const h = h3;

    // a banner / total row: the label merged over the first FAR_LABEL_SPAN columns, then the 7 money columns
    const sumRow = (kind, label, s) => {
        const r = add(kind, [label, '', '', '', '', ...s.map(v => Number(v.toFixed(2)))]);
        merges.push([r, 0, r, FAR_LABEL_SPAN - 1]);
    };
    far_group(rows).forEach(p => {
        sumRow('prog', p.program, p.tot);
        p.regions.forEach(g => {
            band('reg', g.region);
            g.rows.forEach(r => add('item', [
                (r.payee || '—') + (r.project_code ? '\n' + r.project_code : ''), r.particulars || '—',
                (r.allocation_number || r.request_referrence_no || '—') + (r.allocation_type ? '\n' + r.allocation_type : ''),
                r.obligated_date || '', r.saro_no || '—', ...FAR_MONEY_KEYS.map(k => Number(r[k] || 0)),
            ]));
            sumRow('sumr', 'Total ' + g.region, g.tot);
        });
    });
    sumRow('total', 'GRAND TOTAL (' + (t.count != null ? t.count : rows.length) + ')', far_sum(rows));

    return { grid, kinds, merges, over, headEnd: h + 1 };
}

/* ── Excel workbook (ExcelJS) ──────────────────────────────── */
function far_buildWorkbook() {
    const S = far_sheet();
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('FAR 3', {
        pageSetup: { paperSize: 9, orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0 },   // 9 = A4
    });
    ws.columns = [{ width: 38 }, { width: 34 }, { width: 18 }, { width: 12 }, { width: 18 }, { width: 18 }, { width: 18 }, { width: 16 }, { width: 16 }, { width: 16 }, { width: 18 }, { width: 18 }];
    const NUM = '#,##0.00;(#,##0.00);"-"';
    const thin = { style: 'thin', color: { argb: 'FFBFC7DB' } };
    const HEIGHT = FAR_ROW_H;

    S.grid.forEach((vals, r) => {
        const kind = S.kinds[r];
        const row = ws.addRow(vals);
        if (HEIGHT[kind]) row.height = HEIGHT[kind];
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
        kind === 'head' && 'height:24px', kind === 'title' && 'height:26px',
    ].filter(Boolean).join(';');

    const body = S.grid.map((vals, r) => {
        const kind = S.kinds[r];
        const cells = vals.map((v, c) => {
            if (covered.has(r + ',' + c)) return '';
            const [rs, cs] = span[r + ',' + c] || [1, 1];
            const isNum = typeof v === 'number';
            const st = { ...far_cellStyle(kind, c), ...(S.over[r + ',' + c] || {}) };
            const cls = (isNum ? 'n ' : '') + (kind === 'item' && typeof v === 'string' && v.includes('\n') ? 'w' : '');
            const text = isNum ? money(v) : far_esc(v);
            return `<td${rs > 1 ? ` rowspan="${rs}"` : ''}${cs > 1 ? ` colspan="${cs}"` : ''}${cls.trim() ? ` class="${cls.trim()}"` : ''} style="${css(st, kind)}">${text}</td>`;
        }).join('');
        return `<tr><td class="rn">${r + 1}</td>${cells}</tr>`;
    }).join('');

    const widths = [230, 210, 120, 90, 120, 130, 130, 120, 120, 120, 130, 130];
    const letters = widths.map((_, c) => `<th>${String.fromCharCode(65 + c)}</th>`).join('');
    return `<table class="nha-xp-xl"><colgroup><col style="width:34px">${widths.map(w => `<col style="width:${w}px">`).join('')}</colgroup>`
        + `<thead><tr><th></th>${letters}</tr></thead><tbody>${body}</tbody></table>`;
}
</script>
