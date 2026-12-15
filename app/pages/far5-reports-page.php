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
    #far-root .far-about { display: flex; gap: 12px; align-items: flex-start; margin: 0 0 14px; padding: 12px 16px; border-radius: 10px;
        background: var(--afims-primary-soft, #EAF0FB); border: 1px solid var(--afims-border, #E4ECF2); font-size: 13px; line-height: 1.55;
        color: var(--afims-text, #1A1B21); }
    #far-root .far-about b { display: block; font-size: 14px; margin-bottom: 2px; }
    #far-root .far-about .far-badge { flex-shrink: 0; padding: 4px 10px; border-radius: 6px; font-weight: 700; font-size: 12px;
        background: var(--afims-heading-fill, #000E3E); color: #fff; }
    #far-root .far-summary { display: grid; grid-template-columns: repeat(4, 1fr); gap: 12px; margin-bottom: 14px; }
    @media (max-width: 900px) { #far-root .far-summary { grid-template-columns: repeat(2, 1fr); } }
    #far-root .nha-tbl th, #far-root .nha-tbl td { white-space: nowrap; }
    /* FAR tables: bigger than the shared 11px / 12px — grows from .875rem (narrow screens) to 1rem (wide screens) */
    /* !important + the full table.nha-tbl path: the shared .nha-root .nha-tbl th / td sizes (11px / 12px) kept winning */
    #far-root table.nha-tbl,
    #far-root table.nha-tbl > thead > tr > th,
    #far-root table.nha-tbl > tbody > tr > td,
    #far-root table.nha-tbl > tfoot > tr > td { font-size: clamp(.875rem, .8rem + .2vw, 1rem) !important; }
    #far-root table.nha-tbl :is(.nha-td-sub, .nha-mono) { font-size: .85em !important; }
    @media print {
        #far-root table.nha-tbl > thead > tr > th,
        #far-root table.nha-tbl > tbody > tr > td,
        #far-root table.nha-tbl > tfoot > tr > td { font-size: 10px !important; }
    }
    #far-root .nha-tbl td.num, #far-root .nha-tbl th.num { text-align: right; font-variant-numeric: tabular-nums; }
    #far-root .nha-tbl tfoot td { font-weight: 700; background: var(--afims-surface-subtle, #F4F7FA); border-top: 2px solid var(--afims-border, #E4ECF2); }
    #far-root .far-neg { color: var(--afims-danger, #DC3545); }
    #far-root .far-zero { color: var(--afims-text-disabled, #A9AAB8); }
    #far-root .far-note { font-size: 12px; color: var(--afims-text-muted, #62657E); margin: 8px 2px 0; }
    #far-root .far-print-title { display: none; text-align: center; margin-bottom: 14px; font-weight: 700; line-height: 1.6; }

    html.afims-dark[data-bs-theme="dark"] #far-root .far-about { background: #0F2456; border-color: #2E3656; color: #E4ECF2; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-about .far-badge { background: #3861BC; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl tfoot td { background: var(--afims-surface-subtle, #22294A); color: #fff; border-color: var(--afims-border-strong, #4A5270); }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-neg { color: #F87171; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-zero { color: #6B7390; }
    html.afims-dark[data-bs-theme="dark"] #far-root { color-scheme: dark; }
    /* filters: the selects took the browser's light defaults */
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-filter-select {
        background-color: var(--afims-surface, #1A1F38) !important; border-color: var(--afims-border-strong, #4A5270) !important; color: #E4ECF2 !important; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-filter-select option { background: var(--afims-surface, #1A1F38); color: #E4ECF2; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-filter-select:focus {
        border-color: #3861BC !important; box-shadow: 0 0 0 3px rgba(56,97,188,.3); outline: none; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-filter-label { color: #AAAFBE; }
    /* table: body text, header, sub lines, row borders */
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl td { color: #E4ECF2; border-color: #2E3656; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl thead th { background: #1B2B6B; color: #FFFFFF; border-color: #2E4A8F; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl tbody tr:hover td { background: rgba(56,97,188,.12); }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-mono { color: #94AADB; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-note { color: #9AA3B5; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-about b { color: #FFFFFF; }
    /* header buttons on the navy banner */
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-btn-hdr { background: rgba(255,255,255,.12); border-color: rgba(255,255,255,.28); color: #FFFFFF; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-btn-hdr:hover { background: rgba(255,255,255,.22); }

    @media print {
        #far-root .far-print-title { display: block; }
        #far-root .nha-tbl th, #far-root .nha-tbl td { font-size: 10px; padding: 4px 6px; }
    }
</style>

<div id="far-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6m4 6V7m4 10v-3M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
        </div>
        <div>
            <h1 class="app-page-title">FAR 5 · Quarterly Receipts</h1>
            <p class="app-page-subtitle">DBM Financial Accountability Report No. 5: the money collected through Official Receipts, per revenue account, for each month of a quarter.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="far-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- ── WHAT THIS REPORT SHOWS ─────────────────────────── -->
    <div class="far-about no-print">
        <span class="far-badge">FAR 5</span>
        <div><b>Quarterly Report of Revenues and Other Receipts</b>Money collected through Official Receipts, per revenue account, for each month of the quarter.</div>
    </div>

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
        <button id="far-print" type="button" class="nha-btn-hdr" title="Print this report" style="white-space:nowrap;">
            <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4H7v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
            Print
        </button>
    </div>

    <!-- ── SUMMARY CARDS ──────────────────────────────────── -->
    <div class="far-summary" id="far-cards"></div>

    <!-- ── REPORT TABLE ───────────────────────────────────── -->
    <div class="far-print-title" id="far-print-title"></div>
    <div class="nha-table-wrap">
        <div class="nha-tbl-scroll">
            <table class="nha-tbl">
                <thead id="far-thead"></thead>
                <tbody id="far-tbody">
                    <tr><td><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>
                </tbody>
                <tfoot id="far-tfoot"></tfoot>
            </table>
        </div>
    </div>
    <p class="far-note">Year to date = every Official Receipt from January up to the end of the chosen quarter.</p>
</div>

<script>
const FAR_API = <?= json_encode($_far_api) ?> + '/far_report/far5';
const $far = id => document.getElementById(id);

/* ── Helpers ─────────────────────────────────────────── */
function far_esc(v) { return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
function far_money(v) {
    const n = Number(v || 0);
    const s = '₱' + Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? `<span class="far-neg">(${s})</span>` : (n === 0 ? `<span class="far-zero">${s}</span>` : s);
}
const far_num = v => `<td class="num">${far_money(v)}</td>`;
function far_card(color, label, value, sub) {
    return `<div class="nha-sc nha-sc-${color}"><div class="nha-sc-top"><div>
        <div class="nha-sc-label">${far_esc(label)}</div><div class="nha-sc-val">${value}</div></div></div>
        <p class="nha-kpi-sub">${far_esc(sub)}</p></div>`;
}
function far_empty(cols, msg = 'No data for the selected period.') {
    return `<tr><td colspan="${cols}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${msg}</span></div></td></tr>`;
}
function far_fetch(url) {
    const headers = {};
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', headers }).then(r => r.json());
}

/* ── Boot ─────────────────────────────────────────────── */
function far_boot() {
    const now = new Date();
    const y = now.getFullYear();
    $far('far-fy').innerHTML = [y + 1, y, y - 1, y - 2].map(v => `<option value="${v}"${v === y ? ' selected' : ''}>${v}</option>`).join('');
    $far('far-quarter').value = String(Math.floor(now.getMonth() / 3) + 1);

    ['far-fy', 'far-quarter'].forEach(id => $far(id).addEventListener('change', far_load));
    $far('far-refresh').addEventListener('click', far_load);
    $far('far-print').addEventListener('click', () => window.print());
    far_load();
}
if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', far_boot);
else far_boot();

/* ── Load ─────────────────────────────────────────────── */
let far_seq = 0;
async function far_load() {
    const seq = ++far_seq;
    $far('far-tbody').innerHTML = '<tr><td><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';
    $far('far-tfoot').innerHTML = '';
    try {
        const json = await far_fetch(FAR_API + '?' + new URLSearchParams({ fiscal_year: $far('far-fy').value, quarter: $far('far-quarter').value }));
        if (seq !== far_seq) return;   // a newer request (another quarter / refresh) is already running
        if (!json || !json.success) throw new Error(json?.message || 'Could not load the report.');
        far_render5(json);
        $far('far-print-title').innerHTML = `National Housing Authority<br>FAR 5 — Quarterly Report of Revenues and Other Receipts<br>
            <span style="font-weight:400">${far_esc(`Q${json.quarter} (${json.months.join(', ')}) ${json.fiscal_year}`)}</span>`;
    } catch (e) {
        if (seq !== far_seq) return;
        $far('far-cards').innerHTML = '';
        $far('far-thead').innerHTML = '';
        $far('far-tbody').innerHTML = far_empty(1, far_esc(e.message));
    }
}

/* ── FAR 5 ────────────────────────────────────────────── */
function far_render5(json) {
    const t = json.totals || {};
    const m = json.months || ['Month 1', 'Month 2', 'Month 3'];
    $far('far-cards').innerHTML =
        far_card('blue', m[0], far_money(t.month1), 'Collected') +
        far_card('indigo', m[1], far_money(t.month2), 'Collected') +
        far_card('navy', 'Quarter Total', far_money(t.quarter_total), `Q${json.quarter} ${json.fiscal_year}`) +
        far_card('green', 'Year to Date', far_money(t.year_to_date), `${t.receipts || 0} official receipts`);

    $far('far-thead').innerHTML = `<tr><th>Revenue Account</th><th class="num">${far_esc(m[0])}</th><th class="num">${far_esc(m[1])}</th>
        <th class="num">${far_esc(m[2])}</th><th class="num">Quarter Total</th><th class="num">Year to Date</th></tr>`;
    const cols = r => far_num(r.month1) + far_num(r.month2) + far_num(r.month3) + far_num(r.quarter_total) + far_num(r.year_to_date);
    const rows = json.data || [];
    if (!rows.length) { $far('far-tbody').innerHTML = far_empty(6, 'No collections for the selected period.'); return; }

    $far('far-tbody').innerHTML = rows.map(r => `<tr><td><span class="nha-mono">${far_esc(r.account_code || '—')}</span> ${far_esc(r.account_title || '')}</td>${cols(r)}</tr>`).join('');
    $far('far-tfoot').innerHTML = `<tr><td>TOTAL</td>${cols(t)}</tr>`;
}
</script>
