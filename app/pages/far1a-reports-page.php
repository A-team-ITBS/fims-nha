<?php
namespace PHPMaker2024\FIMS;
@session_start();

// far1a-reports-page.php — FAR 1-A Reports (PHPMaker page Far1aReportsPage, view views/Far1aReportsPage.php; Reports menu).
// FAR No. 1-A, the FAR 1 figures by Object of Expenditure (PS / MOOE / CO / Others) — read-only.
// API: GET {API.FIMS_URL}/far_report/far1a?fiscal_year=YYYY (app/routes/far_report.php → FarReportService::fetchFar1a).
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
    #far-root .nha-tbl td.num, #far-root .nha-tbl th.num { text-align: right; font-variant-numeric: tabular-nums; }
    #far-root .far-section td { background: var(--afims-surface-subtle, #F4F7FA); font-weight: 700; text-transform: uppercase; font-size: 12px; }
    #far-root .far-subtotal td { font-weight: 700; border-top: 1px solid var(--afims-border, #E4ECF2); }
    #far-root .nha-tbl tfoot td { font-weight: 700; background: var(--afims-surface-subtle, #F4F7FA); border-top: 2px solid var(--afims-border, #E4ECF2); }
    #far-root .far-neg { color: var(--afims-danger, #DC3545); }
    #far-root .far-zero { color: var(--afims-text-disabled, #A9AAB8); }
    #far-root .far-note { font-size: 12px; color: var(--afims-text-muted, #62657E); margin: 8px 2px 0; }
    /* Excel preview (the export modal): the kit's sheet (nha-xp-*) is 12px / narrow — this one has 16 columns, so it is wider and the cells never wrap */
    #far-root table.nha-xp-xl { min-width: 1500px; }
    #far-root table.nha-xp-xl td.rn { width: 34px; }
    #far-root table.nha-xp-xl td { white-space: nowrap; }
    #far-root table.nha-xp-xl td.n { text-align: right; font-variant-numeric: tabular-nums; }

    html.afims-dark[data-bs-theme="dark"] #far-root .far-about { background: #0F2456; border-color: #2E3656; color: #E4ECF2; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-about .far-badge { background: #3861BC; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-section td,
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl tfoot td { background: var(--afims-surface-subtle, #22294A); color: #fff; border-color: var(--afims-border-strong, #4A5270); }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-neg { color: #F87171; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-zero { color: #6B7390; }
    html.afims-dark[data-bs-theme="dark"] #far-root { color-scheme: dark; }
    /* filters: the select took the browser's light defaults */
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-filter-select {
        background-color: var(--afims-surface, #1A1F38) !important; border-color: var(--afims-border-strong, #4A5270) !important; color: #E4ECF2 !important; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-filter-select option { background: var(--afims-surface, #1A1F38); color: #E4ECF2; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-filter-select:focus {
        border-color: #3861BC !important; box-shadow: 0 0 0 3px rgba(56,97,188,.3); outline: none; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-filter-label { color: #AAAFBE; }
    /* table: body text, two-row group header, sub lines, row borders */
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl td { color: #E4ECF2; border-color: #2E3656; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl thead th { background: #1B2B6B; color: #FFFFFF; border-color: #2E4A8F; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl .far-grp th { border-bottom-color: rgba(255,255,255,.2); }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl tbody tr:hover td { background: rgba(56,97,188,.12); }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-td-sub { color: #9AA3B5; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-td-bold { color: #FFFFFF; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-section td { background: #2E4A8F; color: #FFFFFF; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-mono { color: #94AADB; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-note { color: #9AA3B5; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-about b { color: #FFFFFF; }
    /* header buttons on the navy banner */
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-btn-hdr { background: rgba(255,255,255,.12); border-color: rgba(255,255,255,.28); color: #FFFFFF; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-btn-hdr:hover { background: rgba(255,255,255,.22); }

    html.afims-dark[data-bs-theme="dark"] #far-root .far-about { background: #0F2456; border-color: #2E3656; color: #E4ECF2; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-about .far-badge { background: #3861BC; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-section td,
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl tfoot td { background: var(--afims-surface-subtle, #22294A); color: #fff; border-color: var(--afims-border-strong, #4A5270); }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-neg { color: #F87171; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-zero { color: #6B7390; }
    html.afims-dark[data-bs-theme="dark"] #far-root { color-scheme: dark; }
    /* filters: the select took the browser's light defaults */
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-filter-select {
        background-color: var(--afims-surface, #1A1F38) !important; border-color: var(--afims-border-strong, #4A5270) !important; color: #E4ECF2 !important; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-filter-select option { background: var(--afims-surface, #1A1F38); color: #E4ECF2; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-filter-select:focus {
        border-color: #3861BC !important; box-shadow: 0 0 0 3px rgba(56,97,188,.3); outline: none; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-filter-label { color: #AAAFBE; }
    /* table: body text, two-row group header, sub lines, row borders */
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl td { color: #E4ECF2; border-color: #2E3656; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl thead th { background: #1B2B6B; color: #FFFFFF; border-color: #2E4A8F; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-tbl tbody tr:hover td { background: rgba(56,97,188,.12); }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-td-sub { color: #9AA3B5; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-td-bold { color: #FFFFFF; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-section td { background: #2E4A8F; color: #FFFFFF; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-subtotal td { border-top-color: #4A5270; background: rgba(255,255,255,.03); }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-mono { color: #94AADB; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-note { color: #9AA3B5; }
    html.afims-dark[data-bs-theme="dark"] #far-root .far-about b { color: #FFFFFF; }
    /* header buttons on the navy banner */
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-btn-hdr { background: rgba(255,255,255,.12); border-color: rgba(255,255,255,.28); color: #FFFFFF; }
    html.afims-dark[data-bs-theme="dark"] #far-root .nha-btn-hdr:hover { background: rgba(255,255,255,.22); }
</style>

<div id="far-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <!-- same banner as User Access: app-page-header (styled by the global _shared/css/nha-fims.css) -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-6m4 6V7m4 10v-3M5 21h14a2 2 0 002-2V5a2 2 0 00-2-2H5a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
        </div>
        <div>
            <h1 class="app-page-title">FAR 1-A · By Expense Type</h1>
            <p class="app-page-subtitle">DBM Financial Accountability Report No. 1-A: the budget figures grouped by type of expense (PS, MOOE and CO), down to each account.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="Far1aPrintHistoryPage" class="nha-btn-hdr" title="See every time FAR 1-A was printed or downloaded, and check whether figures changed since">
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
                <h3 class="nha-modal-title" id="far-x-title">FAR 1-A</h3>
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
                    <iframe class="nha-xp-frame" id="far-x-frame" title="FAR 1-A PDF preview" hidden></iframe>
                    <div class="nha-xp-sheet" id="far-x-sheet" hidden></div>
                </div>
                <div class="nha-xp-err" id="far-x-err" role="alert" hidden></div>
            </div>
        </div>
    </div>

    <!-- ── WHAT THIS REPORT SHOWS ─────────────────────────── -->
    <div class="far-about no-print">
        <span class="far-badge">FAR 1-A</span>
        <div><b>Summary by Object of Expenditure</b>The same figures as FAR 1, grouped by type of expense: PS (personnel), MOOE (operating expenses) and CO (capital outlay), down to each account.</div>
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
            <button type="button" class="nha-btn nha-btn-outline" id="far-excel-btn" title="Export FAR 1-A to Excel (.xlsx) for the current filters" style="white-space:nowrap;">
                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M12 4v12m0 0l-4-4m4 4l4-4"/></svg>
                Excel
            </button>
            <button type="button" class="nha-btn" id="far-print-btn" title="Print FAR 1-A for the current filters" style="white-space:nowrap;">
                <svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 9V2h12v7M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2M6 14h12v8H6v-8z"/></svg>
                Print
            </button>
        </div>
    </div>

    <!-- ── SUMMARY CARDS ──────────────────────────────────── -->
    <div class="far-summary" id="far-cards"></div>

    <!-- ── REPORT TABLE ───────────────────────────────────── -->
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
    <p class="far-note">The expense type comes from the budget line's account code: 5-01 PS · 5-02 MOOE · any other 1-… account CO · anything else Others. Every figure is defined as in FAR 1.</p>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.4.0/exceljs.min.js"></script>
<script>
const FAR_BASE = <?= json_encode($_far_api) ?>;
const FAR_API = FAR_BASE + '/far_report/far1a';
const FAR_PRINT_API = FAR_BASE + '/print/far1a';
const $far = id => document.getElementById(id);

/* ── Helpers ─────────────────────────────────────────── */
function far_esc(v) { return String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c])); }
function far_money(v) {
    const n = Number(v || 0);
    const s = '₱' + Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return n < 0 ? `<span class="far-neg">(${s})</span>` : (n === 0 ? `<span class="far-zero">${s}</span>` : s);
}
const far_plain = v => far_money(v).replace(/<[^>]+>/g, '');   // money as plain text, for the cards' sub lines
const far_num = v => `<td class="num">${far_money(v)}</td>`;
function far_card(color, label, value, sub) {
    return `<div class="nha-sc nha-sc-${color}"><div class="nha-sc-top"><div>
        <div class="nha-sc-label">${far_esc(label)}</div><div class="nha-sc-val">${value}</div></div></div>
        <p class="nha-kpi-sub">${far_esc(sub)}</p></div>`;
}
function far_empty(cols, msg = 'No data for the selected period.') {
    return `<tr><td colspan="${cols}"><div class="nha-empty nha-empty-sm"><span class="nha-empty-title">${msg}</span></div></td></tr>`;
}
function far_authFetch(url, opts = {}) {
    const headers = { ...(opts.headers || {}) };
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', ...opts, headers });
}
const far_fetch = url => far_authFetch(url).then(r => r.json());

/* ── Boot ─────────────────────────────────────────────── */
function far_boot() {
    const y = new Date().getFullYear();
    $far('far-fy').innerHTML = [y + 1, y, y - 1, y - 2].map(v => `<option value="${v}"${v === y ? ' selected' : ''}>${v}</option>`).join('');
    $far('far-quarter').value = String(Math.floor(new Date().getMonth() / 3) + 1);
    $far('far-fy').addEventListener('change', far_load);
    $far('far-quarter').addEventListener('change', far_load);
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
    $far('far-tbody').innerHTML = '<tr><td><div class="nha-loader"><div class="nha-spinner-sm"></div> Loading…</div></td></tr>';
    $far('far-tfoot').innerHTML = '';
    try {
        const json = await far_fetch(FAR_API + '?' + new URLSearchParams({ fiscal_year: $far('far-fy').value, quarter: $far('far-quarter').value }));
        if (seq !== far_seq) return;   // a newer request (another year / refresh) is already running
        if (!json || !json.success) throw new Error(json?.message || 'Could not load the report.');
        far_render(json);
    } catch (e) {
        if (seq !== far_seq) return;
        far_last = { fiscal_year: $far('far-fy').value, quarter: $far('far-quarter').value, data: [], totals: {} };   // nothing to export after a failed load
        $far('far-cards').innerHTML = '';
        $far('far-thead').innerHTML = '';
        $far('far-tbody').innerHTML = far_empty(1, far_esc(e.message));
    }
}

/* ── FAR 1-A ──────────────────────────────────────────── */
const FAR_Q_LABEL = ['Q1 (Jan – Mar)', 'Q2 (Apr – Jun)', 'Q3 (Jul – Sep)', 'Q4 (Oct – Dec)'];
const far_qLabel = () => FAR_Q_LABEL[(+(far_last.quarter || $far('far-quarter').value) || 4) - 1];
let far_last = { fiscal_year: '', quarter: '', data: [], totals: {} };   // last loaded report, reused by the PDF / Excel export
function far_render(json) {
    far_last = json;
    const t = json.totals || {};
    const groups = json.data || [];
    const sub = c => (groups.find(g => g.object_class === c)?.subtotal?.obligation) || 0;
    $far('far-cards').innerHTML =
        far_card('navy', 'Total Obligation', far_money(t.obligation), `of ${far_plain(t.allotment)} allotted`) +
        far_card('purple', 'PS · Personnel', far_money(sub('PS')), 'Obligated') +
        far_card('blue', 'MOOE · Operating', far_money(sub('MOOE')), 'Obligated') +
        far_card('teal', 'CO · Capital Outlay', far_money(sub('CO')), 'Obligated');

    $far('far-thead').innerHTML = `<tr><th>Account</th><th class="num">Appropriation</th><th class="num">Allotment</th><th class="num">Obligation</th>
        <th class="num">Disbursement</th><th class="num">Not yet released</th><th class="num">Not yet obligated</th><th class="num">Not yet paid</th></tr>`;
    const cols = r => far_num(r.appropriation) + far_num(r.allotment) + far_num(r.obligation) + far_num(r.disbursement)
        + far_num(r.unreleased_appropriation) + far_num(r.unobligated_allotment) + far_num(r.unpaid_obligation);
    const NAMES = { PS: 'Personnel Services (PS)', MOOE: 'Maintenance and Other Operating Expenses (MOOE)', CO: 'Capital Outlay (CO)', Others: 'Others' };

    if (!groups.length) { $far('far-tbody').innerHTML = far_empty(8); return; }
    $far('far-tbody').innerHTML = groups.map(g =>
        `<tr class="far-section"><td colspan="8">${far_esc(NAMES[g.object_class] || g.object_class)}</td></tr>` +
        g.accounts.map(a => `<tr><td style="padding-left:24px;"><span class="nha-mono">${far_esc(a.account_code || '—')}</span> ${far_esc(a.account_title || '')}</td>${cols(a)}</tr>`).join('') +
        `<tr class="far-subtotal"><td style="padding-left:24px;">Subtotal ${far_esc(g.object_class)}</td>${cols(g.subtotal)}</tr>`
    ).join('');
    $far('far-tfoot').innerHTML = `<tr><td>GRAND TOTAL</td>${cols(t)}</tr>`;
}

/* ── Print / Excel: buttons → preview → Print / Download ─────────────────────────────────────────
   PDF   — the server renders it (POST /print/far1a → PrintService 'FAR1A' → Far1aPrintService, Dompdf, A4 landscape); the preview IS
           that PDF, so Print and Download give exactly what is shown.
   Excel — built here with ExcelJS from far_sheet(); the preview draws the SAME sheet model, so the two cannot drift.
   Look follows the GAD FAR export: title block, grouped header (obligations amber, disbursements red, balances teal),
   a purple band per expense type with its Subtotal, a purple GRAND TOTAL row. */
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

/* The file name stem both formats share: FAR-1A_<year> (the server builds the same one for the PDF). */
const far_fileStem = () => 'FAR-1A_' + (far_last.fiscal_year || $far('far-fy').value) + '-Q' + (far_last.quarter || $far('far-quarter').value);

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
    if (!(far_last.data || []).length) { alert('Nothing to export — FAR 1-A has no data for this fiscal year.'); return; }
    if (format === 'xlsx' && !window.ExcelJS) { alert('Excel library failed to load. Check your internet connection and reload.'); return; }

    const my = ++far_x.seq;
    far_releaseFile();
    far_x.format = format === 'xlsx' ? 'xlsx' : 'pdf';
    const pdf = far_x.format === 'pdf';
    $far('far-x-title').textContent = 'FAR 1-A — ' + (pdf ? 'PDF' : 'Excel');
    $far('far-x-info').textContent = 'Fiscal Year ' + far_last.fiscal_year + ' · ' + far_qLabel();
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
        body: JSON.stringify({ fiscal_year: far_last.fiscal_year, quarter: far_last.quarter, groups: far_last.data, format: 'pdf' }),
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
   Backed by app/routes/far_print_log.php (fims.report_print_log, report_type 'FAR1A'); the Print History page is Far1aPrintHistoryPage.
   Note: the FAR reports are office-scoped (see far_report.php) — a copy is only comparable for a user who sees the same offices.
═══════════════════════════════════════════════════════════════ */
const FAR_LOG_API = FAR_BASE + '/far1a/print-log';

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
const far_hasData = () => (far_last.data || []).length > 0;
const far_logFy = () => far_last.fiscal_year || null;
const far_logViewMode = () => 'q' + far_logQ();
const far_logPeriodTo = () => null;
const far_logTitle = () => 'FAR 1-A — Fiscal Year ' + far_last.fiscal_year + ' — ' + FAR_LOG_Q[far_logQ() - 1];

/* The report title block, mirroring the printed one. */
function far_titleLines() {
    return [
        { text: 'NATIONAL HOUSING AUTHORITY', bold: true },
        { text: 'SUMMARY OF APPROPRIATIONS, ALLOTMENTS, OBLIGATIONS, DISBURSEMENTS AND BALANCES BY OBJECT OF EXPENDITURES', bold: true },
        { text: 'FAR No. 1-A   |   Fiscal Year ' + far_last.fiscal_year + '   |   ' + FAR_LOG_Q[far_logQ() - 1], bold: false },
    ];
}

/* The figures on screen as the snapshot the audit trail stores — built from the same data the table, the PDF and the Excel export use
   (far_last). { title_lines, columns, rows:[{kind,title,values}] }; values line up with columns[1..]. */
function far_snapshot() {
    const columns = ['Account', 'Appropriation', 'Allotment', 'Obligation', 'Disbursement', 'Not yet released', 'Not yet obligated', 'Not yet paid'];
    const amounts = r => FAR_KEYS.map(k => Number((r || {})[k]) || 0);
    const out = [];
    (far_last.data || []).forEach(g => {
        out.push({ kind: 'major', title: FAR_NAMES[g.object_class] || g.object_class, values: [] });
        (g.accounts || []).forEach(a => out.push({ kind: 'item', title: (a.account_code || '—') + '  ' + (a.account_title || ''), values: amounts(a) }));
        out.push({ kind: 'subtotal', title: 'Subtotal ' + g.object_class, values: amounts(g.subtotal) });
    });
    out.push({ kind: 'total', title: 'GRAND TOTAL', values: amounts(far_last.totals) });
    return { title_lines: far_titleLines(), columns, rows: out };
}

/* Record one print / download. Never blocks or breaks the actual print — any failure is swallowed. */
async function far_recordPrint(action, format) {
    try {
        if (!far_hasData()) return;
        const payload = {
            report_type:  'FAR1A',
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
const FAR_KEYS = ['appropriation', 'allotment', 'obligation', 'disbursement', 'unreleased_appropriation', 'unobligated_allotment', 'unpaid_obligation'];
const FAR_N = FAR_KEYS.length + 1;   // + the Account column
const FAR_NAMES = { PS: 'Personnel Services (PS)', MOOE: 'Maintenance and Other Operating Expenses (MOOE)', CO: 'Capital Outlay (CO)', Others: 'Others' };

/* Header colour group of a sheet column: 0 plain · 1 obligation · 2 disbursement · 3 balances. */
const FAR_KIND = {
    org:      { b: 1, sz: 12, h: 'center' },
    title:    { b: 1, sz: 14, h: 'center' },
    sub:      { i: 1, sz: 10, h: 'center' },
    blank:    {},
    program:  { b: 1, sz: 10, h: 'left', box: 1 },
    item:     { sz: 10, box: 1 },
    subtotal: { b: 1, sz: 10, box: 1 },
    total:    { b: 1, sz: 11, box: 1 },
};
/* Look of one cell: { b, i, sz, h, box, wrap, ind } from its row kind + column. */
function far_cellStyle(kind, c, isNum) {
    if (kind === 'head') return { b: 1, sz: 10, h: 'center', box: 1, wrap: 1 };
    const st = { ...(FAR_KIND[kind] || {}) };
    if (kind === 'item' || kind === 'subtotal' || kind === 'total') {
        st.h = isNum ? 'right' : 'left';
        if (c === 0 && kind !== 'total') st.ind = 1;
    }
    return st;
}

/* The report as a grid: { grid[r][c], kinds[r], merges [[r1, c1, r2, c2]] (0-based, inclusive), headEnd (rows above the data) }. */
function far_sheet() {
    const groups = far_last.data || [], t = far_last.totals || {}, N = FAR_N;
    const grid = [], kinds = [], merges = [];
    const add = (kind, cells) => { const r = cells.slice(); while (r.length < N) r.push(''); grid.push(r); kinds.push(kind); return grid.length - 1; };
    const band = (kind, text) => { const r = add(kind, [text]); merges.push([r, 0, r, N - 1]); };

    band('org', 'NATIONAL HOUSING AUTHORITY');
    band('title', 'SUMMARY OF APPROPRIATIONS, ALLOTMENTS, OBLIGATIONS, DISBURSEMENTS AND BALANCES BY OBJECT OF EXPENDITURES');
    band('sub', 'FAR No. 1-A   |   Fiscal Year ' + far_last.fiscal_year + '   |   ' + far_qLabel());
    add('blank', []);
    const h = add('head', ['Account', 'Appropriation', 'Allotment', 'Obligation', 'Disbursement', 'Not yet released', 'Not yet obligated', 'Not yet paid']);

    const amounts = r => FAR_KEYS.map(k => Number(r[k] || 0));
    groups.forEach(g => {
        band('program', FAR_NAMES[g.object_class] || g.object_class);
        (g.accounts || []).forEach(a => add('item', [(a.account_code || '—') + '  ' + (a.account_title || ''), ...amounts(a)]));
        add('subtotal', ['Subtotal ' + g.object_class, ...amounts(g.subtotal || {})]);
    });
    add('total', ['GRAND TOTAL', ...amounts(t)]);

    return { grid, kinds, merges, headEnd: h + 1 };
}

/* ── Excel workbook (ExcelJS) ──────────────────────────────── */
function far_buildWorkbook() {
    const S = far_sheet();
    const wb = new ExcelJS.Workbook();
    const ws = wb.addWorksheet('FAR 1-A', {
        pageSetup: { paperSize: 5, orientation: 'landscape', fitToPage: true, fitToWidth: 1, fitToHeight: 0 },   // 5 = Legal
    });
    ws.columns = [{ width: 52 }, ...Array.from({ length: FAR_N - 1 }, () => ({ width: 17 }))];
    const NUM = '#,##0.00;(#,##0.00);"-"';
    const thin = { style: 'thin', color: { argb: 'FFBFC7DB' } };
    const HEIGHT = { org: 18, title: 22, head: 30, program: 20, total: 20 };

    S.grid.forEach((vals, r) => {
        const kind = S.kinds[r];
        const row = ws.addRow(vals);
        if (HEIGHT[kind]) row.height = HEIGHT[kind];
        vals.forEach((v, c) => {
            const st = far_cellStyle(kind, c, typeof v === 'number');
            const cell = row.getCell(c + 1);
            cell.font = { name: 'Calibri', size: st.sz || 10, bold: !!st.b, italic: !!st.i, color: { argb: 'FF000000' } };
            cell.alignment = { horizontal: st.h, vertical: 'middle', wrapText: !!st.wrap, ...(st.ind ? { indent: st.ind } : {}) };
            if (st.box) cell.border = { top: thin, bottom: thin, left: thin, right: thin };
            if (typeof v === 'number') cell.numFmt = NUM;
        });
    });
    S.merges.forEach(([r1, c1, r2, c2]) => ws.mergeCells(r1 + 1, c1 + 1, r2 + 1, c2 + 1));
    ws.views = [{ state: 'frozen', xSplit: 1, ySplit: S.headEnd }];   // the header rows and the Program / Project column stay put
    return wb;
}

/* The Excel preview: the sheet model drawn as a spreadsheet (merged cells, fills, borders, number format as the file has them). */
function far_excelPreviewHtml() {
    const S = far_sheet();
    const num = v => {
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
        st.h === 'center' && 'vertical-align:middle', st.ind && 'padding-left:' + (6 + st.ind * 12) + 'px', kind === 'head' && 'height:38px', kind === 'title' && 'height:26px',
    ].filter(Boolean).join(';');

    const body = S.grid.map((vals, r) => {
        const kind = S.kinds[r];
        const cells = vals.map((v, c) => {
            if (covered.has(r + ',' + c)) return '';
            const [rs, cs] = span[r + ',' + c] || [1, 1];
            const isNum = typeof v === 'number';
            return `<td${rs > 1 ? ` rowspan="${rs}"` : ''}${cs > 1 ? ` colspan="${cs}"` : ''}${isNum ? ' class="n"' : ''} style="${css(far_cellStyle(kind, c, isNum), kind)}">${isNum ? num(v) : far_esc(v)}</td>`;
        }).join('');
        return `<tr><td class="rn">${r + 1}</td>${cells}</tr>`;
    }).join('');

    const letters = Array.from({ length: FAR_N }, (_, c) => `<th>${String.fromCharCode(65 + c)}</th>`).join('');
    return `<table class="nha-xp-xl"><colgroup><col style="width:34px"><col style="width:420px">${'<col style="width:130px">'.repeat(FAR_N - 1)}</colgroup>`
        + `<thead><tr><th></th>${letters}</tr></thead><tbody>${body}</tbody></table>`;
}
</script>
