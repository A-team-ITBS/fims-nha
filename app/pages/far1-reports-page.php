<?php
namespace PHPMaker2024\FIMS;
@session_start();

// far1-reports-page.php — FAR 1 Reports (PHPMaker page Far1ReportsPage, view views/Far1ReportsPage.php; Reports menu).
// DBM FAR No. 1: Statement of Appropriations, Allotments, Obligations, Disbursements and Balances — read-only.
// API: GET {API.FIMS_URL}/far_report/far1?fiscal_year=YYYY (app/routes/far_report.php → FarReportService::fetchFar1).
// Tables behind each figure: FAR-ERD.md.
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
    #far-root .nha-tbl .far-grp th { text-align: center; border-bottom: 1px solid rgba(255,255,255,.25); }
    #far-root .far-section td { background: var(--afims-surface-subtle, #F4F7FA); font-weight: 700; text-transform: uppercase; font-size: 12px; }
    #far-root .nha-tbl tfoot td { font-weight: 700; background: var(--afims-surface-subtle, #F4F7FA); border-top: 2px solid var(--afims-border, #E4ECF2); }
    #far-root .far-neg { color: var(--afims-danger, #DC3545); }
    #far-root .far-zero { color: var(--afims-text-disabled, #A9AAB8); }
    #far-root .far-note { font-size: 12px; color: var(--afims-text-muted, #62657E); margin: 8px 2px 0; }
    #far-root .far-print-title { display: none; text-align: center; margin-bottom: 14px; font-weight: 700; line-height: 1.6; }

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
            <h1 class="app-page-title">FAR 1 · Budget Status</h1>
            <p class="app-page-subtitle">DBM Financial Accountability Report No. 1: appropriations, allotments, obligations, disbursements and balances per program and project.</p>
        </div>
        <div class="app-page-header-actions">
            <button id="far-print" type="button" class="nha-btn-hdr" title="Print this report">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4H7v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Print
            </button>
            <button id="far-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- ── WHAT THIS REPORT SHOWS ─────────────────────────── -->
    <div class="far-about no-print">
        <span class="far-badge">FAR 1</span>
        <div><b>Statement of Appropriations, Allotments, Obligations, Disbursements and Balances</b>Where the budget stands for each project: how much was approved (appropriation), reserved by CBAs (allotment), committed by RFAs / LAAs (obligation) and paid (disbursement), and what is left.</div>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="nha-filter-row">
            <div class="nha-filter-group">
                <label class="nha-filter-label" for="far-fy">Fiscal Year</label>
                <select id="far-fy" class="nha-filter-select"></select>
            </div>
        </div>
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
    <p class="far-note">Appropriation = approved budget incl. revisions · Allotment = funds reserved by CBAs, incl. what RFAs / LAAs already drew · Obligation = approved RFAs and LAAs (by the quarter approved) · Disbursement = DVs released by Treasury, shared over the RFAs / LAAs they pay (by the quarter released).</p>
</div>

<script>
const FAR_API = <?= json_encode($_far_api) ?> + '/far_report/far1';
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
function far_fetch(url) {
    const headers = {};
    const t = window.ew && window.ew.API_JWT_TOKEN;
    if (t) headers['X-Authorization'] = 'Bearer ' + t;
    return fetch(url, { credentials: 'same-origin', headers }).then(r => r.json());
}

/* ── Boot ─────────────────────────────────────────────── */
function far_boot() {
    const y = new Date().getFullYear();
    $far('far-fy').innerHTML = [y + 1, y, y - 1, y - 2].map(v => `<option value="${v}"${v === y ? ' selected' : ''}>${v}</option>`).join('');
    $far('far-fy').addEventListener('change', far_load);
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
        const json = await far_fetch(FAR_API + '?' + new URLSearchParams({ fiscal_year: $far('far-fy').value }));
        if (seq !== far_seq) return;   // a newer request (another year / refresh) is already running
        if (!json || !json.success) throw new Error(json?.message || 'Could not load the report.');
        far_render(json);
        $far('far-print-title').innerHTML = `National Housing Authority<br>FAR 1 — Statement of Appropriations, Allotments, Obligations, Disbursements and Balances<br>
            <span style="font-weight:400">Fiscal Year ${far_esc(json.fiscal_year)}</span>`;
    } catch (e) {
        if (seq !== far_seq) return;
        $far('far-cards').innerHTML = '';
        $far('far-thead').innerHTML = '';
        $far('far-tbody').innerHTML = far_empty(1, far_esc(e.message));
    }
}

/* ── FAR 1 ────────────────────────────────────────────── */
function far_render(json) {
    const t = json.totals || {};
    $far('far-cards').innerHTML =
        far_card('navy', 'Appropriation', far_money(t.appropriation), 'Approved budget') +
        far_card('blue', 'Allotment', far_money(t.allotment), `SARO received: ${far_plain(t.saro_allotment)}`) +
        far_card('amber', 'Obligation', far_money(t.obligation), `Unobligated: ${far_plain(t.unobligated_allotment)}`) +
        far_card('green', 'Disbursement', far_money(t.disbursement), `Unpaid: ${far_plain(t.unpaid_obligation)}`);

    $far('far-thead').innerHTML = `
        <tr class="far-grp"><th rowspan="2">Program / Project</th><th rowspan="2" class="num">Appropriation</th><th rowspan="2" class="num">Allotment</th>
            <th colspan="5">Obligations</th><th colspan="5">Disbursements</th><th colspan="3">Balances</th></tr>
        <tr><th class="num">Q1</th><th class="num">Q2</th><th class="num">Q3</th><th class="num">Q4</th><th class="num">Total</th>
            <th class="num">Q1</th><th class="num">Q2</th><th class="num">Q3</th><th class="num">Q4</th><th class="num">Total</th>
            <th class="num">Not yet released</th><th class="num">Not yet obligated</th><th class="num">Not yet paid</th></tr>`;

    const cols = r => far_num(r.appropriation) + far_num(r.allotment)
        + [1, 2, 3, 4].map(q => far_num(r['obligation_q' + q])).join('') + far_num(r.obligation)
        + [1, 2, 3, 4].map(q => far_num(r['disbursement_q' + q])).join('') + far_num(r.disbursement)
        + far_num(r.unreleased_appropriation) + far_num(r.unobligated_allotment) + far_num(r.unpaid_obligation);

    const rows = json.data || [];
    if (!rows.length) { $far('far-tbody').innerHTML = far_empty(16); return; }

    let html = '', prog = null;
    rows.forEach(r => {
        if (r.program_code !== prog) {
            prog = r.program_code;
            html += `<tr class="far-section"><td colspan="16">${r.program_code ? 'Program ' + far_esc(r.program_code) + ' · ' : ''}${far_esc(r.program_name || '')}</td></tr>`;
        }
        html += `<tr><td style="white-space:normal;min-width:260px;"><div class="nha-td-bold">${far_esc(r.project_name || '(No project)')}</div>
            <div class="nha-td-sub nha-mono">${far_esc(r.project_code || '')}</div></td>${cols(r)}</tr>`;
    });
    $far('far-tbody').innerHTML = html;
    $far('far-tfoot').innerHTML = `<tr><td>GRAND TOTAL</td>${cols(t)}</tr>`;
}
</script>
