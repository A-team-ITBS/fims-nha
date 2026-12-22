<?php
namespace PHPMaker2024\FIMS;
@session_start();

// Sub-routes: /FinancialSchedulesPage/format-setup manages the per-account report layouts (Financial
// Schedule Format Setup); /FinancialSchedulesPage/entries manages the manual rows behind a 'manual'
// format (Financial Schedule Manual Entries). Both render instead of the report, same convention as
// CashFlowPage's /setup sub-route.
if (preg_match('~/FinancialSchedulesPage/format-setup~i', (string) ($_SERVER['REQUEST_URI'] ?? ''))) {
    include __DIR__ . '/financial-schedule-format-setup-page.php';
    return;
}
if (preg_match('~/FinancialSchedulesPage/entries~i', (string) ($_SERVER['REQUEST_URI'] ?? ''))) {
    include __DIR__ . '/financial-schedule-entries-page.php';
    return;
}

$_fsc_api = Config('API.FIMS_URL');
/*
 * financial-schedules-page.php — Financial Schedules (PHPMaker page FinancialSchedulesPage, view views/FinancialSchedulesPage.php).
 *
 * The schedule of ONE account — like the General Ledger, but grouped by RESPONSIBILITY CENTER (Sector → offices) with one line per PROJECT:
 *   "SCHEDULE OF CONSTRUCTION IN PROGRESS-BUILDINGS & OTHER STRUCTURES / 1-06-98-030 / AS OF JUNE 30, 2026", columns PROJECT/LOCATION | CONTRACT | AMOUNT,
 *   a "Total {sector}" after each sector and a grand total. CONTRACT shows the contractor's name and, under it, the contract inputted on the project's SWA when there is one. Filters like the General Ledger: Account, Fiscal year (the schedule is as of its last
 *   day, or today for the current year; the As of date can still be moved inside it) and Book (Consolidated = all books together, the default). The amount is the net balance (debit − credit) of the account and its sub-ledgers on the General Ledger up to the
 *   as-of date (per responsibility center and project). A project that was transferred out of the account (its transfer JEV approved) is not listed in the account it left — only in the account
 *   it was transferred to. "Print Preview" opens the same schedule as a print window.
 * API: GET /financial-schedules/accounts (account search), /options (books), /schedule (routes/financial_schedules.php → FinancialScheduleService).
 */
?>

<link rel="stylesheet" href="/_shared/css/nha-fims.css?v=<?= @filemtime($_SERVER['DOCUMENT_ROOT'] . '/_shared/css/nha-fims.css') ?>" />

<style>
#fsc-root .fsc-fl { display:flex;flex-wrap:wrap;gap:14px 18px;align-items:flex-end; }
#fsc-root .fsc-f { display:flex;flex-direction:column;gap:4px; }
#fsc-root .fsc-lbl { font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.04em;color:var(--afims-text-muted, #62657E); }
#fsc-root .fsc-in { box-sizing:border-box;padding:9px 12px;font-size:14px;font-family:inherit;color:var(--afims-text, #1A1B21);background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:8px;min-height:38px; }
#fsc-root .fsc-in:focus { outline:none;border-color:var(--afims-primary, #0035A9); }
/* searchable account */
#fsc-root .fsc-fc { position:relative;min-width:340px; }
#fsc-root .fsc-fc .fsc-in { width:100%; }
#fsc-root .fsc-fc-list { display:none;position:absolute;z-index:70;top:calc(100% + 4px);left:0;min-width:100%;width:max-content;max-width:min(620px, 92vw);max-height:280px;overflow:auto;background:var(--afims-surface, #fff);border:1px solid var(--afims-border, #d1d5db);border-radius:8px;box-shadow:0 8px 24px rgba(0,0,0,.14); }
#fsc-root .fsc-fc.open .fsc-fc-list { display:block; }
#fsc-root .fsc-fc-opt { padding:8px 12px;font-size:13px;cursor:pointer;white-space:normal;word-break:break-word; }
#fsc-root .fsc-fc-opt:hover { background:var(--afims-surface-subtle, #F4F7FA); }
#fsc-root .fsc-fc-opt.active { font-weight:600;color:var(--afims-primary, #0035A9); }
#fsc-root .fsc-fc-empty { padding:8px 12px;font-size:13px;color:var(--afims-text-secondary, #6b7280); }
/* the schedule, as it is printed */
#fsc-root .fsc-sheet { background:var(--afims-surface, #FFFFFF);border:1px solid var(--afims-border, #E4ECF2);border-radius:10px;padding:22px 26px;overflow-x:auto; }
#fsc-root .fsc-title { text-align:center;font-weight:700;font-size:15px;line-height:1.6;margin-bottom:14px; }
#fsc-root .fsc-tbl { width:100%;border-collapse:collapse;font-size:13px; }
#fsc-root .fsc-tbl th { font-weight:700;text-align:center;padding:8px 10px;border:1px solid var(--afims-text, #1A1B21); }
#fsc-root .fsc-tbl td { padding:5px 10px;vertical-align:top;border-left:1px solid var(--afims-text, #1A1B21);border-right:1px solid var(--afims-text, #1A1B21); }
#fsc-root .fsc-tbl tr:last-child td { border-bottom:1px solid var(--afims-text, #1A1B21); }
#fsc-root .fsc-amt { text-align:right;white-space:nowrap;vertical-align:bottom !important; }
#fsc-root .fsc-g1 td:first-child { font-weight:700;text-transform:uppercase; }
#fsc-root .fsc-g2 td:first-child { font-weight:700;padding-left:22px; }
#fsc-root .fsc-g3 td:first-child { padding-left:22px; }
#fsc-root .fsc-g3.deep td:first-child { padding-left:34px; }
#fsc-root .fsc-w td:first-child { padding-left:22px; }
#fsc-root .fsc-p td:first-child { padding-left:46px; }
#fsc-root .fsc-p.deep td:first-child { padding-left:58px; }
#fsc-root .fsc-tot td { font-weight:700;border-top:1px solid var(--afims-text, #1A1B21);border-bottom:1px solid var(--afims-text, #1A1B21); }
#fsc-root .fsc-tot td.fsc-tl { text-align:center; }
#fsc-root .fsc-grand td { font-weight:700;background:var(--afims-surface-subtle, #F4F7FA);border-top:2px solid var(--afims-text, #1A1B21);border-bottom:2px solid var(--afims-text, #1A1B21); }
#fsc-root .fsc-grand td.fsc-tl { text-align:center; }
/* Merchandise Inventory (1-04-01-010-01 / -02): the boxed schedule, by book → sector → office → project */
#fsc-root .fsc-grid th, #fsc-root .fsc-grid td { border:1px solid var(--afims-text, #1A1B21); }
#fsc-root .fsc-grid .fsc-bk td { font-weight:700;text-transform:uppercase;background:var(--afims-surface-subtle, #F4F7FA); }
#fsc-root .fsc-grid .fsc-rg td:nth-child(2) { font-weight:700;text-transform:uppercase;padding-left:22px; }
#fsc-root .fsc-grid .fsc-of td:nth-child(2) { padding-left:44px; }
#fsc-root .fsc-grid .fsc-pj td:nth-child(2) { padding-left:66px; }
#fsc-root .fsc-grid .fsc-pj td:first-child { text-align:center;white-space:nowrap; }
#fsc-root .fsc-grid .fsc-sb td { font-weight:700; }
#fsc-root .fsc-grid .fsc-sb td:nth-child(2) { text-transform:uppercase;padding-left:44px; }
#fsc-root .fsc-grid .fsc-sp td { padding:9px 10px; }
#fsc-root .fsc-grid .fsc-gt td { font-weight:700;text-transform:uppercase;border-bottom:4px double var(--afims-text, #1A1B21); }
#fsc-root .fsc-grid .fsc-gt td:nth-child(2) { padding-left:44px; }
#fsc-root .fsc-grid .fsc-mono { font-family:'Courier New', monospace;white-space:nowrap; }
#fsc-root .fsc-grid .fsc-ctr { text-align:center; }
#fsc-root .fsc-empty { padding:36px 12px;text-align:center;color:var(--afims-text-muted, #62657E);font-size:13px; }
#fsc-root .fsc-neg { color:#B91C1C; }
#fsc-root .fsc-section-title { font-weight:700;text-transform:uppercase;margin:10px 0 6px; }
</style>

<div id="fsc-root" class="nha-root">

    <!-- ── HEADER ─────────────────────────────────────────── -->
    <div class="app-page-header no-print">
        <div class="app-page-header-icon">
            <svg width="22" height="22" fill="none" viewBox="0 0 24 24" stroke="#fff" stroke-width="1.8">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
            </svg>
        </div>
        <div>
            <h1 class="app-page-title">Schedule of Accounts</h1>
            <p class="app-page-subtitle">The schedule of an account by responsibility center and project, as of a date — like the General Ledger, grouped by sector and office.</p>
        </div>
        <div class="app-page-header-actions">
            <a href="/FinancialSchedulesPage/entries" class="nha-btn-hdr" title="Type in the rows behind a manually-maintained schedule">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                Manual Entries
            </a>
            <a href="/FinancialSchedulesPage/format-setup" class="nha-btn-hdr" title="Define or edit an account's schedule format">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                Manage Formats
            </a>
            <button id="fsc-print" type="button" class="nha-btn-hdr" title="Print preview of the schedule" disabled>
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                Print Preview
            </button>
            <button id="fsc-refresh" type="button" class="nha-btn-hdr" title="Refresh">
                <svg width="13" height="13" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                Refresh
            </button>
        </div>
    </div>

    <!-- ── FILTERS ────────────────────────────────────────── -->
    <div class="nha-filters no-print">
        <div class="fsc-fl">
            <div class="fsc-f">
                <label class="fsc-lbl" for="fsc-acct-text">Account <span style="color:#DC2626;">*</span></label>
                <div class="fsc-fc" id="fsc-fc"><input type="text" id="fsc-acct-text" class="fsc-in" autocomplete="off" placeholder="Search an account code or title…"><input type="hidden" id="fsc-acct"><div class="fsc-fc-list"></div></div>
            </div>
            <div class="fsc-f">
                <label class="fsc-lbl" for="fsc-fy">Fiscal year</label>
                <select id="fsc-fy" class="fsc-in"><option value="">All years</option></select>
            </div>
            <div class="fsc-f">
                <label class="fsc-lbl" for="fsc-asof">As of</label>
                <input type="date" id="fsc-asof" class="fsc-in">
            </div>
            <div class="fsc-f">
                <label class="fsc-lbl" for="fsc-book">Book</label>
                <select id="fsc-book" class="fsc-in"><option value="">Consolidated</option></select>
            </div>
        </div>
    </div>

    <!-- ── THE SCHEDULE ───────────────────────────────────── -->
    <div class="fsc-sheet" id="fsc-sheet"><div class="fsc-empty">Choose an account to generate its schedule.</div></div>

</div><!-- /#fsc-root -->

<script>
/* ══════════════════════════════════════════════════════════════
   FINANCIAL SCHEDULES   prefix: fsc_   (GET /financial-schedules/schedule)
═══════════════════════════════════════════════════════════════ */
const FSC_BASE = '<?php echo $_fsc_api; ?>';
const FSC_API  = FSC_BASE + '/financial-schedules';
let fsc_data = null, fsc_timer = null;
const fsc_$ = id => document.getElementById(id);
function fsc_headers(extra = {}) {
    const t = window.ew && window.ew.API_JWT_TOKEN;
    return t ? { ...extra, 'X-Authorization': 'Bearer ' + t } : extra;
}
const fsc_esc = v => String(v ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
/* 6,502,031.89 — a credit balance in parentheses: (4,500,000.00) */
const fsc_money = v => { const n = Number(v || 0); const s = Math.abs(n).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); return n < 0 ? '(' + s + ')' : s; };
const fsc_today = () => { const d = new Date(); return d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0'); };

/* the fiscal year sets the as-of date: its last day — or today for the current year / when it has not ended; no year = today */
function fsc_setAsOf() {
    const y = fsc_$('fsc-fy').value, today = fsc_today();
    fsc_$('fsc-asof').value = y && y + '-12-31' < today ? y + '-12-31' : today;
}

/* the account search: the accounts posted to directly (one with sub-ledgers is not offered), by code or title */
(function () {
    const wrap = document.getElementById('fsc-fc'), input = document.getElementById('fsc-acct-text'), hid = document.getElementById('fsc-acct'), list = wrap.querySelector('.fsc-fc-list');
    let hits = [], seq = 0, timer = null;
    const label = a => a.account_code + ' - ' + a.account_title;
    const render = () => { list.innerHTML = hits.length ? hits.map((a, i) => '<div class="fsc-fc-opt' + (a.account_code === hid.value ? ' active' : '') + '" data-i="' + i + '">' + fsc_esc(label(a)) + '</div>').join('') : '<div class="fsc-fc-empty">No matching account</div>'; };
    const load = async () => {
        const mine = ++seq;
        try {
            const q = input.dataset.typing === '1' ? input.value.trim() : '';
            const res = await fetch(FSC_API + '/accounts?search=' + encodeURIComponent(q), { credentials: 'same-origin', headers: fsc_headers() });
            const json = await res.json();
            if (mine !== seq) return;
            hits = json.success ? (json.data || []) : [];
        } catch (e) { if (mine !== seq) return; hits = []; }
        render();
    };
    const sync = () => { input.value = hid.dataset.label || ''; };
    const open = () => { wrap.classList.add('open'); render(); load(); };
    input.addEventListener('focus', () => { input.dataset.typing = '0'; input.select(); open(); });
    input.addEventListener('click', () => { if (!wrap.classList.contains('open')) open(); });
    input.addEventListener('input', () => { input.dataset.typing = '1'; wrap.classList.add('open'); clearTimeout(timer); timer = setTimeout(load, 200); });
    input.addEventListener('keydown', e => { if (e.key === 'Escape') { wrap.classList.remove('open'); sync(); input.blur(); } });
    input.addEventListener('blur', () => { wrap.classList.remove('open'); input.dataset.typing = '0'; sync(); });   // half-typed text goes back to the chosen account
    list.addEventListener('mousedown', e => {
        const o = e.target.closest('.fsc-fc-opt'); if (!o || !hits[Number(o.dataset.i)]) return;
        e.preventDefault();
        const a = hits[Number(o.dataset.i)];
        hid.value = a.account_code; hid.dataset.label = label(a); input.dataset.typing = '0'; wrap.classList.remove('open'); sync();
        fsc_load();
    });
})();

/* the Work-in-Process sub-ledgers (1-04-03-020-01 … -05) and the Construction in Progress accounts (1-06-99-010, 1-06-99-020-01 … -04, 1-06-99-030; also 1-04-98-010, 1-05-98-010, 1-06-98-010 … -070): NAME OF PROJECT | LOCATION | CONTRACTOR | CONTRACT | the month of the as-of date */
const fsc_isWip = d => /^(1-04-03-020-0[1-5]|1-0[456]-98-0\d0|1-06-99-(010|020-0[1-4]|030))$/.test(String((d.account && d.account.code) || ''));
function fsc_wipRow(p) {
    return `<tr class="fsc-w"><td>${fsc_esc(p.project_name || '')}</td><td>${fsc_esc(p.location || '')}</td><td>${fsc_esc(String(p.contractor || '').toUpperCase())}</td><td>${fsc_esc(p.contract || '')}</td><td class="fsc-amt${p.amount < 0 ? ' fsc-neg' : ''}">${fsc_money(p.amount)}</td></tr>`;
}

/* Merchandise Inventory - Completed Development for Sale (1-04-01-010-01 Land / -02 Building) and Property and Equipment for Distribution (1-04-02-090-01 Land / -02 Building / Community Facilities): PROJECT CODE (= the reference number typed with the project's MOA) | PROJECT | AREA IN SQM / UNITS | TOTAL COST,
   looped by BOOK (Consolidated = every book, one block each) → sector → office → project, like the old "Schedule of Merchandise Inventory" */
const fsc_isMi = d => /^(1-04-01-010-0[12]|1-04-02-090-0[12])$/.test(String((d.account && d.account.code) || ''));
const FSC_BOOK_FULL = { CISFA: 'Comprehensive and Integrated Shelter Financing Act (CISFA)' };
function fsc_miHtml(d) {
    const spacer = '<tr class="fsc-sp"><td></td><td></td><td></td><td></td></tr>';
    const rows = [];
    (d.books || []).forEach((b, bi) => {
        if (bi > 0) rows.push(spacer + spacer);
        rows.push(`<tr class="fsc-bk"><td colspan="2">${fsc_esc(String(FSC_BOOK_FULL[b.name] || b.name).toUpperCase())}</td><td></td><td></td></tr>`);
        b.groups.forEach(g => {
            rows.push(`<tr class="fsc-rg"><td></td><td>${fsc_esc(g.name)}</td><td></td><td></td></tr>`);
            g.offices.forEach(o => {
                if (o.name) rows.push(`<tr class="fsc-of"><td></td><td>${fsc_esc(o.name)}</td><td></td><td></td></tr>`);
                o.projects.forEach(p => {
                    const area = p.area === null || p.area === undefined || p.area === '' ? '' : fsc_money(p.area);
                    rows.push(`<tr class="fsc-pj"><td>${fsc_esc(p.reference_number || '')}</td><td>${fsc_esc(p.project_name || p.location || '')}</td><td class="fsc-mono fsc-ctr">${fsc_esc(area)}</td><td class="fsc-amt fsc-mono${p.amount < 0 ? ' fsc-neg' : ''}">${fsc_money(p.amount)}</td></tr>`);
                });
            });
            rows.push(`<tr class="fsc-sb"><td></td><td>Total ${fsc_esc(g.name)}</td><td></td><td class="fsc-amt fsc-mono">${fsc_money(g.total)}</td></tr>`);
        });
    });
    rows.push(spacer + spacer);
    rows.push(`<tr class="fsc-gt"><td></td><td>GRAND TOTAL</td><td></td><td class="fsc-amt fsc-mono">${fsc_money(d.total)}</td></tr>`);      // always
    return `<table class="fsc-tbl fsc-grid"><colgroup><col style="width:17%;"><col style="width:53%;"><col style="width:15%;"><col style="width:15%;"></colgroup>
        <thead><tr><th>PROJECT<br>CODE</th><th>PROJECT</th><th>AREA IN SQM /<br>UNITS</th><th>TOTAL COST</th></tr></thead><tbody>${rows.join('')}</tbody></table>`;
}
/* Investment Property - Land / Buildings (1-05-01-010, 1-05-01-020): PROJECT | DATE | LOCATION | AREA | TCT NO. | COST, by sector (short name) like the Work-in-Process */
const fsc_isIp = d => /^1-05-01-0(10|20)$/.test(String((d.account && d.account.code) || ''));
function fsc_ipRow(p) {
    const area = p.area === null || p.area === undefined || p.area === '' ? '' : Number(p.area).toLocaleString('en-PH', { maximumFractionDigits: 2 }) + ' sq.m.';
    return `<tr class="fsc-w"><td>${fsc_esc(p.project_name || '')}</td><td style="white-space:nowrap;">${fsc_esc(String(p.date || '').split('T')[0])}</td><td>${fsc_esc(p.location || '')}</td><td class="fsc-amt">${fsc_esc(area)}</td><td>${fsc_esc(p.tct_number || '')}</td><td class="fsc-amt${p.amount < 0 ? ' fsc-neg' : ''}">${fsc_money(p.amount)}</td></tr>`;
}

function fsc_monthLabel(d) {
    const x = new Date(d.as_of + 'T00:00:00');
    return x.toLocaleDateString('en-US', { month: 'short' }) + '-' + String(x.getFullYear()).slice(-2);   // Jul-26
}

/* ── Generic, format-driven rendering (d.layout === 'manual' | 'registry'; d.format.columns[] drives the table) ──
   Any account with a row in fims.financial_schedule_formats (Financial Schedule Format Setup page) renders through
   here instead of a per-account branch: 'manual' rows come from fims.financial_schedule_entries (flat groups, or
   d.sections[] when the format splits into labelled sections like "01 - ADVANCES"); 'registry' rows come from an
   officer registry (Petty Cash / Collecting Officers), grouped by responsibility center like the GL schedules. */
const FSC_MONTH_KEYS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
const fsc_colSpan = cols => cols.reduce((n, c) => n + (c.type === 'aging' ? 4 : (c.type === 'monthly' ? 12 : 1)), 0);
const fsc_colHeadHtml = cols => cols.map(c => {
    if (c.type === 'aging') return '<th>TOTAL</th><th>CURRENT</th><th>LONG TERM</th><th>DORMANT</th>';
    if (c.type === 'monthly') return FSC_MONTH_KEYS.map(k => `<th>${k.toUpperCase()}</th>`).join('');
    return `<th>${fsc_esc(c.label)}</th>`;
}).join('');
function fsc_cellHtml(col, row) {
    const v = row ? row[col.key] : undefined;
    const cell = x => `<td class="fsc-amt">${x === null || x === undefined || x === '' ? '' : fsc_money(x)}</td>`;
    if (col.type === 'aging') {
        const a = (v && typeof v === 'object') ? v : {};
        return cell(a.total) + cell(a.current) + cell(a.long_term) + cell(a.dormant);
    }
    if (col.type === 'monthly') {
        const m = (v && typeof v === 'object') ? v : {};
        return FSC_MONTH_KEYS.map(k => cell(m[k])).join('');
    }
    if (col.type === 'money') return `<td class="fsc-amt${Number(v) < 0 ? ' fsc-neg' : ''}">${v === null || v === undefined || v === '' ? '' : fsc_money(v)}</td>`;
    if (col.type === 'date') return `<td>${fsc_esc(String(v || '').split('T')[0])}</td>`;
    return `<td>${fsc_esc(v ?? '')}</td>`;
}
const fsc_genericRowHtml = (cols, row, cls) => `<tr class="${cls || ''}">${cols.map(c => fsc_cellHtml(c, row)).join('')}</tr>`;

/* groups[].offices[].projects[] — the 'registry' layout, same tree shape as the GL schedules. Every group/office
   subtotal is printed bare (no "Total X" caption) and only the schedule's one final total is captioned — matches
   the reference working papers (Petty Cash, Collecting Officers, ...) this generic renderer recreates. */
function fsc_genericRegistryHtml(d) {
    const cols = d.format.columns, n = fsc_colSpan(cols), rows = [];
    d.groups.forEach(g => {
        rows.push(`<tr class="fsc-g1"><td colspan="${n}">${fsc_esc(g.name)}</td></tr>`);
        g.offices.forEach(o => {
            if (o.name) rows.push(`<tr class="fsc-g3"><td colspan="${n}">${fsc_esc(o.name)}</td></tr>`);
            o.projects.forEach(row => rows.push(fsc_genericRowHtml(cols, row, 'fsc-p')));
        });
        rows.push(`<tr class="fsc-tot"><td colspan="${n - 1}"></td><td class="fsc-amt">${fsc_money(g.total)}</td></tr>`);
    });
    const label = (d.format && d.format.grand_total_label) || 'GRAND TOTAL';
    rows.push(`<tr class="fsc-grand"><td colspan="${n - 1}" class="fsc-tl">${fsc_esc(label)}</td><td class="fsc-amt">${fsc_money(d.total)}</td></tr>`);
    return `<table class="fsc-tbl"><thead><tr>${fsc_colHeadHtml(cols)}</tr></thead><tbody>${rows.join('')}</tbody></table>`;
}
/* groups[].rows[] — the flat 'manual' layout (no responsibility-center/office nesting). A blank group.name (no
   group_label typed on those rows) renders with no header row at all — rows sit directly under the section, their
   bare subtotal the only rollup shown (the "RETAINED EARNINGS" / "PRIOR YEARS' ADJUSTMENTS" rollup-statement style).
   totalLabel === null skips the trailing total row entirely (used per-section; the schedule's one true grand total
   is rendered once, after every section, by fsc_genericHtml). */
function fsc_genericFlatHtml(cols, groups, total, totalLabel) {
    const n = fsc_colSpan(cols), rows = [];
    groups.forEach(g => {
        if (g.name) rows.push(`<tr class="fsc-g1"><td colspan="${n}">${fsc_esc(g.name)}</td></tr>`);
        (g.subgroups || []).forEach(sg => {
            if (sg.name) rows.push(`<tr class="fsc-g2"><td colspan="${n}">${fsc_esc(sg.name)}</td></tr>`);
            sg.rows.forEach(row => rows.push(fsc_genericRowHtml(cols, row, 'fsc-p')));
            if (sg.name) rows.push(`<tr class="fsc-tot"><td colspan="${n - 1}"></td><td class="fsc-amt">${fsc_money(sg.total)}</td></tr>`);
        });
        rows.push(`<tr class="fsc-tot"><td colspan="${n - 1}"></td><td class="fsc-amt">${fsc_money(g.total)}</td></tr>`);
    });
    if (totalLabel !== null) rows.push(`<tr class="fsc-grand"><td colspan="${n - 1}" class="fsc-tl">${fsc_esc(totalLabel)}</td><td class="fsc-amt">${fsc_money(total)}</td></tr>`);
    return `<table class="fsc-tbl"><thead><tr>${fsc_colHeadHtml(cols)}</tr></thead><tbody>${rows.join('')}</tbody></table>`;
}
function fsc_genericHtml(d) {
    const label = (d.format && d.format.grand_total_label) || 'GRAND TOTAL';
    if (d.sections) {
        const cols = d.format.columns, n = fsc_colSpan(cols);
        const blocks = d.sections.map(s => `<div class="fsc-section-title">${fsc_esc(s.label)}</div>${fsc_genericFlatHtml(cols, s.groups, s.total, null)}`);
        blocks.push(`<table class="fsc-tbl"><tbody><tr class="fsc-grand"><td colspan="${n - 1}" class="fsc-tl">${fsc_esc(label)}</td><td class="fsc-amt">${fsc_money(d.total)}</td></tr></tbody></table>`);
        return blocks.join('<div style="height:10px;"></div>');
    }
    if (d.groups.length && d.groups[0].offices) return fsc_genericRegistryHtml(d);

    return fsc_genericFlatHtml(d.format.columns, d.groups, d.total, label);
}
/* the footnote + Prepared by / Reviewed by / Certified Correct block a custom format can turn on */
function fsc_footerHtml(d) {
    if (!d.format) return '';
    let html = '';
    if (d.format.footnote) html += `<div style="margin-top:14px;font-size:11px;font-style:italic;">${fsc_esc(d.format.footnote)}</div>`;
    if (d.format.show_signature_block) {
        html += `<div style="margin-top:36px;display:flex;gap:40px;">
            <div style="flex:1;">Prepared by:<div style="margin-top:36px;border-top:1px solid #000;"></div></div>
            <div style="flex:1;">Reviewed by:<div style="margin-top:36px;border-top:1px solid #000;"></div></div>
        </div><div style="margin-top:28px;width:45%;">Certified Correct:<div style="margin-top:36px;border-top:1px solid #000;"></div></div>`;
    }
    return html;
}

/* the schedule as an HTML table (the same markup is used on the page and in the print window) */
function fsc_tableHtml(d) {
    if (d.layout === 'manual' || d.layout === 'registry') return fsc_genericHtml(d);
    if (fsc_isMi(d) && d.books) return fsc_miHtml(d);
    const ip = fsc_isIp(d), wip = ip || fsc_isWip(d), n = ip ? 6 : (wip ? 5 : 3);   // wip = the sector-only layouts (Work-in-Process / CIP, Investment Property)
    const blanks = k => '<td></td>'.repeat(k);
    const lbl = t => wip ? `<td>${fsc_esc(t)}</td>${blanks(n - 2)}` : `${blanks(n - 2)}<td class="fsc-tl">${fsc_esc(t)}</td>`;   // the Work-in-Process totals are labelled in the NAME OF PROJECT column
    const rows = [];
    let prevLevels = '';
    d.groups.forEach(g => {
        rows.push(`<tr class="fsc-g1"><td>${fsc_esc(g.name)}</td>${blanks(n - 1)}</tr>`);
        prevLevels = '';
        g.offices.forEach(o => {
            if (wip) {   // the Work-in-Process schedule shows the sector only (e.g. Region 10): no office lines, the projects follow it
                o.projects.forEach(p => rows.push(ip ? fsc_ipRow(p) : fsc_wipRow(p)));
                return;
            }
            const lv = (o.levels || []).join('|');
            if (lv && lv !== prevLevels) (o.levels || []).forEach(l => rows.push(`<tr class="fsc-g2"><td>${fsc_esc(String(l).toUpperCase())}</td>${blanks(n - 1)}</tr>`));
            prevLevels = lv;
            const deep = (o.levels || []).length ? ' deep' : '';
            if (o.name) rows.push(`<tr class="fsc-g3${deep}"><td>${fsc_esc(o.name)}</td>${blanks(n - 1)}</tr>`);
            o.projects.forEach(p => {
                const cls = `fsc-p${o.name ? deep || ' ' : ''}`, amt = `<td class="fsc-amt${p.amount < 0 ? ' fsc-neg' : ''}">${fsc_money(p.amount)}</td>`;
                // the contractor's name, and under it the contract inputted on the project's SWA (when there is one)
                const contract = (p.contractor ? `<div>${fsc_esc(String(p.contractor).toUpperCase())}</div>` : '') + (p.contract ? `<div style="padding-left:14px;">${fsc_esc(p.contract)}</div>` : '');
                rows.push(`<tr class="${cls}"><td>${fsc_esc(p.location || '')}</td><td>${contract}</td>${amt}</tr>`);
            });
        });
        rows.push(`<tr class="fsc-tot">${lbl(`Total ${g.name}`)}<td class="fsc-amt">${fsc_money(g.total)}</td></tr>`);
    });
    rows.push(`<tr class="fsc-grand">${lbl('GRAND TOTAL')}<td class="fsc-amt">${fsc_money(d.total)}</td></tr>`);      // always: even with a single sector
    if (ip) return `<table class="fsc-tbl"><colgroup><col style="width:26%;"><col style="width:11%;"><col style="width:23%;"><col style="width:12%;"><col style="width:13%;"><col style="width:15%;"></colgroup>
        <thead><tr><th>PROJECT</th><th>DATE</th><th>LOCATION</th><th>AREA</th><th>TCT NO.</th><th>COST</th></tr></thead><tbody>${rows.join('')}</tbody></table>`;
    return wip
        ? `<table class="fsc-tbl"><colgroup><col style="width:28%;"><col style="width:22%;"><col style="width:20%;"><col style="width:16%;"><col style="width:14%;"></colgroup>
        <thead><tr><th>NAME OF PROJECT</th><th>LOCATION</th><th>CONTRACTOR</th><th>CONTRACT</th><th>${fsc_esc(fsc_monthLabel(d))}</th></tr></thead><tbody>${rows.join('')}</tbody></table>`
        : `<table class="fsc-tbl"><colgroup><col style="width:44%;"><col style="width:36%;"><col style="width:20%;"></colgroup>
        <thead><tr><th>PROJECT/LOCATION</th><th>CONTRACT</th><th>AMOUNT</th></tr></thead><tbody>${rows.join('')}</tbody></table>`;
}
function fsc_titleHtml(d) {
    const asOf = new Date(d.as_of + 'T00:00:00').toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' }).toUpperCase();
    if (d.layout === 'manual' || d.layout === 'registry') {
        const t = String((d.format && (d.format.title_template || d.format.format_name)) || d.account.title || '').toUpperCase();
        return `<div>NATIONAL HOUSING AUTHORITY</div><div>${fsc_esc(t)}</div><div>${fsc_esc(d.account.code)}</div><div>AS OF ${fsc_esc(asOf)}</div>`;
    }
    const title = String(d.account.title || '').toUpperCase().replace(/\s+AND\s+/g, ' & ');
    const head = fsc_isMi(d) ? `<div>SCHEDULE OF ${/^1-04-02-090/.test(d.account.code) ? 'PROPERTY AND EQUIPMENT FOR DISTRIBUTION' : 'MERCHANDISE INVENTORY'}</div><div>${fsc_esc(title)}</div>` : `<div>SCHEDULE OF ${fsc_esc(title)}</div>`;   // Merchandise Inventory: the schedule, then the category
    return `<div>NATIONAL HOUSING AUTHORITY</div>${head}<div>${fsc_esc(d.account.code)}</div><div>AS OF ${fsc_esc(asOf)}</div>${d.book ? `<div style="font-weight:400;">BOOK: ${fsc_esc(String(d.book).toUpperCase())}</div>` : ''}`;
}

async function fsc_load() {
    const sheet = fsc_$('fsc-sheet'), acct = fsc_$('fsc-acct').value;
    fsc_data = null;
    fsc_$('fsc-print').disabled = true;
    if (!acct) { sheet.innerHTML = '<div class="fsc-empty">Choose an account to generate its schedule.</div>'; return; }
    window.PagePreloader?.show();
    try {
        const params = new URLSearchParams({ account: acct, as_of: fsc_$('fsc-asof').value || fsc_today() });
        if (fsc_$('fsc-book').value) params.set('book_id', fsc_$('fsc-book').value);
        const res  = await fetch(`${FSC_API}/schedule?${params}`, { credentials: 'same-origin', headers: fsc_headers() });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load the schedule.');
        const d = json.data;
        const empty = d.sections ? !d.sections.some(s => s.groups.length) : !(d.groups || []).length;
        if (empty) {
            sheet.innerHTML = `<div class="fsc-title">${fsc_titleHtml(d)}</div><div class="fsc-empty">No balance on this account as of that date.</div>`;
            return;
        }
        fsc_data = d;
        sheet.innerHTML = `<div class="fsc-title">${fsc_titleHtml(d)}</div>${fsc_tableHtml(d)}${fsc_footerHtml(d)}`;
        fsc_$('fsc-print').disabled = false;
    } catch (e) {
        sheet.innerHTML = `<div class="fsc-empty">${fsc_esc(e.message)}</div>`;
    } finally {
        window.PagePreloader?.hide();
    }
}

/* ── Print Preview: the same schedule in a print window ── */
function fsc_print() {
    if (!fsc_data) return;
    const win = window.open('', '_blank', 'width=1000,height=800,menubar=yes,toolbar=no,scrollbars=yes');
    if (!win) { alert('Pop-up blocked. Allow pop-ups for this site and try again.'); return; }
    const d = fsc_data;
    const doc = win.document;
    doc.open();
    doc.write(`<!DOCTYPE html><html><head><meta charset="utf-8"><title>Schedule of ${fsc_esc(d.account.title)} — Print Preview</title>
    <style>
        html, body { margin:0; padding:0; background:#fff; }
        .tb { position:sticky; top:0; z-index:10; background:#0035A9; color:#fff; padding:10px 14px; display:flex; align-items:center; gap:12px; box-shadow:0 2px 4px rgba(0,0,0,.15); font-family:Arial, Helvetica, sans-serif; }
        .tb .hint { flex:1; font-size:.82rem; opacity:.9; }
        .tb button { padding:6px 16px; border:1px solid #fff; background:#fff; color:#0035A9; font-weight:600; border-radius:4px; cursor:pointer; font-size:.85rem; }
        .tb button:hover { background:#FCD20F; border-color:#FCD20F; }
        .tb button.s { background:transparent; color:#fff; }
        @page { size:A4 portrait; margin:12mm; }
        body { font-family:Arial, Helvetica, sans-serif; font-size:10pt; color:#000; }
        .wrap { padding:10mm 12mm; }
        .title { text-align:center; font-weight:700; font-size:11pt; line-height:1.7; margin-bottom:12px; }
        table { width:100%; border-collapse:collapse; font-size:9pt; }
        th { font-weight:700; text-align:center; padding:5px 6px; border:1px solid #000; }
        td { padding:3px 6px; vertical-align:top; border-left:1px solid #000; border-right:1px solid #000; }
        tr:last-child td { border-bottom:1px solid #000; }
        .fsc-amt { text-align:right; white-space:nowrap; vertical-align:bottom; }
        .fsc-g1 td:first-child { font-weight:700; text-transform:uppercase; }
        .fsc-g2 td:first-child { font-weight:700; padding-left:16px; }
        .fsc-g3 td:first-child { padding-left:16px; } .fsc-g3.deep td:first-child { padding-left:28px; }
        .fsc-w td:first-child { padding-left:16px; }
        .fsc-p td:first-child { padding-left:34px; } .fsc-p.deep td:first-child { padding-left:46px; }
        .fsc-tot td { font-weight:700; border-top:1px solid #000; border-bottom:1px solid #000; } .fsc-tot td.fsc-tl { text-align:center; }
        .fsc-grand td { font-weight:700; border-top:2px solid #000; border-bottom:2px solid #000; } .fsc-grand td.fsc-tl { text-align:center; }
        .fsc-grid th, .fsc-grid td { border:1px solid #000; }
        .fsc-grid .fsc-bk td { font-weight:700; text-transform:uppercase; background:#F4F7FA; }
        .fsc-grid .fsc-rg td:nth-child(2) { font-weight:700; text-transform:uppercase; padding-left:16px; }
        .fsc-grid .fsc-of td:nth-child(2) { padding-left:30px; }
        .fsc-grid .fsc-pj td:nth-child(2) { padding-left:46px; }
        .fsc-grid .fsc-pj td:first-child { text-align:center; white-space:nowrap; }
        .fsc-grid .fsc-sb td { font-weight:700; } .fsc-grid .fsc-sb td:nth-child(2) { text-transform:uppercase; padding-left:30px; }
        .fsc-grid .fsc-sp td { padding:6px 8px; }
        .fsc-grid .fsc-gt td { font-weight:700; text-transform:uppercase; border-bottom:4px double #000; } .fsc-grid .fsc-gt td:nth-child(2) { padding-left:30px; }
        .fsc-mono { font-family:'Courier New', monospace; white-space:nowrap; } .fsc-ctr { text-align:center; }
        .fsc-section-title { font-weight:700; text-transform:uppercase; margin:10px 0 6px; }
        tr { page-break-inside:avoid; }
        @media print { .no-print { display:none !important; } .wrap { padding:0; } }
    </style></head><body>
        <div class="tb no-print"><span class="hint">Preview of the schedule. Click Print to print it or save it as PDF.</span><button type="button" onclick="window.print()">Print</button><button type="button" class="s" onclick="window.close()">Close</button></div>
        <div class="wrap"><div class="title">${fsc_titleHtml(d)}</div>${fsc_tableHtml(d)}${fsc_footerHtml(d)}</div>
    </body></html>`);
    doc.close();
}

/* ── wiring ── */
(function () {
    const run = async () => {
        fsc_$('fsc-asof').value = fsc_today();                       // as of today unless another year / date is chosen
        fsc_$('fsc-asof').addEventListener('change', fsc_load);
        fsc_$('fsc-fy').addEventListener('change', () => { fsc_setAsOf(); fsc_load(); });
        fsc_$('fsc-book').addEventListener('change', fsc_load);
        fsc_$('fsc-refresh').addEventListener('click', fsc_load);
        fsc_$('fsc-print').addEventListener('click', fsc_print);
        try {
            const res  = await fetch(`${FSC_API}/options`, { credentials: 'same-origin', headers: fsc_headers() });
            const json = await res.json();
            if (json.success) fsc_$('fsc-book').innerHTML = '<option value="">Consolidated</option>' + (json.data.books || []).map(b => `<option value="${fsc_esc(b.value)}">${fsc_esc(b.label)}</option>`).join('');
        } catch (e) { /* Consolidated only */ }
        try {                                                        // the fiscal years, like the General Ledger (GET /fiscal_year/all); the current year is selected when it has one
            const res  = await fetch(`${FSC_BASE}/fiscal_year/all`, { credentials: 'same-origin', headers: fsc_headers() });
            const json = await res.json();
            if (json.success) {
                const sel = fsc_$('fsc-fy');
                sel.innerHTML = '<option value="">All years</option>' + (json.data || []).map(r => `<option value="${fsc_esc(r.fiscal_yr)}">${fsc_esc(r.fiscal_yr)}</option>`).join('');
                const thisYear = String(new Date().getFullYear());
                if ([...sel.options].some(o => o.value === thisYear)) sel.value = thisYear;
                fsc_setAsOf();
            }
        } catch (e) { /* All years only */ }
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
</script>
