<?php
namespace PHPMaker2024\FIMS;
@session_start();

// far5-reports-page.php — FAR 5 Reports (PHPMaker page Far5Reportspage, view views/Far5Reportspage.php; Reports menu).
// DBM FAR No. 5: Quarterly Report of Revenues and Other Receipts (Official Receipts per revenue account, by month of the quarter) — read-only.
// API: GET {API.FIMS_URL}/far_report/far5?fiscal_year=YYYY&quarter=1-4 (app/routes/far_report.php → FarReportService::fetchFar5).
// Tables behind each figure: system_docs/general/FAR-ERD.md.
$_far_api = rtrim((string) Config('API.FIMS_URL'), '/');
$_far_api = preg_match('~/api$~', $_far_api) ? $_far_api : $_far_api . '/api';
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
    /* The page uses the kit of _shared/css/nha-fims.css (nha-fs, nha-summary, nha-filters, fims-report-table*, nha-pop*, nha-xp-*), as the
       Trial Balance page does; the kit carries the dark theme too. Only this page's Excel preview differs: a wider sheet (13 columns)
       and a fixed row-number column. */
    #far-root table.nha-xp-xl { min-width: 1700px; }
    #far-root table.nha-xp-xl td.rn { width: 34px; }
    #far-root table.nha-xp-xl td { white-space: nowrap; }
    #far-root table.nha-xp-xl td.w { white-space: pre-line; }
    #far-root .far-tgt { width: 130px; text-align: right; font: inherit; padding: 2px 6px; border: 1px solid var(--afims-border, #E4ECF2); border-radius: 4px; background: transparent; color: inherit; }
    #far-root table.far5 th { text-align: center; vertical-align: middle; }
    #far-root table.far5 td.far-lb1 { padding-left: 24px; }
    #far-root table.far5 td.far-lb2 { padding-left: 44px; }
    #far-root table.far5 tr.far-hd td { font-weight: 700; }
</style>

<div id="far-root" class="nha-root nha-fs">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6m4 6V7m4 10v-3M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
        </div>
        <div>
            <h1 class="app-page-title">FAR 5 · Quarterly Report of Revenues and Other Receipts</h1>
            <p class="app-page-subtitle">DBM Financial Accountability Report No. 5: what was collected per classification of revenue in each quarter (Collection Reports and Official Receipts), what was deposited, and the variance against the annual revenue target.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="Far5PrintHistoryPage" class="nha-btn-hdr" title="See every time FAR 5 was printed or downloaded, and check whether figures changed since">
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
                <h3 class="nha-modal-title" id="far-x-title">FAR 5</h3>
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
                    <iframe class="nha-xp-frame" id="far-x-frame" title="FAR 5 PDF preview" hidden></iframe>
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
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="far-unit">Amounts in</label>
                <select id="far-unit" class="nha-filter-select">
                    <option value="million">Million Pesos</option>
                    <option value="peso">Pesos</option>
                </select>
            </div>
        </div>
        <div style="display:flex; gap:8px;">
            <button type="button" class="nha-btn nha-btn-outline" id="far-excel-btn" title="Export FAR 5 to Excel (.xlsx) for the current filters" style="white-space:nowrap;">
                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M12 4v12m0 0l-4-4m4 4l4-4"/></svg>
                Excel
            </button>
            <button type="button" class="nha-btn" id="far-print-btn" title="Print FAR 5 for the current filters" style="white-space:nowrap;">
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
            <table class="nha-tbl fims-report-table far5">
                <thead>
                    <tr>
                        <th rowspan="2" style="text-align:left;">Classification / Sources of Revenue and Other Receipts</th><th rowspan="2">Revenue Target (Annual)</th>
                        <th colspan="5">Actual Revenue and Other Receipts Collections</th><th colspan="3">Cumulative Remittance / Deposits to Date</th><th colspan="2">Variance</th><th rowspan="2">Remarks</th>
                    </tr>
                    <tr>
                        <th>1st Quarter</th><th>2nd Quarter</th><th>3rd Quarter</th><th>4th Quarter</th><th>Total</th>
                        <th>Remittance to BTr</th><th>Deposited with AGDB</th><th>Total</th><th>Amount</th><th>%</th>
                    </tr>
                </thead>
                <tbody id="far-tbody">
                    <tr><td colspan="13"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
            </table>
        </div>
    </div>
    <p class="nha-fs-hint">Collections = the Collection Reports' Collection(s) lines (by report date) plus the Official Receipts (by OR date), per classification of the credited account: Business Income (4-02-02) · Service Income (4-02-01) · Income from Grants and Donations (4-04) · Other Income (any other 4-… revenue account) · Other Receipts (any account that is not revenue, and the 4-03 Assistance and Subsidy) · Deposited with AGDB = the Collection Reports' Deposit section (by the end of the period it covers) · Remittance to BTr has no record in the system · Revenue Target is typed here (kept in this browser, per fiscal year) · Variance = Total less Revenue Target · the report runs to the end of the chosen quarter.</p>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
const FAR_BASE = <?= json_encode($_far_api) ?>;
const FAR_API = FAR_BASE + '/far_report/far5';
const FAR_PRINT_API = FAR_BASE + '/print/far5';
const $far = id => document.getElementById(id);
/* The table / sheet follows the NHA FAR No. 5 sheet: 13 columns — Classification · Revenue Target · 1st–4th Quarter · Total · Remittance to BTr · Deposited with AGDB · Total ·
   Variance Amount · Variance % · Remarks. */
const FAR_N = 13;
const FAR_Q_LABEL = ['Q1 (Jan – Mar)', 'Q2 (Apr – Jun)', 'Q3 (Jul – Sep)', 'Q4 (Oct – Dec)'];
/* The form's rows (the server's Far5PrintService::LAYOUT): t = sec / sub / grp (headings) · leaf (a figure row, key = the line of the API's `lines`) · i = indent level */
const FAR_LAYOUT = [
    { t: 'sec', label: 'A. General Fund', i: 0 },
    { t: 'sub', label: '- Non-Tax', i: 0 },
    { t: 'grp', label: 'General Income from Operations', i: 1 },
    { t: 'leaf', key: 'business', label: 'Business Income', i: 2 },
    { t: 'leaf', key: 'service', label: 'Service Income', i: 2 },
    { t: 'leaf', key: 'grants', label: 'Income from Grants and Donations', i: 2 },
    { t: 'leaf', key: 'other_income', label: 'Other Income', i: 1 },
    { t: 'leaf', key: 'other_receipts', label: 'Other Receipts', i: 1 },
];

/* ── Helpers ─────────────────────────────────────────── */
function far_esc(v) { return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
const far_peso = v => '₱ ' + Number(v || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const far_unit = () => $far('far-unit').value === 'peso' ? 'peso' : 'million';
const far_scale = () => far_unit() === 'million' ? 1e6 : 1;
const far_qLabel = () => FAR_Q_LABEL[(+(far_last.quarter || $far('far-quarter').value) || 4) - 1];
const far_unitText = () => far_unit() === 'million' ? '(In Million Pesos)' : '(In Pesos)';
/* 1,234.56 — a negative in brackets, zero / empty as "-" (as the Excel number format does) */
function far_amt(v) {
    if (v === null || v === undefined || Math.abs(v) < 0.005) return '-';
    const s = Math.abs(v).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return v < 0 ? `(${s})` : s;
}
function far_pct(v) {
    if (v === null || v === undefined || Math.abs(v) < 0.00005) return '-';
    const s = (Math.abs(v) * 100).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + '%';
    return v < 0 ? `(${s})` : s;
}
function far_card(color, label, value, sub) {
    return `<div class="nha-sc nha-sc-${color}"><div class="nha-sc-top"><div>
        <div class="nha-sc-label">${far_esc(label)}</div><div class="nha-sc-val">${far_esc(value)}</div></div></div>
        <p class="nha-kpi-sub">${far_esc(sub)}</p></div>`;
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

/* ── Revenue targets: typed here, kept in this browser per fiscal year (pesos); the system has no source for them ── */
const far_tkey = () => 'far5_targets_' + ($far('far-fy').value || '');
function far_targets() { try { return JSON.parse(localStorage.getItem(far_tkey()) || '{}') || {}; } catch (e) { return {}; } }
function far_setTarget(key, pesos) {
    const t = far_targets();
    if (pesos) t[key] = pesos; else delete t[key];
    try { localStorage.setItem(far_tkey(), JSON.stringify(t)); } catch (e) { /* storage blocked: the target lasts until the page is reloaded */ }
}

/* ── Boot ─────────────────────────────────────────────── */
function far_boot() {
    const now = new Date(), y = now.getFullYear();
    $far('far-fy').innerHTML = [y + 1, y, y - 1, y - 2].map(v => `<option value="${v}"${v === y ? ' selected' : ''}>${v}</option>`).join('');
    $far('far-quarter').value = String(Math.floor(now.getMonth() / 3) + 1);
    ['far-fy', 'far-quarter'].forEach(id => $far(id).addEventListener('change', far_load));
    $far('far-unit').addEventListener('change', far_draw);
    $far('far-refresh').addEventListener('click', far_load);
    $far('far-tbody').addEventListener('change', e => {
        const inp = e.target.closest('.far-tgt');
        if (!inp) return;
        const v = String(inp.value).replace(/,/g, '').trim();
        far_setTarget(inp.dataset.key, v === '' || isNaN(+v) ? 0 : Math.round(+v * far_scale() * 100) / 100);
        far_draw();
    });
    far_applyUrlParams();   // Print History "Check for changes" opens this page on the printed filters
    far_bindExport();
    far_load().then(far_maybeVerify);   // if ?verifyLog=ID, compare the live figures against the printed snapshot
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', far_boot);
else far_boot();

/* ── Load ─────────────────────────────────────────────── */
let far_seq = 0;
let far_last = { fiscal_year: '', quarter: '', lines: null, summary: null };   // last loaded report, reused by the PDF / Excel export
async function far_load() {
    const seq = ++far_seq;
    window.PagePreloader?.show();
    far_hideError();
    $far('far-tbody').innerHTML = `<tr><td colspan="${FAR_N}"><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>`;
    try {
        const json = await far_fetch(FAR_API + '?' + new URLSearchParams({ fiscal_year: $far('far-fy').value, quarter: $far('far-quarter').value }));
        if (seq !== far_seq) return;   // a newer request (another year / quarter / refresh) is already running
        if (!json || !json.success) throw new Error(json?.message || 'Could not load the report.');
        far_last = json;
        far_draw();
    } catch (e) {
        if (seq !== far_seq) return;
        far_last = { fiscal_year: $far('far-fy').value, quarter: $far('far-quarter').value, lines: null, summary: null };   // nothing to export after a failed load
        $far('far-cards').innerHTML = '';
        $far('far-tbody').innerHTML = `<tr><td colspan="${FAR_N}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">Nothing to show.</span></div></td></tr>`;
        far_showError('Could not load data: ' + e.message);
    } finally {
        if (seq === far_seq) window.PagePreloader?.hide();
    }
}

/* ── The figures of a row, in the chosen unit ────────────────────────────────────────────────────────────────
   → [target, q1, q2, q3, q4, total, btr, agdb, deposits total, variance, variance %] (the three deposit figures only on the total row; % null without a target) */
function far_vals(target, qs, dep) {
    const sc = far_scale(), total = qs.reduce((s, v) => s + v, 0), variance = total - target;
    return [target / sc, ...qs.map(v => v / sc), total / sc,
        dep ? dep.btr / sc : null, dep ? dep.agdb / sc : null, dep ? (dep.btr + dep.agdb) / sc : null,
        variance / sc, Math.abs(target) > 0.004 ? variance / target : null];
}
/* the form's rows with their figures: [{ t, label, i, key?, vals | null }], TOTAL last */
function far_rows() {
    const lines = Object.fromEntries((far_last.lines || []).map(l => [l.key, l])), tg = far_targets(), sm = far_last.summary || {};
    let sumT = 0; const sumQ = [0, 0, 0, 0];
    const rows = FAR_LAYOUT.map(d => {
        if (d.t !== 'leaf') return { ...d, vals: null };
        const l = lines[d.key] || { q: [0, 0, 0, 0] }, t = Number(tg[d.key] || 0), q = l.q.map(Number);
        sumT += t; q.forEach((v, i) => { sumQ[i] += v; });
        return { ...d, vals: far_vals(t, q, null) };
    });
    rows.push({ t: 'total', label: 'TOTAL', i: 2, vals: far_vals(sumT, sumQ, { btr: Number(sm.btr || 0), agdb: Number(sm.agdb || 0) }) });
    return rows;
}
/* the payload of the PDF: what the server needs to rebuild the same rows (pesos) */
function far_payloadRows() {
    const tg = far_targets();
    return (far_last.lines || []).map(l => ({ key: l.key, target: Number(tg[l.key] || 0), q: l.q }));
}

/* ── Draw: cards + table ──────────────────────────────────────────────────────────────────────────────────── */
function far_draw() {
    if (!far_last.lines) return;
    const sm = far_last.summary || {}, lines = Object.fromEntries(far_last.lines.map(l => [l.key, l]));
    $far('far-cards').innerHTML =
        far_card('blue', 'Business Income', far_peso(lines.business?.total), "Collected to the quarter's end") +
        far_card('indigo', 'Service Income', far_peso(lines.service?.total), "Collected to the quarter's end") +
        far_card('navy', 'Total Collections', far_peso(sm.total), `${far_qLabel()} ${far_last.fiscal_year} · ${sm.entries || 0} collection / receipt lines`) +
        far_card('green', 'Deposited with AGDB', far_peso(sm.agdb), "Collection Reports' deposits");

    const unit = far_unit();
    const target = key => {
        const pesos = Number(far_targets()[key] || 0);
        const shown = pesos ? String(Math.round(pesos / far_scale() * 1e4) / 1e4) : '';
        return `<input type="number" step="any" class="far-tgt" data-key="${key}" value="${shown}" placeholder="0.00" title="Annual revenue target in ${unit === 'million' ? 'million pesos' : 'pesos'}">`;
    };
    const n = x => `<td class="text-end nha-mono fims-report-table-num">${far_amt(x)}</td>`;
    $far('far-tbody').innerHTML = far_rows().map(r => {
        const cls = r.i === 1 ? 'far-lb1' : r.i === 2 ? 'far-lb2' : '';
        if (!r.vals) return `<tr class="far-hd"><td class="${cls}" colspan="${FAR_N}">${far_esc(r.label)}</td></tr>`;
        const v = r.vals;
        return `<tr class="${r.t === 'total' ? 'fims-report-table-total-row' : 'fims-report-table-row'}"><td class="${cls}">${far_esc(r.label)}</td>`
            + (r.t === 'total' ? n(v[0]) : `<td class="text-end">${target(r.key)}</td>`)
            + n(v[1]) + n(v[2]) + n(v[3]) + n(v[4]) + n(v[5]) + n(v[6]) + n(v[7]) + n(v[8]) + n(v[9])
            + `<td class="text-end nha-mono fims-report-table-num">${far_pct(v[10])}</td><td></td></tr>`;
    }).join('');
}

/* ── Print / Excel: buttons → preview → Print / Download ─────────────────────────────────────────
   PDF   — the server renders it (POST /print/far5 → PrintService 'FAR5' → Far5PrintService, Dompdf, A4 landscape); the preview IS
           that PDF, so Print and Download give exactly what is shown.
   Excel — built here with ExcelJS from far_sheet(); the preview draws the SAME sheet model, so the two cannot drift.
   Look and structure follow the NHA FAR No. 5 sheet: title block, the grouped heading with its column numbers, A. General Fund → Non-Tax rows, TOTAL,
   the signature blocks. */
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

/* The file name stem both formats share: FAR-5_<year>-Q<n> (the server builds the same one for the PDF). */
const far_fileStem = () => 'FAR-5_' + far_last.fiscal_year + '-Q' + far_last.quarter;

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
    if (!far_last.lines) { alert('Nothing to export — load the report first.'); return; }
    if (format === 'xlsx' && !window.ExcelJS) { alert('Excel library failed to load. Check your internet connection and reload.'); return; }

    const my = ++far_x.seq;
    far_releaseFile();
    far_x.format = format === 'xlsx' ? 'xlsx' : 'pdf';
    const pdf = far_x.format === 'pdf';
    $far('far-x-title').textContent = 'FAR 5 — ' + (pdf ? 'PDF' : 'Excel');
    $far('far-x-info').textContent = 'Fiscal Year ' + far_last.fiscal_year + ' · ' + far_qLabel() + ' · ' + far_unitText().replace(/[()]/g, '');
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
        body: JSON.stringify({ fiscal_year: far_last.fiscal_year, quarter: far_last.quarter, unit: far_unit(), rows: far_payloadRows(), deposits: { btr: far_last.summary.btr, agdb: far_last.summary.agdb }, format: 'pdf' }),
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
   Backed by app/routes/far_print_log.php (fims.report_print_log, report_type 'FAR5'); the Print History page is Far5PrintHistoryPage.
   Note: the FAR reports are office-scoped (see far_report.php) — a copy is only comparable for a user who sees the same offices.
═══════════════════════════════════════════════════════════════ */
const FAR_LOG_API = FAR_BASE + '/far5/print-log';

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
const far_logQ = () => +(far_last.quarter || $far('far-quarter').value) || 4;
const far_hasData = () => !!far_last.lines;
const far_logFy = () => far_last.fiscal_year || null;
const far_logViewMode = () => 'q' + far_logQ();
const far_logPeriodTo = () => null;
const far_logTitle = () => 'FAR 5 — Fiscal Year ' + far_last.fiscal_year + ' — ' + FAR_LOG_Q[far_logQ() - 1];

/* The report title block, mirroring the printed one. */
function far_titleLines() {
    return [
        { text: 'NATIONAL HOUSING AUTHORITY', bold: true },
        { text: 'QUARTERLY REPORT OF REVENUES AND OTHER RECEIPTS', bold: true },
        { text: 'FAR No. 5   |   Fiscal Year ' + far_last.fiscal_year + '   |   ' + FAR_LOG_Q[far_logQ() - 1], bold: false },
    ];
}

/* The figures the server supplied, in pesos: the collections per quarter of each line + the deposits (far_last.lines / .summary). The Revenue Targets
   (typed in this browser) and the "Amounts in" unit are display settings, not figures of the books, so they are left out — otherwise they would trip the check.
   { title_lines, columns, rows:[{kind,title,values}] }; values line up with columns[1..]. */
function far_snapshot() {
    const columns = ['Classification / Sources of Revenue and Other Receipts', '1st Quarter', '2nd Quarter', '3rd Quarter', '4th Quarter', 'Total', 'Remittance to BTr', 'Deposited with AGDB'];
    const lines = Object.fromEntries((far_last.lines || []).map(l => [l.key, l])), sm = far_last.summary || {};
    const sum = [0, 0, 0, 0];
    const out = [];
    FAR_LAYOUT.forEach(d => {
        if (d.t !== 'leaf') { out.push({ kind: 'major', title: d.label, values: [] }); return; }
        const q = ((lines[d.key] || {}).q || [0, 0, 0, 0]).map(Number);
        q.forEach((v, i) => { sum[i] += v; });
        out.push({ kind: 'item', title: d.label, values: [...q, q.reduce((a, b) => a + b, 0)] });
    });
    out.push({ kind: 'total', title: 'TOTAL', values: [...sum, sum.reduce((a, b) => a + b, 0), Number(sm.btr) || 0, Number(sm.agdb) || 0] });
    return { title_lines: far_titleLines(), columns, rows: out };
}

/* Record one print / download. Never blocks or breaks the actual print — any failure is swallowed. */
async function far_recordPrint(action, format) {
    try {
        if (!far_hasData()) return;
        const payload = {
            report_type:  'FAR5',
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
const FAR_KIND = {   // the NHA FAR No. 5 sheet's looks: bold headings and total, indented figure rows
    title:  { b: 1, sz: 12, h: 'center' },
    formno: { b: 1, sz: 10, h: 'center', box: 1 },
    sub:    { i: 1, sz: 10, h: 'center' },
    meta:   { sz: 10, h: 'left' },
    blank:  {},
    head:   { b: 1, sz: 10, h: 'center', box: 1, wrap: 1 },
    num:    { i: 1, sz: 8, h: 'center', box: 1 },
    sec:    { b: 1, sz: 10, box: 1, h: 'left' },
    sub2:   { b: 1, sz: 10, box: 1, h: 'left' },
    grp:    { b: 1, sz: 10, box: 1, h: 'left', ind: 1 },
    leaf1:  { sz: 10, box: 1, h: 'left', ind: 1 },
    leaf2:  { sz: 10, box: 1, h: 'left', ind: 2 },
    total:  { b: 1, sz: 11, box: 1, h: 'left', ind: 2 },
    sig:    { b: 1, sz: 10, h: 'left' },
    sigl:   { sz: 10, h: 'left' },
};
const FAR_ROW_H = { title: 20, head: 30, sec: 16, sub2: 16, grp: 16, leaf1: 16, leaf2: 16, total: 20 };
const FAR_SIGNERS = [   // the three signature blocks of the sheet (names are filled in by hand)
    { role: 'CERTIFIED CORRECT:', title: 'Department Manager, Accounting Department', from: 0, to: 2 },
    { role: 'RECOMMENDING APPROVAL:', title: 'Group Manager, Financial Services Group', from: 3, to: 7 },
    { role: 'APPROVED BY:', title: 'General Manager', from: 8, to: 12 },
];
/* Look of one cell: { b, i, sz, h, box, wrap, ind } from its row kind + column (figures right-aligned). */
function far_cellStyle(kind, c) {
    const st = { ...(FAR_KIND[kind] || {}) };
    if (['leaf1', 'leaf2', 'total'].includes(kind) && c > 0) { st.h = 'right'; st.ind = 0; }
    if (['sec', 'sub2', 'grp'].includes(kind) && c > 0) st.ind = 0;
    if (kind === 'head' && c === 0) st.h = 'left';
    return st;
}
/* "2026-03-31" → "March 31, 2026" */
function far_longDate(iso) {
    const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(iso || '');
    return m ? new Date(+m[1], +m[2] - 1, +m[3]).toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }) : String(iso || '');
}

/* The report as a grid: { grid[r][c], kinds[r], merges [[r1, c1, r2, c2]] (0-based, inclusive), over {"r,c": style override}, pct Set("r,c"), headEnd }. */
function far_sheet() {
    const N = FAR_N, grid = [], kinds = [], merges = [], over = {}, pct = new Set();
    const add = (kind, cells) => { const r = cells.slice(); while (r.length < N) r.push(''); grid.push(r); kinds.push(kind); return grid.length - 1; };
    const band = (kind, text, to = N - 1) => { const r = add(kind, [text]); merges.push([r, 0, r, to]); return r; };

    const t = band('title', 'QUARTERLY REPORT OF REVENUES AND OTHER RECEIPTS', N - 2);
    grid[t][N - 1] = 'FAR No. 5'; over[t + ',' + (N - 1)] = FAR_KIND.formno;
    band('sub', 'As of the Year Ending ' + far_longDate(far_last.as_of));
    band('sub', far_unitText());
    add('blank', []);
    band('meta', 'DEPARTMENT :');
    band('meta', 'AGENCY : NATIONAL HOUSING AUTHORITY');
    add('blank', []);

    const h1 = add('head', ['CLASSIFICATION / SOURCES OF REVENUE AND OTHER RECEIPTS', 'REVENUE TARGET (Annual)', 'ACTUAL REVENUE AND OTHER RECEIPTS COLLECTIONS', '', '', '', '',
        'CUMULATIVE REMITTANCE/DEPOSITS TO DATE', '', '', 'VARIANCE', '', 'Remarks']);
    const h2 = add('head', ['', '', '1st Quarter', '2nd Quarter', '3rd Quarter', '4th Quarter', 'TOTAL', 'Remittance to BTr', 'Deposited with AGDB', 'Total', 'Amount', '%', '']);
    const h3 = add('num', ['1', '3', '4', '5', '6', '7', '8=(4+5+6+7)', '9', '10', '11=(9+10)', '12=(8-3)', '13=(12/3)', '14']);
    [[h1, 0, h2, 0], [h1, 1, h2, 1], [h1, 2, h1, 6], [h1, 7, h1, 9], [h1, 10, h1, 11], [h1, 12, h2, 12]].forEach(m => merges.push(m));

    far_rows().forEach(r => {
        if (!r.vals) { const k = r.t === 'sub' ? 'sub2' : r.t; add(k, [r.label]); merges.push([grid.length - 1, 0, grid.length - 1, N - 1]); return; }
        const v = r.vals, kind = r.t === 'total' ? 'total' : (r.i === 1 ? 'leaf1' : 'leaf2');
        const i = add(kind, [r.label, v[0], v[1], v[2], v[3], v[4], v[5], v[6] ?? '', v[7] ?? '', v[8] ?? '', v[9], v[10] === null ? '' : v[10], '']);
        if (v[10] !== null) pct.add(i + ',11');
    });
    add('blank', []);

    // signature blocks (names are filled in by hand)
    const sg1 = add('sig', []), sg2 = add('sigl', []), sg3 = add('sigl', []), sg4 = add('sigl', []);
    FAR_SIGNERS.forEach(b => {
        grid[sg1][b.from] = b.role;
        grid[sg3][b.from] = '______________________________';
        grid[sg4][b.from] = b.title;
        [sg1, sg2, sg3, sg4].forEach(r => merges.push([r, b.from, r, b.to]));
    });
    add('blank', []);
    band('meta', 'Note: From the Collection Reports and Official Receipts');

    return { grid, kinds, merges, over, pct, headEnd: h3 + 1 };
}

/* ── Excel workbook (ExcelJS) ──────────────────────────────── */
function far_buildWorkbook() {
    const S = far_sheet();
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('FAR 5', {
        pageSetup: { paperSize: 9, orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0 },   // 9 = A4
    });
    ws.columns = [{ width: 46 }, { width: 16 }, { width: 15 }, { width: 15 }, { width: 15 }, { width: 15 }, { width: 16 }, { width: 15 }, { width: 15 }, { width: 15 }, { width: 16 }, { width: 11 }, { width: 14 }];
    const NUM = '#,##0.00;(#,##0.00);"-"', PCT = '0.00%;(0.00%);"-"';
    const thin = { style: 'thin', color: { argb: 'FFBFC7DB' } };

    S.grid.forEach((vals, r) => {
        const kind = S.kinds[r];
        const row = ws.addRow(vals);
        if (FAR_ROW_H[kind]) row.height = FAR_ROW_H[kind];
        vals.forEach((v, c) => {
            const st = { ...far_cellStyle(kind, c), ...(S.over[r + ',' + c] || {}) };
            const cell = row.getCell(c + 1);
            cell.font = { name: 'Calibri', size: st.sz || 10, bold: !!st.b, italic: !!st.i, color: { argb: 'FF000000' } };
            cell.alignment = { horizontal: st.h, vertical: 'middle', wrapText: !!st.wrap, ...(st.ind ? { indent: st.ind } : {}) };
            if (st.box) cell.border = { top: thin, bottom: thin, left: thin, right: thin };
            if (typeof v === 'number') cell.numFmt = S.pct.has(r + ',' + c) ? PCT : NUM;
        });
    });
    S.merges.forEach(([r1, c1, r2, c2]) => ws.mergeCells(r1 + 1, c1 + 1, r2 + 1, c2 + 1));
    ws.views = [{ state: 'frozen', xSplit: 1, ySplit: S.headEnd }];   // the header rows and the Classification column stay put
    return wb;
}

/* The Excel preview: the sheet model drawn as a spreadsheet (merged cells, borders, number format as the file has them). */
function far_excelPreviewHtml() {
    const S = far_sheet();
    const span = {}, covered = new Set();
    S.merges.forEach(([r1, c1, r2, c2]) => {
        span[r1 + ',' + c1] = [r2 - r1 + 1, c2 - c1 + 1];
        for (let r = r1; r <= r2; r++) for (let c = c1; c <= c2; c++) if (r !== r1 || c !== c1) covered.add(r + ',' + c);
    });
    const css = (st, kind) => [
        'color:#000', st.b && 'font-weight:700', st.i && 'font-style:italic',
        st.sz && 'font-size:' + st.sz + 'pt', st.h && 'text-align:' + st.h, st.box && 'border:1px solid #BFC7DB',
        st.ind && 'padding-left:' + (6 + st.ind * 14) + 'px',
        st.h === 'center' && 'vertical-align:middle', kind === 'head' && 'height:30px', kind === 'title' && 'height:26px',
    ].filter(Boolean).join(';');

    const body = S.grid.map((vals, r) => {
        const kind = S.kinds[r];
        const cells = vals.map((v, c) => {
            if (covered.has(r + ',' + c)) return '';
            const [rs, cs] = span[r + ',' + c] || [1, 1];
            const isNum = typeof v === 'number';
            const st = { ...far_cellStyle(kind, c), ...(S.over[r + ',' + c] || {}) };
            const text = isNum ? (S.pct.has(r + ',' + c) ? far_pct(v) : far_amt(v)) : far_esc(v);
            return `<td${rs > 1 ? ` rowspan="${rs}"` : ''}${cs > 1 ? ` colspan="${cs}"` : ''}${isNum ? ' class="n"' : ''} style="${css(st, kind)}">${text}</td>`;
        }).join('');
        return `<tr><td class="rn">${r + 1}</td>${cells}</tr>`;
    }).join('');

    const widths = [260, 110, 100, 100, 100, 100, 110, 100, 110, 100, 110, 80, 100];
    const letters = widths.map((_, c) => `<th>${String.fromCharCode(65 + c)}</th>`).join('');
    return `<table class="nha-xp-xl"><colgroup><col style="width:34px">${widths.map(w => `<col style="width:${w}px">`).join('')}</colgroup>`
        + `<thead><tr><th></th>${letters}</tr></thead><tbody>${body}</tbody></table>`;
}
</script>
